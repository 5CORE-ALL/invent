<?php

namespace Tests\Unit;

use App\Services\AmazonPushedPricePullService;
use App\Services\AmazonSpApiService;
use Tests\TestCase;

class AmazonPushedPricePullServiceTest extends TestCase
{
    public function test_listings_report_keeps_amazon_price_when_it_differs_from_pushed_sale(): void
    {
        $this->assertSame(
            124.99,
            AmazonPushedPricePullService::listingsReportPriceToWrite(124.99)
        );
    }

    public function test_customer_price_is_the_active_sale(): void
    {
        $this->assertSame(21.99, AmazonPushedPricePullService::customerPrice(18.06, 21.99));
        $this->assertSame(18.06, AmazonPushedPricePullService::customerPrice(18.06, null));
        $this->assertNull(AmazonPushedPricePullService::customerPrice(0, 0));
    }

    public function test_submission_or_legacy_unverified_pull_never_overrides_observed_price(): void
    {
        $value = [
            'AMAZON_PUSHED_SALE' => 34.03, 'PUSH_PRC_STATUS' => 'pushed',
            'PRICE_PULL_STATUS' => 'pulled', 'PRICE_PULLED_VALUE' => 34.03,
            'PRICE_PULLED_AT' => now()->toDateTimeString(),
        ];
        $this->assertSame(36.99, AmazonPushedPricePullService::tabulatorPrice(36.99, null, $value));
        $this->assertSame(0.0, AmazonPushedPricePullService::tabulatorPrice(null, null, $value));
    }

    public function test_displayed_price_keeps_a_newer_pull_over_stale_buy_box(): void
    {
        $value = [
            'PRICE_PULL_SOURCE' => 'b2c_offer',
            'PRICE_PULLED_VALUE' => 35.49,
            'PRICE_PULLED_AT' => now()->subMinutes(5)->toDateTimeString(),
        ];
        $this->assertSame(
            35.49,
            AmazonPushedPricePullService::displayedPrice(
                35.49,
                ['price' => 35.99, 'fetched_at' => now()->subHours(8)->toDateTimeString()],
                $value
            )
        );
        $this->assertSame(
            35.99,
            AmazonPushedPricePullService::displayedPrice(
                35.49,
                ['price' => 35.99, 'fetched_at' => now()->toDateTimeString()],
                $value
            )
        );
    }

    public function test_newest_customer_observation_wins_even_when_a_push_is_pending(): void
    {
        $value = [
            'PRICE_PULL_SOURCE' => 'b2c_offer', 'PRICE_PULL_STATUS' => 'pending',
            'PRICE_PULLED_VALUE' => 36.99, 'PRICE_PULLED_AT' => now()->subMinutes(5)->toDateTimeString(),
            'AMAZON_PUSHED_SALE' => 34.03,
        ];
        $this->assertSame(36.99, AmazonPushedPricePullService::tabulatorPrice(38, now()->subHour()->toDateTimeString(), $value));
        $this->assertSame(38.0, AmazonPushedPricePullService::tabulatorPrice(38, now()->toDateTimeString(), $value));
        $value['PRICE_PULLED_AT'] = now()->subDays(3)->toDateTimeString();
        $this->assertSame(38.0, AmazonPushedPricePullService::tabulatorPrice(38, null, $value));
    }

    public function test_only_the_current_marketplace_consumer_offer_can_confirm_price(): void
    {
        $offers = [
            ['marketplaceId' => 'US', 'offerType' => 'B2B', 'price' => ['amount' => '17.99']],
            ['marketplaceId' => 'CA', 'offerType' => 'B2C', 'price' => ['amount' => '24.99']],
            ['marketplaceId' => 'US', 'offerType' => 'B2C', 'price' => ['amount' => '19.99']],
        ];
        $this->assertSame(19.99, AmazonSpApiService::customerOfferPrice($offers, 'US'));
        $this->assertNull(AmazonSpApiService::customerOfferPrice(array_slice($offers, 0, 2), 'US'));
        $this->assertNull(AmazonSpApiService::customerOfferPrice([], 'US'));
    }

