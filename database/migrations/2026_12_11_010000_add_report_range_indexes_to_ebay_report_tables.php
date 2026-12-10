<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * /ebay-tabulator-view loads slowly: ebayDataJson filters ebay_priority_reports (~500k rows) by
 * report_range + campaignStatus and ebay_general_reports (~200k rows) by report_range + listing_id,
 * but both tables only had the primary key, so every one of those queries was a full table scan
 * (4 scans of ebay_priority_reports per page load = ~1s).
 *
 * Added with ALGORITHM=INPLACE, LOCK=NONE (MySQL online DDL): reads and writes are NOT blocked while the index builds.
 */
return new class extends Migration
{
    private const INDEXES = [
        ['ebay_priority_reports', 'ebay_priority_reports_range_status_idx', ['report_range', 'campaignStatus']],
        ['ebay_general_reports', 'ebay_general_reports_range_listing_idx', ['report_range', 'listing_id']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as [$table, $name, $columns]) {
            if (! Schema::hasTable($table) || $this->hasIndex($table, $name)) {
                continue;
            }
            $cols = implode(', ', array_map(static fn ($c) => '`'.$c.'`', $columns));
            DB::statement("ALTER TABLE `{$table}` ADD INDEX `{$name}` ({$cols}), ALGORITHM=INPLACE, LOCK=NONE");
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as [$table, $name]) {
            if (Schema::hasTable($table) && $this->hasIndex($table, $name)) {
                DB::statement("ALTER TABLE `{$table}` DROP INDEX `{$name}`");
            }
        }
    }

    private function hasIndex(string $table, string $name): bool
    {
        return DB::selectOne(
            'select 1 as x from information_schema.statistics where table_schema = database() and table_name = ? and index_name = ? limit 1',
            [$table, $name]
        ) !== null;
    }
};
