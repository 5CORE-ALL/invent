<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_ranking_rule_settings')) {
            return;
        }

        Schema::create('product_ranking_rule_settings', function (Blueprint $table) {
            $table->id();
            $table->json('rules')->nullable();
            $table->string('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_ranking_rule_settings');
    }
};
