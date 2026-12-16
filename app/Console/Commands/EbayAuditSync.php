<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\Ebay1DataController;
use App\Http\Controllers\MarketPlace\Ebay2DataController;
use App\Http\Controllers\MarketPlace\Ebay3DataController;
use App\Services\Support\EbayTradingReviseItem;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

/**
 * Read only audit (nothing is saved or pushed):
 *  1. SYNC: every item specific eBay 1 Data has filled for a SKU is also filled on eBay 2 / eBay 3 Data.
 *  2. PUSHED: every filled item specific of every listed SKU was sent to its live eBay listing (what the bulk /
 *     scheduled push remembers), and optionally --live=N checks N SKUs per account against eBay's GetItem right now.
 * The full lists are written to storage/app/ebay-audit-N.csv.
 */
class EbayAuditSync extends Command
{
    protected $signature = 'ebay:audit-sync
        {--account=all : 1 (eBay 1 against its own live listings only), 2, 3 or all (eBay 1 is always the reference)}
        {--live=0 : Also compare this many SKUs per account with the live eBay listing (GetItem)}
        {--sku=* : Only these SKUs}';

    protected $description = 'Check that eBay 1 Data item specifics are synced to eBay 2 / 3 Data and that every account\'s specifics reached its live listings';

    public function handle(): int
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '2048M');

        $which = strtolower(trim((string) $this->option('account')));
        $accounts = $which === 'all' ? [2, 3] : ($which === '1' ? [] : [(int) $which]);
        $only = [];
        foreach ((array) $this->option('sku') as $chunk) {
            foreach (explode(',', (string) $chunk) as $s) {
                if (trim($s) !== '') {
                    $only[strtoupper(trim($s))] = true;
                }
            }
        }
        $live = max(0, (int) $this->option('live'));

        $this->line('Reading eBay 1 Data rows (all SKUs), this takes a moment...');
        $main = $this->rowsBySku(app(Ebay1DataController::class));
        $this->line('  eBay 1 rows: '.count($main));

        // The scheduled push (hourly) only runs while the page's Auto Push switch is ON.
        foreach ([1, 2, 3] as $n) {
            $on = false;
            try {
                $table = 'ebay'.$n.'_settings';
                $on = \Illuminate\Support\Facades\Schema::hasTable($table)
                    && (string) \Illuminate\Support\Facades\DB::table($table)->where('key', 'auto_push')->value('value') === '1';
            } catch (\Throwable) {
            }
            $logFile = storage_path('logs/ebay-push-specifics-'.$n.'.log');
            $last = is_file($logFile) ? date('Y-m-d H:i', (int) filemtime($logFile)) : 'never';
            $this->line("Auto Push switch eBay {$n}: ".($on ? 'ON' : 'OFF (the scheduled push skips this account)').'   push log last written: '.$last);
        }

        // eBay 1 itself: is everything pushed to its live listings?
        $this->pushedReport(1, $main, $only);
        if ($live > 0) {
            $this->liveReport(1, $main, $only, $live);
        }

        foreach ($accounts as $account) {
            if (! in_array($account, [2, 3], true)) {
                $this->error('--account must be 2, 3 or all.');

                return self::FAILURE;
            }
            $controller = $account === 2 ? app(Ebay2DataController::class) : app(Ebay3DataController::class);
            $this->line('');
            $this->line("Reading eBay {$account} Data rows...");
            $rows = $this->rowsBySku($controller);
            $this->line("  eBay {$account} rows: ".count($rows));
            $this->syncReport($account, $main, $rows, $only);
            $this->pushedReport($account, $rows, $only);
            if ($live > 0) {
                $this->liveReport($account, $rows, $only, $live);
            }
        }

        return self::SUCCESS;
    }

    private function key(string $name): string
    {
        return strtolower(preg_replace('/[^a-z0-9]+/i', '', $name) ?? $name);
    }

    private function blank(string $v): bool
    {
        return in_array(strtolower(trim($v)), ['', 'does not apply', 'not applicable', '—', '-'], true);
    }

    /** @return array<string, array<string, mixed>> */
    private function rowsBySku(object $controller): array
    {
        $payload = $controller->rows(Request::create('/', 'GET'))->getData(true);
        $out = [];
        foreach ((array) ($payload['data'] ?? []) as $row) {
            $out[strtoupper(trim((string) ($row['sku'] ?? '')))] = $row;
        }

        return $out;
    }

    /**
     * @param  array<string, array<string, mixed>>  $main
     * @param  array<string, array<string, mixed>>  $rows
     * @param  array<string, true>  $only
     */
    private function syncReport(int $account, array $main, array $rows, array $only): void
    {
        $this->info("== SYNC eBay 1 -> eBay {$account}");
        $csv = [['sku', 'item specific', 'eBay 1 value', "eBay {$account} value", 'problem']];
        $both = 0;
        $only1 = 0;
        $values = 0;
        $missingColumn = 0;
        $unlisted = 0;
        $blankHere = 0;
        $different = 0;
        $same = 0;
        foreach ($main as $sku => $row1) {
            if ($only !== [] && ! isset($only[$sku])) {
                continue;
            }
            $rowN = $rows[$sku] ?? null;
            if ($rowN === null) {
                $only1++;

                continue;
            }
            $both++;
            $mine = [];
            foreach ((array) ($rowN['specifics'] ?? []) as $name => $value) {
                $mine[$this->key((string) $name)] = is_scalar($value) ? trim((string) $value) : '';
            }
            foreach ((array) ($row1['specifics'] ?? []) as $name => $value) {
                $v1 = is_scalar($value) ? trim((string) $value) : '';
                if ($this->blank($v1)) {
                    continue;
                }
                $values++;
                $k = $this->key((string) $name);
                if (! array_key_exists($k, $mine) && ! in_array((string) ($rowN['listed'] ?? ''), ['Listed', 'Created'], true)) {
                    // Not listed on this account: no live listing to push to, and its category may have no such column here.
                    $unlisted++;
                    $csv[] = [$sku, $name, $v1, '', 'column missing (SKU not listed on this account)'];
                } elseif (! array_key_exists($k, $mine)) {
                    $missingColumn++;
                    $csv[] = [$sku, $name, $v1, '', 'column missing'];
                } elseif ($this->blank($mine[$k])) {
                    $blankHere++;
                    $csv[] = [$sku, $name, $v1, $mine[$k], 'blank'];
                } elseif (strcasecmp($mine[$k], $v1) !== 0) {
                    $different++;
                    $csv[] = [$sku, $name, $v1, $mine[$k], 'own value (differs)'];
                } else {
                    $same++;
                }
            }
        }
        $this->line("  SKUs on both pages: {$both}   only on eBay 1: {$only1}");
        $this->line("  filled eBay 1 values checked: {$values}");
        $this->line("    same on eBay {$account}                  : {$same}");
        $this->line("    column MISSING on eBay {$account}        : {$missingColumn}");
        $this->line("    column missing, SKU not listed here : {$unlisted}  (nothing to push)");
        $this->line("    BLANK on eBay {$account} (not synced)    : {$blankHere}");
        $this->line("    eBay {$account} has its own other value  : {$different}  (kept on purpose, never overwritten)");
        $file = storage_path("app/ebay-audit-sync-{$account}.csv");
        $this->writeCsv($file, $csv);
        $this->line("  full list: {$file}");
        if ($missingColumn + $blankHere > 0) {
            $this->warn('  Not everything is synced; the first ones:');
            $n = 0;
            foreach ($csv as $i => $line) {
                if ($i === 0 || ! in_array($line[4], ['column missing', 'blank'], true)) {
                    continue;
                }
                $this->line('    '.$line[0].' | '.$line[1].' = '.$line[2].'  ('.$line[4].')');
                if (++$n >= 15) {
                    break;
                }
            }
        } else {
            $this->info('  Every filled eBay 1 value is on this page too.');
        }
    }

    /**
     * What the bulk / scheduled push last sent, against what the page holds now.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @param  array<string, true>  $only
     */
    private function pushedReport(int $account, array $rows, array $only): void
    {
        $this->info("== PUSHED to live eBay {$account} listings (what the app last sent)");
        $stateFile = storage_path('app/ebay_push_specifics_'.$account.'.json');
        $state = is_file($stateFile) ? (array) json_decode((string) file_get_contents($stateFile), true) : [];
        $csv = [['sku', 'item id', 'filled specifics', 'state']];
        $c = ['current' => 0, 'changed' => 0, 'never' => 0, 'failed' => 0, 'noid' => 0, 'nothing' => 0];
        foreach ($rows as $sku => $row) {
            if ($only !== [] && ! isset($only[$sku])) {
                continue;
            }
            $itemId = trim((string) ($row['item_id'] ?? ''));
            if (! preg_match('/^\d{9,15}$/', $itemId)) {
                $c['noid']++;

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
                $c['nothing']++;

                continue;
            }
            ksort($specifics);
            $hash = md5(json_encode([$itemId, $specifics], JSON_UNESCAPED_UNICODE));
            $known = $state[$sku] ?? null;
            if (! is_array($known)) {
                $c['never']++;
                $csv[] = [$sku, $itemId, count($specifics), 'never pushed by the bulk push'];
            } elseif (empty($known['ok'])) {
                $c['failed']++;
                $csv[] = [$sku, $itemId, count($specifics), 'last push failed'];
            } elseif (($known['h'] ?? '') !== $hash) {
                $c['changed']++;
                $csv[] = [$sku, $itemId, count($specifics), 'values changed since the last push'];
            } else {
                $c['current']++;
            }
        }
        $this->line("  listed SKUs with filled values, pushed and still up to date : {$c['current']}");
        $this->line("  changed since the last push (waiting)                       : {$c['changed']}");
        $this->line("  never pushed by the bulk push                               : {$c['never']}");
        $this->line("  last push failed                                            : {$c['failed']}");
        $this->line("  no live item id (nothing to push to)                        : {$c['noid']}   nothing filled: {$c['nothing']}");
        $file = storage_path("app/ebay-audit-pushed-{$account}.csv");
        $this->writeCsv($file, $csv);
        $this->line("  full list: {$file}");
        if ($c['changed'] + $c['never'] + $c['failed'] > 0) {
            $this->warn("  To send them: php artisan ebay:push-all-specifics --account={$account}");
        } else {
            $this->info('  Everything filled has been pushed.');
        }
    }

    /**
     * Compares up to $limit listed SKUs with the live listing (eBay GetItem).
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @param  array<string, true>  $only
     */
    private function liveReport(int $account, array $rows, array $only, int $limit): void
    {
        $controller = match ($account) {
            2 => app(Ebay2DataController::class),
            3 => app(Ebay3DataController::class),
            default => app(Ebay1DataController::class),
        };
        $cfg = (fn () => $this->cfg())->call($controller);
        $service = app($cfg['service']);
        $this->info("== LIVE check eBay {$account}: up to {$limit} listed SKUs against eBay now");
        // SKUs that are variations of ONE eBay listing share its item level values (MPN, Model, weight ...): the listing holds
        // a single value, so a different value there is not a miss of the app. Only a value eBay does not have at all counts.
        $perItem = [];
        foreach ($rows as $row) {
            $id = trim((string) ($row['item_id'] ?? ''));
            if ($id !== '') {
                $perItem[$id] = ($perItem[$id] ?? 0) + 1;
            }
        }
        $checked = 0;
        $clean = 0;
        $dirty = 0;
        $shared = 0;
        $errors = 0;
        $csv = [['sku', 'item id', 'item specific', 'this app', 'on eBay now', 'state']];
        $byField = [];
        foreach ($rows as $sku => $row) {
            if ($checked >= $limit) {
                break;
            }
            if ($only !== [] && ! isset($only[$sku])) {
                continue;
            }
            $itemId = trim((string) ($row['item_id'] ?? ''));
            if (! preg_match('/^\d{9,15}$/', $itemId) || ! in_array((string) ($row['listed'] ?? ''), ['Listed', 'Created'], true)) {
                continue;
            }
            $checked++;
            try {
                $response = $service->getItem($itemId);
                $item = is_array($response) ? ($response['Item'] ?? null) : null;
            } catch (\Throwable) {
                $item = null;
            }
            if (! is_array($item)) {
                $errors++;
                $why = trim((string) ($service->lastGetItemError ?? ''));
                if (preg_match('/usage limit|hard expired|call limit/i', $why) === 1) {
                    $this->warn("  eBay {$account} stopped answering: ".mb_substr($why, 0, 160));
                    $this->warn('  (daily call limit reached or token expired; eBay resets the daily limit at midnight Pacific time). Stopping this check.');
                    break;
                }

                continue;
            }
            $onEbay = [];
            foreach (EbayTradingReviseItem::normalizeItemSpecificsNameValueLists($item['ItemSpecifics'] ?? null) as $nv) {
                $name = trim((string) ($nv['name'] ?? ''));
                if ($name !== '') {
                    $onEbay[$this->key($name)] = implode(', ', array_filter((array) ($nv['values'] ?? []), static fn ($v) => trim((string) $v) !== ''));
                }
            }
            $bad = false;
            $isShared = ($perItem[$itemId] ?? 0) > 1;
            $sharedDiff = false;
            foreach ((array) ($row['specifics'] ?? []) as $name => $value) {
                $value = is_scalar($value) ? trim((string) $value) : '';
                if ($this->blank($value) || $this->key((string) $name) === 'upc') {
                    continue;
                }
                $there = $onEbay[$this->key((string) $name)] ?? '';
                if ($this->blank($there)) {
                    $bad = true;
                    $byField[(string) $name]['NOT ON EBAY'] = ($byField[(string) $name]['NOT ON EBAY'] ?? 0) + 1;
                    $csv[] = [$sku, $itemId, $name, $value, '', 'NOT ON EBAY'];
                } elseif (strcasecmp($there, $value) !== 0) {
                    if ($isShared) {
                        $sharedDiff = true;
                        $csv[] = [$sku, $itemId, $name, $value, $there, 'shared listing (one value for all its SKUs)'];
                    } else {
                        $bad = true;
                        $byField[(string) $name]['DIFFERENT'] = ($byField[(string) $name]['DIFFERENT'] ?? 0) + 1;
                        $csv[] = [$sku, $itemId, $name, $value, $there, 'DIFFERENT'];
                    }
                }
            }
            // UPC lives in the listing details (ProductListingDetails / VariationProductListingDetails), not in the specifics.
            $wantUpc = preg_replace('/\D+/', '', (string) ($row['upc_value'] ?? '')) ?? '';
            if (preg_match('/^\d{8,14}$/', $wantUpc) === 1) {
                $var = EbayTradingReviseItem::findVariationForSku($response, (string) $sku);
                $details = $var !== null ? ($var['VariationProductListingDetails'] ?? []) : ($item['ProductListingDetails'] ?? []);
                $rawUpc = is_array($details) && isset($details['UPC']) && is_scalar($details['UPC']) ? (string) $details['UPC'] : '';
                $hasUpc = preg_replace('/\D+/', '', $rawUpc) ?? '';
                if ($hasUpc !== $wantUpc) {
                    $bad = true;
                    $state = $hasUpc === '' ? 'NOT ON EBAY' : 'DIFFERENT';
                    $byField['UPC'][$state] = ($byField['UPC'][$state] ?? 0) + 1;
                    $csv[] = [$sku, $itemId, 'UPC', $wantUpc, $rawUpc, $state];
                }
            }
            if ($bad) {
                $dirty++;
            } elseif ($sharedDiff) {
                $shared++;
            } else {
                $clean++;
            }
            usleep(150000);
        }
        $this->line("  checked {$checked}: fully on eBay {$clean}, with values missing / different {$dirty}, only differing because the listing is shared by several SKUs {$shared}, eBay call failed {$errors}");
        if ($byField !== []) {
            uasort($byField, static fn (array $a, array $b): int => array_sum($b) <=> array_sum($a));
            $this->line('  which item specifics are not right on eBay (count of SKUs):');
            foreach (array_slice($byField, 0, 25, true) as $field => $states) {
                $this->line('    '.str_pad((string) $field, 28).' not on eBay: '.($states['NOT ON EBAY'] ?? 0).'   different: '.($states['DIFFERENT'] ?? 0));
            }
        }
        $file = storage_path("app/ebay-audit-live-{$account}.csv");
        $this->writeCsv($file, $csv);
        $this->line("  differences: {$file}");
    }

    /** @param list<list<mixed>> $lines */
    private function writeCsv(string $file, array $lines): void
    {
        $h = fopen($file, 'w');
        if ($h === false) {
            return;
        }
        foreach ($lines as $line) {
            fputcsv($h, $line);
        }
        fclose($h);
    }
}
