<?php

namespace Tests\Feature;

use App\Http\Controllers\MarketPlace\ShopifyCouponsController;
use App\Models\ShopifyCoupon;
use App\Models\ShopifyCouponAccountState;
use App\Models\ShopifyCouponAuditLog;
use App\Models\ShopifyCouponItem;
use App\Services\ShopifyCoupons\ShopifyCouponAutomation;
use App\Services\ShopifyCoupons\ShopifyCouponSalesRefresher;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The scheduled, per-account Shopify coupon automation (every 10 minutes, no flags, no page): removal of sold SKUs, automatic
 * re-enrolment of L30 = 0 SKUs, freshness proof, locks, retries, isolation between accounts. Fake stores + TEMPORARY tables only.
 *   php -d memory_limit=1G vendor/bin/phpunit tests/Feature/ShopifyCouponAutomationTest.php
 */
class ShopifyCouponAutomationTest extends ShopifyCouponTestCase
{
    private function auto(): ShopifyCouponAutomation
    {
        return app(ShopifyCouponAutomation::class);
    }

    private function switchOn(string $account): void
    {
        $this->auto()->setEnabled($account, true, 'tester');
    }

    /** One run exactly as the scheduler does it (--execute). */
    private function tick(string $account): array
    {
        return $this->auto()->run($account, ['execute' => true]);
    }

    /** @return list<string> */
    private function remoteVariants(string $account, string $code = 'SAVE05OFF'): array
    {
        foreach ($this->shopify->discounts($this->host($account)) as $d) {
            if ($d['code'] === $code) {
                return array_values($d['variants']);
            }
        }

        return [];
    }

    private function remoteDiscount(string $account, string $code = 'SAVE05OFF'): array
    {
        foreach ($this->shopify->discounts($this->host($account)) as $id => $d) {
            if ($d['code'] === $code) {
                return $d + ['id' => $id];
            }
        }

        return [];
    }

    /** @return list<array<string, mixed>> */
    private function updates(): array
    {
        return array_values(array_filter($this->shopify->requests, fn ($q) => $q['op'] === 'discountCodeBasicUpdate'));
    }

    /** @return array<string, Event> scheduled events by name, from the real console kernel */
    private function events(): array
    {
        $this->app->make(ConsoleKernel::class)->bootstrap();
        $by = [];
        foreach ($this->app->make(Schedule::class)->events() as $e) {
            if ($e->description) {
                $by[$e->description] = $e;
            }
        }

        return $by;
    }

    private function twoSkuCoupon(string $account = 'shopify_b2c'): int
    {
        $skus = $account === 'b5c' ? ['CS 04 2W', 'WF 8120'] : ['CS 04 2W', 'CS 05 2W'];
        $r = $this->make($account, 'SAVE05OFF', $skus);
        $this->assertTrue($r['ok'], $r['message']);

        return $this->couponId($account);
    }

    /** the second SKU of twoSkuCoupon() per account */
    private function otherSku(string $account): string
    {
        return $account === 'b5c' ? 'WF 8120' : 'CS 05 2W';
    }

    // ---------------------------------------------------------------------------------------------------------
    // schedule
    // ---------------------------------------------------------------------------------------------------------

    public function test_all_three_accounts_have_their_own_ten_minute_scheduled_job_with_no_overlap(): void
    {
        $events = $this->events();
        $crons = [];
        foreach (['shopify_b2c', 'pls', 'b5c'] as $a) {
            $name = ShopifyCouponAutomation::eventName($a);
            $this->assertArrayHasKey($name, $events, $a);
            $e = $events[$name];
            $this->assertStringContainsString('shopify:coupon-automation '.$a.' --execute', $e->command);
            $this->assertStringNotContainsString('--reenroll', $e->command, 'no manual flag');
            $this->assertMatchesRegularExpression('#^\d-59/10 \* \* \* \*$#', $e->expression, 'every 10 minutes, around the clock');
            $this->assertTrue($e->withoutOverlapping, 'the scheduler itself refuses overlapping runs of one account');
            $this->assertTrue($e->runInBackground, 'one slow account cannot hold up the others');
            $crons[] = $e->expression;
        }
        $this->assertCount(3, array_unique($crons), 'distinct minutes per account');
    }

    public function test_the_schedule_has_no_price_inventory_or_promotion_dependency_and_registers_nothing_else(): void
    {
        $coupon = array_filter($this->events(), fn (Event $e) => str_contains((string) $e->command, 'shopify:coupon'));
        $this->assertCount(3, $coupon, 'only the three automation jobs; l30 / scopes / sales-refresh stay manual');
        foreach ($coupon as $e) {
            $this->assertStringNotContainsString('price', strtolower($e->command));
            $this->assertStringNotContainsString('inventory', strtolower($e->command));
        }
        $this->assertSame('3-59/10', ShopifyCouponAutomation::SCHEDULE['shopify_b2c']);
    }

    public function test_the_next_run_is_reported_from_the_registered_schedule(): void
    {
        $this->events();
        foreach (['shopify_b2c', 'pls', 'b5c'] as $a) {
            $next = ShopifyCouponAutomation::nextRun($a);
            $this->assertNotNull($next, $a);
            $this->assertTrue($next->isFuture());
            $this->assertLessThanOrEqual(10, now()->diffInMinutes($next, false) + 1);
        }
    }

    // ---------------------------------------------------------------------------------------------------------
    // switch / preview / dry run
    // ---------------------------------------------------------------------------------------------------------

    public function test_the_automation_is_off_by_default_and_an_off_account_does_nothing(): void
    {
        $this->twoSkuCoupon();
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $before = count($this->shopify->requests);

        $r = $this->tick('shopify_b2c');

        $this->assertSame('skipped_off', $r['status']);
        $this->assertTrue($r['ok']);
        $this->assertSame([], $this->refreshJobs, 'no refresh for an account that is switched off');
        $this->assertCount($before, $this->shopify->requests, 'no Shopify request');
        $this->assertSame(['CS 04 2W', 'CS 05 2W'], array_map(fn ($v) => $v === 'gid://shopify/ProductVariant/1001' ? 'CS 04 2W' : 'CS 05 2W', $this->remoteVariants('shopify_b2c')));
        $this->assertFalse((bool) ShopifyCouponAccountState::forAccount('shopify_b2c')->automation_enabled);
    }

