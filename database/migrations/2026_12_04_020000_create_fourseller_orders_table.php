<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per order line from the 4Seller order export (the "fourseller" sheet).
     * Column order follows the sheet header.
     */
    public function up(): void
    {
        if (Schema::hasTable('fourseller_orders')) {
            return;
        }

        Schema::create('fourseller_orders', function (Blueprint $table) {
            $table->id();
            $table->char('row_hash', 40)->unique(); // sha1(platform|shop|order|product|shop_sku|variant) - makes re-uploads idempotent

            $table->string('platform', 32)->nullable();
            $table->string('shop_name', 128)->nullable();
            $table->string('order_number', 64)->index();
            $table->string('platform_order_status', 64)->nullable()->index();
            $table->string('product_id', 64)->nullable();
            $table->text('product_name')->nullable();
            $table->string('shop_sku', 191)->nullable()->index();
            $table->string('stock_sku', 191)->nullable()->index();
            $table->text('title')->nullable();
            $table->string('variant_name', 191)->nullable();
            $table->decimal('unit_price', 12, 3)->nullable();
            $table->unsignedInteger('quantity')->nullable();
            $table->string('sales_link', 512)->nullable();

            $table->timestamp('create_time')->nullable();
            $table->timestamp('paid_time')->nullable();
            $table->timestamp('latest_ship_date')->nullable();
            $table->timestamp('shipped_time')->nullable();
            $table->timestamp('latest_delivery_date')->nullable();
            $table->timestamp('cancel_time')->nullable();
            $table->string('cancel_reason', 255)->nullable();

            $table->string('fulfilment_option', 64)->nullable();
            $table->string('shipping_warehouse', 128)->nullable();
            $table->string('ship_from', 255)->nullable();
            $table->string('tracking_no', 128)->nullable()->index();
            $table->string('fulfilment_type', 64)->nullable();
            $table->string('shipping_service', 128)->nullable();

            $table->string('buyer_name', 191)->nullable();
            $table->string('recipient_name', 191)->nullable();
            $table->string('phone', 64)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('country', 16)->nullable();
            $table->string('state_or_region', 64)->nullable();
            $table->string('city', 128)->nullable();
            $table->string('zip_code', 32)->nullable();
            $table->string('address1', 255)->nullable();
            $table->string('address2', 255)->nullable();
            $table->text('full_address')->nullable();

            $table->string('weight_unit', 16)->nullable();
            $table->decimal('weight', 12, 3)->nullable();
            $table->string('length_unit', 16)->nullable();
            $table->decimal('length', 12, 3)->nullable();
            $table->decimal('width', 12, 3)->nullable();
            $table->decimal('height', 12, 3)->nullable();

            $table->text('buyer_notes')->nullable();
            $table->text('seller_notes')->nullable();

            $table->decimal('subtotal', 12, 2)->nullable();
            $table->decimal('total_shipping_fee', 12, 2)->nullable();
            $table->decimal('total_tax', 12, 2)->nullable();
            $table->decimal('total_discount', 12, 2)->nullable();
            $table->decimal('order_total', 12, 2)->nullable();
            $table->string('currency', 8)->nullable();

            $table->string('platform_marker', 64)->nullable();
            $table->string('source_url', 512)->nullable();
            $table->string('product_picture', 512)->nullable();
            $table->string('package_number', 64)->nullable();
            $table->text('internal_notes')->nullable();
            $table->decimal('logistics_shipping_fee', 12, 3)->nullable();
            $table->string('platform_number', 64)->nullable();
            $table->string('fba_order_id', 64)->nullable();
            $table->text('delivery_instructions')->nullable();

            $table->string('upload_batch', 64)->nullable()->index();
            $table->timestamps();

            $table->index(['platform', 'shop_name']);
            $table->index('create_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fourseller_orders');
    }
};
