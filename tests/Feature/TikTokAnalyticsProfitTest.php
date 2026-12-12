<?php

namespace Tests\Feature;

use App\Http\Controllers\Campaigns\TiktokDashboardController;
use App\Http\Controllers\MarketPlace\TikTokPricingController;
use App\Models\ShopifySku;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TikTokAnalyticsProfitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::statement('CREATE TABLE product_master (sku TEXT, parent TEXT, "Values" TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE shopify_skus ('.implode(', ', ShopifySku::LOOKUP_COLUMNS).')');
        DB::statement('CREATE TABLE marketplace_percentages (marketplace TEXT, percentage REAL, deleted_at TEXT)');
        foreach (['amazon_data_view', 'reverb_view_data', 'tiktok_shop_data_views', 'tiktok_two_shop_data_views', 'tiktok_shop_listing_statuses'] as $table) {
            DB::statement("CREATE TABLE {$table} (sku TEXT, value TEXT)");
        }
        DB::statement('CREATE TABLE tiktok_orders (seller_sku TEXT, order_created_at TEXT, order_status TEXT, quantity INTEGER, sale_price REAL)');
        DB::statement('CREATE TABLE tiktok_gmv_max_campaigns (report_range TEXT, cost REAL, gross_revenue REAL)');
        DB::statement('CREATE TABLE tiktok_gmv_ads (sku TEXT, report_range TEXT, spend REAL)');
        DB::statement('CREATE TABLE tiktok_campaign_reports (campaign_name TEXT, product_id TEXT, report_range TEXT,
            creative_type TEXT, cost REAL, product_ad_impressions INTEGER, product_ad_clicks INTEGER, sku_orders INTEGER,
            gross_revenue REAL, roi REAL, in_roas REAL, custom_status TEXT, budget REAL)');
        DB::statement('CREATE TABLE channel_master_calculated_data (channel TEXT, ads_percentage REAL)');
        DB::table('marketplace_percentages')->insert(['marketplace' => 'TiktokShop', 'percentage' => 90]);
        foreach (['tiktok_products', 'tiktok_products_two'] as $table) {
            DB::statement("CREATE TABLE {$table} (sku TEXT, product_id TEXT, sku_id TEXT, price REAL)");
            DB::table($table)->insert([['sku' => 'TT A', 'price' => 20], ['sku' => 'TT B', 'price' => 20]]);
        }
        foreach (['TT A', 'TT B', 'MISSING'] as $sku) {
            DB::table('product_master')->insert(['sku' => $sku, 'parent' => 'GROUP', 'Values' => '{"lp":9,"ship":2}']);
        }
        $order = ['seller_sku' => 'TT A', 'order_created_at' => now('UTC'), 'quantity' => 5, 'sale_price' => 16];
        DB::table('tiktok_orders')->insert($order);
        DB::table('tiktok_orders')->insert(['order_status' => 'CANCELLED'] + $order);
    }

    private function rows(string $variant = 'v1'): array
    {
        $response = (new TikTokPricingController())->getViewTikTokTabularData(new Request(), $variant);

        return array_column($response->getData(true)['data'], null, '(Child) sku');
    }

    public function test_deducts_channel_ads_once_even_for_unmatched_skus_and_parent_rows(): void
    {
        DB::table('tiktok_gmv_max_campaigns')->insert([
            ['report_range' => 'L30', 'cost' => 4],
            ['report_range' => 'L30', 'cost' => 2],
            ['report_range' => 'L7', 'cost' => 3],
        ]);
        DB::table('tiktok_gmv_ads')->insert(['sku' => 'TT A', 'report_range' => 'L30', 'spend' => 9]);
        $rows = $this->rows();
        // $6 / $80 actual sales, not $100 at today's price or $9 in the separate SKU feed.
        foreach (['TT A', 'TT B', 'PARENT GROUP'] as $sku) {
            $this->assertSame(7.5, $rows[$sku]['Ads%']);
            $this->assertEquals($rows[$sku]['GPFT%'] - 7.5, $rows[$sku]['PFT %']);
        }
        $this->assertSame(27.5, $rows['TT A']['PFT %']);
        $this->assertSame(0, $rows['TT A']['TACOS%']);
        $this->assertSame(0, $rows['MISSING']['PFT %']);
        $this->assertSame(35, $this->rows('v2')['TT A']['PFT %']);
    }

    public function test_l30_all_ads_badge_and_history_match_analytics_not_acos(): void
    {
        DB::table('tiktok_gmv_max_campaigns')->insert([
            ['report_range' => 'L30', 'cost' => 6.12, 'gross_revenue' => 40],
            ['report_range' => 'L7', 'cost' => 3, 'gross_revenue' => 20],
        ]);
        $dashboard = new TiktokDashboardController();
        $current = $dashboard->badgeTones()->getData(true)['current'];
        $this->assertSame(15.3, $current['a']['acos']);
        $this->assertSame(7.65, $current['a']['ads_pct']);
        $this->assertSame($this->rows()['TT A']['Ads%'], $current['a']['ads_pct']);
        $this->assertArrayNotHasKey('ads_pct', $current['e']);

        $history = $dashboard->badgeHistory(new Request(['card' => 'a', 'metric' => 'ads_pct']));
        $this->assertSame([7.65], array_column($history->getData(true)['data'], 'value'));
    }

    public function test_ads_badge_distinguishes_zero_spend_from_missing_sales(): void
    {
        DB::table('tiktok_gmv_max_campaigns')->insert(['report_range' => 'L30', 'cost' => 0]);
        $dashboard = new TiktokDashboardController();
        $this->assertSame(0, $dashboard->badgeTones()->getData(true)['current']['a']['ads_pct']);
        DB::table('tiktok_orders')->update(['order_status' => 'CANCELLED']);
        $this->assertNull($dashboard->badgeTones()->getData(true)['current']['a']['ads_pct']);
    }

    public function test_uses_only_the_correct_shop_snapshot_when_dashboard_is_unavailable(): void
    {
        DB::table('channel_master_calculated_data')->insert([
            ['channel' => 'TikTok Shop 2', 'ads_percentage' => 15],
            ['channel' => 'TikTok Shop', 'ads_percentage' => 0.24],
        ]);
        $this->assertSame(34.76, $this->rows()['TT B']['PFT %']);
    }

    public function test_no_channel_feed_uses_only_spend_30_with_gmv_fallback_and_no_division_by_zero(): void
    {
        DB::table('tiktok_gmv_ads')->insert(['sku' => "tt\u{00a0}a", 'report_range' => 'L30', 'spend' => 40]);
        $rows = $this->rows();
        $this->assertSame(-5, $rows['TT A']['PFT %']);
        $this->assertSame(35, $rows['TT B']['PFT %']);
        $this->assertSame(40, $rows['PARENT GROUP']['Ads%']);

        DB::table('tiktok_campaign_reports')->insert([
            ['campaign_name' => 'TT A', 'report_range' => 'L30', 'cost' => 5],
            ['campaign_name' => 'TT A', 'report_range' => 'L7', 'cost' => 3],
        ]);
        $this->assertSame(30, $this->rows()['TT A']['PFT %']);
    }
}
