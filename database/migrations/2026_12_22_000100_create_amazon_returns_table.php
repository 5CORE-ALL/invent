<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Amazon customer returns, one row per returned line (FBA customer-returns report and the
 * merchant-fulfilled returns report). Filled by `php artisan amazon:sync-returns`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('amazon_returns')) {
            return;
        }

        Schema::create('amazon_returns', function (Blueprint $table) {
            $table->id();
            $table->char('row_hash', 40)->unique();
            $table->string('source', 8)->index();            // fba | mfn
            $table->dateTime('return_date')->nullable()->index();
            $table->string('order_id', 40)->nullable()->index();
            $table->string('sku', 120)->nullable()->index();
            $table->string('asin', 20)->nullable();
            $table->string('fnsku', 20)->nullable();
            $table->string('product_name', 500)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->string('reason', 255)->nullable();
            $table->string('disposition', 120)->nullable();   // FBA: SELLABLE / CUSTOMER_DAMAGED / ...
            $table->string('status', 120)->nullable();         // FBA: Unit returned to inventory / ...
            $table->string('resolution', 120)->nullable();     // MFN: Refund / Replacement ...
            $table->string('fulfillment_center', 20)->nullable();
            $table->string('license_plate', 60)->nullable();
            $table->text('customer_comments')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('amazon_returns');
    }
};
