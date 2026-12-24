<?php

namespace Tests\Feature;

use App\Http\Controllers\MarketPlace\PlsZeroSoldCouponController;
use App\Services\PlsZeroSoldCouponApplyService;
use App\Services\ShopifyCoupons\ShopifyCouponSales;
use App\Support\PlsZeroSoldCoupon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /pls-pricing EL30 Dil % coupon: same saved switch + slabs as the eBay pages, applied as real PLS Shopify codes.
 * Shopify coupons may hold only SKUs whose PLS L30 is 0.
 */
class PlsZeroSoldCouponTest extends ShopifyCouponTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('DROP TEMPORARY TABLE IF EXISTS `channel_tabulator_column_settings`');
        DB::statement('CREATE TEMPORARY TABLE `channel_tabulator_column_settings` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `channel_name` VARCHAR(191) NOT NULL,
            `visibility` JSON NULL, `column_order` JSON NULL, `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL)');
    }

    public function test_a_fresh_page_reads_the_coupon_as_off(): void
    {
        $cfg = PlsZeroSoldCoupon::get();
        $this->assertFalse($cfg['enabled']);
        $this->assertSame(5, $cfg['pct']);
        $this->assertSame(0.0, (float) $cfg['slabs'][0]['min']);
        $this->assertSame(0.0, (float) $cfg['slabs'][0]['max']);

        $json = app(PlsZeroSoldCouponController::class)->show()->getData(true);
        $this->assertTrue($json['ok']);
        $this->assertFalse($json['enabled']);
        $this->assertSame('pls', $json['channel']);
    }

    public function test_plan_enrols_only_listed_in_stock_zero_sold_skus(): void
    {
        PlsZeroSoldCoupon::save(true);
        $svc = app(PlsZeroSoldCouponApplyService::class);
        $svc->useCandidates([
            ['sku' => 'CS 04 2W', 'inv' => 4, 'listed' => true, 'l30' => 0, 'state' => ShopifyCouponSales::ZERO],
            ['sku' => 'CS 05 2W', 'inv' => 3, 'listed' => true, 'l30' => 2, 'state' => ShopifyCouponSales::SOLD],
            ['sku' => 'NO INV', 'inv' => 0, 'listed' => true, 'l30' => 0, 'state' => ShopifyCouponSales::ZERO],
            ['sku' => 'NOT LISTED', 'inv' => 5, 'listed' => false, 'l30' => 0, 'state' => ShopifyCouponSales::ZERO],
        ]);
        $plan = $svc->plan(PlsZeroSoldCoupon::get(), true);
        $this->assertSame(['CS 04 2W' => 5], $plan['wanted']);
        $this->assertArrayHasKey('SAVE05OFF', $plan['add']);
        $this->assertSame(['CS 04 2W'], $plan['add']['SAVE05OFF']['skus']);
    }

    public function test_saving_the_switch_on_is_a_dry_run_while_live_writes_are_off(): void
    {
        $svc = app(PlsZeroSoldCouponApplyService::class);
        $svc->useCandidates([
            ['sku' => 'CS 04 2W', 'inv' => 4, 'listed' => true, 'l30' => 0, 'state' => ShopifyCouponSales::ZERO],
        ]);
        $this->app->instance(PlsZeroSoldCouponApplyService::class, $svc);

        $ctl = app(PlsZeroSoldCouponController::class);
        $res = $ctl->save(Request::create('/pls-zero-sold-coupon', 'POST', [
            'enabled' => 1,
            'slabs' => [
                ['min' => 0, 'max' => 0, 'pct' => 5],
                ['min' => 0.01, 'max' => 10, 'pct' => 0],
            ],
        ]));
        $json = $res->getData(true);
        $this->assertTrue(PlsZeroSoldCoupon::isEnabled());
        $this->assertTrue($json['dry_run']);
        $this->assertSame(['CS 04 2W' => 5], $json['wanted']);
        $this->assertSame([], $this->shopify->mutations(), 'dry run must not write to Shopify');
    }

    public function test_turning_the_coupon_off_wants_no_skus(): void
    {
        PlsZeroSoldCoupon::save(false);
        $svc = app(PlsZeroSoldCouponApplyService::class);
        $svc->useCandidates([
            ['sku' => 'CS 04 2W', 'inv' => 4, 'listed' => true, 'l30' => 0, 'state' => ShopifyCouponSales::ZERO],
        ]);
        $plan = $svc->plan(PlsZeroSoldCoupon::get(), true);
        $this->assertSame([], $plan['wanted']);
        $this->assertSame([], $plan['add']);
    }
}
