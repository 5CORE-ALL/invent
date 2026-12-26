<?php

namespace App\Services;

use App\Http\Controllers\MarketPlace\PurchasingPowerController;
use App\Models\PurchasingPowerDataView;
use App\Models\ChannelTabulatorColumnSetting;
use App\Support\AmazonDilGroiRule;
use App\Support\EbayRuleSprice;
use App\Support\SpriceActiveRule;
use App\Support\NegativeSnroiPushGuard;
use App\Support\PushedListingPrice;
use App\Support\StdPrcVsDilPricer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Purchasing Power Std prc vs dil stack → SPRICE → MCM price import (page not required).
 *
 * Same steps as AmazonSprcDilAutoPushService, with Purchasing Power as the source:
 *  S PRC = Std Prc × (1 − (Age Disc + Dil Disc + B Disc + 0 Sold Disc + CVR Disc + Rev Disc) / 100)
 *  Std Prc under $15 uses half of each rule discount (0.5×). B Disc stays at the full Disc %.
 *  SNROI Cap (same as Amazon): a Dil slab with a Target SNROI % prices S PRC from that SNROI instead of the discounts.
 *  Clearance SKUs (Inv days clearance = YES) are priced only from the Clearance Target NROI% (Sprc Dil modal, last row):
 *  (LP × (1 + NROI%) + Ship BB) ÷ take-home, saved and pushed like any SKU. No slab, Diff, Std or A Price rule applies.
 *  Clear SPRICE (SPRICE_STATUS = cleared) leaves S PRC blank, including a clearance SKU, until a new price is saved.
 *  No Std Prc maximum. The Amz rule: S PRC never sits below the Amazon price (A Price). Same rule
 *  the page labels "Amz" and MacysAmazonPriceCap applies to the push.
 *  Ship BB is part of profit (same as the page). Purchasing Power has no ads and no LMP, so neither is used.
 *  Sprc Dil switch ON (same as /amazon-tabulator-view, without the LMP cap since this page has no LMP):
 *   Dil slab Target (PP L30 = 0 uses the minimum Target) + Diff points (Std Diff above the saved threshold) →
 *   (LP × (1 + Target%) + Ship BB) ÷ take-home, no Std Prc maximum, then the A Price floor. No Std prc vs dil discounts.
 *  A negative-SNROI price is pushed too, unless the page's "ignore negative SNROI" setting is switched ON (default OFF).
 *
 * Flow, same as Amazon:
 *  - Twice-daily run: skips a SKU whose last pushed price already equals the target.
 *  - Blue catch-up run (purchasing-power:push-blue-prices): SKUs whose PP Price ≠ S PRC are pushed again once the
 *    cooldown has passed. PP Price itself is refreshed by purchasing-power:sync (MCM OF21), so a pushed price shows
 *    in the Price column after the next sync, not right away.
 *
 * Rows come from PurchasingPowerController::getViewData(), the same rows /purchasing-power-pricing shows.
 */
class PurchasingPowerSprcDilAutoPushService
{
    public const LOCK_KEY = 'purchasing-power-sprc-dil-auto-push-run';

    public function __construct(private readonly PurchasingPowerApiService $ppApi) {}

    /** @var array<string, string> Why a requested SKU was left out of the candidates (--sku runs). */
    protected array $skipReasons = [];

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
        // Rules saved a moment ago (a queue worker keeps the old ones in memory) must be read again.
        StdPrcVsDilPricer::flush();
        // Both OFF: Sprc Dil / Std prc vs dil do not reprice. Clearance SKUs still use the Clearance Target NROI%
        // (same as the page), unless Clear SPRICE left that SKU blank. The 10-minute push still sends the saved S PRC
        // for other SKUs where the live price differs.
        $rulesOff = SpriceActiveRule::forChannel('purchasing_power') === 'none';
        if ($rulesOff) {
            $this->log($logger, $blueCatchUp
                ? 'Rules off: clearance SKUs use the Clearance Target NROI%; other SKUs push the saved S PRC where it still differs from the live price.'
                : 'Rules off: Sprc Dil and Std prc vs dil are both OFF. Clearance SKUs still use the Clearance Target NROI%.');
            $pricer = null;
            $dilContext = null;
        } else {
            $pricer = StdPrcVsDilPricer::forChannel('purchasing_power');
            // Sprc Dil ON fills S PRC from Sprc Dil, else Std prc vs dil ON fills it from Std prc vs dil.
            $dilContext = SpriceActiveRule::usesStdPrc('purchasing_power') ? null : $this->loadDilContext();

            $this->log($logger, $dilContext !== null
                ? 'Sprc Dil is ON (purchasing_power_dil_vs_groi) → Dil slab Target + Diff, no Std max, Amz rule'
                : 'Loaded Purchasing Power Std prc vs dil (purchasing_power_std_prc_vs_dil) → Age/Dil/B/0 Sold/CVR/Rev Disc + Amz rule');
        }

