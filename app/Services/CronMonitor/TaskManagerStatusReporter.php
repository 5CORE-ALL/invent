<?php

namespace App\Services\CronMonitor;

use App\Models\CronExecutionLog;
use App\Models\CronMonitorAlert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Posts cron health status to the existing Task Manager API
 * (same endpoint / key as EventServiceProvider scheduler hooks).
 */
class TaskManagerStatusReporter
{
    public function post(array $payload): bool
    {
        $url = config('services.taskmanager.url');
        $key = config('services.taskmanager.api_key');

        if (! $url || ! $key) {
            Log::warning('[CronMonitor] TaskManager URL or API key missing from .env');

            return false;
        }

        // This runs synchronously on every ScheduledTaskStarting/Finished event, so a dead endpoint must never
        // slow the scheduler down. When a post fails, stop posting for a few minutes (circuit breaker) instead of
        // retrying on every one of the ~80 tasks due in a minute: with retries, every task start cost ~2.5 s
        // and one schedule:run pass took 3-4 minutes, so later jobs (such as the :50 slots) were delayed or skipped.
        if (Cache::has(self::DOWN_KEY)) {
            return false;
        }

        try {
            $response = Http::withHeaders([
                'X-TASKMANAGER-KEY' => $key,
                'Accept' => 'application/json',
            ])
                ->connectTimeout(2)
                ->timeout(3)
                ->post($url, $payload);

            if (! $response->successful()) {
                $this->tripBreaker('TaskManager response (' . $response->status() . '): ' . substr($response->body(), 0, 200));

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            $this->tripBreaker('Failed to post scheduler status: ' . $e->getMessage());

            return false;
        }
    }

    /** Seconds to stop posting after a failed post. */
    public const DOWN_TTL = 300;

    public const DOWN_KEY = 'taskmanager:status-post-down';

    protected function tripBreaker(string $message): void
    {
        try {
            // Log once per window instead of once per task.
            if (Cache::add(self::DOWN_KEY, true, self::DOWN_TTL)) {
                Log::warning($message . ' - pausing Task Manager status posts for ' . self::DOWN_TTL . 's');
            }
        } catch (\Throwable) {
            // never let reporting break the scheduler
        }
    }

    public function reportExecution(CronExecutionLog $log): bool
    {
        return $this->post([
            'source' => 'cron-monitor',
            'command' => $log->command ?: $log->job_name,
            'job_name' => $log->job_name,
            'status' => $this->mapStatus($log->status),
            'monitor_status' => $log->status,
            'started_at' => optional($log->started_at)->toDateTimeString(),
            'finished_at' => optional($log->finished_at)->toDateTimeString(),
            'runtime' => $log->duration_seconds,
            'error' => $log->error_message,
            'meta' => [
                'execution_log_id' => $log->id,
                'success_percentage' => $log->success_percentage,
                'health_score' => $log->health_score,
                'health_label' => $log->health_label,
                'expected_records' => $log->expected_records,
                'fetched_records' => $log->fetched_records,
                'processed_records' => $log->processed_records,
                'updated_records' => $log->updated_records,
                'inserted_records' => $log->inserted_records,
                'skipped_records' => $log->skipped_records,
                'failed_records' => $log->failed_records,
                'api_connected' => $log->api_connected,
                'api_calls' => $log->api_calls,
                'validation_message' => $log->validation_message,
                'anomalies' => $log->anomalies,
                'dashboard_url' => url('/cron-monitor/' . $log->id),
            ],
        ]);
    }

    public function reportAlert(CronMonitorAlert $alert): bool
    {
        $log = $alert->executionLog;

        return $this->post([
            'source' => 'cron-monitor',
            'command' => $log?->command ?: $alert->job_name,
            'job_name' => $alert->job_name,
            'status' => $this->mapStatus($log?->status ?? 'failed'),
            'monitor_status' => $log?->status,
            'alert_type' => $alert->alert_type,
            'severity' => $alert->severity,
            'title' => $alert->title,
            'error' => $alert->message,
            'started_at' => optional($log?->started_at)->toDateTimeString(),
            'finished_at' => optional($log?->finished_at)->toDateTimeString(),
            'runtime' => $log?->duration_seconds,
            'meta' => array_merge($alert->payload ?? [], [
                'alert_id' => $alert->id,
                'execution_log_id' => $alert->execution_log_id,
                'dashboard_url' => $alert->execution_log_id
                    ? url('/cron-monitor/' . $alert->execution_log_id)
                    : url('/cron-monitor'),
            ]),
        ]);
    }

    /**
     * Map monitor statuses onto the simple running|success|failed vocabulary
     * your Task Manager already understands.
     */
    protected function mapStatus(?string $status): string
    {
        return match ($status) {
            CronExecutionLog::STATUS_RUNNING => 'running',
            CronExecutionLog::STATUS_SUCCESS,
            CronExecutionLog::STATUS_SKIPPED => 'success',
            CronExecutionLog::STATUS_PARTIAL_SUCCESS => 'partial_success',
            default => 'failed',
        };
    }
}
