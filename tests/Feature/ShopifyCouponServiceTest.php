<?php

namespace Tests\Feature;

use App\Http\Controllers\MarketPlace\ShopifyCouponsController;
use App\Models\ShopifyCoupon;
use App\Models\ShopifyCouponAuditLog;
use App\Models\ShopifyCouponItem;
use App\Services\ShopifyCoupons\ShopifyCouponClient;
use App\Services\ShopifyCoupons\ShopifyCouponException as X;
use App\Services\ShopifyCoupons\ShopifyCouponService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * REAL Shopify coupons (discount codes) for B2C / PLS / B5C.
 *
 * SAFETY: no real Shopify call is possible (Http::fake catch-all, fake host names, fake tokens) and the five tables are
 * MySQL TEMPORARY tables that shadow the real ones on this test's own connection, so no production/dev data is touched.
 *   php -d memory_limit=1G vendor/bin/phpunit tests/Feature/ShopifyCouponServiceTest.php
 */
class ShopifyCouponServiceTest extends ShopifyCouponTestCase
{
    // 1 ----------------------------------------------------------------------------------------------------------

    #[DataProvider('accounts')]
    public function test_creates_a_real_coupon_and_confirms_it_with_a_read_back(string $account): void
    {
        $r = $this->make($account);

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertTrue($r['created']);
        $this->assertFalse($r['dry_run']);
        $this->assertSame(['discountCodeBasicCreate'], $this->shopify->mutations());
        $this->assertGreaterThan(0, $this->shopify->count('codeDiscountNode'), 'a read-after-write must follow the mutation');

        $c = $r['coupon'];
        $this->assertSame('real_coupon', $c['type']);
        $this->assertTrue($c['confirmed']);
        $this->assertSame('verified', $c['sync_status']);
        $this->assertSame('SAVE05OFF', $c['code']);
        $this->assertSame(5.0, $c['percentage']);
        $this->assertSame($this->host($account), $c['shop_domain']);
        $this->assertStringStartsWith('gid://shopify/DiscountCodeNode/', $c['discount_id']);
        $this->assertSame(['CS 04 2W'], $c['skus']);

        // what was sent: a code discount, % as a fraction, specific variants only, all buyers
        $sent = collect($this->shopify->requests)->firstWhere('op', 'discountCodeBasicCreate')['vars']['d'];
        $this->assertSame('SAVE05OFF', $sent['code']);
        $this->assertEquals(0.05, $sent['customerGets']['value']['percentage']);
        $this->assertCount(1, $sent['customerGets']['items']['products']['productVariantsToAdd']);
        $this->assertSame(['all' => 'ALL'], $sent['context']);
        $this->assertArrayHasKey('startsAt', $sent);
        $this->assertArrayHasKey('endsAt', $sent);
        // pinned, supported API version
        foreach ($this->shopify->requests as $q) {
            $this->assertStringContainsString('/admin/api/2026-10/graphql.json', $q['url']);
        }
    }

    public function test_default_is_a_dry_run_and_never_sends_a_mutation(): void
    {
        $this->assertFalse(config('shopify_coupons.live_writes'));
        $r = $this->svc()->create('shopify_b2c', ['code' => 'SAVE05OFF', 'percentage' => 5, 'skus' => ['CS 04 2W']]);

        $this->assertTrue($r['ok']);
        $this->assertTrue($r['dry_run']);
        $this->assertStringContainsString('DRY RUN', $r['message']);
        $this->assertSame([], $this->shopify->mutations());
        $this->assertSame(0, ShopifyCoupon::query()->count(), 'a dry run records no coupon');
        $this->assertArrayNotHasKey('coupon', $r);
        $this->assertSame(1, ShopifyCouponAuditLog::query()->where('dry_run', 1)->count());
    }

    // 2 / 3 ------------------------------------------------------------------------------------------------------

    public function test_missing_write_discounts_is_reported_and_nothing_is_sent(): void
    {
        $this->shopify->set($this->host('pls'), 'scopes', ['read_products', 'read_discounts']);
        $r = $this->make('pls');

        $this->assertFalse($r['ok']);
        $this->assertSame(X::MISSING_SCOPE, $r['kind']);
        $this->assertSame(['write_discounts'], $r['missing_scopes']);
        $this->assertStringContainsString('write_discounts', $r['message']);
        $this->assertSame([], $this->shopify->mutations());
        $this->assertSame(0, ShopifyCoupon::query()->count());
        // the other accounts are unaffected (per account, not global)
        $this->assertTrue($this->make('shopify_b2c', 'OK1')['ok']);
    }

    public function test_missing_read_discounts_is_reported(): void
    {
        $this->shopify->set($this->host('b5c'), 'scopes', ['read_products']);
        $r = $this->make('b5c');

        $this->assertFalse($r['ok']);
        $this->assertSame(X::MISSING_SCOPE, $r['kind']);
        $this->assertEqualsCanonicalizing(['write_discounts', 'read_discounts'], $r['missing_scopes']);
        $this->assertSame([], $this->shopify->mutations());
    }

