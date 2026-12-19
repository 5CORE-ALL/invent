<?php

namespace Tests\Feature;

use App\Models\ChannelTabulatorColumnSetting;
use App\Models\EbayThreeDataView;
use App\Models\EbayTwoDataView;
use App\Services\Ebay2ApiService;
use App\Services\Ebay1CouponService;
use App\Services\EbayDilCouponAutoApplyService;
use App\Services\EbaySprcDilAutoPushService;
use App\Services\EbayThreeApiService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The 0-sold coupon on eBay 2 and eBay 3: same renewal and removal scenarios as the eBay 1 test, but through each
 * account's own tables (metrics + data view), API service and saved setting row. Fake eBay, throwaway tables.
 *
 * SAFETY: like the eBay 1 test, every table the code touches is a MySQL TEMPORARY table that shadows the real one
 * on this test's own connection. No real row can be read, changed or deleted.
 *   vendor/bin/phpunit tests/Feature/EbayZeroSoldCouponOtherAccountsTest.php
 */
class EbayZeroSoldCouponOtherAccountsTest extends TestCase
{
    private const ITEMS = [
        'CS 04 2W' => '236114179281',
        'CS 05 2W WoG' => '236580447608',
        'CS 06 2W' => '235983162568',
        'WF 672 2 PCS' => '236727160860',
    ];

    private const ENDED_ID = '1716000000001@EBAY_US';

    private const OTHER_ID = '1716000000002@EBAY_US';

    /** per account: its tables, model, API service, and the 0-0 slab % (eBay 3 uses a different % to prove it is not hard-coded) */
    private const CHANNELS = [
        'ebay2' => ['metrics' => 'ebay_2_metrics', 'dv' => 'ebay_two_data_views', 'model' => EbayTwoDataView::class, 'api' => Ebay2ApiService::class, 'pct' => 5, 'code' => 'SAVE05OFF'],
        'ebay3' => ['metrics' => 'ebay_3_metrics', 'dv' => 'ebay3_data_view', 'model' => EbayThreeDataView::class, 'api' => EbayThreeApiService::class, 'pct' => 10, 'code' => 'SAVE10OFF'],
    ];

    private string $ch = '';

    /** @var array<string, mixed> */
    private array $cfg = [];

    private FakeEbayCoupons $ebay;

    /** @var array<string, array{el30: float, inv: float, parent: string}> */
    private array $grid = [];

    private string $logFile = '';

    /** @return array<string, array{0: string}> */
    public static function accounts(): array
    {
        return ['eBay 2' => ['ebay2'], 'eBay 3' => ['ebay3']];
    }

    protected function tearDown(): void
    {
        if ($this->logFile !== '' && is_file($this->logFile)) {
            @unlink($this->logFile);
        }
        Mockery::close();
        parent::tearDown();
    }

