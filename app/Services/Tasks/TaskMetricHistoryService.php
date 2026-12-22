<?php

namespace App\Services\Tasks;

use App\Models\DeletedTask;
use App\Models\Task;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Daily value per team member of a /tasks/summary column, saved so its history dot can graph it.
 * Metrics: "tat" (average start → done days of the tasks completed in the 30 days ending that day)
 * and "etc_p" (estimated hours of the tasks not yet done; only known from the day it is saved).
 */
class TaskMetricHistoryService
{
    public const METRICS = ['tat', 'etc_p'];

    private const TABLE = 'task_metric_history';

    private const WINDOW_DAYS = 30;

    /**
     * Save today's value of one metric per user (overwrites the earlier value of the same day).
     *
     * @param  array<int, array{value: float, samples?: int}>  $byUserId
     */
    public function store(string $metric, array $byUserId): void
    {
        if ($byUserId === [] || ! Schema::hasTable(self::TABLE)) {
            return;
        }

        $today = now()->toDateString();
        $payload = [];
        foreach ($byUserId as $userId => $row) {
            $payload[] = $this->row((int) $userId, $metric, $today, (float) $row['value'], (int) ($row['samples'] ?? 0));
        }

        try {
            foreach (array_chunk($payload, 200) as $chunk) {
                DB::table(self::TABLE)->upsert($chunk, ['user_id', 'metric', 'snap_date'], ['value', 'samples', 'captured_at', 'updated_at']);
            }
        } catch (\Throwable $e) {
            Log::warning('TaskMetricHistoryService: could not store snapshot', ['metric' => $metric, 'error' => $e->getMessage()]);
        }
    }

    public function isEmpty(string $metric): bool
    {
        return Schema::hasTable(self::TABLE) && ! DB::table(self::TABLE)->where('metric', $metric)->exists();
    }

    /**
     * Estimated minutes of the tasks each assignee has not finished (same rule as the ETC P column).
     *
     * @return array<string, float> assignee email => minutes
     */
    public function pendingEtcMinutesByEmail(): array
    {
        $out = [];
        Task::query()
            ->whereNotNull('assign_to')
            ->where('assign_to', '!=', '')
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['Done', 'Archived']))
            ->select(['id', 'assign_to', 'eta_time'])
            ->chunkById(2000, function ($tasks) use (&$out) {
                foreach ($tasks as $task) {
                    foreach (array_filter(array_map('trim', explode(',', (string) $task->assign_to))) as $email) {
                        $out[$email] = ($out[$email] ?? 0) + (float) ($task->eta_time ?? 0);
                    }
                }
            });

        return $out;
    }

    /**
     * Fill past days that have no saved value from the completed tasks (live and archived).
     * Saved days are never overwritten.
     *
     * @param  array<int, string>  $emailByUserId
     * @return int rows added
     */
    public function backfillTat(array $emailByUserId, int $days): int
    {
        if (! Schema::hasTable(self::TABLE) || $emailByUserId === []) {
            return 0;
        }

        $days = max(1, min(120, $days));
        $today = now()->startOfDay();
        $since = $today->copy()->subDays($days + self::WINDOW_DAYS - 1)->toDateTimeString();

        // email => completion day => [sum of tat days, tasks]
        $byEmail = [];
        foreach ([Task::query(), DeletedTask::query()] as $query) {
            $rows = $query->where('status', 'Done')
                ->whereNotNull('start_date')
                ->where(function ($q) use ($since) {
                    $q->where('completion_date', '>=', $since)
                        ->orWhere(function ($b) use ($since) {
                            $b->where(function ($c) {
                                $c->whereNull('completion_date')->orWhere('completion_date', '<', '1000-01-01');
                            })->where('updated_at', '>=', $since);
                        });
                })
                ->toBase()
                ->get(['assign_to', 'start_date', 'completion_date', 'updated_at']);

            foreach ($rows as $row) {
                try {
                    $start = Carbon::parse($row->start_date)->startOfDay();
                    $rawEnd = $row->completion_date;
                    $end = Carbon::parse($rawEnd && ! str_starts_with((string) $rawEnd, '0000') ? $rawEnd : $row->updated_at)
                        ->startOfDay();
                } catch (\Throwable $e) {
                    continue;
                }

                $day = $end->toDateString();
                $tat = abs($end->getTimestamp() - $start->getTimestamp()) / 86400;
                foreach (array_unique(array_filter(array_map(fn ($p) => strtolower(trim($p)), explode(',', (string) $row->assign_to)))) as $email) {
                    $byEmail[$email][$day] ??= [0.0, 0];
                    $byEmail[$email][$day][0] += $tat;
                    $byEmail[$email][$day][1]++;
                }
            }
        }

        $payload = [];
        foreach ($emailByUserId as $userId => $email) {
            $done = $byEmail[strtolower(trim((string) $email))] ?? [];
            if ($done === []) {
                continue;
            }
            for ($i = $days; $i >= 1; $i--) {
                $day = $today->copy()->subDays($i);
                $from = $day->copy()->subDays(self::WINDOW_DAYS - 1)->toDateString();
                $to = $day->toDateString();
                $sum = 0.0;
                $count = 0;
                foreach ($done as $doneDay => [$daySum, $dayCount]) {
                    if ($doneDay >= $from && $doneDay <= $to) {
                        $sum += $daySum;
                        $count += $dayCount;
                    }
                }
                if ($count > 0) {
                    $payload[] = $this->row((int) $userId, 'tat', $to, round($sum / $count, 1), $count);
                }
            }
        }

        $added = 0;
        foreach (array_chunk($payload, 500) as $chunk) {
            $added += DB::table(self::TABLE)->insertOrIgnore($chunk);
        }

        return $added;
    }

    /**
     * One member's saved days of one metric, oldest first.
     *
     * @return list<array{t: string, value: float}>
     */
    public function series(int $userId, string $metric, int $days): array
    {
        if (! Schema::hasTable(self::TABLE)) {
            return [];
        }

        return DB::table(self::TABLE)
            ->where('user_id', $userId)
            ->where('metric', $metric)
            ->where('snap_date', '>=', now()->subDays(max(1, $days) - 1)->toDateString())
            ->orderBy('snap_date')
            ->get(['snap_date', 'value'])
            ->map(fn ($r) => [
                't' => substr((string) $r->snap_date, 0, 10).'T12:00:00',
                'value' => (float) $r->value,
            ])->all();
    }

    private function row(int $userId, string $metric, string $day, float $value, int $samples): array
    {
        $now = now();

        return [
            'user_id' => $userId,
            'metric' => $metric,
            'snap_date' => $day,
            'value' => $value,
            'samples' => $samples,
            'captured_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
