<?php

namespace Tests\Feature;

use App\Models\ShopifyCoupon;
use App\Services\ShopifyCoupons\ShopifyCouponAccounts;
use App\Services\ShopifyCoupons\ShopifyCouponAutomation;
use Illuminate\Support\Facades\DB;

/**
 * The two hard write guards that make the B2C + PLS rollout (and the one-SKU live test) safe. They sit inside the HTTP client, so
 * a refused write never even becomes a request. Fake stores only.
 *   php -d memory_limit=1G vendor/bin/phpunit tests/Feature/ShopifyCouponWriteGuardTest.php
 */
class ShopifyCouponWriteGuardTest extends ShopifyCouponTestCase
{
    private const V_CS04 = 'gid://shopify/ProductVariant/1001';

    private function scope(array $s): void
    {
        config(['shopify_coupons.live_scope' => $s]);
    }

    public function test_the_shipped_defaults_deploy_b2c_and_pls_only_with_no_scope(): void
    {
        $cfg = require base_path('config/shopify_coupons.php');
        $this->assertSame(['shopify_b2c', 'pls'], $cfg['deployed_accounts']);
        $this->assertSame([], $cfg['live_scope']);
        $this->assertFalse($cfg['live_writes']);
    }

    public function test_b5c_cannot_be_scheduled_switched_on_run_or_written_when_it_is_not_deployed(): void
    {
        config(['shopify_coupons.deployed_accounts' => ['shopify_b2c', 'pls']]);
        $auto = app(ShopifyCouponAutomation::class);
        $this->assertFalse(ShopifyCouponAccounts::isDeployed('b5c'));
        $this->assertSame(['shopify_b2c', 'pls'], ShopifyCouponAccounts::deployed());

        $r = $auto->setEnabled('b5c', true, 'tester');
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('not part of this deployment', implode(' ', $r['blockers']));
        DB::table('shopify_coupon_account_states')->where('account', 'b5c')->update(['automation_enabled' => 1]);
        $this->shopify->requests = [];
        $this->assertSame('blocked', $auto->run('b5c', ['execute' => true])['status']);
        $this->assertSame([], $this->shopify->requests, 'nothing is read from or sent to the B5C store');
        $this->assertSame([], $this->refreshJobs);

        // the HTTP client itself refuses a B5C write, whatever the caller (live writes ON)
        $this->live();
        try {
            $this->svc()->client('b5c')->mutate('mutation { discountCodeBasicCreate }', ['d' => ['code' => 'X']]);
            $this->fail('a B5C mutation must be refused');
        } catch (\App\Services\ShopifyCoupons\ShopifyCouponException $e) {
            $this->assertSame('write_guard', $e->kind);
        }
        $this->assertSame([], $this->shopify->mutations());
        $this->assertSame(0, $this->shopify->count('discountCodeBasicCreate'));

        // B2C and PLS are unaffected
        $this->assertTrue($auto->setEnabled('shopify_b2c', true, 'tester')['ok']);
        $this->assertTrue($auto->setEnabled('pls', true, 'tester')['ok']);
    }

    public function test_the_live_scope_lets_exactly_the_approved_coupon_and_variant_through(): void
    {
        $this->scope(['shopify_b2c' => ['codes' => ['TESTONE'], 'variants' => [self::V_CS04]]]);

        $ok = $this->make('shopify_b2c', 'TESTONE', ['CS 04 2W']);
        $this->assertTrue($ok['ok'], json_encode($ok));
        $this->assertSame(1, $this->shopify->count('discountCodeBasicCreate'));

        // another SKU into the SAME coupon: refused locally
        $n = count($this->shopify->mutations());
        $r = $this->svc()->addItems('shopify_b2c', $this->couponId('shopify_b2c', 'TESTONE'), ['CS 05 2W']);
        $this->assertFalse($r['ok']);
        $this->assertSame('write_guard', $r['kind']);
        $this->assertCount($n, $this->shopify->mutations(), 'no request was sent');

        // a different coupon code: refused
        $r = $this->make('shopify_b2c', 'OTHERCODE', ['CS 04 2W']);
        $this->assertFalse($r['ok']);
        $this->assertSame('write_guard', $r['kind']);
        $this->assertSame(1, $this->shopify->count('discountCodeBasicCreate'));

        // PLS is not in the scope at all
        $r = $this->make('pls', 'TESTONE', ['CS 04 2W']);
        $this->assertFalse($r['ok']);
        $this->assertSame('write_guard', $r['kind']);
        $this->assertSame(0, $this->shopify->count('discountCodeBasicCreate', $this->host('pls')));
    }

    public function test_under_the_scope_the_automation_touches_only_the_approved_variant_of_the_approved_coupon(): void
    {
        // a managed coupon with two SKUs exists (created before the scope was set); the approved test covers CS 04 only
        $this->assertTrue($this->make('shopify_b2c', 'WIDE', ['CS 04 2W', 'CS 05 2W'])['ok']);
        $this->scope(['shopify_b2c' => ['codes' => ['TESTONE'], 'variants' => [self::V_CS04]]]);
        $this->live();
        $auto = app(ShopifyCouponAutomation::class);
        $this->assertTrue($auto->setEnabled('shopify_b2c', true, 'tester')['ok']);
        $this->sell('shopify_b2c', 'CS 05 2W', 1);
        $n = count($this->shopify->mutations());

        $r = $auto->run('shopify_b2c', ['execute' => true]);

        $this->assertFalse($r['ok'], 'the out-of-scope coupon is reported as refused');
        $this->assertCount($n, $this->shopify->mutations(), 'and nothing was sent for it');
        $remote = collect($this->shopify->discounts($this->host('shopify_b2c')))->first();
        $this->assertCount(2, $remote['variants'], 'the sold SKU was NOT removed from a coupon outside the approved scope');
    }

    public function test_a_scoped_coupon_removes_only_the_approved_sku_when_it_sells_and_never_deactivates_with_other_skus_left(): void
    {
        $this->assertTrue($this->make('shopify_b2c', 'TESTONE', ['CS 04 2W', 'CS 05 2W'])['ok']);
        $this->scope(['shopify_b2c' => ['codes' => ['TESTONE'], 'variants' => [self::V_CS04, 'gid://shopify/ProductVariant/1002']]]);
        $auto = app(ShopifyCouponAutomation::class);
        $this->assertTrue($auto->setEnabled('shopify_b2c', true, 'tester')['ok']);
        $this->sell('shopify_b2c', 'CS 04 2W', 1);

        $r = $auto->run('shopify_b2c', ['execute' => true]);

        $this->assertTrue($r['ok'], $r['message']);
        $d = collect($this->shopify->discounts($this->host('shopify_b2c')))->first();
        $this->assertSame(['gid://shopify/ProductVariant/1002'], array_values($d['variants']), 'only CS 04 left the coupon');
        $this->assertSame('ACTIVE', $d['status'], 'not deactivated: another SKU remains');
        $this->assertNotContains('discountCodeDeactivate', $this->shopify->mutations());
        $this->assertNotContains('discountCodeDelete', $this->shopify->mutations());
    }
}
