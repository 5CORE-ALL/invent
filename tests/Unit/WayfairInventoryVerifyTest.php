<?php

namespace Tests\Unit;

use App\Models\WayfairInventorySync;
use App\Models\WayfairInventorySyncItem;
use App\Services\Wayfair\Inventory\WayfairInventoryAudit;
use App\Services\Wayfair\Inventory\WayfairInventoryExportReader;
use App\Services\Wayfair\Inventory\WayfairInventoryVerifier;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WayfairInventoryVerifyTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('pdo_sqlite is required for Wayfair inventory tests.');
        }

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::dropIfExists('wayfair_inventory_sync_items');
        Schema::dropIfExists('wayfair_inventory_syncs');
        Schema::dropIfExists('wayfair_pricing_prices');
        Schema::create('wayfair_pricing_prices', function ($table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('sku');
            $table->decimal('price', 10, 2)->default(0);
            $table->integer('wayfair_stock')->nullable();
            $table->string('wayfair_stock_source', 16)->nullable();
            $table->dateTime('wayfair_stock_synced_at')->nullable();
            $table->timestamps();
        });
        (include database_path('migrations/2026_12_16_070000_create_wayfair_inventory_syncs_tables.php'))->up();
        WayfairInventoryAudit::resetReadyCache();

        config()->set('wayfair_inventory.verify.min_rows', 1);
        config()->set('wayfair_inventory.verify.min_coverage_percent', 0);
        config()->set('wayfair_inventory.verify.max_export_age_hours', 36);

        $this->dir = storage_path('app/wayfair/test-inventory');
        if (! is_dir($this->dir)) {
            mkdir($this->dir, 0755, true);
        }
        app()->bind(WayfairInventoryVerifier::class, fn () => $this->stubVerifier());
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
        WayfairInventoryAudit::resetReadyCache();
        parent::tearDown();
    }

    public function test_reader_parses_the_all_inventory_csv(): void
    {
        $path = $this->csv([
            ['Widget A', 'BREQ1', 'OH', 'Dropship', 10, 9, 0, '', '', '2026/12/14 17:57:20 UTC', '1.0', ''],
            ['Widget A', 'BREQ1', 'NJ', 'Dropship', 5, 5, 0, '', '', '2026/12/15 01:00:00 UTC', '1.0', ''],
            ['Widget B', 'BREQ2', 'OH', 'Dropship', 0, 0, 0, '', '', '', '1.0', ''],
        ]);

        $read = (new WayfairInventoryExportReader())->read($path);

        $this->assertSame([], $read['errors']);
        $this->assertSame(3, $read['row_count']);
        $this->assertSame(15, $read['rows']['WIDGET A']['in_stock']);
        $this->assertSame(14, $read['rows']['WIDGET A']['available']);
        $this->assertSame(2, $read['rows']['WIDGET A']['warehouses']);
        $this->assertSame('BREQ1', $read['rows']['WIDGET A']['mplid']);
        $this->assertSame('2026-12-15 01:00:00', $read['rows']['WIDGET A']['updated_at']->utc()->toDateTimeString());
        $this->assertNull($read['rows']['WIDGET B']['updated_at']);
    }

    public function test_reader_refuses_a_file_with_a_changed_layout(): void
    {
        $path = $this->dir.'/bad.csv';
        file_put_contents($path, "SKU,Qty\nA,1\n");

        $read = (new WayfairInventoryExportReader())->read($path);

        $this->assertNotEmpty($read['errors']);
        $this->assertSame([], $read['rows']);
    }

    public function test_analysis_classifies_every_sku_with_a_reason(): void
    {
        $this->seedOurs([
            ['MATCH', 5, 'wayfair', '2026-12-10 00:00:00'],
            ['NOTAPPLIED', 7, 'pushed', '2026-12-16 05:00:00'],   // we pushed 7 (= target) after Wayfair last updated, Wayfair still 3
            ['PENDING', 2, 'pushed', '2026-12-15 05:00:00'],      // stored = Wayfair, target differs: next push fixes it
            ['OUTOFSYNC', 99, null, null],                         // stored differs from both
            ['NOTARGET', 4, null, null],
            ['GONE', 6, null, null],
        ]);
        $verifier = $this->stubVerifier(['MATCH' => 5, 'NOTAPPLIED' => 7, 'PENDING' => 9, 'OUTOFSYNC' => 11, 'GONE' => 6]);
        $export = $this->export([
            'MATCH' => [5, 5],
            'NOTAPPLIED' => [3, 3, '2026-12-14 17:57:00'],
            'PENDING' => [2, 2],
            'OUTOFSYNC' => [1, 1],
            'NOTARGET' => [4, 4],
            'WFONLY' => [8, 8],
        ]);

        $result = $verifier->analyze($export);
        $by = [];
        foreach ($result['items'] as $item) {
            $by[$item['sku']] = $item;
        }

        $this->assertSame(['match', 'match'], [$by['MATCH']['status'], $by['MATCH']['reason']]);
        $this->assertSame(['mismatch', 'push_not_applied'], [$by['NOTAPPLIED']['status'], $by['NOTAPPLIED']['reason']]);
        $this->assertSame(['mismatch', 'push_pending'], [$by['PENDING']['status'], $by['PENDING']['reason']]);
        $this->assertSame(['mismatch', 'local_stock_out_of_sync'], [$by['OUTOFSYNC']['status'], $by['OUTOFSYNC']['reason']]);
        $this->assertSame('no_target', $by['NOTARGET']['status']);
        $this->assertSame('not_in_laravel', $by['WFONLY']['status']);
        $this->assertSame('missing_on_wayfair', $by['GONE']['status']);
        $this->assertSame(7, $by['NOTAPPLIED']['target_qty']);
        $this->assertSame(3, $by['NOTAPPLIED']['wf_in_stock']);
        $this->assertSame(1, $result['totals']['matched']);
        $this->assertSame(3, $result['totals']['mismatch']);
        // Verified only where the export equals the stored quantity.
        $this->assertTrue($by['MATCH']['verified']);
        $this->assertTrue($by['PENDING']['verified']);
        $this->assertTrue($by['NOTARGET']['verified']);
        $this->assertFalse($by['NOTAPPLIED']['verified']);
        $this->assertFalse($by['OUTOFSYNC']['verified']);
    }

    public function test_dry_run_prints_the_comparison_and_writes_nothing(): void
    {
        $this->seedOurs([['A', 5, 'pushed', '2026-12-16 05:00:00'], ['B', 1, null, null]]);
        $path = $this->csv([
            ['A', 'M1', 'OH', 'Dropship', 5, 5, 0, '', '', '2026/12/16 06:00:00 UTC', '1', ''],
            ['B', 'M2', 'OH', 'Dropship', 9, 9, 0, '', '', '2026/12/14 06:00:00 UTC', '1', ''],
        ]);
        $before = DB::table('wayfair_pricing_prices')->orderBy('id')->get()->toArray();
        app()->bind(WayfairInventoryVerifier::class, fn () => $this->stubVerifier(['A' => 5, 'B' => 3]));

        $code = Artisan::call('wayfair:inventory-verify', ['--dry-run' => true, '--file' => $path, '--limit' => 0]);
        $out = Artisan::output();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Stored qty', $out);
        $this->assertStringContainsString('Wayfair In Stock', $out);
        $this->assertStringContainsString('Target qty', $out);
        $this->assertStringContainsString('local_stock_out_of_sync', $out);
        $this->assertStringContainsString('Dry run: nothing was written', $out);
        $this->assertSame(0, WayfairInventorySync::query()->count());
        $this->assertSame(0, WayfairInventorySyncItem::query()->count());
        $this->assertEquals($before, DB::table('wayfair_pricing_prices')->orderBy('id')->get()->toArray());
    }

    public function test_real_run_audits_and_only_marks_rows_the_export_confirms_without_changing_quantities(): void
    {
        $this->seedOurs([
            ['A', 5, 'pushed', '2026-12-16 05:00:00'],   // export agrees -> confirmed
            ['B', 1, 'pushed', '2026-12-16 05:00:00'],   // export says 9 -> not confirmed
            ['C', 3, null, null],                          // not in export
        ]);
        $path = $this->csv([
            ['A', 'M1', 'OH', 'Dropship', 5, 5, 0, '', '', '2026/12/16 06:00:00 UTC', '1', ''],
            ['B', 'M2', 'OH', 'Dropship', 9, 9, 0, '', '', '2026/12/14 06:00:00 UTC', '1', ''],
        ]);
        $stockBefore = DB::table('wayfair_pricing_prices')->orderBy('id')->pluck('wayfair_stock', 'sku')->all();
        app()->bind(WayfairInventoryVerifier::class, fn () => $this->stubVerifier(['A' => 5, 'B' => 3, 'C' => 3]));

        $code = Artisan::call('wayfair:inventory-verify', ['--file' => $path]);

        $this->assertSame(0, $code);
        $run = WayfairInventorySync::query()->where('type', 'verify')->firstOrFail();
        $this->assertSame('completed', $run->status);
        $this->assertSame(3, (int) $run->sku_count);
        $this->assertSame(1, (int) $run->verified_count);
        $this->assertSame(basename($path), $run->source_file);

        $items = WayfairInventorySyncItem::query()->where('sync_id', $run->id)->get()->keyBy('sku');
        $this->assertSame(5, $items['A']->wf_in_stock);
        $this->assertSame(5, $items['A']->target_qty);
        $this->assertTrue($items['A']->verified);
        $this->assertSame('mismatch', $items['B']->status);
        $this->assertFalse($items['B']->verified);
        $this->assertSame('missing_on_wayfair', $items['C']->status);

        $rows = DB::table('wayfair_pricing_prices')->get()->keyBy('sku');
        $this->assertSame('wayfair', $rows['A']->wayfair_stock_source);
        $this->assertSame('pushed', $rows['B']->wayfair_stock_source);
        $this->assertNull($rows['C']->wayfair_stock_source);
        // No quantity moved.
        $this->assertSame($stockBefore, DB::table('wayfair_pricing_prices')->orderBy('id')->pluck('wayfair_stock', 'sku')->all());
    }

    public function test_a_stale_export_is_audited_but_never_marks_anything_confirmed(): void
    {
        $this->seedOurs([['A', 5, 'pushed', '2026-12-16 05:00:00']]);
        $path = $this->csv([['A', 'M1', 'OH', 'Dropship', 5, 5, 0, '', '', '2026/12/16 06:00:00 UTC', '1', '']]);
        touch($path, time() - 72 * 3600);

        Artisan::call('wayfair:inventory-verify', ['--file' => $path]);

        $this->assertSame(0, (int) WayfairInventorySync::query()->where('type', 'verify')->value('verified_count'));
        $this->assertSame('pushed', DB::table('wayfair_pricing_prices')->where('sku', 'A')->value('wayfair_stock_source'));
    }

    public function test_a_truncated_or_wrong_export_aborts_without_marking(): void
    {
        config()->set('wayfair_inventory.verify.min_rows', 50);
        $this->seedOurs([['A', 5, 'pushed', '2026-12-16 05:00:00']]);
        $path = $this->csv([['A', 'M1', 'OH', 'Dropship', 5, 5, 0, '', '', '2026/12/16 06:00:00 UTC', '1', '']]);

        $code = Artisan::call('wayfair:inventory-verify', ['--file' => $path]);

        $this->assertSame(1, $code);
        $run = WayfairInventorySync::query()->firstOrFail();
        $this->assertSame('aborted', $run->status);
        $this->assertSame(0, WayfairInventorySyncItem::query()->count());
        $this->assertSame('pushed', DB::table('wayfair_pricing_prices')->where('sku', 'A')->value('wayfair_stock_source'));
    }

    public function test_feed_chunks_are_recorded_with_handle_and_per_sku_errors_and_feed_errors_are_attached_to_the_sku(): void
    {
        WayfairInventoryAudit::recordFeedChunk(
            'HANDLE-1',
            'PROCESSING',
            'DIFFERENTIAL',
            [['supplierPartNumber' => 'A', 'quantityOnHand' => 5], ['supplierPartNumber' => 'B', 'quantityOnHand' => 2]],
            ['B' => 'Unknown supplier part number'],
            null,
            1
        );
        WayfairInventoryAudit::recordFeedChunk(null, null, 'DIFFERENTIAL', [['supplierPartNumber' => 'C', 'quantityOnHand' => 1]], [], 'HTTP 500');

        $feed = WayfairInventorySync::query()->where('feed_handle', 'HANDLE-1')->firstOrFail();
        $this->assertSame('PROCESSING', $feed->feed_status);
        $this->assertSame('completed', $feed->status);
        $this->assertSame(2, (int) $feed->sku_count);
        $items = WayfairInventorySyncItem::query()->where('sync_id', $feed->id)->get()->keyBy('sku');
        $this->assertSame('accepted', $items['A']->status);
        $this->assertSame(5, $items['A']->target_qty);
        $this->assertSame('rejected', $items['B']->status);
        $this->assertSame('Unknown supplier part number', $items['B']->api_error);
        $failed = WayfairInventorySync::query()->where('status', 'failed')->firstOrFail();
        $this->assertSame('HTTP 500', WayfairInventorySyncItem::query()->where('sync_id', $failed->id)->value('api_error'));

        // A later verification surfaces the rejected feed against the SKU.
        $this->seedOurs([['B', 2, 'pushed', '2026-12-16 05:00:00']]);
        $result = $this->stubVerifier(['B' => 2])->analyze($this->export(['B' => [0, 0]]));
        $this->assertSame('HANDLE-1', $result['items'][0]['feed_handle']);
        $this->assertSame('api_error', $result['items'][0]['reason']);
    }

    public function test_the_existing_push_returns_exactly_the_same_result_with_or_without_the_audit_hook(): void
    {
        $api = new class extends \App\Services\WayfairApiService
        {
            protected function authenticate()
            {
                return 'token';
            }

            protected function graphqlPost(string $url, string $token, string $query, array $variables = []): array
            {
                return [
                    'ok' => true,
                    'status' => 200,
                    'body' => '',
                    'json' => ['data' => ['inventory' => ['save' => [
                        'handle' => 'H9',
                        'status' => 'PROCESSING',
                        'errors' => [['key' => 'B', 'message' => 'Unknown supplier part number']],
                    ]]]],
                ];
            }
        };
        $items = [['sku' => 'A', 'quantity' => 5], ['sku' => 'B', 'quantity' => 2]];

        config()->set('wayfair_inventory.record_feeds', true);
        $withAudit = $api->updateItemInventoryBulk($items);
        $this->assertSame(1, WayfairInventorySync::query()->where('feed_handle', 'H9')->count());

        config()->set('wayfair_inventory.record_feeds', false);
        $without = $api->updateItemInventoryBulk($items);

        $this->assertSame($without, $withAudit);
        $this->assertSame(1, $withAudit['pushed']);
        $this->assertSame(1, $withAudit['failed']);
        $this->assertSame(['A'], $withAudit['skus']);
        $this->assertSame(1, WayfairInventorySync::query()->count(), 'disabled recording writes nothing');

        // Even a broken audit table cannot change the push result.
        config()->set('wayfair_inventory.record_feeds', true);
        Schema::dropIfExists('wayfair_inventory_sync_items');
        WayfairInventoryAudit::resetReadyCache();
        $broken = $api->updateItemInventoryBulk($items);
        $this->assertSame($withAudit, $broken);
    }

    public function test_recording_a_feed_never_throws_when_the_tables_are_missing(): void
    {
        Schema::dropIfExists('wayfair_inventory_sync_items');
        Schema::dropIfExists('wayfair_inventory_syncs');
        WayfairInventoryAudit::resetReadyCache();

        WayfairInventoryAudit::recordFeedChunk('H', 'PROCESSING', 'DIFFERENTIAL', [['supplierPartNumber' => 'A', 'quantityOnHand' => 1]]);

        $this->assertTrue(true);
    }

    public function test_the_verification_code_cannot_write_inventory(): void
    {
        $files = [
            app_path('Services/Wayfair/Inventory/WayfairInventoryVerifier.php'),
            app_path('Services/Wayfair/Inventory/WayfairInventoryExportReader.php'),
            app_path('Services/Wayfair/Inventory/WayfairInventoryExportService.php'),
            app_path('Console/Commands/WayfairInventoryVerify.php'),
        ];
        foreach ($files as $file) {
            $source = file_get_contents($file);
            foreach (['WayfairApiService', 'updateItemInventoryBulk', 'syncSkusFromShopify', 'recordMarketplaceQty', 'persistLocalStock', 'product_stock_mappings'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $source, basename($file).' must not touch '.$forbidden);
            }
        }
        // The only column the verifier may update is the provenance marker pair.
        $verifier = file_get_contents($files[0]);
        $this->assertStringNotContainsString("'wayfair_stock' =>", $verifier);

        $script = file_get_contents(base_path('scripts/wayfair/export-inventory.js'));
        $this->assertDoesNotMatchRegularExpression('/getByRole\(\s*[\'"]button[\'"]\s*,\s*\{\s*name:\s*[^}]*Submit/i', $script);
        $this->assertStringNotContainsString('setInputFiles', $script);
        $this->assertStringContainsString('DOWNLOAD_INVENTORY_ALL', $script);
    }

    // ---------------------------------------------------------------------------------------------

    /**
     * @param  array<string, int>  $shopify  sku => qty (the target equals the Shopify qty here)
     */
    private function stubVerifier(array $shopify = []): WayfairInventoryVerifier
    {
        return new class($shopify) extends WayfairInventoryVerifier
        {
            public function __construct(private array $qty) {}

            protected function shopifyQuantities(array $skus): array
            {
                return $this->qty;
            }

            protected function expectedQty(int $shopifyQty): int
            {
                return $shopifyQty;
            }

            protected function withinPushTolerance(int $shopifyQty, int $wayfairQty): bool
            {
                return false;
            }
        };
    }

    /** @param  list<array{0: string, 1: int, 2: ?string, 3: ?string}>  $rows */
    private function seedOurs(array $rows): void
    {
        $id = (int) DB::table('wayfair_pricing_prices')->max('id');
        foreach ($rows as [$sku, $stock, $source, $syncedAt]) {
            DB::table('wayfair_pricing_prices')->insert([
                'id' => ++$id,
                'sku' => $sku,
                'price' => 1,
                'wayfair_stock' => $stock,
                'wayfair_stock_source' => $source,
                'wayfair_stock_synced_at' => $syncedAt,
            ]);
        }
    }

    /**
     * @param  array<string, array{0: int, 1: int, 2?: string}>  $rows  KEY => [in_stock, available, updated UTC]
     * @return array<string, array<string, mixed>>
     */
    private function export(array $rows): array
    {
        $out = [];
        foreach ($rows as $sku => $row) {
            $out[strtoupper($sku)] = [
                'part' => $sku,
                'mplid' => 'M-'.$sku,
                'in_stock' => $row[0],
                'available' => $row[1],
                'updated_at' => isset($row[2]) ? \Carbon\Carbon::parse($row[2], 'UTC') : null,
                'warehouses' => 1,
            ];
        }

        return $out;
    }

    /** @param  list<list<mixed>>  $rows */
    private function csv(array $rows): string
    {
        $path = $this->dir.'/inventory-'.md5(json_encode($rows).microtime(true)).'.csv';
        $handle = fopen($path, 'wb');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['Part Number', 'Wayfair MPLID (previously known as Wayfair SKU)', 'Warehouse Name', 'Warehouse Type', 'In Stock', 'Available', 'Back In Stock Quantity', 'Back In Stock Date', 'Order Past 90 Days', 'In Stock Update', 'Retail Price', 'Priority Products']);
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        fclose($handle);

        return $path;
    }
}
