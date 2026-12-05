<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_incentives') || Schema::hasColumn('user_incentives', 'inactive_reason')) {
            return;
        }

        Schema::table('user_incentives', function (Blueprint $table) {
            // paid | cutoff | ended | manual — why the incentive stopped being active (null while active).
            $table->string('inactive_reason', 16)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_incentives') || ! Schema::hasColumn('user_incentives', 'inactive_reason')) {
            return;
        }

        Schema::table('user_incentives', function (Blueprint $table) {
            $table->dropColumn('inactive_reason');
        });
    }
};
