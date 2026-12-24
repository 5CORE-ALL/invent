<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DarL30Metrics
{
    public const TARGET = 25;

    public const WINDOW_DAYS = 30;

    public static function percent(int $submittedDays): int
    {
        if ($submittedDays < 0) {
            $submittedDays = 0;
        }

        return (int) round(($submittedDays / self::TARGET) * 100);
    }

    /**
     * Colour band for the Task Summary DAR cell.
     * Above 90% green, 80–90% yellow, below 80% red. Text stays black.
     */
    public static function band(int $percent): string
    {
        if ($percent > 90) {
            return 'high';
        }
        if ($percent >= 80) {
            return 'mid';
        }

        return 'low';
    }

    public static function isSunday(string $ymd): bool
    {
        try {
            return Carbon::parse($ymd)->isSunday();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * A day counts toward DAR when the user logged in and worked.
     * Sunday counts only with that login and work. Filing a DAR proves login
     * on any other day, but a Sunday filing alone does not.
     *
     * @param  array<string, true>  $loggedIn
     */
    public static function dayCounts(string $ymd, array $loggedIn): bool
    {
        if ($ymd === '') {
            return false;
        }

        return isset($loggedIn[$ymd]);
    }

    /**
     * Filing a DAR marks that day as logged in, except Sunday.
     * Sunday still needs a real login and work record.
     *
     * @param  array<string, true>  $loggedIn
     */
    public static function markFiledAsLoggedIn(array &$loggedIn, string $ymd): void
    {
        if ($ymd === '' || self::isSunday($ymd)) {
            return;
        }
        $loggedIn[$ymd] = true;
    }

    /**
     * @param  list<string>  $submittedYmd
     * @param  list<string>|null  $loggedInYmd  Null treats every day as logged in.
     * @return list<array{date: string, label: string, submitted: int, filed: int, weekend: bool, sunday: bool, logged_in: bool, counted: bool}>
     */
    public static function series(array $submittedYmd, ?Carbon $end = null, ?array $loggedInYmd = null): array
    {
        $end = ($end ?? Carbon::now())->copy()->startOfDay();
        $filed = self::dateSet($submittedYmd);
        $loggedIn = $loggedInYmd === null ? null : self::dateSet($loggedInYmd);
        if ($loggedIn !== null) {
            foreach ($filed as $ymd => $_) {
                self::markFiledAsLoggedIn($loggedIn, $ymd);
            }
        }

        $out = [];
        $cursor = $end->copy()->subDays(self::WINDOW_DAYS - 1);
        for ($i = 0; $i < self::WINDOW_DAYS; $i++) {
            $out[] = self::dayPoint($cursor, $filed, $loggedIn);
            $cursor->addDay();
        }

        return $out;
    }

    /**
     * Current calendar month through $end (office date). One row per day from the 1st.
     *
     * @param  list<string>  $submittedYmd
     * @param  list<string>|null  $loggedInYmd  Null treats every day as logged in.
     * @return list<array{date: string, label: string, submitted: int, filed: int, weekend: bool, sunday: bool, logged_in: bool, counted: bool}>
     */
    public static function monthSeries(array $submittedYmd, ?Carbon $end = null, ?array $loggedInYmd = null): array
    {
        $end = ($end ?? Carbon::now())->copy()->startOfDay();
        $filed = self::dateSet($submittedYmd);
        $loggedIn = $loggedInYmd === null ? null : self::dateSet($loggedInYmd);
        if ($loggedIn !== null) {
            foreach ($filed as $ymd => $_) {
                self::markFiledAsLoggedIn($loggedIn, $ymd);
            }
        }

        $out = [];
        $cursor = $end->copy()->startOfMonth();
        while ($cursor->lte($end)) {
            $out[] = self::dayPoint($cursor, $filed, $loggedIn);
            $cursor->addDay();
        }

        return $out;
    }

    /**
     * Current-month DAR for the top bar. Counted DAR days this month ÷ 25.
     * Sunday counts only when the user logged in and worked that day.
     *
     * @return array{dar_count: int, dar_target: int, dar_pct: int, dar_band: string}
     */
    public static function forUserIdCurrentMonth(?int $userId, ?Carbon $end = null): array
    {
        $metrics = self::forUserId($userId, $end);

        return [
            'dar_count' => (int) ($metrics['dar_l30_count'] ?? 0),
            'dar_target' => (int) ($metrics['dar_l30_target'] ?? self::TARGET),
            'dar_pct' => (int) ($metrics['dar_l30_pct'] ?? 0),
            'dar_band' => (string) ($metrics['dar_l30_band'] ?? 'low'),
        ];
    }

    /**
     * @param  list<string>  $submittedYmd
     * @param  list<string>|null  $loggedInYmd
     * @return array{dar_count: int, dar_target: int, dar_pct: int, dar_band: string}
     */
    public static function forUserMonth(array $submittedYmd, ?Carbon $end = null, ?array $loggedInYmd = null): array
    {
        $series = self::monthSeries($submittedYmd, $end, $loggedInYmd);
        $count = 0;
        foreach ($series as $pt) {
            $count += (int) $pt['submitted'];
        }
        $pct = self::percent($count);

        return [
            'dar_count' => $count,
            'dar_target' => self::TARGET,
            'dar_pct' => $pct,
            'dar_band' => self::band($pct),
        ];
    }

    /**
     * Current-month DAR metrics for one user id. Keys stay dar_l30_* so existing screens keep reading them.
     *
     * @return array{dar_l30_count: int, dar_l30_target: int, dar_l30_pct: int, dar_l30_band: string, dar_l30_series: list<array{date: string, label: string, submitted: int, filed: int, weekend: bool, sunday: bool, logged_in: bool, counted: bool}>}
     */
    public static function forUserId(?int $userId, ?Carbon $end = null): array
    {
        if (! $userId) {
            return self::forUser([], $end, []);
        }

        $all = self::forUserIds([(int) $userId], $end);

        return $all[(int) $userId] ?? self::forUser([], $end, []);
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, array{dar_l30_count: int, dar_l30_target: int, dar_l30_pct: int, dar_l30_band: string, dar_l30_series: list<array{date: string, label: string, submitted: int, filed: int, weekend: bool, sunday: bool, logged_in: bool, counted: bool}>}>
     */
    public static function forUserIds(array $userIds, ?Carbon $end = null): array
    {
        $end = ($end ?? Carbon::now())->copy()->startOfDay();
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        $out = [];
        foreach ($userIds as $userId) {
            $out[$userId] = self::forUser([], $end, []);
        }
        if ($userIds === []) {
            return $out;
        }

        $from = $end->copy()->startOfMonth()->toDateString();
        $to = $end->toDateString();
        $filedByUser = self::filedDatesByUser($userIds, $from, $to);
        $loggedInByUser = self::loggedInDatesByUser($userIds, $from, $to);

        foreach ($userIds as $userId) {
            $filed = array_keys($filedByUser[$userId] ?? []);
            $loggedIn = array_keys($loggedInByUser[$userId] ?? []);
            $out[$userId] = self::forUser($filed, $end, $loggedIn);
        }

        return $out;
    }

    /**
     * Current calendar month through $end. Target is 25 days.
     *
     * @param  list<string>  $submittedYmd
     * @param  list<string>|null  $loggedInYmd
     * @return array{dar_l30_count: int, dar_l30_target: int, dar_l30_pct: int, dar_l30_band: string, dar_l30_series: list<array{date: string, label: string, submitted: int, filed: int, weekend: bool, sunday: bool, logged_in: bool, counted: bool}>}
     */
    public static function forUser(array $submittedYmd, ?Carbon $end = null, ?array $loggedInYmd = null): array
    {
        $month = self::forUserMonth($submittedYmd, $end, $loggedInYmd);

        return [
            'dar_l30_count' => $month['dar_count'],
            'dar_l30_target' => $month['dar_target'],
            'dar_l30_pct' => $month['dar_pct'],
            'dar_l30_band' => $month['dar_band'],
            'dar_l30_series' => self::monthSeries($submittedYmd, $end, $loggedInYmd),
        ];
    }

    /**
     * Days the user was logged in, keyed by user id then Y-m-d.
     * A filed DAR also marks that day as logged in.
     *
     * @param  list<int>  $userIds
     * @return array<int, array<string, true>>
     */
    public static function loggedInDatesByUser(array $userIds, string $from, string $to): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        $out = [];
        foreach ($userIds as $userId) {
            $out[$userId] = [];
        }
        if ($userIds === []) {
            return $out;
        }

        $hasPresenceTable = Schema::hasTable('attendance_sessions')
            || Schema::hasTable('attendance_daily_summaries')
            || Schema::hasTable('team_logger_daily_hours');

        if (! $hasPresenceTable) {
            $cursor = Carbon::parse($from)->startOfDay();
            $end = Carbon::parse($to)->startOfDay();
            while ($cursor->lte($end)) {
                $ymd = $cursor->toDateString();
                foreach ($userIds as $userId) {
                    $out[$userId][$ymd] = true;
                }
                $cursor->addDay();
            }
        } else {
            if (Schema::hasTable('attendance_daily_summaries')) {
                DB::table('attendance_daily_summaries')
                    ->whereIn('user_id', $userIds)
                    ->whereDate('work_date', '>=', $from)
                    ->whereDate('work_date', '<=', $to)
                    ->get(['user_id', 'work_date', 'first_clock_in', 'active_seconds', 'total_work_seconds'])
                    ->each(function ($row) use (&$out) {
                        $worked = ! empty($row->first_clock_in)
                            || (int) ($row->active_seconds ?? 0) > 0
                            || (int) ($row->total_work_seconds ?? 0) > 0;
                        if (! $worked) {
                            return;
                        }
                        $ymd = self::ymd($row->work_date);
                        $uid = (int) $row->user_id;
                        if ($ymd !== '' && isset($out[$uid])) {
                            $out[$uid][$ymd] = true;
                        }
                    });
            }

            if (Schema::hasTable('attendance_sessions')) {
                $rangeStart = Carbon::parse($from)->startOfDay();
                $rangeEnd = Carbon::parse($to)->endOfDay();
                DB::table('attendance_sessions')
                    ->whereIn('user_id', $userIds)
                    ->where('started_at', '<=', $rangeEnd->toDateTimeString())
                    ->where(function ($q) use ($rangeStart) {
                        $q->whereNull('ended_at')
                            ->orWhere('ended_at', '>=', $rangeStart->toDateTimeString());
                    })
                    ->get(['user_id', 'started_at', 'ended_at'])
                    ->each(function ($row) use (&$out, $rangeStart, $rangeEnd) {
                        if (empty($row->started_at)) {
                            return;
                        }
                        $uid = (int) $row->user_id;
                        if (! isset($out[$uid])) {
                            return;
                        }
                        $start = Carbon::parse($row->started_at)->startOfDay();
                        $end = ! empty($row->ended_at)
                            ? Carbon::parse($row->ended_at)->startOfDay()
                            : $rangeEnd->copy()->startOfDay();
                        if ($start->lt($rangeStart)) {
                            $start = $rangeStart->copy();
                        }
                        if ($end->gt($rangeEnd)) {
                            $end = $rangeEnd->copy()->startOfDay();
                        }
                        while ($start->lte($end)) {
                            $out[$uid][$start->toDateString()] = true;
                            $start->addDay();
                        }
                    });
            }

            if (Schema::hasTable('team_logger_daily_hours') && Schema::hasTable('users')) {
                $emails = DB::table('users')
                    ->whereIn('id', $userIds)
                    ->pluck('email', 'id');
                $emailToId = [];
                foreach ($emails as $id => $email) {
                    $key = strtolower(trim((string) $email));
                    if ($key !== '') {
                        $emailToId[$key] = (int) $id;
                    }
                }
                if ($emailToId !== []) {
                    DB::table('team_logger_daily_hours')
                        ->whereDate('work_date', '>=', $from)
                        ->whereDate('work_date', '<=', $to)
                        ->get(['employee_email', 'work_date', 'total_hours', 'active_hours'])
                        ->each(function ($row) use (&$out, $emailToId) {
                            $hours = (float) ($row->active_hours ?? 0);
                            if ($hours <= 0) {
                                $hours = (float) ($row->total_hours ?? 0);
                            }
                            if ($hours <= 0) {
                                return;
                            }
                            $uid = $emailToId[strtolower(trim((string) $row->employee_email))] ?? 0;
                            $ymd = self::ymd($row->work_date);
                            if ($uid > 0 && $ymd !== '' && isset($out[$uid])) {
                                $out[$uid][$ymd] = true;
                            }
                        });
                }
            }
        }

        foreach (self::filedDatesByUser($userIds, $from, $to) as $uid => $dates) {
            foreach ($dates as $ymd => $_) {
                self::markFiledAsLoggedIn($out[$uid], $ymd);
            }
        }

        return $out;
    }

    /**
     * Compact 30-day submitted / missed strip for the Task Summary cell.
     *
     * @param  list<array{submitted?: int|bool, weekend?: bool, sunday?: bool, logged_in?: bool}>  $series
     */
    public static function sparklineSvg(array $series, int $width = 72, int $height = 16): string
    {
        $n = count($series);
        if ($n === 0) {
            return '';
        }

        $gap = 0.6;
        $barW = $width / $n;
        $inner = max(0.6, $barW - $gap);
        $parts = [
            '<svg class="task-summary-dar-spark" width="'.$width.'" height="'.$height.'" viewBox="0 0 '.$width.' '.$height.'" aria-hidden="true" focusable="false">',
        ];

        foreach ($series as $i => $pt) {
            $submitted = ! empty($pt['submitted']);
            $sundayOff = ! empty($pt['sunday']) && empty($pt['logged_in']);
            $saturdayOff = ! empty($pt['weekend']) && empty($pt['sunday']);
            $off = $saturdayOff || $sundayOff || (array_key_exists('logged_in', $pt) && empty($pt['logged_in']));
            $bh = $submitted ? $height : max(2, (int) round($height * 0.18));
            $x = $i * $barW + ($gap / 2);
            $y = $height - $bh;
            if ($submitted) {
                $fill = '#0f766e';
            } elseif ($off) {
                $fill = '#e5e7eb';
            } else {
                $fill = '#fca5a5';
            }
            $parts[] = '<rect x="'.round($x, 2).'" y="'.$y.'" width="'.round($inner, 2).'" height="'.$bh.'" rx="0.6" fill="'.$fill.'"></rect>';
        }

        $parts[] = '</svg>';

        return implode('', $parts);
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, array<string, true>>
     */
    private static function filedDatesByUser(array $userIds, string $from, string $to): array
    {
        $out = [];
        foreach ($userIds as $userId) {
            $out[$userId] = [];
        }
        if ($userIds === [] || ! Schema::hasTable('dars')) {
            return $out;
        }

        DB::table('dars')
            ->whereIn('user_id', $userIds)
            ->whereDate('report_date', '>=', $from)
            ->whereDate('report_date', '<=', $to)
            ->get(['user_id', 'report_date'])
            ->each(function ($row) use (&$out) {
                $uid = (int) $row->user_id;
                $ymd = self::ymd($row->report_date);
                if ($ymd !== '' && isset($out[$uid])) {
                    $out[$uid][$ymd] = true;
                }
            });

        return $out;
    }

    /**
     * @param  array<string, true>  $filed
     * @param  array<string, true>|null  $loggedIn
     * @return array{date: string, label: string, submitted: int, filed: int, weekend: bool, sunday: bool, logged_in: bool, counted: bool}
     */
    private static function dayPoint(Carbon $cursor, array $filed, ?array $loggedIn): array
    {
        $ymd = $cursor->format('Y-m-d');
        $isSunday = $cursor->isSunday();
        $wasLoggedIn = $loggedIn === null ? true : isset($loggedIn[$ymd]);
        $wasFiled = isset($filed[$ymd]);
        // Sunday counts only when the user logged in and worked. Other days count when logged in.
        $counted = $wasFiled && $wasLoggedIn;

        return [
            'date' => $ymd,
            'label' => $cursor->format('d M'),
            'submitted' => $counted ? 1 : 0,
            'filed' => $wasFiled ? 1 : 0,
            'weekend' => $cursor->isWeekend(),
            'sunday' => $isSunday,
            'logged_in' => $wasLoggedIn,
            'counted' => $counted,
        ];
    }

    /**
     * @param  list<string>  $dates
     * @return array<string, true>
     */
    private static function dateSet(array $dates): array
    {
        $set = [];
        foreach ($dates as $ymd) {
            $ymd = self::ymd($ymd);
            if ($ymd !== '') {
                $set[$ymd] = true;
            }
        }

        return $set;
    }

    private static function ymd(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        try {
            return Carbon::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            return '';
        }
    }
}
