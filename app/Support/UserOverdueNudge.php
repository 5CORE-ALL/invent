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
            $sql = self::overdueSql($email, $minOverdueDays);

            $assigneeOverdue = (int) self::assigneeQuery($email)->whereRaw($sql['case'])->count();
            $assignorOverdue = (int) self::assignorDoneQuery($email)->whereRaw($sql['case'])->count();

            return $assigneeOverdue + $assignorOverdue;
        });
    }

    /**
     * Average number of days the user's overdue tasks are past due (same task set and overdue rules as
     * {@see countForUser()}, same day count as the Avg Overdue badge on /tasks: 1 on the first overdue day).
     * Null when the user has no overdue task.
     */
    public static function averageDaysForUser(?User $user): ?float
    {
        if (! $user) {
            return null;
        }

        $email = strtolower(trim((string) $user->email));
        if ($email === '') {
            return null;
        }

        $cacheKey = 'overdue_avg_days_v1_'.$user->id.'_'.TaskBusinessTime::overdueToday()->toDateString();

        $avg = Cache::remember($cacheKey, now()->addMinutes(2), function () use ($email) {
            $sql = self::overdueSql($email, 0);
            $today = $sql['today'];
            $daysExpr = "GREATEST(1, DATEDIFF({$today}, {$sql['red_on']}) + 1)";

            $count = 0;
            $sum = 0.0;
            foreach ([self::assigneeQuery($email), self::assignorDoneQuery($email)] as $query) {
                $row = $query->whereRaw($sql['case'])
                    ->selectRaw("COUNT(*) AS c, COALESCE(SUM({$daysExpr}), 0) AS s")
                    ->toBase()
                    ->first();
                $count += (int) ($row->c ?? 0);
                $sum += (float) ($row->s ?? 0);
            }

            return $count > 0 ? round($sum / $count, 1) : -1.0;
        });

        return $avg < 0 ? null : (float) $avg;
    }

    /** Tasks assigned to this user: any status (Done included) stays overdue until it is deleted. */
    private static function assigneeQuery(string $email)
    {
        return Task::query()
            ->where('status', '!=', 'Archived')
            ->whereNotNull('start_date')
            ->where(function ($q) use ($email) {
                $q->whereRaw('LOWER(TRIM(assign_to)) = ?', [$email])
                    ->orWhereRaw('LOWER(assign_to) LIKE ?', [$email.',%'])
                    ->orWhereRaw('LOWER(assign_to) LIKE ?', ['%,'.$email])
                    ->orWhereRaw('LOWER(assign_to) LIKE ?', ['%,'.$email.',%']);
            });
    }

    /**
     * Done tasks this user assigned and has not checked and deleted: overdue for the assignor too
     * (not counted twice when the assignor is also an assignee).
     */
    private static function assignorDoneQuery(string $email)
    {
        return Task::query()
            ->where('status', 'Done')
            ->whereNotNull('start_date')
            ->whereRaw('LOWER(TRIM(assignor)) = ?', [$email])
            ->whereRaw('LOWER(COALESCE(assign_to, \'\')) NOT LIKE ?', ['%'.$email.'%']);
    }

    /**
     * SQL pieces for the overdue rules: `case` (is overdue), `red_on` (first date the task turns red)
     * and `today` (quoted California date).
     *
     * @return array{case: string, red_on: string, today: string}
     */
    private static function overdueSql(string $email, int $minOverdueDays): array
    {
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

            return ['case' => $overdueCase, 'red_on' => $due, 'today' => $today];
        }

        // Sourcing / Purchase group: TID + 15 days (created_at + 15 for weekly/monthly automated).
        $longDue = "DATE_ADD(DATE(CASE WHEN COALESCE(is_automate_task, 0) = 1 AND LOWER(COALESCE(schedule_type, '')) IN ('weekly', 'monthly') THEN COALESCE(created_at, start_date) ELSE start_date END), INTERVAL {$longDays} DAY)";
        $weeklyDue = "DATE_ADD(DATE(COALESCE(created_at, start_date)), INTERVAL {$days} DAY)";
        $long = $minOverdueDays > 0
            ? "{$longDue} < DATE_SUB({$today}, INTERVAL {$minOverdueDays} DAY)"
            : "{$longDue} <= {$today}";
        if ($minOverdueDays > 0) {
            $weekly = "{$weeklyDue} < DATE_SUB({$today}, INTERVAL {$minOverdueDays} DAY)";
            $regular = "DATE(DATE_ADD(DATE(start_date), INTERVAL 1 DAY)) < DATE_SUB({$today}, INTERVAL {$minOverdueDays} DAY)";
            $daily = "DATE(start_date) < DATE_SUB({$today}, INTERVAL {$minOverdueDays} DAY)";
        } else {
            $weekly = "{$weeklyDue} <= {$today}";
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

        // First date the task turns red: daily = TID + 1, regular = TID + 2, weekly/monthly = created + N.
        $redOn = "(CASE
                    WHEN LOWER(TRIM(COALESCE(`group`, ''))) IN ({$longGroups})
                    THEN {$longDue}
                    WHEN COALESCE(is_automate_task, 0) = 1
                         AND LOWER(COALESCE(schedule_type, '')) IN ('weekly', 'monthly')
                    THEN {$weeklyDue}
                    WHEN COALESCE(is_automate_task, 0) = 1
                         AND LOWER(COALESCE(schedule_type, '')) = 'daily'
                    THEN DATE_ADD(DATE(start_date), INTERVAL 1 DAY)
                    ELSE DATE_ADD(DATE(start_date), INTERVAL 2 DAY)
                END)";

        return ['case' => $overdueCase, 'red_on' => $redOn, 'today' => $today];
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
