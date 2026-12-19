<?php

namespace App\Services;

use App\Http\Controllers\MarketPlace\AliexpressController;
use App\Models\AliexpressDataView;
use App\Support\AliexpressZeroSoldAutomation as Zs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 0 Sold Automation for AliExpress (same behaviour as the eBay / TikTok 0-sold discount, as a price cut):
 *   no sale in the last 30 days and INV > 0  -> the SKU's price is cut by the configured % (the old price is remembered)
 *   it sells, INV runs out, or it leaves the scope -> the old price is pushed back
 *
 * AliExpress has no coupon API, and its limited-time discount cannot take a SKU out once it has started, so this uses
 * the same price push as the pricing page (aliexpress.solution.batch.product.price.update). Because a price cut has no
 * end date of its own:
 *  - the cut SKUs are remembered (old price, cut price) in the settings table, and are put back when they sell;
 *  - switching the automation OFF puts every price back (config restore_when_off);
 *  - the S PRC of a cut SKU follows the cut price (and is put back with it), and the other price pushers skip it;
 *  - a price somebody else changed in the meantime is never overwritten: the SKU is released and left alone for a day.
 *
 * Safety:
 *  - needs the switch ON (default OFF) unless it is a dry run, which never writes anything;
 *  - "sold" = stored orders (refreshed every 30 minutes) plus a live read of the last 3 days of AliExpress orders;
 *    if that live read fails, nothing is cut this run (put-backs still run);
 *  - a SKU whose cut price x take-home margin would not cover LP + Ship is skipped;
 *  - put-backs are sent before cuts, and the number of SKUs per run is capped.
 */
class AliexpressZeroSoldAutomationService
{
    private const EPS = 0.015;

    public function label(): string
    {
        return 'AliExpress';
    }

    // ---------------------------------------------------------------------------------------------------------------
    //  Seams (overridden by tests)
    // ---------------------------------------------------------------------------------------------------------------

    /** @return array{enabled: bool, pct: int, scope: string, selected_skus: list<string>} */
    protected function settings(): array
    {
        return Zs::get();
    }

    protected function isEnabled(): bool
    {
        return (bool) $this->settings()['enabled'];
    }

    protected function pct(): float
    {
        return (float) Zs::clampPct($this->settings()['pct'] ?? config('aliexpress_zero_sold_automation.discount_pct', 5));
    }

    /**
     * Same rows as /aliexpress-pricing (child SKUs).
     *
     * @return list<array{sku: string, key: string, inv: float, price: float, lp: float, ship: float, margin: float, pid: string, listed: bool, ae_stock: int, sprice: float}>
     */
    protected function loadRows(): array
    {
        $pageRows = app(AliexpressController::class)->buildPricingRows(false);
        $out = [];
        $seen = [];
        foreach ($pageRows as $r) {
            if (! is_array($r) || ! empty($r['is_parent'])) {
                continue;
            }
            $sku = trim((string) ($r['sku'] ?? ''));
            $key = Zs::key($sku);
            if ($sku === '' || isset($seen[$key]) || str_contains($key, 'PARENT')) {
                continue;
            }
            $seen[$key] = true;
            $price = (float) ($r['price'] ?? 0);
            $pid = trim((string) ($r['ae_product_id'] ?? ''));
            $margin = (float) ($r['_margin'] ?? 0);
            $out[] = [
                'sku' => $sku,
                'key' => $key,
                'inv' => (float) ($r['inv'] ?? 0),
                'price' => $price,
                'lp' => (float) ($r['lp'] ?? 0),
                'ship' => (float) ($r['ship'] ?? 0),
                'margin' => ($margin > 0 && $margin <= 1) ? $margin : 0.89,
                'pid' => $pid,
                'listed' => $price > 0 && $pid !== '' && empty($r['is_missing_aliexpress']),
                'ae_stock' => (int) ($r['ae_stock'] ?? 0),
                'sprice' => (float) ($r['sprice'] ?? 0),
            ];
        }

        return $out;
    }

