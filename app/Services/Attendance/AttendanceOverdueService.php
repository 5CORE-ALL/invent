<?php

namespace App\Services\Attendance;

use App\Models\OverdueDeclaration;
use App\Models\PerformanceReview;
use App\Models\User;
use App\Support\TaskBusinessTime;
use App\Support\UserOverdueNudge;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Overdue-task gate for the desktop attendance app.
 *
 * Someone with overdue tasks has to declare, once a day, that they will fix them before they can
 * clock out. A problem while reading the figures never traps anyone: the gate just stays open.
 */
class AttendanceOverdueService
{
    public const DECLARATION = 'I declare that I will take care of my overdue tasks and fix them.';

    /**
     * The figures to show when a declaration is still needed today, otherwise null.
     *
     * @return array{current: int, average: float|null, days_late: float|null, score: float|null, declaration: string}|null
     */
    public function pending(User $user): ?array
    {
        try {
            if (! Schema::hasTable('overdue_declarations') || $this->declaredToday($user)) {
                return null;
            }
            $current = $this->currentOverdue($user);
            if ($current <= 0) {
                return null;
            }
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        return [
            'current' => $current,
            'average' => $this->optional(fn () => $this->averageOverdue($user)),
            'days_late' => $this->optional(fn () => $this->averageDaysLate($user)),
            'score' => $this->optional(fn () => $this->averageScore($user)),
            'declaration' => self::DECLARATION,
        ];
    }

    public function declare(User $user): void
    {
        $figures = $this->pending($user);
        if ($figures === null) {
            return;
        }

        OverdueDeclaration::query()->insertOrIgnore([
            'user_id' => $user->id,
            'declared_on' => now()->toDateString(),
            'current_overdue' => $figures['current'],
            'average_overdue' => $figures['average'],
            'average_days_late' => $figures['days_late'],
            'average_score' => $figures['score'],
            'declaration' => self::DECLARATION,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Builds older than `attendance.overdue.min_agent_version` have no popup to declare in. */
    public function enforcedForAgent(?string $agentVersion): bool
    {
        if (! (bool) config('attendance.overdue.required', true) || (string) $agentVersion === '') {
            return false;
        }

        return version_compare($agentVersion, (string) config('attendance.overdue.min_agent_version', '1.5.4'), '>=');
    }

    protected function currentOverdue(User $user): int
    {
        return UserOverdueNudge::countForUser($user);
    }

    /** Mean of the overdue count saved for this person each day over the last 30 days. */
    protected function averageOverdue(User $user): ?float
    {
        if (! Schema::hasTable('task_overdue_history')) {
            return null;
        }
        $avg = DB::table('task_overdue_history')
            ->where('user_id', $user->id)
            ->where('snap_date', '>=', TaskBusinessTime::today()->subDays(29)->toDateString())
            ->avg('overdue');

        return $avg === null ? null : round((float) $avg, 1);
    }

    protected function averageDaysLate(User $user): ?float
    {
        return UserOverdueNudge::averageDaysForUser($user);
    }

    /** Same "AVG SCORE" (out of 5) as the /tasks page. */
    protected function averageScore(User $user): ?float
    {
        if (! Schema::hasTable('performance_reviews')) {
            return null;
        }
        $avg = PerformanceReview::query()
            ->where('employee_id', $user->id)
            ->where('is_completed', true)
            ->avg('normalized_score');

        return $avg === null ? null : round((float) $avg, 2);
    }

    private function declaredToday(User $user): bool
    {
        return OverdueDeclaration::query()
            ->where('user_id', $user->id)
            ->whereDate('declared_on', now()->toDateString())
            ->exists();
    }

    private function optional(\Closure $read): ?float
    {
        try {
            return $read();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
