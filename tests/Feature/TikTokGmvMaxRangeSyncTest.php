<?php

namespace Tests\Feature;

use App\Http\Controllers\Channels\ChannelMasterController;
use App\Services\TikTokGmvMaxCampaignStore;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TikTokGmvMaxRangeSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        TikTokGmvMaxCampaignStore::ensureTable();
    }

    public function test_missing_l7_range_is_not_treated_as_zero_spend(): void
    {
        TikTokGmvMaxCampaignStore::replaceRange('L30', '2026-11-23', '2026-12-22', [
            ['campaign_id' => '1234567890', 'cost' => 2017.90, 'orders' => 10, 'gross_revenue' => 4000],
        ]);

        $this->assertTrue(TikTokGmvMaxCampaignStore::rangeWasSynced('L30'));
        $this->assertFalse(TikTokGmvMaxCampaignStore::rangeWasSynced('L7'));
        $this->assertNull($this->recentSpend('L7'));
        $this->assertSame(2017.90, TikTokGmvMaxCampaignStore::rangeCost('L30'));
    }

    public function test_empty_l7_range_is_unusable_like_amazon_missing_daily_ads(): void
    {
        TikTokGmvMaxCampaignStore::replaceRange('L30', '2026-11-23', '2026-12-22', [
            ['campaign_id' => '1234567890', 'cost' => 2017.90, 'orders' => 10, 'gross_revenue' => 4000],
        ]);
        TikTokGmvMaxCampaignStore::replaceRange('L7', '2026-12-16', '2026-12-22', []);

        $this->assertNull($this->recentSpend('L7'));
        $this->assertSame([], TikTokGmvMaxCampaignStore::rows('L7'));
    }

    public function test_l7_spend_stays_distinct_from_l30(): void
    {
        TikTokGmvMaxCampaignStore::replaceRange('L30', '2026-11-23', '2026-12-22', [
            ['campaign_id' => '1234567890', 'cost' => 2017.90, 'orders' => 10, 'gross_revenue' => 4000],
        ]);
        TikTokGmvMaxCampaignStore::replaceRange('L7', '2026-12-16', '2026-12-22', [
            ['campaign_id' => '1234567890', 'cost' => 533.71, 'orders' => 3, 'gross_revenue' => 900],
        ]);

        $l7 = $this->recentSpend('L7');
        $this->assertSame(533.71, $l7);
        $this->assertNotEquals(TikTokGmvMaxCampaignStore::rangeCost('L30'), $l7);
        $this->assertEqualsWithDelta(2287.33, ($l7 / 7) * 30, 0.02);
    }

    private function recentSpend(string $range): ?float
    {
        $controller = app(ChannelMasterController::class);
        $method = new \ReflectionMethod($controller, 'tiktokDashboardRecentSpend');
        $method->setAccessible(true);

        return $method->invoke($controller, $range);
    }
}
