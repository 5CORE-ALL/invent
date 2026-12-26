<?php

namespace App\Support\Marketplace;

use App\Models\AmazonDataView;
use App\Models\AmazonDatasheet;
use App\Models\AmazonListingRaw;
use App\Models\AmazonListingStatus;
use App\Models\ShopifySku;
use App\Services\MarketplaceManager\AmazonListingStatusHelper;
use Illuminate\Support\Facades\Schema;

/**
 * Amazon listing status counts — same pattern as /listing-ebaytwo.
 *
 * Rules (per ProductMaster SKU, deleted_at null):
 * - skip PARENT SKUs
 * - skip Product Master rows whose SKU is an FBA variant ("… FBA") — those are not publish targets
 * - skip INV <= 0 (Shopify)
 * - nr_req from AmazonDataView.value.NRL (NRL → NR, else REQ)
 * - listed from any Amazon offer (FBM or FBA) with an ASIN — do not publish again
 * - Missing L (Pending) = REQ and no Amazon ASIN on listings report / status / datasheet
 */
class AmazonListingCounts
{
    /**
     * @return array{REQ: int, NRL: int, Listed: int, Pending: int, PendingInv: int, MissingL: int}
     */
    public static function counts(bool $requirePositiveInv = ListingCountsEngine::REQUIRE_POSITIVE_INV): array
    {
        $productMasters = ListingCountsEngine::productMasters();
        $skus = ListingCountsEngine::countUniverseSkus($requirePositiveInv);

        // INV is always loaded: "Missing L > 0" needs it even when 0-inventory SKUs are counted.
        $shopifyData = ListingCountsEngine::requestShopifyMap();
        $nrlSet = self::nrlSetForSkus($skus);
        if (! $requirePositiveInv && class_exists(\App\Models\AmazonListingStatus::class)) {
            $fromStatus = ChannelListingRegistry::overlayListingStatusNr(
                collect(),
                \App\Models\AmazonListingStatus::class,
                $skus
            );
            foreach ($fromStatus as $key => $_) {
                $nrlSet[(string) $key] = true;
            }
        }
        $listingsByNorm = self::listingsByNormalizedSku();

        $reqCount = 0;
        $nrlCount = 0;
        $listedCount = 0;
        $missingL = 0;
        $missingLInv = 0;

        foreach ($productMasters as $item) {
            $sku = trim((string) $item->sku);
            if ($sku === '' || stripos($sku, 'PARENT') !== false || self::skuLooksLikeFba($sku)) {
                continue;
            }

            if ($requirePositiveInv) {
                $inv = ListingCountsEngine::shopifyInv(ListingCountsEngine::shopifyRow($shopifyData, $sku, (string) $item->sku));
                if ($inv <= 0) {
                    continue;
                }
            }

            $nrReq = self::skuIsNrl($sku, $nrlSet) ? 'NR' : 'REQ';
            if ($nrReq === 'REQ') {
                $reqCount++;
            } else {
                $nrlCount++;
            }

            $listing = self::pickListingForProductSku($sku, $listingsByNorm);
            $isListed = self::isListedFromApi($listing);
            if ($isListed) {
                $listedCount++;
            } elseif ($nrReq === 'REQ') {
                $missingL++;
                if (ListingCountsEngine::skuInStock($shopifyData, $sku, (string) $item->sku)) {
                    $missingLInv++;
                }
            }
        }

        return [
            'REQ' => $reqCount,
            'NRL' => $nrlCount,
            'Listed' => $listedCount,
            'Pending' => $missingL,
            'PendingInv' => $missingLInv,
            'MissingL' => $missingL,
        ];
    }

    public static function missingL(): int
    {
        return self::counts()['MissingL'];
    }

    /**
     * Normalize AmazonDataView NRL value to REQ|NR (same as /listing-ebaytwo / amazon-tabulator).
     */
    public static function nrReqFromDataView(mixed $raw): string
    {
        if (ListingCountsEngine::NRL_DISABLED) {
            return 'REQ';
        }
        if (is_string($raw)) {
            $trimmed = strtoupper(trim($raw));
            if (in_array($trimmed, ['NRL', 'NR'], true)) {
                return 'NR';
            }
            $raw = json_decode($raw, true) ?: [];
        } elseif (! is_array($raw)) {
            $raw = [];
        }
        $nrlRaw = strtoupper(trim((string) ($raw['NRL'] ?? $raw['NR'] ?? '')));

        return in_array($nrlRaw, ['NRL', 'NR'], true) ? 'NR' : 'REQ';
    }

