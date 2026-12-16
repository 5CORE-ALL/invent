<?php

namespace App\Services\EbayAds;

use Illuminate\Support\Facades\DB;

/**
 * Applies a {@see ReconcilePlan}. Every change is guarded and idempotent:
 *  - the row is re-read and must still look like it did when it was planned (the daily sync may have touched it);
 *  - a removed row is first written, whole, to ebay_ad_reconcile_audit (nothing useful is lost);
 *  - nothing here ever calls eBay.
 */
final class EbayAdsReconcileExecutor
{
    public function __construct(private readonly EbayAdsAccount $account) {}

    /** @return array<string, int> */
    public function apply(ReconcilePlan $plan, ?int $runId): array
    {
        $done = ['sku_fill' => 0, 'archive_row' => 0, 'remap_row' => 0, 'skipped_changed' => 0, 'skipped_conflict' => 0];

        foreach ($plan->actions as $a) {
            $outcome = DB::transaction(fn () => match ($a['kind']) {
                'sku_fill' => $this->skuFill($a, $runId),
                'archive_row' => $this->archive($a, $runId),
                'remap_row' => $this->remap($a, $runId),
                default => 'skipped_changed',
            }, 3);
            $done[$outcome] = ($done[$outcome] ?? 0) + 1;
        }

        return $done;
    }

    private function row(int $id): ?object
    {
        return DB::table($this->account->adsTable)->where('id', $id)->first();
    }

    /** @param  array<string, mixed>  $a */
    private function unchanged(object $row, array $a): bool
    {
        $e = $a['expect'] ?? null;
        if ($e === null) {
            return true;
        }

        return trim((string) $row->listing_id) === $e['listing_id']
            && trim((string) ($row->campaign_id ?? '')) === $e['campaign_id']
            && strtoupper(trim((string) ($row->campaign_status ?? ''))) === $e['campaign_status'];
    }

    /** @param  array<string, mixed>  $a */
    private function skuFill(array $a, ?int $runId): string
    {
        $row = $this->row((int) $a['row_id']);
        if (! $row || trim((string) ($row->sku ?? '')) !== '' || trim((string) $row->listing_id) !== $a['listing_id']) {
            return 'skipped_changed';
        }
        // Query builder, no updated_at bump: the "latest sync" bookkeeping stays untouched.
        DB::table($this->account->adsTable)->where('id', $row->id)->update(['sku' => $a['sku']]);
        $this->audit($runId, 'sku_fill', $row, $a);

        return 'sku_fill';
    }

    /** @param  array<string, mixed>  $a */
    private function archive(array $a, ?int $runId): string
    {
        $row = $this->row((int) $a['row_id']);
        if (! $row || ! $this->unchanged($row, $a)) {
            return 'skipped_changed';
        }
        $this->audit($runId, 'archive_row', $row, $a);
        DB::table($this->account->adsTable)->where('id', $row->id)->delete();

        return 'archive_row';
    }

    /** @param  array<string, mixed>  $a */
    private function remap(array $a, ?int $runId): string
    {
        $row = $this->row((int) $a['row_id']);
        if (! $row || ! $this->unchanged($row, $a)) {
            return 'skipped_changed';
        }
        $new = (string) $a['new_listing_id'];
        $update = ['listing_id' => $new, 'updated_at' => now()];
        if (($a['sku'] ?? '') !== '') {
            $update['sku'] = $a['sku'];
        }

        if ($a['mode'] === 'keep_campaign') {
            // eBay confirmed this campaign holds the ad on the new listing. ad_id is refreshed by the next sync.
            $clash = DB::table($this->account->adsTable)->where('listing_id', $new)->where('campaign_id', $row->campaign_id)->exists();
            if ($clash) {
                return 'skipped_conflict';
            }
            $update['ad_id'] = null;
        } else {
            // Same shape as the no-campaign rows the campaign-ads page inserts.
            $update += [
                'campaign_id' => null, 'campaign_name' => null, 'funding_strategy' => null, 'campaign_status' => null,
                'ad_id' => null, 'bid_percentage' => null, 'promote_with_ad' => 'UNDETERMINED',
            ];
            $clash = DB::table($this->account->adsTable)->where('listing_id', $new)->where(fn ($q) => $q->whereNull('campaign_id')->orWhere('campaign_id', ''))->exists();
            if ($clash) {
                return 'skipped_conflict';
            }
        }

        $this->audit($runId, 'remap_row', $row, $a);
        DB::table($this->account->adsTable)->where('id', $row->id)->update($update);

        return 'remap_row';
    }

    /** @param  array<string, mixed>  $a */
    private function audit(?int $runId, string $action, object $row, array $a): void
    {
        DB::table('ebay_ad_reconcile_audit')->insert([
            'run_id' => $runId,
            'account' => $this->account->key,
            'action' => $action,
            'ads_row_id' => $row->id,
            'listing_id' => (string) $row->listing_id,
            'new_listing_id' => $a['new_listing_id'] ?? null,
            'sku' => $a['sku'] ?? ($row->sku ?? null),
            'reason' => $a['reason'] ?? null,
            'before_row' => json_encode($row),
            'created_at' => now(),
        ]);
    }

