<?php

namespace Tests\Unit;

use App\Services\AlibabaApiService;
use Tests\TestCase;

class AlibabaListedPriceTest extends TestCase
{
    public function test_pull_uses_unit_price_at_minimum_order_not_the_first_bulk_tier(): void
    {
        $rows = app(AlibabaApiService::class)->extractSkuRowsFromProductInfo([
            'subject' => 'Mic stand',
            'productSku' => [
                'skus' => [
                    [
                        'skuCode' => 'MS 080 YLW',
                        'bulkDiscountPrices' => [
                            ['startQuantity' => 10, 'price' => '18.00'],
                            ['startQuantity' => 1, 'price' => '20.99'],
                        ],
                    ],
                ],
            ],
        ], '10000049298625', null);

        $this->assertCount(1, $rows);
        $this->assertSame('MS 080 YLW', $rows[0]['sku']);
        $this->assertEqualsWithDelta(20.99, $rows[0]['price'], 0.001);
    }

    public function test_flat_listing_price_with_start_quantity_minus_one_is_kept(): void
    {
        $rows = app(AlibabaApiService::class)->extractSkuRowsFromProductInfo([
            'product_sku' => [
                'skus' => [
                    'sku_definition' => [
                        [
                            'sku_code' => 'CAPO RED 4Pk',
                            'bulk_discount_prices' => [
                                ['start_quantity' => -1, 'price' => '3.62'],
                            ],
                        ],
                    ],
                ],
            ],
        ], '10000043326840', null);

        $this->assertCount(1, $rows);
        $this->assertSame('CAPO RED 4Pk', $rows[0]['sku']);
        $this->assertEqualsWithDelta(3.62, $rows[0]['price'], 0.001);
    }

    public function test_custom_material_attribute_is_sent_as_the_system_material_attribute(): void
    {
        $xml = app(AlibabaApiService::class)->listedPriceUpdateXml([
            'productType' => 'wholesale',
            'priceType' => 'sku_price',
            'productSku' => [
                'skuAttributes' => [[
                    'attributeId' => -10001,
                    'attributeName' => 'Material',
                    'values' => [['valueId' => -101, 'systemValueName' => 'Aluminum']],
                ]],
                'skus' => [[
                    'skuCode' => 'GSS AL BLU',
                    'skuId' => 10001757419204,
                    'attr2Value' => ['-10001' => -101],
                    'bulkDiscountPrices' => [['startQuantity' => -1, 'price' => '6.37']],
                ]],
            ],
        ], 13.12, 'GSS AL BLU');

        $this->assertStringContainsString('propId="191284014"', $xml);
        $this->assertStringContainsString('<field id="p-191284014" name="Material" type="multiCheck">', $xml);
        $this->assertStringNotContainsString('-10001', $xml);
    }

    public function test_range_price_push_sets_sku_price_not_the_fob_range(): void
    {
        $xml = app(AlibabaApiService::class)->listedPriceUpdateXml([
            'priceType' => 'fob_price',
            'productType' => 'sourcing',
            'sourcingTrade' => [
                'fobCurrency' => 'USD',
                'fobMinPrice' => '8.23',
                'fobMaxPrice' => '8.23',
                'minOrderQuantity' => '1.0',
            ],
            'productSku' => [
                'skuAttributes' => [[
                    'attributeId' => -10001,
                    'attributeName' => 'Color',
                    'values' => [[
                        'valueId' => -101,
                        'systemValueName' => 'Black',
                    ]],
                ]],
                'skus' => [[
                    'skuCode' => 'WF 10140 4OHM 2PCS',
                    'skuId' => 10002038751958,
                    'attr2Value' => ['-10001' => -101],
                    'inventoryDTOList' => [[
                        'inventory' => 99,
                        'storeCode' => 'US_LOCAL_01',
                    ]],
                    'bulkDiscountPrices' => [
                        ['startQuantity' => -1, 'price' => '23.49'],
                    ],
                ]],
            ],
        ], 21.85, 'WF 10140 4OHM 2PCS');

        $this->assertStringContainsString('<field id="scPrice" type="singleCheck"><value>3</value></field>', $xml);
        $this->assertStringContainsString('<field id="p-191288010" name="Color" type="multiCheck"><values><value inputValue="Black">-101</value></values></field>', $xml);
        $this->assertStringContainsString('<field id="skuId" type="input"><value>10002038751958</value></field>', $xml);
        $this->assertStringContainsString('<field id="price" type="input"><value>21.85</value></field>', $xml);
        $this->assertStringContainsString('<field id="skuOuterId" type="input"><value>WF 10140 4OHM 2PCS</value></field>', $xml);
        $this->assertStringContainsString('propId="191288010"', $xml);
        $this->assertStringContainsString('warehouseCode="US_LOCAL_01"', $xml);
        $this->assertStringNotContainsString('range_min', $xml);
        $this->assertStringNotContainsString('range_max', $xml);
    }

