<?php

namespace App\Services;

use App\Models\Ebay2Metric;
use App\Models\Ebay3Metric;
use App\Models\EbayMetric;
use App\Models\ShopifySku;
use App\Support\EbayCouponAutomation;
use App\Support\EbayDilCoupon;
use App\Support\EbayRuleSprice;
use Illuminate\Support\Facades\Cache;

/**
 * Coupon Automation: the strict 0-sold coupon for eBay 1 / 2 / 3, fully automatic and independent of Push on Reload.
 *
 *   E L30 = 0   -> on the 0-sold coupon (this account's 0–0 slab %), enrolled automatically, re-enrolled when it
 *                  returns to 0
 *   E L30 >= 1  -> OFF the coupon, whatever an above-zero slab says. Never moved to another sold-range coupon.
 *
 * Differences from the legacy slab job (EbayDilCouponAutoApplyService, still used by Push on Reload):
 *  - needs only the "Coupon Automation" switch ({channel}_coupon_automation, default OFF) and the page's coupon switch.
 *    It never reads Push on Reload, never calls a price-push or PRMT command, never writes a price/inventory/listing.
 *  - strict eligibility (EbayDilCoupon::strictZeroPercent), not the slab ranges above 0.
 *  - E L30 = max(the page's E L30, what the account sold in the last few days, read live from eBay). If that live read
 *    fails or the page's own E L30 is older than the allowed age, NOTHING IS ADDED (removals still run: an E L30 of 1+
 *    is safe to act on, a "0" is not).
 *  - removals are sent before additions; every campaign edit goes through Ebay1CouponService (live re-read, only the
 *    target changes, re-read and verify, last SKU = pause, never ends a campaign, per-account edit lock).
 *  - reads the live campaigns every run: finds orphans (on a RUNNING 0-sold campaign, no saved code) and ghosts (saved
 *    code, not on any RUNNING campaign). An eligible orphan on the right campaign only gets its coupon state saved
 *    (no eBay write) after a live membership check. An INELIGIBLE orphan is only REPORTED; it is removed only with
 *    --reconcile-orphans, and then only after a fresh live read proves campaign ownership and membership.
 *  - one account lock per channel; idempotent (a second run changes nothing); temporary API failures are retried.
 *
 * Business restrictions kept: INV <= 0 = no coupon; SKUs outside the page's "selected SKUs" scope get no coupon;
 * a SKU on a PRMT sale (5%+) is never GIVEN a coupon and an existing one is left alone (the legacy rule), unless the
 * strict rule applies (E L30 >= 1 always removes). eBay 2 decides per parent family (listing-level coupon).
 */
class EbayCouponAutomationService
{
    private const FAIL_COOLDOWN_MINUTES = 30;

    private const ORPHAN_LOG_TTL_HOURS = 24;

    public function __construct(
        private readonly EbayDilCouponAutoApplyService $rows,
        private readonly EbaySprcDilAutoPushService $tabulator,
        private readonly EbayCouponSalesProbe $probe,
    ) {}

