<?php

namespace App\Support\Marketplace;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Single definition of the tiktok2_gmv_ads table, used by the migration and
 * by the raw-data page so it works even before `php artisan migrate` runs.
 */
class Tiktok2GmvAdsTable
{
    public const NAME = 'tiktok2_gmv_ads';

    public static function ensure(): void
    {
        if (Schema::hasTable(self::NAME)) {
            return;
        }

        Schema::create(self::NAME, function (Blueprint $table) {
            $table->id();
            $table->string('sku', 191)->index();
            $table->string('report_range', 10)->nullable()->index();
            $table->string('product_id', 64)->nullable()->index();
            $table->integer('ad_sold')->default(0);
            $table->decimal('ad_sales', 15, 2)->default(0);
            $table->decimal('spend', 15, 2)->default(0);
            $table->decimal('budget', 15, 2)->nullable();
            $table->string('status', 32)->nullable();
            $table->string('approval', 32)->nullable();
            $table->timestamps();
            $table->unique(['sku', 'report_range'], 'tiktok2_gmv_ads_sku_range_unique');
        });
    }
}
