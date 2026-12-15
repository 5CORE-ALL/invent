<?php

namespace App\Services\MarketplaceManager;

use App\Models\AlibabaMetric;
use App\Models\AlibabaPricingPrice;
use App\Models\MarketplaceSyncSettings;
use App\Models\ProductStockMapping;
use App\Models\ShopifySku;
use App\Services\AlibabaApiService;
use App\Services\ShopifyApiService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AlibabaInventorySyncService
{
    /** 'failed' while Alibaba is not accepting inventory updates. */
    public const SYNC_STATE_KEY = 'alibaba.inventory.sync_state';

    /**
     * True when the last inventory push did not update Alibaba, or failed SKUs are still waiting to retry.
     * Those SKUs stay on the listings page but are not an Inv SKU Mismatch.
     */
    public static function inventorySyncFailed(): bool
    {
        // Only the channel-wide state counts. A few SKUs waiting in retry backoff (e.g. one product Alibaba
        // deleted) used to flag the whole channel as "Inventory push failed" and hide its real count.
        return Cache::get(self::SYNC_STATE_KEY) === 'failed';
    }

    /**
     * @param  array<string, mixed>  $result
     */
    public static function rememberSyncResult(array $result): void
    {
        $updated = (int) ($result['updated'] ?? 0);
        $failed = (int) ($result['failed'] ?? 0);
        $rateLimited = ! empty($result['rate_limited']);
        $message = strtolower((string) ($result['message'] ?? ''));
        // Alibaba is "not accepting updates" only when the push got nothing through (or was throttled / lost
        // its token). Some SKUs failing while others updated is a per-SKU problem, not a channel failure.
        $blocked = $rateLimited
            || ($failed >= 3 && $updated === 0)
            || str_contains($message, 'frequency')
            || str_contains($message, 'access token')
            || ($updated === 0 && str_contains($message, 'inventory update failed'));

        if ($updated > 0 && ! $blocked) {
            Cache::put(self::SYNC_STATE_KEY, 'ok', now()->addHours(12));

            return;
        }

        if ($blocked) {
            Cache::put(self::SYNC_STATE_KEY, 'failed', now()->addHours(12));
        }
    }

    public function __construct(
        protected AlibabaApiService $aliExpressApi,
        protected ShopifyApiService $shopifyApi
    ) {}

    /**
     * Immediately sync specific SKUs from Shopify → Alibaba and refresh local qty fields.
     * Used after an Alibaba order is pushed to Shopify so AE stock matches the decrement.
     *
     * @param  array<int, string>  $skus
     * @param  array{store_url?: string, token?: string}|null  $shopifyConfig
     * @return array{updated: int, failed: int, skipped: int, message: string}
     */
    public function syncSkusFromShopify(array $skus, ?array $shopifyConfig = null, bool $exactShopifyQty = false): array
    {
        $skus = array_values(array_unique(array_filter(array_map(
            static fn ($sku) => trim((string) $sku),
            $skus
        ), static fn ($sku) => $sku !== '' && ! in_array($sku, ['__order__', '__unknown__'], true))));

        if ($skus === []) {
            return ['updated' => 0, 'failed' => 0, 'skipped' => 0, 'message' => 'No SKUs to sync.'];
        }

        if (empty($this->aliExpressApi->getAccessToken())) {
            $result = ['updated' => 0, 'failed' => 0, 'skipped' => 0, 'message' => 'ALIBABA_ACCESS_TOKEN missing.'];
            self::rememberSyncResult($result);

            return $result;
        }

        $settings = MarketplaceSyncSettings::getFor('alibaba');
        $qtyPercent = max(0, min(100, (int) ($settings['inventory']['quantity_calc_percent'] ?? 100)));
        $maxQty = $settings['inventory']['max_quantity'] ?? null;
        $qtyOffset = MarketplaceLiveInventoryRules::normalizeOffset($settings['inventory']['quantity_offset'] ?? 0);
        // min_quantity is ignored: Shopify 0 => marketplace 0 (never invent 1).

        // The mismatch button must write the same Shopify qty the tab compared.
        // A live overlay here used to save a different number onto shopify_skus
        // (sometimes a different SKU) and the mismatch count went up.
        if ($exactShopifyQty) {
            $shopifyQty = MarketplaceListingStockResolver::liveSkuShopifyQtyMapForSkus($skus);
        } else {
            $shopifyQty = app(ShopifyQtySource::class)->fetchQuantitiesForPush(
                $skus,
                fn (array $need) => $this->fetchLiveShopifyQuantities($need, $shopifyConfig)
            );
            $shopifyQty = MarketplaceLiveInventoryRules::applyListingsShopifyQtyForPush(
                $shopifyQty,
                $skus,
                false
            );
        }
        $metrics = AlibabaMetric::query()
            ->whereIn('sku', $skus)
            ->whereNotNull('product_id')
            ->where('sku', '!=', '')
            ->whereColumn('sku', '!=', 'product_id')
            ->get();

        $inventoryRows = [];
        $skipped = 0;
        // Why SKUs were skipped, so "Skipped: 47" on the mismatch button can be understood.
        $whySkipped = ['unlinked' => [], 'no_shopify_qty' => [], 'no_link_row' => []];
        $foundSkus = [];

        foreach ($metrics as $metric) {
            $sku = (string) $metric->sku;
            $productId = (string) $metric->product_id;
            $foundSkus[strtoupper(trim($sku))] = true;
            // Rule 1: never update unlinked SKUs.
            if (! MarketplaceLiveInventoryRules::isLinked($productId, $sku)) {
                $skipped++;
                $whySkipped['unlinked'][] = $sku;
                continue;
            }

            $shopifyStock = $this->resolveShopifyQty($shopifyQty, $sku);
            if ($exactShopifyQty && $shopifyStock === null) {
                $skipped++;
                $whySkipped['no_shopify_qty'][] = $sku;
                continue;
            }
            // Rule 4: missing / 0 live Shopify => push 0 (do not skip leaving stale MP stock).
            $pushQty = $exactShopifyQty
                ? MarketplaceLiveInventoryRules::expectedMarketplaceQty($shopifyStock, 'alibaba')
                : MarketplaceLiveInventoryRules::qtyForMismatchPush(
                    $shopifyStock,
                    false,
                    $qtyPercent,
                    $maxQty,
                    $qtyOffset
                );

            $inventoryRows[] = [
                'product_id' => $productId,
                'sku_code' => $sku,
                'inventory' => MarketplaceLiveInventoryRules::clampPushQty($pushQty, $shopifyStock ?? 0),
                'shopify_qty' => $shopifyStock ?? 0,
            ];
        }

        foreach ($skus as $wanted) {
            if (! isset($foundSkus[strtoupper(trim((string) $wanted))])) {
                $whySkipped['no_link_row'][] = (string) $wanted;
            }
        }
        $skipNote = $this->skipReasonNote($whySkipped);

        if ($inventoryRows === []) {
            return [
                'updated' => 0,
                'failed' => 0,
                'skipped' => $skipped + (count($skus) - $metrics->count()),
                'message' => 'No linked Alibaba SKUs found for inventory sync.'.$skipNote,
            ];
        }

        $invResult = $this->aliExpressApi->batchUpdateInventory($inventoryRows);
        $pushed = (int) ($invResult['updated'] ?? 0);
        $failedSkus = array_fill_keys(array_map('strval', $invResult['failed_skus'] ?? []), true);
        // Listings that hold no stock on Alibaba (made-to-order products): nothing to write, not a failure.
        $noStock = array_fill_keys(array_map('strval', $invResult['unsupported_skus'] ?? []), true);
        $skipped += count($noStock);
        if ($pushed > 0) {
            $okRows = array_values(array_filter(
                $inventoryRows,
                static fn (array $row): bool => ! isset($failedSkus[(string) ($row['sku_code'] ?? '')])
                    && ! isset($noStock[(string) ($row['sku_code'] ?? '')])
            ));
            $this->updateLocalStock($okRows);
            $this->updateLocalPlatformQuantities($okRows);
        }
        if (! empty($invResult['success'])) {
            $synced = count($inventoryRows) - count($noStock);
            $result = [
                'updated' => $synced,
                'failed' => 0,
                'skipped' => $skipped,
                'message' => 'Synced '.$synced.' SKU(s) to Alibaba and local platform.'
                    .($noStock !== [] ? ' '.count($noStock).' SKU(s) skipped: the Alibaba listing keeps no stock ('.implode(', ', array_slice(array_keys($noStock), 0, 5)).').' : '')
                    .$skipNote,
            ];
            self::rememberSyncResult($result);

            return $result;
        }

        // Still refresh Shopify qty on our platform even if the Alibaba API push failed.
        $this->updateLocalPlatformQuantities($inventoryRows, false);

        Log::warning('AlibabaInventorySyncService: post-order SKU inventory sync failed', [
            'skus' => $skus,
            'result' => $invResult,
        ]);

        $result = [
            'updated' => $pushed,
            'failed' => count($invResult['failed_skus'] ?? []),
            'skipped' => $skipped,
            'rate_limited' => ! empty($invResult['rate_limited']),
            'message' => $invResult['message'] ?? 'Alibaba inventory update failed.',
        ];
        self::rememberSyncResult($result);

        return $result;
    }

    /**
     * @param  array<string, list<string>>  $why
     */
    private function skipReasonNote(array $why): string
    {
        $labels = [
            'unlinked' => 'not linked to an Alibaba product',
            'no_shopify_qty' => 'no live Shopify quantity found',
            'no_link_row' => 'no Alibaba link-map row (run Sync Alibaba link map)',
        ];
        $parts = [];
        foreach ($labels as $key => $label) {
            if (($why[$key] ?? []) !== []) {
                $parts[] = count($why[$key]).' '.$label.' ('.implode(', ', array_slice($why[$key], 0, 4)).(count($why[$key]) > 4 ? ', ...' : '').')';
            }
        }

        return $parts === [] ? '' : ' Skipped: '.implode('; ', $parts).'.';
    }

    /**
     * @return array{updated: int, failed: int, skipped: int, price_updated: int, message: string}
     */
    public function syncFromShopify(bool $dryRun = false): array
    {
        $settings = MarketplaceSyncSettings::getFor('alibaba');
        if (! ($settings['inventory']['inventory_sync'] ?? false) && ! ($settings['pricing']['price_sync'] ?? false)) {
            return [
                'updated' => 0,
                'failed' => 0,
                'skipped' => 0,
                'price_updated' => 0,
                'message' => 'Inventory and price sync are disabled in settings.',
            ];
        }

        if (empty($this->aliExpressApi->getAccessToken())) {
            return [
                'updated' => 0,
                'failed' => 0,
                'skipped' => 0,
                'price_updated' => 0,
                'message' => 'ALIBABA_ACCESS_TOKEN missing.',
            ];
        }

        // Inv SKU Mismatch first, 40 SKUs per run. The full catalog crawl below pushes every linked SKU
        // (three Alibaba calls each) and used to hit the job time limit before it reached the mismatches.
        if (! $dryRun && ($settings['inventory']['inventory_sync'] ?? false)) {
            $priority = app(MarketplaceMismatchInventoryPass::class)->runAndStopIfMore('alibaba', 40);
            if ($priority !== null) {
                return [
                    'updated' => (int) ($priority['updated'] ?? 0),
                    'failed' => (int) ($priority['failed'] ?? 0),
                    'skipped' => (int) ($priority['skipped'] ?? 0),
                    'price_updated' => 0,
                    'message' => (string) ($priority['message'] ?? ''),
                ];
            }
        }

        if (! Schema::hasTable('alibaba_metrics')) {
            return [
                'updated' => 0,
                'failed' => 0,
                'skipped' => 0,
                'price_updated' => 0,
                'message' => 'alibaba_metrics table missing. Run fetch first.',
            ];
        }

        $metrics = AlibabaMetric::query()
            ->whereNotNull('sku')
            ->whereNotNull('product_id')
            ->where('sku', '!=', '')
            ->whereColumn('sku', '!=', 'product_id')
            ->get();

        if ($metrics->isEmpty()) {
            return [
                'updated' => 0,
                'failed' => 0,
                'skipped' => 0,
                'price_updated' => 0,
                'message' => 'No Alibaba SKU mappings found. Run Sync AE link map on Listings first.',
            ];
        }

        if (MarketplaceSyncSettings::alibabaCanCreateProducts($settings)) {
            Log::info('AlibabaInventorySyncService: create_products_on_alibaba is enabled. New products are added from Listing Alibaba Publish; this sync only updates SKUs already on Alibaba.');
        }

        $skus = $metrics->pluck('sku')->unique()->values()->all();

        // 1) Fetch LIVE Shopify stock first (Admin API) — never use local shopify_skus / mapping cache for push qty.
        Log::info('AlibabaInventorySyncService: fetching live Shopify inventory', ['sku_count' => count($skus)]);
        $shopifyQty = $this->shopifyApi->getInventoryQuantitiesBySku($skus);

        // Fill gaps with direct variant lookups (bulk product pagination can miss SKUs).
        $missing = [];
        foreach ($skus as $sku) {
            if ($this->resolveShopifyQty($shopifyQty, (string) $sku) === null) {
                $missing[] = (string) $sku;
            }
        }
        if ($missing !== []) {
            Log::info('AlibabaInventorySyncService: live variant fallback for missing SKUs', ['count' => count($missing)]);
            foreach ($this->fetchLiveShopifyQuantities($missing) as $sku => $qty) {
                $shopifyQty[$sku] = $qty;
            }
        }

        $coverage = MarketplaceLiveInventoryRules::shopifyLiveCoverageReport(
            $skus,
            fn (string $sku) => $this->resolveShopifyQty($shopifyQty, $sku)
        );
        Log::info('AlibabaInventorySyncService: Shopify live coverage', $coverage);
        if (! $coverage['ok'] && ($settings['inventory']['inventory_sync'] ?? false) && ! $dryRun) {
            $known = MarketplaceLiveInventoryRules::skusWithKnownQty(
                $skus,
                fn (string $sku) => $this->resolveShopifyQty($shopifyQty, $sku)
            );
            Log::warning('AlibabaInventorySyncService: Shopify coverage low — pushing confirmed qtys only', $coverage + ['kept' => count($known)]);
            if ($known === []) {
                return [
                    'updated' => 0,
                    'failed' => 0,
                    'skipped' => count($skus),
                    'price_updated' => 0,
                    'message' => $coverage['message'],
                ];
            }
            $skus = $known;
        }

        $shopifyDetails = ($settings['pricing']['price_sync'] ?? false)
            ? $this->shopifyApi->getProductDetailsBySkuMap($skus)
            : [];

        $qtyPercent = max(0, min(100, (int) ($settings['inventory']['quantity_calc_percent'] ?? 100)));
        $maxQty = $settings['inventory']['max_quantity'] ?? null;
        $qtyOffset = MarketplaceLiveInventoryRules::normalizeOffset($settings['inventory']['quantity_offset'] ?? 0);
        $useSalePrice = (bool) ($settings['pricing']['use_sale_price'] ?? false);

        $inventoryRows = [];
        $priceRows = [];
        $skipped = 0;

        foreach ($metrics as $metric) {
            $sku = (string) $metric->sku;
            $productId = (string) $metric->product_id;
            // Rule 1: never update unlinked SKUs.
            if (! MarketplaceLiveInventoryRules::isLinked($productId, $sku)) {
                $skipped++;
                continue;
            }

            if ($settings['inventory']['inventory_sync'] ?? false) {
                $shopifyStock = $this->resolveShopifyQty($shopifyQty, $sku);
                // Rules 2+4: live Shopify only; missing/0 => marketplace 0 (never invent stock).
                $pushQty = $shopifyStock === null
                    ? MarketplaceLiveInventoryRules::qtyWhenMissingFromShopify()
                    : MarketplaceLiveInventoryRules::qtyFromLiveShopify($shopifyStock, $qtyPercent, $maxQty, $qtyOffset);

                $inventoryRows[] = [
                    'product_id' => $productId,
                    'sku_code' => $sku,
                    'inventory' => MarketplaceLiveInventoryRules::clampPushQty($pushQty, $shopifyStock ?? 0),
                    'shopify_qty' => $shopifyStock ?? 0,
                ];
            }

            if ($settings['pricing']['price_sync'] ?? false) {
                $detail = $shopifyDetails[$sku] ?? null;
                $price = null;
                if (is_array($detail)) {
                    $price = $useSalePrice
                        ? ($detail['price'] ?? $detail['sale_price'] ?? null)
                        : ($detail['compare_at_price'] ?? $detail['price'] ?? null);
                }
                $price = $this->applyPriceAdjustment((float) ($price ?? 0), $settings['pricing'] ?? []);
                if ($price > 0) {
                    $priceRows[] = [
                        'product_id' => $productId,
                        'sku_code' => $sku,
                        'price' => $price,
                    ];
                }
            }
        }

        if ($dryRun) {
            return [
                'updated' => count($inventoryRows),
                'failed' => 0,
                'skipped' => $skipped,
                'price_updated' => count($priceRows),
                'message' => '[dry-run] Would update '.count($inventoryRows).' inventory row(s), '.count($priceRows).' price row(s).',
            ];
        }

        $updated = 0;
        $failed = 0;
        $priceUpdated = 0;

        if ($inventoryRows !== []) {
            Log::info('AlibabaInventorySyncService: pushing live Shopify qty to Alibaba', [
                'rows' => count($inventoryRows),
            ]);
            $invResult = $this->aliExpressApi->batchUpdateInventory($inventoryRows);
            $updated = (int) ($invResult['updated'] ?? 0);
            $noStock = array_fill_keys(array_map('strval', $invResult['unsupported_skus'] ?? []), true);
            $skipped += count($noStock);
            $failed = max(0, count($inventoryRows) - $updated - count($noStock));
            if ($updated > 0) {
                $failedSkus = array_fill_keys(array_map('strval', $invResult['failed_skus'] ?? []), true);
                $okRows = array_values(array_filter(
                    $inventoryRows,
                    static fn (array $row): bool => ! isset($failedSkus[(string) ($row['sku_code'] ?? '')])
                        && ! isset($noStock[(string) ($row['sku_code'] ?? '')])
                ));
                $this->updateLocalStock($okRows);
                $this->updateLocalPlatformQuantities($okRows);
            }
            if ($failed > 0) {
                Log::warning('AlibabaInventorySyncService: inventory batch failed', $invResult);
            }
        }

        if ($priceRows !== []) {
            $priceResult = $this->aliExpressApi->batchUpdatePrice($priceRows);
            if (! empty($priceResult['success'])) {
                $priceUpdated = count($priceRows);
                $this->updateLocalPrices($priceRows);
            } else {
                Log::warning('AlibabaInventorySyncService: price batch failed', $priceResult);
            }
        }

        return [
            'updated' => $updated,
            'failed' => $failed,
            'skipped' => $skipped,
            'price_updated' => $priceUpdated,
            'message' => "Inventory: {$updated} updated, {$failed} failed. Prices: {$priceUpdated} updated. Skipped: {$skipped}."
                .($failed > 0 && isset($invResult) ? ' '.trim((string) ($invResult['message'] ?? '')) : '')
                .$this->appendMismatchPass(!$dryRun && ($settings['inventory']['inventory_sync'] ?? false)),
        ];
    }

    protected function appendMismatchPass(bool $run): string
    {
        if (! $run) {
            return '';
        }

        $pass = app(MarketplaceMismatchInventoryPass::class)->run('alibaba');

        return ' '.$pass['message'];
    }

  /**
     * @param  array<string, mixed>  $pricingSettings
     */
    protected function applyPriceAdjustment(float $price, array $pricingSettings): float
    {
        if ($price <= 0) {
            return 0;
        }

        $value = (float) ($pricingSettings['adjustment_value'] ?? 0);
        if ($value <= 0) {
            return round($price, 2);
        }

        $method = $pricingSettings['adjustment_method'] ?? 'percent';
        $type = $pricingSettings['adjustment_type'] ?? 'increase';
        $delta = $method === 'fixed' ? $value : ($price * ($value / 100));
        $adjusted = $type === 'decrease' ? $price - $delta : $price + $delta;

        return round(max(0, $adjusted), 2);
    }

    /**
     * @param  array<int, string>  $skus
     * @param  array{store_url?: string, token?: string}|null  $shopifyConfig
     * @return array<string, int>
     */
    protected function fetchLiveShopifyQuantities(array $skus, ?array $shopifyConfig = null): array
    {
        $storeUrl = $this->normalizeStoreUrl((string) ($shopifyConfig['store_url'] ?? ''));
        $token = (string) ($shopifyConfig['token'] ?? '');

        if ($storeUrl === '' || $token === '') {
            $storeUrl = $this->normalizeStoreUrl((string) config('services.shopify.store_url', ''));
            $token = (string) (config('services.shopify.access_token') ?: config('services.shopify.password') ?: '');
        }

        if ($storeUrl === '' || $token === '') {
            return $this->shopifyApi->getInventoryQuantitiesBySku($skus);
        }

        $map = [];
        foreach ($skus as $sku) {
            $variantId = null;
            $local = ShopifySku::firstForProductSku($sku);
            if ($local && ! empty($local->variant_id)) {
                $variantId = (int) $local->variant_id;
            }

            if ($variantId) {
                try {
                    $response = Http::withHeaders([
                        'X-Shopify-Access-Token' => $token,
                    ])->timeout(30)->get("https://{$storeUrl}/admin/api/2024-01/variants/{$variantId}.json");

                    if ($response->successful()) {
                        $map[$sku] = (int) ($response->json('variant.inventory_quantity') ?? 0);
                        continue;
                    }
                } catch (\Throwable $e) {
                    Log::warning('AlibabaInventorySyncService: variant qty fetch failed', [
                        'sku' => $sku,
                        'variant_id' => $variantId,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            try {
                $response = Http::withHeaders([
                    'X-Shopify-Access-Token' => $token,
                ])->timeout(30)->get('https://'.$storeUrl.'/admin/api/2024-01/variants.json', [
                    'sku' => $sku,
                    'limit' => 1,
                ]);
                if ($response->successful()) {
                    $variants = $response->json('variants') ?? [];
                    if (is_array($variants) && $variants !== []) {
                        $map[$sku] = (int) ($variants[0]['inventory_quantity'] ?? 0);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('AlibabaInventorySyncService: sku qty fetch failed', [
                    'sku' => $sku,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $map;
    }

    protected function normalizeStoreUrl(string $url): string
    {
        return strtolower(rtrim(str_replace(['https://', 'http://'], '', trim($url)), '/'));
    }

    /**
     * @param  array<string, int>  $shopifyQty
     */
    protected function resolveShopifyQty(array $shopifyQty, string $sku): ?int
    {
        if (array_key_exists($sku, $shopifyQty)) {
            return (int) $shopifyQty[$sku];
        }

        $needle = strtoupper(trim($sku));
        foreach ($shopifyQty as $key => $qty) {
            if (strtoupper(trim((string) $key)) === $needle) {
                return (int) $qty;
            }
        }

        // The map may be keyed by the normalised SKU (spaces / hyphens), as the mismatch tab reads it.
        // Without this a SKU such as "DS CH YLW REST-LVR" counted as unknown and was never pushed.
        $found = MarketplaceListingStockResolver::qtyFromMap($shopifyQty, $sku);

        return $found === null ? null : (int) $found;
    }

    /**
     * @param  array<int, array{product_id: string, sku_code: string, inventory: int, shopify_qty?: int}>  $rows
     */
    protected function updateLocalStock(array $rows): void
    {
        if (! Schema::hasTable('alibaba_pricing_prices')) {
            return;
        }

        foreach ($rows as $row) {
            $sku = strtoupper(trim((string) $row['sku_code']));
            if ($sku === '') {
                continue;
            }
            AlibabaPricingPrice::updateOrCreate(
                ['sku' => $sku],
                ['ab_stock' => (int) $row['inventory']]
            );
        }
        MarketplaceListingsAfterPush::refresh('alibaba');
    }

    /**
     * Keep marketplace UI qty columns in sync after AE inventory push.
     *
     * @param  array<int, array{product_id: string, sku_code: string, inventory: int, shopify_qty?: int}>  $rows
     */
    protected function updateLocalPlatformQuantities(array $rows, bool $updateAeStock = true): void
    {
        foreach ($rows as $row) {
            $sku = trim((string) $row['sku_code']);
            if ($sku === '') {
                continue;
            }

            $aeQty = (int) $row['inventory'];
            $shopifyQty = array_key_exists('shopify_qty', $row) ? (int) $row['shopify_qty'] : $aeQty;

            // Never overwrite shopify_skus.available_to_sell — owned by SyncShopifyLiveInventory.

            if (Schema::hasTable('product_stock_mappings')) {
                $payload = ['inventory_shopify' => $shopifyQty];
                if ($updateAeStock && Schema::hasColumn('product_stock_mappings', 'inventory_alibaba')) {
                    $payload['inventory_alibaba'] = $aeQty;
                }
                ProductStockMapping::query()
                    ->where(function ($q) use ($sku) {
                        $q->where('sku', $sku)->orWhere('sku', strtoupper($sku));
                    })
                    ->update($payload);
            }
        }
    }

    /**
     * @param  array<int, array{product_id: string, sku_code: string, price: float|string}>  $rows
     */
    protected function updateLocalPrices(array $rows): void
    {
        foreach ($rows as $row) {
            $sku = (string) $row['sku_code'];
            AlibabaMetric::query()
                ->where('sku', $sku)
                ->update(['price' => (float) $row['price']]);

            if (Schema::hasTable('alibaba_pricing_prices')) {
                AlibabaPricingPrice::updateOrCreate(
                    ['sku' => strtoupper(trim($sku))],
                    ['price' => (float) $row['price']]
                );
            }
        }
    }
}