    public function test_read_discounts_denied_by_shopify_itself_is_a_missing_scope_not_a_crash(): void
    {
        $this->make('shopify_b2c');
        $id = $this->couponId();
        $this->shopify->set($this->host('shopify_b2c'), 'deny_query', 'read'); // scopes list claims it, Shopify refuses the read
        $r = $this->svc()->refresh('shopify_b2c', $id);

        $this->assertFalse($r['ok']);
        $this->assertSame(X::MISSING_SCOPE, $r['kind']);
        $this->assertContains('read_discounts', $r['missing_scopes']);
    }

    public function test_write_scope_denied_by_shopify_on_the_mutation_is_reported(): void
    {
        // the scope list claims write_discounts, but Shopify answers ACCESS_DENIED on the mutation itself
        $this->shopify->set($this->host('shopify_b2c'), 'deny_mutation', true);
        $r = $this->make();

        $this->assertFalse($r['ok']);
        $this->assertSame(X::MISSING_SCOPE, $r['kind']);
        $this->assertSame(['write_discounts'], $r['missing_scopes']);
        $this->assertSame(1, $this->shopify->count('discountCodeBasicCreate'), 'not retried');
        $this->assertSame('failed', ShopifyCoupon::query()->first()->sync_status);
        $this->assertNull(ShopifyCoupon::query()->first()->discount_id);
    }

    public function test_check_scopes_reports_each_account_separately(): void
    {
        $this->shopify->set($this->host('pls'), 'scopes', ['read_products']);
        $b2c = $this->svc()->checkScopes('shopify_b2c');
        $pls = $this->svc()->checkScopes('pls');
        $b5c = $this->svc()->checkScopes('b5c');

        $this->assertTrue($b2c['ok']);
        $this->assertFalse($pls['ok']);
        $this->assertEqualsCanonicalizing(['write_discounts', 'read_discounts'], $pls['missing_scopes']);
        $this->assertTrue($b5c['ok']);
        $this->assertSame($this->host('pls'), $pls['shop']);
        $this->assertSame('2026-10', $pls['api_version']);
        $this->assertSame([], $this->shopify->mutations(), 'checking permissions is read-only');
    }

    // 4 ----------------------------------------------------------------------------------------------------------

    public function test_invalid_credentials_fail_clearly_and_create_nothing(): void
    {
        config(['services.shopify_b5c.access_token' => 'tok-WRONG']);
        $r = $this->make('b5c');

        $this->assertFalse($r['ok']);
        $this->assertSame(X::INVALID_CREDENTIALS, $r['kind']);
        $this->assertStringContainsString('401', $r['message']);
        $this->assertSame(0, ShopifyCoupon::query()->count());
        $this->assertSame([], $this->shopify->mutations());
    }

    public function test_missing_credentials_are_reported_not_skipped(): void
    {
        config(['services.shopify_b5c.access_token' => null, 'services.shopify_b5c.password' => null]);
        $r = $this->make('b5c');

        $this->assertFalse($r['ok']);
        $this->assertSame(X::MISSING_CREDENTIALS, $r['kind']);
        $this->assertStringContainsString('BUSINESS_5CORE_SHOPIFY', $r['message']);
        $this->assertSame([], $this->shopify->requests);
    }

    public function test_unknown_account_is_rejected(): void
    {
        $r = $this->svc()->create('amazon', ['code' => 'X', 'percentage' => 5, 'skus' => ['A']]);
        $this->assertFalse($r['ok']);
        $this->assertSame(X::INVALID_INPUT, $r['kind']);
        $this->assertSame([], $this->shopify->requests);
    }

    // 5 ----------------------------------------------------------------------------------------------------------

    public function test_unknown_sku_is_rejected_and_nothing_is_created(): void
    {
        $r = $this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W', 'NO SUCH SKU']);

        $this->assertFalse($r['ok']);
        $this->assertSame(X::INVALID_ITEMS, $r['kind']);
        $this->assertSame([['sku' => 'NO SUCH SKU', 'reason' => 'SKU not found in the Shopify B2C store']], $r['invalid']);
        $this->assertSame([], $this->shopify->mutations());
        $this->assertSame(0, ShopifyCoupon::query()->count());
    }

    public function test_a_stale_local_variant_id_is_rejected_by_reading_it_from_the_store(): void
    {
        // shopify_skus says STALE SKU -> variant 999, but that variant does not exist in the B2C store
        $r = $this->make('shopify_b2c', 'SAVE05OFF', ['STALE SKU']);

        $this->assertFalse($r['ok']);
        $this->assertSame(X::INVALID_ITEMS, $r['kind']);
        $this->assertSame('STALE SKU', $r['invalid'][0]['sku']);
        $this->assertSame([], $this->shopify->mutations());
    }

    public function test_a_sku_that_only_exists_in_another_account_is_rejected(): void
    {
        // ONLY B2C is mapped locally for the main store. PLS must NOT use that table (and the PLS store has no such SKU).
        $r = $this->make('pls', 'SAVE05OFF', ['ONLY B2C']);

        $this->assertFalse($r['ok']);
        $this->assertSame(X::INVALID_ITEMS, $r['kind']);
        $this->assertSame([], $this->shopify->mutations());
    }

