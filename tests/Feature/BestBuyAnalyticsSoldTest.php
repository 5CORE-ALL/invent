<?php

namespace Tests\Feature;

use App\Http\Controllers\MarketPlace\BestBuyPricingController;
use App\Models\ShopifySku;
use App\Services\LmpSkuGroupService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BestBuyAnalyticsSoldTest extends TestCase
{
    public function test_l30_includes_l7_from_orders_even_when_offer_sold_count_is_zero(): void
    {
        $this->travelTo(Carbon::parse('2026-12-12 12:00:00', 'America/Los_Angeles'));
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::statement('CREATE TABLE product_master (sku TEXT, parent TEXT, "Values" TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE shopify_skus ('.implode(', ', ShopifySku::LOOKUP_COLUMNS).')');
        DB::statement('CREATE TABLE bestbuy_usa_products (id INTEGER PRIMARY KEY, sku TEXT, m_l30 INTEGER, price REAL, listing_status TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE bestbuy_sku_competitors (marketplace TEXT, total_price REAL)');
        DB::statement('CREATE TABLE marketplace_percentages (marketplace TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE channel_tabulator_column_settings (channel_name TEXT, visibility TEXT)');
        foreach (['amazon_datsheets', 'amazon_data_view', 'bestbuy_usa_data_views', 'bestbuy_usa_listing_statuses'] as $table) {
            DB::statement("CREATE TABLE {$table} (sku TEXT, value TEXT)");
        }
        DB::statement('CREATE TABLE mirakl_daily_data (channel_name TEXT, order_id TEXT, order_line_id TEXT, sku TEXT,
            quantity INTEGER, status TEXT, period TEXT, order_created_at TEXT)');
        DB::table('product_master')->insert(['sku' => 'BB-1', 'Values' => '{"lp":5}']);
        DB::table('bestbuy_usa_products')->insert([
            'sku' => 'BB-1', 'price' => 20, 'listing_status' => 'active', 'm_l30' => 0, 'updated_at' => now(),
        ]);
        $line = [
            'channel_name' => 'Best Buy USA', 'order_id' => 'A', 'order_line_id' => '1', 'sku' => 'bb_1',
            'quantity' => 2, 'status' => 'SHIPPED', 'period' => 'l30', 'order_created_at' => '2026-12-12 18:00:00',
        ];
        DB::table('mirakl_daily_data')->insert([
            $line,
            ['period' => 'l60'] + $line, // Same order line in both imports.
            ['order_id' => 'B', 'quantity' => 3, 'order_created_at' => '2026-11-13 08:00:00'] + $line, // First second of L30 (Pacific).
            ['order_id' => 'C', 'quantity' => 4, 'order_created_at' => '2026-11-13 07:59:59'] + $line,
            ['order_id' => 'D', 'status' => 'CANCELLED'] + $line,
            ['order_id' => 'E', 'channel_name' => 'Other'] + $line,
        ]);

        $groups = $this->createMock(LmpSkuGroupService::class);
        $groups->method('groupContaining')->willReturn([]);
        $response = (new BestBuyPricingController($groups))->getViewBestBuyData(new Request());
        $row = $response->getData(true)['data'][0];
        $this->assertSame(2, $row['BB L7']);
        $this->assertSame(5, $row['BB L30']);
        $this->assertSame(4, $row['BB L60']);
        $this->assertSame(100, $row['Sales L30']);
    }
}
