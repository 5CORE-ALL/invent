<?php

namespace App\Console\Commands;

use App\Services\MarketplaceManager\MarketplaceListingQtyMatchService;
use App\Services\MarketplaceManager\MarketplaceMismatchInventoryPass;
use App\Services\MarketplaceManager\MarketplaceQtyReadBack;
use App\Support\Marketplace\MappingChannelCounts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Daily push of every /map-issues mismatch SKU to its marketplace, then one retry for SKUs
 * still off. Runs in-process (not queued) so a dead mm-* queue worker cannot stop it.
 */
class PushMissingMappingInventory extends Command
{
    public const CHANNELS = [
        'tiktok2', 'purchasingpower', 'tiktok', 'newegg', 'aliexpress', 'amazon',
        'ebay3', 'shein', 'ebay1', 'topdawg', 'ebay2', 'reverb', 'b5cb2b',
        'macy', 'bestbuy', 'temu', 'temu2', 'temu3', 'pls', 'wayfair', 'faire', 'doba', 'alibaba',
    ];

    protected $signature = 'inventory:push-missing-mapping
        {--channel=* : Only these channels (e.g. --channel=tiktok2 --channel=newegg)}
        {--chunk=25 : SKUs per push call}
        {--dry-run : List the SKUs that would be pushed}
        {--status : Show the last automatic run per channel and exit}';

    protected $description = 'Push Shopify qty for every Missing Mapping (/map-issues) SKU, then retry the ones still mismatched';

    public const LAST_RUN_CACHE_PREFIX = 'mm_push_missing_mapping_last:';

    /**
     * Same batch size as each marketplace's Push Shopify inventory button.
     * A larger batch was failing the whole call, so those SKUs stayed on /map-issues.
     *
     * @var array<string, int>
     */
    private const CHANNEL_CHUNK = [
        'tiktok' => 1,
        'tiktok2' => 1,
        'shein' => 1,
        'topdawg' => 1,
        'ebay2' => 4,
        'pls' => 5,
        'b5cb2b' => 5,
        'ebay1' => 10,
        'ebay3' => 10,
        'alibaba' => 10,
    ];

    public function handle(MarketplaceMismatchInventoryPass $pass, MarketplaceListingQtyMatchService $match): int
    {
        @set_time_limit(0);
        // Full-catalog channels (TopDawg, eBay) exceed the CLI default; a fatal here used to kill every later channel.
        @ini_set('memory_limit', '2048M');

        if ($this->option('status')) {
            return $this->printStatus();
        }

        $only = array_map(static fn ($c) => strtolower(trim((string) $c)), (array) $this->option('channel'));
        $channels = $only !== [] ? array_values(array_intersect(self::CHANNELS, $only)) : self::CHANNELS;
        $chunk = max(1, (int) $this->option('chunk'));
        $dryRun = (bool) $this->option('dry-run');

        $totals = ['skus' => 0, 'fixed' => 0, 'still' => 0];
        $summary = [];

        foreach ($channels as $channel) {
            try {
                $row = $this->pushChannel($pass, $match, $channel, $chunk, $dryRun);
            } catch (\Throwable $e) {
                $row = ['channel' => $channel, 'skus' => 0, 'fixed' => 0, 'still' => [], 'note' => 'Error: '.$e->getMessage(), 'verified' => false, 'already_ok' => 0];
                Log::error('inventory:push-missing-mapping channel failed', ['channel' => $channel, 'error' => $e->getMessage()]);
            }
            $summary[] = $row;
            if (! $dryRun) {
                Cache::put(self::LAST_RUN_CACHE_PREFIX.$channel, [
                    'at' => now()->toDateTimeString(),
                    'skus' => $row['skus'],
                    'fixed' => $row['fixed'],
                    'still' => count($row['still']),
                    'still_sample' => array_slice($row['still'], 0, 10),
                    'note' => $row['note'],
                    'verified' => $row['verified'],
                    'already_ok' => $row['already_ok'],
                ], now()->addDays(14));
            }
            $totals['skus'] += $row['skus'];
            $totals['fixed'] += $row['fixed'];
            $totals['still'] += count($row['still']);

            $line = sprintf('%-16s %4d mismatched, %4d fixed, %4d still off', $channel, $row['skus'], $row['fixed'], count($row['still']));
            $line .= $row['verified'] ? ' (read back from marketplace' : ' (unverified: no per-SKU read';
            if ($row['already_ok'] > 0) {
                $line .= sprintf(', %d already matched on the marketplace', $row['already_ok']);
            }
            $line .= ')';
            if ($row['note'] !== '') {
                $line .= ' — '.$row['note'];
            }
            $this->line($line);
            if ($row['still'] !== []) {
                $this->line('    still off: '.implode(', ', array_slice($row['still'], 0, 30)).(count($row['still']) > 30 ? ' …' : ''));
            }
        }

        $this->info(sprintf('Done: %d mismatched SKU(s), %d fixed, %d still off.', $totals['skus'], $totals['fixed'], $totals['still']));
        Log::info('inventory:push-missing-mapping finished', ['totals' => $totals, 'channels' => $summary, 'dry_run' => $dryRun]);

        return self::SUCCESS;
    }

