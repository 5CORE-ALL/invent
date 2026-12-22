<?php

namespace Tests\Unit;

use App\Http\Controllers\AdvertisementMaster\AdvertisementMasterController;
use ReflectionMethod;
use Tests\TestCase;

class AdvertisementMasterPeriodMetricsTest extends TestCase
{
    public function test_parent_row_gets_projected_yesterday_and_today_metrics(): void
    {
        $controller = new AdvertisementMasterController;
        $rows = [[
            'channel' => 'Amazon Total',
            'channel_key' => 'Amazon',
            'channel_group' => 'Amazon',
            'marketplace' => 'amazon',
            'spend' => 3000,
            'clicks' => 300,
            'sold' => 30,
            'sales' => 6000,
            'active' => 12,
            'missing_ads' => 4,
            't_sales' => 9000,
            'has_t_sales' => true,
            'tcos' => 33.3,
            'has_tcos' => true,
        ]];
        $amm = [
            'amazon' => [
                'Channel ' => 'Amazon',
                'L30 Sales' => 9000,
                'Y Sales' => 300,
                'Today Sales' => 150,
                'L7 Sales' => 2100,
                'P-Sales' => 9000,
                'Total Ad Spend' => 3000,
                'L7 Ad Spend' => 630,
                'Ads%' => '10%',
                'Y Ads Measured' => true,
                'Y Ad Spend' => 40,
                'Y Day Sales' => 300,
                'T Ads Measured' => false,
            ],
        ];
        $prev = [
            'Amazon' => [
                'active' => 10,
                'missing_ads' => 6,
            ],
        ];

        $this->invokeWalk($controller, $rows, $prev, $amm);

        $row = $rows[0];
        // P Spend = (L7 Ad Spend ÷ 7) × 30, same as Active Channel P Ads $.
        $this->assertSame(2700.0, $row['p_spend']);
        $this->assertSame(40.0, $row['y_spend']);
        // T Spend uses measured Y Ads% (40 / 300) × Today Sales, same as All Marketplace Master.
        $this->assertSame(20.0, $row['t_spend']);
        $this->assertSame(300, $row['p_clicks']);
        $this->assertSame(10, $row['y_clicks']);
        $this->assertSame(5, $row['t_clicks']);
        $this->assertSame(30, $row['p_sold']);
        $this->assertSame(1, $row['y_sold']);
        $this->assertSame(9000.0, $row['p_store_sales']);
        $this->assertSame(300.0, $row['y_store_sales']);
        $this->assertSame(150.0, $row['t_store_sales']);
        $this->assertSame(12, $row['p_active']);
        $this->assertSame(10, $row['y_active']);
        $this->assertSame(12, $row['t_active']);
        $this->assertSame(4, $row['p_missing_ads']);
        $this->assertSame(6, $row['y_missing_ads']);
        $this->assertTrue($row['has_period_store_sales']);
    }

    public function test_type_row_scales_parent_period_spend_and_hides_store_sales(): void
    {
        $controller = new AdvertisementMasterController;
        $rows = [[
            'channel' => 'Amazon · KW',
            'channel_key' => 'Amazon · KW',
            'channel_group' => 'Amazon',
            'marketplace' => 'amazon',
            'is_sub_row' => true,
            'spend' => 900,
            'clicks' => 90,
            'sold' => 9,
            'sales' => 1800,
            'active' => 3,
            'missing_ads' => 1,
            't_sales' => 0,
            'has_t_sales' => false,
        ]];
        $amm = [
            'amazon' => [
                'Channel ' => 'Amazon',
                'L30 Sales' => 9000,
                'Y Sales' => 300,
                'Today Sales' => 150,
                'L7 Sales' => 2100,
                'P-Sales' => 9000,
                'Total Ad Spend' => 3000,
                'L7 Ad Spend' => 630,
                'Ads%' => 10,
                'Y Ads Measured' => true,
                'Y Ad Spend' => 40,
                'Y Day Sales' => 300,
            ],
        ];

        $this->invokeWalk($controller, $rows, [], $amm);

        $row = $rows[0];
        $this->assertSame(810.0, $row['p_spend']);
        $this->assertSame(12.0, $row['y_spend']);
        $this->assertSame(6.0, $row['t_spend']);
        $this->assertFalse($row['has_period_store_sales']);
        $this->assertSame(0.0, $row['y_store_sales']);
    }

