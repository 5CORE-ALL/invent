<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Products that are still being sourced. They live OUTSIDE product_master on purpose so they
 * never show up in CP Masters or any other page. Only Purchase Forecast Analysis and
 * Purchase Order read this table (see SourcingProduct::forecastRows()).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sourcing_products')) {
            return;
        }

        Schema::create('sourcing_products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 191)->unique();
            $table->string('parent', 191)->nullable();
            $table->string('title', 255)->nullable();
            $table->string('supplier', 191)->nullable();
            $table->string('image_path', 500)->nullable();
            $table->string('item_link', 500)->nullable();
            $table->decimal('cp', 12, 2)->nullable();
            $table->unsignedInteger('moq')->nullable();
            $table->decimal('cbm', 12, 4)->nullable();
            $table->text('remark')->nullable();
            $table->string('created_by', 191)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sourcing_products');
    }
};
