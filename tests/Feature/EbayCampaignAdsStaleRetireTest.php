<?php

namespace Tests\Feature;

use App\Support\Marketplace\EbayCampaignAdsStaleRetire;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Ads that left eBay stop being rows with a campaign, and only when eBay's full answer was seen. In-memory SQLite.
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
            $t->string('campaign_name')->nullable();
            $t->string('funding_strategy')->nullable();
            $t->string('campaign_status')->nullable();
            $t->string('ad_id')->nullable();
            $t->string('sku')->nullable();
            $t->decimal('bid_percentage', 8, 2)->nullable();
            $t->decimal('suggested_bid', 8, 2)->nullable();
            $t->string('promote_with_ad')->nullable();
            $t->timestamps();
        });
    }

    private function ad(string $listing, ?string $campaign, ?string $status = 'RUNNING'): int
    {
        return DB::table(self::T)->insertGetId([
            'listing_id' => $listing, 'campaign_id' => $campaign, 'campaign_name' => $campaign ? 'Camp '.$campaign : null,
            'funding_strategy' => $campaign ? 'COST_PER_SALE' : null, 'campaign_status' => $campaign ? $status : null,
            'ad_id' => $campaign ? 'AD'.$listing : null, 'sku' => 'SKU-'.$listing, 'bid_percentage' => $campaign ? 8 : null,
            'suggested_bid' => 11, 'promote_with_ad' => $campaign ? 'AD_ALREADY_CREATED' : null,
            'created_at' => '2026-09-01 00:00:00', 'updated_at' => '2026-09-01 00:00:00',
        ]);
    }

    private function row(int $id): ?object
    {
        return DB::table(self::T)->where('id', $id)->first();
    }

    /** Healthy rows so the share guard stays below its limit. */
    private function padding(int $n = 6): array
    {
        $seen = [];
        for ($i = 1; $i <= $n; $i++) {
            $this->ad('P'.$i, 'CP');
            $seen['P'.$i] = true;
        }

        return $seen;
    }

    public function test_ghost_row_of_a_listing_with_a_live_ad_is_deleted(): void
    {
        $live = $this->ad('L1', 'C1');
        $ghost = $this->ad('L1', 'OLD');
        $pad = $this->padding();

        $n = EbayCampaignAdsStaleRetire::retire(self::T, ['C1' => ['L1' => true], 'OLD' => [], 'CP' => $pad], ['C1', 'OLD', 'CP'], true);

        $this->assertSame(1, $n);
        $this->assertNull($this->row($ghost));
        $this->assertSame('RUNNING', $this->row($live)->campaign_status);
    }

    public function test_only_row_becomes_a_no_campaign_row_so_it_shows_as_missing_ad(): void
    {
        $only = $this->ad('L2', 'C1');
        $pad = $this->padding();

        EbayCampaignAdsStaleRetire::retire(self::T, ['C1' => [], 'CP' => $pad], ['C1', 'CP'], true);

        $r = $this->row($only);
        $this->assertNotNull($r, 'the listing keeps its row');
        $this->assertNull($r->campaign_id);
        $this->assertNull($r->campaign_status);
        $this->assertNull($r->ad_id);
        $this->assertNull($r->bid_percentage);
        $this->assertSame('UNDETERMINED', $r->promote_with_ad);
        $this->assertSame('SKU-L2', $r->sku);
        $this->assertEquals(11, $r->suggested_bid);
    }

    public function test_campaign_eBay_no_longer_returns_is_retired_whole(): void
    {
        $a = $this->ad('L1', 'GONE');
        $b = $this->ad('L2', 'GONE');
        $pad = $this->padding();

        $n = EbayCampaignAdsStaleRetire::retire(self::T, ['CP' => $pad], ['CP'], true);

        $this->assertSame(2, $n);
        $this->assertNull($this->row($a)->campaign_id);
        $this->assertNull($this->row($b)->campaign_id);
    }

    public function test_campaign_not_fetched_completely_is_never_touched(): void
    {
        $unsure = $this->ad('L3', 'C2'); // C2 is live but its ads are not in $seen (fetch failed)
        $pad = $this->padding();

        $n = EbayCampaignAdsStaleRetire::retire(self::T, ['CP' => $pad], ['C2', 'CP'], true);

        $this->assertSame(0, $n);
        $this->assertSame('C2', $this->row($unsure)->campaign_id);
    }

    public function test_row_with_the_interim_status_is_retired_for_good(): void
    {
        $legacy = $this->ad('L4', 'C1', EbayCampaignAdsStaleRetire::STATUS);
        $pad = $this->padding();

        EbayCampaignAdsStaleRetire::retire(self::T, ['C1' => ['L4' => true], 'CP' => $pad], ['C1', 'CP'], true);

        $this->assertNull($this->row($legacy)->campaign_id);
    }

    public function test_existing_no_campaign_row_counts_as_the_listings_row(): void
    {
        $noCampaign = $this->ad('L5', null);
        $ghost = $this->ad('L5', 'OLD');
        $pad = $this->padding();

        EbayCampaignAdsStaleRetire::retire(self::T, ['OLD' => [], 'CP' => $pad], ['OLD', 'CP'], true);

        $this->assertNull($this->row($ghost));
        $this->assertNotNull($this->row($noCampaign));
        $this->assertSame(1, DB::table(self::T)->where('listing_id', 'L5')->count());
    }

    public function test_failed_campaign_list_or_empty_answer_retires_nothing(): void
    {
        $a = $this->ad('L1', 'C1');

        $this->assertSame(0, EbayCampaignAdsStaleRetire::retire(self::T, ['C1' => []], ['C1'], false));
        $this->assertSame(0, EbayCampaignAdsStaleRetire::retire(self::T, [], [], true));
        $this->assertSame('C1', $this->row($a)->campaign_id);
    }

    public function test_run_that_would_retire_most_rows_is_refused(): void
    {
        $ids = [$this->ad('L1', 'C1'), $this->ad('L2', 'C1'), $this->ad('L3', 'C1')];

        $n = EbayCampaignAdsStaleRetire::retire(self::T, ['C1' => []], ['C1'], true);

        $this->assertSame(0, $n);
        foreach ($ids as $id) {
            $this->assertSame('C1', $this->row($id)->campaign_id);
        }
    }

    public function test_second_run_finds_nothing_more(): void
    {
        $this->ad('L6', 'C1');
        $pad = $this->padding();
        $seen = ['C1' => [], 'CP' => $pad];

        $this->assertSame(1, EbayCampaignAdsStaleRetire::retire(self::T, $seen, ['C1', 'CP'], true));
        $this->assertSame(0, EbayCampaignAdsStaleRetire::retire(self::T, $seen, ['C1', 'CP'], true));
    }
}
