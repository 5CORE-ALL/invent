<?php

namespace App\Services\Attendance;

use App\Models\Task;
use App\Models\User;
use App\Support\TaskBusinessTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clock Out reminder to assign tasks in the Task Manager, for someone who has assigned none today.
 *
 * A reminder only: they may always clock out. A problem while checking never traps anyone.
 */
class AttendanceAssignTaskService
{
    /**
     * @return array{last_assigned: ?string}|null null when they have assigned a task today
     */
    public function pending(User $user): ?array
    {
        $email = strtolower(trim((string) $user->email));

        try {
            if ($email === '' || ! Schema::hasTable('tasks')) {
                return null;
            }
            $last = $this->lastAssignedAt($email);
            $startOfToday = now(TaskBusinessTime::tz())->startOfDay();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        if ($last !== null && $last->greaterThanOrEqualTo($startOfToday)) {
            return null;
        }

        return ['last_assigned' => $last?->setTimezone(TaskBusinessTime::tz())->format('d M Y')];
    }

    /** Builds older than `attendance.assign_task.min_agent_version` do not have the popup. */
    public function enforcedForAgent(?string $agentVersion): bool
    {
        if (! (bool) config('attendance.assign_task.required', true) || (string) $agentVersion === '') {
            return false;
        }

        return version_compare($agentVersion, (string) config('attendance.assign_task.min_agent_version', '1.5.8'), '>=');
    }

    /**
     * When this person last gave out a task by hand. Tasks the scheduler generates do not count, but
     * setting up a recurring task does. A task they have since deleted was still assigned.
     */
    private function lastAssignedAt(string $email): ?Carbon
    {
        $times = [
            Task::withTrashed()
                ->whereRaw('LOWER(TRIM(assignor)) = ?', [$email])
                ->where(fn ($q) => $q->whereNull('is_automate_task')->orWhere('is_automate_task', 0))
                ->max('created_at'),
        ];
        if (Schema::hasTable('automate_tasks')) {
            $times[] = DB::table('automate_tasks')->whereRaw('LOWER(TRIM(assignor)) = ?', [$email])->max('created_at');
        }

        $latest = max(array_map('strval', $times));

        return $latest === '' ? null : Carbon::parse($latest, config('app.timezone'));
    }
}