    public function test_the_preview_never_refreshes_never_saves_state_and_never_writes(): void
    {
        $this->twoSkuCoupon();   // note: live writes are ON here (make() enables them)
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $mut = $this->shopify->mutations();
        $this->assertTrue($this->svc()->liveWrites());

        $r = $this->auto()->run('shopify_b2c', ['execute' => false]);

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame('dry_run', $r['mode'], 'a preview is always a dry run');
        $this->assertTrue($this->svc()->liveWrites(), 'and the override is released afterwards');
        $this->assertCount(2, $this->remoteVariants('shopify_b2c'));
        $this->assertSame([], $this->refreshJobs);
        $this->assertSame($mut, $this->shopify->mutations());
        $this->assertNull(ShopifyCouponAccountState::query()->where('account', 'shopify_b2c')->value('reconcile_started_at'));
        $this->assertSame('automation_preview', ShopifyCouponAuditLog::query()->latest('id')->value('action'));

        $this->artisan('shopify:coupon-automation', ['account' => 'shopify_b2c'])->expectsOutputToContain('PREVIEW only')->assertExitCode(0);
        $this->assertSame([], $this->refreshJobs);
        $this->artisan('shopify:coupon-automation', ['account' => 'nope'])->assertExitCode(2);
    }

    public function test_with_live_writes_off_an_enabled_account_refreshes_and_only_logs_the_plan(): void
    {
        $this->twoSkuCoupon();
        config(['shopify_coupons.live_writes' => false]);
        $this->switchOn('shopify_b2c');
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $mut = $this->shopify->mutations();

        $r = $this->tick('shopify_b2c');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame('dry_run', $r['mode']);
        $this->assertCount(1, $this->refreshJobs);
        $this->assertSame($mut, $this->shopify->mutations(), 'nothing reached Shopify');
        $this->assertCount(2, $this->remoteVariants('shopify_b2c'));
        $log = ShopifyCouponAuditLog::query()->where('action', 'automation_run')->first();
        $this->assertTrue((bool) $log->dry_run);
        $st = ShopifyCouponAccountState::forAccount('shopify_b2c');
        $this->assertSame('dry_run', $st->reconcile_mode);
        $this->assertNotNull($st->reconcile_ok_at);
    }

    // ---------------------------------------------------------------------------------------------------------
    // 0 -> 1 removal and 1 -> 0 re-enrolment, with no flag, for every account
    // ---------------------------------------------------------------------------------------------------------

    #[DataProvider('accounts')]
    public function test_a_sale_removes_the_sku_and_when_it_ages_out_the_job_re_enrols_it_without_any_flag(string $account): void
    {
        $this->twoSkuCoupon($account);
        $this->live();
        $this->switchOn($account);
        $sold = 'CS 04 2W';
        $soldVariant = array_search($sold, self::stores()[$account]['variants'], true);

        // 0 -> 1
        $this->sell($account, $sold, 1);
        $r = $this->tick($account);
        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame([['coupon' => 'SAVE05OFF', 'sku' => $sold]], $r['summary']['removed']);
        $this->assertNotContains($soldVariant, $this->remoteVariants($account), 'removed on Shopify');
        $this->assertCount(1, $this->remoteVariants($account), 'the other eligible SKU is preserved');
        $this->assertSame('removed_sold', ShopifyCouponItem::query()->where('account', $account)->where('sku', $sold)->value('state'));

        // still sold on the next tick: nothing is re-added, nothing is sent
        $n = count($this->shopify->mutations());
        $this->assertTrue($this->tick($account)['ok']);
        $this->assertCount($n, $this->shopify->mutations());
        $this->assertNotContains($soldVariant, $this->remoteVariants($account));

        // 1 -> 0 (the sale leaves the 30-day window)
        DB::table($this->ledgerTable($account))->where('sku', $sold)->delete();
        $r = $this->tick($account);
        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame([['coupon' => 'SAVE05OFF', 'sku' => $sold]], $r['summary']['added']);
        $this->assertContains($soldVariant, $this->remoteVariants($account), 're-enrolled on Shopify, read back');
        $this->assertCount(2, $this->remoteVariants($account));
        $this->assertNotSame('removed_sold', ShopifyCouponItem::query()->where('account', $account)->where('sku', $sold)->value('state'));
        $this->assertCount(2, array_filter($this->shopify->mutations(), fn ($m) => $m === 'discountCodeBasicUpdate'), 'one removal, one re-enrolment');
        $this->assertNotNull(ShopifyCouponAccountState::forAccount($account)->reconcile_ok_at);
    }

