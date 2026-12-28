<?php

namespace App\Support;

use App\Models\Task;
use App\Services\TaskWhatsAppNotificationService;
use App\Support\Ace\AceEngine;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Create the first live instance of a newly saved automate_tasks template.
 * Later instances still come from the daily / weekly / monthly scheduler.
 */
class AutomatedTaskImmediateFirer
{
    /**
     * Fire $automateTaskId now if it has no instance yet today.
     * Returns the new task, or null when the template is skipped.
     */
    public static function fireTemplate(int $automateTaskId): ?Task
    {
        if ($automateTaskId < 1 || ! Schema::hasTable('automate_tasks') || ! Schema::hasTable('tasks')) {
            return null;
        }

        $autoTask = DB::table('automate_tasks')->where('id', $automateTaskId)->first();
        if (! $autoTask) {
            return null;
        }
        if (in_array((string) ($autoTask->status ?? ''), ['Done', 'Archived'], true)) {
            return null;
        }
        if (! AceEngine::templateMayFire($autoTask)) {
            return null;
        }
        if (Schema::hasColumn('automate_tasks', 'parent_task_id') && (int) ($autoTask->parent_task_id ?? 0) > 0) {
            return null;
        }

        TaskBusinessTime::applyDatabaseSession();
        $now = TaskBusinessTime::now();
        $scheduleType = strtolower(trim((string) ($autoTask->schedule_type ?? 'daily')));
        if (! in_array($scheduleType, ['daily', 'weekly', 'monthly'], true)) {
            $scheduleType = 'daily';
        }

        $assignTo = trim((string) ($autoTask->assign_to ?? ''));
        if ($assignTo === '') {
            $assignTo = trim((string) ($autoTask->assignor ?? ''));
        }
        if ($scheduleType === 'daily' && ! AutomatedTaskSchedule::dailyRunsOn($autoTask->schedule_days ?? '', strtolower($now->format('D')), $assignTo)) {
            return null;
        }
        if (! AutomatedTaskSundayRule::allows($assignTo, $now)) {
            return null;
        }

        $dayStart = TaskBusinessTime::todayStart();
        $dayEnd = TaskBusinessTime::todayEnd();
        $dayStartStr = $dayStart->format('Y-m-d H:i:s');
        $dayEndStr = $dayEnd->format('Y-m-d H:i:s');
        $today = $now->toDateString();
        $lockKey = substr('inv_imm_'.$automateTaskId.'_'.str_replace('-', '', $today), 0, 64);
        $lockHeld = false;

        if (DB::getDriverName() === 'mysql') {
            $lockRow = DB::selectOne('SELECT GET_LOCK(?, 30) AS acquired', [$lockKey]);
            $acquired = isset($lockRow->acquired) ? (int) $lockRow->acquired : 0;
            if ($acquired !== 1) {
                return null;
            }
            $lockHeld = true;
        }

        try {
            $alreadyExists = DB::table('tasks')
                ->where('automate_task_id', $autoTask->id)
                ->whereNull('deleted_at')
                ->where(function ($q) use ($dayStartStr, $dayEndStr) {
                    $q->whereBetween('start_date', [$dayStartStr, $dayEndStr])
                        ->orWhereBetween('created_at', [$dayStartStr, $dayEndStr]);
                })
                ->exists();
            if ($alreadyExists) {
                return null;
            }

            $scheduleTime = (string) ($autoTask->schedule_time ?: ($scheduleType === 'daily' ? TaskBusinessTime::dailyGenerateTime() : '12:00'));
            $startDate = $now->copy();
            $dueDate = $startDate->copy()->addDays(TaskBusinessTime::completionWindowDays($scheduleType));

            $taskData = [
                'task_id' => '',
                'title' => ($autoTask->title ?? 'Task').' [Auto: '.$now->format('d-M-y').']',
                'group' => $autoTask->group,
                'priority' => $autoTask->priority,
                'description' => $autoTask->description,
                'eta_time' => $autoTask->eta_time ?? 0,
                'etc_done' => 0,
                'is_missed' => 0,
                'is_missed_track' => 0,
                'is_automate_task' => 1,
                'completion_date' => $dueDate,
                'completion_day' => 0,
                'start_date' => $startDate,
                'due_date' => $dueDate,
                'split_tasks' => $autoTask->split_tasks ?? 0,
                'assign_to' => $assignTo ?: null,
                'assignor' => $autoTask->assignor,
                'link1' => $autoTask->link1 ?? null,
                'link2' => $autoTask->link2 ?? null,
                'link3' => $autoTask->link3 ?? null,
                'link4' => $autoTask->link4 ?? null,
                'link5' => $autoTask->link5 ?? null,
                'link6' => $autoTask->link6 ?? null,
                'link7' => $autoTask->link7 ?? null,
                'link8' => $autoTask->link8 ?? null,
                'link9' => $autoTask->link9 ?? null,
                'image' => $autoTask->image ?? null,
                'automate_task_id' => $autoTask->id,
                'task_type' => 'automate_task',
                'schedule_type' => $scheduleType,
                'schedule_time' => $scheduleTime,
                'status' => 'Todo',
                'rework_reason' => '',
                'delete_rating' => 0,
                'delete_feedback' => '',
                'order' => $autoTask->order ?? 0,
                'workspace' => $autoTask->workspace ?? 0,
                'is_data_from' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (Schema::hasColumn('tasks', 'parent_task_id')) {
                $taskData['parent_task_id'] = null;
            }
            if (Schema::hasColumn('tasks', 'subtask_order')) {
                $taskData['subtask_order'] = 0;
            }

            $taskData = AutomatedTaskChecklistIds::mergeIntoTaskInsert($taskData, (int) $autoTask->id);
            $taskData = TaskCounts::forInsert($taskData, $autoTask);
            $taskId = (int) DB::table('tasks')->insertGetId($taskData);
            $taskInstance = Task::find($taskId);

            $taskWhatsApp = app(TaskWhatsAppNotificationService::class);
            if ($taskInstance && $assignTo) {
                try {
                    $taskWhatsApp->notifyNewTaskAssigned($taskInstance);
                } catch (\Throwable $e) {
                    Log::warning('Task WhatsApp notify new assigned (immediate automated) failed: '.$e->getMessage(), [
                        'task_id' => $taskId,
                        'assign_to' => $assignTo,
                    ]);
                }
            }

            AutomatedTaskSubtaskFirer::fireChildren(
                (int) $autoTask->id,
                $taskId,
                $now instanceof Carbon ? $now : TaskBusinessTime::now(),
                $startDate,
                $dueDate,
                $scheduleType,
                $scheduleTime,
                $taskWhatsApp
            );

            return $taskInstance;
        } catch (\Throwable $e) {
            Log::warning('Immediate automated task fire failed for template #'.$automateTaskId.': '.$e->getMessage());

            return null;
        } finally {
            if ($lockHeld) {
                DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$lockKey]);
            }
        }
    }
}
