<?php

namespace App\Console\Commands;

use App\Jobs\SyncMarketplaceOrdersJob;
use App\Models\AlibabaOrderMetric;
use App\Models\MarketplaceSyncSettings;
use App\Services\AlibabaApiService;
use App\Services\AlibabaAuthService;
use App\Services\MarketplaceManager\MarketplaceManagerRegistry;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * php artisan alibaba:diagnose-sync [--refresh] [--apply]
 *
 * One report for "Alibaba inventory and orders are not syncing": settings, credentials, a live product call
 * and a live order call (the exact message Alibaba returns), the queue worker, stuck job locks, newest stored
 * order and the latest log lines. --refresh tries the refresh token (prints only success/failure);
 * --refresh --apply also writes the new tokens to .env.
 */
class DiagnoseAlibabaSync extends Command
{
    protected $signature = 'alibaba:diagnose-sync
        {--refresh : Try to renew the access token with ALIBABA_REFRESH_TOKEN}
        {--apply : With --refresh, save the renewed tokens to .env}';

    protected $description = 'Why are Alibaba inventory and orders not syncing? (token, API, queue, settings, logs)';

    public function handle(AlibabaApiService $api, AlibabaAuthService $auth): int
    {
        $this->line('== 1. Settings (Marketplace Manager → Alibaba)');
        $settings = MarketplaceSyncSettings::getFor('alibaba');
        $this->line('  fetch orders        : '.(MarketplaceSyncSettings::canFetchOrders('alibaba') ? 'ON' : 'OFF  <-- alibaba:sync-orders is skipped'));
        $this->line('  inventory_sync      : '.(($settings['inventory']['inventory_sync'] ?? false) ? 'ON' : 'OFF  <-- inventory jobs are skipped'));
        $this->line('  order min date      : '.\App\Services\MarketplaceManager\AlibabaOrderSyncService::MIN_ORDER_DATE.' (older orders are never stored)');

        $this->line('');
        $this->line('== 2. Credentials in .env / config');
        $this->line('  app key / secret    : '.(filled(config('services.alibaba.app_key')) ? 'key ok' : 'KEY MISSING').' / '.(filled(config('services.alibaba.app_secret')) ? 'secret ok' : 'SECRET MISSING'));
        $this->line('  access token        : '.(filled($api->getAccessToken()) ? 'present ('.strlen((string) $api->getAccessToken()).' chars)' : 'MISSING'));
        $this->line('  refresh token       : '.(filled(config('services.alibaba.refresh_token')) ? 'present' : 'MISSING  <-- cannot renew automatically, re-authorize'));
        $this->line('  config cached       : '.(app()->configurationIsCached() ? 'YES (.env edits are ignored until php artisan config:clear)' : 'no'));
        $envFile = base_path('.env');
        $this->line('  .env writable       : '.(is_writable($envFile) ? 'yes' : 'NO  <-- renewed tokens cannot be saved'));

        $this->line('');
        $this->line('== 3. Live Alibaba calls (this is the real answer)');
        $this->probe('product list (inventory side)', fn () => $api->getInventory(1, 1), fn ($r) => 'total products: '.($r['data']['total_count'] ?? '?'));
        $end = Carbon::now('America/Los_Angeles');
        $start = $end->copy()->subDays(3);
        $this->probe('orders, last 3 days', fn () => $api->getOrders(1, 5, [
            'create_date_start' => $start->format('Y-m-d H:i:s'),
            'create_date_end' => $end->format('Y-m-d H:i:s'),
        ]), fn ($r) => 'orders returned: '.count($r['data']['orders'] ?? []));

        if ($this->option('refresh')) {
            $this->line('');
            $this->line('== 3b. Refresh-token test');
            $res = $auth->refreshAccessToken();
            if (! empty($res['success']) && ! empty($res['access_token'])) {
                $this->info('  refresh OK, new access token '.strlen((string) $res['access_token']).' chars, expires_in '.($res['expires_in'] ?? '?').'s, new refresh token: '.(! empty($res['refresh_token']) ? 'yes' : 'no'));
                if ($this->option('apply')) {
                    $ok = $this->writeEnv('ALIBABA_ACCESS_TOKEN', (string) $res['access_token']);
                    if (! empty($res['refresh_token'])) {
                        $ok = $this->writeEnv('ALIBABA_REFRESH_TOKEN', (string) $res['refresh_token']) && $ok;
                    }
                    $this->line($ok ? '  saved to .env — now run: php artisan config:clear && php artisan queue:restart' : '  could NOT write .env');
                } else {
                    $this->line('  (not saved — run again with --refresh --apply to save)');
                }
            } else {
                $this->error('  refresh FAILED: '.mb_substr((string) ($res['message'] ?? 'unknown'), 0, 400));
                $this->warn('  If this says the refresh token is invalid/expired, the seller must re-authorize (Marketplace Manager → Alibaba → Connect with OAuth).');
            }
        }

        $this->line('');
        $this->line('== 4. Stored orders');
        if (Schema::hasTable('alibaba_order_metrics')) {
            $this->line('  rows in alibaba_order_metrics : '.AlibabaOrderMetric::query()->count());
            $this->line('  newest order_date             : '.(AlibabaOrderMetric::query()->max('order_date') ?: '-'));
            $this->line('  last row written              : '.(AlibabaOrderMetric::query()->max('updated_at') ?: '-'));
        } else {
            $this->warn('  alibaba_order_metrics table missing');
        }

        $this->line('');
        $this->line('== 5. Queue worker and locks');
        try {
            $queue = MarketplaceManagerRegistry::queueFor('alibaba');
            $ready = DB::table('jobs')->where('queue', $queue)->where('available_at', '<=', time())->count();
            $delayed = DB::table('jobs')->where('queue', $queue)->where('available_at', '>', time())->count();
            $oldest = DB::table('jobs')->where('queue', $queue)->min('created_at');
            $this->line("  queue {$queue}: {$ready} ready, {$delayed} delayed".($oldest ? ', oldest queued '.Carbon::createFromTimestamp((int) $oldest)->diffForHumans() : ''));
            if ($ready > 0 && $oldest && time() - (int) $oldest > 600) {
                $this->warn("  jobs have waited >10 min: NO worker is consuming '{$queue}' (check supervisor: the worker must list this queue)");
            }
            if (Schema::hasTable('failed_jobs')) {
                $failed = DB::table('failed_jobs')->where('queue', $queue)->where('failed_at', '>=', now()->subDays(3))->count();
                $this->line("  failed jobs (3 days): {$failed}");
                $last = DB::table('failed_jobs')->where('queue', $queue)->orderByDesc('id')->first();
                if ($last) {
                    $this->line('  last failure: '.$last->failed_at.' '.mb_substr(strtok((string) $last->exception, "\n"), 0, 240));
                }
            }
        } catch (\Throwable $e) {
            $this->warn('  queue check failed: '.$e->getMessage());
        }
        try {
            $key = 'laravel_unique_job:'.SyncMarketplaceOrdersJob::class.'mm-orders-alibaba';
            $lock = Cache::lock($key, 5);
            if ($lock->get()) {
                $lock->release();
                $this->line('  orders-job unique lock        : free');
            } else {
                $this->warn('  orders-job unique lock        : HELD (a run is in progress, or a killed run left it; it clears itself within 30 min)');
            }
        } catch (\Throwable $e) {
            $this->line('  lock check skipped: '.$e->getMessage());
        }

        $this->line('');
        $this->line('== 6. Latest Alibaba lines in the log');
        $this->tailLog();

        return self::SUCCESS;
    }

