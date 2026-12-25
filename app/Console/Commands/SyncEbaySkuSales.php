<?php

namespace App\Console\Commands;

use App\Services\Ebay2ApiService;
use App\Services\EbayApiService;
use App\Services\EbayThreeApiService;
use App\Support\Marketplace\EbaySkuSales;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Units sold per SKU on eBay 1, 2 and 3: L30, L90 and "all sales" (every order eBay still returns, up to --months back),
 * read from the eBay Fulfillment orders. Shown on /listing-ebay, /listing-ebaytwo and /listing-ebaythree. Read only on eBay.
 */
class SyncEbaySkuSales extends Command
{
    protected $signature = 'ebay:sync-sku-sales
        {--account=all : 1, 2, 3 or all}
        {--months=24 : How far back "all sales" reads (eBay keeps about two years of orders)}';

    protected $description = 'Sum the eBay order lines per SKU into L30 / L90 / all sales (tables ebay_sku_sales, ebay2_sku_sales, ebay3_sku_sales)';

    public function handle(): int
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '1024M');

        $which = strtolower(trim((string) $this->option('account')));
        $accounts = $which === 'all' || $which === '' ? [1, 2, 3] : [(int) $which];
        $failed = false;
        foreach ($accounts as $account) {
            if (! in_array($account, [1, 2, 3], true)) {
                $this->error('Unknown account '.$account.' (use 1, 2, 3 or all).');

                return self::FAILURE;
            }
            $this->info('== eBay '.$account.' ==');
            if (! $this->syncAccount($account, max(3, min(36, (int) $this->option('months'))))) {
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * item id => SKU (only item ids that belong to exactly one SKU) and the set of SKU keys we know.
     *
     * @return array{0: array<string, string>, 1: array<string, true>}
     */
    private function itemSkuMaps(int $account): array
    {
        $table = match ($account) {
            2 => 'ebay_2_metrics',
            3 => 'ebay_3_metrics',
            default => 'ebay_metrics',
        };
        $items = [];
        $known = [];
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable($table)) {
                foreach (DB::table($table)->whereNotNull('sku')->get(['sku', 'item_id']) as $m) {
                    $sku = trim((string) $m->sku);
                    if ($sku === '') {
                        continue;
                    }
                    $known[EbaySkuSales::key($sku)] = true;
                    $id = trim((string) $m->item_id);
                    if ($id !== '' && ctype_digit($id)) {
                        $items[$id][EbaySkuSales::key($sku)] = $sku;
                    }
                }
            }
        } catch (\Throwable) {
        }
        $map = [];
        foreach ($items as $id => $skus) {
            if (count($skus) === 1) {
                $map[(string) $id] = (string) reset($skus);
            }
        }

        return [$map, $known];
    }

    private function syncAccount(int $account, int $months): bool
    {
        if (! EbaySkuSales::ensureTable($account)) {
            $this->error('The '.EbaySkuSales::table($account).' table could not be created.');

            return false;
        }

        try {
            $service = match ($account) {
                2 => app(Ebay2ApiService::class),
                3 => app(EbayThreeApiService::class),
                default => app(EbayApiService::class),
            };
            if (method_exists($service, 'isConfigured') && ! $service->isConfigured()) {
                $this->warn('eBay '.$account.' API credentials are not configured, skipped.');

                return true;
            }
            $token = $service->generateBearerToken();
        } catch (\Throwable $e) {
            $this->error('eBay '.$account.' token: '.$e->getMessage());

            return false;
        }
        if (! $token) {
            $this->error('eBay '.$account.': no access token.');

            return false;
        }

        $now = Carbon::now('UTC');
        $cut30 = $now->copy()->subDays(30);
        $cut90 = $now->copy()->subDays(90);
        $oldest = $now->copy()->subMonths($months);

        [$itemToSku, $knownSkus] = $this->itemSkuMaps($account);

        /** @var array<string, array{sku: string, l30: int, l90: int, all: int}> $sales */
        $sales = [];
        $orders = 0;
        $windowEnd = $now->copy();
        $reached = $now->copy();
        $window = 0;
        while ($windowEnd->greaterThan($oldest)) {
            $windowStart = $windowEnd->copy()->subDays(30);
            if ($windowStart->lessThan($oldest)) {
                $windowStart = $oldest->copy();
            }
            $window++;
            $from = $windowStart->format('Y-m-d\TH:i:s.000\Z');
            $to = $windowEnd->format('Y-m-d\TH:i:s.000\Z');
            $url = "https://api.ebay.com/sell/fulfillment/v1/order?filter=creationdate:[{$from}..{$to}]&limit=200";
            $ok = true;
            do {
                $r = Http::withToken($token)->timeout(60)->get($url);
                if ($r->failed()) {
                    $ok = false;
                    $this->warn("  window {$window} ({$from} .. {$to}) failed: ".mb_substr($r->body(), 0, 200));
                    break;
                }
                foreach ((array) ($r->json('orders') ?? []) as $order) {
                    if (strtoupper((string) ($order['cancelStatus']['cancelState'] ?? '')) === 'CANCELED') {
                        continue;
                    }
                    $orders++;
                    $at = Carbon::parse((string) ($order['creationDate'] ?? $now->toIso8601String()));
                    foreach ((array) ($order['lineItems'] ?? []) as $line) {
                        $sku = trim((string) ($line['sku'] ?? ''));
                        $qty = (int) ($line['quantity'] ?? 0);
                        if ($qty <= 0) {
                            continue;
                        }
                        // The order line has no custom label, or one that is no SKU of ours any more (renamed
                        // since the sale): credit the single SKU that now owns the item id.
                        $itemId = trim((string) ($line['legacyItemId'] ?? ''));
                        if ($itemId !== '' && isset($itemToSku[$itemId])
                            && ($sku === '' || ! isset($knownSkus[EbaySkuSales::key($sku)]))) {
                            $sku = $itemToSku[$itemId];
                        }
                        if ($sku === '') {
                            continue;
                        }
                        $key = EbaySkuSales::key($sku);
                        $sales[$key] ??= ['sku' => $sku, 'l30' => 0, 'l90' => 0, 'all' => 0];
                        $sales[$key]['all'] += $qty;
                        if ($at->greaterThanOrEqualTo($cut90)) {
                            $sales[$key]['l90'] += $qty;
                        }
                        if ($at->greaterThanOrEqualTo($cut30)) {
                            $sales[$key]['l30'] += $qty;
                        }
                    }
                }
                $url = $r->json('next');
            } while ($url);

            if (! $ok) {
                if ($windowEnd->greaterThan($cut90)) {
                    // The last 90 days must be complete, or the numbers would be wrong: leave the table as it was.
                    $this->error('The recent orders could not be read, nothing was changed.');

                    return false;
                }
                $this->warn('  eBay returns no orders further back; "all sales" counts from '.$reached->toDateString().'.');
                break;
            }
            $reached = $windowStart->copy();
            $windowEnd = $windowStart->copy();
            $this->line("  window {$window} read, {$orders} orders so far, back to ".$reached->toDateString());
        }

        if ($orders === 0) {
            $this->error('eBay returned no orders at all, nothing was changed.');

            return false;
        }

        $stamp = now();
        $table = EbaySkuSales::table($account);
        DB::transaction(function () use ($sales, $reached, $stamp, $table) {
            DB::table($table)->delete();
            foreach (array_chunk(array_map(static fn (string $key, array $s): array => [
                'sku_key' => $key,
                'sku' => mb_substr($s['sku'], 0, 191),
                'l30' => $s['l30'],
                'l90' => $s['l90'],
                'all_sales' => $s['all'],
                'history_from' => $reached->toDateString(),
                'synced_at' => $stamp,
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ], array_keys($sales), array_values($sales)), 500) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        });

        $this->info('Done: '.count($sales).' SKUs from '.$orders.' orders, history back to '.$reached->toDateString().'.');

        return true;
    }
}
