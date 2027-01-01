<?php

namespace Tests\Unit;

use App\Models\AmazonDatasheet;
use PHPUnit\Framework\TestCase;

class AmazonDatasheetSellerSkuTest extends TestCase
{
    public function test_listings_report_keeps_the_amazon_seller_sku_casing(): void
    {
        $this->assertSame(
            'GH ST 3PCS',
            AmazonDatasheet::pickSellerSkuFromListingSkus('GH ST 3PCS', ['GH ST 3Pcs', 'GH ST 3PCS', 'GH ST 3Pcs FBA'])
        );
        $this->assertSame(
            'GRACK 7N1',
            AmazonDatasheet::pickSellerSkuFromListingSkus('GRack 7N1', ['GRACK 7N1', 'GRack 7N1 OVAL'])
        );
    }

    public function test_exact_listing_sku_wins_over_a_case_variant(): void
    {
        $this->assertSame(
            'GRack 7N1',
            AmazonDatasheet::pickSellerSkuFromListingSkus('GRack 7N1', ['GRACK 7N1', 'GRack 7N1'])
        );
    }

    public function test_fba_listing_is_used_only_when_it_is_the_only_match(): void
    {
        $this->assertSame(
            'GH ST 3PCS',
            AmazonDatasheet::pickSellerSkuFromListingSkus('GH ST 3PCS', ['GH ST 3Pcs FBA', 'GH ST 3PCS'])
        );
        $this->assertSame(
            'GH ST 3Pcs FBA',
            AmazonDatasheet::pickSellerSkuFromListingSkus('GH ST 3Pcs FBA', ['GH ST 3Pcs FBA', 'GH ST 3PCS'])
        );
    }

    public function test_unrelated_listing_sku_is_not_picked(): void
    {
        $this->assertNull(
            AmazonDatasheet::pickSellerSkuFromListingSkus('GRack 7N1', ['GRack 7N1 OVAL', 'GH ST 3PCS'])
        );
    }
}
