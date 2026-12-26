<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_ads_master', function (Blueprint $table) {
            if (! Schema::hasColumn('video_ads_master', 'tiktok_link')) {
                // The TikTok video of the row (an uploaded file or a link), shown in the TIKTOK THUMB column.
                $table->text('tiktok_link')->nullable();
            }
        });

        if (! Schema::hasTable('video_ads_master_tiktok_creators')) {
            Schema::create('video_ads_master_tiktok_creators', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('video_ads_master_id');
                $table->unsignedBigInteger('user_id');
                // Stored as California wall-clock time (not converted by MySQL).
                $table->dateTime('created_at')->nullable();

                $table->unique(['video_ads_master_id', 'user_id'], 'vam_tiktok_creators_unique');
                $table->index('user_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('video_ads_master_tiktok_creators');
        Schema::table('video_ads_master', function (Blueprint $table) {
            if (Schema::hasColumn('video_ads_master', 'tiktok_link')) {
                $table->dropColumn('tiktok_link');
            }
        });
    }
};
