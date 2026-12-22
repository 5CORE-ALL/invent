<?php

namespace Tests\Feature;

use App\Support\AutomatedTaskImmediateFirer;
use App\Support\TaskBusinessTime;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AutomatedTaskImmediateFirerTest extends TestCase
{
    private int $templateId = 0;

    protected function tearDown(): void
    {
        if ($this->templateId > 0) {
            DB::table('tasks')->where('automate_task_id', $this->templateId)->delete();
            DB::table('automate_tasks')->where('id', $this->templateId)->delete();
        }

        parent::tearDown();
    }

    public function test_new_daily_template_creates_todays_instance_immediately(): void
    {
        $title = 'Immediate fire test '.uniqid();
        $this->templateId = (int) DB::table('automate_tasks')->insertGetId([
            'title' => $title,
            'group' => 'TEST-IMMEDIATE-FIRE',
            'priority' => 'Normal',
            'description' => 'first instance should appear now',
            'eta_time' => 10,
            'assignor' => 'mgr-operations@5core.com',
            'assign_to' => 'ecomm1@5core.com',
            'schedule_type' => 'daily',
            'schedule_time' => '12:00:00',
            'schedule_days' => '',
            'status' => 'Todo',
            'order' => 0,
            'workspace' => 0,
            'split_tasks' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $task = AutomatedTaskImmediateFirer::fireTemplate($this->templateId);

        $this->assertNotNull($task);
        $this->assertSame(1, (int) $task->is_automate_task);
        $this->assertSame($this->templateId, (int) $task->automate_task_id);
        $this->assertSame('daily', strtolower((string) $task->schedule_type));
        $this->assertStringContainsString($title, (string) $task->title);
        $this->assertSame('ecomm1@5core.com', (string) $task->assign_to);

        $again = AutomatedTaskImmediateFirer::fireTemplate($this->templateId);
        $this->assertNull($again);
        $this->assertSame(1, DB::table('tasks')->where('automate_task_id', $this->templateId)->whereNull('deleted_at')->count());

        $dayStart = TaskBusinessTime::todayStart()->format('Y-m-d H:i:s');
        $dayEnd = TaskBusinessTime::todayEnd()->format('Y-m-d H:i:s');
        $this->assertTrue(
            DB::table('tasks')
                ->where('automate_task_id', $this->templateId)
                ->whereNull('deleted_at')
                ->where(function ($q) use ($dayStart, $dayEnd) {
                    $q->whereBetween('start_date', [$dayStart, $dayEnd])
                        ->orWhereBetween('created_at', [$dayStart, $dayEnd]);
                })
                ->exists()
        );
    }
}
