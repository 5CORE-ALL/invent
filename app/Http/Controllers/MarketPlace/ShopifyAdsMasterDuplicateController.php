<?php

namespace App\Http\Controllers\MarketPlace;

/**
 * "Shopify Ads Master Duplicate" — same page as /shopify-ads-master without
 * the Google ads channels (Google Shopping, Google SERP, Youtube ads).
 * Everything else (data, history, trends, badges) is inherited, so the
 * duplicate stays in sync with the original.
 */
class ShopifyAdsMasterDuplicateController extends ShopifyAdsMasterController
{
    protected function includeGoogleAds(): bool
    {
        return false;
    }

    protected function viewName(): string
    {
        return 'market-places.shopify_ads_master_duplicate';
    }
}
