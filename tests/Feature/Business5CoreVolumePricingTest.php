<?php

namespace Tests\Feature;

use App\Support\Business5CoreVolumePricingRule;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class Business5CoreVolumePricingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_rule_returns_defaults(): void
    {
        $this->withoutMiddleware();

        $this->getJson('/business-5core-volume-pricing/rule')
            ->assertOk()
            ->assertJsonPath('discounts.buy2', 3)
            ->assertJsonPath('discounts.buy3', 6)
            ->assertJsonPath('discounts.buy4', 10);
    }

    public function test_save_stores_the_rule_without_applying(): void
    {
        $this->withoutMiddleware();

        $this->postJson('/business-5core-volume-pricing/rule', [
            'discounts' => ['buy2' => 3, 'buy3' => 6, 'buy4' => 10],
            'apply' => false,
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertSame(3.0, Business5CoreVolumePricingRule::load()['buy2']);
        $this->assertSame(6.0, Business5CoreVolumePricingRule::load()['buy3']);
        $this->assertSame(10.0, Business5CoreVolumePricingRule::load()['buy4']);
    }

    public function test_save_rejects_a_lower_later_tier(): void
    {
        $this->withoutMiddleware();

        $this->postJson('/business-5core-volume-pricing/rule', [
            'discounts' => ['buy2' => 6, 'buy3' => 3, 'buy4' => 10],
        ])->assertStatus(422);
    }
}
