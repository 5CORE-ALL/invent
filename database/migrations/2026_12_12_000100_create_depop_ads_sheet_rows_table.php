<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rows of the Depop sales/fees export uploaded on /depop-ads (Boosting fee = Depop ad spend).
     * Buyer name / address columns of the export are deliberately NOT stored.
     */
    public function up(): void
    {
        if (Schema::hasTable('depop_ads_sheet_rows')) {
            return;
        }

        Schema::create('depop_ads_sheet_rows', function (Blueprint $t) {
            $t->id();
            $t->char('row_hash', 40)->unique();          // sale date + time + buyer + sku + prices: re-uploading the same sheet updates instead of duplicating
            $t->date('sale_date')->nullable()->index();
            $t->string('sale_time', 20)->nullable();
            $t->date('listing_date')->nullable();
            $t->string('bundle', 10)->nullable();
            $t->string('bundle_items', 20)->nullable();
            $t->string('buyer', 120)->nullable();
            $t->string('brand', 120)->nullable();
            $t->string('sku', 190)->nullable()->index();
            $t->text('description')->nullable();
            $t->string('size', 60)->nullable();
            $t->decimal('item_price', 10, 2)->nullable();
            $t->decimal('buyer_shipping_cost', 10, 2)->nullable();
            $t->decimal('total', 10, 2)->nullable();
            $t->decimal('usps_cost', 10, 2)->nullable();
            $t->decimal('depop_fee', 10, 2)->nullable();
            $t->decimal('depop_payments_fee', 10, 2)->nullable();
            $t->decimal('buyer_marketplace_fee', 10, 2)->nullable();
            $t->decimal('boosting_fee', 10, 2)->nullable();
            $t->string('payment_type', 40)->nullable();
            $t->date('estimated_payout_date')->nullable();
            $t->date('payout_arrival_date')->nullable();
            $t->string('category', 120)->nullable();
            $t->decimal('us_sales_tax', 10, 2)->nullable();
            $t->decimal('refunded_to_buyer', 10, 2)->nullable();
            $t->decimal('fees_refunded_to_seller', 10, 2)->nullable();
            $t->string('source_file', 190)->nullable();
            $t->string('uploaded_by', 120)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('depop_ads_sheet_rows');
    }
};
