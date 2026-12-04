<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Landing page URL per Meta campaign for /facebook-all-ads-sheet. Keyed by
 * campaign id so a sheet sync that replaces rows does not drop it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('facebook_campaign_landing_pages')) {
            Schema::create('facebook_campaign_landing_pages', function (Blueprint $table) {
                $table->id();
                $table->string('campaign_id', 64)->unique();
                $table->text('url');
                // 'auto' = pulled from the Meta ad creatives, 'manual' = typed in the sheet
                // (a manual value is never overwritten by the auto sync).
                $table->string('source', 16)->default('manual');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('facebook_campaign_landing_pages');
    }
};
