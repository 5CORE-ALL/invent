<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every media item (carousel cards, multi-image/video ads) of a campaign, as JSON. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('facebook_campaign_media') && ! Schema::hasColumn('facebook_campaign_media', 'items')) {
            Schema::table('facebook_campaign_media', function (Blueprint $table) {
                $table->longText('items')->nullable()->after('media_count');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('facebook_campaign_media', 'items')) {
            Schema::table('facebook_campaign_media', function (Blueprint $table) {
                $table->dropColumn('items');
            });
        }
    }
};
