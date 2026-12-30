<?php

namespace App\Http\Controllers;

use App\Models\DeletedTask;
use App\Models\PayrollEmployeeSalary;
use App\Models\SalaryProjection;
use App\Models\ScopeOfImprovement;
use App\Models\Task;
use App\Models\TeamMemberKpi;
use App\Models\User;
use App\Models\UserIncentive;
use App\Models\UserSalary;
use App\Services\Attendance\AttendanceTimelineService;
use App\Services\PayrollService;
use App\Support\AttendanceAccess;
use App\Support\Badges\BadgeDataCatalog;
use App\Support\DarL30Metrics;
use App\Support\AutomatedTaskSundayRule;
use App\Support\MissedPeriodMetrics;
use App\Support\TaskBusinessTime;
use App\Support\UserOverdueNudge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Floating "Salary" icon.
 *
 * - Every logged-in user sees ONLY their own current salary (same figures as the Salary page:
 *   Salary PP + Incr from their latest payroll month) and the future salary the company set for them.
 * - Only the configured setter (president@5core.com) can set / clear the future salary of any employee.
 */
class SalaryFabController extends Controller
{
    protected function isSetter(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $setter = strtolower(trim((string) config('payroll.future_salary.setter_email', 'president@5core.com')));

        return $setter !== '' && strtolower(trim((string) $user->email)) === $setter;
    }

    /** Latest payroll-sheet row per user (the figures the Salary page shows for the newest month). */
    protected function latestRows(array $userIds): Collection
    {
        if ($userIds === []) {
            return collect();
        }

        // Payroll months in chronological order.
        $months = \App\Models\PayrollMonth::query()
            ->orderBy('period_start')
            ->orderBy('id')
            ->get(['id', 'month_label'])
            ->values();
        $position = $months->pluck('id')->flip();

        // "Current" month = the running calendar month (e.g. November); when that month has no sheet
        // yet, the newest payroll month. "Next" month = the following calendar month (e.g. December),
        // whose increment is whatever is entered for it on the Payroll → Increment page.
        $currentLabel = now()->format('F Y');
        $nextLabel = now()->startOfMonth()->addMonth()->format('F Y');
        $anchor = $months->firstWhere('month_label', $currentLabel) ?? $months->last();
        $anchorPos = $anchor ? (int) $position->get($anchor->id) : -1;
        $next = $months->firstWhere('month_label', $nextLabel);

        $rows = PayrollEmployeeSalary::query()
            ->select('payroll_employee_salaries.*', 'payroll_months.month_label as month_label')
            ->join('payroll_months', 'payroll_months.id', '=', 'payroll_employee_salaries.payroll_month_id')
            ->whereIn('payroll_employee_salaries.user_id', $userIds)
            ->orderByDesc('payroll_months.period_start')
            ->orderByDesc('payroll_employee_salaries.id')
            ->get();

        // Increments saved ahead of time for the next month (Salary → Increment page).
        $nextRows = $next
            ? $rows->where('payroll_month_id', $next->id)->keyBy('user_id')
            : collect();

        // Each user's newest row that is not after the current month. An empty zero-hour row
        // (kept on the sheet because the user is active) must not hide their last known salary.
        $latest = $rows
            ->filter(fn ($r) => ($position->get($r->payroll_month_id) ?? PHP_INT_MAX) <= $anchorPos)
            ->reject(fn ($r) => ! $r->salary_pp_overridden
                && (float) $r->hours_worked <= 0
                && (float) $r->salary_pp + (float) $r->increment == 0.0)
            ->unique('user_id')
            ->keyBy('user_id');

        foreach ($latest as $userId => $row) {
            $nextRow = $nextRows->get($userId);
            $inc = $nextRow ? (float) $nextRow->increment : 0.0;

            $row->setAttribute('next_month_label', $nextLabel);
            $row->setAttribute('next_from_label', null);

            if ($inc > 0) {
                $row->setAttribute('next_increment', $inc);
                // Next month's pay rate = carried-forward base (this month's PP + Incr, unless the sheet
                // has a manual PP override) + the approved increment.
                $base = $nextRow->salary_pp_overridden
                    ? (float) $nextRow->salary_pp
                    : (float) $row->salary_pp + (float) $row->increment;
                $row->setAttribute('next_salary', $base + $inc);
            } elseif ((float) $row->increment > 0) {
                // Next month isn't entered yet: show the increment listed on the Increment page
                // (Payroll → Increment) for the current month.
                $row->setAttribute('next_increment', (float) $row->increment);
                $row->setAttribute('next_salary', null);
                $row->setAttribute('next_from_label', $row->month_label);
            } else {
                $row->setAttribute('next_increment', null);
                $row->setAttribute('next_salary', null);
            }
        }

        return $latest;
    }

