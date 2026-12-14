<?php

namespace App\Console\Commands;

use App\Models\AlibabaMetric;
use App\Services\AlibabaApiService;
use App\Services\MarketplaceManager\AlibabaInventorySyncService;
use App\Services\MarketplaceManager\MarketplaceListingQtyMatchService;
use App\Services\MarketplaceManager\MarketplaceListingStockResolver;
use App\Services\MarketplaceManager\MarketplaceLiveInventoryRules;
use Illuminate\Console\Command;

/**
 * Proves Shopify -> Alibaba inventory sync with a handful of SKUs:
 * read Alibaba stock, push the Shopify qty, read Alibaba stock again, compare.
 */
class AlibabaTestInventorySync extends Command
{
    protected $signature = 'alibaba:test-inventory-sync
        {--count=5 : How many SKUs to test}
        {--sku=* : Test these SKUs instead of picking (repeat the option or comma separate)}
        {--dry-run : Only read, do not push}
        {--wait=90 : Seconds to keep re-reading after the push until Alibaba shows the new stock}
        {--raw : Print the raw Alibaba answers (product SKU stock, inventory/get, the write) for each SKU, then stop}
        {--idle=0 : Seconds to stay silent before each push, so the write is the only call in that window}
        {--retry-wait=3 : Seconds to wait before retrying a push that Alibaba rate limited}';

    protected $description = 'Push Shopify qty to Alibaba for a few SKUs and verify Alibaba now holds that qty';

    /** @var array<string, mixed> */
    private array $lastPush = [];

