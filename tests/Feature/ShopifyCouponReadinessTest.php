<?php

namespace Tests\Feature;

use App\Http\Controllers\MarketPlace\ShopifyCouponsController;
use App\Models\ShopifyCoupon;
use App\Models\ShopifyCouponAccountState;
use App\Services\ShopifyCoupons\ShopifyCouponAccounts;
use App\Services\ShopifyCoupons\ShopifyCouponAutomation;
use App\Services\ShopifyCoupons\ShopifyCouponSales as S;
use App\Services\ShopifyCoupons\ShopifyCouponSalesRefresher;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Production-readiness guards around the three accounts: B5C's authoritative sales source must be confirmed (else B5C is unavailable
 * and its automation blocked), missing store credentials block the account, a stamp is only trusted for the source it was written
 * for, safe defaults (everything OFF, live writes off), and independence of the three accounts.
 *   php -d memory_limit=1G vendor/bin/phpunit tests/Feature/ShopifyCouponReadinessTest.php
 */
class ShopifyCouponReadinessTest extends ShopifyCouponTestCase
{
    private function auto(): ShopifyCouponAutomation
    {
        return app(ShopifyCouponAutomation::class);
    }

    // ---------------------------------------------------------------- B5C source

    public function test_b5c_with_the_b2b_api_key_reads_the_business5core_api_and_with_no_key_the_shopify_b5c_store(): void
    {
        config(['services.b5cb2b.api_key' => 'k']);
        $this->assertSame('business5core_api', S::salesSource('b5c'));
        config(['services.b5cb2b.api_key' => '']);
        $this->assertSame('shopify_b5c', S::salesSource('b5c'));
        $this->assertSame('shopify_b2c', S::salesSource('shopify_b2c'));
        $this->assertSame('pls', S::salesSource('pls'));
    }

    public function test_an_unconfirmed_b5c_source_makes_b5c_unavailable_and_blocks_its_automation_but_not_the_other_accounts(): void
    {
        config(['shopify_coupons.b5c.confirmed_sales_source' => '', 'services.b5cb2b.api_key' => 'k']);
        $this->assertNotSame([], S::sourceProblems('b5c'));
        $this->assertSame([], S::sourceProblems('shopify_b2c'));
        $this->assertSame([], S::sourceProblems('pls'));

        // the SKU's sales are never believed to be zero
        $this->markSalesRefreshed('b5c');
        app(S::class)->forget();
        $this->assertSame('unavailable', app(S::class)->classify('b5c', ['CS 04 2W'])['CS 04 2W']['state']);
        $this->assertSame('zero', app(S::class)->classify('shopify_b2c', ['CS 04 2W'])['CS 04 2W']['state'], 'B2C is unaffected');

        // it cannot be switched on, and a run does nothing
        $r = $this->auto()->setEnabled('b5c', true, 'tester');
        $this->assertFalse($r['ok']);
        $this->assertSame('automation_blocked', $r['kind']);
        $this->assertFalse((bool) ShopifyCouponAccountState::forAccount('b5c')->automation_enabled);
        DB::table('shopify_coupon_account_states')->where('account', 'b5c')->update(['automation_enabled' => 1]);   // even if it was switched on earlier
        $this->shopify->requests = [];
        $run = $this->auto()->run('b5c', ['execute' => true]);
        $this->assertFalse($run['ok']);
        $this->assertSame('blocked', $run['status']);
        $this->assertSame([], $this->shopify->requests);
        $this->assertSame([], $this->refreshJobs, 'not even a refresh');
        $st = $this->auto()->status('b5c');
        $this->assertTrue($st['blocked']);
        $this->assertNotEmpty($st['blockers']);
        $this->assertSame('blocked', $st['effective']);
        $this->assertTrue($this->auto()->setEnabled('shopify_b2c', true, 'tester')['ok'], 'B2C can still be switched on');
        $this->assertTrue($this->auto()->setEnabled('pls', true, 'tester')['ok']);
    }

    public function test_a_confirmation_for_the_other_b5c_source_blocks_until_it_is_re_confirmed(): void
    {
        config(['shopify_coupons.b5c.confirmed_sales_source' => 'shopify_b5c', 'services.b5cb2b.api_key' => 'k']);   // production flipped to the API
        $this->assertStringContainsString('re-confirm', implode(' ', S::sourceProblems('b5c')));
        $this->assertFalse($this->auto()->setEnabled('b5c', true, 'tester')['ok']);

        config(['shopify_coupons.b5c.confirmed_sales_source' => 'business5core_api']);
        $this->assertSame([], S::sourceProblems('b5c'));
        $this->assertTrue($this->auto()->setEnabled('b5c', true, 'tester')['ok']);
    }

