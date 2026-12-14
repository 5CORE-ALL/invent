<?php

namespace App\Services\MarketplaceManager;

use App\Console\Commands\PushMissingMappingInventory;
use App\Support\Marketplace\MappingChannelCounts;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Does the work of one /map-issues "Push Shopify inventory" run, one marketplace at a time.
 * Progress is written to MapIssuesPushRun after every step so the modal can show it live.
 */
final class MapIssuesPushRunner
{
    private const BUDGET_SECONDS = 1500;

    private const MAX_ROUNDS = 3;

    /** @var array<string, mixed> */
    private array $run = [];

    public function __construct(
        private readonly MarketplaceMismatchInventoryPass $pass,
        private readonly MarketplaceListingQtyMatchService $match,
    ) {
    }

    public function run(string $runId): void
    {
        $run = MapIssuesPushRun::get($runId);
        if ($run === null || ! MapIssuesPushRun::claimable($run)) {
            return;
        }
        $this->run = $run;
        $this->run['status'] = 'running';
        $this->run['started_at'] = $this->run['started_at'] ?? time();
        $this->save();

        try {
            foreach (array_keys($this->run['channels']) as $i) {
                if (MapIssuesPushRun::cancelRequested($runId)) {
                    $this->finish('cancelled');

                    return;
                }
                if (! in_array($this->run['channels'][$i]['status'], ['waiting', 'loading', 'running'], true)) {
                    continue; // finished before (this run is being resumed)
                }
                $this->pushChannel((int) $i);
                if (MapIssuesPushRun::cancelRequested($runId)) {
                    $this->finish('cancelled');

                    return;
                }
            }
            $this->finish('done');
        } catch (\Throwable $e) {
            Log::error('MapIssuesPushRunner failed', ['run' => $runId, 'error' => $e->getMessage()]);
            $this->finish('failed');
        }
    }

    private function save(): void
    {
        MapIssuesPushRun::save($this->run);
    }

    /**
     * @param  list<string>  $skus
     */
    private function now(int $i, string $phase, array $skus = []): void
    {
        $ch = $this->run['channels'][$i];
        $this->run['now'] = [
            'slug' => $ch['slug'],
            'label' => $ch['label'],
            'phase' => $phase,
            'skus' => array_slice($skus, 0, 12),
            'sku_total' => count($skus),
            'at' => time(),
        ];
        $this->save();
    }

    private function finish(string $status): void
    {
        $this->run['status'] = $status;
        $this->run['finished_at'] = time();
        $this->run['now'] = null;
        if ($status === 'cancelled') {
            foreach ($this->run['channels'] as $i => $ch) {
                if (in_array($ch['status'], ['waiting', 'loading', 'running'], true)) {
                    $this->run['channels'][$i]['status'] = 'cancelled';
                    foreach ($ch['skus'] ?? [] as $k => $s) {
                        if (in_array($s['status'], ['waiting', 'sending', 'verifying'], true)) {
                            $this->run['channels'][$i]['skus'][$k]['status'] = 'cancelled';
                            $this->run['channels'][$i]['skus'][$k]['message'] = 'Cancelled';
                        }
                    }
                }
            }
        }
        $this->save();
    }

