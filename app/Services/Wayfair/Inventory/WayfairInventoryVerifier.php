<?php

namespace App\Services\Wayfair\Inventory;

use App\Models\ShopifySku;
use App\Models\WayfairInventorySync;
use App\Models\WayfairPricingPrice;
use App\Services\MarketplaceManager\MarketplaceListingStockResolver;
use App\Services\MarketplaceManager\MarketplaceLiveInventoryRules;
use App\Services\Wayfair\WayfairPriceSyncService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compares the quantity Laravel wants Wayfair to show (target) with Wayfair's own Inventory Export.
 *
 * Read only with respect to inventory: it never calls the Wayfair API, never submits inventory and never writes a
 * quantity. The single write (skipped in dry-run) is marking wayfair_pricing_prices.wayfair_stock_source = 'wayfair'
 * on rows whose stored quantity the export confirms.
 */
class WayfairInventoryVerifier
{
    public const STATUS_MATCH = 'match';

    public const STATUS_MISMATCH = 'mismatch';

    public const STATUS_MISSING = 'missing_on_wayfair';

    public const STATUS_NOT_IN_LARAVEL = 'not_in_laravel';

    public const STATUS_NO_TARGET = 'no_target';

    /**
     * Build the comparison. Pure read: no writes anywhere.
     *
     * @param  array<string, array{part: string, mplid: ?string, in_stock: int, available: int, updated_at: ?Carbon, warehouses: int}>  $export
     * @param  list<string>|null  $onlySkus  restrict to these SKUs (any case)
     * @return array{items: list<array<string, mixed>>, totals: array<string, int>}
     */
    public function analyze(array $export, ?array $onlySkus = null): array
    {
        $only = null;
        if ($onlySkus) {
            $only = [];
            foreach ($onlySkus as $sku) {
                $only[WayfairPriceSyncService::normalizeSku((string) $sku)] = true;
            }
        }

        $ours = $this->ourRows();
        $keys = array_values(array_unique(array_merge(array_keys($ours), array_keys($export))));
        if ($only !== null) {
            $keys = array_values(array_filter($keys, static fn ($k) => isset($only[$k])));
        }

        $shopify = $this->shopifyQuantities(array_map(
            static fn ($k) => $ours[$k]['sku'] ?? ($export[$k]['part'] ?? $k),
            $keys
        ));
        $feeds = $this->latestFeedBySku($keys);

        $items = [];
        $totals = ['sku_count' => 0, 'matched' => 0, 'mismatch' => 0, 'missing' => 0, 'unmatched' => 0, 'no_target' => 0, 'verified' => 0, 'errors' => 0];

        foreach ($keys as $key) {
            $own = $ours[$key] ?? null;
            $wf = $export[$key] ?? null;
            $sku = $own['sku'] ?? $wf['part'];
            $stored = $own ? $own['stored'] : null;
            $sq = $this->resolveShopify($shopify, $sku);
            $target = ($own && $sq !== null) ? $this->expectedQty($sq) : null;
            $feed = $feeds[$key] ?? null;

            $item = [
                'sku' => $sku,
                'mplid' => $wf['mplid'] ?? null,
                'target_qty' => $target,
                'stored_qty' => $stored,
                'wf_in_stock' => $wf['in_stock'] ?? null,
                'wf_available' => $wf['available'] ?? null,
                'wf_in_stock_updated_at' => $wf['updated_at'] ?? null,
                'shopify_qty' => $sq,
                'feed_handle' => $feed['feed_handle'] ?? null,
                'feed_status' => $feed['feed_status'] ?? null,
                'api_error' => $feed['api_error'] ?? null,
                'verified' => false,
                'row_id' => $own['id'] ?? null,
                'meta' => [],
            ];

            if (! $wf) {
                $item['status'] = self::STATUS_MISSING;
                $item['reason'] = 'not_listed_in_wayfair_export';
                $totals['missing']++;
            } elseif (! $own) {
                $item['status'] = self::STATUS_NOT_IN_LARAVEL;
                $item['reason'] = 'wayfair_only_sku';
                $totals['unmatched']++;
            } elseif ($target === null) {
                $item['status'] = self::STATUS_NO_TARGET;
                $item['reason'] = 'no_shopify_quantity';
                $totals['no_target']++;
            } else {
                $inStock = (int) $wf['in_stock'];
                if ($inStock === $target) {
                    $item['status'] = self::STATUS_MATCH;
                    $item['reason'] = ((int) $wf['available']) !== $inStock ? 'match_available_differs' : 'match';
                    $totals['matched']++;
                } else {
                    $item['status'] = self::STATUS_MISMATCH;
                    $item['reason'] = $this->mismatchReason($own, $wf, $target, $sq, $feed);
                    $totals['mismatch']++;
                }
            }
            // Wayfair itself reports the quantity we have stored: that is the only thing that confirms it.
            if ($own && $wf && $stored !== null && $stored === (int) $wf['in_stock']) {
                $item['verified'] = true;
                $totals['verified']++;
            }
            if ($item['api_error'] !== null) {
                $totals['errors']++;
            }
            $totals['sku_count']++;
            $items[] = $item;
        }

        usort($items, static function ($a, $b) {
            $rank = [self::STATUS_MISMATCH => 0, self::STATUS_NO_TARGET => 1, self::STATUS_NOT_IN_LARAVEL => 2, self::STATUS_MISSING => 3, self::STATUS_MATCH => 4];

            return [$rank[$a['status']] ?? 9, $a['reason'], $a['sku']] <=> [$rank[$b['status']] ?? 9, $b['reason'], $b['sku']];
        });

        return ['items' => $items, 'totals' => $totals];
    }

