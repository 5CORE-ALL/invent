<?php

namespace Tests\Unit;

use App\Http\Controllers\MarketPlace\AmzCompetitorAnalysisController;
use Tests\TestCase;

class AmzCompetitorAnalysisTest extends TestCase
{
    public function test_rows_match_the_product_master_active_tab(): void
    {
        $row = fn (string $parent, string $sku, string $status) => [
            'parent' => $parent,
            'sku' => $sku,
            'status' => $status,
            'is_parent_summary' => str_starts_with($sku, 'PARENT'),
        ];

        $rows = (new AmzCompetitorAnalysisController)->activeTabRows([
            $row('A', 'A1', 'active'),
            $row('A', 'A2', 'DC'),
            $row('A', 'PARENT A', 'DC'),
            $row('B', 'B1', 'upcoming'),
            $row('B', 'PARENT B', 'active'),
            $row('C', 'PARENT C', ''),
            $row('', 'D1', '2BDC'),
        ]);

        $this->assertSame(['A1', 'PARENT A', 'PARENT C', 'D1'], array_column($rows, 'sku'));
    }

    public function test_five_core_rank_matches_the_competitor_modal(): void
    {
        $controller = new AmzCompetitorAnalysisController;
        $entry = fn (string $asin, ?int $rank) => (object) ['asin' => $asin, 'sales_rank' => $rank];
        $entries = [$entry('B000000001', 100), $entry('B000000002', 300), $entry('B000000003', 300), $entry('B000000004', null)];

        $this->assertSame(['rank' => 2, 'of' => 4, 'sales_rank' => 200], $controller->fiveCoreRank('B0OWN00000', 200, $entries));
        $this->assertSame(2, $controller->fiveCoreRank('B0OWN00000', 300, $entries)['rank']);
        $this->assertSame(4, $controller->fiveCoreRank('B0OWN00000', 900, $entries)['rank']);
        $this->assertNull($controller->fiveCoreRank('B0OWN00000', null, $entries)['rank']);

        // A saved entry for our own ASIN replaces the separate 5 Core row.
        $this->assertSame(['rank' => 2, 'of' => 3, 'sales_rank' => 300], $controller->fiveCoreRank('B000000002', 50, $entries));
    }

    public function test_sold_rank_counts_the_highest_sold_as_one(): void
    {
        $controller = new AmzCompetitorAnalysisController;
        $entry = fn (string $asin, ?int $units) => (object) ['asin' => $asin, 'monthly_units_sold' => $units];
        $entries = [$entry('B000000001', 50), $entry('B000000002', 20), $entry('B000000003', null)];

        $this->assertSame(['rank' => 1, 'of' => 3, 'units' => 80], $controller->fiveCoreSoldRank('B0OWN00000', 80, $entries));
        $this->assertSame(2, $controller->fiveCoreSoldRank('B0OWN00000', 20, $entries)['rank']);
        $this->assertSame(3, $controller->fiveCoreSoldRank('B0OWN00000', 0, $entries)['rank']);
        $this->assertSame(4, $controller->fiveCoreSoldRank('B0OWN00000', 0, $entries, ['B000000003' => 10])['rank']);
        $this->assertNull($controller->fiveCoreSoldRank('B0OWN00000', null, $entries)['rank']);
        $this->assertSame(['rank' => 2, 'of' => 2, 'units' => 20], $controller->fiveCoreSoldRank('B000000002', 100, $entries));
    }

    public function test_price_rank_counts_the_lowest_price_as_one(): void
    {
        $controller = new AmzCompetitorAnalysisController;
        $entry = fn (string $asin, float $price, ?string $delivery = null) => (object) ['asin' => $asin, 'price' => $price, 'delivery' => $delivery];
        $entries = [$entry('B000000001', 10), $entry('B000000002', 18, '$5.00 delivery'), $entry('B000000003', 30)];

        $this->assertSame(['rank' => 1, 'of' => 4, 'price' => 9.0], $controller->fiveCorePriceRank('B0OWN00000', 9, $entries));
        $this->assertSame(2, $controller->fiveCorePriceRank('B0OWN00000', 20, $entries)['rank']);
        $this->assertSame(2, $controller->fiveCorePriceRank('B0OWN00000', 23, $entries)['rank']);
        $this->assertSame(3, $controller->fiveCorePriceRank('B0OWN00000', 25, $entries)['rank']);
        $this->assertSame(4, $controller->fiveCorePriceRank('B0OWN00000', 40, $entries)['rank']);
        $this->assertNull($controller->fiveCorePriceRank('B0OWN00000', 0, $entries)['rank']);
        $this->assertSame(['rank' => 2, 'of' => 3, 'price' => 23.0], $controller->fiveCorePriceRank('B000000002', 5, $entries));
    }

    public function test_review_rank_puts_the_most_reviews_first(): void
    {
        $controller = new AmzCompetitorAnalysisController;
        $entry = fn (string $asin, ?int $reviews) => (object) compact('asin', 'reviews');
        $entries = [$entry('B000000001', 500), $entry('B000000002', 100), $entry('B000000003', null)];

        $this->assertSame(['rank' => 2, 'of' => 3, 'reviews' => 200], $controller->fiveCoreReviewRank('B0OWN00000', 200, $entries));
        $this->assertSame(1, $controller->fiveCoreReviewRank('B0OWN00000', 500, $entries)['rank']);
        $this->assertSame(3, $controller->fiveCoreReviewRank('B0OWN00000', 0, $entries)['rank']);
        $this->assertNull($controller->fiveCoreReviewRank('B0OWN00000', null, $entries)['rank']);
        $this->assertSame(['rank' => 2, 'of' => 2, 'reviews' => 100], $controller->fiveCoreReviewRank('B000000002', 900, $entries));
    }
}
