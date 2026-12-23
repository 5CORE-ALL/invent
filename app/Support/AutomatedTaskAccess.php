<?php

namespace App\Support;

use App\Models\User;
use App\Policies\TaskPolicy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Authorization for automate_tasks templates (the Automated Tasks tab).
 * Scheduling and execution jobs do not use this — they run as the system.
 */
class AutomatedTaskAccess
{
    public static function hasAdminAccess(?User $user): bool
    {
        return TaskPolicy::userHasAutomatedTaskAdminAccess($user);
    }

    public static function visibleTasks(User $user): Collection
    {
        $tasks = DB::table('automate_tasks')->orderByDesc('id')->get();

        return self::filterVisible($user, $tasks);
    }

    /**
     * @param  iterable<int, object>  $tasks
     */
    public static function filterVisible(User $user, iterable $tasks): Collection
    {
        // Templates written by an ATE rule are auto-generated: they are not listed on this page.
        // Every signed-in user can see every template so they can edit its links.
        // Full edit and delete stay limited to the assignor / automated-task admins.
        return collect($tasks)->filter(fn ($task) => empty($task->ace_id))->values();
    }

    /**
     * @param  array<int, object>|null  $byId
     */
    public static function canView(User $user, object $task, ?array $byId = null): bool
    {
        if (TaskPolicy::userCanViewAutomatedTask($user, $task)) {
            return true;
        }

        return self::ancestorAllows($user, $task, $byId, 'view');
    }

    /**
     * @param  array<int, object>|null  $byId
     */
    public static function canModify(User $user, object $task, ?array $byId = null): bool
    {
        if (TaskPolicy::userCanModifyAutomatedTask($user, $task)) {
            return true;
        }

        return self::ancestorAllows($user, $task, $byId, 'modify');
    }

    /**
     * Link fields (L1, L2, Training, Video, Form, Checklist) may be edited by every signed-in user
     * on every template. Full-form editors keep that right through canModify.
     *
     * @param  array<int, object>|null  $byId
     */
    public static function canEditL2(User $user, object $task, ?array $byId = null): bool
    {
        return true;
    }

    /**
     * @param  array<int, object>|null  $byId
     */
    public static function canDelete(User $user, object $task, ?array $byId = null): bool
    {
        if (TaskPolicy::userCanDeleteAutomatedTask($user, $task)) {
            return true;
        }

        return self::ancestorAllows($user, $task, $byId, 'delete');
    }

    public static function find(int $id): ?object
    {
        $task = DB::table('automate_tasks')->where('id', $id)->first();

        return $task ?: null;
    }

    /**
     * @param  array<int, object>|null  $byId
     */
    private static function ancestorAllows(User $user, object $task, ?array $byId, string $ability): bool
    {
        $parentId = (int) ($task->parent_task_id ?? 0);
        $guard = 0;

        while ($parentId > 0 && $guard < 25) {
            $guard++;
            $parent = self::row($parentId, $byId);
            if (! $parent) {
                return false;
            }

            $allowed = match ($ability) {
                'modify' => TaskPolicy::userCanModifyAutomatedTask($user, $parent),
                'delete' => TaskPolicy::userCanDeleteAutomatedTask($user, $parent),
                default => TaskPolicy::userCanViewAutomatedTask($user, $parent),
            };
            if ($allowed) {
                return true;
            }

            $parentId = (int) ($parent->parent_task_id ?? 0);
        }

        return false;
    }

    /**
     * @param  array<int, object>|null  $byId
     */
    private static function row(int $id, ?array $byId): ?object
    {
        if ($byId !== null) {
            return $byId[$id] ?? null;
        }

        return self::find($id);
    }
}
