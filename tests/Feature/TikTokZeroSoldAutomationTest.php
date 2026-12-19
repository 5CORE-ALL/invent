<?php

namespace Tests\Feature;

use App\Services\TikTokPromotionApiService;
use App\Services\TikTokZeroSoldAutomationService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * TikTok 0 Sold Automation: TT L30 = 0 and INV > 0 enrols a SKU in the "Zero sold" activity, TT L30 >= 1 or INV 0
 * removes it, other activities are never touched, and nothing is added when the live sales read fails or the stored
 * orders are stale.
 *
 * SAFETY: no database table and no network is used. TikTok is an in-memory fake (FakeTikTokPromotions), the pricing
 * rows, product ids and the live order read are injected. These tests prove the LOGIC against a fake TikTok, not a
 * live change on TikTok.
 *   vendor/bin/phpunit tests/Feature/TikTokZeroSoldAutomationTest.php
 */
class TikTokZeroSoldAutomationTest extends TestCase
{
    private FakeTikTokPromotions $tt;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'tiktok_zero_sold_automation.discount_pct' => 5,
            'tiktok_zero_sold_automation.max_per_run' => 300,
            'tiktok_zero_sold_automation.max_order_data_age_hours' => 36,
            'tiktok_zero_sold_automation.skip_below_cost' => true,
            'tiktok_zero_sold_automation.write_attempts' => 1,
        ]);
        $this->tt = new FakeTikTokPromotions();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $o
     */
    private function service(array $rows, array $o = []): TikTokZeroSoldAutomationService
    {
        return new class('tiktok2', $this->tt, $rows, $o) extends TikTokZeroSoldAutomationService
        {
            public function __construct(string $channel, private FakeTikTokPromotions $fake, private array $rows, private array $o)
            {
                parent::__construct($channel);
            }

            protected function api(): TikTokPromotionApiService
            {
                return $this->fake;
            }

            protected function settings(): array
            {
                return [
                    'enabled' => $this->o['enabled'] ?? true,
                    'pct' => $this->o['pct'] ?? 5,
                    'scope' => ! empty($this->o['selected']) ? 'selected' : 'all',
                    'selected_skus' => $this->o['selected'] ?? [],
                ];
            }

            protected function persistSnapshot(string $kind, array $data): void
            {
            }

            protected function snapshotAgeMinutes(): ?float
            {
                return array_key_exists('snapAge', $this->o) ? $this->o['snapAge'] : 5.0;
            }

            protected function recordHistory(int $eligible, int $on): void
            {
                $GLOBALS['tt_zs_history'][] = [$eligible, $on];
            }

            protected function loadRows(): array
            {
                return $this->rows;
            }

            protected function productMap(array $keys): array
            {
                $out = [];
                foreach ($keys as $k) {
                    if (in_array($k, $this->o['unlisted'] ?? [], true)) {
                        continue;
                    }
                    $out[$k] = ['product_id' => 'P-'.$k, 'sku_id' => 'S-'.$k, 'stock' => $this->o['stock'][$k] ?? 10];
                }

                return $out;
            }

            protected function orderDataAgeHours(): ?float
            {
                return array_key_exists('age', $this->o) ? $this->o['age'] : 2.0;
            }

            protected function recentSales(): array
            {
                return $this->o['sales'] ?? ['ok' => true, 'orders' => 5, 'message' => 'OK', 'by_sku' => [], 'by_sku_id' => []];
            }
        };
    }

    /** @return array<string, mixed> */
    private static function row(string $sku, float $l30 = 0, float $inv = 10, float $price = 100, float $lp = 0): array
    {
        return ['sku' => $sku, 'inv' => $inv, 'price' => $price, 'tt_l30' => $l30, 'lp' => $lp, 'ship' => 0.0];
    }

    public function test_zero_sold_sku_is_enrolled_at_the_configured_percent_in_a_new_zero_sold_activity(): void
    {
        $stats = $this->service([self::row('A'), self::row('B', 3)])->run();

        $this->assertSame('ok', $stats['status']);
        $this->assertSame(1, $stats['enrolled']);
        $this->assertSame(['S-A' => 5.0], $this->tt->skusInOurs());
        $this->assertStringStartsWith('Zero sold', $this->tt->createdTitles[0]);
        $this->assertSame(1, $stats['in_sync']);   // B sold, not enrolled: nothing to do
    }

    public function test_sold_sku_is_removed_and_back_to_zero_is_enrolled_again(): void
    {
        $this->tt->seedOurs(['S-A' => 5.0, 'S-B' => 5.0]);

        $stats = $this->service([self::row('A', 1), self::row('B', 0)])->run();
        $this->assertSame(1, $stats['removed']);
        $this->assertSame(['S-B' => 5.0], $this->tt->skusInOurs());

        $stats = $this->service([self::row('A', 0), self::row('B', 0)])->run();
        $this->assertSame(1, $stats['enrolled']);
        $this->assertEqualsCanonicalizing(['S-A' => 5.0, 'S-B' => 5.0], $this->tt->skusInOurs());
    }

    public function test_a_sale_seen_only_by_the_live_read_removes_the_sku_and_blocks_enrolment(): void
    {
        $this->tt->seedOurs(['S-A' => 5.0]);
        $sales = ['ok' => true, 'orders' => 9, 'message' => 'OK', 'by_sku' => ['A' => 2], 'by_sku_id' => ['S-C' => 1]];

        $stats = $this->service([self::row('A', 0), self::row('C', 0)], ['sales' => $sales])->run();

        $this->assertSame(1, $stats['removed']);      // A: stored L30 is 0 but it sold today
        $this->assertSame(0, $stats['enrolled']);     // C: sold today, matched by sku id
        $this->assertSame([], $this->tt->skusInOurs());
    }

    public function test_zero_inventory_is_removed_and_never_enrolled(): void
    {
        $this->tt->seedOurs(['S-A' => 5.0]);

        $stats = $this->service([self::row('A', 0, 0), self::row('B', 0, 0)])->run();

        $this->assertSame(1, $stats['removed']);
        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame([], $this->tt->skusInOurs());
    }

    public function test_other_activities_are_never_touched_and_their_skus_are_not_added(): void
    {
        $this->tt->seedOther('Manual spring sale', ['S-A' => 20.0, 'S-X' => 20.0]);

        $stats = $this->service([self::row('A'), self::row('B', 4), self::row('X', 4)])->run();

        $this->assertSame(1, $stats['skipped_other_promo']);   // A is in someone else's activity
        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame([], $this->tt->removeCalls);          // X sold but is not ours: left alone
        $this->assertSame(['S-A' => 20.0, 'S-X' => 20.0], $this->tt->skusInOther('Manual spring sale'));
    }

    public function test_dry_run_and_switch_off_send_nothing(): void
    {
        $this->tt->seedOurs(['S-B' => 5.0]);
        $rows = [self::row('A'), self::row('B', 2)];

        $dry = $this->service($rows)->run(true);
        $this->assertSame(1, $dry['to_enrol']);
        $this->assertSame(1, $dry['to_remove']);
        $this->assertSame(0, $dry['enrolled'] + $dry['removed']);

        $off = $this->service($rows, ['enabled' => false])->run();
        $this->assertSame('skipped', $off['status']);

        $this->assertSame([], $this->tt->writes, 'no write may reach TikTok');
    }

    public function test_switch_off_refreshes_only_the_page_snapshot_when_it_is_missing_or_old(): void
    {
        $this->tt->seedOurs(['S-B' => 5.0]);
        $key = TikTokZeroSoldAutomationService::membersCacheKey('tiktok2');

        $fresh = $this->service([self::row('A'), self::row('B', 2)], ['enabled' => false, 'snapAge' => 10.0])->run();
        $this->assertSame('skipped', $fresh['status']);
        $this->assertNull(Cache::get($key), 'a fresh snapshot is not read again');

        $old = $this->service([self::row('A'), self::row('B', 2)], ['enabled' => false, 'snapAge' => null])->run();
        $this->assertSame('skipped', $old['status']);
        $this->assertSame(['B' => 5.0], Cache::get($key)['items']);
        $this->assertSame([], $this->tt->writes, 'OFF never writes to TikTok');
    }

    public function test_additions_are_blocked_when_the_live_read_fails_but_removals_still_run(): void
    {
        $this->tt->seedOurs(['S-B' => 5.0]);
        $sales = ['ok' => false, 'orders' => 0, 'message' => 'live order read failed: timeout', 'by_sku' => [], 'by_sku_id' => []];

        $stats = $this->service([self::row('A'), self::row('B', 2)], ['sales' => $sales])->run();

        $this->assertSame(1, $stats['removed']);
        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame(1, $stats['deferred']);
        $this->assertStringContainsString('timeout', (string) $stats['additions_blocked']);
        $this->assertSame([], $this->tt->createdTitles, 'no activity is created while additions are blocked');
    }

    public function test_additions_are_blocked_when_stored_orders_are_stale_or_missing(): void
    {
        $stale = $this->service([self::row('A')], ['age' => 60.0])->run();
        $none = $this->service([self::row('A')], ['age' => null])->run();

        $this->assertSame(0, $stale['enrolled'] + $none['enrolled']);
        $this->assertStringContainsString('60h old', (string) $stale['additions_blocked']);
        $this->assertSame('no stored order data', $none['additions_blocked']);
        $this->assertSame([], $this->tt->writes);
    }

    public function test_removals_only_never_adds(): void
    {
        $this->tt->seedOurs(['S-B' => 5.0]);

        $stats = $this->service([self::row('A'), self::row('B', 2)])->run(false, true);

        $this->assertSame(1, $stats['removed']);
        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame([], $this->tt->skusInOurs());
    }

    public function test_below_cost_out_of_stock_unlisted_and_unpriced_skus_are_skipped(): void
    {
        $rows = [
            self::row('COST', 0, 10, 100, 99),    // 95 < 99
            self::row('STOCK'),
            self::row('GONE'),
            self::row('NOPRICE', 0, 10, 0),
            self::row('OK', 0, 10, 100, 50),
        ];

        $stats = $this->service($rows, ['stock' => ['STOCK' => 0], 'unlisted' => ['GONE']])->run();

        $this->assertSame(1, $stats['enrolled']);
        $this->assertSame(['S-OK' => 5.0], $this->tt->skusInOurs());
        $this->assertSame(1, $stats['skipped_below_cost']);
        $this->assertSame(1, $stats['skipped_no_stock']);
        $this->assertSame(1, $stats['skipped_no_listing']);
        $this->assertSame(1, $stats['skipped_no_price']);
    }

    public function test_a_changed_percent_updates_the_enrolled_sku_and_a_second_run_is_a_no_op(): void
    {
        $this->tt->seedOurs(['S-A' => 10.0]);

        $first = $this->service([self::row('A')])->run();
        $this->assertSame(1, $first['enrolled']);
        $this->assertSame(['S-A' => 5.0], $this->tt->skusInOurs());

        $this->tt->writes = [];
        $second = $this->service([self::row('A')])->run();
        $this->assertSame(0, $second['enrolled'] + $second['removed']);
        $this->assertSame([], $this->tt->writes);
    }

    public function test_cap_defers_the_rest_and_removals_go_first(): void
    {
        $this->tt->seedOurs(['S-OLD' => 5.0]);
        $rows = [self::row('OLD', 1), self::row('A'), self::row('B'), self::row('C')];

        $stats = $this->service($rows)->run(false, false, 2);

        $this->assertSame(1, $stats['removed']);
        $this->assertSame(1, $stats['enrolled']);
        $this->assertSame(2, $stats['deferred']);
    }

    public function test_a_failed_add_is_reported_and_paused_not_retried_every_run(): void
    {
        $this->tt->failSetWith = 'rate limit';

        $first = $this->service([self::row('A')])->run();
        $this->assertSame('failed', $first['status']);
        $this->assertSame(1, $first['failed']);

        $this->tt->failSetWith = null;
        $second = $this->service([self::row('A')])->run();
        $this->assertSame(0, $second['enrolled']);
        $this->assertSame(1, $second['skipped_cooldown']);
    }

    public function test_the_page_snapshot_follows_every_change_and_a_dry_run_only_refreshes_it(): void
    {
        $key = TikTokZeroSoldAutomationService::membersCacheKey('tiktok2');
        $this->tt->seedOurs(['S-B' => 5.0]);

        $this->service([self::row('A'), self::row('B')])->run(true);
        $this->assertSame(['B' => 5.0], Cache::get($key)['items'], 'a dry run shows what TikTok has now, nothing planned');

        $this->service([self::row('A'), self::row('B', 2)])->run();
        $this->assertSame(['A' => 5.0], Cache::get($key)['items']);
        $this->assertNotNull(Cache::get($key)['activity_id']);
    }

    public function test_selected_scope_only_enrols_the_chosen_skus_and_removes_the_others(): void
    {
        $this->tt->seedOurs(['S-C' => 5.0]);

        $stats = $this->service([self::row('A'), self::row('B'), self::row('C')], ['selected' => ['a']])->run();

        $this->assertSame(['S-A' => 5.0], $this->tt->skusInOurs());   // B not chosen, C was on it and is now out of scope
        $this->assertSame(1, $stats['enrolled']);
        $this->assertSame(1, $stats['removed']);
        $this->assertSame('selected', $stats['scope']);
    }

    public function test_the_percent_comes_from_the_saved_setting(): void
    {
        $this->tt->seedOurs(['S-A' => 5.0]);

        $this->service([self::row('A'), self::row('B')], ['pct' => 12])->run();

        $this->assertEqualsCanonicalizing(['S-A' => 12.0, 'S-B' => 12.0], $this->tt->skusInOurs());
    }

    public function test_a_real_run_records_the_daily_history_point_and_a_dry_run_does_not(): void
    {
        $GLOBALS['tt_zs_history'] = [];

        $this->service([self::row('A'), self::row('B', 2)])->run(true);
        $this->assertSame([], $GLOBALS['tt_zs_history']);

        $this->service([self::row('A'), self::row('B', 2)])->run();
        $this->assertSame([[1, 1]], $GLOBALS['tt_zs_history']);   // 0-sold SKUs with stock, SKUs on the discount
    }

    public function test_a_tiktok_read_failure_aborts_the_run_before_any_write(): void
    {
        $this->tt->failSearch = true;

        $stats = $this->service([self::row('A')])->run();

        $this->assertSame('failed', $stats['status']);
        $this->assertSame([], $this->tt->writes);
    }
}

