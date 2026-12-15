<?php

namespace App\Services\MarketplaceManager;

use App\Models\ShopifySku;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Qty mismatch used by Marketplace Manager listings tabs and /map-issues.
 * Missing Mapping = Active SKU Mismatch + Inactive SKU Mismatch
 * (equal qty, or gap ≤ max(3 units, 3% of Shopify)).
 */
final class MarketplaceListingQtyMatchService
{
    public const CACHE_PREFIX = 'mm_listing_mismatch_v6:';

    /**
     * /map-issues slug → Marketplace Manager channel.
     */
    public static function fromMapIssuesSlug(string $slug): ?string
    {
        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '', trim($slug)) ?? '');

        return match ($slug) {
            'ebay', 'ebay1', 'ebayone' => 'ebay1',
            'ebay2', 'ebaytwo' => 'ebay2',
            'ebay3', 'ebaythree' => 'ebay3',
            'macys', 'macy' => 'macy',
            'bestbuy', 'bestbuyusa' => 'bestbuy',
            'tiktok', 'tiktokshop' => 'tiktok',
            'tiktok2', 'tiktokshop2' => 'tiktok2',
            'newegg', 'neweggb2c' => 'newegg',
            'b5cb2b', 'business5coreb2b' => 'b5cb2b',
            'temu', 'temu2', 'temu3', 'shein', 'aliexpress', 'pls', 'wayfair', 'faire',
            'topdawg', 'amazon', 'reverb', 'doba', 'purchasingpower', 'alibaba' => $slug,
            default => null,
        };
    }

    public function mismatchCount(string $mmChannel): int
    {
        return count($this->mismatchSkus($mmChannel));
    }

    public function linkedMismatchCount(string $mmChannel): int
    {
        return count($this->linkedMismatchSkus($mmChannel));
    }

    /**
     * Same number as the listings Inv SKU Mismatch tab.
     */
    public function activeMismatchCount(string $mmChannel, bool $fetchLiveIfCold = true): int
    {
        return count($this->activeMismatchSkus($mmChannel, $fetchLiveIfCold));
    }

    /**
     * @return list<string>
     */
    public function activeMismatchSkus(string $mmChannel, bool $fetchLiveIfCold = true): array
    {
        $skus = $this->activeMismatchSkusRaw($mmChannel, $fetchLiveIfCold);
        if ($skus === []) {
            return [];
        }

        // Alibaba sourcing / customization listings keep no stock (Alibaba rejects every write): not a mismatch.
        if (strtolower(trim($mmChannel)) === 'alibaba') {
            $noStock = array_flip(array_map('strtoupper', \App\Services\AlibabaApiService::skusHoldingNoStock($skus)));
            if ($noStock !== []) {
                $skus = array_values(array_filter($skus, static fn ($s): bool => ! isset($noStock[strtoupper(trim((string) $s))])));
            }
        }

        // A SKU the marketplace no longer lists (it was listed before, the local row is just old) is not a
        // qty mismatch: nothing can be pushed to it. Drop SKUs that have no row at all in the live listings.
        try {
            $channel = strtolower(trim($mmChannel));
            $pass = app(MarketplaceMismatchInventoryPass::class);
            $live = in_array($channel, ['ebay1', 'ebay2', 'ebay3', 'shein'], true)
                ? $pass->peekLiveRows($channel)
                : $pass->localRowsForStateSplit($channel, false);

            return MarketplacePortalStatusTabs::withoutUnlistedSkus($skus, is_array($live) ? $live : null);
        } catch (\Throwable $e) {
            return $skus;
        }
    }

    /**
     * @return list<string>
     */
    protected function activeMismatchSkusRaw(string $mmChannel, bool $fetchLiveIfCold = true): array
    {
        // Shein: /map-issues must show the very list the Shein listings tab shows, so reuse the page's own logic.
        if (strtolower(trim($mmChannel)) === 'shein') {
            try {
                return app(\App\Http\Controllers\MarketPlace\SheinSyncController::class)->activeMismatchSkusForMapIssues();
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Shein listings-tab mismatch list failed, using generic count: '.$e->getMessage());
            }
        }

        // eBay 3: the listings page checks live eBay quantities before it lists a mismatch. /map-issues used the
        // saved quantities only and showed hundreds the page did not (page 0, /map-issues 446). Use the page's code.
        if (strtolower(trim($mmChannel)) === 'ebay3') {
            try {
                return Cache::remember('mm_ebay3_map_issues_active_v1', now()->addMinutes(5), static function (): array {
                    return app(\App\Http\Controllers\MarketPlace\Ebay3SyncController::class)->activeMismatchSkusForMapIssues();
                });
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('eBay 3 listings-tab mismatch list failed, using generic count: '.$e->getMessage());
            }
        }

        $mismatch = $this->mismatchSkus($mmChannel);

        // The saved-qty classification above misses a SKU whose local qty was already set to an earlier push
        // target while the marketplace itself still shows another qty (the listings tab shows it, the push button
        // and the automatic push saw nothing). Add every linked SKU whose LIVE marketplace qty is off.
        $rows = app(MarketplaceMismatchInventoryPass::class)->localRowsForStateSplit($mmChannel, false);
        $liveRows = is_array($rows) ? $rows : null;
        try {
            $mismatch = array_values(array_merge($mismatch, $this->liveQtyMismatchSkus($mmChannel, $liveRows)));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('live qty mismatch discovery failed: '.$e->getMessage(), ['channel' => $mmChannel]);
        }
        if ($mismatch === []) {
            return [];
        }

        $out = [];
        $seen = [];
        foreach ($mismatch as $sku) {
            $norm = ShopifySku::normalizeSkuForShopifyLookup((string) $sku);
            if ($norm === '' || isset($seen[$norm])) {
                continue;
            }
            $seen[$norm] = true;
            $out[] = (string) $sku;
        }

        if ($out === []) {
            return [];
        }

        // Same qty the listings tab shows. A local mapping qty here kept SKUs on
        // /map-issues after the marketplace page had already matched them.
        $shopify = MarketplaceListingStockResolver::liveSkuShopifyQtyMapForSkus($out);
        $mp = MarketplaceListingStockResolver::stockMapFromLiveListingRows($liveRows);
        if ($mp === []) {
            $mp = $this->localStockMap($mmChannel, $out);
        }
        $real = [];
        foreach ($out as $sku) {
            $shopifyQty = MarketplaceListingStockResolver::qtyFromMap($shopify, (string) $sku);
            $mpQty = MarketplaceListingStockResolver::qtyFromMap($mp, (string) $sku);
            if ($shopifyQty !== null && MarketplaceLiveInventoryRules::qtyWithinMismatchTolerance((int) $shopifyQty, $mpQty, $mmChannel)) {
                continue;
            }
            $real[] = (string) $sku;
        }

        return MarketplacePortalStatusTabs::withoutInactiveSkus($real, $liveRows);
    }

    /**
     * Linked SKUs whose live marketplace qty (the qty the listings tab shows) is outside tolerance of Shopify.
     * Empty when the live listing rows are missing or too few to trust.
     *
     * @param  array<int, mixed>|null  $liveRows
     * @return list<string>
     */
    protected function liveQtyMismatchSkus(string $mmChannel, ?array $liveRows): array
    {
        if ($liveRows === null || count($liveRows) < 20) {
            return [];
        }
        $mp = MarketplaceListingStockResolver::stockMapFromLiveListingRows($liveRows);
        if ($mp === []) {
            return [];
        }
        $linked = app(MarketplaceMismatchInventoryPass::class)->linkedSkus(strtolower(trim($mmChannel)));
        if ($linked === []) {
            return [];
        }
        $held = strtolower(trim($mmChannel)) === 'temu2' ? Temu2LowNroiAutoPush::lowSkuSet() : [];
        $shopify = MarketplaceListingStockResolver::liveSkuShopifyQtyMapForSkus($linked);
        $out = [];
        foreach ($linked as $sku) {
            $sku = (string) $sku;
            if ($held !== [] && isset($held[strtoupper(trim($sku))])) {
                continue;
            }
            $shopifyQty = MarketplaceListingStockResolver::qtyFromMap($shopify, $sku);
            $liveQty = MarketplaceListingStockResolver::qtyFromMap($mp, $sku);
            if ($shopifyQty === null || $liveQty === null) {
                continue;
            }
            if (! MarketplaceLiveInventoryRules::qtyWithinMismatchTolerance((int) $shopifyQty, (int) $liveQty, $mmChannel)) {
                $out[] = $sku;
            }
        }

        return $out;
    }

    /**
     * SKUs from $skus whose marketplace qty is still outside tolerance of Shopify.
     * Used right after a push to decide which SKUs need another attempt.
     *
     * @param  list<string>  $skus
     * @return list<string>
     */
    public function stillMismatched(string $mmChannel, array $skus): array
    {
        $mmChannel = strtolower(trim($mmChannel));
        $skus = array_values(array_unique(array_filter(array_map(
            static fn ($s) => trim((string) $s),
            $skus
        ), static fn (string $s) => $s !== '')));
        if ($skus === []) {
            return [];
        }

        try {
            Cache::forget(self::CACHE_PREFIX.$mmChannel);
        } catch (\Throwable $e) {
            // ignore
        }

        $shopify = MarketplaceListingStockResolver::liveSkuShopifyQtyMapForSkus($skus);
        // Same qty the listings tab shows. Local stock is overwritten with the
        // push target on success, which used to mark the SKU fixed while the
        // page still showed the old marketplace total.
        $mp = $this->liveListingQtyMap($mmChannel);
        if ($mp === []) {
            $mp = $this->localStockMap($mmChannel, $skus);
        }
        $heldSet = $mmChannel === 'temu2' ? Temu2LowNroiAutoPush::lowSkuSet() : [];
        $out = [];
        foreach ($skus as $sku) {
            if ($heldSet !== [] && (isset($heldSet[strtoupper($sku)]) || isset($heldSet[strtoupper(ShopifySku::normalizeSkuForShopifyLookup($sku))]))) {
                continue;
            }
            $shopifyQty = MarketplaceListingStockResolver::qtyFromMap($shopify, $sku);
            if ($shopifyQty === null) {
                continue;
            }
            $mpQty = MarketplaceListingStockResolver::qtyFromMap($mp, $sku);
            if (! MarketplaceLiveInventoryRules::qtyWithinMismatchTolerance((int) $shopifyQty, $mpQty, $mmChannel)) {
                $out[] = $sku;
            }
        }

        return $out;
    }

    /**
     * Inactive SKU tab = seller-portal inactive listings (not qty-matched Shopify SKUs).
     *
     * @return list<string>
     */
    public function inactiveListingSkus(string $mmChannel, bool $fetchLiveIfCold = true): array
    {
        $rows = $this->inactiveListingRows($mmChannel, $fetchLiveIfCold);

        return array_values(array_map(static fn (array $row): string => (string) $row['sku'], $rows));
    }

    public function inactiveListingCount(string $mmChannel, bool $fetchLiveIfCold = true): int
    {
        return count($this->inactiveListingSkus($mmChannel, $fetchLiveIfCold));
    }

    /**
     * @return list<array{sku: string, channel_sku: string, inv: float, channel_inv: float, diff: float, status: string, state: string}>
     */
    public function inactiveListingRows(string $mmChannel, bool $fetchLiveIfCold = true): array
    {
        return $this->portalInactiveRows($mmChannel, $fetchLiveIfCold);
    }

    /**
     * Inactive SKU = seller-portal inactive listings from live cache (not qty-matched Shopify SKUs).
     *
     * @return list<array{sku: string, channel_sku: string, inv: float, channel_inv: float, diff: float, status: string, state: string}>
     */
    protected function portalInactiveRows(string $mmChannel, bool $fetchLiveIfCold): array
    {
        $pass = app(MarketplaceMismatchInventoryPass::class);
        if ($mmChannel === 'temu2' || $mmChannel === 'temu3') {
            $live = $mmChannel === 'temu3' ? app(Temu3LiveListingsService::class) : app(Temu2LiveListingsService::class);
            $cached = $live->peekCached();
            if ((! is_array($cached) || $cached === []) && $fetchLiveIfCold) {
                $cached = $live->all(false);
            }
            $liveRows = is_array($cached) ? $cached : [];
        } else {
            $liveRows = $fetchLiveIfCold
                ? $pass->liveRowsForStateSplit($mmChannel, true)
                : $pass->localRowsForStateSplit($mmChannel, false);
        }
        if (! is_array($liveRows)) {
            $liveRows = [];
        }
        $liveRows = MarketplacePortalInactiveCount::applyToLiveRows($mmChannel, $liveRows);

        $skus = [];
        $states = [];
        $seen = [];
        foreach ($liveRows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku) ?: strtoupper($sku);
            if ($norm === '' || isset($seen[$norm])) {
                continue;
            }
            $state = strtolower(trim((string) ($row['state'] ?? '')));
            if (MarketplacePortalStatusTabs::bucket($state) !== 'inactive') {
                continue;
            }
            $seen[$norm] = true;
            $skus[] = $sku;
            $states[$sku] = $state !== '' ? $state : 'inactive';
        }

        foreach (MarketplacePortalInactiveCount::skus($mmChannel) as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku) ?: strtoupper($sku);
            if ($norm === '' || isset($seen[$norm])) {
                continue;
            }
            $seen[$norm] = true;
            $skus[] = $sku;
            $states[$sku] = 'inactive';
        }
        if ($skus === []) {
            return [];
        }

        $shopify = MarketplaceListingStockResolver::liveSkuShopifyQtyMapForSkus($skus);
        $mp = $this->localStockMap($mmChannel, $skus);
        $out = [];
        foreach ($skus as $sku) {
            $inv = (int) (MarketplaceListingStockResolver::qtyFromMap($shopify, $sku) ?? 0);
            $channelInv = (int) (MarketplaceListingStockResolver::qtyFromMap($mp, $sku) ?? 0);
            $out[] = [
                'sku' => $sku,
                'channel_sku' => $sku,
                'inv' => $inv,
                'channel_inv' => $channelInv,
                'diff' => abs($inv - $channelInv),
                'status' => 'Inactive',
                'state' => $states[$sku] ?? 'inactive',
            ];
        }

        return $out;
    }

    /**
     * @return array{inactive: array<string, true>, pending: array<string, true>, state: array<string, string>}
     */
    protected function liveInactiveIndex(string $mmChannel, bool $fetchLiveIfCold): array
    {
        $empty = ['inactive' => [], 'pending' => [], 'state' => []];
        $liveRows = app(MarketplaceMismatchInventoryPass::class)->localRowsForStateSplit($mmChannel, $fetchLiveIfCold);
        if ($liveRows === []) {
            return $empty;
        }

        $inactive = [];
        $pending = [];
        $stateByNorm = [];
        foreach ($liveRows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            if ($norm === '') {
                continue;
            }
            $state = strtolower(trim((string) ($row['state'] ?? '')));
            $inv = $row['inventory'] ?? null;
            $stateByNorm[$norm] = $state !== '' ? $state : 'inactive';
            if ($this->listingStateIsPending($state)) {
                $pending[$norm] = true;
                $inactive[$norm] = true;
                continue;
            }
            if (! $this->listingStateIsActive($state, $inv)) {
                $inactive[$norm] = true;
            }
        }

        return ['inactive' => $inactive, 'pending' => $pending, 'state' => $stateByNorm];
    }

    protected function listingStateIsPending(string $state): bool
    {
        return in_array($state, [
            'pending',
            'draft',
            'unpublished',
            'review',
            'in_review',
            'awaiting',
            'awaiting_approval',
            'pending_review',
            'under_review',
            'pending_hub',
        ], true);
    }

    /**
     * Same Active vs Inactive split as Marketplace Manager listings tabs.
     */
    protected function listingStateIsActive(string $state, mixed $inv): bool
    {
        $isActive = in_array($state, ['active', '1', 'true', 'onselling', 'on_selling'], true)
            || ($state === '' && $inv !== 0 && $inv !== '0' && $inv !== null);
        if (in_array($state, ['inactive', '0', 'false', 'offline', 'ended', 'disabled', 'delisted', 'out_of_stock', 'deleted'], true)
            || $inv === 0 || $inv === '0') {
            $isActive = false;
        }

        return $isActive;
    }

    /**
     * @return list<string>
     */
    public function mismatchSkus(string $mmChannel): array
    {
        $classified = $this->classify($mmChannel);

        return $classified['mismatch'] ?? [];
    }

    /**
     * @return list<string>
     */
    public function linkedMismatchSkus(string $mmChannel): array
    {
        $classified = $this->classify($mmChannel);

        return $classified['linked_mismatch'] ?? [];
    }

    /**
     * diff = channel qty vs that channel's rule (Qty % / Max Cap), not raw Shopify.
     *
     * @return list<array{sku: string, channel_sku: string, inv: float, expected: int, channel_inv: float, diff: float}>
     */
    public function mismatchRows(string $mmChannel): array
    {
        $skus = $this->mismatchSkus($mmChannel);
        if ($skus === []) {
            return [];
        }

        $shopify = MarketplaceListingStockResolver::liveSkuShopifyQtyMapForSkus($skus);
        $mp = $this->localStockMap($mmChannel, $skus);
        $out = [];
        foreach ($skus as $sku) {
            $sku = (string) $sku;
            $inv = (int) (MarketplaceListingStockResolver::qtyFromMap($shopify, $sku) ?? 0);
            $channelInv = (int) (MarketplaceListingStockResolver::qtyFromMap($mp, $sku) ?? 0);
            $expected = MarketplaceLiveInventoryRules::expectedMarketplaceQty($inv, $mmChannel);
            $out[] = [
                'sku' => $sku,
                'channel_sku' => $sku,
                'inv' => $inv,
                'expected' => $expected,
                'channel_inv' => $channelInv,
                'diff' => abs($channelInv - $expected),
            ];
        }

        return $out;
    }

    /**
     * @return list<array{sku: string, channel_sku: string, inv: float, channel_inv: float, diff: float}>
     */
    public function linkedMismatchRows(string $mmChannel): array
    {
        $skus = $this->linkedMismatchSkus($mmChannel);
        if ($skus === []) {
            return [];
        }

        $shopify = MarketplaceListingStockResolver::liveSkuShopifyQtyMapForSkus($skus);
        $mp = $this->localStockMap($mmChannel, $skus);
        $out = [];
        foreach ($skus as $sku) {
            $sku = (string) $sku;
            $inv = (int) (MarketplaceListingStockResolver::qtyFromMap($shopify, $sku) ?? 0);
            $channelInv = (int) (MarketplaceListingStockResolver::qtyFromMap($mp, $sku) ?? 0);
            $out[] = [
                'sku' => $sku,
                'channel_sku' => $sku,
                'inv' => $inv,
                'expected' => MarketplaceLiveInventoryRules::expectedMarketplaceQty($inv, $mmChannel),
                'channel_inv' => $channelInv,
                'diff' => abs($inv - $channelInv),
            ];
        }

        return $out;
    }

    /**
     * @return array{matched: list<string>, mismatch: list<string>, linked_mismatch: list<string>, zero: list<string>}
     */
    public function classify(string $mmChannel): array
    {
        $mmChannel = strtolower(trim($mmChannel));
        $empty = ['matched' => [], 'mismatch' => [], 'linked_mismatch' => [], 'zero' => []];
        $cacheKey = self::CACHE_PREFIX.$mmChannel;
        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && isset($cached['mismatch'])) {
                return $this->withoutAutoPushHeld($mmChannel, $cached);
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            $result = $this->classifyFresh($mmChannel);
        } catch (\Throwable $e) {
            Log::warning('MarketplaceListingQtyMatchService: classify failed', [
                'channel' => $mmChannel,
                'error' => $e->getMessage(),
            ]);

            return $empty;
        }

        try {
            Cache::put($cacheKey, $result, now()->addMinutes(3));
        } catch (\Throwable $e) {
            // ignore
        }

        return $this->withoutAutoPushHeld($mmChannel, $result);
    }

    /**
     * Temu 2 only: SKUs the Listing Temu 2 "Auto Push" keeps at 0 (NROI% < 30) are at 0 on purpose, so they are not a
     * qty mismatch (and not "Missing Mapping" on /map-issues). They move to matched; every other SKU is untouched.
     * No-op for other channels or while the Auto Push switch is off.
     *
     * @param  array<string, mixed>  $classified
     * @return array<string, mixed>
     */
    protected function withoutAutoPushHeld(string $mmChannel, array $classified): array
    {
        if ($mmChannel !== 'temu2') {
            return $classified;
        }
        $held = Temu2LowNroiAutoPush::lowSkuSet();
        if ($held === []) {
            return $classified;
        }
        $isHeld = static function ($sku) use ($held): bool {
            $raw = strtoupper(trim((string) $sku));
            if ($raw !== '' && isset($held[$raw])) {
                return true;
            }
            $norm = strtoupper(ShopifySku::normalizeSkuForShopifyLookup((string) $sku));

            return $norm !== '' && isset($held[$norm]);
        };
        $moved = [];
        foreach (['mismatch', 'linked_mismatch'] as $key) {
            if (empty($classified[$key]) || ! is_array($classified[$key])) {
                continue;
            }
            $keep = [];
            foreach ($classified[$key] as $sku) {
                if ($isHeld($sku)) {
                    $moved[(string) $sku] = true;
                } else {
                    $keep[] = $sku;
                }
            }
            $classified[$key] = $keep;
        }
        if ($moved !== []) {
            $matched = is_array($classified['matched'] ?? null) ? $classified['matched'] : [];
            $classified['matched'] = array_values(array_unique(array_merge($matched, array_keys($moved))));
            if (isset($classified['counts']) && is_array($classified['counts'])) {
                $classified['counts']['matched'] = count($classified['matched']);
                $classified['counts']['mismatch'] = count($classified['mismatch'] ?? []);
                $classified['counts']['linked_mismatch'] = count($classified['linked_mismatch'] ?? []);
            }
        }

        return $classified;
    }

    /**
     * Re-check mismatch SKUs with the qty the listings table shows.
     * Every linked SKU is included. The listings page used to stop after 80
     * item ids, so /map-issues kept counting the rest.
     *
     * @param  list<string>  $matched
     * @param  list<string>  $mismatch
     * @param  list<string>  $zero
     * @return array{matched: list<string>, mismatch: list<string>, linked_mismatch: list<string>, zero: list<string>}
     */
    public function reconcileToListingTab(string $mmChannel, array $matched, array $mismatch, array $zero): array
    {
        $liveShopify = MarketplaceListingStockResolver::liveSkuShopifyQtyMapForSkus($mismatch);
        if ($liveShopify === []) {
            $liveShopify = MarketplaceListingStockResolver::catalogShopifyQtyMapForSkus($mismatch);
        }
        $liveMp = $this->liveListingQtyMap($mmChannel);
        if ($liveMp === []) {
            $liveMp = $this->localStockMap($mmChannel, $mismatch);
        }

        return MarketplaceListingStockResolver::reconcileLinkedTabsWithLiveQty(
            $matched,
            $mismatch,
            $zero,
            $liveShopify,
            $liveMp,
            $mmChannel
        );
    }

    /**
     * Per-SKU qty from the same live-listings cache the marketplace page renders.
     *
     * @return array<string, int>
     */
    public function liveListingQtyMap(string $mmChannel): array
    {
        $rows = app(MarketplaceMismatchInventoryPass::class)->localRowsForStateSplit($mmChannel, false);

        return MarketplaceListingStockResolver::stockMapFromLiveListingRows(is_array($rows) ? $rows : null);
    }

    /**
     * @return array{matched: list<string>, mismatch: list<string>, linked_mismatch: list<string>, zero: list<string>}
     */
    protected function classifyFresh(string $mmChannel): array
    {
        $empty = ['matched' => [], 'mismatch' => [], 'linked_mismatch' => [], 'zero' => []];
        $catalog = app(ShopifyLiveVerifiedCatalogService::class);
        if (! $catalog->tablesReady() || ! $catalog->hasAnyActive()) {
            return $empty;
        }

        [$linked, $mpStock] = $this->linkedAndStock($mmChannel, $catalog);
        if ($linked === []) {
            return $empty;
        }

        $classified = $catalog->classifyLinkedInventoryMatch($linked, $mpStock, marketplace: $mmChannel) ?? $empty;
        $matched = $classified['matched'] ?? [];
        $mismatch = $classified['mismatch'] ?? [];
        $zero = $classified['zero'] ?? [];

        if ($mismatch === []) {
            return [
                'matched' => array_values($matched),
                'mismatch' => [],
                'linked_mismatch' => [],
                'zero' => array_values($zero),
            ];
        }

        $reconciled = $this->reconcileToListingTab($mmChannel, $matched, $mismatch, $zero);

        return [
            'matched' => $reconciled['matched'],
            'mismatch' => $reconciled['mismatch'],
            'linked_mismatch' => $reconciled['linked_mismatch'] ?? [],
            'zero' => $reconciled['zero'],
        ];
    }

    /**
     * @return array{0: list<string>, 1: array<string, int>}
     */
    protected function linkedAndStock(string $mmChannel, ShopifyLiveVerifiedCatalogService $catalog): array
    {
        if ($mmChannel === 'pls') {
            $builder = app(PlsListingsPageBuilder::class);
            $linked = $builder->linkedSkus();
            $verified = $catalog->filterLinkedToVerified($linked);
            $mpStock = MarketplaceListingStockResolver::classifyStockMapFromLiveOrLocal(
                app(PlsLiveListingsService::class)->peekCached(),
                $builder->stockMapForSkus($verified)
            );

            return [$linked, $mpStock];
        }

        if ($mmChannel === 'b5cb2b') {
            $builder = app(B5cB2bListingsPageBuilder::class);
            $linked = $builder->linkedSkus();
            $verified = $catalog->filterLinkedToVerified($linked);
            $mpStock = MarketplaceListingStockResolver::classifyStockMapFromLiveOrLocal(
                app(B5cB2bLiveListingsService::class)->peekCached(),
                $builder->stockMapForSkus($verified)
            );

            return [$linked, $mpStock];
        }

        $pass = app(MarketplaceMismatchInventoryPass::class);
        $linked = $pass->linkedSkus($mmChannel);
        $verified = $catalog->filterLinkedToVerified($linked);
        $mpStock = $pass->stockMap($mmChannel, $verified);

        return [$linked, $mpStock];
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, int>
     */
    protected function localStockMap(string $mmChannel, array $skus): array
    {
        if ($mmChannel === 'pls') {
            return app(PlsListingsPageBuilder::class)->stockMapForSkus($skus);
        }
        if ($mmChannel === 'b5cb2b') {
            return app(B5cB2bListingsPageBuilder::class)->stockMapForSkus($skus);
        }

        $resolverChannel = match ($mmChannel) {
            'newegg' => MarketplaceListingStockResolver::CHANNEL_NEWEGG,
            'shein' => MarketplaceListingStockResolver::CHANNEL_SHEIN,
            'topdawg' => MarketplaceListingStockResolver::CHANNEL_TOPDAWG,
            'temu' => MarketplaceListingStockResolver::CHANNEL_TEMU,
            'temu2' => MarketplaceListingStockResolver::CHANNEL_TEMU2,
            'temu3' => MarketplaceListingStockResolver::CHANNEL_TEMU3,
            'purchasingpower' => MarketplaceListingStockResolver::CHANNEL_PURCHASINGPOWER,
            'wayfair' => MarketplaceListingStockResolver::CHANNEL_WAYFAIR,
            'bestbuy' => MarketplaceListingStockResolver::CHANNEL_BESTBUY,
            'macy' => MarketplaceListingStockResolver::CHANNEL_MACY,
            'doba' => MarketplaceListingStockResolver::CHANNEL_DOBA,
            'ebay1' => MarketplaceListingStockResolver::CHANNEL_EBAY1,
            'ebay2' => MarketplaceListingStockResolver::CHANNEL_EBAY2,
            'ebay3' => MarketplaceListingStockResolver::CHANNEL_EBAY3,
            'reverb' => MarketplaceListingStockResolver::CHANNEL_REVERB,
            'aliexpress' => MarketplaceListingStockResolver::CHANNEL_ALIEXPRESS,
            'faire' => MarketplaceListingStockResolver::CHANNEL_FAIRE,
            'amazon' => MarketplaceListingStockResolver::CHANNEL_AMAZON,
            'tiktok' => MarketplaceListingStockResolver::CHANNEL_TIKTOK,
            'tiktok2' => MarketplaceListingStockResolver::CHANNEL_TIKTOK2,
            'doba' => MarketplaceListingStockResolver::CHANNEL_DOBA,
            'purchasingpower' => MarketplaceListingStockResolver::CHANNEL_PURCHASINGPOWER,
            'alibaba' => MarketplaceListingStockResolver::CHANNEL_ALIBABA,
            default => $mmChannel,
        };

        return MarketplaceListingStockResolver::stockMapForSkus($resolverChannel, $skus);
    }
}