    /** @return array{prefix: string, locale: string} */
    protected function currency(User $user): array
    {
        return match ($user->salaryRegion()) {
            'china' => ['prefix' => 'RMB ', 'locale' => 'en-US'],
            'usa' => ['prefix' => 'US $', 'locale' => 'en-US'],
            default => ['prefix' => '₹', 'locale' => 'en-IN'],
        };
    }

    protected function payload(User $user, ?PayrollEmployeeSalary $row, ?SalaryProjection $projection): array
    {
        $pp = null;
        $incr = null;
        $monthLabel = null;

        if ($row) {
            $pp = (float) $row->salary_pp;
            $incr = (float) $row->increment;
            $monthLabel = $row->month_label ?? null;
        } else {
            /** @var UserSalary|null $stored */
            $stored = $user->userSalary;
            if ($stored) {
                $pp = (float) $stored->salary_pp;
                $incr = (float) $stored->increment;
            }
        }

        $current = $pp === null ? null : $pp + (float) $incr;
        $future = $projection ? (float) $projection->future_salary : null;
        $gap = ($current !== null && $future !== null) ? $future - $current : null;

        $stepMin = max(1, (int) config('payroll.future_salary.step_min', 500));
        $stepMax = max($stepMin, (int) config('payroll.future_salary.step_max', 1000));
        $monthsMin = $monthsMax = null;
        if ($gap !== null && $gap > 0) {
            // Estimate uses the top step (1000 / month) only.
            $monthsMin = $monthsMax = (int) ceil($gap / $stepMax);
        }

        // Progress (0-100) from the salary when the target was set to the target itself.
        $start = $projection && $projection->start_salary !== null ? (float) $projection->start_salary : null;
        $progress = null;
        if ($current !== null && $future !== null) {
            if ($future <= $current) {
                $progress = 100.0;
            } elseif ($start !== null && $start < $future) {
                $progress = max(0.0, min(100.0, ($current - $start) / ($future - $start) * 100));
            } else {
                $progress = max(0.0, min(100.0, $current / $future * 100));
            }
            $progress = round($progress, 1);
        }

        return [
            'user_id' => $user->id,
            'name' => $user->name,
            'currency' => $this->currency($user),
            'month_label' => $monthLabel,
            'salary_pp' => $pp,
            'increment' => $incr,
            'current_salary' => $current,
            'future_salary' => $future,
            'gap' => $gap,
            'start_salary' => $start,
            'progress' => $progress,
            'months_min' => $monthsMin,
            'months_max' => $monthsMax,
            'next_month_label' => $row?->next_month_label,
            'next_increment' => $row?->next_increment,
            'next_salary' => $row?->next_salary,
            'next_from_label' => $row?->next_from_label,
            'set_by' => $projection?->set_by,
            'future_updated_at' => $projection?->updated_at?->format('d M Y'),
        ];
    }

