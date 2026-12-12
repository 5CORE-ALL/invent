<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Active Task Overdue Rules, keyed by executive.
 * A tagged executive uses their allowed days and the rule color instead of the default overdue window.
 */
class TaskOverdueRules
{
    private static bool $loaded = false;

    /** @var array<string, array{days: int, color: string, name: string}> */
    private static array $byEmail = [];

    /** @var array<int, array{days: int, color: string, name: string}> */
    private static array $byUserId = [];

    public static function flush(): void
    {
        self::$loaded = false;
        self::$byEmail = [];
        self::$byUserId = [];
    }

    /**
     * @param  list<string>  $emails
     */
    public static function timingOverride(
        array $emails,
        mixed $startDate,
        mixed $createdAt,
        mixed $scheduleType,
        bool $isAutomateTask,
        mixed $group
    ): ?bool {
        self::load();
        $clean = [];
        foreach ($emails as $email) {
            $email = strtolower(trim((string) $email));
            if ($email !== '') {
                $clean[] = $email;
            }
        }
        if ($clean === [] || self::$byEmail === []) {
            return null;
        }

        $days = [];
        $unruled = false;
        foreach ($clean as $email) {
            if (isset(self::$byEmail[$email])) {
                $days[] = (int) self::$byEmail[$email]['days'];
            } else {
                $unruled = true;
            }
        }
        if ($days === []) {
            return null;
        }

        $anchor = TaskBusinessTime::executiveRuleAnchor($startDate, $createdAt, $scheduleType, $isAutomateTask);
        $byRule = TaskBusinessTime::isOverdueOnOrAfterAllowedDays($anchor, min($days));
        if (! $unruled) {
            return $byRule;
        }

        return $byRule || TaskBusinessTime::defaultOverdueByTiming(
            $startDate,
            $createdAt,
            $scheduleType,
            $isAutomateTask,
            $group
        );
    }

    public static function allowedDaysForEmail(string $email): ?int
    {
        self::load();
        $email = strtolower(trim($email));
        if ($email === '' || ! isset(self::$byEmail[$email])) {
            return null;
        }

        return (int) self::$byEmail[$email]['days'];
    }

    public static function mapByUserId(): object
    {
        self::load();

        return (object) self::$byUserId;
    }

    public static function mapByEmail(): object
    {
        self::load();

        return (object) self::$byEmail;
    }

    /**
     * Keep the default overdue SQL when nobody is tagged.
     * When every assignee on a task is tagged, only their allowed days apply.
     * When the task is mixed, it is overdue if a tagged executive's window has passed or the default window has.
     */
    public static function sqlWrapDefault(string $defaultCase, string $todaySql): string
    {
        self::load();
        if (self::$byEmail === []) {
            return $defaultCase;
        }

        $anchor = "DATE(CASE WHEN COALESCE(is_automate_task, 0) = 1 AND LOWER(COALESCE(schedule_type, '')) IN ('weekly', 'monthly') THEN COALESCE(created_at, start_date) ELSE start_date END)";
        $norm = "CONCAT(',', REPLACE(LOWER(COALESCE(assign_to, '')), ' ', ''), ',')";
        $stripped = $norm;
        $windows = [];
        foreach (self::$byEmail as $email => $rule) {
            $literal = self::sqlLiteral($email);
            $like = str_replace(['%', '_'], ['\\%', '\\_'], $literal);
            $days = max(0, (int) $rule['days']);
            $windows[] = "({$norm} LIKE '%,{$like},%' AND DATE_ADD({$anchor}, INTERVAL {$days} DAY) <= {$todaySql})";
            $stripped = "REPLACE({$stripped}, ',{$literal},', ',')";
        }
        $onlyRuled = "({$norm} <> ',' AND {$norm} <> ',,' AND ({$stripped}) = ',')";
        $anyWindow = implode(' OR ', $windows);

        return "(CASE WHEN {$onlyRuled} THEN ({$anyWindow}) WHEN ({$anyWindow}) THEN 1 ELSE ({$defaultCase}) END)";
    }

    private static function sqlLiteral(string $email): string
    {
        return str_replace(["\\", "'"], ["\\\\", "''"], strtolower(trim($email)));
    }

    private static function load(): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;
        self::$byEmail = [];
        self::$byUserId = [];

        if (! function_exists('app')) {
            return;
        }
        try {
            $app = app();
        } catch (\Throwable) {
            return;
        }
        if (! $app || ! method_exists($app, 'bound') || ! $app->bound('db')) {
            return;
        }
        try {
            if (! Schema::hasTable('task_overdue_rules') || ! Schema::hasTable('task_overdue_rule_users')) {
                return;
            }
            $rows = DB::table('task_overdue_rule_users as u')
                ->join('task_overdue_rules as r', 'r.id', '=', 'u.rule_id')
                ->join('users', 'users.id', '=', 'u.user_id')
                ->where('r.is_active', 1)
                ->get(['u.user_id', 'u.allowed_days', 'r.color', 'r.name', 'users.email']);
        } catch (\Throwable) {
            return;
        }

        foreach ($rows as $row) {
            $color = strtolower(trim((string) $row->color));
            if (! preg_match('/^#[0-9a-f]{6}$/', $color)) {
                $color = '#dc3545';
            }
            $entry = [
                'days' => max(0, (int) $row->allowed_days),
                'color' => $color,
                'name' => (string) $row->name,
            ];
            self::$byUserId[(int) $row->user_id] = $entry;
            $email = strtolower(trim((string) $row->email));
            if ($email !== '') {
                self::$byEmail[$email] = $entry;
            }
        }
    }
}