    public function test_shopify_refusing_a_variant_is_reported_as_invalid_items(): void
    {
        $this->assertTrue($this->make('b5c')['ok']);
        $id = $this->couponId('b5c');
        // the variant is found in the store but Shopify refuses it when it is attached to the discount
        $this->shopify->set($this->host('b5c'), 'reject_variants', true);
        $r = $this->svc()->addItems('b5c', $id, ['WF 8120']);

        $this->assertFalse($r['ok']);
        $this->assertSame(X::INVALID_ITEMS, $r['kind']);
        $this->assertStringContainsString('Product variant does not exist', $r['message']);
        $this->assertSame(['CS 04 2W'], $this->svc()->list('b5c')[0]['skus'], 'local record unchanged');
    }

    public function test_input_validation(): void
    {
        $this->live();
        foreach ([
            ['code' => 'ab', 'percentage' => 5, 'skus' => ['CS 04 2W']],
            ['code' => 'BAD CODE!', 'percentage' => 5, 'skus' => ['CS 04 2W']],
            ['code' => 'SAVE05OFF', 'percentage' => 0, 'skus' => ['CS 04 2W']],
            ['code' => 'SAVE05OFF', 'percentage' => 95, 'skus' => ['CS 04 2W']],
            ['code' => 'SAVE05OFF', 'percentage' => 'x', 'skus' => ['CS 04 2W']],
            ['code' => 'SAVE05OFF', 'percentage' => 5, 'skus' => []],
            ['code' => 'SAVE05OFF', 'percentage' => 5, 'skus' => ['CS 04 2W'], 'starts_at' => '2026-12-31', 'ends_at' => '2026-12-01'],
            ['code' => 'SAVE05OFF', 'percentage' => 5, 'skus' => array_map(fn ($i) => 'S'.$i, range(1, 101))],
        ] as $in) {
            $r = $this->svc()->create('shopify_b2c', $in);
            $this->assertFalse($r['ok'], json_encode($in));
            $this->assertSame(X::INVALID_INPUT, $r['kind'], json_encode($in).' '.$r['message']);
        }
        $this->assertSame([], $this->shopify->mutations());
        $this->assertSame([], $this->shopify->requests, 'bad input is rejected before any Shopify call');
    }

    // 6 ----------------------------------------------------------------------------------------------------------

    public function test_creating_the_same_coupon_twice_is_idempotent(): void
    {
        $first = $this->make();
        $second = $this->svc()->create('shopify_b2c', ['code' => 'save05off', 'percentage' => 5, 'skus' => ['CS 04 2W'], 'ends_at' => now()->addDays(30)->toIso8601String()]);

        $this->assertTrue($first['ok']);
        $this->assertTrue($second['ok']);
        $this->assertFalse($second['created']);
        $this->assertStringContainsString('already exists', $second['message']);
        $this->assertSame(1, $this->shopify->count('discountCodeBasicCreate'), 'only ONE create mutation, ever');
        $this->assertCount(1, $this->shopify->discounts($this->host('shopify_b2c')));
        $this->assertSame(1, ShopifyCoupon::query()->count());
    }

    public function test_same_code_with_different_settings_is_not_silently_changed(): void
    {
        $this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W'], 5);
        $r = $this->svc()->create('shopify_b2c', ['code' => 'SAVE05OFF', 'percentage' => 10, 'skus' => ['CS 04 2W'], 'ends_at' => now()->addDays(30)->toIso8601String()]);

        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('does not match the requested settings', $r['message']);
        $this->assertSame(1, $this->shopify->count('discountCodeBasicCreate'));
        $this->assertSame([], array_diff($this->shopify->mutations(), ['discountCodeBasicCreate']), 'no update was sent behind the scenes');
    }

    public function test_a_code_that_already_exists_on_shopify_is_never_overwritten(): void
    {
        $this->shopify->seedDiscount($this->host('shopify_b2c'), 'SAVE05OFF', ['gid://shopify/ProductVariant/1002']);
        $r = $this->make();

        $this->assertFalse($r['ok']);
        $this->assertSame(X::DUPLICATE, $r['kind']);
        $this->assertStringContainsString('not created by this app', $r['message']);
        $this->assertSame([], $this->shopify->mutations());
        $this->assertSame(0, ShopifyCoupon::query()->count());
    }

    public function test_shopify_taken_error_is_reported_as_duplicate(): void
    {
        // the lookup says "free", the create says TAKEN (someone created the same code in between)
        $this->shopify->set($this->host('shopify_b2c'), 'create_taken', true);
        $r = $this->make();

        $this->assertFalse($r['ok']);
        $this->assertSame(X::DUPLICATE, $r['kind']);
        $row = ShopifyCoupon::query()->first();
        $this->assertSame('failed', $row->sync_status);
        $this->assertNull($row->discount_id);
    }