    /**
     * @return array{dar_pct: int, dar_count: int, dar_target: int, dar_band: string, overdue: int, si_count: int}
     */
    protected function performance(User $user, ?PayrollEmployeeSalary $payrollRow): array
    {
        $out = [
            'dar_pct' => 0,
            'dar_count' => 0,
            'dar_target' => DarL30Metrics::TARGET,
            'dar_band' => 'low',
            'overdue' => 0,
            'overdue_avg' => null,
            'overdue_days_avg' => null,
            'missed_l30' => 0,
            'missed_p30' => 0,
            'tat' => null,
            'si_count' => 0,
            'incentive_total' => 0.0,
            'incentive_count' => 0,
            'incentive_days_left' => null,
            'kpis' => [],
            'monitor' => null,
        ];

        try {
            $out['monitor'] = $this->monitorMonth($user, $payrollRow);
        } catch (\Throwable $e) {
            // never break the Salary window because of a monitoring problem
        }

        // The user's own KPI badges (same ones as the My KPI window), with their live values.
        try {
            if (Schema::hasTable('team_member_kpis')) {
                $record = TeamMemberKpi::query()->where('user_id', (int) $user->id)->first();
                if ($record) {
                    $out['kpis'] = array_map(fn (array $a) => [
                        'page_label' => (string) ($a['page_label'] ?? ''),
                        'field_label' => (string) ($a['field_label'] ?? ''),
                        'value_display' => (string) ($a['value_display'] ?? '—'),
                        'updated_at' => $a['updated_at'] ?? null,
                    ], BadgeDataCatalog::resolveAssignments($record));
                }
            }
        } catch (\Throwable $e) {
        }

        $out = array_merge($out, $this->incentiveSummary($user));

        try {
            // Same count as the top-bar SI (Scope of Improvement) button.
            if (Schema::hasTable('scope_of_improvements')) {
                $out['si_count'] = (int) ScopeOfImprovement::query()->where('user_id', (int) $user->id)->count();
            }
        } catch (\Throwable $e) {
        }

        try {
            $dar = DarL30Metrics::forUserId((int) $user->id);
            $out['dar_pct'] = (int) ($dar['dar_l30_pct'] ?? 0);
            $out['dar_count'] = (int) ($dar['dar_l30_count'] ?? 0);
            $out['dar_target'] = (int) ($dar['dar_l30_target'] ?? DarL30Metrics::TARGET);
            $out['dar_band'] = (string) ($dar['dar_l30_band'] ?? 'low');
        } catch (\Throwable $e) {
            // never break the Salary window because of a metrics problem
        }

        try {
            $out['overdue'] = UserOverdueNudge::countForUser($user);
        } catch (\Throwable $e) {
        }

        // Avg Overdue: average days past due across this user's overdue tasks (same as the /tasks badge).
        try {
            $out['overdue_days_avg'] = UserOverdueNudge::averageDaysForUser($user);
        } catch (\Throwable $e) {
        }

        // Missed tasks: same numbers as the "Miss" column on the Task Summary page.
        try {
            $missed = $this->missedCounts($user);
            $out['missed_l30'] = $missed['l30'];
            $out['missed_p30'] = $missed['p30'];
        } catch (\Throwable $e) {
        }

        // TAT = average days from task start to completion for the user's Done tasks of the last 30 days.
        try {
            $series = $this->tatSeries($user, 1);
            $out['tat'] = $series[0]['value'] ?? null;
        } catch (\Throwable $e) {
        }

        // This person's own L30 average: the mean of the overdue count saved for them each day over the
        // last 30 days (task_overdue_history, written by tasks:snapshot-overdue). Per user, never shared.
        try {
            $out['overdue_avg'] = $this->overdueAverageL30($user, (int) $out['overdue']);
        } catch (\Throwable $e) {
        }

        return $out;
    }

    /**
     * One user's missed-task counts, using the same rules as the Task Summary page
     * (TaskController::getTaskSummaryMemberRows): live tasks flagged is_missed plus archived
     * (deleted) tasks that were flagged missed or never finished, keyed by start_date
     * (deleted_at when there is no start date) and split into the last 30 days vs days 31-60.
     * The Task Summary "Miss" column shows the days 31-60 figure ("p30").
     *
     * @return array{l30: int, p30: int}
     */
    protected function missedCounts(User $user): array
    {
        $out = ['l30' => 0, 'p30' => 0];
        $email = strtolower(trim((string) $user->email));
        if ($email === '') {
            return $out;
        }

        $now = \Carbon\Carbon::now();
        $lookback = $now->copy()->subDays(MissedPeriodMetrics::LOOKBACK_DAYS);
        $assignedToUser = function (?string $assignTo) use ($email): bool {
            foreach (explode(',', (string) $assignTo) as $part) {
                if (strtolower(trim($part)) === $email) {
                    return true;
                }
            }

            return false;
        };
        $count = function (mixed $when) use (&$out, $now): void {
            $bucket = MissedPeriodMetrics::bucket($when, $now);
            if ($bucket !== null) {
                $out[$bucket]++;
            }
        };

        // Live rows still flagged missed (rare once the nightly expire has run).
        if (Schema::hasColumn('tasks', 'is_missed')) {
            Task::query()
                ->where('is_missed', 1)
                ->where('assign_to', 'LIKE', '%'.$email.'%')
                ->get(['assign_to', 'start_date'])
                ->each(function ($task) use ($assignedToUser, $count) {
                    if ($assignedToUser($task->assign_to) && ! AutomatedTaskSundayRule::isSundayOffTask($task->start_date, $task->assign_to)) {
                        $count($task->start_date);
                    }
                });
        }

        // Archived tasks: missed unless they were already Done.
        if (Schema::hasTable('deleted_tasks')) {
            DeletedTask::query()
                ->where('assign_to', 'LIKE', '%'.$email.'%')
                ->where(function ($q) use ($lookback) {
                    $q->where('start_date', '>=', $lookback)
                        ->orWhere(function ($q2) use ($lookback) {
                            $q2->where(function ($q3) {
                                $q3->whereNull('start_date')->orWhere('start_date', '');
                            })->where('deleted_at', '>=', $lookback);
                        });
                })
                ->where(function ($q) {
                    $q->where('is_missed', 1)
                        ->orWhereNull('status')
                        ->orWhere('status', '')
                        ->orWhere('status', '!=', 'Done');
                })
                ->get(['assign_to', 'deleted_at', 'start_date'])
                ->each(function ($row) use ($assignedToUser, $count) {
                    if ($assignedToUser($row->assign_to) && ! AutomatedTaskSundayRule::isSundayOffTask($row->start_date, $row->assign_to)) {
                        $count($row->start_date ?: $row->deleted_at);
                    }
                });
        }

        return $out;
    }

