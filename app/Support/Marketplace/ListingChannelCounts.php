<?php

namespace App\Support\Marketplace;

use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingAlibabaController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingAliexpressController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingAmazonController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingAppscenicController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingAutoDSController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingBestbuyUSAController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingBusiness5CoreController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingDepopController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingSheetCatalogController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingDobaController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingEbayController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingEbayThreeController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingEbayTwoController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingEbayVariationController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingFaireController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingFBMarketplaceController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingFBShopController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingInstagramShopController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingMacysController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingMercariWoShipController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingMercariWShipController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingNeweggB2BController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingNeweggB2CController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingOfferupController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingPlsController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingPurchasingPowerController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingTopDawgController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingPoshmarkController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingReverbController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingSheinController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingShopifyB2CController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingShopifyWholesaleController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingSpocketController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingSWGearExchangeController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingSynceeController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingTemuController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingTemu2Controller;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingTemu3Controller;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingTiktokShopController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingTiktokShopTwoController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingWalmartController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingWayfairController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingYamibuyController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingZendropController;
use App\Models\ApiVsSheetSetting;
use App\Models\ChannelMaster;
use App\Models\ChannelMasterSummary;
use App\Services\Support\MarketplaceApiConfigService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * REQ / NRL / Listed / Pending counts from each channel's listing page
 * (Listing*Controller::getNrReqCount / EbayTwoListingCounts).
 */
class ListingChannelCounts
{
    public const TOTAL_CACHE_KEY = 'listing_pages_missing_l_total_v2';

    /** Missing L > 0 (INV above 0 only) — the number the sidebar shows. */
    public const TOTAL_INV_CACHE_KEY = 'listing_pages_missing_l_inv_total_v1';

    /** Per-channel counts cache (REQ / NRL / Listed / Pending / PendingInv). */
    private const COUNTS_CACHE_PREFIX = 'listing_channel_counts_v5:';

    private const SIDEBAR_INV_CACHE_PREFIX = 'listing_missing_l_inv_sidebar_v1:';

    /**
     * Normalized channel key → listing controller class.
     *
     * @var array<string, class-string>
     */
    private static array $controllers = [
        'amazon' => ListingAmazonController::class,
        'ebay' => ListingEbayController::class,
        'ebay1' => ListingEbayController::class,
        'ebayone' => ListingEbayController::class,
        'ebay2' => ListingEbayTwoController::class,
        'ebaytwo' => ListingEbayTwoController::class,
        'ebay3' => ListingEbayThreeController::class,
        'ebaythree' => ListingEbayThreeController::class,
        'ebayvariation' => ListingEbayVariationController::class,
        'temu' => ListingTemuController::class,
        'temu2' => ListingTemu2Controller::class,
        'temutwo' => ListingTemu2Controller::class,
        'temu3' => ListingTemu3Controller::class,
        'temuthree' => ListingTemu3Controller::class,
        'doba' => ListingDobaController::class,
        'macys' => ListingMacysController::class,
        'walmart' => ListingWalmartController::class,
        'wayfair' => ListingWayfairController::class,
        'shopifyb2c' => ListingShopifyB2CController::class,
        'shopify' => ListingShopifyB2CController::class,
        'shopifywholesaleds' => ListingShopifyWholesaleController::class,
        'shopifywholesale' => ListingShopifyWholesaleController::class,
        'shopifyb2b' => ListingShopifyWholesaleController::class,
        'reverb' => ListingReverbController::class,
        'aliexpress' => ListingAliexpressController::class,
        'alibaba' => ListingAlibabaController::class,
        'shein' => ListingSheinController::class,
        'tiktokshop' => ListingTiktokShopController::class,
        'tiktok' => ListingTiktokShopController::class,
        'tiktokshop2' => ListingTiktokShopTwoController::class,
        'tiktok2' => ListingTiktokShopTwoController::class,
        'faire' => ListingFaireController::class, // counts via ChannelListingRegistry
        'mercariwship' => ListingMercariWShipController::class,
        'mercariwoship' => ListingMercariWoShipController::class,
        'neweggb2c' => ListingNeweggB2CController::class,
        'neweggb2b' => ListingNeweggB2BController::class,
        'newegg' => ListingNeweggB2CController::class,
        'fbmarketplace' => ListingFBMarketplaceController::class,
        'facebookmarketplace' => ListingFBMarketplaceController::class,
        'fbshop' => ListingFBShopController::class,
        'instagramshop' => ListingInstagramShopController::class,
        'syncee' => ListingSynceeController::class,
        'autods' => ListingAutoDSController::class,
        'business5core' => ListingBusiness5CoreController::class,
        'zendrop' => ListingZendropController::class,
        'poshmark' => ListingPoshmarkController::class,
        'appscenic' => ListingAppscenicController::class,
        'spocket' => ListingSpocketController::class,
        'offerup' => ListingOfferupController::class,
        'yamibuy' => ListingYamibuyController::class,
        'bestbuyusa' => ListingBestbuyUSAController::class,
        'bestbuy' => ListingBestbuyUSAController::class,
        'topdawg' => ListingTopDawgController::class,
        'purchasingpower' => ListingPurchasingPowerController::class,
        'swgearexchange' => ListingSWGearExchangeController::class,
        'pls' => ListingPlsController::class,
        'depop' => ListingDepopController::class,
        'cjdropshipping' => ListingSheetCatalogController::class,
        'vinted' => ListingSheetCatalogController::class,
        'dhgate' => ListingSheetCatalogController::class,
        'tiendamia' => ListingSheetCatalogController::class,
    ];

