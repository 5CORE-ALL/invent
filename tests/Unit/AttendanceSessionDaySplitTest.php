<?php

namespace Tests\Unit;

use App\Support\AttendanceSessionDaySplit;
use PHPUnit\Framework\TestCase;

class AttendanceSessionDaySplitTest extends TestCase
{
    public function test_overnight_session_puts_friday_activity_on_friday(): void
    {
        $split = AttendanceSessionDaySplit::allocate(29731, [
            '2026-12-10' => 6,
            '2026-12-11' => 2013,
        ]);

        $this->assertSame(29731, array_sum($split));
        $this->assertGreaterThan(8 * 3600 - 120, $split['2026-12-11']);
        $this->assertLessThan(120, $split['2026-12-10']);
        $this->assertSame(8, intdiv($split['2026-12-11'], 3600));
    }

    public function test_same_day_session_keeps_all_seconds_on_that_day(): void
    {
        $split = AttendanceSessionDaySplit::allocate(23599, [
            '2026-12-10' => 900,
        ]);

        $this->assertSame(['2026-12-10' => 23599], $split);
    }
}
