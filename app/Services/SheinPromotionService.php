<?php

namespace App\Services;

use App\Models\MarketplacePercentage;
use App\Models\ProductMaster;
use App\Models\SheinDataView;
use App\Models\SheinPricingPrice;
use App\Models\ShopifySku;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * SHEIN percentage-off promotion.
 *
 * SHEIN has no seller-created coupon API (the Seller Center "Percent Off Coupon" is manual only). A promotion is a lower
 * SALE price pushed with product/price/save: specialPrice = BASE × (1 − pct/100) while shopPrice (list, shown crossed out)
 * stays as it is. That is the same call the Sprc Dil auto-push uses.
 *
 * BASE is the sale price live before the promo (special_offer_price, or the list price when there is no sale price), so
 * changing the % later recomputes from the same BASE.
 *
 * Apply  : saves the promo price as a HAND-SET S PRC (SPRICE_MANUAL) in shein_data_views so the Sprc Dil auto-push and the
 *          blue-price catch-up leave it alone, then pushes it.
 * Remove : pushes BASE back (unless somebody saved a different S PRC after the promo: then it is left as it is) and clears
 *          the PROMO_* keys and, if the SKU was not hand-set before, the manual flag.
 * Expire : optional end time; `shein:promo-expire` removes due promos.
 *
 * SHEIN reviews price changes, so the Price column on the Shein page only moves when a live pull / sync reads the new price.
 * "pending" in active() means the stored live price does not show the promo price yet.
 *
 * Keys kept on shein_data_views.value: PROMO_PCT, PROMO_BASE, PROMO_PRICE, PROMO_SHOP, PROMO_WAS_MANUAL, PROMO_END
 * (unix|null), PROMO_APPLIED_AT (unix).
 */
class SheinPromotionService
{
    public const MAX_SKUS = 30;

    private const PROMO_KEYS = ['PROMO_PCT', 'PROMO_BASE', 'PROMO_PRICE', 'PROMO_SHOP', 'PROMO_WAS_MANUAL', 'PROMO_END', 'PROMO_APPLIED_AT', 'PROMO_SOURCE'];

    /** @var array<string, array{shop: float, special: float}>|null */
    private ?array $priceByNorm = null;

    public function __construct(protected SheinApiService $shein)
    {
    }

    /** marketplace_percentages.Shein / 100, 1.0 when missing (same default as SheinController). */
    private function takeHome(): float
    {
        $m = MarketplacePercentage::query()->where('marketplace', 'Shein')->first();
        if (! $m || $m->percentage === null || $m->percentage === '') {
            return 1.0;
        }

        return (float) $m->percentage / 100;
    }

    private function norm(string $sku): string
    {
        $sku = str_replace(["\xC2\xA0", "\xE2\x80\xAF", "\xA0"], ' ', trim($sku));
        $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $sku);

