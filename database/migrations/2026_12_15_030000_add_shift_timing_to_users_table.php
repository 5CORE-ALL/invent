<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-person work shift timing (HH:MM, 24h) shown in the Task Summary "Shift" column.
 * Both NULL = no shift set.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'shift_start')) {
                $table->string('shift_start', 5)->nullable()->after('org_level');
            }
            if (! Schema::hasColumn('users', 'shift_end')) {
                $table->string('shift_end', 5)->nullable()->after('shift_start');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            foreach (['shift_start', 'shift_end'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
