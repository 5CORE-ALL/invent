<?php

namespace App\Console\Commands;

use App\Models\SheinListingStatus;
use App\Models\SheinMmMetric;
use App\Models\SheinPricingPrice;
use App\Models\ShopifySku;
use App\Services\MarketplaceManager\MarketplaceLiveInventoryRules;
use App\Services\MarketplaceManager\MarketplaceMismatchInventoryPass;
use App\Services\SheinApiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Why do the SKUs under /marketplace/shein/products?link=mismatch never clear? Read-only: nothing is pushed.
 * One line per SKU with the reason, then a count per reason.
 *
 *   php artisan shein:mismatch-report
 *   php artisan shein:mismatch-report "SC 026" "DPI 50PCS"
 *   php artisan shein:mismatch-report --no-live      (skip the per-SKU Shein stock lookups)
 */
class SheinMismatchReportCommand extends Command
{
    protected $signature = 'shein:mismatch-report {sku?* : Seller SKU(s); default = every SKU listed under Inv SKU Mismatch} {--no-live : Do not ask Shein for the live stock of each SKU}';

    protected $description = 'Explain, per SKU, why an Inv SKU Mismatch SKU on Shein does not sync with Shopify (read-only)';

    public function handle(SheinApiService $api): int
    {
        $skus = array_values(array_filter(array_map('trim', (array) $this->argument('sku'))));
        if ($skus === []) {
            $skus = app(MarketplaceMismatchInventoryPass::class)->pageMismatchSkus('shein');
        }
        if ($skus === []) {
            $this->info('No Inv SKU Mismatch SKUs for Shein right now.');

            return self::SUCCESS;
        }
        $this->line(count($skus).' SKU(s). Resolving Shein skuCodes (this reads the Shein product list, give it a minute)...');

        $resolved = $api->resolvePlatformSkuCodesForSellerSkus($skus, SheinListingStatus::spuNamesForSellerSkus($skus), true);
        $catalogCodes = [];
        $catalogSkcs = [];
        foreach ($api->skcSkuCodeCatalog(true) as $skc => $codes) {
            $catalogSkcs[strtoupper($skc)] = true;
            foreach ($codes as $c) {
                $catalogCodes[strtoupper($c)] = true;
            }
        }
        $pushWarehouse = (string) $api->resolveWarehouseCode();
        $this->line('Product list: '.count($catalogSkcs).' SKC(s), '.count($catalogCodes).' skuCode(s). Push warehouse: '.($pushWarehouse !== '' ? $pushWarehouse : '(none)'));

        $rows = [];
        $count = [];
        foreach ($skus as $sku) {
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            $metric = SheinMmMetric::query()->whereIn('sku', SheinApiService::skuAliasesForLookup($sku))->first(['sku', 'product_id']);
            $stored = trim((string) ($metric->product_id ?? ''));
            $hit = ($norm !== '' && isset($resolved[$norm])) ? $resolved[$norm] : ($resolved[$sku] ?? null);
            $code = trim((string) ($hit['sku_code'] ?? ''));
            $usable = $code !== '' && $api->isPlatformSkuCode($code, $sku);

            $shopify = null;
            try {
                $map = MarketplaceLiveInventoryRules::applyListingsShopifyQtyForPush([], [$sku], true);
                $shopify = $map === [] ? null : (int) reset($map);
            } catch (\Throwable) {
            }
            $target = $shopify === null ? null : MarketplaceLiveInventoryRules::expectedMarketplaceQty($shopify, 'shein');
            $local = null;
            if (Schema::hasTable('shein_pricing_prices')) {
                $v = SheinPricingPrice::query()->whereIn('sku', SheinApiService::skuAliasesForLookup($sku))->value('shein_stock');
                $local = $v === null ? null : (int) $v;
            }

            $live = '-';
            $verdict = '';
            if (! $usable) {
                $isSkc = $stored !== '' && preg_match('/^(?!i)[a-z]{1,2}\d{10,}$/i', $stored) === 1;
                $verdict = $isSkc
                    ? 'NO SKUCODE: stored id is an old SKC name'.(isset($catalogSkcs[strtoupper($stored)]) ? '' : ' that is not in the Shein product list').'; push is skipped every run'
                    : ($stored === '' ? 'NO SKUCODE: no Shein id saved for this SKU' : 'NO SKUCODE: Shein returned none for '.$stored);
            } else {
                $where = [];
                $sum = null;
                if (! $this->option('no-live')) {
                    [$where, $sum] = $this->liveStock($api, $code);
                    usleep(250000);
                    $live = $where === [] ? 'no stock rows' : implode(', ', array_map(fn ($w, $q) => $w.':'.$q, array_keys($where), $where));
                }
                $inList = isset($catalogCodes[strtoupper($code)]);
                if ($this->option('no-live')) {
                    $verdict = 'has skuCode '.$code.($inList ? '' : ' (not in product list)').'; live stock not checked';
                } elseif ($where === []) {
                    $verdict = 'Shein has a skuCode but reports no stock rows (listing removed or off the shelf)';
                } elseif ($pushWarehouse !== '' && ! isset($where[$pushWarehouse]) && ! isset($hit['warehouse_code'])) {
                    $verdict = 'WRONG WAREHOUSE: stock sits in '.implode('/', array_keys($where)).', push goes to '.$pushWarehouse;
                } elseif ($target !== null && $sum === $target) {
                    $verdict = 'Shein already holds '.$sum.' = Shopify target; only the local copy ('.($local ?? '?').') is stale';
                } else {
                    $verdict = 'push accepted but Shein still holds '.$sum.' (target '.($target ?? '?').')';
                }
            }

            $key = explode(':', $verdict)[0];
            $count[$key] = ($count[$key] ?? 0) + 1;
            $rows[] = [$sku, $stored !== '' ? $stored : '-', $usable ? $code : '-', $shopify ?? '?', $local ?? '?', $live, $verdict];
        }

        $this->table(['SKU', 'Saved id', 'skuCode', 'Shopify', 'Local Shein', 'Shein live (wh:qty)', 'Reason'], $rows);
        // The product list was just re-read; drop the page's cached rows so removed listings leave the mismatch tab.
        app(\App\Services\MarketplaceManager\SheinLiveListingsService::class)->clearCache();
        arsort($count);
        $this->info('Summary:');
        foreach ($count as $reason => $n) {
            $this->line(sprintf('  %3d  %s', $n, $reason));
        }

        return self::SUCCESS;
    }

