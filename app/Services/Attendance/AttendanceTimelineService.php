<?php

namespace App\Services\Attendance;

use App\Models\AttendanceActivityLog;
use App\Models\AttendanceDailySummary;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Support\AttendanceFraudAlerts;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AttendanceTimelineService
{
  public static function defaultTimezone(): string
  {
    return (string) config('attendance.timeline_timezone', 'America/Los_Angeles');
  }

  /**
   * Day reset in the display timezone that matches 12:30 PM IST.
   * In California that is 00:00 during PDT and 23:00 during PST.
   */
  public static function defaultDayReset(?string $timezone = null): string
  {
    $timezone = $timezone ?: self::defaultTimezone();
    $ist = (string) config('attendance.timeline_day_reset_ist', '12:30');

    return now('Asia/Kolkata')->setTimeFromTimeString($ist)->timezone($timezone)->format('H:i');
  }

  /**
   * The attendance "day" that contains right now. Days start at $dayReset in $timezone, so before
   * the reset time today's calendar date refers to a window that has not started yet (empty);
   * the current attendance day is still the previous calendar date.
   */
  public static function currentDate(?string $timezone = null, ?string $dayReset = null): string
  {
    $timezone = $timezone ?: self::defaultTimezone();
    $dayReset = $dayReset ?: self::defaultDayReset($timezone);

    $now = now()->timezone($timezone);
    $start = Carbon::parse($now->toDateString().' '.$dayReset, $timezone);

    return ($now->lt($start) ? $now->copy()->subDay() : $now)->toDateString();
  }

  /**
   * @return array<string, string>
   */
  public static function timezoneOptions(): array
  {
    return [
      'America/Los_Angeles' => 'California (PT)',
      'Asia/Kolkata' => 'India (IST)',
      'America/New_York' => 'Ohio (ET)',
      'Asia/Shanghai' => 'China (CST)',
    ];
  }

  /**
   * @return array<string, string>
   */
  public static function dayResetOptions(?string $timezone = null): array
  {
    $timezone = $timezone ?: self::defaultTimezone();
    $istEquivalent = self::defaultDayReset($timezone);
    $options = [
      '00:00' => '00:00 to 23:59',
      '04:00' => '04:00 to 03:59 Next day',
      '06:00' => '06:00 to 05:59 Next day',
      '09:00' => '09:00 to 08:59 Next day',
      '12:30' => '12:30 to 12:29 Next day',
    ];

    if (! isset($options[$istEquivalent])) {
      $end = Carbon::createFromFormat('H:i', $istEquivalent)->addDay()->subMinute()->format('H:i');
      $options[$istEquivalent] = $istEquivalent.' to '.$end.' Next day';
    }

    $options[$istEquivalent] .= ' (12:30 PM IST)';
    ksort($options);

    return $options;
  }

  /**
   * @param  Collection<int, User>  $employees
   * @return array{
   *   day_start: string,
   *   day_end: string,
   *   timezone: string,
   *   day_reset: string,
   *   axis_hours: array<int, string>,
   *   rows: array<int, array<string, mixed>>
   * }
   */
  public function teamTimeline(Collection $employees, string $date, ?string $timezone = null, ?string $dayReset = null): array
  {
    $timezone = $timezone ?: self::defaultTimezone();
    $dayReset = $dayReset ?: self::defaultDayReset($timezone);

    // The selected day (honouring "Day reset") is the one real window for sessions, heartbeats,
    // bars and totals. Previously only the axis labels followed it.
    [$dayStart, $dayEnd] = $this->dayWindow($date, $timezone, $dayReset);
    [$segStart, $segEnd] = [$dayStart, $dayEnd];
    $userIds = $employees->pluck('id')->all();

    if ($userIds === []) {
      return $this->emptyPayload($dayStart, $dayEnd, $timezone, $dayReset);
    }

    $sessionsByUser = $this->sessionsInWindow($userIds, $segStart, $segEnd)->groupBy('user_id');
    $sessionIds = $sessionsByUser->flatten(1)->pluck('id')->all();

    $logsByUser = collect();
    if ($sessionIds !== []) {
      [$logFrom, $logTo] = $this->appTimezoneBounds($segStart, $segEnd);
      $logsByUser = AttendanceActivityLog::query()
        ->whereIn('attendance_session_id', $sessionIds)
        ->where('recorded_at', '>=', $logFrom)
        ->where('recorded_at', '<', $logTo)
        ->orderBy('recorded_at')
        ->get()
        ->groupBy('user_id');
    }

    // Daily summaries are keyed by the app-timezone calendar date of the session start, so they
    // only line up with the window in that timezone with a midnight reset.
    $summaries = $this->summariesUsable($timezone, $dayReset)
      ? AttendanceDailySummary::query()
        ->whereIn('user_id', $userIds)
        ->whereDate('work_date', $date)
        ->get()
        ->keyBy('user_id')
      : collect();

    $heartbeatInterval = max(1, (int) config('attendance.heartbeat_interval_seconds', 15));
    $now = now()->timezone($timezone);
    $fraudAlerts = AttendanceFraudAlerts::forUsers($userIds);

    $rows = [];
    foreach ($employees as $employee) {
      $userSessions = $sessionsByUser->get($employee->id, collect());
      $userLogs = $logsByUser->get($employee->id, collect());
      $activeSession = $userSessions->first(fn (AttendanceSession $s) => $s->isActive());
      $summary = $summaries->get($employee->id);

      $stats = $this->rowStats($userSessions, $summary, $activeSession, $now, $segStart, $segEnd);

      // Clicks and keystrokes the desktop agent reported in this window. "Tracked" separates a real 0
      // from an agent that sent no input data (old agent / no Accessibility permission).
      $clicks = (int) $userLogs->sum('mouse_click_count');
      $keys = (int) $userLogs->sum('keystroke_count');
      $inputTracked = AttendanceService::inputTrackedColumnExists()
        ? $userLogs->contains(fn (AttendanceActivityLog $log) => (int) ($log->input_tracked ?? 0) === 1)
        : false;
      $inputTracked = $inputTracked || $clicks > 0 || $keys > 0;
      $stats['click_count'] = $clicks;
      $stats['key_count'] = $keys;
      $stats['input_tracked'] = $inputTracked;
      $stats['clicks_label'] = $inputTracked ? number_format($clicks) : '—';
      $stats['keys_label'] = $inputTracked ? number_format($keys) : '—';

      $segments = $this->buildDisplaySegments(
        $userSessions,
        $userLogs,
        $segStart,
        $segEnd,
        $activeSession,
        $now,
        $heartbeatInterval,
      );

      $rows[] = [
        'user_id' => $employee->id,
        'name' => $employee->name,
        'email' => $employee->email,
        'designation' => $employee->designation,
        'segments' => $segments,
        'stats' => $stats,
        'fraud_alert' => $fraudAlerts[$employee->id] ?? null,
        'is_live' => (bool) $activeSession,
        'live_state' => $activeSession
          ? ($activeSession->status === 'paused' || $activeSession->last_activity_state === 'break'
              ? 'break'
              : ($activeSession->last_activity_state ?? 'working'))
          : null,
        'detail_url' => route('attendance.employee', $employee).'?'.(
            $date === now()->timezone($timezone)->toDateString()
                ? 'period=today'
                : 'period=custom&from='.$date.'&to='.$date
        ),
      ];
    }

    return [
      'day_start' => $dayStart->toIso8601String(),
      'day_end' => $dayEnd->toIso8601String(),
      'timezone' => $timezone,
      'day_reset' => $dayReset,
      'axis_hours' => $this->axisLabels($dayStart),
      'rows' => $rows,
    ];
  }

  /**
   * @return array{0: Carbon, 1: Carbon}
   */
  public function dayWindow(string $date, ?string $timezone = null, ?string $dayReset = null): array
  {
    $timezone = $timezone ?: self::defaultTimezone();
    $dayReset = $dayReset ?: self::defaultDayReset($timezone);

    $dayStart = Carbon::parse($date.' '.$dayReset, $timezone);
    $dayEnd = $dayStart->copy()->addDay();

    return [$dayStart, $dayEnd];
  }

  /**
   * @return array{0: Carbon, 1: Carbon}
   */
  public function calendarWindow(string $date, ?string $timezone = null): array
  {
    $timezone = $timezone ?: self::defaultTimezone();
    $start = Carbon::parse($date, $timezone)->startOfDay();
    $end = $start->copy()->endOfDay();

    return [$start, $end];
  }

  /**
   * @param  array<int, int>  $userIds
   * @return Collection<int, AttendanceSession>
   */
  private function sessionsInWindow(array $userIds, Carbon $dayStart, Carbon $dayEnd): Collection
  {
    // Timestamps are stored as naive datetimes in the app timezone. A window expressed in the
    // viewer's timezone (India, Ohio, China...) must be converted first, otherwise Laravel binds
    // its wall-clock digits as if they were app-timezone and the wrong sessions are returned.
    [$fromBound, $toBound] = $this->appTimezoneBounds($dayStart, $dayEnd);

    return AttendanceSession::query()
      ->whereIn('user_id', $userIds)
      ->where('started_at', '<', $toBound)
      ->where(function ($q) use ($fromBound) {
        $q->whereNull('ended_at')
          ->orWhere('ended_at', '>', $fromBound);
      })
      ->orderBy('started_at')
      ->get();
  }

  /**
   * Visible timeline: session blocks (working/break) plus idle overlays from heartbeats.
   *
   * @param  Collection<int, AttendanceSession>  $userSessions
   * @param  Collection<int, AttendanceActivityLog>  $userLogs
   * @return array<int, array<string, mixed>>
   */
  private function buildDisplaySegments(
    Collection $userSessions,
    Collection $userLogs,
    Carbon $dayStart,
    Carbon $dayEnd,
    ?AttendanceSession $activeSession,
    Carbon $now,
    int $heartbeatInterval,
  ): array {
    $base = $this->segmentsFromSessions($userSessions, $dayStart, $dayEnd, $now);

    if ($userLogs->isEmpty()) {
      return $base;
    }

    $fromLogs = $this->segmentsFromLogsBucketed(
      $userLogs,
      $dayStart,
      $dayEnd,
      $activeSession,
      $now,
      60,
    );

    $logWidth = array_sum(array_column($fromLogs, 'width_pct'));
    if ($logWidth >= 2.0) {
      return $fromLogs;
    }

    $overlays = array_values(array_filter(
      $fromLogs,
      fn (array $segment) => in_array($segment['state'], ['idle', 'break'], true),
    ));

    return array_merge($base, $this->mergeAdjacent($overlays));
  }

  /**
   * Bucket heartbeats into 1-minute slices so bars are wide enough to see.
   *
   * @param  Collection<int, AttendanceActivityLog>  $logs
   * @return array<int, array<string, mixed>>
   */
  private function segmentsFromLogsBucketed(
    Collection $logs,
    Carbon $dayStart,
    Carbon $dayEnd,
    ?AttendanceSession $activeSession,
    Carbon $now,
    int $bucketSeconds = 60,
  ): array {
    $cap = $now->lt($dayEnd) ? $now : $dayEnd;
    $buckets = [];

    foreach ($logs as $log) {
      $at = $log->recorded_at->copy();
      if ($at->lt($dayStart) || $at->gt($dayEnd)) {
        continue;
      }

      $offset = max(0, $at->getTimestamp() - $dayStart->getTimestamp());
      $key = intdiv($offset, $bucketSeconds);
      $buckets[$key] = $this->resolveState($log);
    }

    if ($activeSession && $logs->isNotEmpty()) {
      $lastLog = $logs->last()->recorded_at->copy();
      $cursor = $lastLog->copy()->addSeconds($bucketSeconds);
      $state = $activeSession->status === 'paused'
        ? 'break'
        : ($activeSession->last_activity_state ?? 'working');

      while ($cursor->lt($cap)) {
        $offset = max(0, $cursor->getTimestamp() - $dayStart->getTimestamp());
        $key = intdiv($offset, $bucketSeconds);
        $buckets[$key] = in_array($state, ['idle', 'break'], true) ? $state : 'working';
        $cursor->addSeconds($bucketSeconds);
      }
    }

    if ($buckets === []) {
      return [];
    }

    ksort($buckets);
    $segments = [];

    foreach ($buckets as $key => $state) {
      $start = $dayStart->copy()->addSeconds($key * $bucketSeconds);
      $end = $dayStart->copy()->addSeconds(($key + 1) * $bucketSeconds)->min($dayEnd)->min($cap);

      if ($end->lte($start)) {
        continue;
      }

      $segments[] = $this->makeSegment($start, $end, $state, $dayStart);
    }

    return $this->mergeAdjacent($segments);
  }

  /**
   * @param  Collection<int, AttendanceSession>  $sessions
   * @return array<int, array<string, mixed>>
   */
  private function segmentsFromSessions(Collection $sessions, Carbon $dayStart, Carbon $dayEnd, Carbon $now): array
  {
    $segments = [];
    $cap = $now->lt($dayEnd) ? $now : $dayEnd;

    foreach ($sessions as $session) {
      $start = $session->started_at->copy()->max($dayStart);
      $end = ($session->ended_at ?? ($session->isActive() ? $cap : $session->started_at))->copy()->min($dayEnd);

      if ($end->lte($start)) {
        continue;
      }

      $state = $session->status === 'paused' ? 'break' : 'working';
      $segments[] = $this->makeSegment($start, $end, $state, $dayStart);
    }

    return $this->mergeAdjacent($segments);
  }

  private function resolveState(AttendanceActivityLog $log): string
  {
    $state = $log->activity_state;
    if (in_array($state, ['working', 'idle', 'break'], true)) {
      return $state;
    }

    return $log->is_active ? 'working' : 'idle';
  }

  /**
   * @return array{state: string, start_pct: float, width_pct: float, start_label: string, end_label: string}
   */
  private function makeSegment(Carbon $start, Carbon $end, string $state, Carbon $dayStart): array
  {
    $start = $start->copy();
    $end = $end->copy();
    $dayStart = $dayStart->copy();

    $offset = max(0, $start->getTimestamp() - $dayStart->getTimestamp());
    $duration = max(1, $end->getTimestamp() - $start->getTimestamp());
    // A day is 23h or 25h across a daylight-saving change; scale to the real window length.
    $window = max(1, $dayStart->copy()->addDay()->getTimestamp() - $dayStart->getTimestamp());

    return [
      'state' => $state,
      'color' => $this->stateColor($state),
      'start_pct' => round(($offset / $window) * 100, 3),
      'width_pct' => round(($duration / $window) * 100, 3),
      'start_label' => $start->format('h:i A'),
      'end_label' => $end->format('h:i A'),
    ];
  }

  private function stateColor(string $state): string
  {
    return match ($state) {
      'idle' => '#ef4444',
      'break' => '#eab308',
      default => '#22c55e',
    };
  }

  /**
   * @param  array<int, array<string, mixed>>  $segments
   * @return array<int, array<string, mixed>>
   */
  private function mergeAdjacent(array $segments): array
  {
    if ($segments === []) {
      return [];
    }

    $merged = [$segments[0]];

    for ($i = 1; $i < count($segments); $i++) {
      $prev = &$merged[count($merged) - 1];
      $cur = $segments[$i];
      $gap = $cur['start_pct'] - ($prev['start_pct'] + $prev['width_pct']);

      if ($prev['state'] === $cur['state'] && $gap <= 0.15) {
        if ($gap > 0) {
          $prev['width_pct'] = round($prev['width_pct'] + $gap, 3);
        }
        $prev['width_pct'] = round($prev['width_pct'] + $cur['width_pct'], 3);
        $prev['end_label'] = $cur['end_label'];
      } else {
        $merged[] = $cur;
      }
    }

    return $merged;
  }

  /**
   * @param  Collection<int, AttendanceSession>  $sessions
   * @return array<string, int|float|null>
   */
  private function rowStats(
    Collection $sessions,
    ?AttendanceDailySummary $summary,
    ?AttendanceSession $activeSession,
    Carbon $now,
    ?Carbon $windowStart = null,
    ?Carbon $windowEnd = null,
  ): array {
    // With a window (a calendar day on the timeline) only the slice of each session that falls
    // inside it is counted. Overnight shifts therefore split across the two days instead of
    // being added in full to both, which is what produced 17-20h "days".
    $clipped = false;
    $active = 0;
    $idle = 0;
    $break = 0;

    foreach ($sessions as $session) {
      $share = $this->sessionShareInWindow($session, $windowStart, $windowEnd, $now);
      if ($share < 1.0) {
        $clipped = true;
      }

      $active += (int) round(((int) $session->total_active_seconds) * $share);
      $idle += (int) round(((int) $session->total_idle_seconds) * $share);
      $break += (int) round(((int) ($session->total_break_seconds ?? 0)) * $share);
    }

    if ($activeSession?->status === 'paused' && $activeSession->paused_at) {
      $pausedFrom = $activeSession->paused_at;
      if ($windowStart && $windowEnd) {
        $from = max($pausedFrom->getTimestamp(), $windowStart->getTimestamp());
        $to = min($now->getTimestamp(), $windowEnd->getTimestamp());
        $break += max(0, $to - $from);
      } else {
        $break += max(0, $pausedFrom->diffInSeconds($now));
      }
    }

    // The daily summary holds whole-session totals keyed by start date, so it can only be used as a
    // floor when nothing was clipped; otherwise it would put the overnight tail back in.
    if ($summary && ! $clipped) {
      $active = max($active, (int) $summary->active_seconds);
      $idle = max($idle, (int) $summary->idle_seconds);
    }

    $worked = $active;
    $total = $worked + $idle + $break;
    $activePercent = ($worked + $idle) > 0 ? (int) round(($worked / ($worked + $idle)) * 100) : 0;

    return [
      'worked_seconds' => $worked,
      'idle_seconds' => $idle,
      'break_seconds' => $break,
      'total_seconds' => $total,
      'worked_label' => $this->formatDuration($worked),
      'idle_label' => $this->formatDuration($idle),
      'break_label' => $this->formatDuration($break),
      'total_label' => $this->formatDuration($total),
      'active_percent' => $activePercent,
      'productivity_score' => $summary?->productivity_score,
      'status' => $summary?->status,
    ];
  }

  /**
   * Daily summaries are stored per app-timezone calendar date, so they can only be matched to a
   * display day when the viewer uses the app timezone with a midnight reset.
   */
  private function summariesUsable(string $timezone, string $dayReset): bool
  {
    return $timezone === (string) config('app.timezone', 'UTC') && $dayReset === '00:00';
  }

  /**
   * Fraction (0..1) of a session's wall-clock span that lies inside the window. 1.0 when no window.
   */
  private function sessionShareInWindow(AttendanceSession $session, ?Carbon $windowStart, ?Carbon $windowEnd, Carbon $now): float
  {
    if (! $windowStart || ! $windowEnd || ! $session->started_at) {
      return 1.0;
    }

    $start = $session->started_at->getTimestamp();
    $end = ($session->ended_at ?? $now)->getTimestamp();
    $duration = max(1, $end - $start);

    $overlap = min($end, $windowEnd->getTimestamp()) - max($start, $windowStart->getTimestamp());

    return max(0.0, min(1.0, $overlap / $duration));
  }

  private function formatDuration(int $seconds): string
  {
    $seconds = max(0, $seconds);
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);

    return sprintf('%dh %d', $h, $m);
  }

  /**
   * @return array<int, string>
   */
  private function axisLabels(Carbon $dayStart): array
  {
    $labels = [];
    for ($h = 0; $h < 24; $h += 4) {
      $labels[] = $dayStart->copy()->addHours($h)->format('H:i');
    }

    return $labels;
  }

  /**
   * @return array<string, mixed>
   */
  public function employeePeriodStats(User $employee, string $from, string $to, ?string $timezone = null, ?string $dayReset = null, bool $withIdleCount = true): array
  {
    $timezone = $timezone ?: self::defaultTimezone();
    $dayReset = $dayReset ?: self::defaultDayReset($timezone);
    $fromDate = Carbon::parse($from, $timezone)->startOfDay();
    $toDate = Carbon::parse($to, $timezone)->startOfDay();
    $now = now()->timezone($timezone);

    // Same model as the per-day rows: one query for the whole range (timezone-converted), then
    // each day gets only the slice of each session that falls inside its window. The cards at the
    // top therefore equal the sum of the days below, in any viewer timezone.
    $rangeStart = $this->dayWindow($fromDate->toDateString(), $timezone, $dayReset)[0];
    $rangeEnd = $this->dayWindow($toDate->toDateString(), $timezone, $dayReset)[1];
    $allSessions = $this->sessionsInWindow([$employee->id], $rangeStart, $rangeEnd);

    $summaries = AttendanceDailySummary::query()
      ->where('user_id', $employee->id)
      ->whereBetween('work_date', [$fromDate->toDateString(), $toDate->toDateString()])
      ->get()
      ->keyBy(fn (AttendanceDailySummary $s) => $s->work_date->toDateString());
    $useSummaries = $this->summariesUsable($timezone, $dayReset);

    $active = 0;
    $idle = 0;
    $break = 0;
    $daysWorked = 0;
    $productivityScores = [];

    $cursor = $fromDate->copy();
    while ($cursor->lte($toDate)) {
      $dateStr = $cursor->toDateString();
      $summary = $summaries->get($dateStr);
      [$winStart, $winEnd] = $this->dayWindow($dateStr, $timezone, $dayReset);

      $sessions = $allSessions->filter(
        fn (AttendanceSession $s) => $s->started_at->lt($winEnd)
          && ($s->ended_at === null || $s->ended_at->gt($winStart))
      )->values();

      $activeSession = $sessions->first(fn (AttendanceSession $s) => $s->isActive());
      $stats = $this->rowStats($sessions, $useSummaries ? $summary : null, $activeSession, $now, $winStart, $winEnd);

      $active += (int) $stats['worked_seconds'];
      $idle += (int) $stats['idle_seconds'];
      $break += (int) $stats['break_seconds'];

      if ($stats['worked_seconds'] > 0) {
        $daysWorked++;
      }
      if ($summary?->productivity_score !== null) {
        $productivityScores[] = (int) $summary->productivity_score;
      }

      $cursor->addDay();
    }

    $total = $active + $idle + $break;
    $activePercent = ($active + $idle) > 0 ? (int) round(($active / ($active + $idle)) * 100) : 0;

    return [
      'from' => $fromDate->toDateString(),
      'to' => $toDate->toDateString(),
      'range_label' => $fromDate->format('d M Y').' — '.$toDate->format('d M Y'),
      'days_worked' => $daysWorked,
      'active_seconds' => $active,
      'idle_seconds' => $idle,
      'idle_count' => $withIdleCount ? $this->countIdleEpisodes((int) $employee->id, $rangeStart, $rangeEnd) : 0,
      'break_seconds' => $break,
      'total_seconds' => $total,
      'active_label' => $this->formatDuration($active),
      'idle_label' => $this->formatDuration($idle),
      'break_label' => $this->formatDuration($break),
      'total_label' => $this->formatDuration($total),
      'active_percent' => $activePercent,
      'avg_productivity' => $productivityScores !== [] ? (int) round(array_sum($productivityScores) / count($productivityScores)) : null,
    ];
  }

  /**
   * @return array<string, mixed>
   */
  public function employeeDayDetail(User $employee, string $date, ?string $timezone = null, ?string $dayReset = null): array
  {
    $timezone = $timezone ?: self::defaultTimezone();
    $dayReset = $dayReset ?: self::defaultDayReset($timezone);

    $timeline = $this->teamTimeline(collect([$employee]), $date, $timezone, $dayReset);
    $row = $timeline['rows'][0] ?? null;

    [$dayStart, $dayEnd] = $this->dayWindow($date, $timezone, $dayReset);

    $appUsage = $this->aggregateDesktopApps($employee->id, $dayStart, $dayEnd, 10);

    return [
      'date' => $date,
      'timezone' => $timezone,
      'day_reset' => $dayReset,
      'day_range_label' => $dayStart->format('d M Y, H:i').' to '.$dayEnd->format('d M Y, H:i'),
      'axis_hours' => $timeline['axis_hours'],
      'segments' => $row['segments'] ?? [],
      'stats' => $row['stats'] ?? [
        'worked_label' => '0h 0',
        'idle_label' => '0h 0',
        'break_label' => '0h 0',
        'total_label' => '0h 0',
        'active_percent' => 0,
      ],
      'is_live' => $row['is_live'] ?? false,
      'live_state' => $row['live_state'] ?? null,
      'screenshots' => [],
      'screenshot_total' => 0,
      'screenshot_has_more' => false,
      'screenshot_per_page' => 0,
      'app_usage' => $appUsage,
    ];
  }

  /**
   * One timeline row per calendar day in the selected period, latest day first.
   *
   * @return array{days: array<int, array<string, mixed>>, axis_hours: array<int, string>, range_label: string}
   */
  public function employeePeriodDayRows(
    User $employee,
    string $from,
    string $to,
    ?string $timezone = null,
    ?string $dayReset = null,
  ): array {
    $timezone = $timezone ?: self::defaultTimezone();
    $dayReset = $dayReset ?: self::defaultDayReset($timezone);

    $fromDate = Carbon::parse($from, $timezone)->startOfDay();
    $toDate = Carbon::parse($to, $timezone)->startOfDay();
    if ($fromDate->gt($toDate)) {
      [$fromDate, $toDate] = [$toDate, $fromDate];
    }

    $rangeStart = $this->dayWindow($fromDate->toDateString(), $timezone, $dayReset)[0];
    $rangeEnd = $this->dayWindow($toDate->toDateString(), $timezone, $dayReset)[1];
    $now = now()->timezone($timezone);
    $heartbeatInterval = max(1, (int) config('attendance.heartbeat_interval_seconds', 15));
    $useSummaries = $this->summariesUsable($timezone, $dayReset);

    $sessions = $this->sessionsInWindow([$employee->id], $rangeStart, $rangeEnd);
    $sessionIds = $sessions->pluck('id')->all();
    [$logFrom, $logTo] = $this->appTimezoneBounds($rangeStart, $rangeEnd);
    $logs = $sessionIds === []
      ? collect()
      : AttendanceActivityLog::query()
        ->whereIn('attendance_session_id', $sessionIds)
        ->where('recorded_at', '>=', $logFrom)
        ->where('recorded_at', '<', $logTo)
        ->orderBy('recorded_at')
        ->get();

    $summaries = AttendanceDailySummary::query()
      ->where('user_id', $employee->id)
      ->whereBetween('work_date', [$fromDate->toDateString(), $toDate->toDateString()])
      ->get()
      ->keyBy(fn (AttendanceDailySummary $s) => $s->work_date->toDateString());

    $days = [];
    $axisHours = $this->axisLabels($this->dayWindow($fromDate->toDateString(), $timezone, $dayReset)[0]);
    $cursor = $fromDate->copy();

    while ($cursor->lte($toDate)) {
      $dateStr = $cursor->toDateString();
      [$dayStart, $dayEnd] = $this->dayWindow($dateStr, $timezone, $dayReset);
      [$segStart, $segEnd] = [$dayStart, $dayEnd];

      $daySessions = $sessions->filter(
        fn (AttendanceSession $s) => $s->started_at->lt($segEnd)
          && ($s->ended_at === null || $s->ended_at->gt($segStart))
      )->values();
      $dayLogs = $logs->filter(
        fn (AttendanceActivityLog $log) => $log->recorded_at->gte($segStart) && $log->recorded_at->lt($segEnd)
      )->values();

      $activeSession = $daySessions->first(fn (AttendanceSession $s) => $s->isActive());
      $onBreak = $activeSession
        && ($activeSession->status === 'paused' || $activeSession->last_activity_state === 'break');
      $summary = $useSummaries ? $summaries->get($dateStr) : null;
      $stats = $this->rowStats($daySessions, $summary, $activeSession, $now, $segStart, $segEnd);
      $clock = $this->dayClockTimes($daySessions, (bool) $activeSession && ! $onBreak, $timezone, $segStart, $segEnd);
      if ($onBreak) {
        $clock['logout_label'] = 'On break';
      }
      $segments = $this->buildDisplaySegments(
        $daySessions,
        $dayLogs,
        $segStart,
        $segEnd,
        $activeSession,
        $now,
        $heartbeatInterval,
      );

      // Keyboard / mouse activity the desktop agent reported for this day. "Tracked" separates a real 0
      // from an agent that sent no input data (old agent / no Accessibility permission).
      $dayClicks = (int) $dayLogs->sum('mouse_click_count');
      $dayKeys = (int) $dayLogs->sum('keystroke_count');
      $dayInputTracked = AttendanceService::inputTrackedColumnExists()
        ? $dayLogs->contains(fn (AttendanceActivityLog $log) => (int) ($log->input_tracked ?? 0) === 1)
        : ($dayClicks > 0 || $dayKeys > 0);

      $days[] = [
        'click_count' => $dayClicks,
        'key_count' => $dayKeys,
        'input_tracked' => $dayInputTracked || $dayClicks > 0 || $dayKeys > 0,
        'input_has_activity' => $dayLogs->isNotEmpty(),
        'date' => $dateStr,
        'date_label' => $cursor->format('D, M j, Y'),
        'is_today' => $dateStr === $now->toDateString(),
        'day_range_label' => $dayStart->format('d M Y, H:i').' to '.$dayEnd->format('d M Y, H:i'),
        'axis_hours' => $this->axisLabels($dayStart),
        'segments' => $segments,
        'stats' => $stats,
        'is_live' => (bool) $activeSession && ! $onBreak,
        'login_label' => $clock['login_label'],
        'logout_label' => $clock['logout_label'],
      ];

      $cursor->addDay();
    }

    return [
      'days' => array_reverse($days),
      'axis_hours' => $axisHours,
      'range_label' => $fromDate->equalTo($toDate)
        ? $fromDate->format('D, M j, Y')
        : $fromDate->format('D, M j, Y').' — '.$toDate->format('D, M j, Y'),
    ];
  }

  /**
   * @param  Collection<int, AttendanceSession>  $sessions
   * @return array{login_label: string, logout_label: string}
   */
  private function dayClockTimes(
    Collection $sessions,
    bool $isLive,
    string $timezone,
    Carbon $windowStart,
    Carbon $windowEnd,
  ): array {
    // Derived from the sessions themselves (not the per-start-date daily summary) so the labels
    // agree with the viewer's timezone and day window. A shift that began before this day (or ends
    // after it) is marked so overnight workers are not shown a confusing bare "IN 17:49" twice.
    $loginAt = $sessions->isNotEmpty()
      ? $sessions->sortBy(fn (AttendanceSession $s) => $s->started_at?->timestamp ?? 0)->first()?->started_at
      : null;

    $logoutAt = null;
    if (! $isLive && $sessions->isNotEmpty()) {
      $logoutAt = $sessions
        ->filter(fn (AttendanceSession $s) => $s->ended_at !== null)
        ->sortByDesc(fn (AttendanceSession $s) => $s->ended_at?->timestamp ?? 0)
        ->first()?->ended_at;
    }

    $loginLabel = '—';
    if ($loginAt) {
      $loginLabel = $loginAt->copy()->timezone($timezone)->format('H:i');
      if ($loginAt->lt($windowStart)) {
        $loginLabel .= ' (prev day)';
      }
    }

    $logoutLabel = '—';
    if ($isLive) {
      $logoutLabel = 'Live';
    } elseif ($logoutAt) {
      $logoutLabel = $logoutAt->copy()->timezone($timezone)->format('H:i');
      if ($logoutAt->gte($windowEnd)) {
        $logoutLabel .= ' (next day)';
      }
    }

    return ['login_label' => $loginLabel, 'logout_label' => $logoutLabel];
  }

  /**
   * @return array<int, array{app: string, hits: int, est_minutes: int, is_unproductive: bool, top_window: string|null}>
   */
  public function employeePeriodDesktopApps(User $employee, string $from, string $to, ?string $timezone = null): array
  {
    $timezone = $timezone ?: self::defaultTimezone();
    $fromAt = Carbon::parse($from, $timezone)->startOfDay();
    $toAt = Carbon::parse($to, $timezone)->endOfDay();

    return $this->aggregateDesktopApps($employee->id, $fromAt, $toAt, 20);
  }

  /**
   * @return array<int, array{severity: string, title: string, description: string, source: string}>
   */
  public function employeePeriodSuspiciousSignals(User $employee, string $from, string $to, ?string $timezone = null): array
  {
    $timezone = $timezone ?: self::defaultTimezone();
    $fromAt = Carbon::parse($from, $timezone)->startOfDay();
    $toAt = Carbon::parse($to, $timezone)->endOfDay();
    $interval = max(1, (int) config('attendance.heartbeat_interval_seconds', 15));
    $unproductive = array_map('strtolower', config('attendance.unproductive_apps', []));
    $entertainmentKeywords = ['youtube', 'netflix', 'facebook', 'instagram', 'twitter', 'tiktok', 'reddit', 'twitch', 'gaming', 'prime video'];

    $signals = [];

    $apps = $this->aggregateDesktopApps($employee->id, $fromAt, $toAt, 50);
    foreach ($apps as $app) {
      if ($app['is_unproductive'] && $app['hits'] >= 3) {
        $signals[] = [
          'severity' => 'medium',
          'title' => 'Unproductive desktop app',
          'description' => $app['app'].' detected '.$app['hits'].' times (~'.$app['est_minutes'].' min) during this period.',
          'source' => 'desktop',
        ];
      }
    }

    [$titleFrom, $titleTo] = $this->appTimezoneBounds($fromAt, $toAt);
    $titleHits = AttendanceActivityLog::query()
      ->where('user_id', $employee->id)
      ->where('source', 'desktop')
      ->whereBetween('recorded_at', [$titleFrom, $titleTo])
      ->whereNotNull('window_title')
      ->where('window_title', '!=', '')
      ->pluck('window_title');

    $entertainmentCounts = [];
    foreach ($titleHits as $title) {
      $lower = strtolower((string) $title);
      foreach ($entertainmentKeywords as $keyword) {
        if (str_contains($lower, $keyword)) {
          $entertainmentCounts[$keyword] = ($entertainmentCounts[$keyword] ?? 0) + 1;
        }
      }
    }

    arsort($entertainmentCounts);
    foreach (array_slice($entertainmentCounts, 0, 3, true) as $keyword => $hits) {
      if ($hits < 5) {
        continue;
      }

      $minutes = (int) round(($hits * $interval) / 60);
      $signals[] = [
        'severity' => $hits >= 20 ? 'high' : 'medium',
        'title' => 'Entertainment / social browsing',
        'description' => 'Window titles matching "'.$keyword.'" appeared '.$hits.' times (~'.$minutes.' min).',
        'source' => 'desktop',
      ];
    }

    $summaries = AttendanceDailySummary::query()
      ->where('user_id', $employee->id)
      ->whereBetween('work_date', [$fromAt->toDateString(), $toAt->toDateString()])
      ->get();

    foreach ($summaries as $summary) {
      $activePct = $summary->activePercent();
      $worked = (int) $summary->work_seconds;
      if ($worked >= 3600 && $activePct < 45) {
        $signals[] = [
          'severity' => $activePct < 30 ? 'high' : 'medium',
          'title' => 'Low active time on '.$summary->work_date->format('M j'),
          'description' => 'Only '.$activePct.'% active while clocked in ('.$summary->workHours().'h total).',
          'source' => 'rules',
        ];
      }
    }

    return $signals;
  }

  /**
   * @return array<int, array{app: string, hits: int, est_minutes: int, is_unproductive: bool, top_window: string|null}>
   */
  private function aggregateDesktopApps(int $userId, Carbon $fromAt, Carbon $toAt, int $limit = 15): array
  {
    $interval = max(1, (int) config('attendance.heartbeat_interval_seconds', 15));
    $unproductive = array_map('strtolower', config('attendance.unproductive_apps', []));
    [$fromBound, $toBound] = $this->appTimezoneBounds($fromAt, $toAt);

    $logs = AttendanceActivityLog::query()
      ->where('user_id', $userId)
      ->where('source', 'desktop')
      ->whereBetween('recorded_at', [$fromBound, $toBound])
      ->where(function ($q) {
        $q->where(function ($inner) {
          $inner->whereNotNull('app_name')->where('app_name', '!=', '');
        })->orWhere(function ($inner) {
          $inner->whereNotNull('process_name')->where('process_name', '!=', '');
        })->orWhere(function ($inner) {
          $inner->whereNotNull('window_title')->where('window_title', '!=', '');
        });
      })
      ->get(['app_name', 'process_name', 'window_title']);

    $counts = [];
    $displayNames = [];
    $titleCounts = [];

    foreach ($logs as $log) {
      $app = trim((string) ($log->app_name ?: $log->process_name ?: $this->appFromWindowTitle((string) $log->window_title)));
      if ($app === '') {
        continue;
      }

      $key = strtolower($app);
      $counts[$key] = ($counts[$key] ?? 0) + 1;
      $displayNames[$key] = $displayNames[$key] ?? $app;

      if ($log->window_title) {
        $titleCounts[$key][$log->window_title] = ($titleCounts[$key][$log->window_title] ?? 0) + 1;
      }
    }

    arsort($counts);

    $apps = [];
    foreach (array_slice($counts, 0, $limit, true) as $key => $hits) {
      $topWindow = null;
      if (! empty($titleCounts[$key])) {
        arsort($titleCounts[$key]);
        $topWindow = (string) array_key_first($titleCounts[$key]);
      }

      $apps[] = [
        'app' => $displayNames[$key],
        'hits' => $hits,
        'est_minutes' => max(1, (int) round(($hits * $interval) / 60)),
        'is_unproductive' => in_array($key, $unproductive, true),
        'top_window' => $topWindow,
      ];
    }

    return $apps;
  }

  private function appFromWindowTitle(string $title): string
  {
    $title = trim($title);
    if ($title === '') {
      return '';
    }

    if (preg_match('/\s[-–—|]\s([^|]+)$/u', $title, $matches)) {
      return trim($matches[1]);
    }

    return mb_strlen($title) > 48 ? mb_substr($title, 0, 48).'…' : $title;
  }

  /**
   * @return array{screenshots: array<int, array<string, mixed>>, page: int, per_page: int, total: int, has_more: bool}
   */
  public function employeeScreenshots(
    User $employee,
    string $date,
    int $page = 1,
    ?string $timezone = null,
    ?string $dayReset = null,
  ): array {
    $timezone = $timezone ?: self::defaultTimezone();
    $page = max(1, $page);
    $perPage = max(12, min(96, (int) config('attendance.screenshot_page_size', 48)));

    $query = $this->screenshotDayQuery($employee->id, $date, $timezone, $dayReset ?: self::defaultDayReset($timezone));
    $total = (clone $query)->count();

    $screenshots = $query
      ->orderByDesc('captured_at')
      ->skip(($page - 1) * $perPage)
      ->take($perPage)
      ->get()
      ->map(fn (\App\Models\AttendanceScreenshot $shot) => $this->formatScreenshot($shot, $timezone))
      ->values()
      ->all();

    return [
      'screenshots' => $screenshots,
      'page' => $page,
      'per_page' => $perPage,
      'total' => $total,
      'has_more' => ($page * $perPage) < $total,
    ];
  }

  /**
   * @return \Illuminate\Database\Eloquent\Builder<\App\Models\AttendanceScreenshot>
   */
  /**
   * Convert a display-timezone window into APP_TIMEZONE naive datetimes for MySQL.
   *
   * @return array{0: string, 1: string}
   */
  /**
   * Number of separate idle episodes: each time the heartbeat state flips into "idle" from
   * working/break (or a session starts idle). A long idle stretch counts once.
   */
  private function countIdleEpisodes(int $userId, Carbon $fromAt, Carbon $toAt): int
  {
    [$fromBound, $toBound] = $this->appTimezoneBounds($fromAt, $toAt);

    $rows = AttendanceActivityLog::query()
      ->where('user_id', $userId)
      ->where('recorded_at', '>=', $fromBound)
      ->where('recorded_at', '<', $toBound)
      ->orderBy('attendance_session_id')
      ->orderBy('recorded_at')
      ->toBase()
      ->select(['attendance_session_id', 'activity_state'])
      ->cursor();

    $count = 0;
    $lastSession = null;
    $wasIdle = false;
    foreach ($rows as $row) {
      if ($row->attendance_session_id !== $lastSession) {
        $lastSession = $row->attendance_session_id;
        $wasIdle = false;
      }
      $isIdle = $row->activity_state === 'idle';
      if ($isIdle && ! $wasIdle) {
        $count++;
      }
      $wasIdle = $isIdle;
    }

    return $count;
  }

  private function appTimezoneBounds(Carbon $fromAt, Carbon $toAt): array
  {
    $appTz = (string) config('app.timezone', 'UTC');

    return [
      $fromAt->clone()->timezone($appTz)->format('Y-m-d H:i:s'),
      $toAt->clone()->timezone($appTz)->format('Y-m-d H:i:s'),
    ];
  }

  private function screenshotDayQuery(int $userId, string $date, string $timezone, string $dayReset)
  {
    // Same window as the timeline for that day, so captures match the bars they sit under.
    [$segStart, $segEnd] = $this->dayWindow($date, $timezone, $dayReset);
    $nowInTz = now()->timezone($timezone);
    $windowEnd = $nowInTz->lt($segEnd) ? $nowInTz : $segEnd;
    [$fromBound, $toBound] = $this->appTimezoneBounds($segStart, $windowEnd);

    return \App\Models\AttendanceScreenshot::query()
      ->where('user_id', $userId)
      ->whereBetween('captured_at', [$fromBound, $toBound]);
  }

  /**
   * @return array<string, mixed>
   */
  private function formatScreenshot(\App\Models\AttendanceScreenshot $shot, string $timezone): array
  {
    $at = $shot->captured_at->timezone($timezone);

    return [
      'id' => $shot->id,
      'captured_at' => $at->format('H:i'),
      'captured_label' => $at->format('M j, h:i A'),
      'app' => $shot->activityLabel(),
      'active_percent' => $shot->activePercent(),
      'image_url' => $shot->imageUrl(),
      'thumb_url' => $shot->thumbnailUrl(),
    ];
  }

  /**
   * @return array<string, mixed>
   */
  private function emptyPayload(Carbon $dayStart, Carbon $dayEnd, string $timezone, string $dayReset): array
  {
    return [
      'day_start' => $dayStart->toIso8601String(),
      'day_end' => $dayEnd->toIso8601String(),
      'timezone' => $timezone,
      'day_reset' => $dayReset,
      'axis_hours' => $this->axisLabels($dayStart),
      'rows' => [],
    ];
  }
}
