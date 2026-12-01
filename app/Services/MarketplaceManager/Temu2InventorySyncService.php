<?php

namespace App\Services\MarketplaceManager;

use App\Models\MarketplaceSyncSettings;
use App\Models\ProductMaster;
use App\Models\ProductStockMapping;
use App\Models\ShopifySku;
use App\Models\Temu2Metric;
use App\Support\Marketplace\Temu2Nroi;
use App\Services\ShopifyApiService;
use App\Services\Temu2ApiService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class Temu2InventorySyncService
{
    public function __construct(
        protected Temu2ApiService $temuApi,
        protected ShopifyApiService $shopifyApi
    ) {}

    public function syncFromShopify(bool $dryRun = false): array
    {
        return $this->syncAllFromShopify($dryRun);
    }

    /**
     * @param  array<int, string>  $skus
     * @param  array{store_url?: string, token?: string}|null  $shopifyConfig
     * @param  bool  $exactShopifyQty  When true (mismatch button / mismatch pass), push the
     *                                 listings Shopify qty with no percent or max cap.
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

        if (! $this->temuApi->isConfigured()) {
            return ['updated' => 0, 'failed' => 0, 'skipped' => 0, 'message' => 'Temu 2 API credentials missing.'];
        }

        $settings = MarketplaceSyncSettings::getFor('temu2');
        $qtyPercent = max(0, min(100, (int) ($settings['inventory']['quantity_calc_percent'] ?? 100)));
        $maxQty = $settings['inventory']['max_quantity'] ?? null;
        $qtyOffset = MarketplaceLiveInventoryRules::normalizeOffset($settings['inventory']['quantity_offset'] ?? 0);

        $fetchSkus = $skus;
        $wantedNorms = [];
        foreach ($skus as $sku) {
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            if ($norm !== '') {
                $wantedNorms[$norm] = true;
                if ($norm !== $sku) {
                    $fetchSkus[] = $norm;
                }
            }
        }
        $fetchSkus = array_values(array_unique($fetchSkus));

        $shopifyQty = app(ShopifyQtySource::class)->fetchQuantitiesForPush(
            $fetchSkus,
            fn (array $need) => $this->fetchLiveShopifyQuantities($need, $shopifyConfig)
        );

        $shopifyQty = MarketplaceLiveInventoryRules::applyListingsShopifyQtyForPush(
            $shopifyQty,
            $fetchSkus,
            $exactShopifyQty
        );

        $metrics = Temu2Metric::query()
            ->whereNotNull('goods_id')
            ->where('sku', '!=', '')
            ->whereColumn('sku', '!=', 'goods_id')
            ->get()
            ->filter(function (Temu2Metric $metric) use ($wantedNorms, $skus) {
                $raw = (string) $metric->sku;
                if (in_array($raw, $skus, true)) {
                    return true;
                }
                $norm = ShopifySku::normalizeSkuForShopifyLookup($raw);

                return $norm !== '' && isset($wantedNorms[$norm]);
            })
            ->values();

        $apiItems = [];
        $skipped = 0;
        $zeroedLowNroi = 0;

        // Temu 2 rule: a SKU whose NROI% at its Temu 2 price is below 30% is kept at 0 inventory.
        $productsBySku = [];
        foreach ($metrics->pluck('sku')->map(static fn ($s) => trim((string) $s))->unique()->chunk(500) as $chunk) {
            foreach (ProductMaster::query()->whereIn('sku', $chunk->all())->get() as $pm) {
                $productsBySku[strtoupper(trim((string) $pm->sku))] = $pm;
            }
        }

        // Listing Temu 2 "Auto Push" (when ON): the exact SKU set that page shows as NROI% < 30 stays at 0 here too.
        // This sync judged NROI from the synced base price only, so SKUs the page flags (sheet price / Std Prc) were
        // being pushed back to full Shopify stock every 15 min / 4 h.
        $autoOn = Temu2LowNroiAutoPush::isEnabled();
        $autoLow = $autoOn ? Temu2LowNroiAutoPush::lowSkuSet() : [];

        foreach ($metrics as $metric) {
            $sku = (string) $metric->sku;
            $goodsId = (string) $metric->goods_id;
            if (! MarketplaceLiveInventoryRules::isLinked($goodsId, $sku)) {
                $skipped++;
                continue;
            }

            $shopifyStock = $this->resolveShopifyQty($shopifyQty, $sku);
            foreach ($skus as $requested) {
                if ($shopifyStock !== null) {
                    break;
                }
                if (ShopifySku::normalizeSkuForShopifyLookup($requested)
                    === ShopifySku::normalizeSkuForShopifyLookup($sku)) {
                    $shopifyStock = $this->resolveShopifyQty($shopifyQty, $requested);
                }
            }
            if ($shopifyStock === null) {
                $skipped++;
                continue;
            }

            $qty = MarketplaceLiveInventoryRules::qtyFromLiveShopify($shopifyStock, $qtyPercent, $maxQty, $qtyOffset);

            $pm = $productsBySku[strtoupper($sku)] ?? null;
            $livePrice = (float) ($metric->base_price ?? 0);
            // With Auto Push ON the Listing Temu 2 page's own NROI% < 30 set (below) is the only zeroing rule, so no
            // other SKU is touched by this older, differently-priced check.
            if (! $autoOn && $pm && $livePrice > 0) {
                try {
                    if (Temu2Nroi::isLow(Temu2Nroi::forProduct($pm, $livePrice))) {
                        if ($qty > 0) {
                            $zeroedLowNroi++;
                        }
                        $qty = 0;
                    }
                } catch (\Throwable $e) {
                    Log::warning('Temu2InventorySync: NROI check failed, using normal qty', ['sku' => $sku, 'error' => $e->getMessage()]);
                }
            }

            if ($autoLow !== [] && (isset($autoLow[strtoupper(trim($sku))]) || isset($autoLow[strtoupper(ShopifySku::normalizeSkuForShopifyLookup($sku))]))) {
                if ($qty > 0) {
                    $zeroedLowNroi++;
                }
                $qty = 0;
            }

            $apiItems[] = [
                'goods_id' => $goodsId,
                'sku_id' => $metric->sku_id,
                'sku' => $sku,
                'quantity' => $qty,
            ];
        }

        if ($apiItems === []) {
            return [
                'updated' => 0,
                'failed' => 0,
                'skipped' => $skipped,
                'message' => 'No linked Temu 2 SKUs found for inventory sync.',
            ];
        }

        $bulk = $this->temuApi->updateItemInventoryBulk($apiItems);
        $this->persistLocalStock(MarketplaceListingsAfterPush::acceptedRows($apiItems, $bulk));

        return [
            'updated' => (int) ($bulk['pushed'] ?? 0),
            'failed' => (int) ($bulk['failed'] ?? 0),
            'skipped' => $skipped,
            'message' => ($bulk['message'] ?? ('Pushed '.count($apiItems).' inventory row(s) to Temu 2.'))
                .($zeroedLowNroi > 0 ? " {$zeroedLowNroi} SKU(s) sent as 0 (NROI below ".Temu2Nroi::LOW_BELOW.'%).' : ''),
        ];
    }

    /**
     * Set these SKUs to 0 inventory on Temu 2 (the Listing Temu 2 "Auto Push" for NROI% below 30).
     * Only SKUs with a Temu 2 goods id are touched; nothing is read from or pushed to Shopify.
     *
     * @param  array<int, string>  $skus
     * @param  bool  $preview  count what would be sent, push nothing
     * @param  bool  $skipAlreadyZero  leave SKUs alone whose synced Temu 2 quantity is already 0
     * @return array{linked: int, updated: int, failed: int, skipped: int, message: string, skus: list<string>}
     */
    public function zeroSkus(array $skus, bool $preview = false, bool $skipAlreadyZero = false): array
    {
        $wantedNorms = [];
        $wantedRaw = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $wantedRaw[$sku] = true;
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            if ($norm !== '') {
                $wantedNorms[$norm] = true;
            }
        }
        if ($wantedRaw === []) {
            return ['linked' => 0, 'updated' => 0, 'failed' => 0, 'skipped' => 0, 'message' => 'No SKUs to set to 0.', 'skus' => []];
        }

        $items = [];
        $seen = [];
        $alreadyZero = 0;
        foreach (Temu2Metric::query()
            ->whereNotNull('goods_id')
            ->where('sku', '!=', '')
            ->whereColumn('sku', '!=', 'goods_id')
            ->get() as $metric) {
            $raw = trim((string) $metric->sku);
            $norm = ShopifySku::normalizeSkuForShopifyLookup($raw);
            if (! isset($wantedRaw[$raw]) && ! ($norm !== '' && isset($wantedNorms[$norm]))) {
                continue;
            }
            $goodsId = (string) $metric->goods_id;
            if (! MarketplaceLiveInventoryRules::isLinked($goodsId, $raw)) {
                continue;
            }
            $key = strtoupper($raw);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            if ($skipAlreadyZero && $metric->quantity !== null && $metric->quantity !== '' && is_numeric($metric->quantity) && (int) $metric->quantity === 0) {
                $alreadyZero++;
                continue;
            }
            $items[] = ['goods_id' => $goodsId, 'sku_id' => $metric->sku_id, 'sku' => $raw, 'quantity' => 0];
        }

        $skipped = max(0, count($wantedRaw) - count($items));
        $zeroNote = $alreadyZero > 0 ? ' '.$alreadyZero.' already at 0.' : '';
        $skuList = array_map(static fn (array $i) => (string) $i['sku'], $items);
        if ($preview || $items === []) {
            return [
                'linked' => count($items),
                'updated' => 0,
                'failed' => 0,
                'skipped' => $skipped,
                'message' => ($items === [] ? ($alreadyZero > 0 ? 'Nothing to change.' : 'None of these SKUs has a Temu 2 listing to update.') : count($items).' SKU(s) would be set to 0 inventory on Temu 2.').$zeroNote,
                'skus' => $skuList,
            ];
        }

        if (! $this->temuApi->isConfigured()) {
            return ['linked' => count($items), 'updated' => 0, 'failed' => 0, 'skipped' => $skipped, 'message' => 'Temu 2 API credentials missing.', 'skus' => $skuList];
        }

        $bulk = $this->temuApi->updateItemInventoryBulk($items);
        $this->persistLocalStock(MarketplaceListingsAfterPush::acceptedRows($items, $bulk));

        return [
            'linked' => count($items),
            'updated' => (int) ($bulk['pushed'] ?? 0),
            'failed' => (int) ($bulk['failed'] ?? 0),
            'skipped' => $skipped,
            'message' => (string) ($bulk['message'] ?? ('Set '.count($items).' SKU(s) to 0 inventory on Temu 2.')).$zeroNote,
            'skus' => $skuList,
        ];
    }
    /**
     * @return array{updated: int, failed: int, skipped: int, message: string}
     */
    public function syncAllFromShopify(bool $dryRun = false): array
    {
        $settings = MarketplaceSyncSettings::getFor('temu2');
        if (! ($settings['inventory']['inventory_sync'] ?? false) && ! ($settings['pricing']['price_sync'] ?? false)) {
            return [
                'updated' => 0,
                'failed' => 0,
                'skipped' => 0,
                'message' => 'Inventory/price sync disabled in Temu 2 settings.',
            ];
        }

        if (! $this->temuApi->isConfigured()) {
            return [
                'updated' => 0,
                'failed' => 0,
                'skipped' => 0,
                'message' => 'Temu 2 API credentials missing.',
            ];
        }

        $skus = Temu2Metric::query()
            ->whereNotNull('sku')
            ->whereNotNull('goods_id')
            ->where('sku', '!=', '')
            ->whereColumn('sku', '!=', 'goods_id')
            ->pluck('sku')
            ->map(static fn ($s) => trim((string) $s))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($skus === []) {
            return [
                'updated' => 0,
                'failed' => 0,
                'skipped' => 0,
                'message' => 'No linked Temu 2 SKUs. Run Sync Temu 2 link map first.',
            ];
        }

        if ($dryRun) {
            return [
                'updated' => 0,
                'failed' => 0,
                'skipped' => 0,
                'message' => '[dry-run] Would sync '.count($skus).' linked SKU(s).',
            ];
        }

        $result = $this->syncSkusFromShopify($skus);
        $pass = app(MarketplaceMismatchInventoryPass::class)->run('temu2');
        $result['message'] = ($result['message'] ?? '').' '.($pass['message'] ?? '');

        return $result;
    }

    /**
     * @param  array<int, string>  $skus
     * @param  array{store_url?: string, token?: string}|null  $shopifyConfig
     * @return array<string, int>
     */
    protected function fetchLiveShopifyQuantities(array $skus, ?array $shopifyConfig = null): array
    {
        try {
            if ($shopifyConfig) {
                return $this->shopifyApi->getInventoryQuantitiesBySku($skus, $shopifyConfig);
            }

            return $this->shopifyApi->getInventoryQuantitiesBySku($skus);
        } catch (\Throwable $e) {
            Log::warning('Temu2InventorySyncService: live Shopify fetch failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * @param  array<string, int>  $map
     */
    protected function resolveShopifyQty(array $map, string $sku): ?int
    {
        $upper = strtoupper(trim($sku));
        if (array_key_exists($upper, $map)) {
            return (int) $map[$upper];
        }
        $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
        if ($norm !== '' && array_key_exists($norm, $map)) {
            return (int) $map[$norm];
        }

        return null;
    }

    /**
     * @param  array<int, array{goods_id: string, sku_id?: mixed, sku: string, quantity: int}>  $rows
     */
    protected function persistLocalStock(array $rows): void
    {
        foreach ($rows as $row) {
            $sku = (string) $row['sku'];
            $qty = (int) $row['quantity'];
            Temu2Metric::query()
                ->where('sku', $sku)
                ->orWhere('sku', strtoupper($sku))
                ->update(['quantity' => $qty]);

            if (Schema::hasTable('product_stock_mappings')
                && Schema::hasColumn('product_stock_mappings', 'inventory_temu2')) {
                ProductStockMapping::query()
                    ->where('sku', $sku)
                    ->update(['inventory_temu2' => (string) $qty]);
            }
        }
        MarketplaceListingsAfterPush::refresh('temu2');
    }
}
