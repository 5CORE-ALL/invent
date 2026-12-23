<?php

namespace Tests\Feature;

use App\Services\AmazonSpApiService;
use App\Support\AmazonMultiBuyRule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AmazonMultiBuyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'services.amazon_sp.seller_id' => 'SELLER1',
            'services.amazon_sp.client_id' => 'cid',
            'services.amazon_sp.refresh_token' => 'rt',
            'services.amazon_sp.marketplace_id' => 'ATVPDKIKX0DER',
        ]);
    }

    public function test_show_returns_defaults(): void
    {
        $this->withoutMiddleware();

        $this->getJson('/amazon-analytics/multi-buy')
            ->assertOk()
            ->assertJsonPath('discounts.buy2', 1)
            ->assertJsonPath('discounts.buy3', 2)
            ->assertJsonPath('discounts.buy4', 3);
    }

    public function test_save_stores_the_rule_without_applying(): void
    {
        $this->withoutMiddleware();

        $this->postJson('/amazon-analytics/multi-buy', [
            'discounts' => ['buy2' => 1, 'buy3' => 2, 'buy4' => 3],
            'apply' => false,
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertSame(1.0, AmazonMultiBuyRule::load()['buy2']);
        $this->assertSame(2.0, AmazonMultiBuyRule::load()['buy3']);
        $this->assertSame(3.0, AmazonMultiBuyRule::load()['buy4']);
    }

    public function test_save_rejects_buy_two_over_max(): void
    {
        $this->withoutMiddleware();

        $this->postJson('/amazon-analytics/multi-buy', [
            'discounts' => ['buy2' => 90, 'buy3' => 2, 'buy4' => 3],
        ])->assertStatus(422);
    }

    public function test_patch_sends_percent_quantity_discount_on_b2b_offer(): void
    {
        Cache::put('amazon_spapi_access_token_data', [
            'token' => 'tok',
            'timestamp' => now(),
        ], 3600);

        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url, '/listings/2021-08-01/items/SELLER1/')) {
                if ($request->method() === 'GET') {
                    return Http::response([
                        'sku' => 'CS 04 2W',
                        'summaries' => [['marketplaceId' => 'ATVPDKIKX0DER', 'productType' => 'PRODUCT']],
                        'productTypes' => [['productType' => 'PRODUCT']],
                    ], 200);
                }

                return Http::response(['status' => 'ACCEPTED', 'submissionId' => 'sub-1'], 200);
            }

            return Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200);
        });

        $plan = AmazonMultiBuyRule::quantityDiscountPlan(['buy2' => 1, 'buy3' => 2, 'buy4' => 3]);
        $result = app(AmazonSpApiService::class)->patchQuantityDiscountPlan('CS 04 2W', $plan);

        $this->assertTrue($result['success'] ?? false);
        Http::assertSent(function ($request) {
            if ($request->method() !== 'PATCH') {
                return false;
            }
            $body = $request->data();
            $offer = $body['patches'][0]['value'][0] ?? [];

            return ($body['patches'][0]['op'] ?? '') === 'merge'
                && ! str_contains($request->url(), 'VALIDATION_PREVIEW')
                && ($offer['audience'] ?? '') === 'B2B'
                && ($offer['quantity_discount_plan'][0]['schedule'][0]['discount_type'] ?? '') === 'percent'
                && ($offer['quantity_discount_plan'][0]['schedule'][0]['levels'][0]['lower_bound'] ?? 0) === 2
                && (float) ($offer['quantity_discount_plan'][0]['schedule'][0]['levels'][0]['value'] ?? 0) === 1.0;
        });
    }

    public function test_preview_uses_validation_preview_and_applies_nothing(): void
    {
        Cache::put('amazon_spapi_access_token_data', [
            'token' => 'tok',
            'timestamp' => now(),
        ], 3600);

        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url, '/listings/2021-08-01/items/SELLER1/')) {
                if ($request->method() === 'GET') {
                    return Http::response([
                        'sku' => 'CS 04 2W',
                        'summaries' => [['marketplaceId' => 'ATVPDKIKX0DER', 'productType' => 'PRODUCT']],
                        'productTypes' => [['productType' => 'PRODUCT']],
                        'attributes' => [
                            'purchasable_offer' => [
                                [
                                    'marketplace_id' => 'ATVPDKIKX0DER',
                                    'currency' => 'USD',
                                    'audience' => 'ALL',
                                    'our_price' => [['schedule' => [['value_with_tax' => 9.99]]]],
                                ],
                                [
                                    'marketplace_id' => 'ATVPDKIKX0DER',
                                    'currency' => 'USD',
                                    'audience' => 'B2B',
                                    'our_price' => [['schedule' => [['value_with_tax' => 9.99]]]],
                                ],
                            ],
                        ],
                    ], 200);
                }

                return Http::response(['status' => 'VALID', 'submissionId' => 'preview-1'], 200);
            }

            return Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200);
        });

        $plan = AmazonMultiBuyRule::quantityDiscountPlan(['buy2' => 1, 'buy3' => 2, 'buy4' => 3]);
        $result = app(AmazonSpApiService::class)->patchQuantityDiscountPlan('CS 04 2W', $plan, true);

        $this->assertTrue($result['success'] ?? false);
        Http::assertSent(function ($request) {
            if ($request->method() !== 'PATCH' || ! str_contains($request->url(), 'mode=VALIDATION_PREVIEW')) {
                return false;
            }
            $body = $request->data();
            $offers = $body['patches'][0]['value'] ?? [];
            $b2b = null;
            foreach ($offers as $offer) {
                if (($offer['audience'] ?? '') === 'B2B') {
                    $b2b = $offer;
                }
            }

            return ($body['patches'][0]['op'] ?? '') === 'replace'
                && is_array($b2b)
                && (float) ($b2b['our_price'][0]['schedule'][0]['value_with_tax'] ?? 0) === 9.99
                && ($b2b['quantity_discount_plan'][0]['schedule'][0]['levels'][0]['lower_bound'] ?? 0) === 2;
        });
    }
}
