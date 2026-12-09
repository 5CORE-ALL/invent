<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['temu_orders', 'temu2_orders', 'temu3_api_orders'];

    /**
     * awaiting_at = the moment Temu moved the order to "awaiting shipment" (PENDING -> UN_SHIPPING),
     * i.e. paid and eligible to ship. parent_order_time is only when the buyer started the order.
     */
    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'awaiting_at')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->timestamp('awaiting_at')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'awaiting_at')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropColumn('awaiting_at');
                });
            }
        }
    }
};
