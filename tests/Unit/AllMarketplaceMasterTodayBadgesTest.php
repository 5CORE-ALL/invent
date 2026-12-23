<?php

namespace Tests\Unit;

use App\Support\Badges\AllMarketplaceMasterBadgeAggregator;
use PHPUnit\Framework\TestCase;

class AllMarketplaceMasterTodayBadgesTest extends TestCase
{
    public function test_today_block_metrics_are_computed_for_history(): void
    {
        $rows = [
            [
                'Channel ' => 'Amazon',
                'Today Sales' => 1000,
                'L30 Sales' => 10000,
                'L30 Orders' => 100,
                'Total Views' => 5000,
                'cogs' => 4000,
                'Gprofit%' => '30%',
                'N PFT' => '20%',
                'Ads%' => '10%',
                // Measured from today's own orders: 25% gross profit, COGS 40% of sales.
                'T Profit Measured' => true,
                'T GP %' => 25.0,
                'T COGS %' => 40.0,
            ],
            [
                'Channel ' => 'Ebay',
                'Today Sales' => 0,
                'L30 Sales' => 5000,
                'L30 Orders' => 50,
                'Total Views' => 1000,
                'cogs' => 2000,
                'Gprofit%' => '40%',
                'N PFT' => '30%',
                'Ads%' => '5%',
            ],
        ];

        $out = AllMarketplaceMasterBadgeAggregator::todayMetrics($rows);

        $this->assertSame(1000.0, $out['today_sales']);
        $this->assertSame(10, $out['t_orders']);
        $this->assertSame(500, $out['t_views']);
        // gross 250, spend 100 (10% ads) -> net 150 on 1000 sales = 15% (not the L30 20%)
        $this->assertSame(15.0, $out['t_npft_pct']);
        $this->assertSame(10.0, $out['t_ads_pct']);
        $this->assertSame(100.0, $out['t_spend']);
        // today COGS = 1000 * 40% = 400 (measured, not L30 COGS pro-rated)
        $this->assertSame(62.5, $out['t_groi_pct']);
        $this->assertSame(37.5, $out['t_nroi_pct']);

        $agg = AllMarketplaceMasterBadgeAggregator::aggregate($rows);
        foreach (AllMarketplaceMasterBadgeAggregator::TODAY_BADGE_FIELDS as $field) {
            $this->assertSame($out[$field], $agg[$field]);
        }
    }

    public function test_projected_block_orders_ads_views_are_computed_for_history(): void
    {
        $rows = [
            [
                'Channel ' => 'Amazon',
                'L7 Sales' => 700,       // P-Sales = 700 / 7 * 30 = 3000
                'L30 Sales' => 2000,
                'L30 Orders' => 20,
                'Total Views' => 1000,
                'Total Ad Spend' => 300,
                'L7 Ad Spend' => 70,     // P spend = 70 / 7 * 30 = 300
            ],
            [
                'Channel ' => 'Doba',
                'L7 Sales' => 0,
                'L30 Sales' => 500,
                'L30 Orders' => 5,
                'Total Views' => 0,
                'Total Ad Spend' => 0,
            ],
        ];

        $out = AllMarketplaceMasterBadgeAggregator::projectedMetrics($rows);

        $this->assertSame(30, $out['p_orders']);     // 20 * 3000 / 2000
        $this->assertSame(1500, $out['p_views']);    // 1000 * 3000 / 2000
        $this->assertSame(10.0, $out['p_ads_pct']);  // 300 / 3000

        $agg = AllMarketplaceMasterBadgeAggregator::aggregate($rows);
        foreach (AllMarketplaceMasterBadgeAggregator::PROJECTED_BADGE_FIELDS as $field) {
            $this->assertSame($out[$field], $agg[$field]);
        }
    }

    public function test_today_profit_is_not_a_copy_of_l30_when_not_measured(): void
    {
        $out = AllMarketplaceMasterBadgeAggregator::todayMetrics([
            [
                'Channel ' => 'Shein',
                'Today Sales' => 500,
                'L30 Sales' => 5000,
                'cogs' => 2000,
                'Gprofit%' => '24%',
                'N PFT' => '24%',
            ],
        ]);

        $this->assertSame(500.0, $out['today_sales']);
        // Not measured is null (skipped by the history writer), never a 0.0 "margin".
        $this->assertNull($out['t_npft_pct']);
        $this->assertNull($out['t_groi_pct']);
        $this->assertNull($out['t_nroi_pct']);
    }

    public function test_today_block_metrics_are_null_without_sales(): void
    {
        $out = AllMarketplaceMasterBadgeAggregator::todayMetrics([
            ['Today Sales' => 0, 'L30 Sales' => 100, 'cogs' => 50],
        ]);

        $this->assertSame(0, $out['t_orders']);
        $this->assertNull($out['t_npft_pct']);
        $this->assertNull($out['t_groi_pct']);
    }

    public function test_a_measured_zero_margin_stays_zero(): void
    {
        $out = AllMarketplaceMasterBadgeAggregator::todayMetrics([
            [
                'Channel ' => 'Amazon',
                'Today Sales' => 1000,
                'L30 Sales' => 10000,
                'Ads%' => '0%',
                'T Profit Measured' => true,
                'T GP %' => 0.0,
                'T COGS %' => 40.0,
            ],
        ]);

        $this->assertSame(0.0, $out['t_npft_pct']);
        $this->assertSame(0.0, $out['t_groi_pct']);
        $this->assertSame(0.0, $out['t_nroi_pct']);
    }

    public function test_margin_borrowed_from_previous_day_is_not_treated_as_today(): void
    {
        $out = AllMarketplaceMasterBadgeAggregator::todayMetrics([
            [
                'Channel ' => 'Amazon',
                'Today Sales' => 1000,
                'L30 Sales' => 10000,
                'Ads%' => '10%',
                'T Profit Measured' => true,
                'T Profit Basis' => 'yesterday',
                'T GP %' => 25.0,
                'T COGS %' => 40.0,
            ],
        ]);

        $this->assertNull($out['t_npft_pct']);
        $this->assertNull($out['t_groi_pct']);
        $this->assertNull($out['t_nroi_pct']);
        // Sales and Ads% are still Today's own figures.
        $this->assertSame(1000.0, $out['today_sales']);
        $this->assertSame(10.0, $out['t_ads_pct']);
        $this->assertSame(100.0, $out['t_spend']);
    }
}
