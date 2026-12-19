<?php

namespace Tests\Feature;

use App\Http\Controllers\MarketPlace\ShopifyCouponsController;
use App\Models\ShopifyB2BDailyData;
use App\Models\ShopifyCoupon;
use App\Models\ShopifyCouponAuditLog;
use App\Models\ShopifyCouponItem;
use App\Services\ShopifyCoupons\ShopifyCouponException as X;
use App\Services\ShopifyCoupons\ShopifyCouponSales as S;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * STRICT L30 = 0 rule for the Shopify coupons: only SKUs whose own account's L30 sales are exactly zero may be enrolled,
 * sold SKUs are removed, missing / null / stale sales data is never read as zero. Everything runs on fake stores and
 * TEMPORARY tables; no real Shopify call, no real data.
 *   php -d memory_limit=1G vendor/bin/phpunit tests/Feature/ShopifyCouponL30Test.php
 */
class ShopifyCouponL30Test extends ShopifyCouponTestCase
{
    private function sales(): S
    {
        return app(S::class);
    }

    /** @return array<string, mixed> the remote discount (with its id) for a code */
    private function remote(string $account = 'shopify_b2c', string $code = 'SAVE05OFF'): array
    {
        foreach ($this->shopify->discounts($this->host($account)) as $id => $d) {
            if ($d['code'] === $code) {
                return $d + ['id' => $id];
            }
        }

        return [];
    }

    /** @return list<string> remote variant ids */
    private function remoteVariants(string $account = 'shopify_b2c', string $code = 'SAVE05OFF'): array
    {
        return array_values($this->remote($account, $code)['variants'] ?? []);
    }

    /** @return list<array<string, mixed>> */
    private function updates(): array
    {
        return array_values(array_filter($this->shopify->requests, fn ($q) => $q['op'] === 'discountCodeBasicUpdate'));
    }

    private function twoSkuCoupon(string $account = 'shopify_b2c'): int
    {
        $r = $this->make($account, 'SAVE05OFF', ['CS 04 2W', 'CS 05 2W']);
        $this->assertTrue($r['ok'], $r['message']);

        return $this->couponId($account);
    }

    // 1 ----------------------------------------------------------------------------------------------------------

    #[DataProvider('accounts')]
    public function test_an_l30_zero_sku_is_eligible_and_can_be_enrolled(string $account): void
    {
        $c = $this->sales()->classify($account, ['CS 04 2W']);
        $this->assertSame(S::ZERO, $c['CS 04 2W']['state']);
        $this->assertSame(0, $c['CS 04 2W']['l30']);

        $r = $this->make($account);
        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame(['CS 04 2W'], $r['coupon']['skus']);
    }

    // 2 / 3 ------------------------------------------------------------------------------------------------------

    #[DataProvider('accounts')]
    public function test_an_l30_1_sku_is_ineligible_and_nothing_reaches_shopify(string $account): void
    {
        $this->sell($account, 'CS 04 2W', 1);

        $this->assertSame(S::SOLD, $this->sales()->classify($account, ['CS 04 2W'])['CS 04 2W']['state']);
        $r = $this->make($account);

        $this->assertFalse($r['ok']);
        $this->assertSame(X::INELIGIBLE_SALES, $r['kind']);
        $this->assertSame('CS 04 2W', $r['ineligible'][0]['sku']);
        $this->assertSame(1, $r['ineligible'][0]['l30']);
        $this->assertSame([], $this->shopify->requests, 'refused before any Shopify request, not even a read');
        $this->assertSame(0, ShopifyCoupon::query()->count());
    }

    public function test_an_l30_above_1_sku_is_ineligible_even_across_several_order_lines(): void
    {
        $this->sell('shopify_b2c', 'CS 04 2W', 3, 2);
        $this->sell('shopify_b2c', 'CS 04 2W', 4, 9);

        $c = $this->sales()->classify('shopify_b2c', ['CS 04 2W']);
        $this->assertSame(S::SOLD, $c['CS 04 2W']['state']);
        $this->assertSame(7, $c['CS 04 2W']['l30']);
        $this->assertFalse($this->make('shopify_b2c')['ok']);
    }

    public function test_one_sold_sku_in_the_request_refuses_the_whole_request_without_partial_enrolment(): void
    {
        $this->sell('shopify_b2c', 'CS 05 2W', 2);
        $r = $this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W', 'CS 05 2W']);

        $this->assertFalse($r['ok']);
        $this->assertSame(X::INELIGIBLE_SALES, $r['kind']);
        $this->assertCount(1, $r['ineligible']);
        $this->assertSame('CS 05 2W', $r['ineligible'][0]['sku']);
        $this->assertSame([], $this->shopify->mutations());
    }

    public function test_the_dry_run_applies_the_same_rule(): void
    {
        $this->sell('pls', 'CS 04 2W', 1);
        $r = $this->svc()->create('pls', ['code' => 'SAVE05OFF', 'percentage' => 5, 'skus' => ['CS 04 2W']]);   // live writes are off

        $this->assertFalse($r['ok']);
        $this->assertSame(X::INELIGIBLE_SALES, $r['kind']);
    }

    // 4 ----------------------------------------------------------------------------------------------------------

    public function test_a_sku_that_goes_from_l30_0_to_1_is_removed_and_the_removal_is_read_back(): void
    {
        $id = $this->twoSkuCoupon();
        $this->assertSame(['gid://shopify/ProductVariant/1001', 'gid://shopify/ProductVariant/1002'], $this->remoteVariants());

        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $reads = $this->shopify->count('codeDiscountNode');
        $r = $this->svc()->syncEligibility('shopify_b2c', $id, [], 'tester');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertTrue($r['changed']);
        $this->assertSame(['CS 04 2W'], $r['removed']);
        $this->assertSame(['gid://shopify/ProductVariant/1002'], $this->remoteVariants(), 'Shopify itself no longer lists the sold SKU');

        // exactly ONE update, carrying ONLY productVariantsToRemove for ONLY the sold variant
        $this->assertCount(1, $this->updates());
        $this->assertSame(['customerGets' => ['items' => ['products' => ['productVariantsToRemove' => ['gid://shopify/ProductVariant/1001']]]]], $this->updates()[0]['vars']['d']);
        $this->assertGreaterThanOrEqual($reads + 2, $this->shopify->count('codeDiscountNode'), 'read before AND read-after-write');

        $this->assertSame(['CS 05 2W'], $r['coupon']['skus']);
        $this->assertSame(['CS 04 2W'], $r['coupon']['removed_sold_skus']);
        $this->assertSame('verified', $r['coupon']['sync_status']);
        $this->assertSame(ShopifyCouponItemState::REMOVED, ShopifyCouponItem::query()->where('sku', 'CS 04 2W')->value('state'));
        $this->assertSame(['discountCodeBasicCreate', 'discountCodeBasicUpdate'], $this->shopify->mutations(), 'no delete, no deactivate: only the targeted update');
    }

