<?php

namespace Tests\Unit;

use App\Services\AmazonLivePriceFetcher;
use PHPUnit\Framework\TestCase;

class AmazonLivePriceFetcherRankTest extends TestCase
{
    public function test_extracts_main_best_sellers_rank_from_product_details(): void
    {
        $fetcher = new AmazonLivePriceFetcher;
        $rank = $fetcher->extractBestSellersRank([
            'product_details' => [
                'best_sellers_rank' => [
                    [
                        'text' => '#22,746 in Home & Kitchen (See Top 100 in Home & Kitchen)',
                        'extracted_rank' => 22746,
                        'link_text' => 'See Top 100 in Home & Kitchen',
                    ],
                    [
                        'text' => '#6 in Super-Automatic Espresso Machines',
                        'extracted_rank' => 6,
                        'link_text' => 'Super-Automatic Espresso Machines',
                    ],
                ],
            ],
        ]);

        $this->assertSame(22746, $rank['sales_rank']);
        $this->assertSame('Home & Kitchen', $rank['sales_rank_category']);
        $this->assertStringContainsString('#22,746 in Home & Kitchen', (string) $rank['sales_rank_text']);
        $this->assertStringContainsString('#6 in Super-Automatic Espresso Machines', (string) $rank['sales_rank_text']);
    }

    public function test_extracts_rank_from_plain_text(): void
    {
        $fetcher = new AmazonLivePriceFetcher;
        $rank = $fetcher->extractBestSellersRank([
            'product_results' => [
                'bestsellers_rank' => '#1,234 in Musical Instruments',
            ],
        ]);

        $this->assertSame(1234, $rank['sales_rank']);
        $this->assertSame('Musical Instruments', $rank['sales_rank_category']);
    }

    public function test_missing_rank_returns_nulls(): void
    {
        $fetcher = new AmazonLivePriceFetcher;
        $rank = $fetcher->extractBestSellersRank(['product_details' => ['brand' => '5 Core']]);

        $this->assertNull($rank['sales_rank']);
        $this->assertNull($rank['sales_rank_category']);
        $this->assertNull($rank['sales_rank_text']);
    }
}
