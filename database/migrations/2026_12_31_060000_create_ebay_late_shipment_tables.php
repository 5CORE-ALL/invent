<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Late shipment transactions from eBay's "Late shipment" report (Seller Hub), uploaded on /late-shipment-report-ebay1. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ebay_late_shipment_records')) {
            Schema::create('ebay_late_shipment_records', function (Blueprint $table) {
                $table->id();
                $table->char('row_key', 40)->unique();
                $table->string('transaction_id', 64)->nullable()->index();
                $table->string('order_number', 64)->nullable()->index();
                $table->string('item_id', 32)->nullable()->index();
                $table->string('item_title', 500)->nullable();
                $table->string('buyer_id', 100)->nullable();
                $table->string('region', 64)->nullable();
                $table->string('evaluation_period', 64)->nullable();
                $table->string('transaction_period', 100)->nullable();
                $table->dateTime('transaction_date')->nullable()->index();
                $table->dateTime('payment_cleared_date')->nullable();
                $table->boolean('tracking_late')->nullable();
                $table->boolean('buyer_late')->nullable();
                $table->boolean('counted')->nullable();
                $table->unsignedSmallInteger('stated_handling_time')->nullable();
                $table->dateTime('handle_by_date')->nullable();
                $table->dateTime('first_scan_date')->nullable();
                $table->boolean('handling_missed')->nullable();
                $table->decimal('missed_hours', 10, 2)->nullable();
                $table->string('tracking_number', 128)->nullable();
                $table->dateTime('tracking_upload_date')->nullable();
                $table->string('transaction_type', 64)->nullable();
                $table->dateTime('max_estimated_delivery_date')->nullable();
                $table->dateTime('delivery_scan_date')->nullable();
                $table->string('carrier', 100)->nullable();
                $table->string('carrier_service', 100)->nullable();
                $table->string('category', 191)->nullable();
                $table->string('listing_site', 64)->nullable();
                $table->json('raw')->nullable();
                $table->unsignedBigInteger('uploaded_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ebay_late_shipment_remarks')) {
            Schema::create('ebay_late_shipment_remarks', function (Blueprint $table) {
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
        Schema::dropIfExists('ebay_late_shipment_remarks');
        Schema::dropIfExists('ebay_late_shipment_records');
    }
};