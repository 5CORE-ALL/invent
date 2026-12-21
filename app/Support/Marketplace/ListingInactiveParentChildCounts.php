<?php

namespace App\Support\Marketplace;

use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Services\MarketplaceManager\MarketplaceListingQtyMatchService;
use App\Services\MarketplaceManager\MarketplaceListingStockResolver;
use App\Services\MarketplaceManager\MarketplaceLiveInventoryRules;
use App\Services\MarketplaceManager\MarketplacePortalInactiveCount;
use App\Services\MarketplaceManager\MarketplacePortalStatusTabs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Inactive parent vs child counts.
 *
 * /missing-listing uses forChannel() and drops zero-inventory SKUs.
 * /inactive-listings uses cpMasterListingRowsForChannel() / cpMasterListingCountsForChannel()
 * (CP Master + marketplace inactive + inventory > 0).
 * Parent = PARENT-placeholder SKUs, not product_master parent names.
 */
class ListingInactiveParentChildCounts
{
    /** @var array<string, true>|null */
    private static ?array $positiveInvKeys = null;

    /** @var array<string, list<string>>|null uppercase parent sku => child sku keys */
    private static ?array $childrenByParent = null;

    /** @var array<string, string>|null uppercase child sku => parent sku */
    private static ?array $parentByChild = null;

    /** @var array<string, true>|null CP Master sku lookup keys */
    private static ?array $cpMasterSkuKeys = null;

    public static function resetMemos(): void
    {
        self::$positiveInvKeys = null;
        self::$childrenByParent = null;
        self::$parentByChild = null;
        self::$cpMasterSkuKeys = null;
    }

    /**
     * @return array{parent: int, child: int, url: ?string}
     */
    public static function forChannel(string $channel): array
    {
        $norm = ListingChannelCounts::normalize($channel);

        if (in_array($norm, ['shopify', 'shopifyb2c'], true)) {
            return self::shopifyCatalogInactive('main', $norm);
        }
        if ($norm === 'pls') {
            return self::shopifyCatalogInactive('pls', $norm);
        }

        $mm = MarketplaceListingQtyMatchService::fromMapIssuesSlug($norm);

        $skus = [];
        try {
            if ($mm !== null) {
                $skus = MarketplacePortalInactiveCount::skus($mm);
            }
            if ($skus === [] && ! in_array($mm, ['temu', 'temu2', 'temu3', 'amazon'], true)) {
                $skus = self::fallbackInactiveSkus($norm);
            }
        } catch (\Throwable $e) {
            Log::warning('ListingInactiveParentChildCounts failed for '.$channel.': '.$e->getMessage());
            $skus = [];
        }

        $parent = [];
        $child = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $key = strtoupper($sku);
            if (MarketplaceLiveInventoryRules::isParentPlaceholderSku($sku)) {
                $parent[$key] = true;

                continue;
            }
            if (! self::skuHasPositiveInv($sku)) {
                continue;
            }
            $child[$key] = true;
        }

        // No parent / variation listings on this seller → all inactive counts in Child.
        if ($parent === []) {
            $child = [];
            foreach ($skus as $sku) {
                $sku = trim((string) $sku);
                if ($sku === '' || ! self::skuHasPositiveInv($sku)) {
                    continue;
                }
                $child[strtoupper($sku)] = true;
            }
        } else {
            foreach (array_keys($parent) as $parentKey) {
                if (self::skuHasPositiveInv($parentKey)) {
                    continue;
                }
                $keep = false;
                foreach (self::childKeysForParent($parentKey) as $childKey) {
                    if (isset($child[$childKey])) {
                        $keep = true;
                        break;
                    }
                }
                if (! $keep) {
                    unset($parent[$parentKey]);
                }
            }
        }

        $url = null;
        try {
            $url = MappingChannelCounts::listingsInactiveUrlForSlug($norm !== '' ? $norm : $channel);
        } catch (\Throwable $e) {
            $url = null;
        }

