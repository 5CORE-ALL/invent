<?php

namespace App\Services;

use App\Http\Controllers\MarketPlace\FaireController;
use App\Models\ChannelTabulatorColumnSetting;
use App\Models\FaireDataView;
use App\Models\FaireMetric;
use App\Support\AmazonDilGroiRule;
use App\Support\EbayRuleSprice;
use App\Support\NegativeSnroiPushGuard;
use App\Support\PushedListingPrice;
use App\Support\SpriceActiveRule;
use App\Support\StdPrcVsDilPricer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Faire Std prc vs dil stack → SPRICE → Faire wholesale price API (page not required).
 *
 * Same steps as AmazonSprcDilAutoPushService / PurchasingPowerSprcDilAutoPushService, with Faire as the source:
 *  S PRC = Std Prc × (1 − (Age Disc + Dil Disc + B Disc + 0 Sold Disc + CVR Disc + Rev Disc) / 100)
 *  Std Prc under $15 uses half of each rule discount (0.5×). B Disc stays at the full Disc %.
 *  Std Prc is the maximum. 0 Sold = AL30 (Faire orders), same as the page.
 *  Faire profit has no Ship (same as /faire-pricing), and there is no LMP, no ads and no Amz rule on Faire.
 *  Never pushes a price whose SNROI is below 0 (NegativeSnroiPushGuard). The S PRC is still saved.
 *
 * Flow, same as Amazon:
 *  - Twice-daily run: skips a SKU whose last pushed price already equals the target.
 *  - Live pull (same as Amazon): after every push the live Faire wholesale price is read back into the Price column,
 *    and the blue catch-up pulls it first, so a SKU where Faire is already right is repaired instead of re-pushed.
 *  - Blue catch-up run (faire:push-blue-prices): SKUs whose Faire Price ≠ S PRC are pushed again once the
 *    cooldown has passed.
 *
 * Rows come from FaireController::getFairePricingData(), the same rows /faire-pricing shows.
 */
class FaireSprcDilAutoPushService
{
    public const LOCK_KEY = 'faire-sprc-dil-auto-push-run';

    /** @var array<string, FaireDataView>|null */
    private ?array $viewsByNorm = null;

    /** @var array<string, FaireMetric>|null */
    private ?array $metricsByNorm = null;

