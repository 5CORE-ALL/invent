<?php

namespace Tests\Feature;

use App\Support\Business5CoreVolumePricingRule;
use App\Support\EbayVolumePricingRule;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class Business5CoreVolumePricingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_rule_returns_ebay_style_slabs(): void
    {
        $this->withoutMiddleware();

        $this->getJson('/business-5core-volume-pricing/rule')
            ->assertOk()
            ->assertJsonPath('rules.enabled', true)
            ->assertJsonStructure(['rules' => ['weight', 'dil', 'npft']]);
    }

    public function test_save_stores_the_slabs_without_applying(): void
    {
        $this->withoutMiddleware();
        $rules = EbayVolumePricingRule::defaults();
        $rules['enabled'] = true;
        $rules['weight'][0]['buy2'] = 5;
        $rules['weight'][0]['buy3'] = 10;
        $rules['weight'][0]['buy4'] = 15;

        $this->postJson('/business-5core-volume-pricing/rule', [
            'rules' => $rules,
            'apply' => false,
        ])->assertOk()->assertJsonPath('success', true);

        $saved = Business5CoreVolumePricingRule::loadRules();
        $this->assertTrue($saved['enabled']);
        $this->assertSame(5.0, (float) $saved['weight'][0]['buy2']);
        $this->assertSame(10.0, (float) $saved['weight'][0]['buy3']);
        $this->assertSame(15.0, (float) $saved['weight'][0]['buy4']);
    }

    public function test_sku_discount_adds_weight_and_dil_slabs(): void
    {
        $rules = EbayVolumePricingRule::merge([
            'enabled' => true,
            'weight' => [
                ['min' => 2.01, 'max' => 3, 'buy2' => 2, 'buy3' => 4, 'buy4' => 7],
            ],
            'dil' => [
                ['min' => 0, 'max' => 0, 'buy2' => 5, 'buy3' => 10, 'buy4' => 15],
            ],
            'npft' => [
                ['min' => -999, 'max' => 999, 'buy2' => 0, 'buy3' => 0, 'buy4' => 0],
            ],
        ]);
        $hit = Business5CoreVolumePricingRule::discountsForRow([
            'INV' => 10,
            'L30' => 0,
            'wt_act' => 2.4,
            'STANDARD_PRICE' => 20,
            'lp' => 5,
            'ship' => 2,
        ], $rules);

        $this->assertSame(7.0, $hit['buy2']);
        $this->assertSame(14.0, $hit['buy3']);
        $this->assertSame(22.0, $hit['buy4']);
        $tiers = Business5CoreVolumePricingRule::tiers(10.00, $hit);
        $this->assertSame('9.30', $tiers[1]['price']);
        $this->assertSame('8.60', $tiers[2]['price']);
        $this->assertSame('7.80', $tiers[3]['price']);
    }
}
