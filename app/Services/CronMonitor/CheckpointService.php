<?php

namespace App\Services\CronMonitor;

use App\Models\CronExecutionCheckpoint;
use App\Models\CronExecutionLog;

class CheckpointService
{
    public function save(
        string $jobName,
        mixed $cursor,
        int $processedOffset = 0,
        ?string $command = null,
        ?CronExecutionLog $log = null,
        array $meta = []
    ): CronExecutionCheckpoint {
        $encoded = is_string($cursor) ? $cursor : json_encode($cursor);

        $checkpoint = CronExecutionCheckpoint::query()->updateOrCreate(
            ['job_name' => $jobName],
            [
                'execution_log_id' => $log?->id,
                'command' => $command ?? $log?->command,
                'cursor' => $encoded,
                'processed_offset' => $processedOffset,
                'meta' => $meta,
            ]
        );

        if ($log) {
            $log->update([
                'checkpoint' => [
                    'cursor' => $cursor,
                    'processed_offset' => $processedOffset,
                    'saved_at' => now()->toDateTimeString(),
                ],
                'resume_from' => $processedOffset,
            ]);
        }

        return $checkpoint;
    }

    public function load(string $jobName): ?CronExecutionCheckpoint
    {
        $checkpoint = CronExecutionCheckpoint::query()
            ->where('job_name', $jobName)
            ->orderByDesc('updated_at')
            ->first();

        // A stale checkpoint is never a valid resume point (the item list changes every day).
        $maxAge = (int) config('cron-monitor.chunks.checkpoint_max_age_hours', 6);
        if ($checkpoint && $maxAge > 0 && $checkpoint->updated_at && $checkpoint->updated_at->lt(now()->subHours($maxAge))) {
            return null;
        }

        return $checkpoint;
    }

    public function clear(string $jobName): void
    {
        CronExecutionCheckpoint::query()->where('job_name', $jobName)->delete();
    }

    public function resumeOffset(string $jobName): int
    {
        return (int) ($this->load($jobName)?->processed_offset ?? 0);
    }

    public function resumeCursor(string $jobName): mixed
    {
        return $this->load($jobName)?->decodedCursor();
    }
}