    public function test_timeout_after_shopify_applied_the_create_is_reconciled_not_duplicated(): void
    {
        $host = $this->host('shopify_b2c');
        $this->shopify->set($host, 'timeout_after_apply', true);

        $first = $this->make();
        $this->assertFalse($first['ok'], 'an unconfirmed create is never reported as success');
        $this->assertSame(X::TIMEOUT, $first['kind']);
        $row = ShopifyCoupon::query()->first();
        $this->assertNull($row->discount_id);
        $this->assertNotSame('verified', $row->sync_status);
        $this->assertCount(1, $this->shopify->discounts($host), 'Shopify did apply it');

        // retry: reads first, finds its own coupon, verifies it, does NOT create a second one
        $second = $this->svc()->create('shopify_b2c', ['code' => 'SAVE05OFF', 'percentage' => 5, 'skus' => ['CS 04 2W'], 'ends_at' => now()->addDays(30)->toIso8601String()]);
        $this->assertTrue($second['ok'], $second['message']);
        $this->assertFalse($second['created']);
        $this->assertSame(1, $this->shopify->count('discountCodeBasicCreate'));
        $this->assertCount(1, $this->shopify->discounts($host));
        $this->assertSame('verified', ShopifyCoupon::query()->first()->sync_status);
    }

    // 7 ----------------------------------------------------------------------------------------------------------

    public function test_adds_products_to_an_existing_coupon_and_verifies(): void
    {
        $this->make();
        $id = $this->couponId();
        $r = $this->svc()->addItems('shopify_b2c', $id, "CS 05 2W\nONLY B2C", 'tester');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertEqualsCanonicalizing(['CS 04 2W', 'CS 05 2W', 'ONLY B2C'], $r['coupon']['skus']);
        $upd = collect($this->shopify->requests)->where('op', 'discountCodeBasicUpdate')->first();
        $this->assertSame(['customerGets' => ['items' => ['products' => ['productVariantsToAdd' => ['gid://shopify/ProductVariant/1002', 'gid://shopify/ProductVariant/1003']]]]], $upd['vars']['d'], 'only the delta is sent, never a replacement list');
        $this->assertSame(3, ShopifyCouponItem::query()->where('state', 'verified')->count());
    }

    public function test_adding_an_sku_that_is_already_on_the_coupon_sends_nothing(): void
    {
        $this->make();
        $before = count($this->shopify->mutations());
        $r = $this->svc()->addItems('shopify_b2c', $this->couponId(), ['cs 04 2w']);

        $this->assertTrue($r['ok']);
        $this->assertStringContainsString('Nothing to add', $r['message']);
        $this->assertCount($before, $this->shopify->mutations());
    }

    public function test_adding_an_unknown_sku_changes_nothing(): void
    {
        $this->make();
        $r = $this->svc()->addItems('shopify_b2c', $this->couponId(), ['CS 05 2W', 'GHOST']);

        $this->assertFalse($r['ok']);
        $this->assertSame(X::INVALID_ITEMS, $r['kind']);
        $this->assertSame(['discountCodeBasicCreate'], $this->shopify->mutations());
        $this->assertCount(1, array_values($this->shopify->discounts($this->host('shopify_b2c')))[0]['variants']);
    }

    public function test_the_100_item_limit_is_enforced(): void
    {
        $this->make();
        $host = $this->host('shopify_b2c');
        $variants = [];
        for ($i = 1; $i <= 120; $i++) {
            $variants['gid://shopify/ProductVariant/'.(5000 + $i)] = 'BULK '.$i;
        }
        $this->shopify->stores[$host]['variants'] += $variants;
        $r = $this->svc()->addItems('shopify_b2c', $this->couponId(), array_map(fn ($i) => 'BULK '.$i, range(1, 100)));   // 1 on the coupon + 100 = 101

        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('exceed', $r['message']);
        $this->assertSame(['discountCodeBasicCreate'], $this->shopify->mutations());
    }

    // 8 ----------------------------------------------------------------------------------------------------------

    public function test_removes_products_from_an_existing_coupon_and_verifies(): void
    {
        $this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W', 'CS 05 2W']);
        $r = $this->svc()->removeItems('shopify_b2c', $this->couponId(), ['CS 05 2W']);

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame(['CS 04 2W'], $r['coupon']['skus']);
        $upd = collect($this->shopify->requests)->where('op', 'discountCodeBasicUpdate')->first();
        $this->assertSame(['customerGets' => ['items' => ['products' => ['productVariantsToRemove' => ['gid://shopify/ProductVariant/1002']]]]], $upd['vars']['d']);
        $this->assertSame(1, ShopifyCouponItem::query()->count());
    }

    public function test_the_last_product_is_never_removed(): void
    {
        $this->make();
        $r = $this->svc()->removeItems('shopify_b2c', $this->couponId(), ['CS 04 2W']);

        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('no products', $r['message']);
        $this->assertSame(['discountCodeBasicCreate'], $this->shopify->mutations());
    }

    public function test_removing_an_sku_that_is_not_on_the_coupon_changes_nothing(): void
    {
        $this->make();
        $r = $this->svc()->removeItems('shopify_b2c', $this->couponId(), ['CS 05 2W']);

        $this->assertFalse($r['ok']);
        $this->assertSame(X::INVALID_ITEMS, $r['kind']);
        $this->assertSame(['discountCodeBasicCreate'], $this->shopify->mutations());
    }

    // 9 ----------------------------------------------------------------------------------------------------------