    /**
     * @return array<string, mixed> run statistics (see emptyStats())
     */
    public function run(
        string $channel,
        bool $dryRun = false,
        bool $removalsOnly = false,
        bool $reconcileOrphans = false,
        ?int $max = null,
        ?callable $logger = null
    ): array {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, EbayRuleSprice::CHANNELS, true)) {
            throw new \InvalidArgumentException('channel must be one of: '.implode(', ', EbayRuleSprice::CHANNELS));
        }
        $log = $logger ?? static function (string $msg): void {};
        $svc = Ebay1CouponService::for($channel);
        $s = $this->emptyStats($channel, $dryRun, $removalsOnly, $reconcileOrphans);

        if (! $dryRun && ! EbayCouponAutomation::isEnabled($channel)) {
            return $this->skip($svc, $s, 'automation_off', 'Coupon Automation is OFF for '.$channel.' - nothing to do.', $log);
        }
        $cfg = $this->rows->config($channel);
        if (! $cfg['enabled']) {
            return $this->skip($svc, $s, 'coupon_switch_off', 'The page coupon switch is OFF for '.$channel.' - nothing to do.', $log);
        }

        $lock = Cache::lock('ebay-coupon-automation-run-'.$channel, max(60, (int) config('ebay_coupon_automation.lock_seconds', 1500)));
        if (! $lock->get()) {
            return $this->skip($svc, $s, 'locked', 'Another Coupon Automation run is in progress for '.$channel.' - skipped.', $log);
        }

        $t0 = microtime(true);
        $svc->zsLog('info', 'automation_run_start', ['dry_run' => $dryRun, 'removals_only' => $removalsOnly, 'reconcile_orphans' => $reconcileOrphans, 'started_at' => $s['started_at']]);
        try {
            $this->execute($svc, $channel, $cfg, $s, $max, $log);
            $s['status'] = $s['failed'] > 0 || $s['errors'] !== [] ? 'done_with_errors' : 'done';
        } catch (\Throwable $e) {
            $s['status'] = 'failed';
            $s['errors'][] = 'run crashed: '.$e->getMessage();
            $svc->zsLog('error', 'automation_run_crashed', ['error' => $e->getMessage(), 'file' => basename($e->getFile()).':'.$e->getLine()]);
        } finally {
            $lock->release();
        }

        $s['finished_at'] = now()->toIso8601String();
        $s['seconds'] = round(microtime(true) - $t0, 2);
        $summary = $s;
        unset($summary['planned'], $summary['orphan_list']);
        $summary['errors'] = array_slice($s['errors'], 0, 10);
        $svc->zsLog($s['status'] === 'failed' ? 'error' : 'info', 'automation_run_summary', $summary);
        if (! $dryRun) {
            Cache::put('ebay-coupon-automation:last-run:'.$channel, $summary, now()->addDays(14));
        }
        $log($this->summaryLine($s));

        return $s;
    }

    // ---------------------------------------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $cfg
     * @param  array<string, mixed>  $s
     */
    private function execute(Ebay1CouponService $svc, string $channel, array $cfg, array &$s, ?int $max, callable $log): void
    {
        $max = $max !== null && $max > 0 ? $max : max(1, (int) config('ebay_coupon_automation.max_per_run', 120));

        // 1. Fresh sales data. A failed probe or an old page E L30 means "0 sold" cannot be trusted: no additions.
        $probe = $this->probe->recentSales($channel);
        $s['sales_probe_ok'] = $probe['ok'];
        $s['sales_checked_at'] = $probe['checked_at'];
        $s['probe_orders'] = $probe['orders'];
        $s['retries'] += max(0, $probe['attempts'] - 1);
        $baseAge = $this->baseAgeHours($channel);
        $s['base_age_hours'] = $baseAge === null ? null : round($baseAge, 1);
        $maxAge = max(1, (int) config('ebay_coupon_automation.max_base_age_hours', 36));
        $baseFresh = $baseAge !== null && $baseAge <= $maxAge;
        $staleReasons = [];
        if (! $probe['ok']) {
            $staleReasons[] = 'live sales read failed ('.($probe['message'] ?? 'unknown').')';
            $s['api_failures']++;
        }
        if (! $baseFresh) {
            $staleReasons[] = $baseAge === null ? 'the page E L30 has no refresh time' : sprintf("the page E L30 is %.1f h old (limit %d h)", $baseAge, $maxAge);
        }
        $s['stale_metrics'] = $staleReasons !== [];
        $additionsAllowed = $staleReasons === [] && ! $s['removals_only'];
        if ($staleReasons !== []) {
            $svc->zsLog('warning', 'stale_sales_data', ['reasons' => $staleReasons, 'additions' => 'suspended', 'removals' => 'still processed']);
            $log($channel.': sales data not fresh ('.implode('; ', $staleReasons).') - nothing will be added this run.');
        }

        // 2. The rows exactly as the page shows them, with the live sales on top of E L30.
        $lastKey = 'ebay-coupon-automation:last-el30:'.$channel;
        $lastEl30 = Cache::get($lastKey, []);
        $lastEl30 = is_array($lastEl30) ? $lastEl30 : [];
        $rows = [];
        foreach ($this->rows->childRows($this->tabulator->tabulatorRows($channel)) as $row) {
            $base = $this->rows->el30Of($row);
            $item = $this->rows->itemIdOf($row);
            $norm = ShopifySku::normalizeSkuForShopifyLookup($this->rows->skuOf($row));
            $live = max(
                (float) ($probe['by_sku'][$norm] ?? 0),
                $item !== '' ? (float) ($probe['by_item'][$item] ?? 0) : 0.0
            );
            $row['_base_el30'] = $base;
            $row['_live_el30'] = $live;
            $row['eBay L30'] = max($base, $live);
            $rows[] = $row;
        }
        $s['skus'] = count($rows);
        $family = $channel === 'ebay2' ? $this->rows->familyTotals($rows) : [];

        // 3. What is REALLY on eBay (GET only).
        $liveCamp = $svc->liveZeroSoldCampaigns();
        $liveOk = $liveCamp['ok'];
        $running = [];
        if ($liveOk) {
            foreach ($liveCamp['campaigns'] as $c) {
                if (in_array($c['status'], ['RUNNING', 'SCHEDULED'], true)) {
                    foreach ($c['item_ids'] as $iid) {
                        $running[$iid] = ['promo' => $c['promotion_id'], 'code' => $c['code'], 'pct' => $c['pct']];
                    }
                }
            }
        } else {
            $s['api_failures']++;
            $s['errors'][] = 'live campaigns could not be read: '.($liveCamp['message'] ?? '?').' (orphan / ghost detection skipped)';
            $svc->zsLog('warning', 'live_campaigns_unreadable', ['message' => $liveCamp['message']]);
        }

        // 4. Decide, SKU by SKU.
        $selectedSet = EbayDilCoupon::skuSet($cfg['selected_skus']);
        $plan = [];
        $orphans = [];
        foreach ($rows as $row) {
            if ($this->rows->isEnded($row)) {
                continue;
            }
            $item = $this->rows->itemIdOf($row);
            if ($item === '') {
                $s['no_listing']++;

                continue;
            }
            $sku = $this->rows->skuOf($row);
            $fam = $channel === 'ebay2' ? ($family[$this->rows->familyKey($row)] ?? null) : null;
            $el30 = (float) ($fam['l30'] ?? $this->rows->el30Of($row));
            $inv = (float) ($fam['inv'] ?? $this->rows->invOf($row));

            $pct = EbayDilCoupon::strictZeroPercent($el30, $inv, $cfg['slabs']);
            if (! EbayDilCoupon::skuInScope($cfg['scope'], $selectedSet, $sku)) {
                $pct = 0;
                $s['out_of_scope']++;
            }
            if ($pct >= 5) {
                $s['eligible']++;
            }

            // No stacking with a PRMT sale (legacy business rule): never GIVEN a coupon; an existing one is left alone.
            $prmt = max(
                (int) round(max(0.0, (float) ($row['PEF_SALE_PCT'] ?? 0))),
                (int) round(max(0.0, (float) ($row['prmt_pct'] ?? $row['_prmt_pct_applied'] ?? 0)))
            );
            $stored = strtoupper(trim((string) ($row['zero_sold_coupon_code'] ?? '')));
            $stackedKeep = false;
            if ($pct >= 5 && $prmt >= 5) {
                $s['skipped_prmt']++;
                if ($stored !== '') {
                    $s['kept_stacked']++;

                    continue;
                }
                $pct = 0;
                $stackedKeep = true;
            }

            $liveRow = $running[$item] ?? null;
            $ghost = $liveOk && $stored !== '' && $liveRow === null;
            if ($ghost) {
                $s['ghosts']++;
            }
            $effStored = $ghost ? '' : $stored;
            $want = $pct >= 5 ? $svc->zeroSoldCouponCode($pct) : '';
            $ctx = [
                'sku' => $sku,
                'item_id' => $item,
                'prev_el30' => $lastEl30[$sku] ?? null,
                'el30' => $el30,
                'el30_page' => (float) $row['_base_el30'],
                'el30_live_sales' => (float) $row['_live_el30'],
                'inv' => $inv,
                'prev_eligible' => $effStored !== '',
                'eligible' => $pct >= 5,
                'saved_code' => $stored !== '' ? $stored : null,
                'wanted_code' => $want !== '' ? $want : null,
                'ghost' => $ghost,
            ];

            if ($want === '') {
                if ($stored !== '') {
                    $plan[] = $ctx + ['on' => false, 'pct' => 0, 'reason' => $this->offReason($el30, $inv, (bool) EbayDilCoupon::skuInScope($cfg['scope'], $selectedSet, $sku), $ctx['prev_el30'])];
                } elseif ($liveRow !== null && ! $stackedKeep) {
                    $orphans[] = $ctx + ['promo' => $liveRow['promo'], 'live_code' => $liveRow['code'], 'live_pct' => $liveRow['pct'], 'action' => 'remove', 'reason' => $this->offReason($el30, $inv, true, $ctx['prev_el30'])];
                } elseif ($liveRow !== null) {
                    $s['kept_stacked']++;
                } else {
                    $s['in_sync']++;
                }

                continue;
            }

            if ($effStored !== '' && EbayDilCoupon::sameZeroSoldCoupon($want, $effStored)) {
                $s['in_sync']++;

                continue;
            }
            if ($effStored === '' && $liveRow !== null && ! $ghost) {
                $orphans[] = $ctx + ['promo' => $liveRow['promo'], 'live_code' => $liveRow['code'], 'live_pct' => $liveRow['pct'],
                    'action' => ((int) $liveRow['pct'] === $pct) ? 'adopt' : 'remove', 'reason' => ((int) $liveRow['pct'] === $pct) ? 'eligible, already on the right campaign, no saved code' : 'on a campaign with the wrong %, no saved code'];

                continue;
            }
            $plan[] = $ctx + ['on' => true, 'pct' => $pct, 'reason' => sprintf('EL30 = 0 (page %s, live sales %s), INV %s: eligible for the %d%% 0-sold coupon', $ctx['el30_page'] + 0, $ctx['el30_live_sales'] + 0, $inv + 0, $pct)];
        }

        // 5. Filter the plan: removals-only passes, stale data, retry cooldown. Removals ALWAYS go first.
        $send = [];
        foreach ($plan as $p) {
            $failKey = $this->failKey($channel, $p['sku'], $p['on'] ? $svc->zeroSoldCouponCode($p['pct']) : '');
            if ($p['on']) {
                $s['wanted_on']++;
                if ($s['removals_only']) {
                    continue;
                }
                if (! $additionsAllowed) {
                    $s['blocked_stale']++;

                    continue;
                }
            } else {
                $s['wanted_off']++;
            }
            // The cooldown only slows repeated failing ADDITIONS. A removal (a SKU that sold) is retried on every run.
            if ($p['on'] && Cache::has($failKey)) {
                $s['throttled']++;

                continue;
            }
            $send[] = $p;
        }
        usort($send, static fn (array $a, array $b): int => ((int) $a['on']) <=> ((int) $b['on']));

        $groups = [];
        $planned = 0;
        foreach ($send as $p) {
            if ($planned >= $max) {
                $s['deferred']++;

                continue;
            }
            $planned++;
            $groups[$p['on'] ? (string) $p['pct'] : 'off'][] = $p;
            $this->logChange($svc, $p, $s['dry_run'], $s['removals_only'], $probe['checked_at'], $s['base_age_hours']);
            if (count($s['planned']) < 500) {
                $s['planned'][] = ['sku' => $p['sku'], 'action' => $p['on'] ? 'enrol' : 'remove', 'el30' => $p['el30'], 'inv' => $p['inv'], 'saved_code' => $p['saved_code'], 'wanted_code' => $p['wanted_code'], 'reason' => $p['reason']];
            }
        }

        // 6. Orphans: reported always, changed only with --reconcile-orphans after a live ownership + membership check.
        $s['orphans'] = count($orphans);
        foreach ($orphans as $o) {
            if (count($s['orphan_list']) < 300) {
                $s['orphan_list'][] = ['sku' => $o['sku'], 'item_id' => $o['item_id'], 'campaign' => $o['promo'], 'code' => $o['live_code'], 'el30' => $o['el30'], 'action_needed' => $o['action'], 'reason' => $o['reason']];
            }
            $once = 'ebay-coupon-orphan-logged:'.$channel.':'.$o['item_id'].':'.$o['action'];
            if (! Cache::has($once)) {
                $svc->zsLog('warning', 'orphan_detected', [
                    'sku' => $o['sku'], 'item_id' => $o['item_id'], 'promotion_id' => $o['promo'], 'coupon_code' => $o['live_code'],
                    'el30' => $o['el30'], 'inv' => $o['inv'], 'action_needed' => $o['action'], 'reason' => $o['reason'],
                    'will_change' => $s['reconcile_orphans'] && ! $s['dry_run'],
                ]);
                Cache::put($once, 1, now()->addHours(self::ORPHAN_LOG_TTL_HOURS));
            }
        }

        if ($s['dry_run']) {
            $s['sent'] = $planned;
            $this->rememberEl30($lastKey, $rows, false);

            return;
        }

        // 7. Send: removals first, then additions, in small chunks per percent.
        $promos = $cfg['promotions'];
        $keys = array_keys($groups);
        usort($keys, static fn ($a, $b): int => ($a === 'off' ? 0 : 1) <=> ($b === 'off' ? 0 : 1));
        foreach ($keys as $key) {
            $items = $groups[$key];
            $pct = $key === 'off' ? 5 : (int) $key;
            $promoId = $key === 'off' ? null : ($promos[(string) $pct] ?? null);
            foreach (array_chunk($items, 10) as $chunk) {
                $payload = array_map(static fn (array $p): array => ['sku' => $p['sku'], 'on' => $p['on']], $chunk);
                $s['sent'] += count($chunk);
                $result = $this->send($svc, $payload, $pct, $promoId, $s);
                if ($key !== 'off') {
                    $savedId = trim((string) ($result['promotion_id'] ?? ''));
                    if ($savedId !== '') {
                        $promos[(string) $pct] = $savedId;
                        $promoId = $savedId;
                    }
                }
                $this->tally($svc, $channel, $chunk, $result, $key === 'off', $pct, $s);
            }
        }
        $this->rows->savePromotions($channel, $promos);

        // Adopting an eligible orphan only saves our own coupon state (no eBay write) after a live membership check,
        // so it runs on every normal run. REMOVING an orphan needs the explicit --reconcile-orphans flag.
        if ($liveOk) {
            $this->reconcileOrphans($svc, $channel, $orphans, $s, $s['reconcile_orphans'], $additionsAllowed);
        }
        $svc->forgetLiveCouponCache();
        $this->rememberEl30($lastKey, $rows, true);

        // pending retries = what could not be done this run and will be tried again
        $s['pending_retries'] = $s['failed'] + $s['deferred'] + $s['throttled'] + $s['blocked_stale'];
    }

    // ---------------------------------------------------------------------------------------------------------

    /**
     * Send one chunk, retrying TEMPORARY failures (edit lock busy, eBay unreachable: no per-SKU answer at all).
     * Each attempt re-reads the live campaign inside Ebay1CouponService, so a retry after an unclear answer is safe.
     *
     * @param  list<array{sku:string,on:bool}>  $payload
     * @param  array<string, mixed>  $s
     * @return array<string, mixed>
     */
    private function send(Ebay1CouponService $svc, array $payload, int $pct, ?string $promoId, array &$s): array
    {
        $times = max(1, (int) config('ebay_coupon_automation.retry_times', 3));
        $pauseMs = max(0, (int) config('ebay_coupon_automation.retry_ms', 400));
        $result = ['success' => false, 'results' => []];
        for ($try = 1; $try <= $times; $try++) {
            try {
                $result = $svc->syncZeroSoldCoupons($payload, $pct, $promoId);
            } catch (\Throwable $e) {
                $result = ['success' => false, 'message' => $e->getMessage(), 'results' => []];
            }
            $answered = is_array($result['results'] ?? null) && $result['results'] !== [];
            $temporary = ! empty($result['busy']) || (! $answered && empty($result['success']));
            if (! $temporary || $try === $times) {
                return $result;
            }
            $s['retries']++;
            $svc->zsLog('warning', 'automation_retry', ['attempt' => $try, 'of' => $times, 'reason' => (string) ($result['message'] ?? 'no answer from eBay'), 'skus' => array_column($payload, 'sku')]);
            if ($pauseMs > 0) {
                usleep($pauseMs * 1000 * $try);
            }
        }

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $chunk
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $s
     */
    private function tally(Ebay1CouponService $svc, string $channel, array $chunk, array $result, bool $off, int $pct, array &$s): void
    {
        $results = is_array($result['results'] ?? null) ? $result['results'] : [];
        if ($results === []) {
            $s['failed'] += count($chunk);
            $s['api_failures']++;
            $s['errors'][] = ($off ? 'removal' : 'enrolment '.$pct.'%').': '.($result['message'] ?? 'no answer from eBay');
            if (empty($result['busy'])) {
                foreach ($chunk as $p) {
                    $this->markFailed($channel, $p['sku'], $off ? '' : $svc->zeroSoldCouponCode($pct));
                }
            }

            return;
        }
        foreach ($results as $r) {
            $sku = (string) ($r['sku'] ?? '?');
            if (! empty($r['success'])) {
                $msg = (string) ($r['message'] ?? '');
                if ($off) {
                    str_starts_with($msg, 'removed') ? $s['removed']++ : $s['already_off']++;
                } else {
                    str_starts_with($msg, 'already on') ? $s['already_on']++ : $s['enrolled']++;
                }

                continue;
            }
            $s['failed']++;
            $s['errors'][] = $sku.': '.($r['message'] ?? 'failed');
            $this->markFailed($channel, $sku, $off ? '' : $svc->zeroSoldCouponCode($pct));
        }
    }

    /**
     * Fix orphans after a FRESH live read (done at the start of this run): ownership = the campaign's code is a
     * 0-sold code (liveZeroSoldCampaigns only returns those); membership = the listing is on that RUNNING campaign.
     * Ineligible orphans are removed through the safe removal path with that campaign id; eligible ones just get
     * their coupon state saved. Nothing else is touched.
     *
     * @param  list<array<string, mixed>>  $orphans
     * @param  array<string, mixed>  $s
     */
    private function reconcileOrphans(Ebay1CouponService $svc, string $channel, array $orphans, array &$s, bool $allowRemoval, bool $allowAdopt): void
    {
        $removeByCampaign = [];
        foreach ($orphans as $o) {
            if ($o['action'] === 'adopt') {
                if (! $allowAdopt) {
                    continue;
                }
                $r = $svc->adoptVerifiedEnrolment($o['sku'], (string) $o['promo']);
                if ($r['success']) {
                    $s['orphans_adopted']++;
                } else {
                    $s['errors'][] = 'orphan '.$o['sku'].': '.$r['message'];
                }

                continue;
            }
            if (! $allowRemoval) {
                continue;
            }
            // Removing an ineligible orphan: one SKU per listing is enough (the coupon is per listing).
            $removeByCampaign[(string) $o['promo']][$o['item_id']] ??= $o['sku'];
        }
        foreach ($removeByCampaign as $promoId => $skus) {
            foreach (array_chunk(array_values($skus), 10) as $chunk) {
                $payload = array_map(static fn (string $sku): array => ['sku' => $sku, 'on' => false], $chunk);
                $result = $this->send($svc, $payload, 5, (string) $promoId, $s);
                $results = is_array($result['results'] ?? null) ? $result['results'] : [];
                if ($results === []) {
                    $s['failed'] += count($chunk);
                    $s['errors'][] = 'orphan removal on '.$promoId.': '.($result['message'] ?? 'no answer from eBay');

                    continue;
                }
                foreach ($results as $r) {
                    if (! empty($r['success'])) {
                        $s['orphans_removed']++;
                    } else {
                        $s['failed']++;
                        $s['errors'][] = 'orphan '.($r['sku'] ?? '?').': '.($r['message'] ?? 'failed');
                    }
                }
            }
        }
    }

    // ---------------------------------------------------------------------------------------------------------

    /** Hours since the page's own E L30 source (the account's metrics table) was last refreshed. Null = unknown. */
    private function baseAgeHours(string $channel): ?float
    {
        $model = $channel === 'ebay3' ? Ebay3Metric::class : ($channel === 'ebay2' ? Ebay2Metric::class : EbayMetric::class);
        try {
            $ts = $model::query()->max('updated_at');
        } catch (\Throwable) {
            return null;
        }
        if (! $ts) {
            return null;
        }

        return max(0.0, now()->diffInSeconds(\Illuminate\Support\Carbon::parse($ts), true) / 3600);
    }

    private function offReason(float $el30, float $inv, bool $inScope, mixed $prev): string
    {
        if (! $inScope) {
            return 'SKU is no longer in the selected SKUs';
        }
        if ($el30 > 0) {
            return sprintf('SKU sold: EL30 went from %s to %s, so it leaves the 0-sold coupon (strict rule: EL30 >= 1 is never eligible)', $prev === null ? '0' : ((float) $prev + 0), $el30 + 0);
        }
        if ($inv <= 0) {
            return 'INV is 0: no coupon without stock';
        }

        return 'no 0-sold coupon wanted (no 0-0 slab percent)';
    }

    /** @param  array<string, mixed>  $p */
    private function logChange(Ebay1CouponService $svc, array $p, bool $dry, bool $removalsOnly, ?string $salesCheckedAt, ?float $baseAge): void
    {
        $svc->zsLog('info', 'automation_eligibility_change', [
            'sku' => $p['sku'], 'item_id' => $p['item_id'],
            'action' => $p['on'] ? 'enrol' : 'remove',
            'prev_el30' => $p['prev_el30'], 'el30' => $p['el30'], 'el30_page' => $p['el30_page'], 'el30_live_sales' => $p['el30_live_sales'],
            'inv' => $p['inv'], 'prev_eligible' => $p['prev_eligible'], 'eligible' => $p['eligible'],
            'saved_code' => $p['saved_code'], 'wanted_code' => $p['wanted_code'], 'ghost_state' => $p['ghost'],
            'reason' => $p['reason'], 'sales_checked_at' => $salesCheckedAt, 'page_el30_age_hours' => $baseAge,
            'dry_run' => $dry, 'removals_only' => $removalsOnly,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function rememberEl30(string $key, array $rows, bool $write): void
    {
        if (! $write) {
            return;
        }
        $map = [];
        foreach ($rows as $row) {
            $sku = $this->rows->skuOf($row);
            if ($sku !== '') {
                $map[$sku] = (float) $row['eBay L30'];
            }
        }
        Cache::forever($key, $map);
    }

    private function failKey(string $channel, string $sku, string $want): string
    {
        return 'ebay-coupon-automation-failed:'.$channel.':'.md5(strtoupper(trim($sku)).'|'.$want);
    }

    private function markFailed(string $channel, string $sku, string $want): void
    {
        if ($sku !== '') {
            Cache::put($this->failKey($channel, $sku, $want), 1, now()->addMinutes(self::FAIL_COOLDOWN_MINUTES));
        }
    }

    /**
     * @param  array<string, mixed>  $s
     * @return array<string, mixed>
     */
    private function skip(Ebay1CouponService $svc, array $s, string $reason, string $message, callable $log): array
    {
        $s['status'] = 'skipped';
        $s['skipped_reason'] = $reason;
        $s['finished_at'] = now()->toIso8601String();
        $svc->zsLog('info', 'automation_run_skipped', ['reason' => $reason, 'started_at' => $s['started_at']]);
        $log($message);

        return $s;
    }

    /** @return array<string, mixed> */
    private function emptyStats(string $channel, bool $dry, bool $removalsOnly, bool $reconcile): array
    {
        return [
            'channel' => $channel, 'status' => 'pending', 'skipped_reason' => null,
            'dry_run' => $dry, 'removals_only' => $removalsOnly, 'reconcile_orphans' => $reconcile,
            'started_at' => now()->toIso8601String(), 'finished_at' => null, 'seconds' => null,
            'sales_probe_ok' => false, 'sales_checked_at' => null, 'probe_orders' => 0, 'base_age_hours' => null, 'stale_metrics' => false,
            'skus' => 0, 'eligible' => 0, 'in_sync' => 0, 'wanted_on' => 0, 'wanted_off' => 0, 'sent' => 0,
            'enrolled' => 0, 'already_on' => 0, 'removed' => 0, 'already_off' => 0, 'failed' => 0,
            'blocked_stale' => 0, 'throttled' => 0, 'deferred' => 0, 'out_of_scope' => 0, 'no_listing' => 0,
            'skipped_prmt' => 0, 'kept_stacked' => 0, 'ghosts' => 0,
            'orphans' => 0, 'orphans_removed' => 0, 'orphans_adopted' => 0,
            'api_failures' => 0, 'retries' => 0, 'pending_retries' => 0,
            'errors' => [], 'planned' => [], 'orphan_list' => [],
        ];
    }

    /** @param  array<string, mixed>  $s */
    private function summaryLine(array $s): string
    {
        if ($s['status'] === 'skipped') {
            return $s['channel'].': skipped ('.$s['skipped_reason'].').';
        }

        return sprintf(
            '%s: %s%s. %d SKUs; eligible (EL30 = 0) %d; enrolled %d (already on %d); removed %d (already off %d); in sync %d; wanted on %d / off %d; blocked by stale data %d; orphans %d (removed %d, adopted %d); ghosts %d; failed %d; retries %d; deferred %d; sales read %s; page E L30 age %s h.',
            $s['channel'],
            $s['status'],
            $s['dry_run'] ? ' (dry run, nothing sent)' : '',
            $s['skus'], $s['eligible'], $s['enrolled'], $s['already_on'], $s['removed'], $s['already_off'], $s['in_sync'],
            $s['wanted_on'], $s['wanted_off'], $s['blocked_stale'], $s['orphans'], $s['orphans_removed'], $s['orphans_adopted'],
            $s['ghosts'], $s['failed'], $s['retries'], $s['deferred'],
            $s['sales_probe_ok'] ? 'ok' : 'FAILED', $s['base_age_hours'] ?? '?'
        );
    }
}
