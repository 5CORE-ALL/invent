<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remember where wayfair_pricing_prices.wayfair_stock came from.
 *
 * Wayfair offers no way to read inventory back, so after an accepted inventory.save the app stores
 * the quantity it pushed. That is a target, not what Wayfair applied. Provenance lets the
 * Wayfair Analytics page tell "pushed, unconfirmed" apart from a value read from a Wayfair sheet.
 *
 * wayfair_stock_source: pushed (our own push target) | sheet (uploaded Wayfair sheet) | wayfair (API read-back)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wayfair_pricing_prices')) {
            return;
        }

        Schema::table('wayfair_pricing_prices', function (Blueprint $table) {
            if (! Schema::hasColumn('wayfair_pricing_prices', 'wayfair_stock_source')) {
                $table->string('wayfair_stock_source', 16)->nullable();
            }
            if (! Schema::hasColumn('wayfair_pricing_prices', 'wayfair_stock_synced_at')) {
                $table->dateTime('wayfair_stock_synced_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('wayfair_pricing_prices')) {
            return;
        }

        Schema::table('wayfair_pricing_prices', function (Blueprint $table) {
            foreach (['wayfair_stock_source', 'wayfair_stock_synced_at'] as $column) {
                if (Schema::hasColumn('wayfair_pricing_prices', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
