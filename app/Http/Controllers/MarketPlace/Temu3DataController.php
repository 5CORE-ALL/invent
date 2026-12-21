<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\MarketPlace\Concerns\MirrorsTemu1Data;
use App\Models\Temu3DataView;
use App\Models\Temu3Metric;
use App\Services\Temu3ApiService;

/**
 * "Temu 3 Data": the Temu 1 Data page (and so the Amz Data page) for the Temu 3 shop: its own listing rows, metrics,
 * API account, category tree, attribute lists and item-specific tables (temu3_item_specifics ...).
 * A blank category column takes the value Amz Data / eBay 1 Data holds for the same field.
 */
class Temu3DataController extends Temu1DataController
{
    // Same category tabs, column heads, groups and values as Temu 1 (blank cells take the Temu 1 value): "Missing specifics" matches.
    use MirrorsTemu1Data;

    protected function shopKey(): string
    {
        return 'temu3';
    }

    protected function apiClass(): string
    {
        return Temu3ApiService::class;
    }

    protected function cfg(): array
    {
        return array_replace(parent::cfg(), [
            'key' => 'temu3',
            'label' => 'Temu 3',
            'prefix' => 'temu3',
            'registry' => 'temu3',
            'base' => '/temu3-item-data',
            'metric' => Temu3Metric::class,
            'dataView' => Temu3DataView::class,
            'service' => Temu3ApiService::class,
            'page' => 'Temu 3 Data',
        ] + $this->temu1MirrorCfg());
    }
}
