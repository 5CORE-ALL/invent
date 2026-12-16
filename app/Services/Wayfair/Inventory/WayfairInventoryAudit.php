<?php

namespace App\Services\Wayfair\Inventory;

use App\Models\WayfairInventorySync;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Observation-only recorder for the existing inventory.save push.
 *
 * Called after each chunk has already been sent and logged. It never throws, never alters the push result and
 * is skipped entirely when the audit tables are missing or WAYFAIR_INVENTORY_RECORD_FEEDS is off.
 */
class WayfairInventoryAudit
{
    private static ?bool $ready = null;

    /**
     * @param  list<array{supplierPartNumber: string, quantityOnHand: int}>  $inventory  rows sent in the chunk
     * @param  array<string, string>  $errorBySku  UPPER(sku) => message returned by Wayfair
     */
    public static function recordFeedChunk(
        ?string $handle,
        ?string $status,
        string $feedKind,
        array $inventory,
        array $errorBySku = [],
        ?string $feedError = null,
        int $errorCount = 0,
    ): void {
        try {
            if (! config('wayfair_inventory.record_feeds', true) || ! self::ready()) {
                return;
            }

            $now = now();
            $failedFeed = ($handle === null || $handle === '') && $feedError !== null;
            $run = WayfairInventorySync::query()->create([
                'type' => WayfairInventorySync::TYPE_FEED,
                'trigger' => 'push',
                'status' => $failedFeed ? 'failed' : 'completed',
                'feed_handle' => $handle !== '' ? $handle : null,
                'feed_kind' => $feedKind,
                'feed_status' => $status,
                'sku_count' => count($inventory),
                'matched_count' => count($inventory) - count($errorBySku),
                'mismatch_count' => 0,
                'error_count' => $failedFeed ? count($inventory) : max($errorCount, count($errorBySku)),
                'message' => $feedError ? mb_substr($feedError, 0, 1000) : null,
                'started_at' => $now,
                'finished_at' => $now,
            ]);

            $rows = [];
            foreach ($inventory as $row) {
                $sku = (string) ($row['supplierPartNumber'] ?? '');
                $error = $failedFeed ? $feedError : ($errorBySku[strtoupper($sku)] ?? null);
                $rows[] = [
                    'sync_id' => $run->id,
                    'sku' => $sku,
                    'status' => $error !== null ? 'rejected' : 'accepted',
                    'reason' => $error !== null ? ($failedFeed ? 'feed_failed' : 'sku_error') : null,
                    'target_qty' => (int) ($row['quantityOnHand'] ?? 0),
                    'feed_handle' => $run->feed_handle,
                    'feed_status' => $status,
                    'api_error' => $error !== null ? mb_substr((string) $error, 0, 1000) : null,
                    'verified' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('wayfair_inventory_sync_items')->insert($chunk);
            }
        } catch (\Throwable $e) {
            Log::warning('WayfairInventoryAudit: could not record feed chunk', ['error' => $e->getMessage()]);
        }
    }

    private static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('wayfair_inventory_syncs') && Schema::hasTable('wayfair_inventory_sync_items');
    }

    /** For tests. */
    public static function resetReadyCache(): void
    {
        self::$ready = null;
    }
}
