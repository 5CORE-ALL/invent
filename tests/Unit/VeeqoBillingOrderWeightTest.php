<?php

namespace Tests\Unit;

use App\Services\Veeqo\VeeqoBillingOrderWeight;
use PHPUnit\Framework\TestCase;

class VeeqoBillingOrderWeightTest extends TestCase
{
    public function test_total_weight_is_qty_times_act_wt_and_ship_recd_uses_that_slab(): void
    {
        $weight = new VeeqoBillingOrderWeight;
        $row = $weight->measure(
            [['sku' => 'A', 'qty' => 2]],
            ['A' => ['act' => 0.40, 'decl' => 0.50]],
            [
                'oz_6' => ['rate' => 5.25, 'slab_label' => '4.01–8 oz'],
                'oz_1599' => ['rate' => 8.00, 'slab_label' => '12.01–15.99 oz'],
            ]
        );

        $this->assertSame('A', $row['sku']);
        $this->assertSame(2, $row['qty']);
        $this->assertSame(0.4, $row['act_wt']);
        $this->assertSame(0.5, $row['decl_wt']);
        $this->assertSame(0.8, $row['total_weight']);
        $this->assertSame(8.0, $row['ship_recd']);
    }

    public function test_mixed_skus_use_one_rate_for_the_combined_weight(): void
    {
        $weight = new VeeqoBillingOrderWeight;
        $row = $weight->measure(
            [
                ['sku' => 'A', 'qty' => 1],
                ['sku' => 'B', 'qty' => 1],
            ],
            [
                'A' => ['act' => 0.20, 'decl' => 0.25],
                'B' => ['act' => 0.20, 'decl' => 0.25],
            ],
            [
                'oz_4' => ['rate' => 4.00, 'slab_label' => '0.01–4 oz'],
                'oz_6' => ['rate' => 6.50, 'slab_label' => '4.01–8 oz'],
            ]
        );

        $this->assertSame('A, B', $row['sku']);
        $this->assertSame('1, 1', $row['qty']);
        $this->assertSame('0.2, 0.2', $row['act_wt']);
        $this->assertSame(0.4, $row['total_weight']);
        $this->assertSame(6.5, $row['ship_recd']);
    }

    public function test_ship_triangle_when_received_is_below_spent(): void
    {
        $this->assertTrue(VeeqoBillingOrderWeight::shipShort(8.0, 9.0));
        $this->assertFalse(VeeqoBillingOrderWeight::shipShort(8.0, 8.0));
        $this->assertFalse(VeeqoBillingOrderWeight::shipShort(8.0, 7.0));
        $this->assertFalse(VeeqoBillingOrderWeight::shipShort(null, 7.0));
        $this->assertFalse(VeeqoBillingOrderWeight::shipShort(8.0, null));
    }
}
