<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('amz_competitor_analysis_lmp_statuses')) {
            return;
        }

        Schema::create('amz_competitor_analysis_lmp_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('sku');
            $table->string('sku_norm')->unique();
            $table->string('status', 20);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('amz_competitor_analysis_lmp_statuses');
    }
};