    public function handle(AlibabaApiService $api, AlibabaInventorySyncService $sync): int
    {
        $skus = $this->pickSkus();
        if ($skus === []) {
            $this->error('No linked SKUs found (alibaba_metrics has no sku + product_id rows).');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $this->info('Testing '.count($skus).' SKU(s)'.($dry ? ' (dry run, read only)' : '').': '.implode(', ', $skus));
        $this->line('');

        $shopifyMap = MarketplaceListingStockResolver::liveSkuShopifyQtyMapForSkus($skus);
        $rows = [];
        $pass = 0;
        $skippedCount = 0;

        foreach ($skus as $sku) {
            $metric = AlibabaMetric::query()->where('sku', $sku)->whereNotNull('product_id')->first();
            $productId = (string) ($metric->product_id ?? '');
            $shopify = MarketplaceListingStockResolver::qtyFromMap($shopifyMap, $sku);
            $expected = $shopify === null ? null : MarketplaceLiveInventoryRules::expectedMarketplaceQty($shopify, 'alibaba');

            if ($this->option('raw')) {
                $this->line("== RAW {$sku} (Alibaba product {$productId}), write qty ".($dry || $expected === null ? 'none (read only)' : $expected));
                $links = AlibabaMetric::query()->where('sku', $sku)->get(['id', 'sku', 'product_id'])->map(fn ($m) => $m->id.':'.$m->product_id)->all();
                $this->line('   alibaba_metrics rows for this SKU: '.implode(', ', $links));
                $raw = $api->debugStockWrite($productId, $sku, $dry ? null : $expected);
                $this->line(json_encode($raw, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: 'no data');
                $this->line('');

                continue;
            }

            $this->line("== {$sku} (Alibaba product {$productId})");
            $this->line('   Shopify qty now      : '.($shopify === null ? 'unknown' : $shopify));
            $this->line('   expected on Alibaba  : '.($expected === null ? 'unknown' : $expected));

            $before = $this->read($api, $productId, $sku);
            $this->line('   Alibaba before       : '.$this->fmt($before));

            $this->lastPush = [];
            $pushMsg = 'not pushed (dry run)';
            if (! $dry) {
                $idle = max(0, (int) $this->option('idle'));
                if ($idle > 0) {
                    $this->line("   (staying silent for {$idle}s before the write)");
                    sleep($idle);
                }
                $pushMsg = $this->push($sync, $sku);
            }
            $this->line('   push result          : '.$pushMsg);

            // Alibaba applies a stock write a little later (about a minute), so poll instead of reading once.
            $waitMax = $dry ? 0 : max(0, (int) $this->option('wait'));
            $waited = 0;
            sleep(2);
            $after = $this->read($api, $productId, $sku);
            while ($expected !== null && $after['ok'] && (int) $after['qty'] !== $expected && $waited < $waitMax) {
                sleep(10);
                $waited += 10;
                $after = $this->read($api, $productId, $sku);
            }
            if ($waited > 0) {
                $this->line('   (waited '.$waited.'s for Alibaba to apply the change)');
            }
            $this->line('   Alibaba after        : '.$this->fmt($after));

            $pushedNothing = ! $dry && (int) ($this->lastPush['updated'] ?? 0) === 0 && (int) ($this->lastPush['failed'] ?? 0) === 0 && (int) ($this->lastPush['skipped'] ?? 0) > 0;
            $noStock = $pushedNothing && str_contains((string) ($this->lastPush['message'] ?? ''), 'keeps no stock');
            if ($pushedNothing && ! $noStock) {
                $verdict = 'FAIL (nothing was pushed: '.mb_substr((string) ($this->lastPush['message'] ?? 'no reason'), 0, 100).')';
            } elseif ($noStock) {
                $verdict = 'SKIPPED (this Alibaba listing keeps no stock, nothing to write)';
                $skippedCount++;
            } elseif (! $after['ok']) {
                $verdict = 'FAIL (could not read Alibaba: '.mb_substr($after['error'], 0, 120).')';
            } elseif ($expected === null) {
                $verdict = 'UNKNOWN (no Shopify qty)';
            } elseif ((int) $after['qty'] === $expected) {
                $verdict = 'PASS';
                $pass++;
            } else {
                $verdict = 'FAIL (Alibaba has '.$after['qty'].', expected '.$expected.')';
            }
            $this->line('   verdict              : '.$verdict);
            $this->line('');

            $rows[] = [$sku, $shopify ?? '?', $expected ?? '?', $before['ok'] ? $before['qty'] : 'err', $after['ok'] ? $after['qty'] : 'err', $verdict];
            sleep(2);
        }

        if ($this->option('raw')) {
            return self::SUCCESS;
        }

        $this->table(['SKU', 'Shopify', 'Expected', 'Alibaba before', 'Alibaba after', 'Result'], $rows);
        $this->line("Passed {$pass} of ".count($skus).'.');

        return ($pass + $skippedCount) === count($skus) ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return list<string>
     */
    private function pickSkus(): array
    {
        $given = [];
        foreach ((array) $this->option('sku') as $chunk) {
            foreach (explode(',', (string) $chunk) as $s) {
                $s = trim($s);
                if ($s !== '') {
                    $given[] = $s;
                }
            }
        }
        if ($given !== []) {
            return array_values(array_unique($given));
        }

        $count = max(1, min(20, (int) $this->option('count')));
        $picked = [];

        // SKUs that are out of step first: those prove a real change reaches Alibaba.
        try {
            $mismatch = app(MarketplaceListingQtyMatchService::class)->activeMismatchSkus('alibaba', false);
            foreach ($mismatch as $sku) {
                $linked = AlibabaMetric::query()->where('sku', $sku)->whereNotNull('product_id')
                    ->where('product_id', '!=', '')->whereColumn('sku', '!=', 'product_id')->exists();
                if ($linked) {
                    $picked[] = (string) $sku;
                }
                if (count($picked) >= max(1, intdiv($count + 1, 2))) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            $this->warn('Could not read the mismatch list: '.$e->getMessage());
        }

        if (count($picked) < $count) {
            $more = AlibabaMetric::query()
                ->whereNotNull('sku')->whereNotNull('product_id')
                ->where('sku', '!=', '')->where('product_id', '!=', '')
                ->whereColumn('sku', '!=', 'product_id')
                ->whereNotIn('sku', $picked ?: [''])
                ->inRandomOrder()->limit($count - count($picked))->pluck('sku')->all();
            foreach ($more as $sku) {
                $picked[] = (string) $sku;
            }
        }

        return array_slice(array_values(array_unique($picked)), 0, $count);
    }

    /**
     * @return array{ok: bool, qty: ?int, slots: array, error: string, rate_limited: bool}
     */
    private function read(AlibabaApiService $api, string $productId, string $sku): array
    {
        $res = ['ok' => false, 'qty' => null, 'slots' => [], 'error' => 'no product id', 'rate_limited' => false];
        for ($i = 0; $i < 4; $i++) {
            $res = $api->readSkuStock($productId, $sku);
            if (! $res['rate_limited']) {
                break;
            }
            sleep(2);
        }

        return $res;
    }

    private function push(AlibabaInventorySyncService $sync, string $sku): string
    {
        $res = [];
        for ($i = 0; $i < 4; $i++) {
            $res = $sync->syncSkusFromShopify([$sku], null, true);
            if (empty($res['rate_limited'])) {
                break;
            }
            $wait = max(1, (int) $this->option('retry-wait'));
            $this->line('   (Alibaba rate limit, waiting '.$wait.'s then retrying '.($i + 1).'/3)');
            sleep($wait);
        }

        $this->lastPush = $res;

        return json_encode($res, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: 'no result';
    }

    /**
     * @param  array{ok: bool, qty: ?int, slots: array, error: string}  $r
     */
    private function fmt(array $r): string
    {
        if (! $r['ok']) {
            return 'READ FAILED: '.mb_substr($r['error'], 0, 160);
        }
        $slots = array_map(static fn ($s) => $s['code'].'='.$s['qty'], $r['slots']);

        return $r['qty'].($slots !== [] ? '  ['.implode(', ', $slots).']' : '');
    }
}
