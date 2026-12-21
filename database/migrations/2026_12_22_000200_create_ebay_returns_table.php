<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * eBay returns for the three eBay accounts (eBay Post-Order API), one row per returned item.
 * Filled by `php artisan ebay:sync-returns`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ebay_returns')) {
            return;
        }

        Schema::create('ebay_returns', function (Blueprint $table) {
            $table->id();
            $table->char('row_hash', 40)->unique();
            $table->string('account', 8)->index();            // ebay1 | ebay2 | ebay3
            $table->string('return_id', 40)->index();
            $table->dateTime('return_date')->nullable()->index();
            $table->string('order_id', 40)->nullable()->index();
            $table->string('item_id', 40)->nullable()->index();
            $table->string('transaction_id', 40)->nullable();
            $table->string('sku', 128)->nullable();            // when eBay gives it; otherwise resolved when the page loads
            $table->unsignedInteger('quantity')->default(1);
            $table->string('reason', 255)->nullable();
            $table->string('return_type', 40)->nullable();     // MONEY_BACK / REPLACEMENT
            $table->string('state', 60)->nullable();
            $table->string('status', 80)->nullable();
            $table->decimal('refund_amount', 12, 2)->nullable();
            $table->string('currency', 8)->nullable();
            $table->string('buyer', 120)->nullable();
            $table->text('comments')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ebay_returns');
    }
};
