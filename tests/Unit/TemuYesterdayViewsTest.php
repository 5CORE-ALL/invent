<?php

namespace Tests\Unit;

use App\Services\Support\YesterdayViewsService;
use PHPUnit\Framework\TestCase;

class TemuYesterdayViewsTest extends TestCase
{
    public function test_weekly_sheet_dates_are_not_treated_as_daily(): void
    {
        $this->assertFalse(YesterdayViewsService::temuSheetDatesAreDaily([
            '2026-10-05',
            '2026-10-12',
            '2026-10-19',
            '2026-10-26',
        ]));
    }

    public function test_consecutive_sheet_dates_are_daily(): void
    {
        $this->assertTrue(YesterdayViewsService::temuSheetDatesAreDaily([
            '2026-12-20',
            '2026-12-21',
            '2026-12-22',
            '2026-12-23',
        ]));
    }

    public function test_partial_l1_is_rejected_against_sheet_daily_average(): void
    {
        $this->assertTrue(YesterdayViewsService::temuL1LooksPartial(2, 451));
        $this->assertFalse(YesterdayViewsService::temuL1LooksPartial(400, 451));
        $this->assertFalse(YesterdayViewsService::temuL1LooksPartial(2, 20));
    }
}