    /**
     * Normalized channel key → listing page path (same /listing-* routes).
     *
     * @var array<string, string>
     */
    private static array $listingPaths = [
        'amazon' => '/listing-amazon',
        'ebay' => '/listing-ebay',
        'ebay1' => '/listing-ebay',
        'ebayone' => '/listing-ebay',
        'ebay2' => '/listing-ebaytwo',
        'ebaytwo' => '/listing-ebaytwo',
        'ebay3' => '/listing-ebaythree',
        'ebaythree' => '/listing-ebaythree',
        'ebayvariation' => '/listing-ebayvariation',
        'temu' => '/listing-temu',
        'temu2' => '/listing-temu2',
        'temutwo' => '/listing-temu2',
        'temu3' => '/listing-temu3',
        'temuthree' => '/listing-temu3',
        'doba' => '/listing-doba',
        'macys' => '/listing-macys',
        'walmart' => '/listing-walmart',
        'wayfair' => '/listing-wayfair',
        'shopifyb2c' => '/listing-shopifyb2c',
        'shopify' => '/listing-shopifyb2c',
        'reverb' => '/listing-reverb',
        'aliexpress' => '/listing-aliexpress',
        'shein' => '/listing-shein',
        'tiktokshop' => '/listing-tiktokshop',
        'tiktok' => '/listing-tiktokshop',
        'tiktokshop2' => '/listing-tiktokshop2',
        'tiktok2' => '/listing-tiktokshop2',
        'faire' => '/listing-faire',
        'mercariwoship' => '/listing-mercariwoship',
        'mercariwship' => '/listing-mercariwship',
        'shopifywholesale' => '/listing-shopifywholesale',
        'shopifywholesaleds' => '/listing-shopifywholesale',
        'shopifyb2b' => '/listing-shopifywholesale',
        'business5core' => '/listing-business5core',
        'neweggb2c' => '/listing-neweggb2c',
        'neweggb2b' => '/listing-neweggb2b',
        'newegg' => '/listing-neweggb2c',
        'topdawg' => '/listing-topdawg',
        'purchasingpower' => '/listing-purchasingpower',
        'alibaba' => '/listing-alibaba',
        'fbmarketplace' => '/listing-fbmarketplace',
        'facebookmarketplace' => '/listing-fbmarketplace',
        'fbshop' => '/listing-fbshop',
        'instagramshop' => '/listing-instagramshop',
        'syncee' => '/listing-syncee',
        'autods' => '/listing-autods',
        'zendrop' => '/listing-zendrop',
        'poshmark' => '/listing-poshmark',
        'appscenic' => '/listing-appscenic',
        'spocket' => '/listing-spocket',
        'offerup' => '/listing-offerup',
        'yamibuy' => '/listing-yamibuy',
        'bestbuyusa' => '/listing-bestbuyusa',
        'bestbuy' => '/listing-bestbuyusa',
        'swgearexchange' => '/listing-swgearexchange',
        'pls' => '/listing-pls',
        'b5cb2b' => '/listing-b5cb2b',
        'business5coreb2b' => '/listing-b5cb2b',
        'business5core(b2b)' => '/listing-b5cb2b',
        'depop' => '/listing-depop',
        'cjdropshipping' => '/listing-cjdropshipping',
        'vinted' => '/listing-vinted',
        'dhgate' => '/listing-dhgate',
        'tiendamia' => '/listing-tiendamia',
    ];

