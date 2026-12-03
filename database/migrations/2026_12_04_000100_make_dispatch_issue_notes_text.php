<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * All Issues notes (`issue_notes`) had a 255 character column and a 200 character limit. Notes are now unlimited
 * (MySQL TEXT, about 65,000 characters), in the issues table and in its history table.
 */
return new class extends Migration
{
    private array $tables = ['dispatch_issue_issues', 'dispatch_issue_issue_histories'];

    public function up(): void
    {
        foreach ($this->tables as $tbl) {
            if (! Schema::hasTable($tbl) || ! Schema::hasColumn($tbl, 'issue_notes')) {
                continue;
            }
            if (DB::getDriverName() === 'mysql') {
                DB::statement('ALTER TABLE `'.$tbl.'` MODIFY `issue_notes` TEXT NULL');
            }
        }
    }

    public function down(): void
    {
        // A TEXT column is kept: shrinking it again could cut notes that are already saved.
    }
};
