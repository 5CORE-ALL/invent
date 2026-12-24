<?php

namespace App\Support;

use App\Models\AttendanceSession;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Puts a clock-in session's active time on the calendar days the person
 * actually worked. A session that stays open overnight is split by that
 * day's activity logs, so Friday keeps Friday's hours.
 */
class AttendanceSessionDaySplit
{
    /**
     * @param  array<string, int>  $weightsByDate  Y-m-d => activity weight
     * @return array<string, int> Y-m-d => seconds
     */
    public static function allocate(int $totalSeconds, array $weightsByDate): array
    {
        $totalSeconds = max(0, $totalSeconds);
        $weights = [];
        foreach ($weightsByDate as $date => $weight) {
            $date = self::ymd($date);
            $weight = max(0, (int) $weight);
            if ($date !== '' && $weight > 0) {
                $weights[$date] = ($weights[$date] ?? 0) + $weight;
            }
        }
        ksort($weights);

        if ($totalSeconds === 0 || $weights === []) {
            return [];
        }

        $sum = array_sum($weights);
        $dates = array_keys($weights);
        $last = $dates[count($dates) - 1];
        $out = [];
        $used = 0;
        foreach ($weights as $date => $weight) {
            if ($date === $last) {
                $out[$date] = $totalSeconds - $used;
            } else {
                $part = (int) floor($totalSeconds * $weight / $sum);
                $out[$date] = $part;
                $used += $part;
            }
        }

        return $out;
    }

    /**
     * Active seconds per user per calendar day, both dates included.
     *
     * @param  list<int>  $userIds
     * @return array<int, array<string, int>>
     */
    public static function activeSecondsByUserDay(array $userIds, string $fromDate, string $toDate): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        $out = [];
        foreach ($userIds as $userId) {
            $out[$userId] = [];
        }
        if ($userIds === [] || ! Schema::hasTable('attendance_sessions')) {
            return $out;
        }

        $from = Carbon::parse($fromDate)->startOfDay();
        $to = Carbon::parse($toDate)->endOfDay();
        $sessions = AttendanceSession::query()
            ->whereIn('user_id', $userIds)
            ->where('started_at', '<=', $to)
            ->where(function ($q) use ($from) {
                $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from);
            })
            ->get(['id', 'user_id', 'started_at', 'ended_at', 'total_active_seconds', 'total_idle_seconds', 'total_break_seconds']);

        $weights = self::logWeightsBySession($sessions->pluck('id')->all(), $fromDate, $toDate);

        foreach ($sessions as $session) {
            $uid = (int) $session->user_id;
            if (! isset($out[$uid])) {
                continue;
            }
            foreach (self::secondsForSession($session, $weights[(int) $session->id] ?? []) as $date => $parts) {
                if ($date < $fromDate || $date > $toDate) {
                    continue;
                }
                $out[$uid][$date] = ($out[$uid][$date] ?? 0) + (int) $parts['active'];
            }
        }

        return $out;
    }

    /**
     * Split one session across the days it has activity.
     *
     * @param  array<string, int>  $weightsByDate
     * @return array<string, array{active: int, idle: int, break: int, work: int, logs: int}>
     */
    public static function secondsForSession(AttendanceSession $session, array $weightsByDate = []): array
    {
        if ($weightsByDate === [] && $session->id) {
            $weightsByDate = self::logWeightsBySession([(int) $session->id])[(int) $session->id] ?? [];
        }

        $startDate = $session->started_at ? $session->started_at->toDateString() : '';
        if ($weightsByDate === [] && $startDate !== '') {
            $weightsByDate = [$startDate => 1];
        }

        $active = self::allocate((int) $session->total_active_seconds, $weightsByDate);
        $idle = self::allocate((int) $session->total_idle_seconds, $weightsByDate);
        $break = self::allocate((int) ($session->total_break_seconds ?? 0), $weightsByDate);

        $out = [];
        foreach ($weightsByDate as $date => $logs) {
            $date = self::ymd($date);
            if ($date === '') {
                continue;
            }
            $dayActive = (int) ($active[$date] ?? 0);
            $dayIdle = (int) ($idle[$date] ?? 0);
            $out[$date] = [
                'active' => $dayActive,
                'idle' => $dayIdle,
                'break' => (int) ($break[$date] ?? 0),
                'work' => $dayActive + $dayIdle,
                'logs' => (int) $logs,
            ];
        }

        return $out;
    }

    /**
     * @param  list<int>  $sessionIds
     * @return array<int, array<string, int>>
     */
    public static function logWeightsBySession(array $sessionIds, ?string $fromDate = null, ?string $toDate = null): array
    {
        $sessionIds = array_values(array_unique(array_filter(array_map('intval', $sessionIds))));
        if ($sessionIds === [] || ! Schema::hasTable('attendance_activity_logs')) {
            return [];
        }

        $query = DB::table('attendance_activity_logs')
            ->whereIn('attendance_session_id', $sessionIds);
        if ($fromDate) {
            $query->where('recorded_at', '>=', Carbon::parse($fromDate)->startOfDay());
        }
        if ($toDate) {
            $query->where('recorded_at', '<=', Carbon::parse($toDate)->endOfDay());
        }

        $out = [];
        $query->selectRaw('attendance_session_id, DATE(recorded_at) as work_date, COUNT(*) as logs')
            ->groupBy('attendance_session_id', 'work_date')
            ->get()
            ->each(function ($row) use (&$out) {
                $sid = (int) $row->attendance_session_id;
                $date = self::ymd($row->work_date);
                if ($sid > 0 && $date !== '') {
                    $out[$sid][$date] = (int) $row->logs;
                }
            });

        return $out;
    }

    private static function ymd(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        try {
            return Carbon::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            return '';
        }
    }
}
