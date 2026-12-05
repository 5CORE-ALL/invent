<?php

namespace App\Services\MarketplaceManager;

use App\Models\SheinListingStatus;
use App\Models\SheinMetric;
use App\Models\SheinMmMetric;
use App\Models\SheinPricingPrice;
use App\Models\ShopifySku;
use App\Services\SheinApiService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Live listing helpers for Shein listings UI.
 * Stock from shein_pricing_prices.shein_stock; product_id from shein_metric / shein_metrics.shein_sku_code.
 */
final class SheinLiveListingsService
{
    public const CACHE_KEY = 'mm.shein.live_listings.v2';

    public const CACHE_TTL_SECONDS = 7200;

    /** UI state buckets. */
    public const STATUS_TYPES = [
        'active',
        'inactive',
    ];

    /**
     * @return array<int, array{product_id: string, sku: string, state: string, inventory: int|null, title: ?string, price: ?float}>
     */
    public function all(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            try {
                Cache::forget(self::CACHE_KEY);
            } catch (\Throwable $e) {
                // ignore
            }
        }

        try {
            $rows = Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, function () {
                return $this->fetchFromLocal();
            });

            return MarketplacePortalInactiveCount::applyToLiveRows(
                'shein',
                $this->markMissingFromShein($this->withListedNullInventoryRows(is_array($rows) ? $rows : []))
            );
        } catch (\Throwable $e) {
            Log::warning('SheinLiveListingsService: cache unavailable', ['error' => $e->getMessage()]);

            return MarketplacePortalInactiveCount::applyToLiveRows(
                'shein',
                $this->markMissingFromShein($this->withListedNullInventoryRows($this->fetchFromLocal()))
            );
        }
    }

    /**
     * @return array<int, array{product_id: string, sku: string, state: string, inventory: int|null, title: ?string, price: ?float}>|null
     */
    public function peekCached(): ?array
    {
        try {
            $cached = Cache::get(self::CACHE_KEY);

            return is_array($cached)
                ? MarketplacePortalInactiveCount::applyToLiveRows('shein', $this->markMissingFromShein($this->withListedNullInventoryRows($cached)))
                : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Our local rows keep a listing forever with its last saved qty, even after Shein removed it.
     * A row whose saved Shein id is an SKC name missing from Shein's full product list is not a listing:
     * no skuCode exists to push to, so it can never sync. Mark it missing (absent) so it leaves the
     * mismatch tabs and counts as "Not on Shein". Needs a complete product-list read; otherwise no change.
     *
     * @param  array<int, mixed>  $rows
     * @return array<int, mixed>
     */
    protected function markMissingFromShein(array $rows): array
    {
        $known = SheinApiService::knownSkcNames();
        if ($known === null) {
            return $rows;
        }
        foreach ($rows as $i => $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['product_id'] ?? ''));
            if ($id === '' || strcasecmp($id, trim((string) ($row['sku'] ?? ''))) === 0) {
                continue;
            }
            if (SheinApiService::looksLikeSkcName($id) && ! isset($known[strtoupper($id)])) {
                $rows[$i]['state'] = 'missing';
            }
        }

        return $rows;
    }

    public function clearCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /**
     * @param  array<int, string>  $productIds  Shein skuCodes and/or seller SKUs
     * @return array<string, array{product_id: string, sku: string, state: string, inventory: int|null, title: ?string, price: ?float}>
     */
    public function liveDetailsByProductIds(array $productIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn ($id) => trim((string) $id),
            $productIds
        ), static fn ($id) => $id !== '')));

        if ($ids === []) {
            return [];
        }

        $all = $this->all();
        $out = [];
        foreach ($all as $row) {
            if (in_array($row['product_id'], $ids, true) || in_array($row['sku'], $ids, true)) {
                $out[$row['product_id']] = $row;
                $out[$row['sku']] = $row;
            }
        }

        return $out;
    }

    /**
     * @return array<int, array{product_id: string, sku: string, state: string, inventory: int|null, title: ?string, price: ?float}>
     */
    protected function fetchFromLocal(): array
    {
        if (! Schema::hasTable('shein_pricing_prices')) {
            return $this->withListedNullInventoryRows([]);
        }

        $mmBySku = [];
        if (Schema::hasTable('shein_metric')) {
            SheinMmMetric::query()
                ->whereNotNull('sku')
                ->get(['sku', 'product_id', 'product_name'])
                ->each(function (SheinMmMetric $m) use (&$mmBySku) {
                    $this->indexBySku($mmBySku, trim((string) $m->sku), $m);
                });
        }

        $cacheBySku = [];
        if (Schema::hasTable('shein_metrics')) {
            SheinMetric::query()
                ->whereNotNull('sku')
                ->get(['sku', 'shein_sku_code', 'product_name', 'status', 'inventory'])
                ->each(function (SheinMetric $m) use (&$cacheBySku) {
                    $this->indexBySku($cacheBySku, trim((string) $m->sku), $m);
                });
        }

        $out = [];
        SheinPricingPrice::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->orderBy('id')
            ->chunkById(500, function ($chunk) use (&$out, $mmBySku, $cacheBySku) {
                foreach ($chunk as $row) {
                    $sku = trim((string) $row->sku);
                    $parsed = $this->mapPricingRow(
                        $row,
                        $this->lookupBySku($mmBySku, $sku),
                        $this->lookupBySku($cacheBySku, $sku)
                    );
                    if ($parsed !== null) {
                        $out[] = $parsed;
                    }
                }
            });

        return $this->withListedNullInventoryRows($out);
    }

    /**
     * Pending Hub listings often have `--` qty and no shein_pricing_prices row.
     * Keep them in the live map as active + null inventory so they classify as mismatch.
     *
     * @param  array<int, array{product_id?: string, sku?: string, state?: string, inventory?: int|null, title?: ?string, price?: ?float}>  $rows
     * @return array<int, array{product_id: string, sku: string, state: string, inventory: int|null, title: ?string, price: ?float}>
     */
    protected function withListedNullInventoryRows(array $rows): array
    {
        $have = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $have[strtoupper($sku)] = true;
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            if ($norm !== '') {
                $have[$norm] = true;
            }
        }

        $listed = SheinListingStatus::listedSellerSkus();
        $hints = $listed === [] ? [] : SheinListingStatus::skuCodeHintsForSellerSkus($listed);
        foreach ($listed as $sku) {
            $upper = strtoupper($sku);
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            if (isset($have[$upper]) || ($norm !== '' && isset($have[$norm]))) {
                continue;
            }
            $have[$upper] = true;
            if ($norm !== '') {
                $have[$norm] = true;
            }
            $productId = trim((string) ($hints[$sku] ?? $sku));
            $rows[] = [
                'product_id' => $productId !== '' ? $productId : $sku,
                'sku' => $sku,
                'state' => 'active',
                'inventory' => null,
                'title' => null,
                'price' => null,
            ];
        }

        return $rows;
    }

    /**
     * @return array{product_id: string, sku: string, state: string, inventory: int|null, title: ?string, price: ?float}|null
     */
    protected function mapPricingRow(SheinPricingPrice $row, ?SheinMmMetric $mm, ?SheinMetric $cache): ?array
    {
        $sku = trim((string) $row->sku);
        if ($sku === '') {
            return null;
        }

        $sheinCode = trim((string) ($mm?->product_id ?? $cache?->shein_sku_code ?? ''));
        if ($sheinCode === '' || $sheinCode === $sku) {
            $sheinCode = trim((string) ($cache?->shein_sku_code ?? ''));
        }
        $productId = $sheinCode !== '' ? $sheinCode : $sku;

        $status = strtolower(trim((string) ($cache?->status ?? '')));
        if (in_array($status, ['inactive', 'disabled', 'delisted', 'deleted'], true)) {
            $isActive = false;
        } elseif (in_array($status, ['active', 'live', 'onselling', 'on_selling'], true)) {
            $isActive = true;
        } elseif ($status === '') {
            $isActive = null;
        } else {
            $isActive = MarketplacePortalStatusTabs::bucket($status) === 'active';
        }

        $inv = $row->shein_stock !== null
            ? (int) $row->shein_stock
            : ($cache?->inventory !== null ? (int) $cache->inventory : null);

        $price = $row->special_offer_price ?? $row->price ?? null;
        $title = $mm?->product_name ?? $cache?->product_name ?? null;

        return [
            'product_id' => $productId,
            'sku' => $sku,
            'state' => $isActive === null ? 'other' : ($isActive ? 'active' : 'inactive'),
            'inventory' => $inv,
            'title' => $title,
            'price' => $price !== null ? (float) $price : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $bySku
     */
    protected function indexBySku(array &$bySku, string $sku, mixed $row): void
    {
        if ($sku === '') {
            return;
        }
        $bySku[$sku] = $row;
        $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
        if ($norm !== '' && ! isset($bySku[$norm])) {
            $bySku[$norm] = $row;
        }
    }

    /**
     * @param  array<string, mixed>  $bySku
     */
    protected function lookupBySku(array $bySku, string $sku): mixed
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }
        if (isset($bySku[$sku])) {
            return $bySku[$sku];
        }
        $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);

        return $norm !== '' ? ($bySku[$norm] ?? null) : null;
    }
}