    /**
     * Channels kept off /missing-listing. Their listing pages stay as they are.
     */
    public static function isHiddenFromMissingListing(string $channel): bool
    {
        return in_array(self::normalize($channel), [
            'fbmarketplace',
            'facebookmarketplace',
            'instagramshop',
        ], true);
    }

    /**
     * Absolute URL to the channel's listing page, or null when none is registered.
     */
    public static function listingUrl(string $channel): ?string
    {
        $key = self::normalize($channel);
        $path = self::$listingPaths[$key] ?? null;
        if ($path === null || $path === '') {
            return null;
        }

        return url($path);
    }

    /**
     * Whether this channel has a listing-page count source (controller / helper).
     */
    public static function hasListingSource(string $channel): bool
    {
        $key = self::normalize($channel);
        if ($key === '') {
            return false;
        }

        return isset(self::$controllers[$key]) || ChannelListingRegistry::get($key) !== null;
    }

    /**
     * Active listing channels, plus inactive ones that have a marketplace API.
     */
    public static function shouldShowOnMissingListing(string $channel, mixed $status = 'active'): bool
    {
        if (self::isHiddenFromMissingListing($channel)) {
            return false;
        }
        if (! self::hasListingSource($channel)) {
            return false;
        }
        if (strtolower(trim((string) $status)) === 'active') {
            return true;
        }

        return ! self::isSheetSource($channel);
    }

    /**
     * Channels whose listing Listed/Missing L is sheet / manual-status based
     * (not marketplace API product IDs). Used when /api-vs-sheet has no override.
     *
     * @var list<string>
     */
    /**
     * Always treat as marketplace API for /missing-listing (overrides /api-vs-sheet).
     *
     * @var list<string>
     */
    private static array $forceApiListingSources = [
        'amazon',
        'amazonfba',
        'shopify',
        'shopifyb2c',
        'wayfair',
        'tiktok',
        'tiktokshop',
        'tiktok2',
        'tiktokshop2',
        'temu',
        'temu2',
        'temutwo',
        'ebay',
        'ebay1',
        'ebayone',
        'ebay2',
        'ebaytwo',
        'ebay3',
        'ebaythree',
        'doba',
        'walmart',
        'aliexpress',
        'shein',
        'faire',
        'reverb',
        'macys',
        'newegg',
        'neweggb2c',
        'neweggb2b',
        'bestbuyusa',
        'bestbuy',
        'pls',
        'topdawg',
        'purchasingpower',
        'alibaba',
        'b5cb2b',
        'business5coreb2b',
        'business5core(b2b)',
    ];

    private static array $sheetListingSources = [
        'ebayvariation',
        'fbmarketplace',
        'facebookmarketplace',
        'fbshop',
        'instagramshop',
        'shopifywholesale',
        'shopifywholesaleds',
        'shopifyb2b',
        'mercariwship',
        'mercariwoship',
        'autods',
        'poshmark',
        'spocket',
        'zendrop',
        'syncee',
        'offerup',
        'appscenic',
        'yamibuy',
        'swgearexchange',
        'business5core',
        'depop',
        'cjdropshipping',
        'vinted',
        'dhgate',
        'tiendamia',
    ];

    /**
     * Listing Missing L data source for /missing-listing: API, Sheet, or Offline.
     * Offline = marketplace credentials are not configured (do not invent Missing L).
     * Force-API channels win when connected; then /api-vs-sheet; else architecture default.
     */
    public static function dataSource(string $channel): string
    {
        $key = self::normalize($channel);
        if ($key === '') {
            return 'Sheet';
        }

        if (SheetListingCatalog::has($key) || in_array($key, self::$sheetListingSources, true)) {
            return 'CSV';
        }

        if (in_array($key, self::$forceApiListingSources, true)) {
            // Alibaba Listed comes from alibaba_metrics / the analytics sheet in this app, not from a live call,
            // so its counts must show even when the Alibaba API credentials are paused or not filled in.
            if ($key === 'alibaba') {
                return 'API';
            }

            return self::marketplaceApiIsReady($key) ? 'API' : 'Offline';
        }

        $fromSettings = self::dataSourceFromApiVsSheet($key);
        if ($fromSettings !== null) {
            if ($fromSettings === 'API' && ! self::marketplaceApiIsReady($key)) {
                return 'Offline';
            }

            return $fromSettings;
        }

        return self::marketplaceApiIsReady($key) ? 'API' : 'Offline';
    }

