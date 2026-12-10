<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Orders read from the CJ Dropshipping API (/shopping/order/list).
     * CJ's account holds every Shopify order (all marketplaces); `source` tells which marketplace an order came from,
     * so the CJdropshipping-only orders can be told apart from the rest.
     */
    public function up(): void
    {
        if (Schema::hasTable('cj_orders')) {
            return;
        }

        Schema::create('cj_orders', function (Blueprint $t) {
            $t->id();
            $t->string('order_id', 40)->unique();            // CJ internal id (orderId)
            $t->string('cj_order_id', 60)->nullable()->index(); // DP… number
            $t->string('order_num', 60)->nullable()->index();   // store order name, e.g. #367773
            $t->string('status', 40)->nullable()->index();
            $t->string('sub_status', 60)->nullable();
            $t->string('source', 40)->nullable()->index();      // amazon, temu, doba … or cjdropshipping
            $t->boolean('is_cj_native')->default(false)->index(); // not an order of another marketplace
            $t->string('source_ref', 120)->nullable();          // the marketplace order number from the remark
            $t->text('remark')->nullable();
            $t->string('shop_id', 40)->nullable();
            $t->string('shop_name', 120)->nullable();
            $t->string('customer_name', 190)->nullable();
            $t->string('ship_country', 8)->nullable();
            $t->string('ship_province', 120)->nullable();
            $t->string('ship_city', 120)->nullable();
            $t->string('logistic_name', 120)->nullable();
            $t->string('track_number', 120)->nullable()->index();
            $t->string('tracking_url', 500)->nullable();
            $t->decimal('product_amount', 12, 2)->nullable();
            $t->decimal('order_amount', 12, 2)->nullable();
            $t->decimal('postage_amount', 12, 2)->nullable();
            $t->string('currency', 8)->nullable();
            $t->string('sku', 120)->nullable()->index();       // first CJ variant sku, when mapped
            $t->dateTime('store_created_at')->nullable()->index(); // when the shop created it (CJ clock)
            $t->dateTime('cj_created_at')->nullable();
            $t->dateTime('paid_at')->nullable();
            $t->json('products')->nullable();
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cj_orders');
    }
};