        return [
            'parent' => count($parent),
            'child' => count($child),
            'url' => $url,
        ];
    }

    /**
     * Every inactive SKU for a marketplace listing-style page (Parent / child / status).
     *
     * @return list<array{sku: string, parent: string, kind: string, inv: int, channel_sku: string, channel_inv: int, diff: int, status: string, state: string}>
     */
    public static function rowsForChannel(string $channel): array
    {
        $norm = ListingChannelCounts::normalize($channel);
        $mm = MarketplaceListingQtyMatchService::fromMapIssuesSlug($norm);

        $skus = [];
        try {
            if ($mm !== null) {
                $skus = MarketplacePortalInactiveCount::skus($mm);
            }
            if ($skus === [] && ! in_array($mm, ['temu', 'temu2', 'temu3', 'amazon'], true)) {
                $skus = self::fallbackInactiveSkus($norm);
            }
        } catch (\Throwable $e) {
            Log::warning('ListingInactiveParentChildCounts rowsForChannel failed for '.$channel.': '.$e->getMessage());
            $skus = [];
        }

        $skus = array_values(array_unique(array_filter(array_map(
            static fn ($sku) => trim((string) $sku),
            $skus
        ), static fn ($sku) => $sku !== '')));

        $invMap = [];
        try {
            $invMap = MarketplaceListingStockResolver::liveSkuShopifyQtyMapForSkus($skus);
        } catch (\Throwable $e) {
            $invMap = [];
        }

        $out = [];
        $seen = [];
        foreach ($skus as $sku) {
            $key = strtoupper($sku);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $kind = MarketplaceLiveInventoryRules::isParentPlaceholderSku($sku) ? 'parent' : 'child';
            $parent = $kind === 'parent' ? $sku : self::parentSkuFor($sku);
            $inv = (int) (MarketplaceListingStockResolver::qtyFromMap($invMap, $sku) ?? 0);
            $out[] = [
                'sku' => $sku,
                'parent' => $parent,
                'kind' => $kind,
                'inv' => $inv,
                'channel_sku' => $sku,
                'channel_inv' => 0,
                'diff' => $inv,
                'status' => 'Inactive',
                'state' => 'inactive',
            ];
        }

        return $out;
    }

    /**
     * Same SKU set for /inactive-listings master counts and the channel page.
     * Portal inactive SKUs only — do not add extra live-cache rows.
     *
     * @return list<array{sku: string, parent: string, kind: string, inv: int, channel_sku: string, channel_inv: int, diff: int, status: string, state: string}>
     */
    public static function listingRowsForChannel(string $channel): array
    {
        $rows = self::rowsForChannel($channel);
        $norm = ListingChannelCounts::normalize($channel);
        $mm = MarketplaceListingQtyMatchService::fromMapIssuesSlug($norm);
        if ($mm === null || $rows === []) {
            return $rows;
        }

        $bySku = [];
        try {
            foreach (app(MarketplaceListingQtyMatchService::class)->inactiveListingRows($mm, false) as $row) {
                $sku = strtoupper(trim((string) ($row['sku'] ?? '')));
                if ($sku !== '') {
                    $bySku[$sku] = $row;
                }
            }
        } catch (\Throwable $e) {
            $bySku = [];
        }

        foreach ($rows as $i => $row) {
            $hit = $bySku[strtoupper((string) $row['sku'])] ?? null;
            if ($hit === null) {
                continue;
            }
            $inv = (int) ($hit['inv'] ?? $row['inv']);
            $channelInv = (int) ($hit['channel_inv'] ?? $row['channel_inv']);
            $rows[$i]['inv'] = $inv;
            $rows[$i]['channel_inv'] = $channelInv;
            $rows[$i]['diff'] = abs($inv - $channelInv);
            $rows[$i]['channel_sku'] = (string) ($hit['channel_sku'] ?? $row['channel_sku']);
            $rows[$i]['status'] = trim((string) ($hit['status'] ?? '')) !== ''
                ? (string) $hit['status']
                : $row['status'];
            $rows[$i]['state'] = trim((string) ($hit['state'] ?? '')) !== ''
                ? (string) $hit['state']
                : $row['state'];
        }

        return array_values(array_filter(
            $rows,
            static fn (array $row) => MarketplacePortalStatusTabs::isListedComplianceHold(
                (string) ($row['state'] ?? $row['status'] ?? ''),
                isset($row['inactive_reason']) ? (string) $row['inactive_reason'] : null
            )
        ));
    }

    /**
     * Inactive listings that exist in both CP Master and the marketplace.
     * Zero-inventory SKUs are excluded even when the marketplace status is inactive.
     *
     * @return list<array{sku: string, parent: string, kind: string, inv: int, channel_sku: string, channel_inv: int, diff: int, status: string, state: string}>
     */
    public static function cpMasterListingRowsForChannel(string $channel): array
    {
        $norm = ListingChannelCounts::normalize($channel);
        $mm = MarketplaceListingQtyMatchService::fromMapIssuesSlug($norm);
        $activeKeys = $mm !== null ? MarketplacePortalInactiveCount::activeSkuKeys($mm) : [];
        $rows = self::listingRowsForChannel($channel);
        if ($mm !== null && $rows !== []) {
            $skus = array_values(array_filter(array_map(
                static fn (array $row) => trim((string) ($row['sku'] ?? '')),
                $rows
            )));
            try {
                $mpQty = MarketplaceListingStockResolver::stockMapForSkus($mm, $skus);
            } catch (\Throwable $e) {
                $mpQty = [];
            }
            foreach ($rows as $i => $row) {
                if ((int) ($row['channel_inv'] ?? 0) > 0) {
                    continue;
                }
                $qty = MarketplaceListingStockResolver::qtyFromMap($mpQty, (string) ($row['sku'] ?? ''));
                if ($qty !== null) {
                    $rows[$i]['channel_inv'] = (int) $qty;
                }
            }
        }

        return self::keepCpMasterInStockInactiveRows(
            $rows,
            self::cpMasterSkuKeys(),
            $activeKeys
        );
    }

    /**
     * @return array{parent: int, child: int}
     */
    public static function cpMasterListingCountsForChannel(string $channel): array
    {
        $norm = ListingChannelCounts::normalize($channel);
        $mm = MarketplaceListingQtyMatchService::fromMapIssuesSlug($norm);
        $skus = [];
        try {
            if ($mm !== null) {
                $skus = MarketplacePortalInactiveCount::skus($mm);
            }
            if ($skus === [] && ! in_array($mm, ['temu', 'temu2', 'temu3', 'amazon'], true)) {
                $skus = self::fallbackInactiveSkus($norm);
            }
        } catch (\Throwable $e) {
            Log::warning('ListingInactiveParentChildCounts counts failed for '.$channel.': '.$e->getMessage());
            $skus = [];
        }

        $cpKeys = self::cpMasterSkuKeys();
        $activeKeys = $mm !== null ? MarketplacePortalInactiveCount::activeSkuKeys($mm) : [];
        $child = 0;
        $seen = [];
        $parentCandidates = [];
        $parentsWithChild = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '' || ! self::skuMatchesCpKeys($sku, $cpKeys)) {
                continue;
            }
            $isParent = MarketplaceLiveInventoryRules::isParentPlaceholderSku($sku);
            // PARENT placeholder SKUs usually carry no stock of their own, so they are counted
            // when they have stock OR one of their children is an in-stock inactive listing.
            if (! $isParent && ! self::skuHasPositiveInv($sku)) {
                continue;
            }
            if (MarketplacePortalInactiveCount::skuIsActive($sku, $activeKeys)) {
                continue;
            }
            $key = strtoupper($sku);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            if ($isParent) {
                $parentCandidates[$key] = self::skuHasPositiveInv($sku);
            } else {
                $child++;
                $parentKey = strtoupper(self::parentSkuFor($sku));
                if ($parentKey !== '') {
                    $parentsWithChild[$parentKey] = true;
                }
            }
        }

        // Marketplace status tables hold child SKUs only (PARENT rows are never stored there), so a
        // parent is counted once for each parent SKU that has an in-stock inactive child. Explicit
        // PARENT listings reported inactive by the marketplace are added on top.
        $parents = $parentsWithChild;
        foreach ($parentCandidates as $parentKey => $hasInv) {
            if ($hasInv || isset($parentsWithChild[$parentKey])) {
                $parents[$parentKey] = true;
            }
        }

        return [
            'parent' => count($parents),
            'child' => $child,
        ];
    }

    /**
     * Inactive child SKUs of a marketplace that exist in CP Master but have 0 inventory
     * (the SKUs the "Inactive > 0" list leaves out).
     *
     * @return list<array<string, mixed>>
     */
    public static function cpMasterZeroInvRowsForChannel(string $channel): array
    {
        $norm = ListingChannelCounts::normalize($channel);
        $mm = MarketplaceListingQtyMatchService::fromMapIssuesSlug($norm);
        $activeKeys = $mm !== null ? MarketplacePortalInactiveCount::activeSkuKeys($mm) : [];
        $cpKeys = self::cpMasterSkuKeys();

        $out = [];
        foreach (self::rowsForChannel($channel) as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '' || MarketplaceLiveInventoryRules::isParentPlaceholderSku($sku)) {
                continue;
            }
            if (! self::skuMatchesCpKeys($sku, $cpKeys)) {
                continue;
            }
            if (MarketplacePortalInactiveCount::skuIsActive($sku, $activeKeys)) {
                continue;
            }
            if (self::skuHasPositiveInv($sku)) {
                continue;
            }
            $row['inv'] = 0;
            $row['kind'] = 'child';
            $out[] = $row;
        }

        return $out;
    }

    public static function cpMasterZeroInvCountForChannel(string $channel): int
    {
        return count(self::cpMasterZeroInvRowsForChannel($channel));
    }

    /**
     * Inactive 0-inventory SKUs of a marketplace: child SKUs, and the distinct parents they belong to.
     *
     * @return array{parent: int, child: int}
     */
    public static function cpMasterZeroInvCountsForChannel(string $channel): array
    {
        $parents = [];
        $child = 0;
        foreach (self::cpMasterZeroInvRowsForChannel($channel) as $row) {
            $child++;
            $parent = strtoupper(trim((string) ($row['parent'] ?? '')));
            if ($parent !== '') {
                $parents[$parent] = true;
            }
        }

        return ['parent' => count($parents), 'child' => $child];
    }

    /**
     * Keep in-stock CP Master SKUs that exist on the marketplace with inactive status.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, true>  $cpKeys
     * @param  array<string, true>  $activeKeys
     * @return list<array<string, mixed>>
     */
    public static function keepCpMasterInStockInactiveRows(array $rows, array $cpKeys, array $activeKeys = []): array
    {
        $candidates = [];
        $seen = [];
        $parentsWithChild = [];
        foreach ($rows as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '' || ! self::skuMatchesCpKeys($sku, $cpKeys)) {
                continue;
            }
            // PARENT placeholder SKUs usually carry no stock of their own; they are kept below
            // when one of their children is an in-stock inactive listing.
            $isParent = MarketplaceLiveInventoryRules::isParentPlaceholderSku($sku);
            if (! $isParent && ! self::rowHasPositiveInv($row, $sku)) {
                continue;
            }
            if (MarketplacePortalInactiveCount::skuIsActive($sku, $activeKeys)) {
                continue;
            }
            if (! MarketplacePortalStatusTabs::isListedComplianceHold(
                (string) ($row['state'] ?? $row['status'] ?? ''),
                isset($row['inactive_reason']) ? (string) $row['inactive_reason'] : null
            )) {
                continue;
            }
            $key = strtoupper($sku);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $candidates[] = [$row, $sku, $isParent];
            if (! $isParent) {
                $parent = strtoupper(trim((string) ($row['parent'] ?? '')));
                if ($parent === '') {
                    $parent = strtoupper(self::parentSkuFor($sku));
                }
                if ($parent !== '') {
                    $parentsWithChild[$parent] = true;
                }
            }
        }

        $out = [];
        $haveParent = [];
        foreach ($candidates as [$row, $sku, $isParent]) {
            if ($isParent
                && ! self::rowHasPositiveInv($row, $sku)
                && ! isset($parentsWithChild[strtoupper($sku)])
            ) {
                continue;
            }
            if ($isParent) {
                $haveParent[strtoupper($sku)] = true;
            }
            $out[] = $row;
        }

        // The marketplace status tables hold child SKUs only (PARENT rows are never stored there),
        // so a parent with inactive in-stock children is listed here as its own row.
        foreach (array_keys($parentsWithChild) as $parentKey) {
            if (isset($haveParent[$parentKey])) {
                continue;
            }
            $out[] = [
                'sku' => $parentKey,
                'parent' => $parentKey,
                'kind' => 'parent',
                'inv' => 0,
                'channel_sku' => $parentKey,
                'channel_inv' => 0,
                'diff' => 0,
                'status' => 'Inactive',
                'state' => 'inactive',
            ];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function attachParents(array $rows): array
    {
        foreach ($rows as $i => $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            $kind = MarketplaceLiveInventoryRules::isParentPlaceholderSku($sku) ? 'parent' : 'child';
            $parent = trim((string) ($row['parent'] ?? ''));
            if ($parent === '') {
                $parent = $kind === 'parent' ? $sku : self::parentSkuFor($sku);
            }
            $rows[$i]['parent'] = $parent;
            $rows[$i]['kind'] = $kind;
            $rows[$i]['status'] = trim((string) ($row['status'] ?? '')) !== ''
                ? (string) $row['status']
                : 'Inactive';
            $rows[$i]['state'] = trim((string) ($row['state'] ?? '')) !== ''
                ? (string) $row['state']
                : 'inactive';
        }

        return $rows;
    }

    public static function parentSkuFor(string $sku): string
    {
        $sku = strtoupper(trim($sku));
        if ($sku === '') {
            return '';
        }
        if (MarketplaceLiveInventoryRules::isParentPlaceholderSku($sku)) {
            return $sku;
        }
        $map = self::parentByChild();
        if (isset($map[$sku])) {
            return $map[$sku];
        }
        $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);

        return $norm !== '' ? ($map[$norm] ?? '') : '';
    }

    /**
     * Shopify Admin catalog (store=main is B2C / Shopify; store=pls is PLS).
     * Parent = inactive products (draft / archived / unlisted).
     * Child = variant SKUs on those products. If there are no variants, the
     * product count is shown in Child.
     *
     * @return array{parent: int, child: int, url: ?string}
     */
    protected static function shopifyCatalogInactive(string $store, string $norm): array
    {
        $parent = [];
        $child = [];
        if (
            Schema::hasTable('shopify_catalog_products')
            && Schema::hasColumn('shopify_catalog_products', 'status')
        ) {
            $hasVariants = Schema::hasTable('shopify_catalog_variants')
                && Schema::hasColumn('shopify_catalog_variants', 'sku');
            if ($hasVariants) {
                $rows = DB::table('shopify_catalog_variants as v')
                    ->join('shopify_catalog_products as p', 'p.id', '=', 'v.shopify_catalog_product_id')
                    ->where('v.store', $store)
                    ->whereNotNull('v.sku')
                    ->where('v.sku', '!=', '')
                    ->select(['v.sku', 'p.id as product_pk', 'p.status']);
                foreach ($rows->cursor() as $row) {
                    if (MarketplacePortalStatusTabs::bucket((string) ($row->status ?? '')) !== 'inactive') {
                        continue;
                    }
                    $sku = trim((string) ($row->sku ?? ''));
                    if ($sku === '' || MarketplaceLiveInventoryRules::isParentPlaceholderSku($sku)) {
                        continue;
                    }
                    if (! self::skuHasPositiveInv($sku)) {
                        continue;
                    }
                    $parent['p:'.(int) $row->product_pk] = true;
                    $child[strtoupper($sku)] = true;
                }
            } else {
                $q = DB::table('shopify_catalog_products')->where('status', '!=', '');
                if (Schema::hasColumn('shopify_catalog_products', 'store')) {
                    $q->where('store', $store);
                }
                foreach ($q->get(['id', 'status']) as $row) {
                    if (MarketplacePortalStatusTabs::bucket((string) ($row->status ?? '')) !== 'inactive') {
                        continue;
                    }
                    $parent['p:'.(int) $row->id] = true;
                }
            }
        }

        if ($parent !== [] && $child === []) {
            $child = $parent;
            $parent = [];
        }

        $url = null;
        try {
            $url = MappingChannelCounts::listingsInactiveUrlForSlug($norm);
        } catch (\Throwable $e) {
            $url = null;
        }

        return [
            'parent' => count($parent),
            'child' => count($child),
            'url' => $url,
        ];
    }

    /**
     * True when shopify_skus.inv is a positive number (same 0 Inv rule as CP Master).
     */
    protected static function skuHasPositiveInv(string $sku): bool
    {
        $sku = trim($sku);
        if ($sku === '') {
            return false;
        }
        $keys = self::positiveInvKeys();
        $upper = strtoupper($sku);
        if (isset($keys[$upper])) {
            return true;
        }
        $norm = \App\Models\ShopifySku::normalizeSkuForShopifyLookup($sku);

        return $norm !== '' && isset($keys[$norm]);
    }

    /**
     * @return array<string, true>
     */
    protected static function positiveInvKeys(): array
    {
        if (self::$positiveInvKeys !== null) {
            return self::$positiveInvKeys;
        }

        self::$positiveInvKeys = [];
        try {
            if (! Schema::hasTable('shopify_skus') || ! Schema::hasColumn('shopify_skus', 'inv')) {
                return self::$positiveInvKeys;
            }
            foreach (DB::table('shopify_skus')->select(['sku', 'inv'])->whereNotNull('sku')->cursor() as $row) {
                $inv = $row->inv ?? null;
                if ($inv === null || $inv === '' || ! is_numeric($inv) || (float) $inv <= 0) {
                    continue;
                }
                $sku = trim((string) ($row->sku ?? ''));
                if ($sku === '') {
                    continue;
                }
                self::$positiveInvKeys[strtoupper($sku)] = true;
                $norm = \App\Models\ShopifySku::normalizeSkuForShopifyLookup($sku);
                if ($norm !== '') {
                    self::$positiveInvKeys[$norm] = true;
                }
            }
        } catch (\Throwable $e) {
            try {
                Log::warning('ListingInactiveParentChildCounts: load inv failed: '.$e->getMessage());
            } catch (\Throwable $ignored) {
                // unit tests without a Laravel container
            }
        }

        return self::$positiveInvKeys;
    }

    /**
     * @return list<string>
     */
    protected static function childKeysForParent(string $parentKey): array
    {
        $map = self::childrenByParent();
        $parentKey = strtoupper(trim($parentKey));

        return $map[$parentKey] ?? [];
    }

    /**
     * @return array<string, list<string>>
     */
    protected static function childrenByParent(): array
    {
        if (self::$childrenByParent !== null) {
            return self::$childrenByParent;
        }

        self::$childrenByParent = [];
        self::$parentByChild = [];
        try {
            if (! Schema::hasTable('product_master') || ! Schema::hasColumn('product_master', 'sku')) {
                return self::$childrenByParent;
            }
            $q = DB::table('product_master')->whereNotNull('sku')->where('sku', '!=', '');
            if (Schema::hasColumn('product_master', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            $select = ['sku'];
            if (Schema::hasColumn('product_master', 'parent')) {
                $select[] = 'parent';
            }
            foreach ($q->get($select) as $row) {
                $child = strtoupper(trim((string) ($row->sku ?? '')));
                $parent = strtoupper(trim((string) ($row->parent ?? '')));
                if ($child === '' || $parent === '' || MarketplaceLiveInventoryRules::isParentPlaceholderSku($child)) {
                    continue;
                }
                self::$childrenByParent[$parent][] = $child;
                self::$parentByChild[$child] = $parent;
                $normChild = ShopifySku::normalizeSkuForShopifyLookup($child);
                if ($normChild !== '' && ! isset(self::$parentByChild[$normChild])) {
                    self::$parentByChild[$normChild] = $parent;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ListingInactiveParentChildCounts: load parent map failed: '.$e->getMessage());
        }

        return self::$childrenByParent;
    }

    /**
     * @return array<string, string>
     */
    protected static function parentByChild(): array
    {
        if (self::$parentByChild !== null) {
            return self::$parentByChild;
        }
        self::childrenByParent();

        return self::$parentByChild ?? [];
    }

    /**
     * @return array<string, true>
     */
    public static function cpMasterSkuKeys(): array
    {
        if (self::$cpMasterSkuKeys !== null) {
            return self::$cpMasterSkuKeys;
        }

        self::$cpMasterSkuKeys = [];
        try {
            if (! Schema::hasTable('product_master') || ! Schema::hasColumn('product_master', 'sku')) {
                return self::$cpMasterSkuKeys;
            }
            $q = DB::table('product_master')->whereNotNull('sku')->where('sku', '!=', '');
            if (Schema::hasColumn('product_master', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            $hasValues = Schema::hasColumn('product_master', 'Values');
            $select = $hasValues ? ['sku', 'Values'] : ['sku'];
            foreach ($q->select($select)->cursor() as $row) {
                $sku = trim((string) ($row->sku ?? ''));
                if ($sku === '') {
                    continue;
                }
                if ($hasValues && strtolower(ProductMaster::statusValueFromValues($row->Values ?? [])) !== 'active') {
                    continue;
                }
                self::$cpMasterSkuKeys[strtoupper($sku)] = true;
                $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
                if ($norm !== '') {
                    self::$cpMasterSkuKeys[$norm] = true;
                }
                $compact = ShopifySku::compactSkuForLookup($sku);
                if ($compact !== '') {
                    self::$cpMasterSkuKeys[$compact] = true;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ListingInactiveParentChildCounts: load CP Master SKUs failed: '.$e->getMessage());
        }

        return self::$cpMasterSkuKeys;
    }

    /**
     * @param  array<string, true>  $cpKeys
     */
    public static function skuMatchesCpKeys(string $sku, array $cpKeys): bool
    {
        $sku = trim($sku);
        if ($sku === '') {
            return false;
        }
        if (isset($cpKeys[strtoupper($sku)])) {
            return true;
        }
        $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
        if ($norm !== '' && isset($cpKeys[$norm])) {
            return true;
        }
        $compact = ShopifySku::compactSkuForLookup($sku);

        return $compact !== '' && isset($cpKeys[$compact]);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected static function rowHasPositiveInv(array $row, string $sku): bool
    {
        if (self::positiveInvKeys() !== []) {
            return self::skuHasPositiveInv($sku);
        }

        if (array_key_exists('inv', $row) && $row['inv'] !== null && $row['inv'] !== '') {
            return is_numeric($row['inv']) && (float) $row['inv'] > 0;
        }

        return false;
    }

    /**
     * Channels that are not in Marketplace Manager (Doba, Walmart, FB, …)
     * still use listing-status JSON / live_inactive when present.
     *
     * @return list<string>
     */
    protected static function fallbackInactiveSkus(string $norm): array
    {
        $tables = self::listingStatusTables($norm);
        $out = [];
        $seen = [];
        foreach ($tables as $table) {
            foreach (self::inactiveSkusFromJsonTable($table) as $sku) {
                $key = strtoupper($sku);
                if ($sku === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $out[] = $sku;
            }
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    protected static function listingStatusTables(string $norm): array
    {
        $regKey = match ($norm) {
            'ebay1', 'ebayone', 'ebay' => 'ebay',
            'ebay2' => 'ebaytwo',
            'ebay3' => 'ebaythree',
            'tiktok' => 'tiktokshop',
            'tiktok2' => 'tiktokshop2',
            'bestbuy' => 'bestbuyusa',
            'macy' => 'macys',
            'newegg' => 'neweggb2c',
            'shopify', 'shopifyb2c' => 'shopifyb2c',
            'facebookmarketplace' => 'fbmarketplace',
            default => $norm,
        };

        $cfg = ChannelListingRegistry::get($regKey);
        $statusClass = $cfg['status'] ?? null;
        if (! is_string($statusClass) || ! class_exists($statusClass)) {
            return [];
        }
        try {
            return [(new $statusClass)->getTable()];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @return list<string>
     */
    protected static function inactiveSkusFromJsonTable(string $table): array
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'sku') || ! Schema::hasColumn($table, 'value')) {
            return [];
        }

        $out = [];
        $seen = [];
        $query = DB::table($table)
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->select(['sku', 'value'])
            ->orderBy('sku');

        $query->chunk(500, function ($rows) use (&$out, &$seen) {
            foreach ($rows as $row) {
                $sku = trim((string) ($row->sku ?? ''));
                if ($sku === '') {
                    continue;
                }
                $key = strtoupper($sku);
                if (isset($seen[$key])) {
                    continue;
                }
                $value = $row->value;
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    $value = is_array($decoded) ? $decoded : [];
                }
                if (! is_array($value)) {
                    continue;
                }
                $raw = self::jsonStatusRaw($value);
                if (MarketplacePortalStatusTabs::bucket($raw) !== 'inactive') {
                    continue;
                }
                $seen[$key] = true;
                $out[] = $sku;
            }
        });

        return $out;
    }

    /**
     * @param  array<string, mixed>  $value
     */
    protected static function jsonStatusRaw(array $value): string
    {
        $map = [];
        foreach ($value as $key => $item) {
            if (is_array($item) || is_object($item)) {
                continue;
            }
            $norm = strtolower(str_replace([' ', '-', '/'], '_', (string) $key));
            $map[$norm] = $item;
        }
        foreach (['live_inactive', 'listing_status', 'status', 'state'] as $key) {
            if (! array_key_exists($key, $map)) {
                continue;
            }
            $raw = trim((string) $map[$key]);
            if ($raw !== '') {
                return $raw;
            }
        }

        return '';
    }
}
