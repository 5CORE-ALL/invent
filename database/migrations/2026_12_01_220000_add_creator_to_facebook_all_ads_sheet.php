<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creator (Mariya / Rahul) tag on each Facebook sheet row — who made the ad.
 * Campaign-level attribute, carried over on every sync / upload like CH.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('facebook_all_ads_sheet') && ! Schema::hasColumn('facebook_all_ads_sheet', 'creator')) {
            Schema::table('facebook_all_ads_sheet', function (Blueprint $table) {
                $table->string('creator', 32)->nullable()->after('b2b_b2c');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('facebook_all_ads_sheet') && Schema::hasColumn('facebook_all_ads_sheet', 'creator')) {
            Schema::table('facebook_all_ads_sheet', function (Blueprint $table) {
                $table->dropColumn('creator');
            });
        }
    }
};
