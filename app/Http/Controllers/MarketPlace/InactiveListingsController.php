<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Models\ChannelMaster;
use App\Jobs\RebuildInactiveListingsPageJob;
use App\Jobs\RefreshInactiveListingsJob;
use App\Support\Marketplace\InactiveListingsHistory;
use App\Support\Marketplace\ListingInactiveParentChildCounts;
use App\Support\Marketplace\MappingChannelCounts;
use App\Services\MarketplaceManager\InactiveListingsSyncService;
use App\Services\MarketplaceManager\MarketplaceInactiveSnapshot;
use App\Services\MarketplaceManager\MarketplaceListingQtyMatchService;
use App\Services\MarketplaceManager\MarketplaceLiveInventoryRules;
use App\Services\MarketplaceManager\MarketplacePortalInactiveCount;
use App\Services\ShopifyPlsTokenService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Inactive Listings master + per-channel SKU pages.
 * Same Inactive SKU rows as Marketplace Manager listings.
 */
class InactiveListingsController extends Controller
{
    public function index()
    {
        return view('market-places.Inactive_listings');
    }

    public function masterData(Request $request)
    {
        try {
            $fresh = $request->boolean('fresh');
            $cached = MappingChannelCounts::cachedInactiveMasterRows();
            $childSum = (int) collect($cached)->sum(fn ($row) => (int) ($row['cp_inactive_child'] ?? 0));
            $meta = MappingChannelCounts::inactiveMasterMeta();
            $complete = (bool) ($meta['complete'] ?? false) && $childSum > 0;
            $partial = $cached === [] || ! $complete;

            // Rows saved before the 0-inventory count existed: recount every channel once.
            $missingZero = $cached !== [] && collect($cached)->contains(fn ($row) => ! array_key_exists('cp_inactive_zero_parent', $row));

            // Marketplaces added to the page after the rows were saved: build the missing ones.
            $missingChannel = $cached !== [] && MappingChannelCounts::inactiveMasterRowsMissingChannels($cached);

            if ($fresh || $partial || $missingZero || $missingChannel || ! MappingChannelCounts::inactiveMasterRowsAreFresh()) {
                try {
                    @set_time_limit(25);
                    $cached = MappingChannelCounts::inactiveMasterRows(false, 12, ! $fresh);
                    $childSum = (int) collect($cached)->sum(fn ($row) => (int) ($row['cp_inactive_child'] ?? 0));
                    $meta = MappingChannelCounts::inactiveMasterMeta();
                    $complete = (bool) ($meta['complete'] ?? false) && $childSum > 0;
                    $partial = $cached === [] || ! $complete;
                } catch (\Throwable $e) {
                    Log::warning('Inactive Listings inline rebuild failed: '.$e->getMessage());
                }
                $this->dispatchPageRebuild();
            }

            $data = collect($cached !== [] ? $cached : MappingChannelCounts::inactiveMasterSkeletonRows())->values();
            // Mode, Type, Variation/Single, Data Source, SKU, Listed and Seller Portal, as on /missing-listing.
            $data = collect(app(MissingListingController::class)->addChannelColumnsTo($data->all()))->values();

            $cpTotal = (int) $data->sum(fn ($row) => (int) ($row['cp_inactive_child'] ?? 0));
            if (! $partial) {
                MappingChannelCounts::storeCpInactiveTotal($cpTotal);
            }

            $syncStatus = InactiveListingsSyncService::status();

            return response()->json([
                'success' => true,
                'data' => $data,
                'count' => $data->count(),
                'total_cp_inactive' => $cpTotal,
                'total_cp_inactive_child' => $cpTotal,
                'total_cp_inactive_parent' => (int) $data->sum(fn ($row) => (int) ($row['cp_inactive_parent'] ?? 0)),
                'last_sync' => $syncStatus['finished_at'] ?? $syncStatus['started_at'] ?? null,
                'sync_status' => $syncStatus['status'] ?? 'idle',
                'sync_message' => $syncStatus['message'] ?? '',
                'partial' => $partial,
            ]);
        } catch (\Throwable $e) {
            Log::error('Inactive Listings masterData failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Daily history of the inactive counts (channel = "all" for the page total, or a channel slug).
     */
    public function history(Request $request)
    {
        $channel = strtolower(trim((string) $request->query('channel', 'all')));
        if ($channel === '' || ! preg_match('/^[a-z0-9_\-]{1,100}$/', $channel)) {
            $channel = 'all';
        }
        $metric = (string) $request->query('metric', 'child') === 'parent' ? 'parent' : 'child';
        $days = (int) $request->query('days', 30);
        $days = $days <= 0 ? 0 : min($days, 3650);

        try {
            // Make sure today's point exists even if nobody rebuilt the page yet today.
            $meta = MappingChannelCounts::inactiveMasterMeta();
            if (! empty($meta['complete'])) {
                InactiveListingsHistory::record(MappingChannelCounts::cachedInactiveMasterRows());
            }
        } catch (\Throwable $e) {
            Log::warning('Inactive Listings history snapshot skipped: '.$e->getMessage());
        }

        return response()->json(['success' => true] + InactiveListingsHistory::series($channel, $metric, $days));
    }

    private function dispatchPageRebuild(): void
    {
        if (app()->runningInConsole()) {
            return;
        }

        try {
            if (config('queue.default') !== 'sync') {
                RebuildInactiveListingsPageJob::dispatch();

                return;
            }

            $php = PHP_BINARY;
            $artisan = base_path('artisan');
            if ($php === '' || ! is_file($artisan)) {
                return;
            }
            if (PHP_OS_FAMILY === 'Windows') {
                pclose(popen('start /B "" '.escapeshellarg($php).' '.escapeshellarg($artisan).' inactive-listings:warm-page', 'r'));
            } else {
                exec(escapeshellarg($php).' '.escapeshellarg($artisan).' inactive-listings:warm-page > /dev/null 2>&1 &');
            }
        } catch (\Throwable $e) {
            Log::warning('Inactive Listings page rebuild dispatch skipped: '.$e->getMessage());
        }
    }

    public function channel(Request $request, string $channel)
    {
        $resolved = $this->resolveChannel($channel);
        if ($resolved === null) {
            abort(404, 'Channel not found');
        }

        $slug = $resolved['slug'];
        $cpOnly = true;
        $hasSkuDetail = true;
        $channelInvLabel = match (true) {
            in_array($slug, ['tiktok', 'tiktokshop'], true) => 'TikTok 1 inv',
            in_array($slug, ['tiktok2', 'tiktokshop2'], true) => 'TikTok 2 inv',
            $slug === 'temu' => 'Temu Inv',
            $slug === 'temu2' => 'Temu 2 Inv',
            $slug === 'temu3' => 'Temu 3 Inv',
            $slug === 'shein' => 'Shein Inv',
            $slug === 'pls' => 'PLS Inv',
            default => 'Channel Inv',
        };

        $plsApi = null;
        if ($slug === 'pls') {
            try {
                $plsApi = app(ShopifyPlsTokenService::class)->pingShopCached();
            } catch (\Throwable $e) {
                $plsApi = ['connected' => false, 'message' => 'PLS API check failed'];
            }
        }

        return view('market-places.Inactive_listings_channel', [
            'channelSlug' => $slug,
            'channelName' => $resolved['name'],
            'hasSkuDetail' => $hasSkuDetail,
            'channelInvLabel' => $channelInvLabel,
            'listingsUrl' => MappingChannelCounts::listingsInactiveUrlForSlug($slug),
            'plsApi' => $plsApi,
            'cpOnly' => $cpOnly,
        ]);
    }

    public function channelData(Request $request, string $channel)
    {
        try {
            $resolved = $this->resolveChannel($channel);
            if ($resolved === null) {
                return response()->json(['success' => false, 'message' => 'Channel not found'], 404);
            }

            $slug = $resolved['slug'];
            $cpOnly = true;
            if ($request->boolean('fresh')) {
                MarketplacePortalInactiveCount::resetMemos();
                ListingInactiveParentChildCounts::resetMemos();
            }
            // Amazon: the master counts are built from the stored listings report only. Asking Seller
            // Central live for every SKU here made the list slow (never finished loading) and drop
            // SKUs, so the list no longer matched the count. Use the same stored data as the count.
            $zeroInv = $request->query('inv') === 'zero';
            $prevLocalOnly = MarketplacePortalInactiveCount::$localOnly;
            if ($slug === 'amazon' || $zeroInv) {
                MarketplacePortalInactiveCount::$localOnly = true;
            }
            try {
                $rows = $zeroInv
                    ? ListingInactiveParentChildCounts::cpMasterZeroInvRowsForChannel($slug)
                    : ListingInactiveParentChildCounts::cpMasterListingRowsForChannel($slug);
            } finally {
                MarketplacePortalInactiveCount::$localOnly = $prevLocalOnly;
            }

            $mmKey = (string) (MarketplaceListingQtyMatchService::fromMapIssuesSlug($slug) ?? '');

            $data = collect($rows)
                ->map(function (array $row) use ($resolved, $mmKey) {
                    $sku = (string) ($row['sku'] ?? '');
                    // What the marketplace itself reported (Amazon compliance error text, Temu status text).
                    $reason = $mmKey !== '' ? MarketplaceInactiveSnapshot::reasonFor($mmKey, $sku) : null;
                    if ($reason !== null && $reason !== '') {
                        $row['reason'] = $reason;
                        if ($mmKey === 'amazon') {
                            $row['status'] = 'Compliance error';
                        }
                    }
                    $kind = (string) ($row['kind'] ?? (MarketplaceLiveInventoryRules::isParentPlaceholderSku($sku) ? 'parent' : 'child'));

                    return $row + [
                        'channel' => $resolved['name'],
                        'kind' => $kind,
                        'parent' => (string) ($row['parent'] ?? ''),
                    ];
                })
                ->values();

            $childCount = $data->filter(fn (array $row) => ($row['kind'] ?? '') === 'child')->count();

            $payload = [
                'success' => true,
                'data' => $data,
                'count' => $data->count(),
                'child_count' => $childCount,
                'parent_count' => $data->count() - $childCount,
                'channel' => $resolved['name'],
                'source' => 'cp',
            ];

            if ($slug === 'pls') {
                $plsApi = ['connected' => false, 'message' => 'PLS API check failed'];
                try {
                    $plsApi = app(ShopifyPlsTokenService::class)->pingShopCached();
                } catch (\Throwable $e) {
                    // keep default
                }
                $payload['api_connected'] = (bool) ($plsApi['connected'] ?? false);
                $payload['api_label'] = (string) ($plsApi['message'] ?? '');
            }

            return response()->json($payload);
        } catch (\Throwable $e) {
            Log::error('Inactive Listings channelData failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * @return array{slug: string, name: string}|null
     */
    private function resolveChannel(string $raw): ?array
    {
        $slug = MappingChannelCounts::normalize($raw);
        if ($slug === '' || ! MappingChannelCounts::hasInactiveSource($slug)) {
            return null;
        }

        $name = $this->channelDisplayName($slug)
            ?? MappingChannelCounts::inactiveLabel($slug)
            ?? (MarketplaceListingQtyMatchService::fromMapIssuesSlug($slug) ? $slug : null);
        if ($name === null) {
            return null;
        }

        return ['slug' => $slug, 'name' => $name];
    }

    public function sync(InactiveListingsSyncService $sync)
    {
        if ($sync->isRunning()) {
            return response()->json([
                'success' => true,
                'started' => false,
                'status' => InactiveListingsSyncService::status(),
                'message' => 'A sync is already running.',
            ]);
        }

        InactiveListingsSyncService::markRunning();
        if (config('queue.default') === 'sync') {
            RefreshInactiveListingsJob::dispatch()->afterResponse();
        } else {
            RefreshInactiveListingsJob::dispatch();
        }

        return response()->json([
            'success' => true,
            'started' => true,
            'status' => InactiveListingsSyncService::status(),
            'message' => 'Sync started. This page will reload when it finishes.',
        ]);
    }

    public function syncStatus()
    {
        return response()->json([
            'success' => true,
            'status' => InactiveListingsSyncService::status(),
        ]);
    }

    private function channelDisplayName(string $slug): ?string
    {
        $fallback = match ($slug) {
            'ebay', 'ebay1', 'ebayone' => 'eBay',
            'ebay2', 'ebaytwo' => 'eBay 2',
            'ebay3', 'ebaythree' => 'eBay 3',
            'amazon' => 'Amazon',
            'reverb' => 'Reverb',
            'macys', 'macy' => 'Macys',
            'bestbuy', 'bestbuyusa' => 'BestBuy USA',
            'temu' => 'Temu',
            'temu2' => 'Temu 2',
            'temu3' => 'Temu 3',
            'shein' => 'Shein',
            'newegg', 'neweggb2c' => 'Newegg',
            'aliexpress' => 'Aliexpress',
            'pls' => 'PLS',
            'wayfair' => 'Wayfair',
            'faire' => 'Faire',
            'topdawg' => 'TopDawg',
            'tiktok', 'tiktokshop' => 'TikTok Shop',
            'tiktok2', 'tiktokshop2' => 'TikTok 2',
            default => null,
        };

        if (! Schema::hasTable('channel_master')) {
            return $fallback;
        }

        $masters = ChannelMaster::query()
            ->whereNotNull('channel')
            ->where('channel', '!=', '')
            ->get(['channel', 'status']);

        $fromMaster = null;
        foreach ($masters as $master) {
            if (MappingChannelCounts::normalize((string) $master->channel) !== $slug) {
                continue;
            }
            $name = (string) $master->channel;
            if (strtolower(trim((string) ($master->status ?? ''))) === 'active') {
                return $name;
            }
            $fromMaster = $fromMaster ?? $name;
        }

        return $fromMaster ?? $fallback;
    }
}
