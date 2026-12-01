<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Record of every SKU whose Shopify stock was given back because a TikTok order that had already been
     * counted was imported to Shopify late (stuck import queue) and took the stock off a second time.
     */
    public function up(): void
    {
        if (Schema::hasTable('late_import_stock_restores')) {
            return;
        }

        Schema::create('late_import_stock_restores', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 16);
            $table->string('channel_order_id', 64);
            $table->string('shopify_order_id', 32);
            $table->string('shopify_order_name', 64)->nullable();
            $table->string('sku', 191)->nullable();
            $table->string('variant_id', 32);
            $table->string('inventory_item_id', 32)->nullable();
            $table->unsignedInteger('quantity');
            $table->timestamp('order_placed_at')->nullable();
            $table->timestamp('shopify_created_at')->nullable();
            $table->string('status', 16)->default('recorded'); // recorded | restored | failed
            $table->text('message')->nullable();
            $table->timestamp('restored_at')->nullable();
            $table->timestamps();

            $table->unique(['channel', 'channel_order_id', 'variant_id'], 'late_import_stock_restores_unique');
            $table->index('sku');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('late_import_stock_restores');
    }
};
