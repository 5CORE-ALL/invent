<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables behind the eBay relist / campaign-ads reconciler (`ebay:reconcile-campaign-ads`).
 *
 *  ebay_listing_id_history   every item id a SKU has ever had (ebay_metrics overwrites item_id on a relist, so
 *                            without this the old id can no longer be tied to its SKU)
 *  ebay_ad_reconcile_items   review queue: what the reconciler found but must NOT change on its own
 *  ebay_ad_reconcile_audit   every change it did make, with the full "before" row, so nothing is lost
 *  ebay_ad_reconcile_runs    one row per run: mode, status, counts, error (drives "last successful run")
 *
 * Additive only: no existing table is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ebay_listing_id_history')) {
            Schema::create('ebay_listing_id_history', function (Blueprint $t) {
                $t->id();
                $t->string('account', 16);
                $t->string('item_id', 64);
                $t->string('sku', 255)->nullable();
                $t->string('sku_norm', 191);
                $t->string('source', 40);
                $t->boolean('is_live')->default(false);
                $t->timestamp('first_seen_at')->nullable();
                $t->timestamp('last_seen_at')->nullable();
                $t->unique(['account', 'item_id', 'sku_norm'], 'uniq_ebay_listing_id_history');
                $t->index(['account', 'sku_norm'], 'idx_ebay_listing_id_history_sku');
            });
        }

        if (! Schema::hasTable('ebay_ad_reconcile_runs')) {
            Schema::create('ebay_ad_reconcile_runs', function (Blueprint $t) {
                $t->id();
                $t->string('account', 16);
                $t->string('mode', 16);                 // incremental | full
                $t->string('status', 16);               // running | success | failed | skipped_locked
                $t->boolean('dry_run')->default(false);
                $t->timestamp('started_at')->nullable();
                $t->timestamp('finished_at')->nullable();
                $t->text('stats')->nullable();          // json
                $t->text('error')->nullable();
                $t->index(['account', 'status', 'finished_at'], 'idx_ebay_ad_reconcile_runs_last');
            });
        }

        if (! Schema::hasTable('ebay_ad_reconcile_items')) {
            Schema::create('ebay_ad_reconcile_items', function (Blueprint $t) {
                $t->id();
                $t->string('account', 16);
                $t->string('type', 40);                 // GHOST_ROW | MISSING_SKU | OLD_RUNNING_ON_INACTIVE | NEW_LISTING_NO_CAMPAIGN
                $t->string('reason', 60)->nullable();
                $t->string('fingerprint', 64);          // sha1 of account|type|listing|campaign|new listing
                $t->string('listing_id', 255)->nullable();
                $t->string('new_listing_id', 64)->nullable();
                $t->string('sku', 255)->nullable();
                $t->string('campaign_id', 64)->nullable();
                $t->string('campaign_name', 255)->nullable();
                $t->unsignedBigInteger('ads_row_id')->nullable();
                $t->text('details')->nullable();        // json
                $t->string('status', 12)->default('OPEN');   // OPEN | RESOLVED
                $t->timestamp('first_detected_at')->nullable();
                $t->timestamp('last_detected_at')->nullable();
                $t->timestamp('resolved_at')->nullable();
                $t->string('resolution', 60)->nullable();
                $t->unique(['account', 'fingerprint'], 'uniq_ebay_ad_reconcile_items_fp');
                $t->index(['account', 'status', 'type'], 'idx_ebay_ad_reconcile_items_open');
            });
        }

        if (! Schema::hasTable('ebay_ad_reconcile_audit')) {
            Schema::create('ebay_ad_reconcile_audit', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('run_id')->nullable();
                $t->string('account', 16);
                $t->string('action', 24);               // sku_fill | archive_row | remap_row
                $t->unsignedBigInteger('ads_row_id')->nullable();
                $t->string('listing_id', 255)->nullable();
                $t->string('new_listing_id', 64)->nullable();
                $t->string('sku', 255)->nullable();
                $t->string('reason', 80)->nullable();
                $t->longText('before_row')->nullable(); // json of the whole ad row before the change
                $t->timestamp('created_at')->nullable();
                $t->timestamp('restored_at')->nullable();   // set by ebay:reconcile-restore --apply
                $t->index(['account', 'action'], 'idx_ebay_ad_reconcile_audit_action');
                $t->index(['account', 'listing_id'], 'idx_ebay_ad_reconcile_audit_listing');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ebay_ad_reconcile_audit');
        Schema::dropIfExists('ebay_ad_reconcile_items');
        Schema::dropIfExists('ebay_ad_reconcile_runs');
        Schema::dropIfExists('ebay_listing_id_history');
    }
};
