<?php

namespace Tests\Feature;

use App\Services\TikTokCouponZeroSoldAutomationService;
use App\Services\TikTokPromotionApiService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * TikTok 0 Sold COUPON automation: TT L30 = 0 and INV > 0 puts a PRODUCT on our "Zero sold coupon" voucher, TT L30 >= 1 or INV 0
 * takes it off, a voucher with nothing left is deactivated, the next voucher is created before the last one ends, products that are
 * in a price-cut activity never get the voucher, and Seller Center vouchers are never touched.
 *
 * SAFETY: no database table and no network is used. TikTok is an in-memory fake (FakeTikTokCoupons); the pricing rows, product ids,
 * the live order read and the settings are injected. These tests prove the LOGIC against a fake TikTok, not a live change.
 *   vendor/bin/phpunit tests/Feature/TikTokCouponZeroSoldAutomationTest.php
 */
class TikTokCouponZeroSoldAutomationTest extends TestCase
{
    private FakeTikTokCoupons $tt;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'tiktok_coupon_zero_sold_automation.discount_pct' => 5,
            'tiktok_coupon_zero_sold_automation.max_per_run' => 300,
            'tiktok_coupon_zero_sold_automation.max_order_data_age_hours' => 36,
            'tiktok_coupon_zero_sold_automation.skip_below_cost' => true,
            'tiktok_coupon_zero_sold_automation.write_attempts' => 1,
            'tiktok_coupon_zero_sold_automation.renew_hours' => 72,
            'tiktok_coupon_zero_sold_automation.claim_days' => 30,
        ]);
        $this->tt = new FakeTikTokCoupons();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $o
     */
    private function service(array $rows, array $o = []): TikTokCouponZeroSoldAutomationService
    {
        return new class('tiktok2', $this->tt, $rows, $o) extends TikTokCouponZeroSoldAutomationService
        {
            public function __construct(string $channel, private FakeTikTokCoupons $fake, private array $rows, private array $o)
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

            public ?array $savedMembers = null;

            protected function persistLastRun(array $data): void
            {
            }

            protected function persistMembers(float $pct, array $skus): void
            {
                $this->savedMembers = ['pct' => $pct, 'skus' => $skus];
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

    public function test_zero_sold_product_creates_a_voucher_with_the_right_terms(): void
    {
        $stats = $this->service([self::row('A'), self::row('B', 3)])->run();

        $this->assertSame('ok', $stats['status']);
        $this->assertSame(1, $stats['enrolled']);
        $this->assertSame(1, $stats['created']);
        $this->assertSame(1, $stats['in_sync']);   // B sold, not on a voucher: nothing to do
        $v = $this->tt->createdBodies[0];
        $this->assertSame(['P-A'], $v['product_ids']);
        $this->assertSame('SPECIFIC_PRODUCTS', $v['product_scope']);
        $this->assertSame('REGULAR', $v['display_type']);
        $this->assertSame('ALL', $v['target_buyer_segment']);
        $this->assertSame(['type' => 'PERCENT_OFF', 'percentage' => '5'], $v['discount']);
        $this->assertSame('10', $v['threshold']['min_spend']['amount']);
        $this->assertSame('USD', $v['threshold']['min_spend']['currency']);
        $this->assertStringStartsWith('Zero sold coupon', $v['title']);
        $this->assertGreaterThan(time(), $v['claim_duration']['start_time']);
        $this->assertSame(30 * 86400, $v['claim_duration']['end_time'] - $v['claim_duration']['start_time']);
    }

    public function test_the_skus_on_the_voucher_and_its_percent_are_saved_for_the_pricing_page(): void
    {
        $svc = $this->service([self::row('A'), self::row('B', 3)]);
        $svc->run();
        $this->assertSame(['pct' => 5.0, 'skus' => ['A']], $svc->savedMembers);

        // A product that sold leaves the saved list too.
        $svc = $this->service([self::row('A', 2), self::row('B')]);
        $svc->run();
        $this->assertSame(['B'], $svc->savedMembers['skus']);
    }

    public function test_nothing_is_saved_for_a_dry_run(): void
    {
        $svc = $this->service([self::row('A')]);
        $svc->run(true);
        $this->assertNull($svc->savedMembers);
    }

    public function test_minimum_spend_follows_the_percent_so_the_saving_stays_above_tiktoks_minimum(): void
    {
        $this->assertSame(10, TikTokCouponZeroSoldAutomationService::minSpendFor(5));
        $this->assertSame(10, TikTokCouponZeroSoldAutomationService::minSpendFor(10));   // 0.5 / 10 % = 5, but never below the floor
        $this->assertSame(10, TikTokCouponZeroSoldAutomationService::minSpendFor(20));
        $this->assertSame(17, TikTokCouponZeroSoldAutomationService::minSpendFor(3));
    }

    public function test_sold_product_is_taken_off_and_back_to_zero_is_added_again(): void
    {
        $this->tt->seedOurs(['P-A', 'P-B']);

        $stats = $this->service([self::row('A', 1), self::row('B', 0)])->run();
        $this->assertSame(1, $stats['removed']);
        $this->assertSame(1, $stats['updated']);
        $this->assertSame(['P-B'], $this->tt->productsOfOurs());

        $stats = $this->service([self::row('A', 0), self::row('B', 0)])->run();
        $this->assertSame(1, $stats['enrolled']);
        $this->assertEqualsCanonicalizing(['P-A', 'P-B'], $this->tt->productsOfOurs());
    }

    public function test_update_sends_the_complete_configuration_with_the_shops_currency_code(): void
    {
        $this->tt->seedOurs(['P-A', 'P-B']);

        $this->service([self::row('A', 1), self::row('B', 0)])->run();

        $b = $this->tt->updateBodies[0];
        $this->assertSame(['P-B'], $b['product_ids']);
        $this->assertSame('SPECIFIC_PRODUCTS', $b['product_scope']);
        $this->assertSame('USD', $b['threshold']['min_spend']['currency']);   // TikTok reads "$" but wants the code
        $this->assertSame(['type' => 'PERCENT_OFF', 'percentage' => '5'], $b['discount']);
        $this->assertArrayHasKey('claim_duration', $b);
        $this->assertArrayHasKey('usage_limits', $b);
        $this->assertSame('Zero sold coupon 1201-0900', $b['title']);
    }

    public function test_a_sale_seen_only_by_the_live_read_removes_the_product_and_blocks_adding(): void
    {
        $this->tt->seedOurs(['P-A']);
        $sales = ['ok' => true, 'orders' => 9, 'message' => 'OK', 'by_sku' => ['A' => 2], 'by_sku_id' => ['S-C' => 1]];

        $stats = $this->service([self::row('A', 0), self::row('C', 0)], ['sales' => $sales])->run();

        $this->assertSame(1, $stats['removed']);      // A: stored L30 is 0 but it sold today
        $this->assertSame(0, $stats['enrolled']);     // C: sold today, matched by sku id
        $this->assertSame(1, $stats['deactivated']);  // nothing left, so the voucher is switched off
    }

    public function test_a_voucher_with_nothing_left_is_deactivated_and_a_new_one_is_created_when_a_product_qualifies_again(): void
    {
        $this->tt->seedOurs(['P-A']);

        $stats = $this->service([self::row('A', 4)])->run();
        $this->assertSame(1, $stats['deactivated']);
        $this->assertSame([], $this->tt->liveOurs());

        $stats = $this->service([self::row('A', 0)])->run();
        $this->assertSame(1, $stats['created']);
        $this->assertSame(['P-A'], $this->tt->productsOfOurs());
    }

    public function test_zero_inventory_is_taken_off_and_never_added(): void
    {
        $this->tt->seedOurs(['P-A']);

        $stats = $this->service([self::row('A', 0, 0), self::row('B', 0, 0)])->run();

        $this->assertSame(1, $stats['removed']);
        $this->assertSame(0, $stats['enrolled']);
    }

    public function test_a_product_in_a_price_cut_activity_never_gets_the_voucher_and_leaves_it_when_it_lands_in_one(): void
    {
        $this->tt->seedPriceCut('Zero sold 1219-1433', 'DIRECT_DISCOUNT', ['P-A']);
        $this->tt->seedPriceCut('Free shipping', 'SHIPPING_DISCOUNT', ['P-B']);   // not a price cut: no stacking
        $this->tt->seedOurs(['P-C']);
        $this->tt->seedPriceCut('Flash', 'FLASHSALE', ['P-C']);

        $stats = $this->service([self::row('A'), self::row('B'), self::row('C')])->run();

        $this->assertSame(1, $stats['skipped_price_cut']);              // A
        $this->assertSame(1, $stats['enrolled']);                       // B
        $this->assertSame(1, $stats['removed']);                        // C is in a flash sale now
        $this->assertSame(['P-B'], $this->tt->productsOfOurs());
    }

    public function test_seller_center_vouchers_are_never_touched(): void
    {
        $this->tt->seedOther('Buy $30 get 5% off', ['P-A', 'P-X'], 'ONGOING');

        $stats = $this->service([self::row('A', 3), self::row('X', 3)])->run();

        $this->assertSame(0, $stats['deactivated']);
        $this->assertSame(0, $stats['updated']);
        $this->assertSame(['P-A', 'P-X'], $this->tt->productsOfOther('Buy $30 get 5% off'));
        $this->assertSame([], $this->tt->deactivated);
    }

    public function test_stale_orders_or_a_failed_live_read_block_adding_but_not_removing(): void
    {
        $this->tt->seedOurs(['P-A']);
        $stats = $this->service([self::row('A', 2), self::row('B', 0)], ['age' => 80.0])->run();
        $this->assertSame(1, $stats['removed']);
        $this->assertSame(0, $stats['enrolled']);
        $this->assertStringContainsString('80h old', (string) $stats['additions_blocked']);
        $this->assertSame(1, $stats['deferred']);

        $this->tt = new FakeTikTokCoupons();
        $bad = ['ok' => false, 'orders' => 0, 'message' => 'live order read failed: x', 'by_sku' => [], 'by_sku_id' => []];
        $stats = $this->service([self::row('B', 0)], ['sales' => $bad])->run();
        $this->assertSame(0, $stats['enrolled']);
        $this->assertSame(0, $stats['created']);
        $this->assertSame([], $this->tt->createdBodies);
    }

    public function test_no_listing_no_stock_no_price_and_below_cost_are_skipped(): void
    {
        $stats = $this->service(
            [self::row('A'), self::row('B'), self::row('C', 0, 10, 0), self::row('D', 0, 10, 10, 9.8), self::row('E')],
            ['unlisted' => ['A'], 'stock' => ['B' => 0]]
        )->run();

        $this->assertSame(1, $stats['skipped_no_listing']);
        $this->assertSame(1, $stats['skipped_no_stock']);
        $this->assertSame(1, $stats['skipped_no_price']);
        $this->assertSame(1, $stats['skipped_below_cost']);
        $this->assertSame(['P-E'], $this->tt->createdBodies[0]['product_ids']);
    }

    public function test_a_product_is_zero_sold_only_when_every_sku_of_it_is(): void
    {
        $rows = [self::row('V1'), self::row('V2', 2), self::row('W1'), self::row('W2')];
        // two SKUs under one TikTok product id
        $svc2 = new class('tiktok2', $this->tt, $rows) extends TikTokCouponZeroSoldAutomationService
        {
            public function __construct(string $c, private FakeTikTokCoupons $fake, private array $rows)
            {
                parent::__construct($c);
            }

            protected function api(): TikTokPromotionApiService
            {
                return $this->fake;
            }

            protected function settings(): array
            {
                return ['enabled' => true, 'pct' => 5, 'scope' => 'all', 'selected_skus' => []];
            }

            protected function persistLastRun(array $data): void
            {
            }

            protected function loadRows(): array
            {
                return $this->rows;
            }

            protected function productMap(array $keys): array
            {
                $out = [];
                foreach ($keys as $k) {
                    $out[$k] = ['product_id' => 'P-'.$k[0], 'sku_id' => 'S-'.$k, 'stock' => 10];
                }

                return $out;
            }

            protected function orderDataAgeHours(): ?float
            {
                return 1.0;
            }

            protected function recentSales(): array
            {
                return ['ok' => true, 'orders' => 1, 'message' => 'OK', 'by_sku' => [], 'by_sku_id' => []];
            }
        };
        $stats = $svc2->run();

        $this->assertSame(['P-W'], $this->tt->createdBodies[0]['product_ids']);   // V has a sold SKU, W has none
        $this->assertSame(1, $stats['enrolled']);
    }

    public function test_the_next_voucher_is_created_before_the_last_one_ends(): void
    {
        $this->tt->seedOurs(['P-A'], 'ONGOING', time() - 28 * 86400, time() + 2 * 86400);

        $stats = $this->service([self::row('A')])->run();

        $this->assertSame(1, $stats['created']);
        $next = $this->tt->createdBodies[0];
        $this->assertSame(['P-A'], $next['product_ids']);
        $this->assertSame(time() + 2 * 86400 + 60, $next['claim_duration']['start_time'], '', 5);   // starts when the last one ends
    }

    public function test_a_voucher_with_plenty_of_time_left_gets_no_successor(): void
    {
        $this->tt->seedOurs(['P-A'], 'ONGOING', time() - 5 * 86400, time() + 25 * 86400);

        $stats = $this->service([self::row('A')])->run();

        $this->assertSame(0, $stats['created']);
        $this->assertSame(0, $stats['updated']);   // already in sync: no call at all
        $this->assertSame([], $this->tt->updateBodies);
    }

    public function test_a_failed_update_is_reported_and_nothing_is_counted_as_done(): void
    {
        $this->tt->seedOurs(['P-A']);
        $this->tt->failUpdateWith = '17029001: InvalidParams: product_ids';

        $stats = $this->service([self::row('A', 1), self::row('B', 0)])->run();

        $this->assertSame('failed', $stats['status']);
        $this->assertSame(0, $stats['removed']);
        $this->assertSame(0, $stats['enrolled']);
        $this->assertGreaterThan(0, $stats['failed']);
        $this->assertStringContainsString('InvalidParams', $stats['errors'][0]);
    }

    public function test_a_tiktok_read_failure_stops_the_run_before_any_write(): void
    {
        $this->tt->failCouponSearch = true;

        $stats = $this->service([self::row('A')])->run();

        $this->assertSame('failed', $stats['status']);
        $this->assertSame([], $this->tt->createdBodies);
    }

    public function test_off_switch_does_nothing_and_a_dry_run_never_writes(): void
    {
        $stats = $this->service([self::row('A')], ['enabled' => false])->run();
        $this->assertSame('skipped', $stats['status']);
        $this->assertSame([], $this->tt->createdBodies);

        $stats = $this->service([self::row('A'), self::row('B')], ['enabled' => false])->run(true);
        $this->assertSame('ok', $stats['status']);
        $this->assertSame(2, $stats['to_enrol']);
        $this->assertSame([], $this->tt->createdBodies);
        $this->assertSame([], $this->tt->updateBodies);
    }

    public function test_the_per_run_cap_and_the_voucher_limit_defer_the_rest(): void
    {
        $rows = [];
        for ($i = 1; $i <= 5; $i++) {
            $rows[] = self::row('S'.$i);
        }
        $stats = $this->service($rows)->run(false, false, 2);
        $this->assertSame(2, $stats['enrolled']);
        $this->assertSame(3, $stats['deferred']);

        config(['tiktok_coupon_zero_sold_automation.max_products' => 3]);
        $this->tt = new FakeTikTokCoupons();
        $stats = $this->service($rows)->run();
        $this->assertSame(3, $stats['enrolled']);
        $this->assertSame(2, $stats['deferred']);
    }

    public function test_selected_scope_only_covers_the_chosen_skus(): void
    {
        $this->tt->seedOurs(['P-A', 'P-B']);

        $stats = $this->service([self::row('A'), self::row('B'), self::row('C')], ['selected' => ['A', 'C']])->run();

        $this->assertSame(1, $stats['removed']);                // B: not in the selection
        $this->assertSame(1, $stats['enrolled']);               // C
        $this->assertEqualsCanonicalizing(['P-A', 'P-C'], $this->tt->productsOfOurs());
    }
}

class FakeTikTokCoupons extends TikTokPromotionApiService
{
    /** @var array<string, array<string, mixed>> id => coupon config */
    public array $coupons = [];

    /** @var array<string, array{title: string, type: string, products: list<string>}> */
    public array $activities = [];

    /** @var list<array<string, mixed>> */
    public array $createdBodies = [];

    /** @var list<array<string, mixed>> */
    public array $updateBodies = [];

    /** @var list<string> */
    public array $deactivated = [];

    public ?string $failUpdateWith = null;

    public bool $failCouponSearch = false;

    private int $seq = 100;

    public function __construct()
    {
    }

    /** @param  list<string>  $products */
    public function seedOurs(array $products, string $status = 'ONGOING', ?int $start = null, ?int $end = null): string
    {
        return $this->seedCoupon('Zero sold coupon 1201-0900', $products, $status, $start, $end);
    }

    /** @param  list<string>  $products */
    public function seedOther(string $title, array $products, string $status = 'ONGOING'): string
    {
        return $this->seedCoupon($title, $products, $status, null, null);
    }

    /** @param  list<string>  $products */
    private function seedCoupon(string $title, array $products, string $status, ?int $start, ?int $end): string
    {
        $id = 'C'.(++$this->seq);
        $start ??= time() - 86400;
        $end ??= $start + 30 * 86400;
        $this->coupons[$id] = [
            'id' => $id, 'title' => $title, 'status' => $status, 'display_type' => 'REGULAR', 'target_buyer_segment' => 'ALL',
            'product_scope' => 'SPECIFIC_PRODUCTS', 'product_ids' => $products,
            'discount' => ['type' => 'PERCENT_OFF', 'percentage' => '5'],
            'threshold' => ['type' => 'MIN_SPEND', 'min_spend' => ['amount' => '10', 'currency' => '$']],
            'claim_duration' => ['start_time' => $start, 'end_time' => $end],
            'redemption_duration' => ['type' => 'RELATIVE', 'relative_time' => 30],
            'usage_limits' => ['total_claim_limit' => 5000, 'single_buyer_claim_limit' => 1],
        ];

        return $id;
    }

    /** @param  list<string>  $products */
    public function seedPriceCut(string $title, string $type, array $products): void
    {
        $this->activities['a'.count($this->activities)] = ['title' => $title, 'type' => $type, 'products' => $products];
    }

    /** @return list<string> */
    public function productsOfOurs(): array
    {
        foreach ($this->coupons as $c) {
            if (str_starts_with($c['title'], 'Zero sold coupon') && in_array($c['status'], ['NOT_START', 'ONGOING'], true)) {
                return array_values($c['product_ids']);
            }
        }

        return [];
    }

    /** @return list<string> */
    public function liveOurs(): array
    {
        $out = [];
        foreach ($this->coupons as $id => $c) {
            if (str_starts_with($c['title'], 'Zero sold coupon') && in_array($c['status'], ['NOT_START', 'ONGOING'], true)) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /** @return list<string> */
    public function productsOfOther(string $title): array
    {
        foreach ($this->coupons as $c) {
            if ($c['title'] === $title) {
                return array_values($c['product_ids']);
            }
        }

        return [];
    }

    public function searchCoupons(int $pageSize = 100): array
    {
        if ($this->failCouponSearch) {
            return ['success' => false, 'message' => 'boom', 'coupons' => []];
        }

        // A real search result carries the status and claim window but is not trusted for the product list.
        return ['success' => true, 'message' => 'OK', 'coupons' => array_values(array_map(
            static fn ($c) => array_diff_key($c, ['product_ids' => 1]),
            $this->coupons
        ))];
    }

    public function getCoupon(string $couponId): array
    {
        return isset($this->coupons[$couponId])
            ? ['success' => true, 'message' => 'OK', 'coupon' => $this->coupons[$couponId]]
            : ['success' => false, 'message' => 'not found', 'coupon' => []];
    }

    public function createCoupon(array $body): array
    {
        $this->createdBodies[] = $body;
        $id = 'C'.(++$this->seq);
        $this->coupons[$id] = $body + ['id' => $id, 'status' => 'NOT_START'];

        return ['success' => true, 'message' => 'Coupon created.', 'coupon_id' => $id];
    }

    public function updateCoupon(string $couponId, array $body): array
    {
        if ($this->failUpdateWith !== null) {
            return ['success' => false, 'message' => $this->failUpdateWith];
        }
        $this->updateBodies[] = $body;
        $this->coupons[$couponId]['product_ids'] = $body['product_ids'];

        return ['success' => true, 'message' => 'Coupon updated.'];
    }

    public function deactivateCoupon(string $couponId): array
    {
        $this->deactivated[] = $couponId;
        $this->coupons[$couponId]['status'] = 'DEACTIVATED';

        return ['success' => true, 'message' => 'Coupon deactivated.'];
    }

    public function searchActivities(?string $activityType = 'DIRECT_DISCOUNT', ?string $status = null, int $pageSize = 50): array
    {
        $out = [];
        if ($status === 'ONGOING') {
            foreach ($this->activities as $id => $a) {
                $out[] = ['id' => $id, 'title' => $a['title'], 'activity_type' => $a['type'], 'status' => 'ONGOING'];
            }
        }

        return ['success' => true, 'message' => 'OK', 'activities' => $out];
    }

    public function getActivity(string $activityId): array
    {
        $a = $this->activities[$activityId] ?? null;

        return $a === null
            ? ['success' => false, 'message' => 'not found', 'data' => []]
            : ['success' => true, 'message' => 'OK', 'data' => ['products' => array_map(static fn ($p) => ['id' => $p, 'skus' => []], $a['products'])]];
    }
}
