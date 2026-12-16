<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\Ebay1DataController;
use App\Http\Controllers\MarketPlace\Ebay2DataController;
use App\Http\Controllers\MarketPlace\Ebay3DataController;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

/**
 * Pushes the item specifics shown on /ebay1-data, /ebay2-data and /ebay3-data to the live eBay listings of every
 * SKU (the same as the blue Push button of the "All" tab, without the browser). Blank values are never sent and
 * values already on eBay are left alone by the push itself. Safe to stop and start again: SKUs that went through
 * are remembered and skipped (use --fresh to start over).
 */
class EbayPushAllSpecifics extends Command
{
    protected $signature = 'ebay:push-all-specifics
        {--account=all : 1, 2, 3 or all}
        {--sku=* : Only these SKUs}
        {--limit=0 : Stop after this many SKUs (0 = all)}
        {--dry-run : Only count what would be sent}
        {--fresh : Forget the SKUs already done and start over}
        {--batch=5 : SKUs per request}';

    protected $description = 'Push the item specifics of every listed SKU to the live eBay 1 / 2 / 3 listings';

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
            $this->runAccount($account, $only, $dry, $limit, $batch);
        }

        return self::SUCCESS;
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
        $done = is_file($stateFile) ? (array) json_decode((string) file_get_contents($stateFile), true) : [];

        $todo = [];
        $noId = 0;
        $noValues = 0;
        $already = 0;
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
            if (isset($done[strtoupper($sku)])) {
                $already++;

                continue;
            }
            $todo[] = ['sku' => $sku, 'item_id' => trim((string) $row['item_id']), 'specifics' => $specifics];
        }
        if ($limit > 0) {
            $todo = array_slice($todo, 0, $limit);
        }

        $this->line("  to push: ".count($todo)."   already done earlier: {$already}   no live item id: {$noId}   nothing filled: {$noValues}");
        if ($dry || $todo === []) {
            return;
        }

        $pushed = 0;
        $unchanged = 0;
        $skipped = 0;
        $failed = 0;
        $refused = 0;
        $badBatches = 0;
        $total = count($todo);
        $log = function (string $line) use ($logFile): void {
            file_put_contents($logFile, '['.now()->toDateTimeString().'] '.$line.PHP_EOL, FILE_APPEND);
        };
        $log("--- {$total} SKU(s) to push");

        foreach (array_chunk($todo, $batch) as $i => $chunk) {
            try {
                $result = $controller->pushSpecifics(Request::create('/', 'POST', ['items' => $chunk]))->getData(true);
                $badBatches = 0;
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
                if ($status === 'pushed') {
                    $pushed++;
                } elseif ($status === 'unchanged') {
                    $unchanged++;
                } elseif ($status === 'failed') {
                    $failed++;
                } else {
                    $skipped++;
                }
                if (in_array($status, ['pushed', 'unchanged'], true)) {
                    $done[strtoupper($sku)] = now()->toDateTimeString();
                }
                if ($status === 'failed' || $status === 'skipped') {
                    $log("{$sku}: {$status} - {$message}");
                }
                foreach ((array) ($r['rejected'] ?? []) as $why) {
                    $refused++;
                    $log("{$sku}: eBay refused {$why}");
                }
            }
            file_put_contents($stateFile, json_encode($done));
            $count = min($total, ($i + 1) * $batch);
            $this->line("  {$count}/{$total}  pushed {$pushed}, unchanged {$unchanged}, skipped {$skipped}, failed {$failed}, refused fields {$refused}");
        }

        $this->info("== {$label} done: pushed {$pushed}, unchanged {$unchanged}, skipped {$skipped}, failed {$failed}, values eBay refused {$refused}.");
        $this->line("  details of failures / refusals: {$logFile}");
    }
}
