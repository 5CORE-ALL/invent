<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dynamic volume-pricing rules for /volume-pricing.
 * A rule picks SKUs by conditions (weight / Dil / text) and gives up to 3 quantity slabs,
 * each a % discount, limited to a total shipment weight of at most 20 LB.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('volume_pricing_rules')) {
            return;
        }

        Schema::create('volume_pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('priority')->default(100);
            $table->decimal('max_weight_lb', 6, 2)->default(20);
            $table->json('slabs');
            $table->json('conditions')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('volume_pricing_rules');
    }
};