    public function test_a_freshness_stamp_written_for_one_b5c_source_is_not_trusted_for_the_other(): void
    {
        config(['shopify_coupons.b5c.confirmed_sales_source' => 'business5core_api', 'services.b5cb2b.api_key' => 'k']);
        $this->markSalesRefreshed('b5c');                                  // stamped for business5core_api
        DB::table('shopify_coupon_account_states')->where('account', 'b5c')->update(['sales_source' => 'shopify_b5c']);   // ...but the data came from the other path
        app(S::class)->forget();

        $c = app(S::class)->classify('b5c', ['CS 04 2W'])['CS 04 2W'];

        $this->assertSame('unavailable', $c['state']);
        $this->assertStringContainsString('now reads', $c['reason']);

        DB::table('shopify_coupon_account_states')->where('account', 'b5c')->update(['sales_source' => 'business5core_api']);
        app(S::class)->forget();
        $this->assertSame('zero', app(S::class)->classify('b5c', ['CS 04 2W'])['CS 04 2W']['state']);
    }

    // ---------------------------------------------------------------- credentials

    #[DataProvider('accounts')]
    public function test_missing_store_credentials_block_the_account_without_a_network_call(string $account): void
    {
        $this->assertTrue(ShopifyCouponAccounts::credentialsConfigured($account));
        config([
            'services.shopify.store_url' => null, 'services.shopify.domain' => null, 'services.shopify.access_token' => null,
            'services.prolightsounds.domain' => null, 'services.prolightsounds.store_url' => null, 'services.prolightsounds.access_token' => null,
            'services.shopify_b5c.domain' => null, 'services.shopify_b5c.access_token' => null,
        ]);
        $this->assertFalse(ShopifyCouponAccounts::credentialsConfigured($account));
        $this->assertNotSame([], $this->auto()->blockers($account));
        $this->assertFalse($this->auto()->setEnabled($account, true, 'tester')['ok']);
        $this->shopify->requests = [];
        DB::table('shopify_coupon_account_states')->where('account', $account)->update(['automation_enabled' => 1]);
        $this->assertSame('blocked', $this->auto()->run($account, ['execute' => true])['status']);
        $this->assertSame([], $this->shopify->requests);
    }

    public function test_the_controller_answers_422_with_the_blockers_when_the_switch_is_refused(): void
    {
        config(['shopify_coupons.b5c.confirmed_sales_source' => '']);
        $ctl = app(ShopifyCouponsController::class);

        $r = $ctl->setAutomation(Request::create('/x', 'POST', ['confirm' => 1, 'enabled' => 1]), 'b5c');

        $this->assertSame(422, $r->getStatusCode());
        $this->assertSame('automation_blocked', $r->getData(true)['kind']);
        $this->assertNotEmpty($r->getData(true)['blockers']);
        $this->assertFalse((bool) ShopifyCouponAccountState::forAccount('b5c')->automation_enabled);
        $this->assertSame(200, $ctl->setAutomation(Request::create('/x', 'POST', ['confirm' => 1, 'enabled' => 0]), 'b5c')->getStatusCode(), 'switching OFF is always allowed');
    }

    // ---------------------------------------------------------------- defaults / status

    public function test_defaults_everything_is_off_and_live_writes_are_off(): void
    {
        $this->assertFalse((bool) config('shopify_coupons.live_writes'));
        foreach (['shopify_b2c', 'pls', 'b5c'] as $a) {
            $this->assertFalse((bool) ShopifyCouponAccountState::forAccount($a)->automation_enabled, $a.' is OFF until someone switches it on');
            $this->assertSame('skipped_off', $this->auto()->run($a, ['execute' => true])['status']);
        }
        $this->assertSame([], $this->shopify->requests);
        $this->assertSame([], $this->refreshJobs, 'an OFF account is not even refreshed');
        $this->assertStringContainsString("env('SHOPIFY_COUPONS_LIVE_WRITES', false)", (string) file_get_contents(base_path('config/shopify_coupons.php')));
        $this->assertStringContainsString("env('SHOPIFY_COUPON_B5C_SALES_SOURCE', '')", (string) file_get_contents(base_path('config/shopify_coupons.php')), 'B5C confirmation defaults to NOT confirmed');
    }

