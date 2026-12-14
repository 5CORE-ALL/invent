<?php

namespace App\Services\MarketplaceManager;

use App\Models\AliexpressPricingPrice;
use App\Models\ProductStockMapping;
use App\Models\ReverbPricingPrice;
use App\Models\ShopifySku;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Single source for listing INDEX + DETAIL stock columns so Shopify qty and
 * marketplace qty stay consistent across pages.
 *
 * Marketplace lookup order:
 *   1) channel stock cache (*_pricing_prices, or faire_metric.inventory for Faire API)
 *   2) product_stock_mappings.inventory_* (not used for Faire — API only)
 *   3) reverb_products.remaining_inventory (Reverb only)
 */
final class MarketplaceListingStockResolver
{
    public const CHANNEL_REVERB = 'reverb';

    public const CHANNEL_ALIEXPRESS = 'aliexpress';

    public const CHANNEL_ALIBABA = 'alibaba';

    public const CHANNEL_NEWEGG = 'newegg';

    public const CHANNEL_SHEIN = 'shein';

    public const CHANNEL_AMAZON = 'amazon';

    public const CHANNEL_TOPDAWG = 'topdawg';

    public const CHANNEL_TEMU = 'temu';

    public const CHANNEL_TEMU2 = 'temu2';

    public const CHANNEL_TEMU3 = 'temu3';

    public const CHANNEL_PURCHASINGPOWER = 'purchasingpower';

    public const CHANNEL_WAYFAIR = 'wayfair';

    public const CHANNEL_BESTBUY = 'bestbuy';

    public const CHANNEL_MACY = 'macy';

    public const CHANNEL_DOBA = 'doba';

    public const CHANNEL_EBAY1 = 'ebay1';

    public const CHANNEL_EBAY2 = 'ebay2';

    public const CHANNEL_EBAY3 = 'ebay3';

    public const CHANNEL_FAIRE = 'faire';

    public const CHANNEL_TIKTOK = 'tiktok';

    public const CHANNEL_TIKTOK2 = 'tiktok2';

    public const CHANNEL_PLS = 'pls';

    public const CHANNEL_B5CB2B = 'b5cb2b';

    public static function shopifyQtyFromRow(?ShopifySku $row): ?int
    {
        if (! $row) {
            return null;
        }

        // CP Master Inv is shopify_skus.inv. Prefer it when it has stock so a
        // stale/zero available_to_sell does not zero marketplace listings.
        $inv = $row->inv ?? null;
        if ($inv !== null && $inv !== '' && is_numeric($inv) && (int) $inv > 0) {
            return (int) $inv;
        }

        foreach (['available_to_sell', 'inv', 'on_hand'] as $col) {
            $raw = $row->{$col} ?? null;
            if ($raw === null || $raw === '') {
                continue;
            }
            if (is_numeric($raw)) {
                return (int) $raw;
            }
        }

        return null;
    }

    /**
     * Refresh one shopify_skus row from live Shopify (Ohio available, same qty every push uses).
     */
    public static function refreshShopifyRowFromLiveVariantApi(ShopifySku $row): ShopifySku
    {
        $variantId = preg_replace('/\D+/', '', (string) ($row->variant_id ?? ''));
        $sku = trim((string) ($row->sku ?? ''));
        $store = preg_replace('#^https?://#', '', rtrim((string) config('services.shopify.store_url'), '/'));
        $token = (string) (config('services.shopify.access_token') ?: config('services.shopify.password') ?: '');
        if ($store === '' || $token === '') {
            return $row;
        }

        $qty = null;

        if ($variantId !== '') {
            $upper = strtoupper($sku);
            $map = self::liveShopifyQtyByVariantGids($store, $token, ['gid://shopify/ProductVariant/'.$variantId => $upper]);
            if (array_key_exists($upper, $map)) {
                $qty = (int) $map[$upper];
            } elseif (count($map) === 1) {
                $qty = (int) reset($map);
            }
        }

        if ($qty === null && $sku !== '') {
            $qty = self::liveShopifyQtyBySkuGraphql($store, $token, $sku);
        }

        if ($qty === null) {
            return $row;
        }

        $row->available_to_sell = $qty;
        $row->inv = $qty;
        $row->on_hand = $qty;
        $row->save();

        // Keep listings-table catalog in sync with live Admin qty (avoids 165 vs 158 drift).
        self::writeThroughCatalogInventoryQuantity($sku, $variantId, $qty);

        return $row->fresh() ?? $row;
    }

    /**
     * Update shopify_catalog_variants.inventory_quantity for this SKU/variant.
     */
    protected static function writeThroughCatalogInventoryQuantity(string $sku, string $variantId, int $qty): void
    {
        if (! Schema::hasTable('shopify_catalog_variants')) {
            return;
        }

        $qty = max(0, $qty);
        $now = now();
        $updated = 0;

        if ($variantId !== '') {
            $updated = DB::table('shopify_catalog_variants')
                ->where('store', 'main')
                ->where('shopify_variant_id', $variantId)
                ->update([
                    'inventory_quantity' => $qty,
                    'updated_at' => $now,
                ]);
        }

        if ($updated === 0 && $sku !== '') {
            DB::table('shopify_catalog_variants')
                ->where('store', 'main')
                ->where(function ($q) use ($sku) {
                    $q->where('sku', $sku)
                        ->orWhereRaw('UPPER(sku) = ?', [strtoupper($sku)]);
                })
                ->update([
                    'inventory_quantity' => $qty,
                    'updated_at' => $now,
                ]);
        }
    }

    protected static function liveShopifyQtyBySkuGraphql(string $store, string $token, string $sku): ?int
    {
        $escaped = addslashes($sku);
        $locationGid = ShopifyOhioAvailableQty::locationGid();
        $selection = ShopifyOhioAvailableQty::variantSelection($locationGid);
        $query = <<<GQL
        query (\$q: String!) {
          productVariants(first: 5, query: \$q) {
            edges {
              node {
                sku
                inventoryQuantity
                {$selection}
              }
            }
          }
        }
        GQL;

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            try {
                $response = \Illuminate\Support\Facades\Http::withHeaders([
                    'X-Shopify-Access-Token' => $token,
                    'Content-Type' => 'application/json',
                ])->timeout(30)->post("https://{$store}/admin/api/2025-01/graphql.json", [
                    'query' => $query,
                    'variables' => ['q' => 'sku:'.$escaped],
                ]);
                if ($response->status() === 429) {
                    sleep(max(1, (int) ($response->header('Retry-After') ?: $attempt)));
                    continue;
                }
                if (! $response->successful()) {
                    return null;
                }
                $edges = $response->json('data.productVariants.edges') ?? [];
                $target = strtoupper(trim($sku));
                foreach ($edges as $edge) {
                    $node = $edge['node'] ?? [];
                    if (! is_array($node) || strtoupper(trim((string) ($node['sku'] ?? ''))) !== $target) {
                        continue;
                    }
                    $qty = ShopifyOhioAvailableQty::qtyFromVariantNode($node, $locationGid !== null);
                    if ($qty !== null) {
                        return $qty;
                    }
                }
            } catch (\Throwable $e) {
                return null;
            }

            return null;
        }