    /**
     * Current-month Hours LM from payroll, with days worked and activity from Team Monitoring.
     *
     * @return array<string, mixed>
     */
    protected function monitorMonth(User $user, ?PayrollEmployeeSalary $payrollRow): array
    {
        $timezone = AttendanceTimelineService::defaultTimezone();
        $dayReset = AttendanceTimelineService::defaultDayReset($timezone);
        $today = AttendanceTimelineService::currentDate($timezone, $dayReset);
        $from = now()->timezone($timezone)->startOfMonth()->toDateString();

        $out = [
            'url' => route('attendance.employee', ['user' => $user->id, 'period' => 'month']),
            'month_label' => now()->timezone($timezone)->format('F Y'),
            'worked_label' => null,
            'worked_seconds' => 0,
            'days_worked' => 0,
            'active_percent' => 0,
        ];

        if (! AttendanceAccess::canViewUser((int) $user->id, $user)) {
            $out['url'] = null;

            return $out;
        }

        // Short cache: the stats scan every session of the month and the panel is opened often.
        $stats = Cache::remember('salary_fab:monitor_month:'.$user->id.':'.$from, 120, function () use ($user, $from, $today, $timezone, $dayReset) {
            return app(AttendanceTimelineService::class)
                ->employeePeriodStats($user, $from, $today, $timezone, $dayReset, false);
        });

        // latestRows can fall back to another month for salary, but its hours don't belong here.
        if ($payrollRow?->month_label === $out['month_label'] && $payrollRow->hours_worked !== null) {
            $hours = (float) $payrollRow->hours_worked;
            $out['worked_seconds'] = (int) round($hours * 3600);
            $out['worked_label'] = round($hours).'h';
        }
        $out['days_worked'] = (int) ($stats['days_worked'] ?? 0);
        $out['active_percent'] = (int) ($stats['active_percent'] ?? 0);

        return $out;
    }

    /**
     * Average overdue tasks per day for one user over the last 30 days, from the saved daily history.
     * When nothing is saved for the user yet, today's count is saved first so the average is never empty.
     */
    protected function overdueAverageL30(User $user, int $currentOverdue): ?float
    {
        if (! Schema::hasTable('task_overdue_history')) {
            return null;
        }

        $from = TaskBusinessTime::today()->subDays(29)->toDateString();
        $average = function () use ($user, $from) {
            $row = DB::table('task_overdue_history')
                ->where('user_id', (int) $user->id)
                ->where('snap_date', '>=', $from)
                ->selectRaw('AVG(overdue) AS avg_overdue, COUNT(*) AS days_saved')
                ->first();

            return ($row && (int) $row->days_saved > 0) ? round((float) $row->avg_overdue, 1) : null;
        };

        $value = $average();
        if ($value === null) {
            app(\App\Services\Tasks\TaskOverdueHistoryService::class)->store([(int) $user->id => $currentOverdue]);
            $value = $average();
        }

        return $value;
    }