    public function test_ladder_price_push_changes_only_the_minimum_order_tier(): void
    {
        $xml = app(AlibabaApiService::class)->listedPriceUpdateXml([
            'priceType' => 'ladder_price',
            'productType' => 'sourcing',
            'productSku' => [
                'skus' => [[
                    'skuCode' => 'MS 080 YLW',
                    'bulkDiscountPrices' => [
                        ['startQuantity' => 10, 'price' => '18.00'],
                        ['startQuantity' => 1, 'price' => '20.99'],
                    ],
                ]],
            ],
        ], 21.5, 'MS 080 YLW');

        $this->assertStringContainsString('<field id="scPrice" type="singleCheck"><value>1</value></field>', $xml);
        $this->assertStringContainsString('<field id="ladderPrice_0" type="complex"><complex-value><field id="quantity" type="input"><value>1</value></field><field id="price" type="input"><value>21.50</value></field>', $xml);
        $this->assertStringContainsString('<field id="ladderPrice_1" type="complex"><complex-value><field id="quantity" type="input"><value>10</value></field><field id="price" type="input"><value>18.00</value></field>', $xml);
    }

    public function test_sku_price_push_sets_the_single_sku_price(): void
    {
        $xml = app(AlibabaApiService::class)->listedPriceUpdateXml([
            'priceType' => 'sku_price',
            'productType' => 'wholesale',
            'productSku' => [
                'skus' => [[
                    'skuCode' => 'CS 06 2W',
                    'skuId' => 10001889397471,
                    'bulkDiscountPrices' => [
                        ['startQuantity' => -1, 'price' => '11.86'],
                    ],
                ]],
            ],
        ], 13.09, 'CS 06 2W');

        // Order products: marketPrice 1 = ladder, 2 = SKU price (3 is rejected: "input value not in expected range").
        $this->assertStringContainsString('<field id="marketPrice" type="singleCheck"><value>2</value></field>', $xml);
        $this->assertStringContainsString('<field id="skuId" type="input"><value>10001889397471</value></field>', $xml);
        $this->assertStringContainsString('<field id="price" type="input"><value>13.09</value></field>', $xml);
    }

    public function test_sku_price_push_keeps_the_other_sku_price(): void
    {
        $xml = app(AlibabaApiService::class)->listedPriceUpdateXml([
            'priceType' => 'sku_price',
            'productType' => 'wholesale',
            'productSku' => [
                'skus' => [
                    [
                        'skuCode' => 'CS 06 2W',
                        'skuId' => 11,
                        'bulkDiscountPrices' => [
                            ['startQuantity' => -1, 'price' => '11.86'],
                        ],
                    ],
                    [
                        'skuCode' => 'CS 06 2W WoG',
                        'skuId' => 22,
                        'bulkDiscountPrices' => [
                            ['startQuantity' => -1, 'price' => '10.55'],
                        ],
                    ],
                ],
            ],
        ], 13.09, 'CS 06 2W');

        $this->assertStringContainsString('<field id="skuId" type="input"><value>11</value></field><field id="price" type="input"><value>13.09</value></field>', $xml);
        $this->assertStringContainsString('<field id="skuId" type="input"><value>22</value></field><field id="price" type="input"><value>10.55</value></field>', $xml);
    }

    public function test_sku_price_without_a_sku_id_is_not_sent(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(AlibabaApiService::class)->listedPriceUpdateXml([
            'priceType' => 'sku_price',
            'productType' => 'wholesale',
        ], 12);
    }