    public function test_switching_on_with_live_writes_off_runs_dry_and_never_calls_a_shopify_mutation(): void
    {
        $this->assertTrue($this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W'])['ok']);
        config(['shopify_coupons.live_writes' => false]);
        $this->assertTrue($this->auto()->setEnabled('shopify_b2c', true, 'tester')['ok']);
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $n = count($this->shopify->mutations());

        $r = $this->auto()->run('shopify_b2c', ['execute' => true]);

        $this->assertSame('dry_run', $r['mode']);
        $this->assertCount($n, $this->shopify->mutations());
        $this->assertSame('ACTIVE', collect($this->shopify->discounts($this->host('shopify_b2c')))->first()['status']);
    }

    public function test_an_enabled_account_whose_job_has_not_run_for_a_long_time_is_flagged_overdue(): void
    {
        $this->assertTrue($this->auto()->setEnabled('pls', true, 'tester')['ok']);
        DB::table('shopify_coupon_account_states')->where('account', 'pls')->update(['automation_changed_at' => now()->subMinutes(60), 'reconcile_finished_at' => now()->subMinutes(60)]);
        $this->assertTrue($this->auto()->status('pls')['overdue'], 'enabled, and nothing has finished for 60 minutes');

        DB::table('shopify_coupon_account_states')->where('account', 'pls')->update(['reconcile_finished_at' => now()->subMinutes(5)]);
        $this->assertFalse($this->auto()->status('pls')['overdue']);

        DB::table('shopify_coupon_account_states')->where('account', 'pls')->update(['automation_enabled' => 0, 'reconcile_finished_at' => now()->subMinutes(500)]);
        $this->assertFalse($this->auto()->status('pls')['overdue'], 'an OFF account is never "overdue"');
    }

    // ---------------------------------------------------------------- schedule independence

    public function test_the_three_schedules_are_independent_every_ten_minutes_staggered_and_never_overlapping_the_full_syncs(): void
    {
        $this->app->make(ConsoleKernel::class)->bootstrap();
        $by = [];
        foreach ($this->app->make(Schedule::class)->events() as $e) {
            $by[(string) $e->description] = $e;
        }
        $expr = [];
        foreach (['shopify_b2c', 'pls', 'b5c'] as $a) {
            $e = $by[ShopifyCouponAutomation::eventName($a)] ?? null;
            $this->assertNotNull($e, $a.' is scheduled');
            $this->assertStringContainsString('shopify:coupon-automation '.$a.' --execute', (string) $e->command);
            $this->assertTrue($e->withoutOverlapping);
            $this->assertTrue($e->runInBackground);
            $this->assertStringNotContainsString('--no-execute', (string) $e->command);
            $expr[$a] = $e->expression;
        }
        $this->assertCount(3, array_unique($expr), 'three different minute offsets');
        foreach ($expr as $x) {
            $this->assertMatchesRegularExpression('#^\d+-59/10 \* \* \* \*$#', $x);
        }
        // the full sales syncs the refresh stands aside for exist under exactly those names
        foreach (['shopify-b2c-metrics', 'shopify-b2b-metrics', 'fetch-pls-sales-data'] as $name) {
            $this->assertArrayHasKey($name, $by, 'full sync '.$name.' is registered');
        }
    }

    public function test_the_sales_refresh_stands_aside_while_any_of_the_three_full_syncs_runs_and_never_advances_the_stamp(): void
    {
        $this->app->make(ConsoleKernel::class)->bootstrap();
        $events = [];
        foreach ($this->app->make(Schedule::class)->events() as $e) {
            $events[(string) $e->description] = $e;
        }
        foreach (['shopify_b2c' => 'shopify-b2c-metrics', 'b5c' => 'shopify-b2b-metrics', 'pls' => 'fetch-pls-sales-data'] as $account => $name) {
            $e = $events[$name];
            $this->markSalesRefreshed($account, 5);
            $stamp = (string) DB::table('shopify_coupon_account_states')->where('account', $account)->value('sales_refreshed_at');
            $e->mutex->create($e);   // the scheduled full sync holds its overlap mutex
            $this->refreshJobs = [];

            $r = app(ShopifyCouponSalesRefresher::class)->refresh($account);

            $e->mutex->forget($e);
            $this->assertSame('deferred', $r['status'], $account);
            $this->assertFalse($r['ok']);
            $this->assertSame([], $this->refreshJobs, $account.': no ingest started next to the full sync');
            $this->assertSame($stamp, (string) DB::table('shopify_coupon_account_states')->where('account', $account)->value('sales_refreshed_at'));
            // the other accounts keep refreshing meanwhile
            $this->assertSame('refreshed', app(ShopifyCouponSalesRefresher::class)->refresh($account === 'pls' ? 'shopify_b2c' : 'pls')['status']);
        }
    }

    public function test_one_failing_account_does_not_block_the_others(): void
    {
        foreach (['shopify_b2c', 'pls', 'b5c'] as $a) {
            $this->assertTrue($this->auto()->setEnabled($a, true, 'tester')['ok'], $a);
        }
        ShopifyCouponSalesRefresher::useRunner(function (array $job) {
            if (($job['command'] ?? '') === 'app:fetch-pls-sales-data') {
                throw new \RuntimeException('PLS exploded');
            }
            $this->refreshJobs[] = $job;

            return ['ok' => true, 'message' => null];
        });

        $res = [];
        foreach (['shopify_b2c', 'pls', 'b5c'] as $a) {
            $res[$a] = $this->auto()->run($a, ['execute' => true]);
        }

        $this->assertTrue($res['shopify_b2c']['ok'], $res['shopify_b2c']['message']);
        $this->assertTrue($res['b5c']['ok'], $res['b5c']['message']);
        $this->assertSame(1, (int) ShopifyCouponAccountState::forAccount('pls')->consecutive_failures);
        $this->assertSame(0, (int) ShopifyCouponAccountState::forAccount('shopify_b2c')->consecutive_failures);
    }
}
