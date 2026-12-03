<?php

namespace App\Services\Support;

use App\Http\Controllers\ProductMaster\ImageMasterController;
use Illuminate\Support\Facades\Log;

class ImageMasterPushRunner
{
    public function __construct(
        private readonly ImageMasterPushJobStore $store,
    ) {}

    public function run(): int
    {
        @set_time_limit(0);

        $lockPath = storage_path('app/image-master-push/runner.lock');
        $lockDir = dirname($lockPath);
        if (! is_dir($lockDir)) {
            mkdir($lockDir, 0755, true);
        }
        $lock = fopen($lockPath, 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }

            return 0;
        }

        try {
            return $this->runLocked();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** True while a runner process is pushing (it holds the runner lock). */
    public function isRunning(): bool
    {
        $lockPath = storage_path('app/image-master-push/runner.lock');
        if (! is_file($lockPath)) {
            return false;
        }
        $lock = @fopen($lockPath, 'c');
        if (! $lock) {
            return false;
        }
        $free = flock($lock, LOCK_EX | LOCK_NB);
        if ($free) {
            flock($lock, LOCK_UN);
        }
        fclose($lock);

        return ! $free;
    }

    private function runLocked(): int
    {
        while (true) {
            $state = $this->store->load();
            if (($state['status'] ?? 'idle') !== 'running') {
                // The job before this one is finished: the next SKU in the queue starts (one SKU at a time).
                if ($this->store->promoteNext() === null) {
                    return 0;
                }

                continue;
            }

            $tasks = array_values($state['tasks'] ?? []);
            $index = (int) ($state['current_index'] ?? 0);
            $total = count($tasks);

            if ($index >= $total) {
                $this->store->update(function (array $state) {
                    $state['status'] = 'completed';
                    $state['current_marketplace'] = null;
                    $state['finished_at'] = now()->toDateTimeString();
                    $state['last_message'] = "Completed: {$state['ok_count']} ok, {$state['fail_count']} failed.";

                    return $state;
                });
                $state = $this->store->load();
                $this->store->appendMessage(
                    "Completed: {$state['ok_count']} ok, {$state['fail_count']} failed.",
                    ((int) ($state['fail_count'] ?? 0)) === 0
                );
                $this->store->archive($this->store->load());

                // Next loop: promote the next waiting SKU, or stop when the queue is empty.
                continue;
            }

            $task = $tasks[$index];
            $mp = (string) ($task['marketplace'] ?? '');
            $sku = (string) ($state['sku'] ?? '');
            $mode = (string) ($state['mode'] ?? 'replace');
            $mainMap = is_array($state['main_by_marketplace'] ?? null) ? $state['main_by_marketplace'] : [];

            $this->store->update(function (array $state) use ($mp, $index, $total, $sku) {
                $state['current_marketplace'] = $mp;
                $state['last_message'] = 'Pushing '.($index + 1)."/{$total}: {$sku} → {$mp}";

                return $state;
            });

            $startedAt = microtime(true);
            $ok = false;
            $message = "{$mp}: failed";
            $result = ['success' => false, 'message' => $message, 'metrics_saved' => false];

            try {
                $result = app(ImageMasterController::class)->runQueuedMarketplacePush(
                    $sku,
                    $mp,
                    is_array($task['images'] ?? null) ? $task['images'] : [],
                    $mode,
                    $mainMap
                );
                $ok = (bool) ($result['success'] ?? false);
                $message = (string) ($result['message'] ?? ($ok ? 'OK' : 'Failed'));
            } catch (\Throwable $e) {
                $message = "{$mp}: ".$e->getMessage();
                $result = ['success' => false, 'message' => $message, 'metrics_saved' => false];
                Log::warning('ImageMasterPushRunner task failed', [
                    'sku' => $sku,
                    'marketplace' => $mp,
                    'error' => $e->getMessage(),
                ]);
            }

            // Say how long this marketplace took, so a slow one is visible (a SKU should take minutes, not an hour).
            $seconds = (int) round(microtime(true) - $startedAt);
            if ($seconds >= 20) {
                $message .= " (took {$seconds}s)";
            }
            if ($seconds >= 120) {
                Log::warning('ImageMasterPushRunner slow marketplace push', ['sku' => $sku, 'marketplace' => $mp, 'seconds' => $seconds, 'ok' => $ok]);
            }

            ImageMasterPushHistory::record(
                $sku,
                isset($state['id']) ? (string) $state['id'] : null,
                is_array($state['user'] ?? null) ? $state['user'] : null,
                $mp,
                $ok,
                $mode,
                is_array($task['images'] ?? null) ? count($task['images']) : 0,
                $message
            );

            $metricsFailed = $ok && ! ($result['metrics_saved'] ?? false);
            $this->store->update(function (array $state) use ($index, $mp, $ok, $message, $result, $metricsFailed) {
                $state['current_index'] = $index + 1;
                if ($ok) {
                    $state['ok_count'] = ((int) ($state['ok_count'] ?? 0)) + 1;
                } else {
                    $state['fail_count'] = ((int) ($state['fail_count'] ?? 0)) + 1;
                }
                if ($metricsFailed) {
                    $state['metrics_fail_count'] = ((int) ($state['metrics_fail_count'] ?? 0)) + 1;
                }
                $state['results'][$mp] = $result;
                if (isset($state['tasks'][$index]) && is_array($state['tasks'][$index])) {
                    $state['tasks'][$index]['status'] = $ok ? 'done' : 'failed';
                    $state['tasks'][$index]['result'] = $result;
                }
                $state['last_message'] = $message;

                return $state;
            });
            $this->store->appendMessage($message, $ok);
        }
    }
}