    /**
     * @param  list<string>|null  $onlySkus  Uppercase SKUs; null = all listed candidates
     * @param  callable(string): void|null  $logger
     * @return array<string, mixed>
     */
    public function run(
        bool $dryRun = false,
        bool $skipPush = false,
        ?int $limit = null,
        int $sleepMs = 300,
        ?array $onlySkus = null,
        ?callable $logger = null,
        bool $pushAll = false,
        bool $blueCatchUp = false,
        int $cooldownMinutes = 60,
        int $errorCooldownMinutes = 120,
        int $maxPushes = 0
    ): array {
        StdPrcVsDilPricer::flush();
        // Both OFF: the save-only runs do not reprice. The 10-minute push still sends the saved S PRC where the live price differs.
        $rulesOff = SpriceActiveRule::forChannel('faire') === 'none';
        if ($rulesOff && ! $blueCatchUp) {
            $this->log($logger, 'Skipped: Sprc Dil and Std prc vs dil are both OFF');

            return SpriceActiveRule::noneSummary($dryRun, $skipPush);
        }
        if ($rulesOff) {
            $this->log($logger, 'Rules off: push the saved S PRC where it still differs from the live price.');
            $pricer = null;
            $dilContext = null;
        } else {
            $pricer = StdPrcVsDilPricer::forChannel('faire');
            // The page switch decides the S PRC rule: Std prc vs dil, or the Sprc Dil modal (slab + CVR overlay + Diff + Std max).
            $dilContext = SpriceActiveRule::usesStdPrc('faire') ? null : $this->loadDilContext();

            $this->log($logger, $dilContext !== null
                ? 'Faire S PRC rule = Sprc Dil (Dil slab Target SNROI + CVR overlay + Diff, no Ship, Std max)'
                : 'Loaded Faire Std prc vs dil (faire_std_prc_vs_dil) → Age/Dil/B/0 Sold/CVR/Rev Disc');
        }

        $stats = [
            'candidates' => 0,
            'applied' => 0,
            'pushed' => 0,
            'skipped_unchanged' => 0,
            'price_repaired' => 0,
            'skipped' => 0,
            'push_failed' => 0,
            'errors' => [],
        ];

        try {
            $rows = $this->loadCandidates($limit, $onlySkus);
            // Prices set by hand in the Price Increase modal are not recomputed / overwritten by this run
                if (empty($onlySkus) && ! $rulesOff) {
                    $rows = \App\Services\Support\ManualSpriceFlag::withoutManual($rows, \App\Models\FaireDataView::class, 'value');
                }
        } catch (Throwable $e) {
            $stats['errors'][] = 'load: '.$e->getMessage();
            $this->log($logger, '✗ Load failed: '.$e->getMessage());

            return ['dry_run' => $dryRun, 'skip_push' => $skipPush, 'stats' => $stats];
        }

        // Save-only run (rules saved on the page): write the new S PRC for EVERY SKU, nothing is pushed.
        // It must not be blocked by a running push, nor skip a SKU for a push cooldown, or the old (uncapped)
        // S PRC stays on the page after "Save and Apply".
        $saveOnly = $skipPush && ! $dryRun;

        $lock = Cache::lock($saveOnly ? self::LOCK_KEY.'-save-only' : self::LOCK_KEY, $saveOnly ? 900 : 10800);
        if (! $lock->get()) {
            $this->log($logger, 'Skipped: another Faire Sprc Dil push is already running');
            $stats['errors'][] = 'lock: already running';

            return ['dry_run' => $dryRun, 'skip_push' => $skipPush, 'stats' => $stats];
        }

        $stats['candidates'] = count($rows);
        $this->log($logger, "Found {$stats['candidates']} candidate SKU(s) with INV > 0 listed on Faire");

        $canPush = ! $dryRun && ! $skipPush;
        if ($canPush && ! $this->apiConfigured()) {
            $stats['errors'][] = 'Faire API credentials are missing in .env';
            $this->log($logger, '✗ Faire API is not configured — saving S PRC only, no push');
            $canPush = false;
        }

        $total = count($rows);

        try {
            foreach ($rows as $i => $row) {
                try {
                    $computed = $rulesOff
                        ? SpriceActiveRule::savedPushTarget($row)
                        : $this->computeTarget($row, $pricer, $dilContext);
                    if ($computed === null) {
                        $stats['skipped']++;
                        continue;
                    }
                    $sprice = (float) $computed['sprice'];

                    if (PushedListingPrice::same($row['price'] ?? 0, $sprice)) {
                        // Live Faire Price already equals the target. Keep the saved S PRC in step, no push.
                        if (! $dryRun && ! PushedListingPrice::same($row['sprice'] ?? 0, $sprice)) {
                            $this->saveSprice($row, $computed, 'pushed');
                            $stats['applied']++;
                        }
                        $stats['skipped_unchanged']++;
                        continue;
                    }

                    if ($saveOnly) {
                        // No push cooldown / unchanged skip: fall through to saveSprice() below.
                    } elseif ($blueCatchUp) {
                        // Headless "Push on reload": SKUs whose Faire Price ≠ S PRC. The twice-daily run skips a SKU
                        // whose last pushed price already equals the target, so a Price that stayed different
                        // afterwards (Faire reverted it, or the link map re-read an older price) is picked up here.
                        if ($maxPushes > 0 && $stats['pushed'] + $stats['push_failed'] >= $maxPushes) {
                            $this->log($logger, "Reached max pushes ({$maxPushes}) — rest next run");
                            break;
                        }
                        if (! empty($row['push_error_at']) && $this->withinCooldown((string) $row['push_error_at'], $errorCooldownMinutes)) {
                            // Faire rejected the last push — retry the push after the cooldown, not every run.
                            // The S PRC itself is still kept in step with the rules.
                            if (! $dryRun && ! PushedListingPrice::same($row['sprice'] ?? 0, $sprice)) {
                                $this->saveSprice($row, $computed, 'applied');
                                $stats['applied']++;
                            }
                            $stats['skipped']++;
                            continue;
                        }
                        if ($this->withinCooldown((string) ($row['pushed_at'] ?? ''), $cooldownMinutes)) {
                            // Pushed recently and Price still differs: do not push again every 10 minutes. The S PRC is
                            // still saved from the rules, so the page never keeps an old S PRC.
                            if (! $dryRun && ! PushedListingPrice::same($row['sprice'] ?? 0, $sprice)) {
                                $this->saveSprice($row, $computed, 'applied');
                                $stats['applied']++;
                            }
                            $stats['skipped_unchanged']++;
                            continue;
                        }
                    } elseif (! $pushAll && $this->isUnchanged($row, $computed)) {
                        // Last push already equals the target. Refresh the live Faire Price column, no push.
                        // The blue catch-up handles a Price that stayed different.
                        if (! $dryRun && $canPush) {
                            $pull = $this->pullLive((string) $row['sku']);
                            if ($pull && ! empty($pull['success'])) {
                                $stats['price_repaired']++;
                            }
                            if ($sleepMs > 0) {
                                usleep($sleepMs * 1000);
                            }
                        }
                        $stats['skipped_unchanged']++;
                        continue;
                    }

                    // The blue catch-up runs every 10 min: only rewrite the saved S PRC when it changed.
                    if (! $dryRun && (! $blueCatchUp || ! PushedListingPrice::same($row['sprice'] ?? 0, $sprice))) {
                        $this->saveSprice($row, $computed, 'applied');
                    }
                    $stats['applied']++;

                    if (! $canPush) {
                        continue;
                    }

                    if (NegativeSnroiPushGuard::shouldSkip('faire', (string) $row['sku'], $sprice)) {
                        $stats['skipped']++;
                        $this->log($logger, 'Skip '.$row['sku'].': negative SNROI');
                        continue;
                    }

                    if ($blueCatchUp) {
                        // Pull the live Faire price first: Faire may already be right and only the Price column
                        // stale (link map not synced yet). A matching live price is written, no push.
                        $pull = $this->pullLive((string) $row['sku'], $sprice);
                        if ($sleepMs > 0) {
                            usleep($sleepMs * 1000);
                        }
                        if ($pull && ! empty($pull['success']) && PushedListingPrice::same($pull['price'] ?? 0, $sprice)) {
                            $stats['price_repaired']++;
                            $stats['skipped_unchanged']++;
                            $this->saveSprice($row, $computed, 'pushed');
                            continue;
                        }
                    }

                    $this->pushOne($row, $computed, $stats, $logger);
                    if ($sleepMs > 0) {
                        usleep($sleepMs * 1000);
                    }
                } catch (Throwable $e) {
                    $stats['push_failed']++;
                    $stats['errors'][] = ($row['sku'] ?? '').': '.$e->getMessage();
                    Log::error('[FaireSprcDilAutoPush] exception', [
                        'sku' => $row['sku'] ?? '',
                        'error' => $e->getMessage(),
                    ]);
                }

                if ($logger && (($i + 1) % 100 === 0 || ($i + 1) === $total)) {
                    $this->log($logger, 'Progress '.($i + 1)."/{$total} (pushed {$stats['pushed']}, unchanged {$stats['skipped_unchanged']})");
                }
            }

            $this->log($logger, sprintf(
                'Done: applied=%d pushed=%d unchanged=%d repaired=%d skipped=%d failed=%d%s',
                $stats['applied'],
                $stats['pushed'],
                $stats['skipped_unchanged'],
                $stats['price_repaired'],
                $stats['skipped'],
                $stats['push_failed'],
                ($dryRun || $skipPush) ? ' [no Faire push]' : ''
            ));

            return ['dry_run' => $dryRun, 'skip_push' => $skipPush, 'stats' => $stats];
        } finally {
            optional($lock)->release();
        }
    }