    private function pushChannel(int $i): void
    {
        $ch = $this->run['channels'][$i];
        $mm = (string) $ch['mm'];
        $started = time();

        // 1) which SKUs does this channel count right now
        if (! is_array($ch['skus'] ?? null)) {
            $this->run['channels'][$i]['status'] = 'loading';
            $this->now($i, 'loading');
            try {
                Cache::forget(MarketplaceListingQtyMatchService::CACHE_PREFIX.$mm);
                $list = array_values(array_unique(array_map('strval', $this->match->activeMismatchSkus($mm, false))));
            } catch (\Throwable $e) {
                Log::warning('MapIssuesPushRunner: SKU list failed', ['channel' => $mm, 'error' => $e->getMessage()]);
                $this->run['channels'][$i]['status'] = 'failed';
                $this->run['channels'][$i]['note'] = 'Could not load SKUs: '.mb_substr($e->getMessage(), 0, 160);
                $this->run['channels'][$i]['skus'] = [];
                $this->run['channels'][$i]['finished_at'] = time();
                $this->save();

                return;
            }
            $this->run['channels'][$i]['skus'] = array_map(static fn ($s) => ['sku' => $s, 'status' => 'waiting', 'message' => ''], $list);
            if ($list === []) {
                $this->run['channels'][$i]['status'] = 'empty';
                $this->run['channels'][$i]['note'] = 'Nothing mismatched any more';
                $this->run['channels'][$i]['finished_at'] = time();
                try {
                    MappingChannelCounts::rememberMmChannelCount($mm, 0);
                } catch (\Throwable $e) {
                    // counts catch up on the 5-minute refresh
                }
                $this->save();

                return;
            }
            $this->run['channels'][$i]['expected'] = count($list);
        }

        $this->run['channels'][$i]['status'] = 'running';
        $this->run['channels'][$i]['started_at'] = $this->run['channels'][$i]['started_at'] ?? $started;
        $this->save();

        $all = array_map(static fn ($s) => (string) $s['sku'], $this->run['channels'][$i]['skus']);
        $index = array_flip($all);
        // a resumed run keeps the SKUs it already finished
        $still = array_values(array_filter($all, fn ($sku) => ! in_array($this->run['channels'][$i]['skus'][$index[$sku]]['status'], ['success'], true)));
        $verified = MarketplaceQtyReadBack::supports($mm);
        $chunk = max(1, (int) (PushMissingMappingInventory::CHANNEL_CHUNK[$mm] ?? 25));
        $messages = [];
        $cancelled = false;

        // 2) the marketplace's own qty first: SKUs it already matches are not pushed again
        try {
            $this->now($i, 'checking', $still);
            if ($verified) {
                $this->pass->readBack($mm, $still);
            }
            $left = $this->match->stillMismatched($mm, $still);
            $ok = array_values(array_diff($still, $left));
            $this->mark($i, $index, $ok, 'success', 'Already matched on the marketplace');
            $still = $left;
        } catch (\Throwable $e) {
            Log::warning('MapIssuesPushRunner: pre-check failed', ['channel' => $mm, 'error' => $e->getMessage()]);
        }

        // 3) push, read back, retry what is still off
        for ($round = 0; $round < self::MAX_ROUNDS && $still !== [] && (time() - $started) < self::BUDGET_SECONDS; $round++) {
            $before = count($still);
            foreach (array_chunk($still, $chunk) as $batch) {
                if (MapIssuesPushRun::cancelRequested((string) $this->run['id'])) {
                    $cancelled = true;
                    break 2;
                }
                if ((time() - $started) >= self::BUDGET_SECONDS) {
                    break;
                }
                $this->mark($i, $index, $batch, 'sending', $round > 0 ? 'Retrying (attempt '.($round + 1).')' : '');
                $this->now($i, 'sending', $batch);
                try {
                    $result = $this->pass->pushSkus($mm, $batch);
                    $note = trim((string) ($result['message'] ?? ''));
                    if ($note !== '' && ((int) ($result['failed'] ?? 0) > 0 || (int) ($result['updated'] ?? 0) === 0 || (int) ($result['skipped'] ?? 0) > 0)) {
                        foreach ($batch as $sku) {
                            $messages[$sku] = mb_substr($note, 0, 220);
                        }
                    }
                    if (! empty($result['rate_limited'])) {
                        $this->now($i, 'waiting', $batch);
                        sleep(30);
                    }
                } catch (\Throwable $e) {
                    foreach ($batch as $sku) {
                        $messages[$sku] = mb_substr($e->getMessage(), 0, 220);
                    }
                    Log::warning('MapIssuesPushRunner: batch failed', ['channel' => $mm, 'skus' => $batch, 'error' => $e->getMessage()]);
                }
                $this->mark($i, $index, $batch, 'verifying');
            }

            $this->now($i, 'verifying', $still);
            if ($verified) {
                sleep(5); // marketplaces apply inventory updates a little later
                try {
                    $this->pass->readBack($mm, $still);
                } catch (\Throwable $e) {
                    // the qty check below still uses what we have
                }
            }
            try {
                $left = $this->match->stillMismatched($mm, $still);
            } catch (\Throwable $e) {
                $left = $still;
            }
            $this->mark($i, $index, array_values(array_diff($still, $left)), 'success', 'Qty matches Shopify');
            $still = $left;
            if ($cancelled || count($still) >= $before) {
                break;
            }
            if ($still !== [] && (time() - $started) < self::BUDGET_SECONDS) {
                $this->now($i, 'waiting', $still);
                sleep(8);
            }
        }

        foreach ($still as $sku) {
            $k = $index[$sku] ?? null;
            if ($k === null) {
                continue;
            }
            if ($cancelled) {
                $this->run['channels'][$i]['skus'][$k]['status'] = 'cancelled';
                $this->run['channels'][$i]['skus'][$k]['message'] = 'Cancelled';
            } else {
                $this->run['channels'][$i]['skus'][$k]['status'] = 'failed';
                $this->run['channels'][$i]['skus'][$k]['message'] = $messages[$sku]
                    ?? ($verified ? 'Marketplace still shows a different qty (it may apply it later)' : 'Qty still differs after the push');
            }
        }

        $this->run['channels'][$i]['status'] = $cancelled ? 'cancelled' : ($still === [] ? 'done' : 'failed');
        $this->run['channels'][$i]['fixed'] = count($all) - count($still);
        $this->run['channels'][$i]['failed'] = count($still);
        $this->run['channels'][$i]['finished_at'] = time();

        try {
            MappingChannelCounts::rememberMmChannelCount($mm, count($still));
            if ($mm === 'ebay3') {
                Cache::forget('mm_ebay3_map_issues_active_v1');
            }
        } catch (\Throwable $e) {
            // counts catch up on the 5-minute refresh
        }
        $this->save();
    }

    /**
     * @param  array<string, int>  $index
     * @param  list<string>  $skus
     */
    private function mark(int $i, array $index, array $skus, string $status, string $message = ''): void
    {
        if ($skus === []) {
            return;
        }
        foreach ($skus as $sku) {
            $k = $index[$sku] ?? null;
            if ($k !== null) {
                $this->run['channels'][$i]['skus'][$k]['status'] = $status;
                $this->run['channels'][$i]['skus'][$k]['message'] = $message;
            }
        }
        $this->save();
    }
}
