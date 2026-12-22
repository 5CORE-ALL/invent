<?php

namespace App\Services\Attendance;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * Clock Out reminder for Done tasks the person assigned and has not yet checked and deleted.
 *
 * By default they see the popup and may still clock out; with `attendance.done_tasks.must_clear`
 * they have to clear the tasks first. A problem while counting never traps anyone.
 */
class AttendanceDoneTasksService
{
    /**
     * @param  bool  $byOthersOnly  leave out tasks the person assigned only to themselves
     * @return array{count: int, must_clear: bool}|null null when there is nothing to clear
     */
    public function pending(User $user, bool $byOthersOnly = false): ?array
    {
        $email = strtolower(trim((string) $user->email));

        try {
            if ($email === '' || ! Schema::hasTable('tasks')) {
                return null;
            }
            $count = Task::query()
                ->where('status', 'Done')
                ->whereRaw('LOWER(TRIM(assignor)) = ?', [$email])
                ->when($byOthersOnly, fn ($q) => $q->whereRaw("LOWER(TRIM(COALESCE(assign_to, ''))) <> ?", [$email]))
                ->count();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        return $count > 0
            ? ['count' => $count, 'must_clear' => (bool) config('attendance.done_tasks.must_clear', false)]
            : null;
    }

    /** Builds older than `attendance.done_tasks.min_agent_version` do not have the popup. */
    public function enforcedForAgent(?string $agentVersion): bool
    {
        if (! (bool) config('attendance.done_tasks.required', true) || (string) $agentVersion === '') {
            return false;
        }

        return version_compare($agentVersion, (string) config('attendance.done_tasks.min_agent_version', '1.5.5'), '>=');
    }
}
