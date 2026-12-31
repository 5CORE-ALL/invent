<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shipping_label_purchases') || Schema::hasColumn('shipping_label_purchases', 'shopify_status')) {
            return;
        }
        Schema::table('shipping_label_purchases', function (Blueprint $table) {
            // Result of sending the tracking number to Shopify and marking the order fulfilled: fulfilled | failed | none.
            $table->string('shopify_status', 20)->nullable();
            $table->string('shopify_order_id', 120)->nullable();
            $table->string('shopify_note', 500)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('shipping_label_purchases', 'shopify_status')) {
            Schema::table('shipping_label_purchases', function (Blueprint $table) {
                $table->dropColumn(['shopify_status', 'shopify_order_id', 'shopify_note']);
            });
        }
    }
};