        return strtoupper(trim(preg_replace('/\s+/u', ' ', $clean !== false ? $clean : $sku)));
    }

    /** @return array<string, mixed> */
    private function valueOf(?SheinDataView $dv): array
    {
        if (! $dv) {
            return [];
        }

        return is_array($dv->value) ? $dv->value : (json_decode((string) $dv->value, true) ?: []);
    }

    private function findView(string $sku): ?SheinDataView
    {
        $hit = SheinDataView::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->first();
        if ($hit) {
            return $hit;
        }
        $want = $this->norm($sku);
        foreach (SheinDataView::query()->get() as $v) {
            if ($this->norm((string) $v->sku) === $want) {
                return $v;
            }
        }

        return null;
    }

    /** @return array{shop: float, special: float}|null */
    private function sheinPrices(string $sku): ?array
    {
        if ($this->priceByNorm === null) {
            $this->priceByNorm = [];
            if (Schema::hasTable('shein_pricing_prices')) {
                foreach (SheinPricingPrice::query()->get(['sku', 'price', 'original_price', 'special_offer_price']) as $r) {
                    $n = $this->norm((string) $r->sku);
                    if ($n !== '' && ! isset($this->priceByNorm[$n])) {
                        $this->priceByNorm[$n] = [
                            'shop' => max((float) $r->original_price, (float) $r->price),
                            'special' => (float) $r->special_offer_price,
                        ];
                    }
                }
            }
        }

        return $this->priceByNorm[$this->norm($sku)] ?? null;
    }

    private function sellingPrice(?array $p): float
    {
        if (! $p) {
            return 0.0;
        }

        return round($p['special'] > 0 ? $p['special'] : $p['shop'], 2);
    }

    /** @return array{lp: float, ship: float} */
    private function costOf(?ProductMaster $p): array
    {
        if (! $p) {
            return ['lp' => 0.0, 'ship' => 0.0];
        }
        $values = is_array($p->Values) ? $p->Values : (json_decode((string) $p->Values, true) ?: []);
        $ci = [];
        foreach ($values as $k => $v) {
            $ci[strtolower((string) $k)] = $v;
        }

        return ['lp' => (float) ($ci['lp'] ?? 0), 'ship' => (float) ($ci['ship'] ?? 0)];
    }

    /**
     * Dry run: what pct% would do to each SKU. Nothing is saved or pushed.
     *
     * @param  list<string>  $skus
     * @return list<array<string, mixed>>
     */
    public function plan(array $skus, float $pct, bool $allowBelowCost): array
    {
        $takeHome = $this->takeHome();
        $pm = [];
        foreach (ProductMaster::query()->whereIn(DB::raw('UPPER(TRIM(sku))'), array_map('strtoupper', $skus))->get() as $p) {
            $pm[strtoupper(trim((string) $p->sku))] = $p;
        }
        $inv = ShopifySku::mapByProductSkus(array_values(array_map(fn ($p) => (string) $p->sku, $pm)));

        $rows = [];
        foreach ($skus as $input) {
            $row = [
                'sku' => $input, 'status' => 'skip', 'reason' => null, 'live' => null, 'base' => null,
                'new_price' => null, 'list' => null, 'cost' => null, 'margin' => null, 'margin_pct' => null, 'inv' => null,
                'in_promo' => false, 'promo_pct' => null,
            ];
            $p = $pm[strtoupper($input)] ?? null;
            if (! $p) {
                $rows[] = ['reason' => 'SKU not in Product Master'] + $row;

                continue;
            }
            $sku = (string) $p->sku;
            $row['sku'] = $sku;
            $cost = $this->costOf($p);
            $sp = $this->sheinPrices($sku);
            $live = $this->sellingPrice($sp);
            $stock = (float) (optional($inv->get($sku))->inv ?? 0);
            $val = $this->valueOf($this->findView($sku));
            $inPromo = isset($val['PROMO_PCT'], $val['PROMO_BASE']);
            $base = $inPromo ? (float) $val['PROMO_BASE'] : $live;
            $new = round($base * (1 - $pct / 100), 2);
            $totalCost = $cost['lp'] + $cost['ship'];
            $margin = $cost['lp'] > 0 ? round($new * $takeHome - $totalCost, 2) : null;

            $row['live'] = $live ?: null;
            $row['base'] = $base ?: null;
            $row['list'] = ($sp && $sp['shop'] > 0) ? round($sp['shop'], 2) : null;
            $row['new_price'] = $base > 0 ? $new : null;
            $row['cost'] = $cost['lp'] > 0 ? round($totalCost, 2) : null;
            $row['margin'] = $margin;
            $row['margin_pct'] = ($margin !== null && $new > 0) ? round($margin / $new * 100, 1) : null;
            $row['inv'] = (int) $stock;
            $row['in_promo'] = $inPromo;
            $row['promo_pct'] = $inPromo ? (float) $val['PROMO_PCT'] : null;

            if (! $sp) {
                $row['reason'] = 'SKU not found on SHEIN (sync SHEIN products first)';
            } elseif (! ($base > 0)) {
                $row['reason'] = 'No live price';
            } elseif (! ($cost['lp'] > 0)) {
                $row['reason'] = 'No LP (cost) in Product Master';
            } elseif (! ($stock > 0)) {
                $row['reason'] = 'Out of stock';
            } elseif (! ($new >= 0.01)) {
                $row['reason'] = 'Price too low';
            } elseif ($margin < 0 && ! $allowBelowCost) {
                $row['reason'] = 'Below cost ('.number_format($margin, 2).' per unit)';
            } else {
                $row['status'] = 'ready';
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param  list<string>  $skus
     * @return array{success: bool, message: string, applied: int, failed: int, results: list<array<string, mixed>>}
     */
    public function apply(array $skus, float $pct, ?int $endTs, bool $allowBelowCost, ?string $user = null, string $source = 'manual'): array
    {
        @set_time_limit(0);
        $takeHome = $this->takeHome();
        $plan = $this->plan($skus, $pct, $allowBelowCost);
        $results = [];
        $applied = 0;
        $failed = 0;

        foreach ($plan as $r) {
            if ($r['status'] !== 'ready') {
                $results[] = ['sku' => $r['sku'], 'status' => 'skipped', 'message' => $r['reason']];

                continue;
            }
            $sku = $r['sku'];
            $dv = $this->findView($sku) ?? new SheinDataView(['sku' => $sku]);
            $before = $this->valueOf($dv);
            $inPromo = isset($before['PROMO_PCT'], $before['PROMO_BASE']);
            $new = (float) $r['new_price'];
            $base = (float) $r['base'];
            $shop = round(max((float) ($r['list'] ?? 0), $base), 2);
            $lp = $r['cost'] !== null ? (float) $r['cost'] : 0.0;   // LP + ship

            $after = array_merge($before, [
                'SPRICE' => $new,
                'SPRICE_MANUAL' => true,
                'SGPFT' => $new > 0 ? round((($new * $takeHome - $lp) / $new) * 100, 2) : 0,
                'SROI' => $lp > 0 ? round((($new * $takeHome - $lp) / $lp) * 100, 2) : 0,
                'PROMO_PCT' => $pct,
                'PROMO_BASE' => $base,
                'PROMO_PRICE' => $new,
                'PROMO_SHOP' => ($inPromo && isset($before['PROMO_SHOP'])) ? (float) $before['PROMO_SHOP'] : $shop,
                'PROMO_WAS_MANUAL' => $inPromo ? (bool) ($before['PROMO_WAS_MANUAL'] ?? false) : ! empty($before['SPRICE_MANUAL']),
                'PROMO_END' => $endTs,
                'PROMO_APPLIED_AT' => time(),
                'PROMO_SOURCE' => $source,      // 'slab' = set by the Dil→PRMT% job, 'manual' = typed on /promotions
            ]);
            $dv->value = $after;
            $dv->save();

            $push = $this->push($sku, $new, (float) $after['PROMO_SHOP']);
            if (! $push['success']) {
                $dv->value = $before;      // nothing changed on SHEIN, put the saved values back
                $dv->save();
                $failed++;
                $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => $push['message']];
                Log::warning('Promotions SHEIN apply failed', ['sku' => $sku, 'pct' => $pct, 'error' => $push['message']]);
            } else {
                $applied++;
                $results[] = [
                    'sku' => $sku, 'status' => 'ok', 'price' => $new, 'base' => $base,
                    'message' => 'Sale price '.number_format($base, 2).' → '.number_format($new, 2).' sent to SHEIN (SHEIN may review it before it shows)',
                ];
                Log::info('Promotions SHEIN apply', ['sku' => $sku, 'pct' => $pct, 'base' => $base, 'price' => $new, 'end' => $endTs, 'user' => $user]);
            }
        }

        return [
            'success' => $applied > 0,
            'message' => $applied.' SKU(s) at '.rtrim(rtrim(number_format($pct, 2), '0'), '.').'% off'.($failed ? ', '.$failed.' failed' : '').'.',
            'applied' => $applied,
            'failed' => $failed,
            'results' => $results,
        ];
    }

    /**
     * One price/save call. The Price column is not touched (SHEIN reviews price changes); a live pull updates it.
     *
     * @return array{success: bool, message: string}
     */
    private function push(string $sku, float $sale, float $shop): array
    {
        try {
            $res = $this->shein->updateItemPriceBulk([['sku' => $sku, 'price' => $sale, 'shop_price' => $shop]], null, false);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
        $first = $res['results'][0] ?? [];
        if (! empty($first['success'])) {
            try {
                ChannelLivePriceSync::confirmAfterPush('shein', $sku, $sale);
            } catch (\Throwable $e) {
                // the stamp only drives the page badge, the push itself worked
            }

            return ['success' => true, 'message' => (string) ($first['message'] ?? 'Pushed')];
        }

        return ['success' => false, 'message' => (string) ($first['error'] ?? $res['error_message'] ?? 'SHEIN refused the price')];
    }

    /**
     * Promotions currently on (any SKU with PROMO_PCT).
     *
     * @return list<array<string, mixed>>
     */
    public function active(): array
    {
        $out = [];
        foreach (SheinDataView::query()->where('value', 'like', '%PROMO_PCT%')->get() as $dv) {
            $v = $this->valueOf($dv);
            if (! isset($v['PROMO_PCT'], $v['PROMO_BASE'])) {
                continue;
            }
            $live = $this->sellingPrice($this->sheinPrices((string) $dv->sku));
            $promoPrice = (float) ($v['PROMO_PRICE'] ?? 0);
            $changed = isset($v['SPRICE']) && abs((float) $v['SPRICE'] - $promoPrice) > 0.011;
            $out[] = [
                'sku' => (string) $dv->sku,
                'pct' => (float) $v['PROMO_PCT'],
                'base' => (float) $v['PROMO_BASE'],
                'promo_price' => $promoPrice,
                'live' => $live ?: null,
                'changed_outside' => $changed,
                'pending' => ! $changed && $live > 0 && abs($live - $promoPrice) > 0.011,
                'end' => isset($v['PROMO_END']) ? (int) $v['PROMO_END'] : null,
                'applied_at' => (int) ($v['PROMO_APPLIED_AT'] ?? 0),
                'source' => (string) ($v['PROMO_SOURCE'] ?? 'manual'),
            ];
        }
        usort($out, fn ($a, $b) => strnatcasecmp($a['sku'], $b['sku']));

        return $out;
    }

    /**
     * Put the original sale price back for these SKUs.
     *
     * @param  list<string>  $skus
     * @return array{success: bool, message: string, removed: int, failed: int, results: list<array<string, mixed>>}
     */
    public function remove(array $skus, ?string $user = null): array
    {
        @set_time_limit(0);
        $results = [];
        $removed = 0;
        $failed = 0;

        foreach ($skus as $input) {
            $dv = $this->findView(trim($input));
            $v = $this->valueOf($dv);
            if (! $dv || ! isset($v['PROMO_PCT'], $v['PROMO_BASE'])) {
                $results[] = ['sku' => $input, 'status' => 'skipped', 'message' => 'No promotion on this SKU'];

                continue;
            }
            $sku = (string) $dv->sku;
            $base = round((float) $v['PROMO_BASE'], 2);
            $promoPrice = round((float) ($v['PROMO_PRICE'] ?? 0), 2);

            $note = 'Original price '.number_format($base, 2).' sent back to SHEIN';
            $doPush = true;
            if (isset($v['SPRICE']) && abs((float) $v['SPRICE'] - $promoPrice) > 0.011) {
                // Somebody saved a different S PRC after the promo started: do not overwrite it.
                $doPush = false;
                $note = 'S PRC was changed after the promo ('.number_format((float) $v['SPRICE'], 2).'), left as it is';
            }

            $after = $v;
            if ($doPush) {
                $shop = round(max((float) ($v['PROMO_SHOP'] ?? 0), $base), 2);
                $res = $this->push($sku, $base, $shop);
                if (! $res['success']) {
                    $failed++;
                    $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => $res['message']];
                    Log::warning('Promotions SHEIN remove failed', ['sku' => $sku, 'error' => $res['message']]);

                    continue;
                }
                $dv->refresh();                       // push() stamped the push status on this row
                $after = $this->valueOf($dv);
                $after['SPRICE'] = $base;
            }
            foreach (self::PROMO_KEYS as $k) {
                unset($after[$k]);
            }
            if (empty($v['PROMO_WAS_MANUAL'])) {
                unset($after['SPRICE_MANUAL']);       // the rule jobs price this SKU again
            }
            $dv->value = $after;
            $dv->save();
            $removed++;
            $results[] = ['sku' => $sku, 'status' => 'ok', 'message' => $note];
            Log::info('Promotions SHEIN remove', ['sku' => $sku, 'base' => $base, 'pushed' => $doPush, 'user' => $user]);
        }

        return [
            'success' => $removed > 0,
            'message' => $removed.' promotion(s) removed'.($failed ? ', '.$failed.' failed' : '').'.',
            'removed' => $removed,
            'failed' => $failed,
            'results' => $results,
        ];
    }

    /** The key this service uses for a SKU (upper case, spaces collapsed). */
    public function normalizedSku(string $sku): string
    {
        return $this->norm($sku);
    }

    /** @return array{key: string, label: string, take_home: float} */
    public function channelInfo(): array
    {
        return ['key' => 'shein', 'label' => 'Shein', 'take_home' => $this->takeHome()];
    }

    /**
     * Forget these promotions WITHOUT sending anything to SHEIN: the PROMO_* keys go (and the hand-set flag, if the SKU was not
     * hand-set before the promo). Used when somebody changed the price after the promo, so nothing may be pushed over it.
     *
     * @param  list<string>  $skus
     */
    public function forget(array $skus): int
    {
        $n = 0;
        foreach ($skus as $input) {
            $dv = $this->findView(trim($input));
            $v = $this->valueOf($dv);
            if (! $dv || ! isset($v['PROMO_PCT'], $v['PROMO_BASE'])) {
                continue;
            }
            $after = $v;
            foreach (self::PROMO_KEYS as $k) {
                unset($after[$k]);
            }
            if (empty($v['PROMO_WAS_MANUAL'])) {
                unset($after['SPRICE_MANUAL']);
            }
            $dv->value = $after;
            $dv->save();
            $n++;
        }

        return $n;
    }

    /**
     * Move the end time of running promotions (nothing is sent to SHEIN: the price already is the promo price).
     *
     * @param  list<string>  $skus
     */
    public function extend(array $skus, int $endTs): int
    {
        $n = 0;
        foreach ($skus as $input) {
            $dv = $this->findView(trim($input));
            $v = $this->valueOf($dv);
            if (! $dv || ! isset($v['PROMO_PCT'], $v['PROMO_BASE'])) {
                continue;
            }
            $v['PROMO_END'] = $endTs;
            $dv->value = $v;
            $dv->save();
            $n++;
        }

        return $n;
    }

    /**
     * Remove every promotion whose end time has passed.
     *
     * @return array{removed: int, failed: int}
     */
    public function expireDue(?int $now = null): array
    {
        $now ??= time();
        $due = [];
        foreach ($this->active() as $a) {
            if ($a['end'] !== null && $a['end'] > 0 && $a['end'] <= $now) {
                $due[] = $a['sku'];
            }
        }
        if ($due === []) {
            return ['removed' => 0, 'failed' => 0];
        }
        $res = $this->remove($due, 'scheduler');

        return ['removed' => $res['removed'], 'failed' => $res['failed']];
    }
}