    // 5 ----------------------------------------------------------------------------------------------------------

    public function test_a_sku_that_goes_from_l30_1_to_0_becomes_eligible_again(): void
    {
        $id = $this->twoSkuCoupon();
        $this->sell('shopify_b2c', 'CS 04 2W', 2);
        $this->assertTrue($this->svc()->syncEligibility('shopify_b2c', $id)['ok']);

        // still sold: not eligible, cannot be added back
        $blocked = $this->svc()->addItems('shopify_b2c', $id, ['CS 04 2W']);
        $this->assertFalse($blocked['ok']);
        $this->assertSame(X::INELIGIBLE_SALES, $blocked['kind']);
        $still = $this->svc()->syncEligibility('shopify_b2c', $id, ['reenroll' => true]);
        $this->assertSame([], $still['added']);
        $this->assertSame('CS 04 2W', $still['skipped'][0]['sku']);
        $this->assertSame('sold', $still['skipped'][0]['state']);

        // the sale ages out of the window: L30 is 0 again
        DB::table('shopify_b2c_daily_data')->where('sku', 'CS 04 2W')->delete();
        $this->assertSame(S::ZERO, $this->sales()->classify('shopify_b2c', ['CS 04 2W'])['CS 04 2W']['state']);

        // eligible again but NOT silently re-added without being asked
        $plain = $this->svc()->syncEligibility('shopify_b2c', $id);
        $this->assertSame([], $plain['added']);
        $this->assertSame(['gid://shopify/ProductVariant/1002'], $this->remoteVariants());

        // enrolment again, either by hand or by the re-enrol option
        $re = $this->svc()->syncEligibility('shopify_b2c', $id, ['reenroll' => true]);
        $this->assertTrue($re['ok'], $re['message']);
        $this->assertSame(['CS 04 2W'], $re['added']);
        $this->assertEqualsCanonicalizing(['gid://shopify/ProductVariant/1001', 'gid://shopify/ProductVariant/1002'], $this->remoteVariants());
        $this->assertEqualsCanonicalizing(['CS 04 2W', 'CS 05 2W'], $re['coupon']['skus']);
        $this->assertSame([], $re['coupon']['removed_sold_skus']);
    }

    public function test_an_eligible_sku_can_be_added_by_hand_once_its_sale_is_gone(): void
    {
        $r = $this->make('shopify_b2c', 'SAVE05OFF', ['CS 05 2W']);
        $this->assertTrue($r['ok']);
        $id = $this->couponId();
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $this->assertFalse($this->svc()->addItems('shopify_b2c', $id, ['CS 04 2W'])['ok']);

        DB::table('shopify_b2c_daily_data')->where('sku', 'CS 04 2W')->delete();
        $added = $this->svc()->addItems('shopify_b2c', $id, ['CS 04 2W']);
        $this->assertTrue($added['ok'], $added['message']);
        $this->assertCount(2, $this->remoteVariants());
    }

    // 6 ----------------------------------------------------------------------------------------------------------

    #[DataProvider('accounts')]
    public function test_a_null_l30_is_never_treated_as_zero_and_never_enrols(string $account): void
    {
        $this->sell($account, 'CS 04 2W', null);

        $c = $this->sales()->classify($account, ['CS 04 2W', 'CS 05 2W']);
        $this->assertSame(S::UNKNOWN, $c['CS 04 2W']['state']);
        $this->assertNull($c['CS 04 2W']['l30']);
        $this->assertSame(S::ZERO, $c['CS 05 2W']['state']);

        $r = $this->make($account);
        $this->assertFalse($r['ok']);
        $this->assertSame(X::SALES_DATA_UNAVAILABLE, $r['kind']);
        $this->assertSame([], $this->shopify->requests);
    }

    public function test_a_null_l30_member_is_neither_removed_nor_replaced_by_the_sync(): void
    {
        $id = $this->twoSkuCoupon();
        $this->sell('shopify_b2c', 'CS 04 2W', null);
        $before = $this->remoteVariants();
        $r = $this->svc()->syncEligibility('shopify_b2c', $id, ['reenroll' => true]);

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertFalse($r['changed']);
        $this->assertSame([], $r['removed']);
        $this->assertSame('CS 04 2W', $r['held'][0]['sku']);
        $this->assertSame('unknown', $r['held'][0]['state']);
        $this->assertSame($before, $this->remoteVariants());
        $this->assertSame([], $this->updates());
    }

    public function test_ledger_rows_whose_quantities_add_up_to_zero_are_ambiguous_not_zero(): void
    {
        $this->sell('shopify_b2c', 'CS 04 2W', 0);
        $this->assertSame(S::UNKNOWN, $this->sales()->classify('shopify_b2c', ['CS 04 2W'])['CS 04 2W']['state']);
    }

    public function test_an_empty_sku_cannot_be_looked_up_and_is_unknown(): void
    {
        $this->assertSame(S::UNKNOWN, $this->sales()->classify('pls', [''])['']['state']);
    }

    // 7 ----------------------------------------------------------------------------------------------------------

    #[DataProvider('accounts')]
    public function test_stale_sales_data_blocks_enrolment(string $account): void
    {
        $this->makeLedgerStale($account);

        $c = $this->sales()->classify($account, ['CS 04 2W']);
        $this->assertSame(S::UNAVAILABLE, $c['CS 04 2W']['state'], 'a stale ledger never yields "zero"');
        $this->assertNull($c['CS 04 2W']['l30']);

        $r = $this->make($account);
        $this->assertFalse($r['ok']);
        $this->assertSame(X::SALES_DATA_UNAVAILABLE, $r['kind']);
        $this->assertStringContainsString('not trustworthy', $r['ineligible'][0]['reason']);
        $this->assertSame([], $this->shopify->requests);
    }

    #[DataProvider('accounts')]
    public function test_an_empty_ledger_is_unavailable_not_zero(string $account): void
    {
        $this->emptyLedger($account);
        $c = $this->sales()->classify($account, ['CS 04 2W']);

        $this->assertSame(S::UNAVAILABLE, $c['CS 04 2W']['state']);
        $this->assertStringContainsString('empty', $c['CS 04 2W']['reason']);
    }

