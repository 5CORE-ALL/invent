<?php

namespace Tests\Unit;

use App\Support\Business5CoreVolumePricingRule;
use Tests\TestCase;

class Business5CoreVolumePricingRuleTest extends TestCase
{
    public function test_tiers_are_buy_two_three_four_percent_off(): void
    {
        $tiers = Business5CoreVolumePricingRule::tiers(10.00, ['buy2' => 3, 'buy3' => 6, 'buy4' => 10]);

        $this->assertSame([
            ['qty' => 1, 'percent' => 0.0, 'price' => '10.00'],
            ['qty' => 2, 'percent' => 3.0, 'price' => '9.70'],
            ['qty' => 3, 'percent' => 6.0, 'price' => '9.40'],
            ['qty' => 4, 'percent' => 10.0, 'price' => '9.00'],
        ], $tiers);
        $this->assertSame('Buy 2 get 3% off · Buy 3 get 6% off · Buy 4 get 10% off', Business5CoreVolumePricingRule::label([
            'buy2' => 3, 'buy3' => 6, 'buy4' => 10,
        ]));
    }

    public function test_validate_requires_each_tier_higher_than_the_one_before(): void
    {
        $bad = Business5CoreVolumePricingRule::validate(['buy2' => 6, 'buy3' => 3, 'buy4' => 10]);
        $this->assertFalse($bad['ok']);
        $this->assertSame('Buy 3 discount must be higher than the one before it (6%).', $bad['error']);
    }
}
