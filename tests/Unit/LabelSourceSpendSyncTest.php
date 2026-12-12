<?php

namespace Tests\Unit;

use App\Services\Veeqo\LabelSourceSpendSync;
use App\Services\Veeqo\PlatformChargebackCsvImport;
use PHPUnit\Framework\TestCase;

class LabelSourceSpendSyncTest extends TestCase
{
    public function test_shopify_label_purchase_becomes_a_positive_label_cost(): void
    {
        $row = (object) [
            'transaction_id' => 'shopify_csv:abc:1',
            'description' => PlatformChargebackCsvImport::SHOPIFY_LABEL,
            'transaction_type' => 'shipping_fee',
            'transaction_status' => 'Billed',
            'posted_at' => '2026-12-01 10:00:00',
            'order_number' => '1001',
            'total_amount' => -8.45,
            'carrier' => 'USPS',
            'service' => 'Ground Advantage',
            'currency' => 'USD',
            'item_types' => 'Bronx, New York',
        ];

        $mapped = LabelSourceSpendSync::fromChargeback($row, 'Shopify');

        $this->assertSame('Shopify', $mapped['label_source']);
        $this->assertSame('shopify:shopify_csv:abc:1', $mapped['external_key']);
        $this->assertSame(8.45, $mapped['label_cost']);
        $this->assertSame(0, $mapped['surcharge_total']);
        $this->assertSame(8.45, $mapped['total_cost']);
        $this->assertSame('1001', $mapped['order_number']);
        $this->assertNull($mapped['tracking_number']);
    }

    public function test_shopify_adjustment_is_a_surcharge_and_still_counts_as_spend(): void
    {
        $row = (object) [
            'transaction_id' => 'shopify_csv:adj:1',
            'description' => PlatformChargebackCsvImport::SHOPIFY_ADJUSTMENT,
            'transaction_type' => 'shipping_fee',
            'transaction_status' => 'Billed',
            'posted_at' => '2026-12-02',
            'order_number' => '1002',
            'total_amount' => -1.2,
            'carrier' => null,
            'service' => null,
            'currency' => 'USD',
            'item_types' => null,
        ];

        $mapped = LabelSourceSpendSync::fromChargeback($row, 'Shopify');

        $this->assertSame(0, $mapped['label_cost']);
        $this->assertSame(1.2, $mapped['surcharge_total']);
        $this->assertSame(1.2, $mapped['total_cost']);
    }

    public function test_goshippo_credit_reduces_spend(): void
    {
        $row = (object) [
            'transaction_id' => 'shippo_csv:credit:1',
            'description' => PlatformChargebackCsvImport::SHIPPO_SURCHARGE,
            'transaction_type' => 'LABEL_SURCHARGE',
            'transaction_status' => 'Paid',
            'posted_at' => '2026-12-03 04:00:00',
            'order_number' => '2002',
            'total_amount' => 3.5,
            'carrier' => 'usps',
            'service' => 'Ground Advantage',
            'currency' => 'USD',
            'item_types' => '9400111899223344556677',
        ];

        $mapped = LabelSourceSpendSync::fromChargeback($row, 'GoShippo');

        $this->assertSame('GoShippo', $mapped['label_source']);
        $this->assertSame(-3.5, $mapped['total_cost']);
        $this->assertSame('9400111899223344556677', $mapped['tracking_number']);
    }

    public function test_fourseller_gofo_label_keeps_the_logistics_fee_and_buyer_shipping(): void
    {
        $order = (object) [
            'order_number' => 'AMZ-1',
            'platform' => 'Amazon',
            'shop_name' => '5 Core',
            'platform_order_status' => 'Shipped',
            'create_time' => '2026-12-01 09:00:00',
            'shipped_time' => '2026-12-02 09:00:00',
            'tracking_no' => 'GFUS123456789',
            'shipping_service' => 'GOFO Parcel',
            'fulfilment_type' => 'Seller',
            'shipping_warehouse' => 'Ohio',
            'weight' => 1.5,
            'weight_unit' => 'lb',
            'zip_code' => '90210',
            'total_shipping_fee' => 6.99,
            'logistics_shipping_fee' => 4.25,
            'order_total' => 40,
            'subtotal' => 33.01,
            'currency' => 'USD',
        ];
        $lines = [
            (object) ['stock_sku' => 'SKU-A', 'shop_sku' => 'SHOP-A', 'quantity' => 2],
            (object) ['stock_sku' => 'SKU-A', 'shop_sku' => 'SHOP-A', 'quantity' => 1],
            (object) ['stock_sku' => '', 'shop_sku' => 'SKU-B', 'quantity' => 1],
        ];

        $mapped = LabelSourceSpendSync::fromFourSeller($order, $lines);

        $this->assertSame('4Seller', $mapped['label_source']);
        $this->assertSame('4seller:AMZ-1', $mapped['external_key']);
        $this->assertSame('GOFO', $mapped['carrier_name']);
        $this->assertSame('GOFO', $mapped['sub_carrier_id']);
        $this->assertSame(4.25, $mapped['label_cost']);
        $this->assertSame(4.25, $mapped['total_cost']);
        $this->assertSame(6.99, $mapped['order_delivery_cost']);
        $this->assertSame('90210', $mapped['customer_zip']);
        $this->assertSame('SKU-A, SKU-B', $mapped['skus']);
        $this->assertSame('[{"sku":"SKU-A","qty":3},{"sku":"SKU-B","qty":1}]', $mapped['order_lines']);
    }

    public function test_fourseller_row_without_a_fee_or_tracking_is_skipped(): void
    {
        $order = (object) [
            'order_number' => 'NO-LABEL',
            'tracking_no' => '',
            'logistics_shipping_fee' => null,
            'shipping_service' => null,
            'fulfilment_type' => null,
        ];

        $this->assertNull(LabelSourceSpendSync::fromFourSeller($order, []));
    }
}
