<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TikTok Shop 1 / 2 returns, one row per returned item. Filled by `php artisan tiktok:sync-returns`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tiktok_returns')) {
            return;
        }

        Schema::create('tiktok_returns', function (Blueprint $table) {
            $table->id();
            $table->char('row_hash', 40)->unique();
            $table->string('account', 8)->index();            // tiktok1 | tiktok2
            $table->string('return_id', 64)->index();
            $table->dateTime('return_date')->nullable()->index();
            $table->string('order_id', 64)->nullable()->index();
            $table->string('product_id', 64)->nullable();
            $table->string('sku_id', 64)->nullable();
            $table->string('sku', 128)->nullable();           // seller SKU
            $table->unsignedInteger('quantity')->default(1);
            $table->string('reason', 255)->nullable();
            $table->string('return_type', 40)->nullable();    // REFUND / RETURN_AND_REFUND / REPLACEMENT
            $table->string('status', 80)->nullable();
            $table->decimal('refund_amount', 12, 2)->nullable();
            $table->string('currency', 8)->nullable();
            $table->longText('raw_json')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tiktok_returns');
    }
};