    /**
     * Page S PRC formula (INV > 0 child SKUs): Std rule, Std is the maximum.
     * Faire profit has no Ship, and there is no LMP, ads or Amz rule.
     *
     * With a $dilContext (the Sprc Dil switch is ON) the Sprc Dil modal rules price it instead.
     *
     * @param  array<string, mixed>  $row
     * @param  array{rules:list<array<string,mixed>>,cvr_adj:?array,diff_adj:?array,lmp_cap:?array}|null  $dilContext
     * @return array{sprice:float,base:float,margin:float,lp:float}|null
     */
    public function computeTarget(array $row, ?StdPrcVsDilPricer $pricer = null, ?array $dilContext = null): ?array
    {
        $inv = (float) ($row['inv'] ?? 0);
        if (! ($inv > 0)) {
            return null;
        }
        // Clearance SKUs (Inv days clearance = YES) are priced ONLY from the Clearance Target NROI% (Sprc Dil modal, last row),
        // in Std prc vs dil and Sprc Dil alike: (LP × (1 + NROI%)) ÷ take-home. No Ship, no slab, Diff or Std rule.
        if ((new StdPrcVsDilPricer([], 'faire'))->isClearanceRow($row)) {
            return $this->computeClearanceTarget($row);
        }
        if ($dilContext !== null) {
            return $this->computeDilTarget($row, $dilContext);
        }
        $std = (float) ($row['standard_price'] ?? 0);
        if (! ($std > 0)) {
            return null;
        }
        $lp = (float) ($row['lp'] ?? 0);
        $margin = (float) ($row['margin'] ?? 0);
        if ($margin > 1) {
            $margin /= 100;
        }
        if (! ($margin > 0 && $margin <= 1)) {
            $margin = 0.75;
        }

        $pricer ??= StdPrcVsDilPricer::forChannel('faire');
        // Age / Dil / B / 0 Sold / CVR / Rev discounts, then clearance SKUs keep the discount price.
        $pricerRow = [
            'sku' => (string) ($row['sku'] ?? ''),
            'inv' => $inv,
            'dil' => (float) ($row['dil'] ?? 0),
            'std_price' => $std,
            'age_days' => $row['age_days'] ?? null,
            'cvr' => 0.0,
            'reviews' => 0.0,
            // 0 Sold = AL30 (Faire orders L30), same as the page.
            'al30' => (float) ($row['al30'] ?? 0),
            'lp' => $lp,
            'ship' => 0.0,
            // S PRC = calc − Ship (Shipping Master "Ship"). Taken off inside the pricer before the SNROI cap, so the
            // cap judges the S PRC that is really saved and pushed.
            'ship_off' => max(0.0, (float) ($row['ship'] ?? 0)),
            'margin' => $margin,
            'ads' => 0.0,
        ];
        if (array_key_exists('clearance', $row)) {
            $pricerRow['clearance'] = $row['clearance'];
        }
        $effective = $pricer->priceFromRow($pricerRow);
        if ($effective === null || ! ($effective > 0)) {
            return null;
        }

        // No LMP cap and no eBay / Amazon caps. Std Prc is the maximum.
        $capped = AmazonDilGroiRule::capToStdWhenNoLmp($effective, 0.0, max($std, $effective));

        if (! is_finite($capped) || $capped < 0.01) {
            return null;
        }

        return [
            'sprice' => round($capped, 2),
            'base' => round($std, 2),
            'margin' => $margin,
            'lp' => $lp,
        ];
    }