    /** @param callable():array<string,mixed> $call  @param callable(array<string,mixed>):string $okInfo */
    private function probe(string $label, callable $call, callable $okInfo): void
    {
        try {
            $r = $call();
        } catch (\Throwable $e) {
            $this->error("  {$label}: EXCEPTION ".$e->getMessage());

            return;
        }
        if (! empty($r['success'])) {
            $this->info("  {$label}: OK — ".$okInfo($r));

            return;
        }
        $msg = (string) ($r['message'] ?? json_encode($r));
        $this->error("  {$label}: FAILED — ".mb_substr($msg, 0, 500));
        $low = strtolower($msg);
        if (str_contains($low, 'token') || str_contains($low, 'session') || str_contains($low, 'unauthor') || str_contains($low, 'expire')) {
            $this->warn('    -> the access token is expired/invalid. Run: php artisan alibaba:diagnose-sync --refresh');
        } elseif (str_contains($low, 'whitelist') || str_contains($low, 'ip')) {
            $this->warn('    -> Alibaba is rejecting the server IP: add it to the app IP whitelist in the Alibaba developer console.');
        } elseif (str_contains($low, 'frequency')) {
            $this->warn('    -> rate limit; the 1.2s gateway lock is being hit by parallel jobs. Retry in a minute.');
        } elseif (str_contains($low, 'could not reach') || str_contains($low, 'timed out') || str_contains($low, 'resolve')) {
            $this->warn('    -> network/DNS from this server to Alibaba.');
        }
    }

    private function writeEnv(string $key, string $value): bool
    {
        $path = base_path('.env');
        if (! is_file($path) || ! is_writable($path)) {
            return false;
        }
        $contents = (string) file_get_contents($path);
        $line = $key.'="'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
        $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
        $contents = preg_match($pattern, $contents)
            ? (string) preg_replace_callback($pattern, static fn () => $line, $contents, 1)
            : rtrim($contents, "\n")."\n".$line."\n";

        return file_put_contents($path, $contents) !== false;
    }

    private function tailLog(): void
    {
        $files = glob(storage_path('logs/laravel*.log')) ?: [];
        if ($files === []) {
            $this->line('  no log file');

            return;
        }
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        $size = filesize($files[0]);
        $fh = fopen($files[0], 'rb');
        if (! $fh) {
            return;
        }
        fseek($fh, max(0, $size - 16 * 1024 * 1024));
        $text = (string) stream_get_contents($fh);
        fclose($fh);

        $runs = [];
        $errors = [];
        foreach (explode("\n", $text) as $line) {
            $isAlibaba = stripos($line, 'alibaba') !== false;
            if (! $isAlibaba) {
                continue;
            }
            if (str_contains($line, 'SyncMarketplaceOrdersJob: completed') || str_contains($line, 'SyncMarketplaceOrdersJob: failed') || str_contains($line, '[AlibabaOrderSync]')) {
                $runs[] = mb_substr($line, 0, 420);
            }
            if (preg_match('/\.(ERROR|WARNING|CRITICAL)/', $line)) {
                $errors[] = mb_substr($line, 0, 420);
            }
        }
        $this->line('  latest order-sync runs:');
        foreach (array_slice($runs, -5) ?: ['  (none in the last 16 MB — the scheduler/queue is not running the order job)'] as $l) {
            $this->line('    '.$l);
        }
        $this->line('  latest warnings/errors:');
        foreach (array_slice($errors, -6) ?: ['  (none)'] as $l) {
            $this->line('    '.$l);
        }
    }
}
