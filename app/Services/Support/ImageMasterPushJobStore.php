<?php

namespace App\Services\Support;

class ImageMasterPushJobStore
{
    private const MAX_MESSAGES = 150;

    public function load(): array
    {
        $path = $this->path();
        if (! is_file($path)) {
            return $this->defaultState();
        }

        // Read under a shared lock: update() rewrites this file in place, and a read in the middle of that
        // returns half a file (no id), which made a running push look unknown ("Push status lost").
        $json = '';
        $handle = @fopen($path, 'r');
        if ($handle) {
            flock($handle, LOCK_SH);
            $json = (string) stream_get_contents($handle);
            flock($handle, LOCK_UN);
            fclose($handle);
        }
        $state = $json !== '' ? json_decode($json, true) : null;

        return is_array($state) ? array_merge($this->defaultState(), $state) : $this->defaultState();
    }

    /** Writes a file in one step (temporary file, then rename), so a reader never sees half of it. */
    private function writeAtomic(string $path, string $contents): void
    {
        $tmp = $path.'.'.getmypid().'.tmp';
        if (@file_put_contents($tmp, $contents) === false || ! @rename($tmp, $path)) {
            @unlink($tmp);
            file_put_contents($path, $contents, LOCK_EX);
        }
    }


    /**
     * @param  list<array{marketplace: string, images: list<string>}>  $tasks
     */
    /**
     * @param  array{id: int|null, name: string|null, email: string|null}|null  $user
     */
    public function create(string $sku, string $mode, array $tasks, ?array $mainByMarketplace = null, ?array $user = null, bool $queued = false, string $source = 'manual'): array
    {
        $normalized = [];
        foreach ($tasks as $task) {
            $mp = strtolower(trim((string) ($task['marketplace'] ?? '')));
            if ($mp === '') {
                continue;
            }
            $images = array_values(array_filter(array_map('trim', $task['images'] ?? []), fn ($s) => $s !== ''));
            $normalized[] = [
                'marketplace' => $mp,
                'images' => $images,
                'status' => 'pending',
                'result' => null,
            ];
        }

        $state = array_merge($this->defaultState(), [
            'id' => date('YmdHis').'_'.bin2hex(random_bytes(4)),
            'sku' => trim($sku),
            'mode' => $mode === 'add' ? 'add' : 'replace',
            'main_by_marketplace' => $mainByMarketplace ?? [],
            'user' => $user,
            // 'auto' = sent by the Auto Push switch, 'manual' = someone pressed Push.
            'source' => $source === 'auto' ? 'auto' : 'manual',
            'status' => $queued ? 'queued' : 'running',
            'tasks' => $normalized,
            'total' => count($normalized),
            'current_index' => 0,
            'current_marketplace' => null,
            'ok_count' => 0,
            'fail_count' => 0,
            'metrics_fail_count' => 0,
            'results' => [],
            'started_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
            'last_message' => $queued ? 'Waiting in the push queue.' : 'Image push queued.',
            'messages' => [[
                'time' => now()->format('H:i:s'),
                'ok' => true,
                'message' => $queued ? 'Waiting in the push queue.' : 'Image push queued.',
            ]],
        ]);

        // A queued job is kept in the queue file; only the running job lives in job.json.
        if (! $queued) {
            // The job that was in job.json (finished) is kept in the recent list first, so its page can still read it.
            $this->withQueueLock(function () use ($state) {
                $this->archiveFinishedCurrentLocked();
                $this->save($state);

                return true;
            });
        }

        return $state;
    }

    // ---- Waiting queue: one SKU after the other (first in, first out) ----