        $stats = [
            'candidates' => 0,
            'applied' => 0,
            'pushed' => 0,
            'skipped_unchanged' => 0,
            'skipped' => 0,
            'push_failed' => 0,
            'errors' => [],
        ];

        try {
            $rows = $this->loadCandidates($limit, $onlySkus);
            // Prices set by hand in the Price Increase modal are not recomputed / overwritten by this run
                if (empty($onlySkus) && ! $rulesOff) {
                    $rows = \App\Services\Support\ManualSpriceFlag::withoutManual($rows, \App\Models\PurchasingPowerDataView::class, 'value');
                }
        } catch (Throwable $e) {
            $stats['errors'][] = 'load: '.$e->getMessage();
            $this->log($logger, '✗ Load failed: '.$e->getMessage());

            return ['dry_run' => $dryRun, 'skip_push' => $skipPush, 'stats' => $stats];
        }

        if ($onlySkus !== null && $onlySkus !== []) {
            $found = [];
            foreach ($rows as $cand) {
                $found[strtoupper(trim((string) ($cand['sku'] ?? '')))] = true;
            }
            foreach ($onlySkus as $want) {
                $wantKey = strtoupper(trim((string) $want));
                if (isset($found[$wantKey])) {
                    continue;
                }
                $this->log($logger, $wantKey.': not a candidate — '.($this->skipReasons[$wantKey]
                    ?? 'not found on the page rows (check the SKU spelling, or it is not a child SKU in Product Master)'));
            }
        }

        // The 10-minute blue catch-up has its own short lock. It used to share the 3 h lock of the twice-daily full run, so
        // a long full run (each push waits ~20–40 s for the MCM import), or a run killed without releasing the lock, made
        // every blue run print "already running" and push nothing for hours. A killed blue run now frees itself in 30 min.
        if ($skipPush && ! $dryRun) {
            $lockKey = self::LOCK_KEY.'-save-only';
            $lockSeconds = 10800;
        } elseif ($blueCatchUp) {
            $lockKey = self::LOCK_KEY.'-blue';
            $lockSeconds = 1800;
        } else {
            $lockKey = self::LOCK_KEY;
            $lockSeconds = 10800;
        }
        $lock = Cache::lock($lockKey, $lockSeconds);
        if (! $lock->get()) {
            $this->log($logger, 'Skipped: another Purchasing Power Sprc Dil push is already running');
            $stats['errors'][] = 'lock: already running';

            return ['dry_run' => $dryRun, 'skip_push' => $skipPush, 'stats' => $stats];
        }

        $stats['candidates'] = count($rows);
        $this->log($logger, "Found {$stats['candidates']} candidate SKU(s) with INV > 0 listed on Purchasing Power");

        $canPush = ! $dryRun && ! $skipPush;
        if ($canPush && ! $this->apiConfigured()) {
            $stats['errors'][] = 'Purchasing Power MCM API key/base URL is missing in .env';
            $this->log($logger, '✗ Purchasing Power MCM API is not configured — saving S PRC only, no push');
            $canPush = false;
        }

        $total = count($rows);

