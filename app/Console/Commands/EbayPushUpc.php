<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\Ebay1DataController;
use App\Http\Controllers\MarketPlace\Ebay2DataController;
use App\Http\Controllers\MarketPlace\Ebay3DataController;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

/**
 * Sets the UPC (CP Master, else Amazon) on every live listing that does not have it: the same as the Push UPC button
 * of /ebay1-data, /ebay2-data and /ebay3-data, for all SKUs, page closed.
 *
 * It does not use the "already sent" memory of ebay:push-all-specifics: every listing is read back from eBay and a
 * UPC is only sent when eBay's copy differs, so listings published without a UPC (eBay reports "UPC: Not provided")
 * are fixed whatever the app remembers.
 */
class EbayPushUpc extends Command
{
    protected $signature = 'ebay:push-upc
        {--account=all : 1, 2, 3 or all}
        {--sku=* : Only these SKUs}
        {--limit=0 : Stop after this many SKUs (0 = all)}
        {--batch=5 : SKUs per request}';

    protected $description = 'Set the UPC on the live eBay 1 / 2 / 3 listings that do not have it (read back from eBay first)';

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
        $limit = max(0, (int) $this->option('limit'));
        $batch = max(1, min(10, (int) $this->option('batch')));

        foreach ($accounts as $account) {
            if (! in_array($account, [1, 2, 3], true)) {
                $this->error('--account must be 1, 2, 3 or all.');

                return self::FAILURE;
            }
            $this->runAccount($account, $only, $limit, $batch);
        }

        return self::SUCCESS;
    }

    /** @param array<string, true> $only */
    private function runAccount(int $account, array $only, int $limit, int $batch): void
    {
        $controller = match ($account) {
            2 => app(Ebay2DataController::class),
            3 => app(Ebay3DataController::class),
            default => app(Ebay1DataController::class),
        };
        $this->info("== eBay {$account}: reading the page rows (all SKUs), this takes a moment...");
        $payload = $controller->rows(Request::create('/', 'GET'))->getData(true);

        $todo = [];
        $noId = 0;
        $noUpc = 0;
        foreach ((array) ($payload['data'] ?? []) as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '' || ($only !== [] && ! isset($only[strtoupper($sku)]))) {
                continue;
            }
            $itemId = trim((string) ($row['item_id'] ?? ''));
            if (! preg_match('/^\d{9,15}$/', $itemId)) {
                $noId++;

                continue;
            }
            $upc = trim((string) ($row['upc_value'] ?? ''));
            if (! preg_match('/^\d{8,14}$/', $upc)) {
                $noUpc++;

                continue;
            }
            $todo[] = ['sku' => $sku, 'item_id' => $itemId, 'specifics' => ['UPC' => $upc]];
        }
        if ($limit > 0) {
            $todo = array_slice($todo, 0, $limit);
        }
        $this->line('  to check: '.count($todo)."   no live item id: {$noId}   no valid UPC in CP Master / Amazon: {$noUpc}");
        if ($todo === []) {
            return;
        }

        $logFile = storage_path('logs/ebay-push-upc-'.$account.'.log');
        $log = function (string $line) use ($logFile): void {
            file_put_contents($logFile, '['.now()->toDateTimeString().'] '.$line.PHP_EOL, FILE_APPEND);
        };
        $log('--- '.count($todo).' SKU(s)');

        $counts = ['pushed' => 0, 'unchanged' => 0, 'failed' => 0, 'skipped' => 0];
        $blockedInRow = 0;
        $total = count($todo);
        foreach (array_chunk($todo, $batch) as $i => $items) {
            try {
                $result = $controller->pushSpecifics(Request::create('/', 'POST', ['items' => $items]))->getData(true);
                $expired = [];
                foreach ((array) ($result['results'] ?? []) as $r) {
                    if (($r['status'] ?? '') === 'failed' && preg_match('/hard expired|\b932\b|\b931\b/i', (string) ($r['message'] ?? '')) === 1) {
                        $expired[strtoupper((string) ($r['sku'] ?? ''))] = true;
                    }
                }
                if ($expired !== []) {
                    // A long run can outlive the access token: a new one is minted and those SKUs are sent again.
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
                }
            } catch (\Throwable $e) {
                $log('BATCH FAILED: '.$e->getMessage());
                $this->warn('  batch failed: '.$e->getMessage());

                continue;
            }
            foreach ((array) ($result['results'] ?? []) as $r) {
                $status = (string) ($r['status'] ?? '');
                $message = trim((string) ($r['message'] ?? ''));
                $counts[isset($counts[$status]) ? $status : 'skipped']++;
                if ($status !== 'pushed' && $status !== 'unchanged') {
                    $log(($r['sku'] ?? '?').": {$status} - {$message}");
                }
                $blocked = $status === 'failed' && preg_match('/usage limit|hard expired|call limit/i', $message) === 1;
                $blockedInRow = $blocked ? $blockedInRow + 1 : 0;
            }
            $this->line('  '.min($total, ($i + 1) * $batch)."/{$total}  UPC sent {$counts['pushed']}, already on eBay {$counts['unchanged']}, failed {$counts['failed']}, skipped {$counts['skipped']}");
            if ($blockedInRow >= 5) {
                $log('STOPPED: eBay keeps refusing the account (call limit or token).');
                $this->error("  Stopped: eBay {$account} refuses every call (daily call limit or token). Run again later.");

                return;
            }
        }
        $this->info("== eBay {$account} done: UPC sent {$counts['pushed']}, already on eBay {$counts['unchanged']}, failed {$counts['failed']}, skipped {$counts['skipped']}.");
        $this->line("  failures: {$logFile}");
    }
}
