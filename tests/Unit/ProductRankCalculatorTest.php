<?php

namespace Tests\Unit;

use App\Support\ProductRanking\ProductRankCalculator;
use PHPUnit\Framework\TestCase;

class ProductRankCalculatorTest extends TestCase
{
    public function test_highest_points_rank_first_and_ties_share_a_rank(): void
    {
        $rules = [
            ['column' => 'INV', 'min' => 1, 'max' => 10, 'points' => 1],
            ['column' => 'L30', 'min' => 1, 'max' => 20, 'points' => 1],
        ];
        $rows = [
            ['SKU' => 'PARENT A', 'is_parent' => true, 'INV' => 5, 'L30' => 5],
            ['SKU' => 'LOW', 'is_parent' => false, 'INV' => 50, 'L30' => 50],
            ['SKU' => 'BOTH', 'is_parent' => false, 'INV' => 4, 'L30' => 8],
            ['SKU' => 'ONE', 'is_parent' => false, 'INV' => 3, 'L30' => 40],
            ['SKU' => 'ALSO', 'is_parent' => false, 'INV' => 2, 'L30' => 40],
        ];

        $ranks = ProductRankCalculator::ranksForRows($rows, $rules);

        $this->assertSame('', $ranks['PARENT A']);
        $this->assertSame('1', $ranks['BOTH']);
        $this->assertSame('2', $ranks['ALSO']);
        $this->assertSame('2', $ranks['ONE']);
        $this->assertSame('4', $ranks['LOW']);
    }
}
