<?php

namespace Tests\Unit;

use App\Services\AlibabaApiService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AlibabaInventoryUpdateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.alibaba.app_key' => '123456',
            'services.alibaba.app_secret' => 'test-secret',
            'services.alibaba.access_token' => 'test-token',
        ]);
    }

    public function test_inventory_push_sets_the_exact_stock_on_the_sku_id(): void
    {
        Http::fake(function ($request) {
            $method = (string) ($request['method'] ?? '');
            if ($method === '/icbu/product/get') {
                return Http::response([
                    'product' => [
                        'productSku' => [
                            'skus' => [[
                                'skuCode' => '14B LED',
                                'skuId' => 10001889397471,
                                'inventoryDTOList' => [['inventory' => 10, 'storeCode' => 'US_LOCAL_01']],
                            ]],
                        ],
                    ],
                ]);
            }
            if ($method === '/icbu/product/edit-inventory') {
                return Http::response(['success' => true]);
            }

            return Http::response(['message' => 'unexpected '.$method], 400);
        });

        $result = app(AlibabaApiService::class)->batchUpdateInventory([[
            'product_id' => '160000043250883',
            'sku_code' => '14B LED',
            'inventory' => 77,
            'shopify_qty' => 77,
        ]]);

        $this->assertTrue($result['success'], $result['message'] ?? '');
        $this->assertSame(1, $result['updated']);
        Http::assertSent(function ($request) {
            if (($request['method'] ?? '') !== '/icbu/product/edit-inventory') {
                return false;
            }
            $list = json_decode((string) $request['sku_inventory'], true);
            $row = $list[0] ?? [];

            return str_contains($request->url(), 'https://openapi-api.alibaba.com/rest')
                && ($request['product_id'] ?? '') === '160000043250883'
                && ! isset($request['inventory_list'])
                && ! isset($request['inventory'])
                && ($row['sku_id'] ?? null) === 10001889397471
                && ($row['inventory'] ?? null) === 77
                && ! isset($row['operate'])
                && ! isset($row['inventory_code']);
        });
    }

    public function test_inventory_push_uses_sku_stock_when_warehouse_rows_are_empty(): void
    {
        Http::fake(function ($request) {
            $method = (string) ($request['method'] ?? '');
            if ($method === '/icbu/product/get') {
                return Http::response([
                    'product' => [
                        'productSku' => [
                            'skus' => [[
                                'skuCode' => '14B LED',
                                'skuId' => 10001889397471,
                                'skuStock' => 90,
                            ]],
                        ],
                    ],
                ]);
            }
            if ($method === '/icbu/product/edit-inventory') {
                return Http::response(['success' => true]);
            }

            return Http::response(['message' => 'unexpected '.$method], 400);
        });

        $result = app(AlibabaApiService::class)->batchUpdateInventory([[
            'product_id' => '160000043250883',
            'sku_code' => '14B LED',
            'inventory' => 77,
            'shopify_qty' => 77,
        ]]);

        $this->assertTrue($result['success'], $result['message'] ?? '');
        Http::assertSent(function ($request) {
            if (($request['method'] ?? '') !== '/icbu/product/edit-inventory') {
                return false;
            }
            $list = json_decode((string) $request['sku_inventory'], true);

            return ($list[0]['inventory'] ?? null) === 77;
        });
    }

    public function test_inventory_push_sets_a_lower_quantity_when_alibaba_holds_more(): void
    {
        Http::fake(function ($request) {
            $method = (string) ($request['method'] ?? '');
            if ($method === '/icbu/product/get') {
                return Http::response([
                    'product' => [
                        'productSku' => [
                            'skus' => [[
                                'skuCode' => '14B LED',
                                'skuId' => 10001889397471,
                                'inventoryDTOList' => [['inventory' => 90, 'storeCode' => 'US_LOCAL_01']],
                            ]],
                        ],
                    ],
                ]);
            }
            if ($method === '/icbu/product/edit-inventory') {
                return Http::response(['success' => true]);
            }

            return Http::response(['message' => 'unexpected '.$method], 400);
        });

        $result = app(AlibabaApiService::class)->batchUpdateInventory([[
            'product_id' => '160000043250883',
            'sku_code' => '14B LED',
            'inventory' => 77,
            'shopify_qty' => 77,
        ]]);

        $this->assertTrue($result['success'], $result['message'] ?? '');
        Http::assertSent(function ($request) {
            $list = json_decode((string) ($request['sku_inventory'] ?? '[]'), true);

            return ($request['method'] ?? '') === '/icbu/product/edit-inventory'
                && ($list[0]['inventory'] ?? null) === 77;
        });
    }

    public function test_inventory_push_uses_the_inventory_lookup_when_the_product_has_no_sku_id(): void
    {
        Http::fake(function ($request) {
            $method = (string) ($request['method'] ?? '');
            if ($method === '/icbu/product/get') {
                return Http::response(['product' => ['subject' => 'Speaker']]);
            }
            if ($method === '/icbu/product/inventory/get') {
                return Http::response([
                    'result' => [
                        'inventoryItems' => [[
                            'skuId' => '58224724203874',
                            'inventoryCode' => 'US_LOCAL_01',
                            'inventory' => 79,
                        ]],
                    ],
                ]);
            }
            if ($method === '/icbu/product/edit-inventory') {
                return Http::response(['success' => true]);
            }

            return Http::response(['message' => 'unexpected '.$method], 400);
        });

        $result = app(AlibabaApiService::class)->batchUpdateInventory([[
            'product_id' => '160000043250883',
            'sku_code' => '14B LED',
            'inventory' => 77,
            'shopify_qty' => 77,
        ]]);

        $this->assertTrue($result['success'], $result['message'] ?? '');
        Http::assertSent(function ($request) {
            if (($request['method'] ?? '') === '/icbu/product/inventory/get') {
                return ($request['product_id'] ?? '') === '160000043250883'
                    && ($request['language'] ?? '') === 'ENGLISH';
            }
            if (($request['method'] ?? '') !== '/icbu/product/edit-inventory') {
                return false;
            }
            $list = json_decode((string) $request['sku_inventory'], true);

            return ($list[0]['sku_id'] ?? null) === 58224724203874
                && ($list[0]['inventory'] ?? null) === 77;
        });
    }

    public function test_inventory_push_starts_stock_on_a_listing_with_no_stock_rows(): void
    {
        Http::fake(function ($request) {
            $method = (string) ($request['method'] ?? '');
            if ($method === '/icbu/product/get') {
                return Http::response(['product' => ['subject' => 'Camera Screw']]);
            }
            if ($method === '/icbu/product/inventory/get') {
                return Http::response(['result' => ['data_list' => [], 'success' => true], 'code' => '0']);
            }
            if ($method === '/icbu/product/edit-inventory') {
                return Http::response(['result' => ['data' => true, 'success' => true], 'code' => '0']);
            }

            return Http::response(['message' => 'unexpected '.$method], 400);
        });

        $result = app(AlibabaApiService::class)->batchUpdateInventory([[
            'product_id' => '10000043407354',
            'sku_code' => '1/4" 3/8" Camera Screw 5Pcs',
            'inventory' => 145,
            'shopify_qty' => 145,
        ]]);

        $this->assertTrue($result['success'], $result['message'] ?? '');
        $this->assertSame(1, $result['updated']);
        Http::assertSent(function ($request) {
            if (($request['method'] ?? '') !== '/icbu/product/edit-inventory') {
                return false;
            }
            // No variation id: the stock goes on the product itself.
            return ! isset($request['sku_inventory'])
                && ($request['product_id'] ?? '') === '10000043407354'
                && (int) ($request['inventory'] ?? -1) === 145;
        });
    }

    public function test_inventory_push_returns_the_alibaba_error(): void
    {
        Http::fake(function ($request) {
            $method = (string) ($request['method'] ?? '');
            if ($method === '/icbu/product/get') {
                return Http::response([
                    'product' => [
                        'productSku' => [
                            'skus' => [[
                                'skuCode' => '14B LED',
                                'skuId' => 10001889397471,
                                'inventoryDTOList' => [['inventory' => 10, 'storeCode' => 'US_LOCAL_01']],
                            ]],
                        ],
                    ],
                ]);
            }

            return Http::response([
                'success' => false,
                'message' => 'skuId is invalid',
            ]);
        });

        $result = app(AlibabaApiService::class)->batchUpdateInventory([[
            'product_id' => '160000043250883',
            'sku_code' => '14B LED',
            'inventory' => 77,
            'shopify_qty' => 77,
        ]]);

        $this->assertFalse($result['success']);
        $this->assertSame(0, $result['updated']);
        $this->assertStringContainsString('skuId is invalid', $result['message']);
        $this->assertSame(['14B LED'], $result['failed_skus']);
    }

    public function test_listing_that_keeps_no_stock_is_skipped_and_not_written_again(): void
    {
        Http::fake(function ($request) {
            $method = (string) ($request['method'] ?? '');
            if ($method === '/icbu/product/get') {
                return Http::response(['product' => ['subject' => 'Karaoke mic', 'productType' => 'sourcing']]);
            }
            if ($method === '/icbu/product/inventory/get') {
                return Http::response(['result' => ['data_list' => [], 'success' => true], 'code' => '0']);
            }

            return Http::response(['type' => 'ISP', 'message' => 'Inventory is invalid.', 'request_id' => 'abc']);
        });

        $row = [[
            'product_id' => '10000043398397',
            'sku_code' => 'PM 817 CH',
            'inventory' => 341,
            'shopify_qty' => 341,
        ]];

        $first = app(AlibabaApiService::class)->batchUpdateInventory($row);
        $this->assertTrue($first['success'], $first['message'] ?? '');
        $this->assertSame(0, $first['updated']);
        $this->assertSame(['PM 817 CH'], $first['unsupported_skus']);
        $this->assertSame([], $first['failed_skus']);

        // Second run: remembered, so Alibaba is not called for this product at all.
        Http::fake(fn () => Http::response(['message' => 'must not be called'], 500));
        $second = app(AlibabaApiService::class)->batchUpdateInventory($row);
        $this->assertTrue($second['success']);
        $this->assertSame(['PM 817 CH'], $second['unsupported_skus']);
        Http::assertNothingSent();
    }

    public function test_inventory_push_treats_a_200_gateway_error_body_as_a_failure(): void
    {
        Http::fake(function ($request) {
            $method = (string) ($request['method'] ?? '');
            if ($method === '/icbu/product/get') {
                return Http::response([
                    'product' => [
                        'productSku' => [
                            'skus' => [[
                                'skuCode' => '14B LED',
                                'skuId' => 10001889397471,
                                'inventoryDTOList' => [['inventory' => 10, 'storeCode' => 'US_LOCAL_01']],
                            ]],
                        ],
                    ],
                ]);
            }

            // What Alibaba really sends for a refused write: HTTP 200, no code, no result.
            return Http::response(['type' => 'ISP', 'message' => 'Inventory is invalid.', 'request_id' => 'abc']);
        });

        $result = app(AlibabaApiService::class)->batchUpdateInventory([[
            'product_id' => '160000043250883',
            'sku_code' => '14B LED',
            'inventory' => 77,
            'shopify_qty' => 77,
        ]]);

        $this->assertFalse($result['success']);
        $this->assertSame(0, $result['updated']);
        $this->assertStringContainsString('Inventory is invalid', $result['message']);
    }

    public function test_inventory_push_skips_a_sku_that_already_has_the_right_stock(): void
    {
        Http::fake(function ($request) {
            $method = (string) ($request['method'] ?? '');
            if ($method === '/icbu/product/get') {
                return Http::response([
                    'product' => [
                        'productSku' => [
                            'skus' => [[
                                'skuCode' => '14B LED',
                                'skuId' => 10001889397471,
                                'inventoryDTOList' => [['inventory' => 77, 'storeCode' => 'US_LOCAL_01']],
                            ]],
                        ],
                    ],
                ]);
            }

            return Http::response(['message' => 'unexpected '.$method], 400);
        });

        $result = app(AlibabaApiService::class)->batchUpdateInventory([[
            'product_id' => '160000043250883',
            'sku_code' => '14B LED',
            'inventory' => 77,
            'shopify_qty' => 77,
        ]]);

        $this->assertTrue($result['success'], $result['message'] ?? '');
        $this->assertSame(1, $result['updated']);
        Http::assertNotSent(fn ($request) => ($request['method'] ?? '') === '/icbu/product/edit-inventory');
    }
}