<?php

namespace Tests\Feature;

use App\Support\Marketplace\EbayCampaignAdsStaleRetire;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Ads that left eBay must stop being RUNNING rows, and only when eBay's full answer was seen. In-memory SQLite.
 */
class EbayCampaignAdsStaleRetireTest extends TestCase
{
    private const T = 'ebay2_campaign_ads';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create(self::T, function ($t) {
            $t->id();
            $t->string('listing_id');
            $t->string('campaign_id')->nullable();
            $t->string('campaign_status')->nullable();
            $t->timestamps();
        });
    }

    private function ad(string $listing, ?string $campaign, string $status = 'RUNNING'): int
    {
        return DB::table(self::T)->insertGetId([
            'listing_id' => $listing, 'campaign_id' => $campaign, 'campaign_status' => $status,
            'created_at' => '2026-09-01 00:00:00', 'updated_at' => '2026-09-01 00:00:00',
        ]);
    }

    private function adStatus(int $id): string
    {
        return (string) DB::table(self::T)->where('id', $id)->value('campaign_status');
    }

    public function test_listing_that_left_a_fully_fetched_campaign_is_retired_and_others_stay(): void
    {
        $kept = $this->ad('L1', 'C1');
        $gone = $this->ad('L2', 'C1');
        $other = $this->ad('L3', 'C2');
        $this->ad('L4', 'C3'); // padding so the share guard stays below its limit
        $this->ad('L5', 'C3');
        $this->ad('L6', 'C3');

        $n = EbayCampaignAdsStaleRetire::retire(self::T, ['C1' => ['L1' => true], 'C3' => ['L4' => true, 'L5' => true, 'L6' => true]], ['C1', 'C2', 'C3'], true);

        $this->assertSame(1, $n);
        $this->assertSame('RUNNING', $this->adStatus($kept));
        $this->assertSame(EbayCampaignAdsStaleRetire::STATUS, $this->adStatus($gone));
        // C2's ads were not fetched completely (not in $seen): never touched.
        $this->assertSame('RUNNING', $this->adStatus($other));
    }

    public function test_campaign_eBay_no_longer_returns_is_retired_whole(): void
    {
        $a = $this->ad('L1', 'GONE');
        $b = $this->ad('L2', 'GONE');
        foreach (['L3', 'L4', 'L5', 'L6'] as $l) {
            $this->ad($l, 'C1');
        }

        $n = EbayCampaignAdsStaleRetire::retire(self::T, ['C1' => ['L3' => true, 'L4' => true, 'L5' => true, 'L6' => true]], ['C1'], true);

        $this->assertSame(2, $n);
        $this->assertSame(EbayCampaignAdsStaleRetire::STATUS, $this->adStatus($a));
        $this->assertSame(EbayCampaignAdsStaleRetire::STATUS, $this->adStatus($b));
    }

    public function test_empty_campaign_fetched_ok_retires_its_rows(): void
    {
        $a = $this->ad('L1', 'EMPTY');
        foreach (['L2', 'L3', 'L4'] as $l) {
            $this->ad($l, 'C1');
        }

        $n = EbayCampaignAdsStaleRetire::retire(self::T, ['EMPTY' => [], 'C1' => ['L2' => true, 'L3' => true, 'L4' => true]], ['EMPTY', 'C1'], true);

        $this->assertSame(1, $n);
        $this->assertSame(EbayCampaignAdsStaleRetire::STATUS, $this->adStatus($a));
    }

    public function test_failed_campaign_list_or_empty_answer_retires_nothing(): void
    {
        $a = $this->ad('L1', 'C1');

        $this->assertSame(0, EbayCampaignAdsStaleRetire::retire(self::T, ['C1' => []], ['C1'], false));
        $this->assertSame(0, EbayCampaignAdsStaleRetire::retire(self::T, [], [], true));
        $this->assertSame('RUNNING', $this->adStatus($a));
    }

    public function test_run_that_would_retire_most_rows_is_refused(): void
    {
        $ids = [$this->ad('L1', 'C1'), $this->ad('L2', 'C1'), $this->ad('L3', 'C1')];

        $n = EbayCampaignAdsStaleRetire::retire(self::T, ['C1' => []], ['C1'], true);

        $this->assertSame(0, $n);
        foreach ($ids as $id) {
            $this->assertSame('RUNNING', $this->adStatus($id));
        }
    }

    public function test_updated_at_is_kept_and_already_retired_rows_are_not_recounted(): void
    {
        $gone = $this->ad('L2', 'C1');
        foreach (['L1', 'L3', 'L4'] as $l) {
            $this->ad($l, 'C1');
        }
        $seen = ['C1' => ['L1' => true, 'L3' => true, 'L4' => true]];

        $this->assertSame(1, EbayCampaignAdsStaleRetire::retire(self::T, $seen, ['C1'], true));
        $this->assertSame('2026-09-01 00:00:00', (string) DB::table(self::T)->where('id', $gone)->value('updated_at'));
        $this->assertSame(0, EbayCampaignAdsStaleRetire::retire(self::T, $seen, ['C1'], true));
    }
}
