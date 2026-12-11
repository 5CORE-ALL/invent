<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * TikTok 2 store GMV ads rows (same shape as tiktok_gmv_ads, separate table).
 * Starts empty; filled once the TikTok 2 Ads / Shop API sync is connected.
 */
class Tiktok2GmvAd extends Model
{
    protected $table = 'tiktok2_gmv_ads';

    protected $fillable = [
        'sku',
        'report_range',
        'product_id',
        'ad_sold',
        'ad_sales',
        'spend',
        'budget',
        'status',
        'approval',
    ];

    /**
     * Create the table if it does not exist yet (safe to call repeatedly).
     */
    public static function ensureTable(): void
    {
        \App\Support\Marketplace\Tiktok2GmvAdsTable::ensure();
    }
}
