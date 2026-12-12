<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('veeqo_billing_shipments') || Schema::hasColumn('veeqo_billing_shipments', 'customer_zip')) {
            return;
        }

        Schema::table('veeqo_billing_shipments', function (Blueprint $table) {
            $table->string('customer_zip', 20)->nullable()->after('skus');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('veeqo_billing_shipments') || ! Schema::hasColumn('veeqo_billing_shipments', 'customer_zip')) {
            return;
        }

        Schema::table('veeqo_billing_shipments', function (Blueprint $table) {
            $table->dropColumn('customer_zip');
        });
    }
};
