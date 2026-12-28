<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Late order lines from Amazon's uploaded On-Time Delivery Rate defect report (/on-time-delivery-rate). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('on_time_delivery_records')) {
            return;
        }

        Schema::create('on_time_delivery_records', function (Blueprint $table) {
            $table->id();
            $table->char('row_key', 40)->unique();
            $table->string('order_id', 64)->index();
            $table->string('sku', 191)->nullable();
            $table->unsignedInteger('unit_count');
            $table->dateTime('order_date')->nullable();
            $table->dateTime('promised_ship_date')->nullable();
            $table->dateTime('ship_confirm_date')->nullable();
            $table->dateTime('carrier_first_scan_date')->nullable();
            // Every row is late against this date; it is the one Amazon's OTDR policy uses.
            $table->dateTime('promised_delivery_date')->nullable()->index();
            $table->dateTime('promised_delivery_extended_date')->nullable();
            $table->dateTime('actual_delivery_date')->nullable();
            $table->boolean('late_with_extension')->nullable();
            $table->string('carrier_name', 100)->nullable();
            $table->string('ship_method', 100)->nullable();
            $table->string('shipping_option', 100)->nullable();
            $table->string('tracking_id', 128)->nullable();
            $table->string('origin_country', 32)->nullable();
            $table->json('raw')->nullable();
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('on_time_delivery_records');
    }
};
