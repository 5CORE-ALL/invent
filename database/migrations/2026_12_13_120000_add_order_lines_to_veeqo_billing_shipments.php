<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SKU and quantity from the Veeqo order, so Ship Recd can use Qty × actual weight
 * without looking the order up again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('veeqo_billing_shipments') || Schema::hasColumn('veeqo_billing_shipments', 'order_lines')) {
            return;
        }

        Schema::table('veeqo_billing_shipments', function (Blueprint $table) {
            $table->json('order_lines')->nullable()->after('skus');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('veeqo_billing_shipments') || ! Schema::hasColumn('veeqo_billing_shipments', 'order_lines')) {
            return;
        }

        Schema::table('veeqo_billing_shipments', function (Blueprint $table) {
            $table->dropColumn('order_lines');
        });
    }
};