    /**
     * Persist a run: run row, one item per SKU, and (unless $markVerified is false) the Wayfair-confirmed marker.
     *
     * @param  array{items: list<array<string, mixed>>, totals: array<string, int>}  $analysis
     */
    public function persist(array $analysis, string $trigger, string $sourceFile, ?Carbon $downloadedAt, bool $markVerified = true): WayfairInventorySync
    {
        $now = now();
        $totals = $analysis['totals'];
        $reasons = [];
        foreach ($analysis['items'] as $item) {
            $reasons[$item['status'].':'.$item['reason']] = ($reasons[$item['status'].':'.$item['reason']] ?? 0) + 1;
        }

        $run = WayfairInventorySync::query()->create([
            'type' => WayfairInventorySync::TYPE_VERIFY,
            'trigger' => $trigger,
            'status' => 'running',
            'source_file' => basename($sourceFile),
            'export_downloaded_at' => $downloadedAt,
            'sku_count' => $totals['sku_count'],
            'matched_count' => $totals['matched'],
            'mismatch_count' => $totals['mismatch'],
            'missing_count' => $totals['missing'],
            'unmatched_count' => $totals['unmatched'],
            'no_target_count' => $totals['no_target'],
            'error_count' => $totals['errors'],
            'summary' => ['reasons' => $reasons],
            'started_at' => $now,
        ]);

        $rows = [];
        foreach ($analysis['items'] as $item) {
            $rows[] = [
                'sync_id' => $run->id,
                'sku' => $item['sku'],
                'mplid' => $item['mplid'],
                'status' => $item['status'],
                'reason' => $item['reason'],
                'target_qty' => $item['target_qty'],
                'stored_qty' => $item['stored_qty'],
                'wf_in_stock' => $item['wf_in_stock'],
                'wf_available' => $item['wf_available'],
                'wf_in_stock_updated_at' => $item['wf_in_stock_updated_at'] instanceof Carbon
                    ? $item['wf_in_stock_updated_at']->copy()->setTimezone(config('app.timezone'))->toDateTimeString()
                    : null,
                'shopify_qty' => $item['shopify_qty'],
                'feed_handle' => $item['feed_handle'],
                'feed_status' => $item['feed_status'],
                'api_error' => $item['api_error'],
                'verified' => $markVerified && $item['verified'] ? 1 : 0,
                'meta' => $item['meta'] === [] ? null : json_encode($item['meta']),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 300) as $chunk) {
            DB::table('wayfair_inventory_sync_items')->insert($chunk);
        }

        $verified = 0;
        if ($markVerified && Schema::hasColumns('wayfair_pricing_prices', ['wayfair_stock_source', 'wayfair_stock_synced_at'])) {
            $ids = [];
            foreach ($analysis['items'] as $item) {
                if ($item['verified'] && $item['row_id']) {
                    $ids[] = $item['row_id'];
                }
            }
            foreach (array_chunk($ids, 500) as $chunk) {
                // Only the provenance markers change; wayfair_stock itself is left exactly as it is.
                $verified += DB::table('wayfair_pricing_prices')->whereIn('id', $chunk)->update([
                    'wayfair_stock_source' => WayfairPricingPrice::STOCK_SOURCE_WAYFAIR,
                    'wayfair_stock_synced_at' => $now,
                ]);
            }
        }

        $run->update([
            'status' => 'completed',
            'verified_count' => $verified,
            'finished_at' => now(),
            'message' => sprintf(
                '%d SKUs compared: %d match, %d mismatch, %d not on Wayfair, %d Wayfair-only, %d without a target; %d rows confirmed by the export.',
                $totals['sku_count'], $totals['matched'], $totals['mismatch'], $totals['missing'], $totals['unmatched'], $totals['no_target'], $verified
            ),
        ]);

        return $run->fresh();
    }

