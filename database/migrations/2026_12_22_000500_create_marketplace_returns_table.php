<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Returns / refunds for marketplaces without their own returns table (walmart, shopifyb2c, ...).
 * One row per returned item. Filled by `php artisan returns:sync`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('marketplace_returns')) {
            return;
        }

        Schema::create('marketplace_returns', function (Blueprint $table) {
            $table->id();
            $table->char('row_hash', 40)->unique();
            $table->string('channel', 24)->index();            // walmart | shopifyb2c | ...
            $table->string('return_id', 64)->index();
            $table->dateTime('return_date')->nullable()->index();
            $table->string('order_id', 64)->nullable()->index();
            $table->string('sku', 128)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->string('reason', 255)->nullable();
            $table->string('return_type', 40)->nullable();
            $table->string('status', 80)->nullable();
            $table->decimal('refund_amount', 12, 2)->nullable();
            $table->string('currency', 8)->nullable();
            $table->longText('raw_json')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_returns');
    }
};