    // ───────────────────────── listing id history ─────────────────────────

    /**
     * Remember every (item id, SKU) pair seen now: live metrics rows and the ad rows themselves. A relist overwrites
     * item_id in the metrics table, so this is the only place the OLD id stays tied to its SKU.
     *
     * @param  iterable<object>  $metrics
     * @param  iterable<object>  $ads
     */
    public function captureHistory(iterable $metrics, iterable $ads): int
    {
        $now = now();
        $rows = [];
        foreach ($metrics as $m) {
            $item = trim((string) $m->item_id);
            $sku = trim((string) ($m->sku ?? ''));
            if ($item === '' || $sku === '') {
                continue;
            }
            $status = (string) ($m->listing_status ?? '');
            $live = ! \App\Support\Marketplace\EbayListingEnded::isEnded($status) && ! \App\Support\Marketplace\EbayListingEnded::isNotListed($status);
            $rows[$item.'|'.EbayAdsAccount::normSku($sku)] = $this->historyRow($item, $sku, 'metrics', $live, $now);
        }
        foreach ($ads as $r) {
            $item = trim((string) $r->listing_id);
            $sku = trim((string) ($r->sku ?? ''));
            $key = $item.'|'.EbayAdsAccount::normSku($sku);
            if ($item === '' || $sku === '' || isset($rows[$key])) {
                continue;
            }
            $rows[$key] = $this->historyRow($item, $sku, 'ads', false, $now);
        }

        $n = 0;
        foreach (array_chunk(array_values($rows), 300) as $chunk) {
            DB::table('ebay_listing_id_history')->upsert($chunk, ['account', 'item_id', 'sku_norm'], ['sku', 'is_live', 'last_seen_at']);
            $n += count($chunk);
        }

        return $n;
    }

    /** @return array<string, mixed> */
    private function historyRow(string $item, string $sku, string $source, bool $live, $now): array
    {
        return [
            'account' => $this->account->key, 'item_id' => $item, 'sku' => $sku, 'sku_norm' => EbayAdsAccount::normSku($sku),
            'source' => $source, 'is_live' => $live, 'first_seen_at' => $now, 'last_seen_at' => $now,
        ];
    }

    // ───────────────────────── review queue ─────────────────────────

    /** @return array{opened: int, refreshed: int, resolved: int} */
    public function syncReviewQueue(ReconcilePlan $plan): array
    {
        $now = now();
        $stats = ['opened' => 0, 'refreshed' => 0, 'resolved' => 0];

        foreach ($plan->flags as $fp => $f) {
            $existing = DB::table('ebay_ad_reconcile_items')->where('account', $this->account->key)->where('fingerprint', $fp)->first();
            $payload = [
                'type' => $f['type'], 'reason' => $f['reason'], 'listing_id' => $f['listing_id'], 'new_listing_id' => $f['new_listing_id'],
                'sku' => $f['sku'], 'campaign_id' => $f['campaign_id'], 'campaign_name' => $f['campaign_name'], 'ads_row_id' => $f['ads_row_id'],
                'details' => json_encode($f['details'] ?? []), 'status' => 'OPEN', 'last_detected_at' => $now,
                'resolved_at' => null, 'resolution' => null,
            ];
            if ($existing) {
                DB::table('ebay_ad_reconcile_items')->where('id', $existing->id)->update($payload);
                $stats['refreshed']++;
            } else {
                DB::table('ebay_ad_reconcile_items')->insert($payload + ['account' => $this->account->key, 'fingerprint' => $fp, 'first_detected_at' => $now]);
                $stats['opened']++;
            }
        }

        $existingRowIds = array_flip(DB::table($this->account->adsTable)->pluck('id')->map(fn ($i) => (int) $i)->all());
        $open = DB::table('ebay_ad_reconcile_items')->where('account', $this->account->key)->where('status', 'OPEN')->get();
        foreach ($open as $item) {
            if (isset($plan->flags[$item->fingerprint])) {
                continue;
            }
            $resolution = null;
            if ($item->type === ReconcilePlan::FLAG_NEW_NO_CAMPAIGN) {
                if (! isset($plan->liveListingIds[(string) $item->listing_id])) {
                    $resolution = 'listing_no_longer_live';
                } elseif (isset($plan->evaluatedListingIds[(string) $item->listing_id])) {
                    $resolution = 'campaign_found';
                }
            } elseif ($item->ads_row_id !== null) {
                if (! isset($existingRowIds[(int) $item->ads_row_id])) {
                    $resolution = 'row_resolved_or_gone';
                } elseif (isset($plan->evaluatedRowIds[(int) $item->ads_row_id])) {
                    $resolution = 'condition_cleared';
                }
            }
            if ($resolution !== null) {
                DB::table('ebay_ad_reconcile_items')->where('id', $item->id)->update(['status' => 'RESOLVED', 'resolved_at' => $now, 'resolution' => $resolution]);
                $stats['resolved']++;
            }
        }

        return $stats;
    }
}
