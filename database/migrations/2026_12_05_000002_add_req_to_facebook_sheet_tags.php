<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Req" per sheet tag (editable in the Tags filter table on /facebook-all-ads-sheet).
 * Defaults to 10.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('facebook_sheet_tags') && ! Schema::hasColumn('facebook_sheet_tags', 'req')) {
            Schema::table('facebook_sheet_tags', function (Blueprint $table) {
                $table->unsignedInteger('req')->default(10)->after('is_default');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('facebook_sheet_tags') && Schema::hasColumn('facebook_sheet_tags', 'req')) {
            Schema::table('facebook_sheet_tags', function (Blueprint $table) {
                $table->dropColumn('req');
            });
        }
    }
};
