<?php

namespace App\Services\Attendance;

use App\Models\AttendanceActivityLog;
use App\Models\AttendanceDailySummary;
use App\Models\AttendanceScreenshot;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Support\AttendanceFraudAlerts;
use App\Support\AttendanceShift;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AttendanceTimelineService
{
  /** Row name for time spent in the company web app (tab titles ending "| 5Core"). */
  private const FIVECORE_APP = '5Core App';

  public static function defaultTimezone(): string
  {
    return (string) config('attendance.timeline_timezone', 'America/Los_Angeles');
  }

  /**
   * Attendance days follow the selected timezone's calendar date (midnight to midnight).
   * California work is therefore grouped by the California date. An optional env override
   * can still pin a different reset time.
   */
  public static function defaultDayReset(?string $timezone = null): string
  {
    $configured = config('attendance.timeline_day_reset');
    if (is_string($configured) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $configured)) {
      return $configured;
    }

    return '00:00';
  }

  /**
   * The reset clock time in $timezone that matches 12:30 PM IST. Kept as a selectable
   * Day reset option; it is no longer the default.
   */
  public static function istAlignedDayReset(?string $timezone = null): string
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
   * Calendar dates after the current attendance day have not started yet (day reset is still
   * ahead). Screenshot pages and "today" links should open the day that is actually in progress.
   */
  public static function clampDateToCurrentAttendanceDay(string $date, ?string $timezone = null, ?string $dayReset = null): string
  {
    $timezone = $timezone ?: self::defaultTimezone();
    $dayReset = $dayReset ?: self::defaultDayReset($timezone);
    $current = self::currentDate($timezone, $dayReset);

    return $date > $current ? $current : $date;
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
    $istEquivalent = self::istAlignedDayReset($timezone);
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

    $now = now()->timezone($timezone);
    // A live session has no end time, so it would otherwise match a day whose window has not
    // started yet (before today's reset) and paint that empty future day as Live.
    $windowStarted = $now->gte($segStart);
    $sessionsByUser = $windowStarted
      ? $this->sessionsInWindow($userIds, $segStart, $segEnd)->groupBy('user_id')
      : collect();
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

    $shotsByUser = $sessionIds === []
      ? collect()
      : $this->screenshotTimesForSessions($sessionIds, $segStart, $segEnd)->groupBy('user_id');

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
    $fraudAlerts = AttendanceFraudAlerts::forUsers($userIds);

    $rows = [];
    foreach ($employees as $employee) {
      $userSessions = $sessionsByUser->get($employee->id, collect());
      $userLogs = $logsByUser->get($employee->id, collect());
      $userShots = $shotsByUser->get($employee->id, collect());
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
        $userShots,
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
   * Breaks pause the session, so heartbeats and screenshots stop and those stretches
   * would otherwise show as empty gaps. Overlay them in yellow from pause times,
   * heartbeat holes, and screenshot holes.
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
    ?Collection $userShots = null,
  ): array {
    $userShots ??= collect();
    $base = $this->segmentsFromSessions($userSessions, $dayStart, $dayEnd, $now);
    $segments = $base;

    if ($userLogs->isNotEmpty()) {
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
        $segments = $fromLogs;
      } else {
        $overlays = array_values(array_filter(
          $fromLogs,
          fn (array $segment) => in_array($segment['state'], ['idle', 'break'], true),
        ));
        $segments = array_merge($base, $this->mergeAdjacent($overlays));
      }
    }

    $breaks = $this->breakOverlaySegments(
      $userSessions,
      $userLogs,
      $userShots,
      $dayStart,
      $dayEnd,
      $now,
      $heartbeatInterval,
    );

    if ($breaks === []) {
      return $segments;
    }

    $combined = array_merge($segments, $breaks);
    usort($combined, fn (array $a, array $b) => $a['start_pct'] <=> $b['start_pct']);

    return $this->mergeAdjacent($combined);
  }

  /**
   * Break windows inside each session: an open pause, a pause left on clock-out,
   * heartbeat gaps, and screenshot gaps while the session recorded break time.
   *
   * @param  Collection<int, AttendanceSession>  $sessions
   * @param  Collection<int, AttendanceActivityLog>  $logs
   * @param  Collection<int, AttendanceScreenshot>  $shots
   * @return array<int, array<string, mixed>>
   */
  private function breakOverlaySegments(
    Collection $sessions,
    Collection $logs,
    Collection $shots,
    Carbon $dayStart,
    Carbon $dayEnd,
    Carbon $now,
    int $heartbeatInterval,
  ): array {
    $gapSeconds = max(120, $heartbeatInterval * 8);
    $shotGapSeconds = max(300, ((int) config('attendance.screenshot_interval_seconds', 120)) * 2 + 30);
    $cap = $now->lt($dayEnd) ? $now : $dayEnd;
    $logsBySession = $logs->groupBy('attendance_session_id');
    $shotsBySession = $shots->groupBy('attendance_session_id');
    $segments = [];

    foreach ($sessions as $session) {
      $sessionStart = $session->started_at->copy()->max($dayStart);
      $sessionEnd = ($session->ended_at ?? ($session->isActive() ? $cap : $session->started_at))
        ->copy()
        ->min($dayEnd)
        ->min($cap);

      if ($sessionEnd->lte($sessionStart)) {
        continue;
      }

      $intervals = [];

      if ($session->paused_at && ($session->status === 'paused' || ($session->ended_at && $session->paused_at->lt($session->ended_at)))) {
        $from = $session->paused_at->copy()->max($sessionStart);
        if ($sessionEnd->gt($from)) {
          $intervals[] = [$from, $sessionEnd->copy()];
        }
      }

      $sessionLogs = ($logsBySession->get($session->id) ?? collect())
        ->filter(fn (AttendanceActivityLog $log) => $log->recorded_at->gte($sessionStart) && $log->recorded_at->lte($sessionEnd))
        ->sortBy(fn (AttendanceActivityLog $log) => $log->recorded_at->getTimestamp())
        ->values();

      $hadBreak = (int) ($session->total_break_seconds ?? 0) > 0
        || (bool) $session->paused_at
        || $sessionLogs->contains(fn (AttendanceActivityLog $log) => $this->resolveState($log) === 'break');

      if ($hadBreak && $sessionLogs->count() >= 2) {
        $prev = $sessionLogs->first()->recorded_at->copy();
        foreach ($sessionLogs->slice(1) as $log) {
          $at = $log->recorded_at->copy();
          if ($prev->diffInSeconds($at) >= $gapSeconds) {
            $intervals[] = [$prev->copy(), $at->copy()];
          }
          $prev = $at;
        }
      }

      $sessionShots = ($shotsBySession->get($session->id) ?? collect())
        ->filter(fn (AttendanceScreenshot $shot) => $shot->captured_at->gte($sessionStart) && $shot->captured_at->lte($sessionEnd))
        ->sortBy(fn (AttendanceScreenshot $shot) => $shot->captured_at->getTimestamp())
        ->values();

      if ($hadBreak && $sessionShots->count() >= 2) {
        $prev = $sessionShots->first()->captured_at->copy();
        foreach ($sessionShots->slice(1) as $shot) {
          $at = $shot->captured_at->copy();
          if ($prev->diffInSeconds($at) >= $shotGapSeconds) {
            $intervals[] = [$prev->copy(), $at->copy()];
          }
          $prev = $at;
        }
      }

      foreach ($this->mergeTimeIntervals($intervals) as [$from, $to]) {
        $from = $from->copy()->max($dayStart);
        $to = $to->copy()->min($dayEnd)->min($cap);
        if ($to->gt($from)) {
          $segments[] = $this->makeSegment($from, $to, 'break', $dayStart, $dayEnd);
        }
      }
    }

    return $this->mergeAdjacent($segments);
  }

  /**
   * @param  array<int, array{0: Carbon, 1: Carbon}>  $intervals
   * @return array<int, array{0: Carbon, 1: Carbon}>
   */
  private function mergeTimeIntervals(array $intervals): array
  {
    if ($intervals === []) {
      return [];
    }

    usort($intervals, fn (array $a, array $b) => $a[0]->getTimestamp() <=> $b[0]->getTimestamp());
    $merged = [[$intervals[0][0]->copy(), $intervals[0][1]->copy()]];

    for ($i = 1; $i < count($intervals); $i++) {
      $prev = &$merged[count($merged) - 1];
      $cur = $intervals[$i];
      if ($cur[0]->lte($prev[1]->copy()->addSeconds(60))) {
        if ($cur[1]->gt($prev[1])) {
          $prev[1] = $cur[1]->copy();
        }
      } else {
        $merged[] = [$cur[0]->copy(), $cur[1]->copy()];
      }
    }

    return $merged;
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

      $segments[] = $this->makeSegment($start, $end, $state, $dayStart, $dayEnd);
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

      if ($session->status === 'paused' && $session->paused_at) {
        $pauseAt = $session->paused_at->copy()->max($start)->min($end);
        if ($pauseAt->gt($start)) {
          $segments[] = $this->makeSegment($start, $pauseAt, 'working', $dayStart, $dayEnd);
        }
        if ($end->gt($pauseAt)) {
          $segments[] = $this->makeSegment($pauseAt, $end, 'break', $dayStart, $dayEnd);
        }
        continue;
      }

      $segments[] = $this->makeSegment($start, $end, 'working', $dayStart, $dayEnd);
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
  private function makeSegment(Carbon $start, Carbon $end, string $state, Carbon $dayStart, ?Carbon $dayEnd = null): array
  {
    $start = $start->copy();
    $end = $end->copy();
    $dayStart = $dayStart->copy();

    $offset = max(0, $start->getTimestamp() - $dayStart->getTimestamp());
    $duration = max(1, $end->getTimestamp() - $start->getTimestamp());
    // A day is 23h or 25h across a daylight-saving change; scale to the real window length.
    // The bar spans the row window: a calendar day (23h/25h across DST) or, for people with a shift, the shift.
    $window = max(1, ($dayEnd ?? $dayStart->copy()->addDay())->getTimestamp() - $dayStart->getTimestamp());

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
        $prevEnd = $prev['start_pct'] + $prev['width_pct'];
        $curEnd = $cur['start_pct'] + $cur['width_pct'];
        $prev['width_pct'] = round(max($prevEnd, $curEnd) - $prev['start_pct'], 3);
        if ($curEnd >= $prevEnd) {
          $prev['end_label'] = $cur['end_label'];
        }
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
   * Axis for a bar window: tick labels with their position, plus the CSS grid spacing (percent of
   * the bar per hour / per labelled step). A calendar day is labelled every 4h, a shift every 1-2h.
   *
   * @return array{ticks: array<int, array{label: string, pct: float}>, hour_pct: float, step_pct: float, hours: float, is_shift: bool}
   */
  private function axisInfo(Carbon $start, Carbon $end, bool $isShift): array
  {
    $seconds = max(1, $end->getTimestamp() - $start->getTimestamp());
    $hours = $seconds / 3600;
    $step = ! $isShift ? 4 : ($hours <= 12 ? 1 : 2);

    $ticks = [];
    for ($h = 0; $h <= $hours + 0.0001; $h += $step) {
      if (! $isShift && $h >= $hours - 0.0001) {
        break;
      }
      $ticks[] = [
        'label' => $start->copy()->addHours((int) $h)->format('H:i'),
        'pct' => round(($h / $hours) * 100, 3),
      ];
    }

    return [
      'ticks' => $ticks,
      'hour_pct' => round(100 / $hours, 4),
      'step_pct' => round(100 * $step / $hours, 4),
      'hours' => round($hours, 2),
      'is_shift' => $isShift,
    ];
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
    if (AttendanceShift::definition($employee) !== null) {
      $rangeStart = $rangeStart->copy()->subDay();
      $rangeEnd = $rangeEnd->copy()->addDay();
    }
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
      $shiftWin = AttendanceShift::windowForDay($employee, $winStart, $winEnd);
      if ($shiftWin) {
        [$winStart, $winEnd] = $shiftWin;
        $summary = null;
      }

      $sessions = $now->lt($winStart)
        ? collect()
        : $allSessions->filter(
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
    // A shift window can start before / run past the calendar day it belongs to.
    $hasShift = AttendanceShift::definition($employee) !== null;
    if ($hasShift) {
      $rangeStart = $rangeStart->copy()->subDay();
      $rangeEnd = $rangeEnd->copy()->addDay();
    }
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
    $shots = $this->screenshotTimesForSessions($sessionIds, $rangeStart, $rangeEnd);

    $summaries = AttendanceDailySummary::query()
      ->where('user_id', $employee->id)
      ->whereBetween('work_date', [$fromDate->toDateString(), $toDate->toDateString()])
      ->get()
      ->keyBy(fn (AttendanceDailySummary $s) => $s->work_date->toDateString());

    $days = [];
    [$firstStart, $firstEnd] = $this->dayWindow($fromDate->toDateString(), $timezone, $dayReset);
    $firstShift = AttendanceShift::windowForDay($employee, $firstStart, $firstEnd);
    $axisHours = $this->axisLabels($firstShift[0] ?? $firstStart);
    $axis = $this->axisInfo($firstShift[0] ?? $firstStart, $firstShift[1] ?? $firstEnd, $firstShift !== null);
    $cursor = $fromDate->copy();

    while ($cursor->lte($toDate)) {
      $dateStr = $cursor->toDateString();
      [$dayStart, $dayEnd] = $this->dayWindow($dateStr, $timezone, $dayReset);
      // People with a shift only get their shift on the bar (nobody can clock in outside it).
      $shiftWin = AttendanceShift::windowForDay($employee, $dayStart, $dayEnd);
      [$segStart, $segEnd] = $shiftWin ?? [$dayStart, $dayEnd];
      $windowStarted = $now->gte($segStart);

      $daySessions = ! $windowStarted
        ? collect()
        : $sessions->filter(
          fn (AttendanceSession $s) => $s->started_at->lt($segEnd)
            && ($s->ended_at === null || $s->ended_at->gt($segStart))
        )->values();
      $dayLogs = ! $windowStarted
        ? collect()
        : $logs->filter(
          fn (AttendanceActivityLog $log) => $log->recorded_at->gte($segStart) && $log->recorded_at->lt($segEnd)
        )->values();
      $dayShots = ! $windowStarted
        ? collect()
        : $shots->filter(
          fn (AttendanceScreenshot $shot) => $shot->captured_at->gte($segStart) && $shot->captured_at->lt($segEnd)
        )->values();

      $activeSession = $daySessions->first(fn (AttendanceSession $s) => $s->isActive());
      $onBreak = $activeSession
        && ($activeSession->status === 'paused' || $activeSession->last_activity_state === 'break');
      $summary = $useSummaries && ! $shiftWin ? $summaries->get($dateStr) : null;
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
        $dayShots,
      );

      $segments = $this->annotateSegmentInput($segments, $dayLogs, $segStart, $segEnd);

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
        'screenshot_count' => $dayShots->count(),
        'input_tracked' => $dayInputTracked || $dayClicks > 0 || $dayKeys > 0,
        'input_has_activity' => $dayLogs->isNotEmpty(),
        'date' => $dateStr,
        'date_label' => $cursor->format('j M'),
        'is_today' => $dateStr === self::currentDate($timezone, $dayReset),
        'day_range_label' => $segStart->format('d M Y, H:i').' to '.$segEnd->format('d M Y, H:i'),
        'axis_hours' => $this->axisLabels($segStart),
        'is_shift_window' => $shiftWin !== null,
        'segments' => $segments,
        'stats' => $stats,
        'is_live' => (bool) $activeSession && ! $onBreak,
        'login_label' => $clock['login_label'],
        'logout_label' => $clock['logout_label'],
        'late_join' => $this->lateJoinInfo($employee, $daySessions, $segStart, $segEnd, $now),
      ];

      $cursor->addDay();
    }

    return [
      'days' => array_reverse($days),
      'axis_hours' => $axisHours,
      'axis' => $axis,
      'range_label' => $fromDate->equalTo($toDate)
        ? $fromDate->format('D, M j, Y')
        : $fromDate->format('D, M j, Y').' — '.$toDate->format('D, M j, Y'),
    ];
  }

  /**
   * Late-join check for one day row, against the person's own shift (users.shift_start, set on the
   * Attendance > Shift Timings page). Late = first login of the day after shift start + grace.
   * Returns null when no shift is set, on weekends (shift timezone), or when nothing is late.
   *
   * @param  Collection<int, AttendanceSession>  $daySessions
   * @return array{late: bool, minutes: int, joined: bool, tooltip: string}|null
   */
  private function lateJoinInfo(User $employee, Collection $daySessions, Carbon $dayStart, Carbon $dayEnd, Carbon $now): ?array
  {
    $shiftStart = trim((string) ($employee->shift_start ?? ''));
    if (! preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $shiftStart, $m)) {
      return null;
    }

    $shiftTz = (string) config('attendance.shift_timezone', 'Asia/Kolkata');
    $grace = max(0, (int) config('attendance.joining_grace_minutes', 10));

    // First login that actually begins inside this day (a shift carried over from the day before is not a join).
    $first = $daySessions
      ->filter(fn (AttendanceSession $s) => $s->started_at && $s->started_at->gte($dayStart) && $s->started_at->lt($dayEnd))
      ->sortBy(fn (AttendanceSession $s) => $s->started_at->getTimestamp())
      ->first();

    // Candidate shift starts (yesterday/today/tomorrow in the shift timezone); use the one this day's window contains,
    // or the nearest to the login.
    $anchor = ($first?->started_at ?? $dayStart)->copy()->timezone($shiftTz);
    $candidates = [];
    foreach ([-1, 0, 1] as $offset) {
      $candidates[] = $anchor->copy()->startOfDay()->addDays($offset)->setTime((int) $m[1], (int) $m[2]);
    }

    if ($first) {
      $login = $first->started_at->copy();
      usort($candidates, fn (Carbon $a, Carbon $b) => abs($a->getTimestamp() - $login->getTimestamp()) <=> abs($b->getTimestamp() - $login->getTimestamp()));
      $expected = $candidates[0];
    } else {
      // Not joined yet: only meaningful for today, once the shift start (+ grace) is inside this day's window.
      $inDay = array_values(array_filter($candidates, fn (Carbon $c) => $c->gte($dayStart) && $c->lt($dayEnd)));
      if ($inDay === [] || ! $now->gte($dayStart) || ! $now->lt($dayEnd)) {
        return null;
      }
      $expected = $inDay[0];
      $login = $now->copy();
    }

    if ((bool) config('attendance.joining_skip_weekends', true) && $expected->copy()->timezone($shiftTz)->isWeekend()) {
      return null;
    }

    $lateSeconds = $login->getTimestamp() - $expected->getTimestamp();
    if ($lateSeconds <= $grace * 60) {
      return null;
    }

    $minutes = intdiv($lateSeconds, 60);
    $lateText = $minutes >= 60 ? intdiv($minutes, 60).'h '.($minutes % 60).'m' : $minutes.' min';
    $viewerTz = $dayStart->getTimezone()->getName();
    $shiftLabel = $expected->copy()->timezone($shiftTz)->format('h:i A').' '.$shiftTz;

    return [
      'late' => true,
      'joined' => (bool) $first,
      'minutes' => $minutes,
      'tooltip' => $first
        ? 'Joined late by '.$lateText.': logged in at '.$login->copy()->timezone($viewerTz)->format('h:i A')
          .' (shift starts '.$shiftLabel.', '.$grace.' min grace)'
        : 'Not joined yet: '.$lateText.' past shift start ('.$shiftLabel.', '.$grace.' min grace)',
    ];
  }

  /**
   * Adds `click_count` / `key_count` to each bar segment: the mouse clicks and keystrokes the agent
   * reported by heartbeats falling inside the segment's time range (shown in the bar tooltip).
   *
   * @param  array<int, array<string, mixed>>  $segments
   * @param  Collection<int, AttendanceActivityLog>  $logs
   * @return array<int, array<string, mixed>>
   */
  private function annotateSegmentInput(array $segments, Collection $logs, Carbon $dayStart, Carbon $dayEnd): array
  {
    if ($segments === []) {
      return $segments;
    }
    if ($logs->isEmpty()) {
      // No heartbeats at all in this window: the tooltip must say so instead of staying silent.
      foreach ($segments as &$segment) {
        $segment['input_known'] = false;
      }
      unset($segment);

      return $segments;
    }

    $hasTrackedColumn = AttendanceService::inputTrackedColumnExists();
    $sorted = $logs->sortBy(fn (AttendanceActivityLog $log) => $log->recorded_at->getTimestamp())->values();
    $times = [];
    $clickSums = [0];
    $keySums = [0];
    $trackedSums = [0];
    foreach ($sorted as $log) {
      // "Tracked" = the agent's input hook was verified working for this heartbeat. Without it a 0 would
      // be a guess (old agent, or no Accessibility permission), so it is shown as "no data", not 0.
      $isTracked = $hasTrackedColumn
        ? (int) ($log->input_tracked ?? 0) === 1
        : ((int) ($log->mouse_click_count ?? 0) > 0 || (int) ($log->keystroke_count ?? 0) > 0);
      $trackedSums[] = end($trackedSums) + ($isTracked ? 1 : 0);
      $times[] = $log->recorded_at->getTimestamp();
      $clickSums[] = end($clickSums) + (int) ($log->mouse_click_count ?? 0);
      $keySums[] = end($keySums) + (int) ($log->keystroke_count ?? 0);
    }

    // First index whose time is >= $ts.
    $lowerBound = function (int $ts) use ($times): int {
      $lo = 0;
      $hi = count($times);
      while ($lo < $hi) {
        $mid = intdiv($lo + $hi, 2);
        if ($times[$mid] < $ts) {
          $lo = $mid + 1;
        } else {
          $hi = $mid;
        }
      }

      return $lo;
    };

    $dayStartTs = $dayStart->getTimestamp();
    $window = max(1, $dayEnd->getTimestamp() - $dayStartTs);
    $lowInput = (array) config('attendance.low_input_alert', []);
    $lowInputMaxClicks = (int) ($lowInput['max_clicks'] ?? 5);
    $lowInputMaxKeys = (int) ($lowInput['max_keys'] ?? 5);
    $lowInputMinutes = (float) ($lowInput['min_minutes'] ?? 10);

    foreach ($segments as &$segment) {
      $from = (int) floor($dayStartTs + ($segment['start_pct'] / 100) * $window);
      $to = (int) ceil($dayStartTs + (($segment['start_pct'] + $segment['width_pct']) / 100) * $window);
      $a = $lowerBound($from);
      $b = $lowerBound($to);
      $segment['input_known'] = ($trackedSums[$b] - $trackedSums[$a]) > 0 || ($clickSums[$b] - $clickSums[$a]) > 0 || ($keySums[$b] - $keySums[$a]) > 0;
      $segment['click_count'] = $clickSums[$b] - $clickSums[$a];
      $segment['key_count'] = $keySums[$b] - $keySums[$a];
      // Average per minute of the segment's own span (what the bar tooltip shows).
      $minutes = max(1 / 60, ($to - $from) / 60);
      $segment['clicks_per_min'] = round($segment['click_count'] / $minutes, 1);
      $segment['keys_per_min'] = round($segment['key_count'] / $minutes, 1);
      // Working time with (almost) no real typing or clicking: flagged with an orange triangle on the bar.
      // Only judged where the agent actually reported input, so old agents are never accused.
      $segment['low_input'] = ($segment['state'] ?? '') === 'working'
        && $segment['input_known']
        && $minutes >= $lowInputMinutes
        && $segment['click_count'] <= $lowInputMaxClicks
        && $segment['key_count'] <= $lowInputMaxKeys;
      $segment['span_minutes'] = (int) round($minutes);
    }
    unset($segment);

    return $segments;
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
   * Usage broken down by website instead of by browser. The desktop agent reports only the active
   * window title (no URL), so the site is worked out from the tab title ("Orders - Google Sheets -
   * Google Chrome" -> Google Sheets, "Task Manager | 5Core" -> 5Core). Time spent in browsers is
   * split across sites; other desktop programs (Excel, File Explorer...) stay as their own rows.
   *
   * @return array<int, array{app: string, kind: string, hits: int, est_minutes: int, is_unproductive: bool, top_window: string|null}>
   */
  public function employeePeriodDesktopUsage(User $employee, string $from, string $to, ?string $timezone = null, int $limit = 50): array
  {
    $timezone = $timezone ?: self::defaultTimezone();
    $fromAt = Carbon::parse($from, $timezone)->startOfDay();
    $toAt = Carbon::parse($to, $timezone)->endOfDay();
    [$fromBound, $toBound] = $this->appTimezoneBounds($fromAt, $toAt);

    $interval = max(1, (int) config('attendance.heartbeat_interval_seconds', 15));
    $unproductive = array_map('strtolower', config('attendance.unproductive_apps', []));
    $unproductiveSites = ['youtube', 'netflix', 'facebook', 'instagram', 'twitter', 'x', 'tiktok', 'reddit', 'twitch', 'prime video', 'spotify', 'steam', 'discord'];

    $logs = AttendanceActivityLog::query()
      ->where('user_id', $employee->id)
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
      ->get(['app_name', 'process_name', 'window_title', 'activity_state', 'is_active']);

    $counts = [];
    $names = [];
    $kinds = [];
    $titleCounts = [];
    $subCounts = [];

    foreach ($logs as $log) {
      // Active (working) time only: idle and break heartbeats are not counted.
      if ($this->resolveState($log) !== 'working') {
        continue;
      }

      $app = trim((string) ($log->app_name ?: $log->process_name ?: $this->appFromWindowTitle((string) $log->window_title)));
      if ($app === '') {
        continue;
      }

      $title = trim((string) $log->window_title);
      $isBrowser = $this->isBrowserProcess($app) || $this->isBrowserTitle($title);
      if ($isBrowser) {
        [$name, $kind] = $this->browserTarget($title);
      } else {
        [$name, $kind] = [$app, 'app'];
      }
      $key = $kind.':'.mb_strtolower($name);

      if ($isBrowser && $name === self::FIVECORE_APP) {
        $sub = $this->fiveCorePageFromTitle($title);
        $subCounts[$key][$sub] = ($subCounts[$key][$sub] ?? 0) + 1;
      }

      $counts[$key] = ($counts[$key] ?? 0) + 1;
      $names[$key] = $names[$key] ?? $name;
      $kinds[$key] = $kind;

      if ($title !== '') {
        $titleCounts[$key][$title] = ($titleCounts[$key][$title] ?? 0) + 1;
      }
    }

    arsort($counts);

    $rows = [];
    foreach (array_slice($counts, 0, $limit, true) as $key => $hits) {
      $topWindow = null;
      if (! empty($titleCounts[$key])) {
        arsort($titleCounts[$key]);
        $topWindow = (string) array_key_first($titleCounts[$key]);
      }

      $lower = strtolower($names[$key]);
      $rows[] = [
        'app' => $names[$key],
        'kind' => $kinds[$key],
        'hits' => $hits,
        'est_minutes' => max(1, (int) round(($hits * $interval) / 60)),
        'is_unproductive' => match ($kinds[$key]) {
          'site' => in_array($lower, $unproductiveSites, true),
          'page' => false,
          default => in_array($lower, $unproductive, true),
        },
        'top_window' => $topWindow,
        'children' => $this->usageChildren($subCounts[$key] ?? [], $interval),
      ];
    }

    // Keep the totals honest: whatever falls below the row limit is shown as one remainder row.
    $tail = array_slice($counts, $limit, null, true);
    if ($tail !== []) {
      $tailHits = (int) array_sum($tail);

      // Breakup of the remainder: every item below the limit, biggest first (capped so the page stays light).
      $tailChildren = [];
      foreach (array_slice($tail, 0, 500, true) as $key => $hits) {
        $tailChildren[] = [
          'page' => $names[$key],
          'kind' => $kinds[$key],
          'hits' => $hits,
          'est_minutes' => max(1, (int) round(($hits * $interval) / 60)),
        ];
      }
      if (count($tail) > 500) {
        $rest = (int) array_sum(array_slice($tail, 500, null, true));
        $tailChildren[] = ['page' => 'Smaller items ('.(count($tail) - 500).' more)', 'kind' => 'other', 'hits' => $rest, 'est_minutes' => max(1, (int) round(($rest * $interval) / 60))];
      }

      $rows[] = [
        'app' => 'Everything else ('.count($tail).' more)',
        'kind' => 'other',
        'hits' => $tailHits,
        'est_minutes' => max(1, (int) round(($tailHits * $interval) / 60)),
        'is_unproductive' => false,
        'top_window' => null,
        'children' => $tailChildren,
      ];
    }

    return $rows;
  }

  private function isBrowserProcess(string $app): bool
  {
    return (bool) preg_match('/^(chrome|google chrome|firefox|msedge|edge|brave|opera|vivaldi|safari|arc|iexplore|chromium)(\.exe)?$/i', trim($app));
  }

  private function isBrowserTitle(string $title): bool
  {
    return (bool) preg_match('/\s[-–—]\s(Google Chrome|Mozilla Firefox|Microsoft\W{0,2}\s?Edge|Brave|Opera|Vivaldi|Safari)\s*$/iu', $title);
  }

  /**
   * Row label for a browser tab: a recognised website (kind "site"), or, when the title carries no
   * site marker, the page title itself (kind "page") so unrecognised time is broken down page by
   * page instead of being lumped into one "Other pages" row.
   *
   * @return array{0: string, 1: string}  [name, kind]
   */
  private function browserTarget(string $title): array
  {
    $site = $this->siteFromBrowserTitle($title);
    if ($site !== null) {
      return [$site, 'site'];
    }

    $page = trim($title);
    $page = trim((string) preg_replace(
      '/(\s[-–—]\s(?:Personal|Work|School|Guest|Profile \d+))?\s[-–—]\s(Google Chrome|Mozilla Firefox|Microsoft\W{0,2}\s?Edge|Brave|Opera|Vivaldi|Safari)\s*$/iu',
      '',
      $page
    ));
    $page = trim((string) preg_replace('/^\(\d+\)\s*/u', '', $page));
    // Ids / order numbers / counters change on every visit; fold them so the same page is one row.
    $page = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/\d{3,}/u', '#', $page)));

    if ($page === '') {
      return ['Untitled / new tab', 'page'];
    }

    return [mb_strlen($page) > 60 ? rtrim(mb_substr($page, 0, 57)).'…' : $page, 'page'];
  }

  /**
   * Per-page breakup under a usage row (used for the 5Core App row), biggest first.
   *
   * @param  array<string, int>  $pageCounts
   * @return array<int, array{page: string, hits: int, est_minutes: int}>
   */
  private function usageChildren(array $pageCounts, int $interval, int $limit = 30): array
  {
    if ($pageCounts === []) {
      return [];
    }

    arsort($pageCounts);
    $children = [];
    foreach (array_slice($pageCounts, 0, $limit, true) as $page => $hits) {
      $children[] = ['page' => (string) $page, 'hits' => $hits, 'est_minutes' => max(1, (int) round(($hits * $interval) / 60))];
    }

    $tail = array_slice($pageCounts, $limit, null, true);
    if ($tail !== []) {
      $hits = (int) array_sum($tail);
      $children[] = ['page' => 'Other pages ('.count($tail).' more)', 'hits' => $hits, 'est_minutes' => max(1, (int) round(($hits * $interval) / 60))];
    }

    return $children;
  }

  /**
   * Page inside the company app from a tab title such as "Task Manager | 5Core" or "5Core - Attendance".
   * Ids are folded so a page is one row however many records were opened.
   */
  private function fiveCorePageFromTitle(string $title): string
  {
    $page = trim((string) preg_replace(
      '/(\s[-–—]\s(?:Personal|Work|School|Guest|Profile \d+))?\s[-–—]\s(Google Chrome|Mozilla Firefox|Microsoft\W{0,2}\s?Edge|Brave|Opera|Vivaldi|Safari)\s*$/iu',
      '',
      trim($title)
    ));
    $page = trim((string) preg_replace('/^\(\d+\)\s*/u', '', $page));
    $page = trim((string) preg_replace('/\s*[|\-–—:]\s*5Core\b.*$/iu', '', $page));
    $page = trim((string) preg_replace('/^5Core\b\s*[|\-–—:]?\s*/iu', '', $page));
    $page = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/\d{3,}/u', '#', $page)));

    if ($page === '') {
      return 'Home / other';
    }

    return mb_strlen($page) > 60 ? rtrim(mb_substr($page, 0, 57)).'…' : $page;
  }

  /**
   * Best-effort website name from a browser tab title. Unrecognised titles fall back to the last
   * "- Site" / "| Site" segment; null when the title has no site marker at all.
   */
  private function siteFromBrowserTitle(string $title): ?string
  {
    $title = trim($title);
    if ($title === '') {
      return null;
    }

    // Drop the browser (and profile) suffix: "... - Personal - Microsoft Edge", "... - Google Chrome".
    $title = preg_replace(
      '/(\s[-–—]\s(?:Personal|Work|School|Guest|Profile \d+))?\s[-–—]\s(Google Chrome|Mozilla Firefox|Microsoft\W{0,2}\s?Edge|Brave|Opera|Vivaldi|Safari)\s*$/iu',
      '',
      $title
    );
    // Unread-count prefix such as "(57) ".
    $title = trim((string) preg_replace('/^\(\d+\)\s*/u', '', $title));
    if ($title === '') {
      return null;
    }

    // The company's own tools: tab titles end with "| 5Core" or start with "5Core ...".
    if (preg_match('/\|\s*5Core\b/iu', $title) || preg_match('/^5Core\b/iu', $title)) {
      return self::FIVECORE_APP;
    }

    $known = [
      '/\bGmail\b/i' => 'Gmail',
      '/\bGoogle Sheets\b/i' => 'Google Sheets',
      '/\bGoogle Docs\b/i' => 'Google Docs',
      '/\bGoogle Slides\b/i' => 'Google Slides',
      '/\bGoogle Drive\b/i' => 'Google Drive',
      '/\bGoogle Calendar\b/i' => 'Google Calendar',
      '/\bGoogle Chat\b/i' => 'Google Chat',
      '/^Meet\b|\bGoogle Meet\b/i' => 'Google Meet',
      '/\bAds Manager\b|\bMeta Business\b|\bMeta Ads\b/i' => 'Meta Ads Manager',
      '/\bCanva\b/i' => 'Canva',
      '/\bTemu\b/i' => 'Temu',
      '/\bAmazon\b|\bSeller Central\b/i' => 'Amazon',
      '/\beBay\b/i' => 'eBay',
      '/\bWalmart\b/i' => 'Walmart',
      '/\bShopify\b/i' => 'Shopify',
      '/\bNewegg\b/i' => 'Newegg',
      '/\bTopDawg\b/i' => 'TopDawg',
      '/\bWayfair\b/i' => 'Wayfair',
      '/\bEtsy\b/i' => 'Etsy',
      '/\bAliexpress\b|\bAlibaba\b/i' => 'Alibaba',
      '/\bChatGPT\b|\bOpenAI\b/i' => 'ChatGPT',
      '/\bClaude\b/i' => 'Claude',
      '/\bWhatsApp\b/i' => 'WhatsApp',
      '/\bYouTube\b/i' => 'YouTube',
      '/\bFacebook\b/i' => 'Facebook',
      '/\bInstagram\b/i' => 'Instagram',
      '/\bLinkedIn\b/i' => 'LinkedIn',
      '/\bSlack\b/i' => 'Slack',
      '/\bZoom\b/i' => 'Zoom',
      '/\bNotion\b/i' => 'Notion',
      '/\bGitHub\b/i' => 'GitHub',
      '/\bNetflix\b/i' => 'Netflix',
      '/\bReddit\b/i' => 'Reddit',
      '/\bTikTok\b/i' => 'TikTok',
    ];
    foreach ($known as $pattern => $site) {
      if (preg_match($pattern, $title)) {
        return $site;
      }
    }

    // Generic "Page title - Site" / "Page title | Site": the last segment is normally the site.
    $parts = preg_split('/\s+[-–—|]\s+/u', $title);
    if (is_array($parts) && count($parts) >= 2) {
      $site = trim((string) end($parts));
      // Image/file titles ("... - 2000 x 2000px") are not websites.
      $looksLikeFile = (bool) preg_match('/^\d+\s*[x×]\s*\d+(\s*px)?$/iu', $site);
      if ($site !== '' && ! $looksLikeFile && mb_strlen($site) <= 40) {
        return $site;
      }
    }

    return null;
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
    $dayReset = $dayReset ?: self::defaultDayReset($timezone);
    $date = self::clampDateToCurrentAttendanceDay($date, $timezone, $dayReset);
    $page = max(1, $page);
    $perPage = max(12, min(96, (int) config('attendance.screenshot_page_size', 48)));

    $query = $this->screenshotDayQuery($employee->id, $date, $timezone, $dayReset);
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

  /**
   * @param  array<int, int>  $sessionIds
   * @return Collection<int, AttendanceScreenshot>
   */
  private function screenshotTimesForSessions(array $sessionIds, Carbon $fromAt, Carbon $toAt): Collection
  {
    if ($sessionIds === []) {
      return collect();
    }

    [$fromBound, $toBound] = $this->appTimezoneBounds($fromAt, $toAt);

    return AttendanceScreenshot::query()
      ->whereIn('attendance_session_id', $sessionIds)
      ->where('captured_at', '>=', $fromBound)
      ->where('captured_at', '<', $toBound)
      ->orderBy('captured_at')
      ->get(['id', 'attendance_session_id', 'user_id', 'captured_at']);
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
    if ($nowInTz->lt($segStart)) {
      return \App\Models\AttendanceScreenshot::query()->whereRaw('1 = 0');
    }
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