    public static function isNrl(mixed $raw): bool
    {
        return self::nrReqFromDataView($raw) === 'NR';
    }

    /**
     * Lookup keys used by the Amazon blade for NRL/NRA (exact, collapsed spaces, no spaces, datasheet fold).
     *
     * @return list<string>
     */
    public static function skuLooksLikeFba(string $sku): bool
    {
        return (bool) preg_match('/\bFBA\b/i', $sku);
    }

    public static function skuLookupKeys(string $sku): array
    {
        $sku = trim(str_replace("\xC2\xA0", ' ', $sku));
        if ($sku === '') {
            return [];
        }

        $collapsed = strtoupper(preg_replace('/\s+/u', ' ', $sku) ?? $sku);
        $noSpace = strtoupper(str_replace(' ', '', $sku));
        $base = trim((string) preg_replace('/\s+(FBA|FBM)$/i', '', $sku));

        $keys = [
            strtoupper($sku),
            $collapsed,
            $noSpace,
        ];
        if ($base !== '' && strcasecmp($base, $sku) !== 0) {
            $keys = array_merge($keys, self::skuLookupKeys($base));
        }

        $norm = AmazonDatasheet::normalizeSkuForLookup($sku);
        if ($norm !== '') {
            $keys[] = $norm;
        }

        return array_values(array_unique(array_filter($keys)));
    }

    /**
     * Uppercased SKU keys marked NRL/NR in amazon_data_view (same source as the Amazon blade).
     * Matches exact SKU and space/FBA variants so refresh does not count those SKUs as Missing.
     *
     * @param  list<string>  $skus
     * @return array<string, true>
     */
    public static function nrlSetForSkus(array $skus): array
    {
        $set = [];
        $skus = array_values(array_unique(array_filter(array_map(
            static fn ($s) => trim((string) $s),
            $skus
        ))));
        if ($skus === [] || ! Schema::hasTable('amazon_data_view')) {
            return $set;
        }

        $wanted = [];
        foreach ($skus as $sku) {
            foreach (self::skuLookupKeys($sku) as $key) {
                $wanted[$key] = true;
            }
        }

        // Same as /amazon-tabulator-view: load data-view rows, then match by normalized SKU.
        // Exact whereIn misses NRL when Product Master and amazon_data_view spacing differ.
        AmazonDataView::query()
            ->get(['sku', 'value'])
            ->each(function ($row) use (&$set, $wanted) {
                if (! self::isNrl($row->value ?? null)) {
                    return;
                }
                $sku = trim((string) ($row->sku ?? ''));
                if ($sku === '') {
                    return;
                }
                $keys = self::skuLookupKeys($sku);
                $hit = false;
                foreach ($keys as $key) {
                    if (isset($wanted[$key])) {
                        $hit = true;
                        break;
                    }
                }
                if (! $hit) {
                    return;
                }
                foreach ($keys as $key) {
                    $set[$key] = true;
                }
            });

        return $set;
    }

