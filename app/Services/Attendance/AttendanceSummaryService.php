<?php

namespace App\Services\Attendance;

use App\Models\AttendanceActivityLog;
use App\Models\AttendancePayrollPeriodLine;
use App\Models\AttendanceScreenshot;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Support\AttendanceFraudAlerts;
use App\Support\AttendanceShift;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class AttendanceSummaryService
{
    public function __construct(
        private readonly AttendanceTimelineService $timelineService,
    ) {}

    /**
     * @param  Collection<int, User>  $employees
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, mixed>, not_logged: int, total_employees: int}
     */
    public function teamSummary(
        Collection $employees,
        string $from,
        string $to,
        ?string $timezone = null,
        ?string $dayReset = null,
    ): array {
        $timezone = $timezone ?: AttendanceTimelineService::defaultTimezone();
        $fromAt = Carbon::parse($from, $timezone)->startOfDay();
        $toAt = Carbon::parse($to, $timezone)->endOfDay();
        $now = now()->timezone($timezone);
        $shotDate = AttendanceTimelineService::clampDateToCurrentAttendanceDay($to, $timezone);
        $userIds = $employees->pluck('id')->all();

        $manualByUser = AttendancePayrollPeriodLine::query()
            ->whereIn('user_id', $userIds)
            ->where('period_from', $fromAt->toDateString())
            ->where('period_to', $toAt->toDateString())
            ->get()
            ->keyBy('user_id');

        // Stored timestamps are naive app-timezone datetimes; convert the viewer-timezone window first.
        $appTz = (string) config('app.timezone', 'UTC');
        $fromBound = $fromAt->copy()->timezone($appTz)->format('Y-m-d H:i:s');
        $toBound = $toAt->copy()->timezone($appTz)->format('Y-m-d H:i:s');

        $sessionsByUser = AttendanceSession::query()
            ->whereIn('user_id', $userIds)
            ->where('started_at', '<=', $toBound)
            ->where(function ($q) use ($fromBound) {
                $q->whereNull('ended_at')->orWhere('ended_at', '>=', $fromBound);
            })
            ->orderBy('started_at')
            ->get()
            ->groupBy('user_id');

        $activeSessions = $userIds === []
            ? collect()
            : AttendanceSession::query()
                ->whereIn('user_id', $userIds)
                ->whereIn('status', ['active', 'paused'])
                ->orderByDesc('started_at')
                ->get()
                ->unique('user_id')
                ->keyBy('user_id');

        // Latest heartbeat: only people clocked in need it (Absent never reads it), and one indexed lookup each
        // is far cheaper than a grouped MAX(id) over every activity log of every user.
        $latestLogs = collect();
        foreach ($activeSessions->keys() as $activeUserId) {
            $log = AttendanceActivityLog::query()->where('user_id', $activeUserId)->orderByDesc('id')->first();
            if ($log) {
                $latestLogs->put($activeUserId, $log);
            }
        }

        // Latest screenshot of every person: one indexed lookup each instead of a grouped MAX(id) scan.
        $latestShots = collect();
        foreach ($userIds as $shotUserId) {
            $shot = AttendanceScreenshot::query()->where('user_id', $shotUserId)->orderByDesc('id')->first();
            if ($shot) {
                $latestShots->put($shotUserId, $shot);
            }
        }

        $fraudAlerts = AttendanceFraudAlerts::forUsers($userIds);
        $joining = $this->joiningInfo($userIds, $to);
        $lateByUser = $this->lateCounts($employees, $fromAt, $toAt, $now);

        // Keyboard / click totals for the same period as the table. `tracked_beats` counts heartbeats
        // where the agent's input hook was verified working, so "0" can be told apart from "not tracked".
        $trackedExpr = AttendanceService::inputTrackedColumnExists()
            ? 'SUM(CASE WHEN input_tracked = 1 THEN 1 ELSE 0 END)'
            : 'SUM(CASE WHEN keystroke_count > 0 OR mouse_click_count > 0 THEN 1 ELSE 0 END)';
        $inputByUser = $userIds === []
            ? collect()
            : AttendanceActivityLog::query()
                ->selectRaw("user_id, COUNT(*) as beats, SUM(keystroke_count) as keys_total, SUM(mouse_click_count) as clicks_total, {$trackedExpr} as tracked_beats")
                ->whereIn('user_id', $userIds)
                ->where('recorded_at', '>=', $fromBound)
                ->where('recorded_at', '<=', $toBound)
                ->groupBy('user_id')
                ->get()
                ->keyBy('user_id');

        // Same click / keyboard totals for the rolling last 30 days (ending on the table's last day),
        // so they stay visible whatever Range the table is showing.
        [$l30From, $l30To] = $this->l30DateRange($timezone, $to);
        if ($l30From === $from && $l30To === $to) {
            $inputL30ByUser = $inputByUser;
        } else {
            $l30FromBound = Carbon::parse($l30From, $timezone)->startOfDay()->timezone($appTz)->format('Y-m-d H:i:s');
            $l30ToBound = Carbon::parse($l30To, $timezone)->endOfDay()->timezone($appTz)->format('Y-m-d H:i:s');
            $inputL30ByUser = $userIds === []
                ? collect()
                : AttendanceActivityLog::query()
                    ->selectRaw("user_id, COUNT(*) as beats, SUM(keystroke_count) as keys_total, SUM(mouse_click_count) as clicks_total, {$trackedExpr} as tracked_beats")
                    ->whereIn('user_id', $userIds)
                    ->where('recorded_at', '>=', $l30FromBound)
                    ->where('recorded_at', '<=', $l30ToBound)
                    ->groupBy('user_id')
                    ->get()
                    ->keyBy('user_id');
        }

        $rows = [];
        $totals = [
            'worked_seconds' => 0,
            'active_seconds' => 0,
            'manual_seconds' => 0,
            'meeting_seconds' => 0,
            'idle_seconds' => 0,
            'employees_worked' => 0,
        ];

        // "WT Current": work time for the current month so far, independent of the Range filter.
        $monthFrom = $now->copy()->startOfMonth()->toDateString();
        $monthTo = $now->toDateString();

        foreach ($employees as $employee) {
            $stats = $this->timelineService->employeePeriodStats($employee, $from, $to, $timezone, $dayReset);
            $manualSeconds = (int) ($manualByUser->get($employee->id)?->manual_seconds ?? 0);

            $active = (int) $stats['active_seconds'];
            $idle = (int) $stats['idle_seconds'];
            $worked = $active + $idle;
            $workTime = max(0, $worked - $idle + $manualSeconds);

            // Current month work time = Login time (active + idle) - Idle. Reuses $stats when the
            // Range filter is already "this month".
            $monthStats = ($from === $monthFrom && $to === $monthTo)
                ? $stats
                : Cache::remember(
                    'att-summary-month:'.$employee->id.':'.$monthFrom.':'.$monthTo.':'.$timezone.':'.($dayReset ?? ''),
                    60,
                    fn () => $this->timelineService->employeePeriodStats($employee, $monthFrom, $monthTo, $timezone, $dayReset, false)
                );
            $monthIdle = (int) $monthStats['idle_seconds'];
            $monthLogin = (int) $monthStats['active_seconds'] + $monthIdle;
            $wtCurrent = max(0, $monthLogin - $monthIdle);

            $input = $inputByUser->get($employee->id);
            $clickCount = (int) ($input?->clicks_total ?? 0);
            $keyCount = (int) ($input?->keys_total ?? 0);
            // Real numbers whenever input was tracked or any count was recorded; otherwise the agent
            // sent heartbeats without input data (old agent / no Accessibility permission).
            $inputTracked = (int) ($input?->tracked_beats ?? 0) > 0 || $clickCount > 0 || $keyCount > 0;
            $inputBeats = (int) ($input?->beats ?? 0);
            $activeMinutes = $active / 60;
            $clicksPerMin = ($inputTracked && $activeMinutes > 0) ? (int) round($clickCount / $activeMinutes) : null;
            $keysPerMin = ($inputTracked && $activeMinutes > 0) ? (int) round($keyCount / $activeMinutes) : null;

            $inputL30 = $inputL30ByUser->get($employee->id);
            $clickCountL30 = (int) ($inputL30?->clicks_total ?? 0);
            $keyCountL30 = (int) ($inputL30?->keys_total ?? 0);
            $inputTrackedL30 = (int) ($inputL30?->tracked_beats ?? 0) > 0 || $clickCountL30 > 0 || $keyCountL30 > 0;
            $inputBeatsL30 = (int) ($inputL30?->beats ?? 0);

            $userSessions = $sessionsByUser->get($employee->id, collect());
            $activitySpan = $this->activitySpan($userSessions, $fromAt, $toAt, $now, $timezone);
            $activeSession = $activeSessions->get($employee->id);
            $isLive = (bool) $activeSession;
            $live = $this->liveStatus($activeSession, $latestLogs->get($employee->id), $now);
            $lastShot = $this->lastScreenshotPayload($latestShots->get($employee->id), $timezone);

            if ($worked > 0 || $manualSeconds > 0) {
                $totals['employees_worked']++;
            }

            $totals['worked_seconds'] += $worked + $manualSeconds;
            $totals['active_seconds'] += $active;
            $totals['manual_seconds'] += $manualSeconds;
            $totals['idle_seconds'] += $idle;

            $rows[] = [
                'user_id' => $employee->id,
                'name' => $employee->name,
                'email' => $employee->email,
                'org_level' => $employee->org_level,
                'designation' => $employee->designation,
                'tm_url' => route('tasks.index', array_filter([
                    'assignee' => $employee->name,
                    'user_id' => $employee->id,
                ])),
                'ts_url' => route('tasks.summary', array_filter([
                    'member' => $employee->name,
                    'user_id' => $employee->id,
                ])),
                'avatar_url' => ! empty($employee->avatar)
                    ? asset('storage/'.$employee->avatar)
                    : asset('images/users/avatar-2.jpg'),
                'fraud_alert' => $fraudAlerts[$employee->id] ?? null,
                'is_live' => $isLive,
                'live_status' => $live['status'],
                'live_label' => $live['label'],
                'live_sort' => $live['sort'],
                'last_image_url' => $lastShot['url'],
                'last_image_thumb' => $lastShot['thumb'],
                'last_image_time' => $lastShot['time'],
                'last_image_label' => $lastShot['label'],
                'last_image_sort' => $lastShot['sort'],
                'last_image_id' => $lastShot['id'],
                'screenshots_api' => url('/attendance/employee/'.$employee->id.'/screenshots').'?date='.$shotDate.'&timezone='.$timezone,
                'clock_source' => $userSessions->last()?->clock_source ?? 'desktop',
                'activity_span' => $activitySpan['label'],
                'activity_updated' => $activitySpan['updated_label'],
                'activity_is_live' => $activitySpan['is_live'],
                'activity_start_minutes' => $this->spanStartMinutes($activitySpan['label']),
                'worked_seconds' => $worked,
                'worked_clock' => $this->formatClock($worked),
                'manual_seconds' => $manualSeconds,
                'manual_clock' => $this->formatClock($manualSeconds),
                'meeting_seconds' => 0,
                'meeting_clock' => $this->formatClock(0),
                // (Clicks + Keystrokes) ÷ 60, shown with a % sign. Not capped.
                'input_pct' => (int) round(($clickCount + $keyCount) / 60),
                'click_count' => $clickCount,
                'key_count' => $keyCount,
                'clicks_per_min' => $clicksPerMin,
                'keys_per_min' => $keysPerMin,
                'input_tracked' => $inputTracked,
                'input_has_activity' => $inputBeats > 0,
                'click_count_l30' => $clickCountL30,
                'key_count_l30' => $keyCountL30,
                'input_tracked_l30' => $inputTrackedL30,
                'input_has_activity_l30' => $inputBeatsL30 > 0,
                'idle_seconds' => $idle,
                'idle_clock' => $this->formatClock($idle),
                'idle_count' => (int) ($stats['idle_count'] ?? 0),
                'late_count' => (int) ($lateByUser[$employee->id]['count'] ?? 0),
                'late_tooltip' => (string) ($lateByUser[$employee->id]['tooltip'] ?? ''),
                'has_shift' => (bool) ($lateByUser[$employee->id]['has_shift'] ?? false),
                'wt_current_seconds' => $wtCurrent,
                'wt_current_clock' => $this->formatClock($wtCurrent),
                'work_time_seconds' => $workTime,
                'work_time_clock' => $this->formatHoursRounded($workTime),
                'work_time_exact_clock' => $this->formatClock($workTime),
                'including_idle_seconds' => $workTime,
                'including_idle_clock' => $this->formatHoursRounded($workTime),
                'has_worked' => $worked > 0 || $manualSeconds > 0,
                'detail_url' => route('attendance.employee', $employee).'?period=custom&from='.$from.'&to='.$to,
                'timeline_url' => url('/attendance/employee/'.$employee->id).'?period=custom&from='.$from.'&to='.$to.'&timezone='.$timezone,
                'timeline_api' => url('/attendance/employee/'.$employee->id.'/timeline'),
                'captures_url' => url('/attendance/employee/'.$employee->id.'/captures').'?date='.$shotDate.'&timezone='.$timezone,
                'live_url' => route('attendance.live.show', $employee),
            ] + ($joining['by_user'][$employee->id] ?? $this->emptyJoiningFields());
        }

        usort($rows, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        $notLogged = collect($rows)->filter(fn (array $r) => ! $r['has_worked'])->count();
        $joining['meta']['late_count'] = collect($rows)->where('join_late', true)->count();

        return [
            'joining' => $joining['meta'],
            'rows' => $rows,
            'totals' => $this->formatKpiTotals($totals),
            'not_logged' => $notLogged,
            'total_employees' => count($rows),
        ];
    }

    /**
     * Number of late logins in the period, per person, against their own shift (users.shift_start).
     *
     * A shift counts as late when the first login for it happens more than `attendance.late_count_after_minutes`
     * (60) after the shift start. Days with no login at all are absences, not lates. Weekends are skipped
     * (same rule as the joining check); people with no shift set have no count.
     *
     * @param  Collection<int, User>  $employees
     * @return array<int, array{count: int, tooltip: string, has_shift: bool}>
     */
    public function lateCounts(Collection $employees, Carbon $fromAt, Carbon $toAt, Carbon $now): array
    {
        $after = max(0, (int) config('attendance.late_count_after_minutes', 60));
        $early = AttendanceShift::earlyMinutes();
        $skipWeekends = (bool) config('attendance.joining_skip_weekends', true);
        $shiftTz = AttendanceShift::timezone();
        $appTz = (string) config('app.timezone', 'UTC');

        $shiftUsers = $employees->filter(fn (User $u) => AttendanceShift::definition($u) !== null);
        $out = [];
        foreach ($employees as $employee) {
            $out[(int) $employee->id] = ['count' => 0, 'tooltip' => '', 'has_shift' => AttendanceShift::definition($employee) !== null];
        }
        if ($shiftUsers->isEmpty()) {
            return $out;
        }

        // Logins just outside the period can belong to a shift inside it (early / overnight), so look a day either side.
        $sessions = AttendanceSession::query()
            ->whereIn('user_id', $shiftUsers->pluck('id')->all())
            ->where('started_at', '>=', $fromAt->copy()->subDays(2)->timezone($appTz)->format('Y-m-d H:i:s'))
            ->where('started_at', '<=', $toAt->copy()->addDays(2)->timezone($appTz)->format('Y-m-d H:i:s'))
            ->orderBy('started_at')
            ->get(['id', 'user_id', 'started_at'])
            ->groupBy('user_id');

        foreach ($shiftUsers as $employee) {
            $mine = $sessions->get($employee->id, collect());
            $lines = [];
            $count = 0;

            foreach (AttendanceShift::instancesBetween($employee, $fromAt, $toAt) as [$start, $end]) {
                if ($start->gt($now)) {
                    continue;
                }
                if ($skipWeekends && $start->copy()->timezone($shiftTz)->isWeekend()) {
                    continue;
                }

                $opens = $start->copy()->subMinutes($early);
                $first = $mine->first(fn (AttendanceSession $s) => $s->started_at->gte($opens) && $s->started_at->lte($end));
                if (! $first) {
                    continue; // absent, not late
                }

                $lateMinutes = intdiv(max(0, $first->started_at->getTimestamp() - $start->getTimestamp()), 60);
                if ($lateMinutes > $after) {
                    $count++;
                    $lines[] = $start->copy()->timezone($fromAt->getTimezone())->format('j M').': logged in '
                        .$first->started_at->copy()->timezone($shiftTz)->format('h:i A').' ('.$this->formatLateMinutes($lateMinutes).' late)';
                }
            }

            $out[(int) $employee->id]['count'] = $count;
            $out[(int) $employee->id]['tooltip'] = $count > 0
                ? "Late = first login more than {$after} min after shift start ({$employee->shift_start}, ".AttendanceShift::timezone().")\n".implode("\n", $lines)
                : "No late logins (late = first login more than {$after} min after shift start {$employee->shift_start}, ".AttendanceShift::timezone().')';
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyJoiningFields(): array
    {
        return [
            'join_status' => 'none',
            'join_late' => false,
            'join_late_minutes' => 0,
            'join_pt' => null,
            'join_ist' => null,
            'join_label' => '—',
        ];
    }

    /**
     * Late joining check: first login of the day against the joining time (9:00 AM California by default).
     * The day checked is the last day of the range, capped at today in the joining timezone.
     *
     * @param  array<int, int>  $userIds
     * @return array{by_user: array<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    public function joiningInfo(array $userIds, string $to): array
    {
        $tz = (string) config('attendance.joining_timezone', 'America/Los_Angeles');
        $time = (string) config('attendance.joining_time', '09:00');
        $appTz = (string) config('app.timezone', 'UTC');
        $grace = max(0, (int) config('attendance.joining_grace_minutes', 10));

        $nowTz = now()->timezone($tz);
        $day = min($to, $nowTz->toDateString());
        $isToday = $day === $nowTz->toDateString();
        $target = Carbon::parse($day.' '.$time, $tz);
        $weekend = (bool) config('attendance.joining_skip_weekends', true) && $target->isWeekend();

        $meta = [
            'date' => $day,
            'is_today' => $isToday,
            'weekend' => $weekend,
            'grace_minutes' => $grace,
            'late_after_pt' => $target->copy()->addMinutes($grace)->format('g:i A'),
            'late_after_ist' => $target->copy()->addMinutes($grace)->timezone('Asia/Kolkata')->format('g:i A'),
            'tz_label' => $tz === 'America/Los_Angeles' ? 'California' : $tz,
            'target_pt' => $target->format('g:i A'),
            'target_ist' => $target->copy()->timezone('Asia/Kolkata')->format('g:i A'),
            'now_pt' => $nowTz->format('g:i A'),
            'now_ist' => now()->timezone('Asia/Kolkata')->format('g:i A'),
            'late_count' => 0,
        ];

        if ($userIds === []) {
            return ['by_user' => [], 'meta' => $meta];
        }

        $first = AttendanceSession::query()
            ->whereIn('user_id', $userIds)
            ->where('started_at', '>=', Carbon::parse($day, $tz)->startOfDay()->timezone($appTz)->format('Y-m-d H:i:s'))
            ->where('started_at', '<=', Carbon::parse($day, $tz)->endOfDay()->timezone($appTz)->format('Y-m-d H:i:s'))
            ->orderBy('started_at')
            ->get()
            ->unique('user_id')
            ->keyBy('user_id');

        $byUser = [];
        foreach ($userIds as $userId) {
            $fields = $this->emptyJoiningFields();
            $session = $first->get($userId);

            if ($session?->started_at) {
                $in = $session->started_at->copy()->timezone($tz);
                $lateSeconds = max(0, $in->timestamp - $target->timestamp);
                $lateMinutes = intdiv($lateSeconds, 60);
                // Late only after the grace period (9:00 AM + 10 min); the "Late" time counts from 9:00 AM.
                $late = ! $weekend && $lateSeconds > $grace * 60;
                $fields['join_pt'] = $in->format('h:i A');
                $fields['join_ist'] = $in->copy()->timezone('Asia/Kolkata')->format('h:i A');
                $fields['join_status'] = $weekend ? 'off' : ($late ? 'late' : 'on_time');
                $fields['join_late'] = $late;
                $fields['join_late_minutes'] = $late ? $lateMinutes : 0;
                $fields['join_label'] = $late ? 'Late '.$this->formatLateMinutes($lateMinutes) : ($weekend ? 'Weekend' : 'On time');
            } elseif ($weekend) {
                $fields['join_status'] = 'off';
                $fields['join_label'] = 'Weekend';
            } elseif ($isToday && $nowTz->gt($target)) {
                // Past the joining time plus grace today and not logged in yet.
                $lateSeconds = $nowTz->timestamp - $target->timestamp;
                $lateMinutes = intdiv($lateSeconds, 60);
                if ($lateSeconds > $grace * 60) {
                    $fields['join_status'] = 'not_joined';
                    $fields['join_late'] = true;
                    $fields['join_late_minutes'] = $lateMinutes;
                    $fields['join_label'] = 'Not joined · '.$this->formatLateMinutes($lateMinutes);
                } else {
                    $fields['join_status'] = 'pending';
                    $fields['join_label'] = 'Not yet';
                }
            } elseif ($isToday) {
                $fields['join_status'] = 'pending';
                $fields['join_label'] = 'Not yet';
            }

            $byUser[(int) $userId] = $fields;
        }

        return ['by_user' => $byUser, 'meta' => $meta];
    }

    private function formatLateMinutes(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return $h > 0 ? sprintf('%dh %02dm', $h, $m) : sprintf('%dm', $m);
    }

    /**
     * KPI totals only (no live/screenshot/row payload). Used for L30 badges.
     *
     * @param  Collection<int, User>  $employees
     * @return array<string, mixed>
     */
    public function kpiTotals(
        Collection $employees,
        string $from,
        string $to,
        ?string $timezone = null,
        ?string $dayReset = null,
    ): array {
        $timezone = $timezone ?: AttendanceTimelineService::defaultTimezone();
        $userIds = $employees->pluck('id')->all();

        // The L30 badges move slowly and cost a full pass over every employee: keep them for two minutes.
        return Cache::remember(
            'att-summary-kpi:'.md5(implode(',', $userIds).'|'.$from.'|'.$to.'|'.$timezone.'|'.($dayReset ?? '')),
            120,
            fn () => $this->computeKpiTotals($employees, $userIds, $from, $to, $timezone, $dayReset)
        );
    }

    /**
     * @param  Collection<int, User>  $employees
     * @param  list<int>  $userIds
     * @return array<string, mixed>
     */
    private function computeKpiTotals(Collection $employees, array $userIds, string $from, string $to, string $timezone, ?string $dayReset): array
    {

        $manualByUser = $userIds === []
            ? collect()
            : AttendancePayrollPeriodLine::query()
                ->whereIn('user_id', $userIds)
                ->where('period_from', $from)
                ->where('period_to', $to)
                ->get()
                ->keyBy('user_id');

        $totals = [
            'worked_seconds' => 0,
            'active_seconds' => 0,
            'manual_seconds' => 0,
            'meeting_seconds' => 0,
            'idle_seconds' => 0,
            'employees_worked' => 0,
        ];

        foreach ($employees as $employee) {
            // Idle episodes are not part of the badges, so skip that per-employee scan of the heartbeats.
            $stats = $this->timelineService->employeePeriodStats($employee, $from, $to, $timezone, $dayReset, false);
            $manualSeconds = (int) ($manualByUser->get($employee->id)?->manual_seconds ?? 0);
            $active = (int) $stats['active_seconds'];
            $idle = (int) $stats['idle_seconds'];
            $worked = $active + $idle;

            if ($worked > 0 || $manualSeconds > 0) {
                $totals['employees_worked']++;
            }

            $totals['worked_seconds'] += $worked + $manualSeconds;
            $totals['active_seconds'] += $active;
            $totals['manual_seconds'] += $manualSeconds;
            $totals['idle_seconds'] += $idle;
        }

        return $this->formatKpiTotals($totals);
    }

    /**
     * Rolling last-30-days window ending on $asOf (any calendar day).
     *
     * @return array{0: string, 1: string}
     */
    public function l30DateRange(?string $timezone = null, ?string $asOf = null): array
    {
        $timezone = $timezone ?: AttendanceTimelineService::defaultTimezone();
        $to = Carbon::parse($asOf ?: now()->timezone($timezone)->toDateString(), $timezone)->toDateString();
        $from = Carbon::parse($to, $timezone)->subDays(30)->toDateString();

        return [$from, $to];
    }

    /**
     * @param  array<string, int>  $totals
     * @return array<string, mixed>
     */
    private function formatKpiTotals(array $totals): array
    {
        return [
            'time_worked' => $this->formatDurationLong($totals['worked_seconds']),
            'timer_active' => $this->formatDurationLong($totals['active_seconds']),
            'manual_entry' => $this->formatDurationLong($totals['manual_seconds']),
            'meeting_hours' => $this->formatDurationLong($totals['meeting_seconds']),
            'idle_time' => $this->formatDurationLong($totals['idle_seconds']),
            'employees_worked' => $totals['employees_worked'],
        ];
    }

    /**
     * @param  Collection<int, AttendanceSession>  $sessions
     * @return array{label: string, updated_label: string|null, is_live: bool}
     */
    private function activitySpan(
        Collection $sessions,
        Carbon $fromAt,
        Carbon $toAt,
        Carbon $now,
        string $timezone,
    ): array {
        if ($sessions->isEmpty()) {
            return ['label' => '—', 'updated_label' => null, 'is_live' => false];
        }

        // Last activity only: the most recent session's login → logout (not the first login of the range).
        $lastSession = $sessions->sortByDesc(fn (AttendanceSession $s) => $s->started_at?->timestamp ?? 0)->first();
        $open = $lastSession->isActive();
        // Green "live" means working right now. A paused session or a break heartbeat is not live.
        $onBreak = $lastSession->status === 'paused' || $lastSession->last_activity_state === 'break';
        $isLive = $open && ! $onBreak;

        $start = $lastSession->started_at->copy()->timezone($timezone);
        $end = $open
            ? $now
            : (($lastSession->ended_at ?? $lastSession->started_at)->copy()->timezone($timezone));

        $updatedLabel = null;
        if ($open) {
            $updatedLabel = 'Updated '.$end->diffForHumans($now, true).' ago';
        } elseif ($lastSession?->ended_at) {
            $updatedLabel = 'Ended '.$lastSession->ended_at->timezone($timezone)->diffForHumans();
        }

        return [
            'label' => $start->format('H:i').' → '.$end->format('H:i'),
            'updated_label' => $updatedLabel,
            'is_live' => $isLive,
        ];
    }

    /**
     * @return array{id: int|null, url: string|null, thumb: string|null, time: string, label: string, sort: int}
     */
    private function lastScreenshotPayload(?AttendanceScreenshot $shot, string $timezone): array
    {
        if (! $shot?->captured_at) {
            return ['id' => null, 'url' => null, 'thumb' => null, 'time' => '—', 'label' => 'No screenshot', 'sort' => 0];
        }

        $at = $shot->captured_at->timezone($timezone);

        return [
            'id' => $shot->id,
            'url' => $shot->imageUrl(),
            'thumb' => $shot->thumbnailUrl() ?: $shot->imageUrl(),
            'time' => $at->format('H:i'),
            'label' => $at->format('M j, h:i A').($shot->activityLabel() ? ' — '.$shot->activityLabel() : ''),
            'sort' => $shot->captured_at->timestamp,
        ];
    }

    /**
     * The same live status Team Monitoring shows, for pages that only need the dot.
     *
     * @param  list<int>  $userIds
     * @return array<int, array{status: string, label: string, sort: int}>
     */
    public function liveStatusForUsers(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if ($userIds === []) {
            return [];
        }

        $sessions = AttendanceSession::query()
            ->whereIn('user_id', $userIds)
            ->whereIn('status', ['active', 'paused'])
            ->orderByDesc('started_at')
            ->get()
            ->unique('user_id')
            ->keyBy('user_id');

        $now = now();
        $out = [];
        foreach ($userIds as $id) {
            $session = $sessions->get($id);
            // Only people who are clocked in need their latest heartbeat. One indexed lookup each:
            // a grouped MAX(id) over everyone scans millions of rows.
            $log = $session
                ? AttendanceActivityLog::query()
                    ->where('user_id', $id)
                    ->orderByDesc('recorded_at')
                    ->first(['id', 'user_id', 'recorded_at', 'idle_seconds'])
                : null;
            $out[$id] = $this->liveStatus($session, $log, $now);
        }

        return $out;
    }

    /**
     * @return array{status: string, label: string, sort: int}
     */
    private function liveStatus(?AttendanceSession $activeSession, ?AttendanceActivityLog $latestLog, Carbon $now): array
    {
        if (! $activeSession) {
            return ['status' => 'absent', 'label' => 'Absent', 'sort' => 3];
        }

        $state = $activeSession->status === 'paused'
            ? 'break'
            : ($activeSession->last_activity_state
                ?? 'working');

        if ($state === 'break') {
            return ['status' => 'break', 'label' => 'On break', 'sort' => 2];
        }

        $idleSeconds = (int) ($latestLog?->idle_seconds ?? 0);
        $staleSeconds = $latestLog?->recorded_at
            ? max(0, $latestLog->recorded_at->diffInSeconds($now))
            : max(0, ($activeSession->updated_at ?? $activeSession->started_at)->diffInSeconds($now));

        if ($state === 'idle' || $staleSeconds >= 300) {
            $idleFor = max($idleSeconds, $staleSeconds);
            if ($idleFor >= 300) {
                return ['status' => 'idle', 'label' => 'Idle', 'sort' => 2];
            }
        }

        return ['status' => 'working', 'label' => 'Working', 'sort' => 1];
    }

    private function spanStartMinutes(string $label): int
    {
        if (preg_match('/^(\d{1,2}):(\d{2})/', $label, $m)) {
            return ((int) $m[1] * 60) + (int) $m[2];
        }

        return -1;
    }

    public function formatClock(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);

        return sprintf('%02d:%02d', $h, $m);
    }

    public function formatHoursRounded(int $seconds): string
    {
        return (string) (int) round(max(0, $seconds) / 3600);
    }

    public function formatDurationLong(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);

        if ($h > 0 && $m > 0) {
            return sprintf('%dh %dm', $h, $m);
        }
        if ($h > 0) {
            return sprintf('%dh', $h);
        }

        return sprintf('%dm', $m);
    }

    public function defaultDateRange(?string $timezone = null): array
    {
        return $this->l30DateRange($timezone);
    }
}
