<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Temu 1 / Temu 2 after-sales (returns) rows. Filled by `php artisan temu:sync-returns`.
 * raw_json keeps the full Temu record so the parsing can be refined without fetching again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('temu_returns')) {
            return;
        }

        Schema::create('temu_returns', function (Blueprint $table) {
            $table->id();
            $table->char('row_hash', 40)->unique();
            $table->string('account', 8)->index();            // temu1 | temu2
            $table->string('return_id', 64)->index();
            $table->dateTime('return_date')->nullable()->index();
            $table->string('order_sn', 64)->nullable()->index();
            $table->string('parent_order_sn', 64)->nullable()->index();
            $table->string('sku_id', 64)->nullable();
            $table->string('sku', 128)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->string('reason', 255)->nullable();
            $table->string('status', 80)->nullable();
            $table->decimal('refund_amount', 12, 2)->nullable();
            $table->longText('raw_json')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('temu_returns');
    }
};
