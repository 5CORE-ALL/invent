<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ad creative media (thumbnail, type, item count) per Meta campaign for the
 * "Media" column of /facebook-all-ads-sheet. Filled by facebook:sync-landing-pages.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('facebook_campaign_media')) {
            Schema::create('facebook_campaign_media', function (Blueprint $table) {
                $table->id();
                $table->string('campaign_id', 64)->unique();
                $table->string('creative_id', 64)->nullable();
                $table->string('media_type', 16)->default('image');   // image | video | carousel
                $table->text('thumbnail_url')->nullable();
                $table->text('image_url')->nullable();                 // larger image for the preview
                $table->string('video_id', 64)->nullable();
                $table->unsignedSmallInteger('media_count')->default(1);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('facebook_campaign_media');
    }
};