    public function test_updates_percentage_dates_and_title_and_verifies(): void
    {
        $this->make();
        $end = now()->addDays(60)->startOfSecond();
        $r = $this->svc()->update('shopify_b2c', $this->couponId(), ['percentage' => 7.5, 'ends_at' => $end->toIso8601String(), 'title' => 'Spring'], 'tester');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame(7.5, $r['coupon']['percentage']);
        $this->assertSame('Spring', $r['coupon']['title']);
        $this->assertSame($end->copy()->utc()->format('Y-m-d H:i'), \Illuminate\Support\Carbon::parse($r['coupon']['ends_at'])->utc()->format('Y-m-d H:i'), 'same instant, whatever the app timezone');
        $upd = collect($this->shopify->requests)->where('op', 'discountCodeBasicUpdate')->first()['vars']['d'];
        $this->assertEquals(0.075, $upd['customerGets']['value']['percentage']);
        $this->assertArrayNotHasKey('items', $upd['customerGets'], 'a % update never touches the product list');
    }

    public function test_update_rejects_bad_values_without_calling_shopify_writes(): void
    {
        $this->make();
        $id = $this->couponId();
        $this->assertSame(X::INVALID_INPUT, $this->svc()->update('shopify_b2c', $id, ['percentage' => 99])['kind']);
        $this->assertSame(X::INVALID_INPUT, $this->svc()->update('shopify_b2c', $id, ['ends_at' => '2000-01-01'])['kind']);
        $this->assertSame(X::INVALID_INPUT, $this->svc()->update('shopify_b2c', $id, [])['kind']);
        $this->assertSame(['discountCodeBasicCreate'], $this->shopify->mutations());
    }

    // 10 ---------------------------------------------------------------------------------------------------------

    public function test_deactivate_and_activate_are_verified_and_idempotent(): void
    {
        $this->make();
        $id = $this->couponId();

        $off = $this->svc()->deactivate('shopify_b2c', $id);
        $this->assertTrue($off['ok'], $off['message']);
        $this->assertSame('EXPIRED', $off['coupon']['shopify_status']);
        $this->assertSame('inactive', $off['coupon']['desired_state']);

        $again = $this->svc()->deactivate('shopify_b2c', $id);
        $this->assertTrue($again['ok']);
        $this->assertStringContainsString('already inactive', $again['message']);
        $this->assertSame(1, $this->shopify->count('discountCodeDeactivate'), 'second deactivate sends nothing');

        $on = $this->svc()->activate('shopify_b2c', $id);
        $this->assertTrue($on['ok'], $on['message']);
        $this->assertSame('ACTIVE', $on['coupon']['shopify_status']);
        $this->assertSame(1, $this->shopify->count('discountCodeActivate'));
    }

    // 11 ---------------------------------------------------------------------------------------------------------

    public function test_graphql_throttling_is_retried_with_a_wait_and_then_succeeds(): void
    {
        $this->shopify->set($this->host('shopify_b2c'), 'throttle_mutation', 2);
        $r = $this->make();

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame(3, $this->shopify->count('discountCodeBasicCreate'), 'throttled twice (not executed), then run once');
        $this->assertCount(1, $this->shopify->discounts($this->host('shopify_b2c')), 'applied exactly once');
        $this->assertCount(2, $this->sleeps);
        $this->assertSame(1000 * 1000, $this->sleeps[0]);   // exponential backoff 1s, 2s
        $this->assertSame(2000 * 1000, $this->sleeps[1]);
    }

    public function test_cost_based_throttle_wait_uses_the_reported_bucket(): void
    {
        $this->shopify->set($this->host('shopify_b2c'), 'throttle', 1);
        $this->assertTrue($this->svc()->checkScopes('shopify_b2c')['ok']);
        // requested 100, available 50, restore 50/s -> wait (100-50)/50 = 1s + 250ms
        $this->assertSame([1250 * 1000], $this->sleeps);
    }

    public function test_http_429_honours_retry_after(): void
    {
        $this->shopify->set($this->host('pls'), 'http429', 1);
        $this->assertTrue($this->svc()->checkScopes('pls')['ok']);
        $this->assertSame([2000 * 1000], $this->sleeps);
    }

    public function test_persistent_throttling_fails_and_is_never_success(): void
    {
        $this->shopify->set($this->host('shopify_b2c'), 'throttle_mutation', 99);
        $r = $this->make();

        $this->assertFalse($r['ok']);
        $this->assertSame(X::THROTTLED, $r['kind']);
        $this->assertSame(4, $this->shopify->count('discountCodeBasicCreate'), 'bounded retries');
        $this->assertCount(0, $this->shopify->discounts($this->host('shopify_b2c')));
        $this->assertNotSame('verified', ShopifyCoupon::query()->first()->sync_status);
    }

    // 12 ---------------------------------------------------------------------------------------------------------

    public function test_a_read_timeout_is_retried(): void
    {
        $this->make();
        $this->shopify->set($this->host('shopify_b2c'), 'read_timeouts', 2);
        $r = $this->svc()->refresh('shopify_b2c', $this->couponId());

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertCount(2, $this->sleeps);
    }

