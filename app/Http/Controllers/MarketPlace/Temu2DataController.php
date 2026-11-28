<?php

namespace App\Http\Controllers\MarketPlace;

use App\Models\Temu2DataView;
use App\Models\Temu2Metric;
use App\Services\Temu2ApiService;

/**
 * "Temu 2 Data": the Temu 1 Data page (and so the Amz Data page) for the Temu 2 shop: its own listing rows, metrics,
 * API account, category tree, attribute lists and item-specific tables (temu2_item_specifics ...).
 * A blank category column takes the value Amz Data / eBay 1 Data holds for the same field.
 */
class Temu2DataController extends Temu1DataController
{
    protected function shopKey(): string
    {
        return 'temu2';
    }

    protected function apiClass(): string
    {
        return Temu2ApiService::class;
    }

    protected function cfg(): array
    {
        return array_replace(parent::cfg(), [
            'key' => 'temu2',
            'label' => 'Temu 2',
            'prefix' => 'temu2',
            'registry' => 'temu2',
            'base' => '/temu2-item-data',
            'metric' => Temu2Metric::class,
            'dataView' => Temu2DataView::class,
            'service' => Temu2ApiService::class,
            'page' => 'Temu 2 Data',
        ]);
    }
}
