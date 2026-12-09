<?php

namespace App\Http\Controllers\MarketPlace;

/**
 * "Sales Ads Master" — same page as /shopify-ads-master without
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

    /** The TikTok 2 row is only on /social-media-dashboard. */
    protected function showsTiktok2(): bool
    {
        return false;
    }

    protected function viewName(): string
    {
        return 'market-places.shopify_ads_master_duplicate';
    }
}