    public function test_group_total_sums_child_period_metrics(): void
    {
        $controller = new AdvertisementMasterController;
        $rows = [[
            'channel' => 'eBay Total',
            'channel_key' => 'eBay Total',
            'is_group_total' => true,
            'spend' => 30,
            '_children' => [
                [
                    'channel' => 'eBay 1',
                    'channel_key' => 'eBay',
                    'is_sub_row' => true,
                    'spend' => 20,
                    'clicks' => 20,
                    'sold' => 2,
                    'sales' => 40,
                    'active' => 2,
                    'missing_ads' => 1,
                    't_sales' => 200,
                    'has_t_sales' => true,
                ],
                [
                    'channel' => 'eBay 2',
                    'channel_key' => 'eBay 2',
                    'is_sub_row' => true,
                    'spend' => 10,
                    'clicks' => 10,
                    'sold' => 1,
                    'sales' => 20,
                    'active' => 1,
                    'missing_ads' => 2,
                    't_sales' => 100,
                    'has_t_sales' => true,
                ],
            ],
        ]];
        $amm = [
            'ebay' => [
                'L30 Sales' => 200,
                'Y Sales' => 20,
                'Today Sales' => 10,
                'P-Sales' => 200,
                'Total Ad Spend' => 20,
                'Ads%' => 10,
                'Y Ads Measured' => true,
                'Y Ad Spend' => 2,
                'Y Day Sales' => 20,
            ],
            'ebay2' => [
                'L30 Sales' => 100,
                'Y Sales' => 10,
                'Today Sales' => 5,
                'P-Sales' => 100,
                'Total Ad Spend' => 10,
                'Ads%' => 10,
                'Y Ads Measured' => true,
                'Y Ad Spend' => 1,
                'Y Day Sales' => 10,
            ],
        ];

        $this->invokeWalk($controller, $rows, [], $amm);

        $row = $rows[0];
        $this->assertSame(30.0, $row['p_spend']);
        $this->assertSame(3.0, $row['y_spend']);
        $this->assertSame(30, $row['p_clicks']);
        $this->assertSame(3, $row['y_clicks']);
        $this->assertSame(300.0, $row['p_store_sales']);
        $this->assertSame(30.0, $row['y_store_sales']);
        $this->assertSame(3, $row['p_active']);
        $this->assertSame(3, $row['p_missing_ads']);
        $this->assertTrue($row['has_period_store_sales']);
    }

    public function test_wrapped_total_keeps_parent_period_store_sales(): void
    {
        $controller = new AdvertisementMasterController;
        $rows = [[
            'channel' => 'Reverb Total',
            'channel_key' => 'Reverb Total',
            'channel_group' => 'Reverb',
            'marketplace' => 'reverb',
            'is_group_total' => true,
            'spend' => 653,
            't_sales' => 6828,
            'has_t_sales' => true,
            '_children' => [[
                'channel' => 'Reverb',
                'channel_key' => 'Reverb',
                'channel_group' => 'Reverb',
                'marketplace' => 'reverb',
                'is_sub_row' => true,
                'is_default_type' => true,
                'spend' => 653,
                'clicks' => 100,
                'sold' => 10,
                'sales' => 800,
                'active' => 4,
                'missing_ads' => 1,
                't_sales' => 6828,
                'has_t_sales' => true,
            ]],
        ]];
        $amm = [
            'reverb' => [
                'Channel ' => 'Reverb',
                'L30 Sales' => 6828,
                'Y Sales' => 200,
                'Today Sales' => 80,
                'P-Sales' => 7000,
                'Total Ad Spend' => 653,
                'Ads%' => 10,
                'Y Ads Measured' => true,
                'Y Ad Spend' => 10.6,
                'Y Day Sales' => 200,
            ],
        ];

        $this->invokeWalk($controller, $rows, [], $amm);

        $row = $rows[0];
        $this->assertTrue($row['has_period_store_sales']);
        $this->assertSame(7000.0, $row['p_store_sales']);
        $this->assertSame(200.0, $row['y_store_sales']);
        $this->assertSame(80.0, $row['t_store_sales']);
        $this->assertSame(10.6, $row['y_spend']);
        $this->assertFalse($row['_children'][0]['has_period_store_sales']);
    }

    public function test_projected_metrics_hold_at_l30_when_active_channel_is_missing(): void
    {
        $controller = new AdvertisementMasterController;
        $rows = [[
            'channel' => 'BestBuy USA Total',
            'channel_key' => 'BestBuy USA',
            'channel_group' => 'BestBuy USA',
            'spend' => 0,
            'clicks' => 12,
            'sold' => 3,
            'sales' => 90,
            't_sales' => 21580,
            'has_t_sales' => true,
        ]];

        $this->invokeWalk($controller, $rows, [], []);

        $row = $rows[0];
        $this->assertSame(12, $row['p_clicks']);
        $this->assertSame(0, $row['y_clicks']);
        $this->assertSame(21580.0, $row['p_store_sales']);
        $this->assertSame(0.0, $row['y_store_sales']);
        $this->assertTrue($row['has_period_store_sales']);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, array<string, float>>  $prev
     * @param  array<string, array<string, mixed>>  $amm
     */
    private function invokeWalk(AdvertisementMasterController $controller, array &$rows, array $prev, array $amm): void
    {
        $ref = new ReflectionMethod($controller, 'attachPeriodMetricsWalk');
        $ref->setAccessible(true);
        $ref->invokeArgs($controller, [&$rows, $prev, $amm]);
    }
}
