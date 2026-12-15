<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\Ebay1DataController;
use App\Http\Controllers\MarketPlace\Ebay2DataController;
use App\Http\Controllers\MarketPlace\Ebay3DataController;
use App\Services\Support\EbayTradingReviseItem;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

/**
 * Compares the item specifics the eBay Data page shows for a SKU with what the live eBay listing holds now.
 * A value the page has that eBay does not is one that was never pushed (eBay's Listing quality report and its
 * CSV export then show "Not provided" / "missing").
 */
class Ebay1SpecificsCheck extends Command
{
    protected $signature = 'ebay1:specifics-check
        {--sku=* : SKU(s) to check, e.g. --sku="DM E7 GLD"}
        {--account=1 : eBay account page: 1, 2 or 3}
        {--push : Send the values eBay does not have to the live listing}';

    protected $description = 'Compare the eBay Data page values of a SKU with the live eBay listing, optionally push the difference';

    public function handle(): int
    {
        $skus = [];
        foreach ((array) $this->option('sku') as $chunk) {
            foreach (explode(',', (string) $chunk) as $s) {
                if (trim($s) !== '') {
                    $skus[] = trim($s);
                }
            }
        }
        if ($skus === []) {
            $this->error('Give a SKU: --sku="DM E7 GLD"');

            return self::FAILURE;
        }

        $controller = match ((int) $this->option('account')) {
            2 => app(Ebay2DataController::class),
            3 => app(Ebay3DataController::class),
            default => app(Ebay1DataController::class),
        };
        $cfg = (fn () => $this->cfg())->call($controller);
        $service = app($cfg['service']);
        $aspectKey = static fn (string $n): string => strtolower(preg_replace('/[^a-z0-9]+/i', '', $n) ?? $n);

        $this->line('Reading the page rows (all SKUs), this takes a moment...');
        $payload = $controller->rows(Request::create('/', 'GET'))->getData(true);
        $byKey = [];
        foreach ((array) ($payload['data'] ?? []) as $row) {
            $byKey[strtoupper(trim((string) ($row['sku'] ?? '')))] = $row;
        }

        $exit = self::SUCCESS;
        foreach ($skus as $sku) {
            $row = $byKey[strtoupper($sku)] ?? null;
            $this->line('');
            $this->info("== {$sku} ({$cfg['label']})");
            if ($row === null) {
                $this->warn('  Not on the page (not in Product Master, or a parent row).');
                $exit = self::FAILURE;

                continue;
            }
            $itemId = trim((string) ($row['item_id'] ?? ''));
            $this->line('  item id          : '.($itemId !== '' ? $itemId : '(none)'));
            $this->line('  listed           : '.($row['listed'] ?? '?').'  status: '.($row['listing_status'] ?? '?'));
            $this->line('  category         : '.($row['category'] ?? ''));
            $this->line('  pulled from eBay : '.(! empty($row['specs_pulled']) ? 'yes' : 'NO (no stored copy of the live listing)'));
            if (! preg_match('/^\d{9,15}$/', $itemId)) {
                $this->warn('  No live eBay item id, nothing can be compared or pushed.');
                $exit = self::FAILURE;

                continue;
            }

            $live = [];
            try {
                $response = $service->getItem($itemId);
            } catch (\Throwable $e) {
                $this->error('  eBay GetItem failed: '.$e->getMessage());
                $exit = self::FAILURE;

                continue;
            }
            $item = is_array($response) ? ($response['Item'] ?? null) : null;
            if (! is_array($item)) {
                $this->error('  eBay returned no listing: '.trim((string) ($service->lastGetItemError ?? '')));
                $exit = self::FAILURE;

                continue;
            }
            foreach (EbayTradingReviseItem::normalizeItemSpecificsNameValueLists($item['ItemSpecifics'] ?? null) as $nv) {
                $name = trim((string) ($nv['name'] ?? ''));
                $vals = array_values(array_filter((array) ($nv['values'] ?? []), static fn ($v) => trim((string) $v) !== ''));
                if ($name !== '') {
                    $live[$aspectKey($name)] = ['name' => $name, 'value' => implode(', ', $vals)];
                }
            }
            $liveCategory = trim((string) ($item['PrimaryCategory']['CategoryName'] ?? ''));
            $this->line('  eBay category    : '.$liveCategory.' ('.trim((string) ($item['PrimaryCategory']['CategoryID'] ?? '')).')');
            $this->line('  eBay now holds   : '.count(array_filter($live, static fn ($x) => $x['value'] !== '')).' item specific(s)');

            $isBlank = static fn (string $v): bool => in_array(strtolower(trim($v)), ['', 'does not apply', 'not applicable', '—', '-'], true);
            $rows = [];
            $send = [];
            foreach ((array) ($row['specifics'] ?? []) as $name => $value) {
                $name = (string) $name;
                $value = is_scalar($value) ? trim((string) $value) : '';
                $k = $aspectKey($name);
                $onEbay = $live[$k]['value'] ?? '';
                if ($isBlank($value)) {
                    $state = $isBlank($onEbay) ? 'blank here and on eBay' : 'only on eBay';
                } elseif ($isBlank($onEbay)) {
                    $state = 'NOT ON EBAY (never pushed)';
                    $send[$name] = $value;
                } elseif (strcasecmp($value, $onEbay) === 0) {
                    $state = 'same';
                } else {
                    $state = 'DIFFERENT';
                    $send[$name] = $value;
                }
                $rows[] = [$name, $value, $onEbay, $state];
            }
            $this->table(['Item specific', 'This app', 'On eBay now', 'State'], $rows);

            if ($send === []) {
                $this->info('  Every filled value is already on the live listing. If eBay\'s report / CSV still says missing,');
                $this->line('  that file is older than the push (the report is a snapshot of an earlier day).');

                continue;
            }
            $this->warn('  '.count($send).' value(s) are filled here but not on eBay: '.implode(', ', array_keys($send)));

            if (! $this->option('push')) {
                $this->line('  Run again with --push to send them.');

                continue;
            }

            $request = Request::create('/', 'POST', ['items' => [[
                'sku' => $sku,
                'item_id' => $itemId,
                'specifics' => (array) ($row['specifics'] ?? []),
            ]]]);
            $result = $controller->pushSpecifics($request)->getData(true);
            foreach ((array) ($result['results'] ?? []) as $r) {
                $this->line('  push: '.($r['status'] ?? '?').' - '.($r['message'] ?? ''));
                foreach ((array) ($r['rejected'] ?? []) as $why) {
                    $this->warn('    eBay refused: '.$why);
                }
            }
        }

        return $exit;
    }
}
