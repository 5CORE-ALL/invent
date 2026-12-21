<?php

namespace App\Support\Marketplace;

use App\Models\ChannelMaster;
use App\Services\MarketplaceManager\AlibabaInventorySyncService;
use App\Services\MarketplaceManager\MarketplaceListingQtyMatchService;
use App\Services\MarketplaceManager\MarketplacePortalInactiveCount;
use App\Services\ShopifyPlsTokenService;
use App\Services\Support\MarketplaceApiConfigService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Missing Mapping Titas counts from Marketplace Manager listings
 * (Active SKU Mismatch on /marketplace/{channel}/products).
 */
class MappingChannelCounts
{
    public const TOTAL_CACHE_KEY = 'mapping_pages_nmap_total_v2';

    public const TOTAL_TITAS_CACHE_KEY = 'mapping_pages_titas_total_v2';

    public const CHANNEL_TITAS_CACHE_KEY = 'mapping_pages_titas_by_channel_v1';

    public const MASTER_ROWS_CACHE_KEY = 'mapping_pages_master_rows_v4';

    public const API_STATUS_CACHE_KEY = 'mapping_pages_api_status_v2';

    public const INACTIVE_TOTAL_CACHE_KEY = 'inactive_listings_total_v23';

    public const INACTIVE_MASTER_ROWS_CACHE_KEY = 'inactive_listings_master_rows_v25';

    public const INACTIVE_MASTER_ROWS_META_KEY = 'inactive_listings_master_rows_meta_v25';

    public const INACTIVE_CP_TOTAL_CACHE_KEY = 'inactive_listings_cp_total_v25';

    private const INACTIVE_PAGE_CACHE_TTL_DAYS = 7;

    /**
     * Channels whose inventory push is never counted on /map-issues or in the sidebar total
     * (TopDawg returns 403). Alibaba is not listed: it is counted whenever its inventory push
     * works, and withoutFailedInventorySync() flags it only while Alibaba rejects updates.
     *
     * @var list<string>
     */
    public const NOT_COUNTED = ['topdawg'];