    /**
     * Clearance SKU: LP × (1 + Clearance NROI%) ÷ take-home. No Ship (Faire profit has none), no Ads, no LMP, no Std maximum.
     *
     * @param  array<string, mixed>  $row
     * @return array{sprice:float,base:float,margin:float,lp:float}|null
     */
    protected function computeClearanceTarget(array $row): ?array
    {
        $margin = (float) ($row['margin'] ?? 0);
        if ($margin > 1) {
            $margin /= 100;
        }
        if (! ($margin > 0 && $margin <= 1)) {
            $margin = 0.75;
        }
        $lp = (float) ($row['lp'] ?? 0);
        if (! ($lp > 0)) {
            return null;
        }
        // A row may carry its own clearance_nroi (tests); otherwise the saved Sprc Dil modal value.
        $nroi = isset($row['clearance_nroi']) && is_numeric($row['clearance_nroi']) ? (float) $row['clearance_nroi'] : $this->clearanceNroi();
        $price = round(($lp * (1 + max(0.0, $nroi) / 100)) / $margin, 2);
        if (! is_finite($price) || $price < 0.01) {
            return null;
        }

        return [
            'sprice' => $price,
            'base' => round((float) ($row['standard_price'] ?? 0), 2),
            'margin' => $margin,
            'lp' => $lp,
        ];
    }

