<?php

namespace App\Services\EbayAds;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SKU for ad rows whose listing is not (or no longer) in the metrics table, from the item-id history and the order /
 * push / backup tables. Used by the campaign sync at insert time so a new row is not born without a SKU, and by the
 * reconciler's own SKU phase. Only an UNAMBIGUOUS answer is returned (an item id with two different SKUs is left out),
 * and a failure never breaks the caller.
 */
final class EbayAdSkuFallback
{
    /**
     * @param  list<string>  $itemIds
     * @return array<string, string> item id => sku
     */
    public static function resolve(string $account, array $itemIds): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map(fn ($i) => trim((string) $i), $itemIds))));
        if ($itemIds === []) {
            return [];
        }

        try {
            $out = [];
            if (Schema::hasTable('ebay_listing_id_history')) {
                $seen = [];
                foreach (array_chunk($itemIds, 500) as $chunk) {
                    foreach (DB::table('ebay_listing_id_history')->where('account', $account)->whereIn('item_id', $chunk)->get(['item_id', 'sku']) as $h) {
                        $seen[trim((string) $h->item_id)][EbayAdsAccount::normSku($h->sku)] = trim((string) $h->sku);
                    }
                }
                foreach ($seen as $item => $skus) {
                    if (count($skus) === 1) {
                        $out[$item] = reset($skus);
                    }
                }
            }

            $left = array_values(array_filter($itemIds, fn ($i) => ! isset($out[$i])));
            if ($left !== []) {
                $lookup = (new EbayAdsReconcileRepository(EbayAdsAccount::make($account)))->skuLookup();
                foreach ($lookup($left) as $item => $skus) {
                    $skus = array_values(array_unique(array_map('trim', $skus))); // one entry per distinct SKU already
                    if (count($skus) === 1 && $skus[0] !== '') {
                        $out[(string) $item] = $skus[0];
                    }
                }
            }

            return array_filter($out, fn ($s) => trim((string) $s) !== '');
        } catch (\Throwable) {
            return [];
        }
    }
}
