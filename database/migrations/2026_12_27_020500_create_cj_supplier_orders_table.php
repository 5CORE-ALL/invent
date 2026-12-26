<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * CJ supplier self-shipping orders (自发货-商家自运订单).
     * These are the catalog sales 5Core fulfills for CJ Dropshipping.
     */
    public function up(): void
    {
        if (Schema::hasTable('cj_supplier_orders')) {
            return;
        }

        Schema::create('cj_supplier_orders', function (Blueprint $t) {
            $t->id();
            $t->string('cj_order_number', 60)->unique();
            $t->string('status', 60)->nullable()->index();
            $t->string('store_type', 40)->nullable();
            $t->dateTime('created_at_source')->nullable()->index();
            $t->dateTime('paid_at')->nullable();
            $t->string('logistic_name', 80)->nullable();
            $t->string('track_number', 80)->nullable()->index();
            $t->decimal('order_amount', 12, 2)->nullable();
            $t->decimal('refund_amount', 12, 2)->nullable();
            $t->decimal('commission', 12, 2)->nullable();
            $t->decimal('postage', 12, 2)->nullable();
            $t->string('product_name', 500)->nullable();
            $t->string('cj_sku', 80)->nullable()->index();
            $t->string('sku', 200)->nullable()->index();
            $t->unsignedInteger('quantity')->default(1);
            $t->decimal('item_price', 12, 2)->nullable();
            $t->decimal('sale_amount', 12, 2)->nullable();
            $t->string('remark', 500)->nullable();
            $t->timestamp('uploaded_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cj_supplier_orders');
    }
};
