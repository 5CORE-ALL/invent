<?php

namespace Tests\Unit;

use App\Support\EbayGetItemPrice;
use Tests\TestCase;

class EbayGetItemPriceTest extends TestCase
{
    public function test_current_price_wins_over_start_price(): void
    {
        $item = [
            'StartPrice' => 105.99,
            'SellingStatus' => [
                'CurrentPrice' => 147.04,
            ],
        ];

        $this->assertSame(147.04, EbayGetItemPrice::fromItem($item));
    }

    public function test_variation_current_price_wins_over_start_price(): void
    {
        $item = [
            'StartPrice' => 99.00,
            'Variations' => [
                'Variation' => [
                    'SKU' => 'LS 120 CRANK',
                    'StartPrice' => 105.99,
                    'SellingStatus' => [
                        'CurrentPrice' => ['@content' => 147.04],
                    ],
                ],
            ],
        ];

        $this->assertSame(147.04, EbayGetItemPrice::fromItem($item, 'LS 120 CRANK'));
    }

    public function test_falls_back_to_start_price_when_current_missing(): void
    {
        $this->assertSame(105.99, EbayGetItemPrice::fromItem([
            'StartPrice' => ['#text' => '105.99'],
        ]));
    }

    public function test_variation_sku_does_not_inherit_a_sibling_or_parent_price(): void
    {
        $item = [
            'StartPrice' => 13.99,
            'SellingStatus' => ['CurrentPrice' => 13.99],
            'Variations' => [
                'Variation' => [
                    [
                        'SKU' => 'GH ABS R 1PC',
                        'StartPrice' => 8.06,
                        'SellingStatus' => ['CurrentPrice' => 13.99],
                    ],
                    [
                        'SKU' => 'GH ST 3PCS',
                        'StartPrice' => 8.79,
                        'SellingStatus' => ['CurrentPrice' => 10.99],
                    ],
                    [
                        'SKU' => 'GH ABS YLW',
                        'StartPrice' => 8.54,
                        'SellingStatus' => ['CurrentPrice' => 9.99],
                    ],
                ],
            ],
        ];

        $this->assertSame(13.99, EbayGetItemPrice::fromItem($item, 'GH ABS R 1PC'));
        $this->assertSame(10.99, EbayGetItemPrice::fromItem($item, 'gh-st-3pcs'));
        $this->assertSame(9.99, EbayGetItemPrice::fromItem($item, 'GH ABS YLW'));
        $this->assertNull(EbayGetItemPrice::fromItem($item, 'NOT ON THIS LISTING'));
    }

    public function test_report_variation_current_price_beats_start_price(): void
    {
        $xml = simplexml_load_string(
            '<Variation>'
            .'<SKU>GH ABS R 1PC</SKU>'
            .'<StartPrice currencyID="USD">8.06</StartPrice>'
            .'<Price currencyID="USD">8.06</Price>'
            .'<SellingStatus><CurrentPrice currencyID="USD">13.99</CurrentPrice></SellingStatus>'
            .'</Variation>'
        );

        $this->assertSame(13.99, EbayGetItemPrice::fromVariationXml($xml, 10.99));
    }

    public function test_report_row_prefers_current_price_column(): void
    {
        $this->assertSame(13.99, EbayGetItemPrice::fromReportRow([
            'price' => '8.06',
            'currentPrice' => '13.99',
        ]));
        $this->assertSame(10.99, EbayGetItemPrice::fromReportRow(['price' => '10.99']));
    }
}
