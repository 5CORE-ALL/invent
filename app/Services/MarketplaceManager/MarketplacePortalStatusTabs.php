<?php

namespace App\Services\MarketplaceManager;

use App\Models\ShopifySku;
use App\Support\Marketplace\MarketplaceListingPresence;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Inv SKU Match / Mismatch stay qty buckets.
 * Active SKU / Inactive SKU are seller-portal status (query keys mismatch_inactive / matched_inactive).
 */
final class MarketplacePortalStatusTabs
{
    /**
     * Seller-portal Active vs Inactive from listing state only (not Shopify qty).
     */
    public static function bucket(?string $state): string
    {
        $state = strtolower(trim((string) $state));
        $state = str_replace([' ', '-'], '_', $state);
        if (MarketplaceListingPresence::isAbsent($state)) {
            return 'other';
        }
        if (in_array($state, [
            'active', '1', 'true', 'live', 'onselling', 'on_selling',
            'published', 'enabled', 'buyable', 'buyable_by_quantity', 'listed',
            'activate', 'out_of_stock', 'oos', 'discoverable', 'approved', 'available', 'visible',
            'for_sale',
        ], true)) {
            return 'active';
        }
        if (in_array($state, [
            'inactive', '0', 'false', 'offline', 'ended', 'disabled',
            'auditing', 'editingrequired',
            'editing_required', 'under_review',
            'seller_deactivated', 'platform_deactivated', 'freeze',
            'incomplete', 'suppressed', 'blocked', 'unsold',
            'rejected', 'suspended', 'hidden', 'closed',
        ], true)) {
            return 'inactive';
        }
        if (in_array($state, ['', 'other', 'missing', 'not_listed'], true)) {
            return 'other';
        }

        return 'inactive';
    }

    /**
     * /inactive-listings: SKU exists on the marketplace and portal status is inactive.
     * Missing / never-listed SKUs stay on Missing Listing. Inventory is checked separately.
     */
    public static function isListedComplianceHold(?string $state, ?string $reason = null): bool
    {
        $raw = strtolower(trim((string) $state));
        $raw = str_replace([' ', '-'], '_', $raw);
        if (in_array($raw, ['missing', 'not_listed'], true)) {
            return false;
        }

        // Empty state still counts: the SKU already came from the portal inactive list.
        return self::bucket($raw === '' ? 'inactive' : $raw) === 'inactive';
    }

    /**
     * @param  array<int, mixed>|null  $liveRows
     * @return array{active: list<string>, inactive: list<string>, absent: list<string>}
     */
    public static function skuLists(?array $liveRows): array
    {
        $rank = ['inactive' => 1, 'absent' => 2, 'active' => 3];
        $best = [];
        $skuByNorm = [];
        foreach ($liveRows ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $norm = strtoupper(ShopifySku::normalizeSkuForShopifyLookup($sku) ?: $sku);
            if ($norm === '') {
                continue;
            }
            $state = (string) ($row['state'] ?? '');
            if (MarketplaceListingPresence::isAbsent($state)) {
                $kind = 'absent';
            } else {
                $bucket = self::bucket($state);
                if ($bucket === 'active') {
                    $kind = 'active';
                } elseif ($bucket === 'inactive') {
                    $kind = 'inactive';
                } else {
                    continue;
                }
            }
            $current = $best[$norm] ?? null;
            if ($current !== null && $rank[$kind] <= $rank[$current]) {
                continue;
            }
            $best[$norm] = $kind;
            $skuByNorm[$norm] = $sku;
        }

        $active = [];
        $inactive = [];
        $absent = [];
        foreach ($best as $norm => $kind) {
            $sku = $skuByNorm[$norm];
            if ($kind === 'active') {
                $active[] = $sku;
            } elseif ($kind === 'absent') {
                $absent[] = $sku;
            } else {
                $inactive[] = $sku;
            }
        }

        return ['active' => $active, 'inactive' => $inactive, 'absent' => $absent];
    }

