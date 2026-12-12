<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Single source of truth for Task Manager calendar (office timezone).
 */
class TaskBusinessTime
{
    public static function tz(): string
    {
        $configured = static::configValue('tasks.business_timezone');

        return (string) ($configured ?: 'America/Los_Angeles');
    }

    public static function label(): string
    {
        return (string) config('tasks.timezone_label', 'California (PT)');
    }

    public static function shortLabel(): string
    {
        return (string) config('tasks.timezone_short', 'PT');
    }

    public static function now(): Carbon
    {
        return Carbon::now(static::tz());
    }

    public static function today(): Carbon
    {
        return Carbon::today(static::tz());
    }

    /**
     * Incentive cutoff dates and "Days Left" always follow California time,
     * independent of the Task Manager business timezone.
     */
    public const INCENTIVE_TIMEZONE = 'America/Los_Angeles';

    public static function incentiveToday(): Carbon
    {
        return Carbon::today(self::INCENTIVE_TIMEZONE);
    }

    /**
     * "Today" used ONLY for the overdue rule - California calendar date by default
     * (config tasks.overdue_timezone), independent of the Task Manager business timezone.
     */
    public static function overdueToday(): Carbon
    {
        return Carbon::today(static::overdueTz());
    }

    public static function overdueTz(): string
    {
        return (string) (static::configValue('tasks.overdue_timezone') ?: self::INCENTIVE_TIMEZONE);
    }

    public static function todayStart(): Carbon
    {
        return static::today()->startOfDay();
    }

    public static function todayEnd(): Carbon
    {
        return static::today()->endOfDay();
    }

    public static function parse(mixed $value): Carbon
    {
        // Task datetimes (start_date, due_date, deleted_at, …) are stored as office
        // "wall clock" times — the numbers in DB literally are the business-TZ clock.
        // When the value reaches us as a DateTimeInterface (e.g. via Eloquent's
        // 'datetime' cast applied in the app TZ = Asia/Kolkata), Carbon::parse(
        // $carbon, biz_tz) would CONVERT the instant across timezones and roll the
        // calendar day for wall-clock times near midnight in either zone — that's
        // how a TID typed as "2026-06-25 11:00" was rendering / filtering as
        // 2026-06-24 right after an edit. Strip any incoming TZ first so the
        // wall-clock numbers are reinterpreted AS the business TZ.
        if ($value instanceof \DateTimeInterface) {
            $value = $value->format('Y-m-d H:i:s');
        }

        return Carbon::parse($value, static::tz());
    }

    public static function autoDeleteTime(): string
    {
        return (string) config('tasks.auto_delete_time', '00:05:00');
    }

    public static function dailyGenerateTime(): string
    {
        return (string) (static::configValue('tasks.daily_generate_time') ?: '12:00:00');
    }

    /**
     * Today's generation instant in the India business timezone.
     */
    public static function dailyGenerateAt(?Carbon $day = null): Carbon
    {
        $parts = array_map('intval', explode(':', static::dailyGenerateTime()));

        return ($day ? $day->copy()->timezone(static::tz()) : static::today())
            ->setTime($parts[0] ?? 12, $parts[1] ?? 0, $parts[2] ?? 0);
    }

    /**
     * True once the India clock has reached today's daily generation time.
     */
    public static function isDailyGenerateWindow(?Carbon $now = null): bool
    {
        $now = $now ? $now->copy()->timezone(static::tz()) : static::now();

        return $now->gte(static::dailyGenerateAt($now));
    }

    public const WEEKLY_MONTHLY_OVERDUE_DAYS = 6;

    public static function isWeeklyOrMonthly(?string $scheduleType): bool
    {
        return in_array(strtolower(trim((string) $scheduleType)), ['weekly', 'monthly'], true);
    }

    /**
     * Calendar days after created_at when a weekly/monthly automated task is overdue.
     */
    public static function weeklyMonthlyOverdueDays(): int
    {
        $fromConfig = static::configValue('tasks.weekly_monthly_overdue_days');
        if ($fromConfig !== null && $fromConfig !== '') {
            return (int) $fromConfig;
        }

        return self::WEEKLY_MONTHLY_OVERDUE_DAYS;
    }

