<?php

namespace Tests\Feature;

use App\Http\Controllers\MarketPlace\CvrMasterController;
use App\Http\Controllers\MarketPlace\TopDawgPricingController;
use App\Models\ShopifySku;
use App\Models\TopDawgDataView;
use App\Services\ChannelLivePriceSync;
use App\Services\TopDawgSprcDilAutoPushService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TopDawgClearSpriceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        Http::fake();
        config(['database.default' => 'td_test', 'database.connections.td_test' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        Schema::create('topdawg_data_views', function ($t) {
            $t->id();
            $t->string('sku')->unique();
            $t->json('value');
            $t->timestamps();
        });
        Schema::create('marketplace_percentages', function ($t) {
            $t->string('marketplace');
            $t->decimal('percentage');
            $t->softDeletes();
        });
        Schema::create('product_master', function ($t) {
            $t->string('sku');
            $t->string('parent')->nullable();
            $t->json('Values');
            $t->softDeletes();
        });
        Schema::create('shopify_skus', function ($t) {
            $t->id();
            foreach (array_diff(ShopifySku::LOOKUP_COLUMNS, ['id']) as $column) {
                $t->string($column)->nullable();
            }
        });
        Schema::create('topdawg_products', function ($t) {
            $t->id();
            $t->string('sku');
            $t->string('tdid');
            $t->decimal('price');
        });
        DB::table('marketplace_percentages')->insert(['marketplace' => 'TopDawg', 'percentage' => 95]);
        foreach (['A', 'B'] as $sku) {
            DB::table('product_master')->insert(['sku' => $sku, 'Values' => '{"lp":10}']);
            DB::table('shopify_skus')->insert(['sku' => $sku, 'variant_id' => 123, 'inv' => 8]);
            DB::table('topdawg_products')->insert(['sku' => $sku, 'price' => 30, 'tdid' => '1234567']);
            TopDawgDataView::create(['sku' => $sku, 'value' => [
                'sprice' => 25, 'SPRICE' => 24, 'SPRICE_MANUAL' => true, 'SPRICE_STATUS' => 'applied',
                'SPRICE_PUSHED_VALUE' => 22, 'buyer_link' => 'unchanged',
            ]]);
        }
    }

    public function test_clear_survives_reload_and_blocks_rule_jobs_and_stale_pushes_until_resumed(): void
    {
        $this->postJson('/topdawg-save-sprice', ['updates' => [['sku' => 'A', 'sprice' => 0]]])
            ->assertOk()->assertJsonPath('updated', 1);
        $service = new class extends TopDawgSprcDilAutoPushService {
            public function candidates(): array
            {
                return array_column($this->loadCandidates(null, null), 'sku');
            }

            public function staleSave(): void
            {
                $this->saveSprice('A', ['sprice' => 23]);
            }
        };
        $service->staleSave();
        $saved = TopDawgDataView::where('sku', 'A')->firstOrFail()->value;
        $this->assertTrue($saved['SPRICE_CLEARED']);
        $this->assertSame('unchanged', $saved['buyer_link']);
        $this->assertSame(22, $saved['SPRICE_PUSHED_VALUE']);
        foreach (['SPRICE', 'sprice', 'SPRICE_MANUAL', 'SPRICE_STATUS'] as $field) {
            $this->assertArrayNotHasKey($field, $saved);
        }
        $rows = app(TopDawgPricingController::class)->getViewTopDawgTabularData(new Request())->getData(true)['data'];
        $bySku = array_column($rows, null, '(Child) sku');
        $this->assertTrue($bySku['A']['SPRICE_CLEARED']);
        $this->assertNull($bySku['A']['SPRICE']);
        $this->assertNull($bySku['A']['SROI']);
        $this->assertEquals(30, $bySku['A']['TD Price']);
        $this->assertEquals(25, $bySku['B']['SPRICE']);
        $this->assertSame(['B'], $service->candidates());
        $response = app(CvrMasterController::class)->pushPriceToAmazon(Request::create('/', 'POST', [
            'marketplace' => 'topdawg', 'sku' => 'A', 'price' => 23,
        ]));
        $this->assertSame(409, $response->getStatusCode());
        ChannelLivePriceSync::stamp('topdawg', 'A', 23);
        $this->assertTrue(TopDawgDataView::isClearedForSku('A'));
        $this->postJson('/topdawg-save-sprice', ['resume_rules' => true, 'updates' => [['sku' => 'A'], ['sku' => 'B']]])
            ->assertOk()->assertJsonPath('updated', 1);
        $this->assertSame(['A', 'B'], $service->candidates());
        Http::assertNothingSent();
    }

    public function test_new_price_releases_the_clear_and_missing_price_does_not_clear(): void
    {
        $this->postJson('/topdawg-save-sprice', ['updates' => [['sku' => 'A', 'sprice' => null]]])->assertOk();
        $this->assertTrue(TopDawgDataView::isClearedForSku('A'));
        $this->postJson('/topdawg-save-sprice', ['updates' => [['sku' => 'A', 'sprice' => 19.99]]])->assertOk();
        $this->postJson('/topdawg-save-sprice', ['updates' => [['sku' => 'A']]])->assertStatus(422);
        $saved = TopDawgDataView::where('sku', 'A')->firstOrFail()->value;
        $this->assertArrayNotHasKey('SPRICE_CLEARED', $saved);
        $this->assertSame(19.99, $saved['sprice']);
        $this->assertSame(19.99, $saved['SPRICE']);
    }
}
