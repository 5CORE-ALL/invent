<?php

namespace App\Services;

use App\Models\MarketplacePercentage;
use App\Models\NeweggDataView;
use App\Models\NeweggPricing;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Support\NeweggPromoGuard;
use App\Support\NeweggPromoStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Newegg.com percentage-off promotion (slab promo).
 *
 * LIVE SUBMISSION IS DISABLED (config/newegg_promotion.php, App\Support\NeweggPromoGuard): ITEM_PROMOTION_DATA is only a
 * deal request for Newegg's promotion team, and Newegg's documented API gives no way to apply a promotion or read its status.
 * plan() (dry run) still works; apply()/remove()/cleanupEnded() do nothing while the guard is off. The text below describes
 * the original design, which assumed an accepted feed meant a live promotion. That assumption is wrong.
 *
 * Newegg's time-boxed promotional price is the ITEM_PROMOTION_DATA feed: every item gets
 *   PromoSellingPrice = BASE × (1 − pct/100)   between PromoStartDate and PromoEndDate
 * and Newegg goes back to the regular SellingPrice when the end date passes. The regular price is not touched
 * (the Sprc Dil jobs keep pricing it). It is NOT a promo/coupon code.
 *
 * The feed is asynchronous: it is sent in chunks, then its status/result is polled (NeweggApiService::submitItemPromotionsAndWait).
 * An item is stored as promoted only when Newegg's result has no error for it; errors that name an item's part number fail
 * that item, an error count Newegg does not attribute to an item fails the rest of the chunk (so a re-run repeats it).
 *
 * Apply  : promo feed rows for the SKUs that pass the checks (live offer, stock, LP, price not below cost, not below MAP,
 *          no promotion nobody here created). PROMO_* keys go on newegg_data_views.value.
 * Remove : Newegg has no cancel call; a running promotion is shortened to end today by re-sending it with an end date of today.
 *          If Newegg refuses, the promotion simply runs to its end date.
 * Ended  : cleanupEnded() clears the keys of promotions whose end date passed (Newegg already reverted the price).
 *
 * Keys on newegg_data_views.value: PROMO_PCT, PROMO_BASE, PROMO_PRICE, PROMO_START (Y-m-d), PROMO_END (unix),
 * PROMO_APPLIED_AT (unix), PROMO_SOURCE, PROMO_REQUEST_ID, PROMO_CANCELLED.
 */
class NeweggPromotionService
{
    /** Items per promo feed. */
    public const CHUNK = 200;

    /** How long a promotion runs when no end time is given. */
    public const DEFAULT_DAYS = 14;

    protected const PROMO_KEYS = ['PROMO_PCT', 'PROMO_BASE', 'PROMO_PRICE', 'PROMO_START', 'PROMO_END', 'PROMO_APPLIED_AT', 'PROMO_SOURCE', 'PROMO_REQUEST_ID', 'PROMO_CANCELLED'];

    public function __construct(protected NeweggApiService $newegg)
    {
    }

    protected function norm(string $sku): string
    {
        $sku = str_replace(["\xC2\xA0", "\xE2\x80\xAF", "\xA0"], ' ', trim($sku));

        return strtoupper(trim(preg_replace('/\s+/u', ' ', $sku)));
    }

    protected function takeHome(): float
    {
        $m = MarketplacePercentage::query()->where('marketplace', 'Neweggb2c')->first();
        if (! $m || $m->percentage === null || $m->percentage === '') {
            return 1.0;
        }

        return (float) $m->percentage / 100;
    }

    /** @return array<string, mixed> */
    protected function valueOf(?NeweggDataView $dv): array
    {
        if (! $dv) {
            return [];
        }

        return is_array($dv->value) ? $dv->value : (json_decode((string) $dv->value, true) ?: []);
    }

    protected function findView(string $sku): ?NeweggDataView
    {
        $hit = NeweggDataView::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->first();
        if ($hit) {
            return $hit;
        }
        $want = $this->norm($sku);
        foreach (NeweggDataView::query()->get() as $v) {
            if ($this->norm((string) $v->sku) === $want) {
                return $v;
            }
        }

        return null;
    }

    /** @var array<string, NeweggPricing>|null */
    protected ?array $priceByNorm = null;

