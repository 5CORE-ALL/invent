<?php

namespace App\Support;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

final class UserOverdueNudge
{
    public const NUDGE_MIN_OVERDUE_DAYS = 3;

    /**
     * @return list<string>
     */
    public static function messages(): array
    {
        return [
            'Clear these overdues today. People who stay on time are first in line for promotions and incentives.',
            'Every overdue task slows your growth. Close them now to stay eligible for promotions and incentive rewards.',
            'Don\'t let overdues block your next promotion. A clean task list is how incentives get earned.',
            'Promotions and incentives follow consistency. Bring this overdue count down and keep it down.',
            'Avoid overdues to stay in the running for promotions and the incentive bag. Start with the oldest ones today.',
        ];
    }

    public static function countForUser(?User $user, int $minOverdueDays = 0): int
    {
        if (! $user) {
            return 0;
        }

        $email = strtolower(trim((string) $user->email));
        if ($email === '') {
            return 0;
        }

        $minOverdueDays = max(0, $minOverdueDays);
        $cacheKey = 'overdue_nudge_count_v7_'.$user->id.'_'.$minOverdueDays.'_'.TaskBusinessTime::overdueToday()->toDateString();

        return (int) Cache::remember($cacheKey, now()->addMinutes(2), function () use ($email, $minOverdueDays) {
            TaskBusinessTime::applyDatabaseSession();
            $days = (int) TaskBusinessTime::weeklyMonthlyOverdueDays();
            $longDays = (int) TaskBusinessTime::longOverdueDays();
            $longGroups = TaskBusinessTime::longOverdueGroupsSql();
            $today = "'".TaskBusinessTime::overdueToday()->toDateString()."'";
            $ruleDays = TaskOverdueRules::allowedDaysForEmail($email);
            if ($ruleDays !== null) {
                $anchor = "DATE(CASE WHEN COALESCE(is_automate_task, 0) = 1 AND LOWER(COALESCE(schedule_type, '')) IN ('weekly', 'monthly') THEN COALESCE(created_at, start_date) ELSE start_date END)";
                $due = "DATE_ADD({$anchor}, INTERVAL {$ruleDays} DAY)";
                $overdueCase = $minOverdueDays > 0
                    ? "{$due} < DATE_SUB({$today}, INTERVAL {$minOverdueDays} DAY)"
                    : "{$due} <= {$today}";
            } else {
            // Sourcing / Purchase group: TID + 15 days (created_at + 15 for weekly/monthly automated).
            $longDue = "DATE_ADD(DATE(CASE WHEN COALESCE(is_automate_task, 0) = 1 AND LOWER(COALESCE(schedule_type, '')) IN ('weekly', 'monthly') THEN COALESCE(created_at, start_date) ELSE start_date END), INTERVAL {$longDays} DAY)";
            $long = $minOverdueDays > 0
                ? "{$longDue} < DATE_SUB({$today}, INTERVAL {$minOverdueDays} DAY)"
                : "{$longDue} <= {$today}";
            if ($minOverdueDays > 0) {
                $weekly = "DATE_ADD(DATE(COALESCE(created_at, start_date)), INTERVAL {$days} DAY) < DATE_SUB({$today}, INTERVAL {$minOverdueDays} DAY)";
                $regular = "DATE(DATE_ADD(DATE(start_date), INTERVAL 1 DAY)) < DATE_SUB({$today}, INTERVAL {$minOverdueDays} DAY)";
                $daily = "DATE(start_date) < DATE_SUB({$today}, INTERVAL {$minOverdueDays} DAY)";
            } else {
                $weekly = "DATE_ADD(DATE(COALESCE(created_at, start_date)), INTERVAL {$days} DAY) <= {$today}";
                $regular = "DATE(DATE_ADD(DATE(start_date), INTERVAL 1 DAY)) < {$today}";
                $daily = "DATE(start_date) < {$today}";
            }

            $overdueCase = "(CASE
                        WHEN LOWER(TRIM(COALESCE(`group`, ''))) IN ({$longGroups})
                        THEN {$long}
                        WHEN COALESCE(is_automate_task, 0) = 1
                             AND LOWER(COALESCE(schedule_type, '')) IN ('weekly', 'monthly')
                        THEN {$weekly}
                        WHEN COALESCE(is_automate_task, 0) = 1
                             AND LOWER(COALESCE(schedule_type, '')) = 'daily'
                        THEN {$daily}
                        ELSE {$regular}
                    END)";
            }

            // Tasks assigned to this user: any status (Done included) stays overdue until it is deleted.
            $assigneeOverdue = (int) Task::query()
                ->where('status', '!=', 'Archived')
                ->whereNotNull('start_date')
                ->where(function ($q) use ($email) {
                    $q->whereRaw('LOWER(TRIM(assign_to)) = ?', [$email])
                        ->orWhereRaw('LOWER(assign_to) LIKE ?', [$email.',%'])
                        ->orWhereRaw('LOWER(assign_to) LIKE ?', ['%,'.$email])
                        ->orWhereRaw('LOWER(assign_to) LIKE ?', ['%,'.$email.',%']);
                })
                ->whereRaw($overdueCase)
                ->count();

            // Done tasks this user assigned and has not checked and deleted: overdue for the assignor too
            // (not counted twice when the assignor is also an assignee).
            $assignorOverdue = (int) Task::query()
                ->where('status', 'Done')
                ->whereNotNull('start_date')
                ->whereRaw('LOWER(TRIM(assignor)) = ?', [$email])
                ->whereRaw('LOWER(COALESCE(assign_to, \'\')) NOT LIKE ?', ['%'.$email.'%'])
                ->whereRaw($overdueCase)
                ->count();

            return $assigneeOverdue + $assignorOverdue;
        });
    }

    public static function countForNudge(?User $user): int
    {
        return self::countForUser($user, self::NUDGE_MIN_OVERDUE_DAYS);
    }

    public static function shouldShow(?User $user): bool
    {
        return self::countForNudge($user) > 0;
    }
}
