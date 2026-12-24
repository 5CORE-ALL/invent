<?php

namespace App\Services\Attendance;

use App\Models\AttendanceActivityLog;
use App\Models\AttendanceDailySummary;
use App\Models\AttendancePolicy;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Services\TeamLoggerService;
use App\Support\AttendanceSessionDaySplit;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AttendanceAnalysisService
{
    public function __construct(
        private readonly TeamLoggerService $teamLoggerService,
    ) {}

    public function buildDailySummary(User $user, string $date): AttendanceDailySummary
    {
        $carbon = Carbon::parse($date);
        $dayStart = $carbon->copy()->startOfDay();
        $dayEnd = $carbon->copy()->endOfDay();
        $sessions = AttendanceSession::query()
            ->where('user_id', $user->id)
            ->where('started_at', '<=', $dayEnd)
            ->where(function ($q) use ($dayStart) {
                $q->whereNull('ended_at')->orWhere('ended_at', '>=', $dayStart);
            })
            ->get();

        // Split using every day the session has activity, then keep this date's slice.
        $weights = AttendanceSessionDaySplit::logWeightsBySession($sessions->pluck('id')->all());

        $activeSeconds = 0;
        $idleSeconds = 0;
        $workSeconds = 0;
        $daySessions = collect();
        $firstIn = null;
        $lastOut = null;
        foreach ($sessions as $session) {
            $parts = AttendanceSessionDaySplit::secondsForSession($session, $weights[(int) $session->id] ?? []);
            $day = $parts[$carbon->toDateString()] ?? null;
            if ($day === null) {
                continue;
            }
            $daySessions->push($session);
            $activeSeconds += (int) $day['active'];
            $idleSeconds += (int) $day['idle'];
            $workSeconds += (int) $day['work'];

            $sessionStart = $session->started_at && $session->started_at->gte($dayStart)
                ? $session->started_at
                : null;
            $sessionEnd = $session->ended_at && $session->ended_at->lte($dayEnd)
                ? $session->ended_at
                : null;
            if ($sessionStart && ($firstIn === null || $sessionStart->lt($firstIn))) {
                $firstIn = $sessionStart;
            }
            if ($sessionEnd && ($lastOut === null || $sessionEnd->gt($lastOut))) {
                $lastOut = $sessionEnd;
            }
        }

        $firstLog = AttendanceActivityLog::query()
            ->where('user_id', $user->id)
            ->whereBetween('recorded_at', [$dayStart, $dayEnd])
            ->min('recorded_at');
        $lastLog = AttendanceActivityLog::query()
            ->where('user_id', $user->id)
            ->whereBetween('recorded_at', [$dayStart, $dayEnd])
            ->max('recorded_at');
        if ($firstLog) {
            $firstLogAt = Carbon::parse($firstLog);
            if ($firstIn === null || $firstLogAt->lt($firstIn)) {
                $firstIn = $firstLogAt;
            }
        }
        if ($lastLog) {
            $lastLogAt = Carbon::parse($lastLog);
            if ($lastOut === null || $lastLogAt->gt($lastOut)) {
                $lastOut = $lastLogAt;
            }
        }

        $sessions = $daySessions;

        $policy = AttendancePolicy::resolveForUser($user);
        $status = $this->resolveDayStatus($sessions, $policy, $workSeconds, $firstIn);

        $topActivities = $this->aggregateTopActivities($user->id, $carbon);
        $productivityScore = $this->computeProductivityScore($activeSeconds, $idleSeconds, $workSeconds, $policy);

        $teamLoggerHours = $this->fetchTeamLoggerHoursForDate($user, $carbon);

        return AttendanceDailySummary::updateOrCreate(
            ['user_id' => $user->id, 'work_date' => $carbon->toDateString()],
            [
                'first_clock_in' => $firstIn,
                'last_clock_out' => $lastOut,
                'total_work_seconds' => $workSeconds,
                'active_seconds' => $activeSeconds,
                'idle_seconds' => $idleSeconds,
                'session_count' => $daySessions->count(),
                'status' => $status,
                'team_logger_hours' => $teamLoggerHours,
                'productivity_score' => $productivityScore,
                'top_activities' => $topActivities,
            ]
        );
    }

    /**
     * @param  Collection<int, AttendanceSession>  $sessions
     */
    private function resolveDayStatus(Collection $sessions, ?AttendancePolicy $policy, int $workSeconds, mixed $firstIn): string
    {
        if ($sessions->isEmpty()) {
            return 'absent';
        }

        $minSeconds = ($policy?->min_daily_hours ?? 8) * 3600;
        if ($workSeconds < $minSeconds * 0.5) {
            return 'half_day';
        }

        if ($policy && $firstIn) {
            if (Carbon::parse($firstIn)->gt($policy->lateAfter(Carbon::parse($firstIn)))) {
                return 'late';
            }
        }

        return 'present';
    }

    /**
     * @return array<int, array{label: string, count: int}>
     */
    private function aggregateTopActivities(int $userId, Carbon $date): array
    {
        $logs = AttendanceActivityLog::query()
            ->where('user_id', $userId)
            ->whereDate('recorded_at', $date)
            ->get(['page_url', 'window_title', 'app_name']);

        $counts = [];
        foreach ($logs as $log) {
            $label = $log->app_name ?: ($log->window_title ?: (parse_url((string) $log->page_url, PHP_URL_PATH) ?: 'Unknown'));
            $label = mb_substr($label, 0, 120);
            $counts[$label] = ($counts[$label] ?? 0) + 1;
        }

        arsort($counts);

        return collect($counts)->take(8)->map(fn ($count, $label) => [
            'label' => $label,
            'count' => $count,
        ])->values()->all();
    }

    private function computeProductivityScore(int $active, int $idle, int $work, ?AttendancePolicy $policy): int
    {
        $total = $active + $idle;
        $activePct = $total > 0 ? ($active / $total) * 100 : 0;
        $minPct = $policy?->min_active_percent ?? 60;

        $hourScore = min(100, ($work / max(1, ($policy?->min_daily_hours ?? 8) * 3600)) * 100);
        $activeScore = min(100, ($activePct / max(1, $minPct)) * 100);

        return (int) round(($hourScore * 0.45) + ($activeScore * 0.55));
    }

    private function fetchTeamLoggerHoursForDate(User $user, Carbon $date): ?float
    {
        try {
            $data = $this->teamLoggerService->fetchByDateRange(
                $date->toDateString(),
                $date->toDateString(),
                true
            );
            $email = strtolower((string) $user->email);
            $mapped = config('payroll.email_mapping', []);
            $lookupEmail = $mapped[$email] ?? $email;

            if (isset($data[$lookupEmail]['total_hours'])) {
                return round((float) $data[$lookupEmail]['total_hours'], 2);
            }
        } catch (\Throwable) {
            // TeamLogger optional
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function sessionAnalytics(AttendanceSession $session): array
    {
        $logs = $session->activityLogs()->orderBy('recorded_at')->get();
        $hourlyIdle = [];

        foreach ($logs as $log) {
            $hour = $log->recorded_at->format('H:00');
            if (! $log->is_active) {
                $hourlyIdle[$hour] = ($hourlyIdle[$hour] ?? 0) + 1;
            }
        }

        return [
            'duration_seconds' => $session->durationSeconds(),
            'active_percent' => $session->activePercent(),
            'heartbeat_count' => $session->heartbeat_count,
            'missed_heartbeats' => $session->missed_heartbeat_count,
            'hourly_idle_counts' => $hourlyIdle,
            'work_location' => $session->work_location,
        ];
    }
}
