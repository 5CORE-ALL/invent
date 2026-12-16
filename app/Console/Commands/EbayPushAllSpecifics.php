<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\Ebay1DataController;
use App\Http\Controllers\MarketPlace\Ebay2DataController;
use App\Http\Controllers\MarketPlace\Ebay3DataController;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Pushes the item specifics shown on /ebay1-data, /ebay2-data and /ebay3-data to the live eBay listings of every
 * SKU (the same as the blue Push button of the "All" tab, without the browser). Blank values are never sent and
 * values already on eBay are left alone by the push itself.
 *
 * It remembers what it sent for every SKU (a fingerprint of the filled values), so a later run only sends the SKUs
 * that are new or whose values changed. That is what the scheduled run (--respect-switch) does: it keeps the live
 * listings in step with the page while the page's Auto Push switch is ON, page closed.
 */
class EbayPushAllSpecifics extends Command
{
    protected $signature = 'ebay:push-all-specifics
        {--account=all : 1, 2, 3 or all}
        {--sku=* : Only these SKUs}
        {--limit=0 : Stop after this many SKUs (0 = all)}
        {--dry-run : Only count what would be sent}
        {--fresh : Forget what was sent before and send every SKU again}
        {--retry-failed : Also send the SKUs whose last push failed now (otherwise they wait 12 hours)}
        {--respect-switch : Scheduled mode: an account whose page has Auto Push OFF is skipped}
        {--batch=5 : SKUs per request}';

    protected $description = 'Push the item specifics of every listed SKU (new or changed since the last run) to the live eBay 1 / 2 / 3 listings';

    /** A SKU that failed is tried again after this many hours (with the same values). */
    private const RETRY_FAILED_HOURS = 12;