    public function test_the_gate_never_serves_a_cached_zero_to_a_write_path(): void
    {
        $this->live();
        $svc = $this->svc();   // ONE service instance, so its snapshot cache is shared by both calls
        $this->assertTrue($svc->salesHealth('shopify_b2c')['healthy']);   // warms the read-only snapshot: "no sales"
        $this->sell('shopify_b2c', 'CS 04 2W', 1, 0);                      // ... and THEN a sale lands

        $r = $svc->create('shopify_b2c', ['code' => 'SAVE05OFF', 'percentage' => 5, 'skus' => ['CS 04 2W']]);
        $this->assertFalse($r['ok']);
        $this->assertSame(X::INELIGIBLE_SALES, $r['kind']);
        $this->assertSame([], $this->shopify->requests);
    }

    public function test_period_labels_that_disagree_with_order_dates_mean_the_sync_is_not_current(): void
    {
        // a sale inside the 30-day window that the sync has not labeled L30 yet: it would be INVISIBLE to the L30 query
        $this->sell('shopify_b2c', 'CS 04 2W', 5, 2, 'paid', null);
        $snap = $this->sales()->snapshot('shopify_b2c');

        $this->assertFalse($snap['healthy']);
        $this->assertStringContainsString('not labeled L30', implode(' ', $snap['problems']));
        $this->assertSame(S::UNAVAILABLE, $this->sales()->classify('shopify_b2c', ['CS 04 2W'])['CS 04 2W']['state']);
        $this->assertFalse($this->make('shopify_b2c')['ok']);
    }

    public function test_stale_data_blocks_every_addition_but_never_leaves_a_known_sale_on_a_coupon(): void
    {
        $id = $this->twoSkuCoupon();
        $this->sell('shopify_b2c', 'CS 04 2W', 2);
        $this->makeLedgerStale('shopify_b2c');
        // the sale line itself is still labeled L30 (it is a real, recorded sale); the ledger as a whole has stopped moving
        DB::table('shopify_b2c_daily_data')->where('sku', 'CS 04 2W')->update(['period' => 'l30']);

        $r = $this->svc()->syncEligibility('shopify_b2c', $id, ['reenroll' => true, 'candidates' => ['ONLY B2C']]);

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertFalse($r['data_health']['healthy']);
        $this->assertSame(['CS 04 2W'], $r['removed'], 'a recorded sale is still removal-grade evidence');
        $this->assertSame([], $r['added'], 'nothing is added while the data cannot be trusted');
        $this->assertSame('ONLY B2C', $r['skipped'][0]['sku']);
        $this->assertSame('unavailable', $r['skipped'][0]['state']);
        $this->assertSame('CS 05 2W', $r['held'][0]['sku'], 'a member that cannot be proven either way is left exactly as it is');
        $this->assertStringContainsString('not trustworthy', $r['message']);
        $this->assertSame(['gid://shopify/ProductVariant/1002'], $this->remoteVariants());
    }

    public function test_stale_data_leaves_unproven_members_untouched_and_blocks_activation(): void
    {
        $id = $this->twoSkuCoupon();
        $this->assertTrue($this->svc()->deactivate('shopify_b2c', $id)['ok']);
        $this->makeLedgerStale('shopify_b2c');

        $sync = $this->svc()->syncEligibility('shopify_b2c', $id);
        $this->assertTrue($sync['ok']);
        $this->assertFalse($sync['changed']);
        $this->assertCount(2, $sync['held']);
        $this->assertSame([], $this->updates());

        $on = $this->svc()->activate('shopify_b2c', $id);
        $this->assertFalse($on['ok']);
        $this->assertSame(X::SALES_DATA_UNAVAILABLE, $on['kind']);
        $this->assertSame('EXPIRED', $this->remote()['status'], 'still deactivated');
    }

    #[DataProvider('accounts')]
    public function test_a_recently_touched_ledger_cannot_disguise_a_missing_refresh(string $account): void
    {
        // The ledger LOOKS alive (a sale an hour ago, rows touched seconds ago) but this app's own complete refresh has not happened
        // for a day. A partial or failed twice-daily sync leaves exactly this picture, so it must not count as proof.
        $this->sell($account, 'SOME OTHER SKU', 1, 0);
        DB::table($this->ledgerTable($account))->update(['updated_at' => now()->toDateTimeString()]);
        $this->markSalesRefreshed($account, 60 * 24);

        $snap = $this->sales()->snapshot($account);
        $this->assertFalse($snap['healthy']);
        $this->assertStringContainsString('last complete sales refresh', implode(' ', $snap['problems']));
        $this->assertSame(S::UNAVAILABLE, $this->sales()->classify($account, ['CS 04 2W'])['CS 04 2W']['state']);
    }

    #[DataProvider('accounts')]
    public function test_no_refresh_stamp_at_all_means_unavailable_never_zero(string $account): void
    {
        DB::table('shopify_coupon_account_states')->where('account', $account)->delete();
        $snap = $this->sales()->snapshot($account);

        $this->assertFalse($snap['healthy']);
        $this->assertStringContainsString('no complete sales refresh', implode(' ', $snap['problems']));
        $this->assertSame(S::UNAVAILABLE, $this->sales()->classify($account, ['CS 04 2W'])['CS 04 2W']['state']);
    }

    public function test_a_failed_latest_refresh_is_named_in_the_reason(): void
    {
        $this->markSalesRefreshed('pls', 90);
        DB::table('shopify_coupon_account_states')->where('account', 'pls')->update(['sales_refresh_ok' => 0, 'sales_refresh_error' => 'exit code 1 (Shopify API Error)']);

        $this->assertStringContainsString('Shopify API Error', implode(' ', $this->sales()->snapshot('pls')['problems']));
    }

    public function test_the_freshness_threshold_is_configurable(): void
    {
        $this->markSalesRefreshed('b5c', 45);
        $this->assertFalse($this->sales()->snapshot('b5c')['healthy'], '45 min is older than the 30 min default');

        config(['shopify_coupons.l30.max_refresh_age_minutes' => 60]);
        $this->sales()->forget();
        $this->assertTrue($this->sales()->snapshot('b5c')['healthy']);
        $this->assertSame(30, (int) (include base_path('config/shopify_coupons.php'))['l30']['max_refresh_age_minutes'], 'documented default when the env is unset');
    }

    // 8 ----------------------------------------------------------------------------------------------------------

