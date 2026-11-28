<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tables of the Temu 2 / Temu 3 Data pages: a copy of each Temu 1 Data table (same columns and indexes), starting empty. */
    private const TABLES = [
        'item_specifics', 'extra_columns', 'column_sources', 'column_groups',
        'settings', 'pending_specifics', 'cell_styles', 'missing_history',
    ];

    public function up(): void
    {
        foreach (['temu2', 'temu3'] as $shop) {
            foreach (self::TABLES as $name) {
                $to = $shop.'_'.$name;
                if (Schema::hasTable($to)) {
                    continue;
                }
                // Temu 1's copy first, else the eBay 1 table it was copied from.
                foreach (['temu1_'.$name, 'ebay1_'.$name] as $from) {
                    if (Schema::hasTable($from)) {
                        DB::statement('CREATE TABLE `'.$to.'` LIKE `'.$from.'`');
                        break;
                    }
                }
            }
        }
    }

    public function down(): void
    {
        foreach (['temu2', 'temu3'] as $shop) {
            foreach (self::TABLES as $name) {
                Schema::dropIfExists($shop.'_'.$name);
            }
        }
    }
};
