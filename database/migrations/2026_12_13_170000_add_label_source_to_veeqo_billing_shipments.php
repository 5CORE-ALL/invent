<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Other label purchases (Shopify, ShipStation, GOFO, 4Seller, GoShippo) share this table.
 * shipment_id stays the Veeqo id and is empty for every other source. external_key is the upsert key.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('veeqo_billing_shipments')) {
            return;
        }

        Schema::table('veeqo_billing_shipments', function (Blueprint $table) {
            if (! Schema::hasColumn('veeqo_billing_shipments', 'label_source')) {
                $table->string('label_source', 32)->default('Veeqo')->index();
            }
            if (! Schema::hasColumn('veeqo_billing_shipments', 'external_key')) {
                $table->string('external_key', 160)->nullable()->unique();
            }
        });

        DB::statement('ALTER TABLE veeqo_billing_shipments MODIFY shipment_id BIGINT UNSIGNED NULL');

        DB::table('veeqo_billing_shipments')
            ->where(function ($q) {
                $q->whereNull('label_source')->orWhere('label_source', '');
            })
            ->update(['label_source' => 'Veeqo']);

        DB::table('veeqo_billing_shipments')
            ->whereNull('external_key')
            ->whereNotNull('shipment_id')
            ->update(['external_key' => DB::raw("CONCAT('veeqo:', shipment_id)")]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('veeqo_billing_shipments')) {
            return;
        }

        DB::table('veeqo_billing_shipments')->where('label_source', '!=', 'Veeqo')->delete();

        Schema::table('veeqo_billing_shipments', function (Blueprint $table) {
            if (Schema::hasColumn('veeqo_billing_shipments', 'external_key')) {
                $table->dropUnique(['external_key']);
                $table->dropColumn('external_key');
            }
            if (Schema::hasColumn('veeqo_billing_shipments', 'label_source')) {
                $table->dropColumn('label_source');
            }
        });
    }
};
