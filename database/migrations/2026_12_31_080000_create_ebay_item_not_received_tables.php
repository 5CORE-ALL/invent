<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Item not received" cases from eBay's Seller Hub report, uploaded on /item-not-received-ebay1. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ebay_item_not_received_records')) {
            Schema::create('ebay_item_not_received_records', function (Blueprint $table) {
                $table->id();
                $table->unsignedTinyInteger('channel')->default(1)->index();
                $table->char('row_key', 40)->unique();
                $table->string('transaction_id', 64)->nullable()->index();
                $table->string('case_id', 64)->nullable()->index();
                $table->string('item_id', 32)->nullable()->index();
                $table->string('item_title', 500)->nullable();
                $table->string('buyer_id', 100)->nullable();
                $table->string('listing_site', 64)->nullable();
                $table->decimal('item_price', 10, 2)->nullable();
                $table->string('category', 191)->nullable();
                $table->string('shipping_category', 64)->nullable();
                $table->dateTime('transaction_date')->nullable()->index();
                $table->dateTime('estimated_delivery_date')->nullable();
                $table->dateTime('handle_by_date')->nullable();
                $table->unsignedSmallInteger('stated_handling_time')->nullable();
                $table->string('tracking_number', 128)->nullable();
                $table->dateTime('delivered_date')->nullable();
                $table->dateTime('case_file_date')->nullable()->index();
                $table->boolean('included_in_rate')->nullable();
                $table->json('raw')->nullable();
                $table->unsignedBigInteger('uploaded_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ebay_item_not_received_remarks')) {
            Schema::create('ebay_item_not_received_remarks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('record_id')->index();
                $table->string('remark', 1000);
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ebay_item_not_received_remarks');
        Schema::dropIfExists('ebay_item_not_received_records');
    }
};