    /** Clearance Target NROI% saved with the Faire Sprc Dil rules (last row of the modal). Default 0. */
    protected function clearanceNroi(): float
    {
        $row = ChannelTabulatorColumnSetting::query()->where('channel_name', 'faire_dil_vs_groi')->first();
        $unpacked = AmazonDilGroiRule::unpackStored(is_array($row?->visibility) ? $row->visibility : null);
        $n = $unpacked['clearance_nroi'] ?? null;

        return (is_numeric($n) && (float) $n >= 0) ? (float) $n : 0.0;
    }

    /**
     * Sprc Dil switch ON, same as the page (ebay-sprc-dil + /amazon-tabulator-view order):
     * Dil slab Target SNROI, CVR overlay (only with views, no L60 CVR so the level thresholds), Diff points, then
     * price = LP x (1 + Target%) / take-home. No Ship (it is only taken off in Std prc vs dil), no Ads, no LMP, no Amz.
     * Std Prc is the maximum. A SKU whose Dil is outside every slab has no Sprc Dil price. Clearance SKUs are priced.
     *
     * @param  array<string, mixed>  $row
     * @param  array{rules:list<array<string,mixed>>,cvr_adj:?array,diff_adj:?array,lmp_cap:?array}  $ctx
     * @return array{sprice:float,base:float,margin:float,lp:float}|null
     */
    protected function computeDilTarget(array $row, array $ctx): ?array
    {
        $margin = (float) ($row['margin'] ?? 0);
        if ($margin > 1) {
            $margin /= 100;
        }
        if (! ($margin > 0 && $margin <= 1)) {
            $margin = 0.75;
        }
        $lp = (float) ($row['lp'] ?? 0);
        if (! ($lp > 0)) {
            return null;
        }
        $std = round((float) ($row['standard_price'] ?? 0), 2);
        $dil = (float) ($row['dil'] ?? 0);

        $rule = AmazonDilGroiRule::match($dil, $ctx['rules']);
        if ($rule === null) {
            return null;
        }
        $target = (float) $rule['groi'];
        if ((float) ($row['views'] ?? 0) > 0) {
            $target = AmazonDilGroiRule::adjustGroiForCvrLevel($target, (float) ($row['cvr'] ?? 0), $ctx['cvr_adj'] ?? null);
        }
        $target = max(0.0, round($target, 2));
        // Ageing Rule: the SKU's age band adds its points to the Target NROI, after the CVR overlay and before the Diff rule.
        if (is_array($ctx['age_adj'] ?? null) && $ctx['age_adj'] !== []) {
            $target = AmazonDilGroiRule::adjustGroiForAge(
                $target,
                is_numeric($row['age_days'] ?? null) ? (float) $row['age_days'] : null,
                $ctx['age_adj']
            );
        }
        $diffPct = EbayRuleSprice::stdPriceDiffPct($std, (float) ($row['price'] ?? 0));
        $target = max(0.0, round($target + AmazonDilGroiRule::diffAdjPoints($diffPct, $ctx['diff_adj'] ?? null), 2));

        $raw = round(($lp * (1 + $target / 100)) / $margin, 2);
        if (! is_finite($raw) || $raw < 0.01) {
            return null;
        }
        $capped = ($std > 0 && $raw > $std) ? $std : $raw;
        if (! is_finite($capped) || $capped < 0.01) {
            return null;
        }

        return [
            'sprice' => round($capped, 2),
            'base' => $std,
            'margin' => $margin,
            'lp' => $lp,
        ];
    }

    /**
     * The Sprc Dil modal settings saved for Faire: slabs, CVR overlay and Diff rule.
     *
     * @return array{rules:list<array<string,mixed>>,cvr_adj:?array,diff_adj:?array,lmp_cap:?array}
     */
    protected function loadDilContext(): array
    {
        $row = ChannelTabulatorColumnSetting::query()->where('channel_name', 'faire_dil_vs_groi')->first();
        $saved = is_array($row?->visibility) ? $row->visibility : null;
        $unpacked = AmazonDilGroiRule::unpackStored($saved);
        $rules = $unpacked['rules'] === []
            ? AmazonDilGroiRule::defaultsForChannel('faire')
            : AmazonDilGroiRule::ensureZeroToZero($unpacked['rules']);

        return [
            'rules' => $rules,
            'cvr_adj' => $unpacked['cvr_adj'] ?? null,
            'diff_adj' => $unpacked['diff_adj'] ?? null,
            'lmp_cap' => $unpacked['lmp_cap'] ?? null,
            'age_adj' => $unpacked['age_adj'] ?? null,
        ];
    }

