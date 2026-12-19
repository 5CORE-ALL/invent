<?php

namespace App\Services;

use App\Models\BestbuyPriceData;
use App\Models\BestbuyUsaProduct;
use App\Models\BestbuyUSADataView;
use App\Models\MarketplacePercentage;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Best Buy (Mirakl) percentage-off promotion.
 *
 * A promotion is Mirakl's discount price with a start and an end date: the offer keeps its regular price and gets
 * discount-price = BASE × (1 − pct/100) between the two dates, shown to buyers as a strikethrough. When the end date passes
 * Best Buy goes back to the regular price by itself.
 *
 * Price file (PRI01, one per minute, many offers): "offer-sku";"price";"discount-price";"discount-start-date";"discount-end-date".
 * The import REPLACES the prices of the offers in the file, so every line carries the regular price (BASE).
 *
 * Apply  : sends the file, and for the offers that Best Buy accepted stores PROMO_* on bestbuy_usa_data_views.value, holds the
 *          promo price as a hand-set S PRC (SPRICE_MANUAL) so the Sprc Dil auto-push leaves it alone, and mirrors the sale on
 *          the local price tables.
 * Remove : sends the regular price only (no discount columns), restores the local rows and clears the PROMO_* keys.
 * Ended  : cleanupEnded() clears the keys of promotions whose end date has passed (Best Buy already reverted the price).
 * An offer that already has a discount nobody here created (set in Seller Center) is never touched.
 *
 * Keys on bestbuy_usa_data_views.value: PROMO_PCT, PROMO_BASE, PROMO_PRICE, PROMO_WAS_MANUAL, PROMO_START (Y-m-d),
 * PROMO_END (unix), PROMO_APPLIED_AT (unix), PROMO_SOURCE.
 */
class BestBuyPromotionService
{
    /** SKUs per price file (one file per minute is allowed, so keep files big). */
    public const CHUNK = 300;

    /** How long a promotion runs when no end time is given. */
    public const DEFAULT_DAYS = 14;

    protected const PROMO_KEYS = ['PROMO_PCT', 'PROMO_BASE', 'PROMO_PRICE', 'PROMO_WAS_MANUAL', 'PROMO_START', 'PROMO_END', 'PROMO_APPLIED_AT', 'PROMO_SOURCE'];

    /** @var array<string, Model>|null */
    protected ?array $priceByNorm = null;

    public function __construct(protected BestBuyApiService $bb)
    {
    }

    // ---- channel hooks (Macy's overrides these; both run on Mirakl) -------------------------------------------------
    protected function api(): object
    {
        return $this->bb;
    }

    /** @return class-string<Model> */
    protected function viewModel(): string
    {
        return BestbuyUSADataView::class;
    }

    /** @return class-string<Model> */
    protected function priceModel(): string
    {
        return BestbuyPriceData::class;
    }

    /** @return class-string<Model> */
    protected function productModel(): string
    {
        return BestbuyUsaProduct::class;
    }

    protected function priceTable(): string
    {
        return 'bestbuy_price_data';
    }

    protected function productTable(): string
    {
        return 'bestbuy_usa_products';
    }

    protected function marketplaceName(): string
    {
        return 'BestbuyUSA';
    }

    protected function channelKey(): string
    {
        return 'bestbuy';
    }

    protected function label(): string
    {
        return 'Best Buy';
    }

    /** True when the local price row is a live offer on the marketplace. */
    protected function isListed(Model $row): bool
    {
        return true;
    }

    protected function takeHome(): float
    {
        $m = MarketplacePercentage::query()->where('marketplace', $this->marketplaceName())->first();
        if (! $m || $m->percentage === null || $m->percentage === '') {
            return 1.0;
        }

        return (float) $m->percentage / 100;
    }

    protected function norm(string $sku): string
    {
        $sku = str_replace(["\xC2\xA0", "\xE2\x80\xAF", "\xA0"], ' ', trim($sku));

        return strtoupper(trim(preg_replace('/\s+/u', ' ', $sku)));
    }

