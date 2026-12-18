<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('veeqo_billing_shipments')) {
            return;
        }
        Schema::table('veeqo_billing_shipments', function (Blueprint $table) {
            if (! Schema::hasColumn('veeqo_billing_shipments', 'calc_ship_recd')) {
                $table->decimal('calc_ship_recd', 10, 2)->nullable();
            }
            if (! Schema::hasColumn('veeqo_billing_shipments', 'calc_total_weight')) {
                $table->decimal('calc_total_weight', 10, 2)->nullable();
            }
            if (! Schema::hasColumn('veeqo_billing_shipments', 'calc_qty')) {
                $table->unsignedInteger('calc_qty')->nullable();
            }
            if (! Schema::hasColumn('veeqo_billing_shipments', 'calc_at')) {
                $table->timestamp('calc_at')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('veeqo_billing_shipments')) {
            return;
        }
        Schema::table('veeqo_billing_shipments', function (Blueprint $table) {
            foreach (['calc_ship_recd', 'calc_total_weight', 'calc_qty', 'calc_at'] as $col) {
                if (Schema::hasColumn('veeqo_billing_shipments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
