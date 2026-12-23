<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every sale FLUF reports through its API (GET /orders), one row per marketplace order.
 * Also remembers where the order was sent: the Shopify order and /order-fulfillment.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fluf_orders')) {
            return;
        }

        Schema::create('fluf_orders', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 64);
            $table->string('order_id', 128);
            $table->string('account', 64)->nullable();
            $table->string('status', 32)->nullable();
            $table->boolean('shipped')->default(false);
            $table->boolean('delivered')->default(false);
            $table->boolean('refunded')->default(false);
            $table->dateTime('sold_at')->nullable();
            $table->string('currency', 8)->nullable();
            $table->decimal('total', 12, 2)->nullable();
            $table->decimal('items_total', 12, 2)->nullable();
            $table->decimal('shipping', 12, 2)->nullable();
            $table->decimal('fees', 12, 2)->nullable();
            $table->decimal('refunded_amount', 12, 2)->nullable();
            $table->string('marketplace_url', 500)->nullable();
            $table->json('items')->nullable();
            $table->json('raw')->nullable();

            $table->string('shopify_order_id', 64)->nullable();
            $table->timestamp('shopify_pushed_at')->nullable();
            $table->text('shopify_error')->nullable();
            $table->timestamp('app_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['channel', 'order_id'], 'fluf_orders_channel_order_uq');
            $table->index('sold_at', 'fluf_orders_sold_at_idx');
            $table->index('shopify_order_id', 'fluf_orders_shopify_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fluf_orders');
    }
};
