<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('amazon_ads_nar')) {
            return;
        }

        Schema::create('amazon_ads_nar', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 8)->default('sp');
            $table->string('campaign_id', 64)->unique();
            $table->string('campaign_name')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('amazon_ads_nar');
    }
};
