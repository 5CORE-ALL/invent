<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Approved-rule settings and the last stock Temu returned for Traffic Boost
 * (ordinary qty + pre-sale qty). The page recomputes days of supply from this.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('temu_traffic_boost_settings')) {
            Schema::create('temu_traffic_boost_settings', function (Blueprint $table) {
                $table->id();
                $table->json('rules');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('temu_traffic_boost_stocks')) {
            Schema::create('temu_traffic_boost_stocks', function (Blueprint $table) {
                $table->id();
                $table->string('sku', 120)->unique();
                $table->string('goods_id', 40)->nullable();
                $table->string('sku_id', 40)->nullable()->index();
                $table->unsignedInteger('ordinary_qty')->default(0);
                $table->unsignedInteger('presale_qty')->default(0);
                $table->string('last_push_status', 20)->nullable();
                $table->text('last_push_message')->nullable();
                $table->timestamp('pulled_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('temu_traffic_boost_stocks');
        Schema::dropIfExists('temu_traffic_boost_settings');
    }
};
