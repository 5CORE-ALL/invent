<?php

namespace App\Console\Commands;

use App\Services\Lqs\AmazonLqsApiSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SyncAmazonLqsFromApi extends Command
{
    protected $signature = 'lqs:sync-amazon
        {--sku= : Score only this SKU}
        {--dry-run : Score but do not save}
        {--limit= : Score at most this many SKUs (testing)}';

    protected $description = 'Score Amazon listings (LQS 0-100) from the live Listings Items API (title, bullets, images, attributes, Amazon issues).';

    public function handle(AmazonLqsApiSyncService $sync): int
    {
        if (! $sync->isConfigured()) {
            $this->error('Amazon SP-API credentials or required tables (lqs_marketplace_scores, amazon_datsheets) are missing.');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');

        if ($sku = trim((string) $this->option('sku'))) {
            return $this->scoreOne($sync, $sku, $dry);
        }

        // One bulk run at a time (page button + nightly schedule share this lock).
        $lock = Cache::lock(AmazonLqsApiSyncService::LOCK_KEY, 3600);
        if (! $lock->get()) {
            $this->warn('Another Amazon LQS sync is already running. Skipping.');

            return self::SUCCESS;
        }

        try {
            return $this->runBulk($sync, $dry);
        } finally {
            $lock->release();
        }
    }

    private function runBulk(AmazonLqsApiSyncService $sync, bool $dry): int
    {
        $status = [
            'running' => true, 'total' => null, 'done' => 0, 'failed' => 0,
            'started_at' => now()->toDateTimeString(), 'finished_at' => null, 'message' => 'Loading Amazon listings…',
        ];
        $this->publish($status);

        $targets = $sync->targets();
        if (($limit = (int) $this->option('limit')) > 0) {
            $targets = array_slice($targets, 0, $limit, true);
        }

        $total = count($targets);
        $this->info('Scoring '.$total.' Amazon listing(s)'.($dry ? ' (dry run)' : '').'…');
        $status['total'] = $total;
        $status['message'] = null;
        $this->publish($status);

        $ok = 0;
        $failed = 0;
        $sum = 0.0;
        foreach ($targets as $key => $target) {
            try {
                $score = $dry ? $sync->assess($target)['score'] : $sync->saveListing($target)['lqs'];
                $ok++;
                $sum += $score;
                $this->line(sprintf('  %-34s %5.1f', mb_substr($key, 0, 34), $score));
            } catch (\Throwable $e) {
                $failed++;
                $this->warn('  '.$key.': '.$e->getMessage());
            }
            if (($ok + $failed) % 25 === 0) {
                $status['done'] = $ok;
                $status['failed'] = $failed;
                $this->publish($status);
            }
            usleep(250000); // Listings Items allows ~5 requests/second; stay well under it.
        }

        $status['running'] = false;
        $status['done'] = $ok;
        $status['failed'] = $failed;
        $status['finished_at'] = now()->toDateTimeString();
        $status['message'] = "Scored {$ok}, failed {$failed}".($ok ? sprintf(', average %.1f.', $sum / $ok) : '.');
        $this->publish($status);

        $this->info('Done. '.$status['message']);

        return $ok === 0 && $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** Progress the page polls (see LqsMasterController::amzApiSyncStatus). */
    private function publish(array $status): void
    {
        $status['updated_at'] = time();
        Cache::put(AmazonLqsApiSyncService::STATUS_KEY, $status, 86400);
    }

    private function scoreOne(AmazonLqsApiSyncService $sync, string $sku, bool $dry): int
    {
        try {
            $target = $sync->targets([$sku])[AmazonLqsApiSyncService::normalizeSku($sku)] ?? null;
            if ($target === null) {
                throw new \RuntimeException('SKU '.$sku.' has no Amazon ASIN in the Amazon datasheet.');
            }
            $res = $dry ? $sync->assess($target) : $sync->saveListing($target);
            $score = $dry ? $res['score'] : $res['lqs'];
            $this->info("{$sku}: {$score}/100");
            $this->line($res['findings']."\n\n".$res['suggestions']);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
