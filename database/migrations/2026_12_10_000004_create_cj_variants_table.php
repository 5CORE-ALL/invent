<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * CJ Dropshipping variants (products of the CJ account) with their CJ warehouse stock.
     * `our_sku` is the mapping to our own SKU, entered on the Products tab.
     */
    public function up(): void
    {
        if (Schema::hasTable('cj_variants')) {
            return;
        }

        Schema::create('cj_variants', function (Blueprint $t) {
            $t->id();
            $t->string('vid', 40)->unique();
            $t->string('pid', 40)->index();
            $t->string('product_name', 300)->nullable();
            $t->string('product_sku', 80)->nullable();
            $t->string('variant_sku', 80)->nullable()->index();
            $t->string('variant_key', 200)->nullable();
            $t->string('barcode', 80)->nullable();
            $t->string('image', 500)->nullable();
            $t->decimal('sell_price', 12, 2)->nullable();
            $t->string('our_sku', 120)->nullable()->index();
            $t->integer('stock_total')->nullable();
            $t->integer('stock_us')->nullable();
            $t->integer('stock_cn')->nullable();
            $t->json('stock_areas')->nullable();
            $t->timestamp('stock_synced_at')->nullable();
            $t->timestamp('listed_synced_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cj_variants');
    }
};