    /**
     * Same rows as /faire-pricing. Listed on Faire, INV > 0, child SKUs only.
     *
     * @param  list<string>|null  $onlySkus
     * @return list<array<string, mixed>>
     */
    protected function loadCandidates(?int $limit, ?array $onlySkus): array
    {
        $want = null;
        if ($onlySkus !== null && $onlySkus !== []) {
            $want = array_flip(array_map(
                static fn ($s) => strtoupper(trim((string) $s)),
                $onlySkus
            ));
        }

        $ageDays = app(\App\Http\Controllers\ProductMaster\InvDaysController::class);
        $agePushBySku = [];
        $ageLastSaleBySku = [];
        try {
            $ageSources = $ageDays->ageDaySources();
            $agePushBySku = $ageSources['push'] ?? [];
            $ageLastSaleBySku = $ageSources['last_sale'] ?? [];
        } catch (Throwable $e) {
            Log::warning('[FaireSprcDilAutoPush] age days lookup failed', ['error' => $e->getMessage()]);
        }

        $res = app(FaireController::class)->getFairePricingData(new Request());
        $pageRows = method_exists($res, 'getData') ? $res->getData(true) : [];
        if (! is_array($pageRows) || isset($pageRows['error'])) {
            throw new \RuntimeException('Faire pricing data load failed'.(is_array($pageRows) && isset($pageRows['error']) ? ': '.$pageRows['error'] : ''));
        }

        $out = [];
        $seen = [];
        foreach ($pageRows as $r) {
            if (! is_array($r) || ! empty($r['is_parent'])) {
                continue;
            }
            $sku = trim((string) ($r['sku'] ?? ''));
            $key = strtoupper($sku);
            if ($sku === '' || isset($seen[$key]) || str_contains($key, 'PARENT')) {
                continue;
            }
            if ($want !== null && ! isset($want[$key])) {
                continue;
            }
            $inv = (float) ($r['inv'] ?? 0);
            $price = (float) ($r['price'] ?? 0);
            if (! ($inv > 0) || ! ($price > 0) || ! empty($r['is_missing_faire'])) {
                continue;
            }
            $seen[$key] = true;

            $status = strtolower((string) ($r['push_status'] ?? ''));
            $statusAt = $r['push_status_at'] ?? null;

            $out[] = [
                'sku' => $sku,
                'product_id' => $r['product_id'] ?? null,
                'price' => $price,
                'inv' => $inv,
                // Same as the page Dil: raw (OV L30 / INV) × 100, not rounded before slab match.
                'dil' => ((float) ($r['ov_l30'] ?? 0) / $inv) * 100,
                'al30' => (float) ($r['al30'] ?? 0),
                'views' => (float) ($r['views'] ?? 0),
                'cvr' => (float) ($r['cvr'] ?? 0),
                'lp' => (float) ($r['lp'] ?? 0),
                'ship' => (float) ($r['ship'] ?? 0),
                'margin' => (float) ($r['_margin'] ?? 0),
                'age_days' => $ageDays->ageDays($sku, $inv, $agePushBySku, $ageLastSaleBySku),
                'standard_price' => (float) ($r['standard_price'] ?? 0),
                'sprice' => (float) ($r['sprice'] ?? 0),
                'pushed_value' => isset($r['sprice_pushed_value']) && is_numeric($r['sprice_pushed_value'])
                    ? (float) $r['sprice_pushed_value']
                    : null,
                // Last successful push time. Kept when a later push failed, so a recent push is not repeated early.
                'pushed_at' => $r['sprice_pushed_at'] ?? ($status === 'pushed' ? $statusAt : null),
                'push_error_at' => $status === 'error' ? $statusAt : null,
            ];

            if ($limit !== null && $limit > 0 && count($out) >= $limit) {
                break;
            }
        }

        usort($out, static fn ($a, $b) => strnatcasecmp($a['sku'], $b['sku']));

        return $out;
    }