    public function handle(): int
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '1024M');

        $which = strtolower(trim((string) $this->option('account')));
        $accounts = $which === 'all' ? [1, 2, 3] : [(int) $which];
        $only = [];
        foreach ((array) $this->option('sku') as $chunk) {
            foreach (explode(',', (string) $chunk) as $s) {
                if (trim($s) !== '') {
                    $only[strtoupper(trim($s))] = true;
                }
            }
        }
        $dry = (bool) $this->option('dry-run');
        $limit = max(0, (int) $this->option('limit'));
        $batch = max(1, min(10, (int) $this->option('batch')));

        foreach ($accounts as $account) {
            if (! in_array($account, [1, 2, 3], true)) {
                $this->error('--account must be 1, 2, 3 or all.');

                return self::FAILURE;
            }
            if ($this->option('respect-switch') && ! $this->autoPushOn($account)) {
                $this->line("eBay {$account}: Auto Push is OFF on its Data page, nothing pushed.");

                continue;
            }
            $this->runAccount($account, $only, $dry, $limit, $batch);
        }

        return self::SUCCESS;
    }

    /** The Auto Push switch of /ebayN-data (table ebayN_settings, key auto_push). */
    private function autoPushOn(int $account): bool
    {
        $table = 'ebay'.$account.'_settings';
        try {
            return Schema::hasTable($table)
                && (string) DB::table($table)->where('key', 'auto_push')->value('value') === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    /** @param array<string, true> $only */
    private function runAccount(int $account, array $only, bool $dry, int $limit, int $batch): void
    {
        $controller = match ($account) {
            2 => app(Ebay2DataController::class),
            3 => app(Ebay3DataController::class),
            default => app(Ebay1DataController::class),
        };
        $label = 'eBay '.$account;
        $this->info("== {$label}: reading the page rows (all SKUs), this takes a moment...");
        $payload = $controller->rows(Request::create('/', 'GET'))->getData(true);

        $stateFile = storage_path('app/ebay_push_specifics_'.$account.'.json');
        $logFile = storage_path('logs/ebay-push-specifics-'.$account.'.log');
        if ($this->option('fresh') && is_file($stateFile)) {
            File::delete($stateFile);
        }
        $state = is_file($stateFile) ? (array) json_decode((string) file_get_contents($stateFile), true) : [];

        $todo = [];
        $noId = 0;
        $noValues = 0;
        $already = 0;
        $retryAfter = $this->option('retry-failed')
            ? now()->addMinute()->getTimestamp()
            : now()->subHours(self::RETRY_FAILED_HOURS)->getTimestamp();
        foreach ((array) ($payload['data'] ?? []) as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '' || ($only !== [] && ! isset($only[strtoupper($sku)]))) {
                continue;
            }
            if (! preg_match('/^\d{9,15}$/', trim((string) ($row['item_id'] ?? '')))) {
                $noId++;

                continue;
            }
            $specifics = [];
            foreach ((array) ($row['specifics'] ?? []) as $name => $value) {
                $value = is_scalar($value) ? trim((string) $value) : '';
                if ($value !== '') {
                    $specifics[(string) $name] = $value;
                }
            }
            if ($specifics === []) {
                $noValues++;

                continue;
            }
            ksort($specifics);
            $itemId = trim((string) $row['item_id']);
            // The item id is part of the fingerprint: a relisted SKU (new item id) is pushed again.
            $hash = md5(json_encode([$itemId, $specifics], JSON_UNESCAPED_UNICODE));
            $known = $state[strtoupper($sku)] ?? null;
            if (is_array($known) && ($known['h'] ?? '') === $hash
                && (! empty($known['ok']) || (int) ($known['at'] ?? 0) > $retryAfter)) {
                $already++;

                continue;
            }
            $todo[] = ['sku' => $sku, 'item_id' => $itemId, 'specifics' => $specifics, 'hash' => $hash];
        }
        if ($limit > 0) {
            $todo = array_slice($todo, 0, $limit);
        }

        $this->line('  to push: '.count($todo)."   unchanged since the last run: {$already}   no live item id: {$noId}   nothing filled: {$noValues}");
        if ($dry || $todo === []) {
            return;
        }

        $pushed = 0;
        $unchanged = 0;
        $skipped = 0;
        $failed = 0;
        $refused = 0;
        $badBatches = 0;
        $blockedInRow = 0;
        $total = count($todo);
        $log = function (string $line) use ($logFile): void {
            file_put_contents($logFile, '['.now()->toDateTimeString().'] '.$line.PHP_EOL, FILE_APPEND);
        };
        $log("--- {$total} SKU(s) to push");

        foreach (array_chunk($todo, $batch) as $i => $chunk) {
            $hashes = [];
            foreach ($chunk as $entry) {
                $hashes[strtoupper($entry['sku'])] = $entry['hash'];
            }
            $items = array_map(static fn (array $e): array => [
                'sku' => $e['sku'], 'item_id' => $e['item_id'], 'specifics' => $e['specifics'],
            ], $chunk);
            try {
                $result = $controller->pushSpecifics(Request::create('/', 'POST', ['items' => $items]))->getData(true);
                $badBatches = 0;
                // A long run can outlive the access token ("Auth token is hard expired", 932): drop it so a new one is
                // minted from the refresh token, then send the SKUs it rejected once more.
                $expired = [];
                foreach ((array) ($result['results'] ?? []) as $r) {
                    if (($r['status'] ?? '') === 'failed' && preg_match('/hard expired|\b932\b|\b931\b/i', (string) ($r['message'] ?? '')) === 1) {
                        $expired[strtoupper((string) ($r['sku'] ?? ''))] = true;
                    }
                }
                if ($expired !== []) {
                    try {
                        $cfg = (fn () => $this->cfg())->call($controller);
                        app($cfg['service'])->forgetBearerToken();
                        $again = array_values(array_filter($items, static fn (array $e): bool => isset($expired[strtoupper($e['sku'])])));
                        $second = $controller->pushSpecifics(Request::create('/', 'POST', ['items' => $again]))->getData(true);
                        $byDone = [];
                        foreach ((array) ($second['results'] ?? []) as $r) {
                            $byDone[strtoupper((string) ($r['sku'] ?? ''))] = $r;
                        }
                        $merged = [];
                        foreach ((array) ($result['results'] ?? []) as $r) {
                            $merged[] = $byDone[strtoupper((string) ($r['sku'] ?? ''))] ?? $r;
                        }
                        $result['results'] = $merged;
                        $log('token expired mid-run: new token requested, '.count($again).' SKU(s) sent again');
                    } catch (\Throwable $e) {
                        $log('could not renew the token: '.$e->getMessage());
                    }
                }
            } catch (\Throwable $e) {
                $log('BATCH FAILED: '.$e->getMessage());
                $this->warn('  batch failed: '.$e->getMessage());
                if (++$badBatches >= 5) {
                    $this->error('  Stopped: 5 batches in a row failed. Run the same command again to continue.');

                    return;
                }

                continue;
            }
            foreach ((array) ($result['results'] ?? []) as $r) {
                $sku = (string) ($r['sku'] ?? '');
                $status = (string) ($r['status'] ?? '');
                $message = trim((string) ($r['message'] ?? ''));
                $ok = in_array($status, ['pushed', 'unchanged'], true);
                if ($status === 'pushed') {
                    $pushed++;
                } elseif ($status === 'unchanged') {
                    $unchanged++;
                } elseif ($status === 'failed') {
                    $failed++;
                } else {
                    $skipped++;
                }
                // eBay's daily call limit / an expired token is not about this SKU: it is not remembered as a failure,
                // so the next run tries the SKU again, and the run stops when it keeps happening.
                $blocked = ! $ok && preg_match('/usage limit|hard expired|invalid.{0,10}token|call limit/i', $message) === 1;
                if ($blocked) {
                    $blockedInRow++;
                } else {
                    $blockedInRow = 0;
                    if (isset($hashes[strtoupper($sku)])) {
                        $state[strtoupper($sku)] = ['h' => $hashes[strtoupper($sku)], 'ok' => $ok, 'at' => now()->getTimestamp()];
                    }
                }
                if (! $ok) {
                    $log("{$sku}: {$status} - {$message}");
                }
                foreach ((array) ($r['rejected'] ?? []) as $why) {
                    $refused++;
                    $log("{$sku}: eBay refused {$why}");
                }
            }
            file_put_contents($stateFile, json_encode($state));
            $count = min($total, ($i + 1) * $batch);
            $this->line("  {$count}/{$total}  pushed {$pushed}, unchanged {$unchanged}, skipped {$skipped}, failed {$failed}, refused fields {$refused}");
            if ($blockedInRow >= 5) {
                $log('STOPPED: eBay keeps refusing the account (call limit reached or token expired).');
                $this->error("  Stopped: eBay {$account} refuses every call (daily call limit reached or the token expired, see the log). Nothing was marked as failed; run again later.");

                return;
            }
        }

        $this->info("== {$label} done: pushed {$pushed}, unchanged {$unchanged}, skipped {$skipped}, failed {$failed}, values eBay refused {$refused}.");
        $this->line("  details of failures / refusals: {$logFile}");
    }
}