    /**
     * @return array{channel: string, skus: int, fixed: int, still: list<string>, note: string, verified: bool, already_ok: int}
     */
    private function pushChannel(
        MarketplaceMismatchInventoryPass $pass,
        MarketplaceListingQtyMatchService $match,
        string $channel,
        int $chunk,
        bool $dryRun
    ): array {
        $verified = MarketplaceQtyReadBack::supports($channel);
        $row = ['channel' => $channel, 'skus' => 0, 'fixed' => 0, 'still' => [], 'note' => '', 'verified' => $verified, 'already_ok' => 0];
        if (! MarketplaceMismatchInventoryPass::syncEnabled($channel)) {
            $row['note'] = 'channel sync toggle is off; pushing the Missing Mapping list anyway';
        }

        $chunk = min($chunk, self::CHANNEL_CHUNK[$channel] ?? $chunk);
        $started = time();
        $budgetSeconds = 1500;

        Cache::forget(MarketplaceListingQtyMatchService::CACHE_PREFIX.$channel);
        $counted = true;
        try {
            $skus = $match->activeMismatchSkus($channel, false);
        } catch (\Throwable $e) {
            $skus = [];
            $counted = false;
            Log::warning('inventory:push-missing-mapping count failed', ['channel' => $channel, 'error' => $e->getMessage()]);
        }
        $row['skus'] = count($skus);
        if ($skus === []) {
            // Nothing left to push: write 0 now so /map-issues and the sidebar do not keep an older,
            // higher number until the next full rebuild (Shein showed 37 while its listings tab showed 2).
            if ($counted && ! $dryRun) {
                MappingChannelCounts::rememberMmChannelCount($channel, 0);
            }

            return $row;
        }
        if ($dryRun) {
            $row['still'] = $skus;
            $row['note'] = trim($row['note'].' dry run');

            return $row;
        }

        $errors = [];
        $still = $skus;
        // The local marketplace qty may be a stale report or an earlier push target.
        // Ask the marketplace first so SKUs it already matches are not pushed again.
        if ($verified) {
            $pass->readBack($channel, $still);
            $still = $match->stillMismatched($channel, $still);
            $row['already_ok'] = max(0, count($skus) - count($still));
        }
        $round = 0;
        while ($still !== [] && $round < 4 && (time() - $started) < $budgetSeconds) {
            $before = count($still);
            $this->pushInChunks($pass, $channel, $still, $chunk, $errors);
            if ($verified) {
                // Marketplaces apply inventory updates asynchronously; give them a moment before reading.
                sleep(5);
                $pass->readBack($channel, $still);
            }
            $still = $match->stillMismatched($channel, $still);
            $round++;
            if (count($still) >= $before) {
                break;
            }
            if ($still !== [] && (time() - $started) < $budgetSeconds) {
                sleep(8);
            }
        }

        $row['still'] = array_values($still);
        $row['fixed'] = max(0, $row['skus'] - count($still) - $row['already_ok']);
        MappingChannelCounts::rememberMmChannelCount($channel, count($still));
        if ($still !== [] && $errors !== []) {
            $extra = 'push errors: '.mb_substr(implode(' | ', array_slice(array_unique($errors), 0, 3)), 0, 500);
            $row['note'] = trim($row['note'].' '.$extra);
        }
        if ($still !== [] && $verified && $errors === []) {
            $row['note'] = trim($row['note'].' marketplace has not applied the new qty yet; next run re-reads before pushing');
        }

        return $row;
    }

    /**
     * @param  list<string>  $skus
     * @param  list<string>  $errors
     */
    private function pushInChunks(MarketplaceMismatchInventoryPass $pass, string $channel, array $skus, int $chunk, array &$errors): void
    {
        foreach (array_chunk($skus, $chunk) as $batch) {
            try {
                $result = $pass->pushSkus($channel, $batch);
                if (! empty($result['rate_limited'])) {
                    sleep(30);
                }
                if ((int) ($result['failed'] ?? 0) > 0 && trim((string) ($result['message'] ?? '')) !== '') {
                    $errors[] = trim((string) $result['message']);
                }
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
                Log::warning('inventory:push-missing-mapping batch failed', [
                    'channel' => $channel,
                    'skus' => $batch,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    private function printStatus(): int
    {
        $rows = [];
        foreach (self::CHANNELS as $channel) {
            $last = Cache::get(self::LAST_RUN_CACHE_PREFIX.$channel);
            $verified = MarketplaceQtyReadBack::supports($channel) ? 'read back' : 'unverified';
            $rows[] = is_array($last)
                ? [$channel, $last['at'], $last['skus'], $last['fixed'], $last['still'], $verified, mb_substr((string) $last['note'], 0, 90)]
                : [$channel, 'never (or not since this version)', '', '', '', $verified, MarketplaceMismatchInventoryPass::syncEnabled($channel) ? '' : 'sync off in channel settings'];
        }
        $this->table(['channel', 'last run', 'mismatched', 'fixed', 'still off', 'marketplace qty', 'note'], $rows);

        return self::SUCCESS;
    }
}
