<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Automated tasks are not created on Sunday, except for the China team:
 * every user whose salary_region is "china" (Joy Huang, Huang Jack, ...) plus
 * Candy and Sruthi, who also work on Sunday.
 *
 * One rule for every place that creates an automated task instance
 * (daily / weekly / monthly generators, subtasks and the badge-count tasks).
 */
class AutomatedTaskSundayRule
{
    /** Users outside the China region who still get automated tasks on Sunday (Candy, Sruthi PS). */
    public const EXTRA_EMAILS = [
        'purchase@5core.com',
        'sourcing1@5core.com',
    ];

    /** @var array<string, true>|null lowercase email / name => true */
    private static ?array $exempt = null;

    public static function isSunday(?CarbonInterface $now = null): bool
    {
        $now ??= TaskBusinessTime::now();

        return $now->dayOfWeek === CarbonInterface::SUNDAY;
    }

    /**
     * Whether a stored task start/created value falls on Sunday in the office calendar.
     */
    public static function dateIsSunday(mixed $startDate): bool
    {
        if ($startDate === null || $startDate === '') {
            return false;
        }

        try {
            return TaskBusinessTime::parse($startDate)->isSunday();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * China users, Candy and Sruthi still work on Sunday.
     * A shared task counts as Sunday work when at least one assignee is exempt.
     */
    public static function assigneeWorksSunday(?string $assignTo): bool
    {
        $exempt = self::exemptUsers();
        foreach (preg_split('/[,;]+/', (string) $assignTo) ?: [] as $one) {
            $one = strtolower(trim($one));
            if ($one !== '' && isset($exempt[$one])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sunday is a week off for everyone except China users, Candy and Sruthi.
     * Those Sunday tasks must not be created, kept on the assignee list, or counted as missed.
     */
    public static function isSundayOffTask(mixed $startDate, ?string $assignTo): bool
    {
        return self::dateIsSunday($startDate) && ! self::assigneeWorksSunday($assignTo);
    }

    /**
     * Whether an automated task for $assignTo may be created now.
     * Any day except Sunday: yes. Sunday: only when an assignee is a China user (or Candy / Sruthi).
     * A task shared by several people (comma separated) is created when at least one of them works on Sunday.
     */
    public static function allows(?string $assignTo, ?CarbonInterface $now = null): bool
    {
        if (! self::isSunday($now)) {
            return true;
        }

        return self::assigneeWorksSunday($assignTo);
    }

    /**
     * @return array<string, true> lowercase email and name of every user who gets automated tasks on Sunday
     */
    public static function exemptUsers(): array
    {
        if (self::$exempt !== null) {
            return self::$exempt;
        }

        $exempt = [];
        foreach (self::EXTRA_EMAILS as $email) {
            $exempt[strtolower($email)] = true;
        }

        try {
            if (Schema::hasTable('users') && Schema::hasColumn('users', 'salary_region')) {
                $query = DB::table('users')->whereRaw('LOWER(TRIM(salary_region)) = ?', ['china']);
                if (Schema::hasColumn('users', 'deleted_at')) {
                    $query->whereNull('deleted_at');
                }
                foreach ($query->get(['name', 'email']) as $user) {
                    foreach ([$user->email ?? '', $user->name ?? ''] as $key) {
                        $key = strtolower(trim((string) $key));
                        if ($key !== '') {
                            $exempt[$key] = true;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('AutomatedTaskSundayRule: China users could not be read', ['error' => $e->getMessage()]);
        }

        return self::$exempt = $exempt;
    }
}