    /**
     * Grace days before a task counts as overdue.
     * Weekly/monthly automated tasks: 6 days from created_at.
     * Daily automated tasks: 0 (overdue the day after TID).
     * Everything else: 1 day from TID.
     */
    public static function overdueGraceDays(?string $scheduleType, bool $isAutomateTask = false): int
    {
        if ($isAutomateTask && static::isWeeklyOrMonthly($scheduleType)) {
            return static::weeklyMonthlyOverdueDays();
        }
        if ($isAutomateTask && static::isDaily($scheduleType)) {
            return 0;
        }

        return 1;
    }

    public static function isDaily(?string $scheduleType): bool
    {
        return strtolower(trim((string) $scheduleType)) === 'daily';
    }

    public const LONG_OVERDUE_DAYS = 15;

    /** Days a task in a long-overdue group (Sourcing / Purchase) is allowed before it is overdue. */
    public static function longOverdueDays(): int
    {
        $fromConfig = static::configValue('tasks.long_overdue_days');
        if ($fromConfig !== null && $fromConfig !== '') {
            return (int) $fromConfig;
        }

        return self::LONG_OVERDUE_DAYS;
    }

    /** @return list<string> lowercase group names that get the long overdue window */
    public static function longOverdueGroups(): array
    {
        $fromConfig = static::configValue('tasks.long_overdue_groups');
        $groups = is_array($fromConfig) ? $fromConfig : ['purchase', 'sourcing'];

        return array_values(array_filter(array_map(
            fn ($g) => strtolower(trim((string) $g)),
            $groups
        ), fn ($g) => $g !== ''));
    }

    public static function isLongOverdueGroup(mixed $group): bool
    {
        $g = strtolower(trim((string) $group));

        return $g !== '' && in_array($g, static::longOverdueGroups(), true);
    }

    /** Quoted, comma-separated group list for SQL IN (...) (values come from config, quotes escaped). */
    public static function longOverdueGroupsSql(): string
    {
        $groups = static::longOverdueGroups();
        if ($groups === []) {
            return "''";
        }

        return implode(',', array_map(
            fn ($g) => "'".str_replace(["\\", "'"], ["\\\\", "''"], $g)."'",
            $groups
        ));
    }

    /** due_date / completion_date window when an automated instance is created. */
    public static function completionWindowDays(?string $scheduleType): int
    {
        return static::isWeeklyOrMonthly($scheduleType)
            ? static::weeklyMonthlyOverdueDays()
            : 5;
    }

    /**
     * Hours after the generated start (or created_at for weekly/monthly) before it is "missed".
     * daily=24, weekly/monthly=144 (6 days). Auto tasks only.
     */
    public static function missedAfterHours(?string $scheduleType): int
    {
        $map = (array) (static::configValue('tasks.missed_after_hours') ?? []);
        $key = strtolower(trim((string) $scheduleType));
        $defaults = ['daily' => 24, 'weekly' => 144, 'monthly' => 144];

        return (int) ($map[$key] ?? $defaults[$key] ?? 24);
    }

