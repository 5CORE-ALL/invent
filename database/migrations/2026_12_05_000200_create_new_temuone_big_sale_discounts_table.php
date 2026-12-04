<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Big Sale discount per SKU on /new-temuone: discount %, the period it runs for and whether it is switched on.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('new_temuone_big_sale_discounts')) {
            Schema::create('new_temuone_big_sale_discounts', function (Blueprint $table) {
                $table->id();
                $table->string('sku', 191)->unique();
                $table->decimal('discount_pct', 6, 2);
                $table->date('start_date');
                $table->date('end_date');
                $table->boolean('is_active')->default(true);
                $table->string('applied_by', 191)->nullable();
                $table->timestamp('applied_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('new_temuone_big_sale_discounts');
    }
};