    public function test_sku_price_push_matches_a_piece_count_suffix_and_keeps_the_sibling(): void
    {
        $xml = app(AlibabaApiService::class)->listedPriceUpdateXml([
            'priceType' => 'sku_price',
            'productType' => 'wholesale',
            'productSku' => [
                'skus' => [
                    [
                        'skuCode' => 'MS 080 YLW',
                        'skuId' => 11,
                        'bulkDiscountPrices' => [
                            ['startQuantity' => 1, 'price' => '20.99'],
                        ],
                    ],
                    [
                        'skuCode' => 'MS 080 RED',
                        'skuId' => 22,
                        'skuPrice' => '18.40',
                    ],
                ],
            ],
        ], 22.5, 'MS 080 YLW 2PCS');

        $this->assertStringContainsString('<field id="skuId" type="input"><value>11</value></field><field id="price" type="input"><value>22.50</value></field>', $xml);
        $this->assertStringContainsString('<field id="skuId" type="input"><value>22</value></field><field id="price" type="input"><value>18.40</value></field>', $xml);
    }

    public function test_sku_price_push_matches_spacing_in_the_piece_count(): void
    {
        $xml = app(AlibabaApiService::class)->listedPriceUpdateXml([
            'priceType' => 'skuPrice',
            'productType' => 'wholesale',
            'productSku' => [
                'skus' => [
                    [
                        'skuCode' => 'CAPO RED 4 PCS',
                        'skuId' => 31,
                        'bulkDiscountPrices' => [
                            ['startQuantity' => -1, 'price' => '3.62'],
                        ],
                    ],
                    [
                        'skuCode' => 'CAPO BLK 4PCS',
                        'skuId' => 32,
                        'bulkDiscountPrices' => [
                            ['startQuantity' => -1, 'price' => '3.10'],
                        ],
                    ],
                ],
            ],
        ], 4.25, 'CAPO RED 4PCS');

        $this->assertStringContainsString('<field id="skuId" type="input"><value>31</value></field><field id="price" type="input"><value>4.25</value></field>', $xml);
        $this->assertStringContainsString('<field id="skuId" type="input"><value>32</value></field><field id="price" type="input"><value>3.10</value></field>', $xml);
    }

    public function test_sku_price_push_skips_a_sibling_that_has_no_sku_id(): void
    {
        $xml = app(AlibabaApiService::class)->listedPriceUpdateXml([
            'priceType' => 'sku_price',
            'productType' => 'wholesale',
            'productSku' => [
                'skus' => [
                    [
                        'skuCode' => 'CS 06 2W',
                        'skuId' => 11,
                        'bulkDiscountPrices' => [
                            ['startQuantity' => -1, 'price' => '11.86'],
                        ],
                    ],
                    [
                        'skuCode' => 'PLACEHOLDER',
                    ],
                ],
            ],
        ], 13.09, 'CS 06 2W');

        $this->assertStringContainsString('<field id="skuId" type="input"><value>11</value></field><field id="price" type="input"><value>13.09</value></field>', $xml);
        $this->assertStringNotContainsString('PLACEHOLDER', $xml);
    }

    public function test_every_listing_on_a_product_is_kept_with_its_price(): void
    {
        $rows = app(AlibabaApiService::class)->analyticsRowsFromProduct([
            'display' => 'Y',
            'status' => 'approved',
            'sourcingTrade' => [
                'fobMinPrice' => '19.00',
            ],
            'productSku' => [
                'skus' => [
                    [
                        'skuCode' => 'MS 080 YLW',
                        'bulkDiscountPrices' => [
                            ['startQuantity' => 1, 'price' => '20.99'],
                        ],
                    ],
                    [
                        'skuCode' => 'MS 080 RED',
                        'bulkDiscountPrices' => [
                            ['startQuantity' => 1, 'price' => '18.40'],
                        ],
                    ],
                    [
                        'skuCode' => 'MS 080 BLK',
                    ],
                ],
            ],
        ], '10000049298625');

        $this->assertSame(['MS 080 YLW', 'MS 080 RED', 'MS 080 BLK'], array_column($rows, 'sku'));
        $this->assertEqualsWithDelta(20.99, $rows[0]['sku_price'], 0.001);
        $this->assertEqualsWithDelta(18.40, $rows[1]['sku_price'], 0.001);
        $this->assertEqualsWithDelta(19.00, $rows[2]['sku_price'], 0.001);
        $this->assertSame('Active', $rows[0]['status']);
    }