    public function test_one_sold_sku_is_removed_while_the_other_zero_sold_skus_and_other_coupons_stay_untouched(): void
    {
        $this->assertTrue($this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W', 'CS 05 2W', 'ONLY B2C'])['ok']);
        $this->assertTrue($this->make('shopify_b2c', 'OTHER10', ['CS 04 2W', 'ONLY B2C'], 10)['ok']);
        $id = $this->couponId('shopify_b2c', 'SAVE05OFF');
        $other = $this->remote('shopify_b2c', 'OTHER10');
        $manual = $this->shopify->seedDiscount($this->host('shopify_b2c'), 'MANUAL10', ['gid://shopify/ProductVariant/1001', 'gid://shopify/ProductVariant/1002'], 0.1);
        $manualBefore = $this->shopify->discounts($this->host('shopify_b2c'))[$manual];

        $this->sell('shopify_b2c', 'CS 05 2W', 1);
        $r = $this->svc()->syncEligibility('shopify_b2c', $id);

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame(['CS 05 2W'], $r['removed']);
        $this->assertSame(['gid://shopify/ProductVariant/1001', 'gid://shopify/ProductVariant/1003'], $this->remoteVariants(), 'the other eligible products are exactly as they were');
        $this->assertSame(['CS 04 2W', 'ONLY B2C'], $r['coupon']['skus']);

        // another coupon of ours and an unrelated, hand-made discount are byte-for-byte unchanged
        $this->assertSame($other['variants'], $this->remote('shopify_b2c', 'OTHER10')['variants']);
        $this->assertSame($manualBefore, $this->shopify->discounts($this->host('shopify_b2c'))[$manual]);

        // a sold SKU is never moved into another coupon: the only change sent was this one removal
        $this->assertCount(1, $this->updates());
        $this->assertSame($this->remote()['id'], $this->updates()[0]['vars']['id']);
        $this->assertSame(['productVariantsToRemove' => ['gid://shopify/ProductVariant/1002']], $this->updates()[0]['vars']['d']['customerGets']['items']['products']);
    }

    public function test_every_write_targets_the_managed_coupon_only_never_an_unrelated_discount(): void
    {
        $id = $this->twoSkuCoupon();
        $manual = $this->shopify->seedDiscount($this->host('shopify_b2c'), 'MANUAL10', ['gid://shopify/ProductVariant/1001'], 0.1);
        $this->sell('shopify_b2c', 'CS 04 2W', 1);

        $this->svc()->syncEligibility('shopify_b2c', $id);
        $this->svc()->deactivate('shopify_b2c', $id);

        foreach ($this->shopify->requests as $q) {
            if (in_array($q['op'], ['discountCodeBasicUpdate', 'discountCodeActivate', 'discountCodeDeactivate'], true)) {
                $this->assertSame($this->remote()['id'], $q['vars']['id']);
                $this->assertNotSame($manual, $q['vars']['id']);
            }
        }
        $this->assertSame('ACTIVE', $this->shopify->discounts($this->host('shopify_b2c'))[$manual]['status']);
        $this->assertSame(['gid://shopify/ProductVariant/1001'], $this->shopify->discounts($this->host('shopify_b2c'))[$manual]['variants']);
    }

    // 9 ----------------------------------------------------------------------------------------------------------

    public function test_each_account_reads_only_its_own_sales_ledger(): void
    {
        $this->assertSame('shopify_b2c_daily_data', S::ledger('shopify_b2c')['table']);
        $this->assertSame('shopify_b2b_daily_data', S::ledger('b5c')['table']);
        $this->assertSame('pls_sales', S::ledger('pls')['table']);

        // the SAME SKU sells in ONE account only
        $this->sell('shopify_b2c', 'CS 04 2W', 3);
        $state = fn (string $a) => $this->sales()->classify($a, ['CS 04 2W'])['CS 04 2W']['state'];
        $this->assertSame([S::SOLD, S::ZERO, S::ZERO], [$state('shopify_b2c'), $state('pls'), $state('b5c')]);

        DB::table('shopify_b2c_daily_data')->where('sku', 'CS 04 2W')->delete();
        $this->sell('pls', 'CS 04 2W', 1);
        $this->assertSame([S::ZERO, S::SOLD, S::ZERO], [$state('shopify_b2c'), $state('pls'), $state('b5c')]);

        DB::table('pls_sales')->where('sku', 'CS 04 2W')->delete();
        $this->sell('b5c', 'CS 04 2W', 1);
        $this->assertSame([S::ZERO, S::ZERO, S::SOLD], [$state('shopify_b2c'), $state('pls'), $state('b5c')]);
    }

    public function test_a_sale_in_one_account_never_blocks_or_removes_the_same_sku_in_another(): void
    {
        foreach (['shopify_b2c', 'pls', 'b5c'] as $a) {
            $this->assertTrue($this->make($a)['ok']);
        }
        $this->sell('shopify_b2c', 'CS 04 2W', 5);   // sells on B2C only
        $this->shopify->requests = [];

        $pls = $this->svc()->syncEligibility('pls', $this->couponId('pls'));
        $b5c = $this->svc()->syncEligibility('b5c', $this->couponId('b5c'));
        $this->assertTrue($pls['ok'] && $b5c['ok']);
        $this->assertFalse($pls['changed']);
        $this->assertFalse($b5c['changed']);
        $this->assertSame([], $this->updates(), 'PLS and B5C coupons keep their SKU');

        $b2c = $this->svc()->syncEligibility('shopify_b2c', $this->couponId('shopify_b2c'));
        $this->assertTrue($b2c['ok'], $b2c['message']);
        $this->assertSame(['CS 04 2W'], $b2c['held_sold'], 'the B2C coupon is the only one that reacts (sole product, so it is deactivated: see the dedicated test)');
        $this->assertSame('deactivated_no_eligible_products', $b2c['coupon_state']);
        $this->assertSame(['gid://shopify/ProductVariant/2001'], $this->remoteVariants('pls'));
        $this->assertSame(['gid://shopify/ProductVariant/3001'], $this->remoteVariants('b5c'));
    }

    public function test_each_account_removal_uses_its_own_variant_id_store_and_token(): void
    {
        foreach (['shopify_b2c', 'pls', 'b5c'] as $a) {
            $this->assertTrue($this->make($a, 'SAVE05OFF', ['CS 04 2W', $a === 'b5c' ? 'WF 8120' : 'CS 05 2W'])['ok']);
        }
        foreach (['shopify_b2c' => 'gid://shopify/ProductVariant/1001', 'pls' => 'gid://shopify/ProductVariant/2001', 'b5c' => 'gid://shopify/ProductVariant/3001'] as $a => $gid) {
            $this->sell($a, 'CS 04 2W', 1);
            $this->shopify->requests = [];
            $r = $this->svc()->syncEligibility($a, $this->couponId($a));
            $this->assertTrue($r['ok'], $r['message']);

            $u = $this->updates();
            $this->assertCount(1, $u);
            $this->assertSame($this->host($a), $u[0]['host']);
            $this->assertSame(self::stores()[$a]['token'], $u[0]['token']);
            $this->assertSame([$gid], $u[0]['vars']['d']['customerGets']['items']['products']['productVariantsToRemove']);
            foreach ($this->shopify->requests as $q) {
                $this->assertSame($this->host($a), $q['host'], 'no request left this account\'s store');
            }
        }
    }

    // 10 ---------------------------------------------------------------------------------------------------------

    public function test_unrelated_discounts_are_never_modified_even_if_a_record_points_at_one(): void
    {
        $this->twoSkuCoupon();
        $manual = $this->shopify->seedDiscount($this->host('shopify_b2c'), 'MANUAL10', ['gid://shopify/ProductVariant/1001', 'gid://shopify/ProductVariant/1002'], 0.1);
        $before = $this->shopify->discounts($this->host('shopify_b2c'))[$manual];
        // a corrupted record: our coupon now claims the UNRELATED discount's id
        ShopifyCoupon::query()->update(['discount_id' => $manual]);
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $this->shopify->requests = [];

        foreach ([
            $this->svc()->syncEligibility('shopify_b2c', $this->couponId()),
            $this->svc()->removeItems('shopify_b2c', $this->couponId(), ['CS 04 2W']),
            $this->svc()->deactivate('shopify_b2c', $this->couponId()),
            $this->svc()->update('shopify_b2c', $this->couponId(), ['percentage' => 9]),
        ] as $r) {
            $this->assertFalse($r['ok']);
            $this->assertSame(X::UNMANAGED, $r['kind']);
            $this->assertStringContainsString('NOT touched', $r['message']);
        }
        $this->assertSame([], $this->shopify->mutations(), 'not a single write was sent');
        $this->assertSame($before, $this->shopify->discounts($this->host('shopify_b2c'))[$manual]);
    }

    public function test_a_coupon_that_also_targets_whole_products_or_lists_more_than_100_variants_is_not_modified(): void
    {
        $id = $this->twoSkuCoupon();
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $remoteId = $this->remote()['id'];

        foreach (['whole_products', 'variants_overflow'] as $flag) {
            $this->shopify->setDiscount($this->host('shopify_b2c'), $remoteId, $flag, true);
            $r = $this->svc()->syncEligibility('shopify_b2c', $id);
            $this->assertFalse($r['ok'], $flag);
            $this->assertSame(X::UNMANAGED, $r['kind'], $flag);
            $this->shopify->setDiscount($this->host('shopify_b2c'), $remoteId, $flag, false);
        }
        $this->assertSame([], $this->updates());
    }

    // 11 ---------------------------------------------------------------------------------------------------------

    public function test_a_removal_shopify_accepts_but_does_not_perform_is_reported_as_failed(): void
    {
        $id = $this->twoSkuCoupon();
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $this->shopify->set($this->host('shopify_b2c'), 'remove_noop', true);   // Shopify answers "ok" but the variant stays

        $r = $this->svc()->syncEligibility('shopify_b2c', $id);

        $this->assertFalse($r['ok']);
        $this->assertSame(X::VERIFICATION_FAILED, $r['kind']);
        $this->assertStringContainsString('NOT reported as done', $r['message']);
        $this->assertFalse($r['changed']);
        $this->assertContains('gid://shopify/ProductVariant/1001', $this->remoteVariants(), 'the sold SKU really is still on Shopify');
        $this->assertSame('drift', ShopifyCoupon::query()->first()->sync_status);
        $this->assertSame([], ShopifyCouponItem::query()->where('state', 'removed_sold')->pluck('sku')->all(), 'never recorded as removed');
        $this->assertFalse($r['coupon']['confirmed']);
    }

    public function test_a_failed_manual_removal_is_not_success_either(): void
    {
        $id = $this->twoSkuCoupon();
        $this->shopify->set($this->host('shopify_b2c'), 'remove_noop', true);
        $r = $this->svc()->removeItems('shopify_b2c', $id, ['CS 05 2W']);

        $this->assertFalse($r['ok']);
        $this->assertSame(X::VERIFICATION_FAILED, $r['kind']);
    }

    public function test_shopify_refusing_the_removal_with_a_user_error_is_failure_and_keeps_the_coupon_verified(): void
    {
        $id = $this->twoSkuCoupon();
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $this->shopify->set($this->host('shopify_b2c'), 'update_user_error', true);

        $r = $this->svc()->syncEligibility('shopify_b2c', $id);

        $this->assertFalse($r['ok']);
        $this->assertSame(X::INVALID_ITEMS, $r['kind']);
        $c = ShopifyCoupon::query()->first();
        $this->assertSame('verified', $c->sync_status, 'a refused change changed nothing, so the record stays verified');
        $this->assertNotNull($c->last_error);
        $this->assertSame(['CS 04 2W', 'CS 05 2W'], ShopifyCouponItem::query()->orderBy('sku')->pluck('sku')->all());
    }

    // 12 ---------------------------------------------------------------------------------------------------------

    public function test_an_api_failure_never_corrupts_a_verified_coupon_record(): void
    {
        $id = $this->twoSkuCoupon();
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $snapshot = fn () => [
            ShopifyCoupon::query()->first()->only(['discount_id', 'percentage', 'code', 'shop_domain', 'title']),
            ShopifyCouponItem::query()->orderBy('id')->get(['sku', 'variant_gid', 'state'])->toArray(),
        ];
        $before = $snapshot();

        $scenarios = [
            'http500' => fn () => $this->shopify->set($this->host('shopify_b2c'), 'http500_on_mutation', true),
            'timeout' => fn () => $this->shopify->set($this->host('shopify_b2c'), 'timeout_on_mutation', true),
            'throttled' => fn () => $this->shopify->set($this->host('shopify_b2c'), 'throttle_mutation', 99),
        ];
        foreach ($scenarios as $name => $arm) {
            $arm();
            $r = $this->svc()->syncEligibility('shopify_b2c', $id);

            $this->assertFalse($r['ok'], $name);
            $this->assertSame($before, $snapshot(), $name.': the record\'s content is untouched');
            $this->assertNotSame('failed', ShopifyCoupon::query()->first()->sync_status, $name);
            $this->assertNotNull(ShopifyCoupon::query()->first()->last_error, $name);
            $this->shopify->set($this->host('shopify_b2c'), 'http500_on_mutation', false);
            $this->shopify->set($this->host('shopify_b2c'), 'timeout_on_mutation', false);
            $this->shopify->set($this->host('shopify_b2c'), 'throttle_mutation', 0);
            $this->assertTrue($this->svc()->refresh('shopify_b2c', $id)['ok'], $name.': a refresh restores "verified"');
            $this->assertSame('verified', ShopifyCoupon::query()->first()->sync_status, $name);
        }
        $this->assertContains('gid://shopify/ProductVariant/1001', $this->remoteVariants(), 'Shopify never changed during any failure');
    }

    public function test_a_removal_applied_by_shopify_but_lost_in_the_reply_is_recovered_without_a_false_success(): void
    {
        $id = $this->twoSkuCoupon();
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $this->shopify->set($this->host('shopify_b2c'), 'http500_after_apply', true);   // applied, then a 500

        $r = $this->svc()->syncEligibility('shopify_b2c', $id);
        $this->assertFalse($r['ok'], 'the caller got an error, so it is never reported as success');
        $this->assertSame(['CS 05 2W'], array_map(fn ($v) => $this->shopify->stores[$this->host('shopify_b2c')]['variants'][$v], $this->remoteVariants()));
        $this->assertCount(2, ShopifyCouponItem::query()->get(), 'the local record still shows what was last VERIFIED');
        $this->assertSame('drift', ShopifyCoupon::query()->first()->sync_status);

        // the next run reads Shopify first, sees the SKU is already gone, and re-aligns the record. No second removal is sent.
        $mut = count($this->shopify->mutations());
        $again = $this->svc()->syncEligibility('shopify_b2c', $id);
        $this->assertTrue($again['ok'], $again['message']);
        $this->assertCount($mut, $this->shopify->mutations());
        $this->assertSame('verified', ShopifyCoupon::query()->first()->sync_status);
        $this->assertSame(['CS 05 2W'], $again['coupon']['skus']);
        $this->assertSame(['CS 04 2W'], $again['coupon']['removed_sold_skus']);
    }

    public function test_a_failed_read_back_after_the_removal_is_not_success(): void
    {
        $id = $this->twoSkuCoupon();
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $this->shopify->set($this->host('shopify_b2c'), 'fail_read_after_write', 99);

        $r = $this->svc()->syncEligibility('shopify_b2c', $id);

        $this->assertFalse($r['ok']);
        $this->assertSame(X::VERIFICATION_FAILED, $r['kind']);
        $this->assertStringContainsString('NOT reported as done', $r['message']);
        $this->assertSame([], ShopifyCouponItem::query()->where('state', 'removed_sold')->get()->all());
    }

    // the last eligible product ----------------------------------------------------------------------------------

    public function test_when_every_product_sold_the_coupon_is_deactivated_never_emptied(): void
    {
        $this->assertTrue($this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W'])['ok']);
        $id = $this->couponId();
        $this->sell('shopify_b2c', 'CS 04 2W', 1);

        $r = $this->svc()->syncEligibility('shopify_b2c', $id);

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame('deactivated_no_eligible_products', $r['coupon_state']);
        $this->assertSame(['discountCodeBasicCreate', 'discountCodeDeactivate'], $this->shopify->mutations());
        $this->assertSame([], $this->updates(), 'an update that would leave an EMPTY product list is never sent');
        $this->assertSame('EXPIRED', $this->remote()['status']);
        $this->assertSame(['CS 04 2W'], $r['held_sold']);
        $this->assertFalse($r['coupon']['confirmed'] && $r['coupon']['desired_state'] === 'active');
        $this->assertSame('inactive', $r['coupon']['desired_state']);

        // an inactive coupon holding only sold SKUs: nothing more to send, and it cannot be switched back on
        $again = $this->svc()->syncEligibility('shopify_b2c', $id);
        $this->assertTrue($again['ok']);
        $this->assertSame('inactive_no_eligible_products', $again['coupon_state']);
        $this->assertCount(2, $this->shopify->mutations());
        $on = $this->svc()->activate('shopify_b2c', $id);
        $this->assertFalse($on['ok']);
        $this->assertSame(X::INELIGIBLE_SALES, $on['kind']);
        $this->assertSame('EXPIRED', $this->remote()['status']);

        // add-by-hand is refused while a sold SKU is still on it, the sync swaps them in ONE update and the coupon never empties
        $this->assertSame(X::INELIGIBLE_SALES, $this->svc()->addItems('shopify_b2c', $id, ['CS 05 2W'])['kind']);
        $swap = $this->svc()->syncEligibility('shopify_b2c', $id, ['candidates' => ['CS 05 2W']]);
        $this->assertTrue($swap['ok'], $swap['message']);
        $this->assertSame(['CS 04 2W'], $swap['removed']);
        $this->assertSame(['CS 05 2W'], $swap['added']);
        $this->assertSame(['gid://shopify/ProductVariant/1002'], $this->remoteVariants());
        $this->assertSame(['productVariantsToAdd' => ['gid://shopify/ProductVariant/1002'], 'productVariantsToRemove' => ['gid://shopify/ProductVariant/1001']], $this->updates()[0]['vars']['d']['customerGets']['items']['products']);

        $this->assertTrue($this->svc()->activate('shopify_b2c', $id)['ok']);
        $this->assertSame('ACTIVE', $this->remote()['status']);
    }

    public function test_the_dry_run_of_a_last_product_sale_plans_a_deactivation_and_sends_nothing(): void
    {
        $this->assertTrue($this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W'])['ok']);
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        config(['shopify_coupons.live_writes' => false]);
        $n = count($this->shopify->mutations());

        $r = $this->svc()->syncEligibility('shopify_b2c', $this->couponId());

        $this->assertTrue($r['ok']);
        $this->assertTrue($r['dry_run']);
        $this->assertSame('discountCodeDeactivate', $r['planned']['mutation']);
        $this->assertCount($n, $this->shopify->mutations());
        $this->assertSame('ACTIVE', $this->remote()['status']);
    }

    public function test_the_manual_removal_of_the_last_product_stays_refused(): void
    {
        $this->assertTrue($this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W'])['ok']);
        $r = $this->svc()->removeItems('shopify_b2c', $this->couponId(), ['CS 04 2W']);

        $this->assertFalse($r['ok']);
        $this->assertSame(X::INVALID_INPUT, $r['kind']);
        $this->assertSame([], $this->updates());
    }

    // gates ------------------------------------------------------------------------------------------------------

    public function test_activation_requires_every_product_to_be_l30_zero_right_now(): void
    {
        $id = $this->twoSkuCoupon();
        $this->assertTrue($this->svc()->deactivate('shopify_b2c', $id)['ok']);
        $this->sell('shopify_b2c', 'CS 05 2W', 1);

        $r = $this->svc()->activate('shopify_b2c', $id);
        $this->assertFalse($r['ok']);
        $this->assertSame(X::INELIGIBLE_SALES, $r['kind']);
        $this->assertSame('CS 05 2W', $r['ineligible'][0]['sku']);
        $this->assertSame('EXPIRED', $this->remote()['status']);

        $this->assertTrue($this->svc()->syncEligibility('shopify_b2c', $id)['ok']);
        $this->assertTrue($this->svc()->activate('shopify_b2c', $id)['ok']);
    }

    public function test_an_update_of_percentage_or_dates_never_adds_or_removes_products(): void
    {
        $id = $this->twoSkuCoupon();
        $this->sell('shopify_b2c', 'CS 04 2W', 1);   // a sold member does not turn a % change into a product change
        $r = $this->svc()->update('shopify_b2c', $id, ['percentage' => 8]);

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertArrayNotHasKey('items', $this->updates()[0]['vars']['d']['customerGets']);
        $this->assertCount(2, $this->remoteVariants());
    }

    public function test_no_discount_is_ever_deleted(): void
    {
        $code = '';
        foreach (glob(base_path('app/Services/ShopifyCoupons/*.php')) as $f) {
            $code .= file_get_contents($f);
        }
        $this->assertDoesNotMatchRegularExpression('/discount\w*Delete|discountCodeBulkDelete|codeDiscountDelete/i', $code);
        $this->assertSame(4, preg_match_all('/\'mutation\(/', $code), 'still exactly four mutation documents');
    }

    public function test_the_sales_calculation_never_reads_a_cross_account_or_calendar_month_source(): void
    {
        $code = '';
        foreach (token_get_all((string) file_get_contents(base_path('app/Services/ShopifyCoupons/ShopifyCouponSales.php'))) as $t) {
            if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= is_array($t) ? $t[1] : $t;
        }
        // shopify_skus.quantity is "OV L30" (all channels), pls_products.p_l30 / business_5core_products.b5c_l30 are the PREVIOUS CALENDAR MONTH
        $this->assertDoesNotMatchRegularExpression('/shopify_skus|ShopifySku::query|p_l30|b5c_l30|business_5core|pls_products|shopify_raw_orders/', $code);
    }

    // canonical calculation --------------------------------------------------------------------------------------

    public function test_b2c_l30_matches_the_b2c_pricing_page_calculation(): void
    {
        $this->sell('shopify_b2c', 'CS 04 2W', 2, 3);
        $this->sell('shopify_b2c', 'CS 04 2W', 1, 10, 'refunded');
        $this->sell('shopify_b2c', 'CS 05 2W', 4, 20, 'cancelled');
        $this->sell('shopify_b2c', 'ONLY B2C', 3, 40);            // older than 30 days: labeled l60, not L30

        $ctl = (new \ReflectionClass(\App\Http\Controllers\MarketPlace\Shopifyb2cController::class))->newInstanceWithoutConstructor();
        $m = new \ReflectionMethod($ctl, 'shopifyB2cL30QtyBySku');
        $m->setAccessible(true);
        $page = $m->invoke($ctl);

        $mine = $this->sales()->classify('shopify_b2c', ['CS 04 2W', 'CS 05 2W', 'ONLY B2C']);
        foreach (['CS 04 2W', 'CS 05 2W', 'ONLY B2C'] as $sku) {
            $this->assertSame((int) ($page[strtoupper($sku)] ?? 0), (int) $mine[$sku]['l30'], 'same L30 as the page for '.$sku);
        }
        $this->assertSame(2, $mine['CS 04 2W']['l30'], 'refunded lines are not sold');
        $this->assertSame(4, $mine['CS 05 2W']['l30'], 'the B2C page counts cancelled lines, so does the gate');
        $this->assertSame(S::ZERO, $mine['ONLY B2C']['state']);
    }

    public function test_b5c_l30_matches_the_b2b_page_calculation_countable_sales(): void
    {
        $this->sell('b5c', 'CS 04 2W', 2, 3);
        $this->sell('b5c', 'CS 04 2W', 1, 4, 'refunded');
        $this->sell('b5c', 'CS 05 2W', 4, 5, 'cancelled');
        $this->sell('b5c', 'WF 8120', 1, 6, 'canceled');

        $page = ShopifyB2BDailyData::query()->where('period', 'l30')->countableSales()->selectRaw('sku, SUM(quantity) as total_quantity')->groupBy('sku')->pluck('total_quantity', 'sku');
        $mine = $this->sales()->classify('b5c', ['CS 04 2W', 'CS 05 2W', 'WF 8120']);
        $this->assertSame((int) $page['CS 04 2W'], $mine['CS 04 2W']['l30']);
        $this->assertSame(2, $mine['CS 04 2W']['l30']);
        $this->assertArrayNotHasKey('CS 05 2W', $page->all());
        $this->assertSame(S::ZERO, $mine['CS 05 2W']['state'], 'cancelled is not countable on the B2B page');
        $this->assertSame(S::ZERO, $mine['WF 8120']['state']);
    }

    public function test_the_gate_is_stricter_than_the_pages_where_a_page_would_drop_a_sale(): void
    {
        // the page's `financial_status != refunded` silently drops NULL-status lines; the gate counts them as sold
        $this->sell('shopify_b2c', 'CS 04 2W', 2, 3, null);
        $this->assertSame(S::SOLD, $this->sales()->classify('shopify_b2c', ['CS 04 2W'])['CS 04 2W']['state']);
    }

    public function test_the_windows_include_today_and_exactly_the_last_30_days(): void
    {
        // B2C / B5C follow the sync's label (order_date >= today-30)
        $this->sell('shopify_b2c', 'CS 04 2W', 1, 0);
        $this->sell('shopify_b2c', 'CS 05 2W', 1, 30);
        $this->sell('shopify_b2c', 'ONLY B2C', 1, 31);
        $c = $this->sales()->classify('shopify_b2c', ['CS 04 2W', 'CS 05 2W', 'ONLY B2C']);
        $this->assertSame([S::SOLD, S::SOLD, S::ZERO], [$c['CS 04 2W']['state'], $c['CS 05 2W']['state'], $c['ONLY B2C']['state']]);

        // PLS: the union of Channel Master's window (30 complete days to yesterday) and the L7 style window (to today)
        $this->sell('pls', 'CS 04 2W', 1, 0);
        $this->sell('pls', 'CS 05 2W', 1, 30);
        $this->sell('pls', 'ONLY B2C', 1, 33);
        $p = $this->sales()->classify('pls', ['CS 04 2W', 'CS 05 2W', 'ONLY B2C']);
        $this->assertSame([S::SOLD, S::SOLD, S::ZERO], [$p['CS 04 2W']['state'], $p['CS 05 2W']['state'], $p['ONLY B2C']['state']]);
    }

    public function test_sku_spelling_cannot_hide_a_sale(): void
    {
        $this->sell('shopify_b2c', 'cs-04  2w', 1);
        $this->sell('pls', "CS\u{00A0}04 2W", 1);
        $this->sell('b5c', 'CS042W', 1);

        foreach (['shopify_b2c', 'pls', 'b5c'] as $a) {
            $this->assertSame(S::SOLD, $this->sales()->classify($a, ['CS 04 2W'])['CS 04 2W']['state'], $a);
        }
    }

    public function test_a_hundred_variant_coupon_is_cleaned_in_one_verified_update(): void
    {
        $variants = [];
        for ($i = 1; $i <= 100; $i++) {
            $variants['gid://shopify/ProductVariant/'.(5000 + $i)] = 'BULK '.$i;
        }
        $store = &$this->shopify->stores[$this->host('shopify_b2c')];
        $store['variants'] += $variants;
        unset($store);
        $this->assertTrue($this->make('shopify_b2c', 'BIG100', array_values($variants))['ok']);
        $this->assertCount(100, $this->remoteVariants('shopify_b2c', 'BIG100'));

        foreach ([3, 17, 42, 99] as $n) {
            $this->sell('shopify_b2c', 'BULK '.$n, 1);
        }
        $r = $this->svc()->syncEligibility('shopify_b2c', $this->couponId('shopify_b2c', 'BIG100'));

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertCount(4, $r['removed']);
        $this->assertCount(96, $this->remoteVariants('shopify_b2c', 'BIG100'));
        $this->assertCount(1, $this->updates());
        $this->assertCount(4, $this->updates()[0]['vars']['d']['customerGets']['items']['products']['productVariantsToRemove']);
        $this->assertCount(96, $r['coupon']['skus']);
    }

    // entry points -----------------------------------------------------------------------------------------------

    public function test_the_dry_run_removal_plans_exactly_the_sold_variant_and_sends_nothing(): void
    {
        $id = $this->twoSkuCoupon();
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        config(['shopify_coupons.live_writes' => false]);
        $n = count($this->shopify->mutations());

        $r = $this->svc()->syncEligibility('shopify_b2c', $id);

        $this->assertTrue($r['ok']);
        $this->assertTrue($r['dry_run']);
        $this->assertSame(['productVariantsToRemove' => ['gid://shopify/ProductVariant/1001']], $r['planned']['customerGets']['items']['products']);
        $this->assertCount($n, $this->shopify->mutations());
        $this->assertCount(2, $this->remoteVariants());
        $this->assertSame(1, ShopifyCouponAuditLog::query()->where('action', 'l30_sync')->where('dry_run', 1)->count());
    }

    public function test_the_report_is_read_only_and_classifies_every_member(): void
    {
        $id = $this->twoSkuCoupon();
        $this->sell('shopify_b2c', 'CS 04 2W', 6);
        $n = count($this->shopify->mutations());
        $r = $this->svc()->eligibilityReport('shopify_b2c', $id);

        $this->assertTrue($r['ok']);
        $this->assertSame(['CS 04 2W'], $r['sold']);
        $this->assertSame(['sold', 'zero'], array_column($r['members'], 'state'));
        $this->assertSame(6, $r['members'][0]['l30']);
        $this->assertTrue($r['data_health']['healthy']);
        $this->assertCount($n, $this->shopify->mutations());
    }

    public function test_sync_all_works_account_by_account_and_skips_unconfirmed_coupons(): void
    {
        $this->assertTrue($this->make('shopify_b2c', 'COUPON_A1', ['CS 04 2W', 'CS 05 2W'])['ok']);
        $this->assertTrue($this->make('shopify_b2c', 'COUPON_A2', ['CS 05 2W', 'ONLY B2C'])['ok']);
        $this->assertTrue($this->make('pls', 'COUPON_P1', ['CS 04 2W', 'CS 05 2W'])['ok']);
        ShopifyCoupon::query()->create(['account' => 'shopify_b2c', 'shop_domain' => $this->host('shopify_b2c'), 'code' => 'PENDING1', 'title' => 'x', 'percentage' => 5, 'starts_at' => now()->toDateTimeString(), 'sync_status' => 'pending']);
        $this->sell('shopify_b2c', 'CS 05 2W', 1);

        $r = $this->svc()->syncAllEligibility('shopify_b2c');

        $this->assertTrue($r['ok']);
        $this->assertSame(2, $r['coupons']);
        $this->assertSame(1, $r['skipped_unconfirmed']);
        $this->assertSame(['CS 04 2W'], $this->svc()->list('shopify_b2c')[2]['skus'] ?? $this->svc()->list('shopify_b2c')[1]['skus']);
        $this->assertCount(2, $this->remoteVariants('pls', 'COUPON_P1'), 'the PLS coupon was not part of the B2C run');
        foreach ($this->updates() as $u) {
            $this->assertSame($this->host('shopify_b2c'), $u['host']);
        }
    }

    public function test_the_artisan_command_is_a_dry_run_by_default_and_prints_the_data_health(): void
    {
        $id = $this->twoSkuCoupon();
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        config(['shopify_coupons.live_writes' => false]);
        $n = count($this->shopify->mutations());

        $this->artisan('shopify:coupon-l30', ['account' => 'shopify_b2c'])
            ->expectsOutputToContain('DRY RUN')
            ->expectsOutputToContain('FRESH')
            ->assertExitCode(0);
        $this->assertCount($n, $this->shopify->mutations());

        $this->artisan('shopify:coupon-l30', ['account' => 'nope'])->assertExitCode(2);
        $this->assertGreaterThan(0, $id);
    }

    public function test_controller_routes_report_ineligible_as_422_and_unavailable_as_503(): void
    {
        $ctl = app(ShopifyCouponsController::class);
        $post = fn (array $d) => $ctl->store(Request::create('/x', 'POST', $d + ['confirm' => 1, 'code' => 'SAVE05OFF', 'percentage' => 5, 'skus' => 'CS 04 2W']), 'shopify_b2c');

        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $sold = $post([]);
        $this->assertSame(422, $sold->getStatusCode());
        $this->assertSame('ineligible_sales', $sold->getData(true)['kind']);

        DB::table('shopify_b2c_daily_data')->where('sku', 'CS 04 2W')->delete();
        $this->makeLedgerStale('shopify_b2c');
        $stale = $post([]);
        $this->assertSame(503, $stale->getStatusCode());
        $this->assertSame('sales_data_unavailable', $stale->getData(true)['kind']);

        $this->assertSame(422, $ctl->syncEligibility(Request::create('/x', 'POST', []), 'shopify_b2c', 1)->getStatusCode(), 'writes need confirm=1');
    }

    public function test_the_failure_is_audited_per_account_without_any_token(): void
    {
        $this->sell('pls', 'CS 04 2W', 1);
        $this->make('pls');
        $this->make('shopify_b2c');

        $log = ShopifyCouponAuditLog::query()->where('ok', 0)->first();
        $this->assertSame('pls', $log->account);
        $this->assertSame(X::INELIGIBLE_SALES, $log->kind);
        $this->assertSame('CS 04 2W', $log->details['ineligible'][0]['sku']);
        foreach (self::stores() as $s) {
            $this->assertStringNotContainsString($s['token'], json_encode(ShopifyCouponAuditLog::query()->get()->toArray()));
        }
    }
}

/** Test-only readable constants for item states (the service uses the same literal strings). */
final class ShopifyCouponItemState
{
    public const REMOVED = 'removed_sold';
}