    /**
     * Live stock per warehouse for one skuCode, from stock-query (all three warehouse types).
     *
     * @return array{0: array<string, int>, 1: int|null} [warehouse => qty, total]
     */
    private function liveStock(SheinApiService $api, string $code): array
    {
        $endpoint = '/open-api/stock/stock-query';
        $out = [];
        foreach (['1', '2', '3'] as $type) {
            try {
                $response = Http::withoutVerifying()->timeout(60)
                    ->withHeaders($this->callProtected($api, 'buildSheinAuthHeaders', [$endpoint]))
                    ->post($this->callProtected($api, null, [], 'baseUrl').$endpoint, [
                        'languageList' => ['en'],
                        'skuCodeList' => [$code],
                        'skcNameList' => [],
                        'spuNameList' => [],
                        'warehouseType' => $type,
                    ]);
                foreach ((array) ($response->json()['info'] ?? []) as $info) {
                    foreach ((array) ($info['goodsInventory'] ?? []) as $goods) {
                        foreach ((array) ($goods['skuList'] ?? []) as $sku) {
                            if (isset($sku['skuCode']) && strcasecmp((string) $sku['skuCode'], $code) !== 0) {
                                continue;
                            }
                            foreach ((array) ($sku['warehouseInventoryList'] ?? []) as $wh) {
                                $w = (string) ($wh['warehouseCode'] ?? '?');
                                $out[$w] = ($out[$w] ?? 0) + (int) ($wh['inventoryQuantity'] ?? 0);
                            }
                        }
                    }
                }
            } catch (\Throwable) {
            }
        }

        return [$out, $out === [] ? null : array_sum($out)];
    }

    private function callProtected(object $obj, ?string $method, array $args = [], ?string $property = null): mixed
    {
        $ref = new \ReflectionClass($obj);
        if ($property !== null) {
            $prop = $ref->getProperty($property);
            $prop->setAccessible(true);

            return $prop->getValue($obj);
        }
        $m = $ref->getMethod((string) $method);
        $m->setAccessible(true);

        return $m->invokeArgs($obj, $args);
    }
}