    /** @return array{by_sku: array<string, int>, by_pid: array<string, array<string, int>>} */
    protected function storedSales(): array
    {
        return Zs::storedSales();
    }

    /**
     * Read-only live read of the most recent orders. 'ok' is false when AliExpress did not answer cleanly, so a failed
     * read is never mistaken for "nothing sold".
     *
     * @return array{ok: bool, orders: int, message: string, sales: array{by_sku: array<string, int>, by_pid: array<string, array<string, int>>}}
     */
    protected function recentSales(): array
    {
        $empty = ['by_sku' => [], 'by_pid' => []];
        $api = app(AliExpressApiService::class);
        if (! $api->isConfigured()) {
            return ['ok' => false, 'orders' => 0, 'message' => 'AliExpress API is not configured (token missing)', 'sales' => $empty];
        }
        $days = max(1, (int) config('aliexpress_zero_sold_automation.probe_days', 3));
        $attempts = max(1, (int) config('aliexpress_zero_sold_automation.probe_attempts', 2));
        $size = max(1, min(50, (int) config('aliexpress_zero_sold_automation.probe_page_size', 50)));
        $maxPages = max(1, (int) config('aliexpress_zero_sold_automation.probe_max_pages', 20));
        $range = $api->buildOrderDateRange($days);
        $last = 'no answer';

        for ($try = 1; $try <= $attempts; $try++) {
            $sales = $empty;
            $orders = 0;
            $failed = null;
            for ($page = 1; $page <= $maxPages; $page++) {
                try {
                    $res = $api->getOrders($page, $size, $range);
                } catch (Throwable $e) {
                    $failed = $e->getMessage();

                    break;
                }
                if (empty($res['success'])) {
                    $failed = (string) ($res['message'] ?? 'request failed');

                    break;
                }
                $list = is_array($res['data']['orders'] ?? null) ? $res['data']['orders'] : [];
                foreach ($list as $order) {
                    if (! is_array($order)) {
                        continue;
                    }
                    $orders++;
                    if (! Zs::statusCounts((string) ($order['order_status'] ?? $order['status'] ?? ''))) {
                        continue;
                    }
                    foreach ($api->extractOrderProductLines($order) as $line) {
                        $sku = trim((string) ($line['sku_code'] ?? ''));
                        if ($sku === '' && trim((string) ($line['product_id'] ?? '')) === '') {
                            continue;
                        }
                        Zs::addSale($sales, $sku, (string) ($line['product_id'] ?? ''), max(1, (int) ($line['product_count'] ?? 1)));
                    }
                }
                $totalPages = (int) ($res['data']['total_page'] ?? 1);
                if (count($list) < $size || $page >= max(1, $totalPages)) {
                    break;
                }
            }
            if ($failed === null) {
                return ['ok' => true, 'orders' => $orders, 'message' => 'OK', 'sales' => $sales];
            }
            $last = $failed;
            if ($try < $attempts) {
                usleep(500000);
            }
        }

        return ['ok' => false, 'orders' => 0, 'message' => 'live order read failed: '.$last, 'sales' => $empty];
    }

    /**
     * Push prices through the same endpoint as the pricing page (it also updates the Price column).
     *
     * @param  list<array{sku: string, price: float}>  $updates
     * @return array<string, array{success: bool, error: ?string}>  KEY => result
     */
    protected function pushPrices(array $updates): array
    {
        $out = [];
        try {
            $req = Request::create('/aliexpress/pricing-push-price', 'POST', ['updates' => $updates]);
            $req->headers->set('Accept', 'application/json');
            $res = app(AliexpressController::class)->pushPricingPrice($req, app(AliExpressApiService::class));
            $data = $res->getData(true);
            foreach ((array) ($data['results'] ?? []) as $r) {
                $out[Zs::key((string) ($r['sku'] ?? ''))] = ['success' => ! empty($r['success']), 'error' => $r['error'] ?? null];
            }
            $message = (string) ($data['message'] ?? 'AliExpress price push failed.');
        } catch (Throwable $e) {
            $message = $e->getMessage();
            Log::error('[AliExpress 0-sold] price push exception', ['error' => $message]);
        }
        foreach ($updates as $u) {
            $k = Zs::key($u['sku']);
            if (! isset($out[$k])) {
                $out[$k] = ['success' => false, 'error' => $message ?? 'no result'];
            }
        }

        return $out;
    }

