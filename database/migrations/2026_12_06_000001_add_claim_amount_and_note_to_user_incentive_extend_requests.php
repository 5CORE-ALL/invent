<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_incentive_extend_requests')) {
            return;
        }

        Schema::table('user_incentive_extend_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('user_incentive_extend_requests', 'claim_amount')) {
                $table->decimal('claim_amount', 12, 2)->nullable()->after('reason');
            }
            if (! Schema::hasColumn('user_incentive_extend_requests', 'claim_note')) {
                $table->text('claim_note')->nullable()->after('claim_amount');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_incentive_extend_requests')) {
            return;
        }

        Schema::table('user_incentive_extend_requests', function (Blueprint $table) {
            if (Schema::hasColumn('user_incentive_extend_requests', 'claim_note')) {
                $table->dropColumn('claim_note');
            }
            if (Schema::hasColumn('user_incentive_extend_requests', 'claim_amount')) {
                $table->dropColumn('claim_amount');
            }
        });
    }
};