    public function test_a_write_timeout_is_not_retried_and_is_not_success(): void
    {
        $this->shopify->set($this->host('shopify_b2c'), 'timeout_on_mutation', true);
        $r = $this->make();

        $this->assertFalse($r['ok']);
        $this->assertSame(X::TIMEOUT, $r['kind']);
        $this->assertStringContainsString('may or may not', $r['message']);
        $this->assertSame(1, $this->shopify->count('discountCodeBasicCreate'), 'a write that may have been applied is not blindly repeated');
        $this->assertSame('failed', ShopifyCoupon::query()->first()->sync_status);
    }

    public function test_a_server_error_on_a_write_is_failure_not_success(): void
    {
        $this->shopify->set($this->host('shopify_b2c'), 'http500_on_mutation', true);
        $r = $this->make();

        $this->assertFalse($r['ok']);
        $this->assertSame(X::API_ERROR, $r['kind']);
        $this->assertSame(1, $this->shopify->count('discountCodeBasicCreate'));
    }

    // 13 ---------------------------------------------------------------------------------------------------------

    public function test_accounts_are_isolated_credentials_hosts_ids_and_rows(): void
    {
        $b2c = $this->make('shopify_b2c');
        $pls = $this->make('pls');
        $b5c = $this->make('b5c');
        $this->assertTrue($b2c['ok'] && $pls['ok'] && $b5c['ok']);

        // every request went to ITS account's store with ITS account's token
        $byHost = [];
        foreach ($this->shopify->requests as $q) {
            $byHost[$q['host']][] = $q['token'];
        }
        foreach (self::stores() as $s) {
            $this->assertNotEmpty($byHost[$s['host']]);
            $this->assertSame([$s['token']], array_values(array_unique($byHost[$s['host']])), 'only the '.$s['host'].' token was sent to '.$s['host']);
        }

        // the same SKU got a DIFFERENT variant id in each store
        $rows = ShopifyCouponItem::query()->orderBy('account')->get()->keyBy('account');
        $this->assertSame('gid://shopify/ProductVariant/3001', $rows['b5c']->variant_gid);
        $this->assertSame('gid://shopify/ProductVariant/2001', $rows['pls']->variant_gid);
        $this->assertSame('gid://shopify/ProductVariant/1001', $rows['shopify_b2c']->variant_gid);

        // same code on three accounts = three independent coupons
        $this->assertSame(3, ShopifyCoupon::query()->where('code', 'SAVE05OFF')->count());
        $ids = ShopifyCoupon::query()->pluck('discount_id')->all();
        $this->assertCount(3, array_unique($ids));

        // a coupon id from one account is invisible to the others
        $b2cId = $this->couponId('shopify_b2c');
        foreach (['pls', 'b5c'] as $other) {
            $x = $this->svc()->deactivate($other, $b2cId);
            $this->assertFalse($x['ok']);
            $this->assertSame(X::NOT_FOUND, $x['kind']);
        }
        $this->assertSame(['discountCodeBasicCreate', 'discountCodeBasicCreate', 'discountCodeBasicCreate'], $this->shopify->mutations(), 'nothing but the three creates was sent');
        $this->assertCount(1, $this->shopify->discounts($this->host('shopify_b2c')));
        $this->assertSame('ACTIVE', array_values($this->shopify->discounts($this->host('shopify_b2c')))[0]['status']);
    }

    public function test_a_coupon_row_is_refused_if_the_account_now_points_at_a_different_store(): void
    {
        $this->make('pls');
        $id = $this->couponId('pls');
        config(['services.prolightsounds.domain' => $this->host('b5c')]);
        $r = $this->svc()->deactivate('pls', $id);

        $this->assertFalse($r['ok']);
        $this->assertSame(X::ACCOUNT_MISMATCH, $r['kind']);
        $this->assertSame([], array_diff($this->shopify->mutations(), ['discountCodeBasicCreate']));
    }

    public function test_listing_is_per_account(): void
    {
        $this->make('shopify_b2c', 'ONE');
        $this->make('pls', 'TWO');
        $this->assertSame(['ONE'], array_column($this->svc()->list('shopify_b2c'), 'code'));
        $this->assertSame(['TWO'], array_column($this->svc()->list('pls'), 'code'));
        $this->assertSame([], $this->svc()->list('b5c'));
    }

    // 14 ---------------------------------------------------------------------------------------------------------

    public function test_a_create_that_does_not_read_back_correctly_is_not_reported_as_created(): void
    {
        $this->shopify->set($this->host('shopify_b2c'), 'ignore_percentage', true); // Shopify "accepts" but stores 50%
        $r = $this->make();

        $this->assertFalse($r['ok']);
        $this->assertSame(X::VERIFICATION_FAILED, $r['kind']);
        $this->assertStringContainsString('NOT reported as done', $r['message']);
        $this->assertStringContainsString('percentage', implode(' ', $r['verification']));
        $row = ShopifyCoupon::query()->first();
        $this->assertSame('drift', $row->sync_status);
        $this->assertFalse($this->svc()->present($row)['confirmed']);
    }

    public function test_an_update_that_does_not_read_back_is_not_reported_as_done(): void
    {
        $this->make();
        $this->shopify->set($this->host('shopify_b2c'), 'ignore_percentage', true);
        $r = $this->svc()->update('shopify_b2c', $this->couponId(), ['percentage' => 9]);

        $this->assertFalse($r['ok']);
        $this->assertSame(X::VERIFICATION_FAILED, $r['kind']);
        $this->assertSame('drift', ShopifyCoupon::query()->first()->sync_status);
    }