    /**
     * @param  array<string, mixed>  $counts
     * @param  list<string>  $matchedQty
     * @param  list<string>  $mismatchQty
     * @param  list<string>  $zeroQty
     * @param  array<int, mixed>|null  $liveRows
     * @return array{
     *   counts: array<string, mixed>,
     *   matchedActive: list<string>,
     *   mismatchActive: list<string>,
     *   matchedInactive: list<string>,
     *   mismatchInactive: list<string>
     * }
     */
    public static function overlayQtyAndPortal(
        array $counts,
        array $matchedQty,
        array $mismatchQty,
        array $zeroQty,
        ?array $liveRows
    ): array {
        $portal = self::skuLists($liveRows);
        // Inv SKU Mismatch is for listings that are still live. Inactive / ended
        // rows stay on the Inactive SKU tab. Unlisted / deleted rows are missing.
        $absent = $portal['absent'];
        $matchedQty = self::withoutSkus($matchedQty, $absent);
        $zeroQty = self::withoutSkus($zeroQty, $absent);
        $mismatchActive = self::withoutSkus($mismatchQty, array_merge($portal['inactive'], $absent));
        $counts['matched'] = count($matchedQty);
        $counts['mismatch'] = count($mismatchActive);
        $counts['zero'] = count($zeroQty);
        $counts['matched_inactive'] = count($portal['inactive']);
        $counts['mismatch_inactive'] = count($portal['active']);
        $counts['linked'] = $counts['matched'] + $counts['mismatch'] + $counts['zero'];
        $counts['linked_with_inv'] = $counts['matched'];
        $counts['linked_zero_inv'] = $counts['zero'];

        // Leave the Inv SKU Mismatch list this page shows for its "Push Shopify inventory" button.
        \App\Support\Marketplace\MarketplacePageMismatchList::remember(
            ShopifyLiveVerifiedCatalogService::lastMarketplace(),
            $mismatchActive
        );

        return [
            'counts' => $counts,
            'matchedActive' => $matchedQty,
            'mismatchActive' => $mismatchActive,
            'matchedInactive' => $portal['inactive'],
            'mismatchInactive' => $portal['active'],
        ];
    }

    /**
     * Drop seller-portal inactive SKUs from a qty tab (Inv SKU Mismatch, Linked mismatch).
     *
     * @param  list<string>  $skus
     * @param  array<int, mixed>|null  $liveRows
     * @return list<string>
     */
    public static function withoutInactiveSkus(array $skus, ?array $liveRows): array
    {
        $portal = self::skuLists($liveRows);

        return self::withoutSkus($skus, array_merge($portal['inactive'], $portal['absent']));
    }

    /**
     * Drop SKUs whose portal row is deleted, unlisted, or otherwise not a listing,
     * so they count as missing instead of linked.
     *
     * @param  list<string>  $skus
     * @param  array<int, mixed>|null  $liveRows
     * @return list<string>
     */
    public static function withoutAbsentSkus(array $skus, ?array $liveRows): array
    {
        return self::withoutSkus($skus, self::skuLists($liveRows)['absent']);
    }

    /**
     * Drop SKUs that have no row at all in the live listings: the marketplace does not list them any more
     * (they were listed once, so a local row and an old qty remain). Left unchanged when the live rows are
     * empty or tiny, because then the live rows themselves are probably incomplete.
     *
     * @param  list<string>  $skus
     * @param  array<int, mixed>|null  $liveRows
     * @return list<string>
     */
    public static function withoutUnlistedSkus(array $skus, ?array $liveRows): array
    {
        $skus = array_values(array_map(static fn ($sku) => (string) $sku, $skus));
        if ($skus === [] || $liveRows === null || $liveRows === []) {
            return $skus;
        }

        $present = [];
        foreach ($liveRows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $present[strtoupper($sku)] = true;
            $norm = strtoupper(ShopifySku::normalizeSkuForShopifyLookup($sku) ?: $sku);
            if ($norm !== '') {
                $present[$norm] = true;
            }
        }
        // A tiny live list is a half-loaded cache, not the real catalog: do not judge SKUs by it.
        if (count($present) < 20) {
            return $skus;
        }

        $kept = [];
        foreach ($skus as $sku) {
            $upper = strtoupper(trim($sku));
            $norm = strtoupper(ShopifySku::normalizeSkuForShopifyLookup($sku) ?: $sku);
            if (isset($present[$upper]) || ($norm !== '' && isset($present[$norm]))) {
                $kept[] = $sku;
            }
        }

        return $kept;
    }

    /**
     * @param  list<string>  $skus
     * @param  list<string>  $exclude
     * @return list<string>
     */
    public static function withoutSkus(array $skus, array $exclude): array
    {
        $drop = [];
        foreach ($exclude as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $upper = strtoupper($sku);
            $norm = strtoupper(ShopifySku::normalizeSkuForShopifyLookup($sku) ?: $sku);
            $drop[$upper] = true;
            if ($norm !== '') {
                $drop[$norm] = true;
            }
        }
        if ($drop === []) {
            return array_values(array_map(static fn ($sku) => (string) $sku, $skus));
        }

        $out = [];
        foreach ($skus as $sku) {
            $sku = (string) $sku;
            $upper = strtoupper(trim($sku));
            $norm = strtoupper(ShopifySku::normalizeSkuForShopifyLookup($sku) ?: $sku);
            if (($upper !== '' && isset($drop[$upper])) || ($norm !== '' && isset($drop[$norm]))) {
                continue;
            }
            $out[] = $sku;
        }

        return $out;
    }

