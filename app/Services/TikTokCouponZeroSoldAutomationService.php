<?php

namespace App\Services;

use App\Support\TikTokCouponZeroSoldAutomation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 0 Sold COUPON automation for TikTok 1 / TikTok 2: a real TikTok voucher (REGULAR, all buyers, SPECIFIC_PRODUCTS) that holds the
 * products with no sale in 30 days.
 *
 *   TT L30 = 0, INV > 0   -> the product is on our "Zero sold coupon" voucher (buyers see it in the shop and claim it)
 *   TT L30 >= 1, INV <= 0 -> the product is taken off it
 *
 * It reuses the sales logic of the price-cut automation (TikTokZeroSoldAutomationService): the pricing page rows, the product ids,
 * the stored orders plus a live read of the recent orders, and the same "nothing is ADDED when the sales data is stale" rule.
 * What is different:
 *  - the unit is the PRODUCT (a TikTok voucher cannot target one SKU). A product is 0 sold only when every one of its SKUs is;
 *  - the voucher's product list is replaced as a whole on every change (TikTok's Update Coupon takes the complete list);
 *  - a voucher's discount, minimum spend and claim window cannot change once it runs, so a new % applies to the NEXT voucher,
 *    which is created (starting when the last one ends) when the current one has little time left;
 *  - a voucher holds at most 1000 products; a voucher with nothing left on it is deactivated, and a new one is created when a
 *    product qualifies again;
 *  - a product that is in a price-cut activity (DIRECT_DISCOUNT / FIXED_PRICE / FLASHSALE, ours or anyone's) is never put on the
 *    voucher, so the two discounts never stack. It is also taken off if it ends up in one;
 *  - vouchers made by hand in Seller Center are never touched: only titles that start with TITLE_PREFIX are ours.
 */
class TikTokCouponZeroSoldAutomationService extends TikTokZeroSoldAutomationService
{
    public const TITLE_PREFIX = 'Zero sold coupon';

    /** Activity types that lower the price. A voucher on top of one of these would stack. */
    public const PRICE_CUT_TYPES = ['DIRECT_DISCOUNT', 'FIXED_PRICE', 'FLASHSALE'];

    /** Voucher states that are still live or scheduled (the others are over). */
    public const LIVE_STATES = ['NOT_START', 'ONGOING'];

    // ---------------------------------------------------------------------------------------------------------------
    //  Seams (overridden by tests)
    // ---------------------------------------------------------------------------------------------------------------

    /** @return array{enabled: bool, pct: int, scope: string, selected_skus: list<string>} */
    protected function settings(): array
    {
        return TikTokCouponZeroSoldAutomation::get($this->channel());
    }

    protected function pct(): float
    {
        return (float) TikTokCouponZeroSoldAutomation::clampPct($this->settings()['pct'] ?? config('tiktok_coupon_zero_sold_automation.discount_pct', 5));
    }

    /** @param  array<string, mixed>  $data */
    protected function persistLastRun(array $data): void
    {
        try {
            TikTokCouponZeroSoldAutomation::saveLastRun($this->channel(), $data);
        } catch (Throwable $e) {
            Log::warning('[TikTok coupon 0-sold] last run not saved', ['error' => $e->getMessage()]);
        }
    }

    /** @param  list<string>  $skus */
    protected function persistMembers(float $pct, array $skus): void
    {
        try {
            TikTokCouponZeroSoldAutomation::saveMembers($this->channel(), $pct, $skus);
        } catch (Throwable $e) {
            Log::warning('[TikTok coupon 0-sold] members not saved', ['error' => $e->getMessage()]);
        }
    }

    /** SKUs on the voucher (and its %) once the last run's writes all went through. Null = unknown, keep what is saved. */
    private ?array $membership = null;

    /**
     * Our vouchers that are running or scheduled, oldest claim window first, each with its full configuration.
     * Throws when TikTok cannot be read, so a run never plans from a guess.
     *
     * @return list<array{id: string, title: string, status: string, start: int, end: int, product_ids: list<string>, cfg: array<string, mixed>}>
     */
    protected function managedVouchers(): array
    {
        $list = $this->api()->searchCoupons();
        if (empty($list['success'])) {
            throw new \RuntimeException($this->label().' coupon list: '.($list['message'] ?? 'request failed'));
        }
        $out = [];
        foreach ((array) $list['coupons'] as $c) {
            $title = (string) ($c['title'] ?? '');
            if (! str_starts_with($title, self::TITLE_PREFIX) || ! in_array((string) ($c['status'] ?? ''), self::LIVE_STATES, true)) {
                continue;
            }
            $id = (string) ($c['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $full = $this->api()->getCoupon($id);
            if (empty($full['success'])) {
                throw new \RuntimeException($this->label().' could not read coupon '.$id.': '.($full['message'] ?? 'request failed'));
            }
            $cfg = (array) $full['coupon'];
            $out[] = [
                'id' => $id,
                'title' => $title,
                'status' => (string) ($cfg['status'] ?? $c['status']),
                'start' => (int) ($cfg['claim_duration']['start_time'] ?? $c['claim_duration']['start_time'] ?? 0),
                'end' => (int) ($cfg['claim_duration']['end_time'] ?? $c['claim_duration']['end_time'] ?? 0),
                'product_ids' => array_values(array_map('strval', (array) ($cfg['product_ids'] ?? []))),
                'cfg' => $cfg,
            ];
        }
        usort($out, static fn ($a, $b) => $a['start'] <=> $b['start']);

        return $out;
    }

    /**
     * Product ids that are in a running or scheduled price-cut activity (anyone's). Throws when TikTok cannot be read.
     *
     * @return array<string, true>
     */
    protected function priceCutProductIds(): array
    {
        $ids = [];
        $seen = [];
        foreach (['ONGOING', 'NOT_START'] as $status) {
            $res = $this->api()->searchActivities(null, $status);
            if (empty($res['success'])) {
                throw new \RuntimeException($this->label().' promotion API: '.($res['message'] ?? 'request failed'));
            }
            foreach ((array) ($res['activities'] ?? []) as $a) {
                $type = strtoupper((string) ($a['activity_type'] ?? ''));
                $id = (string) ($a['id'] ?? $a['activity_id'] ?? '');
                if ($id === '' || isset($seen[$id]) || ! in_array($type, self::PRICE_CUT_TYPES, true)) {
                    continue;
                }
                $seen[$id] = true;
                $full = $this->api()->getActivity($id);
                if (empty($full['success'])) {
                    throw new \RuntimeException($this->label().' could not read activity '.$id.': '.($full['message'] ?? 'request failed'));
                }
                foreach ((array) ($full['data']['products'] ?? []) as $p) {
                    $pid = (string) ($p['id'] ?? '');
                    if ($pid !== '') {
                        $ids[$pid] = true;
                    }
                }
            }
        }

        return $ids;
    }

    // ---------------------------------------------------------------------------------------------------------------
    //  Bodies
    // ---------------------------------------------------------------------------------------------------------------

    /** Minimum spend (whole dollars) that keeps the saving above TikTok's minimum for this %. */
    public static function minSpendFor(float $pct): int
    {
        $saving = (float) config('tiktok_coupon_zero_sold_automation.min_saving', 0.5);
        $floor = (int) config('tiktok_coupon_zero_sold_automation.min_spend_floor', 10);

        return max($floor, (int) ceil($saving / max(0.01, $pct / 100) - 1e-9));
    }

    /**
     * @param  list<string>  $productIds
     * @return array<string, mixed>
     */
    public function newVoucherBody(array $productIds, int $startTs, ?float $pct = null): array
    {
        $pct ??= $this->pct();
        $cfg = (array) config('tiktok_coupon_zero_sold_automation');
        $pctText = rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.');

        return [
            'title' => self::TITLE_PREFIX.' '.date('ymd-His', $startTs),
            'display_type' => 'REGULAR',
            'target_buyer_segment' => 'ALL',
            'product_scope' => 'SPECIFIC_PRODUCTS',
            'product_ids' => array_values($productIds),
            'discount' => ['type' => 'PERCENT_OFF', 'percentage' => $pctText],
            'threshold' => ['type' => 'MIN_SPEND', 'min_spend' => ['amount' => (string) self::minSpendFor($pct), 'currency' => (string) ($cfg['currency'] ?? 'USD')]],
            'claim_duration' => ['start_time' => $startTs, 'end_time' => $startTs + max(1, (int) ($cfg['claim_days'] ?? 30)) * 86400],
            'redemption_duration' => ['type' => 'RELATIVE', 'relative_time' => max(1, (int) ($cfg['redeem_days'] ?? 30))],
            'usage_limits' => [
                'total_claim_limit' => max(1, (int) ($cfg['total_claim_limit'] ?? 5000)),
                'single_buyer_claim_limit' => max(1, (int) ($cfg['single_buyer_claim_limit'] ?? 1)),
            ],
        ];
    }

    /**
     * The complete configuration Update Coupon wants: everything the voucher has now (nothing is changed but the product list).
     *
     * @param  array<string, mixed>  $cfg  Get Coupon's `coupon`
     * @param  list<string>  $productIds
     * @return array<string, mixed>
     */
    public function updateBody(array $cfg, array $productIds): array
    {
        $currency = (string) config('tiktok_coupon_zero_sold_automation.currency', 'USD');
        $fixMoney = static function ($m) use ($currency) {
            if (is_array($m) && isset($m['amount'])) {
                $m['currency'] = $currency;
            }

            return $m;
        };
        $discount = (array) ($cfg['discount'] ?? []);
        foreach (['max_discount', 'reduction_amount'] as $k) {
            if (isset($discount[$k])) {
                $discount[$k] = $fixMoney($discount[$k]);
            }
        }
        $threshold = (array) ($cfg['threshold'] ?? []);
        if (isset($threshold['min_spend'])) {
            $threshold['min_spend'] = $fixMoney($threshold['min_spend']);
        }

        return [
            'title' => (string) ($cfg['title'] ?? ''),
            'display_type' => (string) ($cfg['display_type'] ?? 'REGULAR'),
            'target_buyer_segment' => (string) ($cfg['target_buyer_segment'] ?? 'ALL'),
            'product_scope' => 'SPECIFIC_PRODUCTS',
            'product_ids' => array_values($productIds),
            'discount' => $discount,
            'threshold' => $threshold,
            'claim_duration' => (array) ($cfg['claim_duration'] ?? []),
            'redemption_duration' => (array) ($cfg['redemption_duration'] ?? []),
            'usage_limits' => (array) ($cfg['usage_limits'] ?? []),
            // Update insists on this for US REGULAR vouchers aimed at ALL buyers (Get does not return it).
            // We chain successors ourselves, so TikTok must not renew on its own.
            'auto_renewal' => ['enabled' => (bool) ($cfg['auto_renewal']['enabled'] ?? false)],
        ];
    }

    // ---------------------------------------------------------------------------------------------------------------
    //  Run
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * @param  (callable(string): void)|null  $say
     * @return array<string, mixed>
     */
    public function run(bool $dryRun = false, bool $removalsOnly = false, ?int $max = null, ?callable $say = null): array
    {
        $stats = [
            'channel' => $this->channel(), 'mode' => 'coupon', 'status' => 'ok', 'dry_run' => $dryRun, 'removals_only' => $removalsOnly,
            'started_at' => now()->toIso8601String(), 'finished_at' => null,
            'rows' => 0, 'products' => 0, 'eligible' => 0, 'zero_sold_total' => 0, 'in_sync' => 0, 'enrolled' => 0, 'removed' => 0, 'failed' => 0,
            'to_enrol' => 0, 'to_remove' => 0, 'deferred' => 0,
            'skipped_price_cut' => 0, 'skipped_no_listing' => 0, 'skipped_no_stock' => 0, 'skipped_no_price' => 0, 'skipped_below_cost' => 0,
            'orphans' => 0, 'vouchers' => 0, 'voucher_ids' => [], 'created' => 0, 'updated' => 0, 'deactivated' => 0,
            'additions_blocked' => null, 'probe_orders' => 0, 'order_data_age_hours' => null,
            'planned' => [], 'errors' => [], 'message' => '',
        ];
        $say ??= static function (string $m): void {};

        if (! $dryRun && ! $this->isEnabled()) {
            $stats['status'] = 'skipped';
            $stats['message'] = '0 Sold Coupon automation is OFF for '.$this->channel().'.';
            $say($this->label().': '.$stats['message']);

            return $stats;
        }

        $lock = Cache::lock('tiktok-coupon-zero-sold:run:'.$this->channel().($dryRun ? ':dry' : ''), max(60, (int) config('tiktok_coupon_zero_sold_automation.lock_seconds', 600)));
        if (! $lock->get()) {
            $stats['status'] = 'locked';
            $stats['message'] = 'another run is still working on '.$this->channel();
            $say($this->label().': '.$stats['message']);

            return $stats;
        }

        $this->membership = null;
        try {
            $this->execute2($stats, $dryRun, $removalsOnly, $max);
            if (! $dryRun && $this->membership !== null) {
                $this->persistMembers((float) $this->membership['pct'], $this->membership['skus']);
            }
        } catch (Throwable $e) {
            $stats['status'] = 'failed';
            $stats['errors'][] = $e->getMessage();
            $stats['message'] = $e->getMessage();
            Log::error('[TikTok coupon 0-sold] '.$this->label().' run failed', ['error' => $e->getMessage()]);
            $say($this->label().': FAILED '.$e->getMessage());
        } finally {
            optional($lock)->release();
        }

        $stats['finished_at'] = now()->toIso8601String();
        if (! $dryRun) {
            $this->persistLastRun(array_diff_key($stats, ['planned' => 1]));
        }
        Log::info('[TikTok coupon 0-sold] '.$this->label().' run', array_diff_key($stats, ['planned' => 1]));
        $say(sprintf(
            '%s coupon: %s%s rows=%d products=%d eligible=%d in_sync=%d enrolled=%d removed=%d failed=%d deferred=%d vouchers=%d(created %d, updated %d, deactivated %d) skipped(price cut=%d no listing=%d no stock=%d below cost=%d)%s',
            $this->label(), $stats['status'], $dryRun ? ' (dry run)' : '', $stats['rows'], $stats['products'], $stats['eligible'], $stats['in_sync'],
            $stats['enrolled'], $stats['removed'], $stats['failed'], $stats['deferred'], $stats['vouchers'], $stats['created'], $stats['updated'], $stats['deactivated'],
            $stats['skipped_price_cut'], $stats['skipped_no_listing'], $stats['skipped_no_stock'], $stats['skipped_below_cost'],
            $stats['additions_blocked'] ? ' | additions blocked: '.$stats['additions_blocked'] : ''
        ));

        return $stats;
    }

    /** @param  array<string, mixed>  $stats */
    private function execute2(array &$stats, bool $dryRun, bool $removalsOnly, ?int $max): void
    {
        $cfg = (array) config('tiktok_coupon_zero_sold_automation');
        $cap = $max ?? max(1, (int) ($cfg['max_per_run'] ?? 300));
        $maxProducts = max(1, (int) ($cfg['max_products'] ?? 1000));
        $pct = $this->pct();

        // 1) Can new products be added this run? Only when the stored orders are fresh and the live order read worked.
        $block = null;
        $sales = ['by_sku' => [], 'by_sku_id' => []];
        if ($removalsOnly) {
            $block = 'removals-only run';
        } else {
            $age = $this->orderDataAgeHours();
            $stats['order_data_age_hours'] = $age === null ? null : round($age, 1);
            $maxAge = (int) ($cfg['max_order_data_age_hours'] ?? 36);
            if ($age === null) {
                $block = 'no stored order data';
            } elseif ($age > $maxAge) {
                $block = 'stored order data is '.round($age).'h old (limit '.$maxAge.'h)';
            }
        }
        $probe = $this->recentSales();
        $stats['probe_orders'] = $probe['orders'];
        if ($probe['ok']) {
            $sales = $probe;
        } elseif ($block === null) {
            $block = $probe['message'];
        }
        $stats['additions_blocked'] = $block;

        // 2) What the page says + TikTok ids, grouped by product.
        $rows = $this->loadRows();
        $stats['rows'] = count($rows);
        $ids = $this->productMap(array_map(static fn ($r) => self::key($r['sku']), $rows));

        // 3) What TikTok says: our vouchers and their products, and the products that are in a price-cut activity.
        $vouchers = $this->managedVouchers();
        $stackedIds = $this->priceCutProductIds();
        $stats['vouchers'] = count($vouchers);
        $stats['voucher_ids'] = array_column($vouchers, 'id');
        $members = [];
        foreach ($vouchers as $v) {
            foreach ($v['product_ids'] as $pid) {
                $members[$pid] = true;
            }
        }

        $settings = $this->settings();
        $selSet = [];
        if (($settings['scope'] ?? 'all') === 'selected') {
            foreach ((array) ($settings['selected_skus'] ?? []) as $sel) {
                $selSet[self::key((string) $sel)] = true;
            }
        }
        $stats['scope'] = $selSet === [] ? 'all' : 'selected';

        $products = [];
        foreach ($rows as $r) {
            $k = self::key($r['sku']);
            $hit = $ids[$k] ?? null;
            if ($hit === null) {
                $stats['skipped_no_listing']++;

                continue;
            }
            $live = max((int) ($sales['by_sku'][$k] ?? 0), (int) ($sales['by_sku_id'][$hit['sku_id']] ?? 0));
            $products[$hit['product_id']][] = $r + ['key' => $k, 'l30_all' => max($r['tt_l30'], (float) $live), 'stock' => $hit['stock']];
        }
        $stats['products'] = count($products);

        // 4) Plan.
        $remove = [];
        $add = [];
        foreach ($products as $pid => $list) {
            $isMember = isset($members[$pid]);
            $zero = true;
            $hasInv = false;
            $inScope = $selSet === [];
            foreach ($list as $r) {
                $zero = $zero && $r['l30_all'] <= 0;
                $hasInv = $hasInv || $r['inv'] > 0;
                $inScope = $inScope || isset($selSet[$r['key']]);
            }
            $first = $list[0];
            $base = ['sku' => $first['sku'], 'tt_l30' => max(array_column($list, 'l30_all')), 'inv' => array_sum(array_column($list, 'inv')), 'product_id' => (string) $pid];
            if ($hasInv && $zero) {
                $stats['zero_sold_total']++;
            }
            $eligible = $hasInv && $zero && $inScope;
            if ($eligible) {
                $stats['eligible']++;
            }
            $stacked = isset($stackedIds[$pid]);

            if ($isMember) {
                if (! $eligible || $stacked) {
                    $why = ! $inScope ? 'not in the selected SKUs' : (! $hasInv ? 'INV is 0' : (! $zero ? 'sold (TT L30 '.($base['tt_l30'] + 0).')' : 'in a price-cut activity'));
                    $remove[] = $base + ['action' => 'remove', 'reason' => $why];
                } else {
                    $stats['in_sync']++;
                }

                continue;
            }
            if (! $eligible) {
                $stats['in_sync']++;

                continue;
            }
            if ($stacked) {
                $stats['skipped_price_cut']++;

                continue;
            }
            $noPrice = false;
            $belowCost = false;
            $anyStock = false;
            foreach ($list as $r) {
                $anyStock = $anyStock || $r['stock'] >= 1;
                if (! ($r['price'] > 0)) {
                    $noPrice = true;
                }
                $cost = $r['lp'] > 0 ? $r['lp'] + $r['ship'] : null;
                if ($cost !== null && ($cfg['skip_below_cost'] ?? true) && $r['price'] > 0 && round($r['price'] * (1 - $pct / 100), 2) < $cost) {
                    $belowCost = true;
                }
            }
            if ($noPrice) {
                $stats['skipped_no_price']++;

                continue;
            }
            if (! $anyStock) {
                $stats['skipped_no_stock']++;

                continue;
            }
            if ($belowCost) {
                $stats['skipped_below_cost']++;

                continue;
            }
            $add[] = $base + ['action' => 'enrol', 'reason' => 'TT L30 = 0'];
        }
        // Products on our vouchers that have no row any more: reported, kept (never guessed at).
        $orphanIds = array_values(array_diff(array_keys($members), array_map('strval', array_keys($products))));
        $stats['orphans'] = count($orphanIds);

        $stats['to_remove'] = count($remove);
        $stats['to_enrol'] = count($add);
        if ($block !== null) {
            $stats['deferred'] += count($add);
            $add = [];
        }
        // Removals first, then additions, inside the per-run cap and the voucher's product limit.
        $room = $cap;
        if (count($remove) > $room) {
            $stats['deferred'] += count($remove) - $room;
            $remove = array_slice($remove, 0, $room);
        }
        $room -= count($remove);
        $keepCount = count($members) - count($remove);
        $room = max(0, min($room, $maxProducts - $keepCount));
        if (count($add) > $room) {
            $stats['deferred'] += count($add) - $room;
            $add = array_slice($add, 0, $room);
        }
        $stats['planned'] = array_merge($remove, $add);

        $removeIds = array_flip(array_column($remove, 'product_id'));
        $desired = [];
        foreach (array_keys($members) as $pid) {
            if (! isset($removeIds[(string) $pid])) {
                $desired[(string) $pid] = true;
            }
        }
        foreach ($add as $a) {
            $desired[$a['product_id']] = true;
        }
        $desired = array_map('strval', array_keys($desired));

        if ($dryRun) {
            return;
        }

        // 5) Send.
        $attempts = max(1, (int) ($cfg['write_attempts'] ?? 2));
        $now = time();
        $changed = ($remove !== [] || $add !== []);

        if ($desired === []) {
            // Nothing qualifies: a voucher cannot hold an empty product list, so the voucher is switched off. A new one is
            // created when a product qualifies again.
            $ok = true;
            foreach ($vouchers as $v) {
                $res = $this->retry($attempts, fn () => $this->api()->deactivateCoupon($v['id']));
                if ($res['success']) {
                    $stats['deactivated']++;
                } else {
                    $ok = false;
                    $stats['errors'][] = 'deactivate '.$v['id'].': '.$res['message'];
                }
            }
            if ($vouchers !== []) {
                if ($ok) {
                    $stats['removed'] += count($remove);
                } else {
                    $stats['failed'] += max(1, count($remove));
                }
            }
            if ($ok) {
                $this->recordMembership([], $products, $vouchers, $pct);
            }

            return;
        }

        $anyWriteOk = false;
        $anyWriteFailed = false;
        if ($vouchers === []) {
            $start = $now + max(60, (int) ($cfg['start_delay_seconds'] ?? 300));
            $res = $this->retry($attempts, fn () => $this->api()->createCoupon($this->newVoucherBody($desired, $start, $pct)));
            if ($res['success']) {
                $stats['created']++;
                $stats['voucher_ids'][] = (string) ($res['coupon_id'] ?? '');
                $anyWriteOk = true;
                $vouchers[] = ['id' => (string) ($res['coupon_id'] ?? ''), 'start' => $start, 'end' => $start + max(1, (int) ($cfg['claim_days'] ?? 30)) * 86400, 'product_ids' => $desired, 'cfg' => [], 'title' => '', 'status' => 'NOT_START'];
            } else {
                $anyWriteFailed = true;
                $stats['errors'][] = 'create voucher: '.$res['message'];
            }
        } else {
            $sortedDesired = $desired;
            sort($sortedDesired);
            foreach ($vouchers as $i => $v) {
                $have = $v['product_ids'];
                sort($have);
                if ($have === $sortedDesired) {
                    continue;
                }
                $body = $this->updateBody($v['cfg'], $desired);
                $res = $this->retry($attempts, fn () => $this->api()->updateCoupon($v['id'], $body));
                if ($res['success']) {
                    $stats['updated']++;
                    $anyWriteOk = true;
                    $vouchers[$i]['product_ids'] = $desired;
                } else {
                    $anyWriteFailed = true;
                    $stats['errors'][] = 'update '.$v['id'].': '.$res['message'];
                }
            }
        }

        // The next voucher: created when the last one has little time left, starting when it ends.
        $renewSeconds = max(1, (int) ($cfg['renew_hours'] ?? 72)) * 3600;
        $lastEnd = 0;
        foreach ($vouchers as $v) {
            $lastEnd = max($lastEnd, (int) $v['end']);
        }
        if ($lastEnd > 0 && $lastEnd - $now < $renewSeconds && ! $anyWriteFailed) {
            $start = $lastEnd + 60;
            $res = $this->retry($attempts, fn () => $this->api()->createCoupon($this->newVoucherBody($desired, $start, $pct)));
            if ($res['success']) {
                $stats['created']++;
                $stats['voucher_ids'][] = (string) ($res['coupon_id'] ?? '');
                $anyWriteOk = true;
            } else {
                $stats['errors'][] = 'create next voucher: '.$res['message'];
            }
        }

        if (! $anyWriteFailed) {
            $this->recordMembership($desired, $products, $vouchers, $pct);
        }

        if ($changed) {
            if ($anyWriteFailed && ! $anyWriteOk) {
                $stats['failed'] += count($remove) + count($add);
            } elseif ($anyWriteFailed) {
                $stats['failed'] += count($remove) + count($add);
            } else {
                $stats['enrolled'] += count($add);
                $stats['removed'] += count($remove);
            }
        }
        if ($stats['failed'] > 0) {
            $stats['status'] = ($stats['enrolled'] + $stats['removed']) > 0 ? 'partial' : 'failed';
        } elseif ($stats['errors'] !== []) {
            $stats['status'] = 'partial';
        }
    }

    /**
     * Remember which SKUs are on the voucher and at what %, for the pricing page's NPFT C column. A voucher's % cannot change
     * once it exists, so the oldest live voucher's own % wins over the current setting.
     *
     * @param  list<string>  $desired  product ids on the voucher
     * @param  array<int|string, list<array<string, mixed>>>  $products  rows grouped by product id
     * @param  list<array<string, mixed>>  $vouchers
     */
    private function recordMembership(array $desired, array $products, array $vouchers, float $pct): void
    {
        $skus = [];
        foreach ($desired as $pid) {
            foreach ((array) ($products[$pid] ?? []) as $r) {
                $skus[] = (string) $r['sku'];
            }
        }
        $live = $pct;
        foreach ($vouchers as $v) {
            $p = (float) ($v['cfg']['discount']['percentage'] ?? 0);
            if ($p > 0) {
                $live = $p;
                break;
            }
        }
        $this->membership = ['pct' => $live, 'skus' => $skus];
    }

    /**
     * @param  callable(): array{success: bool, message: string}  $fn
     * @return array<string, mixed>
     */
    private function retry(int $attempts, callable $fn): array
    {
        $res = ['success' => false, 'message' => 'not run'];
        for ($i = 1; $i <= $attempts; $i++) {
            $res = $fn();
            if (! empty($res['success'])) {
                return $res;
            }
            if ($i < $attempts) {
                usleep(500000);
            }
        }

        return $res;
    }
}
