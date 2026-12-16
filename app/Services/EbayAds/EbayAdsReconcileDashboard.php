<?php

namespace App\Services\EbayAds;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read model for the "Relist health" panel on /ebay/campaign-ads. */
final class EbayAdsReconcileDashboard
{
    public const TYPES = [
        ReconcilePlan::FLAG_OLD_RUNNING => 'Old RUNNING campaigns on inactive listings',
        ReconcilePlan::FLAG_NEW_NO_CAMPAIGN => 'New listings missing campaign enrollment',
        ReconcilePlan::FLAG_GHOST_ROW => 'Unresolved ghost rows',
        ReconcilePlan::FLAG_MISSING_SKU => 'Ad rows with missing SKU',
    ];

    /** A healthy scheduler produces a good incremental run hourly and a full run daily. */
    public const STALE_AFTER_HOURS = ['incremental' => 3, 'full' => 30];

    public function __construct(private readonly string $account = 'ebay1') {}

    /** @return array<string, mixed> */
    public function summary(): array
    {
        if (! Schema::hasTable('ebay_ad_reconcile_items')) {
            return ['ready' => false, 'message' => 'Reconciler tables are not migrated yet (php artisan migrate).'];
        }

        $counts = DB::table('ebay_ad_reconcile_items')->where('account', $this->account)->where('status', 'OPEN')
            ->selectRaw('type, reason, COUNT(*) as c')->groupBy('type', 'reason')->get();
        // "total" = items a person has to look at. Items the approved automation will close on its own (waiting for the
        // auto-enrollment, a restock, the next sync) are counted apart, so the badge only shows real review work.
        $byType = array_fill_keys(array_keys(self::TYPES), ['total' => 0, 'automated' => 0, 'reasons' => []]);
        foreach ($counts as $c) {
            if (! isset($byType[$c->type])) {
                continue;
            }
            if (in_array((string) $c->reason, ReconcilePlan::AUTOMATED_REASONS, true)) {
                $byType[$c->type]['automated'] += (int) $c->c;
            } else {
                $byType[$c->type]['total'] += (int) $c->c;
            }
            $byType[$c->type]['reasons'][(string) $c->reason] = (int) $c->c;
        }

        $lastSuccess = $this->lastRun('success');
        $lastFull = $this->lastRun('success', 'full');
        $lastRun = DB::table('ebay_ad_reconcile_runs')->where('account', $this->account)->where('dry_run', false)->orderByDesc('id')->first();
        $lastFailed = $this->lastRun('failed');

        $warnings = [];
        $now = Carbon::now();
        if (! $lastSuccess) {
            $warnings[] = 'The reconciler has never completed a run.';
        } elseif (Carbon::parse($lastSuccess->finished_at)->diffInHours($now) >= self::STALE_AFTER_HOURS['incremental']) {
            $warnings[] = 'No successful run for '.Carbon::parse($lastSuccess->finished_at)->diffForHumans(null, true).' (expected hourly).';
        }
        if ($lastFull && Carbon::parse($lastFull->finished_at)->diffInHours($now) >= self::STALE_AFTER_HOURS['full']) {
            $warnings[] = 'The daily full reconciliation is overdue.';
        }
        if ($lastRun && $lastRun->status === 'failed') {
            $warnings[] = 'The latest run failed: '.mb_substr((string) $lastRun->error, 0, 200);
        }

        return [
            'ready' => true,
            'account' => $this->account,
            'types' => collect(self::TYPES)->map(fn ($label, $type) => ['type' => $type, 'label' => $label] + $byType[$type])->values()->all(),
            'open_total' => array_sum(array_column($byType, 'total')),
            'automated_total' => array_sum(array_column($byType, 'automated')),
            'last_success' => $lastSuccess ? $this->runView($lastSuccess) : null,
            'last_full_success' => $lastFull ? $this->runView($lastFull) : null,
            'last_run' => $lastRun ? $this->runView($lastRun) : null,
            'last_failure' => $lastFailed ? $this->runView($lastFailed) : null,
            'changes_last_24h' => DB::table('ebay_ad_reconcile_audit')->where('account', $this->account)
                ->where('created_at', '>=', $now->copy()->subDay())->selectRaw('action, COUNT(*) as c')->groupBy('action')->pluck('c', 'action')->all(),
            'warnings' => $warnings,
        ];
    }

    /** @return array{type: string, total: int, items: list<array<string, mixed>>} */
    public function items(string $type, int $limit = 500): array
    {
        $q = DB::table('ebay_ad_reconcile_items')->where('account', $this->account)->where('status', 'OPEN')->where('type', $type);
        $total = (clone $q)->count();
        $items = $q->orderBy('reason')->orderBy('listing_id')->limit(max(1, min($limit, 2000)))->get()->map(function ($i) {
            return [
                'listing_id' => $i->listing_id, 'new_listing_id' => $i->new_listing_id, 'sku' => $i->sku, 'reason' => $i->reason,
                'campaign_id' => $i->campaign_id, 'campaign_name' => $i->campaign_name, 'ads_row_id' => $i->ads_row_id,
                'automated' => in_array((string) $i->reason, ReconcilePlan::AUTOMATED_REASONS, true),
                'details' => json_decode((string) $i->details, true) ?: [],
                'first_detected_at' => $i->first_detected_at, 'last_detected_at' => $i->last_detected_at,
            ];
        })->all();

        return ['type' => $type, 'total' => $total, 'items' => $items];
    }

    private function lastRun(string $status, ?string $mode = null): ?object
    {
        $q = DB::table('ebay_ad_reconcile_runs')->where('account', $this->account)->where('status', $status)->where('dry_run', false);
        if ($mode) {
            $q->where('mode', $mode);
        }

        return $q->orderByDesc('id')->first();
    }

    /** @return array<string, mixed> */
    private function runView(object $r): array
    {
        return [
            'id' => $r->id, 'mode' => $r->mode, 'status' => $r->status, 'started_at' => $r->started_at, 'finished_at' => $r->finished_at,
            'error' => $r->error, 'stats' => json_decode((string) $r->stats, true) ?: null,
        ];
    }
}
