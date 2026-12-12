<?php

namespace Tests\Unit;

use App\Support\Ebay2PromotedBudgetCap;
use PHPUnit\Framework\TestCase;

class Ebay2PromotedBudgetCapTest extends TestCase
{
    private const RULE = [
        'enabled' => true,
        'acos_from' => 25,
        'acos_cap' => 5,
        'high_acos_from' => 45,
        'high_acos_cap' => 2,
        'dil_above' => 50,
        'dil_cap' => 3,
    ];

    public function test_caps_are_off_by_default_and_never_raise_a_suggestion(): void
    {
        $this->assertSame(8, Ebay2PromotedBudgetCap::apply(Ebay2PromotedBudgetCap::DEFAULTS, 8, 100, 60));
        $this->assertSame(1, Ebay2PromotedBudgetCap::apply(self::RULE, 1, 100, 60));
        $this->assertNull(Ebay2PromotedBudgetCap::apply(self::RULE, null, 100, 60));
        $this->assertSame(0, Ebay2PromotedBudgetCap::apply(self::RULE, 0, 100, 60));
    }

    public function test_acos_is_inclusive_and_dil_is_strict_with_the_lower_cap_winning(): void
    {
        $this->assertSame(8, Ebay2PromotedBudgetCap::apply(self::RULE, 8, 24.9, 50));
        $this->assertSame(5, Ebay2PromotedBudgetCap::apply(self::RULE, 8, 25, 50));
        $this->assertSame(3, Ebay2PromotedBudgetCap::apply(self::RULE, 8, 44.9, 50.01));
        $this->assertSame(2, Ebay2PromotedBudgetCap::apply(self::RULE, 8, 45, 60));
    }

    public function test_missing_metrics_are_skipped_and_zero_is_a_valid_cap(): void
    {
        $rule = ['acos_from' => 0, 'acos_cap' => 0] + self::RULE;
        $this->assertSame(8, Ebay2PromotedBudgetCap::apply($rule, 8, null, null));
        $this->assertSame(3, Ebay2PromotedBudgetCap::apply($rule, 8, null, 51));
        $this->assertSame(0, Ebay2PromotedBudgetCap::apply($rule, 8, 0, null));
    }
}
