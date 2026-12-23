<?php

namespace App\Support;

/**
 * Schedule defaults for automate_tasks templates.
 * Weekly tasks with no weekday never match the firer — default those to Monday.
 */
class AutomatedTaskSchedule
{
    public const DEFAULT_WEEKLY_DAYS = 'Mon';

    /** Daily templates for people who have Sunday off run Monday–Saturday. */
    public const WEEKDAYS_EXCEPT_SUNDAY = 'Mon,Tue,Wed,Thu,Fri,Sat';

    public static function resolveWeeklyDays(?string $scheduleDays): string
    {
        $days = trim((string) $scheduleDays);

        return $days !== '' ? $days : self::DEFAULT_WEEKLY_DAYS;
    }

    public static function applyDefaultDays(string $scheduleType, ?string $scheduleDays): string
    {
        $days = trim((string) $scheduleDays);
        if (strtolower(trim($scheduleType)) !== 'weekly') {
            return $days;
        }

        return self::resolveWeeklyDays($days);
    }

    /**
     * Drop Sunday from a daily weekday list. An empty list becomes Monday–Saturday.
     */
    public static function withoutSunday(?string $scheduleDays): string
    {
        $raw = trim((string) $scheduleDays);
        if ($raw === '') {
            return self::WEEKDAYS_EXCEPT_SUNDAY;
        }

        $kept = [];
        foreach (explode(',', $raw) as $day) {
            $day = trim((string) $day);
            $token = strtolower($day);
            if ($day === '' || str_starts_with($token, 'sun')) {
                continue;
            }
            $kept[] = $day;
        }

        return $kept === [] ? self::WEEKDAYS_EXCEPT_SUNDAY : implode(',', $kept);
    }

    /**
     * Daily days for this assignee. Sunday stays only when the assignee works Sunday
     * (China users, Candy, Sruthi). Everyone else is Monday–Saturday.
     */
    public static function dailyDaysForAssignee(?string $scheduleDays, ?string $assignTo): string
    {
        $days = trim((string) $scheduleDays);
        if (AutomatedTaskSundayRule::assigneeWorksSunday($assignTo)) {
            return $days;
        }

        return self::withoutSunday($days);
    }

    /**
     * Whether a DAILY template should create an instance on the given weekday.
     *
     * Daily templates normally have an empty schedule_days and run every day.
     * If weekdays are listed (e.g. "Mon,Tue,Wed,Thu,Fri,Sat"), the template is
     * skipped on the other days (used for week offs such as Sunday).
     * When $assignTo is given, Sunday is also skipped unless that assignee works Sunday.
     *
     * @param  string  $dayToken  three-letter lowercase weekday (mon, tue, …)
     */
    public static function dailyRunsOn(?string $scheduleDays, string $dayToken, ?string $assignTo = null): bool
    {
        $dayToken = strtolower($dayToken);
        if ($dayToken === 'sun' && $assignTo !== null && ! AutomatedTaskSundayRule::assigneeWorksSunday($assignTo)) {
            return false;
        }

        if (trim((string) $scheduleDays) === '') {
            return true;
        }

        $tokens = array_values(array_filter(array_map(static function ($day) {
            $day = strtolower(trim((string) $day));

            return strlen($day) >= 3 ? substr($day, 0, 3) : $day;
        }, explode(',', (string) $scheduleDays))));

        if ($tokens === []) {
            return true;
        }

        return in_array($dayToken, $tokens, true);
    }

    /**
     * @return list<string> three-letter weekday tokens (mon, tue, …)
     */
    public static function weeklyDayTokens(?string $scheduleDays): array
    {
        return array_values(array_filter(array_map(static function ($day) {
            $day = strtolower(trim((string) $day));
            if ($day === '') {
                return '';
            }

            return strlen($day) >= 3 ? substr($day, 0, 3) : $day;
        }, explode(',', self::resolveWeeklyDays($scheduleDays)))));
    }
}