    /**
     * @param  array<string, true>  $nrlSet
     */
    public static function skuIsNrl(string $sku, array $nrlSet): bool
    {
        if ($nrlSet === []) {
            return false;
        }
        foreach (self::skuLookupKeys($sku) as $key) {
            if (isset($nrlSet[$key])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, array{asin: string, seller_sku: string}>
     */
    public static function listingsByNormalizedSku(): array
    {
        if (! Schema::hasTable('amazon_listings_raw')) {
            return [];
        }

        $map = [];
        AmazonListingRaw::query()
            ->whereNotNull('seller_sku')
            ->where('seller_sku', '!=', '')
            ->get(['seller_sku', 'asin1', 'raw_data'])
            ->each(function (AmazonListingRaw $row) use (&$map) {
                $sellerSku = trim((string) $row->seller_sku);
                $asin = trim((string) ($row->asin1 ?? ''));
                if ($sellerSku === '' || $asin === '') {
                    return;
                }

                self::indexListing($map, $sellerSku, $asin);
            });

        if (Schema::hasTable('amazon_listing_statuses')) {
            AmazonListingStatus::query()
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->get(['sku', 'value'])
                ->each(function (AmazonListingStatus $row) use (&$map) {
                    $sku = trim((string) $row->sku);
                    if ($sku === '' || ! AmazonListingStatusHelper::isLinked($row) || AmazonIncompleteSkus::has($sku)) {
                        return;
                    }
                    $asin = AmazonListingStatusHelper::resolveAsin($row);
                    if ($asin === '') {
                        return;
                    }
                    self::indexListing($map, $sku, $asin);
                });
        }

        if (Schema::hasTable('amazon_datsheets')) {
            AmazonDatasheet::query()
                ->whereNotNull('asin')
                ->where('asin', '!=', '')
                ->get(['sku', 'asin'])
                ->each(function (AmazonDatasheet $row) use (&$map) {
                    $sku = trim((string) ($row->sku ?? ''));
                    $asin = strtoupper(trim((string) ($row->asin ?? '')));
                    if ($sku === '' || ! preg_match('/^[A-Z0-9]{10}$/', $asin) || AmazonIncompleteSkus::has($sku)) {
                        return;
                    }
                    self::indexListing($map, $sku, $asin);
                });
        }

        return $map;
    }

    /**
     * @param  array<string, array{asin: string, seller_sku: string}>  $map
     */
    protected static function indexListing(array &$map, string $sellerSku, string $asin): void
    {
        $base = trim((string) preg_replace('/\s+(FBA|FBM)$/i', '', $sellerSku));
        $payload = [
            'asin' => $asin,
            'seller_sku' => $sellerSku,
        ];
        foreach (array_unique([$sellerSku, $base]) as $cand) {
            $norm = AmazonDatasheet::normalizeSkuForLookup($cand);
            if ($norm !== '' && ! isset($map[$norm])) {
                $map[$norm] = $payload;
            }
            $compact = ShopifySku::compactSkuForLookup($cand);
            if ($compact !== '' && ! isset($map['c:'.$compact])) {
                $map['c:'.$compact] = $payload;
            }
        }
    }

    /**
     * @param  array<string, array{asin: string, seller_sku: string}>|null  $listingsByNorm
     * @return array{asin: string, seller_sku: string}|null
     */
    public static function pickListingForProductSku(string $sku, ?array $listingsByNorm = null): ?array
    {
        $listingsByNorm ??= self::listingsByNormalizedSku();
        foreach (self::skuLookupKeys($sku) as $key) {
            $norm = AmazonDatasheet::normalizeSkuForLookup($key);
            if ($norm !== '' && isset($listingsByNorm[$norm])) {
                return $listingsByNorm[$norm];
            }
            $compact = ShopifySku::compactSkuForLookup($key);
            if ($compact !== '' && isset($listingsByNorm['c:'.$compact])) {
                return $listingsByNorm['c:'.$compact];
            }
        }

        return null;
    }

    /**
     * @param  array{asin: string, seller_sku: string}|null  $listing
     */
    public static function isListedFromApi(?array $listing): bool
    {
        return $listing !== null && trim((string) ($listing['asin'] ?? '')) !== '';
    }

    /**
     * @param  array{asin: string, seller_sku: string}|null  $listing
     */
    public static function asinFromApi(?array $listing): string
    {
        return trim((string) ($listing['asin'] ?? ''));
    }

    /** @deprecated Prefer isListedFromApi — kept for callers still on datasheet. */
    public static function isListedFromDatasheet(?AmazonDatasheet $sheet): bool
    {
        if ($sheet === null) {
            return false;
        }

        return (float) ($sheet->price ?? 0) > 0;
    }

    /** @deprecated Prefer asinFromApi — kept for callers still on datasheet. */
    public static function asinFromDatasheet(?AmazonDatasheet $sheet): string
    {
        if ($sheet === null) {
            return '';
        }

        return trim((string) ($sheet->asin ?? ''));
    }
}