    public function test_fob_listing_without_skus_is_pushed_as_one_fob_price(): void
    {
        $xml = app(AlibabaApiService::class)->listedPriceUpdateXml([
            'priceType' => 'fob_price',
            'productType' => 'sourcing',
            'sourcingTrade' => [
                'fobCurrency' => 'USD',
                'fobMinPrice' => '8.30',
                'fobMaxPrice' => '8.30',
                'minOrderQuantity' => '1.0',
            ],
            'attributes' => [
                ['attributeName' => 'Model Number', 'valueName' => 'CS 04 2W'],
            ],
        ], 8.30, 'CS 04 2W');

        $this->assertStringContainsString('<field id="range_min" type="input"><value>8.30</value></field>', $xml);
        $this->assertStringContainsString('<field id="range_max" type="input"><value>8.30</value></field>', $xml);
        $this->assertStringNotContainsString('ladderPrice', $xml);

        $afterLadder = app(AlibabaApiService::class)->listedPriceUpdateXml([
            'priceType' => 'ladder_price',
            'productType' => 'sourcing',
            'sourcingTrade' => [
                'fobCurrency' => 'USD',
                'fobMinPrice' => '17.38',
                'fobMaxPrice' => '19.31',
                'minOrderQuantity' => '1',
            ],
            'productSku' => [
                'skus' => [[
                    'skuId' => -1,
                    'bulkDiscountPrices' => [
                        ['startQuantity' => 1, 'price' => '19.31'],
                        ['startQuantity' => 4, 'price' => '17.38'],
                    ],
                ]],
            ],
        ], 19.31, 'CS 06 2W 2PAIR');
        $this->assertStringContainsString('<field id="range_min" type="input"><value>19.31</value></field>', $afterLadder);
        $this->assertStringNotContainsString('ladderPrice', $afterLadder);
    }

    public function test_fob_listing_without_a_sku_code_uses_the_model_number_and_fob_price(): void
    {
        $rows = app(AlibabaApiService::class)->analyticsRowsFromProduct([
            'display' => 'Y',
            'status' => 'approved',
            'subject' => '5Core Coaxial Door Car Speakers Model CS 04 2W',
            'priceType' => 'fob_price',
            'productType' => 'sourcing',
            'sourcingTrade' => [
                'fobMinPrice' => '8.30',
            ],
            'attributes' => [
                ['attributeName' => 'Brand Name', 'valueName' => '5 Core'],
                ['attributeName' => 'Model Number', 'valueName' => 'CS 04 2W'],
            ],
        ], '10000043423984');

        $this->assertCount(1, $rows);
        $this->assertSame('CS 04 2W', $rows[0]['sku']);
        $this->assertEqualsWithDelta(8.30, $rows[0]['sku_price'], 0.001);
        $this->assertSame('10000043423984', $rows[0]['product_id']);

        $range = app(AlibabaApiService::class)->analyticsRowsFromProduct([
            'display' => 'Y',
            'status' => 'approved',
            'subject' => '5Core Coaxial Door Car Speakers Model CS 04 2W',
            'sourcingTrade' => [
                'fobMinPrice' => '7.47',
                'fobMaxPrice' => '8.30',
            ],
            'attributes' => [
                ['attributeName' => 'Model Number', 'valueName' => 'CS 04 2W'],
            ],
        ], '10000043423984');
        $this->assertEqualsWithDelta(8.30, $range[0]['sku_price'], 0.001);
    }

    public function test_fob_listing_keeps_the_model_number_when_the_title_has_a_pack_size(): void
    {
        $rows = app(AlibabaApiService::class)->analyticsRowsFromProduct([
            'display' => 'Y',
            'status' => 'approved',
            'subject' => '5 Core Durable Polished Electric Guitar Strings Steel 6 Pcs Set Pack',
            'sourcingTrade' => [
                'fobMinPrice' => '1.09',
            ],
            'attributes' => [
                ['attributeName' => 'Model Number', 'valueName' => 'GS EL'],
            ],
        ], '10000043390518');

        $this->assertCount(1, $rows);
        $this->assertSame('GS EL', $rows[0]['sku']);
        $this->assertEqualsWithDelta(1.09, $rows[0]['sku_price'], 0.001);
    }

