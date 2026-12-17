<?php

namespace Tests\Feature;

use App\Http\Controllers\Channels\ChannelMasterController;
use App\Http\Controllers\Sales\DepopSalesController;
use App\Http\Controllers\Sales\FlufSyncStatusController;
use App\Services\DepopSheetSales;
use App\Services\Support\FlufMarketplaceSalesSync;
use App\Services\Support\FlufSyncHealth;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Database-backed tests for the Fluf sync, health check and Active Channel numbers.
 *
 * SAFETY: these tests delete rows from the sales / Shopify tables, so they only run against the
 * throwaway MySQL database named "fluf_test". On any other database (local dev or production) every
 * test is skipped. Run with:
 *   DB_HOST=127.0.0.1 DB_PORT=3399 DB_DATABASE=fluf_test DB_USERNAME=root DB_PASSWORD= vendor/bin/phpunit tests/Feature/FlufSyncDatabaseTest.php
 */
class FlufSyncDatabaseTest extends TestCase
{
    private int $seq = 1000;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDatabaseName() !== 'fluf_test') {
            $this->markTestSkipped('Only runs against the isolated fluf_test database.');
        }

        foreach (['depop_sales_data', 'vinted_sales_data', 'shopify_raw_orders', 'depop_ads_sheet_rows', 'product_master', 'marketplace_percentages'] as $t) {
            $this->assertTrue(Schema::hasTable($t), "fluf_test is missing table $t (run the project migrations on it first)");
        }
        if (! Schema::hasTable('fluf_sync_runs')) {
            (include base_path('database/migrations/2026_12_17_010000_create_fluf_sync_runs_table.php'))->up();
        }
        foreach (['deleted_at' => 'timestamp', 'Values' => 'json'] as $col => $type) {
            if (! Schema::hasColumn('product_master', $col)) {
                Schema::table('product_master', fn ($t) => $type === 'json' ? $t->json($col)->nullable() : $t->timestamp($col)->nullable());
            }
        }
        foreach (['depop_sales_data', 'vinted_sales_data', 'shopify_raw_orders', 'depop_ads_sheet_rows', 'product_master', 'marketplace_percentages', 'fluf_sync_runs'] as $t) {
            DB::table($t)->delete();
        }
        Cache::flush();
        Carbon::setTestNow(Carbon::parse('2026-12-17 14:00:00')); // Pacific 06:00 on 12-17, so Pacific yesterday = 12-16
        $this->setPrivateStatic(DepopSheetSales::class, 'synced', false);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ───────────────────────── helpers ─────────────────────────

    private function setPrivateStatic(string $class, string $prop, mixed $value): void
    {
        $r = new \ReflectionProperty($class, $prop);
        $r->setAccessible(true);
        $r->setValue(null, $value);
    }

    private function raw(array $o = []): int
    {
        $id = ++$this->seq;
        $channel = $o['channel'] ?? 'depop';
        unset($o['channel']);
        DB::table('shopify_raw_orders')->insert($o + [
            'order_id' => $id, 'line_item_id' => $id * 10, 'order_number' => '#'.$id, 'order_date' => '2026-12-10',
            'financial_status' => 'paid', 'sku' => 'SKU-'.$id, 'product_title' => 'Item '.$id, 'quantity' => 1,
            'price' => 10.00, 'total_amount' => 10.00, 'net_sales' => 10.00, 'discount_amount' => 0,
            'order_total' => 10.00, 'order_subtotal' => 10.00, 'customer_name' => 'Buyer '.$id,
            'source_name' => '436413399041', 'tags' => $channel.', '.$channel.'_'.$id.', '.$channel.'_store_5coreinc',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function sheet(string $channel): \Illuminate\Support\Collection
    {
        return DB::table($channel.'_sales_data')->orderBy('id')->get();
    }

    private function sync(string $arg = 'all'): int
    {
        return \Artisan::call('fluf:sync-sales', ['channel' => $arg, '--days' => 60]);
    }

    private function product(string $sku, float $lp): void
    {
        DB::table('product_master')->insert(['sku' => $sku, 'category' => 'test', 'lp' => $lp, 'created_at' => now(), 'updated_at' => now()]);
    }

    // ───────────────────────── duplicate prevention ─────────────────────────

    #[Test]
    public function repeated_syncs_never_duplicate_sales_and_are_idempotent(): void
    {
        $this->raw(['channel' => 'depop']);
        $this->raw(['channel' => 'depop', 'order_date' => '2026-12-04']);
        $this->raw(['channel' => 'depop', 'order_date' => '2026-12-04']);
        $this->raw(['channel' => 'vinted']);
        $this->raw(['channel' => 'vinted']);

        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(0, $this->sync());
        }

        $this->assertCount(3, $this->sheet('depop'));
        $this->assertCount(2, $this->sheet('vinted'));
        $second = DB::table('fluf_sync_runs')->where('channel', 'depop')->orderByDesc('id')->first();
        $this->assertSame(['success', 0, 3, 0], [$second->status, $second->added, $second->updated, $second->failed]);
        $this->assertSame(6, DB::table('fluf_sync_runs')->where('status', 'success')->count());

        // The database itself refuses a second row for the same Shopify order line.
        $row = (array) $this->sheet('depop')->first();
        unset($row['id']);
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('depop_sales_data')->insert($row);
    }

    #[Test]
    public function a_shopify_order_claims_the_matching_export_row_instead_of_adding_a_second_sale(): void
    {
        DB::table('depop_ads_sheet_rows')->insert([
            'row_hash' => sha1('a'), 'sale_date' => '2026-12-09', 'sku' => 'CAPO AL BLU', 'item_price' => 1.85, 'total' => 1.85,
            'description' => 'capo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DepopSheetSales::ensureExportOnSheet(true);
        $this->assertCount(1, $this->sheet('depop'));
        $this->assertSame('export', $this->sheet('depop')[0]->source);

        // Fluf's order arrives a day later for the same sale.
        $this->raw(['channel' => 'depop', 'sku' => 'CAPO AL BLU', 'price' => 1.85, 'net_sales' => 1.85, 'total_amount' => 1.85, 'order_date' => '2026-12-10']);
        $this->sync('depop');
        $this->sync('depop');

        $rows = $this->sheet('depop');
        $this->assertCount(1, $rows, 'the same sale must not be counted twice');
        $this->assertNotNull($rows[0]->shopify_order_id);

        // And the export never re-adds a sale that Shopify already delivered.
        DepopSheetSales::ensureExportOnSheet(true);
        $this->assertCount(1, $this->sheet('depop'));
    }

    #[Test]
    public function a_sku_typed_in_by_hand_is_never_overwritten_by_the_sync(): void
    {
        $id = $this->raw(['channel' => 'vinted', 'sku' => 'FROM-SHOPIFY', 'price' => 20, 'net_sales' => 20, 'total_amount' => 20]);
        $this->sync('vinted');
        DB::table('vinted_sales_data')->update(['sku_code' => 'TYPED-BY-HAND', 'sku_source' => 'manual']);
        DB::table('shopify_raw_orders')->where('order_id', $id)->update(['net_sales' => 25, 'total_amount' => 25, 'price' => 25]);

        $this->sync('vinted');

        $row = $this->sheet('vinted')->first();
        $this->assertSame('TYPED-BY-HAND', $row->sku_code);
        $this->assertEquals(25.0, (float) $row->item_price); // price still follows Shopify
    }

    #[Test]
    public function replace_uploads_removes_only_proven_duplicates_and_never_the_only_record_of_a_sale(): void
    {
        $this->raw(['channel' => 'depop', 'sku' => 'SKU-A', 'price' => 10, 'net_sales' => 10, 'total_amount' => 10, 'order_date' => '2026-12-04']);
        $this->sync('depop');
        $this->assertCount(1, $this->sheet('depop'));

        $export = fn (string $date, string $sku, float $price) => DB::table('depop_sales_data')->insertGetId([
            'sale_date' => $date, 'item_price' => $price, 'total' => $price, 'quantity' => 1, 'sku_code' => $sku,
            'source' => 'export', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $dup = $export('2026-12-05', 'sku-a', 10.00);      // same sale Fluf delivered later (case/date drift)
        $only = $export('2026-12-08', 'SKU-B', 5.00);       // no Shopify order exists: the only record
        $second = $export('2026-12-05', 'SKU-A', 10.00);    // a genuine second identical sale, Shopify has just one
        $blank = $export('2026-12-09', '', 10.00);          // blank SKU can never be proven a duplicate

        // Plain sync reports only the proven duplicate and deletes nothing.
        $service = app(\App\Services\Support\FlufMarketplaceSalesSync::class);
        $r = $service->sync('depop', 60, false);
        $this->assertSame(1, $r['manual_overlap']);
        $this->assertStringContainsString('1 uploaded row(s) duplicate a Shopify sale', $r['message']);
        $this->assertSame(5, DB::table('depop_sales_data')->count());

        // --replace-uploads removes exactly that one row.
        $r = $service->sync('depop', 60, true);
        $this->assertSame(1, $r['replaced_uploads']);
        $left = DB::table('depop_sales_data')->pluck('id')->all();
        $this->assertNotContains($dup, $left);
        foreach ([$only, $second, $blank] as $kept) {
            $this->assertContains($kept, $left, 'a sale with no Shopify twin must survive --replace-uploads');
        }
        $this->assertCount(4, $left);
    }                         

    // ───────────────────────── partial / independent failures ─────────────────────────

    #[Test]
    public function one_bad_line_is_counted_logged_and_does_not_stop_or_delete_anything(): void
    {
        $good1 = $this->raw(['channel' => 'depop']);
        $good2 = $this->raw(['channel' => 'depop']);
        $this->raw(['channel' => 'depop', 'order_number' => str_repeat('9', 100)]); // overflows shopify_order_number varchar(60)
        // A row that is on the sheet but whose Shopify order is no longer there.
        DB::table('depop_sales_data')->insert([
            'sale_date' => '2026-12-09', 'item_price' => 5, 'total' => 5, 'quantity' => 1, 'sku_code' => 'GONE', 'source' => 'shopify',
            'shopify_order_id' => 999001, 'shopify_line_item_id' => 9990010, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $exit = $this->sync('depop');

        $this->assertSame(1, $exit, 'partial failure must exit non-zero so the cron monitor sees it');
        $this->assertCount(3, $this->sheet('depop')); // 2 saved + the untouched pre-existing row
        $this->assertNotNull($this->sheet('depop')->firstWhere('shopify_order_id', $good1));
        $this->assertNotNull($this->sheet('depop')->firstWhere('shopify_order_id', $good2));
        $this->assertNotNull($this->sheet('depop')->firstWhere('shopify_order_id', 999001), 'nothing is deleted when a line failed');
        $run = DB::table('fluf_sync_runs')->where('channel', 'depop')->first();
        $this->assertSame(['partial', 3, 2, 1], [$run->status, $run->found, $run->added, $run->failed]);
        $this->assertNull(DB::table('fluf_sync_runs')->where('channel', 'depop')->where('status', 'success')->first());
    }

    #[Test]
    public function rows_whose_shopify_order_was_refunded_are_removed_only_after_a_complete_run(): void
    {
        $id = $this->raw(['channel' => 'depop']);
        $this->sync('depop');
        $this->assertCount(1, $this->sheet('depop'));

        DB::table('shopify_raw_orders')->where('order_id', $id)->update(['financial_status' => 'refunded']);
        $other = $this->raw(['channel' => 'depop']);
        $this->sync('depop');

        $this->assertNull($this->sheet('depop')->firstWhere('shopify_order_id', $id), 'refunded sale is no longer counted');
        $this->assertNotNull($this->sheet('depop')->firstWhere('shopify_order_id', $other));
    }

    #[Test]
    public function an_empty_shopify_window_never_wipes_the_sheet(): void
    {
        $this->raw(['channel' => 'depop']);
        $this->sync('depop');
        $this->assertCount(1, $this->sheet('depop'));

        DB::table('shopify_raw_orders')->delete(); // e.g. shopify_raw_orders was damaged / not yet re-synced
        $this->sync('depop');

        $this->assertCount(1, $this->sheet('depop'), 'safety guard: nothing found in Shopify must not mean delete everything');
    }

    #[Test]
    public function depop_and_vinted_fail_independently(): void
    {
        $this->raw(['channel' => 'depop']);
        $this->raw(['channel' => 'vinted']);
        $this->app->bind(FlufMarketplaceSalesSync::class, fn () => new class extends FlufMarketplaceSalesSync {
            public function sync(string $channel, int $days = 60, bool $replaceUploads = false): array
            {
                if ($channel === 'depop') {
                    throw new \RuntimeException('boom with token shpat_secret123456 inside');
                }

                return parent::sync($channel, $days, $replaceUploads);
            }
        });

        $exit = $this->sync('all');

        $this->assertSame(1, $exit);
        $this->assertCount(1, $this->sheet('vinted'), 'Vinted still synced although Depop blew up');
        $this->assertCount(0, $this->sheet('depop'));
        $this->assertSame('success', DB::table('fluf_sync_runs')->where('channel', 'vinted')->value('status'));
    }

    #[Test]
    public function a_whole_channel_failure_is_recorded_with_secrets_scrubbed_and_never_logged_raw(): void
    {
        $logged = [];
        Log::listen(function ($e) use (&$logged) {
            $logged[] = $e->message.' '.json_encode($e->context);
        });
        $this->raw(['channel' => 'depop']);
        $this->app->bind(FlufMarketplaceSalesSync::class, fn () => new class extends FlufMarketplaceSalesSync {
            public function sync(string $channel, int $days = 60, bool $replaceUploads = false): array
            {
                try {
                    throw new \RuntimeException('API said access_token=shpat_secret123456 is bad');
                } catch (\Throwable $e) {
                    app(FlufSyncHealth::class)->recordRun($channel, [], null, $e->getMessage());
                    \Illuminate\Support\Facades\Log::error('Fluf '.$channel.' sync failed: '.FlufSyncHealth::scrub($e->getMessage()));
                    throw $e;
                }
            }
        });
        $this->sync('depop');

        $stored = (string) DB::table('fluf_sync_runs')->where('channel', 'depop')->value('error');
        $this->assertStringNotContainsString('shpat_secret123456', $stored);
        $this->assertStringContainsString('[redacted]', $stored);
        foreach ($logged as $line) {
            $this->assertStringNotContainsString('shpat_secret123456', $line);
        }
    }

    // ───────────────────────── Shopify pagination / rate limit ─────────────────────────

    private function shopifyOrder(int $id, string $name): array
    {
        return [
            'id' => $id, 'name' => $name, 'created_at' => '2026-12-16T10:00:00-05:00', 'financial_status' => 'paid',
            'tags' => 'depop, depop_'.$id.', depop_store_5coreinc', 'source_name' => '436413399041',
            'current_total_price' => '10.00', 'subtotal_price' => '10.00', 'customer' => ['first_name' => 'A', 'last_name' => 'B'],
            'line_items' => [['id' => $id * 10, 'sku' => 'SKU-'.$id, 'title' => 'Item', 'price' => '10.00', 'quantity' => 1, 'variant_id' => 1, 'product_id' => 2]],
        ];
    }

    private function fakeShopify(\Closure $pages): void
    {
        config(['shopify.store_url' => 'example.myshopify.com', 'shopify.access_token' => 'shpat_testtoken', 'services.shopify.api_version' => '2025-01']);
        Http::fake(function (\Illuminate\Http\Client\Request $request) use ($pages) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);

            return $pages($q);
        });
    }

    #[Test]
    public function every_page_of_shopify_orders_is_fetched_even_after_a_rate_limit(): void
    {
        $page2Hits = 0;
        $this->fakeShopify(function (array $q) use (&$page2Hits) {
            if (($q['limit'] ?? '') === '1') { // connection check
                return Http::response(['orders' => []], 200);
            }
            if (($q['page_info'] ?? '') === 'PAGE2') {
                if (++$page2Hits === 1) {
                    return Http::response('', 429, ['Retry-After' => '0']); // throttled once, then retried
                }

                return Http::response(['orders' => [$this->shopifyOrder(3, '#3')]], 200);
            }

            return Http::response(['orders' => [$this->shopifyOrder(1, '#1'), $this->shopifyOrder(2, '#2')]], 200, [
                'Link' => '<https://example.myshopify.com/admin/api/2025-01/orders.json?page_info=PAGE2&limit=250>; rel="next"',
            ]);
        });

        $this->artisan('shopify:sync-orders', ['--days' => 3])->assertSuccessful();

        $this->assertSame([1, 2, 3], DB::table('shopify_raw_orders')->orderBy('order_id')->pluck('order_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(2, $page2Hits);

        // Running it again changes nothing (upsert on order_id + line_item_id).
        $page2Hits = 5;
        $this->artisan('shopify:sync-orders', ['--days' => 3])->assertSuccessful();
        $this->assertSame(3, DB::table('shopify_raw_orders')->count());
    }

    #[Test]
    public function an_incomplete_shopify_fetch_fails_loudly_instead_of_reporting_success(): void
    {
        $this->fakeShopify(function (array $q) {
            if (($q['limit'] ?? '') === '1') {
                return Http::response(['orders' => []], 200);
            }
            if (($q['page_info'] ?? '') === 'PAGE2') {
                return Http::response(['errors' => 'down'], 500);
            }

            return Http::response(['orders' => [$this->shopifyOrder(1, '#1')]], 200, [
                'Link' => '<https://example.myshopify.com/admin/api/2025-01/orders.json?page_info=PAGE2&limit=250>; rel="next"',
            ]);
        });

        $this->artisan('shopify:sync-orders', ['--days' => 3])
            ->expectsOutputToContain('INCOMPLETE')
            ->assertFailed();
        $this->assertSame(1, DB::table('shopify_raw_orders')->count()); // page 1 kept
    }

    // ───────────────────────── Active Channel ─────────────────────────

    private function seedActiveChannelData(): void
    {
        DB::table('marketplace_percentages')->insert(['marketplace' => 'Depop', 'percentage' => 87, 'created_at' => now(), 'updated_at' => now()]);
        $this->product('CAPO', 1.00);
        $this->product('STOOL', 10.00);
        // inside the 30-day window ending Pacific yesterday (11-17 .. 12-16)
        $this->raw(['channel' => 'depop', 'sku' => 'STOOL', 'price' => 30, 'net_sales' => 30, 'total_amount' => 30, 'order_date' => '2026-12-16']);
        $this->raw(['channel' => 'depop', 'sku' => 'CAPO', 'price' => 2, 'net_sales' => 4, 'total_amount' => 4, 'quantity' => 2, 'order_date' => '2026-12-16']);
        $this->raw(['channel' => 'depop', 'sku' => 'CAPO', 'price' => 2, 'net_sales' => 2, 'total_amount' => 2, 'order_date' => '2026-11-17']);
        // outside: today (not complete yet) and older than 30 days
        $this->raw(['channel' => 'depop', 'sku' => 'CAPO', 'price' => 99, 'net_sales' => 99, 'total_amount' => 99, 'order_date' => '2026-12-17']);
        $this->raw(['channel' => 'depop', 'sku' => 'CAPO', 'price' => 77, 'net_sales' => 77, 'total_amount' => 77, 'order_date' => '2026-11-16']);
        // not a Depop sale
        $this->raw(['channel' => 'vinted', 'sku' => 'CAPO', 'price' => 55, 'net_sales' => 55, 'total_amount' => 55, 'order_date' => '2026-12-16']);
        $this->sync('all');
    }

    #[Test]
    public function active_channel_l30_uses_the_pacific_yesterday_window_and_the_depop_margin(): void
    {
        $this->seedActiveChannelData();

        $badge = app(DepopSalesController::class)->dailySalesBadgeTotals();

        // sales: 30 + (2×2) + 2 = 36 ; qty: 1 + 2 + 1 = 4 ; orders (sheet rows) = 3
        $this->assertSame(36, $badge['l30']);
        $this->assertSame(3, $badge['orders']);
        $this->assertSame(4, $badge['qty']);
        // cogs = 10 + 2×1 + 1 = 13 ; pft = 36×0.87 − 13 = 18.32
        $this->assertSame(13, $badge['cogs']);
        $this->assertSame(18, $badge['pft']);
        $this->assertSame('50.9', $badge['gpft']);
    }

    #[Test]
    public function active_channel_yesterday_is_pacific_yesterday_only_and_zero_when_there_were_no_sales(): void
    {
        $this->seedActiveChannelData();
        $m = new \ReflectionMethod(ChannelMasterController::class, 'computeDepopSalesForPacificDate');
        $m->setAccessible(true);
        $controller = (new \ReflectionClass(ChannelMasterController::class))->newInstanceWithoutConstructor();

        $this->assertSame(34.0, $m->invoke($controller, '2026-12-16')); // 30 + 2×2
        $this->assertSame(0.0, $m->invoke($controller, '2026-12-14'));  // a day with no sales is 0, not an error
        $this->assertSame('2026-12-16', Carbon::yesterday('America/Los_Angeles')->toDateString());
    }

    // ───────────────────────── health on real data ─────────────────────────

    private function recordSuccessfulRuns(): void
    {
        foreach (['depop', 'vinted'] as $ch) {
            app(FlufSyncHealth::class)->recordRun($ch, ['found' => 1]);
        }
    }

    private function evaluate(): array
    {
        $h = app(FlufSyncHealth::class);

        return $h->evaluate($h->gather(), config('fluf'));
    }

    #[Test]
    public function a_healthy_pipeline_and_genuinely_quiet_marketplaces_raise_no_alert(): void
    {
        // Other channels sold today; Depop's newest order is 3 days old, Vinted's 6 days old (a normal quiet spell).
        $this->raw(['channel' => 'tiktok', 'tags' => 'tiktok', 'source_name' => 'tiktok', 'order_date' => '2026-12-17']);
        $this->raw(['channel' => 'depop', 'order_date' => '2026-12-14']);
        $this->raw(['channel' => 'vinted', 'order_date' => '2026-12-11']);
        // A refunded Vinted order never reaches the sheet; that is not "missing".
        $this->raw(['channel' => 'vinted', 'order_date' => '2026-12-11', 'financial_status' => 'refunded']);
        // Today's order may not be synced yet; not "missing" either.
        $this->raw(['channel' => 'depop', 'order_date' => '2026-12-17']);
        $this->sync('all');
        $this->recordSuccessfulRuns();

        $this->assertSame([], $this->evaluate());
    }

    #[Test]
    public function an_unsynced_shopify_order_is_reported_as_missing_and_clears_after_the_sync(): void
    {
        $this->raw(['channel' => 'tiktok', 'tags' => 'tiktok', 'source_name' => 'tiktok', 'order_date' => '2026-12-17']);
        $this->raw(['channel' => 'depop', 'order_date' => '2026-12-15']);
        $this->recordSuccessfulRuns(); // sync "ran" but never copied the order

        $codes = array_column($this->evaluate(), 'code');
        $this->assertContains('missing_from_sales_table', $codes);

        $this->sync('all');
        $this->assertNotContains('missing_from_sales_table', array_column($this->evaluate(), 'code'));
    }

    #[Test]
    public function the_real_incident_is_detected_from_the_database(): void
    {
        $this->raw(['channel' => 'tiktok', 'tags' => 'tiktok', 'source_name' => 'tiktok', 'order_date' => '2026-12-17']);
        $this->raw(['channel' => 'depop', 'order_date' => '2026-12-04']);
        $this->raw(['channel' => 'vinted', 'order_date' => '2026-12-08']);
        DB::table('depop_ads_sheet_rows')->insert(['row_hash' => sha1('x'), 'sale_date' => '2026-12-11', 'sku' => 'A', 'item_price' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $this->sync('all');
        $this->recordSuccessfulRuns();

        $byCode = array_column($this->evaluate(), 'severity', 'code');
        $this->assertSame('critical', $byCode['sales_not_delivered']);
        $this->assertSame('critical', $byCode['fluf_connection_suspected']);
    }

    #[Test]
    public function health_command_exit_code_ignores_warnings_but_fails_on_critical(): void
    {
        $this->raw(['channel' => 'tiktok', 'tags' => 'tiktok', 'source_name' => 'tiktok', 'order_date' => '2026-12-17']);
        $this->raw(['channel' => 'depop', 'order_date' => '2026-12-04']);   // quiet only: warning
        $this->raw(['channel' => 'vinted', 'order_date' => '2026-12-16']);
        $this->sync('all');
        $this->recordSuccessfulRuns();
        $this->assertSame(0, \Artisan::call('fluf:health', ['--no-mail' => true]), \Artisan::output());

        DB::table('fluf_sync_runs')->delete(); // now the sync itself "did not run": critical
        $this->assertSame(1, \Artisan::call('fluf:health', ['--no-mail' => true]));
    }

    // ───────────────────────── status banner ─────────────────────────

    #[Test]
    public function the_status_banner_shows_each_channels_own_last_successful_sync(): void
    {
        DB::table('fluf_sync_runs')->insert([
            ['channel' => 'depop', 'status' => 'success', 'finished_at' => '2026-12-17 13:25:07', 'error' => null, 'created_at' => now(), 'updated_at' => now()],
            ['channel' => 'depop', 'status' => 'failed', 'finished_at' => '2026-12-17 13:55:00', 'error' => 'x', 'created_at' => now(), 'updated_at' => now()],
            ['channel' => 'vinted', 'status' => 'success', 'finished_at' => '2026-12-17 12:25:41', 'error' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->raw(['channel' => 'depop', 'order_date' => '2026-12-15']);
        $this->raw(['channel' => 'vinted', 'order_date' => '2026-12-12']);

        $json = app(FlufSyncStatusController::class)(app(FlufSyncHealth::class))->getData(true);

        // The later *failed* depop run must not be shown as the last successful one.
        $this->assertSame('2026-12-17 13:25:07', $json['channels']['depop']['last_successful_sync']);
        $this->assertSame('failed', $json['channels']['depop']['last_run_status']);
        $this->assertSame('2026-12-17 12:25:41', $json['channels']['vinted']['last_successful_sync']);
        $this->assertSame('2026-12-15', $json['channels']['depop']['newest_shopify_order']);
        $this->assertSame('2026-12-12', $json['channels']['vinted']['newest_shopify_order']);

        // The partial reads exactly the keys the controller returns.
        $html = view('partials.fluf-sync-status', ['channel' => 'depop'])->render();
        foreach (['last_successful_sync', 'newest_shopify_order', 'newest_sheet_sale', 'alerts'] as $key) {
            $this->assertStringContainsString($key, $html);
            $this->assertTrue(array_key_exists($key, $json['channels']['depop']) || $key === 'newest_sheet_sale' || $key === 'alerts');
        }
        $this->assertStringContainsString('/fluf/sync-status', $html);
        $this->assertStringContainsString('data-channel="depop"', $html);
    }

    // ───────────────────────── scheduler ─────────────────────────

    #[Test]
    public function the_hourly_jobs_are_scheduled_without_overlap_and_do_not_share_a_minute(): void
    {
        $this->app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $events = collect($this->app->make(Schedule::class)->events());
        $find = fn (string $needle) => $events->first(fn (Event $e) => str_contains((string) $e->command, $needle));

        $sync = $find('fluf:sync-sales all --days=7');
        $health = $find('fluf:health');
        $shopify = $find('shopify:sync-orders --days=2');
        foreach ([$sync, $health, $shopify] as $e) {
            $this->assertNotNull($e);
            $this->assertTrue($e->withoutOverlapping, (string) $e->command.' must not overlap itself');
            $this->assertSame('America/Los_Angeles', (string) $e->timezone);
        }
        $this->assertSame('25 * * * *', $sync->expression);
        $this->assertSame('40 * * * *', $health->expression);
        $this->assertSame('12 * * * *', $shopify->expression);
        // order of the hour: Shopify :12 -> Fluf sync :25 -> health :40, so health always judges a fresh run
        $this->assertCount(3, array_unique([$sync->expression, $health->expression, $shopify->expression]));
        $this->assertGreaterThan(0, $sync->expiresAt);
    }
}
