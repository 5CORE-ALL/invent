<?php

namespace App\Http\Controllers\MarketPlace;

/**
 * "Social Media Ads Manager" — same page as /shopify-ads-master without
 * the Google Shopping and Google SERP channels (Youtube ads is kept).
 * Everything else (data, history, trends, badges) is inherited, so the
 * duplicate stays in sync with the original.
 */
class ShopifyAdsMasterDuplicateController extends ShopifyAdsMasterController
{
    protected function googleChannels(): array
    {
        return ['Youtube ads'];
    }

    /** Social Media Ads Manager keeps the Tiktok 1 shop GMV row (the Shopify Ads Dashboard hides it). */
    protected function showsTiktok(): bool
    {
        return true;
    }

    /** ...and the Tiktok 2 shop GMV row next to it (hidden on the Shopify Ads Dashboard, which feeds Shopify Ads% elsewhere). */
    protected function showsTiktok2(): bool
    {
        return true;
    }

    protected function viewName(): string
    {
        return 'market-places.shopify_ads_master_duplicate';
    }
}