/** In-memory stand-in for the TikTok promotion API: activities with SKUs, every write recorded. */
class FakeTikTokPromotions extends TikTokPromotionApiService
{
    /** @var array<string, array{title: string, skus: array<string, float>}> */
    public array $activities = [];

    /** @var list<string> */
    public array $createdTitles = [];

    /** @var list<array<string, mixed>> */
    public array $writes = [];

    /** @var list<array<string, mixed>> */
    public array $removeCalls = [];

    public ?string $failSetWith = null;

    public bool $failSearch = false;

    public function __construct()
    {
    }

    /** @param  array<string, float>  $skus */
    public function seedOurs(array $skus): void
    {
        $this->activities['ours'] = ['title' => 'Zero sold 1201-0900', 'skus' => $skus];
    }

    /** @param  array<string, float>  $skus */
    public function seedOther(string $title, array $skus): void
    {
        $this->activities['other-'.$title] = ['title' => $title, 'skus' => $skus];
    }

    /** @return array<string, float> */
    public function skusInOurs(): array
    {
        foreach ($this->activities as $a) {
            if (str_starts_with($a['title'], 'Zero sold')) {
                return $a['skus'];
            }
        }

        return [];
    }

    /** @return array<string, float> */
    public function skusInOther(string $title): array
    {
        return $this->activities['other-'.$title]['skus'] ?? [];
    }

