<?php

namespace Tests\Unit;

use App\Support\EbayDilCoupon;
use PHPUnit\Framework\TestCase;

/** The strict 0-sold rule used by Coupon Automation: only E L30 = 0 is eligible, whatever the slabs above 0 say. */
class EbayCouponStrictRuleTest extends TestCase
{
    /** @return array<string, list<array{min:float,max:float,pct:int}>> */
    private static function slabs(): array
    {
        return [
            // production-like: eBay 1 (above-zero slabs 0%), eBay 2 (0.01-5 gives 5%), eBay 3 (every slab 10%)
            'ebay1' => [['min' => 0, 'max' => 0, 'pct' => 5], ['min' => 0.01, 'max' => 99999, 'pct' => 0]],
            'ebay2' => [['min' => 0, 'max' => 0, 'pct' => 7], ['min' => 0.01, 'max' => 5, 'pct' => 5], ['min' => 5, 'max' => 99999, 'pct' => 0]],
            'ebay3' => [['min' => 0, 'max' => 0, 'pct' => 10], ['min' => 0.01, 'max' => 10, 'pct' => 10], ['min' => 10, 'max' => 99999, 'pct' => 10]],
        ];
    }

    public function test_el30_zero_gets_the_zero_slab_percent_of_each_account(): void
    {
        $s = self::slabs();
        $this->assertSame(5, EbayDilCoupon::strictZeroPercent(0, 30, $s['ebay1']));
        $this->assertSame(7, EbayDilCoupon::strictZeroPercent(0, 30, $s['ebay2']));
        $this->assertSame(10, EbayDilCoupon::strictZeroPercent(0, 30, $s['ebay3']));
    }

    public function test_any_sale_is_not_eligible_even_where_the_legacy_slab_would_give_a_coupon(): void
    {
        $s = self::slabs();
        foreach (['ebay1', 'ebay2', 'ebay3'] as $c) {
            foreach ([1, 2, 5, 9, 12, 100] as $el30) {
                $this->assertSame(0, EbayDilCoupon::strictZeroPercent($el30, 30, $s[$c]), $c.' EL30 '.$el30);
            }
        }
        // the conflict this resolves: the legacy slab rule would keep a SKU that has sold on a coupon
        $this->assertGreaterThanOrEqual(5, EbayDilCoupon::percentFor(1, 30, $s['ebay3']), 'legacy: eBay 3 gives 10% to a SKU with 1 sold');
        $this->assertGreaterThanOrEqual(5, EbayDilCoupon::percentFor(1, 30, $s['ebay2']), 'legacy: eBay 2 gives 5% to a SKU with 1 sold');
        $this->assertSame(0, EbayDilCoupon::strictZeroPercent(1, 30, $s['ebay3']));
    }

    public function test_no_inventory_or_no_zero_slab_means_no_coupon(): void
    {
        $s = self::slabs();
        $this->assertSame(0, EbayDilCoupon::strictZeroPercent(0, 0, $s['ebay1']), 'INV 0: no coupon (existing business rule kept)');
        $this->assertSame(0, EbayDilCoupon::strictZeroPercent(0, -3, $s['ebay1']));
        $this->assertSame(0, EbayDilCoupon::strictZeroPercent(0, 30, [['min' => 0.01, 'max' => 99999, 'pct' => 10]]), 'no 0-0 slab: nothing to apply');
        $this->assertSame(0, EbayDilCoupon::strictZeroPercent(0, 30, []));
    }

    public function test_the_zero_slab_percent_is_read_from_the_zero_slab_only(): void
    {
        $this->assertSame(7, EbayDilCoupon::zeroSoldSlabPercent(self::slabs()['ebay2']));
        $this->assertSame(0, EbayDilCoupon::zeroSoldSlabPercent([['min' => 0.01, 'max' => 5, 'pct' => 5]]));
    }
}
