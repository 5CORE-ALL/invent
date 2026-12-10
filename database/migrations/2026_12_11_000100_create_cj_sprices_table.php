<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Saved S PRC (selling price) per SKU for /cjdropshipping/analytics.
     */
    public function up(): void
    {
        if (Schema::hasTable('cj_sprices')) {
            return;
        }

        Schema::create('cj_sprices', function (Blueprint $t) {
            $t->id();
            $t->string('sku', 120)->unique();
            $t->decimal('sprice', 10, 2)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cj_sprices');
    }
};
