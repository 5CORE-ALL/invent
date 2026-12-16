<?php

namespace Tests\Feature;

use App\Services\EbayAds\EbayAdMembershipVerifier;
use App\Services\EbayAds\EbayAdsAccount;
use App\Services\EbayAds\EbayAdsReconcileDashboard;
use App\Services\EbayAds\EbayAdsReconcileExecutor;
use App\Services\EbayAds\EbayAdsReconcilePlanner;
use App\Services\EbayAds\EbayRelistReconciler;
use App\Services\EbayAds\NullAdMembershipVerifier;
use App\Services\EbayAds\ReconcilePlan;
use App\Support\Marketplace\EbayCampaignEndedListingRemap;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Relist reconciliation: every scenario runs on an in-memory SQLite database, never on a real one, and never calls eBay
 * (the membership check is a fake that records what it was asked).
 */
class EbayRelistReconcilerTest extends TestCase
{
    private const ADS = 'ebay_campaign_ads';

    private FakeMembership $ebay;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Cache::flush();

        Schema::create(self::ADS, function ($t) {
            $t->id();
            $t->string('campaign_id')->nullable();
            $t->string('campaign_name')->nullable();
            $t->string('funding_strategy')->nullable();
            $t->string('campaign_status')->nullable();
            $t->string('ad_id')->nullable();
            $t->string('listing_id');
            $t->string('sku')->nullable();
            $t->decimal('bid_percentage', 8, 2)->nullable();
            $t->double('suggested_bid')->nullable();
            $t->decimal('price', 15, 4)->nullable();
            $t->string('promote_with_ad')->nullable();
            $t->timestamps();
        });
        Schema::create('ebay_metrics', function ($t) {
            $t->id();
            $t->string('item_id')->nullable();
            $t->string('sku')->nullable();
            $t->string('listing_status')->nullable();
            $t->decimal('ebay_price', 10, 2)->nullable();
            $t->timestamps();
        });
        Schema::create('ebay_order_items', function ($t) {
            $t->id();
            $t->string('item_id');
            $t->string('sku')->nullable();
        });
        (require base_path('database/migrations/2026_12_17_000001_create_ebay_ad_reconcile_tables.php'))->up();

