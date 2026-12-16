<?php

namespace App\Services\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ImageMasterPushHistory
{
    private const TABLE = 'image_master_push_histories';

    private static ?bool $tableExists = null;

    /**
     * @param  array{id?: int|null, name?: string|null, email?: string|null}|null  $user
     */
    public static function record(
        string $sku,
        ?string $jobId,
        ?array $user,
        string $marketplace,
        bool $success,
        string $mode,
        int $imageCount,
        string $message
    ): void {
        if (! self::tableExists() || trim($sku) === '') {
            return;
        }

        try {
            DB::table(self::TABLE)->insert([
                'sku' => trim($sku),
                'job_id' => $jobId,
                'user_id' => isset($user['id']) ? (int) $user['id'] : null,
                'user_name' => $user['name'] ?? null,
                'user_email' => $user['email'] ?? null,
                'marketplace' => $marketplace,
                'success' => $success,
                'mode' => $mode,
                'image_count' => max(0, min(65535, $imageCount)),
                'message' => mb_substr($message, 0, 1000),
                'pushed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('ImageMasterPushHistory record failed', ['sku' => $sku, 'marketplace' => $marketplace, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Latest push per SKU (all marketplaces of that push) plus the last successful push per marketplace.
     *
     * @param  list<string>  $skus
     * @return array<string, array{last_at: string, user_id: int|null, user_name: string, user_email: string, mode: string, pushed: list<array{marketplace: string, success: bool, message: string}>, last_success: array<string, string>}>
     */
    public static function summaryForSkus(array $skus): array
    {
        if (! self::tableExists()) {
            return [];
        }
        $skus = array_values(array_unique(array_filter(array_map(static fn ($s) => trim((string) $s), $skus))));
        if ($skus === []) {
            return [];
        }

        $out = [];
        try {
            foreach (array_chunk($skus, 1000) as $chunk) {
                $latestIds = DB::table(self::TABLE)
                    ->whereIn('sku', $chunk)
                    ->groupBy('sku')
                    ->selectRaw('MAX(id) as id')
                    ->pluck('id')
                    ->all();
                if ($latestIds === []) {
                    continue;
                }
                $latestRows = DB::table(self::TABLE)->whereIn('id', $latestIds)->get();
                $jobIds = $latestRows->pluck('job_id')->filter()->unique()->values()->all();
                $batchRows = $jobIds === []
                    ? collect()
                    : DB::table(self::TABLE)->whereIn('job_id', $jobIds)->orderBy('id')
                        ->get(['sku', 'job_id', 'marketplace', 'success', 'message'])
                        ->groupBy(fn ($r) => $r->job_id.'|'.strtoupper(trim((string) $r->sku)));
                $successRows = DB::table(self::TABLE)
                    ->whereIn('sku', $chunk)
                    ->where('success', true)
                    ->groupBy('sku', 'marketplace')
                    ->selectRaw('sku, marketplace, MAX(pushed_at) as last_at')
                    ->get()
                    ->groupBy(fn ($r) => strtoupper(trim((string) $r->sku)));

                foreach ($latestRows as $latest) {
                    $skuKey = strtoupper(trim((string) $latest->sku));
                    $batch = $latest->job_id
                        ? ($batchRows->get($latest->job_id.'|'.$skuKey) ?? collect([$latest]))
                        : collect([$latest]);

                    $pushed = [];
                    foreach ($batch->keyBy('marketplace') as $r) {
                        $pushed[] = [
                            'marketplace' => (string) $r->marketplace,
                            'success' => (bool) $r->success,
                            'message' => mb_substr((string) ($r->message ?? ''), 0, 200),
                        ];
                    }

                    $lastSuccess = [];
                    foreach ($successRows->get($skuKey, collect()) as $r) {
                        $lastSuccess[(string) $r->marketplace] = (string) $r->last_at;
                    }

                    $out[(string) $latest->sku] = [
                        'last_at' => (string) $latest->pushed_at,
                        'user_id' => $latest->user_id !== null ? (int) $latest->user_id : null,
                        'user_name' => (string) ($latest->user_name ?? ''),
                        'user_email' => (string) ($latest->user_email ?? ''),
                        'mode' => (string) ($latest->mode ?? ''),
                        'pushed' => $pushed,
                        'last_success' => $lastSuccess,
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ImageMasterPushHistory summary failed', ['error' => $e->getMessage()]);
        }

        return $out;
    }

    /**
     * How every marketplace's image push has really gone (from the push history, last $days days):
     * counts, the newest result (any SKU), the newest success / failure with its message, and, when a SKU is
     * given, that SKU's own newest result per marketplace.
     *
     * @return array<string, array{ok: int, fail: int, last: array<string, mixed>|null, last_ok_at: string|null, last_fail: array<string, mixed>|null, sku_last: array<string, mixed>|null}>
     */
    public static function marketplaceHealth(?string $sku = null, int $days = 60): array
    {
        if (! self::tableExists()) {
            return [];
        }
        $since = now()->subDays(max(1, $days))->toDateTimeString();
        $out = [];
        $row = static fn ($r): array => [
            'success' => (bool) $r->success,
            'at' => (string) $r->pushed_at,
            'sku' => (string) $r->sku,
            'message' => mb_substr((string) ($r->message ?? ''), 0, 300),
        ];
        $ensure = static function (string $mp) use (&$out): void {
            $out[$mp] ??= ['ok' => 0, 'fail' => 0, 'last' => null, 'last_ok_at' => null, 'last_fail' => null, 'sku_last' => null];
        };

        try {
            $counts = DB::table(self::TABLE)->where('pushed_at', '>=', $since)
                ->groupBy('marketplace')
                ->selectRaw('marketplace, SUM(success = 1) as ok_n, SUM(success = 0) as fail_n')
                ->get();
            foreach ($counts as $c) {
                $mp = (string) $c->marketplace;
                $ensure($mp);
                $out[$mp]['ok'] = (int) $c->ok_n;
                $out[$mp]['fail'] = (int) $c->fail_n;
            }

            $newest = static function (?string $onlySku, ?int $success) use ($since): \Illuminate\Support\Collection {
                $q = DB::table(self::TABLE)->where('pushed_at', '>=', $since);
                if ($onlySku !== null) {
                    $q->where('sku', $onlySku);
                }
                if ($success !== null) {
                    $q->where('success', $success);
                }
                $ids = $q->groupBy('marketplace')->selectRaw('MAX(id) as id')->pluck('id')->all();

                return $ids === [] ? collect() : DB::table(self::TABLE)->whereIn('id', $ids)->get();
            };

            foreach ($newest(null, null) as $r) {
                $ensure((string) $r->marketplace);
                $out[(string) $r->marketplace]['last'] = $row($r);
            }
            foreach ($newest(null, 1) as $r) {
                $ensure((string) $r->marketplace);
                $out[(string) $r->marketplace]['last_ok_at'] = (string) $r->pushed_at;
            }
            foreach ($newest(null, 0) as $r) {
                $ensure((string) $r->marketplace);
                $out[(string) $r->marketplace]['last_fail'] = $row($r);
            }
            $sku = trim((string) $sku);
            if ($sku !== '') {
                // No date limit for the SKU's own result: its newest push counts however old it is.
                $ids = DB::table(self::TABLE)->where('sku', $sku)->groupBy('marketplace')->selectRaw('MAX(id) as id')->pluck('id')->all();
                if ($ids !== []) {
                    foreach (DB::table(self::TABLE)->whereIn('id', $ids)->get() as $r) {
                        $ensure((string) $r->marketplace);
                        $out[(string) $r->marketplace]['sku_last'] = $row($r);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ImageMasterPushHistory marketplaceHealth failed', ['error' => $e->getMessage()]);
        }

        return $out;
    }

    /**
     * SKUs whose newest push to a marketplace failed (a later successful push clears it), grouped by marketplace,
     * each with the reason the marketplace gave.
     *
     * @return array<string, list<array{sku: string, at: string, user: string, mode: string, images: int, message: string, tries: int}>>
     */
    public static function failedByMarketplace(int $days = 90, int $limitPerMarketplace = 5000): array
    {
        if (! self::tableExists()) {
            return [];
        }
        $since = now()->subDays(max(1, $days))->toDateTimeString();
        // "Clear all" on the failed list: failures before that moment are no longer listed (the history itself is kept).
        $cleared = self::failedClearedAt();
        if ($cleared !== null && $cleared > $since) {
            $since = $cleared;
        }
        $out = [];
        try {
            $ids = DB::table(self::TABLE)->where('pushed_at', '>=', $since)
                ->groupBy('sku', 'marketplace')->selectRaw('MAX(id) as id')->pluck('id')->all();
            if ($ids === []) {
                return [];
            }
            $tries = [];
            foreach (array_chunk($ids, 2000) as $chunk) {
                $rows = DB::table(self::TABLE)->whereIn('id', $chunk)->where('success', false)->orderByDesc('pushed_at')->get();
                foreach ($rows as $r) {
                    $mp = (string) $r->marketplace;
                    if (count($out[$mp] ?? []) >= $limitPerMarketplace) {
                        continue;
                    }
                    $out[$mp][] = [
                        'sku' => (string) $r->sku,
                        'at' => substr((string) $r->pushed_at, 0, 16),
                        'user' => (string) ($r->user_name ?? ''),
                        'mode' => (string) ($r->mode ?? ''),
                        'images' => (int) ($r->image_count ?? 0),
                        'message' => trim((string) ($r->message ?? '')) !== '' ? mb_substr(trim((string) $r->message), 0, 600) : 'No reason was returned by the marketplace.',
                        'tries' => 1,
                    ];
                }
            }
            // How many times in a row this SKU failed on the marketplace (since its last success).
            foreach ($out as $mp => $list) {
                $skus = array_column($list, 'sku');
                foreach (array_chunk($skus, 1000) as $chunk) {
                    $lastOk = DB::table(self::TABLE)->where('marketplace', $mp)->whereIn('sku', $chunk)->where('success', true)
                        ->groupBy('sku')->selectRaw('sku, MAX(id) as id')->pluck('id', 'sku')->all();
                    $fails = DB::table(self::TABLE)->where('marketplace', $mp)->whereIn('sku', $chunk)->where('success', false)
                        ->where('pushed_at', '>=', $since)
                        ->get(['sku', 'id']);
                    foreach ($fails as $f) {
                        if (! isset($lastOk[$f->sku]) || $f->id > $lastOk[$f->sku]) {
                            $tries[$mp][$f->sku] = ($tries[$mp][$f->sku] ?? 0) + 1;
                        }
                    }
                }
                foreach ($out[$mp] as $i => $row) {
                    $out[$mp][$i]['tries'] = max(1, (int) ($tries[$mp][$row['sku']] ?? 1));
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ImageMasterPushHistory failedByMarketplace failed', ['error' => $e->getMessage()]);
        }

        return $out;
    }

    private static function failedClearedFile(): string
    {
        return storage_path('app/image_master_failed_cleared_at.txt');
    }

    /** When the failed-updates list was last cleared (Y-m-d H:i:s), null when it never was. */
    public static function failedClearedAt(): ?string
    {
        $file = self::failedClearedFile();
        if (! is_file($file)) {
            return null;
        }
        $value = trim((string) @file_get_contents($file));

        return preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value) === 1 ? $value : null;
    }

    /** Hide every failure recorded so far; only failures from now on are listed. The push history is kept. */
    public static function clearFailedList(): string
    {
        $now = now()->toDateTimeString();
        file_put_contents(self::failedClearedFile(), $now);

        return $now;
    }

    /**
     * The result of a finished push rebuilt from its history rows, for a push whose job file is gone
     * (queue cleared, file overwritten). Null when the history holds nothing for this id.
     *
     * @return array<string, mixed>|null
     */
    public static function jobState(string $jobId): ?array
    {
        $jobId = trim($jobId);
        if ($jobId === '' || ! self::tableExists()) {
            return null;
        }
        try {
            $rows = DB::table(self::TABLE)->where('job_id', $jobId)->orderBy('id')->get();
        } catch (\Throwable $e) {
            Log::warning('ImageMasterPushHistory jobState failed', ['job_id' => $jobId, 'error' => $e->getMessage()]);

            return null;
        }
        if ($rows->isEmpty()) {
            return null;
        }

        $tasks = [];
        $results = [];
        $ok = $fail = 0;
        foreach ($rows as $r) {
            $success = (bool) $r->success;
            $success ? $ok++ : $fail++;
            $result = ['success' => $success, 'message' => (string) ($r->message ?? '')];
            $results[(string) $r->marketplace] = $result;
            $tasks[] = ['marketplace' => (string) $r->marketplace, 'images' => [], 'status' => $success ? 'done' : 'failed', 'result' => $result];
        }
        $first = $rows->first();

        return [
            'id' => $jobId,
            'sku' => (string) $first->sku,
            'mode' => (string) ($first->mode ?? 'replace'),
            'status' => 'completed',
            'tasks' => $tasks,
            'total' => count($tasks),
            'current_index' => count($tasks),
            'ok_count' => $ok,
            'fail_count' => $fail,
            'metrics_fail_count' => 0,
            'results' => $results,
            'last_message' => 'Completed: '.$ok.' ok, '.$fail.' failed.',
            'messages' => [],
            'user' => ['id' => $first->user_id, 'name' => $first->user_name, 'email' => $first->user_email],
        ];
    }

    private static function tableExists(): bool
    {
        if (self::$tableExists === null) {
            try {
                self::$tableExists = Schema::hasTable(self::TABLE);
            } catch (\Throwable) {
                self::$tableExists = false;
            }
        }

        return self::$tableExists;
    }
}
