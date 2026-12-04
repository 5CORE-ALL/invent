<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 'auto' = pulled from the Meta ad creatives, 'manual' = typed in the sheet.
 * Needed for databases that already ran the original create-table migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('facebook_campaign_landing_pages')
            && ! Schema::hasColumn('facebook_campaign_landing_pages', 'source')) {
            Schema::table('facebook_campaign_landing_pages', function (Blueprint $table) {
                $table->string('source', 16)->default('manual')->after('url');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('facebook_campaign_landing_pages', 'source')) {
            Schema::table('facebook_campaign_landing_pages', function (Blueprint $table) {
                $table->dropColumn('source');
            });
        }
    }
};
