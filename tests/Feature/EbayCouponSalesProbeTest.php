<?php

namespace Tests\Feature;

use App\Services\EbayCouponSalesProbe;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The live sales read the Coupon Automation uses so a sale is seen within one run (the page's E L30 is refreshed
 * once or three times a day). eBay is faked: nothing leaves this machine, nothing is written.
 *   vendor/bin/phpunit tests/Feature/EbayCouponSalesProbeTest.php
 */
class EbayCouponSalesProbeTest extends TestCase
{
    private function probe(?string $token = 'test-token'): EbayCouponSalesProbe
    {
        config(['ebay_coupon_automation.retry_ms' => 0, 'ebay_coupon_automation.retry_times' => 3]);

        return new class($token) extends EbayCouponSalesProbe
        {
            public function __construct(private readonly ?string $tok) {}

            protected function token(string $channel): ?string
            {
                return $this->tok;
            }
        };
    }

    /** @return array<string, mixed> */
    private function order(string $sku, string $item, int $qty = 1, string $cancel = 'NONE_REQUESTED', string $pay = 'PAID'): array
    {
        return [
            'orderId' => '27-'.random_int(10000, 99999),
            'cancelStatus' => ['cancelState' => $cancel],
            'orderPaymentStatus' => $pay,
            'lineItems' => [['sku' => $sku, 'legacyItemId' => $item, 'quantity' => $qty]],
        ];
    }

    public function test_temporary_failures_are_retried_and_the_sales_are_counted(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.ebay.com/sell/fulfillment/v1/order*' => Http::sequence()
            ->push(['errors' => []], 500)
            ->push(['errors' => []], 429)
            ->push(['total' => 4, 'orders' => [
                $this->order('CS 04 2W', '236114179281', 2),
                $this->order('CS 04 2W', '236114179281', 1),
                $this->order('CS 05 2W WoG', '236580447608', 1, 'CANCELED'),
                $this->order('CS 06 2W', '235983162568', 1, 'NONE_REQUESTED', 'FULLY_REFUNDED'),
            ]], 200)]);

        $r = $this->probe()->recentSales('ebay2');

        $this->assertTrue($r['ok']);
        $this->assertSame(3, $r['attempts']);
        $this->assertSame(3, $r['by_sku'][$this->norm('CS 04 2W')], 'quantities add up');
        $this->assertSame(3, $r['by_item']['236114179281']);
        $this->assertArrayNotHasKey($this->norm('CS 05 2W WoG'), $r['by_sku'], 'a cancelled order is not a sale');
        $this->assertArrayNotHasKey($this->norm('CS 06 2W'), $r['by_sku'], 'a fully refunded order is not a sale');
        $this->assertNotNull($r['checked_at']);
        Http::assertSent(fn (Request $q) => $q->hasHeader('Authorization', 'Bearer test-token') && str_contains($q->url(), 'creationdate'));
    }

    public function test_a_persistent_failure_is_never_reported_as_success_and_returns_no_partial_data(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.ebay.com/*' => Http::response(['errors' => []], 500)]);

        $r = $this->probe()->recentSales('ebay3');

        $this->assertFalse($r['ok']);
        $this->assertSame(3, $r['attempts']);
        $this->assertSame([], $r['by_sku']);
        $this->assertNull($r['checked_at'], 'no "checked at" time for a failed read: data is never claimed fresh');
        $this->assertStringContainsString('500', (string) $r['message']);
    }

    public function test_a_client_error_is_final_and_not_retried(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.ebay.com/*' => Http::response(['errors' => []], 401)]);

        $r = $this->probe()->recentSales('ebay1');

        $this->assertFalse($r['ok']);
        $this->assertSame(1, $r['attempts']);
    }

    public function test_no_token_means_no_call_and_not_ok(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $r = $this->probe(null)->recentSales('ebay1');

        $this->assertFalse($r['ok']);
        Http::assertNothingSent();
    }

    public function test_a_failure_on_a_later_page_discards_the_whole_read(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.ebay.com/sell/fulfillment/v1/order*' => Http::sequence()
            ->push(['total' => 250, 'orders' => [$this->order('CS 04 2W', '236114179281')]], 200)
            ->push(['errors' => []], 500)
            ->push(['errors' => []], 500)
            ->push(['errors' => []], 500)]);

        $r = $this->probe()->recentSales('ebay2');

        $this->assertFalse($r['ok'], 'a half-read order list must never be used');
        $this->assertSame([], $r['by_sku']);
    }

    public function test_it_pages_through_all_orders(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.ebay.com/sell/fulfillment/v1/order*' => Http::sequence()
            ->push(['total' => 250, 'orders' => [$this->order('CS 04 2W', '236114179281')]], 200)
            ->push(['total' => 250, 'orders' => [$this->order('CS 06 2W', '235983162568')]], 200)]);

        $r = $this->probe()->recentSales('ebay2');

        $this->assertTrue($r['ok']);
        $this->assertSame(2, $r['orders']);
        $this->assertSame(2, $r['attempts']);
        $this->assertSame(1, $r['by_sku'][$this->norm('CS 06 2W')]);
    }

    private function norm(string $sku): string
    {
        return \App\Models\ShopifySku::normalizeSkuForShopifyLookup($sku);
    }
}
