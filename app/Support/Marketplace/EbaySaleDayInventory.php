<?php

namespace App\Support\Marketplace;

use App\Models\ShopifySku;
use App\Models\ShopifySkuInventoryHistory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/** Inventory of a SKU on the day an eBay order was sold (shared by the Late Shipment and Item Not Received reports). */
class EbaySaleDayInventory
{
    /**
     * Inventory of each row's SKU on the day it was sold, from the Shopify daily snapshots (shopifysku_inventory_history,
     * Pacific days, the same figure the other INV pages use). Snapshots are daily, so it is the day's figure and not the
     * exact minute. A day without a snapshot uses the latest one before it, up to 30 days back. SKUs are matched the way
     * Shopify lookups are everywhere else (hyphen, underscore and space count the same). A row that cannot be matched
     * gets a 'reason' instead of numbers.
     *
     * @param  Collection<int, EbayLateShipmentRecord>  $records
     * @param  array<string, string>  $skuByItem
     * @return array<int, array<string, mixed>>  by record id
     */
    public static function forRecords(Collection $records, array $skuByItem): array
    {
        if (! Schema::hasTable('shopifysku_inventory_history')) {
            return [];
        }
        $lookback = 30;
        $norm = static fn ($sku) => ShopifySku::normalizeSkuForShopifyLookup((string) $sku);

        $out = [];
        $dated = collect();
        foreach ($records as $r) {
            if (($skuByItem[$r->item_id] ?? '') === '') {
                $out[$r->id] = ['reason' => 'No SKU is known for this item ID (it is not in the eBay 1 listing data).'];
            } elseif (! $r->transaction_date) {
                $out[$r->id] = ['reason' => 'This row has no sold date.'];
            } else {
                $dated->push($r);
            }
        }
        if ($dated->isEmpty()) {
            return $out;
        }

        // Every SKU spelling used in the snapshots, by normalised SKU.
        $spellings = Cache::remember('ebay1_late_shipment_history_skus', now()->addMinutes(10), function () use ($norm) {
            $map = [];
            foreach (ShopifySkuInventoryHistory::query()->distinct()->pluck('sku') as $sku) {
                $map[$norm($sku)][] = $sku;
            }

            return $map;
        });

        $from = $dated->min('transaction_date')->copy()->startOfDay()->subDays($lookback)->toDateString();
        $to = $dated->max('transaction_date')->copy()->toDateString();
        $wanted = $dated->map(fn ($r) => $norm($skuByItem[$r->item_id]))->unique()->values();
        $rawSkus = $wanted->flatMap(fn ($key) => $spellings[$key] ?? [])->unique()->values();

        // Normalised SKU => list of [date, row], oldest first.
        $days = [];
        foreach ($rawSkus->chunk(400) as $chunk) {
            ShopifySkuInventoryHistory::query()
                ->whereIn('sku', $chunk->all())
                ->whereBetween('snapshot_date', [$from, $to])
                ->orderBy('snapshot_date')
                ->get(['sku', 'snapshot_date', 'opening_inventory', 'closing_inventory', 'sold_quantity', 'restocked_quantity'])
                ->each(function ($row) use (&$days, $norm) {
                    $days[$norm($row->sku)][] = [$row->snapshot_date->toDateString(), $row];
                });
        }

        foreach ($dated as $r) {
            $key = $norm($skuByItem[$r->item_id]);
            if (! isset($spellings[$key])) {
                $out[$r->id] = ['reason' => 'The SKU "'.$skuByItem[$r->item_id].'" has no inventory snapshots (it is not in the Shopify SKU history).'];

                continue;
            }
            $day = $r->transaction_date->toDateString();
            $earliest = $r->transaction_date->copy()->subDays($lookback)->toDateString();
            $found = null;
            foreach ($days[$key] ?? [] as [$date, $row]) {
                if ($date <= $day && $date >= $earliest) {
                    $found = [$date, $row]; // keeps the latest one on or before the day
                }
            }
            $out[$r->id] = $found ? [
                'sold_at' => $r->transaction_date->format('Y-m-d H:i'),
                'snapshot_date' => $found[0],
                'opening' => $found[1]->opening_inventory,
                'closing' => $found[1]->closing_inventory,
                'sold' => $found[1]->sold_quantity,
                'restocked' => $found[1]->restocked_quantity,
            ] : ['reason' => 'No daily snapshot of "'.$skuByItem[$r->item_id].'" on or in the '.$lookback.' days before '.$day.'.'];
        }

        return $out;
    }
}
