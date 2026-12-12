<?php

namespace Tests\Feature;

use App\Models\TemuMetric;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FetchTemuMetricsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'temu_test',
            'database.connections.temu_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'services.temu.app_key' => 'test',
            'services.temu.secret_key' => 'test',
            'services.temu.access_token' => 'test',
        ]);
        Schema::connection('temu_test')->create('temu_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('sku');
            $table->string('goods_id');
            $table->string('sku_id');
            $table->decimal('base_price', 10, 2);
            $table->integer('quantity')->nullable();
            $table->timestamps();
        });
        Http::preventStrayRequests();
    }

    public function test_price_pull_limits_both_goods_and_total_skus_without_losing_variants(): void
    {
        // 20 goods with 101 SKUs, followed by a 21st goods ID.
        $rows = [];
        foreach (range(1, 102) as $id) {
            $rows[] = [
                'sku' => "SKU $id",
                'sku_id' => $id,
                'goods_id' => $id === 102 ? 21 : min(20, (int) ceil($id / 5)),
                'base_price' => 2.84,
            ];
        }
        TemuMetric::insert($rows);

        $requested = [];
        Http::fake(function (Request $request) use (&$requested) {
            if ($request['type'] === 'temu.local.sku.list.retrieve') {
                return Http::response(['success' => true]);
            }
            $this->assertSame('bg.local.goods.sku.list.price.query', $request['type']);
            $query = $request['querySupplierPriceBaseList'];
            $this->assertLessThanOrEqual(20, count($query));
            $this->assertLessThanOrEqual(100, count(array_merge(...array_column($query, 'skuIdList'))));
            $goods = [];
            foreach ($query as $item) {
                $prices = [];
                foreach ($item['skuIdList'] as $id) {
                    $requested[] = [$item['goodsId'], $id];
                    $prices[] = ['skuId' => $id, 'supplierPrice' => ['amount' => '3.09']];
                }
                $goods[] = ['openapiSkuSupplierPriceDTOList' => $prices];
            }

            return Http::response(['success' => true, 'result' => ['openapiGoodsSupplierPriceDTOList' => $goods]]);
        });

        $this->artisan('app:fetch-temu-metrics --only=price')->assertSuccessful();
        $this->assertEqualsCanonicalizing(array_map(fn ($r) => [$r['goods_id'], $r['sku_id']], $rows), $requested);
        $this->assertSame(102, TemuMetric::where('base_price', 3.09)->count());
    }

    public function test_missing_supplier_price_preserves_last_base_and_reports_incomplete_sync(): void
    {
        TemuMetric::create(['sku' => 'GFS RED', 'sku_id' => 11, 'goods_id' => 1, 'base_price' => 3.09]);
        TemuMetric::create(['sku' => 'OTHER', 'sku_id' => 12, 'goods_id' => 1, 'base_price' => 4.00]);
        Http::fakeSequence()
            ->push(['success' => true])
            ->push(['success' => true, 'result' => ['skuPriceInfoList' => [['skuId' => 12, 'basePrice' => 5.00]]]]);

        $this->artisan('app:fetch-temu-metrics --only=price')->assertFailed();
        $this->assertSame(3.09, (float) TemuMetric::where('sku_id', 11)->value('base_price'));
        $this->assertSame(5.00, (float) TemuMetric::where('sku_id', 12)->value('base_price'));
    }

    public function test_sku_sync_does_not_replace_supplier_base_with_sale_price(): void
    {
        TemuMetric::create(['sku' => 'GFS RED', 'sku_id' => 11, 'goods_id' => 1, 'base_price' => 3.09]);
        Http::fakeSequence()
            ->push(['success' => true])
            ->push(['success' => true, 'result' => ['skuList' => []]])
            ->push(['success' => true, 'result' => ['skuList' => [
                ['outSkuSn' => 'GFS RED', 'skuId' => 11, 'stock' => 273, 'priceInfo' => ['salePrice' => 2.30]],
            ]]]);

        $this->artisan('app:fetch-temu-metrics --only=skus')->assertSuccessful();
        $metric = TemuMetric::sole();
        $this->assertSame(273, (int) $metric->quantity);
        $this->assertSame(3.09, (float) $metric->base_price);
    }
}
