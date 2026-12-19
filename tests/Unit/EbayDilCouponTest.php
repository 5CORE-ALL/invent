<?php

namespace Tests\Unit;

use App\Support\EbayDilCoupon;
use PHPUnit\Framework\TestCase;

class EbayDilCouponTest extends TestCase
{
    public function test_zero_ov_l30_uses_the_zero_slab_and_inventory_zero_is_off(): void
    {
        $slabs = EbayDilCoupon::defaults();
        $slabs[0]['pct'] = 5;
        $slabs[1]['pct'] = 10;

        $this->assertSame(5, EbayDilCoupon::percentFor(0, 20, $slabs));
        $this->assertSame(0, EbayDilCoupon::percentFor(0, 0, $slabs));
        $this->assertSame(0, EbayDilCoupon::percentFor(4, 0, $slabs));
    }

    public function test_a_sale_that_is_not_zero_leaves_the_zero_slab(): void
    {
        $slabs = EbayDilCoupon::defaults();
        $slabs[0]['pct'] = 5;
        $slabs[1]['pct'] = 8;

        $this->assertSame(8, EbayDilCoupon::percentFor(1, 10000, $slabs));
        $this->assertSame(8, EbayDilCoupon::percentFor(1, 10, $slabs));
    }

    public function test_a_shared_boundary_stays_on_the_earlier_slab(): void
    {
        $slabs = EbayDilCoupon::defaults();
        $slabs[1]['pct'] = 8;
        $slabs[2]['pct'] = 12;

        $this->assertSame(8, EbayDilCoupon::percentFor(10, 100, $slabs));
        $this->assertSame(12, EbayDilCoupon::percentFor(10.01, 100, $slabs));
        $this->assertSame(12, EbayDilCoupon::percentFor(25, 100, $slabs));
    }

    public function test_percents_outside_five_to_eighty_are_off(): void
    {
        $this->assertSame(0, EbayDilCoupon::couponPercent(0));
        $this->assertSame(0, EbayDilCoupon::couponPercent(4));
        $this->assertSame(5, EbayDilCoupon::couponPercent(5));
        $this->assertSame(8, EbayDilCoupon::couponPercent(7.6));
        $this->assertSame(0, EbayDilCoupon::couponPercent(81));
    }

    public function test_legacy_percent_lands_on_the_zero_slab(): void
    {
        $slabs = EbayDilCoupon::fromLegacy(12);

        $this->assertSame(12, $slabs[0]['pct']);
        $this->assertSame(0, $slabs[1]['pct']);
        $this->assertSame(12, EbayDilCoupon::percentFor(0, 8, $slabs));
        $this->assertSame(0, EbayDilCoupon::percentFor(3, 10, $slabs));
    }

    public function test_normalize_drops_bad_rows_and_clamps_percent(): void
    {
        $slabs = EbayDilCoupon::normalize([
            ['min' => 25, 'max' => 10, 'pct' => 15],
            ['min' => 'nope', 'max' => 1, 'pct' => 5],
            ['min' => 0, 'max' => 0, 'pct' => 3],
        ]);

        $this->assertCount(2, $slabs);
        $this->assertSame(10.0, $slabs[0]['min']);
        $this->assertSame(25.0, $slabs[0]['max']);
        $this->assertSame(15, $slabs[0]['pct']);
        $this->assertSame(0, $slabs[1]['pct']);
    }

    public function test_selected_skus_are_cleaned_and_deduplicated(): void
    {
        $this->assertSame(['AB 1', 'cd-2', 'EF'], EbayDilCoupon::normalizeSkus([' AB 1 ', 'ab 1', 'cd-2', '', 'PARENT XY', 'EF', ['x'], 'Ef']));
        $this->assertSame(['A', 'B', 'c d'], EbayDilCoupon::normalizeSkus("A, B\nc d;a\n\nC D"));
        $this->assertSame([], EbayDilCoupon::normalizeSkus(null));
        $this->assertSame([], EbayDilCoupon::normalizeSkus(42));
    }

