<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Persist "Ordered product sales" (ItemPrice − PromotionDiscount, falling back to stored price − shipping − gift wrap)
 * per order line as a STORED generated column.
 *
 * Before: every /amazon-tabulator-view load re-parsed raw_data JSON for every order line in SQL
 * (~10 JSON_VALID / JSON_EXTRACT calls per row, twice per page load).
 * Now: MySQL computes it once when a row is written; queries just SUM the column.
 *
 * The expression is a frozen copy of AmazonOrder::orderedProductSalesSql() as of this migration.
 * If that formula ever changes, add a new migration that rebuilds this column.
 */
return new class extends Migration
{
    private function money(string $pascalPath, string $camelPath): string
    {
        $j = '`raw_data`';
        $payload = "CASE WHEN {$j} IS NULL OR JSON_VALID({$j}) = 0 THEN NULL WHEN JSON_TYPE({$j}) = 'STRING' THEN JSON_UNQUOTE({$j}) ELSE {$j} END";
        $pascal = "NULLIF(NULLIF(JSON_UNQUOTE(JSON_EXTRACT({$payload}, '{$pascalPath}')), ''), 'null')";
        $camel = "NULLIF(NULLIF(JSON_UNQUOTE(JSON_EXTRACT({$payload}, '{$camelPath}')), ''), 'null')";

        return "IF(COALESCE(JSON_VALID({$payload}), 0) = 1, GREATEST(
            COALESCE(CAST({$pascal} AS DECIMAL(12,2)), 0),
            COALESCE(CAST({$camel} AS DECIMAL(12,2)), 0)
        ), 0)";
    }

    private function expression(): string
    {
        $item = $this->money('$.ItemPrice.Amount', '$.itemPrice.amount');
        $promo = $this->money('$.PromotionDiscount.Amount', '$.promotionDiscount.amount');
        $ship = $this->money('$.ShippingPrice.Amount', '$.shippingPrice.amount');
        $gift = $this->money('$.GiftWrapPrice.Amount', '$.giftWrapPrice.amount');
        $stored = 'COALESCE(`price`, 0)';

        return "GREATEST(0, CASE WHEN ({$item}) > 0 THEN ({$item} - {$promo}) ELSE ({$stored} - {$ship} - {$gift}) END)";
    }

    public function up(): void
    {
        if (! Schema::hasTable('amazon_order_items') || Schema::hasColumn('amazon_order_items', 'ordered_product_sales')) {
            return;
        }

        $expr = $this->expression();
        DB::statement(
            "ALTER TABLE `amazon_order_items` ADD COLUMN `ordered_product_sales` DECIMAL(12,2) "
            ."GENERATED ALWAYS AS ({$expr}) STORED"
        );
    }

    public function down(): void
    {
        if (Schema::hasTable('amazon_order_items') && Schema::hasColumn('amazon_order_items', 'ordered_product_sales')) {
            DB::statement('ALTER TABLE `amazon_order_items` DROP COLUMN `ordered_product_sales`');
        }
    }
};
