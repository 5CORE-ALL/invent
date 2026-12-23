<?php

use App\Support\AutomatedTaskSchedule;
use App\Support\AutomatedTaskSundayRule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('automate_tasks')) {
            return;
        }

        $rows = DB::table('automate_tasks')
            ->whereRaw('LOWER(schedule_type) = ?', ['daily'])
            ->get(['id', 'assign_to', 'assignor', 'schedule_days']);

        foreach ($rows as $row) {
            $assignTo = trim((string) ($row->assign_to ?? ''));
            if ($assignTo === '') {
                $assignTo = trim((string) ($row->assignor ?? ''));
            }
            if (AutomatedTaskSundayRule::assigneeWorksSunday($assignTo)) {
                continue;
            }

            $next = AutomatedTaskSchedule::dailyDaysForAssignee($row->schedule_days ?? '', $assignTo);
            if ($next === trim((string) ($row->schedule_days ?? ''))) {
                continue;
            }

            DB::table('automate_tasks')->where('id', $row->id)->update([
                'schedule_days' => $next,
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Sunday week-off days are not restored to "every day".
    }
};