    protected function priceRow(string $sku): ?NeweggPricing
    {
        if ($this->priceByNorm === null) {
            $this->priceByNorm = [];
            foreach (NeweggPricing::query()->where('country_code', 'USA')->get() as $r) {
                $n = $this->norm((string) $r->seller_part_number);
                if ($n !== '' && ! isset($this->priceByNorm[$n])) {
                    $this->priceByNorm[$n] = $r;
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

    /** A promotion on Newegg that nobody here created ("0" = none; "1,2" etc. = types running). */
    protected function hasForeignPromotion(NeweggPricing $pr, bool $inPromo): bool
    {
        $on = trim((string) $pr->on_promotion);

        return ! $inPromo && $on !== '' && $on !== '0';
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
                'offer_sku' => null, 'item_number' => null, 'cost' => null, 'margin' => null, 'inv' => null, 'in_promo' => false, 'promo_pct' => null,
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
            $live = $pr ? (float) ($pr->selling_price ?? 0) : 0.0;
            $base = $inPromo ? (float) $val['PROMO_BASE'] : $live;
            $new = round($base * (1 - $pct / 100), 2);
            $totalCost = $cost['lp'] + $cost['ship'];
            $margin = $cost['lp'] > 0 ? round($new * $takeHome - $totalCost, 2) : null;
            $map = $pr ? (float) ($pr->map ?? 0) : 0.0;

            $row['live'] = $live ?: null;
            $row['base'] = $base ?: null;
            $row['new_price'] = $base > 0 ? $new : null;
            $row['offer_sku'] = $pr ? (string) $pr->seller_part_number : null;
            $row['item_number'] = $pr ? (string) ($pr->newegg_item_number ?? '') : null;
            $row['cost'] = $cost['lp'] > 0 ? round($totalCost, 2) : null;
            $row['margin'] = $margin;
            $row['inv'] = (int) $stock;
            $row['in_promo'] = $inPromo;
            $row['promo_pct'] = $inPromo ? (float) $val['PROMO_PCT'] : null;

            if (! $pr) {
                $row['reason'] = 'SKU not found on Newegg (sync Newegg prices first)';
            } elseif (! (int) $pr->active) {
                $row['reason'] = 'Not an active offer on Newegg';
            } elseif ($this->hasForeignPromotion($pr, $inPromo)) {
                $row['reason'] = 'Already has a Newegg promotion set outside this tool';
            } elseif (! ($base > 0)) {
                $row['reason'] = 'No live price';
            } elseif (! ($cost['lp'] > 0)) {
                $row['reason'] = 'No LP (cost) in Product Master';
            } elseif (! ($stock > 0)) {
                $row['reason'] = 'Out of stock';
            } elseif (! ($new >= 0.01) || ! ($new < $base)) {
                $row['reason'] = 'Price too low';
            } elseif ($map > 0 && $new < $map) {
                $row['reason'] = 'Below MAP ('.number_format($map, 2).')';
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
     * Send promo feeds for these rows and work out, per row, whether Newegg accepted it.
     *
     * @param  list<array<string, mixed>>  $feedRows  seller_part_number, promo_price, start_date, end_date, ...
     * @return array<string, string|null>  upper(seller part number) => error message, or null when accepted
     */
    protected function sendFeed(array $feedRows, string &$requestId): array
    {
        if (! NeweggPromoGuard::enabled()) {          // backstop; apply()/remove() already stop earlier
            $msg = NeweggPromoGuard::logBlocked('NeweggPromotionService::sendFeed', ['rows' => count($feedRows)]);
            $out = [];
            foreach ($feedRows as $r) {
                $out[strtoupper(trim((string) $r['seller_part_number']))] = $msg;
            }

            return $out;
        }
        $res = $this->newegg->submitItemPromotionsAndWait($feedRows);
        $requestId = (string) ($res['request_id'] ?? '');
        $out = [];
        $names = array_map(static fn ($r) => (string) $r['seller_part_number'], $feedRows);

        $hard = null;
        $status = strtoupper((string) ($res['status'] ?? ''));
        $final = ['FINISHED', 'COMPLETED', 'SUCCESS', 'CANCELLED', 'CANCELED', 'FAILED', 'FAILURE', 'ABORTED'];
        if ($requestId === '') {
            $hard = (string) ($res['message'] ?: 'Newegg refused the promotion feed.');
        } elseif (! in_array($status, $final, true)) {
            $hard = 'Newegg is still processing the feed (RequestId '.$requestId.', status '.($status ?: 'unknown').') — not stored, check Seller Portal before re-running';
        } elseif (! in_array($status, ['FINISHED', 'COMPLETED', 'SUCCESS'], true) && ($res['errors'] ?? []) === [] && (int) ($res['error_count'] ?? 0) === 0) {
            $hard = 'Newegg feed '.$status.': '.((string) ($res['message'] ?: 'no reason given')).' (RequestId '.$requestId.')';
        }
        if ($hard !== null) {
            foreach ($names as $n) {
                $out[strtoupper(trim($n))] = $hard;
            }

            return $out;
        }

        $errors = (array) ($res['errors'] ?? []);
        $errorCount = max((int) ($res['error_count'] ?? 0), count($errors) > 0 ? 1 : 0);
        $identified = [];
        foreach ($names as $n) {
            foreach ($errors as $e) {
                if (stripos((string) $e, $n) !== false) {
                    $identified[strtoupper(trim($n))] = (string) $e;

                    break;
                }
            }
        }
        $unattributed = $errorCount > count($identified);
        foreach ($names as $n) {
            $k = strtoupper(trim($n));
            if (isset($identified[$k])) {
                $out[$k] = $identified[$k];
            } elseif ($unattributed) {
                $out[$k] = 'Newegg reported '.$errorCount.' error(s) for this feed that name no item: '.mb_substr(implode(' | ', $errors), 0, 300);
            } else {
                $out[$k] = null;
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $skus
     * @return array{success: bool, message: string, applied: int, failed: int, results: list<array<string, mixed>>}
     */
    public function apply(array $skus, float $pct, ?int $endTs, bool $allowBelowCost, ?string $user = null, string $source = 'manual'): array
    {
        if (! NeweggPromoGuard::enabled()) {
            return $this->blockedResult('NeweggPromotionService::apply', $skus, ['pct' => $pct, 'source' => $source, 'user' => $user]);
        }
        @set_time_limit(0);
        $takeHome = $this->takeHome();
        $plan = $this->plan($skus, $pct, $allowBelowCost);
        $endTs ??= strtotime('today +'.self::DEFAULT_DAYS.' days 23:59:59 UTC');
        // Newegg refuses a start date less than 2 hours ahead and reads the date as US Pacific midnight:
        // start on the next Pacific day, or the one after when less than 3 hours of today are left.
        $pacific = new \DateTimeImmutable('now', new \DateTimeZone('America/Los_Angeles'));
        $nextMidnight = $pacific->modify('tomorrow');
        $startDay = ($nextMidnight->getTimestamp() - $pacific->getTimestamp()) >= 3 * 3600 ? $nextMidnight : $nextMidnight->modify('+1 day');
        $startYmd = $startDay->format('Y-m-d');
        $endYmd = gmdate('Y-m-d', $endTs);
        $results = [];
        $ready = [];
        foreach ($plan as $r) {
            if ($r['status'] !== 'ready') {
                $results[] = ['sku' => $r['sku'], 'status' => 'skipped', 'message' => $r['reason']];
            } else {
                $ready[] = $r;
            }
        }
        $applied = 0;
        $failed = 0;
        foreach (array_chunk($ready, self::CHUNK) as $chunk) {
            $feed = [];
            foreach ($chunk as $r) {
                // The base price is read live: the stored one can be a few hours old.
                $live = $this->newegg->readLiveSellingPrice((string) $r['offer_sku']);
                if ($live !== null && ! $r['in_promo'] && abs($live - (float) $r['base']) > 0.004) {
                    $r['base'] = $live;
                    $r['new_price'] = round($live * (1 - $pct / 100), 2);
                }
                $feed[] = [
                    'seller_part_number' => (string) $r['offer_sku'],
                    'newegg_item_number' => (string) ($r['item_number'] ?? ''),
                    'promo_price' => (float) $r['new_price'],
                    'start_date' => $startYmd,
                    'end_date' => $endYmd,
                    'free_shipping' => false,
                    'inventory_locked' => false,
                    'note' => 'Slab promo '.rtrim(rtrim(number_format($pct, 2), '0'), '.').'%',
                    '_plan' => $r,
                ];
            }
            $requestId = '';
            $outcome = $this->sendFeed(array_map(static fn ($f) => array_diff_key($f, ['_plan' => 1]), $feed), $requestId);
            foreach ($feed as $f) {
                $r = $f['_plan'];
                $k = strtoupper(trim((string) $r['offer_sku']));
                $err = array_key_exists($k, $outcome) ? $outcome[$k] : 'No result for this item';
                if ($err !== null) {
                    $failed++;
                    $results[] = ['sku' => $r['sku'], 'status' => 'failed', 'message' => $err];
                    Log::warning('Promotions Newegg apply failed', ['sku' => $r['sku'], 'pct' => $pct, 'error' => $err, 'request' => $requestId]);

                    continue;
                }
                $this->storeApplied((string) $r['sku'], $pct, (float) $r['base'], (float) $f['promo_price'], $startYmd, $endTs, $source, $requestId);
                $applied++;
                $results[] = [
                    'sku' => $r['sku'], 'status' => 'ok', 'price' => $f['promo_price'], 'base' => $r['base'],
                    'message' => 'Promo price '.number_format((float) $f['promo_price'], 2).' (regular '.number_format((float) $r['base'], 2).') until '.$endYmd,
                ];
                Log::info('Promotions Newegg apply', ['sku' => $r['sku'], 'pct' => $pct, 'base' => $r['base'], 'price' => $f['promo_price'], 'end' => $endYmd, 'request' => $requestId, 'user' => $user]);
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
     * Result of an apply/remove stopped by the guard: nothing is sent, nothing is stored, every SKU is reported as blocked.
     *
     * @param  list<string>  $skus
     * @param  array<string, mixed>  $context
     * @return array{success: false, blocked: true, message: string, applied: 0, removed: 0, failed: 0, results: list<array<string, mixed>>}
     */
    protected function blockedResult(string $entryPoint, array $skus, array $context): array
    {
        $msg = NeweggPromoGuard::logBlocked($entryPoint, ['skus' => count($skus)] + $context);

        return [
            'success' => false,
            'blocked' => true,
            'message' => $msg,
            'applied' => 0,
            'removed' => 0,
            'failed' => 0,
            'results' => array_map(static fn ($s) => ['sku' => (string) $s, 'status' => 'blocked', 'message' => $msg], array_values($skus)),
        ];
    }

    protected function storeApplied(string $sku, float $pct, float $base, float $new, string $startYmd, int $endTs, string $source, string $requestId): void
    {
        $dv = $this->findView($sku) ?? new NeweggDataView(['sku' => $sku]);
        $before = $this->valueOf($dv);
        unset($before['PROMO_CANCELLED']);
        $dv->value = array_merge($before, [
            'PROMO_PCT' => $pct,
            'PROMO_BASE' => $base,
            'PROMO_PRICE' => $new,
            'PROMO_START' => $startYmd,
            'PROMO_END' => $endTs,
            'PROMO_APPLIED_AT' => time(),
            'PROMO_SOURCE' => $source,
            'PROMO_REQUEST_ID' => $requestId,
        ]);
        $dv->save();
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
        foreach (NeweggDataView::query()->where('value', 'like', '%PROMO_PCT%')->get() as $dv) {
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
                'cancelled' => ! empty($v['PROMO_CANCELLED']),
                'applied_at' => (int) ($v['PROMO_APPLIED_AT'] ?? 0),
                'source' => (string) ($v['PROMO_SOURCE'] ?? 'manual'),
                // "applied_at" is when the feed was accepted. It does not mean the promotion is live (see NeweggPromoStatus).
                'status' => NeweggPromoStatus::fromValue($v),
                'status_label' => NeweggPromoStatus::label(NeweggPromoStatus::fromValue($v)),
            ];
        }
        usort($out, fn ($a, $b) => strnatcasecmp($a['sku'], $b['sku']));

        return $out;
    }

    /**
     * Records per honest status (read only), for the Progress column on /promotions.
     *
     * @return list<array{key: string, label: string, count: int}>
     */
    public function statusSummary(): array
    {
        $values = [];
        foreach (NeweggDataView::query()->where('value', 'like', '%PROMO_PCT%')->get() as $dv) {
            $values[] = $this->valueOf($dv);
        }

        return NeweggPromoStatus::summarize($values);
    }

    /**
     * Newegg already put the regular price back on its own: clear our keys.
     * Disabled together with submissions so that no promotion history is deleted while Newegg promotions are unsupported.
     */
    public function cleanupEnded(): int
    {
        if (! NeweggPromoGuard::enabled()) {
            return 0;
        }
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
            foreach (self::PROMO_KEYS as $k) {
                unset($v[$k]);
            }
            $dv->value = $v;
            $dv->save();
            $n++;
        }

        return $n;
    }

    /**
     * Shorten these SKUs' running promotions to end today (Newegg has no cancel call).
     *
     * @param  list<string>  $skus
     * @return array{success: bool, message: string, removed: int, failed: int, results: list<array<string, mixed>>}
     */
    public function remove(array $skus, ?string $user = null): array
    {
        if (! NeweggPromoGuard::enabled()) {
            return $this->blockedResult('NeweggPromotionService::remove', $skus, ['user' => $user]);
        }
        @set_time_limit(0);
        $results = [];
        $removed = 0;
        $failed = 0;
        $todayEnd = strtotime('today 23:59:59 UTC');
        $todo = [];
        $feed = [];
        foreach ($skus as $input) {
            $dv = $this->findView(trim($input));
            $v = $this->valueOf($dv);
            if (! $dv || ! isset($v['PROMO_PCT'], $v['PROMO_BASE'])) {
                $results[] = ['sku' => $input, 'status' => 'skipped', 'message' => 'No promotion on this SKU'];

                continue;
            }
            if (! empty($v['PROMO_CANCELLED']) || (int) ($v['PROMO_END'] ?? 0) <= $todayEnd) {
                $results[] = ['sku' => $input, 'status' => 'skipped', 'message' => 'Promotion already ends today or earlier'];

                continue;
            }
            $sku = (string) $dv->sku;
            $pr = $this->priceRow($sku);
            if (! $pr || trim((string) $v['PROMO_START']) === '' || strtotime((string) $v['PROMO_START']) >= strtotime(gmdate('Y-m-d'))) {
                // Started today: Newegg needs an end date after the start date, so it cannot be shortened — it runs to its end date.
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'Cannot shorten a promotion that started today; it ends '.gmdate('Y-m-d', (int) ($v['PROMO_END'] ?? 0))];

                continue;
            }
            $spn = (string) $pr->seller_part_number;
            $feed[] = [
                'seller_part_number' => $spn,
                'newegg_item_number' => (string) ($pr->newegg_item_number ?? ''),
                'promo_price' => (float) $v['PROMO_PRICE'],
                'start_date' => (string) $v['PROMO_START'],
                'end_date' => gmdate('Y-m-d'),
                'free_shipping' => false,
                'inventory_locked' => false,
                'note' => 'Slab promo ended',
            ];
            $todo[strtoupper(trim($spn))] = ['sku' => $sku, 'dv' => $dv, 'v' => $v];
        }
        foreach (array_chunk($feed, self::CHUNK) as $chunk) {
            $requestId = '';
            $outcome = $this->sendFeed($chunk, $requestId);
            foreach ($chunk as $f) {
                $k = strtoupper(trim((string) $f['seller_part_number']));
                $t = $todo[$k];
                $err = array_key_exists($k, $outcome) ? $outcome[$k] : 'No result for this item';
                if ($err !== null) {
                    $failed++;
                    $results[] = ['sku' => $t['sku'], 'status' => 'failed', 'message' => $err];
                    Log::warning('Promotions Newegg remove failed', ['sku' => $t['sku'], 'error' => $err]);

                    continue;
                }
                $after = $t['v'];
                $after['PROMO_END'] = $todayEnd;
                $after['PROMO_CANCELLED'] = true;
                $t['dv']->value = $after;
                $t['dv']->save();
                $removed++;
                $results[] = ['sku' => $t['sku'], 'status' => 'ok', 'message' => 'Promotion shortened to end today; the regular price returns tomorrow'];
                Log::info('Promotions Newegg remove', ['sku' => $t['sku'], 'user' => $user, 'request' => $requestId]);
            }
        }

        return [
            'success' => $removed > 0,
            'message' => $removed.' promotion(s) ended'.($failed ? ', '.$failed.' failed' : '').'.',
            'removed' => $removed,
            'failed' => $failed,
            'results' => $results,
        ];
    }
}
