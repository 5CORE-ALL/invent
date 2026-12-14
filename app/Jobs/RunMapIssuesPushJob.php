<?php

namespace App\Jobs;

use App\Console\Commands\PushMissingMappingInventory;
use App\Services\MarketplaceManager\MapIssuesPushRun;
use App\Services\MarketplaceManager\MarketplaceListingQtyMatchService;
use App\Services\MarketplaceManager\MarketplaceMismatchInventoryPass;
use App\Services\MarketplaceManager\MarketplaceQtyReadBack;
use App\Support\Marketplace\MappingChannelCounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * "Push Shopify inventory" on /map-issues.
 *
 * Step -1 loads the SKU list of every channel the page counts. Step N pushes channel N, then hands over to the
 * next channel's job (on that channel's own queue), so channels run one after another in the table's order.
 */
class RunMapIssuesPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 1800;

    public bool $failOnTimeout = false;

    private const BUDGET_SECONDS = 1500;

    private const MAX_ROUNDS = 3;

    public function __construct(public string $runId, public int $step)
    {
    }

    public static function dispatchStep(array $run, int $step): void
    {
        $channels = $run['channels'] ?? [];
        $target = $channels[max(0, $step)] ?? ($channels[0] ?? null);
        $queue = $target ? MapIssuesPushRun::queueFor((string) $target['mm']) : 'default';

        if ($step >= 0 && isset($run['channels'][$step])) {
            $run['channels'][$step]['status'] = 'queued';
            $run['queued_at'] = time();
            MapIssuesPushRun::save($run);
        }

        static::dispatch((string) $run['id'], $step)->onQueue($queue);
    }

    public function handle(MarketplaceMismatchInventoryPass $pass, MarketplaceListingQtyMatchService $match): void
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '2048M');

        $run = MapIssuesPushRun::get($this->runId);
        if ($run === null || in_array($run['status'], ['done', 'cancelled', 'failed'], true)) {
            return;
        }

        if ($this->step < 0) {
            $this->prepare($run, $match);

            return;
        }

        $this->pushChannel($run, $this->step, $pass, $match);
    }

    public function failed(\Throwable $e): void
    {
        $run = MapIssuesPushRun::get($this->runId);
        if ($run === null) {
            return;
        }
        Log::error('RunMapIssuesPushJob failed', ['run' => $this->runId, 'step' => $this->step, 'error' => $e->getMessage()]);

        if ($this->step >= 0 && isset($run['channels'][$this->step])) {
            $ch = &$run['channels'][$this->step];
            $ch['status'] = 'failed';
            $ch['note'] = 'Stopped: '.mb_substr($e->getMessage(), 0, 200);
            $ch['finished_at'] = time();
            foreach ($ch['skus'] ?? [] as $k => $s) {
                if (! in_array($s['status'], ['success', 'failed'], true)) {
                    $ch['skus'][$k]['status'] = 'failed';
                    $ch['skus'][$k]['message'] = 'Run stopped before this SKU finished';
                }
            }
            unset($ch);
        }
        $this->advance($run, $this->step);
    }

    /**
     * @param  array<string, mixed>  $run
     */
    private function prepare(array $run, MarketplaceListingQtyMatchService $match): void
    {
        foreach ($run['channels'] as $i => $ch) {
            if (MapIssuesPushRun::cancelRequested($this->runId)) {
                $this->finish($run, 'cancelled');

                return;
            }
            $run['channels'][$i]['status'] = 'loading';
            MapIssuesPushRun::save($run);

            try {
                Cache::forget(MarketplaceListingQtyMatchService::CACHE_PREFIX.$ch['mm']);
                $skus = array_values(array_unique(array_map('strval', $match->activeMismatchSkus((string) $ch['mm'], false))));
            } catch (\Throwable $e) {
                Log::warning('RunMapIssuesPushJob: SKU list failed', ['channel' => $ch['mm'], 'error' => $e->getMessage()]);
                $run['channels'][$i]['status'] = 'failed';
                $run['channels'][$i]['note'] = 'Could not load SKUs: '.mb_substr($e->getMessage(), 0, 160);
                $run['channels'][$i]['skus'] = [];
                MapIssuesPushRun::save($run);

                continue;
            }

            $run['channels'][$i]['skus'] = array_map(static fn ($s) => ['sku' => $s, 'status' => 'waiting', 'message' => ''], $skus);
            if ($skus === []) {
                $run['channels'][$i]['status'] = 'empty';
                $run['channels'][$i]['note'] = 'Nothing mismatched any more';
                $run['channels'][$i]['finished_at'] = time();
                MappingChannelCounts::rememberMmChannelCount((string) $ch['mm'], 0);
            } else {
                $run['channels'][$i]['status'] = 'waiting';
                $run['channels'][$i]['expected'] = count($skus);
            }
            MapIssuesPushRun::save($run);
        }

        $run['status'] = 'running';
        MapIssuesPushRun::save($run);

        $first = MapIssuesPushRun::nextIndex($run, -1);
        if ($first === null) {
            $this->finish($run, 'done');

            return;
        }
        static::dispatchStep($run, $first);
    }

    /**
     * @param  array<string, mixed>  $run
     */
    private function pushChannel(array $run, int $i, MarketplaceMismatchInventoryPass $pass, MarketplaceListingQtyMatchService $match): void
    {
        $ch = $run['channels'][$i] ?? null;
        if ($ch === null) {
            $this->finish($run, 'done');

            return;
        }
        $mm = (string) $ch['mm'];
        $started = time();

        $run['channels'][$i]['status'] = 'running';
        $run['channels'][$i]['started_at'] = $started;
        MapIssuesPushRun::save($run);

        $skus = array_map(static fn ($s) => (string) $s['sku'], $ch['skus'] ?? []);
        $index = array_flip($skus);
        $verified = MarketplaceQtyReadBack::supports($mm);
        $chunk = max(1, (int) (PushMissingMappingInventory::CHANNEL_CHUNK[$mm] ?? 25));

        $mark = function (array $list, string $status, string $message = '') use (&$run, $i, $index): void {
            foreach ($list as $sku) {
                $k = $index[$sku] ?? null;
                if ($k !== null) {
                    $run['channels'][$i]['skus'][$k]['status'] = $status;
                    $run['channels'][$i]['skus'][$k]['message'] = $message;
                }
            }
            MapIssuesPushRun::save($run);
        };

        $still = $skus;
        $cancelled = false;
        $messages = [];

        // The local marketplace qty can be a stale report: ask first, so SKUs it already matches are not pushed again.
        try {
            if ($verified) {
                $pass->readBack($mm, $still);
            }
            $left = $match->stillMismatched($mm, $still);
            $ok = array_values(array_diff($still, $left));
            if ($ok !== []) {
                $mark($ok, 'success', 'Already matched on the marketplace');
            }
            $still = $left;
        } catch (\Throwable $e) {
            Log::warning('RunMapIssuesPushJob: pre-check failed', ['channel' => $mm, 'error' => $e->getMessage()]);
        }

        for ($round = 0; $round < self::MAX_ROUNDS && $still !== [] && (time() - $started) < self::BUDGET_SECONDS; $round++) {
            $before = count($still);
            foreach (array_chunk($still, $chunk) as $batch) {
                if (MapIssuesPushRun::cancelRequested($this->runId)) {
                    $cancelled = true;
                    break 2;
                }
                if ((time() - $started) >= self::BUDGET_SECONDS) {
                    break;
                }
                $mark($batch, 'sending', $round > 0 ? 'Retrying (attempt '.($round + 1).')' : '');
                try {
                    $result = $pass->pushSkus($mm, $batch);
                    $note = trim((string) ($result['message'] ?? ''));
                    if ($note !== '' && ((int) ($result['failed'] ?? 0) > 0 || (int) ($result['updated'] ?? 0) === 0 || (int) ($result['skipped'] ?? 0) > 0)) {
                        foreach ($batch as $sku) {
                            $messages[$sku] = mb_substr($note, 0, 220);
                        }
                    }
                    if (! empty($result['rate_limited'])) {
                        sleep(30);
                    }
                } catch (\Throwable $e) {
                    foreach ($batch as $sku) {
                        $messages[$sku] = mb_substr($e->getMessage(), 0, 220);
                    }
                    Log::warning('RunMapIssuesPushJob: batch failed', ['channel' => $mm, 'skus' => $batch, 'error' => $e->getMessage()]);
                }
                $mark($batch, 'verifying');
            }

            if ($verified) {
                // Marketplaces apply inventory updates a little later.
                sleep(5);
                try {
                    $pass->readBack($mm, $still);
                } catch (\Throwable $e) {
                    // the qty check below still uses what we have
                }
            }
            try {
                $left = $match->stillMismatched($mm, $still);
            } catch (\Throwable $e) {
                $left = $still;
            }
            $fixed = array_values(array_diff($still, $left));
            if ($fixed !== []) {
                $mark($fixed, 'success', 'Qty matches Shopify');
            }
            $still = $left;
            if (count($still) >= $before) {
                break;
            }
            if ($still !== [] && (time() - $started) < self::BUDGET_SECONDS) {
                sleep(8);
            }
        }

        if ($cancelled) {
            foreach ($still as $sku) {
                $k = $index[$sku] ?? null;
                if ($k !== null) {
                    $run['channels'][$i]['skus'][$k]['status'] = 'cancelled';
                    $run['channels'][$i]['skus'][$k]['message'] = 'Cancelled';
                }
            }
            $run['channels'][$i]['status'] = 'cancelled';
        } else {
            foreach ($still as $sku) {
                $k = $index[$sku] ?? null;
                if ($k !== null) {
                    $run['channels'][$i]['skus'][$k]['status'] = 'failed';
                    $run['channels'][$i]['skus'][$k]['message'] = $messages[$sku]
                        ?? ($verified ? 'Marketplace still shows a different qty (it may apply it later)' : 'Qty still differs after the push');
                }
            }
            $run['channels'][$i]['status'] = $still === [] ? 'done' : 'failed';
        }

        $run['channels'][$i]['fixed'] = count($skus) - count($still);
        $run['channels'][$i]['failed'] = count($still);
        $run['channels'][$i]['finished_at'] = time();

        try {
            MappingChannelCounts::rememberMmChannelCount($mm, count($still));
            if ($mm === 'ebay3') {
                Cache::forget('mm_ebay3_map_issues_active_v1');
            }
        } catch (\Throwable $e) {
            // counts catch up on the 5-minute refresh
        }

        MapIssuesPushRun::save($run);

        if ($cancelled) {
            $this->finish($run, 'cancelled');

            return;
        }
        $this->advance($run, $i);
    }

    /**
     * @param  array<string, mixed>  $run
     */
    private function advance(array $run, int $after): void
    {
        $run = MapIssuesPushRun::get((string) $run['id']) ?? $run;
        if (MapIssuesPushRun::cancelRequested((string) $run['id'])) {
            $this->finish($run, 'cancelled');

            return;
        }
        $next = MapIssuesPushRun::nextIndex($run, $after);
        if ($next === null) {
            $this->finish($run, 'done');

            return;
        }
        static::dispatchStep($run, $next);
    }

    /**
     * @param  array<string, mixed>  $run
     */
    private function finish(array $run, string $status): void
    {
        $run = MapIssuesPushRun::get((string) $run['id']) ?? $run;
        $run['status'] = $status;
        $run['finished_at'] = time();
        if ($status === 'cancelled') {
            foreach ($run['channels'] as $i => $ch) {
                if (in_array($ch['status'], ['waiting', 'queued', 'loading'], true)) {
                    $run['channels'][$i]['status'] = 'cancelled';
                    foreach ($ch['skus'] ?? [] as $k => $s) {
                        if ($s['status'] === 'waiting') {
                            $run['channels'][$i]['skus'][$k]['status'] = 'cancelled';
                        }
                    }
                }
            }
        }
        MapIssuesPushRun::save($run);
    }
}
