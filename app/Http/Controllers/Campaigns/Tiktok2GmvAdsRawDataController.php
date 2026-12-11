<?php

namespace App\Http\Controllers\Campaigns;

use App\Models\Tiktok2GmvAd;
use App\Support\Marketplace\Tiktok2GmvAdsTable;

/**
 * GMV TikTok 2 Ads Raw Data — every row in tiktok2_gmv_ads. No filters.
 * Same page as TikTok 1; the table starts empty and is filled by the TikTok 2 API sync.
 */
class Tiktok2GmvAdsRawDataController extends TiktokGmvAdsRawDataController
{
    protected function modelClass(): string
    {
        return Tiktok2GmvAd::class;
    }

    protected function tableName(): string
    {
        return Tiktok2GmvAdsTable::NAME;
    }

    protected function dataRouteName(): string
    {
        return 'tiktok2.gmv.ads.raw.data';
    }

    protected function pageTitle(): string
    {
        return 'GMV Tiktok 2 Ads Raw Data';
    }

    protected function prepareTable(): void
    {
        Tiktok2GmvAdsTable::ensure();
    }
}
