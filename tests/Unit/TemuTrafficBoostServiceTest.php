<?php

namespace Tests\Unit;

use App\Services\TemuApiService;
use App\Services\TemuTrafficBoostService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TemuTrafficBoostServiceTest extends TestCase
{
    public function test_plan_approves_a_short_supply_product_and_fills_pre_sale(): void
    {
        $rules = TemuTrafficBoostService::defaultRules();
        // 9 on hand, 60 sold in 30 days = 2/day, 4.5 days of supply.
        $plan = TemuTrafficBoostService::plan(9, 0, 60, 38.00, 0, $rules);

        $this->assertSame(4.5, $plan['days_of_supply']);
        $this->assertSame(722.0, $plan['lost_sales']);
        $this->assertTrue($plan['approved']);
        $this->assertTrue($plan['almost_sold_out']);
        $this->assertSame(9, $plan['regular_qty']);
        $this->assertSame(19, $plan['presale_qty']);
        $this->assertSame(28, $plan['updated_total']);
    }

    public function test_plan_uses_warehouse_stock_before_pre_sale(): void
    {
        $plan = TemuTrafficBoostService::plan(9, 0, 60, 38.00, 40, TemuTrafficBoostService::defaultRules());

        $this->assertTrue($plan['approved']);
        $this->assertSame(28, $plan['regular_qty']);
        $this->assertSame(0, $plan['presale_qty']);
    }

    public function test_plan_rejects_stock_that_already_covers_the_window(): void
    {
        $plan = TemuTrafficBoostService::plan(100, 0, 30, 20.00, 100, TemuTrafficBoostService::defaultRules());

        $this->assertFalse($plan['approved']);
        $this->assertSame(100.0, $plan['days_of_supply']);
        $this->assertSame(0.0, $plan['lost_sales']);
    }

    public function test_plan_rejects_a_sku_with_no_recent_sales(): void
    {
        $plan = TemuTrafficBoostService::plan(2, 0, 0, 10.00, 20, TemuTrafficBoostService::defaultRules());

        $this->assertFalse($plan['approved']);
        $this->assertNull($plan['days_of_supply']);
    }

    public function test_parse_stock_result_reads_ordinary_and_pre_sale(): void
    {
        $parsed = TemuTrafficBoostService::parseStockResult([
            'stockList' => [[
                'goodsId' => 11,
                'skuStockInfoList' => [[
                    'skuId' => 22,
                    'outSkuSn' => 'SKU-1',
                    'selfOrdinaryStock' => ['stock' => 9, 'stockType' => 0],
                    'selfPreSaleStock' => ['stock' => 4, 'stockType' => 1],
                ]],
            ]],
        ]);

        $this->assertSame(9, $parsed['22']['ordinary']);
        $this->assertSame(4, $parsed['22']['presale']);
        $this->assertSame('SKU-1', $parsed['22']['out_sku']);
    }

    public function test_send_stock_pushes_regular_and_pre_sale_with_the_right_stock_type(): void
    {
        config([
            'services.temu.app_key' => 'test-key',
            'services.temu.secret_key' => 'test-secret',
            'services.temu.access_token' => 'test-token',
            'services.temu.openapi_router_url' => 'https://openapi-b-us.temu.com/openapi/router',
        ]);
        Http::fake([
            '*' => Http::response(['success' => true, 'result' => ['operateResult' => true]]),
        ]);

        $sent = (new TemuTrafficBoostService(app(TemuApiService::class)))->sendStock([[
            'sku' => 'MID-1',
            'goods_id' => '610906666835884',
            'sku_id' => '173971945324650',
            'regular_qty' => 12,
            'current_qty' => 9,
            'presale_qty' => 16,
            'current_presale' => 0,
        ]]);

        $this->assertTrue($sent[0]['ok']);
        $this->assertSame(12, $sent[0]['ordinary']);
        $this->assertSame(16, $sent[0]['presale']);

        $types = [];
        Http::assertSent(function ($request) use (&$types) {
            $data = $request->data();
            if (($data['type'] ?? '') !== 'bg.local.goods.stock.edit') {
                return false;
            }
            $types[] = $data['stockType'];
            $this->assertSame(610906666835884, $data['goodsId']);
            $this->assertSame(173971945324650, $data['skuStockTargetList'][0]['skuId']);

            return true;
        });
        sort($types);
        $this->assertSame([0, 1], $types);
    }

    public function test_send_stock_reports_a_rejected_pre_sale(): void
    {
        config([
            'services.temu.app_key' => 'test-key',
            'services.temu.secret_key' => 'test-secret',
            'services.temu.access_token' => 'test-token',
        ]);
        Http::fake([
            '*' => Http::response([
                'success' => true,
                'result' => [
                    'operateResult' => false,
                    'msg' => 'Quantity must be between 0 and 1000000',
                ],
            ]),
        ]);

        $sent = (new TemuTrafficBoostService(app(TemuApiService::class)))->sendStock([[
            'sku' => 'MIC-1',
            'goods_id' => '100',
            'sku_id' => '200',
            'regular_qty' => 10,
            'current_qty' => 10,
            'presale_qty' => 5,
            'current_presale' => 0,
        ]]);

        $this->assertFalse($sent[0]['ok']);
        $this->assertStringContainsString('Quantity must be between', $sent[0]['message']);
    }
}