    /** @return array<string, mixed> */
    protected function valueOf(?Model $dv): array
    {
        if (! $dv) {
            return [];
        }

        return is_array($dv->value) ? $dv->value : (json_decode((string) $dv->value, true) ?: []);
    }

    protected function findView(string $sku): ?Model
    {
        $hit = ($this->viewModel())::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->first();
        if ($hit) {
            return $hit;
        }
        $want = $this->norm($sku);
        foreach (($this->viewModel())::query()->get() as $v) {
            if ($this->norm((string) $v->sku) === $want) {
                return $v;
            }
        }

        return null;
    }

    protected function priceRow(string $sku): ?Model
    {
        if ($this->priceByNorm === null) {
            $this->priceByNorm = [];
            if (Schema::hasTable($this->priceTable())) {
                foreach (($this->priceModel())::query()->get() as $r) {
                    $n = $this->norm((string) $r->sku);
                    if ($n !== '' && ! isset($this->priceByNorm[$n])) {
                        $this->priceByNorm[$n] = $r;
                    }
                }
            }
        }

        return $this->priceByNorm[$this->norm($sku)] ?? null;
    }

    /** @return array{lp: float, ship: float} */
    protected function costOf(?ProductMaster $p): array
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
     * Dry run: what pct% would do to each SKU. Nothing is saved or sent.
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
                'sku' => $input, 'status' => 'skip', 'reason' => null, 'live' => null, 'base' => null, 'new_price' => null,
                'offer_sku' => null, 'cost' => null, 'margin' => null, 'inv' => null, 'in_promo' => false, 'promo_pct' => null,
            ];
            $p = $pm[strtoupper($input)] ?? null;
            if (! $p) {
                $rows[] = ['reason' => 'SKU not in Product Master'] + $row;

                continue;
            }
            $sku = (string) $p->sku;
            $row['sku'] = $sku;
            $cost = $this->costOf($p);
            $pr = $this->priceRow($sku);
            $stock = (float) (optional($inv->get($sku))->inv ?? 0);
            $val = $this->valueOf($this->findView($sku));
            $inPromo = isset($val['PROMO_PCT'], $val['PROMO_BASE']);
            $foreign = $pr && $pr->discount_price !== null && (float) $pr->discount_price > 0 && ! $inPromo;
            $live = $pr ? (float) ($pr->price ?? 0) : 0.0;
            $base = $inPromo ? (float) $val['PROMO_BASE'] : $live;
            $new = round($base * (1 - $pct / 100), 2);
            $totalCost = $cost['lp'] + $cost['ship'];
            $margin = $cost['lp'] > 0 ? round($new * $takeHome - $totalCost, 2) : null;

            $row['live'] = $live ?: null;
            $row['base'] = $base ?: null;
            $row['new_price'] = $base > 0 ? $new : null;
            $row['offer_sku'] = $pr ? (string) ($pr->offer_sku ?: $pr->sku) : null;
            $row['cost'] = $cost['lp'] > 0 ? round($totalCost, 2) : null;
            $row['margin'] = $margin;
            $row['inv'] = (int) $stock;
            $row['in_promo'] = $inPromo;
            $row['promo_pct'] = $inPromo ? (float) $val['PROMO_PCT'] : null;

            if (! $pr) {
                $row['reason'] = 'SKU not found on '.$this->label().' (sync '.$this->label().' prices first)';
            } elseif (! $this->isListed($pr)) {
                $row['reason'] = 'Not an active offer on '.$this->label();
            } elseif ($foreign) {
                $row['reason'] = 'Already has a '.$this->label().' discount set outside this tool';
            } elseif (! ($base > 0)) {
                $row['reason'] = 'No live price';
            } elseif (! ($cost['lp'] > 0)) {
                $row['reason'] = 'No LP (cost) in Product Master';
            } elseif (! ($stock > 0)) {
                $row['reason'] = 'Out of stock';
            } elseif (! ($new >= 0.01) || ! ($new < $base)) {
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

    protected static function csvLine(string $offerSku, float $base, ?float $sale, ?string $start, ?string $end): string
    {
        $q = static fn (string $v): string => '"'.str_replace('"', '""', $v).'"';

        return implode(';', [
            $q($offerSku), number_format($base, 2, '.', ''),
            $sale !== null ? number_format($sale, 2, '.', '') : '', $start ?? '', $end ?? '',
        ])."\n";
    }

    protected const CSV_HEADER = "offer-sku;price;discount-price;discount-start-date;discount-end-date\n";

    /**
     * @param  list<string>  $skus
     * @return array{success: bool, message: string, applied: int, failed: int, results: list<array<string, mixed>>}
     */
    public function apply(array $skus, float $pct, ?int $endTs, bool $allowBelowCost, ?string $user = null, string $source = 'manual'): array
    {
        @set_time_limit(0);
        $plan = $this->plan($skus, $pct, $allowBelowCost);
        $results = [];
        $ready = [];
        foreach ($plan as $r) {
            if ($r['status'] !== 'ready') {
                $results[] = ['sku' => $r['sku'], 'status' => 'skipped', 'message' => $r['reason']];
            } else {
                $ready[] = $r;
            }
        }

        $sent = $this->applyPlanned($ready, $pct, $endTs, $user, $source);

        return $this->applyReport($pct, $sent['applied'], $sent['failed'], array_merge($results, $sent['results']));
    }

    /**
     * Send discounts for SKUs whose BASE (regular price) and new price are already decided by the caller (the 0 Sold
     * automation reads the live offer first, because bestbuy_price_data can hold an old sheet price).
     *
     * @param  list<array<string, mixed>>  $ready  each: sku, offer_sku, base, new_price, cost (LP + ship, 0 = unknown)
     * @return array{applied: int, failed: int, results: list<array<string, mixed>>}
     */
    public function applyPlanned(array $ready, float $pct, ?int $endTs, ?string $user = null, string $source = 'manual'): array
    {
        @set_time_limit(0);
        $takeHome = $this->takeHome();
        $endTs ??= strtotime('today +'.self::DEFAULT_DAYS.' days 23:59:59 UTC');
        $startYmd = gmdate('Y-m-d');
        $endYmd = gmdate('Y-m-d', $endTs);
        $results = [];
        $applied = 0;
        $failed = 0;
        if ($ready !== []) {
            $csv = self::CSV_HEADER;
            $byOffer = [];
            foreach ($ready as $r) {
                $csv .= self::csvLine((string) $r['offer_sku'], (float) $r['base'], (float) $r['new_price'], $startYmd, $endYmd);
                $byOffer[(string) $r['offer_sku']] = $r;
            }
            $res = $this->api()->pushPricingCsv($csv);
            $failedUp = array_change_key_case($res['failed'], CASE_UPPER);
            foreach ($ready as $r) {
                $offer = (string) $r['offer_sku'];
                $err = $failedUp[strtoupper(trim($offer))] ?? null;
                if ($err === null && ! $res['success']) {
                    $err = $res['message'];                           // the whole file was refused
                } elseif ($err === null && $res['lines_err'] > 0 && $res['failed'] === []) {
                    $err = 'Best Buy rejected some lines and the error report could not be read';   // not stored; a re-run repeats it
                }
                if ($err !== null) {
                    $failed++;
                    $results[] = ['sku' => $r['sku'], 'status' => 'failed', 'message' => $err];
                    Log::warning('Promotions Best Buy apply failed', ['sku' => $r['sku'], 'pct' => $pct, 'error' => $err]);

                    continue;
                }
                $this->storeApplied((string) $r['sku'], $offer, $pct, (float) $r['base'], (float) $r['new_price'], $startYmd, $endTs, $source, $takeHome, (float) ($r['cost'] ?? 0));
                $applied++;
                $results[] = [
                    'sku' => $r['sku'], 'status' => 'ok', 'price' => $r['new_price'], 'base' => $r['base'],
                    'message' => 'Discount price '.number_format((float) $r['new_price'], 2).' (regular '.number_format((float) $r['base'], 2).') until '.$endYmd,
                ];
                Log::info('Promotions Best Buy apply', ['sku' => $r['sku'], 'pct' => $pct, 'base' => $r['base'], 'price' => $r['new_price'], 'end' => $endYmd, 'user' => $user]);
            }
        }

        return ['applied' => $applied, 'failed' => $failed, 'results' => $results];
    }

    /**
     * @param  list<array<string, mixed>>  $results
     * @return array{success: bool, message: string, applied: int, failed: int, results: list<array<string, mixed>>}
     */
    protected function applyReport(float $pct, int $applied, int $failed, array $results): array
    {
        return [
            'success' => $applied > 0,
            'message' => $applied.' SKU(s) at '.rtrim(rtrim(number_format($pct, 2), '0'), '.').'% off'.($failed ? ', '.$failed.' failed' : '').'.',
            'applied' => $applied,
            'failed' => $failed,
            'results' => $results,
        ];
    }

    protected function storeApplied(string $sku, string $offer, float $pct, float $base, float $new, string $startYmd, int $endTs, string $source, float $takeHome, float $totalCost): void
    {
        $dv = $this->findView($sku) ?? new ($this->viewModel())(['sku' => $sku]);
        $before = $this->valueOf($dv);
        $inPromo = isset($before['PROMO_PCT'], $before['PROMO_BASE']);
        $dv->value = array_merge($before, [
            'SPRICE' => $new,
            'SPRICE_MANUAL' => true,
            'SGPFT' => $new > 0 ? round((($new * $takeHome - $totalCost) / $new) * 100, 2) : 0,
            'SROI' => $totalCost > 0 ? round((($new * $takeHome - $totalCost) / $totalCost) * 100, 2) : 0,
            'PROMO_PCT' => $pct,
            'PROMO_BASE' => $base,
            'PROMO_PRICE' => $new,
            'PROMO_WAS_MANUAL' => $inPromo ? (bool) ($before['PROMO_WAS_MANUAL'] ?? false) : ! empty($before['SPRICE_MANUAL']),
            'PROMO_START' => $startYmd,
            'PROMO_END' => $endTs,
            'PROMO_APPLIED_AT' => time(),
            'PROMO_SOURCE' => $source,
        ]);
        $dv->save();
        $this->mirrorLocal($sku, $offer, $new, $base, $new, $startYmd, gmdate('Y-m-d', $endTs));
        try {
            ChannelLivePriceSync::confirmAfterPush($this->channelKey(), $sku, $new);
        } catch (\Throwable $e) {
            // the stamp only drives the page badge
        }
    }

    /** Keep the local Best Buy price tables in step with what Best Buy now shows. */
    protected function mirrorLocal(string $sku, string $offer, float $price, float $original, ?float $discount, ?string $start, ?string $end): void
    {
        try {
            $want = array_values(array_unique(array_filter([$this->norm($sku), $this->norm($offer)])));
            if ($want === []) {
                return;
            }
            $ph = implode(',', array_fill(0, count($want), '?'));
            if (Schema::hasTable($this->priceTable())) {
                ($this->priceModel())::query()
                    ->where(function ($q) use ($ph, $want) {
                        $q->whereRaw('UPPER(TRIM(sku)) IN ('.$ph.')', $want)->orWhereRaw('UPPER(TRIM(offer_sku)) IN ('.$ph.')', $want);
                    })
                    ->update(['price' => $price, 'original_price' => $original, 'discount_price' => $discount, 'discount_start_date' => $start, 'discount_end_date' => $end]);
            }
            if (Schema::hasTable($this->productTable())) {
                ($this->productModel())::query()->whereRaw('UPPER(TRIM(sku)) IN ('.$ph.')', $want)->update(['price' => $price]);
            }
        } catch (\Throwable $e) {
            Log::warning('Best Buy local price mirror failed', ['sku' => $sku, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Promotions that are running now (any SKU with PROMO_PCT whose end time has not passed).
     *
     * @return list<array<string, mixed>>
     */
    public function active(bool $includeEnded = false): array
    {
        $out = [];
        $now = time();
        foreach (($this->viewModel())::query()->where('value', 'like', '%PROMO_PCT%')->get() as $dv) {
            $v = $this->valueOf($dv);
            if (! isset($v['PROMO_PCT'], $v['PROMO_BASE'])) {
                continue;
            }
            $end = isset($v['PROMO_END']) ? (int) $v['PROMO_END'] : null;
            $ended = $end !== null && $end > 0 && $end <= $now;
            if ($ended && ! $includeEnded) {
                continue;
            }
            $out[] = [
                'sku' => (string) $dv->sku,
                'pct' => (float) $v['PROMO_PCT'],
                'base' => (float) $v['PROMO_BASE'],
                'promo_price' => (float) ($v['PROMO_PRICE'] ?? 0),
                'end' => $end,
                'ended' => $ended,
                'applied_at' => (int) ($v['PROMO_APPLIED_AT'] ?? 0),
                'source' => (string) ($v['PROMO_SOURCE'] ?? 'manual'),
            ];
        }
        usort($out, fn ($a, $b) => strnatcasecmp($a['sku'], $b['sku']));

        return $out;
    }

    /** Best Buy already put the regular price back on its own: just clear our keys and the local mirror. */
    public function cleanupEnded(): int
    {
        $n = 0;
        foreach ($this->active(true) as $a) {
            if (! $a['ended']) {
                continue;
            }
            $dv = $this->findView($a['sku']);
            if (! $dv) {
                continue;
            }
            $v = $this->valueOf($dv);
            $pr = $this->priceRow($a['sku']);
            $this->mirrorLocal($a['sku'], $pr ? (string) $pr->offer_sku : $a['sku'], $a['base'], $a['base'], null, null, null);
            $wasManual = ! empty($v['PROMO_WAS_MANUAL']);
            $v['SPRICE'] = $a['base'];
            foreach (self::PROMO_KEYS as $k) {
                unset($v[$k]);
            }
            if (! $wasManual) {
                unset($v['SPRICE_MANUAL']);       // the rule jobs price this SKU again
            }
            $dv->value = $v;
            $dv->save();
            $n++;
        }

        return $n;
    }

    /**
     * Put the regular price back (and remove the discount) for these SKUs.
     *
     * @param  list<string>  $skus
     * @param  array<string, float>  $baseOverride  normalised SKU => regular price to put back (default: the remembered PROMO_BASE)
     * @return array{success: bool, message: string, removed: int, failed: int, results: list<array<string, mixed>>}
     */
    public function remove(array $skus, ?string $user = null, array $baseOverride = []): array
    {
        @set_time_limit(0);
        $results = [];
        $removed = 0;
        $failed = 0;
        $csv = self::CSV_HEADER;
        $todo = [];
        foreach ($skus as $input) {
            $dv = $this->findView(trim($input));
            $v = $this->valueOf($dv);
            if (! $dv || ! isset($v['PROMO_PCT'], $v['PROMO_BASE'])) {
                $results[] = ['sku' => $input, 'status' => 'skipped', 'message' => 'No promotion on this SKU'];

                continue;
            }
            $sku = (string) $dv->sku;
            $pr = $this->priceRow($sku);
            $offer = $pr ? (string) ($pr->offer_sku ?: $pr->sku) : $sku;
            $base = round((float) ($baseOverride[$this->norm($sku)] ?? $v['PROMO_BASE']), 2);
            $csv .= self::csvLine($offer, $base, null, null, null);
            $todo[$offer] = ['sku' => $sku, 'dv' => $dv, 'v' => $v, 'base' => $base];
        }
        if ($todo !== []) {
            $res = $this->api()->pushPricingCsv($csv);
            $failedUp = array_change_key_case($res['failed'], CASE_UPPER);
            foreach ($todo as $offer => $t) {
                $err = $failedUp[strtoupper(trim($offer))] ?? (! $res['success'] ? $res['message'] : null);
                if ($err !== null) {
                    $failed++;
                    $results[] = ['sku' => $t['sku'], 'status' => 'failed', 'message' => $err];
                    Log::warning('Promotions Best Buy remove failed', ['sku' => $t['sku'], 'error' => $err]);

                    continue;
                }
                $after = $t['v'];
                $after['SPRICE'] = $t['base'];
                foreach (self::PROMO_KEYS as $k) {
                    unset($after[$k]);
                }
                if (empty($t['v']['PROMO_WAS_MANUAL'])) {
                    unset($after['SPRICE_MANUAL']);       // the rule jobs price this SKU again
                }
                $t['dv']->value = $after;
                $t['dv']->save();
                $this->mirrorLocal($t['sku'], $offer, $t['base'], $t['base'], null, null, null);
                $removed++;
                $results[] = ['sku' => $t['sku'], 'status' => 'ok', 'message' => 'Regular price '.number_format($t['base'], 2).' restored on Best Buy'];
                Log::info('Promotions Best Buy remove', ['sku' => $t['sku'], 'base' => $t['base'], 'user' => $user]);
            }
        }

        return [
            'success' => $removed > 0,
            'message' => $removed.' promotion(s) removed'.($failed ? ', '.$failed.' failed' : '').'.',
            'removed' => $removed,
            'failed' => $failed,
            'results' => $results,
        ];
    }

    /**
     * Forget our promotion on these SKUs WITHOUT sending anything (somebody changed or removed the discount on the
     * marketplace, so there is nothing of ours left to take off). The rule jobs price the SKU again.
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
            $wasManual = ! empty($v['PROMO_WAS_MANUAL']);
            foreach (self::PROMO_KEYS as $k) {
                unset($v[$k]);
            }
            if (! $wasManual) {
                unset($v['SPRICE_MANUAL']);
            }
            $dv->value = $v;
            $dv->save();
            $n++;
        }

        return $n;
    }

    /** What the 0 Sold automation needs to know about this channel. */
    public function channelInfo(): array
    {
        return ['key' => $this->channelKey(), 'label' => $this->label(), 'marketplace' => $this->marketplaceName(), 'take_home' => $this->takeHome()];
    }

    public function normalizedSku(string $sku): string
    {
        return $this->norm($sku);
    }

    /**
     * For BestBuyApiService::updatePrice: a plain price file would delete a running discount. When this SKU has one of our
     * running promotions, return the discount columns for the NEW regular price (same %, same dates) and refresh the keys.
     *
     * @return array{discount: float, start: string, end: string}|null
     */
    public function discountForRegularPrice(string $sku, float $newRegular): ?array
    {
        $dv = $this->findView($sku);
        $v = $this->valueOf($dv);
        if (! $dv || ! isset($v['PROMO_PCT'], $v['PROMO_BASE'], $v['PROMO_END'], $v['PROMO_START'])) {
            return null;
        }
        if ((int) $v['PROMO_END'] <= time()) {
            return null;
        }
        $discount = round($newRegular * (1 - (float) $v['PROMO_PCT'] / 100), 2);
        if (! ($discount >= 0.01) || ! ($discount < $newRegular)) {
            return null;
        }
        $v['PROMO_BASE'] = round($newRegular, 2);
        $v['PROMO_PRICE'] = $discount;
        $v['SPRICE'] = $discount;
        $dv->value = $v;
        $dv->save();

        return ['discount' => $discount, 'start' => (string) $v['PROMO_START'], 'end' => gmdate('Y-m-d', (int) $v['PROMO_END'])];
    }
}
