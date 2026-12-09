<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The shared issue board code (IssueBoardControllerBase) writes issue_date on every board's tables, but the
 * 2026_04_01 migration only added the column to dispatch / carrier / label. Saving a C-care issue failed with
 * "Unknown column 'issue_date'". Add it to every *_issue_issues and *_issue_issue_histories table that lacks it.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->issueTables() as $table) {
            if (! Schema::hasColumn($table, 'issue_date')) {
                Schema::table($table, function (Blueprint $t) use ($table) {
                    $col = $t->string('issue_date', 100)->nullable();
                    if (Schema::hasColumn($table, 'sku')) {
                        $col->after('sku');
                    }
                });
            }
        }
    }

    public function down(): void
    {
        // Left in place: other boards already rely on this column.
    }

    /** @return list<string> */
    private function issueTables(): array
    {
        $names = ['c_care_issue_issues', 'c_care_issue_issue_histories', 'other_issue_issues', 'other_issue_issue_histories', 'listing_issue_issues', 'listing_issue_issue_histories'];
        try {
            $db = DB::getDatabaseName();
            foreach (DB::select(
                "SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND (TABLE_NAME LIKE '%\\_issue\\_issues' OR TABLE_NAME LIKE '%\\_issue\\_issue\\_histories')",
                [$db]
            ) as $row) {
                $names[] = (string) $row->t;
            }
        } catch (\Throwable) {
            // fall back to the known boards above
        }

        return array_values(array_filter(array_unique($names), static fn (string $t) => Schema::hasTable($t)));
    }
};
