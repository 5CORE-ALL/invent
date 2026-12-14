<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\MapIssuesController;
use App\Models\ChannelMaster;
use App\Support\Marketplace\MappingChannelCounts;
use App\Services\MarketplaceManager\MarketplaceListingQtyMatchService;
use App\Services\ShopifyPlsTokenService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Missing Mapping master (Channel | Missing Mapping) + per-channel SKU pages.
 * Counts and SKU lists come from Marketplace Manager listings qty mismatch.
 */
class MissingMappingController extends Controller
{
    /**
     * MapIssues row flag / inventory field per normalized channel slug.
     *
     * @var array<string, array{flag: string, inv: string, msku: string, label: string}>
     */
    private const MAP_ISSUE_CHANNELS = [
        'ebay' => ['flag' => 'is_not_map', 'inv' => 'Ebay Inv', 'msku' => 'ebay_sku', 'label' => 'eBay'],
        'ebay1' => ['flag' => 'is_not_map', 'inv' => 'Ebay Inv', 'msku' => 'ebay_sku', 'label' => 'eBay'],
        'ebayone' => ['flag' => 'is_not_map', 'inv' => 'Ebay Inv', 'msku' => 'ebay_sku', 'label' => 'eBay'],
        'ebay2' => ['flag' => 'ebay2_not_map', 'inv' => 'Ebay2 Inv', 'msku' => 'ebay2_sku', 'label' => 'eBay 2'],
        'ebaytwo' => ['flag' => 'ebay2_not_map', 'inv' => 'Ebay2 Inv', 'msku' => 'ebay2_sku', 'label' => 'eBay 2'],
        'ebay3' => ['flag' => 'ebay3_not_map', 'inv' => 'Ebay3 Inv', 'msku' => 'ebay3_sku', 'label' => 'eBay 3'],
        'ebaythree' => ['flag' => 'ebay3_not_map', 'inv' => 'Ebay3 Inv', 'msku' => 'ebay3_sku', 'label' => 'eBay 3'],
        'amazon' => ['flag' => 'amazon_not_map', 'inv' => 'Amazon Inv', 'msku' => 'amazon_sku', 'label' => 'Amazon'],
        'reverb' => ['flag' => 'reverb_not_map', 'inv' => 'Reverb Inv', 'msku' => 'reverb_sku', 'label' => 'Reverb'],
        'macys' => ['flag' => 'macys_not_map', 'inv' => 'Macys Inv', 'msku' => 'macys_sku', 'label' => 'Macys'],
        'bestbuy' => ['flag' => 'bestbuy_not_map', 'inv' => 'Bestbuy Inv', 'msku' => 'bestbuy_sku', 'label' => 'BestBuy USA'],
        'bestbuyusa' => ['flag' => 'bestbuy_not_map', 'inv' => 'Bestbuy Inv', 'msku' => 'bestbuy_sku', 'label' => 'BestBuy USA'],
        'shein' => ['flag' => 'shein_not_map', 'inv' => 'Shein Inv', 'msku' => 'shein_sku', 'label' => 'Shein'],
        'newegg' => ['flag' => 'newegg_not_map', 'inv' => 'Newegg Inv', 'msku' => 'newegg_sku', 'label' => 'Newegg'],
        'neweggb2c' => ['flag' => 'newegg_not_map', 'inv' => 'Newegg Inv', 'msku' => 'newegg_sku', 'label' => 'Newegg'],
        'aliexpress' => ['flag' => 'aliexpress_not_map', 'inv' => 'Ali Inv', 'msku' => 'aliexpress_sku', 'label' => 'Aliexpress'],
    ];

    public function index()
    {
        return view('market-places.Missing_mapping');
    }

