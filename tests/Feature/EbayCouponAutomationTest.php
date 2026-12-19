<?php

namespace Tests\Feature;

use App\Models\ChannelTabulatorColumnSetting;
use App\Models\EbayDataView;
use App\Models\EbayThreeDataView;
use App\Models\EbayTwoDataView;
use App\Services\Ebay1CouponService;
use App\Services\Ebay2ApiService;
use App\Services\EbayApiService;
use App\Services\EbayCouponAutomationService;
use App\Services\EbayCouponSalesProbe;
use App\Services\EbayDilCouponAutoApplyService;
use App\Services\EbaySprcDilAutoPushService;
use App\Services\EbayThreeApiService;
use App\Support\EbayCouponAutomation;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Coupon Automation (strict 0-sold coupon) for eBay 1, 2 and 3: EL30 = 0 enrols, EL30 >= 1 removes, back to 0
 * re-enrols, every other SKU / campaign is left alone, independent of Push on Reload.
 *
 * SAFETY: every table the code touches is a MySQL TEMPORARY table that shadows the real one on this test's own
 * connection, eBay is an in-memory fake (FakeEbayCoupons), and the live-sales probe is mocked. No real row, campaign
 * or order can be read or changed. A real sale cannot be simulated here: these tests prove the LOGIC against a fake
 * eBay, not a live removal on eBay.
 *   vendor/bin/phpunit tests/Feature/EbayCouponAutomationTest.php
 */
class EbayCouponAutomationTest extends TestCase
{
    private const ITEMS = [
        'CS 04 2W' => '236114179281',
        'CS 05 2W WoG' => '236580447608',
        'CS 06 2W' => '235983162568',
        'WF 672 2 PCS' => '236727160860',
    ];

    private const ENDED_ID = '1716000000001@EBAY_US';

    private const OTHER_ID = '1716000000002@EBAY_US';

    private const XMAS_ID = '1716000000099@EBAY_US';

    /** per account: tables, model, API service, 0-sold %, code, and the production-like slabs (above-zero slabs are NOT 0%) */
    private const CHANNELS = [
        'ebay1' => [
            'metrics' => 'ebay_metrics', 'dv' => 'ebay_data_view', 'model' => EbayDataView::class, 'api' => EbayApiService::class, 'pct' => 5, 'code' => 'SAVE05OFF',
            'slabs' => [['min' => 0, 'max' => 0, 'pct' => 5], ['min' => 0.01, 'max' => 5, 'pct' => 5], ['min' => 5, 'max' => 99999, 'pct' => 0]],
        ],
        'ebay2' => [
            'metrics' => 'ebay_2_metrics', 'dv' => 'ebay_two_data_views', 'model' => EbayTwoDataView::class, 'api' => Ebay2ApiService::class, 'pct' => 7, 'code' => 'SAVE07OFF',
            'slabs' => [['min' => 0, 'max' => 0, 'pct' => 7], ['min' => 0.01, 'max' => 5, 'pct' => 5], ['min' => 5, 'max' => 99999, 'pct' => 0]],
        ],
        'ebay3' => [
            'metrics' => 'ebay_3_metrics', 'dv' => 'ebay3_data_view', 'model' => EbayThreeDataView::class, 'api' => EbayThreeApiService::class, 'pct' => 10, 'code' => 'SAVE10OFF',
            'slabs' => [['min' => 0, 'max' => 0, 'pct' => 10], ['min' => 0.01, 'max' => 10, 'pct' => 10], ['min' => 10, 'max' => 99999, 'pct' => 10]],
        ],
    ];

    private string $ch = '';

    /** @var array<string, mixed> */
    private array $cfg = [];

    private FakeEbayCoupons $ebay;

    /** @var array<string, array{el30: float, inv: float, parent: string}> */
    private array $grid = [];

    /** @var array<string, mixed> what the (mocked) live order read returns */
    private array $probeResult = [];

    private string $logFile = '';

    /** @var (\Closure(): string)|null replaces the mocked eBay token call (to simulate a temporary no-answer) */
    private ?\Closure $tokenHook = null;

    /** @return array<string, array{0: string}> */
    public static function accounts(): array
    {
        return ['eBay 1' => ['ebay1'], 'eBay 2' => ['ebay2'], 'eBay 3' => ['ebay3']];
    }

    /** @return array<string, array{0: string, 1: int}> */
    public static function soldAmounts(): array
    {
        $out = [];
        foreach (['ebay1', 'ebay2', 'ebay3'] as $c) {
            foreach ([1, 2, 5, 9, 50] as $v) {
                $out[$c.' EL30 0 -> '.$v] = [$c, $v];
            }
        }

        return $out;
    }

    protected function tearDown(): void
    {
        if ($this->logFile !== '' && is_file($this->logFile)) {
            @unlink($this->logFile);
        }
        Mockery::close();
        parent::tearDown();
    }

    private function boot(string $channel, bool $automationOn = true, bool $pushOnReloadOff = true): void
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
        config(['ebay_coupon_automation.retry_ms' => 0]);

        $this->logFile = sys_get_temp_dir().'/ebay-zero-sold-coupon-test-'.uniqid().'.log';
        config(['logging.channels.ebay_zero_sold_coupon' => ['driver' => 'single', 'path' => $this->logFile, 'level' => 'info']]);
        Log::forgetChannel('ebay_zero_sold_coupon');