    /** Build a fake eBay account + throwaway tables for one channel. */
    private function boot(string $channel, bool $withRunningCampaign = false): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || ! app()->environment('testing')) {
            $this->markTestSkipped('Needs MySQL and APP_ENV=testing.');
        }
        $this->ch = $channel;
        $this->cfg = self::CHANNELS[$channel];
        $m = $this->cfg['metrics'];
        $dv = $this->cfg['dv'];

        foreach (['channel_tabulator_column_settings', $m, $dv] as $table) {
            DB::statement('DROP TEMPORARY TABLE IF EXISTS `'.$table.'`');
        }
        DB::statement('CREATE TEMPORARY TABLE `channel_tabulator_column_settings` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `channel_name` VARCHAR(191) NOT NULL,
            `visibility` JSON NULL, `column_order` JSON NULL, `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL)');
        DB::statement('CREATE TEMPORARY TABLE `'.$m.'` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `item_id` VARCHAR(191) NULL, `sku` VARCHAR(191) NULL,
            `ebay_l30` INT NOT NULL DEFAULT 0, `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL)');
        DB::statement('CREATE TEMPORARY TABLE `'.$dv.'` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `sku` VARCHAR(191) NULL,
            `value` JSON NULL, `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL)');
        foreach (['channel_tabulator_column_settings', $m, $dv] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table.' must start empty');
        }
        Cache::flush();

        $this->logFile = sys_get_temp_dir().'/ebay-zero-sold-coupon-test-'.uniqid().'.log';
        config(['logging.channels.ebay_zero_sold_coupon' => ['driver' => 'single', 'path' => $this->logFile, 'level' => 'info']]);
        Log::forgetChannel('ebay_zero_sold_coupon');

        $pct = $this->cfg['pct'];
        $code = $this->cfg['code'];
        $this->ebay = new FakeEbayCoupons();
        // The code is held by an ENDED campaign, as on production.
        $this->ebay->addCampaign(self::ENDED_ID, 'Dil '.$code, $code, 'ENDED', $pct, ['236000000001']);
        $this->ebay->addCampaign(self::OTHER_ID, 'Extra 20% off', 'CORE5SAVE09', 'RUNNING', 20, ['236000000003']);
        if ($withRunningCampaign) {
            // eBay 2 on production today: a RUNNING 0-sold campaign (same code) that already lists other SKUs.
            $this->ebay->addCampaign('1716900000003@EBAY_US', 'Dil '.$code, $code, 'RUNNING', $pct, ['236000000021', '236000000022', '236000000023']);
        }
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->ebay->handle($request));

        $api = Mockery::mock($this->cfg['api']);
        $api->shouldReceive('generateBearerToken')->andReturn('fake-token');
        $api->shouldReceive('getItem')->andReturn(['Item' => ['PictureDetails' => ['GalleryURL' => 'https://i.ebayimg.com/images/g/test/s-l500.jpg']]]);
        $this->app->instance($this->cfg['api'], $api);

        foreach (self::ITEMS as $sku => $itemId) {
            DB::table($m)->insert(['sku' => $sku, 'item_id' => $itemId, 'ebay_l30' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $this->cfg['model']::query()->create(['sku' => $sku, 'value' => []]);
            $this->grid[$sku] = ['el30' => 0.0, 'inv' => 30.0, 'parent' => 'FAMILY '.$sku]; // one SKU per family unless a test says otherwise
        }

        ChannelTabulatorColumnSetting::query()->create([
            'channel_name' => $channel.'_zero_sold_coupon',
            'visibility' => [
                'enabled' => true,
                'slabs' => [['min' => 0, 'max' => 0, 'pct' => $pct], ['min' => 0.01, 'max' => 99999, 'pct' => 0]],
                'promotions' => [],
                'scope' => 'all',
                'selected_skus' => [],
            ],
            'column_order' => [],
        ]);
    }

    // ---------------------------------------------------------------------------------------------------------

    #[DataProvider('accounts')]
    public function test_enrolment_renews_the_code_when_it_is_reserved_and_saves_state_in_this_accounts_tables(string $channel): void
    {
        $this->boot($channel);
        $pct = $this->cfg['pct'];

        $result = Ebay1CouponService::for($channel)->syncZeroSoldCoupons([['sku' => 'CS 04 2W', 'on' => true]], $pct, self::ENDED_ID);

        $this->assertTrue($result['success'], json_encode($result));
        $this->assertSame($this->cfg['code'].'2', $result['coupon_code']);
        $this->assertSame([$this->cfg['code'], $this->cfg['code'].'2'], $this->ebay->createdCodesTried, 'tried the base code first, then the renewal');
        $id = $this->liveId();
        $this->assertSame([self::ITEMS['CS 04 2W']], $this->ebay->listings($id));
        $this->assertSame((string) $pct, $this->ebay->campaigns[$id]['discountRules'][0]['discountBenefit']['percentageOffOrder']);
        $this->assertSame('RUNNING', $this->ebay->campaigns[$id]['promotionStatus']);

        // Saved in THIS account's data-view table (not eBay 1's), with this account's code.
        $v = $this->dv('CS 04 2W');
        $this->assertSame($this->cfg['code'].'2', $v['PEF_ZERO_SOLD_COUPON_CODE']);
        $this->assertSame($id, $v['PEF_ZERO_SOLD_COUPON_PROMO_ID']);
        $this->assertSame($this->cfg['dv'], (new $this->cfg['model'])->getTable());

        // The ended campaign and the unrelated campaign were never edited.
        $this->assertSame('ENDED', $this->ebay->campaigns[self::ENDED_ID]['promotionStatus']);
        $this->assertSame(['236000000001'], $this->ebay->listings(self::ENDED_ID));
        $this->assertSame(['236000000003'], $this->ebay->listings(self::OTHER_ID));
        $this->assertStringContainsString('"channel":"'.$channel.'"', $this->logText());
        $this->assertStringContainsString('code_reserved_by_ended_campaign', $this->logText());
    }

    #[DataProvider('accounts')]
    public function test_a_sku_that_sells_leaves_the_coupon_and_the_other_skus_stay(string $channel): void
    {
        $this->boot($channel);
        $this->runJob();
        $id = $this->liveId();
        $this->assertEqualsCanonicalizing(array_values(self::ITEMS), $this->ebay->listings($id));

        $this->grid['CS 04 2W']['el30'] = 1.0; // the fake sale
        $before = count($this->ebay->calls);
        $stats = $this->runJob();

        $this->assertSame(1, $stats['wanted_off']);
        $this->assertSame(0, $stats['failed'], json_encode($stats['errors']));
        $this->assertEqualsCanonicalizing(
            [self::ITEMS['CS 05 2W WoG'], self::ITEMS['CS 06 2W'], self::ITEMS['WF 672 2 PCS']],
            $this->ebay->listings($id)
        );
        $this->assertSame('RUNNING', $this->ebay->campaigns[$id]['promotionStatus']);
        $this->assertArrayNotHasKey('PEF_ZERO_SOLD_COUPON_CODE', $this->dv('CS 04 2W'));
        foreach (['CS 05 2W WoG', 'CS 06 2W', 'WF 672 2 PCS'] as $sku) {
            $this->assertSame($this->cfg['code'].'2', $this->dv($sku)['PEF_ZERO_SOLD_COUPON_CODE'], $sku);
        }
        $mutations = array_values(array_filter(array_slice($this->ebay->calls, $before), static fn ($c) => ! str_starts_with($c, 'GET')));
        $this->assertSame(['PUT /sell/marketing/v1/item_promotion/'.rawurlencode($id)], $mutations);
        $this->assertSame('ENDED', $this->ebay->campaigns[self::ENDED_ID]['promotionStatus']);
        $this->assertSame(['236000000003'], $this->ebay->listings(self::OTHER_ID));
        $log = $this->logText();
        $this->assertStringContainsString('SKU sold: EL30 went from 0 to 1', $log);
        $this->assertStringContainsString('"channel":"'.$channel.'"', $log);
        $this->assertStringContainsString('removal_done', $log);
        $this->assertStringContainsString('"others_kept":3', $log);

        // ...and it comes back when it returns to 0 sold.
        $this->grid['CS 04 2W']['el30'] = 0.0;
        $this->runJob();
        $this->assertEqualsCanonicalizing(array_values(self::ITEMS), $this->ebay->listings($id));
        $this->assertSame(1, $this->ebay->zeroSoldCampaignsCreated);
    }

    #[DataProvider('accounts')]
    public function test_the_sales_update_pass_only_removes_never_adds(string $channel): void
    {
        $this->boot($channel);
        $this->grid = array_intersect_key($this->grid, ['CS 05 2W WoG' => 1, 'CS 06 2W' => 1, 'WF 672 2 PCS' => 1]);
        $this->runJob();
        $id = $this->liveId();

        // CS 04 2W is a new 0-sold SKU and CS 06 2W has just sold: the removals-only pass handles only the sale.
        $this->grid['CS 04 2W'] = ['el30' => 0.0, 'inv' => 30.0, 'parent' => 'FAMILY CS 04 2W'];
        $this->grid['CS 06 2W']['el30'] = 3.0;
        $stats = $this->runJob(true);

        $this->assertSame(0, $stats['wanted_on']);
        $this->assertSame(1, $stats['wanted_off']);
        $this->assertNotContains(self::ITEMS['CS 04 2W'], $this->ebay->listings($id), 'a removals-only pass must not enrol');
        $this->assertNotContains(self::ITEMS['CS 06 2W'], $this->ebay->listings($id));

        $this->assertSame(1, $this->runJob()['wanted_on'], 'the regular pass then enrols the new 0-sold SKU');
        $this->assertContains(self::ITEMS['CS 04 2W'], $this->ebay->listings($id));
    }

    #[DataProvider('accounts')]
    public function test_an_existing_running_campaign_keeps_its_other_listings_when_skus_join_and_leave(string $channel): void
    {
        // Production eBay 2 today: SAVE05OFF is RUNNING with 50 listings the app does not track. Never drop them.
        $this->boot($channel, true);
        $foreign = ['236000000021', '236000000022', '236000000023'];
        $existing = '1716900000003@EBAY_US';

        $stats = $this->runJob();
        $this->assertSame(0, $stats['failed'], json_encode($stats['errors']));
        $this->assertSame(0, $this->ebay->zeroSoldCampaignsCreated, 'joins the running campaign, no new campaign');
        $this->assertEqualsCanonicalizing(array_merge($foreign, array_values(self::ITEMS)), $this->ebay->listings($existing));
        $this->assertSame('RUNNING', $this->ebay->campaigns[$existing]['promotionStatus']);

        $this->grid['CS 04 2W']['el30'] = 2.0;
        $stats = $this->runJob();
        $this->assertSame(0, $stats['failed'], json_encode($stats['errors']));
        $this->assertEqualsCanonicalizing(
            array_merge($foreign, [self::ITEMS['CS 05 2W WoG'], self::ITEMS['CS 06 2W'], self::ITEMS['WF 672 2 PCS']]),
            $this->ebay->listings($existing)
        );
        $this->assertSame('RUNNING', $this->ebay->campaigns[$existing]['promotionStatus']);
        $this->assertSame('ENDED', $this->ebay->campaigns[self::ENDED_ID]['promotionStatus']);
        $this->assertStringNotContainsString('removal_dropped_other_skus', $this->logText());
    }

    public function test_ebay2_decides_per_parent_so_one_child_selling_takes_the_whole_family_off(): void
    {
        // EXISTING eBay 2 rule (the page's familyMap): E L30 and INV are summed per parent. Documented here, unchanged.
        $this->boot('ebay2');
        foreach (['CS 04 2W', 'CS 05 2W WoG'] as $sku) {
            $this->grid[$sku]['parent'] = 'FAMILY 04 CS';
        }
        $this->runJob();
        $id = $this->liveId();
        $this->assertCount(4, $this->ebay->listings($id));

        $this->grid['CS 04 2W']['el30'] = 1.0; // only one child sells
        $stats = $this->runJob();

        $this->assertSame(2, $stats['wanted_off'], 'both children of the family leave');
        $this->assertEqualsCanonicalizing([self::ITEMS['CS 06 2W'], self::ITEMS['WF 672 2 PCS']], $this->ebay->listings($id));
    }

    public function test_ebay3_decides_per_sku_so_a_sibling_stays_when_one_child_sells(): void
    {
        $this->boot('ebay3');
        foreach (['CS 04 2W', 'CS 05 2W WoG'] as $sku) {
            $this->grid[$sku]['parent'] = 'FAMILY 04 CS';
        }
        $this->runJob();
        $id = $this->liveId();

        $this->grid['CS 04 2W']['el30'] = 1.0;
        $stats = $this->runJob();

        $this->assertSame(1, $stats['wanted_off'], 'only the SKU that sold leaves');
        $this->assertContains(self::ITEMS['CS 05 2W WoG'], $this->ebay->listings($id));
        $this->assertNotContains(self::ITEMS['CS 04 2W'], $this->ebay->listings($id));
    }

    public function test_ebay2_with_the_production_slabs_a_sale_moves_the_sku_from_the_7_to_the_5_percent_coupon_and_never_touches_the_other_listings(): void
    {
        // eBay 2 as saved on production: 0 sold = 7%, 0.01-5% sold = 5%, above that no coupon. A running 5% campaign
        // already lists other SKUs the app does not track.
        $this->boot('ebay2', true); // running 5% campaign (SAVE05OFF) with 3 foreign listings
        $five = '1716900000003@EBAY_US';
        $foreign = ['236000000021', '236000000022', '236000000023'];
        $this->ebay->addCampaign('1716000000009@EBAY_US', 'Dil SAVE07OFF', 'SAVE07OFF', 'ENDED', 7, ['236000000009']); // 7% code reserved
        $this->setSlabs([
            ['min' => 0, 'max' => 0, 'pct' => 7], ['min' => 0.01, 'max' => 5, 'pct' => 5], ['min' => 5, 'max' => 10, 'pct' => 0],
            ['min' => 10, 'max' => 20, 'pct' => 0], ['min' => 20, 'max' => 100, 'pct' => 0], ['min' => 100, 'max' => 9999, 'pct' => 0],
        ]);

        $stats = $this->runJob();
        $this->assertSame(0, $stats['failed'], json_encode($stats['errors']));
        $seven = $this->liveIdByCode('/^SAVE07OFF\d*$/');
        $this->assertEqualsCanonicalizing(array_values(self::ITEMS), $this->ebay->listings($seven));
        $this->assertEqualsCanonicalizing($foreign, $this->ebay->listings($five));

        // CS 04 2W sells 1 of 30 (3.3% sell-through): the 5% slab. It must LEAVE the 7% campaign and JOIN the 5% one.
        $this->grid['CS 04 2W']['el30'] = 1.0;
        $stats = $this->runJob();
        $this->assertSame(0, $stats['failed'], json_encode($stats['errors']));
        $this->assertNotContains(self::ITEMS['CS 04 2W'], $this->ebay->listings($seven));
        $this->assertEqualsCanonicalizing(
            [self::ITEMS['CS 05 2W WoG'], self::ITEMS['CS 06 2W'], self::ITEMS['WF 672 2 PCS']],
            $this->ebay->listings($seven)
        );
        $this->assertEqualsCanonicalizing(array_merge($foreign, [self::ITEMS['CS 04 2W']]), $this->ebay->listings($five));
        $this->assertSame('RUNNING', $this->ebay->campaigns[$seven]['promotionStatus']);
        $this->assertSame('RUNNING', $this->ebay->campaigns[$five]['promotionStatus']);
        $this->assertStringContainsString('SAVE05OFF', $this->dv('CS 04 2W')['PEF_ZERO_SOLD_COUPON_CODE']);

        // It sells a lot (20% sell-through): no coupon at all, and the foreign listings are still all there.
        $this->grid['CS 04 2W']['el30'] = 6.0;
        $stats = $this->runJob();
        $this->assertSame(0, $stats['failed'], json_encode($stats['errors']));
        $this->assertEqualsCanonicalizing($foreign, $this->ebay->listings($five));
        $this->assertArrayNotHasKey('PEF_ZERO_SOLD_COUPON_CODE', $this->dv('CS 04 2W'));
        $this->assertSame('RUNNING', $this->ebay->campaigns[$five]['promotionStatus']);
        $this->assertStringNotContainsString('removal_dropped_other_skus', $this->logText());
    }

    public function test_ebay3_with_the_production_slabs_every_slab_is_10_percent_so_a_sale_does_not_remove_the_sku(): void
    {
        // eBay 3 as saved on production: all six slabs are 10%. The automation does exactly what the slabs say.
        $this->boot('ebay3');
        $this->setSlabs([
            ['min' => 0, 'max' => 0, 'pct' => 10], ['min' => 0.01, 'max' => 10, 'pct' => 10], ['min' => 10, 'max' => 25, 'pct' => 10],
            ['min' => 25, 'max' => 50, 'pct' => 10], ['min' => 50, 'max' => 100, 'pct' => 10], ['min' => 100, 'max' => 9999, 'pct' => 10],
        ]);
        $this->runJob();
        $id = $this->liveId();

        $this->grid['CS 04 2W']['el30'] = 2.0;
        $stats = $this->runJob();

        $this->assertSame(0, $stats['wanted_off'], 'with all-10% slabs nothing is removed when a SKU sells');
        $this->assertContains(self::ITEMS['CS 04 2W'], $this->ebay->listings($id));
    }

    // ---------------------------------------------------------------------------------------------------------

    /** @param  list<array{min:float|int,max:float|int,pct:int}>  $slabs */
    private function setSlabs(array $slabs): void
    {
        $row = ChannelTabulatorColumnSetting::query()->where('channel_name', $this->ch.'_zero_sold_coupon')->firstOrFail();
        $v = $row->visibility;
        $v['slabs'] = $slabs;
        $row->visibility = $v;
        $row->save();
    }

    private function liveIdByCode(string $regex): string
    {
        $ids = [];
        foreach ($this->ebay->campaigns as $id => $c) {
            if (str_starts_with($c['name'], 'Dil ') && $c['promotionStatus'] !== 'ENDED' && preg_match($regex, $c['couponConfiguration']['couponCode']) === 1) {
                $ids[] = $id;
            }
        }
        $this->assertCount(1, $ids, 'one live campaign for '.$regex);

        return $ids[0];
    }

    /** @return array<string, mixed> */
    private function runJob(bool $removalsOnly = false): array
    {
        $tabulator = Mockery::mock(EbaySprcDilAutoPushService::class);
        $tabulator->shouldReceive('tabulatorRows')->with($this->ch)->andReturnUsing(fn () => $this->gridRows());

        return (new EbayDilCouponAutoApplyService($tabulator))->run($this->ch, false, null, null, false, $removalsOnly);
    }

    /** @return list<array<string, mixed>> */
    private function gridRows(): array
    {
        $rows = [];
        foreach ($this->grid as $sku => $g) {
            $rows[] = [
                '(Child) sku' => $sku,
                'Parent' => $g['parent'],
                'eBay L30' => $g['el30'],
                'INV' => $g['inv'],
                'eBay_item_id' => DB::table($this->cfg['metrics'])->where('sku', $sku)->value('item_id'),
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
        $v = $this->cfg['model']::query()->where('sku', $sku)->first()?->value;

        return is_array($v) ? $v : [];
    }

    private function liveId(): string
    {
        $re = '/^'.preg_replace('/\d+/', '\d+', substr($this->cfg['code'], 0, 6)).'OFF\d*$/';
        $ids = [];
        foreach ($this->ebay->campaigns as $id => $c) {
            if (str_starts_with($c['name'], 'Dil ') && $c['promotionStatus'] !== 'ENDED' && preg_match($re, $c['couponConfiguration']['couponCode']) === 1) {
                $ids[] = $id;
            }
        }
        $this->assertCount(1, $ids, 'exactly one live 0-sold campaign expected: '.json_encode(array_map(fn ($c) => [$c['name'], $c['couponConfiguration']['couponCode'], $c['promotionStatus']], $this->ebay->campaigns)));

        return $ids[0];
    }

    private function logText(): string
    {
        return is_file($this->logFile) ? (string) file_get_contents($this->logFile) : '';
    }
}