        $this->ebay = new FakeMembership();
    }

    // ───────────── helpers ─────────────

    private function ad(string $listing, ?string $sku, ?string $campaign = null, ?string $status = null, array $extra = []): int
    {
        return DB::table(self::ADS)->insertGetId($extra + [
            'listing_id' => $listing, 'sku' => $sku, 'campaign_id' => $campaign,
            'campaign_name' => $campaign ? 'Camp '.$campaign : null,
            'funding_strategy' => $campaign ? 'COST_PER_SALE' : null,
            'campaign_status' => $campaign ? ($status ?? 'RUNNING') : null,
            'ad_id' => $campaign ? 'AD'.$listing : null, 'bid_percentage' => $campaign ? 8 : null,
            'promote_with_ad' => $campaign ? 'AD_ALREADY_CREATED' : 'UNDETERMINED',
            'created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-01 00:00:00',
        ]);
    }

    private function metric(string $item, ?string $sku, string $status = 'ACTIVE'): void
    {
        DB::table('ebay_metrics')->insert(['item_id' => $item, 'sku' => $sku, 'listing_status' => $status, 'created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-01 00:00:00']);
    }

    private function reconciler(?EbayAdMembershipVerifier $v = null): EbayRelistReconciler
    {
        return new EbayRelistReconciler(EbayAdsAccount::make('ebay1'), $v ?? $this->ebay);
    }

    private function full(?EbayAdMembershipVerifier $v = null): array
    {
        return $this->reconciler($v)->run('full');
    }

    private function row(int $id): ?object
    {
        return DB::table(self::ADS)->where('id', $id)->first();
    }

    private function flags(string $type, string $status = 'OPEN'): array
    {
        return DB::table('ebay_ad_reconcile_items')->where('type', $type)->where('status', $status)->get()->all();
    }

    private function audit(string $action): array
    {
        return DB::table('ebay_ad_reconcile_audit')->where('action', $action)->get()->all();
    }

    // ───────────── 1. relist detection + placeholders ─────────────

    public function test_old_placeholder_is_archived_with_its_full_row_when_the_relisted_listing_has_its_own_row(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $old = $this->ad('OLD1', 'SKU-A', null, null, ['suggested_bid' => 9.5]);
        $new = $this->ad('NEW1', 'SKU-A');

        $this->full();

        $this->assertNull($this->row($old), 'ghost placeholder removed from the live table');
        $this->assertNotNull($this->row($new), 'the valid row stays');
        $audit = $this->audit('archive_row');
        $this->assertCount(1, $audit);
        $before = json_decode($audit[0]->before_row, true);
        $this->assertSame('OLD1', $before['listing_id']);
        $this->assertEquals(9.5, $before['suggested_bid'], 'history keeps the whole row');
        $this->assertSame('NEW1', $audit[0]->new_listing_id);
    }

    public function test_old_placeholder_is_remapped_when_the_new_listing_has_no_row_yet(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $old = $this->ad('OLD1', 'SKU-A');

        $this->full();

        $this->assertSame('NEW1', $this->row($old)->listing_id);
        $this->assertSame('UNDETERMINED', $this->row($old)->promote_with_ad);
        $this->assertCount(1, $this->audit('remap_row'));
    }

    public function test_remap_ignores_the_old_status_blank_ended_or_paused(): void
    {
        $this->metric('NEW1', 'S1');
        $this->metric('NEW2', 'S2');
        $this->metric('NEW3', 'S3');
        $blank = $this->ad('O1', 'S1');
        $ended = $this->ad('O2', 'S2', 'C2', 'ENDED');
        $paused = $this->ad('O3', 'S3', 'C3', 'PAUSED');
        $this->ebay->set('C3', 'O3', false)->set('C3', 'NEW3', true);

        $this->full();

        $this->assertSame('NEW1', $this->row($blank)->listing_id);
        $this->assertSame('NEW2', $this->row($ended)->listing_id);
        $this->assertNull($this->row($ended)->campaign_id, 'an ended campaign is never claimed for the new listing');
        $this->assertSame('NEW3', $this->row($paused)->listing_id);
        $this->assertSame('C3', $this->row($paused)->campaign_id, 'eBay confirmed this campaign holds the new ad');
    }

    public function test_duplicate_no_campaign_rows_collapse_to_the_best_one(): void
    {
        $this->metric('L1', 'SKU-A');
        $weak = $this->ad('L1', 'SKU-A');
        $best = $this->ad('L1', 'SKU-A', null, null, ['promote_with_ad' => 'RECOMMENDED', 'suggested_bid' => 7]);
        $weak2 = $this->ad('L1', 'SKU-A');

        $this->full();

        $this->assertNotNull($this->row($best));
        $this->assertNull($this->row($weak));
        $this->assertNull($this->row($weak2));
        $this->assertCount(2, $this->audit('archive_row'));
    }

    public function test_placeholder_beside_a_real_campaign_row_is_archived(): void
    {
        $this->metric('L1', 'SKU-A');
        $real = $this->ad('L1', 'SKU-A', 'C1', 'RUNNING');
        $placeholder = $this->ad('L1', 'SKU-A');

        $this->full();

        $this->assertNotNull($this->row($real));
        $this->assertNull($this->row($placeholder));
    }

    // ───────────── 2. campaign safety ─────────────

    public function test_a_running_campaign_row_is_never_touched_only_flagged(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $running = $this->ad('OLD1', 'SKU-A', 'C1', 'RUNNING');
        $this->ad('NEW1', 'SKU-A'); // placeholder of the new listing
        $this->ebay->setState('C1', 'OLD1', 'archived'); // eBay says the old ad is archived: still only flagged

        $this->full();

        $row = $this->row($running);
        $this->assertSame('OLD1', $row->listing_id);
        $this->assertSame('RUNNING', $row->campaign_status);
        $this->assertSame('C1', $row->campaign_id);
        $old = $this->flags(ReconcilePlan::FLAG_OLD_RUNNING);
        $this->assertCount(1, $old);
        $this->assertSame('running_campaign_ad_gone_on_ebay', $old[0]->reason);
        $this->assertSame('NEW1', $old[0]->new_listing_id);
        $this->assertSame('archived', json_decode($old[0]->details, true)['ebay_ad_state']);
        $this->assertCount(1, $this->flags(ReconcilePlan::FLAG_NEW_NO_CAMPAIGN), 'the relisted listing needs enrollment');
        $this->assertSame([], $this->audit('archive_row') + $this->audit('remap_row'));
        $this->assertSame([], array_filter($this->ebay->calls, fn ($c) => ! str_starts_with($c, 'C1|')), 'eBay is only asked about this ad');
    }

    public function test_a_running_row_whose_ad_is_still_live_on_ebay_is_never_touched(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $running = $this->ad('OLD1', 'SKU-A', 'C1', 'RUNNING');
        $this->ebay->setState('C1', 'OLD1', 'live');

        config(['ebay_reconcile.retire_dead_ads_of_running_campaigns' => true]); // even with the retire rule on
        $this->full();

        $this->assertNotNull($this->row($running));
        $this->assertSame('old_ad_still_live_on_ebay', $this->flags(ReconcilePlan::FLAG_OLD_RUNNING)[0]->reason);
        $this->assertSame([], $this->audit('archive_row'));
    }

    public function test_a_running_row_is_only_retired_after_the_operator_enabled_the_rule_and_ebay_confirmed_the_ad_is_gone(): void
    {
        $this->metric('LIVE-OTHER', 'OTHER');
        $running = $this->ad('OLD1', 'SKU-A', 'C1', 'RUNNING'); // SKU-A has no live listing any more
        $unverified = $this->ad('OLD2', 'SKU-B', 'C2', 'RUNNING'); // eBay cannot be asked -> must stay
        $this->ebay->setState('C1', 'OLD1', 'archived');

        $recon = new EbayRelistReconciler(EbayAdsAccount::make('ebay1'), $this->ebay, ['retire_dead_running' => true, 'grace_days' => 3]);
        $recon->run('full');

        $this->assertNull($this->row($running), 'eBay-confirmed dead mirror of an archived ad is retired');
        $this->assertNotNull($this->row($unverified), 'no eBay answer, no change');
        $audit = $this->audit('archive_row');
        $this->assertCount(1, $audit);
        $this->assertSame('C1', json_decode($audit[0]->before_row, true)['campaign_id'], 'the whole row stays in the audit trail');
    }

    public function test_running_campaign_on_a_listing_with_no_live_relist_is_flagged(): void
    {
        $this->metric('OLD1', 'SKU-A', 'ENDED');
        $running = $this->ad('OLD1', 'SKU-A', 'C1', 'RUNNING');
        $this->metric('OTHER', 'SKU-B');

        $this->full();

        $this->assertNotNull($this->row($running));
        $this->assertSame('unverified', $this->flags(ReconcilePlan::FLAG_OLD_RUNNING)[0]->reason, 'eBay was not asked / could not answer: nothing is assumed');
    }

    public function test_paused_row_stays_when_ebay_still_has_the_ad_on_the_old_listing(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $paused = $this->ad('OLD1', 'SKU-A', 'C1', 'PAUSED');
        $this->ebay->set('C1', 'OLD1', true);

        $this->full();

        $this->assertSame('OLD1', $this->row($paused)->listing_id);
        $this->assertSame('old_ad_still_live_on_ebay', $this->flags(ReconcilePlan::FLAG_GHOST_ROW)[0]->reason);
    }

    public function test_paused_row_is_untouched_when_ebay_cannot_be_asked(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $paused = $this->ad('OLD1', 'SKU-A', 'C1', 'PAUSED');

        $this->full(new NullAdMembershipVerifier());

        $this->assertSame('OLD1', $this->row($paused)->listing_id);
        $this->assertSame('unverified', $this->flags(ReconcilePlan::FLAG_GHOST_ROW)[0]->reason);
    }

    public function test_paused_row_is_untouched_when_the_new_listing_answer_is_unknown(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $paused = $this->ad('OLD1', 'SKU-A', 'C1', 'PAUSED');
        $this->ebay->set('C1', 'OLD1', false)->set('C1', 'NEW1', null);

        $this->full();

        $this->assertSame('OLD1', $this->row($paused)->listing_id);
        $this->assertSame('C1', $this->row($paused)->campaign_id);
    }

    public function test_paused_row_absent_everywhere_becomes_a_no_campaign_row_and_the_new_listing_is_flagged(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $paused = $this->ad('OLD1', 'SKU-A', 'C1', 'PAUSED');
        $this->ebay->set('C1', 'OLD1', false)->set('C1', 'NEW1', false);

        $this->full();

        $row = $this->row($paused);
        $this->assertSame('NEW1', $row->listing_id);
        $this->assertNull($row->campaign_id, 'no campaign membership is invented for the new listing');
        $flag = $this->flags(ReconcilePlan::FLAG_NEW_NO_CAMPAIGN);
        $this->assertCount(1, $flag);
        $this->assertSame('NEW1', $flag[0]->listing_id);
    }

    public function test_verified_move_does_not_duplicate_when_the_new_listing_already_has_that_campaign_row(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $old = $this->ad('OLD1', 'SKU-A', 'C1', 'PAUSED');
        $twin = $this->ad('NEW1', 'SKU-A', 'C1', 'RUNNING');
        $this->ebay->set('C1', 'OLD1', false)->set('C1', 'NEW1', true);

        $this->full();

        $this->assertNull($this->row($old));
        $this->assertNotNull($this->row($twin));
        $this->assertCount(1, DB::table(self::ADS)->where('listing_id', 'NEW1')->where('campaign_id', 'C1')->get());
    }

    public function test_ebay_checks_are_capped_per_run(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->metric("N$i", "S$i");
            $this->ad("O$i", "S$i", "C$i", 'PAUSED');
            $this->ebay->set("C$i", "O$i", true);
        }
        $plan = (new EbayAdsReconcilePlanner($this->ebay, 3))->plan(
            DB::table(self::ADS)->get(), DB::table('ebay_metrics')->get(), [], fn () => []
        );

        $this->assertSame(3, $plan->stats['verifications']);
        $this->assertCount(3, $this->ebay->calls);
    }

    // ───────────── 3. identity safety ─────────────

    public function test_only_the_exact_sku_matches_open_box_and_pack_variants_are_other_products(): void
    {
        $this->metric('NEW1', 'KBB BLK HD');
        $old = $this->ad('OLD1', 'KBB BLK HD OPEN BOX', null, null, ['updated_at' => now(), 'created_at' => now()]);
        $campaignRow = $this->ad('OLD2', 'KBB BLK HD OPEN BOX', 'C1', 'PAUSED');
        $this->ebay->setState('C1', 'OLD2', 'archived');

        $this->full();

        $this->assertSame('OLD1', $this->row($old)->listing_id, 'never remapped onto the base SKU listing');
        $this->assertNull($this->row($campaignRow), 'a verified dead ad row is retired, NOT moved to the other product');
        $this->assertSame([], $this->audit('remap_row'));
        $this->assertNotContains('C1|NEW1', $this->ebay->calls);
    }

    public function test_sku_match_ignores_case_and_spacing_only(): void
    {
        $this->metric('NEW1', 'Sku  a');
        $old = $this->ad('OLD1', ' SKU A ');

        $this->full();

        $this->assertSame('NEW1', $this->row($old)->listing_id);
    }

    public function test_two_live_listings_for_one_sku_are_never_guessed_between(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $this->metric('NEW2', 'SKU-A');
        $old = $this->ad('OLD1', 'SKU-A', null, null, ['updated_at' => now(), 'created_at' => now()]);

        $this->full();

        $this->assertSame('OLD1', $this->row($old)->listing_id, 'never guessed between the two listings');
        $this->assertSame([], $this->audit('remap_row'));
    }

    public function test_a_stale_listing_id_that_metrics_knows_under_another_sku_is_a_conflict(): void
    {
        $this->metric('OLD1', 'SKU-B', 'ENDED');
        $this->metric('NEW1', 'SKU-A');
        $old = $this->ad('OLD1', 'SKU-A');

        $this->full();

        $this->assertSame('OLD1', $this->row($old)->listing_id);
        $this->assertSame('sku_conflict', $this->flags(ReconcilePlan::FLAG_GHOST_ROW)[0]->reason);
    }

    public function test_ended_inactive_and_missing_listings_are_not_live_targets(): void
    {
        foreach (['ENDED', 'INACTIVE', 'UNSOLD', 'MISSING', 'NOT_LISTED'] as $i => $status) {
            $this->metric("D$i", "S$i", $status);
            $this->ad("O$i", "S$i", null, null, ['updated_at' => now(), 'created_at' => now()]);
        }
        $this->metric('OTHER', 'OTHER-SKU');

        $this->full();

        $this->assertSame(5, DB::table(self::ADS)->where('listing_id', 'like', 'O%')->count());
    }

    // ───────────── 4. missing SKU handling ─────────────

    public function test_blank_sku_is_filled_from_metrics_history_orders_sibling_and_parent_campaign_name(): void
    {
        $this->metric('M1', 'FROM-METRICS', 'ENDED');
        $this->metric('LIVE', 'PARENT KNOWN');
        DB::table('ebay_listing_id_history')->insert(['account' => 'ebay1', 'item_id' => 'H1', 'sku' => 'FROM-HISTORY', 'sku_norm' => 'FROM-HISTORY', 'source' => 'ads', 'is_live' => 0]);
        DB::table('ebay_order_items')->insert(['item_id' => 'O1', 'sku' => 'FROM-ORDERS']);
        $m = $this->ad('M1', null, 'C1', 'PAUSED');
        $h = $this->ad('H1', null, 'C2', 'PAUSED');
        $o = $this->ad('O1', null, 'C3', 'PAUSED');
        $sibA = $this->ad('SIB', 'FROM-SIBLING', 'C4', 'PAUSED');
        $sibB = $this->ad('SIB', null, 'C5', 'PAUSED');
        $p = $this->ad('P1', null, 'C6', 'PAUSED', ['campaign_name' => 'PARENT KNOWN KW']);
        $unknownParent = $this->ad('P2', null, 'C7', 'PAUSED', ['campaign_name' => 'PARENT MADE UP']);

        $result = $this->full();

        $this->assertSame('FROM-METRICS', $this->row($m)->sku);
        $this->assertSame('FROM-HISTORY', $this->row($h)->sku);
        $this->assertSame('FROM-ORDERS', $this->row($o)->sku);
        $this->assertSame('FROM-SIBLING', $this->row($sibB)->sku);
        $this->assertSame('PARENT KNOWN', $this->row($p)->sku);
        $this->assertSame('', trim((string) $this->row($unknownParent)->sku), 'a free-text campaign name that is not a known SKU is not trusted');
        $this->assertSame('MISSING_SKU', $this->flags('MISSING_SKU')[0]->type);
        $this->assertSame(5, $result['stats']['sku_filled']);
        $this->assertCount(5, $this->audit('sku_fill'));
    }

    public function test_an_item_id_with_several_skus_in_order_history_goes_to_the_review_queue(): void
    {
        DB::table('ebay_order_items')->insert([['item_id' => 'V1', 'sku' => 'VAR-RED'], ['item_id' => 'V1', 'sku' => 'VAR-BLUE']]);
        $row = $this->ad('V1', null, 'C1', 'PAUSED');
        $this->metric('LIVE', 'OTHER');

        $this->full();

        $this->assertSame('', trim((string) $this->row($row)->sku));
        $this->assertSame('ambiguous_sku', $this->flags('MISSING_SKU')[0]->reason);
    }

    public function test_a_filled_sku_leads_straight_to_the_relist_remap_in_the_same_run(): void
    {
        $this->metric('NEW1', 'SKU-A');
        DB::table('ebay_order_items')->insert(['item_id' => 'OLD1', 'sku' => 'SKU-A']);
        $old = $this->ad('OLD1', null);

        $this->full();

        $this->assertSame('NEW1', $this->row($old)->listing_id);
        $this->assertSame('SKU-A', $this->row($old)->sku);
    }

    public function test_missing_sku_item_resolves_once_the_sku_is_found(): void
    {
        $row = $this->ad('X1', null, 'C1', 'PAUSED');
        $this->metric('LIVE', 'OTHER');
        $this->full();
        $this->assertCount(1, $this->flags('MISSING_SKU'));

        DB::table('ebay_order_items')->insert(['item_id' => 'X1', 'sku' => 'FOUND']);
        $this->full();

        $this->assertSame('FOUND', $this->row($row)->sku);
        $this->assertCount(0, $this->flags('MISSING_SKU'));
        $this->assertCount(1, $this->flags('MISSING_SKU', 'RESOLVED'));
    }

    public function test_item_id_history_keeps_the_old_id_tied_to_its_sku_after_metrics_moves_on(): void
    {
        $this->metric('OLD1', 'SKU-A');
        $this->full(); // OLD1 is live now: its id/SKU pair is remembered

        DB::table('ebay_metrics')->where('item_id', 'OLD1')->update(['item_id' => 'NEW1']); // relist: metrics overwrites the id
        $row = $this->ad('OLD1', null);
        DB::table('ebay_metrics')->insert(['item_id' => 'OTHER', 'sku' => 'X', 'listing_status' => 'ACTIVE']);

        $this->full();

        $this->assertSame('NEW1', $this->row($row)->listing_id, 'blank-SKU row of the old id is healed through the stored history');
    }

    // ───────────── 5. new listing needs enrollment ─────────────

    public function test_relisted_listing_without_a_campaign_is_flagged_and_resolves_when_enrolled(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $this->ad('OLD1', 'SKU-A', 'C1', 'ENDED');
        $this->ad('NEW1', 'SKU-A');

        $this->full();
        $flag = $this->flags(ReconcilePlan::FLAG_NEW_NO_CAMPAIGN);
        $this->assertCount(1, $flag);
        $this->assertSame('NEW1', $flag[0]->listing_id);

        DB::table(self::ADS)->where('listing_id', 'NEW1')->update(['campaign_id' => 'C9', 'campaign_status' => 'RUNNING', 'updated_at' => now()]);
        $this->full();

        $this->assertCount(0, $this->flags(ReconcilePlan::FLAG_NEW_NO_CAMPAIGN));
        $this->assertCount(1, $this->flags(ReconcilePlan::FLAG_NEW_NO_CAMPAIGN, 'RESOLVED'));
    }

    public function test_a_brand_new_listing_that_was_never_relisted_is_not_flagged(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $this->ad('NEW1', 'SKU-A');

        $this->full();

        $this->assertCount(0, $this->flags(ReconcilePlan::FLAG_NEW_NO_CAMPAIGN));
    }

    // ───────────── 6. idempotency, dry run, scope ─────────────

    private function messyData(): void
    {
        $this->metric('NEW1', 'S1');
        $this->metric('NEW2', 'S2');
        $this->metric('NEW3', 'S3');
        $this->metric('LIVE', 'S9');
        $this->ad('NEW1', 'S1');
        $this->ad('OLD1', 'S1');
        $this->ad('OLD2', 'S2');
        $this->ad('OLD2B', 'S2');
        $this->ad('OLD3', 'S3', 'C3', 'RUNNING');
        $this->ad('NOSKU', null, 'C4', 'PAUSED');
        $this->ad('LIVE', 'S9', 'C5', 'RUNNING');
    }

    public function test_a_second_run_changes_nothing_and_adds_no_records(): void
    {
        $this->messyData();

        $this->full();
        $snapshot = [
            DB::table(self::ADS)->orderBy('id')->get()->toJson(),
            DB::table('ebay_ad_reconcile_audit')->count(),
            DB::table('ebay_ad_reconcile_items')->count(),
            DB::table('ebay_listing_id_history')->count(),
        ];
        $second = $this->full();

        $this->assertSame($snapshot, [
            DB::table(self::ADS)->orderBy('id')->get()->toJson(),
            DB::table('ebay_ad_reconcile_audit')->count(),
            DB::table('ebay_ad_reconcile_items')->count(),
            DB::table('ebay_listing_id_history')->count(),
        ]);
        $this->assertSame([], $second['stats']['planned_actions']);
        $this->assertSame(0, DB::table('ebay_ad_reconcile_items')->groupBy('account', 'fingerprint')->havingRaw('COUNT(*) > 1')->count());
    }

    public function test_dry_run_writes_nothing_at_all_but_reports_the_plan(): void
    {
        $this->messyData();
        $before = DB::table(self::ADS)->orderBy('id')->get()->toJson();

        $result = $this->reconciler()->run('full', true);

        $this->assertSame($before, DB::table(self::ADS)->orderBy('id')->get()->toJson());
        foreach (['ebay_ad_reconcile_audit', 'ebay_ad_reconcile_items', 'ebay_ad_reconcile_runs', 'ebay_listing_id_history'] as $t) {
            $this->assertSame(0, DB::table($t)->count(), "$t must stay empty on a dry run");
        }
        $this->assertInstanceOf(ReconcilePlan::class, $result['plan']);
        $this->assertNotEmpty($result['plan']->actions);
        $this->assertTrue($result['dry_run']);
    }

    public function test_incremental_run_without_a_previous_success_looks_at_everything(): void
    {
        $this->messyData();

        $result = $this->reconciler()->run('incremental');

        $this->assertSame('full', $result['mode']);
    }

    public function test_incremental_run_only_touches_rows_changed_since_the_last_good_run(): void
    {
        $this->metric('NEW1', 'S1');
        $this->metric('NEW2', 'S2');
        $this->full(); // establishes the watermark

        $untouched = $this->ad('OLD1', 'S1', null, null, ['created_at' => '2000-01-01 00:00:00', 'updated_at' => '2000-01-01 00:00:00']);
        $fresh = $this->ad('OLD2', 'S2', null, null, ['created_at' => now(), 'updated_at' => now()]);
        $result = $this->reconciler()->run('incremental');

        $this->assertSame('incremental', $result['mode']);
        $this->assertSame('OLD1', $this->row($untouched)->listing_id, 'old row outside the window is left for the daily full run');
        $this->assertSame('NEW2', $this->row($fresh)->listing_id);

        $this->full();
        $this->assertSame('NEW1', $this->row($untouched)->listing_id);
    }

    // ───────────── 7. locking, failure, safety guard ─────────────

    public function test_a_second_run_while_one_is_running_is_skipped(): void
    {
        $this->messyData();
        $lock = Cache::lock('ebay-ads-reconcile:ebay1', 60);
        $this->assertTrue($lock->get());

        $result = $this->reconciler()->run('full');

        $this->assertSame('skipped_locked', $result['status']);
        $this->assertSame(0, DB::table('ebay_ad_reconcile_audit')->count());
        $this->assertSame('skipped_locked', DB::table('ebay_ad_reconcile_runs')->first()->status);
        $lock->release();
        $this->assertSame('success', $this->full()['status']);
    }

    public function test_failure_is_logged_marked_failed_and_the_lock_is_released(): void
    {
        $this->ad('OLD1', 'S1'); // no metrics rows at all: an empty / failed metrics pull must not turn every row into a ghost

        try {
            $this->full();
            $this->fail('expected the run to abort');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('no live listings', $e->getMessage());
        }

        $run = DB::table('ebay_ad_reconcile_runs')->first();
        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('no live listings', $run->error);
        $this->assertSame('OLD1', DB::table(self::ADS)->first()->listing_id);

        $this->metric('NEW1', 'S1');
        $this->assertSame('success', $this->full()['status'], 'lock was released, next run works');
    }

    public function test_mass_change_safety_guard_refuses_to_apply_until_forced(): void
    {
        for ($i = 1; $i <= 40; $i++) {
            $this->metric("N$i", "S$i");
            $this->ad("N$i", "S$i");
            $this->ad("O$i", "S$i");
        }

        try {
            $this->full();
            $this->fail('guard should have tripped');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('--force', $e->getMessage());
        }
        $this->assertSame(80, DB::table(self::ADS)->count(), 'nothing applied');
        $this->assertSame(0, DB::table('ebay_ad_reconcile_audit')->count());

        $dry = $this->reconciler()->run('full', true);
        $this->assertSame(40, $dry['stats']['safety_guard_would_block']);

        $this->reconciler()->run('full', false, true);
        $this->assertSame(40, DB::table(self::ADS)->count());
    }

    public function test_a_row_changed_by_the_sync_after_planning_is_skipped_not_clobbered(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $old = $this->ad('OLD1', 'SKU-A');
        $this->ad('NEW1', 'SKU-A');
        $plan = (new EbayAdsReconcilePlanner($this->ebay))->plan(DB::table(self::ADS)->get(), DB::table('ebay_metrics')->get(), [], fn () => []);

        // the daily sync enrolls the old row into a campaign between planning and applying
        DB::table(self::ADS)->where('id', $old)->update(['campaign_id' => 'C1', 'campaign_status' => 'RUNNING']);
        $done = (new EbayAdsReconcileExecutor(EbayAdsAccount::make('ebay1')))->apply($plan, null);

        $this->assertSame(1, $done['skipped_changed']);
        $this->assertNotNull($this->row($old));
    }

    public function test_a_remap_that_would_collide_with_an_existing_row_is_skipped(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $old = $this->ad('OLD1', 'SKU-A');
        $plan = (new EbayAdsReconcilePlanner($this->ebay))->plan(DB::table(self::ADS)->get(), DB::table('ebay_metrics')->get(), [], fn () => []);
        $this->ad('NEW1', 'SKU-A'); // appears after planning

        $done = (new EbayAdsReconcileExecutor(EbayAdsAccount::make('ebay1')))->apply($plan, null);

        $this->assertSame(1, $done['skipped_conflict']);
        $this->assertSame('OLD1', $this->row($old)->listing_id);
    }

    // ───────────── 8. dashboard, legacy remap audit ─────────────

    public function test_dashboard_summary_counts_open_items_and_shows_last_success_and_staleness(): void
    {
        $this->messyData();
        $this->full();

        $s = (new EbayAdsReconcileDashboard('ebay1'))->summary();

        $this->assertTrue($s['ready']);
        $byType = array_column($s['types'], 'total', 'type');
        $this->assertSame(1, $byType[ReconcilePlan::FLAG_OLD_RUNNING]);
        $this->assertSame(1, $byType[ReconcilePlan::FLAG_MISSING_SKU]);
        $this->assertNotNull($s['last_success']['finished_at']);
        $this->assertSame([], $s['warnings']);
        $items = (new EbayAdsReconcileDashboard('ebay1'))->items(ReconcilePlan::FLAG_OLD_RUNNING);
        $this->assertSame('OLD3', $items['items'][0]['listing_id']);

        DB::table('ebay_ad_reconcile_runs')->update(['finished_at' => now()->subHours(40)]);
        $stale = (new EbayAdsReconcileDashboard('ebay1'))->summary();
        $this->assertNotEmpty($stale['warnings'], 'no good run for 40 h is surfaced');
    }

    public function test_dashboard_shows_a_failed_latest_run(): void
    {
        $this->ad('OLD1', 'S1');
        try {
            $this->full(); // no live listings: aborts
        } catch (RuntimeException) {
        }

        $s = (new EbayAdsReconcileDashboard('ebay1'))->summary();

        $this->assertSame('failed', $s['last_run']['status']);
        $this->assertNotEmpty(array_filter($s['warnings'], fn ($w) => str_contains($w, 'latest run failed')));
        $this->assertNotEmpty(array_filter($s['warnings'], fn ($w) => str_contains($w, 'never completed')));
    }

    public function test_command_dry_run_succeeds_and_writes_nothing(): void
    {
        $this->messyData();
        $before = DB::table(self::ADS)->orderBy('id')->get()->toJson();

        $this->artisan('ebay:reconcile-campaign-ads', ['--dry-run' => true, '--no-ebay-check' => true, '--mode' => 'full'])
            ->expectsOutputToContain('DRY RUN')
            ->assertExitCode(0);

        $this->assertSame($before, DB::table(self::ADS)->orderBy('id')->get()->toJson());
        $this->assertSame(0, DB::table('ebay_ad_reconcile_runs')->count());
    }

    public function test_command_exits_non_zero_on_failure_so_the_scheduler_failure_alert_fires(): void
    {
        $this->ad('OLD1', 'S1'); // no live listings -> the run aborts

        $this->artisan('ebay:reconcile-campaign-ads', ['--no-ebay-check' => true, '--mode' => 'full'])->assertExitCode(1);
        $this->assertSame('failed', DB::table('ebay_ad_reconcile_runs')->first()->status);
    }

    // ───────────── production-readiness audit additions ─────────────

    public function test_running_status_without_a_campaign_id_is_never_archived_or_remapped(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $odd = $this->ad('OLD1', 'SKU-A', null, null, ['campaign_status' => 'RUNNING']);
        $this->ad('NEW1', 'SKU-A');
        $this->metric('L2', 'SKU-B');
        $liveOdd = $this->ad('L2', 'SKU-B', null, null, ['campaign_status' => 'RUNNING']);
        $this->ad('L2', 'SKU-B'); // a real placeholder beside it

        $this->full();

        $this->assertSame('OLD1', $this->row($odd)->listing_id);
        $this->assertSame('RUNNING', $this->row($odd)->campaign_status);
        $this->assertNotNull($this->row($liveOdd), 'a RUNNING-looking row is not a placeholder, even on a live listing');
        $this->assertSame([], $this->audit('remap_row'));
        $this->assertCount(1, $this->flags(ReconcilePlan::FLAG_OLD_RUNNING));
    }

    public function test_campaign_statuses_that_may_still_be_live_are_never_auto_handled(): void
    {
        foreach (['SCHEDULED', 'ENDING_SOON', 'PENDING', 'PRE_SCHEDULED', 'MARKED_FOR_DELETION'] as $i => $status) {
            $this->metric("N$i", "S$i");
            $this->ad("O$i", "S$i", "C$i", $status);
        }

        $this->full();

        $this->assertSame(5, DB::table(self::ADS)->where('listing_id', 'like', 'O%')->count());
        $this->assertSame([], $this->ebay->calls, 'no eBay call and no change for statuses we do not understand');
        $this->assertSame(5, count($this->flags(ReconcilePlan::FLAG_GHOST_ROW)));
        $this->assertSame('campaign_status_not_auto_handled', $this->flags(ReconcilePlan::FLAG_GHOST_ROW)[0]->reason);
    }

    public function test_the_new_listing_is_confirmed_with_a_live_only_check_and_the_old_one_with_an_any_ad_check(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $this->ad('OLD1', 'SKU-A', 'C1', 'PAUSED');
        $this->ebay->set('C1', 'OLD1', false)->set('C1', 'NEW1', true);

        $this->full();

        $this->assertSame(['C1|NEW1'], $this->ebay->liveOnlyCalls, 'only the NEW listing check demands a live ad');
        $this->assertSame(['C1|OLD1', 'C1|NEW1'], $this->ebay->calls);
    }

    public function test_an_orphaned_running_run_is_closed_out_by_the_next_run(): void
    {
        $this->messyData();
        DB::table('ebay_ad_reconcile_runs')->insert(['account' => 'ebay1', 'mode' => 'full', 'status' => 'running', 'dry_run' => 0, 'started_at' => now()->subHours(5)]);

        $this->full();

        $orphan = DB::table('ebay_ad_reconcile_runs')->orderBy('id')->first();
        $this->assertSame('failed', $orphan->status);
        $this->assertStringContainsString('Abandoned', $orphan->error);
    }

    public function test_the_relist_history_hook_keeps_both_ids_and_stamps_the_old_ads_row(): void
    {
        $row = $this->ad('OLD1', null);

        \App\Services\EbayAds\EbayListingIdHistory::recordRelist('ebay1', 'OLD1', 'NEW1', 'SKU-A');
        \App\Services\EbayAds\EbayListingIdHistory::recordRelist('ebay1', 'OLD1', 'NEW1', 'SKU-A'); // idempotent
        \App\Services\EbayAds\EbayListingIdHistory::recordRelist('ebay1', 'SAME', 'SAME', 'SKU-A');   // no relist: no-op
        \App\Services\EbayAds\EbayListingIdHistory::recordRelist('ebay1', 'X', 'Y', '  ');            // no SKU: no-op

        $this->assertSame(2, DB::table('ebay_listing_id_history')->count());
        $this->assertSame(1, DB::table('ebay_listing_id_history')->where('item_id', 'NEW1')->where('is_live', 1)->count());
        $this->assertSame('SKU-A', $this->row($row)->sku);
    }

    public function test_the_relist_history_hook_never_throws_even_without_the_tables(): void
    {
        Schema::drop('ebay_listing_id_history');

        \App\Services\EbayAds\EbayListingIdHistory::recordRelist('ebay1', 'OLD1', 'NEW1', 'SKU-A');

        $this->assertTrue(true);
    }

    // ───────────── restore from the audit log ─────────────

    private function restoreCmd(array $args): \Illuminate\Testing\PendingCommand
    {
        return $this->artisan('ebay:reconcile-restore', $args);
    }

    public function test_every_archived_row_can_be_restored_exactly(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $old = $this->ad('OLD1', 'SKU-A', 'C1', 'ENDED', ['suggested_bid' => 9.5, 'price' => 12.3456]);
        $original = (array) $this->row($old);
        $this->ad('NEW1', 'SKU-A');
        $this->full();
        $this->assertNull($this->row($old));
        $auditId = $this->audit('archive_row')[0]->id;

        $this->restoreCmd(['audit_id' => [$auditId]])->assertExitCode(0); // dry run
        $this->assertNull($this->row($old), 'dry run writes nothing');

        $this->restoreCmd(['audit_id' => [$auditId], '--apply' => true])->assertExitCode(0);

        $this->assertEquals($original, (array) $this->row($old), 'the restored row equals the original in every column');
        $this->assertNotNull(DB::table('ebay_ad_reconcile_audit')->where('id', $auditId)->value('restored_at'));
        $this->restoreCmd(['audit_id' => [$auditId], '--apply' => true])->assertExitCode(0); // already restored: nothing selected
        $this->assertSame(1, DB::table(self::ADS)->where('listing_id', 'OLD1')->count());
    }

    public function test_every_remapped_row_can_be_restored_exactly(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $this->metric('NEW2', 'SKU-B');
        $ph = $this->ad('OLD1', 'SKU-A');
        $camp = $this->ad('OLD2', 'SKU-B', 'C2', 'PAUSED', ['suggested_bid' => 4.5]);
        $this->ebay->set('C2', 'OLD2', false)->set('C2', 'NEW2', true);
        $before = [(array) $this->row($ph), (array) $this->row($camp)];
        $this->full();
        $this->assertSame('NEW1', $this->row($ph)->listing_id);
        $this->assertSame('NEW2', $this->row($camp)->listing_id);

        $this->restoreCmd(['--run' => DB::table('ebay_ad_reconcile_runs')->orderByDesc('id')->value('id'), '--apply' => true])->assertExitCode(0);

        $this->assertEquals($before[0], (array) $this->row($ph));
        $this->assertEquals($before[1], (array) $this->row($camp));
    }

    public function test_a_filled_sku_can_be_cleared_again_and_a_changed_row_is_not_overwritten(): void
    {
        $this->metric('LIVE', 'SKU-A');
        $a = $this->ad('LIVE', null, 'C1', 'RUNNING');
        $this->full();
        $this->assertSame('SKU-A', $this->row($a)->sku);
        $auditId = $this->audit('sku_fill')[0]->id;

        DB::table(self::ADS)->where('id', $a)->update(['sku' => 'EDITED-BY-A-PERSON']);
        $this->restoreCmd(['audit_id' => [$auditId], '--apply' => true])->assertExitCode(1); // refuses
        $this->assertSame('EDITED-BY-A-PERSON', $this->row($a)->sku);

        DB::table(self::ADS)->where('id', $a)->update(['sku' => 'SKU-A']);
        $this->restoreCmd(['audit_id' => [$auditId], '--apply' => true])->assertExitCode(0);
        $this->assertNull($this->row($a)->sku);
    }

    public function test_restore_refuses_when_it_would_create_a_duplicate(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $old = $this->ad('OLD1', 'SKU-A');
        $this->ad('NEW1', 'SKU-A');
        $this->full();
        $auditId = $this->audit('archive_row')[0]->id;
        $this->ad('OLD1', 'SKU-A'); // someone created a row for the old id meanwhile

        $this->restoreCmd(['audit_id' => [$auditId], '--apply' => true])->assertExitCode(1);

        $this->assertSame(1, DB::table(self::ADS)->where('listing_id', 'OLD1')->count());
        $this->assertNull(DB::table('ebay_ad_reconcile_audit')->where('id', $auditId)->value('restored_at'));
    }

    public function test_the_audit_snapshot_holds_every_column_of_the_row(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $old = $this->ad('OLD1', 'SKU-A', 'C1', 'ENDED', ['suggested_bid' => 9.5, 'price' => 1.5]);
        $this->ad('NEW1', 'SKU-A');
        $this->full();

        $snapshot = json_decode($this->audit('archive_row')[0]->before_row, true);

        $this->assertEqualsCanonicalizing(Schema::getColumnListing(self::ADS), array_keys($snapshot));
    }

    // ───────────── scheduler ─────────────

    public function test_scheduler_runs_the_reconciler_after_every_job_it_depends_on(): void
    {
        \Illuminate\Support\Facades\Artisan::call('schedule:list');
        $out = \Illuminate\Support\Facades\Artisan::output();
        $at = function (string $needle) use ($out): array {
            foreach (explode("\n", $out) as $line) {
                if (str_contains($line, $needle) && preg_match('/^\s*([\d,\*\/]+)\s+([\d,\*\/]+)\s+\S+\s+\S+\s+\S+\s+php artisan/', $line, $m)) {
                    return [$m[1], $m[2]];
                }
            }
            $this->fail("not scheduled: $needle");
        };

        [$minInc, $hourInc] = $at('ebay:reconcile-campaign-ads --account=ebay1 --mode=incremental');
        [$minFull, $hourFull] = $at('ebay:reconcile-campaign-ads --account=ebay1 --mode=full');
        [$minSync, $hourSync] = $at('ebay:sync-campaign-listings');
        [$minEnroll1, $hourEnroll1] = $at('ebay:auto-enroll-eligible');
        [$minEnroll2, $hourEnroll2] = $at('ebay2:auto-enroll-eligible');
        [$minSwitch] = $at('ebay:switch-ads-to-live-listings');
        [$minStatus] = $at('ebay:fetch-listing-status --store=1');

        $this->assertSame('*', $hourInc, 'incremental runs every hour, 24/7');
        $this->assertSame('50', $minInc);
        $this->assertGreaterThan((int) $minSwitch, (int) $minInc, 'after the ad switch of the same hour');
        $this->assertGreaterThan((int) $minStatus, (int) $minInc, 'after the listing status pull of the same hour');

        $fullAt = (int) $hourFull * 60 + (int) $minFull;
        foreach ([[$hourSync, $minSync], [$hourEnroll1, $minEnroll1], [$hourEnroll2, $minEnroll2]] as [$h, $m]) {
            $this->assertGreaterThan((int) $h * 60 + (int) $m, $fullAt, 'daily full run starts after sync / auto-enroll');
        }
    }

    public function test_ebay2_is_scheduled_after_its_own_switch_and_after_its_sync_and_auto_enroll(): void
    {
        \Illuminate\Support\Facades\Artisan::call('schedule:list');
        $out = \Illuminate\Support\Facades\Artisan::output();
        $at = function (string $needle) use ($out): array {
            foreach (explode("\n", $out) as $line) {
                if (str_contains($line, $needle) && preg_match('/^\s*([\d,\*\/]+)\s+([\d,\*\/]+)\s+\S+\s+\S+\s+\S+\s+php artisan/', $line, $m)) {
                    return [$m[1], $m[2]];
                }
            }
            $this->fail("not scheduled: $needle");
        };

        [$minInc, $hourInc] = $at('ebay:reconcile-campaign-ads --account=ebay2 --mode=incremental');
        [$minFull, $hourFull] = $at('ebay:reconcile-campaign-ads --account=ebay2 --mode=full');
        [$minSync, $hourSync] = $at('ebay2:sync-campaign-listings');
        [$minEnroll, $hourEnroll] = $at('ebay2:auto-enroll-eligible');

        $this->assertSame('*', $hourInc);
        $this->assertSame('52', $minInc);
        $fullAt = (int) $hourFull * 60 + (int) $minFull;
        $this->assertGreaterThan((int) $hourSync * 60 + (int) $minSync, $fullAt);
        $this->assertGreaterThan((int) $hourEnroll * 60 + (int) $minEnroll, $fullAt);
    }

    public function test_scheduled_runs_are_off_until_explicitly_enabled(): void
    {
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->filter(fn ($e) => str_contains((string) $e->command, 'ebay:reconcile-campaign-ads'));

        $this->assertCount(4, $events, 'ebay1 + ebay2, incremental + full');

        config(['ebay_reconcile.schedule_enabled' => false]);
        foreach ($events as $e) {
            $this->assertFalse($e->filtersPass(app()), 'a deploy alone must not start scheduled writes');
        }

        config(['ebay_reconcile.schedule_enabled' => true]);
        foreach ($events as $e) {
            $this->assertTrue($e->filtersPass(app()));
        }
    }

    public function test_the_legacy_ended_remap_now_keeps_the_deleted_row_in_the_audit_table(): void
    {
        $this->metric('NEW1', 'SKU-A');
        $old = $this->ad('OLD1', 'SKU-A', 'C1', 'ENDED');
        $this->ad('NEW1', 'SKU-A');

        EbayCampaignEndedListingRemap::remapAdsRow(self::ADS, 'OLD1', 'NEW1', 'SKU-A');

        $this->assertNull($this->row($old));
        $audit = $this->audit('archive_row');
        $this->assertCount(1, $audit);
        $this->assertSame('C1', json_decode($audit[0]->before_row, true)['campaign_id']);
    }

    // ───────────── 6. auto-resolution of what used to need a person ─────────────

    private function fresh(): array
    {
        return ['updated_at' => now(), 'created_at' => now()];
    }

    private function extraTables(): void
    {
        Schema::create('product_master', function ($t) {
            $t->id();
            $t->string('sku')->nullable();
            $t->softDeletes();
        });
        Schema::create('shopify_skus', function ($t) {
            $t->id();
            $t->string('sku')->nullable();
            $t->integer('inv')->nullable();
        });
        Schema::create('hero2_ebay_pushes', function ($t) {
            $t->id();
            $t->string('item_id')->nullable();
            $t->string('sku')->nullable();
        });
    }

    public function test_stale_no_campaign_placeholder_with_no_live_listing_is_retired_with_its_full_row(): void
    {
        $this->metric('LIVE', 'OTHER');
        $ghost = $this->ad('GONE1', 'SKU-GONE', null, null, ['suggested_bid' => 7.5]);

        $r = $this->full();

        $this->assertNull($this->row($ghost));
        $a = $this->audit('archive_row');
        $this->assertCount(1, $a);
        $this->assertSame('stale_placeholder_no_live_listing', $a[0]->reason);
        $this->assertEquals(7.5, json_decode($a[0]->before_row, true)['suggested_bid']);
        $this->assertSame([], $this->ebay->calls, 'a no-campaign row holds no eBay membership: eBay is not even asked');

        // idempotent: nothing left to do
        $again = $this->full();
        $this->assertSame([], $again['stats']['planned_actions']);
    }

    public function test_placeholder_is_retired_as_verified_only_after_ebay_confirms_the_listing_is_gone(): void
    {
        $this->metric('LIVE', 'OTHER');
        $ghost = $this->ad('GONE1', 'SKU-GONE');

        $r = $this->full();

        $this->assertSame(['GONE1'], $this->ebay->listingCalls);
        $this->assertNull($this->row($ghost));
        $this->assertSame(1, $r['stats']['verify_listing_gone'] ?? null);
    }

    public function test_placeholder_whose_listing_is_still_live_on_ebay_is_kept_and_flagged_never_archived(): void
    {
        $this->metric('LIVE', 'OTHER');
        $ghost = $this->ad('GONE1', 'SKU-GONE');
        $this->ebay->setListing('GONE1', 'live');

        $this->full();

        $this->assertNotNull($this->row($ghost));
        $this->assertSame([], $this->audit('archive_row'));
        $this->assertCount(1, $this->flags(ReconcilePlan::FLAG_GHOST_ROW));
    }

    public function test_placeholder_stays_untouched_for_a_later_run_when_ebay_cannot_answer(): void
    {
        $this->metric('LIVE', 'OTHER');
        $ghost = $this->ad('GONE1', 'SKU-GONE');
        $this->ebay->setListing('GONE1', null);

        $this->full();
        $this->assertNotNull($this->row($ghost));
        $this->assertSame([], $this->flags(ReconcilePlan::FLAG_GHOST_ROW), 'an eBay outage is not a finding');

        $this->ebay->setListing('GONE1', 'gone');
        $this->full();
        $this->assertNull($this->row($ghost));
    }

    public function test_placeholder_is_retired_on_database_evidence_only_when_ebay_checks_are_switched_off(): void
    {
        $this->metric('LIVE', 'OTHER');
        $ghost = $this->ad('GONE1', 'SKU-GONE');

        $this->full(new NullAdMembershipVerifier());

        $this->assertNull($this->row($ghost));
    }

    public function test_a_stale_placeholder_inside_the_grace_period_is_left_alone_and_not_flagged(): void
    {
        $this->metric('LIVE', 'OTHER');
        $recent = $this->ad('GONE1', 'SKU-GONE', null, null, $this->fresh());

        $this->full();

        $this->assertNotNull($this->row($recent));
        $this->assertSame([], $this->flags(ReconcilePlan::FLAG_GHOST_ROW));
    }

    public function test_placeholder_of_a_sku_with_two_live_listings_is_retired_never_guessed_onto_one(): void
    {
        $this->metric('N1', 'SKU-A');
        $this->metric('N2', 'SKU-A');
        $old = $this->ad('OLD1', 'SKU-A');

        $this->full();

        $this->assertNull($this->row($old));
        $this->assertSame([], $this->audit('remap_row'));
        $this->assertSame('stale_placeholder_superseded_by_relists', $this->audit('archive_row')[0]->reason);
    }

    public function test_exact_duplicate_campaign_rows_keep_the_one_with_an_ad_id(): void
    {
        $this->metric('L1', 'SKU-A');
        $keep = $this->ad('L1', 'SKU-A', 'C1', 'RUNNING');
        $dup = $this->ad('L1', 'SKU-A', 'C1', 'RUNNING', ['ad_id' => null]);

        $this->full();

        $this->assertNotNull($this->row($keep));
        $this->assertNull($this->row($dup));
        $this->assertSame('duplicate_campaign_row', $this->audit('archive_row')[0]->reason);
    }

    public function test_paused_campaign_row_is_retired_only_when_ebay_confirms_its_ad_is_archived(): void
    {
        $this->metric('LIVE', 'OTHER');
        $archived = $this->ad('A1', 'SKU-GONE-1', 'C1', 'PAUSED');
        $none = $this->ad('A2', 'SKU-GONE-2', 'C2', 'PAUSED');
        $live = $this->ad('A3', 'SKU-GONE-3', 'C3', 'PAUSED');
        $unknown = $this->ad('A4', 'SKU-GONE-4', 'C4', 'PAUSED');
        $this->ebay->setState('C1', 'A1', 'archived')->setState('C2', 'A2', 'none')->setState('C3', 'A3', 'live');

        $this->full();

        $this->assertNull($this->row($archived));
        $this->assertNull($this->row($none));
        $this->assertNotNull($this->row($live), 'eBay still shows a live ad: never touched');
        $this->assertNotNull($this->row($unknown), 'no answer from eBay: never touched');
        $reasons = collect($this->flags(ReconcilePlan::FLAG_GHOST_ROW))->pluck('reason', 'listing_id')->all();
        $this->assertSame(['A3' => 'old_ad_still_live_on_ebay', 'A4' => 'unverified'], $reasons);
        $this->assertCount(2, $this->audit('archive_row'));
    }

    public function test_a_row_with_no_sku_at_all_is_still_retired_when_ebay_proves_its_ad_is_gone(): void
    {
        $this->metric('LIVE', 'OTHER');
        $row = $this->ad('A1', null, 'C1', 'PAUSED');
        $this->ebay->setState('C1', 'A1', 'archived');

        $this->full();

        $this->assertNull($this->row($row));
        $this->assertSame('verified_dead_ad_row_listing_gone', $this->audit('archive_row')[0]->reason);
        $this->assertCount(0, $this->flags(ReconcilePlan::FLAG_MISSING_SKU), 'the blank-SKU item is closed together with its row');
    }

    public function test_an_ended_campaign_row_on_a_dead_listing_is_retired_without_asking_ebay(): void
    {
        $this->metric('LIVE', 'OTHER');
        $row = $this->ad('A1', 'SKU-GONE', 'C1', 'ENDED');

        $this->full();

        $this->assertNull($this->row($row));
        $this->assertSame([], $this->ebay->calls);
        $this->assertSame('ended_campaign_row_listing_gone', $this->audit('archive_row')[0]->reason);
    }

    public function test_the_mass_change_guard_counts_unverified_changes_but_not_ebay_verified_ones(): void
    {
        $this->metric('LIVE', 'OTHER');
        for ($i = 1; $i <= 60; $i++) {
            $this->ad("P$i", "SKU-P$i"); // 60 retired placeholders on database evidence alone
        }
        try {
            $this->full(new NullAdMembershipVerifier()); // eBay not asked: database evidence only
            $this->fail('60 unverified changes of 61 rows must trip the guard');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('--force', $e->getMessage());
        }
        $this->assertSame(60, DB::table(self::ADS)->where('listing_id', 'like', 'P%')->count(), 'nothing applied');

        DB::table(self::ADS)->delete();
        for ($i = 1; $i <= 60; $i++) {
            $this->ad("V$i", "SKU-V$i", "C$i", 'PAUSED');
            $this->ebay->setState("C$i", "V$i", 'archived'); // 60 changes, each proven by eBay
        }
        $this->full();
        $this->assertSame(0, DB::table(self::ADS)->where('listing_id', 'like', 'V%')->count());
    }

    public function test_second_run_after_the_auto_resolution_changes_nothing(): void
    {
        $this->metric('LIVE', 'OTHER');
        $this->metric('NEW1', 'SKU-A');
        $this->ad('OLD1', 'SKU-A');
        $this->ad('G1', 'SKU-GONE');
        $this->ad('G2', 'SKU-GONE2', 'C2', 'PAUSED');
        $this->ebay->setState('C2', 'G2', 'archived');

        $first = $this->full();
        $second = $this->full();

        $this->assertGreaterThan(0, $first['stats']['applied']['archive_row'] + $first['stats']['applied']['remap_row']);
        $this->assertSame([], $second['stats']['planned_actions']);
        $this->assertSame(array_sum($first['stats']['applied']), count(DB::table('ebay_ad_reconcile_audit')->get()), 'one audit row per applied change');
    }

    public function test_an_archived_row_can_be_restored_from_the_audit_trail(): void
    {
        $this->metric('LIVE', 'OTHER');
        $row = $this->ad('A1', 'SKU-GONE', 'C1', 'PAUSED');
        $this->ebay->setState('C1', 'A1', 'archived');
        $this->full();
        $this->assertNull($this->row($row));
        $audit = $this->audit('archive_row')[0];

        $this->artisan('ebay:reconcile-restore', ['audit_id' => [$audit->id], '--apply' => true])->assertExitCode(0);

        $back = $this->row($row);
        $this->assertSame('C1', $back->campaign_id);
        $this->assertSame('PAUSED', $back->campaign_status);
    }

    // ───────────── 7. missing SKU recovery ─────────────

    public function test_keyword_campaign_named_exactly_after_a_known_sku_fills_that_sku(): void
    {
        $this->extraTables();
        DB::table('product_master')->insert(['sku' => 'MS 080 4Pcs']);
        $this->metric('LIVE', 'OTHER');
        $row = $this->ad('OLD1', null, 'C1', 'PAUSED', ['campaign_name' => 'MS 080 4Pcs KW']);
        $this->ebay->setState('C1', 'OLD1', 'live'); // keep the row so only the SKU fill is under test

        $this->full();

        $this->assertSame('MS 080 4Pcs', $this->row($row)->sku);
        $this->assertSame('campaign_name_exact_sku', $this->audit('sku_fill')[0]->reason);
    }

    public function test_campaign_name_is_not_trusted_when_it_is_not_a_known_sku_or_a_sibling_disagrees(): void
    {
        $this->extraTables();
        DB::table('product_master')->insert(['sku' => 'KNOWN A']);
        DB::table('product_master')->insert(['sku' => 'KNOWN B']);
        $this->metric('LIVE', 'OTHER');
        $free = $this->ad('O1', null, 'C1', 'PAUSED', ['campaign_name' => 'Free Priority - 11/05/2026, 14:10']);
        $mixed = $this->ad('O2', null, 'C2', 'PAUSED', ['campaign_name' => 'KNOWN A']);
        $this->ad('O3', 'KNOWN B', 'C2', 'PAUSED', ['campaign_name' => 'KNOWN A']); // another SKU in the same campaign
        foreach (['C1|O1', 'C2|O2', 'C2|O3'] as $k) {
            [$c, $l] = explode('|', $k);
            $this->ebay->setState($c, $l, 'live');
        }

        $this->full();

        $this->assertNull($this->row($free)->sku);
        $this->assertNull($this->row($mixed)->sku);
        $this->assertCount(2, $this->flags(ReconcilePlan::FLAG_MISSING_SKU));
    }

    public function test_a_variation_item_with_several_child_skus_is_ambiguous_not_guessed(): void
    {
        $this->metric('VAR1', 'CHILD-1');
        $this->metric('VAR1', 'CHILD-2');
        $row = $this->ad('VAR1', null, 'C1', 'RUNNING');

        $this->full();

        $this->assertNull($this->row($row)->sku);
        $this->assertSame('ambiguous_sku', $this->flags(ReconcilePlan::FLAG_MISSING_SKU)[0]->reason);
    }

    public function test_sku_is_recovered_from_the_push_history_table_when_the_item_is_unambiguous(): void
    {
        $this->extraTables();
        DB::table('hero2_ebay_pushes')->insert(['item_id' => 'OLD1', 'sku' => 'FROM-PUSH']);
        DB::table('hero2_ebay_pushes')->insert(['item_id' => 'OLD2', 'sku' => 'X1']);
        DB::table('hero2_ebay_pushes')->insert(['item_id' => 'OLD2', 'sku' => 'X2']);
        $this->metric('LIVE', 'OTHER');
        $one = $this->ad('OLD1', null, 'C1', 'PAUSED');
        $two = $this->ad('OLD2', null, 'C2', 'PAUSED');
        $this->ebay->setState('C1', 'OLD1', 'live')->setState('C2', 'OLD2', 'live');

        $this->full();

        $this->assertSame('FROM-PUSH', $this->row($one)->sku);
        $this->assertNull($this->row($two)->sku, 'two SKUs for one item id: ambiguous, left for a person');
    }

    public function test_the_sync_sku_fallback_resolves_only_unambiguous_items(): void
    {
        DB::table('ebay_listing_id_history')->insert(['account' => 'ebay1', 'item_id' => 'H1', 'sku' => 'SKU-H', 'sku_norm' => 'SKU-H', 'source' => 'ads', 'is_live' => 0]);
        DB::table('ebay_order_items')->insert(['item_id' => 'O1', 'sku' => 'SKU-O']);
        DB::table('ebay_order_items')->insert(['item_id' => 'O2', 'sku' => 'A']);
        DB::table('ebay_order_items')->insert(['item_id' => 'O2', 'sku' => 'B']);

        $found = \App\Services\EbayAds\EbayAdSkuFallback::resolve('ebay1', ['H1', 'O1', 'O2', 'NOPE']);

        $this->assertSame(['H1' => 'SKU-H', 'O1' => 'SKU-O'], $found);
    }

    // ───────────── 8. old RUNNING campaigns, disambiguation ─────────────

    public function test_two_candidates_are_told_apart_only_by_ebay_showing_exactly_one_in_the_same_campaign(): void
    {
        $this->metric('N1', 'SKU-A');
        $this->metric('N2', 'SKU-A');
        $old = $this->ad('OLD1', 'SKU-A', 'C1', 'PAUSED');
        $this->ebay->setState('C1', 'OLD1', 'archived')->set('C1', 'N1', false)->set('C1', 'N2', true);

        $this->full();

        $row = $this->row($old);
        $this->assertSame('N2', $row->listing_id, 'moved to the one listing eBay shows in the same campaign');
        $this->assertSame('C1', $row->campaign_id);
    }

    public function test_two_candidates_with_no_unique_campaign_match_retire_the_dead_row_instead_of_guessing(): void
    {
        $this->metric('N1', 'SKU-A');
        $this->metric('N2', 'SKU-A');
        $old = $this->ad('OLD1', 'SKU-A', 'C1', 'PAUSED');
        $this->ebay->setState('C1', 'OLD1', 'archived')->set('C1', 'N1', false)->set('C1', 'N2', false);

        $this->full();

        $this->assertNull($this->row($old));
        $this->assertSame([], $this->audit('remap_row'));
        $this->assertSame('verified_dead_ad_row_ambiguous_relist', $this->audit('archive_row')[0]->reason);
    }

    // ───────────── 9. relisted listings without a campaign ─────────────

    private function relistFlag(string $listing): object
    {
        return collect($this->flags(ReconcilePlan::FLAG_NEW_NO_CAMPAIGN))->firstWhere('listing_id', $listing);
    }

    public function test_a_relist_that_the_approved_auto_enrollment_will_pick_up_is_marked_automated(): void
    {
        $this->extraTables();
        DB::table('shopify_skus')->insert(['sku' => 'SKU-A', 'inv' => 5]);
        DB::table('ebay_metrics')->insert(['item_id' => 'NEW1', 'sku' => 'SKU-A', 'listing_status' => 'ACTIVE', 'ebay_price' => 19.99]);
        $this->ad('OLD1', 'SKU-A', 'C1', 'ENDED');
        $this->ad('NEW1', 'SKU-A', null, null, ['promote_with_ad' => 'RECOMMENDED']);
        $this->ebay->setCampaign('C1', 'RUNNING');

        $this->full();

        $f = $this->relistFlag('NEW1');
        $this->assertSame('awaiting_auto_enroll', $f->reason);
        $this->assertContains($f->reason, ReconcilePlan::AUTOMATED_REASONS);
        $d = json_decode($f->details, true);
        $this->assertSame('RUNNING', $d['old_campaign']['ebay_status'], 'the old campaign is verified on eBay');
        $this->assertSame(5, $d['enrollment']['stock']);

        $summary = (new EbayAdsReconcileDashboard('ebay1'))->summary();
        $t = collect($summary['types'])->firstWhere('type', ReconcilePlan::FLAG_NEW_NO_CAMPAIGN);
        $this->assertSame(0, $t['total'], 'not a human review item');
        $this->assertSame(1, $t['automated']);
        $this->assertSame(0, $summary['open_total']);
    }

    public function test_relists_that_automation_cannot_enroll_say_why(): void
    {
        $this->extraTables();
        DB::table('shopify_skus')->insert(['sku' => 'S-RECO', 'inv' => 0]);
        DB::table('shopify_skus')->insert(['sku' => 'S-NOTREC', 'inv' => 9]);
        DB::table('shopify_skus')->insert(['sku' => 'S-NOPRICE', 'inv' => 9]);
        foreach ([['N-ROW', 'S-NOROW'], ['N-STOCK', 'S-RECO'], ['N-NOTREC', 'S-NOTREC'], ['N-NOPRICE', 'S-NOPRICE'], ['N-UNK', 'S-UNK']] as [$item, $sku]) {
            DB::table('ebay_metrics')->insert(['item_id' => $item, 'sku' => $sku, 'listing_status' => 'ACTIVE', 'ebay_price' => $item === 'N-NOPRICE' ? null : 10]);
            DB::table('ebay_listing_id_history')->insert(['account' => 'ebay1', 'item_id' => 'OLD-'.$item, 'sku' => $sku, 'sku_norm' => $sku, 'source' => 'ads', 'is_live' => 0]);
        }
        $this->ad('N-STOCK', 'S-RECO', null, null, ['promote_with_ad' => 'RECOMMENDED']);
        $this->ad('N-NOTREC', 'S-NOTREC', null, null, ['promote_with_ad' => 'UNDETERMINED']);
        $this->ad('N-NOPRICE', 'S-NOPRICE', null, null, ['promote_with_ad' => 'RECOMMENDED']);
        $this->ad('N-UNK', 'S-UNK', null, null, ['promote_with_ad' => 'RECOMMENDED']);

        $this->full();

        $this->assertSame('no_ad_row_yet', $this->relistFlag('N-ROW')->reason);
        $this->assertSame('awaiting_stock', $this->relistFlag('N-STOCK')->reason);
        $this->assertSame('not_recommended_by_ebay', $this->relistFlag('N-NOTREC')->reason);
        $this->assertSame('no_price_for_enrollment', $this->relistFlag('N-NOPRICE')->reason);
        $this->assertSame('stock_unknown', $this->relistFlag('N-UNK')->reason);
        $this->assertNotContains('not_recommended_by_ebay', ReconcilePlan::AUTOMATED_REASONS);
    }

    public function test_the_audit_trail_remembers_the_campaign_of_a_row_retired_earlier(): void
    {
        $this->metric('LIVE', 'OTHER');
        $this->ad('OLD1', 'SKU-A', 'C1', 'PAUSED');
        $this->ebay->setState('C1', 'OLD1', 'archived');
        $this->full();
        $this->assertSame([], DB::table(self::ADS)->where('listing_id', 'OLD1')->get()->all());

        // later the SKU is relisted: the old row is gone, but the audit trail still says it had campaign C1
        $this->metric('NEW9', 'SKU-A');
        $this->ad('NEW9', 'SKU-A', null, null, $this->fresh());
        $this->full();

        $details = json_decode($this->relistFlag('NEW9')->details, true);
        $this->assertSame('C1', $details['old_campaign']['campaign_id']);
        $this->assertSame('audit_trail', collect($details['previous_listings'])->firstWhere('listing_id', 'OLD1')['source']);
    }

    // ───────────── 10. root causes in the sync ─────────────

    public function test_the_sync_does_not_mirror_archived_ads_of_listings_that_are_not_live(): void
    {
        $rules = \App\Support\Marketplace\EbayCampaignAdMirrorRules::class;
        $this->assertTrue($rules::skipsMirror(['adStatus' => 'ARCHIVED'], false));
        $this->assertFalse($rules::skipsMirror(['adStatus' => 'ARCHIVED'], true), 'a live listing keeps behaving as before');
        $this->assertFalse($rules::skipsMirror(['adStatus' => 'ACTIVE'], false));
        $this->assertFalse($rules::skipsMirror(['adStatus' => 'PAUSED'], false));
        $this->assertFalse($rules::skipsMirror([], false), 'no status: mirrored as before');

        $this->metric('LIVE1', 'S1');
        $this->metric('DEAD1', 'S2', 'ENDED');
        $this->assertSame(['LIVE1' => true], $rules::liveItems('ebay_metrics'));
    }

    public function test_a_row_the_sync_retires_is_kept_in_the_audit_trail_and_can_be_put_back(): void
    {
        $keep = $this->ad('L1', 'SKU-A', 'C-LIVE', 'RUNNING');
        foreach (['K1', 'K2', 'K3', 'K4', 'K5'] as $k) {
            $this->ad($k, "SKU-$k", 'C-LIVE', 'RUNNING');
        }
        $stale = $this->ad('L2', 'SKU-B', 'C-LIVE', 'RUNNING');
        $convert = $this->ad('L3', 'SKU-C', 'C-LIVE', 'RUNNING');
        $this->ad('L3', 'SKU-C', null, null); // L3 keeps a no-campaign row, so its campaign row is deleted
        $only = $this->ad('L4', 'SKU-D', 'C-LIVE', 'RUNNING'); // only row of its listing: becomes a no-campaign row

        $n = \App\Support\Marketplace\EbayCampaignAdsStaleRetire::retire(self::ADS, ['C-LIVE' => ['L1' => true, 'K1' => true, 'K2' => true, 'K3' => true, 'K4' => true, 'K5' => true]], ['C-LIVE'], true);

        $this->assertSame(3, $n);
        $this->assertNotNull($this->row($keep));
        $actions = collect(DB::table('ebay_ad_reconcile_audit')->get())->groupBy('action')->map->count()->all();
        $this->assertSame(['archive_row' => 1, 'clear_campaign' => 2], $actions, 'L3 deleted (it keeps a no-campaign row), L2 + L4 become no-campaign rows');

        $clear = collect($this->audit('clear_campaign'))->firstWhere('listing_id', 'L4');
        $this->artisan('ebay:reconcile-restore', ['audit_id' => [$clear->id], '--apply' => true])->assertExitCode(0);
        $this->assertSame('C-LIVE', $this->row($only)->campaign_id);
        $this->assertSame('RUNNING', $this->row($only)->campaign_status);
    }
}