    /**
     * @param  array<int, mixed>|null  $liveRows
     */
    public static function paginate(
        string $status,
        array $skus,
        ?array $liveRows,
        string $searchSku,
        string $searchName,
        int $page,
        int $perPage,
        string $stateProperty,
        string $titleProperty
    ): LengthAwarePaginator {
        $searchSkuU = strtoupper($searchSku);
        $searchNameU = strtoupper($searchName);
        $bySku = [];
        foreach ($liveRows ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $bySku[strtoupper($sku)] = $row;
            $norm = strtoupper(ShopifySku::normalizeSkuForShopifyLookup($sku) ?: $sku);
            if ($norm !== '') {
                $bySku[$norm] = $row;
            }
        }

        $filtered = [];
        foreach ($skus as $sku) {
            $sku = (string) $sku;
            $row = $bySku[strtoupper($sku)]
                ?? $bySku[strtoupper(ShopifySku::normalizeSkuForShopifyLookup($sku) ?: $sku)]
                ?? [];
            $title = (string) ($row['title'] ?? $sku);
            if ($searchSkuU !== '' && ! str_contains(strtoupper($sku), $searchSkuU)) {
                continue;
            }
            if ($searchNameU !== '' && ! str_contains(strtoupper($title.' '.$sku), $searchNameU)) {
                continue;
            }
            $filtered[] = $sku;
        }

        $total = count($filtered);
        $slice = array_slice($filtered, ($page - 1) * $perPage, $perPage);
        $shopifyRows = [];
        if ($slice !== []) {
            foreach (ShopifySku::query()->whereIn('sku', $slice)->get() as $row) {
                $key = strtoupper(trim((string) $row->sku));
                $shopifyRows[$key] = $row;
                $norm = strtoupper(ShopifySku::normalizeSkuForShopifyLookup((string) $row->sku) ?: (string) $row->sku);
                if ($norm !== '' && ! isset($shopifyRows[$norm])) {
                    $shopifyRows[$norm] = $row;
                }
            }
        }
        $liveShopifyQty = MarketplaceListingStockResolver::liveSkuShopifyQtyMapForSkus($slice);

        $items = [];
        foreach ($slice as $sku) {
            $cachedRow = $bySku[strtoupper($sku)]
                ?? $bySku[strtoupper(ShopifySku::normalizeSkuForShopifyLookup($sku) ?: $sku)]
                ?? [];
            $shopify = $shopifyRows[strtoupper($sku)]
                ?? $shopifyRows[strtoupper(ShopifySku::normalizeSkuForShopifyLookup($sku) ?: $sku)]
                ?? null;
            $shopifyQty = $shopify
                ? MarketplaceListingStockResolver::shopifyQtyFromLiveMapOrRow($liveShopifyQty, $shopify, $sku)
                : null;
            $aeQty = array_key_exists('inventory', $cachedRow) && $cachedRow['inventory'] !== null
                ? (int) $cachedRow['inventory']
                : null;
            $state = (string) ($cachedRow['state'] ?? $status);
            $shopifyTitle = $shopify
                ? (trim(($shopify->goods_summary ?? $shopify->product_title ?? '').($shopify->variant_title ? ' — '.$shopify->variant_title : '')) ?: $sku)
                : ($cachedRow['title'] ?? $sku);
            $item = [
                'shopify_sku_id' => $shopify->id ?? null,
                'product_id' => $cachedRow['product_id'] ?? null,
                'sku_id' => $cachedRow['sku_id'] ?? null,
                'sku' => $sku,
                'title' => $shopifyTitle,
                $titleProperty => $cachedRow['title'] ?? null,
                'image_src' => $shopify->image_src ?? null,
                'price' => $cachedRow['price'] ?? null,
                'shopify_price' => $shopify->b2c_price ?? $shopify->price ?? null,
                'quantity' => $aeQty,
                'ae_quantity' => $aeQty,
                'shopify_quantity' => $shopifyQty,
                'linked' => $shopify !== null,
                'listing_status' => $shopify ? 'linked' : 'not_in_shopify',
                $stateProperty => $state !== '' ? $state : $status,
                'mp_state' => $state !== '' ? $state : $status,
                'inactive_reason' => $status === 'inactive'
                    ? self::inactiveReason($cachedRow, $aeQty)
                    : null,
            ];
            $items[] = (object) $item;
        }

        return new LengthAwarePaginator(
            $items,
            $total,
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public static function inactiveReason(array $row, mixed $inventory): ?string
    {
        $named = trim((string) ($row['inactive_reason'] ?? $row['status_reason'] ?? ''));
        if ($named !== '') {
            return $named;
        }
        $state = strtolower(trim((string) ($row['state'] ?? '')));
        if ($state !== '' && ! in_array($state, ['active', 'inactive'], true)) {
            return str_replace('_', ' ', $state);
        }
        if ($inventory !== null && (int) $inventory <= 0) {
            return 'Out of stock';
        }

        return null;
    }
}
