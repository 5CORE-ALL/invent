<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Real Shopify discount-code coupons (B2C / PLS / B5C). Additive only: four new tables, nothing existing is
 * altered. Account is explicit on every row. Reversible (down() drops the four tables).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shopify_coupons')) {
            Schema::create('shopify_coupons', function (Blueprint $table) {
                $table->id();
                $table->string('account', 16);                       // shopify_b2c | pls | b5c
                $table->string('shop_domain', 191);                  // store the coupon lives in (guards against account mix-ups)
                $table->string('code', 64);                          // what customers type, e.g. SAVE05OFF
                $table->string('title', 255);
                $table->string('discount_id', 191)->nullable();      // gid://shopify/DiscountCodeNode/..., set only after Shopify confirms
                $table->decimal('percentage', 5, 2);
                $table->dateTime('starts_at');
                $table->dateTime('ends_at')->nullable();
                $table->unsignedInteger('usage_limit')->nullable();
                $table->boolean('applies_once_per_customer')->default(false);
                $table->string('desired_state', 16)->default('active');   // what we want: active | inactive
                $table->string('shopify_status', 24)->nullable();         // last read: ACTIVE | EXPIRED | SCHEDULED
                $table->string('sync_status', 16)->default('pending');    // pending | verified | drift | failed
                $table->dateTime('last_verified_at')->nullable();
                $table->text('last_error')->nullable();
                $table->string('last_error_kind', 32)->nullable();
                $table->unsignedInteger('usage_count')->nullable();       // Shopify asyncUsageCount (lags real usage)
                $table->dateTime('usage_checked_at')->nullable();
                $table->string('created_by', 191)->nullable();
                // Set ONLY when the automation itself deactivated the coupon because every product sold. auto_deactivated_ends_at keeps
                // the end date the coupon had before (Shopify sets endsAt = now on deactivation, so it would otherwise be lost).
                // A coupon a person deactivated has neither and is never reactivated by the automation.
                $table->dateTime('auto_deactivated_at')->nullable();
                $table->dateTime('auto_deactivated_ends_at')->nullable();
                $table->timestamps();

                $table->unique(['account', 'code'], 'shopify_coupons_account_code_unique');
                $table->unique(['account', 'discount_id'], 'shopify_coupons_account_discount_unique');
                $table->index(['account', 'sync_status']);
            });
        }

        if (! Schema::hasTable('shopify_coupon_items')) {
            Schema::create('shopify_coupon_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('shopify_coupon_id');
                $table->string('account', 16);
                $table->string('sku', 191);
                $table->string('variant_gid', 191);                  // gid://shopify/ProductVariant/... (this account's store only)
                $table->string('product_gid', 191)->nullable();
                $table->string('state', 16)->default('pending');     // pending | verified | removed_sold (taken off because the SKU sold; re-enrolment candidate)
                $table->dateTime('verified_at')->nullable();
                $table->timestamps();

                $table->unique(['shopify_coupon_id', 'variant_gid'], 'shopify_coupon_items_unique');
                $table->index(['account', 'sku']);
                $table->foreign('shopify_coupon_id')->references('id')->on('shopify_coupons')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('shopify_coupon_audit_logs')) {
            Schema::create('shopify_coupon_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->string('account', 16);
                $table->unsignedBigInteger('shopify_coupon_id')->nullable();
                $table->string('code', 64)->nullable();
                $table->string('action', 32);        // create | update | add_items | remove_items | activate | deactivate | refresh | scopes
                $table->boolean('ok')->default(false);
                $table->boolean('dry_run')->default(false);
                $table->string('kind', 32)->nullable();               // error kind when not ok
                $table->text('message')->nullable();
                $table->json('details')->nullable();                  // never contains tokens
                $table->string('actor', 191)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['account', 'created_at']);
                $table->index(['shopify_coupon_id']);
            });
        }

        // One row per account: the automation switch (default OFF) and the evidence the L30 gate trusts. sales_refreshed_at is
        // written ONLY when this app's own sales refresh finished completely (it is the freshness proof; the ledgers' own
        // updated_at / order dates are not, because a partial or failed sync touches them too).
        if (! Schema::hasTable('shopify_coupon_account_states')) {
            Schema::create('shopify_coupon_account_states', function (Blueprint $table) {
                $table->id();
                $table->string('account', 16)->unique();
                $table->boolean('automation_enabled')->default(false);
                $table->string('automation_changed_by', 191)->nullable();
                $table->dateTime('automation_changed_at')->nullable();
                $table->dateTime('sales_refreshed_at')->nullable();           // START of the last COMPLETE refresh (everything created before it is in the ledger)
                $table->dateTime('sales_refresh_attempted_at')->nullable();
                $table->boolean('sales_refresh_ok')->nullable();
                $table->text('sales_refresh_error')->nullable();
                $table->unsignedSmallInteger('sales_refresh_days')->nullable();
                // which ingest path the last COMPLETE refresh read (shopify_b2c | pls | business5core_api | shopify_b5c); the L30 gate trusts it only while it matches the configured source
                $table->string('sales_source', 24)->nullable();
                $table->dateTime('reconcile_started_at')->nullable();
                $table->dateTime('reconcile_finished_at')->nullable();        // last attempt
                $table->dateTime('reconcile_ok_at')->nullable();              // last attempt that finished without any failure
                $table->boolean('reconcile_ok')->nullable();
                $table->string('reconcile_mode', 8)->nullable();              // dry_run | live (of the last attempt)
                $table->text('reconcile_error')->nullable();
                $table->json('reconcile_summary')->nullable();
                $table->unsignedInteger('consecutive_failures')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shopify_coupon_account_states');
        Schema::dropIfExists('shopify_coupon_audit_logs');
        Schema::dropIfExists('shopify_coupon_items');
        Schema::dropIfExists('shopify_coupons');
    }
};
