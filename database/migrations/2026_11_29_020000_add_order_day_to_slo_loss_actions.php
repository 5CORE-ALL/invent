<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('slo_loss_actions') && ! Schema::hasColumn('slo_loss_actions', 'order_day')) {
            Schema::table('slo_loss_actions', function (Blueprint $table) {
                // The Eastern (Ohio) order day the action was taken for. NULL on older rows = the day they were saved.
                $table->date('order_day')->nullable()->after('user_name')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('slo_loss_actions') && Schema::hasColumn('slo_loss_actions', 'order_day')) {
            Schema::table('slo_loss_actions', function (Blueprint $table) {
                $table->dropColumn('order_day');
            });
        }
    }
};