    public function test_fob_listing_ignores_a_placeholder_model_number(): void
    {
        $rows = app(AlibabaApiService::class)->analyticsRowsFromProduct([
            'subject' => 'Cat 6 Ethernet Cable',
            'sourcingTrade' => [
                'fobMinPrice' => '4.10',
            ],
            'attributes' => [
                ['attributeName' => 'Model Number', 'valueName' => 'NA'],
            ],
        ], '10000054777178');

        $this->assertSame([], $rows);
    }

    public function test_pull_reads_the_model_number_sku_on_a_fob_listing(): void
    {
        $rows = app(AlibabaApiService::class)->extractSkuRowsFromProductInfo([
            'subject' => '5 Core WX-82 Wireless Karaoke Singing Mic',
            'priceType' => 'fob_price',
            'productType' => 'sourcing',
            'sourcingTrade' => [
                'fobMinPrice' => '25.44',
            ],
            'attributes' => [
                ['attributeName' => 'Model Number', 'valueName' => 'WX-82'],
            ],
        ], '10000043395393');

        $this->assertCount(1, $rows);
        $this->assertSame('WX-82', $rows[0]['sku']);
        $this->assertEqualsWithDelta(25.44, $rows[0]['price'], 0.001);
    }

    public function test_pull_reads_the_unit_price_after_a_ladder_write_on_a_fob_listing(): void
    {
        $product = [
            'subject' => '5 Core Durable Polished Electric Guitar Strings Steel 6 Pcs Set Pack',
            'priceType' => 'ladder_price',
            'productType' => 'sourcing',
            'wholesaleTrade' => [
                'price' => '0.98',
                'minOrderQuantity' => 1,
            ],
            'productSku' => [
                'skus' => [[
                    'skuId' => -1,
                    'bulkDiscountPrices' => [
                        ['startQuantity' => 1, 'price' => '1.09'],
                        ['startQuantity' => 2, 'price' => '1.06'],
                        ['startQuantity' => 3, 'price' => '1.02'],
                        ['startQuantity' => 4, 'price' => '0.98'],
                    ],
                ]],
            ],
            'attributes' => [
                ['attributeName' => 'Model Number', 'valueName' => 'GS EL'],
            ],
        ];

        $rows = app(AlibabaApiService::class)->extractSkuRowsFromProductInfo($product, '10000043390518');
        $this->assertCount(1, $rows);
        $this->assertSame('GS EL', $rows[0]['sku']);
        $this->assertEqualsWithDelta(1.09, $rows[0]['price'], 0.001);

        $analytics = app(AlibabaApiService::class)->analyticsRowsFromProduct($product, '10000043390518');
        $this->assertCount(1, $analytics);
        $this->assertEqualsWithDelta(1.09, $analytics[0]['sku_price'], 0.001);

        $fobWins = [
            'subject' => '5Core 6.5 Inch Car Speakers',
            'priceType' => 'ladder_price',
            'productType' => 'sourcing',
            'sourcingTrade' => [
                'fobMinPrice' => '11.42',
                'fobMaxPrice' => '11.42',
            ],
            'productSku' => [
                'skus' => [[
                    'skuId' => -1,
                    'bulkDiscountPrices' => [
                        ['startQuantity' => 1, 'price' => '23.45'],
                    ],
                ]],
            ],
            'attributes' => [
                ['attributeName' => 'Model Number', 'valueName' => 'HW 405 BLK 2PCS'],
            ],
        ];
        $fobRows = app(AlibabaApiService::class)->extractSkuRowsFromProductInfo($fobWins, '11000038208723');
        $this->assertEqualsWithDelta(11.42, $fobRows[0]['price'], 0.001);
        $fobAnalytics = app(AlibabaApiService::class)->analyticsRowsFromProduct($fobWins, '11000038208723');
        $this->assertEqualsWithDelta(11.42, $fobAnalytics[0]['sku_price'], 0.001);
    }
}
