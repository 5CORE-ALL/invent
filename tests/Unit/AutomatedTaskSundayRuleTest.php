<?php

namespace Tests\Unit;

use App\Support\AutomatedTaskSundayRule;
use Carbon\Carbon;
use Tests\TestCase;

class AutomatedTaskSundayRuleTest extends TestCase
{
    public function test_sunday_start_date_is_detected_on_the_office_calendar(): void
    {
        $this->assertTrue(AutomatedTaskSundayRule::dateIsSunday('2026-12-20 12:00:00'));
        $this->assertFalse(AutomatedTaskSundayRule::dateIsSunday('2026-12-21 12:00:00'));
        $this->assertFalse(AutomatedTaskSundayRule::dateIsSunday(null));
    }

    public function test_sunday_off_applies_to_india_assignees_and_not_to_candy(): void
    {
        $this->assertTrue(AutomatedTaskSundayRule::isSundayOffTask(
            '2026-12-20 12:00:00',
            'mgr-operations@5core.com'
        ));
        $this->assertFalse(AutomatedTaskSundayRule::isSundayOffTask(
            '2026-12-20 12:00:00',
            'purchase@5core.com'
        ));
        $this->assertFalse(AutomatedTaskSundayRule::isSundayOffTask(
            '2026-12-21 12:00:00',
            'mgr-operations@5core.com'
        ));
    }

    public function test_allows_still_blocks_sunday_for_india_assignees(): void
    {
        $sunday = Carbon::parse('2026-12-20 12:00:00', 'Asia/Kolkata');
        $monday = Carbon::parse('2026-12-21 12:00:00', 'Asia/Kolkata');

        $this->assertFalse(AutomatedTaskSundayRule::allows('mgr-operations@5core.com', $sunday));
        $this->assertTrue(AutomatedTaskSundayRule::allows('purchase@5core.com', $sunday));
        $this->assertTrue(AutomatedTaskSundayRule::allows('mgr-operations@5core.com', $monday));
    }

    public function test_sunday_off_daily_task_is_not_a_missed_sunday_work_task(): void
    {
        $this->assertTrue(AutomatedTaskSundayRule::isSundayOffTask(
            '2026-12-20 12:00:00',
            'mgr-operations@5core.com'
        ));
        $this->assertFalse(AutomatedTaskSundayRule::isSundayOffTask(
            '2026-12-20 12:00:00',
            'sourcing1@5core.com'
        ));
    }

    public function test_sunday_off_assignees_get_monday_to_saturday_daily_days(): void
    {
        $this->assertSame(
            'Mon,Tue,Wed,Thu,Fri,Sat',
            \App\Support\AutomatedTaskSchedule::dailyDaysForAssignee('', 'mgr-operations@5core.com')
        );
        $this->assertSame('', \App\Support\AutomatedTaskSchedule::dailyDaysForAssignee('', 'purchase@5core.com'));
        $this->assertFalse(\App\Support\AutomatedTaskSchedule::dailyRunsOn('', 'sun', 'mgr-operations@5core.com'));
        $this->assertTrue(\App\Support\AutomatedTaskSchedule::dailyRunsOn('', 'sun', 'purchase@5core.com'));
    }
}