    /**
     * Last push already equals the target.
     *
     * @param  array<string, mixed>  $row
     * @param  array{sprice:float}  $computed
     */
    protected function isUnchanged(array $row, array $computed): bool
    {
        return PushedListingPrice::same($row['pushed_value'] ?? null, $computed['sprice']);
    }

    protected function withinCooldown(string $at, int $cooldownMinutes): bool
    {
        if ($cooldownMinutes <= 0 || $at === '') {
            return false;
        }
        try {
            return Carbon::parse($at)->gt(now()->subMinutes($cooldownMinutes));
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Save S PRC the way the page does (faire_data_views.value): SPRICE + SGPFT / SROI + status.
     * SGPFT / SROI have no Ship, same as FaireController::saveFaireSpriceUpdates.
     *
     * @param  array<string, mixed>  $row
     * @param  array{sprice:float,margin:float,lp:float}  $computed
     */
    protected function saveSprice(array $row, array $computed, string $status = 'applied'): void
    {
        $sku = trim((string) ($row['sku'] ?? ''));
        if ($sku === '') {
            return;
        }
        $view = $this->findView($sku);
        $existing = $this->decodeValue($view->value);

        $sprice = round((float) $computed['sprice'], 2);
        $margin = (float) $computed['margin'];
        $lp = (float) $computed['lp'];
        $sgpft = $sprice > 0 ? (int) round((($sprice * $margin - $lp) / $sprice) * 100) : 0;
        $sroi = $lp > 0 ? (int) round((($sprice * $margin - $lp) / $lp) * 100) : 0;
        $now = now()->toDateTimeString();

        $existing['SPRICE'] = $sprice;
        $existing['SGPFT'] = $sgpft;
        $existing['SROI'] = $sroi;
        $existing['SPRICE_STATUS'] = $status;
        $existing['SPRICE_STATUS_UPDATED_AT'] = $now;
        if ($status === 'pushed') {
            $existing['PUSH_STATUS'] = 'pushed';
            $existing['PUSH_STATUS_UPDATED_AT'] = $now;
            $existing['SPRICE_PUSHED_VALUE'] = $sprice;
        } else {
            // A new S PRC invalidates the earlier push tick (same as the page save).
            unset($existing['PUSH_STATUS'], $existing['PUSH_STATUS_UPDATED_AT']);
        }

        $this->persistView($view, $existing);
    }

    /**
     * Push one SKU through FaireApiService::updateSkuWholesalePrice (same call as the old page push), then stamp
     * the result and move the local Price column to the pushed price.
     *
     * @param  array<string, mixed>  $row
     * @param  array{sprice:float}  $computed
     * @param  array<string, mixed>  $stats
     * @param  callable(string): void|null  $logger
     */
    protected function pushOne(array $row, array $computed, array &$stats, ?callable $logger): void
    {
        $sku = (string) $row['sku'];
        $price = round((float) $computed['sprice'], 2);
        $result = $this->pushPrice($sku, $price, isset($row['product_id']) ? (string) $row['product_id'] : null);

        if (! empty($result['success'])) {
            $stats['pushed']++;
            $this->savePushMeta($sku, 'pushed', $price);
            $this->syncMetricPrice($sku, $price);
            // Immediate live pull (same as Amazon). The Price column is only overwritten when Faire shows the
            // pushed price, so a read that is still catching up cannot undo the push.
            $pull = $this->pullLive($sku, $price);
            if ($pull && empty($pull['success']) && isset($pull['price']) && $pull['price'] > 0) {
                $this->log($logger, 'Pulled '.$sku.': Faire shows $'.number_format((float) $pull['price'], 2).', pushed $'.number_format($price, 2));
            }

            return;
        }

        $stats['push_failed']++;
        $err = (string) ($result['message'] ?? 'Faire price push failed');
        $stats['errors'][] = $sku.': '.$err;
        $this->log($logger, 'Push failed '.$sku.': '.$err);
        Log::error('Faire Sprc Dil push failed', ['sku' => $sku, 'price' => $price, 'error' => $err]);
        $this->savePushMeta($sku, 'error', null);
    }

    /**
     * Live Faire wholesale price (GET /products/{id}). With an expected price the Price column only moves when
     * Faire shows it; without one the live price is written as is.
     *
     * @return array{success?:bool,price?:?float,message?:string}|null
     */
    protected function pullLive(string $sku, ?float $expected = null): ?array
    {
        try {
            return app(ChannelPushedPricePullService::class)
                ->pullSkus('faire', [$sku], $expected !== null ? [strtoupper(trim($sku)) => $expected] : [])[0] ?? null;
        } catch (Throwable $e) {
            Log::warning('[FaireSprcDilAutoPush] live price pull failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return null;
        }
    }

    protected function apiConfigured(): bool
    {
        try {
            return app(FaireApiService::class)->isConfigured();
        } catch (Throwable $e) {
            return false;
        }
    }

    /** @return array{success?:bool,message?:string} */
    protected function pushPrice(string $sku, float $price, ?string $productId): array
    {
        try {
            $productId = $productId !== null && trim($productId) !== '' ? trim($productId) : null;

            return app(FaireApiService::class)->updateSkuWholesalePrice($sku, $price, $productId);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** Keep faire_metric.price (the page Price column) in step with what Faire now has. */
    protected function syncMetricPrice(string $sku, float $price): void
    {
        try {
            if ($this->metricsByNorm === null) {
                $this->metricsByNorm = [];
                if (Schema::hasTable('faire_metric')) {
                    foreach (FaireMetric::query()->whereNotNull('sku')->where('sku', '!=', '')->get() as $m) {
                        $this->metricsByNorm[$this->normalizeSku((string) $m->sku)] = $m;
                    }
                }
            }
            $metric = $this->metricsByNorm[$this->normalizeSku($sku)] ?? null;
            if ($metric) {
                $metric->price = round($price, 2);
                $metric->save();
            }
        } catch (Throwable $e) {
            Log::warning('[FaireSprcDilAutoPush] metric price sync failed', ['sku' => $sku, 'error' => $e->getMessage()]);
        }
    }

    /** Status, time and pushed value (same keys as the page push wrote). */
    protected function savePushMeta(string $sku, string $status, ?float $price): void
    {
        try {
            $view = $this->findView($sku);
            $existing = $this->decodeValue($view->value);
            $now = now()->toDateTimeString();
            $existing['SPRICE_STATUS'] = $status;
            $existing['PUSH_STATUS'] = $status;
            $existing['SPRICE_STATUS_UPDATED_AT'] = $now;
            $existing['PUSH_STATUS_UPDATED_AT'] = $now;
            if ($status === 'pushed' && $price !== null && $price > 0) {
                $existing['SPRICE_PUSHED_VALUE'] = $price;
                $existing['SPRICE_PUSHED_AT'] = $now;
                $existing['SPRICE_PUSHED_BY'] = 'Server (Sprc Dil auto push)';
            }
            $this->persistView($view, $existing);
        } catch (Throwable $e) {
            Log::error('[FaireSprcDilAutoPush] status save failed', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * The page joins faire_data_views by the normalized SKU (NBSP / double spaces folded), so match the same way.
     * A new row keeps the trimmed Product Master spelling.
     */
    protected function findView(string $sku): FaireDataView
    {
        if ($this->viewsByNorm === null) {
            $this->viewsByNorm = [];
            foreach (FaireDataView::query()->get() as $v) {
                $this->viewsByNorm[$this->normalizeSku((string) $v->sku)] = $v;
            }
        }
        $key = $this->normalizeSku($sku);

        return $this->viewsByNorm[$key] ?? new FaireDataView(['sku' => trim($sku)]);
    }

    /** @param  array<string, mixed>  $value */
    protected function persistView(FaireDataView $view, array $value): void
    {
        $view->value = $value;
        $view->save();
        $this->viewsByNorm[$this->normalizeSku((string) $view->sku)] = $view;
    }

    /** Same folding as FaireController::normalizeFaireSkuExact. */
    protected function normalizeSku(string $sku): string
    {
        $sku = str_replace(["\xC2\xA0", "\xE2\x80\xAF", "\xA0"], ' ', trim($sku));
        $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $sku);

        return strtoupper(preg_replace('/\s+/u', ' ', $clean !== false ? $clean : $sku));
    }

    /**
     * @return array<string, mixed>
     */
    protected function decodeValue(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    /** @param  callable(string): void|null  $logger */
    protected function log(?callable $logger, string $msg): void
    {
        if ($logger) {
            $logger($msg);
        }
    }
}
