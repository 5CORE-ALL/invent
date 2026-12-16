<?php

namespace App\Services\EbayAds;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Remembers which SKU an eBay item id belonged to. Called from the places that overwrite an item id (the metrics pull),
 * so the old id never loses its SKU. Best effort and additive: it can never make the calling import fail.
 */
final class EbayListingIdHistory
{
    /**
     * The metrics pull saw SKU move from $oldItemId to $newItemId (a relist). Keep both pairs, and stamp the SKU on the
     * ad rows of the old id that have none (so the reconciler can match them even if history was lost).
     */
    public static function recordRelist(string $account, string $oldItemId, string $newItemId, string $sku): void
    {
        $sku = trim($sku);
        $oldItemId = trim($oldItemId);
        if ($sku === '' || $oldItemId === '' || $oldItemId === trim($newItemId)) {
            return;
        }
        try {
            if (! Schema::hasTable('ebay_listing_id_history')) {
                return;
            }
            $now = now();
            $rows = [];
            foreach ([[$oldItemId, false], [trim($newItemId), true]] as [$item, $live]) {
                if ($item === '') {
                    continue;
                }
                $rows[] = [
                    'account' => $account, 'item_id' => $item, 'sku' => $sku, 'sku_norm' => EbayAdsAccount::normSku($sku),
                    'source' => 'metrics_pull', 'is_live' => $live, 'first_seen_at' => $now, 'last_seen_at' => $now,
                ];
            }
            DB::table('ebay_listing_id_history')->upsert($rows, ['account', 'item_id', 'sku_norm'], ['sku', 'is_live', 'last_seen_at']);

            $adsTable = EbayAdsAccount::make($account)->adsTable;
            if (Schema::hasTable($adsTable)) {
                DB::table($adsTable)->where('listing_id', $oldItemId)->where(fn ($q) => $q->whereNull('sku')->orWhere('sku', ''))->update(['sku' => $sku]);
            }
        } catch (\Throwable) {
            // never let bookkeeping break the import
        }
    }
}