    /**
     * The moment an automated task becomes missed.
     * Weekly/monthly are anchored to created_at (falls back to start_date).
     */
    public static function missedAtFor(mixed $startDate, ?string $scheduleType, mixed $createdAt = null): ?Carbon
    {
        $anchor = (static::isWeeklyOrMonthly($scheduleType) && $createdAt !== null && $createdAt !== '')
            ? $createdAt
            : $startDate;
        if ($anchor === null || $anchor === '') {
            return null;
        }

        try {
            return static::parse($anchor)->addHours(static::missedAfterHours($scheduleType));
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Overdue rule for a task (assignee side): a task stays overdue by its timing whatever its status
     * (Todo, Working, Done, ...) until it is deleted. Only Archived tasks are excluded.
     * See {@see isOverdueByTiming()} for the timing, and {@see isDoneUncheckedOverdue()} for Done tasks
     * the assignor has not checked/deleted (those also count against the assignor).
     */
    public static function isTaskOverdue(
        mixed $status,
        mixed $startDate,
        mixed $createdAt = null,
        mixed $scheduleType = null,
        bool $isAutomateTask = false,
        mixed $group = null,
        array $assigneeEmails = []
    ): bool {
        $status = (string) $status;
        if ($status === 'Archived') {
            return false;
        }

        return static::isOverdueByTiming($startDate, $createdAt, $scheduleType, $isAutomateTask, $group, $assigneeEmails);
    }

    /**
     * A task marked Done that is still in the task list (the assignor has not checked it and deleted it)
     * is overdue by the same timing as any other task - and it counts against the ASSIGNOR.
     * Archived tasks are excluded.
     */
    public static function isDoneUncheckedOverdue(
        mixed $status,
        mixed $startDate,
        mixed $createdAt = null,
        mixed $scheduleType = null,
        bool $isAutomateTask = false,
        mixed $group = null,
        array $assigneeEmails = []
    ): bool {
        if ((string) $status !== 'Done') {
            return false;
        }

        return static::isOverdueByTiming($startDate, $createdAt, $scheduleType, $isAutomateTask, $group, $assigneeEmails);
    }

    /**
     * Date a Task Overdue Rule counts from: created date for weekly/monthly automated tasks, otherwise TID.
     */
    public static function executiveRuleAnchor(
        mixed $startDate,
        mixed $createdAt,
        mixed $scheduleType,
        bool $isAutomateTask
    ): mixed {
        if ($isAutomateTask && static::isWeeklyOrMonthly((string) $scheduleType) && $createdAt !== null && $createdAt !== '') {
            return $createdAt;
        }

        return $startDate;
    }

    /** True once the California date is on or after the anchor plus the allowed days. */
    public static function isOverdueOnOrAfterAllowedDays(mixed $anchorRaw, int $days): bool
    {
        $anchor = static::businessDateFromStart($anchorRaw);
        if ($anchor === null) {
            return false;
        }

        try {
            return static::overdueToday()->toDateString() >= static::parse($anchor)->addDays(max(0, $days))->toDateString();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Timing only (status is checked by the callers).
     * Weekly/monthly automated tasks are overdue on created date + 6 days.
     * Daily automated tasks are overdue the day after TID (business date > TID).
     * Every other task is overdue once the business date is after TID + 1 day.
     * Tasks in a long-overdue group (Sourcing / Purchase) are overdue on TID + 15 days
     * (created date + 15 days for weekly/monthly automated tasks), whatever their type.
     * When assignee emails are passed and one of them is on an active Task Overdue Rule,
     * that executive's allowed days replace the default window.
     *
     * @param  list<string>  $assigneeEmails
     */
    public static function isOverdueByTiming(
        mixed $startDate,
        mixed $createdAt = null,
        mixed $scheduleType = null,
        bool $isAutomateTask = false,
        mixed $group = null,
        array $assigneeEmails = []
    ): bool {
        if ($assigneeEmails !== []) {
            $override = TaskOverdueRules::timingOverride(
                $assigneeEmails,
                $startDate,
                $createdAt,
                $scheduleType,
                $isAutomateTask,
                $group
            );
            if ($override !== null) {
                return $override;
            }
        }

        return static::defaultOverdueByTiming($startDate, $createdAt, $scheduleType, $isAutomateTask, $group);
    }

    public static function defaultOverdueByTiming(
        mixed $startDate,
        mixed $createdAt = null,
        mixed $scheduleType = null,
        bool $isAutomateTask = false,
        mixed $group = null
    ): bool {
        $today = static::overdueToday()->toDateString();
        if (static::isLongOverdueGroup($group)) {
            $anchorRaw = ($isAutomateTask && static::isWeeklyOrMonthly((string) $scheduleType) && $createdAt)
                ? $createdAt
                : $startDate;
            $anchor = static::businessDateFromStart($anchorRaw);
            if ($anchor === null) {
                return false;
            }
            try {
                return $today >= static::parse($anchor)->addDays(static::longOverdueDays())->toDateString();
            } catch (\Throwable) {
                return false;
            }
        }

        if ($isAutomateTask && static::isWeeklyOrMonthly((string) $scheduleType)) {
            $overdueOn = static::weeklyMonthlyOverdueOnDate($createdAt, $startDate);

            return $overdueOn !== null && $today >= $overdueOn;
        }

        $tid = static::businessDateFromStart($startDate);
        if ($tid === null) {
            return false;
        }

        try {
            $dayAfterGrace = static::parse($tid)
                ->addDays(static::overdueGraceDays((string) $scheduleType, $isAutomateTask))
                ->toDateString();
        } catch (\Throwable) {
            return false;
        }

        return $today > $dayAfterGrace;
    }

    /**
     * Y-m-d when a weekly/monthly auto task becomes overdue (created date + 6 days).
     */
    public static function weeklyMonthlyOverdueOnDate(mixed $createdAt, mixed $startDate = null): ?string
    {
        $ymd = static::businessDateFromStart($createdAt ?: $startDate);
        if ($ymd === null) {
            return null;
        }

        try {
            return static::parse($ymd)->addDays(static::weeklyMonthlyOverdueDays())->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * PST (or configured) cutoff when an automated instance is marked missed and deleted.
     *   daily   = created/start calendar day at cutoff_time
     *   weekly  = created_at calendar day + 6 days at cutoff_time
     *   monthly = created_at calendar day + 6 days at cutoff_time
     */
    public static function missedCutoffFor(
        mixed $createdAt,
        mixed $startDate,
        ?string $scheduleType,
        string $tz,
        string $cutoffTime
    ): ?Carbon {
        $type = strtolower(trim((string) $scheduleType));
        if (! in_array($type, ['daily', 'weekly', 'monthly'], true)) {
            return null;
        }

        $anchor = (static::isWeeklyOrMonthly($type) && $createdAt !== null && $createdAt !== '')
            ? $createdAt
            : $startDate;
        $ymd = static::businessDateFromStart($anchor);
        if ($ymd === null) {
            return null;
        }

        $parts = array_map('intval', explode(':', $cutoffTime));
        $cutoff = Carbon::parse($ymd, $tz)->setTime($parts[0] ?? 23, $parts[1] ?? 59, $parts[2] ?? 0);

        if (static::isWeeklyOrMonthly($type)) {
            return $cutoff->addDays(static::weeklyMonthlyOverdueDays());
        }

        return $cutoff;
    }

    private static function configValue(string $key): mixed
    {
        if (! function_exists('config')) {
            return null;
        }

        try {
            return config($key);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Incomplete daily auto-task for $startDay is removed at this moment (next calendar day). */
    public static function autoDeleteAtForStartDay(Carbon $startDay): Carbon
    {
        $parts = array_map('intval', explode(':', static::autoDeleteTime()));

        return $startDay->copy()->startOfDay()->addDay()
            ->setTime($parts[0] ?? 0, $parts[1] ?? 5, $parts[2] ?? 0);
    }

    /**
     * Calendar date (Y-m-d) of start_date in the business timezone — use for TID display/overdue.
     */
    public static function businessDateFromStart(mixed $startDate): ?string
    {
        if ($startDate === null || $startDate === '') {
            return null;
        }

        try {
            return static::parse($startDate)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    public static function applyDatabaseSession(): void
    {
        $offset = static::now()->format('P');

        try {
            DB::statement('SET time_zone = ?', [$offset]);
        } catch (\Throwable $e) {
            Log::warning('TaskBusinessTime: could not set session time_zone to '.$offset.': '.$e->getMessage());
        }
    }

    public static function formatDisplay(?Carbon $dt): string
    {
        if ($dt === null) {
            return '';
        }

        return $dt->copy()->setTimezone(static::tz())->format('d M, h:i A').' '.static::shortLabel();
    }
}
