<?php

namespace Tests\Unit;

use App\Services\AmazonBasketPromoService;
use App\Services\AmazonSpApiService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AmazonBasketPromoServiceTest extends TestCase
{
    public function test_summarize_buy_two_percent_off_with_extra_tier(): void
    {
        $summary = AmazonBasketPromoService::summarizePromotion([
            'promotionId' => 'abc',
            'promotionTitle' => 'Special Offer 2% off on any 2',
            'status' => 'EXPIRED',
            'promotionType' => 'BASKET_BUILDING',
            'schedule' => [
                'startDate' => '2025-03-01T00:00:00+00:00',
                'endDate' => '2025-03-04T21:04:00+00:00',
            ],
            'selection' => [
                'selectionId' => 'sel-1',
                'revisionId' => 1,
                'type' => 'ITEMS',
            ],
            'purchaseRequirements' => [
                'condition' => [
                    'quantityThreshold' => [
                        'type' => 'AT_LEAST',
                        'quantity' => 2,
                    ],
                ],
            ],
            'benefit' => [
                'discount' => [
                    'type' => 'PERCENTAGE_OFF',
                    'percentOff' => 5,
                ],
                'additionalTiers' => [
                    [
                        'purchaseCondition' => [
                            'quantityThreshold' => [
                                'type' => 'AT_LEAST',
                                'quantity' => 3,
                            ],
                        ],
                        'discount' => [
                            'type' => 'PERCENTAGE_OFF',
                            'percentOff' => 8,
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertSame('abc', $summary['promotion_id']);
        $this->assertSame(2, $summary['buy_qty']);
        $this->assertSame(5.0, $summary['percent_off']);
        $this->assertSame('5% off', $summary['discount']);
        $this->assertSame('Buy 2 get 5% off · Buy 3 get 8% off', $summary['tiers_label']);
        $this->assertSame('sel-1', $summary['selection_id']);
    }

    public function test_check_sku_lists_running_promos_for_that_sku(): void
    {
        config([
            'services.amazon_sp.client_id' => 'cid',
            'services.amazon_sp.refresh_token' => 'rt',
            'services.amazon_sp.marketplace_id' => 'ATVPDKIKX0DER',
        ]);
        $this->mock(AmazonSpApiService::class, function ($mock) {
            $mock->shouldReceive('getAccessToken')->andReturn('tok');
        });
        Http::fake([
            '*promotions/2025-12-01/promotions*' => Http::response([
                'promotions' => [
                    [
                        'promotionId' => 'old',
                        'promotionTitle' => 'Old coupon',
                        'status' => 'EXPIRED',
                        'promotionType' => 'COUPON',
                        'schedule' => ['startDate' => '2026-01-01T00:00:00+00:00', 'endDate' => '2026-01-10T00:00:00+00:00'],
                        'benefit' => ['discount' => ['type' => 'PERCENTAGE_OFF', 'percentOff' => 5]],
                    ],
                    [
                        'promotionId' => 'live',
                        'promotionTitle' => 'Buy 2 save',
                        'status' => 'RUNNING',
                        'promotionType' => 'BASKET_BUILDING',
                        'schedule' => ['startDate' => '2026-12-01T00:00:00+00:00', 'endDate' => '2026-12-31T00:00:00+00:00'],
                        'purchaseRequirements' => ['condition' => ['quantityThreshold' => ['type' => 'AT_LEAST', 'quantity' => 2]]],
                        'benefit' => ['discount' => ['type' => 'PERCENTAGE_OFF', 'percentOff' => 7]],
                    ],
                ],
            ], 200),
        ]);

        $result = app(AmazonBasketPromoService::class)->checkSku('CS 04 2W');

        $this->assertTrue($result['ok']);
        $this->assertCount(2, $result['promotions']);
        $this->assertSame('live', $result['promotions'][0]['promotion_id']);
        $this->assertCount(1, $result['active']);
        $this->assertSame('Buy 2 get 7% off', $result['active'][0]['tiers_label']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'skus=CS%2004%202W')
            || str_contains($request->url(), 'skus=CS+04+2W'));
    }

    public function test_check_sku_requires_a_sku(): void
    {
        $result = app(AmazonBasketPromoService::class)->checkSku('   ');

        $this->assertFalse($result['ok']);
        $this->assertSame('Enter a SKU.', $result['error']);
    }

    public function test_sku_key_matches_amazon_analytics_lookup(): void
    {
        $this->assertSame(
            AmazonBasketPromoService::skuKey('DP 200 1 Pcs'),
            AmazonBasketPromoService::skuKey('DP200 1Pcs')
        );
    }
}