    /**
     * S PRC (saved on the data-view row) of a cut SKU follows the cut price, so no price pusher sees a "blue" SKU and puts
     * the old price back. Returns what was there before, for the put-back. $values null = remove those keys again.
     *
     * @param  array<string, mixed>|null  $values  SPRICE / SGPFT / SROI to write (null = nothing)
     * @param  array<string, mixed>|null  $restore  previous values to put back (keys that did not exist are removed)
     * @return array<string, mixed>  the values that were there before
     */
    protected function writeSprice(string $sku, ?array $values, ?array $restore = null): array
    {
        $prev = [];
        try {
            $view = AliexpressDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->first()
                ?? new AliexpressDataView(['sku' => trim($sku)]);
            $stored = is_array($view->value) ? $view->value : (json_decode((string) $view->value, true) ?: []);
            foreach (['SPRICE', 'SGPFT', 'SROI'] as $f) {
                if (array_key_exists($f, $stored)) {
                    $prev[$f] = $stored[$f];
                }
            }
            if ($restore !== null) {
                foreach (['SPRICE', 'SGPFT', 'SROI'] as $f) {
                    if (array_key_exists($f, $restore)) {
                        $stored[$f] = $restore[$f];
                    } else {
                        unset($stored[$f]);
                    }
                }
            } elseif ($values !== null) {
                foreach ($values as $f => $v) {
                    $stored[$f] = $v;
                }
            }
            $view->value = $stored;
            $view->save();
        } catch (Throwable $e) {
            Log::warning('[AliExpress 0-sold] S PRC not saved', ['sku' => $sku, 'error' => $e->getMessage()]);
        }

        return $prev;
    }

    /** @param  array<string, mixed>  $data */
    protected function persistSnapshot(string $kind, array $data): void
    {
        try {
            Zs::saveSnapshot($kind, $data);
        } catch (Throwable $e) {
            Log::warning('[AliExpress 0-sold] snapshot not saved', ['kind' => $kind, 'error' => $e->getMessage()]);
        }
    }

    /** @param  array<string, array<string, mixed>>  $members */
    protected function persistMembers(array $members): void
    {
        try {
            Zs::saveMembers($members);
        } catch (Throwable $e) {
            Log::error('[AliExpress 0-sold] members not saved', ['error' => $e->getMessage()]);
        }
    }

    /** @return array<string, array<string, mixed>> */
    protected function loadMembers(): array
    {
        return Zs::members();
    }

    /** One point per day for the page graph: 0-sold SKUs with stock, and SKUs on the cut. */
    protected function recordHistory(int $eligible, int $on): void
    {
        try {
            Zs::recordHistory($eligible, $on);
        } catch (Throwable $e) {
            Log::warning('[AliExpress 0-sold] history not saved', ['error' => $e->getMessage()]);
        }
    }

    /** @return array<string, int> */
    protected function loadCooldown(): array
    {
        return (array) Cache::get(self::cooldownKey(), []);
    }

    /** @param  array<string, int>  $cooldown */
    protected function saveCooldown(array $cooldown): void
    {
        $now = time();
        Cache::put(self::cooldownKey(), array_filter($cooldown, static fn ($t) => $t > $now), 86400 * 3);
    }

    public static function cooldownKey(): string
    {
        return 'aliexpress-zero-sold-automation:cooldown';
    }