    public function test_listings_report_does_not_overwrite_a_running_sale_with_your_price(): void
    {
        // WF 672 1 PC: report says 18.99 (Your Price), Amazon.com shows the 18.04 sale.
        $this->assertNull(AmazonPushedPricePullService::listingsReportPriceForSheet(18.99, 18.04));
        // No sale on record, or report already at/below the sale: write it.
        $this->assertSame(18.99, AmazonPushedPricePullService::listingsReportPriceForSheet(18.99, null));
        $this->assertSame(18.04, AmazonPushedPricePullService::listingsReportPriceForSheet(18.04, 18.04));
        $this->assertSame(17.0, AmazonPushedPricePullService::listingsReportPriceForSheet(17.0, 18.04));
        $this->assertNull(AmazonPushedPricePullService::listingsReportPriceForSheet(null, 18.04));
    }

    public function test_running_sale_is_the_customer_price_not_your_price(): void
    {
        // Real shape from Listings Items: offers[] says 49.99 while Amazon.com shows the 39.99 sale.
        $sale = [['schedule' => [[
            'value_with_tax' => 39.99,
            'start_at' => '2026-12-14T00:00:00Z',
            'end_at' => '2027-12-15T00:00:00Z',
        ]]]];
        $now = strtotime('2026-12-15T12:00:00Z');

        $this->assertSame(39.99, AmazonSpApiService::activeDiscountedPrice($sale, $now));
        // Not started yet / already ended -> customers still see Your Price.
        $this->assertNull(AmazonSpApiService::activeDiscountedPrice($sale, strtotime('2026-12-13T00:00:00Z')));
        $this->assertNull(AmazonSpApiService::activeDiscountedPrice($sale, strtotime('2027-12-16T00:00:00Z')));
        // Open-ended sale, and no sale at all.
        $this->assertSame(10.5, AmazonSpApiService::activeDiscountedPrice([['schedule' => [['value_with_tax' => 10.5]]]], $now));
        $this->assertNull(AmazonSpApiService::activeDiscountedPrice(null, $now));
        $this->assertNull(AmazonSpApiService::activeDiscountedPrice([], $now));
    }

    public function test_listings_report_uses_report_price_when_it_matches_sale(): void
    {
        $this->assertSame(
            56.95,
            AmazonPushedPricePullService::listingsReportPriceToWrite(56.95)
        );
    }

    public function test_listings_report_uses_report_price_when_never_pushed(): void
    {
        $this->assertSame(
            124.99,
            AmazonPushedPricePullService::listingsReportPriceToWrite(124.99)
        );
    }

    public function test_missing_report_price_leaves_the_existing_price_untouched(): void
    {
        $this->assertNull(AmazonPushedPricePullService::listingsReportPriceToWrite(null));
        $this->assertNull(AmazonPushedPricePullService::listingsReportPriceToWrite(0));
    }

    public function test_live_get_stores_amazon_price_when_it_differs_from_pushed_sale(): void
    {
        $this->assertSame(
            124.99,
            AmazonPushedPricePullService::livePriceToPersist(124.99, 56.95)
        );
    }

    public function test_live_get_accepts_sale_that_matches_push(): void
    {
        $this->assertSame(
            56.95,
            AmazonPushedPricePullService::livePriceToPersist(56.95, 56.95)
        );
    }

    public function test_live_get_keeps_amazon_cents_when_within_a_nickel_of_sprice(): void
    {
        $this->assertSame(
            56.97,
            AmazonPushedPricePullService::livePriceToPersist(56.97, 56.95)
        );
    }

    public function test_pushed_sale_from_value_reads_amazon_pushed_sale(): void
    {
        $this->assertSame(
            18.10,
            AmazonPushedPricePullService::pushedSaleFromValue([
                'AMAZON_PUSHED_SALE' => 18.1,
                'AMAZON_PUSHED_BUSINESS' => 18.1,
                'AMAZON_PUSHED_MIN' => 18.1,
            ])
        );
    }

    public function test_lookup_pushed_sale_matches_compact_sku(): void
    {
        $lookup = [
            '3501 USB WB' => 56.95,
            '3501USBWB' => 56.95,
        ];

        $this->assertSame(
            56.95,
            AmazonPushedPricePullService::lookupPushedSale($lookup, '3501 USB WB')
        );
        $this->assertSame(
            56.95,
            AmazonPushedPricePullService::lookupPushedSale($lookup, '3501USBWB')
        );
    }
}
