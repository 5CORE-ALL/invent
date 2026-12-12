<?php

namespace Tests\Unit;

use App\Services\ShippingPinZoneService;
use App\Services\Veeqo\VeeqoBillingCustomerZone;
use PHPUnit\Framework\TestCase;

class VeeqoBillingCustomerZoneTest extends TestCase
{
    public function test_customer_pin_comes_from_the_veeqo_delivery_address(): void
    {
        $zip = VeeqoBillingCustomerZone::zipFromOrder([
            'deliver_to' => ['zip' => '90210-1234', 'city' => 'Beverly Hills'],
        ]);

        $this->assertSame('90210-1234', $zip);
    }

    public function test_ebay_payload_postal_code_is_read_after_it_is_unwrapped(): void
    {
        $encoded = json_encode(json_encode([
            'fulfillmentStartInstructions' => [[
                'shippingStep' => ['shipTo' => ['contactAddress' => ['postalCode' => '10001']]],
            ]],
        ]));
        $payload = json_decode((string) $encoded, true);
        if (is_string($payload)) {
            $payload = json_decode($payload, true);
        }

        $this->assertSame('10001', VeeqoBillingCustomerZone::postalFromPayload($payload));
    }

    public function test_zones_run_from_1_through_9_by_distance_from_43311(): void
    {
        $zones = new ShippingPinZoneService;

        $this->assertSame('Zone 1', $zones->zoneFromDistance(20, 'OH'));
        $this->assertSame('Zone 2', $zones->zoneFromDistance(100, 'OH'));
        $this->assertSame('Zone 5', $zones->zoneFromDistance(800, 'TX'));
        $this->assertSame('Zone 8', $zones->zoneFromDistance(2000, 'CA'));
        $this->assertSame('Zone 9', $zones->zoneFromDistance(10, 'HI'));
    }
}
