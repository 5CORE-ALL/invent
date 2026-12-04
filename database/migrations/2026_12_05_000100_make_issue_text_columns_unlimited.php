<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * All Issues: the typed boxes (Issue?, root causes, action remarks, order number, tracking, link, ...) had varchar
 * columns of 40 to 500 characters. They become TEXT (about 65,000 characters), in the All Issues table and in every
 * table All Issues is copied to (the department boards) and their history tables, so a long text is never refused
 * when it is copied. A column that is part of an index is left as it is.
 */
return new class extends Migration
{
    private const TABLES = [
        'dispatch_issue_issues', 'dispatch_issue_issue_histories',
        'carrier_issue_issues', 'carrier_issue_issue_histories',
        'label_issue_issues', 'label_issue_issue_histories',
        'listing_issue_issues', 'listing_issue_issue_histories',
        'qc_and_packing_issues', 'qc_and_packing_issue_histories',
        'c_care_issue_issues', 'c_care_issue_issue_histories',
        'other_issue_issues', 'other_issue_issue_histories',
    ];

    private const COLUMNS = [
        'order_number', 'what_happened', 'issue', 'issue_remark', 'action_1', 'action_1_remark',
        'c_action_1', 'c_action_1_remark', 'close_note', 'tracking_number', 'issue_link', 'replacement_sku',
        'replacement_tracking', 'wrong_sent_sku', 'wrong_sent_reason', 'department_other_note', 'claimable_remark',
        'issue_notes',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach (self::COLUMNS as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }
                try {
                    $info = DB::selectOne(
                        'SELECT DATA_TYPE, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                        [$table, $column]
                    );
                    $type = strtolower((string) ($info->DATA_TYPE ?? $info->data_type ?? ''));
                    if (! in_array($type, ['varchar', 'char'], true)) {
                        continue; // already text
                    }
                    $indexed = DB::selectOne(
                        'SELECT COUNT(*) AS c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                        [$table, $column]
                    );
                    if ((int) ($indexed->c ?? $indexed->C ?? 0) > 0) {
                        Log::warning('Issue column left as is (it is indexed)', ['table' => $table, 'column' => $column]);

                        continue;
                    }
                    $nullable = strtoupper((string) ($info->IS_NULLABLE ?? $info->is_nullable ?? 'YES')) === 'YES' ? 'NULL' : 'NOT NULL';
                    DB::statement('ALTER TABLE `'.$table.'` MODIFY `'.$column.'` TEXT '.$nullable);
                } catch (\Throwable $e) {
                    Log::warning('Could not widen issue column', ['table' => $table, 'column' => $column, 'error' => $e->getMessage()]);
                }
            }
        }

        // The custom options added with "+" (Issue?, root causes, actions, reasons): the unique key keeps a 150 character prefix.
        $options = 'customer_care_issue_dropdown_options';
        if (Schema::hasTable($options) && Schema::hasColumn($options, 'option_value')) {
            try {
                $info = DB::selectOne(
                    'SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                    [$options, 'option_value']
                );
                if (in_array(strtolower((string) ($info->DATA_TYPE ?? $info->data_type ?? '')), ['varchar', 'char'], true)) {
                    $hasUnique = DB::selectOne(
                        "SELECT COUNT(*) AS c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = 'cc_issue_dropdown_unique'",
                        [$options]
                    );
                    $hasUniqueKey = (int) ($hasUnique->c ?? $hasUnique->C ?? 0) > 0;
                    DB::statement('ALTER TABLE `'.$options.'`'.($hasUniqueKey ? ' DROP INDEX `cc_issue_dropdown_unique`,' : '')
                        .' MODIFY `option_value` TEXT NOT NULL,'
                        .' ADD UNIQUE INDEX `cc_issue_dropdown_unique` (`module_key`, `field_type`, `option_value`(150))');
                }
            } catch (\Throwable $e) {
                Log::warning('Could not widen dropdown option values', ['error' => $e->getMessage()]);
            }
        }
    }

    public function down(): void
    {
        // TEXT columns are kept: shrinking them again could cut texts that are already saved.
    }
};
