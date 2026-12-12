<?php

namespace Tests\Feature;

use App\Http\Controllers\MarketPlace\ChannelPromoPricingController;
use App\Http\Controllers\MarketPlace\NewTemuoneController;
use App\Models\TemuDataView;
use App\Models\TemuMetric;
use App\Services\ChannelPushedPricePullService;
use App\Services\Support\ChannelPushSpriceDailyEnqueue;
use App\Services\Support\ChannelPushSpriceJobStore;
use App\Services\Support\ChannelPushSpriceRunner;
use App\Services\Support\NewTemuoneSuggestedPriceStore as Prices;
use App\Services\TemuApiService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TemuOnePricePushTest extends TestCase
{
    private string $queueRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->queueRoot = storage_path('framework/testing/temu-price-'.bin2hex(random_bytes(8)));
        $this->app->useStoragePath($this->queueRoot);
        Http::preventStrayRequests();
        config([
            'database.default' => 'temu_push_test',
            'database.connections.temu_push_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        Schema::create('temu_data_view', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->json('value');
            $table->timestamps();
        });
        Schema::create('temu_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('sku');
            $table->string('sku_id');
            $table->string('goods_id');
            $table->decimal('base_price');
            $table->timestamps();
        });
        TemuMetric::create(['sku' => 'TEST', 'goods_id' => '17', 'sku_id' => '19', 'base_price' => 42.21]);
        TemuDataView::create(['sku' => 'TEST', 'value' => [
            'NTO_SPRICE' => 47.99, 'NTO_MANUAL_SPRICE' => true, 'NTO_S_BASE' => 42.21,
            'NTO_S_PROMO_BASE' => 42.21, 'NTO_PUSHED_BASE' => 42.21, 'SPRICE_PUSHED_VALUE' => 47.99,
        ]]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->queueRoot);
        parent::tearDown();
    }

    public function test_grid_and_background_do_not_reuse_a_stale_base(): void
    {
        $store = new Prices();
        $store->loadForSkus(['TEST']);
        $row = $store->resolve('TEST', [], [], null);
        $this->assertSame(42.23, $row['s_base']);
        $this->assertNull($row['push_status']);
        $queue = app(ChannelPushSpriceDailyEnqueue::class);
        $this->assertSame([], $queue->collect('newtemuone'));
        Prices::savePromoBases([['sku' => 'TEST', 'promo_base' => 42.23]]);
        $this->assertSame([['sku' => 'TEST', 'price' => 42.23, 'sprice' => 47.99]], $queue->collect('newtemuone'));
        TemuMetric::query()->update(['base_price' => 42.22]);
        $this->assertCount(1, $queue->collect('newtemuone'));
        TemuMetric::query()->update(['base_price' => 42.23]);
        $this->assertSame([], $queue->collect('newtemuone'));
    }

    public function test_rejects_a_two_cent_shortfall_before_creating_a_job(): void
    {
        $request = Request::create('/', 'POST', ['items' => [['sku' => 'TEST', 'sprice' => 47.99, 'price' => 42.21]]]);
        $response = app(ChannelPromoPricingController::class)->queuePushSprice($request, 'newtemuone');
        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame([], ChannelPushSpriceJobStore::for('newtemuone')->load()['tasks']);
    }

    public function test_worker_sends_exact_base_and_only_the_supplier_can_confirm_it(): void
    {
        $api = $this->mock(TemuApiService::class);
        $api->shouldReceive('updateSkuBasePrice')->once()->with('TEST', 42.23, null, null)->andReturn(['success' => true]);
        $api->shouldReceive('querySkuSupplierPrices')->twice()->andReturn([19 => 42.21], [19 => 42.23]);
        $this->mock(NewTemuoneController::class)->shouldReceive('standardPriceForSku')->andReturn(null);
        $queue = ChannelPushSpriceJobStore::for('newtemuone');
        $queue->create([['sku' => 'TEST', 'source' => 'recommended_base', 'price' => 42.21]]);
        $queue->append([['sku' => 'TEST', 'price' => 42.23, 'sprice' => 47.99]]);
        ChannelPushSpriceRunner::for('newtemuone')->run();
        $this->assertSame('ok', $queue->load()['tasks'][0]['status']);
        $this->assertSame(42.23, TemuDataView::first()->value['NTO_PUSHED_BASE']);
        $this->assertSame(47.99, TemuDataView::first()->value['NTO_PUSHED_SPRICE']);
        $this->assertSame(42.21, (float) TemuMetric::first()->base_price);
        $pull = app(ChannelPushedPricePullService::class);
        foreach ([42.21, 42.23] as $expected) {
            $result = $pull->pullSkus('temu', ['TEST'], ['TEST' => 47.99]);
            $this->assertSame($expected, $result[0]['base_price']);
            $this->assertSame($expected, (float) TemuMetric::first()->base_price);
        }
    }

    public function test_queued_price_cannot_override_a_later_edit_or_clear(): void
    {
        $this->mock(TemuApiService::class)->shouldNotReceive('updateSkuBasePrice');
        $queue = ChannelPushSpriceJobStore::for('newtemuone');
        $queue->create([['sku' => 'TEST', 'price' => 42.21, 'sprice' => 47.97]]);
        ChannelPushSpriceRunner::for('newtemuone')->run();
        $this->assertSame('failed', $queue->load()['tasks'][0]['status']);
        $view = TemuDataView::first();
        $this->assertArrayNotHasKey('NTO_SKIPPED_BASE', $view->value);
        $view->update(['value' => ['NTO_SPRICE' => 47.99]]);
        $this->assertFalse(Prices::canSubmit('TEST', 47.97, 42.21));
        $this->assertTrue(Prices::canSubmit('TEST', 47.99, 42.23));
        $store = new Prices();
        $store->loadForSkus(['TEST']);
        $store->clearSprice('TEST', true);
        Prices::markPushed('TEST', 42.23, 47.99);
        $store->flush();
        $this->assertFalse(Prices::canSubmit('TEST', 47.99, 42.23));
        $this->assertSame(42.23, TemuDataView::first()->value['NTO_PUSHED_BASE']);
    }
}
