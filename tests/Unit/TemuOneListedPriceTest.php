<?php

namespace Tests\Unit;

use App\Support\Marketplace\TemuOneListedPrice;
use Tests\TestCase;

class TemuOneListedPriceTest extends TestCase
{
    public function test_incomplete_draft_and_deleted_do_not_show_a_live_price(): void
    {
        $this->assertFalse(TemuOneListedPrice::showsLivePriceForStatus('Incomplete', '610014118948450', null));
        $this->assertFalse(TemuOneListedPrice::showsLivePriceForStatus('Draft', null, null));
        $this->assertFalse(TemuOneListedPrice::showsLivePriceForStatus('Deleted', null, 'inactive'));
    }

    public function test_active_and_inactive_show_a_live_price(): void
    {
        $this->assertTrue(TemuOneListedPrice::showsLivePriceForStatus('Active', '610339731117296', 'active'));
        $this->assertTrue(TemuOneListedPrice::showsLivePriceForStatus('Inactive', '610339731117296', 'inactive'));
    }

    public function test_without_seller_center_status_a_live_goods_id_is_listed(): void
    {
        $this->assertTrue(TemuOneListedPrice::showsLivePriceForStatus(null, '610339731117296', 'active'));
        $this->assertFalse(TemuOneListedPrice::showsLivePriceForStatus(null, null, null));
        $this->assertFalse(TemuOneListedPrice::showsLivePriceForStatus(null, '610014118948450', 'deleted'));
        $this->assertFalse(TemuOneListedPrice::showsLivePriceForStatus(null, '610014118948450', 'draft'));
    }

    public function test_clear_live_price_blanks_the_listing_price_side(): void
    {
        $cleared = TemuOneListedPrice::clearLivePrice([
            'base_price' => 10.99,
            'r_price' => 9.67,
            't_price' => 15.89,
            'temu_price' => 15.89,
            'profit_percent' => 12.5,
            'roi_percent' => 40,
            'npft_percent' => 8,
            'nroi_percent' => 20,
            'sprice' => 8.09,
        ]);

        $this->assertSame(0, $cleared['base_price']);
        $this->assertSame(0, $cleared['t_price']);
        $this->assertSame(0, $cleared['temu_price']);
        $this->assertSame(0, $cleared['profit_percent']);
        $this->assertSame(8.09, $cleared['sprice']);
    }
}