    public function test_refresh_detects_changes_made_outside_the_app_and_reads_usage(): void
    {
        $this->make();
        $host = $this->host('shopify_b2c');
        $id = array_key_first($this->shopify->discounts($host));
        $this->shopify->stores[$host]['discounts'][$id]['used'] = 7;

        $ok = $this->svc()->refresh('shopify_b2c', $this->couponId());
        $this->assertTrue($ok['ok']);
        $this->assertSame(7, $ok['coupon']['usage_count']);
        $this->assertSame(7, $ok['remote']['usage_count']);

        $this->shopify->stores[$host]['discounts'][$id]['pct'] = 0.2;   // someone edited it in the Shopify admin
        $bad = $this->svc()->refresh('shopify_b2c', $this->couponId());
        $this->assertFalse($bad['ok']);
        $this->assertSame('drift', ShopifyCoupon::query()->first()->sync_status);
    }

    public function test_a_coupon_deleted_on_shopify_is_reported_not_found(): void
    {
        $this->make();
        $host = $this->host('shopify_b2c');
        $this->shopify->stores[$host]['discounts'] = [];
        $r = $this->svc()->refresh('shopify_b2c', $this->couponId());

        $this->assertFalse($r['ok']);
        $this->assertSame(X::NOT_FOUND, $r['kind']);
    }

    // 15 ---------------------------------------------------------------------------------------------------------

    public function test_shopify_user_errors_are_never_success(): void
    {
        $this->shopify->set($this->host('shopify_b2c'), 'create_user_error', true);
        $r = $this->make();

        $this->assertFalse($r['ok'], 'userErrors win even if an id came back');
        $this->assertSame(X::USER_ERROR, $r['kind']);
        $this->assertStringContainsString('Starts at is invalid', $r['message']);
        $this->assertNull(ShopifyCoupon::query()->first()->discount_id);
        $this->assertNotSame('verified', ShopifyCoupon::query()->first()->sync_status);
    }

    public function test_a_response_without_a_discount_id_is_not_success(): void
    {
        $this->shopify->set($this->host('shopify_b2c'), 'no_id', true);
        $r = $this->make();

        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('NOT reported as created', $r['message']);
        $this->assertSame('failed', ShopifyCoupon::query()->first()->sync_status);
    }

    public function test_controller_maps_failures_to_error_statuses_and_requires_confirmation(): void
    {
        $c = app(ShopifyCouponsController::class);

        $noConfirm = $c->store(Request::create('/x', 'POST', ['code' => 'A1B2C3', 'percentage' => 5, 'skus' => 'CS 04 2W']), 'shopify_b2c');
        $this->assertSame(422, $noConfirm->getStatusCode());
        $this->assertSame([], $this->shopify->requests);

        $this->shopify->set($this->host('pls'), 'scopes', ['read_products']);
        $denied = $c->store(Request::create('/x', 'POST', ['confirm' => 1, 'code' => 'A1B2C3', 'percentage' => 5, 'skus' => 'CS 04 2W']), 'pls');
        $this->assertSame(403, $denied->getStatusCode());
        $this->assertFalse($denied->getData(true)['ok']);

        $dry = $c->store(Request::create('/x', 'POST', ['confirm' => 1, 'code' => 'A1B2C3', 'percentage' => 5, 'skus' => 'CS 04 2W']), 'shopify_b2c');
        $this->assertSame(200, $dry->getStatusCode());
        $this->assertTrue($dry->getData(true)['dry_run']);
        $this->assertSame([], $this->shopify->mutations());
    }

