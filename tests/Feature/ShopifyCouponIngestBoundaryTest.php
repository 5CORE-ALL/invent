<?php

namespace Tests\Feature;

use App\Models\ShopifyB2CDailyData;
use App\Services\ShopifyCoupons\ShopifyCouponSales as S;
use App\Services\ShopifyCoupons\ShopifyCouponSalesRefresher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * The sales refresh at the REAL ingest-command boundaries, against fake Shopify / Business 5 Core API servers (Http::fake, no network):
 * every page is fetched (page 2+ send the cursor alone), a failed / truncated / unreadable read exits non-zero and NEVER advances the
 * freshness stamp, refunds and cancellations are handled, re-ingest is idempotent, the first refresh covers the whole L30 window, and the
 * automation does nothing to coupons until the first refresh has succeeded.
 *
 * The four ledgers are MySQL TEMPORARY tables created LIKE the real ones (same columns and unique keys), so no real row is touched.
 *   php -d memory_limit=1G vendor/bin/phpunit tests/Feature/ShopifyCouponIngestBoundaryTest.php
 */
class ShopifyCouponIngestBoundaryTest extends ShopifyCouponTestCase
{
    /** @var list<array{host: string, path: string, query: array<string, mixed>}> */
    private array $rest = [];

    /** @var array<string, list<array<string, mixed>>> host => page specs (['orders'=>[...]] | ['status'=>500] | ['throw'=>true] | ['body'=>[...]]) */
    private array $pages = [];

    /** @var list<array<string, mixed>> B5C API list pages when `since` is sent / when it is not */
    private array $b5cSince = [];

    private array $b5cAll = [];

