<?php

namespace Tests\Feature;

use App\Services\Ebay1CouponService;
use App\Services\Ebay2ApiService;
use App\Services\EbayApiService;
use App\Services\EbayThreeApiService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * "Running coupons" section of the EL30 Dil % Coupons modal: which SKUs have a 0-sold coupon RUNNING on eBay 1 / 2 / 3.
 * It is a read-only list; this test also proves it never writes to eBay. Fake eBay, throwaway tables.
 *
 * SAFETY: the metrics table is a MySQL TEMPORARY table that shadows the real one on this test's own connection.
 *   vendor/bin/phpunit tests/Feature/EbayZeroSoldCouponRunningListTest.php
 */
class EbayZeroSoldCouponRunningListTest extends TestCase
{
    private const CHANNELS = [
        'ebay1' => ['metrics' => 'ebay_metrics', 'api' => EbayApiService::class],
        'ebay2' => ['metrics' => 'ebay_2_metrics', 'api' => Ebay2ApiService::class],
        'ebay3' => ['metrics' => 'ebay_3_metrics', 'api' => EbayThreeApiService::class],
    ];

    private FakeEbayCoupons $ebay;

    /** @return array<string, array{0: string}> */
    public static function accounts(): array
    {
        return ['eBay 1' => ['ebay1'], 'eBay 2' => ['ebay2'], 'eBay 3' => ['ebay3']];
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function boot(string $channel): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || ! app()->environment('testing')) {
            $this->markTestSkipped('Needs MySQL and APP_ENV=testing.');
        }
        $cfg = self::CHANNELS[$channel];
        $m = $cfg['metrics'];
        DB::statement('DROP TEMPORARY TABLE IF EXISTS `'.$m.'`');
        DB::statement('CREATE TEMPORARY TABLE `'.$m.'` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `item_id` VARCHAR(191) NULL, `sku` VARCHAR(191) NULL,
            `ebay_l30` INT NOT NULL DEFAULT 0, `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL)');
        $this->assertSame(0, DB::table($m)->count(), $m.' must start empty');
        Cache::flush();

        foreach ([['CS 04 2W', '236114179281'], ['CS 05 2W WoG', '236580447608'], ['VAR A', '236000000100'], ['VAR B', '236000000100']] as [$sku, $item]) {
            DB::table($m)->insert(['sku' => $sku, 'item_id' => $item, 'ebay_l30' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->ebay = new FakeEbayCoupons();
        // a RUNNING 0-sold campaign (two listings, one of them has two variation SKUs, one has no SKU in the metrics table)
        $this->ebay->addCampaign('1716900000001@EBAY_US', 'Dil SAVE05OFF', 'SAVE05OFF', 'RUNNING', 5, ['236114179281', '236000000100', '299999999999']);
        // a 0-sold campaign that is only PAUSED, one that ENDED, and the account's own unrelated running coupon
        $this->ebay->addCampaign('1716900000002@EBAY_US', 'Dil SAVE07OFF', 'SAVE07OFF', 'PAUSED', 7, ['236580447608']);
        $this->ebay->addCampaign('1716900000003@EBAY_US', 'Dil SAVE05OFF', 'SAVE05OFF', 'ENDED', 5, ['236580447608']);
        $this->ebay->addCampaign('1716900000004@EBAY_US', 'Extra 20% off', 'CORE5SAVE09', 'RUNNING', 20, ['236580447608']);
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->ebay->handle($request));

        $api = Mockery::mock($cfg['api']);
        $api->shouldReceive('generateBearerToken')->andReturn('fake-token');
        $this->app->instance($cfg['api'], $api);
    }

    /** @return list<string> */
    private function writes(): array
    {
        return array_values(array_filter($this->ebay->calls, static fn (string $c): bool => ! str_starts_with($c, 'GET ')));
    }

    #[DataProvider('accounts')]
    public function test_lists_only_running_zero_sold_coupons_with_skus_and_ebay_links(string $channel): void
    {
        $this->boot($channel);

        $res = Ebay1CouponService::for($channel)->runningZeroSoldCoupons();

        $this->assertTrue($res['ok']);
        $this->assertSame($channel, $res['channel']);
        $this->assertCount(1, $res['campaigns'], 'paused / ended / unrelated coupons must not be listed');
        $c = $res['campaigns'][0];
        $this->assertSame('SAVE05OFF', $c['code']);
        $this->assertSame(5, $c['pct']);
        $this->assertSame(3, $c['listings']);
        $this->assertSame(3, $c['skus'], 'CS 04 2W + the two variation SKUs');

        $byItem = [];
        foreach ($c['items'] as $it) {
            $byItem[$it['item_id']] = $it;
        }
        $this->assertSame(['CS 04 2W'], $byItem['236114179281']['skus']);
        $this->assertSame('https://www.ebay.com/itm/236114179281', $byItem['236114179281']['url']);
        $this->assertSame(['VAR A', 'VAR B'], $byItem['236000000100']['skus']);
        $this->assertSame([], $byItem['299999999999']['skus'], 'listing without a known SKU is still shown (with its link)');
        $this->assertSame([], $this->writes(), 'the list is read-only: no POST / PUT to eBay');
    }

    #[DataProvider('accounts')]
    public function test_result_is_cached_and_refresh_reads_ebay_again(string $channel): void
    {
        $this->boot($channel);
        $svc = Ebay1CouponService::for($channel);

        $svc->runningZeroSoldCoupons();
        $callsAfterFirst = count($this->ebay->calls);
        $svc->runningZeroSoldCoupons();
        $this->assertCount($callsAfterFirst, $this->ebay->calls, 'second call comes from the cache');

        $this->ebay->campaigns['1716900000001@EBAY_US']['promotionStatus'] = 'PAUSED';
        $this->assertCount(1, $svc->runningZeroSoldCoupons()['campaigns'], 'still the cached answer');
        $this->assertCount(0, $svc->runningZeroSoldCoupons(true)['campaigns'], 'refresh sees the paused campaign');
        $this->assertSame([], $this->writes());
    }

    #[DataProvider('accounts')]
    public function test_unreadable_ebay_is_reported_as_an_error_not_as_no_coupons_and_is_not_cached(string $channel): void
    {
        $this->boot($channel);
        $svc = Ebay1CouponService::for($channel);

        $this->ebay->failReadsWith = 500;
        $res = $svc->runningZeroSoldCoupons();
        $this->assertSame([], $res['campaigns']);
        $this->assertNotEmpty($res['warnings'], 'a campaign that could not be read is reported');

        $this->ebay->failReadsWith = null;
        $this->assertCount(1, $svc->runningZeroSoldCoupons()['campaigns'], 'a failed read was not cached');
        $this->assertSame([], $this->writes());
    }

    public function test_endpoint_returns_one_account_and_rejects_unknown_channels(): void
    {
        $this->boot('ebay2');

        $ok = $this->withoutMiddleware()->getJson('/ebay-zero-sold-coupon/running?channel=ebay2');
        $ok->assertOk()->assertJsonPath('ok', true)->assertJsonPath('channel', 'ebay2')->assertJsonPath('campaigns.0.code', 'SAVE05OFF');
        $this->assertNotEmpty($ok->json('generated_at'));

        $this->withoutMiddleware()->getJson('/ebay-zero-sold-coupon/running?channel=amazon')->assertStatus(422);
        $this->assertSame([], $this->writes());
    }
}
