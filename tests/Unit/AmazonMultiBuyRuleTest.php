<?php

namespace Tests\Unit;

use App\Support\AmazonMultiBuyRule;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AmazonMultiBuyRuleTest extends TestCase
{
    public function test_quantity_discount_plan_is_buy_two_three_four_percent_off(): void
    {
        $plan = AmazonMultiBuyRule::quantityDiscountPlan(['buy2' => 1, 'buy3' => 2, 'buy4' => 3]);

        $this->assertSame('percent', $plan[0]['schedule'][0]['discount_type']);
        $this->assertSame([
            ['lower_bound' => 2, 'value' => 1.0],
            ['lower_bound' => 3, 'value' => 2.0],
            ['lower_bound' => 4, 'value' => 3.0],
        ], $plan[0]['schedule'][0]['levels']);
        $this->assertSame('Buy 2 get 1% off · Buy 3 get 2% off · Buy 4 get 3% off', AmazonMultiBuyRule::label([
            'buy2' => 1, 'buy3' => 2, 'buy4' => 3,
        ]));
    }

    public function test_zero_buy_two_means_no_plan(): void
    {
        $this->assertNull(AmazonMultiBuyRule::quantityDiscountPlan(['buy2' => 0, 'buy3' => 2, 'buy4' => 3]));
    }

    public function test_validate_rejects_a_lower_later_tier(): void
    {
        $bad = AmazonMultiBuyRule::validate(['buy2' => 5, 'buy3' => 2, 'buy4' => 3]);
        $this->assertFalse($bad['ok']);
        $this->assertSame('Buy 3 must be at least Buy 2.', $bad['error']);
    }

    public function test_attach_to_offer_keeps_price_fields(): void
    {
        Cache::put(AmazonMultiBuyRule::CACHE_KEY, AmazonMultiBuyRule::DEFAULTS, 60);
        $offer = AmazonMultiBuyRule::attachToOffer([
            'audience' => 'B2B',
            'our_price' => [['schedule' => [['value_with_tax' => 9.99]]]],
        ]);

        $this->assertSame(9.99, $offer['our_price'][0]['schedule'][0]['value_with_tax']);
        $this->assertSame(2, $offer['quantity_discount_plan'][0]['schedule'][0]['levels'][0]['lower_bound']);
    }

    public function test_price_push_does_not_add_multi_buy_until_the_rule_is_saved(): void
    {
        Cache::forget(AmazonMultiBuyRule::CACHE_KEY);
        $offer = AmazonMultiBuyRule::attachToOffer([
            'audience' => 'B2B',
            'our_price' => [['schedule' => [['value_with_tax' => 9.99]]]],
        ]);

        $this->assertArrayNotHasKey('quantity_discount_plan', $offer);
    }
}