    public function test_a_sold_sku_is_never_moved_into_another_coupon_and_a_zero_sku_only_returns_to_its_own_coupon(): void
    {
        // two coupons of one account; CS 04 sells and is removed from the first. The second coupon (CS 05 only) must not receive it.
        $this->assertTrue($this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W', 'CS 05 2W'])['ok']);
        $this->assertTrue($this->make('shopify_b2c', 'SAVE10OFF', ['ONLY B2C'], 10)['ok']);
        $this->switchOn('shopify_b2c');
        $this->sell('shopify_b2c', 'CS 04 2W', 1);

        $this->assertTrue($this->tick('shopify_b2c')['ok']);

        $this->assertNotContains('gid://shopify/ProductVariant/1001', $this->remoteVariants('shopify_b2c', 'SAVE10OFF'));
        $this->assertSame(['gid://shopify/ProductVariant/1003'], $this->remoteVariants('shopify_b2c', 'SAVE10OFF'));
        DB::table('shopify_b2c_daily_data')->where('sku', 'CS 04 2W')->delete();
        $this->assertTrue($this->tick('shopify_b2c')['ok']);
        $this->assertSame(['gid://shopify/ProductVariant/1003'], $this->remoteVariants('shopify_b2c', 'SAVE10OFF'), 'the other coupon is untouched');
        $this->assertContains('gid://shopify/ProductVariant/1001', $this->remoteVariants('shopify_b2c', 'SAVE05OFF'));
    }

    public function test_unknown_or_null_sales_hold_the_sku_both_ways_and_are_reported(): void
    {
        $this->twoSkuCoupon();
        $this->switchOn('shopify_b2c');
        // a NULL quantity: neither a sale nor a zero
        $this->sell('shopify_b2c', 'CS 04 2W', null);
        $n = count($this->shopify->mutations());

        $r = $this->tick('shopify_b2c');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertCount($n, $this->shopify->mutations(), 'no removal and no addition on an unknown');
        $this->assertSame('CS 04 2W', $r['summary']['held'][0]['sku']);
        $this->assertSame('unknown', $r['summary']['held'][0]['state']);
        $this->assertCount(2, $this->remoteVariants('shopify_b2c'));
    }

    public function test_an_unmanaged_discount_is_never_touched_even_with_a_sold_sku_on_it(): void
    {
        $this->twoSkuCoupon();
        $this->switchOn('shopify_b2c');
        $manual = $this->shopify->seedDiscount($this->host('shopify_b2c'), 'MANUAL10', ['gid://shopify/ProductVariant/1001'], 0.1);
        $before = $this->shopify->discounts($this->host('shopify_b2c'))[$manual];
        $this->sell('shopify_b2c', 'CS 04 2W', 1);

        $r = $this->tick('shopify_b2c');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame($before, $this->shopify->discounts($this->host('shopify_b2c'))[$manual]);
        foreach ($this->updates() as $u) {
            $this->assertNotSame($manual, $u['vars']['id']);
        }
        $this->assertSame(1, $r['summary']['coupons'], 'only the managed coupon was reconciled');
    }

    public function test_a_coupon_that_is_not_confirmed_yet_is_left_alone_and_counted(): void
    {
        $this->twoSkuCoupon();
        $this->switchOn('shopify_b2c');
        ShopifyCoupon::query()->update(['sync_status' => 'pending']);
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $n = count($this->shopify->requests);

        $r = $this->tick('shopify_b2c');

        $this->assertTrue($r['ok']);
        $this->assertSame(0, $r['summary']['coupons']);
        $this->assertSame(1, $r['summary']['skipped_unconfirmed']);
        $this->assertCount($n, $this->shopify->requests);
    }

    // ---------------------------------------------------------------------------------------------------------
    // existing coupon reconciliation
    // ---------------------------------------------------------------------------------------------------------

    public function test_an_existing_coupon_with_a_sold_sku_already_on_it_is_reconciled_in_one_targeted_update(): void
    {
        // the coupon was built long ago; Shopify still lists a SKU that sold since. First scheduled run cleans exactly that SKU.
        $this->twoSkuCoupon();
        $this->switchOn('shopify_b2c');
        $this->sell('shopify_b2c', 'CS 05 2W', 3);

        $r = $this->tick('shopify_b2c');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertCount(1, $this->updates());
        $this->assertSame(['gid://shopify/ProductVariant/1002'], $this->updates()[0]['vars']['d']['customerGets']['items']['products']['productVariantsToRemove']);
        $this->assertSame(['gid://shopify/ProductVariant/1001'], $this->remoteVariants('shopify_b2c'));
        $this->assertSame(['discountCodeBasicCreate', 'discountCodeBasicUpdate'], $this->shopify->mutations(), 'no delete, no create, no split');
    }

    public function test_a_sku_that_is_zero_but_missing_from_its_coupon_is_reported_not_silently_added_when_it_was_never_enrolled(): void
    {
        $this->assertTrue($this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W'])['ok']);
        $this->switchOn('shopify_b2c');
        // someone removed CS 04 on Shopify by hand: Shopify no longer lists it, the sku is zero-sold
        $this->shopify->setDiscount($this->host('shopify_b2c'), $this->remoteDiscount('shopify_b2c')['id'], 'variants', ['gid://shopify/ProductVariant/1002']);
        $n = count($this->updates());

        $r = $this->tick('shopify_b2c');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertCount($n, $this->updates(), 'a SKU removed on Shopify by a person is not re-added behind their back');
        $this->assertSame([['coupon' => 'SAVE05OFF', 'sku' => 'CS 04 2W']], $r['summary']['missing_zero']);
    }

    public function test_the_last_eligible_product_deactivates_the_coupon_with_its_end_date_recorded_and_it_is_revived_when_a_zero_sku_returns(): void
    {
        $this->assertTrue($this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W'])['ok']);
        $this->switchOn('shopify_b2c');
        $original = $this->remoteDiscount('shopify_b2c')['endsAt'];
        $this->assertNotNull($original);
        $this->sell('shopify_b2c', 'CS 04 2W', 1);

        $r = $this->tick('shopify_b2c');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame([], $this->updates(), 'never an update that empties the list');
        $this->assertSame('EXPIRED', $this->remoteDiscount('shopify_b2c')['status']);
        $this->assertSame('SAVE05OFF', $r['summary']['deactivated'][0]['coupon']);
        $this->assertNotNull($r['summary']['deactivated'][0]['original_ends_at'], 'the lost original end date is logged');
        $c = ShopifyCoupon::query()->first();
        $this->assertNotNull($c->auto_deactivated_at);
        $this->assertNotNull($c->auto_deactivated_ends_at);

        // the sale ages out: the automation itself turns it back on
        DB::table('shopify_b2c_daily_data')->where('sku', 'CS 04 2W')->delete();
        $r = $this->tick('shopify_b2c');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame(['SAVE05OFF'], $r['summary']['reactivated']);
        $d = $this->remoteDiscount('shopify_b2c');
        $this->assertSame('ACTIVE', $d['status']);
        $this->assertSame(['gid://shopify/ProductVariant/1001'], array_values($d['variants']));
        $this->assertSame($original, $d['endsAt'], 'the original end date is restored');
        $this->assertNull(ShopifyCoupon::query()->first()->auto_deactivated_at);
        $this->assertNotContains('discountCodeDelete', $this->shopify->mutations());
    }

    public function test_a_coupon_somebody_else_deactivated_is_never_reactivated_by_the_job(): void
    {
        $this->assertTrue($this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W'])['ok']);
        $this->switchOn('shopify_b2c');
        $this->assertTrue($this->svc()->deactivate('shopify_b2c', $this->couponId())['ok']);   // a person switched it off
        $n = count($this->shopify->mutations());
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        DB::table('shopify_b2c_daily_data')->where('sku', 'CS 04 2W')->delete();

        $r = $this->tick('shopify_b2c');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertCount($n, $this->shopify->mutations(), 'no activation, no enrolment into a coupon a person turned off');
        $this->assertSame('EXPIRED', $this->remoteDiscount('shopify_b2c')['status']);
    }

    public function test_more_than_100_variants_are_cleaned_in_one_update_and_a_coupon_beyond_the_pagination_limit_is_refused_unchanged(): void
    {
        $variants = [];
        for ($i = 1; $i <= 100; $i++) {
            $variants['gid://shopify/ProductVariant/'.(5000 + $i)] = 'BULK '.$i;
        }
        $this->shopify->stores[$this->host('shopify_b2c')]['variants'] += $variants;
        $this->assertTrue($this->make('shopify_b2c', 'BIG100', array_values($variants))['ok']);
        $this->switchOn('shopify_b2c');
        foreach ([3, 17] as $n) {
            $this->sell('shopify_b2c', 'BULK '.$n, 1);
        }

        $r = $this->tick('shopify_b2c');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertCount(98, $this->remoteVariants('shopify_b2c', 'BIG100'));

        // Shopify says there is a next page of variants: the job cannot see the whole coupon, so it must not touch it
        $id = $this->remoteDiscount('shopify_b2c', 'BIG100')['id'];
        $this->shopify->setDiscount($this->host('shopify_b2c'), $id, 'variants_overflow', true);
        $this->sell('shopify_b2c', 'BULK 50', 1);
        $before = $this->shopify->discounts($this->host('shopify_b2c'))[$id];
        $n = count($this->updates());

        $r = $this->tick('shopify_b2c');

        $this->assertFalse($r['ok']);
        $this->assertCount($n, $this->updates());
        $this->assertSame($before, $this->shopify->discounts($this->host('shopify_b2c'))[$id]);
        $this->assertSame('unmanaged_discount', $r['summary']['failures'][0]['kind']);
    }

    // ---------------------------------------------------------------------------------------------------------
    // freshness: stale / missing / failed refresh
    // ---------------------------------------------------------------------------------------------------------

    public function test_a_successful_refresh_advances_the_proof_and_the_window_chains_without_a_gap(): void
    {
        $this->markSalesRefreshed('pls', 60 * 24 * 3);   // last complete refresh 3 days ago
        $before = ShopifyCouponAccountState::forAccount('pls')->sales_refreshed_at;

        $r = app(ShopifyCouponSalesRefresher::class)->refresh('pls');

        $this->assertSame('refreshed', $r['status']);
        $this->assertTrue(ShopifyCouponAccountState::forAccount('pls')->sales_refreshed_at->gt($before));
        $this->assertSame(['kind' => 'artisan', 'command' => 'app:fetch-pls-sales-data', 'params' => ['--days' => 4]], $this->refreshJobs[0], '3 days + 1 overlap day, never --fresh');
        $this->assertTrue($this->sales()->snapshot('pls')['healthy']);
    }

    private function sales()
    {
        return app(\App\Services\ShopifyCoupons\ShopifyCouponSales::class);
    }

    public function test_each_account_refreshes_its_own_ledger_with_its_own_job_and_the_first_run_bootstraps_35_days(): void
    {
        DB::table('shopify_coupon_account_states')->delete();
        $plans = [];
        foreach (['shopify_b2c', 'pls', 'b5c'] as $a) {
            $plans[$a] = app(ShopifyCouponSalesRefresher::class)->plan($a);
            $this->assertTrue($plans[$a]['bootstrap']);
            $this->assertSame(35, $plans[$a]['days']);
        }
        $this->assertSame('app:fetch-shopify-b2c-metrics', $plans['shopify_b2c']['job']['command']);
        $this->assertSame('app:fetch-pls-sales-data', $plans['pls']['job']['command']);
        $this->assertContains($plans['b5c']['job']['kind'], ['b5c_api', 'artisan']);
        if ($plans['b5c']['job']['kind'] === 'artisan') {
            $this->assertSame('app:fetch-shopify-b2b-metrics', $plans['b5c']['job']['command']);
        }

        $this->markSalesRefreshed('shopify_b2c', 5);
        $this->assertSame(2, app(ShopifyCouponSalesRefresher::class)->plan('shopify_b2c')['days'], 'normal 10-minute cadence: the 2-day lookback');
        $this->assertFalse(app(ShopifyCouponSalesRefresher::class)->plan('shopify_b2c')['bootstrap']);
    }

    public function test_a_failed_refresh_never_advances_the_proof_and_stops_unproven_enrolment_but_still_removes_known_sales(): void
    {
        $this->assertTrue($this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W', 'CS 05 2W', 'ONLY B2C'])['ok']);
        $this->switchOn('shopify_b2c');
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $this->assertTrue($this->tick('shopify_b2c')['ok']);                      // CS 04 removed
        DB::table('shopify_b2c_daily_data')->where('sku', 'CS 04 2W')->delete();  // would be eligible again ...
        $this->markSalesRefreshed('shopify_b2c', 45);                             // ... but the last proof is 45 min old
        $stamp = ShopifyCouponAccountState::forAccount('shopify_b2c')->sales_refreshed_at;
        ShopifyCouponSalesRefresher::useRunner(fn () => ['ok' => false, 'message' => 'exit code 1 (Shopify API Error token shpat_abcdef0123456789abcdef)']);
        $this->sell('shopify_b2c', 'CS 05 2W', 1);                                // a sale that IS in the ledger

        $r = $this->tick('shopify_b2c');

        $this->assertFalse($r['ok'], 'a failed refresh is a failed run');
        $this->assertSame('failed', $r['refresh']['status']);
        $st = ShopifyCouponAccountState::forAccount('shopify_b2c');
        $this->assertEquals($stamp, $st->sales_refreshed_at, 'the proof did not advance');
        $this->assertFalse((bool) $st->sales_refresh_ok);
        $this->assertStringNotContainsString('shpat_abcdef', (string) $st->sales_refresh_error, 'secrets never stored');
        $this->assertSame(1, $st->consecutive_failures);
        $this->assertFalse((bool) $st->reconcile_ok);
        $this->assertSame([], $r['summary']['added'], 'zero is not trusted on stale data');
        $this->assertSame('CS 04 2W', $r['summary']['held_back'][0]['sku']);
        // a SKU the ledger already shows as sold is still taken off (the safe direction)
        $this->assertSame(['gid://shopify/ProductVariant/1003'], $this->remoteVariants('shopify_b2c'));
        $this->assertFalse($r['summary']['data_fresh']);
    }

    public function test_a_refresh_that_throws_is_a_failure_not_a_crash_and_not_fresh(): void
    {
        $this->switchOn('pls');
        $this->markSalesRefreshed('pls', 40);
        ShopifyCouponSalesRefresher::useRunner(function () {
            throw new \RuntimeException('connection reset');
        });

        $r = $this->tick('pls');

        $this->assertFalse($r['ok']);
        $this->assertSame('failed', $r['refresh']['status']);
        $this->assertStringContainsString('connection reset', (string) ShopifyCouponAccountState::forAccount('pls')->sales_refresh_error);
        $this->assertFalse($this->sales()->snapshot('pls')['healthy']);
    }

    public function test_a_missing_refresh_proof_blocks_every_enrolment(): void
    {
        $this->assertTrue($this->make('pls', 'SAVE05OFF', ['CS 04 2W'])['ok']);
        DB::table('shopify_coupon_account_states')->where('account', 'pls')->update(['sales_refreshed_at' => null, 'sales_refresh_ok' => null]);
        ShopifyCouponSalesRefresher::useRunner(fn () => ['ok' => false, 'message' => 'down']);
        $this->switchOn('pls');

        $r = $this->tick('pls');

        $this->assertFalse($r['ok']);
        $this->assertFalse($r['summary']['data_fresh']);
        $this->assertStringContainsString('no complete sales refresh', implode(' ', $r['summary']['data_problems']));
    }

    public function test_the_refresh_stands_aside_while_the_twice_daily_full_sync_is_running(): void
    {
        $events = $this->events();
        $e = $events['shopify-b2c-metrics'];
        $this->switchOn('shopify_b2c');
        $this->markSalesRefreshed('shopify_b2c', 50);
        $e->mutex->create($e);   // the full sync holds its overlap mutex
        try {
            $r = $this->tick('shopify_b2c');
        } finally {
            $e->mutex->forget($e);
        }

        $this->assertSame('deferred', $r['refresh']['status']);
        $this->assertSame([], $this->refreshJobs, 'no competing ingest while the full sync runs');
        $this->assertTrue($r['ok'], 'standing aside is not a failure');
        $this->assertFalse($r['summary']['data_fresh'], 'but the data is not called fresh, so nothing unproven is written');
        $this->assertNull(ShopifyCouponAccountState::forAccount('shopify_b2c')->reconcile_ok_at, 'and it does not count as a successful reconciliation');
        $this->assertFalse($this->sales()->snapshot('shopify_b2c')['healthy']);
        // once the sync is done the next run refreshes normally
        $this->assertTrue($this->tick('shopify_b2c')['ok']);
        $this->assertCount(1, $this->refreshJobs);
    }

    public function test_a_sale_that_lands_during_the_refresh_is_seen_before_any_re_enrolment(): void
    {
        $this->twoSkuCoupon();
        $this->switchOn('shopify_b2c');
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $this->assertTrue($this->tick('shopify_b2c')['ok']);                      // removed
        DB::table('shopify_b2c_daily_data')->where('sku', 'CS 04 2W')->delete();   // looks eligible in the (not yet refreshed) ledger
        $this->sales()->snapshot('shopify_b2c');                                   // and the gate has even cached that picture
        ShopifyCouponSalesRefresher::useRunner(function () {
            $this->sell('shopify_b2c', 'CS 04 2W', 1, 0);                         // the refresh pulls in a brand-new order

            return ['ok' => true, 'message' => null];
        });

        $r = $this->tick('shopify_b2c');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame([], $r['summary']['added']);
        $this->assertNotContains('gid://shopify/ProductVariant/1001', $this->remoteVariants('shopify_b2c'));
    }

    // ---------------------------------------------------------------------------------------------------------
    // locks, duplicates, retries, isolation
    // ---------------------------------------------------------------------------------------------------------

    public function test_a_duplicate_run_of_the_same_account_is_skipped_and_the_lock_is_released_afterwards(): void
    {
        $this->twoSkuCoupon();
        $this->switchOn('shopify_b2c');
        $held = Cache::lock('shopify-coupon-automation:shopify_b2c', 900);
        $this->assertTrue($held->get());
        $n = count($this->shopify->requests);

        $r = $this->tick('shopify_b2c');

        $this->assertSame('skipped_locked', $r['status']);
        $this->assertSame([], $this->refreshJobs);
        $this->assertCount($n, $this->shopify->requests);
        // another account is NOT blocked by it
        $this->switchOn('pls');
        $this->assertSame('completed', $this->tick('pls')['status']);

        $held->release();
        $this->assertSame('completed', $this->tick('shopify_b2c')['status']);
        $this->assertTrue(Cache::lock('shopify-coupon-automation:shopify_b2c', 5)->get(), 'released after a normal run');
    }

    public function test_a_crashed_runs_lock_expires_and_the_next_run_proceeds(): void
    {
        $this->switchOn('b5c');
        Cache::lock('shopify-coupon-automation:b5c', 900)->get();   // a crashed process never releases it
        $this->assertSame('skipped_locked', $this->tick('b5c')['status']);

        $this->travel(901)->seconds();

        $this->assertSame('completed', $this->tick('b5c')['status']);
    }

    public function test_the_lock_is_released_after_a_run_whose_refresh_throws(): void
    {
        $this->switchOn('pls');
        ShopifyCouponSalesRefresher::useRunner(function () {
            throw new \Error('boom');
        });
        $this->auto()->run('pls', ['execute' => true]);

        $this->assertTrue(Cache::lock('shopify-coupon-automation:pls', 5)->get());
    }

    public function test_temporary_shopify_failures_are_retried_and_every_retry_reads_shopify_first(): void
    {
        $this->twoSkuCoupon();
        $this->switchOn('shopify_b2c');
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        config(['shopify_coupons.retry_times' => 1]);
        $this->shopify->set($this->host('shopify_b2c'), 'read_timeouts', 1);   // the first Shopify read of the run times out
        $reads = $this->shopify->count('codeDiscountNode');

        $r = $this->tick('shopify_b2c');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame(2, $r['results'][0]['attempts']);
        $this->assertGreaterThan($reads + 1, $this->shopify->count('codeDiscountNode'), 'the retry re-read Shopify');
        $this->assertCount(1, array_filter($this->shopify->mutations(), fn ($m) => $m === 'discountCodeBasicUpdate'), 'exactly one removal, no double-apply');
        $this->assertNotEmpty($this->sleeps, 'it waited between attempts');
    }

    public function test_throttling_that_never_clears_is_a_reported_failure_after_the_retries_and_changes_nothing(): void
    {
        $this->twoSkuCoupon();
        $this->switchOn('shopify_b2c');
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $this->shopify->set($this->host('shopify_b2c'), 'throttle_mutation', 999);

        $r = $this->tick('shopify_b2c');

        $this->assertFalse($r['ok']);
        $this->assertSame('throttled', $r['summary']['failures'][0]['kind']);
        $this->assertSame(3, $r['summary']['failures'][0]['attempts'], '1 + 2 retries');
        $this->assertCount(2, $this->remoteVariants('shopify_b2c'), 'nothing was changed');
        $st = ShopifyCouponAccountState::forAccount('shopify_b2c');
        $this->assertFalse((bool) $st->reconcile_ok);
        $this->assertNotNull($st->reconcile_error);

        // next tick, throttling gone: it just completes
        $this->shopify->set($this->host('shopify_b2c'), 'throttle_mutation', 0);
        $this->assertTrue($this->tick('shopify_b2c')['ok']);
        $this->assertCount(1, $this->remoteVariants('shopify_b2c'));
        $this->assertSame(0, ShopifyCouponAccountState::forAccount('shopify_b2c')->consecutive_failures);
    }

    public function test_a_timeout_on_the_write_is_a_failure_that_a_later_run_recovers_from(): void
    {
        $this->twoSkuCoupon();
        $this->switchOn('shopify_b2c');
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $this->shopify->set($this->host('shopify_b2c'), 'timeout_on_mutation', true);

        $r = $this->tick('shopify_b2c');

        $this->assertFalse($r['ok']);
        $this->assertSame('timeout', $r['summary']['failures'][0]['kind']);
        $this->assertNotNull(ShopifyCoupon::query()->first()->discount_id, 'a failed attempt never corrupts the stored coupon');
        $this->assertContains(ShopifyCoupon::query()->first()->sync_status, ['verified', 'drift']);
        $this->assertCount(2, ShopifyCouponItem::query()->where('state', '!=', 'removed_sold')->get());

        $this->shopify->set($this->host('shopify_b2c'), 'timeout_on_mutation', false);
        $this->assertTrue($this->tick('shopify_b2c')['ok']);
        $this->assertCount(1, $this->remoteVariants('shopify_b2c'));
    }

    public function test_a_removal_that_shopify_accepts_but_does_not_perform_is_a_failed_run(): void
    {
        $this->twoSkuCoupon();
        $this->switchOn('shopify_b2c');
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $this->shopify->set($this->host('shopify_b2c'), 'remove_noop', true);

        $r = $this->tick('shopify_b2c');

        $this->assertFalse($r['ok']);
        $this->assertNotSame('removed_sold', ShopifyCouponItem::query()->where('sku', 'CS 04 2W')->value('state'), 'not recorded as removed');
        $this->assertFalse((bool) ShopifyCouponAccountState::forAccount('shopify_b2c')->reconcile_ok);
    }

    public function test_a_failed_read_after_write_is_not_reported_as_success(): void
    {
        $this->twoSkuCoupon();
        $this->switchOn('shopify_b2c');
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        config(['shopify_coupons.retry_times' => 1]);
        $this->shopify->set($this->host('shopify_b2c'), 'fail_read_after_write', 1);

        $r = $this->tick('shopify_b2c');

        // Shopify applied the change but the read-back timed out: that is a FAILED run (never "done on a guess") and it is not retried
        // as a temporary error, because the write itself was applied.
        $this->assertFalse($r['ok']);
        $this->assertSame('verification_failed', $r['summary']['failures'][0]['kind']);
        $this->assertSame(1, $r['summary']['failures'][0]['attempts']);
        $this->assertSame([], $r['summary']['removed'], 'a failed coupon never counts its attempted change as done');
        $this->assertCount(1, $this->updates(), 'exactly one update was ever sent');
        $this->assertFalse((bool) ShopifyCouponAccountState::forAccount('shopify_b2c')->reconcile_ok);

        // the next tick re-reads Shopify, finds the removal really happened, records it and ends green: no second removal is sent
        $r = $this->tick('shopify_b2c');
        $this->assertTrue($r['ok'], $r['message']);
        $this->assertCount(1, $this->updates());
        $this->assertSame('removed_sold', ShopifyCouponItem::query()->where('sku', 'CS 04 2W')->value('state'));
    }

    public function test_one_account_failing_does_not_stop_the_others_and_each_gets_its_own_state_and_log(): void
    {
        foreach (['shopify_b2c', 'pls', 'b5c'] as $a) {
            $this->twoSkuCoupon($a);
            $this->switchOn($a);
            $this->sell($a, 'CS 04 2W', 1);
        }
        $this->shopify->set($this->host('pls'), 'throttle_mutation', 999);          // PLS's store is down
        ShopifyCouponSalesRefresher::useRunner(function (array $job) {            // and B5C's sales refresh fails
            $this->refreshJobs[] = $job;

            return ['ok' => ! (($job['command'] ?? '') === '' && $job['kind'] === 'b5c_api') && ($job['command'] ?? '') !== 'app:fetch-shopify-b2b-metrics', 'message' => 'b5c ingest failed'];
        });

        $all = $this->auto()->runAll(null, ['execute' => true]);

        $this->assertTrue($all['shopify_b2c']['ok'], $all['shopify_b2c']['message']);
        $this->assertFalse($all['pls']['ok']);
        $this->assertFalse($all['b5c']['ok']);
        $this->assertCount(1, $this->remoteVariants('shopify_b2c'), 'B2C was fully reconciled');
        $this->assertCount(2, $this->remoteVariants('pls'));
        $this->assertCount(3, $this->refreshJobs, 'each account ran its own refresh');
        foreach (['shopify_b2c', 'pls', 'b5c'] as $a) {
            $this->assertSame(1, ShopifyCouponAuditLog::query()->where('account', $a)->where('action', 'automation_run')->count(), $a);
        }
        $this->assertTrue((bool) ShopifyCouponAccountState::forAccount('shopify_b2c')->reconcile_ok);
        $this->assertFalse((bool) ShopifyCouponAccountState::forAccount('pls')->reconcile_ok);
        // every request each store received carried only that store's token
        foreach ($this->shopify->requests as $q) {
            $this->assertSame(self::stores()[$this->accountOfHost($q['host'])]['token'], $q['token']);
        }
    }

    private function accountOfHost(string $host): string
    {
        foreach (self::stores() as $a => $s) {
            if ($s['host'] === $host) {
                return $a;
            }
        }
        $this->fail('request to an unknown host '.$host);
    }

    public function test_an_exception_inside_one_account_run_is_contained(): void
    {
        $this->switchOn('shopify_b2c');
        $this->switchOn('pls');
        $this->switchOn('b5c');
        $boom = new class(app(\App\Services\ShopifyCoupons\ShopifyCouponService::class), app(ShopifyCouponSalesRefresher::class), $this->sales()) extends ShopifyCouponAutomation {
            public function run(string $account, array $opts = []): array
            {
                if ($account === 'pls') {
                    throw new \RuntimeException('unexpected');
                }

                return parent::run($account, $opts);
            }
        };

        $all = $boom->runAll(null, ['execute' => true]);

        $this->assertSame('failed', $all['pls']['status']);
        $this->assertSame('completed', $all['shopify_b2c']['status']);
        $this->assertSame('completed', $all['b5c']['status']);
    }

    // ---------------------------------------------------------------------------------------------------------
    // status + controller (UI)
    // ---------------------------------------------------------------------------------------------------------

    public function test_the_status_reports_every_panel_field_without_calling_shopify(): void
    {
        $this->assertTrue($this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W', 'CS 05 2W', 'ONLY B2C'])['ok']);
        $this->switchOn('shopify_b2c');
        $this->sell('shopify_b2c', 'CS 04 2W', 1);                              // sold, still enrolled  -> pending removal
        $this->sell('shopify_b2c', 'CS 05 2W', null);                           // unknown               -> held
        $this->events();
        config(['shopify_coupons.live_writes' => false]);
        $n = count($this->shopify->requests);

        $s = $this->auto()->status('shopify_b2c');

        $this->assertCount($n, $this->shopify->requests, 'a page load never calls Shopify');
        $this->assertTrue($s['automation_enabled']);
        $this->assertSame('dry_run', $s['effective'], 'live writes are off: the panel says dry run, not live');
        $this->assertSame(['CS 04 2W'], $s['sold_pending_removal']);
        $this->assertSame('CS 05 2W', $s['held_skus'][0]['sku']);
        $this->assertSame(1, $s['counts']['sold_pending_removal']);
        $this->assertSame(1, $s['counts']['held']);
        $this->assertSame(1, $s['counts']['eligible_zero']);
        $this->assertNotNull($s['sales_refreshed_at']);
        $this->assertSame('3-59/10', $s['schedule']);
        $this->assertNotNull($s['next_run_at']);
        $this->assertTrue($s['ledger']['fresh']);

        $this->tick('shopify_b2c');
        $this->live();
        $this->assertSame('live', $this->auto()->status('shopify_b2c')['effective']);
        $this->assertNotNull($this->auto()->status('shopify_b2c')['reconcile_ok_at']);
        $this->assertSame('off', $this->auto()->status('pls')['effective']);
    }

    public function test_the_status_shows_zero_sold_skus_waiting_for_enrolment_and_failed_operations(): void
    {
        $this->twoSkuCoupon();
        $this->switchOn('shopify_b2c');
        $this->live();
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $this->tick('shopify_b2c');
        DB::table('shopify_b2c_daily_data')->where('sku', 'CS 04 2W')->delete();

        $this->assertSame(['CS 04 2W'], $this->auto()->status('shopify_b2c')['zero_pending_enrollment']);

        $this->shopify->set($this->host('shopify_b2c'), 'throttle_mutation', 999);
        $this->tick('shopify_b2c');
        $this->assertGreaterThan(0, $this->auto()->status('shopify_b2c')['counts']['failed_operations_24h']);
    }

    public function test_the_controller_switch_needs_confirmation_and_cannot_bypass_the_sales_rule(): void
    {
        $ctl = app(ShopifyCouponsController::class);
        $this->assertSame(422, $ctl->setAutomation(Request::create('/x', 'POST', ['enabled' => 1]), 'pls')->getStatusCode(), 'confirm=1 is required');
        $this->assertFalse((bool) ShopifyCouponAccountState::forAccount('pls')->automation_enabled);
        $this->assertSame(422, $ctl->setAutomation(Request::create('/x', 'POST', ['confirm' => 1]), 'pls')->getStatusCode(), 'enabled is required');
        $this->assertSame(422, $ctl->setAutomation(Request::create('/x', 'POST', ['confirm' => 1, 'enabled' => 1]), 'nope')->getStatusCode());

        $on = $ctl->setAutomation(Request::create('/x', 'POST', ['confirm' => 1, 'enabled' => 1]), 'pls');
        $this->assertSame(200, $on->getStatusCode());
        $this->assertTrue($on->getData(true)['automation_enabled']);
        $this->assertSame('pls', $on->getData(true)['account']);
        $this->assertFalse((bool) ShopifyCouponAccountState::forAccount('shopify_b2c')->automation_enabled, 'other accounts are not switched');
        $this->assertSame('automation_switch', ShopifyCouponAuditLog::query()->latest('id')->value('action'));

        $get = $ctl->automation('pls');
        $this->assertSame(200, $get->getStatusCode());
        $this->assertSame(422, $ctl->automation('nope')->getStatusCode());
        $this->assertSame([], $this->shopify->mutations(), 'switching never touches Shopify');

        $off = $ctl->setAutomation(Request::create('/x', 'POST', ['confirm' => 1, 'enabled' => 0]), 'pls');
        $this->assertFalse($off->getData(true)['automation_enabled']);
    }

    public function test_the_page_posts_the_reenroll_option_and_has_the_automation_panel(): void
    {
        $view = (string) file_get_contents(resource_path('views/market-places/shopify_coupons.blade.php'));
        $this->assertStringContainsString("base() + '/automation'", $view);
        $this->assertStringContainsString('reenroll: 1', $view);
        $this->assertStringContainsString('loadAuto', $view);
        $routes = app('router')->getRoutes();
        $this->assertNotNull($routes->getByName('shopify.coupons.automation'));
        $this->assertNotNull($routes->getByName('shopify.coupons.automation.set'));
    }

    // ---------------------------------------------------------------------------------------------------------
    // safety: what the automation can and cannot send
    // ---------------------------------------------------------------------------------------------------------

    public function test_a_full_cycle_sends_only_the_four_discount_mutations_and_never_a_price_inventory_or_listing_change(): void
    {
        foreach (['shopify_b2c', 'pls', 'b5c'] as $a) {
            $this->twoSkuCoupon($a);
            $this->switchOn($a);
            $this->sell($a, 'CS 04 2W', 1);
        }
        $this->auto()->runAll(null, ['execute' => true]);
        foreach (['shopify_b2c', 'pls', 'b5c'] as $a) {
            DB::table($this->ledgerTable($a))->where('sku', 'CS 04 2W')->delete();
        }
        $this->auto()->runAll(null, ['execute' => true]);

        $allowed = ['discountCodeBasicCreate', 'discountCodeBasicUpdate', 'discountCodeActivate', 'discountCodeDeactivate', 'currentAppInstallation', 'codeDiscountNode', 'codeDiscountNodeByCode', 'nodes(ids', 'productVariants', 'nodes'];
        foreach ($this->shopify->requests as $q) {
            $this->assertContains($q['op'], $allowed, 'unexpected operation '.$q['op']);
            $this->assertDoesNotMatchRegularExpression('/productVariantsBulkUpdate|productUpdate|inventory|compareAt|"price"|priceListPrice|productVariantUpdate|discountCodeDelete|discountCodeBulk/i', $q['query'].json_encode($q['vars']));
        }
        $this->assertSame(4, DB::table('shopify_skus')->count(), 'the app SKU table is untouched');
        $this->assertSame('1001', DB::table('shopify_skus')->where('sku', 'CS 04 2W')->value('variant_id'));
    }

    public function test_the_refresh_jobs_are_only_the_three_ledger_syncs_never_fresh_and_never_a_marketplace_push(): void
    {
        $r = app(ShopifyCouponSalesRefresher::class);
        foreach (['shopify_b2c', 'pls', 'b5c'] as $a) {
            $job = $r->plan($a)['job'];
            $this->assertArrayNotHasKey('--fresh', (array) ($job['params'] ?? []));
            if ($job['kind'] === 'artisan') {
                $this->assertContains($job['command'], ['app:fetch-shopify-b2c-metrics', 'app:fetch-pls-sales-data', 'app:fetch-shopify-b2b-metrics']);
            }
        }
        // the automation reads no eBay / Promotions / Push-on-Reload setting at all
        $src = (string) file_get_contents(base_path('app/Services/ShopifyCoupons/ShopifyCouponAutomation.php')).(string) file_get_contents(base_path('app/Services/ShopifyCoupons/ShopifyCouponSalesRefresher.php'));
        $this->assertDoesNotMatchRegularExpression('/push_on_reload|PushOnReload|promotions_page|EbayCoupon|ebay_/i', $src);
    }

    public function test_the_b5c_refresh_uses_the_ledger_only_sync_and_it_imports_nothing(): void
    {
        $src = (string) file_get_contents(base_path('app/Services/MarketplaceManager/B5cB2bOrderSyncService.php'));
        $start = strpos($src, 'public function syncLedgerOnly');
        $this->assertNotFalse($start);
        $body = substr($src, $start, 2500);
        $this->assertDoesNotMatchRegularExpression('/dispatch\(|Queue::|importOrders|queueImport|ShopifyB2B(Order)?Import|Http::post/', $body);
        $this->assertStringContainsString("'kind' => 'b5c_api'", (string) file_get_contents(base_path('app/Services/ShopifyCoupons/ShopifyCouponSalesRefresher.php')));
    }

    public function test_the_failure_message_stored_for_a_refresh_never_contains_a_token(): void
    {
        ShopifyCouponSalesRefresher::useRunner(fn () => ['ok' => false, 'message' => 'denied shpat_0123456789abcdef0123456789abcdef and '.str_repeat('A', 80)]);
        app(ShopifyCouponSalesRefresher::class)->refresh('b5c');

        $err = (string) ShopifyCouponAccountState::forAccount('b5c')->sales_refresh_error;
        $this->assertStringNotContainsString('shpat_0123', $err);
        $this->assertStringNotContainsString(str_repeat('A', 40), $err);
        $this->assertLessThanOrEqual(300, mb_strlen($err));
    }

    public function test_the_command_exit_code_reports_a_failed_account_so_the_scheduler_log_shows_it(): void
    {
        $this->twoSkuCoupon();
        $this->switchOn('shopify_b2c');
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $this->shopify->set($this->host('shopify_b2c'), 'throttle_mutation', 999);

        $this->artisan('shopify:coupon-automation', ['account' => 'shopify_b2c', '--execute' => true])->assertExitCode(1);

        $this->shopify->set($this->host('shopify_b2c'), 'throttle_mutation', 0);
        $this->artisan('shopify:coupon-automation', ['account' => 'shopify_b2c', '--execute' => true])->assertExitCode(0);
    }

    public function test_the_manual_sales_refresh_command_only_shows_the_plan_unless_run(): void
    {
        $this->artisan('shopify:coupon-sales-refresh', ['account' => 'pls'])->assertExitCode(0);
        $this->assertSame([], $this->refreshJobs, 'no ingest without --run');

        $this->artisan('shopify:coupon-sales-refresh', ['account' => 'pls', '--run' => true])->assertExitCode(0);
        $this->assertCount(1, $this->refreshJobs);
        $this->artisan('shopify:coupon-sales-refresh', ['account' => 'nope'])->assertExitCode(2);
    }
}