    public function test_routes_only_accept_the_three_known_accounts(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'shopify-coupons/'));
        $this->assertGreaterThanOrEqual(9, $routes->count());
        foreach ($routes as $r) {
            $this->assertSame('shopify_b2c|pls|b5c', $r->wheres['account'] ?? null, $r->uri());
        }
    }

    // 16 ---------------------------------------------------------------------------------------------------------

    public function test_only_discount_operations_are_ever_sent_no_price_or_inventory(): void
    {
        $this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W', 'CS 05 2W']);
        $id = $this->couponId();
        foreach ([
            $this->svc()->update('shopify_b2c', $id, ['percentage' => 8]),
            $this->svc()->addItems('shopify_b2c', $id, ['ONLY B2C']),
            $this->svc()->removeItems('shopify_b2c', $id, ['ONLY B2C']),
            $this->svc()->deactivate('shopify_b2c', $id),
            $this->svc()->activate('shopify_b2c', $id),
            $this->svc()->refresh('shopify_b2c', $id),
        ] as $step) {
            $this->assertTrue($step['ok'], $step['action'].': '.$step['message']);
        }
        $this->assertEqualsCanonicalizing(
            ['discountCodeBasicCreate', 'discountCodeBasicUpdate', 'discountCodeBasicUpdate', 'discountCodeBasicUpdate', 'discountCodeDeactivate', 'discountCodeActivate'],
            $this->shopify->mutations()
        );

        $allowed = ['discountCodeBasicCreate', 'discountCodeBasicUpdate', 'discountCodeActivate', 'discountCodeDeactivate', 'currentAppInstallation', 'codeDiscountNode', 'codeDiscountNodeByCode', 'nodes(ids', 'productVariants'];
        foreach ($this->shopify->requests as $q) {
            $this->assertContains($q['op'], $allowed, 'unexpected operation '.$q['op']);
            $this->assertDoesNotMatchRegularExpression('/productVariantsBulkUpdate|productUpdate|inventory|compareAt|"price"|priceListPrice|productVariantUpdate/i', $q['query'].json_encode($q['vars']));
        }
        // the app's own SKU / price tables are untouched
        $this->assertSame(4, DB::table('shopify_skus')->count());
        $this->assertSame('1001', DB::table('shopify_skus')->where('sku', 'CS 04 2W')->value('variant_id'));
    }

    public function test_the_coupon_code_never_calls_price_push_or_other_marketplace_code(): void
    {
        $files = array_merge(
            glob(base_path('app/Services/ShopifyCoupons/*.php')),
            [base_path('app/Http/Controllers/MarketPlace/ShopifyCouponsController.php'), base_path('app/Console/Commands/ShopifyCouponScopesCommand.php'), base_path('app/Console/Commands/ShopifyCouponL30SyncCommand.php'),
                base_path('app/Console/Commands/ShopifyCouponAutomationCommand.php'), base_path('app/Console/Commands/ShopifyCouponSalesRefreshCommand.php')]
        );
        $this->assertGreaterThanOrEqual(8, count($files));
        $forbidden = '/productVariantsBulkUpdate|productUpdate|productVariantUpdate|inventoryAdjust|inventorySet|ChannelLivePriceSync|ShopifyB2cPromotionService|SprcDilAutoPush|PromoPricing|ebay|amazon|walmart|temu|tiktok|shein|push_on_reload|PushOnReload|dispatch\(|Queue::|->cron\(|->everyMinute|->hourly|->daily/i';
        // The ONLY two files that may touch the scheduler's classes / Artisan: the refresher (runs the three sales-ledger commands) and the
        // automation (asks the registered schedule when its own job runs next). Everything else may not even mention them.
        $schedulerAware = ['ShopifyCouponSalesRefresher.php', 'ShopifyCouponAutomation.php'];
        foreach ($files as $file) {
            $code = '';
            foreach (token_get_all((string) file_get_contents($file)) as $t) {
                if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $code .= is_array($t) ? $t[1] : $t;
            }
            $this->assertDoesNotMatchRegularExpression($forbidden, $code, basename($file));
            if (! in_array(basename($file), $schedulerAware, true)) {
                $this->assertDoesNotMatchRegularExpression('/Artisan::call|(?-i:Schedule::|\$schedule)/', $code, basename($file));
            }
        }
        // the refresher runs exactly these three commands (never --fresh, which truncates a ledger) and nothing else
        $ref = (string) file_get_contents(base_path('app/Services/ShopifyCoupons/ShopifyCouponSalesRefresher.php'));
        preg_match_all("/'command' => '([^']+)'/", $ref, $m);
        $this->assertEqualsCanonicalizing(['app:fetch-shopify-b2c-metrics', 'app:fetch-pls-sales-data', 'app:fetch-shopify-b2b-metrics'], array_values(array_unique($m[1])));
        $this->assertDoesNotMatchRegularExpression('/[\'"]--fresh[\'"]/', $ref, 'the refresh never truncates a ledger');
        $this->assertSame(1, preg_match_all('/Artisan::call\(/', $ref));
        // exactly four mutation documents exist in the service. The Kernel registers ONE coupon job (the automation, with --execute);
        // the manual commands (l30, scopes, sales-refresh, and the preview form) are never scheduled.
        $svc = (string) file_get_contents(base_path('app/Services/ShopifyCoupons/ShopifyCouponService.php'));
        $this->assertSame(4, preg_match_all('/\'mutation\(/', $svc));
        $kernel = (string) file_get_contents(base_path('app/Console/Kernel.php'));
        $this->assertSame(1, preg_match_all('/shopify:coupon/', $kernel));
        $this->assertStringContainsString("'shopify:coupon-automation '.\$shopifyCouponAccount.' --execute'", $kernel);
    }

    public function test_audit_log_is_per_account_and_never_contains_a_token(): void
    {
        $this->make('shopify_b2c');
        $this->make('pls', 'FAIL1', ['NOPE']);

        $logs = ShopifyCouponAuditLog::query()->orderBy('id')->get();
        $this->assertGreaterThanOrEqual(2, $logs->count());
        $this->assertSame(['shopify_b2c'], $logs->where('action', 'create')->where('ok', true)->pluck('account')->unique()->values()->all());
        $failed = $logs->where('ok', false)->first();
        $this->assertSame('pls', $failed->account);
        $this->assertSame(X::INVALID_ITEMS, $failed->kind);
        $dump = json_encode($logs->toArray());
        foreach (self::stores() as $s) {
            $this->assertStringNotContainsString($s['token'], $dump);
            $this->assertStringNotContainsString('SECRET', $dump);
        }
    }
}
