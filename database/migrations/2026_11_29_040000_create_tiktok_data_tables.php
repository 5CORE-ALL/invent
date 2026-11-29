<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tables of the TikTok 1 / TikTok 2 Data pages: a copy of each eBay 1 Data table (same columns and indexes), starting empty. */
    private const TABLES = [
        'item_specifics', 'extra_columns', 'column_sources', 'column_groups',
        'settings', 'pending_specifics', 'cell_styles', 'missing_history',
    ];

    public function up(): void
    {
        foreach (['tiktok1', 'tiktok2'] as $shop) {
            foreach (self::TABLES as $name) {
                $to = $shop.'_'.$name;
                if (Schema::hasTable($to)) {
                    continue;
                }
                // Temu 1's copy is a full copy of the eBay 1 table; either one is the template.
                foreach (['ebay1_'.$name, 'temu1_'.$name] as $from) {
                    if (Schema::hasTable($from)) {
                        DB::statement('CREATE TABLE `'.$to.'` LIKE `'.$from.'`');
                        break;
                    }
                }
            }
        }

        // The TikTok category of a SKU (path and id), set with Change Category on the TikTok Data pages.
        if (Schema::hasTable('category_masters')) {
            Schema::table('category_masters', function (Blueprint $table) {
                if (! Schema::hasColumn('category_masters', 'category_tiktok')) {
                    $table->string('category_tiktok', 255)->nullable();
                }
                if (! Schema::hasColumn('category_masters', 'category_tiktok_id')) {
                    $table->string('category_tiktok_id', 64)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['tiktok1', 'tiktok2'] as $shop) {
            foreach (self::TABLES as $name) {
                Schema::dropIfExists($shop.'_'.$name);
            }
        }
        if (Schema::hasTable('category_masters')) {
            Schema::table('category_masters', function (Blueprint $table) {
                foreach (['category_tiktok', 'category_tiktok_id'] as $column) {
                    if (Schema::hasColumn('category_masters', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
