<?php

namespace Tests\Unit;

use App\Support\GoogleAdsSbgtBreakdown;
use App\Support\GoogleShoppingCampaignsRawRule;
use PHPUnit\Framework\TestCase;

class GoogleAdsSbgtBreakdownTest extends TestCase
{
    private function row(array $over = []): array
    {
        return array_merge([
            'campaign_name' => 'PARENT TEST',
            'campaign_status' => 'ENABLED',
            'sbgt' => 4,
            'bgt' => 3.0,
            'acos_l30' => 15.0,
            'price' => 56.99,
            'inventory' => 10,
            'dil' => 14.0,
            'bgt_views' => 0,
            'bgt_cvr' => 0,
            'bgt_acos' => 3,
            'bgt_prc' => 0,
            'bgt_dil' => 1,
            'bgt_dil_label' => 'Green',
            'bgt_acos_lt' => null,
            'sbgt_cap' => 5,
        ], $over);
    }

    public function test_shopping_lists_every_part_and_the_push(): void
    {
        $d = GoogleAdsSbgtBreakdown::build($this->row(), GoogleShoppingCampaignsRawRule::defaults(), 'shopping');

        $this->assertSame(
            ['Bgt Views', 'Bgt Cvr', 'BGT ACOS', 'BGT PRC', 'BGT DIL', 'BGT Vs LT ACOS'],
            array_column($d['parts'], 'name')
        );
        $this->assertSame(4, $d['sum']);
        $this->assertSame(4, $d['sbgt']);
        $this->assertSame('Green', $d['parts'][4]['band']);
        $this->assertSame('Good (10–20%)', $d['parts'][2]['band']);
        $this->assertSame([], $d['adjustments']);
        $this->assertSame('push', $d['banner']['type']);
    }

    public function test_cap_and_pause_rules_are_explained(): void
    {
        $d = GoogleAdsSbgtBreakdown::build(
            $this->row(['sbgt' => 0, 'bgt_acos' => 20, 'inventory' => 0, 'price' => 15.0, 'dil' => 80.0, 'sbgt_cap' => 1]),
            GoogleShoppingCampaignsRawRule::defaults(),
            'shopping'
        );

        $this->assertCount(4, $d['adjustments']);
        $this->assertSame('bad', $d['banner']['type']);
    }

    public function test_live_budget_wins_and_matching_budget_needs_no_push(): void
    {
        $d = GoogleAdsSbgtBreakdown::build($this->row(['lbgt' => 4.0]), GoogleShoppingCampaignsRawRule::defaults(), 'shopping');

        $this->assertSame(4.0, $d['current']);
        $this->assertSame('ok', $d['banner']['type']);
    }

    public function test_paused_campaign_is_not_pushed(): void
    {
        $d = GoogleAdsSbgtBreakdown::build($this->row(['campaign_status' => 'PAUSED']), GoogleShoppingCampaignsRawRule::defaults(), 'shopping');

        $this->assertStringContainsString('no budget is pushed', $d['banner']['message']);
    }

    public function test_serp_and_youtube_use_the_acos_band_only(): void
    {
        foreach (['serp', 'youtube'] as $channel) {
            $d = GoogleAdsSbgtBreakdown::build($this->row(['sbgt' => 20]), GoogleShoppingCampaignsRawRule::defaults(), $channel);

            $this->assertSame(['BGT ACOS'], array_column($d['parts'], 'name'));
            $this->assertSame(20, $d['sum']);
            $this->assertSame([], $d['adjustments']);
        }
    }
}