    public static function isNotCounted(string $slug): bool
    {
        return in_array(self::normalize($slug), self::NOT_COUNTED, true);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function withoutUncounted(array $rows): array
    {
        foreach ($rows as $i => $row) {
            if (is_array($row) && self::isNotCounted((string) ($row['channel_slug'] ?? ''))) {
                $slug = self::normalize((string) ($row['channel_slug'] ?? ''));
                $rows[$i]['missing_mapping_titas'] = 0;
                $rows[$i]['not_counted'] = true;
                $rows[$i]['inventory_push'] = 'failed';
                $rows[$i]['inventory_push_label'] = 'Inventory push failed';
                $rows[$i]['inventory_push_detail'] = $slug === 'alibaba'
                    ? 'Alibaba is not accepting inventory updates, so Shopify quantity cannot be pushed. Its mismatch SKUs are not counted here.'
                    : 'The TopDawg API rejects inventory updates (403 Forbidden), so Shopify quantity cannot be pushed. Its mismatch SKUs are not counted here.';
            }
        }

        return $rows;
    }

    /**
     * A channel whose inventory push is not updating the marketplace is not a mismatch.
     * Applied when the page is read, so the stored count comes back once the push works again.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function withoutFailedInventorySync(array $rows): array
    {
        $alibabaFailed = false;
        try {
            $alibabaFailed = AlibabaInventorySyncService::inventorySyncFailed();
        } catch (\Throwable $e) {
            $alibabaFailed = false;
        }
        if (! $alibabaFailed) {
            // Alibaba works again: drop the saved "push failed" flag and recount it on the next 5-minute run.
            foreach ($rows as $i => $row) {
                if (is_array($row) && self::normalize((string) ($row['channel_slug'] ?? '')) === 'alibaba' && ! empty($row['not_counted'])) {
                    unset($rows[$i]['not_counted'], $rows[$i]['inventory_push'], $rows[$i]['inventory_push_label'], $rows[$i]['inventory_push_detail']);
                    self::markChannelStale('alibaba');
                }
            }

            return $rows;
        }

        foreach ($rows as $i => $row) {
            if (! is_array($row) || self::normalize((string) ($row['channel_slug'] ?? '')) !== 'alibaba') {
                continue;
            }
            $rows[$i]['missing_mapping_titas'] = 0;
            $rows[$i]['not_counted'] = true;
            $rows[$i]['inventory_push'] = 'failed';
            $rows[$i]['inventory_push_label'] = 'Inventory push failed';
            $rows[$i]['inventory_push_detail'] = 'Alibaba is not accepting inventory updates, so these SKUs are not counted as a mismatch.';
        }

        return $rows;
    }

    public const LINKED_MISMATCH_TOTAL_CACHE_KEY = 'linked_mismatch_sku_total_v3';

    public const LINKED_MISMATCH_MASTER_ROWS_CACHE_KEY = 'linked_mismatch_sku_master_rows_v3';

    /**
     * Channels shown on /map-issues.
     * mi_key marks MapIssues channels that have SKU-level detail pages.
     *
     * @var array<string, array{label: string, mi_key?: string, loader?: string}>
     */
    private static array $sources = [
        'ebay' => ['label' => 'eBay', 'mi_key' => 'not_map_count'],
        'ebay2' => ['label' => 'eBay 2', 'mi_key' => 'ebay2_not_map_count'],
        'ebaytwo' => ['label' => 'eBay 2', 'mi_key' => 'ebay2_not_map_count'],
        'ebay3' => ['label' => 'eBay 3', 'mi_key' => 'ebay3_not_map_count'],
        'ebaythree' => ['label' => 'eBay 3', 'mi_key' => 'ebay3_not_map_count'],
        'amazon' => ['label' => 'Amazon', 'mi_key' => 'amazon_not_map_count'],
        'reverb' => ['label' => 'Reverb', 'mi_key' => 'reverb_not_map_count', 'loader' => 'reverb'],
        'macys' => ['label' => 'Macys', 'mi_key' => 'macys_not_map_count', 'loader' => 'macys'],
        'bestbuy' => ['label' => 'BestBuy USA', 'mi_key' => 'bestbuy_not_map_count'],
        'bestbuyusa' => ['label' => 'BestBuy USA', 'mi_key' => 'bestbuy_not_map_count'],
        'temu' => ['label' => 'Temu', 'mi_key' => 'temu_not_map_count', 'loader' => 'temu'],
        'temu2' => ['label' => 'Temu 2', 'loader' => 'temu2'],
        'temu3' => ['label' => 'Temu 3', 'loader' => 'temu3'],
        'shein' => ['label' => 'Shein', 'mi_key' => 'shein_not_map_count', 'loader' => 'shein'],
        'newegg' => ['label' => 'Newegg', 'mi_key' => 'newegg_not_map_count'],
        'neweggb2c' => ['label' => 'Newegg', 'mi_key' => 'newegg_not_map_count'],
        'aliexpress' => ['label' => 'Aliexpress', 'mi_key' => 'aliexpress_not_map_count', 'loader' => 'aliexpress'],
        'pls' => ['label' => 'PLS', 'loader' => 'pls'],
        'wayfair' => ['label' => 'Wayfair', 'loader' => 'wayfair'],
        'faire' => ['label' => 'Faire', 'loader' => 'faire'],
        'topdawg' => ['label' => 'TopDawg', 'loader' => 'topdawg'],
        'tiktok' => ['label' => 'TikTok Shop', 'loader' => 'tiktok'],
        'tiktokshop' => ['label' => 'TikTok Shop', 'loader' => 'tiktok'],
        'tiktok2' => ['label' => 'TikTok 2', 'loader' => 'tiktok2'],
        'tiktokshop2' => ['label' => 'TikTok 2', 'loader' => 'tiktok2'],
        'doba' => ['label' => 'Doba', 'loader' => 'doba'],
        'purchasingpower' => ['label' => 'Purchasing Power', 'loader' => 'purchasingpower'],
        'alibaba' => ['label' => 'Alibaba', 'loader' => 'alibaba'],
        'b5cb2b' => ['label' => 'Business 5 Core (B2B)', 'loader' => 'b5cb2b'],
        'business5coreb2b' => ['label' => 'Business 5 Core (B2B)', 'loader' => 'b5cb2b'],
    ];

    public static function normalize(string $channel): string
    {
        return strtolower(preg_replace('/[^a-z0-9]+/i', '', trim($channel)) ?? '');
    }

    public static function hasMappingSource(string $channel): bool
    {
        $key = self::normalize($channel);

        return $key !== '' && isset(self::$sources[$key]);
    }

    /**
     * Marketplaces that have no Marketplace Manager / mapping page but do keep a listing-status table
     * (ChannelListingRegistry). They only appear on /inactive-listings.
     *
     * @var array<string, string>
     */
    private static array $inactiveOnlySources = [
        'walmart' => 'Walmart',
        'shopifyb2c' => 'Shopify B2C',
        'shopifywholesale' => 'Shopify Wholesale',
        'neweggb2b' => 'Newegg B2B',
        'ebayvariation' => 'eBay Variation',
        'fbmarketplace' => 'Facebook Marketplace',
        'fbshop' => 'Facebook Shop',
        'instagramshop' => 'Instagram Shop',
        'mercariwoship' => 'Mercari (w/o Ship)',
        'mercariwship' => 'Mercari (w/ Ship)',
        'business5core' => 'Business 5 Core',
        'autods' => 'AutoDS',
        'poshmark' => 'Poshmark',
        'spocket' => 'Spocket',
        'zendrop' => 'Zendrop',
        'syncee' => 'Syncee',
        'offerup' => 'OfferUp',
        'appscenic' => 'Appscenic',
        'yamibuy' => 'Yamibuy',
        'swgearexchange' => 'SW Gear Exchange',
        'cjdropshipping' => 'CJ Dropshipping',
        'depop' => 'Depop',
        'vinted' => 'Vinted',
        'dhgate' => 'DHgate',
        'tiendamia' => 'Tiendamia',
    ];

    /** @var array<string, string>|null */
    private static ?array $dynamicInactiveMemo = null;

    /**
     * Every other marketplace in Channel Master that the lists above do not cover
     * (so a marketplace added to Channel Master shows up on /inactive-listings by itself).
     *
     * @return array<string, string> slug => channel name
     */
    private static function dynamicInactiveSources(): array
    {
        if (self::$dynamicInactiveMemo !== null) {
            return self::$dynamicInactiveMemo;
        }
        $out = [];
        try {
            if (Schema::hasTable('channel_master')) {
                $extraAliases = ['ebay1', 'ebayone', 'macy', 'facebookmarketplace', 'shopify', 'shopifyb2b', 'newegg',
                    'business5coreb2b', 'temutwo', 'temuthree', 'bestbuy', 'tiktok', 'tiktok2'];
                foreach (ChannelMaster::query()->whereNotNull('channel')->where('channel', '!=', '')->orderBy('id')->get(['channel']) as $row) {
                    $name = trim((string) $row->channel);
                    $key = self::normalize($name);
                    if ($key === '' || isset($out[$key]) || isset(self::$sources[$key]) || isset(self::$inactiveOnlySources[$key])
                        || in_array($key, $extraAliases, true) || ChannelListingRegistry::get($key) !== null) {
                        continue;
                    }
                    $out[$key] = $name;
                }
            }
        } catch (\Throwable $e) {
            $out = [];
        }

        return self::$dynamicInactiveMemo = $out;
    }

    /** Any channel shown on /inactive-listings (mapping channels, inactive-only ones, and the rest of Channel Master). */
    public static function hasInactiveSource(string $channel): bool
    {
        $key = self::normalize($channel);

        return $key !== '' && (isset(self::$sources[$key]) || isset(self::$inactiveOnlySources[$key]) || isset(self::dynamicInactiveSources()[$key]));
    }

    public static function inactiveLabel(string $channel): ?string
    {
        $key = self::normalize($channel);

        return self::$sources[$key]['label'] ?? self::$inactiveOnlySources[$key] ?? self::dynamicInactiveSources()[$key] ?? null;
    }

    /** True when the saved master rows lack a channel that is now on the page. */
    public static function inactiveMasterRowsMissingChannels(array $rows): bool
    {
        $have = [];
        foreach ($rows as $row) {
            $have[(string) ($row['channel_slug'] ?? '')] = true;
        }
        foreach (self::inactiveChannelOrder() as $slug) {
            if (self::hasInactiveSource($slug) && ! isset($have[$slug])) {
                return true;
            }
        }
        foreach ($rows as $row) {
            if (! array_key_exists('cp_inactive_zero_parent', $row)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sum of Missing Mapping Titas (Active SKU Mismatch from listings).
     */
    public static function totalTitas(bool $useCache = true): int
    {
        if ($useCache) {
            try {
                $cached = Cache::get(self::TOTAL_TITAS_CACHE_KEY);
                if ($cached !== null) {
                    return (int) $cached;
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        $rows = self::masterRows($useCache);
        $total = (int) collect($rows)->sum('missing_mapping_titas');
        self::storeTotalTitas($total);

        return $total;
    }

    public static function storeTotalTitas(int $total): void
    {
        try {
            Cache::put(self::TOTAL_TITAS_CACHE_KEY, $total, now()->addHours(6));
            Cache::put(self::TOTAL_CACHE_KEY, $total, now()->addHours(6));
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /**
     * Write one marketplace's Missing Mapping count into the cached page rows
     * and refresh the sidebar total. No full rescan.
     */
    public static function rememberMmChannelCount(string $mmChannel, int $count): void
    {
        $slug = match (strtolower(trim($mmChannel))) {
            'ebay1' => 'ebay',
            'macy' => 'macys',
            default => strtolower(trim($mmChannel)),
        };
        if ($slug === '' || ! isset(self::$sources[$slug])) {
            return;
        }

        $count = self::isNotCounted($slug) ? 0 : max(0, $count);
        $want = self::normalize($slug);

        try {
            $byChannel = Cache::get(self::CHANNEL_TITAS_CACHE_KEY);
            if (! is_array($byChannel) || $byChannel === []) {
                $byChannel = [];
                $rows = self::currentMasterRows();
                if ($rows !== []) {
                    foreach ($rows as $row) {
                        if (! is_array($row)) {
                            continue;
                        }
                        $rowSlug = self::normalize((string) ($row['channel_slug'] ?? ''));
                        if ($rowSlug !== '') {
                            $byChannel[$rowSlug] = (int) ($row['missing_mapping_titas'] ?? 0);
                        }
                    }
                }
            }
            if ($byChannel === [] || ! array_key_exists($want, $byChannel)) {
                return;
            }
            $byChannel[$want] = $count;
            Cache::put(self::CHANNEL_TITAS_CACHE_KEY, $byChannel, now()->addHours(6));
            self::storeTotalTitas((int) array_sum($byChannel));

            $rows = self::currentMasterRows();
            if ($rows === []) {
                return;
            }
            foreach ($rows as $i => $row) {
                if (! is_array($row)) {
                    continue;
                }
                if (self::normalize((string) ($row['channel_slug'] ?? '')) !== $want) {
                    continue;
                }
                $rows[$i]['missing_mapping_titas'] = $count;
                self::putMasterRows($rows, Cache::has(self::MASTER_ROWS_CACHE_KEY));
                break;
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function currentMasterRows(): array
    {
        foreach ([self::MASTER_ROWS_CACHE_KEY, self::MASTER_ROWS_LAST_GOOD_KEY] as $key) {
            $rows = Cache::get($key);
            if (is_array($rows) && $rows !== []) {
                return self::withoutFailedInventorySync(self::withoutUncounted($rows));
            }
        }

        return self::withoutFailedInventorySync(self::withoutUncounted(self::storedMasterRows()));
    }

    /**
     * Last full rows saved on disk, so `php artisan cache:clear` or a cache
     * flush never drops the page back to zeros while the recount runs.
     *
     * @return list<array<string, mixed>>
     */
    private static function storedMasterRows(): array
    {
        try {
            $path = self::storedRowsPath();
            if (! is_file($path)) {
                return [];
            }
            $rows = json_decode((string) file_get_contents($path), true);

            return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private static function storeMasterRowsOnDisk(array $rows): void
    {
        try {
            $path = self::storedRowsPath();
            $dir = dirname($path);
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $tmp = $path.'.'.getmypid().'.tmp';
            if (file_put_contents($tmp, json_encode(array_values($rows)), LOCK_EX) !== false) {
                @rename($tmp, $path);
            }
        } catch (\Throwable $e) {
            // cache copies still serve the page
        }
    }

    /**
     * Save the counts already in the cache to disk when no saved copy exists yet.
     */
    public static function seedStoredRows(): void
    {
        if (is_file(self::storedRowsPath())) {
            return;
        }
        foreach ([self::MASTER_ROWS_CACHE_KEY, self::MASTER_ROWS_LAST_GOOD_KEY] as $key) {
            try {
                $rows = Cache::get($key);
                if (is_array($rows) && $rows !== []) {
                    self::storeMasterRowsOnDisk($rows);

                    return;
                }
            } catch (\Throwable $e) {
                // try the next key
            }
        }
    }

    private static function storedRowsPath(): string
    {
        return storage_path('app/marketplace/mapping_master_rows.json');
    }

    /**
     * The 30-minute key decides when the background job runs a full rebuild;
     * the last-good copy is what the page shows in between.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private static function putMasterRows(array $rows, bool $fresh = true): void
    {
        if ($fresh) {
            Cache::put(self::MASTER_ROWS_CACHE_KEY, $rows, now()->addMinutes(30));
        }
        Cache::put(self::MASTER_ROWS_LAST_GOOD_KEY, $rows, now()->addDays(7));
        self::storeMasterRowsOnDisk($rows);
    }

    public const STALE_CHANNELS_CACHE_KEY = 'mapping_pages_stale_channels_v1';

    /**
     * A push changed this channel's marketplace qty; recount it on the next
     * mm:refresh-stale-mapping-counts run instead of waiting for the 30-minute cache.
     */
    public static function markChannelStale(string $mmChannel): void
    {
        $mm = strtolower(trim($mmChannel));
        if ($mm === '') {
            return;
        }
        try {
            $stale = Cache::get(self::STALE_CHANNELS_CACHE_KEY, []);
            $stale = is_array($stale) ? $stale : [];
            if (isset($stale[$mm])) {
                return;
            }
            $stale[$mm] = now()->toIso8601String();
            Cache::put(self::STALE_CHANNELS_CACHE_KEY, $stale, now()->addDay());
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /**
     * Recount every channel marked stale and write it into the /map-issues cache.
     *
     * @return array<string, int> mm channel => new count
     */
    public static function refreshStaleChannels(): array
    {
        try {
            $stale = Cache::pull(self::STALE_CHANNELS_CACHE_KEY, []);
        } catch (\Throwable $e) {
            return [];
        }
        if (! is_array($stale) || $stale === []) {
            return [];
        }

        $match = app(MarketplaceListingQtyMatchService::class);
        $out = [];
        foreach (array_keys($stale) as $mm) {
            try {
                Cache::forget(MarketplaceListingQtyMatchService::CACHE_PREFIX.$mm);
                $count = (int) $match->activeMismatchCount((string) $mm, false);
                self::rememberMmChannelCount((string) $mm, $count);
                $out[(string) $mm] = $count;
            } catch (\Throwable $e) {
                Log::warning('MappingChannelCounts: stale recount failed', ['channel' => $mm, 'error' => $e->getMessage()]);
            }
        }

        return $out;
    }

    /**
     * Cached total only — never scans marketplaces during HTML render.
     */
    public static function cachedTotalOrZero(): int
    {
        // Sum the rows (not the stored total) so an uncounted channel never leaks into the total.
        $rows = self::currentMasterRows();
        if ($rows !== []) {
            $total = (int) collect($rows)->sum('missing_mapping_titas');
            self::storeTotalTitas($total);

            return $total;
        }

        foreach ([self::TOTAL_TITAS_CACHE_KEY, self::TOTAL_CACHE_KEY] as $key) {
            try {
                $cached = Cache::get($key);
                if ($cached !== null) {
                    return (int) $cached;
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        $stored = self::withoutFailedInventorySync(self::withoutUncounted(self::storedMasterRows()));
        if ($stored === []) {
            return 0;
        }
        $total = (int) collect($stored)->sum('missing_mapping_titas');
        self::storeTotalTitas($total);

        return $total;
    }

    /**
     * Cached Missing Mapping Titas for one channel slug (e.g. temu).
     * Never scans marketplaces — returns 0 until master rows have been cached.
     */
    public static function cachedCountForSlug(string $slug): int
    {
        $want = self::normalize($slug);
        if ($want === '') {
            return 0;
        }

        try {
            $cached = self::currentMasterRows();
            foreach ($cached as $row) {
                if (! is_array($row)) {
                    continue;
                }
                if (self::normalize((string) ($row['channel_slug'] ?? '')) === $want) {
                    return (int) ($row['missing_mapping_titas'] ?? 0);
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return 0;
    }

    /**
     * Missing Mapping Titas for one channel. Uses the master-rows cache when
     * present; otherwise counts that channel only (no full marketplace scan).
     */
    public static function countForSlug(string $slug): int
    {
        if (self::isNotCounted($slug)) {
            return 0;
        }

        $cached = self::cachedCountForSlug($slug);
        try {
            if (self::currentMasterRows() !== []) {
                return $cached;
            }
        } catch (\Throwable $e) {
            // fall through to a single-channel count
        }

        $mm = MarketplaceListingQtyMatchService::fromMapIssuesSlug(self::normalize($slug));
        if ($mm === null) {
            return $cached;
        }

        try {
            return (int) app(MarketplaceListingQtyMatchService::class)->activeMismatchCount($mm, false);
        } catch (\Throwable $e) {
            return $cached;
        }
    }

    public static function forgetMasterCaches(): void
    {
        try {
            Cache::forget(self::TOTAL_TITAS_CACHE_KEY);
            Cache::forget(self::TOTAL_CACHE_KEY);
            Cache::forget(self::CHANNEL_TITAS_CACHE_KEY);
            Cache::forget(self::MASTER_ROWS_CACHE_KEY);
            Cache::forget(self::API_STATUS_CACHE_KEY);
            Cache::forget(self::INACTIVE_TOTAL_CACHE_KEY);
            Cache::forget(self::INACTIVE_MASTER_ROWS_CACHE_KEY);
            Cache::forget(self::INACTIVE_MASTER_ROWS_META_KEY);
            Cache::forget(self::LINKED_MISMATCH_TOTAL_CACHE_KEY);
            Cache::forget(self::LINKED_MISMATCH_MASTER_ROWS_CACHE_KEY);
            Cache::forget('inactive_listings_total_v5');
            Cache::forget('inactive_listings_master_rows_v5');
            Cache::forget('inactive_listings_total_v6');
            Cache::forget('inactive_listings_master_rows_v6');
            Cache::forget('inactive_listings_total_v7');
            Cache::forget('inactive_listings_master_rows_v7');
            Cache::forget('inactive_listings_total_v8');
            Cache::forget('inactive_listings_master_rows_v8');
            Cache::forget('inactive_listings_total_v9');
            Cache::forget('inactive_listings_master_rows_v9');
            Cache::forget('inactive_listings_cp_total_v10');
            Cache::forget('inactive_listings_total_v10');
            Cache::forget('inactive_listings_master_rows_v10');
            Cache::forget(self::INACTIVE_CP_TOTAL_CACHE_KEY);
            Cache::forget('inactive_listings_total_v11');
            Cache::forget('inactive_listings_master_rows_v11');
            Cache::forget('inactive_listings_cp_total_v11');
            Cache::forget('inactive_listings_total_v12');
            Cache::forget('inactive_listings_master_rows_v12');
            Cache::forget('inactive_listings_cp_total_v12');
            Cache::forget('inactive_listings_total_v13');
            Cache::forget('inactive_listings_master_rows_v13');
            Cache::forget('inactive_listings_cp_total_v13');
            Cache::forget('inactive_listings_total_v14');
            Cache::forget('inactive_listings_master_rows_v14');
            Cache::forget('inactive_listings_cp_total_v14');
            Cache::forget('inactive_listings_total_v15');
            Cache::forget('inactive_listings_master_rows_v15');
            Cache::forget('inactive_listings_cp_total_v15');
            Cache::forget('inactive_listings_total_v16');
            Cache::forget('inactive_listings_master_rows_v16');
            Cache::forget('inactive_listings_cp_total_v16');
            Cache::forget('inactive_listings_total_v17');
            Cache::forget('inactive_listings_master_rows_v17');
            Cache::forget('inactive_listings_cp_total_v17');
            Cache::forget('inactive_listings_total_v18');
            Cache::forget('inactive_listings_master_rows_v18');
            Cache::forget('inactive_listings_cp_total_v18');
            Cache::forget('inactive_listings_total_v19');
            Cache::forget('inactive_listings_master_rows_v19');
            Cache::forget('inactive_listings_cp_total_v19');
            Cache::forget('inactive_listings_total_v20');
            Cache::forget('inactive_listings_master_rows_v20');
            Cache::forget('inactive_listings_cp_total_v20');
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /**
     * Master table rows: one row per unique mapping channel (Titas / Active SKU Mismatch).
     *
     * @return list<array{channel: string, channel_slug: string, image: ?string, missing_mapping_titas: int, detail_url: string, listings_url: ?string, has_sku_detail: bool}>
     */
    public static function masterRows(bool $useCache = false): array
    {
        if ($useCache) {
            // The page never counts all marketplaces itself (that runs past the
            // web timeout); mm:refresh-stale-mapping-counts rebuilds in the background.
            foreach ([self::MASTER_ROWS_CACHE_KEY, self::MASTER_ROWS_LAST_GOOD_KEY] as $key) {
                try {
                    $cached = Cache::get($key);
                    if (is_array($cached) && $cached !== []) {
                        return self::withoutFailedInventorySync(self::withoutUncounted($cached));
                    }
                } catch (\Throwable $e) {
                    // try the next key
                }
            }
            $stored = self::storedMasterRows();
            if ($stored !== []) {
                return self::withoutFailedInventorySync(self::withoutUncounted($stored));
            }

            return self::skeletonMasterRows();
        }

        return self::buildMasterRows(self::collectListingsMismatchCounts(), self::collectApiStatuses());
    }

    /** Last full Missing Mapping rows; kept after the 30-minute cache expires. */
    public const MASTER_ROWS_LAST_GOOD_KEY = 'mapping_pages_master_rows_last_good_v1';

    /**
     * Rebuild every channel's count when the 30-minute cache has expired.
     * Runs from the scheduler only.
     */
    public static function rebuildMasterRowsIfExpired(): bool
    {
        try {
            $cached = Cache::get(self::MASTER_ROWS_CACHE_KEY);
            if (is_array($cached) && $cached !== []) {
                return false;
            }
        } catch (\Throwable $e) {
            // rebuild
        }
        self::masterRows(false);

        return true;
    }

    /**
     * Rows from cached counts only (no marketplace scan), for the first page load before any rebuild.
     *
     * @return list<array<string, mixed>>
     */
    private static function skeletonMasterRows(): array
    {
        $counts = [];
        $apiStatuses = [];
        try {
            $byChannel = Cache::get(self::CHANNEL_TITAS_CACHE_KEY);
            $counts = is_array($byChannel) ? $byChannel : [];
            $api = Cache::get(self::API_STATUS_CACHE_KEY);
            $apiStatuses = is_array($api) ? $api : [];
        } catch (\Throwable $e) {
            // zeros until the background rebuild finishes
        }

        return self::buildMasterRows($counts, $apiStatuses, false);
    }

    /**
     * @param  array<string, int>  $titasCounts
     * @param  array<string, array<string, mixed>>  $apiStatuses
     * @return list<array<string, mixed>>
     */
    private static function buildMasterRows(array $titasCounts, array $apiStatuses, bool $store = true): array
    {
        $logos = self::logoMap();
        $displayNames = self::displayNameMap();

        // Unique logical channels (skip alias duplicates)
        $seen = [];
        $rows = [];

        $order = [
            'amazon', 'ebay', 'ebay2', 'ebay3', 'reverb', 'macys', 'bestbuy',
            'temu', 'temu2', 'temu3', 'shein', 'newegg', 'aliexpress',
            'pls', 'wayfair', 'faire', 'topdawg', 'tiktok', 'tiktok2',
            'doba', 'purchasingpower', 'alibaba', 'b5cb2b',
        ];

        foreach ($order as $slug) {
            if (! isset(self::$sources[$slug]) || isset($seen[$slug])) {
                continue;
            }
            // Skip alias keys that share counts with a primary slug
            if (in_array($slug, ['ebaytwo', 'ebaythree', 'bestbuyusa', 'neweggb2c', 'tiktokshop', 'tiktokshop2', 'business5coreb2b'], true)) {
                continue;
            }

            $label = $displayNames[$slug] ?? self::$sources[$slug]['label'];
            $seen[$slug] = true;
            $api = $apiStatuses[$slug] ?? [
                'api_status' => 'red',
                'api_connected' => false,
                'api_updated_at' => null,
                'api_label' => 'API not linked',
            ];

            $rows[] = [
                'channel' => $label,
                'channel_slug' => $slug,
                'image' => $logos[$slug] ?? null,
                'missing_mapping_titas' => (int) ($titasCounts[$slug] ?? 0),
                'detail_url' => route('map.issues.channel', ['channel' => $slug]),
                'listings_url' => self::listingsUrlForSlug($slug),
                // mi_key MapIssues channels + pricing loaders that expose SKU detail
                'has_sku_detail' => isset(self::$sources[$slug]['mi_key'])
                    || in_array($slug, ['tiktok', 'tiktok2', 'shein', 'pls', 'temu', 'temu2', 'temu3', 'b5cb2b'], true)
                    || MarketplaceListingQtyMatchService::fromMapIssuesSlug($slug) !== null,
                'api_status' => $api['api_status'],
                'api_connected' => $api['api_connected'],
                'api_updated_at' => $api['api_updated_at'],
                'api_label' => $api['api_label'],
            ];
        }

        $rows = self::withoutUncounted($rows);

        if (! $store) {
            return self::withoutFailedInventorySync($rows);
        }

        try {
            self::putMasterRows($rows);
            $byChannel = [];
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $rowSlug = self::normalize((string) ($row['channel_slug'] ?? ''));
                if ($rowSlug === '') {
                    continue;
                }
                $byChannel[$rowSlug] = (int) ($row['missing_mapping_titas'] ?? 0);
            }
            Cache::put(self::CHANNEL_TITAS_CACHE_KEY, $byChannel, now()->addHours(6));
            self::storeTotalTitas((int) array_sum($byChannel));
        } catch (\Throwable $e) {
            // ignore
        }

        return self::withoutFailedInventorySync($rows);
    }

    public static function cachedInactiveTotalOrZero(): int
    {
        return self::cachedCpInactiveTotalOrZero();
    }

    public static function storeInactiveTotal(int $total): void
    {
        try {
            Cache::put(self::INACTIVE_TOTAL_CACHE_KEY, $total, now()->addMinutes(30));
        } catch (\Throwable $e) {
            // ignore
        }
    }

    public static function cachedCpInactiveTotalOrZero(): int
    {
        try {
            $cached = Cache::get(self::INACTIVE_CP_TOTAL_CACHE_KEY);
            if ($cached !== null) {
                return (int) $cached;
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            $rows = Cache::get(self::INACTIVE_MASTER_ROWS_CACHE_KEY);
            if (is_array($rows) && $rows !== []) {
                return (int) collect($rows)->sum(fn ($row) => (int) ($row['cp_inactive_child'] ?? 0));
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return 0;
    }

    public static function storeCpInactiveTotal(int $total): void
    {
        try {
            Cache::put(self::INACTIVE_CP_TOTAL_CACHE_KEY, $total, now()->addDays(self::INACTIVE_PAGE_CACHE_TTL_DAYS));
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function cachedInactiveMasterRows(): array
    {
        foreach ([
            self::INACTIVE_MASTER_ROWS_CACHE_KEY,
            'inactive_listings_master_rows_v22',
            'inactive_listings_master_rows_v21',
        ] as $key) {
            try {
                $cached = Cache::get($key);
                if (! is_array($cached) || $cached === []) {
                    continue;
                }
                $rows = array_values($cached);
                if ($key !== self::INACTIVE_MASTER_ROWS_CACHE_KEY) {
                    self::persistInactiveMasterRows($rows);
                }

                return $rows;
            } catch (\Throwable $e) {
                // try next key
            }
        }

        return [];
    }

    public static function inactiveMasterRowsAreFresh(int $maxAgeSeconds = 900): bool
    {
        try {
            $meta = Cache::get(self::INACTIVE_MASTER_ROWS_META_KEY);
            $computedAt = is_array($meta) ? trim((string) ($meta['computed_at'] ?? '')) : '';
            if ($computedAt === '') {
                return false;
            }

            return now()->diffInSeconds(Carbon::parse($computedAt)) < $maxAgeSeconds;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Master table rows: CP Master inactive parent / child counts (0 Inv excluded).
     *
     * @return list<array{channel: string, channel_slug: string, image: ?string, cp_inactive_listings: int, cp_inactive_parent: int, cp_inactive_child: int, detail_url: string, cp_detail_url: string, listings_url: ?string, has_sku_detail: bool, api_status: string, api_connected: bool, api_updated_at: ?string, api_label: string}>
     */
    public static function inactiveMasterRows(bool $useCache = false, ?int $timeBudgetSeconds = null, bool $resume = true): array
    {
        $existing = self::cachedInactiveMasterRows();
        $childSum = (int) collect($existing)->sum(fn ($row) => (int) ($row['cp_inactive_child'] ?? 0));
        $meta = self::inactiveMasterMeta();
        $complete = (bool) ($meta['complete'] ?? false) && $childSum > 0;
        $done = $resume && $childSum > 0
            ? array_values(array_filter(array_map('strval', $meta['computed_slugs'] ?? [])))
            : [];
        // Rows saved before the 0-inventory count existed must be recounted, even when marked done.
        if ($done !== [] && $existing !== []) {
            $hasZero = [];
            foreach ($existing as $row) {
                if (array_key_exists('cp_inactive_zero_parent', $row)) {
                    $hasZero[(string) ($row['channel_slug'] ?? '')] = true;
                }
            }
            $done = array_values(array_filter($done, fn ($s) => isset($hasZero[$s])));
            $complete = $complete && $done !== [] && count($hasZero) >= count($existing);
        }

        if ($useCache && $complete && $existing !== []) {
            return $existing;
        }

        $apiStatuses = self::collectApiStatuses();
        $logos = self::logoMap();
        $displayNames = self::displayNameMap();
        $rowsBySlug = [];
        foreach ($existing !== [] ? $existing : self::inactiveMasterSkeletonRows() as $row) {
            $slug = (string) ($row['channel_slug'] ?? '');
            if ($slug !== '') {
                $rowsBySlug[$slug] = $row;
            }
        }

        $deadline = $timeBudgetSeconds !== null ? microtime(true) + max(1, $timeBudgetSeconds) : null;
        $prevLocalOnly = MarketplacePortalInactiveCount::$localOnly;
        MarketplacePortalInactiveCount::$localOnly = true;
        $seen = [];

        try {
            foreach (self::inactiveChannelOrder() as $slug) {
                if (! self::hasInactiveSource($slug) || isset($seen[$slug])) {
                    continue;
                }
                $seen[$slug] = true;
                if ($deadline !== null && microtime(true) >= $deadline && $done !== []) {
                    break;
                }
                if (in_array($slug, $done, true)) {
                    continue;
                }

                $label = $displayNames[$slug] ?? self::inactiveLabel($slug);
                $api = $apiStatuses[$slug] ?? [
                    'api_status' => 'red',
                    'api_connected' => false,
                    'api_updated_at' => null,
                    'api_label' => 'API not linked',
                ];
                $cpCounts = ListingInactiveParentChildCounts::cpMasterListingCountsForChannel($slug);
                $cpChild = (int) ($cpCounts['child'] ?? 0);
                $cpParent = (int) ($cpCounts['parent'] ?? 0);
                try {
                    $zeroCounts = ListingInactiveParentChildCounts::cpMasterZeroInvCountsForChannel($slug);
                    $cpZero = (int) $zeroCounts['child'];
                    $cpZeroParent = (int) $zeroCounts['parent'];
                } catch (\Throwable $e) {
                    $cpZero = 0;
                    $cpZeroParent = 0;
                }
                $detailUrl = url('/inactive-listings/channel/'.$slug);
                $rowsBySlug[$slug] = [
                    'channel' => $label,
                    'channel_slug' => $slug,
                    'image' => $logos[$slug] ?? null,
                    'cp_inactive_listings' => $cpChild,
                    'cp_inactive_parent' => $cpParent,
                    'cp_inactive_child' => $cpChild,
                    'cp_inactive_zero' => $cpZero,
                    'cp_inactive_zero_parent' => $cpZeroParent,
                    'detail_url' => $detailUrl,
                    'cp_detail_url' => $detailUrl,
                    'listings_url' => self::listingsInactiveUrlForSlug($slug),
                    'has_sku_detail' => MarketplaceListingQtyMatchService::fromMapIssuesSlug($slug) !== null,
                    'api_status' => $api['api_status'],
                    'api_connected' => $api['api_connected'],
                    'api_updated_at' => $api['api_updated_at'],
                    'api_label' => $api['api_label'],
                ];
                $done[] = $slug;
                self::persistInactiveMasterRows(array_values($rowsBySlug), $done, false);
            }
        } finally {
            MarketplacePortalInactiveCount::$localOnly = $prevLocalOnly;
        }

        $wanted = [];
        foreach (self::inactiveChannelOrder() as $slug) {
            if (self::hasInactiveSource($slug)) {
                $wanted[$slug] = true;
            }
        }
        $complete = $wanted !== [] && count(array_intersect(array_keys($wanted), $done)) === count($wanted);
        $rows = [];
        foreach (array_keys($wanted) as $slug) {
            if (isset($rowsBySlug[$slug])) {
                $rows[] = $rowsBySlug[$slug];
            }
        }
        self::persistInactiveMasterRows($rows, $done, $complete);

        return $rows;
    }

    /**
     * Channel shells for a fast first paint. No per-channel inactive recount.
     *
     * @return list<array<string, mixed>>
     */
    public static function inactiveMasterSkeletonRows(): array
    {
        $apiStatuses = [];
        try {
            $cached = Cache::get(self::API_STATUS_CACHE_KEY);
            if (is_array($cached)) {
                $apiStatuses = $cached;
            }
        } catch (\Throwable $e) {
            // ignore
        }

        $logos = self::logoMap();
        $displayNames = self::displayNameMap();
        $seen = [];
        $rows = [];

        foreach (self::inactiveChannelOrder() as $slug) {
            if (! self::hasInactiveSource($slug) || isset($seen[$slug])) {
                continue;
            }
            $seen[$slug] = true;
            $label = $displayNames[$slug] ?? self::inactiveLabel($slug);
            $api = $apiStatuses[$slug] ?? [
                'api_status' => 'red',
                'api_connected' => false,
                'api_updated_at' => null,
                'api_label' => 'API status pending',
            ];
            $detailUrl = url('/inactive-listings/channel/'.$slug);

            $rows[] = [
                'channel' => $label,
                'channel_slug' => $slug,
                'image' => $logos[$slug] ?? null,
                'cp_inactive_listings' => 0,
                'cp_inactive_parent' => 0,
                'cp_inactive_child' => 0,
                'cp_inactive_zero' => 0,
                'cp_inactive_zero_parent' => 0,
                'detail_url' => $detailUrl,
                'cp_detail_url' => $detailUrl,
                'listings_url' => self::listingsInactiveUrlForSlug($slug),
                'has_sku_detail' => MarketplaceListingQtyMatchService::fromMapIssuesSlug($slug) !== null,
                'api_status' => $api['api_status'],
                'api_connected' => $api['api_connected'],
                'api_updated_at' => $api['api_updated_at'],
                'api_label' => $api['api_label'],
            ];
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private static function inactiveChannelOrder(): array
    {
        $order = [
            'amazon', 'ebay', 'ebay2', 'ebay3', 'reverb', 'macys', 'bestbuy',
            'temu', 'temu2', 'temu3', 'shein', 'newegg', 'aliexpress',
            'pls', 'wayfair', 'faire', 'topdawg', 'tiktok', 'tiktok2',
            'doba', 'purchasingpower', 'alibaba', 'b5cb2b',
            // Marketplaces with no mapping page (listing-status table only)
            'walmart', 'shopifyb2c', 'shopifywholesale', 'neweggb2b', 'ebayvariation',
            'fbmarketplace', 'fbshop', 'instagramshop', 'mercariwoship', 'mercariwship',
            'business5core', 'autods', 'poshmark', 'spocket', 'zendrop', 'syncee',
            'offerup', 'appscenic', 'yamibuy', 'swgearexchange', 'cjdropshipping',
            'depop', 'vinted', 'dhgate', 'tiendamia',
        ];
        return array_merge($order, array_keys(self::dynamicInactiveSources()));
    }

    /**
     * @return array{computed_at?: string, complete?: bool, computed_slugs?: list<string>}
     */
    public static function inactiveMasterMeta(): array
    {
        try {
            $meta = Cache::get(self::INACTIVE_MASTER_ROWS_META_KEY);
            if (is_array($meta)) {
                return $meta;
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return [];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $computedSlugs
     */
    private static function persistInactiveMasterRows(array $rows, array $computedSlugs = [], bool $complete = true): void
    {
        try {
            Cache::put(self::INACTIVE_MASTER_ROWS_CACHE_KEY, $rows, now()->addDays(self::INACTIVE_PAGE_CACHE_TTL_DAYS));
            Cache::put(self::INACTIVE_MASTER_ROWS_META_KEY, [
                'computed_at' => now()->toIso8601String(),
                'complete' => $complete,
                'computed_slugs' => array_values(array_unique($computedSlugs)),
            ], now()->addDays(self::INACTIVE_PAGE_CACHE_TTL_DAYS));
            self::storeCpInactiveTotal((int) collect($rows)->sum('cp_inactive_child'));
            if ($complete) {
                InactiveListingsHistory::record($rows);
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    public static function cachedLinkedMismatchTotalOrZero(): int
    {
        try {
            $cached = Cache::get(self::LINKED_MISMATCH_TOTAL_CACHE_KEY);
            if ($cached !== null) {
                return (int) $cached;
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            $rows = Cache::get(self::LINKED_MISMATCH_MASTER_ROWS_CACHE_KEY);
            if (is_array($rows) && $rows !== []) {
                return (int) collect($rows)->sum('linked_mismatch_sku');
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return 0;
    }

    public static function storeLinkedMismatchTotal(int $total): void
    {
        try {
            Cache::put(self::LINKED_MISMATCH_TOTAL_CACHE_KEY, $total, now()->addMinutes(30));
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /**
     * Master rows: Marketplace Manager Linked mismatch SKU tab counts.
     *
     * @return list<array{channel: string, channel_slug: string, image: ?string, linked_mismatch_sku: int, detail_url: string, listings_url: ?string, has_sku_detail: bool, api_status: string, api_connected: bool, api_updated_at: ?string, api_label: string}>
     */
    public static function linkedMismatchMasterRows(bool $useCache = false): array
    {
        if ($useCache) {
            try {
                $cached = Cache::get(self::LINKED_MISMATCH_MASTER_ROWS_CACHE_KEY);
                if (is_array($cached) && $cached !== []) {
                    return $cached;
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        $mismatchCounts = self::collectListingsLinkedMismatchCounts();
        $apiStatuses = self::collectApiStatuses();
        $logos = self::logoMap();
        $displayNames = self::displayNameMap();
        $seen = [];
        $rows = [];
        $order = [
            'amazon', 'ebay', 'ebay2', 'ebay3', 'reverb', 'macys', 'bestbuy',
            'temu', 'temu2', 'temu3', 'shein', 'newegg', 'aliexpress',
            'pls', 'wayfair', 'faire', 'topdawg', 'tiktok', 'tiktok2',
            'doba', 'purchasingpower', 'alibaba', 'b5cb2b',
        ];

        foreach ($order as $slug) {
            if (! isset(self::$sources[$slug]) || isset($seen[$slug])) {
                continue;
            }
            $seen[$slug] = true;
            $label = $displayNames[$slug] ?? self::$sources[$slug]['label'];
            $api = $apiStatuses[$slug] ?? [
                'api_status' => 'red',
                'api_connected' => false,
                'api_updated_at' => null,
                'api_label' => 'API not linked',
            ];

            $rows[] = [
                'channel' => $label,
                'channel_slug' => $slug,
                'image' => $logos[$slug] ?? null,
                'linked_mismatch_sku' => (int) ($mismatchCounts[$slug] ?? 0),
                'detail_url' => url('/linked-mismatch-sku/channel/'.$slug),
                'listings_url' => self::listingsLinkedMismatchUrlForSlug($slug),
                'has_sku_detail' => MarketplaceListingQtyMatchService::fromMapIssuesSlug($slug) !== null,
                'api_status' => $api['api_status'],
                'api_connected' => $api['api_connected'],
                'api_updated_at' => $api['api_updated_at'],
                'api_label' => $api['api_label'],
            ];
        }

        try {
            Cache::put(self::LINKED_MISMATCH_MASTER_ROWS_CACHE_KEY, $rows, now()->addMinutes(10));
            self::storeLinkedMismatchTotal((int) collect($rows)->sum('linked_mismatch_sku'));
        } catch (\Throwable $e) {
            // ignore
        }

        return $rows;
    }

    /**
     * Green = API credentials present and listing data updated today.
     * Yellow = API linked but last update is not today.
     * Red = API not linked.
     *
     * @return array<string, array{api_status: string, api_connected: bool, api_updated_at: ?string, api_label: string}>
     */
    public static function collectApiStatuses(): array
    {
        try {
            $cached = Cache::get(self::API_STATUS_CACHE_KEY);
            if (is_array($cached) && $cached !== []) {
                return $cached;
            }
        } catch (\Throwable $e) {
            // ignore
        }

        $config = app(MarketplaceApiConfigService::class);
        $tz = 'Asia/Kolkata';
        $freshAfter = Carbon::now($tz)->subHours(26);
        $out = [];

        foreach (array_merge(array_keys(self::$sources), array_keys(self::$inactiveOnlySources), array_keys(self::dynamicInactiveSources())) as $slug) {
            if (in_array($slug, ['ebaytwo', 'ebaythree', 'bestbuyusa', 'neweggb2c', 'tiktokshop', 'tiktokshop2', 'business5coreb2b'], true)) {
                continue;
            }

            $linked = false;
            $linkNote = '';
            if ($slug === 'pls') {
                try {
                    $ping = app(ShopifyPlsTokenService::class)->pingShopCached();
                    $linked = (bool) ($ping['connected'] ?? false);
                    $linkNote = trim((string) ($ping['message'] ?? ''));
                } catch (\Throwable $e) {
                    $linked = $config->isConfigured('pls');
                    $linkNote = 'PLS API check failed';
                }
            } else {
                $linked = $config->isConfigured($slug);
            }

            $last = self::latestListingTimestamp($slug);
            $lastLabel = $last?->timezone($tz)->format('Y-m-d H:i');
            $updatedToday = $last !== null && $last->gte($freshAfter);

            if (! $linked) {
                $out[$slug] = [
                    'api_status' => 'red',
                    'api_connected' => false,
                    'api_updated_at' => $lastLabel,
                    'api_label' => $linkNote !== '' ? $linkNote : 'API not linked',
                ];
                continue;
            }

            if ($updatedToday) {
                $out[$slug] = [
                    'api_status' => 'green',
                    'api_connected' => true,
                    'api_updated_at' => $lastLabel,
                    'api_label' => trim(($linkNote !== '' ? $linkNote.' · ' : 'API linked · ').'updated within 24h ('.$lastLabel.' IST)'),
                ];
                continue;
            }

            $stale = $lastLabel !== null
                ? 'last update '.$lastLabel.' IST (older than 24h)'
                : 'no daily inventory sync found';
            $out[$slug] = [
                'api_status' => 'yellow',
                'api_connected' => true,
                'api_updated_at' => $lastLabel,
                'api_label' => trim(($linkNote !== '' ? $linkNote.' · ' : 'API linked · ').$stale),
            ];
        }

        try {
            Cache::put(self::API_STATUS_CACHE_KEY, $out, now()->addMinutes(10));
        } catch (\Throwable $e) {
            // ignore
        }

        return $out;
    }

    private static function latestListingTimestamp(string $slug): ?Carbon
    {
        $latest = null;

        foreach (self::listingFreshnessTables($slug) as $table) {
            $ts = self::maxTableTimestamp($table);
            if ($ts !== null && ($latest === null || $ts->gt($latest))) {
                $latest = $ts;
            }
        }

        $cronAt = self::latestCronTimestamp($slug);
        if ($cronAt !== null && ($latest === null || $cronAt->gt($latest))) {
            $latest = $cronAt;
        }

        return $latest;
    }

    /**
     * Tables the daily inventory / link-map jobs actually write (not ads metric sheets).
     *
     * @return list<string>
     */
    private static function listingFreshnessTables(string $slug): array
    {
        return match ($slug) {
            'ebay' => ['ebay_metrics'],
            'ebay2' => ['ebay_2_metrics'],
            'ebay3' => ['ebay_3_metrics'],
            'amazon' => ['amazon_listing_statuses'],
            'reverb' => ['reverb_metric', 'reverb_pricing_prices'],
            'macys' => ['macy_products', 'macys_price_data'],
            'bestbuy' => ['bestbuy_usa_products', 'bestbuy_usa_listing_statuses'],
            'temu' => ['temu_metrics'],
            'temu2' => ['temu2_metrics', 'temu2_listing_statuses'],
            'temu3' => ['temu3_metrics', 'temu3_listing_statuses'],
            'shein' => ['shein_metric', 'shein_pricing_prices', 'shein_listing_statuses'],
            'newegg' => ['newegg_metric', 'newegg_pricing_prices'],
            'aliexpress' => ['aliexpress_metric', 'aliexpress_pricing_prices', 'aliexpress_listing_statuses'],
            'alibaba' => ['alibaba_metrics'],
            'pls' => ['pls_products', 'pls_listing_statuses', 'shopify_catalog_variants'],
            'wayfair' => ['wayfair_pricing_prices'],
            'faire' => ['faire_metric', 'faire_listing_statuses'],
            'topdawg' => ['topdawg_products'],
            'tiktok' => ['tiktok_products', 'tiktok_shop_listing_statuses'],
            'tiktok2' => ['tiktok_products_two', 'tiktok_two_shop_listing_statuses'],
            'b5cb2b' => ['b5c_b2b_products'],
            default => self::registryStatusTables($slug),
        };
    }

    /**
     * Listing-status table of a registry channel (used for the freshness of inactive-only marketplaces).
     *
     * @return list<string>
     */
    private static function registryStatusTables(string $slug): array
    {
        if (! isset(self::$inactiveOnlySources[$slug])) {
            return [];
        }
        try {
            $cls = ChannelListingRegistry::get($slug)['status'] ?? null;
            if (is_string($cls) && class_exists($cls)) {
                return [(new $cls)->getTable()];
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private static function cronJobNames(string $slug): array
    {
        $key = match ($slug) {
            'ebay' => 'ebay1',
            'macys' => 'macy',
            default => $slug,
        };

        return [
            $key.'-sync-inventory',
            $key.'-sync-mismatch-inventory',
            $key.'-sync-link-map',
        ];
    }

    private static function maxTableTimestamp(string $table): ?Carbon
    {
        try {
            if (! Schema::hasTable($table)) {
                return null;
            }
            $latest = null;
            foreach (['updated_at', 'last_synced_at', 'last_sync_at'] as $col) {
                if (! Schema::hasColumn($table, $col)) {
                    continue;
                }
                $raw = DB::table($table)->max($col);
                if ($raw === null || $raw === '') {
                    continue;
                }
                $ts = Carbon::parse((string) $raw);
                if ($latest === null || $ts->gt($latest)) {
                    $latest = $ts;
                }
            }

            return $latest;
        } catch (\Throwable $e) {
            Log::warning('MappingChannelCounts API timestamp failed for '.$table.': '.$e->getMessage());

            return null;
        }
    }

    private static function latestCronTimestamp(string $slug): ?Carbon
    {
        try {
            if (! Schema::hasTable('cron_execution_logs')) {
                return null;
            }
            $names = self::cronJobNames($slug);
            $q = DB::table('cron_execution_logs')
                ->where(function ($q) use ($names) {
                    $q->whereIn('job_name', $names);
                    if (Schema::hasColumn('cron_execution_logs', 'command')) {
                        $q->orWhereIn('command', $names);
                    }
                });
            if (Schema::hasColumn('cron_execution_logs', 'status')) {
                $q->whereIn('status', ['success', 'recovered', 'partial_success', 'running']);
            }
            $raw = null;
            if (Schema::hasColumn('cron_execution_logs', 'finished_at')) {
                $raw = (clone $q)->max('finished_at');
            }
            if (($raw === null || $raw === '') && Schema::hasColumn('cron_execution_logs', 'started_at')) {
                $raw = (clone $q)->max('started_at');
            }
            if ($raw === null || $raw === '') {
                return null;
            }

            return Carbon::parse((string) $raw);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Marketplace Manager listings (Active SKU Mismatch) for a /map-issues slug.
     */
    public static function listingsUrlForSlug(string $slug): ?string
    {
        $mm = MarketplaceListingQtyMatchService::fromMapIssuesSlug($slug);
        if ($mm === null) {
            return null;
        }

        try {
            return url('/marketplace/'.$mm.'/products?link=mismatch');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Marketplace Manager listings (Linked mismatch SKU) for a /linked-mismatch-sku slug.
     */
    public static function listingsLinkedMismatchUrlForSlug(string $slug): ?string
    {
        $mm = MarketplaceListingQtyMatchService::fromMapIssuesSlug($slug);
        if ($mm === null) {
            return null;
        }

        try {
            return url('/marketplace/'.$mm.'/products?link=linked_mismatch');
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function listingsInactiveUrlForSlug(string $slug): ?string
    {
        $mm = MarketplaceListingQtyMatchService::fromMapIssuesSlug($slug);
        if ($mm === null) {
            return null;
        }

        try {
            return url('/marketplace/'.$mm.'/products?link=matched_inactive');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Inactive SKU tab count from Marketplace Manager listings.
     *
     * @return array<string, int>
     */
    public static function collectListingsInactiveCounts(): array
    {
        $counts = [];
        $seenMm = [];
        $priority = ['macy' => 0, 'bestbuy' => 1, 'topdawg' => 2];
        $entries = [];

        foreach (self::$sources as $slug => $meta) {
            $mm = MarketplaceListingQtyMatchService::fromMapIssuesSlug($slug);
            if ($mm === null) {
                continue;
            }
            $entries[] = [
                'slug' => $slug,
                'mm' => $mm,
                'ord' => $priority[$mm] ?? 50,
            ];
        }
        usort($entries, static fn ($a, $b) => $a['ord'] <=> $b['ord']);

        foreach ($entries as $entry) {
            $slug = $entry['slug'];
            $mm = $entry['mm'];
            try {
                if (! array_key_exists($mm, $seenMm)) {
                    $seenMm[$mm] = MarketplacePortalInactiveCount::count($mm);
                }
                $counts[$slug] = (int) $seenMm[$mm];
            } catch (\Throwable $e) {
                Log::warning("MappingChannelCounts {$slug} inactive listings failed: ".$e->getMessage());
                $counts[$slug] = (int) ($seenMm[$mm] ?? 0);
            }
        }

        return $counts;
    }

    /**
     * Active SKU Mismatch from Marketplace Manager listings
     * (/marketplace/{channel}/products — same pages as the Link column).
     *
     * @return array<string, int>
     */
    public static function collectListingsMismatchCounts(): array
    {
        $counts = [];
        $match = app(MarketplaceListingQtyMatchService::class);
        $seenMm = [];

        foreach (self::$sources as $slug => $meta) {
            if (self::isNotCounted($slug)) {
                $counts[$slug] = 0;
                continue;
            }
            $mm = MarketplaceListingQtyMatchService::fromMapIssuesSlug($slug);
            if ($mm === null) {
                continue;
            }
            try {
                if (! array_key_exists($mm, $seenMm)) {
                    $seenMm[$mm] = $match->activeMismatchCount($mm, false);
                }
                $counts[$slug] = (int) $seenMm[$mm];
            } catch (\Throwable $e) {
                Log::warning("MappingChannelCounts {$slug} listings mismatch failed: ".$e->getMessage());
                $counts[$slug] = (int) ($seenMm[$mm] ?? 0);
            }
        }

        return $counts;
    }

    /**
     * Linked mismatch SKU tab counts from Marketplace Manager listings.
     *
     * @return array<string, int>
     */
    public static function collectListingsLinkedMismatchCounts(): array
    {
        $counts = [];
        $match = app(MarketplaceListingQtyMatchService::class);
        $seenMm = [];

        foreach (self::$sources as $slug => $meta) {
            if (self::isNotCounted($slug)) {
                $counts[$slug] = 0;
                continue;
            }
            $mm = MarketplaceListingQtyMatchService::fromMapIssuesSlug($slug);
            if ($mm === null) {
                continue;
            }
            try {
                if (! array_key_exists($mm, $seenMm)) {
                    $seenMm[$mm] = $match->linkedMismatchCount($mm);
                }
                $counts[$slug] = (int) $seenMm[$mm];
            } catch (\Throwable $e) {
                Log::warning("MappingChannelCounts {$slug} linked mismatch failed: ".$e->getMessage());
                $counts[$slug] = (int) ($seenMm[$mm] ?? 0);
            }
        }

        return $counts;
    }

    /**
     * @return array<string, string>
     */
    private static function logoMap(): array
    {
        $map = [];
        if (! Schema::hasTable('channel_master') || ! Schema::hasColumn('channel_master', 'logo')) {
            return $map;
        }

        ChannelMaster::query()
            ->whereNotNull('channel')
            ->where('channel', '!=', '')
            ->get(['channel', 'logo'])
            ->each(function ($row) use (&$map) {
                $key = self::normalize((string) $row->channel);
                if ($key !== '' && ! empty($row->logo) && empty($map[$key])) {
                    $map[$key] = (string) $row->logo;
                }
            });

        if (! empty($map['business5coreb2b']) && empty($map['b5cb2b'])) {
            $map['b5cb2b'] = $map['business5coreb2b'];
        }

        return $map;
    }

    /**
     * Prefer Active Channel display names when they match a mapping slug.
     *
     * @return array<string, string>
     */
    private static function displayNameMap(): array
    {
        $map = [];
        if (! Schema::hasTable('channel_master')) {
            return $map;
        }

        $q = ChannelMaster::query()
            ->whereNotNull('channel')
            ->where('channel', '!=', '');
        if (Schema::hasColumn('channel_master', 'status')) {
            $q->whereRaw('LOWER(TRIM(status)) = ?', ['active']);
        }

        $q->get(['channel'])->each(function ($row) use (&$map) {
            $key = self::normalize((string) $row->channel);
            if ($key !== '' && self::hasInactiveSource($key) && empty($map[$key])) {
                $map[$key] = (string) $row->channel;
            }
        });

        if (! empty($map['business5coreb2b']) && empty($map['b5cb2b'])) {
            $map['b5cb2b'] = $map['business5coreb2b'];
        }

        return $map;
    }
}
