<?php

namespace App\Support\Marketplace;

use App\Models\ShopifySku;
use App\Models\ShopifySkuInventoryHistory;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * INV of every SKU as it was 7 days ago (Shopify daily snapshots, PST), same rule as /inv-change-l30:
 * the latest snapshot on or before T-7 (looking back up to 14 days); a SKU that has nothing that old falls back
 * to its earliest snapshot inside the 7-day window.
 */
class InventoryBaseline
{
    public const SNAPSHOT_TZ = 'America/Los_Angeles';

    public const WINDOW_DAYS = 7;

    /**
     * @return array{inv: array<string, int>, date: array<string, string>, target_date: string}
     */
    public static function sevenDaysAgo(): array
    {
        $today = Carbon::now(self::SNAPSHOT_TZ)->startOfDay();
        $target = $today->copy()->subDays(self::WINDOW_DAYS);

        return Cache::remember(
            'inventory_baseline.7d.'.$today->toDateString(),
            now()->addMinutes(10),
            fn () => self::build($today, $target)
        );
    }

    /**
     * @return array{inv: ?int, date: ?string}
     */
    public static function forSku(array $baseline, string $sku): array
    {
        $key = ShopifySku::normalizeSkuForShopifyLookup($sku);
        if ($key === '' || ! array_key_exists($key, $baseline['inv'])) {
            return ['inv' => null, 'date' => null];
        }

        return ['inv' => $baseline['inv'][$key], 'date' => $baseline['date'][$key] ?? null];
    }

    /**
     * @return array{inv: array<string, int>, date: array<string, string>, target_date: string}
     */
    private static function build(Carbon $today, Carbon $target): array
    {
        $inv = [];
        $date = [];
        if (! Schema::hasTable('shopifysku_inventory_history')) {
            return ['inv' => [], 'date' => [], 'target_date' => $target->toDateString()];
        }

        $lookbackStart = $target->copy()->subDays(self::WINDOW_DAYS);

        ShopifySkuInventoryHistory::query()
            ->select(['sku', 'closing_inventory', 'snapshot_date'])
            ->whereBetween('snapshot_date', [$lookbackStart->toDateString(), $target->toDateString()])
            ->orderBy('snapshot_date')
            ->chunk(2000, function ($chunk) use (&$inv, &$date) {
                foreach ($chunk as $row) {
                    $key = ShopifySku::normalizeSkuForShopifyLookup((string) $row->sku);
                    if ($key === '') {
                        continue;
                    }
                    $inv[$key] = (int) $row->closing_inventory;
                    $date[$key] = $row->snapshot_date?->toDateString();
                }
            });

        ShopifySkuInventoryHistory::query()
            ->select(['sku', 'closing_inventory', 'snapshot_date'])
            ->where('snapshot_date', '>', $target->toDateString())
            ->where('snapshot_date', '<', $today->toDateString())
            ->orderByDesc('snapshot_date')
            ->chunk(2000, function ($chunk) use (&$inv, &$date) {
                foreach ($chunk as $row) {
                    $key = ShopifySku::normalizeSkuForShopifyLookup((string) $row->sku);
                    if ($key === '' || array_key_exists($key, $inv)) {
                        continue;
                    }
                    $inv[$key] = (int) $row->closing_inventory;
                    $date[$key] = $row->snapshot_date?->toDateString();
                }
            });

        return ['inv' => $inv, 'date' => $date, 'target_date' => $target->toDateString()];
    }
}
