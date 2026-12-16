<?php

namespace App\Services\EbayAds;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Keeps the campaign-ads table in step with relisted SKUs, on its own, every run:
 *
 *   lock → capture id history → plan (pure) → safety guard → apply (audited, guarded) → review queue → run log
 *
 * incremental  looks only at rows / listings / SKUs touched since the last good run (and open review items).
 * full         looks at everything (the daily run; also the only one that can resolve long-standing blank-SKU rows).
 *
 * Safe to run any number of times: every change is conditional on the row still looking as planned, removed rows are
 * archived first, and the review queue is keyed by a fingerprint, so a repeat run finds nothing left to do.
 */
final class EbayRelistReconciler
{
    /** Refuse to auto-apply a plan that changes more than this share of the table or more rows than this. */
    public const MAX_CHANGE_SHARE = 0.25;
    public const MAX_CHANGES = 500;

    public function __construct(
        private readonly EbayAdsAccount $account,
        private readonly EbayAdMembershipVerifier $verifier,
    ) {}

    /**
     * @return array<string, mixed>  status, run_id, stats, plan (the plan itself on a dry run)
     */
    public function run(string $mode = 'incremental', bool $dryRun = false, bool $force = false): array
    {
        $mode = $mode === 'full' ? 'full' : 'incremental';

        if ($dryRun) {
            return ['status' => 'dry_run', 'run_id' => null] + $this->execute($mode, true, $force, null);
        }

        $lock = Cache::lock('ebay-ads-reconcile:'.$this->account->key, 3600);
        if (! $lock->get()) {
            $runId = $this->openRun($mode, false, 'skipped_locked');
            DB::table('ebay_ad_reconcile_runs')->where('id', $runId)->update(['finished_at' => now()]);

            return ['status' => 'skipped_locked', 'run_id' => $runId, 'mode' => $mode, 'stats' => []];
        }

        // A run whose process died (kill, OOM, deploy) never reached its finally block and stays "running" forever.
        // We hold the lock, so nothing is really running: close those out so the dashboard shows the truth.
        DB::table('ebay_ad_reconcile_runs')->where('account', $this->account->key)->where('status', 'running')
            ->update(['status' => 'failed', 'finished_at' => now(), 'error' => 'Abandoned: the process ended before the run finished.']);

        $runId = $this->openRun($mode, false, 'running');
        try {
            $result = $this->execute($mode, false, $force, $runId);
            DB::table('ebay_ad_reconcile_runs')->where('id', $runId)->update([
                'status' => 'success', 'finished_at' => now(), 'stats' => json_encode($result['stats']),
            ]);

            return ['status' => 'success', 'run_id' => $runId] + $result;
        } catch (\Throwable $e) {
            DB::table('ebay_ad_reconcile_runs')->where('id', $runId)->update([
                'status' => 'failed', 'finished_at' => now(), 'error' => mb_substr($e->getMessage(), 0, 2000),
            ]);
            Log::error('eBay ads reconcile failed', ['account' => $this->account->key, 'mode' => $mode, 'run_id' => $runId, 'error' => $e->getMessage()]);

            throw $e;
        } finally {
            $lock->release();
        }
    }

    private function openRun(string $mode, bool $dry, string $status): int
    {
        return (int) DB::table('ebay_ad_reconcile_runs')->insertGetId([
            'account' => $this->account->key, 'mode' => $mode, 'status' => $status, 'dry_run' => $dry, 'started_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function execute(string $mode, bool $dryRun, bool $force, ?int $runId): array
    {
        $repo = new EbayAdsReconcileRepository($this->account);
        $exec = new EbayAdsReconcileExecutor($this->account);

        if (! $dryRun) {
            // Before planning: keep the item id → SKU pairs that exist right now (a relist overwrites them in metrics).
            $exec->captureHistory($repo->metrics(), $repo->ads());
        }

        $ads = $repo->ads();
        $metrics = $repo->metrics();
        $scope = $mode === 'full' ? null : $repo->incrementalScope();
        $effectiveMode = $scope === null ? 'full' : 'incremental';

        $planner = new EbayAdsReconcilePlanner($this->verifier, $effectiveMode === 'full' ? 600 : 80);
        $plan = $planner->plan($ads, $metrics, $repo->history(), $repo->skuLookup(), $scope);

        $this->guard($plan, count($ads), $force, $dryRun);

        $applied = $dryRun ? [] : $this->withRetry(fn () => $exec->apply($plan, $runId));
        $queue = $dryRun ? [] : $this->withRetry(fn () => $exec->syncReviewQueue($plan));

        $stats = $plan->stats + [
            'mode_effective' => $effectiveMode,
            'ads_rows' => count($ads),
            'applied' => $applied,
            'review_queue' => $queue,
            'planned_actions' => $plan->actionCounts(),
        ];

        return ['mode' => $effectiveMode, 'dry_run' => $dryRun, 'stats' => $stats, 'plan' => $dryRun ? $plan : null];
    }

    /** A dry run only reports a tripped guard; a real run refuses to apply. */
    private function guard(ReconcilePlan $plan, int $adsRows, bool $force, bool $dryRun): void
    {
        if ($plan->liveListingIds === []) {
            // An empty / failed metrics pull would make every ad row look like a ghost.
            throw new RuntimeException('Reconcile aborted: no live listings in '.$this->account->metricsTable.' (metrics not loaded?).');
        }
        $changes = count(array_filter($plan->actions, fn ($a) => $a['kind'] !== 'sku_fill'));
        $limit = min(self::MAX_CHANGES, max(25, (int) ceil($adsRows * self::MAX_CHANGE_SHARE)));
        if ($changes <= $limit || $force) {
            return;
        }
        if ($dryRun) {
            $plan->stats['safety_guard_would_block'] = $changes;

            return;
        }
        throw new RuntimeException("Reconcile aborted: plan would archive/remap {$changes} of {$adsRows} ad rows (limit {$limit}); run a dry run, review it, then re-run with --force.");
    }

    /** Deadlocks / lock waits are retried; anything else is a real error. */
    private function withRetry(callable $fn, int $attempts = 3)
    {
        for ($i = 1; ; $i++) {
            try {
                return $fn();
            } catch (QueryException $e) {
                $transient = str_contains($e->getMessage(), 'Deadlock') || str_contains($e->getMessage(), 'Lock wait timeout') || str_contains($e->getMessage(), '1213') || str_contains($e->getMessage(), '1205');
                if (! $transient || $i >= $attempts) {
                    throw $e;
                }
                usleep($i * 500000);
            }
        }
    }
}