    /**
     * Rolling TAT series for the last $days days (one point per day, oldest first).
     * Each point = average days (1 decimal) from start_date to completion for the user's Done tasks
     * that were completed in the 30 days ending on that day; null when there were none.
     * Done tasks are read from the Task Manager and from deleted_tasks (checked and archived).
     *
     * @return list<array{date: string, value: float|null}>
     */
    protected function tatSeries(User $user, int $days): array
    {
        $email = strtolower(trim((string) $user->email));
        $window = 30;
        $days = max(1, min(120, $days));
        if ($email === '') {
            return [];
        }

        $today = now()->startOfDay();
        $since = $today->copy()->subDays($days - 1 + $window - 1);

        $assignee = function ($q) use ($email) {
            $q->whereRaw('LOWER(TRIM(assign_to)) = ?', [$email])
                ->orWhereRaw('LOWER(assign_to) LIKE ?', [$email.',%'])
                ->orWhereRaw('LOWER(assign_to) LIKE ?', ['%,'.$email])
                ->orWhereRaw('LOWER(assign_to) LIKE ?', ['%,'.$email.',%']);
        };
        // Completion date, falling back to updated_at when it is empty / a zero date.
        $inWindow = function ($q) use ($since) {
            $s = $since->toDateTimeString();
            $q->where(function ($a) use ($s) {
                $a->where('completion_date', '>=', $s)
                    ->orWhere(function ($b) use ($s) {
                        $b->where(function ($c) {
                            $c->whereNull('completion_date')->orWhere('completion_date', '<', '1000-01-01');
                        })->where('updated_at', '>=', $s);
                    });
            });
        };

        $rows = collect();
        foreach ([Task::query(), DeletedTask::query()] as $query) {
            try {
                $rows = $rows->merge(
                    $query->where('status', 'Done')
                        ->whereNotNull('start_date')
                        ->where($assignee)
                        ->where($inWindow)
                        ->toBase()
                        ->get(['start_date', 'completion_date', 'updated_at'])
                );
            } catch (\Throwable $e) {
                // a missing table / column must never break the window
            }
        }

        // [completion day (Y-m-d), tat days]
        $items = [];
        foreach ($rows as $r) {
            try {
                $start = \Carbon\Carbon::parse($r->start_date)->startOfDay();
                $rawEnd = $r->completion_date;
                $end = ($rawEnd && ! str_starts_with((string) $rawEnd, '0000'))
                    ? \Carbon\Carbon::parse($rawEnd)
                    : \Carbon\Carbon::parse($r->updated_at);
                $end = $end->startOfDay();
            } catch (\Throwable $e) {
                continue;
            }
            $items[] = [$end->toDateString(), abs($end->getTimestamp() - $start->getTimestamp()) / 86400];
        }

        $points = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = $today->copy()->subDays($i);
            $from = $day->copy()->subDays($window - 1)->toDateString();
            $to = $day->toDateString();
            $vals = [];
            foreach ($items as [$d, $tat]) {
                if ($d >= $from && $d <= $to) {
                    $vals[] = $tat;
                }
            }
            $points[] = [
                'date' => $to,
                'value' => $vals ? round(array_sum($vals) / count($vals), 1) : null,
            ];
        }

