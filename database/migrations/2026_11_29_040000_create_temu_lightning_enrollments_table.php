<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remembers which Temu goods the slab-driven Lightning Deal job enrolled, so a later
 * run can tell when a goods stopped being eligible (INV 0 / slab removed) or the deal ended.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('temu_lightning_enrollments')) {
            return;
        }

        Schema::create('temu_lightning_enrollments', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 16);
            $table->string('goods_id', 40);
            $table->string('activity_id', 40);
            $table->string('activity_name')->nullable();
            $table->unsignedBigInteger('activity_end_ts')->nullable();
            $table->json('skus')->nullable();          // [{sku_id, sku, price, qty, slab_pct}]
            // enrolled | needs_withdrawal | ended | failed
            $table->string('status', 24)->default('enrolled');
            $table->text('message')->nullable();
            $table->timestamp('enrolled_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['channel', 'goods_id', 'activity_id'], 'temu_ln_enroll_unique');
            $table->index(['channel', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('temu_lightning_enrollments');
    }
};
