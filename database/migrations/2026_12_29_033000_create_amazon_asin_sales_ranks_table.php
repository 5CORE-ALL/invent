<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('amazon_asin_sales_ranks')) {
            return;
        }

        Schema::create('amazon_asin_sales_ranks', function (Blueprint $table) {
            $table->id();
            $table->string('asin', 10)->unique();
            $table->unsignedInteger('sales_rank');
            $table->string('sales_rank_category', 191)->nullable();
            $table->string('sales_rank_text', 1000)->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('amazon_asin_sales_ranks');
    }
};