        try {
            foreach ($rows as $i => $row) {
                try {
                    $computed = $rulesOff
                        ? $this->targetWhenRulesOff($row, $blueCatchUp)
                        : $this->computeTarget($row, $pricer, $dilContext);
                    if ($onlySkus !== null && $onlySkus !== []) {
                        // Single-SKU run: show the inputs and the result, so a row that looks wrong can be traced.
                        $this->log($logger, $this->explainRow($row, $computed));
                    }
                    if ($computed === null) {
                        $stats['skipped']++;
                        continue;
                    }
                    $sprice = (float) $computed['sprice'];

                    if (PushedListingPrice::same($row['price'] ?? 0, $sprice)) {
                        // Live PP Price already equals the target. Keep the saved S PRC in step, no push.
                        if (! $dryRun && (! PushedListingPrice::same($row['sprice'] ?? 0, $sprice) || ! empty($row['amz_capped']) !== ! empty($computed['amz_capped']))) {
                            $this->saveSprice($row, $computed, 'pushed');
                            $stats['applied']++;
                        }
                        $stats['skipped_unchanged']++;
                        continue;
                    }

                    // Blue run: keep the saved S PRC (and SGPFT / SNPFT) on the current rule every 10 min, even for a SKU
                    // that is still inside the push cooldown. Without this a stale S PRC stays on the page until the cooldown ends.
                    $amzFlagStale = ! empty($row['amz_capped']) !== ! empty($computed['amz_capped']);
                    if ($blueCatchUp && ! $dryRun && (! PushedListingPrice::same($row['sprice'] ?? 0, $sprice) || $amzFlagStale)) {
                        $this->saveSprice($row, $computed, 'applied');
                        $row['sprice'] = $sprice;
                        $stats['refreshed'] = ($stats['refreshed'] ?? 0) + 1;
                    }

                    if ($blueCatchUp) {
                        // Headless "Push on reload": SKUs whose PP Price ≠ S PRC. The twice-daily run skips a SKU
                        // whose last pushed price already equals the target, so a Price that stayed different
                        // afterwards (import rejected, or the offer was edited) is picked up here.
                        if ($maxPushes > 0 && $stats['pushed'] + $stats['push_failed'] >= $maxPushes) {
                            $this->log($logger, "Reached max pushes ({$maxPushes}) — rest next run");
                            break;
                        }
                        if (! empty($row['push_error_at']) && $this->withinCooldown((string) $row['push_error_at'], $errorCooldownMinutes)) {
                            // MCM rejected the last push — retry after the cooldown, not every run.
                            $stats['skipped']++;
                            continue;
                        }
                        if ($this->isUnchanged($row, $computed)
                            && $this->withinCooldown((string) ($row['pushed_at'] ?? ''), $cooldownMinutes)) {
                            // This exact price was pushed and PP Price only follows after the next MCM sync, so give it
                            // time. A changed target (a rule was saved) is pushed at once, same as Amazon.
                            $stats['skipped_unchanged']++;
                            continue;
                        }
                    } elseif (! $pushAll && $this->isUnchanged($row, $computed)) {
                        // Last push already equals the target. The blue catch-up handles a Price that stayed different.
                        $stats['skipped_unchanged']++;
                        continue;
                    }

                    // The blue catch-up runs every 10 min: only rewrite the saved S PRC when it changed.
                    if (! $dryRun && (! $blueCatchUp || ! PushedListingPrice::same($row['sprice'] ?? 0, $sprice) || $amzFlagStale)) {
                        $this->saveSprice($row, $computed, 'applied');
                    }
                    $stats['applied']++;

                    if (! $canPush) {
                        continue;
                    }

                    if (NegativeSnroiPushGuard::shouldSkip('purchasing_power', (string) $row['sku'], $sprice)) {
                        $stats['skipped']++;
                        $this->log($logger, 'Skip '.$row['sku'].': negative SNROI');
                        continue;
                    }

                    $this->pushOne($row, $computed, $stats, $logger);
                    if ($sleepMs > 0) {
                        usleep($sleepMs * 1000);
                    }
                } catch (Throwable $e) {
                    $stats['push_failed']++;
                    $stats['errors'][] = ($row['sku'] ?? '').': '.$e->getMessage();
                    Log::error('[PurchasingPowerSprcDilAutoPush] exception', [
                        'sku' => $row['sku'] ?? '',
                        'error' => $e->getMessage(),
                    ]);
                }

                if ($logger && (($i + 1) % 100 === 0 || ($i + 1) === $total)) {
                    $this->log($logger, 'Progress '.($i + 1)."/{$total} (pushed {$stats['pushed']}, unchanged {$stats['skipped_unchanged']})");
                }
            }

            $this->log($logger, sprintf(
                'Done: applied=%d pushed=%d unchanged=%d skipped=%d failed=%d%s',
                $stats['applied'],
                $stats['pushed'],
                $stats['skipped_unchanged'],
                $stats['skipped'],
                $stats['push_failed'],
                ($dryRun || $skipPush) ? ' [no Purchasing Power push]' : ''
            ));

            return ['dry_run' => $dryRun, 'skip_push' => $skipPush, 'stats' => $stats];
        } finally {
            optional($lock)->release();
        }
    }

    /**
     * One line with the numbers behind a row's S PRC (used by --sku runs).
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>|null  $computed
     */
    protected function explainRow(array $row, ?array $computed): string
    {
        $margin = (float) ($row['margin'] ?? 0);
        if ($margin > 1) {
            $margin /= 100;
        }
        $lp = (float) ($row['lp'] ?? 0);
        $ship = (float) ($row['ship'] ?? 0);
        $line = sprintf(
            '%s: live=%.2f saved=%.2f std=%.2f amz=%.2f lmp=%.2f lp=%.2f ship=%.2f margin=%.2f inv=%s',
            (string) ($row['sku'] ?? ''),
            (float) ($row['price'] ?? 0),
            (float) ($row['sprice'] ?? 0),
            (float) ($row['standard_price'] ?? 0),
            (float) ($row['amz'] ?? 0),
            (float) ($row['lmp'] ?? 0),
            $lp,
            $ship,
            $margin,
            (string) ($row['inv'] ?? 0)
        );
        if ($computed === null) {
            $why = $this->rowSpriceCleared($row) ? 'S PRC was cleared'
                : (! ((float) ($row['inv'] ?? 0) > 0) ? 'INV is 0'
                : (! ((float) ($row['standard_price'] ?? 0) > 0) ? 'Std Prc is blank (Amazon STANDARD_PRICE for this SKU or its Sku Link siblings)' : 'rule gave no price'));

            return $line.' → no target: '.$why;
        }
        $sp = (float) $computed['sprice'];
        $snpft = $sp > 0 ? (($sp * ($margin > 0 ? $margin : 0.80) - $ship - $lp) / $sp) * 100 : 0.0;

        return $line.sprintf(
            ' → target=%.2f snpft=%.1f%% amz_capped=%s',
            $sp,
            $snpft,
            ! empty($computed['amz_capped']) ? 'yes' : 'no'
        );
    }

    /**
     * Page S PRC formula (INV > 0 child SKUs): Std rule (no Std maximum), then the Amz rule
     * (never below A Price). No LMP cap and no ads on Purchasing Power.
     *
     * @param  array<string, mixed>  $row
     * @return array{sprice:float,uncapped:float,amz_capped:bool,base:float,margin:float,lp:float,ship:float}|null
     */
    public function computeTarget(array $row, ?StdPrcVsDilPricer $pricer = null, ?array $dilContext = null): ?array
    {
        $inv = (float) ($row['inv'] ?? 0);
        if (! ($inv > 0)) {
            return null;
        }
        // Clear SPRICE: do not put a rule or clearance price back until a new S PRC is saved.
        if ($this->rowSpriceCleared($row)) {
            return null;
        }
        // Clearance SKUs (Inv days clearance = YES): only the Clearance Target NROI% (last row of the Sprc Dil modal) prices
        // them, in either mode: (LP × (1 + NROI%) + Ship BB) ÷ take-home. No slab, Diff, Std, CVR or A Price rule applies.
        if ($this->rowIsClearance($row)) {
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
        $ship = (float) ($row['ship'] ?? 0);
        $margin = (float) ($row['margin'] ?? 0);
        if ($margin > 1) {
            $margin /= 100;
        }
        if (! ($margin > 0 && $margin <= 1)) {
            $margin = 0.65;
        }

        $pricer ??= StdPrcVsDilPricer::forChannel('purchasing_power');
        // Age / Dil / B / 0 Sold / CVR / Rev discounts, or the SNROI Cap price when the Dil slab has a Target SNROI %.
        // The cap judges the page's SNROI%: (S PRC × take-home − Ship BB − LP) ÷ LP, no Ads%.
        $pricerRow = [
            'sku' => (string) ($row['sku'] ?? ''),
            'inv' => $inv,
            'dil' => (float) ($row['dil'] ?? 0),
            'std_price' => $std,
            'age_days' => $row['age_days'] ?? null,
            'cvr' => 0.0,
            'reviews' => 0.0,
            // 0 Sold = PP L30 (MCM OR11 orders), same as the page.
            'pp_l30' => (float) ($row['pp_l30'] ?? 0),
            // Live PP Price, so the ROI Disc can read this SKU's GROI% at the listing price.
            'price' => (float) ($row['price'] ?? 0),
            'lp' => $lp,
            'ship' => $ship,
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

        // No Std Prc maximum on Purchasing Power: only the Amz floor below limits the price.
        $uncapped = round($effective, 2);

        // Amz rule: S PRC is never below the Amazon price (A Price).
        $amz = round((float) ($row['amz'] ?? 0), 2);
        $amzCapped = $amz > 0 && $uncapped + 0.0001 < $amz;
        $final = $amzCapped ? $amz : $uncapped;

        if (! is_finite($final) || $final < 0.01) {
            return null;
        }

        return [
            'sprice' => round($final, 2),
            'uncapped' => round($uncapped, 2),
            'amz_capped' => $amzCapped,
            'base' => round($std, 2),
            'margin' => $margin,
            'lp' => $lp,
            'ship' => $ship,
        ];
    }

    /**
     * Both rule switches OFF: clearance still prices from the Clearance Target NROI% (the page does the same).
     * Other SKUs keep the saved S PRC, and only the 10-minute catch-up pushes it.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    public function targetWhenRulesOff(array $row, bool $blueCatchUp): ?array
    {
        // Clear SPRICE wins over the clearance price, same as the page.
        if ($this->rowSpriceCleared($row)) {
            return null;
        }
        if ($this->rowIsClearance($row)) {
            // Hand-set price with a saved S PRC stays as saved, same as the page.
            if (! empty($row['sprice_manual']) && (float) ($row['sprice'] ?? 0) >= 0.01) {
                return $blueCatchUp ? SpriceActiveRule::savedPushTarget($row) : null;
            }
            if (! ((float) ($row['inv'] ?? 0) > 0)) {
                return null;
            }

            return $this->computeClearanceTarget($row);
        }

        return $blueCatchUp ? SpriceActiveRule::savedPushTarget($row) : null;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function rowSpriceCleared(array $row): bool
    {
        return strtolower(trim((string) ($row['sprice_status'] ?? ''))) === 'cleared';
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function rowIsClearance(array $row): bool
    {
        return (new StdPrcVsDilPricer([], 'purchasing_power'))->isClearanceRow($row);
    }

    /**
     * Clearance price: only the Clearance Target NROI%, no A Price floor (the page shows the same price).
     *
     * @param  array<string, mixed>  $row
     * @return array{sprice:float,uncapped:float,amz_capped:bool,base:float,margin:float,lp:float,ship:float}|null
     */
    public function computeClearanceTarget(array $row): ?array
    {
        $lp = (float) ($row['lp'] ?? 0);
        $ship = (float) ($row['ship'] ?? 0);
        $margin = (float) ($row['margin'] ?? 0);
        if ($margin > 1) {
            $margin /= 100;
        }
        if (! ($margin > 0 && $margin <= 1)) {
            $margin = 0.65;
        }
        if (! ($lp > 0)) {
            return null;
        }
        // A row may carry its own clearance_nroi (tests); otherwise the saved Sprc Dil modal value.
        $nroi = isset($row['clearance_nroi']) && is_numeric($row['clearance_nroi']) ? (float) $row['clearance_nroi'] : $this->clearanceNroi();
        $price = AmazonDilGroiRule::suggestedPrice($lp, $ship, max(0.0, $nroi), 0.0, $margin);
        if ($price === null || ! is_finite($price) || $price < 0.01) {
            return null;
        }
        $price = round($price, 2);

        return [
            'sprice' => $price,
            'uncapped' => $price,
            'amz_capped' => false,
            'base' => round((float) ($row['standard_price'] ?? 0), 2),
            'margin' => $margin,
            'lp' => $lp,
            'ship' => $ship,
        ];
    }

    /** Clearance Target NROI% saved with the Purchasing Power Sprc Dil rules (last row of the modal). Default 0. */
    protected function clearanceNroi(): float
    {
        $row = ChannelTabulatorColumnSetting::query()->where('channel_name', 'purchasing_power_dil_vs_groi')->first();
        $unpacked = AmazonDilGroiRule::unpackStored(is_array($row?->visibility) ? $row->visibility : null);
        $n = $unpacked['clearance_nroi'] ?? null;

        return (is_numeric($n) && (float) $n >= 0) ? (float) $n : 0.0;
    }

    /**
     * Sprc Dil switch ON, same maths as the page (Dil slab Target + Diff, no Std max, A Price floor). No LMP rule:
     * Purchasing Power has no LMP data.
     *
     * @param  array<string, mixed>  $row
     * @param  array{rules:list<array<string,mixed>>,diff_adj:array}  $ctx
     * @return array{sprice:float,uncapped:float,amz_capped:bool,base:float,margin:float,lp:float,ship:float}|null
     */
    protected function computeDilTarget(array $row, array $ctx): ?array
    {
        $margin = (float) ($row['margin'] ?? 0);
        if ($margin > 1) {
            $margin /= 100;
        }
        if (! ($margin > 0 && $margin <= 1)) {
            $margin = 0.65;
        }
        $rules = $ctx['rules'];
        $dil = (float) ($row['dil'] ?? 0);
        $std = round((float) ($row['standard_price'] ?? 0), 2);
        $amz = round((float) ($row['amz'] ?? 0), 2);
        $lp = (float) ($row['lp'] ?? 0);
        $ship = (float) ($row['ship'] ?? 0);

        // Every INV > 0 SKU uses the Dil-matching slab, including when PP L30 = 0 (Dil = 0 uses the 0–0 slab). That is what
        // the page does and what its Sprc Dil button says. This used to price a 0-sold SKU at the lowest slab Target, so the
        // server price sat below the page price for every 0-sold SKU and the blue alert never cleared.
        $rule = AmazonDilGroiRule::match($dil, $rules);
        $target = $rule !== null ? (float) $rule['groi'] : null;

        if ($target === null) {
            // Out of every slab and the SKU sells: Std Prc is the rule price.
            if (! ($std > 0)) {
                return null;
            }
            $uncapped = $std;
        } else {
            if (! ($lp > 0)) {
                return null;
            }
            // Diff judged against the rule price WITHOUT the boost, not the live PP Price. Read against the live Price,
            // pushing the boosted price lowers the Diff, the boost drops, the price falls, the Diff rises again, and the
            // saved S PRC flip-flops against the page. A listed SKU (live Price > 0) and a Std Prc are still required.
            $target = max(0.0, round($target, 2));
            // Ageing Rule: the SKU's age band points, after the slab and before the Diff rule (same as the page).
            $target = max(0.0, round($target + AmazonDilGroiRule::ageAdjPoints(
                is_numeric($row['age_days'] ?? null) ? (float) $row['age_days'] : null,
                is_array($ctx['age_adj'] ?? null) ? $ctx['age_adj'] : null
            ), 2));
            if ($std > 0 && round((float) ($row['price'] ?? 0), 2) > 0) {
                $base = AmazonDilGroiRule::suggestedPrice($lp, $ship, $target, 0.0, $margin);
                if ($base !== null && $base > 0) {
                    $target += AmazonDilGroiRule::diffAdjPoints(
                        EbayRuleSprice::stdPriceDiffPct($std, $base),
                        $ctx['diff_adj'] ?? null
                    );
                }
            }
            $raw = round(($lp * (1 + $target / 100) + $ship) / $margin, 2);
            if (! is_finite($raw) || $raw < 0.01) {
                return null;
            }
            // No LMP and no Std Prc maximum: only the Amz floor below limits the price.
            $uncapped = $raw;
        }

        $amzCapped = $amz > 0 && $uncapped + 0.0001 < $amz;
        $final = $amzCapped ? $amz : $uncapped;
        if (! is_finite($final) || $final < 0.01) {
            return null;
        }

        return [
            'sprice' => round($final, 2),
            'uncapped' => round($uncapped, 2),
            'amz_capped' => $amzCapped,
            'base' => round($std, 2),
            'margin' => $margin,
            'lp' => $lp,
            'ship' => $ship,
        ];
    }

    /**
     * The Sprc Dil modal settings saved for Purchasing Power: slabs and the Diff rule.
     *
     * @return array{rules:list<array<string,mixed>>,diff_adj:array}
     */
    protected function loadDilContext(): array
    {
        $row = ChannelTabulatorColumnSetting::query()->where('channel_name', 'purchasing_power_dil_vs_groi')->first();
        $saved = is_array($row?->visibility) ? $row->visibility : null;
        $unpacked = AmazonDilGroiRule::unpackStored($saved);
        $rules = $unpacked['rules'] === []
            ? AmazonDilGroiRule::defaultsForChannel('purchasing_power')
            : AmazonDilGroiRule::ensureZeroToZero($unpacked['rules']);

        return ['rules' => $rules, 'diff_adj' => $unpacked['diff_adj'], 'age_adj' => $unpacked['age_adj'] ?? null];
    }

    /**
     * Same rows as /purchasing-power-pricing. Listed on Purchasing Power MCM, INV > 0, child SKUs only.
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
            Log::warning('[PurchasingPowerSprcDilAutoPush] age days lookup failed', ['error' => $e->getMessage()]);
        }

        $res = app(PurchasingPowerController::class)->getViewData(new Request());
        $payload = method_exists($res, 'getData') ? $res->getData(true) : [];
        $pageRows = is_array($payload) ? ($payload['data'] ?? null) : null;
        if (! is_array($pageRows)) {
            throw new \RuntimeException('Purchasing Power pricing data load failed');
        }

        $out = [];
        $seen = [];
        $clearancePricer = new StdPrcVsDilPricer([], 'purchasing_power');
        $manualSkus = \App\Services\Support\ManualSpriceFlag::skus(PurchasingPowerDataView::class, 'value');
        foreach ($pageRows as $r) {
            if (! is_array($r)) {
                continue;
            }
            $sku = trim((string) ($r['(Child) sku'] ?? $r['sku'] ?? ''));
            $key = strtoupper($sku);
            if ($sku === '' || isset($seen[$key]) || str_contains($key, 'PARENT')) {
                continue;
            }
            if ($want !== null && ! isset($want[$key])) {
                continue;
            }
            $inv = (float) ($r['INV'] ?? 0);
            $price = (float) ($r['PP Price'] ?? 0);
            if (! ($inv > 0) || ! ($price > 0) || ! empty($r['is_pp_inactive']) || ! empty($r['is_missing_pp'])) {
                if ($want !== null) {
                    // Single-SKU run: remember why a requested SKU is not a candidate.
                    $why = [];
                    if (! ($inv > 0)) {
                        $why[] = 'INV is 0';
                    }
                    if (! ($price > 0)) {
                        $why[] = 'no live price on the marketplace';
                    }
                    if (! empty($r['is_pp_inactive'])) {
                        $why[] = 'listing is inactive';
                    }
                    if (! empty($r['is_missing_pp'])) {
                        $why[] = 'listing is missing on the marketplace';
                    }
                    $this->skipReasons[$key] = implode(', ', $why);
                }
                continue;
            }
            $seen[$key] = true;

            $status = strtolower((string) ($r['SPRICE_STATUS'] ?? $r['push_status'] ?? ''));
            $statusAt = $r['SPRICE_STATUS_UPDATED_AT'] ?? null;

            $out[] = [
                'sku' => $sku,
                'price' => $price,
                'inv' => $inv,
                // Same as the page Dil: raw (OV L30 / INV) × 100, not rounded before slab match.
                'dil' => ((float) ($r['L30'] ?? 0) / $inv) * 100,
                'pp_l30' => (float) ($r['PP L30'] ?? 0),
                'lp' => (float) ($r['LP_productmaster'] ?? 0),
                'ship' => (float) ($r['Ship_productmaster'] ?? 0),
                'margin' => (float) ($r['percentage'] ?? 0),
                'amz' => (float) ($r['A Price'] ?? 0),
                'age_days' => $ageDays->ageDays($sku, $inv, $agePushBySku, $ageLastSaleBySku),
                'standard_price' => (float) ($r['STANDARD_PRICE'] ?? 0),
                'sprice' => (float) ($r['SPRICE'] ?? 0),
                'sprice_status' => $status,
                'clearance' => $clearancePricer->isClearanceRow(['sku' => $sku]),
                'sprice_manual' => isset($manualSkus[$key]),
                'amz_capped' => ! empty($r['AMZ_CAPPED']),
                'pushed_value' => isset($r['SPRICE_PUSHED_VALUE']) && is_numeric($r['SPRICE_PUSHED_VALUE'])
                    ? (float) $r['SPRICE_PUSHED_VALUE']
                    : null,
                // Last successful push time. Kept when a later push failed, so a recent push is not repeated early.
                'pushed_at' => $r['SPRICE_PUSHED_AT'] ?? ($status === 'pushed' ? $statusAt : null),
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
     * Save S PRC the way the page does (purchasing_power_data_views.value): SPRICE + SGPFT / SROI + status.
     * AMZ_CAPPED / SPRICE_UNCAPPED let the page show the "Amz" label without recalculating.
     *
     * @param  array<string, mixed>  $row
     * @param  array{sprice:float,uncapped:float,amz_capped:bool,margin:float,lp:float,ship:float}  $computed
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
        $ship = (float) $computed['ship'];
        $sgpft = $sprice > 0 ? round((($sprice * $margin - $lp - $ship) / $sprice) * 100, 2) : 0.0;
        $sroi = $lp > 0 ? round((($sprice * $margin - $lp - $ship) / $lp) * 100, 2) : 0.0;
        $now = now()->toDateTimeString();

        $existing['SPRICE'] = $sprice;
        $existing['sprice'] = $sprice;
        $existing['SGPFT'] = $sgpft;
        $existing['SPFT'] = $sgpft;
        $existing['SROI'] = $sroi;
        $existing['SNROI'] = $sroi;
        $existing['SGROI'] = $sroi;
        $existing['has_custom_sprice'] = true;
        $existing['AMZ_CAPPED'] = (bool) $computed['amz_capped'];
        $existing['SPRICE_UNCAPPED'] = round((float) $computed['uncapped'], 2);
        $existing['SPRICE_STATUS'] = $status;
        $existing['SPRICE_STATUS_UPDATED_AT'] = $now;
        if ($status === 'pushed') {
            $existing['SPRICE_PUSHED_VALUE'] = $sprice;
        }

        $view->value = $existing;
        $view->save();
    }

    /**
     * Push one SKU through PurchasingPowerApiService::updatePrice (MCM PRI01 import), then stamp the result.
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
        $result = $this->pushPrice($sku, $price);

        if (($result['success'] ?? false) === true) {
            $stats['pushed']++;
            $this->savePushMeta($sku, 'pushed', $price);

            return;
        }

        $stats['push_failed']++;
        $err = (string) ($result['message'] ?? 'Purchasing Power push failed');
        $stats['errors'][] = $sku.': '.$err;
        $this->log($logger, 'Push failed '.$sku.': '.$err);
        Log::error('Purchasing Power Sprc Dil push failed', ['sku' => $sku, 'price' => $price, 'error' => $err]);
        if (empty($result['retryable'])) {
            // MCM rate limit (HTTP 429) says nothing about the SKU: no error stamp, so the next run retries at once.
            $this->savePushMeta($sku, 'error', null);
        }
    }

    protected function apiConfigured(): bool
    {
        try {
            return $this->ppApi->isConfigured();
        } catch (Throwable $e) {
            return false;
        }
    }

    /** @return array{success?:bool,message?:string} */
    protected function pushPrice(string $sku, float $price): array
    {
        try {
            return $this->ppApi->updatePrice($sku, $price);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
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
            $existing['SPRICE_STATUS_UPDATED_AT'] = $now;
            if ($status === 'pushed' && $price !== null && $price > 0) {
                $existing['SPRICE_PUSHED_VALUE'] = $price;
                $existing['SPRICE_PUSHED_AT'] = $now;
                $existing['SPRICE_PUSHED_BY'] = 'Server (Sprc Dil auto push)';
            }
            $view->value = $existing;
            $view->save();
        } catch (Throwable $e) {
            Log::error('[PurchasingPowerSprcDilAutoPush] status save failed', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** The page reads the view by the exact Product Master SKU, so a new row keeps that spelling. */
    protected function findView(string $sku): PurchasingPowerDataView
    {
        $key = strtoupper(trim($sku));

        return PurchasingPowerDataView::whereRaw('UPPER(TRIM(sku)) = ?', [$key])->first()
            ?? new PurchasingPowerDataView(['sku' => trim($sku)]);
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