    /** @var array<int, array<string, mixed>|null> B5C order detail by id (null = the detail call fails) */
    private array $b5cDetail = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['shopify_b2c_daily_data', 'shopify_b2b_daily_data', 'pls_sales', 'b5c_b2b_orders'] as $t) {
            DB::statement('DROP TEMPORARY TABLE IF EXISTS `'.$t.'`');
            if (! \Illuminate\Support\Facades\Schema::hasTable($t)) {
                $this->markTestSkipped('The real table '.$t.' is needed as a template (CREATE TEMPORARY TABLE ... LIKE).');
            }
            // same columns and unique keys as the real table, but a TEMPORARY copy (CREATE ... LIKE cannot reuse the name)
            $ddl = (string) (((array) DB::selectOne('SHOW CREATE TABLE `'.$t.'`'))['Create Table'] ?? '');
            $ddl = preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $ddl);
            $ddl = preg_replace('/,\s*CONSTRAINT [^\n]+FOREIGN KEY[^\n]+/', '', (string) $ddl);
            DB::statement((string) $ddl);
        }
        DB::table('shopify_coupon_account_states')->truncate();   // no refresh has ever happened
        app(S::class)->forget();
        ShopifyCouponSalesRefresher::useRunner(null);             // the REAL refresh jobs
        config(['services.b5cb2b.url' => 'https://business5core.com']);
        $this->rest = [];
        $this->pages = [];
        $this->b5cSince = $this->b5cAll = $this->b5cDetail = [];
    }

    // ---------------------------------------------------------------- fake servers

    private function serve(): void
    {
        Http::swap(new HttpFactory());   // drop the coupon fake: only the order servers below exist now
        Http::fake(function (Request $r) {
            $u = parse_url($r->url());
            $host = (string) ($u['host'] ?? '');
            $path = (string) ($u['path'] ?? '');
            parse_str((string) ($u['query'] ?? ''), $q);
            $this->rest[] = ['host' => $host, 'path' => $path, 'query' => $q];

            if ($host === 'business5core.com') {
                return $this->b5c($path, $q);
            }
            $pages = $this->pages[$host] ?? null;
            if ($pages === null) {
                return Http::response('not found', 404);
            }
            if (($q['limit'] ?? null) === '1' && ! isset($q['page_info'])) {
                return Http::response(['orders' => []], 200);   // the B2C credential probe
            }
            $i = isset($q['page_info']) ? (int) substr((string) $q['page_info'], 1) : 0;
            $spec = $pages[$i] ?? null;
            if ($spec === null) {
                return Http::response('no such page', 404);
            }
            if (! empty($spec['throw'])) {
                throw new ConnectionException('cURL error 28: simulated timeout');
            }
            if (($spec['status'] ?? 200) !== 200) {
                return Http::response('upstream failure', (int) $spec['status']);
            }
            $headers = isset($pages[$i + 1]) ? ['Link' => '<https://'.$host.'/admin/api/v/orders.json?limit=250&page_info=p'.($i + 1).'>; rel="next"'] : [];

            return Http::response($spec['body'] ?? ['orders' => $spec['orders']], 200, $headers);
        });
    }

    private function b5c(string $path, array $q)
    {
        if (preg_match('#^/api/orders/(\d+)$#', $path, $m)) {
            $d = $this->b5cDetail[(int) $m[1]] ?? null;

            return $d === null ? Http::response(['message' => 'boom'], 500) : Http::response(['data' => $d], 200);
        }
        $list = isset($q['since']) ? $this->b5cSince : $this->b5cAll;
        $spec = $list[((int) ($q['page'] ?? 1)) - 1] ?? null;
        if ($spec === null) {
            return Http::response(['message' => 'no page'], 404);
        }
        if (($spec['status'] ?? 200) !== 200) {
            return Http::response(['message' => 'upstream failure'], (int) $spec['status']);
        }
        $body = ['data' => $spec['data']];
        if (array_key_exists('meta', $spec) && $spec['meta'] !== null) {
            $body['meta'] = $spec['meta'];
        }

        return Http::response($body, 200);
    }

    // ---------------------------------------------------------------- order builders

    private function b2cOrder(int $id, string $sku, int $qty = 1, int $daysAgo = 1, string $fin = 'paid', string $tags = 'Shopify B2C', bool $cancelled = false): array
    {
        return ['id' => $id, 'order_number' => 1000 + $id, 'created_at' => now()->subDays($daysAgo)->toIso8601String(), 'financial_status' => $fin, 'fulfillment_status' => null,
            'source_name' => 'web', 'tags' => $tags, 'cancelled_at' => $cancelled ? now()->toIso8601String() : null, 'email' => 'c@example.com',
            'line_items' => [['id' => $id * 10, 'sku' => $sku, 'quantity' => $qty, 'price' => '10.00', 'title' => 'T', 'product_id' => 1, 'variant_id' => 2]]];
    }

    private function plsOrder(int $id, string $sku, int $qty = 1, int $daysAgo = 1, string $fin = 'paid', bool $cancelled = false): array
    {
        return ['id' => $id, 'order_number' => 2000 + $id, 'name' => '#'.$id, 'created_at' => now()->subDays($daysAgo)->toIso8601String(), 'processed_at' => now()->subDays($daysAgo)->toIso8601String(),
            'cancelled_at' => $cancelled ? now()->toIso8601String() : null, 'financial_status' => $fin, 'currency' => 'USD', 'tags' => '',
            'line_items' => [['id' => $id * 10, 'sku' => $sku, 'quantity' => $qty, 'price' => '10.00', 'title' => 'T']]];
    }

    private function b5cOrder(int $id, string $sku, int $qty = 1, int $daysAgo = 1, string $status = 'processing'): array
    {
        return ['id' => $id, 'order_number' => 'B'.$id, 'status' => $status, 'created_at' => now()->subDays($daysAgo)->toIso8601String(),
            'products' => [['id' => $id * 10, 'sku' => $sku, 'qty' => $qty, 'unit_price' => 10, 'name' => 'T']]];
    }

    private function runCmd(string $cmd, array $params): int|string
    {
        try {
            return Artisan::call($cmd, $params);
        } catch (\Throwable $e) {
            return 'exception: '.get_class($e);
        }
    }

    /** @return array<string, mixed> the state row */
    private function state(string $account): array
    {
        return (array) DB::table('shopify_coupon_account_states')->where('account', $account)->first();
    }

    private function stampBefore(string $account, int $minutesAgo = 20): string
    {
        $this->markSalesRefreshed($account, $minutesAgo);

        return (string) $this->state($account)['sales_refreshed_at'];
    }

    private function classify(string $account, string $sku): string
    {
        app(S::class)->forget();

        return app(S::class)->classify($account, [$sku])[$sku]['state'];
    }

    /** @return list<array<string, mixed>> requests to a host that are order pages (not the credential probe) */
    private function orderRequests(string $host): array
    {
        return array_values(array_filter($this->rest, fn ($r) => $r['host'] === $host && ! (($r['query']['limit'] ?? null) === '1' && ! isset($r['query']['page_info']))));
    }

    // ---------------------------------------------------------------- B2C

    public function test_b2c_every_page_is_fetched_page_2_plus_send_only_the_cursor_and_the_stamp_advances(): void
    {
        $h = $this->host('shopify_b2c');
        $this->pages[$h] = [
            ['orders' => [$this->b2cOrder(1, 'SKU A'), $this->b2cOrder(2, 'SKU B')]],
            ['orders' => [$this->b2cOrder(3, 'SKU C')]],
            ['orders' => [$this->b2cOrder(4, 'SKU D', 2)]],
        ];
        $this->serve();

        $r = app(ShopifyCouponSalesRefresher::class)->refresh('shopify_b2c');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame(4, DB::table('shopify_b2c_daily_data')->count(), 'all pages ingested');
        $this->assertSame(5, (int) DB::table('shopify_b2c_daily_data')->sum('quantity'));
        $reqs = $this->orderRequests($h);
        $this->assertCount(3, $reqs);
        $this->assertArrayHasKey('created_at_min', $reqs[0]['query']);
        foreach ([1, 2] as $i) {
            $this->assertSame(['limit', 'page_info'], array_keys($reqs[$i]['query']), 'page '.($i + 1).' carries the cursor alone: Shopify rejects filters next to page_info');
        }
        $this->assertNotNull($this->state('shopify_b2c')['sales_refreshed_at']);
        $this->assertSame(S::salesSource('shopify_b2c'), $this->state('shopify_b2c')['sales_source']);
        $this->assertSame('sold', $this->classify('shopify_b2c', 'SKU D'));
        $this->assertSame('zero', $this->classify('shopify_b2c', 'NEVER SOLD'));
    }

    public function test_b2c_a_failure_on_page_2_exits_non_zero_and_the_stamp_does_not_advance(): void
    {
        $h = $this->host('shopify_b2c');
        $this->pages[$h] = [['orders' => [$this->b2cOrder(1, 'SKU A')]], ['status' => 500]];
        $this->serve();
        $before = $this->stampBefore('shopify_b2c');

        $this->assertNotSame(0, $this->runCmd('app:fetch-shopify-b2c-metrics', ['--days' => 35]), 'the command itself exits non-zero');
        $r = app(ShopifyCouponSalesRefresher::class)->refresh('shopify_b2c');

        $this->assertFalse($r['ok']);
        $this->assertSame('failed', $r['status']);
        $this->assertSame($before, $this->state('shopify_b2c')['sales_refreshed_at'], 'a partial read is never proof of freshness');
        $this->assertSame(0, (int) $this->state('shopify_b2c')['sales_refresh_ok']);
        $this->assertStringNotContainsString('tok-b2c-SECRET', (string) $this->state('shopify_b2c')['sales_refresh_error']);
        $this->assertSame(1, DB::table('shopify_b2c_daily_data')->where('sku', 'SKU A')->count(), 'what was read stays (idempotent), but it is not proof');
    }

    public function test_b2c_a_dropped_connection_mid_pagination_is_incomplete(): void
    {
        $h = $this->host('shopify_b2c');
        $this->pages[$h] = [['orders' => [$this->b2cOrder(1, 'SKU A')]], ['throw' => true]];
        $this->serve();
        $before = $this->stampBefore('shopify_b2c');

        $r = app(ShopifyCouponSalesRefresher::class)->refresh('shopify_b2c');

        $this->assertFalse($r['ok']);
        $this->assertSame($before, $this->state('shopify_b2c')['sales_refreshed_at']);
    }

    public function test_b2c_a_200_without_an_orders_array_is_not_an_empty_store(): void
    {
        $h = $this->host('shopify_b2c');
        $this->pages[$h] = [['body' => ['errors' => 'oops']]];
        $this->serve();
        $before = $this->stampBefore('shopify_b2c');

        $this->assertSame(1, $this->runCmd('app:fetch-shopify-b2c-metrics', ['--days' => 35]));
        $this->assertFalse(app(ShopifyCouponSalesRefresher::class)->refresh('shopify_b2c')['ok']);
        $this->assertSame($before, $this->state('shopify_b2c')['sales_refreshed_at']);
    }

    public function test_b2c_a_line_that_cannot_be_saved_fails_the_run(): void
    {
        $h = $this->host('shopify_b2c');
        $this->pages[$h] = [['orders' => [$this->b2cOrder(1, 'SKU A', 99999999999), $this->b2cOrder(2, 'SKU B')]]];   // quantity overflows the INT column
        $this->serve();
        $before = $this->stampBefore('shopify_b2c');

        $this->assertSame(1, $this->runCmd('app:fetch-shopify-b2c-metrics', ['--days' => 35]), 'a swallowed save failure used to exit 0');
        $this->assertFalse(app(ShopifyCouponSalesRefresher::class)->refresh('shopify_b2c')['ok']);
        $this->assertSame($before, $this->state('shopify_b2c')['sales_refreshed_at']);
    }

    public function test_b2c_refunds_and_cancellations_are_handled_and_a_re_ingest_is_idempotent(): void
    {
        $h = $this->host('shopify_b2c');
        // an earlier ingest saw order 9 as a normal sale; it has been cancelled since
        $this->sell('shopify_b2c', 'WAS CANCELLED', 1);
        DB::table('shopify_b2c_daily_data')->where('sku', 'WAS CANCELLED')->update(['order_id' => '9', 'line_item_id' => '90']);
        $this->pages[$h] = [['orders' => [
            $this->b2cOrder(1, 'PAID SKU'), $this->b2cOrder(2, 'REFUNDED SKU', 1, 1, 'refunded'), $this->b2cOrder(3, 'PARTIAL SKU', 1, 1, 'partially_refunded'),
            $this->b2cOrder(9, 'WAS CANCELLED', 1, 1, 'voided', 'Shopify B2C', true), $this->b2cOrder(5, 'MARKETPLACE SKU', 1, 1, 'paid', 'Shopify B2C, eBay'),
        ]]];
        $this->serve();
        $this->assertTrue(app(ShopifyCouponSalesRefresher::class)->refresh('shopify_b2c')['ok']);
        $count = DB::table('shopify_b2c_daily_data')->count();
        $this->assertTrue(app(ShopifyCouponSalesRefresher::class)->refresh('shopify_b2c')['ok']);

        $this->assertSame($count, DB::table('shopify_b2c_daily_data')->count(), 'ingesting the same orders again changes nothing');
        $this->assertSame(1, (int) DB::table('shopify_b2c_daily_data')->where('sku', 'PAID SKU')->sum('quantity'), 'quantities are not doubled');
        $this->assertSame('sold', $this->classify('shopify_b2c', 'PAID SKU'));
        $this->assertSame('sold', $this->classify('shopify_b2c', 'PARTIAL SKU'), 'a partial refund still sold something');
        $this->assertSame('zero', $this->classify('shopify_b2c', 'REFUNDED SKU'), 'a fully refunded order is not a sale');
        $this->assertSame('zero', $this->classify('shopify_b2c', 'WAS CANCELLED'), 'the cancelled order was removed from the ledger');
        $this->assertSame('zero', $this->classify('shopify_b2c', 'MARKETPLACE SKU'), 'a marketplace order never counts for the B2C store');
    }

    public function test_b2c_two_ingests_racing_on_one_line_do_not_double_count_or_fail(): void
    {
        $h = $this->host('shopify_b2c');
        $this->pages[$h] = [['orders' => [$this->b2cOrder(1, 'RACE SKU', 3)]]];
        $this->serve();
        $fired = false;
        ShopifyB2CDailyData::creating(function ($m) use (&$fired) {
            if (! $fired) {
                $fired = true;
                DB::table('shopify_b2c_daily_data')->insert($m->getAttributes());   // the other ingest wins the insert
            }
        });

        try {
            $code = $this->runCmd('app:fetch-shopify-b2c-metrics', ['--days' => 35]);
        } finally {
            ShopifyB2CDailyData::flushEventListeners();
        }

        $this->assertTrue($fired);
        $this->assertSame(0, $code, 'the unique-key collision is resolved by an update');
        $this->assertSame(1, DB::table('shopify_b2c_daily_data')->where('sku', 'RACE SKU')->count());
        $this->assertSame(3, (int) DB::table('shopify_b2c_daily_data')->where('sku', 'RACE SKU')->sum('quantity'));
    }

    // ---------------------------------------------------------------- first refresh

    public function test_the_first_refresh_reads_the_whole_l30_window_and_a_sale_on_its_first_day_is_seen(): void
    {
        $h = $this->host('shopify_b2c');
        $this->pages[$h] = [['orders' => [$this->b2cOrder(1, 'OLDEST SOLD', 1, 30)]]];
        $this->serve();
        $plan = app(ShopifyCouponSalesRefresher::class)->plan('shopify_b2c');
        $this->assertTrue($plan['bootstrap']);
        $this->assertGreaterThanOrEqual(31, $plan['days']);

        $this->assertSame('unavailable', $this->classify('shopify_b2c', 'ANY SKU'), 'before the first refresh nothing is believed');
        $r = app(ShopifyCouponSalesRefresher::class)->refresh('shopify_b2c');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertTrue($r['bootstrap']);
        $min = (string) $this->orderRequests($h)[0]['query']['created_at_min'];
        $this->assertLessThanOrEqual(now()->subDays(31)->timestamp, strtotime($min), 'created_at_min reaches at least 31 days back');
        $this->assertSame('sold', $this->classify('shopify_b2c', 'OLDEST SOLD'));
        $this->assertSame('zero', $this->classify('shopify_b2c', 'ANY SKU'));
        $this->assertSame(35, (int) $this->state('shopify_b2c')['sales_refresh_days']);
    }

    public function test_after_a_complete_refresh_the_next_window_overlaps_and_after_a_long_gap_it_bootstraps_again(): void
    {
        $this->markSalesRefreshed('shopify_b2c', 60 * 24 * 10);   // last complete refresh 10 days ago
        $plan = app(ShopifyCouponSalesRefresher::class)->plan('shopify_b2c');
        $this->assertFalse($plan['bootstrap']);
        $this->assertGreaterThanOrEqual(11, $plan['days'], 'covers the whole gap plus a day of overlap');

        $this->markSalesRefreshed('shopify_b2c', 60 * 24 * 40);   // 40 days ago: longer than the bootstrap window
        $plan = app(ShopifyCouponSalesRefresher::class)->plan('shopify_b2c');
        $this->assertTrue($plan['bootstrap']);
        $this->assertSame(35, $plan['days']);
    }

    // ---------------------------------------------------------------- PLS

    public function test_pls_every_page_is_fetched_with_cursor_only_follow_up_requests(): void
    {
        $h = $this->host('pls');
        $this->pages[$h] = [
            ['orders' => [$this->plsOrder(1, 'SKU A')]], ['orders' => [$this->plsOrder(2, 'SKU B')]], ['orders' => [$this->plsOrder(3, 'SKU C', 4)]],
        ];
        $this->serve();

        $r = app(ShopifyCouponSalesRefresher::class)->refresh('pls');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame(3, DB::table('pls_sales')->count());
        $reqs = $this->orderRequests($h);
        $this->assertCount(3, $reqs);
        $this->assertArrayHasKey('created_at_min', $reqs[0]['query']);
        $this->assertSame(['limit', 'page_info'], array_keys($reqs[1]['query']));
        $this->assertSame(['limit', 'page_info'], array_keys($reqs[2]['query']));
        $this->assertSame('sold', $this->classify('pls', 'SKU C'));
        $this->assertSame('zero', $this->classify('pls', 'SKU Z'));
        $this->assertLessThanOrEqual(now()->subDays(31)->timestamp, strtotime((string) $reqs[0]['query']['created_at_min']), 'first refresh covers 31+ days');
    }

    public function test_pls_a_failed_page_unreadable_page_or_order_without_lines_never_advances_the_stamp(): void
    {
        $h = $this->host('pls');
        $cases = [
            'http 500 on page 2' => [['orders' => [$this->plsOrder(1, 'SKU A')]], ['status' => 500]],
            'no orders array' => [['body' => ['errors' => 'x']]],
            'order without line_items' => [['orders' => [['id' => 7, 'created_at' => now()->toIso8601String()], $this->plsOrder(8, 'SKU B')]]],
            'connection dropped' => [['orders' => [$this->plsOrder(1, 'SKU A')]], ['throw' => true]],
        ];
        foreach ($cases as $name => $pages) {
            $this->pages[$h] = $pages;
            $this->serve();
            $before = $this->stampBefore('pls');

            $r = app(ShopifyCouponSalesRefresher::class)->refresh('pls');

            $this->assertFalse($r['ok'], $name);
            $this->assertSame($before, $this->state('pls')['sales_refreshed_at'], $name.': the stamp stays');
            $this->assertNotSame(0, $this->runCmd('app:fetch-pls-sales-data', ['--days' => 35]), $name.': non-zero exit');
        }
    }

    public function test_pls_cancelled_and_refunded_orders_stay_counted_as_sold_the_conservative_direction_and_re_ingest_is_idempotent(): void
    {
        $h = $this->host('pls');
        $this->pages[$h] = [['orders' => [$this->plsOrder(1, 'PAID'), $this->plsOrder(2, 'CANCELLED', 1, 1, 'voided', true), $this->plsOrder(3, 'REFUNDED', 1, 1, 'refunded')]]];
        $this->serve();
        $this->assertTrue(app(ShopifyCouponSalesRefresher::class)->refresh('pls')['ok']);
        $this->assertTrue(app(ShopifyCouponSalesRefresher::class)->refresh('pls')['ok']);

        $this->assertSame(3, DB::table('pls_sales')->count());
        $this->assertSame('sold', $this->classify('pls', 'PAID'));
        $this->assertSame('sold', $this->classify('pls', 'CANCELLED'), 'same rule as the existing PLS pages: every order row in the window counts');
        $this->assertSame('sold', $this->classify('pls', 'REFUNDED'));
    }

    // ---------------------------------------------------------------- B5C (business5core.com B2B API)

    private function useB5cApi(): void
    {
        config(['services.b5cb2b.api_key' => 'test-b5c-api-key', 'shopify_coupons.b5c.confirmed_sales_source' => 'business5core_api']);
    }

    /** @param  list<array<string, mixed>>  $orders */
    private function b5cServe(array $orders, int $perPage = 2, array $override = []): void
    {
        $chunks = array_chunk($orders, $perPage) ?: [[]];
        $pages = [];
        foreach ($chunks as $i => $chunk) {
            $pages[] = ['data' => array_map(fn ($o) => ['id' => $o['id'], 'status' => $o['status'], 'created_at' => $o['created_at']], $chunk),
                'meta' => ['current_page' => $i + 1, 'last_page' => count($chunks), 'total' => count($orders)]];
            foreach ($chunk as $o) {
                $this->b5cDetail[$o['id']] = $o;
            }
        }
        $this->b5cSince = $override['since'] ?? $pages;
        $this->b5cAll = $override['all'] ?? $pages;
        $this->serve();
    }

    public function test_b5c_api_every_page_is_read_and_the_source_is_recorded_with_the_stamp(): void
    {
        $this->useB5cApi();
        $orders = [$this->b5cOrder(1, 'SKU A'), $this->b5cOrder(2, 'SKU B'), $this->b5cOrder(3, 'SKU C'), $this->b5cOrder(4, 'SKU D', 5), $this->b5cOrder(5, 'SKU E')];
        $this->b5cServe($orders, 2);

        $r = app(ShopifyCouponSalesRefresher::class)->refresh('b5c');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame(5, DB::table('shopify_b2b_daily_data')->count(), 'all 3 pages ingested');
        $pageParams = array_values(array_map(fn ($q) => (int) $q['query']['page'], array_filter($this->rest, fn ($q) => $q['path'] === '/api/orders')));
        $this->assertSame([1, 2, 3], $pageParams);
        $this->assertSame('business5core_api', $this->state('b5c')['sales_source']);
        $this->assertSame('sold', $this->classify('b5c', 'SKU D'));
        $this->assertSame('zero', $this->classify('b5c', 'SKU NEVER'));
        $this->assertLessThanOrEqual(now()->subDays(31)->toDateString(), (string) collect($this->rest)->firstWhere('path', '/api/orders')['query']['since'], 'first refresh asks for 31+ days');
    }

    public function test_b5c_api_an_incomplete_read_never_advances_the_stamp(): void
    {
        $this->useB5cApi();
        $orders = [$this->b5cOrder(1, 'SKU A'), $this->b5cOrder(2, 'SKU B'), $this->b5cOrder(3, 'SKU C')];
        $cases = [
            'page 2 fails' => fn (array $p) => [$p[0], ['status' => 500]],
            'total does not match what was read' => fn (array $p) => [['data' => $p[0]['data'], 'meta' => ['last_page' => 1, 'total' => 3]]],
            'page without pagination metadata (short or full)' => fn (array $p) => [['data' => $p[0]['data'], 'meta' => null]],
            'page without a data list' => fn (array $p) => [['data' => 'nope', 'meta' => ['last_page' => 1]]],
        ];
        foreach ($cases as $name => $make) {
            $this->b5cSince = $this->b5cAll = $this->b5cDetail = [];
            $this->b5cServe($orders, 2);
            $this->b5cSince = $make($this->b5cSince);
            $before = $this->stampBefore('b5c');
            $this->state('b5c');

            $r = app(ShopifyCouponSalesRefresher::class)->refresh('b5c');

            $this->assertFalse($r['ok'], $name);
            $this->assertSame($before, $this->state('b5c')['sales_refreshed_at'], $name.': the stamp stays');
        }
    }

    public function test_b5c_api_total_zero_needs_no_fallback_read_and_a_missing_total_is_checked_against_the_unfiltered_list(): void
    {
        $this->useB5cApi();
        $this->b5cSince = [['data' => [], 'meta' => ['last_page' => 1, 'total' => 0]]];
        $this->serve();
        $this->assertTrue(app(ShopifyCouponSalesRefresher::class)->refresh('b5c')['ok']);
        $this->assertCount(1, array_filter($this->rest, fn ($q) => $q['path'] === '/api/orders'), 'the API says there are none: no second, unfiltered read');
    }

    public function test_b5c_api_an_empty_filtered_answer_falls_back_to_the_full_list_and_keeps_only_orders_in_the_window(): void
    {
        $this->useB5cApi();
        $recent = $this->b5cOrder(1, 'RECENT', 1, 2);
        $old = $this->b5cOrder(2, 'OLD', 1, 90);
        $this->b5cDetail = [1 => $recent, 2 => $old];
        $row = fn ($o) => ['id' => $o['id'], 'status' => 'processing', 'created_at' => $o['created_at']];
        $this->b5cSince = [['data' => [], 'meta' => ['last_page' => 1]]];   // no total: the API cannot confirm "none"
        $this->b5cAll = [['data' => [$row($recent), $row($old)], 'meta' => ['last_page' => 1, 'total' => 2]]];
        $this->serve();

        $r = app(ShopifyCouponSalesRefresher::class)->refresh('b5c');

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame('sold', $this->classify('b5c', 'RECENT'));
        $this->assertSame(0, DB::table('shopify_b2b_daily_data')->where('sku', 'OLD')->count(), 'an order outside the window is not ingested');
    }

    public function test_b5c_api_an_order_whose_lines_cannot_be_read_makes_the_refresh_incomplete(): void
    {
        $this->useB5cApi();
        $listRow = fn ($id) => ['id' => $id, 'status' => 'processing', 'created_at' => now()->subDay()->toIso8601String()];
        $this->b5cDetail = [1 => $this->b5cOrder(1, 'SKU A'), 2 => null];   // order 2's detail call fails and the list row has no lines
        $this->b5cSince = [['data' => [$listRow(1), $listRow(2)], 'meta' => ['last_page' => 1, 'total' => 2]]];
        $this->serve();
        $before = $this->stampBefore('b5c');

        $r = app(ShopifyCouponSalesRefresher::class)->refresh('b5c');

        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('incomplete', $r['message']);
        $this->assertSame($before, $this->state('b5c')['sales_refreshed_at']);
        $this->assertSame(1, DB::table('shopify_b2b_daily_data')->where('sku', 'SKU A')->count(), 'the readable order is stored');

        // the list row carries its own lines: a failing detail call is then harmless
        $withLines = $this->b5cOrder(2, 'SKU B');
        $this->b5cSince = [['data' => [$listRow(1), $withLines], 'meta' => ['last_page' => 1, 'total' => 2]]];
        $this->assertTrue(app(ShopifyCouponSalesRefresher::class)->refresh('b5c')['ok']);
        $this->assertSame('sold', $this->classify('b5c', 'SKU B'));
    }

    public function test_b5c_api_refunded_and_cancelled_orders_are_not_sales_and_re_ingest_is_idempotent(): void
    {
        $this->useB5cApi();
        $this->b5cServe([$this->b5cOrder(1, 'PAID', 2), $this->b5cOrder(2, 'REFUNDED', 1, 1, 'refunded'), $this->b5cOrder(3, 'CANCELLED', 1, 1, 'cancelled')], 5);
        $this->assertTrue(app(ShopifyCouponSalesRefresher::class)->refresh('b5c')['ok']);
        $this->assertTrue(app(ShopifyCouponSalesRefresher::class)->refresh('b5c')['ok']);

        $this->assertSame(3, DB::table('shopify_b2b_daily_data')->count());
        $this->assertSame(1, DB::table('b5c_b2b_orders')->where('store_order_id', 1)->count());
        $this->assertSame(2, (int) DB::table('shopify_b2b_daily_data')->where('sku', 'PAID')->sum('quantity'));
        $this->assertSame('sold', $this->classify('b5c', 'PAID'));
        $this->assertSame('zero', $this->classify('b5c', 'REFUNDED'));
        $this->assertSame('zero', $this->classify('b5c', 'CANCELLED'));
    }

    public function test_b5c_api_ledger_refresh_never_creates_shopify_orders_or_queues_imports(): void
    {
        $this->useB5cApi();
        \Illuminate\Support\Facades\Queue::fake();
        $this->b5cServe([$this->b5cOrder(1, 'SKU A')], 5);

        $this->assertTrue(app(ShopifyCouponSalesRefresher::class)->refresh('b5c')['ok']);

        \Illuminate\Support\Facades\Queue::assertNothingPushed();
        $this->assertSame([], array_values(array_filter($this->rest, fn ($q) => str_contains($q['host'], 'myshopify.com'))), 'no Shopify call at all');
    }

    public function test_b5c_without_the_b2b_api_the_shopify_b5c_orders_are_ingested_by_the_b2b_metrics_command_with_the_same_guarantees(): void
    {
        config(['shopify_coupons.b5c.confirmed_sales_source' => 'shopify_b5c', 'services.b5cb2b.api_key' => '']);
        $h = $this->host('b5c');
        $this->pages[$h] = [['orders' => [$this->b2cOrder(1, 'B5C A', 1, 1, 'paid', 'wsaio-app')]], ['status' => 500]];
        $this->serve();
        $before = $this->stampBefore('b5c');

        $plan = app(ShopifyCouponSalesRefresher::class)->plan('b5c');
        $this->assertSame('app:fetch-shopify-b2b-metrics', $plan['job']['command']);
        $this->assertNotSame(0, $this->runCmd('app:fetch-shopify-b2b-metrics', ['--days' => 35]), 'a failure on page 2 exits non-zero');
        $this->assertFalse(app(ShopifyCouponSalesRefresher::class)->refresh('b5c')['ok']);
        $this->assertSame($before, $this->state('b5c')['sales_refreshed_at']);
    }

    // ---------------------------------------------------------------- automation boundary

    public function test_the_automation_reads_and_writes_no_coupon_until_the_first_refresh_has_succeeded(): void
    {
        // coupon fakes are still installed here (no serve() call): this is the coupon-side proof
        $this->sell('shopify_b2c', self::HEARTBEAT_SKU, 1, 0);
        $this->markSalesRefreshed('shopify_b2c');   // a coupon can only be created from proven sales data
        $made = $this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W']);
        $this->assertTrue($made['ok'], json_encode($made));
        $auto = app(\App\Services\ShopifyCoupons\ShopifyCouponAutomation::class);
        $auto->setEnabled('shopify_b2c', true, 'tester');
        $this->shopify->requests = [];
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        DB::table('shopify_coupon_account_states')->where('account', 'shopify_b2c')->update(['sales_refreshed_at' => null, 'sales_refresh_ok' => null]);
        ShopifyCouponSalesRefresher::useRunner(fn () => ['ok' => false, 'message' => 'orders page 2 failed']);

        $r = $auto->run('shopify_b2c', ['execute' => true]);

        $this->assertFalse($r['ok']);
        $this->assertSame('awaiting_first_refresh', $r['status']);
        $this->assertSame([], $this->shopify->requests, 'no coupon was read or written');
        $this->assertNull($this->state('shopify_b2c')['sales_refreshed_at']);

        ShopifyCouponSalesRefresher::useRunner(fn () => ['ok' => true, 'message' => null]);
        $r = $auto->run('shopify_b2c', ['execute' => true]);

        $this->assertTrue($r['ok'], $r['message']);
        $this->assertNotNull($this->state('shopify_b2c')['sales_refreshed_at']);
        $this->assertNotSame([], $this->shopify->requests, 'after the first complete refresh the coupons are processed');
    }
}
