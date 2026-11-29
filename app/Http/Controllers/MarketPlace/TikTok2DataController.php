<?php

namespace App\Http\Controllers\MarketPlace;

use App\Models\Tiktok2Order;
use App\Models\TikTokProductTwo;
use App\Models\TiktokTwoShopDataView;
use App\Services\TikTok2ShopService;

/**
 * "TikTok 2 Data": the TikTok 1 Data page (and so the Amz Data page) for the TikTok 2 shop: its own listing rows, metrics,
 * API account, category list, attribute lists and item-specific tables (tiktok2_item_specifics ...).
 * A blank category column takes the value Amz Data / eBay 1 Data holds for the same field.
 */
class TikTok2DataController extends TikTok1DataController
{
    protected function shopKey(): string
    {
        return 'tiktok2';
    }

    protected function apiClass(): string
    {
        return TikTok2ShopService::class;
    }

    protected function titleTable(): string
    {
        return '';
    }

    protected function orderModel(): string
    {
        return Tiktok2Order::class;
    }

    protected function cfg(): array
    {
        return array_replace(parent::cfg(), [
            'key' => 'tiktok2',
            'label' => 'TikTok 2',
            'prefix' => 'tiktok2',
            'registry' => 'tiktokshop2',
            'base' => '/tiktok2-item-data',
            'metric' => TikTokProductTwo::class,
            'dataView' => TiktokTwoShopDataView::class,
            'service' => TikTok2ShopService::class,
            'page' => 'TikTok 2 Data',
        ]);
    }
}
