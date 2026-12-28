<?php

namespace Tests\Unit;

use App\Console\Commands\PullAmazonSalesRanks;
use App\Models\AmazonAsinSalesRank;
use Tests\TestCase;

class PullAmazonSalesRanksTest extends TestCase
{
    public function test_uses_the_main_category_rank(): void
    {
        $item = ['asin' => 'B078JF26LF', 'salesRanks' => [[
            'marketplaceId' => 'ATVPDKIKX0DER',
            'classificationRanks' => [['title' => 'Marine Speakers', 'rank' => 4]],
            'displayGroupRanks' => [['title' => 'Electronics', 'rank' => 7992]],
        ]]];

        $this->assertSame([
            'sales_rank' => 7992,
            'sales_rank_category' => 'Electronics',
            'sales_rank_text' => '#7,992 in Electronics · #4 in Marine Speakers',
        ], PullAmazonSalesRanks::rankFromCatalogItem($item, 'ATVPDKIKX0DER'));
    }

    public function test_ignores_items_without_a_main_category_rank(): void
    {
        $this->assertNull(PullAmazonSalesRanks::rankFromCatalogItem(['asin' => 'B078JF26LF']));
        $this->assertNull(PullAmazonSalesRanks::rankFromCatalogItem(['salesRanks' => [[
            'classificationRanks' => [['title' => 'Marine Speakers', 'rank' => 4]],
            'displayGroupRanks' => [],
        ]]]));
    }

    public function test_picks_one_in_stock_sibling_per_parent(): void
    {
        $row = fn (string $parent, string $sku, float $inv, string $asin, array $competitors = ['B000000009']) => compact('parent', 'sku', 'inv', 'asin', 'competitors');

        $picked = PullAmazonSalesRanks::onePerParent([
            $row('A', 'A1', 0, 'B000000001'),
            $row('A', 'A2', 5, 'B000000002'),
            $row('A', 'A3', 9, 'B000000003'),
            $row('A', 'A4', 50, 'B000000004', []),
            $row('A', 'A5', 80, ''),
            $row('B', 'B1', 0, 'B000000005'),
            $row('C', 'C1', 2, 'B000000006', []),
        ]);

        $this->assertSame(['A3', 'C1'], array_column($picked, 'sku'));
    }

    public function test_catalog_rank_replaces_only_older_live_pulls(): void
    {
        $rank = new AmazonAsinSalesRank(['asin' => 'B078JF26LF', 'sales_rank' => 10, 'fetched_at' => now()]);

        $this->assertTrue($rank->isNewerThan(now()->subHour()));
        $this->assertFalse($rank->isNewerThan(now()->addHour()));
        $this->assertTrue($rank->isNewerThan(null));
    }
}