    /**
     * @param  array{id: int, sku: string, stored: ?int, source: ?string, synced_at: ?Carbon}  $own
     * @param  array{in_stock: int, available: int, updated_at: ?Carbon}  $wf
     * @param  array<string, mixed>|null  $feed
     */
    private function mismatchReason(array $own, array $wf, int $target, ?int $shopifyQty, ?array $feed): string
    {
        if ($feed && ! empty($feed['api_error'])) {
            return 'api_error';
        }
        $stored = $own['stored'];
        $inStock = (int) $wf['in_stock'];

        if ($stored !== null && $stored === $target) {
            // Our records say the target was pushed, yet Wayfair shows something else.
            $pushedAt = $own['synced_at'];
            $wfAt = $wf['updated_at'];
            if ($own['source'] === WayfairPricingPrice::STOCK_SOURCE_PUSHED && $pushedAt && $wfAt && $pushedAt->gt($wfAt)) {
                return 'push_not_applied';
            }

            return 'wayfair_differs_from_last_push';
        }
        if ($stored !== null && $stored === $inStock) {
            return ($shopifyQty !== null && $this->withinPushTolerance($shopifyQty, $inStock))
                ? 'within_push_tolerance'
                : 'push_pending';
        }

        return 'local_stock_out_of_sync';
    }

    /**
     * @return array<string, array{id: int, sku: string, stored: ?int, source: ?string, synced_at: ?Carbon}>
     */
    protected function ourRows(): array
    {
        $hasProv = Schema::hasColumns('wayfair_pricing_prices', ['wayfair_stock_source', 'wayfair_stock_synced_at']);
        $out = [];
        $query = DB::table('wayfair_pricing_prices')->whereNotNull('sku')->where('sku', '!=', '');
        $columns = ['id', 'sku', 'wayfair_stock'];
        if ($hasProv) {
            $columns[] = 'wayfair_stock_source';
            $columns[] = 'wayfair_stock_synced_at';
        }
        $query->orderBy('id')->select($columns)->chunkById(1000, function ($rows) use (&$out, $hasProv) {
            foreach ($rows as $row) {
                $sku = trim((string) $row->sku);
                if ($sku === '' || stripos($sku, 'PARENT') !== false) {
                    continue;
                }
                $out[WayfairPriceSyncService::normalizeSku($sku)] = [
                    'id' => (int) $row->id,
                    'sku' => $sku,
                    'stored' => $row->wayfair_stock !== null ? (int) $row->wayfair_stock : null,
                    'source' => $hasProv ? ($row->wayfair_stock_source ?: null) : null,
                    'synced_at' => ($hasProv && $row->wayfair_stock_synced_at) ? Carbon::parse($row->wayfair_stock_synced_at) : null,
                ];
            }
        });

        return $out;
    }

    /**
     * Local Shopify catalog quantities (no Shopify API call).
     *
     * @param  list<string>  $skus
     * @return array<string, int>
     */
    protected function shopifyQuantities(array $skus): array
    {
        return MarketplaceListingStockResolver::liveSkuShopifyQtyMapForSkus($skus);
    }

    /** The quantity the Wayfair rules (Qty %, max cap, offset, Shopify zero = zero) want Wayfair to show. */
    protected function expectedQty(int $shopifyQty): int
    {
        return MarketplaceLiveInventoryRules::clampPushQty(
            MarketplaceLiveInventoryRules::expectedMarketplaceQty($shopifyQty, 'wayfair'),
            $shopifyQty
        );
    }

    protected function withinPushTolerance(int $shopifyQty, int $wayfairQty): bool
    {
        return MarketplaceLiveInventoryRules::qtyWithinMismatchTolerance($shopifyQty, $wayfairQty, 'wayfair');
    }

    /** @param  array<string, int>  $map */
    private function resolveShopify(array $map, string $sku): ?int
    {
        $upper = strtoupper(trim($sku));
        if (array_key_exists($upper, $map)) {
            return (int) $map[$upper];
        }
        $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
        if ($norm !== '' && array_key_exists($norm, $map)) {
            return (int) $map[$norm];
        }

        return null;
    }

    /**
     * Latest push (feed) item per SKU, from the audit table.
     *
     * @param  list<string>  $keys  normalized SKUs
     * @return array<string, array<string, mixed>>
     */
    protected function latestFeedBySku(array $keys): array
    {
        if (! Schema::hasTable('wayfair_inventory_sync_items') || ! Schema::hasTable('wayfair_inventory_syncs')) {
            return [];
        }
        $wanted = array_flip($keys);
        $out = [];
        $rows = DB::table('wayfair_inventory_sync_items as i')
            ->join('wayfair_inventory_syncs as s', 's.id', '=', 'i.sync_id')
            ->where('s.type', WayfairInventorySync::TYPE_FEED)
            ->where('s.started_at', '>=', now()->subDays(14))
            ->orderByDesc('i.id')
            ->select(['i.sku', 'i.feed_handle', 'i.feed_status', 'i.api_error', 'i.id'])
            ->limit(200000)
            ->cursor();
        foreach ($rows as $row) {
            $key = WayfairPriceSyncService::normalizeSku((string) $row->sku);
            if (isset($wanted[$key]) && ! isset($out[$key])) {
                $out[$key] = [
                    'feed_handle' => $row->feed_handle,
                    'feed_status' => $row->feed_status,
                    'api_error' => $row->api_error,
                ];
            }
        }

        return $out;
    }
}
