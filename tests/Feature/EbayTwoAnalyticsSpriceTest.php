<?php

namespace Tests\Feature;

use App\Http\Controllers\ApiController;
use App\Http\Controllers\Channels\ChannelMasterController;
use App\Http\Controllers\MarketPlace\EbayTwoController;
use App\Models\EbayTwoDataView;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EbayTwoAnalyticsSpriceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::statement('CREATE TABLE ebay_two_data_views (id INTEGER PRIMARY KEY, sku TEXT, value TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE product_master (sku TEXT, deleted_at TEXT, "Values" TEXT)');
        DB::table('product_master')->insert(['sku' => 'ABC-1', 'Values' => '{"lp":10,"ship":2}']);
    }

    public function test_prices_load_for_catalog_and_metric_only_listings_without_sharing_prices(): void
    {
        foreach ([' abc-1 ' => 25.99, 'B-2 OPEN BOX' => 17.25, 'B 2 OPEN BOX' => 99, 'B-2 USED' => 12.5] as $sku => $price) {
            EbayTwoDataView::create(['sku' => $sku, 'value' => ['SPRICE' => $price]]);
        }
        $metrics = collect([(object) ['sku' => 'B-2 Open Box'], (object) ['sku' => 'B-2 USED']]);
        $values = EbayTwoDataView::analyticsValues(['ABC-1', 'NO-PRICE'], $metrics);

        $this->assertCount(3, $values);
        $this->assertSame(25.99, $values['ABC-1']['SPRICE']);
        $this->assertSame(17.25, $values[EbayTwoDataView::analyticsSkuKey('B-2 Open Box')]['SPRICE']);
        $this->assertSame(12.5, $values['B-2 USED']['SPRICE']);
        $this->assertFalse($values->has('NO-PRICE'));
    }

    public function test_status_only_duplicate_does_not_hide_a_price_but_explicit_clears_do(): void
    {
        EbayTwoDataView::create(['sku' => 'ABC-1', 'value' => ['SPRICE' => 22.5]]);
        EbayTwoDataView::create(['sku' => 'abc-1', 'value' => ['Listed' => true]]);
        $read = fn () => EbayTwoDataView::analyticsValues(['ABC-1'], collect())['ABC-1'];
        $this->assertSame(['SPRICE' => 22.5, 'Listed' => true], $read());
        foreach ([0, null] as $clear) {
            EbayTwoDataView::create(['sku' => 'ABC-1', 'value' => ['SPRICE' => $clear]]);
            $this->assertSame($clear, $read()['SPRICE']);
        }
    }

    public function test_status_csv_import_preserves_saved_price_and_other_fields(): void
    {
        $view = EbayTwoDataView::create(['sku' => 'ABC-1', 'value' => ['SPRICE' => 23.49, 'NRL' => 'REQ', 'Live' => true]]);
        $file = UploadedFile::fake()->createWithContent('status.csv', "sku,listed,live\nABC-1,1,0\n");
        $request = Request::create('/import', 'POST', [], [], ['excel_file' => $file], ['HTTP_ACCEPT' => 'application/json']);
        $controller = new EbayTwoController($this->createMock(ApiController::class));
        $response = $controller->importEbayTwoAnalytics($request);

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame(['SPRICE' => 23.49, 'NRL' => 'REQ', 'Live' => false, 'Listed' => true], $view->fresh()->value);
    }

    public function test_batch_clear_identifies_unsaved_rows_and_manual_resave_restores_price(): void
    {
        DB::statement('CREATE TABLE ebay_2_metrics (sku TEXT)');
        DB::statement('CREATE TABLE marketplace_percentages (marketplace TEXT, percentage REAL, deleted_at TEXT)');
        $this->mock(ChannelMasterController::class)->shouldReceive('getEbaytwoMasterAdsPercent')->andReturn(5.0);
        $controller = new EbayTwoController($this->createMock(ApiController::class));
        $view = EbayTwoDataView::create(['sku' => 'ABC-1', 'value' => ['SPRICE' => 25]]);
        $missing = EbayTwoDataView::create(['sku' => 'X USED', 'value' => ['SPRICE' => 15]]);
        $response = $controller->saveSpriceToDatabase(Request::create('/save-ebay2-sprice', 'POST', [
            'updates' => [['sku' => 'ABC-1', 'sprice' => 0], ['sku' => 'X USED', 'sprice' => 0]],
        ]));

        $this->assertSame(['X USED'], $response->getData(true)['skipped_skus']);
        $this->assertSame(0, $view->fresh()->value['SPRICE']);
        $this->assertSame(15, $missing->fresh()->value['SPRICE']);
        $controller->saveSpriceToDatabase(Request::create('/save-ebay2-sprice', 'POST', [
            'sku' => 'ABC-1', 'sprice' => 24.95, 'manual' => 1, 'skip_push' => 1,
        ]));
        $this->assertSame(24.95, EbayTwoDataView::analyticsValues(['ABC-1'], collect())['ABC-1']['SPRICE']);
    }
}