    public static function lastRunCacheKey(): string
    {
        return 'aliexpress-zero-sold-automation:last-run';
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
            'channel' => 'aliexpress', 'status' => 'ok', 'dry_run' => $dryRun, 'removals_only' => $removalsOnly, 'switch_on' => null,
            'started_at' => now()->toIso8601String(), 'finished_at' => null,
            'rows' => 0, 'eligible' => 0, 'zero_sold_total' => 0, 'in_sync' => 0,
            'enrolled' => 0, 'updated' => 0, 'removed' => 0, 'failed' => 0,
            'to_enrol' => 0, 'to_update' => 0, 'to_remove' => 0, 'deferred' => 0, 'released' => 0, 'orphans' => 0,
            'skipped_not_listed' => 0, 'skipped_no_stock' => 0, 'skipped_below_cost' => 0, 'skipped_cooldown' => 0,
            'additions_blocked' => null, 'probe_orders' => 0, 'scope' => 'all',
            'planned' => [], 'errors' => [], 'message' => '',
        ];
        $say ??= static function (string $m): void {};

        $on = $this->isEnabled();
        $stats['switch_on'] = $on;
        $restoreAll = false;
        if (! $dryRun && ! $on) {
            // OFF: nothing is cut any more. Prices already cut are put back (a price cut has no end date of its own).
            if (! config('aliexpress_zero_sold_automation.restore_when_off', true) || $this->loadMembers() === []) {
                $stats['status'] = 'skipped';
                $stats['message'] = '0 Sold Automation is OFF for AliExpress.';
                $say($this->label().': '.$stats['message']);

                return $stats;
            }
            $restoreAll = true;
            $removalsOnly = true;
        }

        $lock = Cache::lock('aliexpress-zero-sold-automation:run'.($dryRun ? ':dry' : ''), max(60, (int) config('aliexpress_zero_sold_automation.lock_seconds', 900)));
        if (! $lock->get()) {
            $stats['status'] = 'locked';
            $stats['message'] = 'another run is still working';
            $say($this->label().': '.$stats['message']);

            return $stats;
        }

        try {
            $this->execute($stats, $dryRun, $removalsOnly, $restoreAll, $max, $say);
        } catch (Throwable $e) {
            $stats['status'] = 'failed';
            $stats['errors'][] = $e->getMessage();
            $stats['message'] = $e->getMessage();
            Log::error('[AliExpress 0-sold] run failed', ['error' => $e->getMessage()]);
            $say($this->label().': FAILED '.$e->getMessage());
        } finally {
            optional($lock)->release();
        }

        $stats['finished_at'] = now()->toIso8601String();
        if (! $dryRun) {
            $lastRun = array_diff_key($stats, ['planned' => 1]);
            Cache::put(self::lastRunCacheKey(), $lastRun, 86400 * 7);
            $this->persistSnapshot('last_run', $lastRun);
        }
        Log::info('[AliExpress 0-sold] run', array_diff_key($stats, ['planned' => 1]));
        $say(sprintf(
            '%s: %s%s rows=%d eligible=%d in_sync=%d cut=%d changed=%d put_back=%d failed=%d deferred=%d skipped(not listed=%d no stock=%d below cost=%d cooldown=%d) released=%d%s',
            $this->label(), $stats['status'], $dryRun ? ' (dry run)' : '', $stats['rows'], $stats['eligible'], $stats['in_sync'],
            $stats['enrolled'], $stats['updated'], $stats['removed'], $stats['failed'], $stats['deferred'],
            $stats['skipped_not_listed'], $stats['skipped_no_stock'], $stats['skipped_below_cost'], $stats['skipped_cooldown'], $stats['released'],
            $stats['additions_blocked'] ? ' | cuts blocked: '.$stats['additions_blocked'] : ''
        ));

