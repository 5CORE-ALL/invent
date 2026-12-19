<?php

namespace Tests\Feature;

use App\Models\ChannelTabulatorColumnSetting;
use App\Models\EbayDataView;
use App\Services\Ebay1CouponService;
use App\Services\EbayApiService;
use App\Services\EbayDilCouponAutoApplyService;
use App\Services\EbaySprcDilAutoPushService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

/**
 * 0-sold (EL30 Dil %) eBay coupon, end to end against a FAKE eBay account and a throwaway database.
 *
 * Nothing here talks to eBay or to a real database. The fake eBay behaves like the real one where it matters:
 *  - a coupon code is reserved for good, even after its campaign ENDED (error 345145);
 *  - an ENDED campaign cannot be edited;
 *  - a PUT replaces the whole listing list;
 *  - pausing a campaign keeps its listings.
 *
 * SAFETY: the three tables the code reads and writes (channel_tabulator_column_settings, ebay_metrics,
 * ebay_data_view) are created as MySQL TEMPORARY tables for each test. They live only on the test's own connection
 * and shadow the real tables, so real data is never touched. Run with:
 *   vendor/bin/phpunit tests/Feature/EbayZeroSoldCouponRenewalTest.php
 */
class EbayZeroSoldCouponRenewalTest extends TestCase
{
    private const ENDED_ID = '1716746342603@EBAY_US';

    private const PEF_ID = '1716507516403@EBAY_US';

    private const OTHER_ID = '1716534377803@EBAY_US';

    /** SKU => eBay item id. CS 04 2W is the SKU from the production report. */
    private const ITEMS = [
        'CS 04 2W' => '236114179281',
        'CS 05 2W WoG' => '236580447608',
        'CS 06 2W' => '235983162568',
        'WF 672 2 PCS' => '236727160860',
    ];

    private FakeEbayCoupons $ebay;

    /** @var array<string, array{el30: float, inv: float}> */
    private array $grid = [];