    public function test_selected_scope_with_nothing_selected_counts_as_all_so_no_coupon_is_taken_off_by_accident(): void
    {
        $this->assertSame('all', EbayDilCoupon::effectiveScope('selected', []));
        $this->assertSame('all', EbayDilCoupon::effectiveScope(null, ['A']));
        $this->assertSame('all', EbayDilCoupon::effectiveScope('all', ['A']));
        $this->assertSame('selected', EbayDilCoupon::effectiveScope('selected', ['A']));
    }

    public function test_zero_sold_codes_keep_the_base_code_first_and_add_a_generation_number_on_renewal(): void
    {
        $this->assertSame('SAVE05OFF', EbayDilCoupon::zeroSoldCode(5));
        $this->assertSame('SAVE05OFF', EbayDilCoupon::zeroSoldCode(5, 1));
        $this->assertSame('SAVE05OFF2', EbayDilCoupon::zeroSoldCode(5, 2));
        $this->assertSame('SAVE12OFF3', EbayDilCoupon::zeroSoldCode(12, 3));
        // eBay: 8-15 letters and digits only
        foreach ([5, 12, 80] as $pct) {
            foreach ([1, 2, 9, 99] as $gen) {
                $this->assertMatchesRegularExpression('/^[A-Z0-9]{8,15}$/', EbayDilCoupon::zeroSoldCode($pct, $gen));
            }
        }
    }

    public function test_only_zero_sold_codes_are_recognised_so_other_campaigns_are_never_touched(): void
    {
        $this->assertSame(5, EbayDilCoupon::zeroSoldCodePercent('SAVE05OFF'));
        $this->assertSame(5, EbayDilCoupon::zeroSoldCodePercent(' save05off2 '));
        $this->assertSame(12, EbayDilCoupon::zeroSoldCodePercent('SAVE12OFF7'));
        foreach (['SAVE05PCT', 'CORE5SAVE09', '5CORE10PCTOCT', 'SAVE07033E5', 'SAVE05OFFX', 'SAVE05', '', null] as $other) {
            $this->assertNull(EbayDilCoupon::zeroSoldCodePercent($other), (string) $other);
            $this->assertFalse(EbayDilCoupon::isZeroSoldCode($other));
        }
    }

    public function test_a_renewed_code_is_the_same_coupon_but_another_percent_is_not(): void
    {
        $this->assertTrue(EbayDilCoupon::sameZeroSoldCoupon('SAVE05OFF', 'SAVE05OFF'));
        $this->assertTrue(EbayDilCoupon::sameZeroSoldCoupon('SAVE05OFF', 'save05off2'));
        $this->assertTrue(EbayDilCoupon::sameZeroSoldCoupon('', ''));
        $this->assertTrue(EbayDilCoupon::sameZeroSoldCoupon(null, ''));
        $this->assertFalse(EbayDilCoupon::sameZeroSoldCoupon('SAVE05OFF', ''));
        $this->assertFalse(EbayDilCoupon::sameZeroSoldCoupon('', 'SAVE05OFF2'));
        $this->assertFalse(EbayDilCoupon::sameZeroSoldCoupon('SAVE05OFF', 'SAVE08OFF'));
        $this->assertFalse(EbayDilCoupon::sameZeroSoldCoupon('SAVE05OFF', 'SAVE05PCT'));
    }

    public function test_the_coupon_runs_on_every_sku_in_scope_all_and_only_chosen_ones_in_scope_selected(): void
    {
        $set = EbayDilCoupon::skuSet(['Sku One', 'sku-two']);

        $this->assertTrue(EbayDilCoupon::skuInScope('all', $set, 'ANY SKU'));
        $this->assertTrue(EbayDilCoupon::skuInScope('selected', $set, 'sku one'));
        $this->assertTrue(EbayDilCoupon::skuInScope('selected', $set, ' SKU-TWO '));
        $this->assertFalse(EbayDilCoupon::skuInScope('selected', $set, 'Sku Three'));
        $this->assertFalse(EbayDilCoupon::skuInScope('selected', [], 'Sku One'));
    }
}