        $pct = $this->cfg['pct'];
        $code = $this->cfg['code'];
        $this->ebay = new FakeEbayCoupons();
        $this->ebay->addCampaign(self::ENDED_ID, 'Dil '.$code, $code, 'ENDED', $pct, ['236000000001']); // code reserved by an ENDED campaign
        $this->ebay->addCampaign(self::OTHER_ID, 'Extra 20% off', 'CORE5SAVE09', 'RUNNING', 20, ['236000000003']);
        $this->ebay->addCampaign(self::XMAS_ID, 'KCUBEXMAS26', 'KCUBEXMAS26', 'RUNNING', 15, ['236000000099', self::ITEMS['CS 06 2W']]);
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->ebay->handle($request));

        $api = Mockery::mock($this->cfg['api']);
        $api->shouldReceive('generateBearerToken')->andReturnUsing(function () {
            if ($this->tokenHook !== null) {
                return ($this->tokenHook)();
            }

            return 'fake-token';
        });
        $api->shouldReceive('getItem')->andReturn(['Item' => ['PictureDetails' => ['GalleryURL' => 'https://i.ebayimg.com/images/g/test/s-l500.jpg']]]);
        $this->app->instance($this->cfg['api'], $api);

        foreach (self::ITEMS as $sku => $itemId) {
            DB::table($m)->insert(['sku' => $sku, 'item_id' => $itemId, 'ebay_l30' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $this->cfg['model']::query()->create(['sku' => $sku, 'value' => []]);
            $this->grid[$sku] = ['el30' => 0.0, 'inv' => 30.0, 'parent' => 'FAMILY '.$sku];
        }

        ChannelTabulatorColumnSetting::query()->create([
            'channel_name' => $channel.'_zero_sold_coupon',
            'visibility' => ['enabled' => true, 'slabs' => $this->cfg['slabs'], 'promotions' => [], 'scope' => 'all', 'selected_skus' => []],
            'column_order' => [],
        ]);
        if ($pushOnReloadOff) {
            ChannelTabulatorColumnSetting::query()->create(['channel_name' => $channel.'_page_reload_push', 'visibility' => ['enabled' => false], 'column_order' => []]);
        }
        if ($automationOn) {
            EbayCouponAutomation::set($channel, true);
        }

        $this->probeResult = $this->probe();
    }

    /** @param  array<string, float>  $bySku @param  array<string, float>  $byItem @return array<string, mixed> */
    private function probe(bool $ok = true, array $bySku = [], array $byItem = []): array
    {
        return [
            'ok' => $ok, 'message' => $ok ? null : 'HTTP 500', 'channel' => $this->ch, 'checked_at' => now()->toIso8601String(),
            'days' => 3, 'orders' => count($bySku), 'lines' => count($bySku), 'attempts' => $ok ? 1 : 3, 'by_sku' => $bySku, 'by_item' => $byItem,
        ];
    }

    /** @return array<string, mixed> */
    private function runAutomation(bool $dry = false, bool $removalsOnly = false, bool $reconcile = false): array
    {
        $tabulator = Mockery::mock(EbaySprcDilAutoPushService::class);
        $tabulator->shouldReceive('tabulatorRows')->with($this->ch)->andReturnUsing(fn () => $this->gridRows());
        $probe = Mockery::mock(EbayCouponSalesProbe::class);
        $probe->shouldReceive('recentSales')->with($this->ch)->andReturnUsing(fn () => $this->probeResult);

        return (new EbayCouponAutomationService(new EbayDilCouponAutoApplyService($tabulator), $tabulator, $probe))
            ->run($this->ch, $dry, $removalsOnly, $reconcile);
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
        $ids = [];
        foreach ($this->ebay->campaigns as $id => $c) {
            if (str_starts_with($c['name'], 'Dil ') && $c['promotionStatus'] !== 'ENDED') {
                $ids[] = $id;
            }
        }
        $this->assertCount(1, $ids, 'exactly one live 0-sold campaign expected');

        return $ids[0];
    }

    private function logText(): string
    {
        return is_file($this->logFile) ? (string) file_get_contents($this->logFile) : '';
    }

    /** @return array<string, mixed> */
    private function unrelatedSnapshot(): array
    {
        return [self::ENDED_ID => $this->ebay->campaigns[self::ENDED_ID], self::OTHER_ID => $this->ebay->campaigns[self::OTHER_ID], self::XMAS_ID => $this->ebay->campaigns[self::XMAS_ID]];
    }

    private function enrolEveryone(): array
    {
        $r = $this->runAutomation();
        $this->assertSame('done', $r['status'], json_encode($r['errors']));
        $this->assertSame(4, $r['enrolled'], 'all four 0-sold SKUs enrolled: '.json_encode($r));

        return $r;
    }

    // ---------------------------------------------------------------------------------------------------------
    // 1, 4, 7, 16: sale removes only that SKU, others + unrelated campaigns untouched, per account

    #[DataProvider('accounts')]
    public function test_el30_0_to_1_removes_only_that_sku_and_keeps_every_other_listing(string $channel): void
    {
        $this->boot($channel);
        $this->enrolEveryone();
        $id = $this->liveId();
        $this->assertEqualsCanonicalizing(array_values(self::ITEMS), $this->ebay->listings($id));
        $before = $this->unrelatedSnapshot();

        $this->grid['CS 04 2W']['el30'] = 1.0; // the sale
        $r = $this->runAutomation();

        $this->assertSame('done', $r['status'], json_encode($r['errors']));
        $this->assertSame(1, $r['removed']);
        $this->assertSame(0, $r['failed']);
        $this->assertEqualsCanonicalizing(
            [self::ITEMS['CS 05 2W WoG'], self::ITEMS['CS 06 2W'], self::ITEMS['WF 672 2 PCS']],
            $this->ebay->listings($id),
            'the sold SKU left, the other three stayed'
        );
        $this->assertSame('RUNNING', $this->ebay->campaigns[$id]['promotionStatus']);
        $this->assertArrayNotHasKey('PEF_ZERO_SOLD_COUPON_CODE', array_filter($this->dv('CS 04 2W')), 'saved coupon cleared for the sold SKU');
        $this->assertNotEmpty($this->dv('CS 05 2W WoG')['PEF_ZERO_SOLD_COUPON_CODE'], 'the other SKUs keep their saved coupon');
        $this->assertSame($before, $this->unrelatedSnapshot(), 'ENDED, 20% and KCUBEXMAS26 campaigns are byte-for-byte unchanged');

        $log = $this->logText();
        $this->assertStringContainsString('automation_eligibility_change', $log);
        $this->assertStringContainsString('"el30":1', $log);
        $this->assertStringContainsString('automation_run_summary', $log);
        $this->assertStringNotContainsString('fake-token', $log, 'secrets are never logged');
    }

    // 2, 3: any amount sold removes, even where an above-zero slab offers a coupon (eBay 2: 5%, eBay 3: 10%)

    #[DataProvider('soldAmounts')]
    public function test_el30_0_to_any_higher_value_removes_even_if_a_slab_above_zero_offers_a_coupon(string $channel, int $sold): void
    {
        $this->boot($channel);
        $this->enrolEveryone();
        $id = $this->liveId();

        $this->grid['CS 04 2W']['el30'] = (float) $sold;
        $r = $this->runAutomation();

        $this->assertSame(1, $r['removed'], 'EL30 '.$sold);
        $this->assertNotContains(self::ITEMS['CS 04 2W'], $this->ebay->listings($id), 'never kept or moved because a slab offers a %');
        $this->assertCount(3, $this->ebay->listings($id));
        // and it is not added to any other campaign: the only POST create was the single 0-sold campaign
        $this->assertSame(1, $this->ebay->zeroSoldCampaignsCreated);
    }

    // 5 + 6: last SKU leaving PAUSES (never ends); EL30 back to 0 re-enrols and resumes the same campaign

    #[DataProvider('accounts')]
    public function test_last_sku_pauses_the_campaign_and_it_resumes_when_el30_returns_to_zero(string $channel): void
    {
        $this->boot($channel);
        $this->grid = ['CS 04 2W' => $this->grid['CS 04 2W']]; // a one-SKU account
        $r = $this->runAutomation();
        $this->assertSame(1, $r['enrolled'], json_encode($r['errors']));
        $id = $this->liveId();

        $this->grid['CS 04 2W']['el30'] = 3.0;
        $r = $this->runAutomation();
        $this->assertSame(1, $r['removed'], json_encode($r['errors']));
        $this->assertSame('PAUSED', $this->ebay->campaigns[$id]['promotionStatus'], 'paused, never ended');
        foreach ($this->ebay->calls as $call) {
            $this->assertStringNotContainsString('DELETE', $call);
            $this->assertStringNotContainsString('/end', $call);
        }

        $this->grid['CS 04 2W']['el30'] = 0.0; // 3 -> 0 again
        $r = $this->runAutomation();
        $this->assertSame(1, $r['enrolled'], json_encode($r['errors']));
        $this->assertSame('RUNNING', $this->ebay->campaigns[$id]['promotionStatus'], 'resumed');
        $this->assertSame([self::ITEMS['CS 04 2W']], $this->ebay->listings($id));
        $this->assertSame(1, $this->ebay->zeroSoldCampaignsCreated, 'the same campaign is reused, no new one');
    }

    #[DataProvider('accounts')]
    public function test_el30_1_to_0_re_enrols_while_the_others_stay(string $channel): void
    {
        $this->boot($channel);
        $this->enrolEveryone();
        $id = $this->liveId();
        $this->grid['CS 04 2W']['el30'] = 1.0;
        $this->runAutomation();
        $this->assertCount(3, $this->ebay->listings($id));

        $this->grid['CS 04 2W']['el30'] = 0.0;
        $r = $this->runAutomation();

        $this->assertSame(1, $r['enrolled'], json_encode($r['errors']));
        $this->assertEqualsCanonicalizing(array_values(self::ITEMS), $this->ebay->listings($id));
        $this->assertSame(1, $this->ebay->zeroSoldCampaignsCreated);
        $this->assertNotEmpty($this->dv('CS 04 2W')['PEF_ZERO_SOLD_COUPON_CODE']);
    }

    // 7: accounts are independent

    public function test_accounts_are_independent_a_switched_off_account_is_never_touched(): void
    {
        $this->boot('ebay2'); // only eBay 2 is switched on
        $this->assertFalse(EbayCouponAutomation::isEnabled('ebay1'));
        $this->assertFalse(EbayCouponAutomation::isEnabled('ebay3'));

        foreach (['ebay1', 'ebay3'] as $other) {
            $this->ch = $other;
            $this->cfg = self::CHANNELS[$other];
            $r = $this->runAutomation();
            $this->assertSame('skipped', $r['status']);
            $this->assertSame('automation_off', $r['skipped_reason']);
        }
        $this->assertSame([], $this->ebay->calls, 'no eBay call at all for the OFF accounts');

        $this->ch = 'ebay2';
        $this->cfg = self::CHANNELS['ebay2'];
        $r = $this->runAutomation();
        $this->assertSame(4, $r['enrolled'], json_encode($r['errors']));
    }

    public function test_the_switch_command_changes_one_account_only_and_refuses_all(): void
    {
        $this->boot('ebay1', automationOn: false);
        $this->assertSame(1, Artisan::call('ebay:coupon-automation', ['channel' => 'all', '--enable' => true]), 'never all accounts at once');
        $this->assertFalse(EbayCouponAutomation::isEnabled('ebay1'));
        $this->assertSame(0, Artisan::call('ebay:coupon-automation', ['channel' => 'ebay2', '--enable' => true]));
        $this->assertTrue(EbayCouponAutomation::isEnabled('ebay2'));
        $this->assertFalse(EbayCouponAutomation::isEnabled('ebay1'));
        $this->assertFalse(EbayCouponAutomation::isEnabled('ebay3'));
        $this->assertSame([], $this->ebay->calls, 'switching sends nothing to eBay');
    }

    // 8: ON works while Push on Reload is OFF

    #[DataProvider('accounts')]
    public function test_automation_on_works_while_push_on_reload_is_off(string $channel): void
    {
        $this->boot($channel, automationOn: true, pushOnReloadOff: true);
        $this->assertFalse((bool) ChannelTabulatorColumnSetting::query()->where('channel_name', $channel.'_page_reload_push')->value('visibility')['enabled']);

        $r = $this->runAutomation();

        $this->assertSame(4, $r['enrolled'], json_encode($r['errors']));
        $this->assertCount(4, $this->ebay->listings($this->liveId()));
    }

    // 9: OFF prevents every write (and every read)

    #[DataProvider('accounts')]
    public function test_automation_off_prevents_all_coupon_writes(string $channel): void
    {
        $this->boot($channel, automationOn: false);
        $this->grid['CS 04 2W']['el30'] = 5.0;

        $r = $this->runAutomation();

        $this->assertSame('skipped', $r['status']);
        $this->assertSame('automation_off', $r['skipped_reason']);
        $this->assertSame([], $this->ebay->calls);
        $this->assertSame([], $this->dv('CS 05 2W WoG'));

        EbayCouponAutomation::set($channel, false); // an explicit OFF row behaves the same
        $this->assertSame('automation_off', $this->runAutomation()['skipped_reason']);
        $this->assertSame([], $this->ebay->calls);
    }

    public function test_the_existing_coupon_switch_is_still_respected(): void
    {
        $this->boot('ebay1');
        $row = ChannelTabulatorColumnSetting::query()->where('channel_name', 'ebay1_zero_sold_coupon')->first();
        $v = $row->visibility;
        $v['enabled'] = false;
        $row->update(['visibility' => $v]);

        $r = $this->runAutomation();

        $this->assertSame('coupon_switch_off', $r['skipped_reason']);
        $this->assertSame([], $this->ebay->calls);
    }

    public function test_the_legacy_slab_job_steps_aside_for_an_account_on_automation(): void
    {
        $this->boot('ebay3');

        Artisan::call('ebay:dil-coupon-auto-apply', ['channel' => 'ebay3']);

        $this->assertStringContainsString('Coupon Automation is ON', Artisan::output());
        $this->assertSame([], $this->ebay->calls, 'the slab job sent nothing');
    }

    // 10: no price push / PRMT, structurally and at runtime

    #[DataProvider('accounts')]
    public function test_coupon_automation_never_triggers_price_pushes_or_prmt(string $channel): void
    {
        $this->boot($channel);
        $this->enrolEveryone();
        $this->grid['CS 04 2W']['el30'] = 2.0;
        $this->runAutomation();

        foreach ($this->ebay->calls as $call) {
            $this->assertMatchesRegularExpression('#^(GET|POST|PUT) /sell/marketing/v1/#', $call, 'only Sell Marketing coupon calls: '.$call);
        }
        $this->assertStringNotContainsString('price', strtolower($this->logText().' '.implode(' ', $this->ebay->calls)));

        $src = '';
        foreach (['app/Services/EbayCouponAutomationService.php', 'app/Console/Commands/EbayCouponAutomationCommand.php', 'app/Support/EbayCouponAutomation.php', 'app/Services/EbayCouponSalesProbe.php'] as $f) {
            foreach (token_get_all((string) file_get_contents(base_path($f))) as $tok) {
                // code only: comments may (and do) explain that Push on Reload is NOT used
                if (is_array($tok) && ! in_array($tok[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    $src .= $tok[1];
                }
            }
        }
        foreach (['EbayPushBluePrices', 'PrmtAutoApply', 'DilPrmt', 'isPageReloadPushEnabled', 'page_reload_push', 'ebay:push-blue', 'Artisan::call'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $src, 'coupon automation must not reference '.$forbidden);
        }
    }

    // 11: stale data blocks ADDITIONS (removals still run)

    #[DataProvider('accounts')]
    public function test_a_failed_live_sales_read_blocks_additions_but_not_removals(string $channel): void
    {
        $this->boot($channel);
        $this->grid['WF 672 2 PCS']['el30'] = 4.0; // not enrolled at first
        $r = $this->runAutomation();
        $this->assertSame(3, $r['enrolled'], json_encode($r['errors']));
        $id = $this->liveId();

        $this->grid['CS 04 2W']['el30'] = 1.0;      // sold: must leave
        $this->grid['WF 672 2 PCS']['el30'] = 0.0;  // looks like 0 sold again: but sales data cannot be trusted
        $this->probeResult = $this->probe(false);
        $r = $this->runAutomation();

        $this->assertTrue($r['stale_metrics']);
        $this->assertFalse($r['sales_probe_ok']);
        $this->assertSame(1, $r['removed'], 'removal still processed');
        $this->assertSame(0, $r['enrolled'], 'nothing added on unverifiable data');
        $this->assertSame(1, $r['blocked_stale']);
        $this->assertNotContains(self::ITEMS['WF 672 2 PCS'], $this->ebay->listings($id));
        $this->assertNotContains(self::ITEMS['CS 04 2W'], $this->ebay->listings($id));
        $this->assertStringContainsString('stale_sales_data', $this->logText());
    }

    #[DataProvider('accounts')]
    public function test_old_page_metrics_block_additions(string $channel): void
    {
        $this->boot($channel);
        DB::table($this->cfg['metrics'])->update(['updated_at' => now()->subHours(60)]);

        $r = $this->runAutomation();

        $this->assertTrue($r['stale_metrics']);
        $this->assertGreaterThan(36, $r['base_age_hours']);
        $this->assertSame(0, $r['enrolled']);
        $this->assertSame(4, $r['blocked_stale']);
        $this->assertSame(4, $r['pending_retries'], 'reported as pending, not as done');
        $this->assertNotContains('POST /sell/marketing/v1/item_promotion', $this->ebay->calls);
    }

    #[DataProvider('accounts')]
    public function test_a_sale_seen_in_live_orders_removes_the_sku_before_the_page_el30_refreshes(string $channel): void
    {
        $this->boot($channel);
        $this->enrolEveryone();
        $id = $this->liveId();

        // Page E L30 still says 0 (daily/3x-day refresh), but the live order read already shows a sale.
        $this->probeResult = $this->probe(true, ['CS 04 2W' => 1.0]);
        $r = $this->runAutomation();

        $this->assertSame(1, $r['removed']);
        $this->assertNotContains(self::ITEMS['CS 04 2W'], $this->ebay->listings($id));
        $this->assertCount(3, $this->ebay->listings($id));
        $this->assertStringContainsString('"el30_live_sales":1', $this->logText());
    }

    // 12: API read failures retry and never report success

    #[DataProvider('accounts')]
    public function test_api_read_failures_are_reported_never_as_success_and_nothing_is_lost(string $channel): void
    {
        $this->boot($channel);
        $this->enrolEveryone();
        $id = $this->liveId();
        $listed = $this->ebay->listings($id);
        $this->grid['CS 04 2W']['el30'] = 1.0;

        $this->ebay->failReadsWith = 500;
        $r = $this->runAutomation();

        $this->assertSame('done_with_errors', $r['status']);
        $this->assertSame(0, $r['removed']);
        $this->assertGreaterThanOrEqual(1, $r['failed']);
        $this->assertGreaterThanOrEqual(1, $r['api_failures']);
        $this->assertSame($listed, $this->ebay->listings($id), 'campaign untouched after a failed read');
        $this->assertNotEmpty($this->dv('CS 04 2W')['PEF_ZERO_SOLD_COUPON_CODE'], 'state kept so the removal is retried');
        $this->assertGreaterThanOrEqual(1, $r['pending_retries']);

        $this->ebay->failReadsWith = null; // eBay is back: the next run removes it (removals are never put on a cooldown)
        $r = $this->runAutomation();
        $this->assertSame('done', $r['status'], json_encode($r['errors']));
        $this->assertSame(1, $r['removed']);
        $this->assertNotContains(self::ITEMS['CS 04 2W'], $this->ebay->listings($id));
    }

    public function test_a_temporary_no_answer_is_retried_inside_the_run_and_then_succeeds(): void
    {
        $this->boot('ebay2');
        $this->enrolEveryone();
        $id = $this->liveId();
        $this->grid['CS 04 2W']['el30'] = 1.0;

        // token call 1 = live campaign read; calls 2 and 3 (the first two removal attempts) get no answer; call 4 works
        $n = 0;
        $this->tokenHook = function () use (&$n) {
            $n++;
            if ($n === 2 || $n === 3) {
                throw new \RuntimeException('connection reset');
            }

            return 'fake-token';
        };
        $r = $this->runAutomation();

        $this->assertSame(2, $r['retries']);
        $this->assertSame(1, $r['removed'], json_encode($r['errors']));
        $this->assertSame(0, $r['failed']);
        $this->assertNotContains(self::ITEMS['CS 04 2W'], $this->ebay->listings($id));
        $this->assertStringContainsString('automation_retry', $this->logText());
    }

    public function test_a_removal_that_would_drop_another_sku_is_reported_as_failed(): void
    {
        $this->boot('ebay3');
        $this->enrolEveryone();
        $this->grid['CS 04 2W']['el30'] = 1.0;
        $this->ebay->dropAnotherListingOnPut = true; // eBay / a racing writer loses one more listing

        $r = $this->runAutomation();

        $this->assertSame(0, $r['removed'], 'never reported as a clean removal');
        $this->assertGreaterThanOrEqual(1, $r['failed']);
        $this->assertSame('done_with_errors', $r['status']);
        $this->assertStringContainsString('dropped', strtolower($this->logText().json_encode($r['errors'])));
    }

    // 13: concurrent jobs

    #[DataProvider('accounts')]
    public function test_a_second_job_for_the_same_account_is_skipped_while_one_is_running(string $channel): void
    {
        $this->boot($channel);
        $held = Cache::lock('ebay-coupon-automation-run-'.$channel, 120);
        $this->assertTrue($held->get());

        $r = $this->runAutomation();

        $this->assertSame('skipped', $r['status']);
        $this->assertSame('locked', $r['skipped_reason']);
        $this->assertSame([], $this->ebay->calls, 'the second job wrote and read nothing');

        $held->release();
        $this->assertSame(4, $this->runAutomation()['enrolled'], 'runs fine once the first job is done');
    }

    public function test_the_lock_is_per_account_so_accounts_can_run_side_by_side(): void
    {
        $this->boot('ebay2');
        $held = Cache::lock('ebay-coupon-automation-run-ebay1', 120);
        $this->assertTrue($held->get());

        $r = $this->runAutomation(); // ebay2 is not blocked by ebay1's lock

        $this->assertSame(4, $r['enrolled'], json_encode($r['errors']));
        $held->release();
    }

    public function test_running_twice_is_idempotent(): void
    {
        $this->boot('ebay1');
        $this->enrolEveryone();
        $calls = count($this->ebay->calls);
        $id = $this->liveId();
        $listing = $this->ebay->listings($id);

        $r = $this->runAutomation();

        $this->assertSame(0, $r['enrolled'] + $r['removed'] + $r['failed']);
        $this->assertSame(4, $r['in_sync']);
        $this->assertSame($listing, $this->ebay->listings($id));
        $this->assertNotContains('PUT /sell/marketing/v1/item_promotion/'.$id, array_slice($this->ebay->calls, $calls), 'no write when already in sync');
    }

    // 14: orphans

    public function test_orphans_are_detected_but_an_ineligible_one_is_not_removed_without_the_reconcile_flag(): void
    {
        $this->boot('ebay2');
        $code = $this->cfg['code'];
        // production situation: a RUNNING 0-sold campaign lists SKUs that have NO saved coupon code
        $this->ebay->campaigns[self::ENDED_ID]['promotionStatus'] = 'ENDED';
        $this->ebay->addCampaign('1716900000003@EBAY_US', 'Dil '.$code.'9', $code.'9', 'RUNNING', 7, [self::ITEMS['CS 04 2W'], self::ITEMS['CS 05 2W WoG'], '236000000021']);
        $this->grid['CS 04 2W']['el30'] = 3.0; // sold, still sitting on the campaign: an ineligible orphan
        unset($this->grid['CS 06 2W'], $this->grid['WF 672 2 PCS']); // keep this test about the two orphans only
        $before = $this->ebay->campaigns['1716900000003@EBAY_US'];

        $r = $this->runAutomation();

        $this->assertSame(2, $r['orphans']);
        $actions = array_column($r['orphan_list'], 'action_needed', 'sku');
        $this->assertSame('remove', $actions['CS 04 2W']);
        $this->assertSame('adopt', $actions['CS 05 2W WoG']);
        $this->assertSame(0, $r['orphans_removed']);
        $this->assertContains(self::ITEMS['CS 04 2W'], $this->ebay->listings('1716900000003@EBAY_US'), 'NOT removed without --reconcile-orphans');
        $this->assertSame(1, $r['orphans_adopted'], 'the eligible orphan only got its saved state (no eBay write)');
        $this->assertNotEmpty($this->dv('CS 05 2W WoG')['PEF_ZERO_SOLD_COUPON_CODE']);
        $this->assertStringContainsString('orphan_detected', $this->logText());
        $this->assertNotContains('PUT /sell/marketing/v1/item_promotion/1716900000003@EBAY_US', $this->ebay->calls);
        $this->assertSame($before['inventoryCriterion'], $this->ebay->campaigns['1716900000003@EBAY_US']['inventoryCriterion']);
    }

    public function test_reconcile_orphans_removes_only_the_verified_ineligible_listing(): void
    {
        $this->boot('ebay2');
        $code = $this->cfg['code'];
        $this->ebay->addCampaign('1716900000003@EBAY_US', 'Dil '.$code.'9', $code.'9', 'RUNNING', 7, [self::ITEMS['CS 04 2W'], self::ITEMS['CS 05 2W WoG'], '236000000021']);
        $this->grid['CS 04 2W']['el30'] = 3.0;
        unset($this->grid['CS 06 2W'], $this->grid['WF 672 2 PCS']);
        $before = $this->unrelatedSnapshot();

        $r = $this->runAutomation(reconcile: true);

        $this->assertSame(1, $r['orphans_removed'], json_encode($r['errors']));
        $this->assertEqualsCanonicalizing(
            [self::ITEMS['CS 05 2W WoG'], '236000000021'],
            $this->ebay->listings('1716900000003@EBAY_US'),
            'only the sold SKU left; the other SKU and the foreign listing stayed'
        );
        $this->assertSame($before, $this->unrelatedSnapshot());
    }

    public function test_a_listing_on_an_unrelated_campaign_is_never_treated_as_an_orphan(): void
    {
        $this->boot('ebay1');
        // CS 06 2W is on the KCUBEXMAS26 campaign (booted that way). It is not a 0-sold campaign: never an orphan.
        $this->grid['CS 06 2W']['el30'] = 8.0;

        $r = $this->runAutomation(reconcile: true);

        $this->assertSame(0, $r['orphans']);
        $this->assertContains(self::ITEMS['CS 06 2W'], $this->ebay->listings(self::XMAS_ID));
        $this->assertNotContains('PUT /sell/marketing/v1/item_promotion/'.self::XMAS_ID, $this->ebay->calls);
    }

    public function test_orphan_detection_is_skipped_not_guessed_when_live_campaigns_cannot_be_read(): void
    {
        $this->boot('ebay3');
        $this->ebay->failReadsWith = 500;

        $r = $this->runAutomation(reconcile: true);

        $this->assertSame(0, $r['orphans_removed']);
        $this->assertNotSame('done', $r['status']);
        $this->assertStringContainsString('live_campaigns_unreadable', $this->logText());
        foreach ($this->ebay->calls as $call) {
            $this->assertStringStartsNotWith('PUT', $call, 'no write after an unreadable campaign');
        }
    }

    // 15: reserved code renewal still works through the automation

    #[DataProvider('accounts')]
    public function test_a_reserved_code_is_renewed_through_the_automation(string $channel): void
    {
        $this->boot($channel);

        $r = $this->runAutomation();

        $this->assertSame(4, $r['enrolled'], json_encode($r['errors']));
        $this->assertSame([$this->cfg['code'], $this->cfg['code'].'2'], $this->ebay->createdCodesTried, 'base code reserved by the ENDED campaign, so the renewal code was used');
        $this->assertSame('ENDED', $this->ebay->campaigns[self::ENDED_ID]['promotionStatus'], 'the ended campaign is never edited');
        $id = $this->liveId();
        $this->assertSame((string) $this->cfg['pct'], $this->ebay->campaigns[$id]['discountRules'][0]['discountBenefit']['percentageOffOrder'], 'this account\'s % (eBay 1: 5, eBay 2: 7, eBay 3: 10)');
        $this->assertSame([], $this->listingsOfUnrelated());
    }

    /** @return list<string> */
    private function listingsOfUnrelated(): array
    {
        return array_values(array_intersect($this->ebay->listings(self::OTHER_ID), array_values(self::ITEMS)));
    }

    // strictness: inventory / PRMT / scope / dry run / removals-only / max

    public function test_a_sku_without_inventory_gets_no_coupon_and_a_prmt_sku_is_not_stacked(): void
    {
        $this->boot('ebay1');
        $this->grid['CS 04 2W']['inv'] = 0.0;
        $rows = $this->gridRows();
        $rows[1]['PEF_SALE_PCT'] = 10; // CS 05 2W WoG is on a 10% PRMT sale
        $this->grid['CS 05 2W WoG']['_prmt'] = 10;

        // PRMT sale for CS 05: rebuild the rows with it
        $tabulator = Mockery::mock(EbaySprcDilAutoPushService::class);
        $tabulator->shouldReceive('tabulatorRows')->andReturn($rows);
        $probe = Mockery::mock(EbayCouponSalesProbe::class);
        $probe->shouldReceive('recentSales')->andReturn($this->probeResult);
        $r = (new EbayCouponAutomationService(new EbayDilCouponAutoApplyService($tabulator), $tabulator, $probe))->run('ebay1');

        $this->assertSame(2, $r['enrolled'], 'CS 06 2W and WF 672 only');
        $this->assertSame(1, $r['skipped_prmt']);
        $listed = $this->ebay->listings($this->liveId());
        $this->assertNotContains(self::ITEMS['CS 04 2W'], $listed);
        $this->assertNotContains(self::ITEMS['CS 05 2W WoG'], $listed);
    }

    public function test_the_selected_scope_is_preserved(): void
    {
        $this->boot('ebay1');
        $row = ChannelTabulatorColumnSetting::query()->where('channel_name', 'ebay1_zero_sold_coupon')->first();
        $v = $row->visibility;
        $v['scope'] = 'selected';
        $v['selected_skus'] = ['CS 04 2W'];
        $row->update(['visibility' => $v]);

        $r = $this->runAutomation();

        $this->assertSame(1, $r['enrolled'], json_encode($r['errors']));
        $this->assertSame([self::ITEMS['CS 04 2W']], $this->ebay->listings($this->liveId()), 'never widened to all SKUs');
    }

    public function test_ebay2_decides_per_family(): void
    {
        $this->boot('ebay2');
        $this->grid['CS 04 2W']['parent'] = 'FAM A';
        $this->grid['CS 05 2W WoG']['parent'] = 'FAM A';
        $this->grid['CS 05 2W WoG']['el30'] = 2.0; // one sibling sold: the whole family is no longer 0-sold

        $r = $this->runAutomation();

        $listed = $this->ebay->listings($this->liveId());
        $this->assertNotContains(self::ITEMS['CS 04 2W'], $listed);
        $this->assertNotContains(self::ITEMS['CS 05 2W WoG'], $listed);
        $this->assertContains(self::ITEMS['CS 06 2W'], $listed);
        $this->assertSame(2, $r['enrolled'], json_encode($r['errors']));
    }

    public function test_dry_run_changes_nothing_and_works_while_the_switch_is_off(): void
    {
        $this->boot('ebay3', automationOn: false);

        $r = $this->runAutomation(dry: true);

        $this->assertTrue($r['dry_run']);
        $this->assertCount(4, $r['planned']);
        $this->assertSame('enrol', $r['planned'][0]['action']);
        foreach ($this->ebay->calls as $call) {
            $this->assertStringStartsWith('GET', $call, 'a dry run only reads');
        }
        $this->assertSame([], $this->dv('CS 04 2W'));
        $this->assertNull(Cache::get('ebay-coupon-automation:last-run:ebay3'), 'a dry run is not recorded as a scheduled run');
    }

    public function test_removals_only_never_adds_and_removes_first(): void
    {
        $this->boot('ebay1');
        $this->grid['WF 672 2 PCS']['el30'] = 3.0;
        $this->runAutomation(); // 3 enrolled
        $id = $this->liveId();
        $this->grid['CS 04 2W']['el30'] = 1.0;
        $this->grid['WF 672 2 PCS']['el30'] = 0.0; // would be added

        $r = $this->runAutomation(removalsOnly: true);

        $this->assertSame(1, $r['removed']);
        $this->assertSame(0, $r['enrolled']);
        $this->assertNotContains(self::ITEMS['WF 672 2 PCS'], $this->ebay->listings($id));
    }

    public function test_removals_run_before_additions_in_one_run(): void
    {
        $this->boot('ebay1');
        $this->grid['WF 672 2 PCS']['el30'] = 3.0;
        $this->runAutomation();
        $id = $this->liveId();
        $this->grid['CS 04 2W']['el30'] = 1.0;
        $this->grid['WF 672 2 PCS']['el30'] = 0.0;
        $mark = count($this->ebay->calls);

        $r = $this->runAutomation();

        $this->assertSame(1, $r['removed']);
        $this->assertSame(1, $r['enrolled']);
        $puts = array_values(array_filter(array_slice($this->ebay->calls, $mark), fn ($c) => str_starts_with($c, 'PUT ')));
        $this->assertCount(2, $puts);
        $this->assertEqualsCanonicalizing([self::ITEMS['CS 05 2W WoG'], self::ITEMS['CS 06 2W'], self::ITEMS['WF 672 2 PCS']], $this->ebay->listings($id));
    }

    public function test_the_run_summary_reports_the_required_counts_and_the_cache_keeps_the_last_run(): void
    {
        $this->boot('ebay1');
        $this->enrolEveryone();
        $this->grid['CS 04 2W']['el30'] = 1.0;

        $r = $this->runAutomation();

        foreach (['eligible', 'enrolled', 'removed', 'in_sync', 'stale_metrics', 'orphans', 'api_failures', 'pending_retries', 'sales_checked_at', 'started_at', 'finished_at'] as $key) {
            $this->assertArrayHasKey($key, $r);
        }
        $this->assertSame(3, $r['eligible']);
        $this->assertSame(3, $r['in_sync']);
        $last = Cache::get('ebay-coupon-automation:last-run:ebay1');
        $this->assertSame('done', $last['status']);
        $this->assertSame(1, $last['removed']);
        $this->assertStringContainsString('"prev_el30":0', $this->logText());
    }

    public function test_the_automation_switch_endpoints_change_only_that_accounts_switch(): void
    {
        $this->boot('ebay1', automationOn: false);
        $this->withoutMiddleware();

        $this->postJson('/ebay2-coupon-automation', ['enabled' => true])->assertOk()->assertJson(['channel' => 'ebay2', 'enabled' => true]);

        $this->assertTrue(EbayCouponAutomation::isEnabled('ebay2'));
        $this->assertFalse(EbayCouponAutomation::isEnabled('ebay1'));
        $this->assertFalse(EbayCouponAutomation::isEnabled('ebay3'));
        $this->assertSame([], $this->ebay->calls, 'toggling sends nothing to eBay');
        $this->getJson('/ebay-coupon-automation')->assertOk()->assertJson(['channel' => 'ebay1', 'enabled' => false]);
    }

    #[DataProvider('accounts')]
    public function test_the_modal_renders_the_automation_switch_for_each_account(string $channel): void
    {
        $html = '';
        foreach (['button', 'modal', 'column', 'script'] as $part) {
            $html .= view('partials.ebay-zero-sold-coupon', ['ebayZeroSoldChannel' => $channel, 'ebayZeroSoldPart' => $part])->render();
        }

        $url = $channel === 'ebay1' ? '/ebay-coupon-automation' : '/'.$channel.'-coupon-automation';
        $this->assertStringContainsString($channel.'-zero-sold-coupon-auto-switch', $html);
        $this->assertStringContainsString('"'.str_replace('/', '\/', $url).'"', $html);
        $this->assertStringContainsString('state.automation', $html);
    }

    public function test_the_page_settings_endpoint_reports_the_automation_flag_so_the_page_stops_pushing(): void
    {
        $this->boot('ebay3');
        $this->withoutMiddleware();

        $this->getJson('/ebay3-zero-sold-coupon')->assertOk()->assertJson(['automation' => true, 'enabled' => true]);

        EbayCouponAutomation::set('ebay3', false);
        $this->getJson('/ebay3-zero-sold-coupon')->assertOk()->assertJson(['automation' => false]);
        $this->assertSame([], $this->ebay->calls);
    }
}