    public static function isSheetSource(string $channel): bool
    {
        return self::dataSource($channel) !== 'API';
    }

    public static function isLiveApiSource(string $channel): bool
    {
        return self::dataSource($channel) === 'API';
    }

    public static function isCsvCatalogSource(string $channel): bool
    {
        return self::dataSource($channel) === 'CSV';
    }

    public static function showsComputedCounts(string $channel): bool
    {
        return self::isLiveApiSource($channel) || self::isCsvCatalogSource($channel);
    }

    public static function csvImportUrl(string $channel): ?string
    {
        return self::isCsvCatalogSource($channel) ? SheetListingCatalog::importUrl($channel) : null;
    }

    /**
     * True when this channel has marketplace API credentials filled in.
     * Unknown / sheet-only slugs return false.
     */
    private static function marketplaceApiIsReady(string $normalizedKey): bool
    {
        try {
            return app(MarketplaceApiConfigService::class)->isConfigured($normalizedKey);
        } catch (\Throwable $e) {
            Log::warning('ListingChannelCounts marketplaceApiIsReady failed: '.$e->getMessage());

            return false;
        }
    }

    /**
     * @return 'API'|'Sheet'|null
     */
    private static function dataSourceFromApiVsSheet(string $normalizedKey): ?string
    {
        if (! Schema::hasTable('api_vs_sheet_settings') || ! Schema::hasTable('channel_master')) {
            return null;
        }

        static $map = null;
        if ($map === null) {
            $map = [];
            try {
                $channels = ChannelMaster::query()
                    ->whereRaw('LOWER(TRIM(status)) = ?', ['active'])
                    ->whereNotNull('channel')
                    ->get(['id', 'channel']);
                $settings = ApiVsSheetSetting::query()
                    ->whereIn('channel_id', $channels->pluck('id'))
                    ->get(['channel_id', 'download_source'])
                    ->keyBy('channel_id');

                foreach ($channels as $c) {
                    $raw = trim((string) ($settings->get($c->id)?->download_source ?? ''));
                    if ($raw === '') {
                        continue;
                    }
                    $k = self::normalize((string) $c->channel);
                    if ($k === '') {
                        continue;
                    }
                    if (stripos($raw, 'API') !== false) {
                        $map[$k] = 'API';
                    } elseif (strcasecmp($raw, 'Sheet') === 0) {
                        $map[$k] = 'Sheet';
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('ListingChannelCounts dataSourceFromApiVsSheet failed: ' . $e->getMessage());
                $map = [];
            }
        }

        return $map[$normalizedKey] ?? null;
    }

    /**
     * Sum of Missing L (Pending) across active channel_master rows that have a listing page.
     * Same total as the Missing L badge on /missing-listing.
     */
    public static function totalMissingL(bool $useCache = true): int
    {
        $cacheKey = self::TOTAL_CACHE_KEY;

        if (! $useCache) {
            $total = self::computeTotalMissingL();
            try {
                Cache::put($cacheKey, $total, now()->addMinutes(30));
                // The without-0-Inv total is read from the page payload again on the next request.
                Cache::forget(self::TOTAL_INV_CACHE_KEY);
            } catch (\Throwable $e) {
                // ignore cache write failures
            }

            return $total;
        }

        try {
            $cached = Cache::get($cacheKey);
            if ($cached !== null) {
                return (int) $cached;
            }
        } catch (\Throwable $e) {
            Log::warning('ListingChannelCounts totalMissingL cache failed: ' . $e->getMessage());
        }

        // Same rows as the /missing-listing page, so the sidebar can never show another number.
        $fromPage = self::totalFromPagePayload();
        if ($fromPage !== null) {
            self::storeTotalMissingL($fromPage, self::totalFromPagePayload('missing_listing_inv') ?? 0);

            return $fromPage;
        }

        // Never live-scan every channel on a web request (Cloudflare 504).
        try {
            return (int) round((float) (\App\Models\BadgeData::dataForPage('all-marketplace-master', ['missing_l' => 0])['missing_l'] ?? 0));
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Missing L total of the cached /missing-listing payload (API + CSV rows only).
     */
    private static function totalFromPagePayload(string $field = 'missing_listing'): ?int
    {
        try {
            $cached = Cache::get(\App\Http\Controllers\MarketPlace\MissingListingController::PAGE_CACHE_KEY);
            if (! is_array($cached) || empty($cached['data']) || ! is_array($cached['data'])) {
                // cache:clear / optimize:clear wipes the cache; the last full table is also kept on disk.
                $cached = self::durablePagePayload();
            }
            if (! is_array($cached) || empty($cached['data']) || ! is_array($cached['data'])) {
                return null;
            }

            return self::sumPageRows($cached['data'], $field);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Last full /missing-listing table saved on disk by MissingListingController. */
    private static function durablePagePayload(): ?array
    {
        try {
            $path = storage_path('app/missing_listing_page_payload.json');
            if (! is_file($path)) {
                return null;
            }
            $payload = json_decode((string) @file_get_contents($path), true);

            return is_array($payload) ? $payload : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Missing L totals when they are really known (cache or the saved page table); null when unknown,
     * so callers can fall back instead of showing a misleading 0.
     *
     * @return array{all: int, inv: int}|null
     */
    public static function knownMissingLTotals(): ?array
    {
        try {
            $all = Cache::get(self::TOTAL_CACHE_KEY);
            $inv = Cache::get(self::TOTAL_INV_CACHE_KEY);
            if ($all !== null && $inv !== null) {
                return ['all' => (int) $all, 'inv' => (int) $inv];
            }
        } catch (\Throwable $e) {
            // fall through to the saved page table
        }

        $all = self::totalFromPagePayload();
        $inv = self::totalFromPagePayload('missing_listing_inv');
        if ($all === null || $inv === null) {
            return null;
        }
        self::storeTotalMissingL($all, $inv);

        return ['all' => $all, 'inv' => $inv];
    }

    /**
     * Missing L > 0: Missing L SKUs that have inventory (INV above 0), summed over the same
     * channels as {@see totalMissingL()}. This is the number the sidebar badge shows.
     */
    public static function totalMissingLInv(bool $useCache = true): int
    {
        if ($useCache) {
            try {
                $inv = Cache::get(self::TOTAL_INV_CACHE_KEY);
                // Publishers clear TOTAL_CACHE_KEY to ask for a recount; the two totals move together.
                if ($inv !== null && Cache::has(self::TOTAL_CACHE_KEY)) {
                    return (int) $inv;
                }
            } catch (\Throwable $e) {
                Log::warning('ListingChannelCounts totalMissingLInv cache failed: '.$e->getMessage());
            }
        }

        $inv = self::totalFromPagePayload('missing_listing_inv');
        if ($inv === null) {
            return 0;
        }
        self::storeTotalMissingL((int) (self::totalFromPagePayload() ?? 0), $inv);

        return $inv;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private static function sumPageRows(array $rows, string $field = 'missing_listing'): int
    {
        return (int) collect($rows)
            ->filter(fn ($row) => ! self::isHiddenFromMissingListing((string) ($row['channel'] ?? '')))
            ->filter(fn ($row) => strtoupper(trim((string) ($row['type'] ?? ''))) !== 'C2C')
            ->filter(fn ($row) => in_array($row['data_source'] ?? '', ['API', 'CSV'], true))
            ->sum(fn ($row) => (int) ($row[$field] ?? 0));
    }

    /**
     * Persist a precomputed total (e.g. after /missing-listing/data loads).
     * Kept as long as the page payload, so the sidebar never falls back to another figure.
     *
     * @param  int|null  $totalInv  Missing L > 0 total, stored together with the main total
     */
    public static function storeTotalMissingL(int $total, ?int $totalInv = null): void
    {
        try {
            Cache::put(self::TOTAL_CACHE_KEY, max(0, $total), now()->addDays(7));
            if ($totalInv !== null) {
                Cache::put(self::TOTAL_INV_CACHE_KEY, max(0, $totalInv), now()->addDays(7));
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /**
     * One channel's Missing L > 0 for its sidebar link, read from the last saved snapshot.
     * Never recounts: that is too heavy to run on every page load.
     */
    public static function missingLInvForSidebar(string $channel): int
    {
        $key = self::normalize($channel);

        try {
            return (int) Cache::remember(self::SIDEBAR_INV_CACHE_PREFIX.$key, 60, function () use ($key) {
                $row = ChannelMasterSummary::query()
                    ->where('channel', $key)
                    ->orderByDesc('snapshot_date')
                    ->limit(14)
                    ->get()
                    ->first(fn (ChannelMasterSummary $r) => isset($r->summaryArray()['listing_miss_inv_count']));

                return $row ? (int) $row->summaryArray()['listing_miss_inv_count'] : 0;
            });
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Called by a listing page right after it built its rows: makes the Missing Listing page,
     * the sidebar total and the daily snapshot show exactly what the listing page shows.
     *
     * @param  array{REQ: int, NRL: int, Listed: int, Pending: int, PendingInv?: int}  $counts
     */
    public static function syncChannelCounts(string $channel, array $counts): void
    {
        $key = self::normalize($channel);
        if ($key === '') {
            return;
        }
        $counts = [
            'REQ' => (int) ($counts['REQ'] ?? 0),
            'NRL' => (int) ($counts['NRL'] ?? 0),
            'Listed' => (int) ($counts['Listed'] ?? 0),
            'Pending' => (int) ($counts['Pending'] ?? $counts['MissingL'] ?? 0),
            'PendingInv' => (int) ($counts['PendingInv'] ?? 0),
        ];

        $cacheKey = self::COUNTS_CACHE_PREFIX.(ListingCountsEngine::REQUIRE_POSITIVE_INV ? 'inv' : 'cp').':'.$key;
        $previous = Cache::get($cacheKey);
        Cache::put($cacheKey, $counts, now()->addMinutes(10));

        $changed = ! is_array($previous) || $previous !== $counts;
        $patched = self::patchPageCache($key, $counts);
        if (! $changed && ! $patched) {
            // The counts did not move since the last recount, but the saved snapshot (which /missing-listing reads
            // after a cache clear) may still hold older numbers: write it once per distinct set of counts.
            if (! Cache::add('listing_counts_snapshot_synced:'.$key.':'.md5(json_encode($counts)), true, now()->addHours(6))) {
                return;
            }
        }

        self::snapshotMissingListing($key, $counts);
    }

    /**
     * Write one channel's counts into the cached /missing-listing payload and refresh the total.
     *
     * @param  array{REQ: int, NRL: int, Listed: int, Pending: int, PendingInv: int}  $counts
     * @return bool whether any row or the total changed
     */
    private static function patchPageCache(string $key, array $counts): bool
    {
        try {
            $pageKey = \App\Http\Controllers\MarketPlace\MissingListingController::PAGE_CACHE_KEY;
            $cached = Cache::get($pageKey);
            if (! is_array($cached) || ! is_array($cached['data'] ?? null)) {
                return false;
            }

            $aliases = array_keys(array_filter(self::$listingPaths, static fn ($p) => $p !== null && $p === (self::$listingPaths[$key] ?? false)));
            $aliases[] = $key;
            $changed = false;
            foreach ($cached['data'] as $i => $row) {
                if (! in_array(self::normalize((string) ($row['channel'] ?? '')), $aliases, true) || ($row['req'] ?? null) === null) {
                    continue;
                }
                $new = [
                    'req' => $counts['REQ'],
                    'nrl' => $counts['NRL'],
                    'listed' => $counts['Listed'],
                    'missing_listing' => $counts['Pending'],
                    'missing_listing_inv' => $counts['PendingInv'] ?? 0,
                ];
                foreach ($new as $field => $value) {
                    if ((int) ($row[$field] ?? -1) !== $value) {
                        $cached['data'][$i][$field] = $value;
                        $changed = true;
                    }
                }
            }

            $total = self::sumPageRows($cached['data']);
            $totalInv = self::sumPageRows($cached['data'], 'missing_listing_inv');
            if ($changed || (int) ($cached['total_missing_l'] ?? -1) !== $total || (int) ($cached['total_missing_l_inv'] ?? -1) !== $totalInv) {
                $cached['total_missing_l'] = $total;
                $cached['total_missing_l_inv'] = $totalInv;
                Cache::put($pageKey, $cached, now()->addDays(7));
                $changed = true;
            }
            $storedTotal = Cache::get(self::TOTAL_CACHE_KEY);
            $storedInv = Cache::get(self::TOTAL_INV_CACHE_KEY);
            if ($storedTotal === null || (int) $storedTotal !== $total || $storedInv === null || (int) $storedInv !== $totalInv) {
                self::storeTotalMissingL($total, $totalInv);
                $changed = true;
            }

            return $changed;
        } catch (\Throwable $e) {
            Log::warning('ListingChannelCounts page cache patch failed ('.$key.'): '.$e->getMessage());

            return false;
        }
    }

    private static function computeTotalMissingL(): int
    {
        if (! Schema::hasTable('channel_master')) {
            return 0;
        }

        $seen = [];
        $total = 0;

        $columns = ['channel', 'status'];
        if (Schema::hasColumn('channel_master', 'type')) {
            $columns[] = 'type';
        }
        $channels = ChannelMaster::whereNotNull('channel')
            ->where('channel', '!=', '')
            ->get($columns);

        foreach ($channels as $row) {
            $name = (string) $row->channel;
            if (strtoupper(trim((string) ($row->type ?? ''))) === 'C2C') {
                continue;
            }
            if (! self::shouldShowOnMissingListing($name, $row->status ?? '')) {
                continue;
            }
            $key = self::normalize((string) $name);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            // Sheet / disconnected APIs are not counted; CSV catalogs are.
            if (! self::showsComputedCounts((string) $name)) {
                continue;
            }

            try {
                $c = self::forChannel((string) $name, true);
                $total += (int) ($c['Pending'] ?? 0);
            } catch (\Throwable $e) {
                Log::warning('ListingChannelCounts totalMissingL channel failed (' . $key . '): ' . $e->getMessage());
            }
        }

        return $total;
    }

    /**
     * @return array{REQ: int, NRL: int, Listed: int, Pending: int, PendingInv: int}
     */
    public static function forChannel(string $channel, bool $useCache = true, bool $requirePositiveInv = ListingCountsEngine::REQUIRE_POSITIVE_INV, bool $throwOnFailure = false): array
    {
        $empty = ['REQ' => 0, 'NRL' => 0, 'Listed' => 0, 'Pending' => 0, 'PendingInv' => 0];
        $key = self::normalize($channel);
        if ($key === '' || (! isset(self::$controllers[$key]) && ChannelListingRegistry::get($key) === null)) {
            return $empty;
        }

        if (! $useCache) {
            try {
                return self::loadCounts($key, $requirePositiveInv) ?: $empty;
            } catch (\Throwable $e) {
                Log::warning('ListingChannelCounts load failed for ' . $key . ': ' . $e->getMessage());
                if ($throwOnFailure) {
                    throw $e;
                }

                return $empty;
            }
        }

        $cacheKey = self::COUNTS_CACHE_PREFIX.($requirePositiveInv ? 'inv' : 'cp').':'.$key;

        try {
            return Cache::remember($cacheKey, now()->addMinutes(10), function () use ($key, $empty, $requirePositiveInv) {
                return self::loadCounts($key, $requirePositiveInv) ?: $empty;
            });
        } catch (\Throwable $e) {
            Log::warning('ListingChannelCounts cache failed: ' . $e->getMessage());

            try {
                return self::loadCounts($key, $requirePositiveInv) ?: $empty;
            } catch (\Throwable $e2) {
                Log::warning('ListingChannelCounts load failed for ' . $key . ': ' . $e2->getMessage());
                if ($throwOnFailure) {
                    throw $e2;
                }

                return $empty;
            }
        }
    }

    /**
     * Recount one channel and patch its row in the cached /missing-listing payload
     * (so a publish shows up without waiting for the full page rebuild).
     *
     * @return array{REQ: int, NRL: int, Listed: int, Pending: int, PendingInv: int}
     */
    public static function refreshChannelOnMissingListingPage(string $channel): array
    {
        $key = self::normalize($channel);
        foreach (['inv', 'cp'] as $mode) {
            Cache::forget(self::COUNTS_CACHE_PREFIX.$mode.':'.$key);
        }
        ListingCountsEngine::forgetCsvListedCounts();
        $counts = self::forChannel($channel, true);
        self::snapshotMissingListing($key, $counts);

        self::patchPageCache($key, $counts);

        return $counts;
    }

    /**
     * Run after any publish: recount that marketplace so /missing-listing, the sidebar total and the
     * daily snapshot move right away instead of waiting for the next page rebuild.
     * Runs after the response is sent (or inline in a console / queue job).
     *
     * @param  array<string, mixed>  $result  the publish result
     */
    public static function refreshAfterPublish(string $channel, array $result = []): void
    {
        $published = ! empty($result['success']) || ! empty($result['goods_id']) || ! empty($result['submitted']);
        if (! $published || ! self::hasListingSource($channel) || ! self::showsComputedCounts($channel)) {
            return;
        }

        $run = static function () use ($channel): void {
            try {
                self::refreshChannelOnMissingListingPage($channel);
            } catch (\Throwable $e) {
                Log::warning('ListingChannelCounts refresh after publish failed ('.$channel.'): '.$e->getMessage());
            }
        };

        if (app()->runningInConsole()) {
            $run();
        } else {
            app()->terminating($run);
        }
    }

    /**
     * @param  array{REQ: int, NRL: int, Listed: int, Pending: int, PendingInv: int}  $counts
     */
    private static function snapshotMissingListing(string $normalizedKey, array $counts): void
    {
        if ($normalizedKey === '' || ! Schema::hasTable('channel_master_daily_data')) {
            return;
        }

        try {
            ChannelMasterSummary::mergeTodaySummary($normalizedKey, [
                'listing_miss_count' => (int) ($counts['Pending'] ?? 0),
                'listing_miss_inv_count' => (int) ($counts['PendingInv'] ?? 0),
                'listing_req' => (int) ($counts['REQ'] ?? 0),
                'listing_nrl' => (int) ($counts['NRL'] ?? 0),
                'listing_listed' => (int) ($counts['Listed'] ?? 0),
                'listing_captured_at' => now('America/Los_Angeles')->toDateTimeString(),
            ], 'Listing Missing L snapshot (California)');
            Cache::forget(self::SIDEBAR_INV_CACHE_PREFIX.$normalizedKey);
        } catch (\Throwable $e) {
            Log::warning('ListingChannelCounts missing-listing snapshot failed ('.$normalizedKey.'): '.$e->getMessage());
        }
    }

    /**
     * @return array{REQ: int, NRL: int, Listed: int, Pending: int, PendingInv: int}
     */
    private static function loadCounts(string $normalizedKey, bool $requirePositiveInv = ListingCountsEngine::REQUIRE_POSITIVE_INV): array
    {
        // EbayTwo — shared helper (source of truth for /listing-ebaytwo)
        if (in_array($normalizedKey, ['ebay2', 'ebaytwo'], true)) {
            $c = EbayTwoListingCounts::counts($requirePositiveInv);

            return [
                'REQ' => (int) ($c['REQ'] ?? 0),
                'NRL' => (int) ($c['NRL'] ?? 0),
                'Listed' => (int) ($c['Listed'] ?? 0),
                'Pending' => (int) ($c['Pending'] ?? $c['MissingL'] ?? 0),
                'PendingInv' => (int) ($c['PendingInv'] ?? 0),
            ];
        }

        // Aliexpress — shared helper (source of truth for /listing-aliexpress)
        if ($normalizedKey === 'aliexpress') {
            $c = AliexpressListingCounts::counts($requirePositiveInv);

            return [
                'REQ' => (int) ($c['REQ'] ?? 0),
                'NRL' => (int) ($c['NRL'] ?? 0),
                'Listed' => (int) ($c['Listed'] ?? 0),
                // Missing L for AliExpress is deliberately held at 0 (not counted on /missing-listing or in its totals).
                'Pending' => 0,
                'PendingInv' => 0,
            ];
        }

        // Amazon — shared helper (source of truth for /listing-amazon)
        if ($normalizedKey === 'amazon') {
            $c = AmazonListingCounts::counts($requirePositiveInv);

            return [
                'REQ' => (int) ($c['REQ'] ?? 0),
                'NRL' => (int) ($c['NRL'] ?? 0),
                'Listed' => (int) ($c['Listed'] ?? 0),
                'Pending' => (int) ($c['Pending'] ?? $c['MissingL'] ?? 0),
                'PendingInv' => (int) ($c['PendingInv'] ?? 0),
            ];
        }

        // Registry-backed channels (EbayTwo pattern)
        if (ChannelListingRegistry::get($normalizedKey) !== null) {
            $c = ChannelListingRegistry::counts($normalizedKey, $requirePositiveInv);

            return [
                'REQ' => (int) ($c['REQ'] ?? 0),
                'NRL' => (int) ($c['NRL'] ?? 0),
                'Listed' => (int) ($c['Listed'] ?? 0),
                'Pending' => (int) ($c['Pending'] ?? $c['MissingL'] ?? 0),
                'PendingInv' => (int) ($c['PendingInv'] ?? 0),
            ];
        }

        $class = self::$controllers[$normalizedKey];
        $raw = app($class)->getNrReqCount();
        if (! is_array($raw)) {
            return ['REQ' => 0, 'NRL' => 0, 'Listed' => 0, 'Pending' => 0, 'PendingInv' => 0];
        }

        return [
            'REQ' => (int) ($raw['REQ'] ?? 0),
            'NRL' => (int) ($raw['NRL'] ?? $raw['NR'] ?? 0),
            'Listed' => (int) ($raw['Listed'] ?? 0),
            'Pending' => (int) ($raw['Pending'] ?? 0),
            'PendingInv' => (int) ($raw['PendingInv'] ?? 0),
        ];
    }

    public static function normalize(string $channel): string
    {
        return strtolower(str_replace([' ', '-', '&', '/', '_', "'", '’'], '', trim($channel)));
    }
}
