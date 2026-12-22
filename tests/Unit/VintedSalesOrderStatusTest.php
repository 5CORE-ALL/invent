<?php

namespace Tests\Unit;

use App\Http\Controllers\Sales\VintedSalesController;
use PHPUnit\Framework\TestCase;

class VintedSalesOrderStatusTest extends TestCase
{
    public function test_delivery_yes_is_delivered_even_when_payment_is_yes(): void
    {
        $this->assertSame('Delivered', VintedSalesController::orderStatusFromConfirmations('Yes', 'Yes'));
        $this->assertSame('Delivered', VintedSalesController::orderStatusFromConfirmations('No', 'Yes'));
    }

    public function test_payment_yes_without_delivery_is_paid(): void
    {
        $this->assertSame('Paid', VintedSalesController::orderStatusFromConfirmations('Yes', ''));
        $this->assertSame('Paid', VintedSalesController::orderStatusFromConfirmations('Yes', 'No'));
    }

    public function test_unset_or_no_confirmations_are_pending(): void
    {
        $this->assertSame('Pending', VintedSalesController::orderStatusFromConfirmations('', ''));
        $this->assertSame('Pending', VintedSalesController::orderStatusFromConfirmations('No', 'No'));
    }
}