/** Records every membership question and answers from a table; unknown pairs answer null ("could not ask"). */
final class FakeMembership implements EbayAdMembershipVerifier
{
    /** @var array<string, bool|null> */
    private array $answers = [];

    /** @var array<string, string|null> */
    private array $states = [];

    /** @var array<string, string|null> */
    private array $campaigns = [];

    /** @var list<string> */
    public array $calls = [];

    /** @var list<string> */
    public array $liveOnlyCalls = [];

    /** @var list<string> */
    public array $stateCalls = [];

    /** exists = true -> a live ad; false -> no ad at all; null -> eBay could not be asked */
    public function set(string $campaign, string $listing, ?bool $exists): self
    {
        $this->answers["$campaign|$listing"] = $exists;

        return $this;
    }

    /** Exact eBay state: live | archived | none | null (unknown) */
    public function setState(string $campaign, string $listing, ?string $state): self
    {
        $this->states["$campaign|$listing"] = $state;

        return $this;
    }

    public function setCampaign(string $campaign, ?string $status): self
    {
        $this->campaigns[$campaign] = $status;

        return $this;
    }

    public function adExists(string $campaignId, string $listingId, bool $liveOnly = false): ?bool
    {
        $this->calls[] = "$campaignId|$listingId";
        if ($liveOnly) {
            $this->liveOnlyCalls[] = "$campaignId|$listingId";
        }
        $key = "$campaignId|$listingId";
        if (array_key_exists($key, $this->states)) {
            $st = $this->states[$key];

            return $st === null ? null : $st === self::STATE_LIVE;
        }

        return $this->answers[$key] ?? null;
    }

    public function adState(string $campaignId, string $listingId): ?string
    {
        $this->calls[] = "$campaignId|$listingId";
        $this->stateCalls[] = "$campaignId|$listingId";
        $key = "$campaignId|$listingId";
        if (array_key_exists($key, $this->states)) {
            return $this->states[$key];
        }
        if (! array_key_exists($key, $this->answers) || $this->answers[$key] === null) {
            return null;
        }

        return $this->answers[$key] ? self::STATE_LIVE : self::STATE_NONE;
    }

    public function campaignStatus(string $campaignId): ?string
    {
        return $this->campaigns[$campaignId] ?? null;
    }

    /** @var array<string, string|null> */
    private array $listings = [];

    /** @var list<string> */
    public array $listingCalls = [];

    /** live | gone | null (eBay could not be asked). Unset listings are "gone". */
    public function setListing(string $listing, ?string $state): self
    {
        $this->listings[$listing] = $state;

        return $this;
    }

    public function listingState(string $listingId): ?string
    {
        $this->listingCalls[] = $listingId;

        return array_key_exists($listingId, $this->listings) ? $this->listings[$listingId] : self::LISTING_GONE;
    }
}