        return $points;
    }

    /** History graph data for the TAT badge (rolling 30-day average, one point per day). */
    public function tatHistory(Request $request): JsonResponse
    {
        $days = (int) $request->query('days', 60);
        $days = in_array($days, [30, 60, 90], true) ? $days : 60;

        return response()->json([
            'success' => true,
            'days' => $days,
            'points' => $this->tatSeries($request->user(), $days),
        ]);
    }

    /**
     * Rolling DAR % per day for the graph: on each day, the days with a DAR filed in the 30 days
     * ending that day, over the 25-day target (same rule as the DAR tile).
     */
    public function darHistory(Request $request): JsonResponse
    {
        $days = (int) $request->query('days', 60);
        $days = in_array($days, [30, 60, 90], true) ? $days : 60;
        $window = DarL30Metrics::WINDOW_DAYS;
        $today = now()->startOfDay();
        $since = $today->copy()->subDays($days - 1 + $window - 1)->toDateString();

        $userId = (int) $request->user()->id;
        $filed = [];
        if (Schema::hasTable('dars')) {
            \App\Models\Dar::query()
                ->where('user_id', $userId)
                ->whereDate('report_date', '>=', $since)
                ->pluck('report_date')
                ->each(function ($d) use (&$filed) {
                    $ymd = optional($d)->format('Y-m-d');
                    if ($ymd) {
                        $filed[$ymd] = true;
                    }
                });
        }
        $loggedIn = DarL30Metrics::loggedInDatesByUser([$userId], $since, $today->toDateString());
        $loggedInDays = $loggedIn[$userId] ?? [];
        foreach ($filed as $ymd => $_) {
            $loggedInDays[$ymd] = true;
        }

        $counted = [];
        foreach ($filed as $ymd => $_) {
            if (DarL30Metrics::dayCounts($ymd, $loggedInDays)) {
                $counted[$ymd] = true;
            }
        }

        $points = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = $today->copy()->subDays($i);
            $count = 0;
            for ($k = 0; $k < $window; $k++) {
                if (isset($counted[$day->copy()->subDays($k)->toDateString()])) {
                    $count++;
                }
            }
            $ymd = $day->toDateString();
            $points[] = [
                'date' => $ymd,
                'value' => $filed === [] ? null : DarL30Metrics::percent($count),
                'filed' => isset($counted[$ymd]),
                'required' => ! DarL30Metrics::isSunday($ymd) && isset($loggedInDays[$ymd]),
            ];
        }

        return response()->json(['success' => true, 'days' => $days, 'points' => $points]);
    }

    /**
     * Overdue graph: the user's saved daily overdue count (task_overdue_history) as `daily`, and `value`
     * = the average of the saved days in the 30 days ending that day (the L30 average shown on the tile).
     */
    public function overdueHistory(Request $request): JsonResponse
    {
        $days = (int) $request->query('days', 60);
        $days = in_array($days, [30, 60, 90], true) ? $days : 60;
        $window = 30;
        $today = TaskBusinessTime::today()->copy()->startOfDay();
        $since = $today->copy()->subDays($days - 1 + $window - 1)->toDateString();

        $daily = [];
        if (Schema::hasTable('task_overdue_history')) {
            DB::table('task_overdue_history')
                ->where('user_id', (int) $request->user()->id)
                ->where('snap_date', '>=', $since)
                ->get(['snap_date', 'overdue'])
                ->each(function ($r) use (&$daily) {
                    $daily[substr((string) $r->snap_date, 0, 10)] = (int) $r->overdue;
                });
        }

        $points = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = $today->copy()->subDays($i);
            $sum = 0;
            $n = 0;
            for ($k = 0; $k < $window; $k++) {
                $key = $day->copy()->subDays($k)->toDateString();
                if (isset($daily[$key])) {
                    $sum += $daily[$key];
                    $n++;
                }
            }
            $key = $day->toDateString();
            $points[] = [
                'date' => $key,
                'value' => $n > 0 ? round($sum / $n, 1) : null,
                'daily' => $daily[$key] ?? null,
            ];
        }

        return response()->json(['success' => true, 'days' => $days, 'points' => $points]);
    }

    /**
     * My Scope of Improvement points: the rows filed against the logged-in user
     * (same rows the SI count on the salary window is built from).
     */
    public function scopeItems(Request $request): JsonResponse
    {
        $items = [];
        if (Schema::hasTable('scope_of_improvements')) {
            $items = ScopeOfImprovement::query()
                ->where('user_id', (int) $request->user()->id)
                ->orderByDesc('updated_at')
                ->get()
                ->map(function ($row) {
                    return [
                        'id' => $row->id,
                        'user_id' => $row->user_id,
                        'issue' => $row->issue,
                        'root_cause' => $row->root_cause,
                        'fixing_root_cause' => $row->fixing_root_cause,
                        's_by' => $row->s_by,
                        'history' => $row->history ?? [],
                        'created_at' => optional($row->created_at)->format('d M Y'),
                        'updated_at' => optional($row->updated_at)->format('d M Y, H:i'),
                    ];
                })
                ->values()
                ->all();
        }

        return response()->json(['success' => true, 'items' => $items]);
    }

    public function show(Request $request): JsonResponse
    {
        $me = $request->user();
        $isSetter = $this->isSetter($me);

        $me->loadMissing('userSalary');
        $payrollRow = $this->latestRows([$me->id])->get($me->id);
        $mine = $this->payload(
            $me,
            $payrollRow,
            SalaryProjection::where('user_id', $me->id)->first()
        );

        // Performance: the logged-in user's OWN DAR % (last 30 days, same as the top bar) and overdue tasks.
        $mine['performance'] = $this->performance($me, $payrollRow);

        $data = [
            'success' => true,
            'is_setter' => $isSetter,
            'step_min' => (int) config('payroll.future_salary.step_min', 500),
            'step_max' => (int) config('payroll.future_salary.step_max', 1000),
            'me' => $mine,
        ];

        if ($isSetter) {
            $users = User::query()
                ->where('is_active', true)
                ->where('show_in_salary', true)
                ->with('userSalary')
                ->orderBy('name')
                ->get();
            $ids = $users->pluck('id')->all();
            $rows = $this->latestRows($ids);
            $projections = SalaryProjection::whereIn('user_id', $ids)->get()->keyBy('user_id');

            $data['employees'] = $users
                ->map(fn (User $u) => $this->payload($u, $rows->get($u->id), $projections->get($u->id)))
                ->values();
        }

        return response()->json($data);
    }

    /**
     * Salary cards at the top of the Task Summary "Summ" popup. Same privacy rule as this window:
     * a member sees only their own figures; only the future-salary setter sees other people's.
     */
    public function forUser(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_unless($me->id === $user->id || $this->isSetter($me), 403, 'You can only see your own salary.');

        $user->loadMissing('userSalary');
        $data = $this->payload(
            $user,
            $this->latestRows([$user->id])->get($user->id),
            SalaryProjection::where('user_id', $user->id)->first()
        );

        return response()->json(['success' => true, 'employee' => array_merge($data, $this->incentiveSummary($user))]);
    }

    /**
     * The user's own active incentives (same figures as the ₹ incentive badge).
     *
     * @return array{incentive_total: float, incentive_count: int, incentive_days_left: int|null}
     */
    protected function incentiveSummary(User $user): array
    {
        $out = ['incentive_total' => 0.0, 'incentive_count' => 0, 'incentive_days_left' => null];
        try {
            if (Schema::hasTable('user_incentives')) {
                $cols = ['id', 'amount'];
                foreach (['additional_condition', 'achieved_at'] as $col) {
                    if (Schema::hasColumn('user_incentives', $col)) {
                        $cols[] = $col;
                    }
                }
                $rows = UserIncentive::query()
                    ->where('user_id', (int) $user->id)
                    ->where('is_active', true)
                    ->get($cols);
                $out['incentive_count'] = $rows->count();
                $out['incentive_total'] = (float) $rows->sum('amount');
                $today = TaskBusinessTime::incentiveToday()->startOfDay();
                foreach ($rows as $row) {
                    $raw = trim((string) ($row->additional_condition ?? ''));
                    if (! empty($row->achieved_at) || $raw === '') {
                        continue;
                    }
                    try {
                        $days = (int) round((\Carbon\Carbon::parse($raw)->startOfDay()->getTimestamp() - $today->getTimestamp()) / 86400);
                    } catch (\Throwable $e) {
                        continue;
                    }
                    if ($out['incentive_days_left'] === null || $days < $out['incentive_days_left']) {
                        $out['incentive_days_left'] = $days;
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        return $out;
    }

    public function setFuture(Request $request): JsonResponse
    {
        abort_unless($this->isSetter($request->user()), 403, 'Only president@5core.com can set the future salary.');

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'future_salary' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        $user = User::with('userSalary')->findOrFail($validated['user_id']);
        $amount = $validated['future_salary'] ?? null;

        if ($amount === null || $amount === '') {
            SalaryProjection::where('user_id', $user->id)->delete();
            $projection = null;
        } else {
            $existing = SalaryProjection::where('user_id', $user->id)->first();
            $currentNow = $this->payload($user, $this->latestRows([$user->id])->get($user->id), null)['current_salary'];

            $projection = SalaryProjection::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'future_salary' => round((float) $amount, 2),
                    // The starting point is fixed when the target is first set, so progress keeps accumulating.
                    'start_salary' => $existing?->start_salary ?? $currentNow,
                    'set_by' => $request->user()->email,
                ]
            );
        }

        return response()->json([
            'success' => true,
            'employee' => $this->payload($user, $this->latestRows([$user->id])->get($user->id), $projection),
        ]);
    }
}