    public function searchActivities(?string $activityType = 'DIRECT_DISCOUNT', ?string $status = null, int $pageSize = 50): array
    {
        if ($this->failSearch) {
            return ['success' => false, 'message' => 'boom', 'activities' => []];
        }
        $out = [];
        if ($status === 'ONGOING') {
            foreach ($this->activities as $id => $a) {
                $out[] = ['id' => $id, 'title' => $a['title'], 'begin_time' => time() - 100, 'end_time' => time() + 86400];
            }
        }

        return ['success' => true, 'message' => 'OK', 'activities' => $out];
    }

    public function getActivity(string $activityId): array
    {
        $products = [];
        foreach ($this->activities[$activityId]['skus'] ?? [] as $skuId => $pct) {
            $products[] = ['id' => 'P-'.substr($skuId, 2), 'skus' => [['id' => $skuId, 'discount' => (string) $pct]]];
        }

        return ['success' => true, 'message' => 'OK', 'data' => ['products' => $products]];
    }

    public function createDirectDiscount(string $title, int $beginTime, int $endTime): array
    {
        $id = 'new-'.(count($this->createdTitles) + 1);
        $this->createdTitles[] = $title;
        $this->writes[] = ['create' => $title];
        $this->activities[$id] = ['title' => $title, 'skus' => []];

        return ['success' => true, 'message' => 'Activity created.', 'activity_id' => $id];
    }

    public function setSkuDiscounts(string $activityId, array $skus): array
    {
        if ($this->failSetWith !== null) {
            return ['success' => false, 'message' => $this->failSetWith];
        }
        $this->writes[] = ['set' => $activityId, 'skus' => count($skus)];
        foreach ($skus as $s) {
            $this->activities[$activityId]['skus'][(string) $s['sku_id']] = (float) $s['discount'];
        }

        return ['success' => true, 'message' => 'SKU discounts saved.'];
    }

    public function removeSkus(string $activityId, array $productIds, array $skuIds): array
    {
        $this->writes[] = ['remove' => $activityId, 'skus' => count($skuIds)];
        $this->removeCalls[] = ['activity' => $activityId, 'sku_ids' => $skuIds];
        foreach ($skuIds as $id) {
            unset($this->activities[$activityId]['skus'][$id]);
        }

        return ['success' => true, 'message' => 'SKUs removed.'];
    }
}