    /**
     * Channel master rows: Channel + Missing Mapping Titas (Active SKU Mismatch).
     */
    public function masterData(Request $request)
    {
        try {
            $data = collect(MappingChannelCounts::masterRows(true))
                ->map(function ($row) {
                    if (is_array($row)) {
                        $row['auto_push'] = $this->lastAutoPush((string) ($row['channel_slug'] ?? ''));
                    }

                    return $row;
                })
                ->values();
            $totalTitas = (int) $data->sum('missing_mapping_titas');

            MappingChannelCounts::storeTotalTitas($totalTitas);

            return response()->json([
                'success' => true,
                'data' => $data,
                'count' => $data->count(),
                'total_titas' => $totalTitas,
                'webhook_health' => $this->webhookHealth(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Missing Mapping masterData failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * What the hourly automatic push (inventory:push-missing-mapping) last did for this channel.
     *
     * @return array{minutes_ago: int, skus: int, fixed: int, still: int, note: string, still_sample: list<string>}|null
     */
    protected function lastAutoPush(string $slug): ?array
    {
        $mm = MarketplaceListingQtyMatchService::fromMapIssuesSlug($slug);
        if ($mm === null) {
            return null;
        }
        try {
            $last = \Illuminate\Support\Facades\Cache::get(\App\Console\Commands\PushMissingMappingInventory::LAST_RUN_CACHE_PREFIX.$mm);
            if (! is_array($last) || empty($last['at'])) {
                return null;
            }

            return [
                'minutes_ago' => max(0, (int) \Illuminate\Support\Carbon::parse($last['at'])->diffInMinutes(now())),
                'skus' => (int) ($last['skus'] ?? 0),
                'fixed' => (int) ($last['fixed'] ?? 0),
                'still' => (int) ($last['still'] ?? 0),
                'note' => (string) ($last['note'] ?? ''),
                'still_sample' => array_values((array) ($last['still_sample'] ?? [])),
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Real-time push depends on the Shopify inventory webhook; warn when it has gone quiet.
     *
     * @return array{stale: bool, minutes: ?int, message: string}
     */
    protected function webhookHealth(): array
    {
        $minutes = \App\Services\MarketplaceManager\ShopifyInventoryChangePoller::minutesSinceLastWebhook();
        $stale = $minutes === null || $minutes > 120;
        $message = '';
        if ($stale) {
            $message = $minutes === null
                ? 'No Shopify inventory webhook has ever been received — real-time push is off; 5-minute poller is covering.'
                : 'Last Shopify inventory webhook '.$minutes.' min ago — real-time push may be down; 5-minute poller is covering.';
        }

        return ['stale' => $stale, 'minutes' => $minutes, 'message' => $message];
    }

    /**
     * Missing Mapping {Channel} — SKU list page.
     */
    public function channel(string $channel)
    {
        $resolved = $this->resolveChannel($channel);
        if ($resolved === null) {
            abort(404, 'Channel not found');
        }

        $slug = $resolved['slug'];
        $hasSkuDetail = MarketplaceListingQtyMatchService::fromMapIssuesSlug($slug) !== null
            || isset(self::MAP_ISSUE_CHANNELS[$slug]);

        $channelInvLabel = match (true) {
            in_array($slug, ['tiktok', 'tiktokshop'], true) => 'TikTok 1 inv',
            in_array($slug, ['tiktok2', 'tiktokshop2'], true) => 'TikTok 2 inv',
            $slug === 'temu' => 'Temu Inv',
            $slug === 'temu2' => 'Temu 2 Inv',
            $slug === 'temu3' => 'Temu 3 Inv',
            $slug === 'shein' => 'Shein Inv',
            $slug === 'pls' => 'PLS Inv',
            in_array($slug, ['b5cb2b', 'business5coreb2b'], true) => 'B2B Inv',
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

        return view('market-places.Missing_mapping_channel', [
            'channelSlug' => $slug,
            'channelName' => $resolved['name'],
            'hasSkuDetail' => $hasSkuDetail,
            'mapIssueKey' => self::MAP_ISSUE_CHANNELS[$slug]['flag'] ?? null,
            'channelInvLabel' => $channelInvLabel,
            'plsApi' => $plsApi,
        ]);
    }

    /**
     * SKUs with Missing Mapping (N Map) for one channel.
     */
    public function channelData(Request $request, string $channel)
    {
        try {
            $resolved = $this->resolveChannel($channel);
            if ($resolved === null) {
                return response()->json(['success' => false, 'message' => 'Channel not found'], 404);
            }

            $slug = $resolved['slug'];

            $mmChannel = MarketplaceListingQtyMatchService::fromMapIssuesSlug($slug);
            if ($mmChannel !== null) {
                $data = collect(app(MarketplaceListingQtyMatchService::class)->mismatchRows($mmChannel))
                    ->map(fn (array $row) => $row + ['channel' => $resolved['name']])
                    ->values();

                $payload = [
                    'success' => true,
                    'data' => $data,
                    'count' => $data->count(),
                    'channel' => $resolved['name'],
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
            }

            $meta = self::MAP_ISSUE_CHANNELS[$slug] ?? null;
            if ($meta === null) {
                return response()->json([
                    'success' => true,
                    'data' => [],
                    'count' => 0,
                    'channel' => $resolved['name'],
                    'message' => 'SKU-level Missing Mapping is not available for this channel yet.',
                ]);
            }

            $raw = app(MapIssuesController::class)->data($request);
            $payload = $raw instanceof \Illuminate\Http\JsonResponse
                ? json_decode($raw->getContent(), true)
                : [];
            $rows = is_array($payload['data'] ?? null) ? $payload['data'] : [];
            $flag = $meta['flag'];
            $invField = $meta['inv'];
            $mskuField = $meta['msku'];

            $data = collect($rows)
                ->filter(fn ($row) => is_array($row) && ! empty($row[$flag]))
                ->map(function ($row) use ($invField, $mskuField, $resolved) {
                    $pmSku = (string) ($row['(Child) sku'] ?? '');
                    $inv = (float) ($row['INV'] ?? 0);
                    $channelInv = (float) ($row[$invField] ?? 0);
                    $diff = abs($inv - $channelInv);

                    return [
                        'sku' => $pmSku,
                        'channel_sku' => (string) ($row[$mskuField] ?? ''),
                        'inv' => $inv,
                        'channel_inv' => $channelInv,
                        'diff' => $diff,
                        'channel' => $resolved['name'],
                    ];
                })
                ->values();

            return response()->json([
                'success' => true,
                'data' => $data,
                'count' => $data->count(),
                'channel' => $resolved['name'],
            ]);
        } catch (\Throwable $e) {
            Log::error('Missing Mapping channelData failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * @return array{slug: string, name: string}|null
     */
    private function resolveChannel(string $raw): ?array
    {
        $slug = MappingChannelCounts::normalize($raw);
        if ($slug === '') {
            return null;
        }

        if (MappingChannelCounts::hasMappingSource($slug) || isset(self::MAP_ISSUE_CHANNELS[$slug])) {
            $name = $this->channelDisplayName($slug)
                ?? (self::MAP_ISSUE_CHANNELS[$slug]['label'] ?? $slug);

            return ['slug' => $slug, 'name' => $name];
        }

        if (! Schema::hasTable('channel_master')) {
            return null;
        }

        foreach (ChannelMaster::query()->whereNotNull('channel')->where('channel', '!=', '')->get(['channel']) as $master) {
            if (MappingChannelCounts::normalize((string) $master->channel) === $slug) {
                return ['slug' => $slug, 'name' => (string) $master->channel];
            }
        }

        return null;
    }

    private function channelDisplayName(string $slug): ?string
    {
        if (! Schema::hasTable('channel_master')) {
            return null;
        }

        $masters = ChannelMaster::query()
            ->whereNotNull('channel')
            ->where('channel', '!=', '')
            ->get(['channel', 'status']);

        $fallback = null;
        foreach ($masters as $master) {
            if (MappingChannelCounts::normalize((string) $master->channel) !== $slug) {
                continue;
            }
            $name = (string) $master->channel;
            if (strtolower(trim((string) ($master->status ?? ''))) === 'active') {
                return $name;
            }
            $fallback = $fallback ?? $name;
        }

        return $fallback;
    }
}