    private string $logFile;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql' || ! app()->environment('testing')) {
            $this->markTestSkipped('Needs MySQL and APP_ENV=testing.');
        }

        // TEMPORARY tables: they exist only on this test's own database connection and shadow the real tables of
        // the same name, so no real row (local dev or production) can be read, changed or deleted by these tests.
        // DROP TEMPORARY TABLE can only ever drop a temporary table.
        foreach (['channel_tabulator_column_settings', 'ebay_metrics', 'ebay_data_view'] as $table) {
            DB::statement('DROP TEMPORARY TABLE IF EXISTS `'.$table.'`');
        }
        DB::statement('CREATE TEMPORARY TABLE `channel_tabulator_column_settings` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `channel_name` VARCHAR(191) NOT NULL,
            `visibility` JSON NULL, `column_order` JSON NULL, `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL)');
        DB::statement('CREATE TEMPORARY TABLE `ebay_metrics` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `item_id` VARCHAR(191) NULL, `sku` VARCHAR(191) NULL,
            `ebay_l30` INT NOT NULL DEFAULT 0, `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL)');
        DB::statement('CREATE TEMPORARY TABLE `ebay_data_view` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `sku` VARCHAR(191) NULL,
            `value` JSON NULL, `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL)');
        foreach (['channel_tabulator_column_settings', 'ebay_metrics', 'ebay_data_view'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table.' must start empty');
        }
        Cache::flush();

        $this->logFile = sys_get_temp_dir().'/ebay-zero-sold-coupon-test-'.uniqid().'.log';
        config(['logging.channels.ebay_zero_sold_coupon' => [
            'driver' => 'single',
            'path' => $this->logFile,
            'level' => 'info',
        ]]);
        Log::forgetChannel('ebay_zero_sold_coupon');

        // The fake eBay account: the ended SAVE05OFF campaign from production, plus campaigns that are not ours.
        $this->ebay = new FakeEbayCoupons();
        $this->ebay->addCampaign(self::ENDED_ID, 'Dil SAVE05OFF', 'SAVE05OFF', 'ENDED', 5, ['236000000001']);
        $this->ebay->addCampaign(self::PEF_ID, 'PEF CPN 5%', 'SAVE05PCT', 'RUNNING', 5, [self::ITEMS['CS 04 2W'], '236000000002']);
        $this->ebay->addCampaign(self::OTHER_ID, 'Extra 20% off', 'CORE5SAVE09', 'RUNNING', 20, ['236000000003']);
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->ebay->handle($request));

        $api = Mockery::mock(EbayApiService::class);
        $api->shouldReceive('generateBearerToken')->andReturn('fake-token');
        $api->shouldReceive('getItem')->andReturn(['Item' => ['PictureDetails' => ['GalleryURL' => 'https://i.ebayimg.com/images/g/test/s-l500.jpg']]]);
        $this->app->instance(EbayApiService::class, $api);

        foreach (self::ITEMS as $sku => $itemId) {
            DB::table('ebay_metrics')->insert(['sku' => $sku, 'item_id' => $itemId, 'ebay_l30' => 0, 'created_at' => now(), 'updated_at' => now()]);
            EbayDataView::query()->create(['sku' => $sku, 'value' => []]);
            $this->grid[$sku] = ['el30' => 0.0, 'inv' => 30.0];
        }

        // Coupon switch On, all SKUs, the saved slabs from production (0-0 slab = 5%).
        ChannelTabulatorColumnSetting::query()->create([
            'channel_name' => 'ebay1_zero_sold_coupon',
            'visibility' => [
                'enabled' => true,
                'slabs' => [
                    ['min' => 0, 'max' => 0, 'pct' => 5],
                    ['min' => 0.01, 'max' => 5, 'pct' => 0],
                    ['min' => 5, 'max' => 10, 'pct' => 0],
                    ['min' => 10, 'max' => 99999, 'pct' => 0],
                ],
                'promotions' => [],
                'scope' => 'all',
                'selected_skus' => [],
            ],
            'column_order' => [],
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->logFile) && is_file($this->logFile)) {
            @unlink($this->logFile);
        }
        Mockery::close();
        parent::tearDown();
    }

    // ---------------------------------------------------------------------------------------------------------

    public function test_the_failing_production_call_now_works_cs_04_2w_goes_on_a_renewed_coupon(): void
    {
        // Exactly what failed in production: SAVE05OFF is held by the ENDED campaign.
        $result = Ebay1CouponService::for('ebay1')->syncZeroSoldCoupons([['sku' => 'CS 04 2W', 'on' => true]], 5, self::ENDED_ID);

        $this->assertTrue($result['success'], json_encode($result));
        $this->assertSame('SAVE05OFF2', $result['coupon_code']);
        $this->assertTrue($result['results'][0]['success']);

        $newId = $result['promotion_id'];
        $this->assertNotSame(self::ENDED_ID, $newId);
        $this->assertSame('SAVE05OFF2', $this->ebay->campaigns[$newId]['couponConfiguration']['couponCode']);
        $this->assertSame('RUNNING', $this->ebay->campaigns[$newId]['promotionStatus']);
        $this->assertSame([self::ITEMS['CS 04 2W']], $this->ebay->listings($newId));

        // eBay was asked for SAVE05OFF first and refused it, then the renewal code was accepted.
        $this->assertSame(['SAVE05OFF', 'SAVE05OFF2'], $this->ebay->createdCodesTried);

        $dv = EbayDataView::query()->where('sku', 'CS 04 2W')->first()->value;
        $this->assertSame('SAVE05OFF2', $dv['PEF_ZERO_SOLD_COUPON_CODE']);
        $this->assertSame($newId, $dv['PEF_ZERO_SOLD_COUPON_PROMO_ID']);
        $this->assertEquals(5.0, $dv['PEF_ZERO_SOLD_COUPON_PCT']);

        $this->assertOtherCampaignsUntouched();
    }

    public function test_the_job_enrols_every_zero_sold_sku_into_one_renewed_campaign_and_is_in_sync_afterwards(): void
    {
        $stats = $this->runJob();

        $this->assertSame(4, $stats['wanted_on']);
        $this->assertSame(0, $stats['failed'], json_encode($stats['errors']));
        $newId = $this->liveZeroSoldCampaignId();
        $this->assertSame('SAVE05OFF2', $this->ebay->campaigns[$newId]['couponConfiguration']['couponCode']);
        $this->assertEqualsCanonicalizing(array_values(self::ITEMS), $this->ebay->listings($newId));
        $this->assertSame(1, $this->ebay->zeroSoldCampaignsCreated, 'exactly one new campaign, not one per SKU');
        $this->assertSame($newId, ChannelTabulatorColumnSetting::query()->where('channel_name', 'ebay1_zero_sold_coupon')->first()->visibility['promotions']['5']);
        $this->assertOtherCampaignsUntouched();

        // Second run: every SKU already holds SAVE05OFF2 (a renewal of the 5% coupon): nothing to send to eBay.
        $before = count($this->ebay->calls);
        $again = $this->runJob();
        $this->assertSame(4, $again['in_sync']);
        $this->assertSame(0, $again['sent']);
        $this->assertSame([], $this->mutatingCallsSince($before));
    }

    public function test_cs_04_2w_leaves_the_coupon_when_it_sells_and_every_other_sku_stays_enrolled(): void
    {
        $this->runJob();
        $newId = $this->liveZeroSoldCampaignId();
        $pefBefore = $this->ebay->campaigns[self::PEF_ID];

        // CS 04 2W sells: E L30 goes 0 -> 1 in the test grid (the fake sales data, not production data).
        $this->grid['CS 04 2W']['el30'] = 1.0;
        $before = count($this->ebay->calls);
        $stats = $this->runJob();

        $this->assertSame(1, $stats['wanted_off']);
        $this->assertSame(0, $stats['failed'], json_encode($stats['errors']));

        // eBay: CS 04 2W is gone, the other three are all still on the coupon, and the campaign is still RUNNING.
        $others = [self::ITEMS['CS 05 2W WoG'], self::ITEMS['CS 06 2W'], self::ITEMS['WF 672 2 PCS']];
        $this->assertEqualsCanonicalizing($others, $this->ebay->listings($newId));
        $this->assertSame('RUNNING', $this->ebay->campaigns[$newId]['promotionStatus']);
        $this->assertSame('SAVE05OFF2', $this->ebay->campaigns[$newId]['couponConfiguration']['couponCode']);

        // Saved state: CS 04 2W cleared, the others keep their code.
        $this->assertArrayNotHasKey('PEF_ZERO_SOLD_COUPON_CODE', $this->dv('CS 04 2W'));
        foreach (['CS 05 2W WoG', 'CS 06 2W', 'WF 672 2 PCS'] as $sku) {
            $this->assertSame('SAVE05OFF2', $this->dv($sku)['PEF_ZERO_SOLD_COUPON_CODE'], $sku);
        }

        // One edit of that one campaign. No other campaign was read-for-write, paused, ended or created.
        $mutations = $this->mutatingCallsSince($before);
        $this->assertCount(1, $mutations, json_encode($mutations));
        $this->assertSame('PUT /sell/marketing/v1/item_promotion/'.rawurlencode($newId), $mutations[0]);
        $this->assertSame($pefBefore, $this->ebay->campaigns[self::PEF_ID], 'the PEF CPN campaign that also lists CS 04 2W is untouched');
        $this->assertOtherCampaignsUntouched();

        // The log tells the whole story.
        $log = $this->logText();
        $this->assertStringContainsString('eligibility_change', $log);
        $this->assertStringContainsString('SKU sold: EL30 went from 0 to 1', $log);
        $this->assertStringContainsString('removal_requested', $log);
        $this->assertStringContainsString('removal_done', $log);
        $this->assertStringContainsString('"others_kept":3', $log);
        $this->assertStringContainsString('CS 04 2W', $log);
    }

    public function test_a_sku_that_returns_to_zero_sold_is_enrolled_again_in_the_same_campaign(): void
    {
        $this->runJob();
        $newId = $this->liveZeroSoldCampaignId();
        $this->grid['CS 04 2W']['el30'] = 2.0;
        $this->runJob();
        $this->assertNotContains(self::ITEMS['CS 04 2W'], $this->ebay->listings($newId));

        $this->grid['CS 04 2W']['el30'] = 0.0;
        $stats = $this->runJob();

        $this->assertSame(1, $stats['wanted_on']);
        $this->assertSame(0, $stats['failed'], json_encode($stats['errors']));
        $this->assertEqualsCanonicalizing(array_values(self::ITEMS), $this->ebay->listings($newId));
        $this->assertSame(1, $this->ebay->zeroSoldCampaignsCreated, 'no second campaign');
        $this->assertSame('SAVE05OFF2', $this->dv('CS 04 2W')['PEF_ZERO_SOLD_COUPON_CODE']);
    }

    public function test_the_sales_update_pass_only_removes_and_never_adds(): void
    {
        $this->runJob();
        $newId = $this->liveZeroSoldCampaignId();

        // A brand-new 0-sold SKU appears and CS 04 2W sells. The sales-update pass must only take CS 04 2W off.
        DB::table('ebay_metrics')->insert(['sku' => 'NEW SKU', 'item_id' => '236999999999', 'ebay_l30' => 0, 'created_at' => now(), 'updated_at' => now()]);
        EbayDataView::query()->create(['sku' => 'NEW SKU', 'value' => []]);
        $this->grid['NEW SKU'] = ['el30' => 0.0, 'inv' => 12.0];
        $this->grid['CS 04 2W']['el30'] = 1.0;

        $stats = $this->runJob(removalsOnly: true);
        $this->assertSame(1, $stats['wanted_off']);
        $this->assertSame(0, $stats['wanted_on']);
        $this->assertNotContains(self::ITEMS['CS 04 2W'], $this->ebay->listings($newId));
        $this->assertNotContains('236999999999', $this->ebay->listings($newId));

        // The regular job then enrols the new SKU.
        $this->runJob();
        $this->assertContains('236999999999', $this->ebay->listings($newId));
    }

    public function test_removals_run_before_enrolments_when_the_per_run_cap_is_reached(): void
    {
        $this->runJob();
        $newId = $this->liveZeroSoldCampaignId();
        DB::table('ebay_metrics')->insert(['sku' => 'NEW SKU', 'item_id' => '236999999999', 'ebay_l30' => 0, 'created_at' => now(), 'updated_at' => now()]);
        EbayDataView::query()->create(['sku' => 'NEW SKU', 'value' => []]);
        $this->grid['NEW SKU'] = ['el30' => 0.0, 'inv' => 12.0];
        $this->grid['CS 04 2W']['el30'] = 3.0;

        // Cap of 1 SKU per run: the SKU that sold must be the one that goes first.
        $stats = $this->runJob(max: 1);
        $this->assertSame(1, $stats['sent']);
        $this->assertSame(1, $stats['deferred']);
        $this->assertNotContains(self::ITEMS['CS 04 2W'], $this->ebay->listings($newId));
        $this->assertNotContains('236999999999', $this->ebay->listings($newId));
    }

    public function test_when_the_last_sku_sells_the_campaign_is_paused_not_ended_and_the_next_enrolment_resumes_it(): void
    {
        $this->runJob();
        $newId = $this->liveZeroSoldCampaignId();

        foreach (array_keys(self::ITEMS) as $sku) {
            $this->grid[$sku]['el30'] = 1.0;
        }
        $stats = $this->runJob();

        $this->assertSame(0, $stats['failed'], json_encode($stats['errors']));
        $this->assertSame('PAUSED', $this->ebay->campaigns[$newId]['promotionStatus']);
        $this->assertNotSame('ENDED', $this->ebay->campaigns[$newId]['promotionStatus']);
        foreach (array_keys(self::ITEMS) as $sku) {
            $this->assertArrayNotHasKey('PEF_ZERO_SOLD_COUPON_CODE', $this->dv($sku), $sku);
        }

        // CS 04 2W is back to 0 sold: the paused campaign is reused and resumed, no new campaign.
        $this->grid['CS 04 2W']['el30'] = 0.0;
        $stats = $this->runJob();
        $this->assertSame(0, $stats['failed'], json_encode($stats['errors']));
        $this->assertSame('RUNNING', $this->ebay->campaigns[$newId]['promotionStatus']);
        $this->assertSame(1, $this->ebay->zeroSoldCampaignsCreated);
        $this->assertContains(self::ITEMS['CS 04 2W'], $this->ebay->listings($newId));
        $this->assertSame('SAVE05OFF2', $this->dv('CS 04 2W')['PEF_ZERO_SOLD_COUPON_CODE']);
    }

    public function test_a_removal_that_would_drop_other_skus_is_caught_reported_and_not_marked_done(): void
    {
        $this->runJob();
        $newId = $this->liveZeroSoldCampaignId();

        // Simulate eBay (or a racing writer) losing another listing while CS 04 2W is taken off.
        $this->ebay->dropAnotherListingOnPut = true;
        $this->grid['CS 04 2W']['el30'] = 1.0;
        $stats = $this->runJob();

        $this->assertSame(1, $stats['failed']);
        $this->assertStringContainsString('removal dropped other SKUs', implode(' | ', $stats['errors']));
        // The SKU keeps its saved coupon, so the next run checks it again.
        $this->assertSame('SAVE05OFF2', $this->dv('CS 04 2W')['PEF_ZERO_SOLD_COUPON_CODE']);
        $this->assertStringContainsString('removal_dropped_other_skus', $this->logText());
        $this->assertNotSame('ENDED', $this->ebay->campaigns[$newId]['promotionStatus']);
    }

    public function test_the_campaign_is_found_when_the_saved_promotion_id_is_missing(): void
    {
        $this->runJob();
        $newId = $this->liveZeroSoldCampaignId();

        // The saved coupon code is there but the promotion id was lost.
        $dv = EbayDataView::query()->where('sku', 'CS 04 2W')->first();
        $val = $dv->value;
        unset($val['PEF_ZERO_SOLD_COUPON_PROMO_ID']);
        $dv->value = $val;
        $dv->save();
        // and the page's saved promotion map is empty too
        $row = ChannelTabulatorColumnSetting::query()->where('channel_name', 'ebay1_zero_sold_coupon')->first();
        $vis = $row->visibility;
        $vis['promotions'] = [];
        $row->visibility = $vis;
        $row->save();

        $this->grid['CS 04 2W']['el30'] = 1.0;
        $stats = $this->runJob();

        $this->assertSame(0, $stats['failed'], json_encode($stats['errors']));
        $this->assertNotContains(self::ITEMS['CS 04 2W'], $this->ebay->listings($newId));
        $this->assertCount(3, $this->ebay->listings($newId));
        $this->assertArrayNotHasKey('PEF_ZERO_SOLD_COUPON_CODE', $this->dv('CS 04 2W'));
        $this->assertOtherCampaignsUntouched();
    }

    public function test_an_unreadable_campaign_fails_the_removal_instead_of_pretending_it_is_done(): void
    {
        $this->runJob();
        $this->ebay->failReadsWith = 500;
        $this->grid['CS 04 2W']['el30'] = 1.0;
        $stats = $this->runJob();
        $this->ebay->failReadsWith = null;

        $this->assertSame(1, $stats['failed']);
        $this->assertSame('SAVE05OFF2', $this->dv('CS 04 2W')['PEF_ZERO_SOLD_COUPON_CODE'], 'saved code kept so it is retried');
    }

    // ---------------------------------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function runJob(bool $removalsOnly = false, ?int $max = null): array
    {
        $tabulator = Mockery::mock(EbaySprcDilAutoPushService::class);
        $tabulator->shouldReceive('tabulatorRows')->with('ebay1')->andReturnUsing(fn () => $this->gridRows());

        return (new EbayDilCouponAutoApplyService($tabulator))->run('ebay1', false, null, $max, false, $removalsOnly);
    }

    /**
     * What /ebay-tabulator-view would send for each SKU: its E L30 and INV, and the coupon code saved for it.
     *
     * @return list<array<string, mixed>>
     */
    private function gridRows(): array
    {
        $rows = [];
        foreach ($this->grid as $sku => $g) {
            $itemId = DB::table('ebay_metrics')->where('sku', $sku)->value('item_id');
            $rows[] = [
                '(Child) sku' => $sku,
                'eBay L30' => $g['el30'],
                'INV' => $g['inv'],
                'eBay_item_id' => $itemId,
                'listing_status' => 'ACTIVE',
                'PEF_SALE_PCT' => 0,
                'prmt_pct' => 0,
                'zero_sold_coupon_code' => $this->dv($sku)['PEF_ZERO_SOLD_COUPON_CODE'] ?? null,
            ];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function dv(string $sku): array
    {
        $v = EbayDataView::query()->where('sku', $sku)->first()?->value;

        return is_array($v) ? $v : [];
    }

    private function liveZeroSoldCampaignId(): string
    {
        $ids = [];
        foreach ($this->ebay->campaigns as $id => $c) {
            if (preg_match('/^SAVE05OFF\d*$/', $c['couponConfiguration']['couponCode']) === 1 && $c['promotionStatus'] !== 'ENDED') {
                $ids[] = $id;
            }
        }
        $this->assertCount(1, $ids, 'exactly one live 0-sold campaign expected');

        return $ids[0];
    }

    private function assertOtherCampaignsUntouched(): void
    {
        $this->assertSame('ENDED', $this->ebay->campaigns[self::ENDED_ID]['promotionStatus']);
        $this->assertSame(['236000000001'], $this->ebay->listings(self::ENDED_ID));
        $this->assertSame('RUNNING', $this->ebay->campaigns[self::PEF_ID]['promotionStatus']);
        $this->assertEqualsCanonicalizing([self::ITEMS['CS 04 2W'], '236000000002'], $this->ebay->listings(self::PEF_ID));
        $this->assertSame('RUNNING', $this->ebay->campaigns[self::OTHER_ID]['promotionStatus']);
        $this->assertSame(['236000000003'], $this->ebay->listings(self::OTHER_ID));
        foreach ($this->ebay->calls as $call) {
            if (str_starts_with($call, 'PUT') || str_contains($call, '/pause') || str_contains($call, '/resume')) {
                foreach ([self::ENDED_ID, self::PEF_ID, self::OTHER_ID] as $untouched) {
                    $this->assertStringNotContainsString(rawurlencode($untouched), $call, 'edited a campaign that is not ours: '.$call);
                }
            }
        }
    }

    /** @return list<string> */
    private function mutatingCallsSince(int $offset): array
    {
        return array_values(array_filter(
            array_slice($this->ebay->calls, $offset),
            static fn (string $c) => ! str_starts_with($c, 'GET')
        ));
    }

    private function logText(): string
    {
        return is_file($this->logFile) ? (string) file_get_contents($this->logFile) : '';
    }
}

/**
 * Minimal in-memory eBay Sell Marketing API for coded coupons.
 */
final class FakeEbayCoupons
{
    /** @var array<string, array<string, mixed>> */
    public array $campaigns = [];

    /** @var list<string> "METHOD /path" of every request, in order */
    public array $calls = [];

    /** @var list<string> coupon codes a create request asked for */
    public array $createdCodesTried = [];

    public int $zeroSoldCampaignsCreated = 0;

    public bool $dropAnotherListingOnPut = false;

    public ?int $failReadsWith = null;

    private int $seq = 1716800000000;

    /** @param  list<string>  $listingIds */
    public function addCampaign(string $id, string $name, string $code, string $status, int $pct, array $listingIds): void
    {
        $this->campaigns[$id] = [
            'promotionId' => $id,
            'name' => $name,
            'description' => $pct.'% off with code '.$code,
            'marketplaceId' => 'EBAY_US',
            'promotionStatus' => $status,
            'promotionType' => 'CODED_COUPON',
            'startDate' => '2026-10-31T00:56:56.000Z',
            'endDate' => '2026-11-30T00:56:26.000Z',
            'promotionImageUrl' => 'https://i.ebayimg.com/images/g/test/s-l500.jpg',
            'budget' => ['currency' => 'USD', 'value' => '500'],
            'couponConfiguration' => ['couponCode' => $code, 'couponType' => 'PUBLIC_SINGLE_SELLER_COUPON', 'maxCouponRedemptionPerUser' => 1],
            'discountRules' => [[
                'discountSpecification' => ['minQuantity' => 1],
                'discountBenefit' => ['percentageOffOrder' => (string) $pct],
                'maxDiscountAmount' => ['currency' => 'USD', 'value' => '50'],
                'ruleOrder' => 1,
            ]],
            'inventoryCriterion' => ['inventoryCriterionType' => 'INVENTORY_BY_VALUE', 'listingIds' => array_values($listingIds)],
        ];
    }

    /** @return list<string> */
    public function listings(string $id): array
    {
        return array_values($this->campaigns[$id]['inventoryCriterion']['listingIds'] ?? []);
    }

    public function handle(Request $request)
    {
        $method = strtoupper($request->method());
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $this->calls[] = $method.' '.$path;
        $body = $request->data();

        // GET /promotion (list)
        if ($method === 'GET' && $path === '/sell/marketing/v1/promotion') {
            $list = [];
            foreach ($this->campaigns as $id => $c) {
                $list[] = ['promotionId' => $id, 'name' => $c['name'], 'promotionStatus' => $c['promotionStatus'], 'promotionType' => 'CODED_COUPON'];
            }

            return Http::response(['promotions' => $list, 'total' => count($list)], 200);
        }

        // POST /item_promotion (create)
        if ($method === 'POST' && $path === '/sell/marketing/v1/item_promotion') {
            $code = strtoupper((string) ($body['couponConfiguration']['couponCode'] ?? ''));
            $this->createdCodesTried[] = $code;
            foreach ($this->campaigns as $c) {
                if (strtoupper($c['couponConfiguration']['couponCode']) === $code) {
                    // eBay keeps a code reserved even when the campaign that used it has ENDED.
                    return Http::response(['errors' => [[
                        'errorId' => 345145,
                        'message' => 'The coupon code already exists. Provide a unique coupon code.',
                        'parameters' => [['name' => 'fieldName', 'value' => 'couponCode']],
                    ]]], 400);
                }
            }
            $id = (string) (++$this->seq).'@EBAY_US';
            $pct = (int) ($body['discountRules'][0]['discountBenefit']['percentageOffOrder'] ?? 0);
            $this->addCampaign($id, (string) ($body['name'] ?? ''), $code, 'RUNNING', $pct, array_map('strval', $body['inventoryCriterion']['listingIds'] ?? []));
            if (str_starts_with((string) ($body['name'] ?? ''), 'Dil ')) {
                $this->zeroSoldCampaignsCreated++;
            }

            return Http::response('', 201, ['Location' => 'https://api.ebay.com/sell/marketing/v1/item_promotion/'.$id]);
        }

        // GET /item_promotion/{id}
        if ($method === 'GET' && preg_match('#^/sell/marketing/v1/item_promotion/(.+)$#', $path, $m)) {
            if ($this->failReadsWith !== null) {
                return Http::response(['errors' => [['message' => 'internal error']]], $this->failReadsWith);
            }
            $id = urldecode($m[1]);

            return isset($this->campaigns[$id])
                ? Http::response($this->campaigns[$id], 200)
                : Http::response(['errors' => [['message' => 'not found']]], 404);
        }

        // PUT /item_promotion/{id}: replaces the whole listing list. An ENDED campaign cannot be changed.
        if ($method === 'PUT' && preg_match('#^/sell/marketing/v1/item_promotion/(.+)$#', $path, $m)) {
            $id = urldecode($m[1]);
            if (! isset($this->campaigns[$id])) {
                return Http::response(['errors' => [['message' => 'not found']]], 404);
            }
            if ($this->campaigns[$id]['promotionStatus'] === 'ENDED') {
                return Http::response(['errors' => [['message' => 'You cannot update a promotion that has ended.']]], 400);
            }
            $ids = array_values(array_map('strval', $body['inventoryCriterion']['listingIds'] ?? []));
            if ($this->dropAnotherListingOnPut && count($ids) > 1) {
                array_shift($ids); // a racing writer / eBay loses one more listing
            }
            $this->campaigns[$id]['inventoryCriterion']['listingIds'] = $ids;

            return Http::response('', 204);
        }

        // POST /promotion/{id}/pause | resume. Pausing keeps the campaign's listings.
        if ($method === 'POST' && preg_match('#^/sell/marketing/v1/promotion/(.+)/(pause|resume)$#', $path, $m)) {
            $id = urldecode($m[1]);
            if (! isset($this->campaigns[$id]) || $this->campaigns[$id]['promotionStatus'] === 'ENDED') {
                return Http::response(['errors' => [['message' => 'cannot change an ended promotion']]], 409);
            }
            $this->campaigns[$id]['promotionStatus'] = $m[2] === 'pause' ? 'PAUSED' : 'RUNNING';

            return Http::response('', 204);
        }

        return Http::response(['errors' => [['message' => 'fake eBay: unhandled '.$method.' '.$path]]], 500);
    }
}