    /** Runs $callback(list) while holding the queue lock; the callback returns the new list. @return mixed */
    private function withQueueLock(callable $callback)
    {
        $this->ensureDirectory();
        $handle = fopen(dirname($this->path()).'/queue.lock', 'c');
        if (! $handle) {
            return null;
        }
        flock($handle, LOCK_EX);
        try {
            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** @return list<array<string, mixed>> */
    public function queueList(): array
    {
        $json = is_file($this->queuePath()) ? file_get_contents($this->queuePath()) : '';
        $list = is_string($json) && $json !== '' ? json_decode($json, true) : [];

        return is_array($list) ? array_values(array_filter($list, 'is_array')) : [];
    }

    private function writeQueue(array $list): void
    {
        $this->writeAtomic($this->queuePath(), json_encode(array_values($list), JSON_UNESCAPED_SLASHES));
    }

    public function hasQueued(): bool
    {
        return $this->queueList() !== [];
    }

    /** Adds a job at the end of the queue. @return int its position (1 = next) */
    public function enqueue(array $state): int
    {
        return (int) $this->withQueueLock(function () use ($state) {
            $list = $this->queueList();
            $list[] = $state;
            $this->writeQueue($list);

            return count($list);
        });
    }

    /** Takes the first waiting job and makes it the running one. Nothing happens while a job is running. */
    public function promoteNext(): ?array
    {
        return $this->withQueueLock(function () {
            if (in_array($this->load()['status'] ?? 'idle', ['running'], true)) {
                return null;
            }
            $list = $this->queueList();
            if ($list === []) {
                return null;
            }
            $state = array_shift($list);
            $this->writeQueue($list);
            $state['status'] = 'running';
            $state['started_at'] = now()->toDateTimeString();
            $state['updated_at'] = now()->toDateTimeString();
            $state['last_message'] = 'Image push started.';
            $state['messages'] = array_merge($state['messages'] ?? [], [[
                'time' => now()->format('H:i:s'),
                'ok' => true,
                'message' => 'Image push started.',
            ]]);
            $this->archiveFinishedCurrentLocked();
            $this->save($state);

            return $state;
        });
    }

    /** Takes a waiting job out of the queue (Cancel). */
    public function removeQueued(string $id): bool
    {
        return (bool) $this->withQueueLock(function () use ($id) {
            $list = $this->queueList();
            $kept = array_values(array_filter($list, fn ($j) => (string) ($j['id'] ?? '') !== $id));
            if (count($kept) === count($list)) {
                return false;
            }
            $this->writeQueue($kept);

            return true;
        });
    }

    /** Keeps the answer of a finished job for a while, so its page can still read the result. */
    public function archive(array $state): void
    {
        if ((string) ($state['id'] ?? '') === '') {
            return;
        }
        $this->withQueueLock(function () use ($state) {
            $this->archiveLocked($state);

            return true;
        });
    }

    /** archive() for a caller that already holds the queue lock. */
    private function archiveLocked(array $state): void
    {
        $id = (string) ($state['id'] ?? '');
        if ($id === '') {
            return;
        }
        $state['messages'] = array_slice($state['messages'] ?? [], -30);
        foreach ($state['tasks'] ?? [] as $i => $task) {
            // The image lists are large and no longer needed.
            $state['tasks'][$i]['images'] = [];
        }
        $json = is_file($this->recentPath()) ? file_get_contents($this->recentPath()) : '';
        $list = is_string($json) && $json !== '' ? json_decode($json, true) : [];
        $list = is_array($list) ? $list : [];
        $list = array_values(array_filter($list, fn ($j) => (string) ($j['id'] ?? '') !== $id));
        $list[] = $state;
        // Enough for a big bulk push: a page that polls late must still find every finished SKU
        // (with 80 kept, the older ones showed "Push status lost").
        $this->writeAtomic($this->recentPath(), json_encode(array_slice($list, -600), JSON_UNESCAPED_SLASHES));
    }

    /** A finished job still in job.json is kept in the recent list before another job takes its place (queue lock held). */
    private function archiveFinishedCurrentLocked(): void
    {
        $current = $this->load();
        if (($current['id'] ?? null) !== null && in_array($current['status'] ?? '', ['completed', 'failed', 'stopped'], true)) {
            $this->archiveLocked($current);
        }
    }

    /** The state of one job by id: the running one, a waiting one, or a finished one. @return array<string, mixed>|null */
    public function find(string $id, bool $retry = true): ?array
    {
        $found = $this->findOnce($id);
        if ($found === null && $retry) {
            // A job moving from the queue to job.json (or into the recent list) is briefly in neither: look once more.
            usleep(200000);
            $found = $this->findOnce($id);
        }

        return $found;
    }

    /** @return array<string, mixed>|null */
    private function findOnce(string $id): ?array
    {
        $current = $this->load();
        if ((string) ($current['id'] ?? '') === $id) {
            return $current;
        }
        foreach ($this->queueList() as $position => $job) {
            if ((string) ($job['id'] ?? '') === $id) {
                $job['queue_position'] = $position + 1;

                return $job;
            }
        }
        $json = is_file($this->recentPath()) ? file_get_contents($this->recentPath()) : '';
        $list = is_string($json) && $json !== '' ? json_decode($json, true) : [];
        foreach (is_array($list) ? array_reverse($list) : [] as $job) {
            if (is_array($job) && (string) ($job['id'] ?? '') === $id) {
                return $job;
            }
        }

        return null;
    }

    /** Short lines for the page: the running job and every waiting one. @return list<array<string, mixed>> */
    public function queueSummary(): array
    {
        $out = [];
        foreach ($this->queueList() as $position => $job) {
            $out[] = [
                'id' => $job['id'] ?? null,
                'sku' => $job['sku'] ?? null,
                'status' => 'queued',
                'total' => $job['total'] ?? 0,
                'queue_position' => $position + 1,
                'source' => $job['source'] ?? 'manual',
                'user' => $job['user'] ?? null,
            ];
        }

        return $out;
    }

    // ---- Auto Push switch: kept on the server per user, so every browser agrees and the server can refuse an auto push ----

    private function autoPushPath(): string
    {
        return storage_path('app/image-master-push/auto-push.json');
    }

    /** @return array<string, bool> */
    private function autoPushMap(): array
    {
        $json = is_file($this->autoPushPath()) ? file_get_contents($this->autoPushPath()) : '';
        $map = is_string($json) && $json !== '' ? json_decode($json, true) : [];

        return is_array($map) ? $map : [];
    }

    /** Off unless the user switched it on. */
    public function autoPushEnabled(int $userId): bool
    {
        return $userId > 0 && ! empty($this->autoPushMap()[(string) $userId]);
    }

    public function setAutoPush(int $userId, bool $on): void
    {
        if ($userId <= 0) {
            return;
        }
        $this->withQueueLock(function () use ($userId, $on) {
            $map = $this->autoPushMap();
            if ($on) {
                $map[(string) $userId] = true;
            } else {
                unset($map[(string) $userId]);
            }
            $this->ensureDirectory();
            file_put_contents($this->autoPushPath(), json_encode($map));

            return true;
        });
    }

    /** Takes this user's waiting automatic pushes out of the queue (Auto Push was switched off). @return int how many */
    public function removeQueuedAutoFor(int $userId): int
    {
        return (int) $this->withQueueLock(function () use ($userId) {
            $list = $this->queueList();
            $kept = array_values(array_filter($list, static fn ($j) => ! (
                ($j['source'] ?? 'manual') === 'auto' && (int) ($j['user']['id'] ?? 0) === $userId
            )));
            $removed = count($list) - count($kept);
            if ($removed > 0) {
                $this->writeQueue($kept);
            }

            return $removed;
        });
    }

    public function update(callable $callback): array
    {
        $this->ensureDirectory();
        $handle = fopen($this->path(), 'c+');
        if (! $handle) {
            return $this->defaultState();
        }

        flock($handle, LOCK_EX);
        rewind($handle);
        $json = stream_get_contents($handle);
        $state = is_string($json) && $json !== '' ? json_decode($json, true) : null;
        $state = is_array($state) ? array_merge($this->defaultState(), $state) : $this->defaultState();

        $updated = $callback($state);
        $state = is_array($updated) ? array_merge($this->defaultState(), $updated) : $state;
        $state['updated_at'] = now()->toDateTimeString();

        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        return $state;
    }

    public function appendMessage(string $message, bool $ok = true): array
    {
        return $this->update(function (array $state) use ($message, $ok) {
            $messages = $state['messages'] ?? [];
            $messages[] = [
                'time' => now()->format('H:i:s'),
                'ok' => $ok,
                'message' => $message,
            ];
            $state['messages'] = array_slice($messages, -self::MAX_MESSAGES);
            $state['last_message'] = $message;

            return $state;
        });
    }

    public function save(array $state): void
    {
        $this->ensureDirectory();
        file_put_contents($this->path(), json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    public function isActive(array $state): bool
    {
        return in_array($state['status'] ?? 'idle', ['running'], true);
    }

    /**
     * A "running" job whose worker has not updated it for a while is dead/stuck (worker crashed or
     * was never running) and must not block new pushes forever.
     */
    public function isStale(array $state, int $seconds = 300): bool
    {
        if (! $this->isActive($state)) {
            return false;
        }
        $updatedAt = $state['updated_at'] ?? null;
        if (! is_string($updatedAt) || $updatedAt === '') {
            return true;
        }
        try {
            return abs(now()->diffInSeconds(\Illuminate\Support\Carbon::parse($updatedAt))) > $seconds;
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * Force the job inactive regardless of current status (user Cancel, or clearing a stuck job).
     */
    public function forceStop(string $message = 'Stopped by user.'): array
    {
        return $this->update(function (array $state) use ($message) {
            $state['status'] = 'failed';
            $state['finished_at'] = now()->toDateTimeString();
            $state['last_message'] = $message;

            return $state;
        });
    }

    public function markFailed(string $message): array
    {
        return $this->update(function (array $state) use ($message) {
            if (($state['status'] ?? 'idle') !== 'running') {
                return $state;
            }
            $state['status'] = 'failed';
            $state['finished_at'] = now()->toDateTimeString();
            $state['last_message'] = 'Job failed: '.$message;

            return $state;
        });
    }

    public function toApiResponse(array $state): array
    {
        $results = is_array($state['results'] ?? null) ? $state['results'] : [];
        $totalSuccess = (int) ($state['ok_count'] ?? 0);
        $totalFailed = (int) ($state['fail_count'] ?? 0);
        $totalMetricsFailed = (int) ($state['metrics_fail_count'] ?? 0);
        $status = $state['status'] ?? 'idle';
        $done = in_array($status, ['completed', 'failed', 'stopped'], true);

        return [
            'success' => $done && $totalFailed === 0,
            'queued' => true,
            'dry_run' => false,
            'job' => $state,
            'results' => $results,
            'total_success' => $totalSuccess,
            'total_failed' => $totalFailed,
            'total_metrics_failed' => $totalMetricsFailed,
            'message' => $done
                ? "Updated {$totalSuccess} marketplace(s).".($totalFailed > 0 ? " {$totalFailed} failed." : '').($totalMetricsFailed > 0 ? " {$totalMetricsFailed} metrics save failed." : '')
                : ($state['last_message'] ?? 'Push in progress…'),
        ];
    }

    private function defaultState(): array
    {
        return [
            'id' => null,
            'sku' => null,
            'mode' => 'replace',
            'main_by_marketplace' => [],
            'status' => 'idle',
            'tasks' => [],
            'total' => 0,
            'current_index' => 0,
            'current_marketplace' => null,
            'ok_count' => 0,
            'fail_count' => 0,
            'metrics_fail_count' => 0,
            'results' => [],
            'started_at' => null,
            'finished_at' => null,
            'updated_at' => null,
            'last_message' => 'Ready',
            'messages' => [],
        ];
    }

    private function path(): string
    {
        return storage_path('app/image-master-push/job.json');
    }

    private function queuePath(): string
    {
        return storage_path('app/image-master-push/queue.json');
    }

    private function recentPath(): string
    {
        return storage_path('app/image-master-push/recent.json');
    }

    private function ensureDirectory(): void
    {
        $dir = dirname($this->path());
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }
}