        return null;
    }

    /**
     * Batch live Shopify inventory for listing INDEX (current page only).
     * Uses GraphQL variant GIDs when variant_id exists, else SKU search.
     * Write-through updates shopify_skus so other screens stay warmer.
     *
     * @param  array<int, ShopifySku>  $rows
     * @return array<string, int> keyed by UPPER(trim(sku))
     */
    public static function liveShopifyQtyMapForRows(array $rows, bool $persist = true): array
    {
        $store = preg_replace('#^https?://#', '', rtrim((string) config('services.shopify.store_url'), '/'));
        $token = (string) (config('services.shopify.access_token') ?: config('services.shopify.password') ?: '');
        if ($store === '' || $token === '' || $rows === []) {
            return [];
        }

        $fallback = [];
        $gids = [];
        foreach ($rows as $row) {
            if (! $row instanceof ShopifySku) {
                continue;
            }
            $sku = trim((string) ($row->sku ?? ''));
            if ($sku === '') {
                continue;
            }
            $upper = strtoupper($sku);
            $dbQty = self::shopifyQtyFromRow($row);
            if ($dbQty !== null) {
                $fallback[$upper] = $dbQty;
            }
            $variantId = preg_replace('/\D+/', '', (string) ($row->variant_id ?? ''));
            if ($variantId !== '') {
                $gids['gid://shopify/ProductVariant/'.$variantId] = $upper;
            }
        }

        $fromLive = [];
        if ($gids !== []) {
            foreach (array_chunk($gids, 40, true) as $chunk) {
                foreach (self::liveShopifyQtyByVariantGids($store, $token, $chunk) as $upper => $qty) {
                    $fromLive[$upper] = $qty;
                }
            }
        }

        $needSku = [];
        foreach ($rows as $row) {
            if (! $row instanceof ShopifySku) {
                continue;
            }
            $sku = trim((string) ($row->sku ?? ''));
            if ($sku === '') {
                continue;
            }
            $upper = strtoupper($sku);
            if (! array_key_exists($upper, $fromLive)) {
                $needSku[$upper] = $sku;
            }
        }
        if ($needSku !== []) {
            foreach (array_chunk(array_values($needSku), 15) as $chunk) {
                foreach (self::liveShopifyQtyBySkuListGraphql($store, $token, $chunk) as $upper => $qty) {
                    $fromLive[$upper] = $qty;
                }
            }
        }

        // Live only — never blend in stale DB fallback after a successful live fetch.
        if ($fromLive !== []) {
            if ($persist) {
                foreach ($fromLive as $upper => $qty) {
                    ShopifySku::query()
                        ->whereRaw('UPPER(TRIM(sku)) = ?', [$upper])
                        ->update([
                            'available_to_sell' => $qty,
                            'inv' => $qty,
                            'on_hand' => $qty,
                            'updated_at' => now(),
                        ]);
                }
            }

            return $fromLive;
        }

        // Live fetch failed completely — last resort DB for display only.
        return $fallback;
    }

    /**
     * Public wrapper for live Shopify qty by SKU list (listings index / live catalogs).
     *
     * @param  list<string>  $skus
     * @return array<string, int> UPPER(sku) => qty
     */
    public static function liveShopifyQtyBySkuListGraphqlPublic(string $store, string $token, array $skus): array
    {
        return self::liveShopifyQtyBySkuListGraphql($store, $token, $skus);
    }

    /**
     * @param  array<string, string>  $gidToUpperSku
     * @return array<string, int>
     */
    protected static function liveShopifyQtyByVariantGids(string $store, string $token, array $gidToUpperSku): array
    {
        if ($gidToUpperSku === []) {
            return [];
        }

        $locationGid = ShopifyOhioAvailableQty::locationGid();
        $selection = ShopifyOhioAvailableQty::variantSelection($locationGid);
        $query = <<<GQL
        query (\$ids: [ID!]!) {
          nodes(ids: \$ids) {
            ... on ProductVariant {
              id
              sku
              inventoryQuantity
              {$selection}
            }
          }
        }
        GQL;

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            try {
                $response = \Illuminate\Support\Facades\Http::withHeaders([
                    'X-Shopify-Access-Token' => $token,
                    'Content-Type' => 'application/json',
                ])->timeout(45)->post("https://{$store}/admin/api/2025-01/graphql.json", [
                    'query' => $query,
                    'variables' => ['ids' => array_keys($gidToUpperSku)],
                ]);
                if ($response->status() === 429) {
                    sleep(max(1, (int) ($response->header('Retry-After') ?: $attempt)));
                    continue;
                }
                if (! $response->successful()) {
                    return [];
                }
                $out = [];
                foreach ($response->json('data.nodes') ?? [] as $node) {
                    if (! is_array($node) || ! array_key_exists('inventoryQuantity', $node)) {
                        continue;
                    }
                    $qty = ShopifyOhioAvailableQty::qtyFromVariantNode($node, $locationGid !== null);
                    if ($qty === null) {
                        continue;
                    }
                    $sku = strtoupper(trim((string) ($node['sku'] ?? '')));
                    $id = (string) ($node['id'] ?? '');
                    $upper = $sku !== '' ? $sku : ($gidToUpperSku[$id] ?? '');
                    if ($upper === '') {
                        continue;
                    }
                    $out[$upper] = $qty;
                }

                return $out;
            } catch (\Throwable $e) {
                return [];
            }
        }

        return [];
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, int>
     */
    protected static function liveShopifyQtyBySkuListGraphql(string $store, string $token, array $skus): array
    {
        if ($skus === []) {
            return [];
        }
        $parts = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $parts[] = 'sku:'.json_encode($sku);
        }
        if ($parts === []) {
            return [];
        }

        $locationGid = ShopifyOhioAvailableQty::locationGid();
        $selection = ShopifyOhioAvailableQty::variantSelection($locationGid);
        $query = <<<GQL
        query (\$q: String!) {
          productVariants(first: 50, query: \$q) {
            edges {
              node {
                sku
                inventoryQuantity
                {$selection}
              }
            }
          }
        }
        GQL;

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            try {
                $response = \Illuminate\Support\Facades\Http::withHeaders([
                    'X-Shopify-Access-Token' => $token,
                    'Content-Type' => 'application/json',
                ])->timeout(45)->post("https://{$store}/admin/api/2025-01/graphql.json", [
                    'query' => $query,
                    'variables' => ['q' => implode(' OR ', $parts)],
                ]);
                if ($response->status() === 429) {
                    sleep(max(1, (int) ($response->header('Retry-After') ?: $attempt)));
                    continue;
                }
                if (! $response->successful()) {
                    return [];
                }
                $wanted = [];
                foreach ($skus as $sku) {
                    $wanted[strtoupper(trim((string) $sku))] = true;
                }
                $out = [];
                foreach ($response->json('data.productVariants.edges') ?? [] as $edge) {
                    $node = $edge['node'] ?? [];
                    if (! is_array($node)) {
                        continue;
                    }
                    $sku = strtoupper(trim((string) ($node['sku'] ?? '')));
                    if ($sku === '' || ! isset($wanted[$sku])) {
                        continue;
                    }
                    $qty = ShopifyOhioAvailableQty::qtyFromVariantNode($node, $locationGid !== null);
                    if ($qty === null) {
                        continue;
                    }
                    $out[$sku] = $qty;
                }

                return $out;
            } catch (\Throwable $e) {
                return [];
            }
        }

        return [];
    }

    /**
     * Qty map for listings fallback: shopify_skus.available_to_sell first,
     * then catalog variants if the live SKU column is missing.
     *
     * @param  array<int, ShopifySku>  $rows
     * @return array<string, int> keyed by UPPER(trim(sku))
     */
    public static function dbShopifyQtyMapForRows(array $rows): array
    {
        $skus = [];
        foreach ($rows as $row) {
            if ($row instanceof ShopifySku) {
                $sku = trim((string) ($row->sku ?? ''));
                if ($sku !== '') {
                    $skus[] = $sku;
                }
            }
        }

        $out = self::liveSkuShopifyQtyMapForSkus($skus);

        foreach ($rows as $row) {
            if (! $row instanceof ShopifySku) {
                continue;
            }
            $sku = trim((string) ($row->sku ?? ''));
            if ($sku === '') {
                continue;
            }
            $upper = strtoupper($sku);
            if (array_key_exists($upper, $out)) {
                continue;
            }
            $qty = self::shopifyQtyFromRow($row);
            if ($qty !== null) {
                $out[$upper] = $qty;
            }
        }

        if ($out === []) {
            $out = self::catalogShopifyQtyMapForSkus($skus);
        } else {
            foreach (self::catalogShopifyQtyMapForSkus($skus) as $upper => $qty) {
                if (! array_key_exists($upper, $out)) {
                    $out[$upper] = $qty;
                }
            }
        }

        return $out;
    }

    /**
     * Listings Shopify Qty SoT: shopify_skus.available_to_sell / inv / on_hand
     * (written by SyncShopifyLiveInventory / Ohio live sync — not catalog variants).
     * Keys: UPPER(trim(sku)) and normalizeSkuForShopifyLookup(sku).
     *
     * @param  array<int, string>  $skus
     * @return array<string, int>
     */
    public static function liveSkuShopifyQtyMapForSkus(array $skus): array
    {
        $skus = array_values(array_unique(array_filter(array_map(
            static fn ($s) => trim((string) $s),
            $skus
        ))));
        if ($skus === [] || ! Schema::hasTable('shopify_skus')) {
            return [];
        }

        $lookup = [];
        foreach ($skus as $sku) {
            $lookup[$sku] = true;
            $lookup[strtoupper($sku)] = true;
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            if ($norm !== '') {
                $lookup[$norm] = true;
            }
        }
        $lookup = array_keys($lookup);

        $out = [];
        $rows = collect();
        foreach (array_chunk($lookup, 400) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $rows = $rows->concat(ShopifySku::query()
                ->whereRaw('UPPER(TRIM(sku)) in ('.$placeholders.')', array_map('strtoupper', $chunk))
                ->get(['sku', 'available_to_sell', 'inv', 'on_hand']));
        }

        foreach ($rows as $row) {
            $qty = self::shopifyQtyFromRow($row);
            if ($qty === null) {
                continue;
            }
            $raw = (string) $row->sku;
            $upper = strtoupper(trim($raw));
            $norm = ShopifySku::normalizeSkuForShopifyLookup($raw);
            // Exact SKU (ND 58) must beat a hyphen alias (ND-58) on the shared norm key.
            if ($upper !== '' && $upper === $norm) {
                self::putOverwrite($out, $raw, $qty);
            } else {
                self::put($out, $raw, $qty);
            }
        }

        return $out;
    }

    /**
     * Full-map version for mismatch classification (all linked SKUs).
     *
     * @return array<string, int> normalized SKU => qty
     */
    public static function liveSkuShopifyInventoryByNorm(): array
    {
        if (! Schema::hasTable('shopify_skus')) {
            return [];
        }

        $out = [];
        ShopifySku::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->orderBy('id')
            ->chunkById(1000, function ($rows) use (&$out) {
                foreach ($rows as $row) {
                    $n = ShopifySku::normalizeSkuForShopifyLookup((string) ($row->sku ?? ''));
                    if ($n === '') {
                        continue;
                    }
                    $qty = self::shopifyQtyFromRow($row);
                    if ($qty === null) {
                        continue;
                    }
                    if (! isset($out[$n]) || $qty > $out[$n]) {
                        $out[$n] = $qty;
                    }
                }
            });

        return $out;
    }

    /**
     * Qty from shopify_catalog_variants (Refresh Shopify + inventory/product webhooks).
     * No Admin API. Keys are UPPER(trim(sku)).
     *
     * @param  array<int, string>  $skus
     * @return array<string, int>
     */
    public static function catalogShopifyQtyMapForSkus(array $skus): array
    {
        $skus = array_values(array_unique(array_filter(array_map(
            static fn ($s) => trim((string) $s),
            $skus
        ))));
        if ($skus === [] || ! Schema::hasTable('shopify_catalog_variants')) {
            return [];
        }

        $out = [];
        $rows = DB::table('shopify_catalog_variants')
            ->where('store', 'main')
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->where(function ($q) use ($skus) {
                $q->whereIn('sku', $skus);
                foreach ($skus as $sku) {
                    $q->orWhereRaw('UPPER(sku) = ?', [strtoupper($sku)]);
                }
            })
            ->get(['sku', 'inventory_quantity']);

        foreach ($rows as $row) {
            $upper = strtoupper(trim((string) ($row->sku ?? '')));
            if ($upper === '' || $row->inventory_quantity === null || $row->inventory_quantity === '') {
                continue;
            }
            $qty = (int) $row->inventory_quantity;
            if (! isset($out[$upper]) || $qty > $out[$upper]) {
                $out[$upper] = $qty;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, int>  $liveMap
     */
    public static function shopifyQtyFromLiveMapOrRow(array $liveMap, ?ShopifySku $row, string $sku = ''): ?int
    {
        $key = strtoupper(trim($sku !== '' ? $sku : (string) ($row->sku ?? '')));
        if ($key !== '' && array_key_exists($key, $liveMap)) {
            return $liveMap[$key];
        }

        return self::shopifyQtyFromRow($row);
    }

    /**
     * Re-check mismatch SKUs with the same live qty sources the listings table shows.
     * Moves live qty-matched SKUs into matched; live Shopify <= 0 into zero.
     * SKUs with missing live data stay in mismatch.
     *
     * @param  list<string>  $matched
     * @param  list<string>  $mismatch
     * @param  list<string>  $zero
     * @param  array<string, int>  $liveShopifyByUpper  UPPER(sku) => qty
     * @param  array<string, int>  $liveMpByUpper  UPPER/norm sku => marketplace qty
     * @return array{matched: list<string>, mismatch: list<string>, zero: list<string>}
     */
    public static function reconcileLinkedTabsWithLiveQty(
        array $matched,
        array $mismatch,
        array $zero,
        array $liveShopifyByUpper,
        array $liveMpByUpper,
        ?string $marketplace = null
    ): array {
        if ($mismatch === [] || ($liveShopifyByUpper === [] && $liveMpByUpper === [])) {
            return [
                'matched' => array_values($matched),
                'mismatch' => array_values($mismatch),
                'linked_mismatch' => self::overstockSkusFromMaps($mismatch, $liveShopifyByUpper, $liveMpByUpper, $marketplace),
                'zero' => array_values($zero),
            ];
        }

        $stillMismatch = [];
        $addMatched = [];
        $addZero = [];

        foreach ($mismatch as $sku) {
            $sku = (string) $sku;
            $upper = strtoupper(trim($sku));
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);

            $shopifyQty = null;
            if ($upper !== '' && array_key_exists($upper, $liveShopifyByUpper)) {
                $shopifyQty = (int) $liveShopifyByUpper[$upper];
            } elseif ($norm !== '' && array_key_exists($norm, $liveShopifyByUpper)) {
                $shopifyQty = (int) $liveShopifyByUpper[$norm];
            }

            $mpQty = null;
            if ($upper !== '' && array_key_exists($upper, $liveMpByUpper)) {
                $mpQty = (int) $liveMpByUpper[$upper];
            } elseif ($norm !== '' && array_key_exists($norm, $liveMpByUpper)) {
                $mpQty = (int) $liveMpByUpper[$norm];
            }

            if ($shopifyQty === null || $mpQty === null) {
                $stillMismatch[] = $sku;
                continue;
            }

            if (MarketplaceLiveInventoryRules::marketplaceQtyExceedsShopify($shopifyQty, $mpQty, $marketplace)) {
                $stillMismatch[] = $sku;
            } elseif ($shopifyQty <= 0) {
                $addZero[] = $sku;
            } elseif (MarketplaceLiveInventoryRules::qtyWithinMismatchTolerance($shopifyQty, $mpQty, $marketplace)) {
                $addMatched[] = $sku;
            } else {
                $stillMismatch[] = $sku;
            }
        }

        $dedupe = static function (array $skus): array {
            $out = [];
            $seen = [];
            foreach ($skus as $sku) {
                $n = ShopifySku::normalizeSkuForShopifyLookup((string) $sku);
                $key = $n !== '' ? $n : strtoupper(trim((string) $sku));
                if ($key === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $out[] = (string) $sku;
            }

            return $out;
        };

        $stillMismatch = $dedupe($stillMismatch);

        return [
            'matched' => $dedupe(array_merge($matched, $addMatched)),
            'mismatch' => $stillMismatch,
            'linked_mismatch' => self::overstockSkusFromMaps($stillMismatch, $liveShopifyByUpper, $liveMpByUpper, $marketplace),
            'zero' => $dedupe(array_merge($zero, $addZero)),
        ];
    }

    /**
     * SKUs to push from a listings sync button.
     *
     * @param  array{mismatch?: list<string>, linked_mismatch?: list<string>}  $classified
     * @return list<string>
     */
    public static function qtyListForSyncScope(array $classified, string $scope, ?string $marketplace = null): array
    {
        $scope = strtolower(trim($scope));
        if (in_array($scope, ['mismatch_inactive', 'inactive', 'matched_inactive'], true)) {
            return [];
        }
        if ($scope === 'linked_mismatch') {
            return array_values($classified['linked_mismatch'] ?? []);
        }

        $list = array_values($classified['mismatch'] ?? []);
        if ($marketplace === null || trim($marketplace) === '') {
            return $list;
        }

        // Also push what the Inv SKU Mismatch tab showed (it checks the marketplace's live qty; this second pass can
        // come back empty and then the button said "No mismatch SKUs to sync" while the tab listed SKUs).
        $seen = [];
        foreach ($list as $sku) {
            $seen[ShopifySku::normalizeSkuForShopifyLookup((string) $sku) ?: strtoupper((string) $sku)] = true;
        }
        foreach (\App\Support\Marketplace\MarketplacePageMismatchList::recall($marketplace) as $sku) {
            $key = ShopifySku::normalizeSkuForShopifyLookup($sku) ?: strtoupper($sku);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $list[] = $sku;
        }

        return $list;
    }

    /**
     * Linked mismatch SKU tab: marketplace qty is higher than Shopify / target.
     *
     * @param  list<string>  $skus
     * @param  array<string, int>  $shopifyByUpper
     * @param  array<string, int>  $mpByUpper
     * @return list<string>
     */
    public static function overstockSkusFromMaps(
        array $skus,
        array $shopifyByUpper,
        array $mpByUpper,
        ?string $marketplace = null
    ): array {
        $out = [];
        $seen = [];
        foreach ($skus as $sku) {
            $sku = (string) $sku;
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            $key = $norm !== '' ? $norm : strtoupper(trim($sku));
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $shopifyQty = self::qtyFromMap($shopifyByUpper, $sku);
            $mpQty = self::qtyFromMap($mpByUpper, $sku);
            if (! MarketplaceLiveInventoryRules::marketplaceQtyExceedsShopify($shopifyQty, $mpQty, $marketplace)) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $sku;
        }

        return $out;
    }

    /**
     * Resolve marketplace stock for one Shopify/listing SKU (tries shopify + metric SKU).
     */
    public static function resolveMarketplaceQty(string $channel, string $shopifySku, ?string $metricSku = null): ?int
    {
        $map = self::stockMapForSkus($channel, array_values(array_filter([
            $shopifySku,
            $metricSku,
        ])));

        foreach ([$shopifySku, $metricSku] as $candidate) {
            if ($candidate === null || trim((string) $candidate) === '') {
                continue;
            }
            $key = strtoupper(trim((string) $candidate));
            if (array_key_exists($key, $map)) {
                return $map[$key];
            }
            $norm = ShopifySku::normalizeSkuForShopifyLookup((string) $candidate);
            if ($norm !== '' && array_key_exists($norm, $map)) {
                return $map[$norm];
            }
        }

        return null;
    }

    /**
     * Build UPPER/norm SKU => inventory map from a warm live-listings cache payload.
     *
     * @param  array<int, array{sku?: string, inventory?: int|null}>|null  $rows
     * @return array<string, int>
     */
    public static function stockMapFromLiveListingRows(?array $rows): array
    {
        if (! is_array($rows) || $rows === []) {
            return [];
        }

        $map = [];
        $bucketByKey = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            if (! array_key_exists('inventory', $row)) {
                continue;
            }
            $qty = self::normalizeMarketplaceQtyValue($row['inventory']);
            if ($qty === null) {
                continue;
            }
            $bucket = MarketplacePortalStatusTabs::bucket((string) ($row['state'] ?? ''));
            $upper = strtoupper($sku);
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            foreach (array_unique([$upper, $norm]) as $key) {
                if ($key === '') {
                    continue;
                }
                $prev = $bucketByKey[$key] ?? null;
                if ($prev === 'active' && $bucket === 'inactive') {
                    continue;
                }
                $map[$key] = $qty;
                $bucketByKey[$key] = $bucket;
            }
        }

        return $map;
    }

    /**
     * Same Shopify qty the listings table shows (live Admin), written back to shopify_skus.
     * Keeps the stored column when the live read fails.
     *
     * @param  array<string, int>  $shopifyQty
     * @param  list<string>  $skus
     * @return array<string, int>
     */
    public static function overlayDisplayedShopifyQty(array $shopifyQty, array $skus): array
    {
        $skus = array_values(array_unique(array_filter(array_map(
            static fn ($sku) => trim((string) $sku),
            $skus
        ), static fn (string $sku) => $sku !== '')));
        if ($skus === []) {
            return $shopifyQty;
        }

        try {
            $placeholders = implode(',', array_fill(0, count($skus), '?'));
            $rows = ShopifySku::query()
                ->whereRaw('UPPER(TRIM(sku)) in ('.$placeholders.')', array_map('strtoupper', $skus))
                ->get()
                ->all();
            $live = self::liveShopifyQtyMapForRows($rows, true);
        } catch (\Throwable $e) {
            return $shopifyQty;
        }

        foreach ($live as $key => $qty) {
            $key = (string) $key;
            $shopifyQty[$key] = (int) $qty;
            $norm = ShopifySku::normalizeSkuForShopifyLookup($key);
            if ($norm !== '' && $norm !== $key) {
                $shopifyQty[$norm] = (int) $qty;
            }
        }

        return $shopifyQty;
    }

    /**
     * Overlay live-cache stock onto local pricing/mapping stock.
     * Live values win when present; local fills gaps (common for inactive
     * listings where live inventory is null).
     *
     * @param  array<string, int>  $localMap
     * @param  array<string, int>  $liveMap
     * @return array<string, int>
     */
    public static function mergeLocalAndLiveStockMaps(array $localMap, array $liveMap): array
    {
        if ($localMap === []) {
            return $liveMap;
        }
        if ($liveMap === []) {
            return $localMap;
        }

        foreach ($liveMap as $key => $qty) {
            $localMap[$key] = (int) $qty;
        }

        return $localMap;
    }

    /**
     * Tab classification stock map. Live per-SKU qty wins (same number the
     * listings columns show); local fills SKUs the live cache omitted.
     * Live `--`/null inventory is NOT filled from local — that is a mismatch
     * against in-stock Shopify (Shein Pending, empty eBay qty, etc.).
     * AliExpress product-list cache often has inventory=null for linked SKUs
     * (SKU comes from aliexpress_metric with stock hardcoded null). Treat that
     * as unknown and keep local AE qty, or those SKUs all look like 0 vs Shopify.
     *
     * @param  array<int, array{sku?: string, inventory?: int|null}>|null  $liveRows
     * @param  array<string, int>  $localMap
     * @return array<string, int>
     */
    public static function classifyStockMapFromLiveOrLocal(
        ?array $liveRows,
        array $localMap,
        bool $treatMissingLiveInventoryAsZero = true
    ): array {
        $merged = self::mergeLocalAndLiveStockMaps(
            $localMap,
            self::stockMapFromLiveListingRows($liveRows)
        );
        if ($treatMissingLiveInventoryAsZero) {
            foreach (self::nullInventoryKeysFromLiveListingRows($liveRows) as $key) {
                $merged[$key] = 0;
            }
        }

        return $merged;
    }

    /**
     * SKUs whose live listing exists but qty is null/`--` (UI hyphen).
     *
     * @param  array<int, array{sku?: string, inventory?: mixed}>|null  $rows
     * @return list<string>
     */
    public static function nullInventoryKeysFromLiveListingRows(?array $rows): array
    {
        if (! is_array($rows) || $rows === []) {
            return [];
        }

        $keys = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '' || ! array_key_exists('inventory', $row)) {
                continue;
            }
            if (self::normalizeMarketplaceQtyValue($row['inventory']) !== null) {
                continue;
            }
            $upper = strtoupper($sku);
            $keys[$upper] = true;
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            if ($norm !== '') {
                $keys[$norm] = true;
            }
        }

        return array_keys($keys);
    }

    /**
     * Live listing row for one seller SKU. Never use a sibling variation that
     * only shares the same parent item / product id.
     *
     * @param  array<string, array<string, mixed>>  $byKey
     * @return array<string, mixed>|null
     */
    public static function liveListingRowForSku(array $byKey, string $sku, ?string $productId = null): ?array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }

        $candidates = [$sku, strtoupper($sku)];
        $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
        if ($norm !== '' && ! in_array($norm, $candidates, true)) {
            $candidates[] = $norm;
        }

        foreach ($candidates as $key) {
            if ($key === '' || ! isset($byKey[$key]) || ! is_array($byKey[$key])) {
                continue;
            }
            $row = $byKey[$key];
            $rowSku = trim((string) ($row['sku'] ?? ''));
            if ($rowSku === '' || self::skusReferToSameListing($rowSku, $sku)) {
                return $row;
            }
        }

        $productId = trim((string) $productId);
        if ($productId !== '' && isset($byKey[$productId]) && is_array($byKey[$productId])) {
            $row = $byKey[$productId];
            $rowSku = trim((string) ($row['sku'] ?? ''));
            if ($rowSku === '' || self::skusReferToSameListing($rowSku, $sku)) {
                return $row;
            }
        }

        return null;
    }

    protected static function skusReferToSameListing(string $a, string $b): bool
    {
        if (strcasecmp(trim($a), trim($b)) === 0) {
            return true;
        }
        $na = ShopifySku::normalizeSkuForShopifyLookup($a);
        $nb = ShopifySku::normalizeSkuForShopifyLookup($b);

        return $na !== '' && $na === $nb;
    }

    /**
     * Qty shown on listings. Live `--`/null stays null (mismatch), never falls back to local.
     *
     * @param  array{inventory?: mixed}|null  $live
     * @param  array{inventory?: mixed}|null  $cached
     */
    public static function displayedMarketplaceQty(?array $live, ?array $cached, ?int $localQty): ?int
    {
        if (is_array($live) && array_key_exists('inventory', $live)) {
            return self::normalizeMarketplaceQtyValue($live['inventory']);
        }
        if (is_array($cached) && array_key_exists('inventory', $cached)) {
            $cachedQty = self::normalizeMarketplaceQtyValue($cached['inventory']);
            if ($cachedQty !== null) {
                return $cachedQty;
            }

            return null;
        }

        return $localQty;
    }

    /**
     * Treat hyphen / empty / "Not Listed" as missing marketplace qty.
     */
    public static function normalizeMarketplaceQtyValue(mixed $raw): ?int
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_bool($raw)) {
            return null;
        }
        if (is_string($raw)) {
            $trim = trim($raw);
            if ($trim === ''
                || $trim === '--'
                || $trim === '—'
                || $trim === '-'
                || strcasecmp($trim, 'n/a') === 0
                || strcasecmp($trim, 'na') === 0
                || strcasecmp($trim, 'null') === 0
                || strcasecmp($trim, 'not listed') === 0) {
                return null;
            }
            if (! is_numeric($trim)) {
                return null;
            }

            return (int) $trim;
        }
        if (! is_numeric($raw)) {
            return null;
        }

        return (int) $raw;
    }

    /**
     * Batch stock map for listings index.
     * Keys include UPPER(trim(sku)) and normalizeSkuForShopifyLookup(sku) for each found row.
     *
     * @param  array<int, string>  $skus
     * @return array<string, int>
     */
    public static function stockMapForSkus(string $channel, array $skus): array
    {
        $keys = self::expandSkuKeys($skus);
        if ($keys === []) {
            return [];
        }

        $map = [];

        if ($channel === self::CHANNEL_REVERB) {
            self::hydrateFromPricing($map, $keys, 'reverb');
            self::hydrateFromMappings($map, $keys, 'inventory_reverb');
            self::hydrateFromReverbProducts($map, $keys);
        } elseif ($channel === self::CHANNEL_ALIEXPRESS) {
            self::hydrateFromPricing($map, $keys, 'aliexpress');
            self::hydrateFromMappings($map, $keys, 'inventory_aliexpress');
        } elseif ($channel === self::CHANNEL_ALIBABA) {
            self::hydrateFromPricing($map, $keys, 'alibaba');
            self::hydrateFromMappings($map, $keys, 'inventory_alibaba');
        } elseif ($channel === self::CHANNEL_NEWEGG) {
            self::hydrateFromPricing($map, $keys, 'newegg');
            self::hydrateFromNeweggPricing($map, $keys);
            self::hydrateFromMappings($map, $keys, 'inventory_newegg');
        } elseif ($channel === self::CHANNEL_SHEIN) {
            self::hydrateFromPricing($map, $keys, 'shein');
            self::hydrateFromMappings($map, $keys, 'inventory_shein');
        } elseif ($channel === self::CHANNEL_TOPDAWG) {
            self::hydrateFromPricing($map, $keys, 'topdawg');
            self::hydrateFromMappings($map, $keys, 'inventory_topdawg');
        } elseif ($channel === self::CHANNEL_AMAZON) {
            self::hydrateFromAmazonListingsRaw($map, $keys);
            self::hydrateFromAmazonListingStatuses($map, $keys);
            self::hydrateFromMappings($map, $keys, 'inventory_amazon');
        } elseif ($channel === self::CHANNEL_TEMU) {
            self::hydrateFromTemuMetrics($map, $keys);
            self::hydrateFromMappings($map, $keys, 'inventory_temu');
        } elseif ($channel === self::CHANNEL_TEMU2) {
            self::hydrateFromTemu2Metrics($map, $keys);
            self::hydrateFromMappings($map, $keys, 'inventory_temu2');
        } elseif ($channel === self::CHANNEL_TEMU3) {
            self::hydrateFromTemu3Metrics($map, $keys);
            self::hydrateFromMappings($map, $keys, 'inventory_temu3');
        } elseif ($channel === self::CHANNEL_PURCHASINGPOWER) {
            self::hydrateFromPurchasingPowerProducts($map, $keys);
            self::hydrateFromMappings($map, $keys, 'inventory_purchasing_power');
        } elseif ($channel === self::CHANNEL_WAYFAIR) {
            self::hydrateFromWayfairPricingPrices($map, $keys);
            self::hydrateFromMappings($map, $keys, 'inventory_wayfair');
        } elseif ($channel === self::CHANNEL_BESTBUY) {
            self::hydrateFromBestbuyUsaProducts($map, $keys);
            self::hydrateFromMappings($map, $keys, 'inventory_bestbuy');
        } elseif ($channel === self::CHANNEL_MACY) {
            self::hydrateFromMacyProducts($map, $keys);
            self::hydrateFromMappings($map, $keys, 'inventory_macy');
        } elseif ($channel === self::CHANNEL_DOBA) {
            self::hydrateFromDobaMetrics($map, $keys);
            self::hydrateFromMappings($map, $keys, 'inventory_doba');
        } elseif ($channel === self::CHANNEL_EBAY1) {
            self::hydrateFromPricing($map, $keys, 'ebay1');
            self::hydrateFromMappings($map, $keys, 'inventory_ebay1');
        } elseif ($channel === self::CHANNEL_EBAY2) {
            self::hydrateFromPricing($map, $keys, 'ebay2');
            self::hydrateFromMappings($map, $keys, 'inventory_ebay2');
        } elseif ($channel === self::CHANNEL_EBAY3) {
            self::hydrateFromPricing($map, $keys, 'ebay3');
            self::hydrateFromMappings($map, $keys, 'inventory_ebay3');
        } elseif ($channel === self::CHANNEL_TIKTOK) {
            self::hydrateFromTikTokProducts($map, $keys, 'tiktok_products');
        } elseif ($channel === self::CHANNEL_TIKTOK2) {
            self::hydrateFromTikTokProducts($map, $keys, 'tiktok_products_two');
        } elseif ($channel === self::CHANNEL_FAIRE) {
            // Faire products API only (faire_metric.inventory) — no product_stock_mappings fallback.
            self::hydrateFromPricing($map, $keys, 'faire');
        } elseif ($channel === self::CHANNEL_PLS) {
            self::hydrateFromPlsCatalog($map, $keys);
        } elseif ($channel === self::CHANNEL_B5CB2B) {
            self::hydrateFromB5cB2bProducts($map, $keys);
        }

        return $map;
    }

    /**
     * Look up qty for a shopify SKU from a prebuilt map (tries upper + normalize).
     *
     * @param  array<string, int>  $map
     */
    public static function qtyFromMap(array $map, string $sku, ?string $altSku = null): ?int
    {
        foreach ([$sku, $altSku] as $candidate) {
            if ($candidate === null || trim((string) $candidate) === '') {
                continue;
            }
            $upper = strtoupper(trim((string) $candidate));
            if (array_key_exists($upper, $map)) {
                return $map[$upper];
            }
            $norm = ShopifySku::normalizeSkuForShopifyLookup((string) $candidate);
            if ($norm !== '' && array_key_exists($norm, $map)) {
                return $map[$norm];
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $skus
     * @return list<string>
     */
    protected static function expandSkuKeys(array $skus): array
    {
        $keys = [];
        foreach ($skus as $sku) {
            $trim = trim((string) $sku);
            if ($trim === '') {
                continue;
            }
            $keys[] = $trim;
            $keys[] = strtoupper($trim);
            $norm = ShopifySku::normalizeSkuForShopifyLookup($trim);
            if ($norm !== '') {
                $keys[] = $norm;
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * @param  array<string, int>  $map
     * @param  list<string>  $keys
     */
    protected static function hydrateFromPricing(array &$map, array $keys, string $channel): void
    {
        if ($channel === 'reverb') {
            if (! Schema::hasTable('reverb_pricing_prices') || ! Schema::hasColumn('reverb_pricing_prices', 'rv_stock')) {
                return;
            }
            ReverbPricingPrice::query()
                ->whereIn('sku', $keys)
                ->whereNotNull('rv_stock')
                ->get(['sku', 'rv_stock'])
                ->each(function (ReverbPricingPrice $row) use (&$map) {
                    self::put($map, (string) $row->sku, (int) $row->rv_stock);
                });

            return;
        }

        if ($channel === 'newegg') {
            if (! Schema::hasTable('newegg_pricing_prices') || ! Schema::hasColumn('newegg_pricing_prices', 'ne_stock')) {
                return;
            }
            \App\Models\NeweggPricingPrice::query()
                ->whereIn('sku', $keys)
                ->whereNotNull('ne_stock')
                ->get(['sku', 'ne_stock'])
                ->each(function ($row) use (&$map) {
                    self::put($map, (string) $row->sku, (int) $row->ne_stock);
                });

            return;
        }

        if ($channel === 'shein') {
            if (! Schema::hasTable('shein_pricing_prices') || ! Schema::hasColumn('shein_pricing_prices', 'shein_stock')) {
                return;
            }
            $wanted = [];
            foreach ($keys as $key) {
                $trim = strtoupper(trim((string) $key));
                if ($trim === '') {
                    continue;
                }
                $wanted[$trim] = true;
                $norm = ShopifySku::normalizeSkuForShopifyLookup((string) $key);
                if ($norm !== '') {
                    $wanted[$norm] = true;
                    $wanted[strtoupper($norm)] = true;
                }
            }
            \App\Models\SheinPricingPrice::query()
                ->whereNotNull('shein_stock')
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->get(['sku', 'shein_stock'])
                ->each(function ($row) use (&$map, $wanted) {
                    $sku = trim((string) $row->sku);
                    if ($sku === '') {
                        return;
                    }
                    $upper = strtoupper($sku);
                    $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
                    if ($wanted !== []
                        && ! isset($wanted[$upper])
                        && ($norm === '' || (! isset($wanted[$norm]) && ! isset($wanted[strtoupper($norm)])))
                    ) {
                        return;
                    }
                    self::put($map, $sku, (int) $row->shein_stock);
                });

            return;
        }

        if ($channel === 'topdawg') {
            if (! Schema::hasTable('topdawg_products') || ! Schema::hasColumn('topdawg_products', 'remaining_inventory')) {
                return;
            }
            \App\Models\TopDawgProduct::query()
                ->whereIn('sku', $keys)
                ->whereNotNull('remaining_inventory')
                ->get(['sku', 'remaining_inventory'])
                ->each(function ($row) use (&$map) {
                    $raw = (string) $row->sku;
                    $upper = strtoupper(trim($raw));
                    $norm = ShopifySku::normalizeSkuForShopifyLookup($raw);
                    $qty = (int) $row->remaining_inventory;
                    if ($upper !== '' && $upper === $norm) {
                        self::putOverwrite($map, $raw, $qty);
                    } else {
                        self::put($map, $raw, $qty);
                    }
                });

            return;
        }

        if ($channel === 'temu') {
            self::hydrateFromTemuMetrics($map, $keys);

            return;
        }

        if ($channel === 'temu2') {
            self::hydrateFromTemu2Metrics($map, $keys);

            return;
        }

        if ($channel === 'temu3') {
            self::hydrateFromTemu3Metrics($map, $keys);

            return;
        }

        if ($channel === 'purchasingpower') {
            self::hydrateFromPurchasingPowerProducts($map, $keys);

            return;
        }

        if ($channel === 'wayfair') {
            self::hydrateFromWayfairPricingPrices($map, $keys);

            return;
        }

        if ($channel === 'bestbuy') {
            self::hydrateFromBestbuyUsaProducts($map, $keys);

            return;
        }

        if ($channel === 'macy') {
            self::hydrateFromMacyProducts($map, $keys);

            return;
        }

        if ($channel === 'doba') {
            self::hydrateFromDobaMetrics($map, $keys);

            return;
        }

        if ($channel === 'ebay1') {
            if (! Schema::hasTable('ebay_metrics') || ! Schema::hasColumn('ebay_metrics', 'ebay_stock')) {
                return;
            }
            \App\Models\EbayMetric::query()
                ->whereIn('sku', $keys)
                ->whereNotNull('ebay_stock')
                ->get(['sku', 'ebay_stock'])
                ->each(function ($row) use (&$map) {
                    self::put($map, (string) $row->sku, (int) $row->ebay_stock);
                });

            return;
        }

        if ($channel === 'ebay2') {
            if (! Schema::hasTable('ebay_2_metrics') || ! Schema::hasColumn('ebay_2_metrics', 'ebay_stock')) {
                return;
            }
            $wanted = [];
            foreach ($keys as $key) {
                $trim = strtoupper(trim((string) $key));
                if ($trim === '') {
                    continue;
                }
                $wanted[$trim] = true;
                $norm = ShopifySku::normalizeSkuForShopifyLookup((string) $key);
                if ($norm !== '') {
                    $wanted[$norm] = true;
                    $wanted[strtoupper($norm)] = true;
                }
            }
            \App\Models\Ebay2Metric::query()
                ->whereNotNull('ebay_stock')
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->get(['sku', 'ebay_stock'])
                ->each(function ($row) use (&$map, $wanted) {
                    $sku = trim((string) $row->sku);
                    if ($sku === '') {
                        return;
                    }
                    $upper = strtoupper($sku);
                    $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
                    if ($wanted !== []
                        && ! isset($wanted[$upper])
                        && ($norm === '' || (! isset($wanted[$norm]) && ! isset($wanted[strtoupper($norm)])))
                    ) {
                        return;
                    }
                    $qty = self::normalizeMarketplaceQtyValue($row->ebay_stock);
                    if ($qty === null) {
                        return;
                    }
                    self::put($map, $sku, $qty);
                });

            return;
        }

        if ($channel === 'ebay3') {
            if (! Schema::hasTable('ebay_3_metrics') || ! Schema::hasColumn('ebay_3_metrics', 'ebay_stock')) {
                return;
            }
            \App\Models\Ebay3Metric::query()
                ->whereIn('sku', $keys)
                ->whereNotNull('ebay_stock')
                ->get(['sku', 'ebay_stock'])
                ->each(function ($row) use (&$map) {
                    self::put($map, (string) $row->sku, (int) $row->ebay_stock);
                });

            return;
        }

        if ($channel === 'faire') {
            if (! Schema::hasTable('faire_metric') || ! Schema::hasColumn('faire_metric', 'inventory')) {
                return;
            }
            $rows = \App\Models\FaireMetric::query()
                ->whereNotNull('inventory')
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->get(['sku', 'inventory']);

            $wantedNorm = [];
            foreach ($keys as $key) {
                $n = ShopifySku::normalizeSkuForShopifyLookup((string) $key);
                if ($n !== '') {
                    $wantedNorm[$n] = true;
                }
                $wantedNorm[strtoupper(trim((string) $key))] = true;
            }

            // Pass 1: exact SKU / exact-normalized owners (ND 58, not ND-58).
            foreach ($rows as $row) {
                $sku = trim((string) $row->sku);
                $upper = strtoupper($sku);
                $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
                if (! isset($wantedNorm[$upper]) && ($norm === '' || ! isset($wantedNorm[$norm]))) {
                    continue;
                }
                if ($norm === '' || $norm === $upper) {
                    self::putOverwrite($map, $sku, (int) $row->inventory);
                }
            }
            // Pass 2: hyphen aliases only fill gaps (ND-58 → ND 58 when ND 58 row is missing).
            foreach ($rows as $row) {
                $sku = trim((string) $row->sku);
                $upper = strtoupper($sku);
                $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
                if ($norm === '' || $norm === $upper) {
                    continue;
                }
                if (! isset($wantedNorm[$norm]) && ! isset($wantedNorm[$upper])) {
                    continue;
                }
                if (! array_key_exists($norm, $map)) {
                    $map[$norm] = (int) $row->inventory;
                }
                if (! array_key_exists($upper, $map)) {
                    $map[$upper] = (int) $row->inventory;
                }
            }

            return;
        }

        if ($channel === 'alibaba') {
            if (! Schema::hasTable('alibaba_pricing_prices') || ! Schema::hasColumn('alibaba_pricing_prices', 'ab_stock')) {
                return;
            }
            \App\Models\AlibabaPricingPrice::query()
                ->whereIn('sku', $keys)
                ->whereNotNull('ab_stock')
                ->get(['sku', 'ab_stock'])
                ->each(function ($row) use (&$map) {
                    self::put($map, (string) $row->sku, (int) $row->ab_stock);
                });

            return;
        }

        if (! Schema::hasTable('aliexpress_pricing_prices') || ! Schema::hasColumn('aliexpress_pricing_prices', 'ae_stock')) {
            return;
        }
        AliexpressPricingPrice::query()
            ->whereIn('sku', $keys)
            ->whereNotNull('ae_stock')
            ->get(['sku', 'ae_stock'])
            ->each(function (AliexpressPricingPrice $row) use (&$map) {
                self::put($map, (string) $row->sku, (int) $row->ae_stock);
            });
    }

    /**
     * Fallback: operational Newegg catalog table (seller_part_number + available_quantity).
     *
     * @param  array<string, int>  $map
     * @param  list<string>  $keys
     */
    protected static function hydrateFromNeweggPricing(array &$map, array $keys): void
    {
        if (! Schema::hasTable('newegg_pricing') || ! Schema::hasColumn('newegg_pricing', 'available_quantity')) {
            return;
        }

        $missingKeys = array_values(array_filter($keys, static function ($sku) use ($map) {
            $upper = strtoupper(trim((string) $sku));
            $norm = ShopifySku::normalizeSkuForShopifyLookup((string) $sku);

            return ! array_key_exists($upper, $map) && ($norm === '' || ! array_key_exists($norm, $map));
        }));
        if ($missingKeys === []) {
            return;
        }

        DB::table('newegg_pricing')
            ->whereNotNull('available_quantity')
            ->where(function ($q) use ($missingKeys) {
                $q->whereIn('seller_part_number', $missingKeys);
                foreach ($missingKeys as $sku) {
                    $q->orWhereRaw('UPPER(TRIM(seller_part_number)) = ?', [strtoupper(trim((string) $sku))]);
                }
            })
            ->get(['seller_part_number', 'available_quantity'])
            ->each(function ($row) use (&$map) {
                self::put($map, (string) $row->seller_part_number, (int) $row->available_quantity);
            });
    }

    /**
     * @param  array<string, int>  $map
     * @param  list<string>  $keys
     */
    protected static function hydrateFromMappings(array &$map, array $keys, string $column): void
    {
        if (! Schema::hasTable('product_stock_mappings') || ! Schema::hasColumn('product_stock_mappings', $column)) {
            return;
        }

        $missingKeys = array_values(array_filter($keys, static function ($sku) use ($map) {
            $upper = strtoupper(trim((string) $sku));
            $norm = ShopifySku::normalizeSkuForShopifyLookup((string) $sku);

            return ! array_key_exists($upper, $map) && ($norm === '' || ! array_key_exists($norm, $map));
        }));
        if ($missingKeys === []) {
            return;
        }

        ProductStockMapping::query()
            ->whereIn('sku', $missingKeys)
            ->whereNotNull($column)
            ->get(['sku', $column])
            ->each(function ($row) use (&$map, $column) {
                $raw = $row->{$column};
                $qty = self::normalizeMarketplaceQtyValue($raw);
                if ($qty === null) {
                    return;
                }
                self::put($map, (string) $row->sku, $qty);
            });
    }

    /**
     * @param  array<string, int>  $map
     * @param  list<string>  $keys
     */
    protected static function hydrateFromTemuMetrics(array &$map, array $keys): void
    {
        if (! Schema::hasTable('temu_metrics') || ! Schema::hasColumn('temu_metrics', 'quantity')) {
            return;
        }

        \App\Models\TemuMetric::query()
            ->whereIn('sku', $keys)
            ->whereNotNull('quantity')
            ->get(['sku', 'quantity'])
            ->each(function ($row) use (&$map) {
                self::put($map, (string) $row->sku, (int) $row->quantity);
            });
    }

    /**
     * @param  array<string, int>  $map
     * @param  list<string>  $keys
     */
    protected static function hydrateFromTemu2Metrics(array &$map, array $keys): void
    {
        if (! Schema::hasTable('temu2_metrics') || ! Schema::hasColumn('temu2_metrics', 'quantity')) {
            return;
        }

        \App\Models\Temu2Metric::query()
            ->whereIn('sku', $keys)
            ->whereNotNull('quantity')
            ->get(['sku', 'quantity'])
            ->each(function ($row) use (&$map) {
                self::put($map, (string) $row->sku, (int) $row->quantity);
            });
    }

    /**
     * @param  array<string, int>  $map
     * @param  list<string>  $keys
     */
    protected static function hydrateFromTemu3Metrics(array &$map, array $keys): void
    {
        if (! Schema::hasTable('temu3_metrics') || ! Schema::hasColumn('temu3_metrics', 'quantity')) {
            return;
        }

        \App\Models\Temu3Metric::query()
            ->whereIn('sku', $keys)
            ->whereNotNull('quantity')
            ->get(['sku', 'quantity'])
            ->each(function ($row) use (&$map) {
                self::put($map, (string) $row->sku, (int) $row->quantity);
            });
    }

    /**
     * @param  array<string, int>  $map
     * @param  list<string>  $keys
     */
    protected static function hydrateFromPurchasingPowerProducts(array &$map, array $keys): void
    {
        if (! Schema::hasTable('purchasing_power_products') || ! Schema::hasColumn('purchasing_power_products', 'stock')) {
            return;
        }

        \App\Models\PurchasingPowerProduct::query()
            ->whereIn('sku', $keys)
            ->whereNotNull('stock')
            ->get(['sku', 'stock'])
            ->each(function ($row) use (&$map) {
                self::put($map, (string) $row->sku, (int) $row->stock);
            });
    }

    /**
     * @param  array<string, int>  $map
     * @param  list<string>  $keys
     */
    protected static function hydrateFromBestbuyUsaProducts(array &$map, array $keys): void
    {
        if (! Schema::hasTable('bestbuy_usa_products') || ! Schema::hasColumn('bestbuy_usa_products', 'stock')) {
            return;
        }

        \App\Models\BestbuyUsaProduct::query()
            ->whereIn('sku', $keys)
            ->whereNotNull('stock')
            ->get(['sku', 'stock'])
            ->each(function ($row) use (&$map) {
                self::put($map, (string) $row->sku, (int) $row->stock);
            });
    }

    /**
     * @param  array<string, int>  $map
     * @param  list<string>  $keys
     */
    protected static function hydrateFromMacyProducts(array &$map, array $keys): void
    {
        if (! Schema::hasTable('macy_products') || ! Schema::hasColumn('macy_products', 'stock')) {
            return;
        }

        \App\Models\MacyProduct::query()
            ->whereIn('sku', $keys)
            ->whereNotNull('stock')
            ->get(['sku', 'stock'])
            ->each(function ($row) use (&$map) {
                self::put($map, (string) $row->sku, (int) $row->stock);
            });
    }

    /**
     * @param  array<string, int>  $map
     * @param  list<string>  $keys
     */
    protected static function hydrateFromB5cB2bProducts(array &$map, array $keys): void
    {
        if ($keys === [] || ! Schema::hasTable('b5c_b2b_products')) {
            return;
        }

        $wanted = [];
        foreach ($keys as $key) {
            $trim = strtoupper(trim((string) $key));
            if ($trim === '') {
                continue;
            }
            $wanted[$trim] = true;
            $norm = ShopifySku::normalizeSkuForShopifyLookup((string) $key);
            if ($norm !== '') {
                $wanted[$norm] = true;
                $wanted[strtoupper($norm)] = true;
            }
        }

        \App\Models\B5cB2bProduct::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->get(['sku', 'qty'])
            ->each(function ($row) use (&$map, $wanted) {
                $sku = trim((string) $row->sku);
                if ($sku === '') {
                    return;
                }
                $upper = strtoupper($sku);
                $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
                if ($wanted !== []
                    && ! isset($wanted[$upper])
                    && ($norm === '' || (! isset($wanted[$norm]) && ! isset($wanted[strtoupper($norm)])))
                ) {
                    return;
                }
                self::put($map, $sku, (int) $row->qty);
            });
    }

    protected static function hydrateFromPlsCatalog(array &$map, array $keys): void
    {
        if ($keys === [] || ! Schema::hasTable('shopify_catalog_variants')) {
            return;
        }

        DB::table('shopify_catalog_variants')
            ->where('store', 'pls')
            ->where(function ($q) use ($keys) {
                $q->whereIn('sku', $keys);
                foreach ($keys as $sku) {
                    $upper = strtoupper(trim((string) $sku));
                    if ($upper !== '') {
                        $q->orWhereRaw('UPPER(TRIM(sku)) = ?', [$upper]);
                    }
                }
            })
            ->whereNotNull('inventory_quantity')
            ->get(['sku', 'inventory_quantity'])
            ->each(function ($row) use (&$map) {
                $raw = (string) $row->sku;
                $upper = strtoupper(trim($raw));
                $norm = ShopifySku::normalizeSkuForShopifyLookup($raw);
                $qty = (int) $row->inventory_quantity;
                if ($upper !== '' && $upper === $norm) {
                    self::putOverwrite($map, $raw, $qty);
                } else {
                    self::put($map, $raw, $qty);
                }
            });
    }

    protected static function hydrateFromTikTokProducts(array &$map, array $keys, string $table): void
    {
        if ($keys === [] || ! Schema::hasTable($table) || ! Schema::hasColumn($table, 'stock')) {
            return;
        }

        $model = $table === 'tiktok_products_two'
            ? \App\Models\TikTokProductTwo::class
            : \App\Models\TikTokProduct::class;

        $wanted = [];
        foreach ($keys as $key) {
            $trim = strtoupper(trim((string) $key));
            if ($trim === '') {
                continue;
            }
            $wanted[$trim] = true;
            $norm = ShopifySku::normalizeSkuForShopifyLookup((string) $key);
            if ($norm !== '') {
                $wanted[$norm] = true;
                $wanted[strtoupper($norm)] = true;
            }
        }

        $model::query()
            ->whereNotNull('stock')
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->get(['sku', 'stock'])
            ->each(function ($row) use (&$map, $wanted) {
                $sku = trim((string) $row->sku);
                if ($sku === '') {
                    return;
                }
                $upper = strtoupper($sku);
                $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
                if ($wanted !== []
                    && ! isset($wanted[$upper])
                    && ($norm === '' || (! isset($wanted[$norm]) && ! isset($wanted[strtoupper($norm)])))
                ) {
                    return;
                }
                self::put($map, $sku, (int) $row->stock);
            });
    }

    /**
     * @param  array<string, int>  $map
     * @param  list<string>  $keys
     */
    protected static function hydrateFromDobaMetrics(array &$map, array $keys): void
    {
        if (! Schema::hasTable('doba_metrics') || ! Schema::hasColumn('doba_metrics', 'inventory')) {
            return;
        }

        \App\Models\DobaMetric::query()
            ->whereIn('sku', $keys)
            ->whereNotNull('inventory')
            ->get(['sku', 'inventory'])
            ->each(function ($row) use (&$map) {
                self::put($map, (string) $row->sku, (int) $row->inventory);
            });
    }

    /**
     * @param  array<string, int>  $map
     * @param  list<string>  $keys
     */
    protected static function hydrateFromWayfairPricingPrices(array &$map, array $keys): void
    {
        if (! Schema::hasTable('wayfair_pricing_prices') || ! Schema::hasColumn('wayfair_pricing_prices', 'wayfair_stock')) {
            return;
        }

        \App\Models\WayfairPricingPrice::query()
            ->whereIn('sku', $keys)
            ->whereNotNull('wayfair_stock')
            ->get(['sku', 'wayfair_stock'])
            ->each(function ($row) use (&$map) {
                self::put($map, (string) $row->sku, (int) $row->wayfair_stock);
            });
    }

    /**
     * @param  array<string, int>  $map
     * @param  list<string>  $keys
     */
    /**
     * Seller Central snapshot from GET_MERCHANT_LISTINGS_ALL_DATA (raw_data.quantity).
     * Must run before listing-status JSON / inventory_amazon — those are last Shopify push.
     *
     * @param  array<string, int>  $map
     * @param  list<string>  $keys
     */
    protected static function hydrateFromAmazonListingsRaw(array &$map, array $keys): void
    {
        if (! Schema::hasTable('amazon_listings_raw') || ! Schema::hasColumn('amazon_listings_raw', 'seller_sku')) {
            return;
        }

        $cols = ['seller_sku'];
        foreach (['quantity', 'raw_data'] as $col) {
            if (Schema::hasColumn('amazon_listings_raw', $col)) {
                $cols[] = $col;
            }
        }

        $liveQty = [];
        $closedQty = [];
        DB::table('amazon_listings_raw')
            ->whereNotNull('seller_sku')
            ->where('seller_sku', '!=', '')
            ->whereIn('seller_sku', $keys)
            ->get($cols)
            ->each(function ($row) use (&$liveQty, &$closedQty) {
                $sku = trim((string) ($row->seller_sku ?? ''));
                if ($sku === '') {
                    return;
                }
                $meta = AmazonListingStatusHelper::metaFromListingsRawRow($row);
                if ($meta['quantity'] === null) {
                    return;
                }
                if (AmazonListingStatusHelper::reportRowIsLive($row)) {
                    self::put($liveQty, $sku, (int) $meta['quantity']);
                } else {
                    self::put($closedQty, $sku, (int) $meta['quantity']);
                }
            });
        foreach ($liveQty as $sku => $qty) {
            self::put($map, (string) $sku, (int) $qty);
        }
        foreach ($closedQty as $sku => $qty) {
            self::put($map, (string) $sku, (int) $qty);
        }
    }

    protected static function hydrateFromAmazonListingStatuses(array &$map, array $keys): void
    {
        if (! Schema::hasTable('amazon_listing_statuses')) {
            return;
        }

        \App\Models\AmazonListingStatus::query()
            ->whereIn('sku', $keys)
            ->get(['sku', 'value'])
            ->each(function ($row) use (&$map) {
                $value = is_array($row->value) ? $row->value : [];
                if (isset($value['quantity']) && is_numeric($value['quantity'])) {
                    self::put($map, (string) $row->sku, (int) $value['quantity']);
                }
            });
    }

    /**
     * @param  array<string, int>  $map
     * @param  list<string>  $keys
     */
    protected static function hydrateFromReverbProducts(array &$map, array $keys): void
    {
        if (! Schema::hasTable('reverb_products') || ! Schema::hasColumn('reverb_products', 'remaining_inventory')) {
            return;
        }

        $stillMissing = [];
        foreach ($keys as $sku) {
            $upper = strtoupper(trim((string) $sku));
            $norm = ShopifySku::normalizeSkuForShopifyLookup((string) $sku);
            if (! array_key_exists($upper, $map) && ($norm === '' || ! array_key_exists($norm, $map))) {
                $stillMissing[] = $upper;
            }
        }
        $stillMissing = array_values(array_unique(array_filter($stillMissing)));
        if ($stillMissing === []) {
            return;
        }

        DB::table('reverb_products')
            ->whereNotNull('remaining_inventory')
            ->where(function ($q) use ($keys, $stillMissing) {
                $q->whereIn('sku', $keys);
                foreach ($stillMissing as $sku) {
                    $q->orWhereRaw('UPPER(TRIM(sku)) = ?', [$sku]);
                }
            })
            ->get(['sku', 'remaining_inventory'])
            ->each(function ($row) use (&$map) {
                if ($row->remaining_inventory === null) {
                    return;
                }
                self::put($map, (string) $row->sku, (int) $row->remaining_inventory);
            });
    }

    /**
     * @param  array<string, int>  $map
     */
    protected static function putOverwrite(array &$map, string $sku, int $qty): void
    {
        $trim = trim($sku);
        if ($trim === '') {
            return;
        }
        $map[strtoupper($trim)] = $qty;
        $norm = ShopifySku::normalizeSkuForShopifyLookup($trim);
        if ($norm !== '') {
            $map[$norm] = $qty;
        }
    }

    /**
     * @param  array<string, int>  $map
     */
    protected static function put(array &$map, string $sku, int $qty): void
    {
        $trim = trim($sku);
        if ($trim === '') {
            return;
        }
        $upper = strtoupper($trim);
        $norm = ShopifySku::normalizeSkuForShopifyLookup($trim);
        // First write wins so pricing cache beats later sources for aliases.
        if (! array_key_exists($upper, $map)) {
            $map[$upper] = $qty;
        }
        if ($norm !== '' && ! array_key_exists($norm, $map)) {
            $map[$norm] = $qty;
        }
    }
}