        return $stats;
    }

    /** @param  array<string, mixed>  $stats */
    private function execute(array &$stats, bool $dryRun, bool $removalsOnly, bool $restoreAll, ?int $max, callable $say): void
    {
        $cap = $max ?? max(1, (int) config('aliexpress_zero_sold_automation.max_per_run', 200));
        $pct = $this->pct();

        // 1) Can new SKUs be cut this run? Only when the live order read worked. A put-back needs the same live read to
        //    notice a SKU that just sold, but it never waits for it.
        $block = null;
        $sales = $this->storedSales();
        $probe = ['ok' => false, 'orders' => 0, 'message' => '', 'sales' => ['by_sku' => [], 'by_pid' => []]];
        if (! $restoreAll) {
            $probe = $this->recentSales();
            $stats['probe_orders'] = $probe['orders'];
            if ($probe['ok']) {
                $sales = Zs::mergeSales($sales, $probe['sales']);
            }
        }
        if ($removalsOnly) {
            $block = $restoreAll ? 'switch is OFF: putting prices back' : 'removals-only run';
        } elseif (! $probe['ok']) {
            $block = $probe['message'];
        }
        $stats['additions_blocked'] = $block;

        // 2) What the page says.
        $rows = $this->loadRows();
        $stats['rows'] = count($rows);
        $sold = Zs::soldByRowKey(
            array_map(static fn ($r) => ['sku' => $r['sku'], 'ae_product_id' => $r['pid']], $rows),
            $sales
        );

        $settings = $this->settings();
        $selSet = [];
        if (($settings['scope'] ?? 'all') === 'selected') {
            foreach ((array) ($settings['selected_skus'] ?? []) as $sel) {
                $selSet[Zs::key((string) $sel)] = true;
            }
        }
        $stats['scope'] = $selSet === [] ? 'all' : 'selected';

        $members = $this->loadMembers();
        $cooldown = $this->loadCooldown();
        $now = time();
        $extHours = max(1, (int) config('aliexpress_zero_sold_automation.external_change_hours', 24));
        $skipBelowCost = (bool) config('aliexpress_zero_sold_automation.skip_below_cost', true);

        // 3) Plan.
        $remove = [];
        $add = [];
        $drop = [];
        $seen = [];
        foreach ($rows as $r) {
            $k = $r['key'];
            $seen[$k] = true;
            $member = $members[$k] ?? null;
            $price = $r['price'];

            if (! $r['listed']) {
                if ($member !== null) {
                    $drop[$k] = 'listing is gone';
                } else {
                    $stats['skipped_not_listed']++;
                }

                continue;
            }

            $l30 = (int) ($sold[$k] ?? 0);
            $inScope = $selSet === [] || isset($selSet[$k]);
            if ($r['inv'] > 0 && $l30 <= 0) {
                $stats['zero_sold_total']++;
            }
            $eligible = ! $restoreAll && $r['inv'] > 0 && $l30 <= 0 && $inScope;
            if ($eligible) {
                $stats['eligible']++;
            }
            $base = ['sku' => $r['sku'], 'key' => $k, 'sold_l30' => $l30, 'inv' => $r['inv'], 'product_id' => $r['pid']];

            if ($member !== null) {
                $orig = (float) $member['orig'];
                $cut = (float) $member['cut'];
                $atCut = abs($price - $cut) <= self::EPS;
                $atOrig = abs($price - $orig) <= self::EPS;
                if (! $atCut && ! $atOrig) {
                    // Somebody else set a price: never overwrite it. Release the SKU and leave it alone for a day.
                    $drop[$k] = 'price was changed elsewhere';
                    $cooldown[$k] = $now + $extHours * 3600;

                    continue;
                }
                if (! $eligible) {
                    if ($atCut) {
                        $remove[] = $base + ['action' => 'put back', 'price' => $price, 'to' => round($orig, 2), 'reason' => $restoreAll ? 'automation is OFF' : (! $inScope ? 'not in the selected SKUs' : ($r['inv'] <= 0 ? 'INV is 0' : 'sold (L30 '.$l30.')'))];
                    } else {
                        $drop[$k] = 'cut was never applied';
                    }

                    continue;
                }
                $newCut = round($orig * (1 - $pct / 100), 2);
                if ($atCut && abs((float) ($member['pct'] ?? 0) - $pct) < 0.01 && abs($newCut - $cut) <= self::EPS) {
                    $stats['in_sync']++;

                    continue;
                }
                if ($skipBelowCost && $this->belowCost($newCut, $r)) {
                    // The new % would go below cost: put the SKU back instead of leaving it on the old cut.
                    if ($atCut) {
                        $remove[] = $base + ['action' => 'put back', 'price' => $price, 'to' => round($orig, 2), 'reason' => 'new % would be below cost'];
                    } else {
                        $drop[$k] = 'new % would be below cost';
                    }

                    continue;
                }
                $add[] = $base + [
                    'action' => $atCut ? 'change' : 'cut', 'price' => $price, 'orig' => round($orig, 2), 'cut' => $newCut, 'pct' => $pct,
                    'reason' => $atCut ? 'cut '.($member['pct'] ?? '?').'% -> '.$pct.'%' : 'cut was not applied yet',
                ];

                continue;
            }

            if (! $eligible) {
                $stats['in_sync']++;

                continue;
            }
            if (($cooldown[$k] ?? 0) > $now) {
                $stats['skipped_cooldown']++;

                continue;
            }
            if ($r['ae_stock'] < 1) {
                $stats['skipped_no_stock']++;

                continue;
            }
            $cut = round($price * (1 - $pct / 100), 2);
            if ($cut < 0.01 || $cut >= $price) {
                $stats['skipped_not_listed']++;

                continue;
            }
            if ($skipBelowCost && $this->belowCost($cut, $r)) {
                $stats['skipped_below_cost']++;

                continue;
            }
            $add[] = $base + ['action' => 'cut', 'price' => $price, 'orig' => round($price, 2), 'cut' => $cut, 'pct' => $pct, 'reason' => 'no sale in 30 days'];
        }
        // SKUs we cut that have no row at all any more: forget them (nothing can be put back on a SKU that is not listed).
        foreach (array_keys(array_diff_key($members, $seen)) as $k) {
            $drop[$k] = 'SKU is not on the pricing page any more';
            $stats['orphans']++;
        }

        $stats['released'] = count($drop);
        $stats['to_remove'] = count($remove);
        $stats['to_enrol'] = count(array_filter($add, static fn ($a) => $a['action'] === 'cut'));
        $stats['to_update'] = count($add) - $stats['to_enrol'];
        if ($block !== null) {
            $stats['deferred'] += count($add);
            $add = [];
        }
        // Put-backs first, then cuts, inside the per-run cap.
        $room = $cap;
        if (count($remove) > $room) {
            $stats['deferred'] += count($remove) - $room;
            $remove = array_slice($remove, 0, $room);
        }
        $room -= count($remove);
        if (count($add) > $room) {
            $stats['deferred'] += count($add) - $room;
            $add = array_slice($add, 0, max(0, $room));
        }
        $stats['planned'] = array_merge($remove, $add);

        if ($dryRun) {
            return;
        }

        // 4) Act. State is saved before and after every price call, so a crash never loses track of a cut price.
        $chunkSize = max(1, (int) config('aliexpress_zero_sold_automation.push_chunk', 40));
        $failCooldown = max(1, (int) config('aliexpress_zero_sold_automation.fail_cooldown_minutes', 30)) * 60;

        foreach ($drop as $k => $why) {
            unset($members[$k]);
        }
        if ($drop !== []) {
            $this->persistMembers($members);
        }

        foreach (array_chunk($remove, $chunkSize) as $chunk) {
            $res = $this->pushPrices(array_map(static fn ($a) => ['sku' => $a['sku'], 'price' => $a['to']], $chunk));
            foreach ($chunk as $a) {
                $k = $a['key'];
                $r = $res[$k] ?? ['success' => false, 'error' => 'no result'];
                if (! empty($r['success'])) {
                    // Put the S PRC back too. When it was never recorded (a crash before it was saved) it is left as it is.
                    if (is_array($members[$k]['prev'] ?? null)) {
                        $this->writeSprice($a['sku'], null, $members[$k]['prev']);
                    }
                    unset($members[$k]);
                    $stats['removed']++;
                } else {
                    $stats['failed']++;
                    $stats['errors'][] = $a['sku'].': put back failed: '.($r['error'] ?? 'unknown');
                    $cooldown[$k] = $now + $failCooldown;
                }
            }
            $this->persistMembers($members);
        }

        foreach (array_chunk($add, $chunkSize) as $chunk) {
            // Remember the old price first, then cut.
            $before = [];
            foreach ($chunk as $a) {
                $k = $a['key'];
                $before[$k] = $members[$k] ?? null;
                $members[$k] = [
                    'sku' => $a['sku'], 'product_id' => $a['product_id'], 'orig' => $a['orig'], 'cut' => $a['cut'], 'pct' => $a['pct'],
                    'prev' => $before[$k]['prev'] ?? null, 'at' => now()->toIso8601String(),
                ];
            }
            $this->persistMembers($members);
            $res = $this->pushPrices(array_map(static fn ($a) => ['sku' => $a['sku'], 'price' => $a['cut']], $chunk));
            foreach ($chunk as $a) {
                $k = $a['key'];
                $r = $res[$k] ?? ['success' => false, 'error' => 'no result'];
                if (! empty($r['success'])) {
                    $prev = $this->writeSprice($a['sku'], $this->spriceValues($a, $rows));
                    // The first cut remembers the S PRC to put back later; a change of % keeps it.
                    if (($before[$k]['prev'] ?? null) === null) {
                        $members[$k]['prev'] = $prev;
                    }
                    $a['action'] === 'cut' ? $stats['enrolled']++ : $stats['updated']++;
                } else {
                    $stats['failed']++;
                    $stats['errors'][] = $a['sku'].': cut failed: '.($r['error'] ?? 'unknown');
                    $cooldown[$k] = $now + $failCooldown;
                    if ($before[$k] === null) {
                        unset($members[$k]);
                    } else {
                        $members[$k] = $before[$k];
                    }
                }
            }
            $this->persistMembers($members);
        }

        $this->saveCooldown($cooldown);
        $this->recordHistory((int) $stats['zero_sold_total'], count($members));

        if ($stats['failed'] > 0) {
            $stats['status'] = ($stats['enrolled'] + $stats['updated'] + $stats['removed']) > 0 ? 'partial' : 'failed';
        }
    }

    /**
     * @param  array<string, mixed>  $r  a row with lp / ship / margin
     */
    private function belowCost(float $price, array $r): bool
    {
        $cost = (float) $r['lp'] > 0 ? (float) $r['lp'] + (float) $r['ship'] : null;

        return $cost !== null && $price * (float) $r['margin'] < $cost;
    }

    /**
     * @param  array<string, mixed>  $a  planned change (has 'key', 'cut')
     * @param  list<array<string, mixed>>  $rows
     * @return array{SPRICE: float, SGPFT: int, SROI: int}
     */
    private function spriceValues(array $a, array $rows): array
    {
        $row = null;
        foreach ($rows as $r) {
            if ($r['key'] === $a['key']) {
                $row = $r;

                break;
            }
        }
        $cut = (float) $a['cut'];
        $margin = (float) ($row['margin'] ?? 0.89);
        $lp = (float) ($row['lp'] ?? 0);
        $ship = (float) ($row['ship'] ?? 0);
        $profit = $cut * $margin - $lp - $ship;

        return [
            'SPRICE' => $cut,
            'SGPFT' => $cut > 0 ? (int) round(($profit / $cut) * 100) : 0,
            'SROI' => $lp > 0 ? (int) round(($profit / $lp) * 100) : 0,
        ];
    }
}
