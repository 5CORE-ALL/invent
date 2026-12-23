<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\Ebay1DataController;
use App\Http\Controllers\MarketPlace\Ebay2DataController;
use App\Http\Controllers\MarketPlace\Ebay3DataController;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pushes the item specifics that were edited on an eBay Data page and are still waiting (the "pending" cells)
 * to the live listings of that account. It is the same push as the page's Auto Push, but it runs on the server,
 * so it does not need the page to be open.
 */
class PushEbayPendingSpecifics extends Command
{
    protected $signature = 'ebay:push-pending-specifics {account=ebay2 : ebay1, ebay2 or ebay3} {--limit=0 : Most SKUs to send (0 = all)} {--dry-run : Only list what would be sent}';

    protected $description = 'Push the waiting (edited, not yet pushed) item specifics of an eBay Data page to the live listings';

    public function handle(): int
    {
        $account = strtolower((string) $this->argument('account'));
        $map = [
            'ebay1' => Ebay1DataController::class,
            'ebay2' => Ebay2DataController::class,
            'ebay3' => Ebay3DataController::class,
        ];
        if (! isset($map[$account])) {
            $this->error('Account must be ebay1, ebay2 or ebay3.');

            return self::FAILURE;
        }
        $pendingTable = $account.'_pending_specifics';
        $specificsTable = $account.'_item_specifics';
        if (! Schema::hasTable($pendingTable) || ! Schema::hasTable($specificsTable)) {
            $this->error('Tables of '.$account.' are missing.');

            return self::FAILURE;
        }

        $key = static fn (string $name): string => strtolower(preg_replace('/[^a-z0-9]+/i', '', $name) ?? $name);

        $pending = [];
        foreach (DB::table($pendingTable)->select(['sku', 'name'])->get() as $row) {
            $pending[(string) $row->sku][] = (string) $row->name;
        }
        $items = [];
        $noValue = 0;
        foreach ($pending as $sku => $names) {
            $stored = DB::table($specificsTable)->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->value('specifics');
            $decoded = json_decode((string) $stored, true);
            $decoded = is_array($decoded) ? $decoded : [];
            $specifics = [];
            foreach ($names as $name) {
                foreach ($decoded as $storedName => $value) {
                    if ($key((string) $storedName) === $key($name) && is_scalar($value) && trim((string) $value) !== '') {
                        $specifics[$name] = trim((string) $value);
                        break;
                    }
                }
            }
            if ($specifics === []) {
                $noValue++;

                continue;
            }
            $items[] = ['sku' => $sku, 'specifics' => $specifics];
        }

        $limit = (int) $this->option('limit');
        if ($limit > 0) {
            $items = array_slice($items, 0, $limit);
        }
        $this->info(count($pending).' SKUs have waiting cells; '.count($items).' have values to send'.($noValue ? ' ('.$noValue.' have no stored value and are skipped)' : '').'.');
        if ($this->option('dry-run') || $items === []) {
            foreach (array_slice($items, 0, 20) as $item) {
                $this->line($item['sku'].': '.implode(', ', array_keys($item['specifics'])));
            }

            return self::SUCCESS;
        }

        $controller = app($map[$account]);
        $counts = ['pushed' => 0, 'unchanged' => 0, 'skipped' => 0, 'failed' => 0];
        foreach (array_chunk($items, 5) as $i => $chunk) {
            try {
                $response = $controller->pushSpecifics(Request::create('/', 'POST', ['items' => $chunk]));
                $data = $response->getData(true);
            } catch (\Throwable $e) {
                $this->error('Chunk '.($i + 1).': '.$e->getMessage());
                $counts['failed'] += count($chunk);

                continue;
            }
            foreach ((array) ($data['results'] ?? []) as $r) {
                $status = (string) ($r['status'] ?? 'failed');
                $counts[$status] = ($counts[$status] ?? 0) + 1;
                if ($status === 'failed' || ! empty($r['rejected'])) {
                    $this->warn(($r['sku'] ?? '').': '.($r['message'] ?? '').(empty($r['rejected']) ? '' : ' | '.implode(' | ', (array) $r['rejected'])));
                }
            }
            $this->line('Sent '.min(($i + 1) * 5, count($items)).' / '.count($items));
        }
        $this->info('Pushed '.$counts['pushed'].', unchanged '.$counts['unchanged'].', skipped '.$counts['skipped'].', failed '.$counts['failed'].'.');

        return $counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
