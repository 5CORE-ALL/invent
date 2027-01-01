<?php

namespace App\Services;

use App\Models\ShopifySku;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ShopifyInvHistoryService
{
    /**
     * Last Shopify closing INV before today PT, keyed by normalized SKU.
     *
     * @return array<string, int>
     */
    public function previousBySku(): array
    {
        if (! Schema::hasTable('shopifysku_inventory_history')) {
            return [];
        }

        $todayPt = Carbon::now('America/Los_Angeles')->toDateString();

        return Cache::remember('analytics_inv_prev_'.$todayPt, 300, function () use ($todayPt) {
            return $this->loadPreviousBySku($todayPt);
        });
    }

    /**
     * @return array<string, int>
     */
    private function loadPreviousBySku(string $todayPt): array
    {
        $prevBySku = [];
        $prevDateBySku = [];

        DB::table('shopifysku_inventory_history')
            ->where('snapshot_date', '<', $todayPt)
            ->select(['id', 'sku', 'snapshot_date', 'closing_inventory'])
            ->orderBy('id')
            ->chunkById(3000, function ($rows) use (&$prevBySku, &$prevDateBySku) {
                foreach ($rows as $row) {
                    $norm = ShopifySku::normalizeSkuForShopifyLookup((string) ($row->sku ?? ''));
                    if ($norm === '') {
                        continue;
                    }
                    $date = Carbon::parse($row->snapshot_date)->toDateString();
                    if (isset($prevDateBySku[$norm]) && $prevDateBySku[$norm] > $date) {
                        continue;
                    }
                    $prevDateBySku[$norm] = $date;
                    $prevBySku[$norm] = (int) ($row->closing_inventory ?? 0);
                }
            });

        return $prevBySku;
    }

    /**
     * Daily INV for one SKU. Missing days carry the last known count, and today uses live Shopify INV.
     *
     * @return list<array{date: string, date_formatted: string, inv: int}>
     */
    public function historyForSku(string $sku, int $days = 30): array
    {
        $skuNorm = strtoupper(trim(str_replace("\xC2\xA0", ' ', $sku)));
        $skuKey = ShopifySku::normalizeSkuForShopifyLookup($skuNorm) ?: $skuNorm;
        $today = Carbon::now('America/Los_Angeles')->startOfDay();
        $start = $days > 0 ? $today->copy()->subDays($days - 1) : $today->copy()->subDays(29);
        $liveInv = $this->liveInv($skuNorm, $skuKey);

        $invHist = [];
        $carry = null;
        if (Schema::hasTable('shopifysku_inventory_history')) {
            $skuMatch = function ($q) use ($skuNorm, $skuKey) {
                $q->where('sku', $skuNorm)->orWhere('sku', $skuKey);
            };
            if ($days === 0) {
                $first = DB::table('shopifysku_inventory_history')
                    ->where($skuMatch)
                    ->orderBy('snapshot_date')
                    ->value('snapshot_date');
                if ($first) {
                    $start = Carbon::parse($first, 'America/Los_Angeles')->startOfDay();
                }
            }
            $prior = DB::table('shopifysku_inventory_history')
                ->where($skuMatch)
                ->where('snapshot_date', '<', $start->toDateString())
                ->orderByDesc('snapshot_date')
                ->orderByDesc('id')
                ->first(['closing_inventory']);
            if ($prior) {
                $carry = (int) ($prior->closing_inventory ?? 0);
            }
            DB::table('shopifysku_inventory_history')
                ->whereBetween('snapshot_date', [$start->toDateString(), $today->toDateString()])
                ->where($skuMatch)
                ->orderBy('id')
                ->get(['sku', 'snapshot_date', 'closing_inventory'])
                ->each(function ($row) use (&$invHist, $skuKey) {
                    $norm = ShopifySku::normalizeSkuForShopifyLookup((string) ($row->sku ?? ''));
                    if ($norm !== $skuKey && strtoupper(trim((string) $row->sku)) !== $skuKey) {
                        return;
                    }
                    $invHist[Carbon::parse($row->snapshot_date)->toDateString()] = (int) ($row->closing_inventory ?? 0);
                });
        }

        $out = [];
        $cursor = $start->copy();
        $todayKey = $today->toDateString();
        while ($cursor->lte($today)) {
            $dateKey = $cursor->toDateString();
            $inv = null;
            if (isset($invHist[$dateKey])) {
                $inv = (int) $invHist[$dateKey];
            } elseif ($carry !== null) {
                $inv = $carry;
            } elseif ($liveInv !== null) {
                $inv = $liveInv;
            }
            if ($dateKey === $todayKey && $liveInv !== null) {
                $inv = $liveInv;
            }
            if ($inv !== null) {
                $carry = $inv;
                $out[] = [
                    'date' => $dateKey,
                    'date_formatted' => $cursor->format('M d'),
                    'inv' => $inv,
                ];
            }
            $cursor->addDay();
        }

        return $out;
    }

    private function liveInv(string $skuNorm, string $skuKey): ?int
    {
        $row = ShopifySku::query()
            ->where(function ($q) use ($skuNorm, $skuKey) {
                $q->where('sku', $skuNorm)->orWhere('sku', $skuKey);
            })
            ->orderBy('id')
            ->first(['sku', 'inv']);
        if (! $row) {
            $row = ShopifySku::query()
                ->whereNotNull('sku')
                ->get(['sku', 'inv'])
                ->first(function ($item) use ($skuKey) {
                    return ShopifySku::normalizeSkuForShopifyLookup((string) $item->sku) === $skuKey;
                });
        }

        return $row && $row->inv !== null ? (int) $row->inv : null;
    }
}
