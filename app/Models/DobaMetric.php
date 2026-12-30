<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DobaMetric extends Model
{
    use HasFactory;

    protected $fillable = [
        'sku',
        'item_id',
        'goods_id',
        'cat_id',
        'inventory',
        'quantity_l30',
        'quantity_l60',
        'quantity_l7',
        'quantity_l7_prev',
        'anticipated_income',
        'self_pick_price',
        'msrp',
        'map',
        'impressions',
        'clicks',
        'order_count_l30',
        'order_count_l60',
        'order_count_l7',
        'order_count_l7_prev',
        'bullet_points',
    ];

    /**
     * True while the SKU is in Doba's catalog. When a SKU leaves Doba only item_id is cleared
     * (DobaStaleListingVerifier), so the price and stock left on the row are out of date.
     */
    public function isListed(): bool
    {
        return trim((string) $this->item_id) !== '';
    }

    /**
     * Rows keyed by upper-case trimmed SKU. A listed row wins over an unlisted duplicate.
     *
     * @param  iterable<DobaMetric>  $metrics
     * @return array<string, DobaMetric>
     */
    public static function mapBySku(iterable $metrics): array
    {
        $map = [];
        foreach ($metrics as $metric) {
            $key = strtoupper(trim((string) $metric->sku));
            if (isset($map[$key]) && $map[$key]->isListed() && ! $metric->isListed()) {
                continue;
            }
            $map[$key] = $metric;
        }

        return $map;
    }
}
