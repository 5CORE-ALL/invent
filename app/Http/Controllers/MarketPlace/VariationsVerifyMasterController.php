<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Models\ChannelMaster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Variations Verify Masters — Tabulator of active channels from channel_master
 * (same source as /all-marketplace-master Active Channels Master).
 *
 * Columns:
 *   - Channel Image (channel_master.logo)
 *   - Channels      (channel_master.channel)
 *   - REQ / N-REQ   (channel_master.nr; default REQ)
 *   - Mismatch      (mismatch_count from each channel's Listing Variation Verify page)
 *   - Parents, Required / Listed / Missing / Extra SKUs, Listings, Last pulled (each channel's own Listing Variation Verify data)
 *
 * Every marketplace that has a Listing Variation Verify page is listed, also when it is not an active channel in Channel Master.
 */
class VariationsVerifyMasterController extends Controller
{
    public const TOTAL_MISMATCH_CACHE_KEY = 'variations_verify_masters.total_mismatch';

    public function index()
    {
        return view('market-places.variations_verify_masters');
    }

    /**
     * Sidebar / page badge — sum of all channel LVV mismatch counts.
     * Populated when /variations-verify-masters/data runs (cached).
     */
    public static function totalMismatchCountForSidebar(): int
    {
        try {
            $cached = Cache::get(self::TOTAL_MISMATCH_CACHE_KEY);
            if ($cached !== null) {
                return (int) $cached;
            }
        } catch (\Throwable $e) {
            // File cache dirs may be missing mid-request after optimize:clear.
        }

        return 0;
    }

    public function data(Request $request)
    {
        try {
            if (! Schema::hasTable('channel_master')) {
                return response()->json([
                    'success' => true,
                    'data' => [],
                    'count' => 0,
                    'req_count' => 0,
                    'nreq_count' => 0,
                    'total_mismatch' => 0,
                ]);
            }

            $hasLogo = Schema::hasColumn('channel_master', 'logo');
            $hasSellerLink = Schema::hasColumn('channel_master', 'seller_link');
            $hasAlias = Schema::hasColumn('channel_master', 'alias');
            $hasNr = Schema::hasColumn('channel_master', 'nr');

            $columns = ['id', 'channel', 'status'];
            if ($hasLogo) {
                $columns[] = 'logo';
            }
            if ($hasSellerLink) {
                $columns[] = 'seller_link';
            }
            if ($hasAlias) {
                $columns[] = 'alias';
            }
            if ($hasNr) {
                $columns[] = 'nr';
            }

            $rows = ChannelMaster::query()
                ->whereRaw('LOWER(TRIM(status)) = ?', ['active'])
                ->whereNotNull('channel')
                ->where('channel', '!=', '')
                ->orderBy('channel')
                ->get($columns);

            $verifyByKey = $this->listingVariationVerifyMap();
            $mismatchByRoute = [];
            $seenRoutes = [];
            $statsPending = false;
            $totalMismatch = 0;
            $reqCount = 0;
            $nreqCount = 0;

            $data = $rows->map(function ($row) use (
                $hasLogo,
                $hasSellerLink,
                $hasAlias,
                $hasNr,
                $verifyByKey,
                &$mismatchByRoute,
                &$seenRoutes,
                &$statsPending,
                &$totalMismatch,
                &$reqCount,
                &$nreqCount
            ) {
                $channel = trim((string) $row->channel);
                $key = $this->normalizeChannelKey($channel);
                $mapped = $verifyByKey[$key] ?? null;
                $routeName = $mapped['route'] ?? null;
                $controllerClass = $mapped['controller'] ?? null;

                $verifyUrl = ($routeName && Route::has($routeName))
                    ? route($routeName)
                    : null;

                $mismatch = null;
                $stats = [];
                if ($routeName && $controllerClass) {
                    if (! array_key_exists($routeName, $mismatchByRoute)) {
                        $mismatchByRoute[$routeName] = $this->cachedStats($routeName);
                    }
                    $stats = $mismatchByRoute[$routeName] ?? [];
                    $statsPending = $statsPending || $mismatchByRoute[$routeName] === null;
                    $mismatch = $stats['mismatch_count'] ?? null;
                    if (is_int($mismatch)) {
                        $totalMismatch += $mismatch;
                    }
                    $seenRoutes[$routeName] = true;
                }

                $nrReq = $hasNr
                    ? $this->nrFlagToLabel($row->nr ?? null)
                    : 'REQ';
                if ($nrReq === 'N-REQ') {
                    $nreqCount++;
                } else {
                    $reqCount++;
                }

                return [
                    'id' => $row->id,
                    'image' => $hasLogo ? ($row->logo ?? null) : null,
                    'channel' => $channel,
                    'alias' => $hasAlias ? ($row->alias ?? null) : null,
                    'seller_link' => $hasSellerLink ? ($row->seller_link ?? null) : null,
                    'verify_url' => $verifyUrl,
                    'nr_req' => $nrReq,
                    'mismatch_count' => $mismatch,
                    'route' => $routeName,
                    'stats_pending' => $routeName !== null && ($mismatchByRoute[$routeName] ?? null) === null,
                ] + $this->statColumns($stats ?: []);
            })->values()->all();

            // Marketplaces that have a Listing Variation Verify page but no active row in Channel Master.
            foreach ($this->listingVariationVerifyPages() as $routeName => $page) {
                if (isset($seenRoutes[$routeName])) {
                    continue;
                }
                $stats = $this->cachedStats($routeName);
                $statsPending = $statsPending || $stats === null;
                $stats = $stats ?? [];
                $mismatch = $stats['mismatch_count'] ?? null;
                if (is_int($mismatch)) {
                    $totalMismatch += $mismatch;
                }
                $reqCount++;
                $data[] = [
                    'id' => null,
                    'image' => null,
                    'channel' => $page['label'],
                    'alias' => null,
                    'seller_link' => null,
                    'verify_url' => Route::has($routeName) ? route($routeName) : null,
                    'nr_req' => 'REQ',
                    'mismatch_count' => $mismatch,
                    'not_in_master' => true,
                    'route' => $routeName,
                    'stats_pending' => ! $stats,
                ] + $this->statColumns($stats);
            }
            $data = collect($data)->sortBy(fn ($r) => strtolower((string) $r['channel']))->values();

            // The figures of each marketplace are filled in one by one by stats() so this list opens at once.
            // The sidebar total / daily snapshot are only written once every marketplace's figures are known.
            if (! $statsPending) {
                $this->persistTotals((int) $totalMismatch);
            }

            return response()->json([
                'success' => true,
                'data' => $data,
                'count' => $data->count(),
                'req_count' => $reqCount,
                'nreq_count' => $nreqCount,
                'total_mismatch' => $totalMismatch,
            ]);
        } catch (\Throwable $e) {
            Log::error('Variations Verify Masters data failed: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Toggle REQ / N-REQ for a channel (stored on channel_master.nr).
     * nr = 0/null → REQ (green), nr = 1 → N-REQ (red).
     */
    public function updateNrReq(Request $request)
    {
        $request->validate([
            'id' => 'required|integer|exists:channel_master,id',
            'nr_req' => 'required|string|in:REQ,N-REQ',
        ]);

        if (! Schema::hasColumn('channel_master', 'nr')) {
            return response()->json([
                'success' => false,
                'message' => 'channel_master.nr column is not available.',
            ], 500);
        }

        try {
            $channel = ChannelMaster::find($request->integer('id'));
            if (! $channel) {
                return response()->json(['success' => false, 'message' => 'Channel not found.'], 404);
            }

            $nrReq = strtoupper(trim((string) $request->input('nr_req')));
            $channel->nr = $nrReq === 'N-REQ' ? 1 : 0;
            $channel->save();

            return response()->json([
                'success' => true,
                'message' => 'REQ / N-REQ updated.',
                'data' => [
                    'id' => $channel->id,
                    'nr_req' => $nrReq === 'N-REQ' ? 'N-REQ' : 'REQ',
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Variations Verify Masters updateNrReq failed: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * channel_master.nr boolean/flag → REQ / N-REQ label (default REQ).
     */
    private function nrFlagToLabel(mixed $nr): string
    {
        if ($nr === null || $nr === '' || $nr === false || $nr === 0 || $nr === '0') {
            return 'REQ';
        }

        return 'N-REQ';
    }

    /**
     * One marketplace's own Listing Variation Verify figures (computed once, then cached 5 minutes).
     */
    public function stats(Request $request)
    {
        $routeName = (string) $request->query('route', '');
        $page = $this->listingVariationVerifyPages()[$routeName] ?? null;
        if (! $page) {
            return response()->json(['success' => false, 'message' => 'Unknown marketplace.'], 404);
        }

        @set_time_limit(0);
        $stats = $this->fetchStats($routeName, $page['controller']);

        // Once every marketplace is known, refresh the sidebar total and the daily snapshot.
        $total = 0;
        $complete = true;
        foreach (array_keys($this->listingVariationVerifyPages()) as $r) {
            $s = $this->cachedStats($r);
            if ($s === null) {
                $complete = false;
                break;
            }
            $total += (int) ($s['mismatch_count'] ?? 0);
        }
        if ($complete) {
            $this->persistTotals($total);
        }

        return response()->json([
            'success' => $stats !== null,
            'route' => $routeName,
            'stats' => $stats ? ($this->statColumns($stats) + ['mismatch_count' => $stats['mismatch_count'] ?? null]) : null,
        ]);
    }

    private function cachedStats(string $routeName): ?array
    {
        try {
            $v = Cache::get('variations_verify_masters.stats.'.$routeName);

            return is_array($v) ? $v : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function persistTotals(int $totalMismatch): void
    {
        try {
            Cache::put(self::TOTAL_MISMATCH_CACHE_KEY, $totalMismatch, now()->addDay());
        } catch (\Throwable $e) {
            // ignore cache write failures
        }

        // Daily California snapshot for Listing Catalogue rolling history
        ListingCatalogueController::persistTodaySnapshot($totalMismatch);
    }

    /**
     * Each marketplace's own Listing Variation Verify figures, from its data() response (cached briefly):
     * parents, required / listed children, missing and extra SKUs, mismatch, listings in the app and the last pull.
     *
     * @return array<string, mixed>|null
     */
    private function fetchStats(string $routeName, string $controllerClass): ?array
    {
        $cacheKey = 'variations_verify_masters.stats.'.$routeName;

        try {
            return Cache::remember($cacheKey, now()->addMinutes(5), function () use ($controllerClass) {
                if (! class_exists($controllerClass) || ! method_exists($controllerClass, 'data')) {
                    return null;
                }

                /** @var Controller $controller */
                $controller = app($controllerClass);
                $response = $controller->data(Request::create('/', 'GET'));
                $payload = $response instanceof \Illuminate\Http\JsonResponse
                    ? $response->getData(true)
                    : (is_array($response) ? $response : []);

                $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
                $rows = is_array($payload['data'] ?? null) ? $payload['data'] : [];

                $required = 0;
                $listed = 0;
                $missing = 0;
                $extra = 0;
                $mismatchRows = 0;
                foreach ($rows as $r) {
                    $required += (int) ($r['child_sku_total'] ?? $r['child_sku_required'] ?? 0);
                    $listed += (int) ($r['child_sku_available_count'] ?? 0);
                    $missing += (int) ($r['missing_count'] ?? 0);
                    $extra += (int) ($r['extra_count'] ?? 0);
                    if (($r['match_status'] ?? null) === false) {
                        $mismatchRows++;
                    }
                }

                $mismatch = $meta['mismatch_count'] ?? $mismatchRows;
                $lastPulled = $meta['last_pulled_at'] ?? null;

                return [
                    'mismatch_count' => is_numeric($mismatch) ? (int) $mismatch : null,
                    'mismatch_inv_gt0_count' => is_numeric($meta['mismatch_inv_gt0_count'] ?? null) ? (int) $meta['mismatch_inv_gt0_count'] : null,
                    'parents' => is_numeric($meta['required_parent_count'] ?? null) ? (int) $meta['required_parent_count'] : count($rows),
                    'required_children' => is_numeric($meta['required_child_count'] ?? null) ? (int) $meta['required_child_count'] : $required,
                    'listed_children' => $listed,
                    'missing_skus' => $missing,
                    'extra_skus' => $extra,
                    'listings_count' => is_numeric($meta['listings_count'] ?? null) ? (int) $meta['listings_count'] : null,
                    'last_pulled_at' => $lastPulled ? (string) $lastPulled : null,
                ];
            });
        } catch (\Throwable $e) {
            Log::warning('Variations Verify Masters: stats fetch failed', [
                'route' => $routeName,
                'controller' => $controllerClass,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * The table columns of a marketplace's figures (null where the page gives none).
     *
     * @param  array<string, mixed>  $stats
     * @return array<string, mixed>
     */
    private function statColumns(array $stats): array
    {
        return [
            'parents' => $stats['parents'] ?? null,
            'required_children' => $stats['required_children'] ?? null,
            'listed_children' => $stats['listed_children'] ?? null,
            'missing_skus' => $stats['missing_skus'] ?? null,
            'extra_skus' => $stats['extra_skus'] ?? null,
            'mismatch_inv_gt0_count' => $stats['mismatch_inv_gt0_count'] ?? null,
            'listings_count' => $stats['listings_count'] ?? null,
            'last_pulled_at' => $stats['last_pulled_at'] ?? null,
        ];
    }

    /**
     * Every Listing Variation Verify page once: route => label + controller.
     *
     * @return array<string, array{label: string, controller: class-string}>
     */
    private function listingVariationVerifyPages(): array
    {
        $labels = [
            'amz.listing.variation.verify' => 'Amazon',
            'ebay.listing.variation.verify' => 'eBay',
            'ebay2.listing.variation.verify' => 'eBay 2',
            'ebay3.listing.variation.verify' => 'eBay 3',
            'shopify.b2c.listing.variation.verify' => 'Shopify B2C',
            'shopify.b2b.listing.variation.verify' => 'Shopify B2B',
            'macys.listing.variation.verify' => "Macy's",
            'bestbuy.listing.variation.verify' => 'Best Buy USA',
            'temu2.listing.variation.verify' => 'Temu 2',
            'tiktok.listing.variation.verify' => 'TikTok 1',
            'tiktok2.listing.variation.verify' => 'TikTok 2',
            'aliexpress.listing.variation.verify' => 'AliExpress',
            'faire.listing.variation.verify' => 'Faire',
            'shein.listing.variation.verify' => 'Shein',
            'wayfair.listing.variation.verify' => 'Wayfair',
            'pls.listing.variation.verify' => 'Shopify PLS',
            'purchasing.power.listing.variation.verify' => 'Purchasing Power',
            'newegg.listing.variation.verify' => 'Newegg',
        ];

        $out = [];
        foreach ($this->listingVariationVerifyMap() as $entry) {
            $route = $entry['route'];
            if (! isset($out[$route])) {
                $out[$route] = ['label' => $labels[$route] ?? $route, 'controller' => $entry['controller']];
            }
        }

        return $out;
    }

    /**
     * Map normalized channel_master.channel names → LVV index route + controller.
     *
     * @return array<string, array{route: string, controller: class-string}>
     */
    private function listingVariationVerifyMap(): array
    {
        $entries = [
            'amazon' => ['route' => 'amz.listing.variation.verify', 'controller' => AmzListingVariationVerifyController::class],
            'ebay' => ['route' => 'ebay.listing.variation.verify', 'controller' => EbayListingVariationVerifyController::class],
            'ebaytwo' => ['route' => 'ebay2.listing.variation.verify', 'controller' => Ebay2ListingVariationVerifyController::class],
            'ebay2' => ['route' => 'ebay2.listing.variation.verify', 'controller' => Ebay2ListingVariationVerifyController::class],
            'ebaythree' => ['route' => 'ebay3.listing.variation.verify', 'controller' => Ebay3ListingVariationVerifyController::class],
            'ebay3' => ['route' => 'ebay3.listing.variation.verify', 'controller' => Ebay3ListingVariationVerifyController::class],
            'shopify' => ['route' => 'shopify.b2c.listing.variation.verify', 'controller' => ShopifyB2cListingVariationVerifyController::class],
            'shopifyb2c' => ['route' => 'shopify.b2c.listing.variation.verify', 'controller' => ShopifyB2cListingVariationVerifyController::class],
            'shopifyb2b' => ['route' => 'shopify.b2b.listing.variation.verify', 'controller' => ShopifyB2bListingVariationVerifyController::class],
            'macys' => ['route' => 'macys.listing.variation.verify', 'controller' => MacysListingVariationVerifyController::class],
            'bestbuyusa' => ['route' => 'bestbuy.listing.variation.verify', 'controller' => BestbuyListingVariationVerifyController::class],
            'bestbuy' => ['route' => 'bestbuy.listing.variation.verify', 'controller' => BestbuyListingVariationVerifyController::class],
            'temu2' => ['route' => 'temu2.listing.variation.verify', 'controller' => Temu2ListingVariationVerifyController::class],
            'temutwo' => ['route' => 'temu2.listing.variation.verify', 'controller' => Temu2ListingVariationVerifyController::class],
            'tiktok' => ['route' => 'tiktok.listing.variation.verify', 'controller' => TikTokListingVariationVerifyController::class],
            'tiktokshop' => ['route' => 'tiktok.listing.variation.verify', 'controller' => TikTokListingVariationVerifyController::class],
            'tiktok1' => ['route' => 'tiktok.listing.variation.verify', 'controller' => TikTokListingVariationVerifyController::class],
            'tiktok2' => ['route' => 'tiktok2.listing.variation.verify', 'controller' => TikTok2ListingVariationVerifyController::class],
            'tiktoktwo' => ['route' => 'tiktok2.listing.variation.verify', 'controller' => TikTok2ListingVariationVerifyController::class],
            'aliexpress' => ['route' => 'aliexpress.listing.variation.verify', 'controller' => AliexpressListingVariationVerifyController::class],
            'faire' => ['route' => 'faire.listing.variation.verify', 'controller' => FaireListingVariationVerifyController::class],
            'shein' => ['route' => 'shein.listing.variation.verify', 'controller' => SheinListingVariationVerifyController::class],
            'wayfair' => ['route' => 'wayfair.listing.variation.verify', 'controller' => WayfairListingVariationVerifyController::class],
            'pls' => ['route' => 'pls.listing.variation.verify', 'controller' => PlsListingVariationVerifyController::class],
            'purchasingpower' => ['route' => 'purchasing.power.listing.variation.verify', 'controller' => PurchasingPowerListingVariationVerifyController::class],
            'newegg' => ['route' => 'newegg.listing.variation.verify', 'controller' => NeweggListingVariationVerifyController::class],
        ];

        return $entries;
    }

    private function normalizeChannelKey(string $channel): string
    {
        return strtolower(str_replace([' ', '-', '&', '/', "'", '"'], '', trim($channel)));
    }
}
