<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit trail for Wayfair inventory.
 *
 * wayfair_inventory_syncs       one row per run: a nightly/on-demand verification of Wayfair's Inventory Export
 *                               (type = verify) or one inventory.save chunk of the existing push (type = feed).
 * wayfair_inventory_sync_items  one row per SKU in that run: target qty, what Wayfair reports, API errors.
 *
 * Purely additive. Nothing here is read by the push, and nothing here writes a quantity.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wayfair_inventory_syncs')) {
            Schema::create('wayfair_inventory_syncs', function (Blueprint $table) {
                $table->id();
                $table->string('type', 16);                       // verify | feed
                $table->string('trigger', 16)->nullable();        // scheduled | manual | push
                $table->string('status', 24)->default('running'); // running | completed | failed | aborted
                $table->string('source_file')->nullable();        // exported CSV used by a verify run
                $table->dateTime('export_downloaded_at')->nullable();
                $table->string('feed_handle', 64)->nullable();    // Wayfair inventory.save handle (type = feed)
                $table->string('feed_kind', 16)->nullable();
                $table->string('feed_status', 32)->nullable();
                $table->unsignedInteger('sku_count')->default(0);
                $table->unsignedInteger('matched_count')->default(0);
                $table->unsignedInteger('mismatch_count')->default(0);
                $table->unsignedInteger('missing_count')->default(0);      // in Laravel, not in the Wayfair export
                $table->unsignedInteger('unmatched_count')->default(0);    // in the Wayfair export, not in Laravel
                $table->unsignedInteger('no_target_count')->default(0);    // no Shopify quantity to compute a target
                $table->unsignedInteger('verified_count')->default(0);     // rows marked Wayfair-confirmed by the export
                $table->unsignedInteger('error_count')->default(0);
                $table->text('message')->nullable();
                $table->json('summary')->nullable();
                $table->dateTime('started_at')->nullable();
                $table->dateTime('finished_at')->nullable();
                $table->timestamps();

                $table->index(['type', 'started_at'], 'wf_inv_syncs_type_started_idx');
                $table->index('feed_handle', 'wf_inv_syncs_handle_idx');
            });
        }

        if (! Schema::hasTable('wayfair_inventory_sync_items')) {
            Schema::create('wayfair_inventory_sync_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('sync_id');
                $table->string('sku', 191);
                $table->string('mplid', 32)->nullable();
                $table->string('status', 24);                     // verify: match|mismatch|missing_on_wayfair|not_in_laravel|no_target; feed: accepted|rejected
                $table->string('reason', 48)->nullable();
                $table->integer('target_qty')->nullable();        // what Laravel wants Wayfair to show
                $table->integer('stored_qty')->nullable();        // wayfair_pricing_prices.wayfair_stock at the time
                $table->integer('wf_in_stock')->nullable();       // Wayfair export "In Stock"
                $table->integer('wf_available')->nullable();      // Wayfair export "Available"
                $table->dateTime('wf_in_stock_updated_at')->nullable();
                $table->integer('shopify_qty')->nullable();
                $table->string('feed_handle', 64)->nullable();    // latest push that touched this SKU
                $table->string('feed_status', 32)->nullable();
                $table->text('api_error')->nullable();
                $table->boolean('verified')->default(false);      // export confirms the stored quantity
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->index('sync_id', 'wf_inv_items_sync_idx');
                $table->index(['sync_id', 'status'], 'wf_inv_items_sync_status_idx');
                $table->index('sku', 'wf_inv_items_sku_idx');
                $table->foreign('sync_id', 'wf_inv_items_sync_fk')->references('id')->on('wayfair_inventory_syncs')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wayfair_inventory_sync_items');
        Schema::dropIfExists('wayfair_inventory_syncs');
    }
};
