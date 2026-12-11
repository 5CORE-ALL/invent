<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rolling history for EVERY badge of /facebook-all-ads-sheet (L30 Enabled + L30 All).
 *
 * The per-campaign daily snapshot already stored impr / clk / spend / sales / sold / sbgt.
 * The remaining badges also need:
 *   • is_active  — was the campaign enabled that day (the "L30 Enabled" card = is_active = 1,
 *                  and Count / Active are COUNT / SUM(is_active)),
 *   • lt_*       — the lifetime totals behind the LT Spend / LT Sales / LT Acos / LT CTR /
 *                  LT Sold / LT CVR / LT CPS badges.
 * Columns are nullable: days saved before this migration have no value, so those badges simply
 * start their history on the first snapshot after it.
 */
return new class extends Migration
{
    private const TABLE = 'facebook_campaign_metric_snapshots';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        Schema::table(self::TABLE, function (Blueprint $table) {
            if (! Schema::hasColumn(self::TABLE, 'is_active')) {
                $table->boolean('is_active')->nullable()->after('sbgt');
            }
            foreach (['lt_spend', 'lt_sales', 'lt_impr', 'lt_clk', 'lt_sold'] as $col) {
                if (! Schema::hasColumn(self::TABLE, $col)) {
                    $table->decimal($col, 16, 2)->nullable()->after('sbgt');
                }
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        Schema::table(self::TABLE, function (Blueprint $table) {
            foreach (['is_active', 'lt_spend', 'lt_sales', 'lt_impr', 'lt_clk', 'lt_sold'] as $col) {
                if (Schema::hasColumn(self::TABLE, $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
