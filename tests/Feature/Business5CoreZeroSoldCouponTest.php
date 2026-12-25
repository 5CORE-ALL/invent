<?php

namespace Tests\Feature;

use App\Services\Business5CoreZeroSoldCouponApplyService;
use App\Support\Business5CoreZeroSoldCoupon;
use App\Support\EbayDilCoupon;
use Tests\TestCase;

class Business5CoreZeroSoldCouponTest extends TestCase
{
    public function test_percent_for_zero_sold_slab_matches_ebay(): void
    {
        $slabs = EbayDilCoupon::defaults();
        $this->assertSame(5, EbayDilCoupon::percentFor(0, 10, $slabs));
        $this->assertSame(0, EbayDilCoupon::percentFor(2, 10, $slabs));
        $this->assertSame(0, EbayDilCoupon::percentFor(0, 0, $slabs));
    }

    public function test_five_percent_coupon_code_is_save05off(): void
    {
        $this->assertSame('SAVE05OFF', EbayDilCoupon::zeroSoldCode(5));
        $cfg = [
            'enabled' => true,
            'slabs' => [['min' => 0.0, 'max' => 0.0, 'pct' => 5]],
            'scope' => 'all',
            'selected_skus' => [],
        ];
        $this->assertSame('SAVE05OFF', app(Business5CoreZeroSoldCouponApplyService::class)->codeForSku('CS 04 2W', 0, 10, $cfg));
        $this->assertSame('', app(Business5CoreZeroSoldCouponApplyService::class)->codeForSku('CS 04 2W', 2, 10, $cfg));
    }

    public function test_coupon_endpoint_loads(): void
    {
        $this->withoutMiddleware();

        $this->getJson('/business-5core-zero-sold-coupon')
            ->assertOk()
            ->assertJsonPath('channel', 'business5core')
            ->assertJsonStructure(['coupon_code', 'codes', 'slabs']);
    }

    public function test_plan_is_empty_while_coupon_is_off(): void
    {
        $plan = app(Business5CoreZeroSoldCouponApplyService::class)->plan([
            'enabled' => false,
            'slabs' => EbayDilCoupon::defaults(),
            'scope' => 'all',
            'selected_skus' => [],
        ]);
        $this->assertSame([], $plan['wanted']);
    }

    public function test_product_coupon_box_shows_save05off_price(): void
    {
        $html = app(Business5CoreZeroSoldCouponApplyService::class)->couponBoxHtml(1005, 'SAVE05OFF', 5, 7.39);
        $this->assertStringContainsString('5% off coupon: $7.39 with code SAVE05OFF', $html);
        $this->assertStringContainsString('Apply coupon', $html);
        $this->assertStringContainsString('Quantity 1 only. Not valid with volume pricing.', $html);
        $this->assertStringContainsString('Coupon cannot be used with volume pricing.', $html);
        $this->assertStringNotContainsString('</script', strtolower($html));
    }

    public function test_cart_guard_blocks_coupon_when_volume_quantity_is_used(): void
    {
        $html = app(Business5CoreZeroSoldCouponApplyService::class)->cartGuardHtml();
        $this->assertStringContainsString('Coupon cannot be used with volume pricing.', $html);
        $this->assertStringContainsString('/cart/coupon', $html);
        $this->assertStringContainsString('qty || 0) >= 2', $html);
    }
}
