<?php

namespace Tests\Unit;

use App\Services\AlibabaApiService;
use App\Support\AlibabaBundleDiscountRule;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AlibabaBundleDiscountRuleTest extends TestCase
{
    public function test_ladder_tiers_are_buy_two_three_four_percent_off(): void
    {
        $tiers = AlibabaBundleDiscountRule::ladderTiers(10.00, ['buy2' => 3, 'buy3' => 6, 'buy4' => 10]);

        $this->assertSame([
            ['qty' => 1, 'price' => '10.00'],
            ['qty' => 2, 'price' => '9.70'],
            ['qty' => 3, 'price' => '9.40'],
            ['qty' => 4, 'price' => '9.00'],
        ], $tiers);
        $this->assertSame('Buy 2 get 3% off · Buy 3 get 6% off · Buy 4 get 10% off', AlibabaBundleDiscountRule::label([
            'buy2' => 3, 'buy3' => 6, 'buy4' => 10,
        ]));
    }

    public function test_validate_requires_each_tier_higher_than_the_one_before(): void
    {
        $bad = AlibabaBundleDiscountRule::validate(['buy2' => 6, 'buy3' => 3, 'buy4' => 10]);
        $this->assertFalse($bad['ok']);
        $this->assertSame('Buy 3 discount must be higher than the one before it (6%).', $bad['error']);
    }

    public function test_bundle_xml_switches_a_sku_price_listing_to_ladder(): void
    {
        $xml = app(AlibabaApiService::class)->bundleLadderXml([
            'priceType' => 'sku_price',
            'productType' => 'wholesale',
            'wholesaleTrade' => ['minOrderQuantity' => 1, 'price' => '17.89'],
            'productSku' => [
                'skus' => [[
                    'skuCode' => 'PS RB 167 BLK',
                    'skuId' => 1,
                    'bulkDiscountPrices' => [
                        ['startQuantity' => -1, 'price' => '17.89'],
                    ],
                ]],
            ],
        ], 17.89, ['buy2' => 3, 'buy3' => 6, 'buy4' => 10]);

        $this->assertNotNull($xml);
        $this->assertStringContainsString('<field id="marketPrice" type="singleCheck"><value>1</value></field>', $xml);
        $this->assertStringContainsString('<field id="quantity" type="input"><value>1</value></field><field id="price" type="input"><value>17.89</value></field>', $xml);
        $this->assertStringContainsString('<field id="quantity" type="input"><value>2</value></field><field id="price" type="input"><value>17.35</value></field>', $xml);
        $this->assertStringContainsString('<field id="quantity" type="input"><value>3</value></field><field id="price" type="input"><value>16.82</value></field>', $xml);
        $this->assertStringContainsString('<field id="quantity" type="input"><value>4</value></field><field id="price" type="input"><value>16.10</value></field>', $xml);
    }

    public function test_price_push_keeps_bundle_tiers_after_the_rule_is_saved(): void
    {
        Cache::put(AlibabaBundleDiscountRule::CACHE_KEY, AlibabaBundleDiscountRule::DEFAULTS, 60);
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

        $this->assertStringContainsString('<field id="marketPrice" type="singleCheck"><value>1</value></field>', $xml);
        $this->assertStringContainsString('<value>13.09</value>', $xml);
        $this->assertStringContainsString('<value>12.70</value>', $xml);
        Cache::forget(AlibabaBundleDiscountRule::CACHE_KEY);
    }

    public function test_price_push_stays_sku_price_until_the_rule_is_saved(): void
    {
        Cache::forget(AlibabaBundleDiscountRule::CACHE_KEY);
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

        $this->assertStringContainsString('<field id="marketPrice" type="singleCheck"><value>2</value></field>', $xml);
        $this->assertStringNotContainsString('ladderPrice', $xml);
    }

    public function test_different_sku_prices_cannot_share_one_ladder(): void
    {
        $xml = app(AlibabaApiService::class)->bundleLadderXml([
            'priceType' => 'sku_price',
            'productType' => 'wholesale',
            'productSku' => [
                'skus' => [
                    [
                        'skuCode' => 'CS 06 2W',
                        'bulkDiscountPrices' => [['startQuantity' => -1, 'price' => '11.86']],
                    ],
                    [
                        'skuCode' => 'CS 06 2W WoG',
                        'bulkDiscountPrices' => [['startQuantity' => -1, 'price' => '10.55']],
                    ],
                ],
            ],
        ], 11.86, ['buy2' => 3, 'buy3' => 6, 'buy4' => 10]);

        $this->assertNull($xml);
    }
}
