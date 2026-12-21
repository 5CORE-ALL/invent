<?php

namespace App\Http\Controllers\ProductMaster;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProductMaster\ProductMasterController as PMController;
use App\Http\Controllers\ProductMaster\Concerns\GuardsMarketplaceApiConfiguration;
use App\Jobs\RunImageMasterPushJob;
use App\Jobs\RunShopifyImagePullJob;
use App\Models\ProductImage;
use App\Models\ProductRawImageAiPrompt;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Models\User;
use App\Models\ShopifyVariant;
use App\Services\AmazonSpApiService;
use App\Services\Ebay2ApiService;
use App\Services\EbayApiService;
use App\Services\EbayThreeApiService;
use App\Services\BestBuyApiService;
use App\Services\MacysApiService;
use App\Services\ReverbApiService;
use App\Services\ShopifyApiService;
use App\Services\MarketplaceManager\DirectStoreListingPublishService;
use App\Services\ShopifyB5CApiService;
use App\Services\ShopifyPLSApiService;
use App\Services\ShopifyPlsTokenService;
use App\Services\Support\ImageMasterActivityLog;
use App\Services\Support\ImageMasterPushJobStore;
use App\Services\Support\ShopifyImagePullJobStore;
use App\Services\Support\EbaySellInventoryListingResolver;
use App\Services\Support\EbayTradingReviseItem;
use App\Services\WayfairApiService;
use Illuminate\Support\Facades\Storage;
use App\Services\Support\ProductMasterMarketplaceMaps;
use App\Services\DobaApiService;
use App\Services\WalmartService;
use App\Services\FaireService;
use App\Services\SheinApiService;
use App\Services\AliExpressApiService;
use App\Services\AlibabaApiService;
use App\Services\NeweggApiService;
use App\Services\PurchasingPowerApiService;
use App\Services\TikTok2ShopService;
use App\Services\TikTokShopService;
use App\Services\TopDawgApiService;
use App\Services\TemuApiService;
use App\Services\Temu2ApiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ImageMasterController extends Controller
{
    use GuardsMarketplaceApiConfiguration;

    private const PM_MAX_IMAGES = 20;

    /** Key suffix for the per-marketplace Hero 2 image (value = image index + 1; 0 / absent = auto). */
    private const HERO2_SUFFIX = '__hero2';

    public function index(Request $request)
    {
        $mode = $request->query('mode', '');
        $demo = $request->query('demo', '');

        return view('image-master', compact('mode', 'demo'));
    }

    /**
     * Rolling history of the "Missing images" badge (standard badge history: dot on the badge, graph on click).
     */
    public function badgeChartData(Request $request)
    {
        try {
            $days = max(0, (int) $request->input('days', 30));

            return response()->json([
                'success' => true,
                'data' => app(\App\Services\ImageMasterMissingHistoryService::class)->series($days),
            ]);
        } catch (\Throwable $e) {
            Log::error('ImageMaster badge chart data failed', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    /** Previous day's value for the up / down / same dot. */
    public function badgePrevDay(Request $request)
    {
        try {
            $prev = app(\App\Services\ImageMasterMissingHistoryService::class)->previousDay();

            return response()->json([
                'success' => true,
                'date' => $prev['date'] ?? null,
                'metrics' => $prev ? [\App\Services\ImageMasterMissingHistoryService::FIELD => $prev['value']] : null,
            ]);
        } catch (\Throwable $e) {
            Log::error('ImageMaster badge prev day failed', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'metrics' => null], 500);
        }
    }

    /** Saves today's Missing images number as the page shows it (also saved every night by image-master:snapshot-missing). */
    public function badgeSnapshot(Request $request)
    {
        try {
            $field = \App\Services\ImageMasterMissingHistoryService::FIELD;
            if (! $request->has($field) || ! is_numeric($request->input($field))) {
                return response()->json(['success' => false, 'message' => 'No metrics'], 422);
            }
            app(\App\Services\ImageMasterMissingHistoryService::class)->recordFromPage((int) $request->input($field));

            return response()->json(['success' => true]);
        } catch (\Throwable $e) {
            Log::error('ImageMaster badge snapshot failed', ['error' => $e->getMessage()]);

            return response()->json(['success' => false], 500);
        }
    }

    /**
     * Product rows from Product Master + per-marketplace image_master_json (push state / last URLs).
     */
    public function getData(Request $request)
    {
        try {
            @set_time_limit(120);
            // Image Master only needs SKU/parent/status/image columns — skip titles, bullets, freight, website prices.
            $request->merge(['lite' => 1]);
            $baseResponse = app(PMController::class)->getViewProductData($request);
            $baseData = $baseResponse->getData(true);
            $products = $baseData['data'] ?? [];

            $marketTables = $this->marketplaceTableMap();
            $metricsByMarketplace = [];
            foreach ($marketTables as $marketplace => $table) {
                $metricsByMarketplace[$marketplace] = $this->loadImageMetricsBySku($table);
            }

            $skuList = array_map(fn ($row) => $this->normalizeSku($row['SKU'] ?? null), $products);
            $mainBySku = $this->loadImageMainByMarketplaceForSkus($skuList);
            $historyBySku = array_change_key_case(\App\Services\Support\ImageMasterPushHistory::summaryForSkus($skuList), CASE_UPPER);
            $activityBySku = ImageMasterActivityLog::recentForSkus($skuList, 15, [], ['audit']);
            $auditsBySku = $this->auditsWithTaskStatus(ImageMasterActivityLog::recentForSkus($skuList, 15, ['audit']));

            foreach ($products as &$row) {
                $sku = $this->normalizeSku($row['SKU'] ?? null);
                $im = [];
                foreach (array_keys($marketTables) as $mp) {
                    $im[$mp] = $metricsByMarketplace[$mp][$sku] ?? '';
                }
                $row['image_master'] = $im;
                $row['image_main_by_marketplace'] = $mainBySku[$sku] ?? [];
                $row['push_history'] = $historyBySku[strtoupper($sku)] ?? null;
                $row['activity'] = $activityBySku[strtoupper($sku)] ?? [];
                $row['audits'] = $auditsBySku[strtoupper($sku)] ?? [];
                $row['preview_thumb'] = $this->firstPreviewUrl($row);
            }

            return response()->json([
                'message' => 'Data loaded from database',
                'data' => $products,
                'status' => 200,
            ]);
        } catch (\Throwable $e) {
            Log::error('ImageMaster getData failed', ['error' => $e->getMessage()]);

            return response()->json([
                'message' => 'Failed to load image master data.',
                'error' => $e->getMessage(),
                'status' => 500,
            ], 500);
        }
    }

    /**
     * Amazon listing images via Listings Items API (same media path as catalog enrichment).
     */
    public function getAmazonImages(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:255',
        ]);
        $sku = $this->normalizeSku($validated['sku']);

        try {
            $service = app(AmazonSpApiService::class);
            $res = $service->getListingsItemMedia($sku);

            return response()->json([
                'success' => (bool) ($res['success'] ?? false),
                'images' => $res['images'] ?? [],
                'videos' => $res['videos'] ?? [],
                'message' => $res['message'] ?? null,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'images' => [],
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * eBay gallery URLs from GetItem (Trading API). account: ebay | ebay2 | ebay3
     */
    public function getEbayImages(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:255',
            'account' => 'nullable|string|in:ebay,ebay2,ebay3',
        ]);
        $result = $this->fetchEbayGallery(
            $this->normalizeSku($validated['sku']),
            $validated['account'] ?? 'ebay'
        );
        $ok = (bool) ($result['success'] ?? false);
        $status = $ok ? 200 : (int) ($result['status'] ?? 422);

        return response()->json([
            'success' => $ok,
            'images' => $result['images'] ?? [],
            'item_id' => $result['item_id'] ?? null,
            'message' => $result['message'] ?? null,
        ], $status >= 400 ? $status : 200);
    }

    /**
     * Live PictureDetails for one eBay account via Trading GetItem.
     *
     * @return array{success: bool, images: list<string>, item_id?: string|null, message?: string, status?: int}
     */
    public function fetchEbayGallery(string $sku, string $account = 'ebay'): array
    {
        $sku = $this->normalizeSku($sku);
        $account = in_array($account, ['ebay', 'ebay2', 'ebay3'], true) ? $account : 'ebay';

        $tableMap = [
            'ebay' => 'ebay_metrics',
            'ebay2' => 'ebay_2_metrics',
            'ebay3' => 'ebay_3_metrics',
        ];
        $serviceMap = [
            'ebay' => EbayApiService::class,
            'ebay2' => Ebay2ApiService::class,
            'ebay3' => EbayThreeApiService::class,
        ];

        $table = $tableMap[$account];
        if (! Schema::hasTable($table)) {
            return ['success' => false, 'images' => [], 'message' => 'Metrics table missing.', 'status' => 422];
        }

        $row = DB::table($table)->where(function ($q) use ($sku) {
            $q->where('sku', $sku)
                ->orWhere('sku', strtoupper($sku))
                ->orWhere('sku', strtolower($sku));
        })->first();
        if (! $row && Schema::hasColumn($table, 'item_id')) {
            $row = DB::table($table)->where('item_id', $sku)->first();
        }
        $itemId = ($row && ! empty($row->item_id)) ? trim((string) $row->item_id) : null;

        try {
            $svc = app($serviceMap[$account]);
            if (! $itemId) {
                $token = $svc->generateBearerToken();
                $itemId = EbaySellInventoryListingResolver::resolveWithTradingFallback(
                    $token,
                    $svc->getTradingEndpoint(),
                    $svc->getTradingHeadersForResolver(),
                    $sku
                );
            }
            if (! $itemId) {
                return [
                    'success' => false,
                    'images' => [],
                    'message' => 'No eBay listing found for this SKU (metrics item_id empty and Inventory/GetSellerList lookup failed).',
                    'status' => 422,
                ];
            }

            $getItem = $svc->getItem((string) $itemId);
            if (! $getItem) {
                return ['success' => false, 'images' => [], 'item_id' => (string) $itemId, 'message' => 'GetItem failed.', 'status' => 502];
            }
            // A variation listing keeps its pictures per variation; read the ones of this SKU.
            $urls = EbayTradingReviseItem::liveImageUrlsForSku($getItem, (string) ($row->sku ?? $sku));

            return [
                'success' => true,
                'images' => $urls,
                'item_id' => (string) $itemId,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'images' => [], 'item_id' => $itemId, 'message' => $e->getMessage(), 'status' => 500];
        }
    }

    /**
     * Push ordered image URLs to marketplace and persist image_master_json on success (or local-only for unsupported APIs).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function pushToMarketplace(Request $request)
    {
        $validated = $request->validate([
            'sku'                    => 'required|string|max:255',
            'updates'                => 'required|array|min:1',
            'updates.*.marketplace'  => 'required|string',
            'updates.*.images'       => 'required|array',          // allow empty for "clear all"
            'updates.*.images.*'     => 'nullable|string|max:2048',
            'mode'                   => 'nullable|string|in:replace,add',
            'main_by_marketplace'    => 'nullable|array',
            'main_by_marketplace.*'  => 'integer|min:0|max:'.self::PM_MAX_IMAGES,
            'dry_run'                => 'nullable|boolean',
            'source'                 => 'nullable|string|in:manual,auto',
        ]);

        // An automatic push is only taken while the user's Auto Push switch is ON (kept on the server, so a second
        // browser or an old open tab with the switch still ON cannot fill the queue).
        $source = ($validated['source'] ?? 'manual') === 'auto' ? 'auto' : 'manual';
        if ($source === 'auto' && empty($validated['dry_run'])) {
            $autoUser = $request->user();
            if (! $autoUser || ! app(ImageMasterPushJobStore::class)->autoPushEnabled((int) $autoUser->id)) {
                return response()->json([
                    'success' => false,
                    'queued' => false,
                    'skipped' => true,
                    'message' => 'Auto Push is OFF, so this automatic push was not queued. Use Push to send it by hand.',
                ], 409);
            }
        }

        $sku     = $this->normalizeSku($validated['sku']);
        $mode    = $validated['mode'] ?? 'replace';   // 'replace' | 'add'
        $dryRun  = (bool) ($validated['dry_run'] ?? false);
        $results = [];

        $maxImageCount = 0;
        foreach ($validated['updates'] as $u) {
            $maxImageCount = max($maxImageCount, count(array_values(array_filter(array_map('trim', $u['images'] ?? []), fn ($s) => $s !== ''))));
        }
        $mainMap = $this->resolveMainByMarketplaceForPush(
            $sku,
            $validated['main_by_marketplace'] ?? null,
            $maxImageCount
        );

        if ($dryRun) {
            foreach ($validated['updates'] as $u) {
                $mp = strtolower(trim($u['marketplace']));
                $images = array_values(array_filter(array_map('trim', $u['images'] ?? []), fn ($s) => $s !== ''));
                $results[$mp] = $this->runQueuedMarketplacePush(
                    $sku,
                    $mp,
                    $images,
                    $mode,
                    $mainMap,
                    true
                );
            }

            $totalSuccess = collect($results)->where('success', true)->count();
            $totalFailed = collect($results)->where('success', false)->count();
            $totalMetricsFailed = collect($results)->filter(
                fn ($r) => ($r['success'] ?? false) && ! ($r['metrics_saved'] ?? false)
            )->count();

            return response()->json([
                'success' => $totalFailed === 0,
                'dry_run' => true,
                'queued' => false,
                'results' => $results,
                'total_success' => $totalSuccess,
                'total_failed' => $totalFailed,
                'total_metrics_failed' => $totalMetricsFailed,
                'message' => "Updated {$totalSuccess} marketplace(s).".($totalFailed > 0 ? " {$totalFailed} failed." : '').($totalMetricsFailed > 0 ? " {$totalMetricsFailed} metrics save failed." : ''),
            ]);
        }

        /** @var ImageMasterPushJobStore $pushStore */
        $pushStore = app(ImageMasterPushJobStore::class);
        $currentJob = $pushStore->load();
        // A stale "running" job (worker died/never ran) is auto-cleared so it can't block forever.
        if ($pushStore->isActive($currentJob) && $pushStore->isStale($currentJob)) {
            $pushStore->forceStop('Cleared a stale push job (no worker was processing it).');
            $pushStore->archive($pushStore->load());
            $this->releaseUniqueJobLock(RunImageMasterPushJob::class, 'image-master-push');
        }
        // A push is already running (or others are waiting): this SKU joins the queue and starts after them, one by one.
        $waitInQueue = $pushStore->isActive($pushStore->load()) || $pushStore->hasQueued();

        $tasks = [];
        foreach ($validated['updates'] as $u) {
            $tasks[] = [
                'marketplace' => strtolower(trim($u['marketplace'])),
                'images' => array_values(array_filter(array_map('trim', $u['images'] ?? []), fn ($s) => $s !== '')),
            ];
        }

        $user = $request->user();
        $job = $pushStore->create($sku, $mode, $tasks, $mainMap, $user ? [
            'id' => (int) $user->id,
            'name' => (string) ($user->name ?? ''),
            'email' => (string) ($user->email ?? ''),
        ] : null, $waitInQueue, $source);
        $queuePosition = 0;
        if ($waitInQueue) {
            $queuePosition = $pushStore->enqueue($job);
            $job['queue_position'] = $queuePosition;
        }
        try {
            $this->dispatchImageMasterPushJob();
        } catch (\Throwable $e) {
            $pushStore->markFailed('Could not queue worker: '.$e->getMessage());
            Log::warning('ImageMaster push queue dispatch failed', ['error' => $e->getMessage()]);

            return response()->json(array_merge($pushStore->toApiResponse($pushStore->load()), [
                'success' => false,
                'message' => 'Could not queue image push worker. Is the image-master-push queue worker running?',
            ]), 500);
        }

        return response()->json(array_merge($pushStore->toApiResponse($job), [
            'job_id' => $job['id'] ?? null,
            'queue_position' => $queuePosition,
            'message' => $queuePosition > 0
                ? 'Added to the push queue (position '.$queuePosition.'). It starts after the pushes before it.'
                : 'Image push queued ('.count($tasks).' marketplace(s)). Processing in background…',
        ]));
    }

    /**
     * Push one SKU to one marketplace (used by queue worker and dry-run).
     *
     * @param  list<string>  $images
     * @param  array<string, int>|null  $mainMap
     * @return array{success: bool, message: string, metrics_saved?: bool, dry_run?: bool, images_count?: int}
     */
    public function runQueuedMarketplacePush(
        string $sku,
        string $marketplace,
        array $images,
        string $mode = 'replace',
        ?array $mainMap = null,
        bool $dryRun = false
    ): array {
        @set_time_limit(0);

        $mp = strtolower(trim($marketplace));
        $allowed = array_keys($this->marketplaceTableMap());
        $images = array_values(array_filter(array_map('trim', $images), fn ($s) => $s !== ''));
        $originalCount = count($images);
        $mainMap = $mainMap ?? [];

        if (! in_array($mp, $allowed, true)) {
            return ['success' => false, 'message' => 'Unknown marketplace'];
        }

        if ($blocked = $this->marketplaceApiNotConfiguredResult($mp)) {
            return $blocked;
        }

        if ($images === [] && $mode !== 'replace') {
            return ['success' => true, 'message' => 'No images to add; skipped.'];
        }

        if ($images === [] && $mode === 'replace' && ! in_array($mp, ['shopify_main', 'shopify_pls', 'shopify_b5c'], true)) {
            return [
                'success' => false,
                'message' => 'Clear-all images is only supported for Shopify Main and Shopify PLS.',
            ];
        }

        $hero2Index = $this->hero2ImageIndexFromMap($mainMap, $mp, $originalCount);
        if ($images !== [] && $mode !== 'add') {
            $mainIndex = $this->mainImageIndexFromMap($mainMap, $mp, $originalCount);
            if ($mainIndex > 0 || $hero2Index !== null) {
                $images = $this->reorderImagesWithHeroes($images, $mainIndex, $hero2Index);
            }
        }

        $mainNote = '';
        if ($images !== [] && $mode !== 'add') {
            $mainIdx = $this->mainImageIndexFromMap($mainMap, $mp, $originalCount);
            $mainNote = ' Main image: Image '.($mainIdx + 1).'.';
            if ($hero2Index !== null && $hero2Index !== $mainIdx) {
                $mainNote .= ' Hero 2: Image '.($hero2Index + 1).'.';
            }
        }

        $limit = $this->marketplaceImageLimit($mp);
        $images = array_slice($images, 0, $limit);
        $truncatedNote = $originalCount > $limit
            ? " Truncated from {$originalCount} to {$limit} image(s) ({$mp} limit)."
            : '';

        $effectiveMode = $mode;
        $addModeNote = '';
        if ($mode === 'add' && ! in_array($mp, $this->marketplacesSupportingAddMode(), true)) {
            $effectiveMode = 'replace';
            $addModeNote = ' Add mode is not supported for this marketplace; used replace instead.';
        }

        $imagesForPush = $this->preferCdnImageUrls($sku, $images);
        if (! in_array($mp, ['shopify_main', 'shopify_pls', 'shopify_b5c'], true)) {
            $imagesForPush = $this->rewriteLocalStorageUrlsToPublic($imagesForPush);
        }

        if ($dryRun) {
            $remote = $this->dryRunPushToRemote($mp, $sku, $imagesForPush, $effectiveMode);
            $remoteOk = (bool) ($remote['success'] ?? false);
            $dryNote = ' (dry run — no marketplace write).';
            $message = trim(($remote['message'] ?? '').$mainNote.$truncatedNote.$addModeNote.$dryNote);

            return array_merge([
                'success' => $remoteOk,
                'dry_run' => true,
                'metrics_saved' => false,
                'message' => $message,
                'images_count' => count($imagesForPush),
            ], array_diff_key($remote, ['success' => 1, 'message' => 1]));
        }

        $remote = $this->pushImagesToRemote($mp, $sku, $imagesForPush, $effectiveMode);
        $remoteOk = (bool) ($remote['success'] ?? false);

        if (! $remoteOk) {
            Log::warning('ImageMaster marketplace push failed', [
                'marketplace' => $mp,
                'sku' => $sku,
                'message' => $remote['message'] ?? null,
                'image_count' => count($imagesForPush),
                'first_image' => isset($imagesForPush[0]) ? mb_substr((string) $imagesForPush[0], 0, 300) : null,
                'listing_id' => $remote['listing_id'] ?? null,
            ]);
        }

        // "The API said OK" is not proof the listing changed: read the live listing back where we can
        // and say plainly when the marketplace only queued the change.
        $verify = null;
        if ($remoteOk && $imagesForPush !== []) {
            $verify = $this->verifyLiveImages($mp, $sku, $imagesForPush, (bool) ($remote['is_variation'] ?? false) || stripos((string) ($remote['message'] ?? ''), 'variation image') !== false);
            if (($verify['state'] ?? '') === 'fail') {
                $remoteOk = false;
                $remote['message'] = (string) ($verify['note'] ?? 'The live listing did not change.');
                Log::warning('ImageMaster push verification failed', ['marketplace' => $mp, 'sku' => $sku, 'note' => $verify['note'] ?? null]);
            }
        }

        $urlsForMetrics = $imagesForPush;
        if ($remoteOk && ! empty($remote['normalized_urls']) && is_array($remote['normalized_urls'])) {
            $urlsForMetrics = array_values($remote['normalized_urls']);
        } elseif ($remoteOk && $imagesForPush !== []) {
            $urlsForMetrics = $imagesForPush;
        } elseif ($remoteOk && $imagesForPush === []) {
            $urlsForMetrics = [];
        }

        $saved = false;
        if ($remoteOk) {
            $saved = $this->saveImageMetricsToTable($mp, $sku, $urlsForMetrics);
            if ($mp === 'b5cb2b') {
                $saved = true; // the B2B store keeps the images itself; there is no local metrics table
            }
            if (in_array($mp, ['shopify_main', 'shopify_pls', 'shopify_b5c'], true)) {
                $saved = $this->saveShopifyCatalogImages($sku, $mp, $urlsForMetrics) || $saved;
            }
        }

        $message = trim(($remote['message'] ?? '').$mainNote.$truncatedNote.$addModeNote);
        if ($message === '' && ! $remoteOk) {
            $message = ucfirst($mp).' push failed (no error detail returned). Check storage/logs/laravel.log.';
        }
        if ($remoteOk && ! $saved) {
            $message .= ' Metrics not saved.';
        }
        if ($remoteOk && $verify !== null && ($verify['note'] ?? '') !== '') {
            $message .= ' '.$verify['note'];
        }
        if ($imagesForPush !== []) {
            $message .= ' [Sent '.count($imagesForPush).' image(s); first: '.$this->shortImageName((string) $imagesForPush[0]).']';
        }

        return [
            'success' => $remoteOk,
            // ok = confirmed / accepted, pending = accepted but the marketplace applies it later, failed = not changed
            'state' => ! $remoteOk ? 'failed' : (($verify['state'] ?? 'ok') === 'pending' ? 'pending' : (($verify['state'] ?? 'ok') === 'warn' ? 'warn' : 'ok')),
            'metrics_saved' => $saved,
            'message' => $message,
            'images_count' => count($imagesForPush),
        ];
    }

    private function shortImageName(string $url): string
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? $url);
        $name = basename($path);

        return mb_substr($name !== '' ? $name : $url, 0, 60);
    }

    /**
     * Read the live listing back after a push (eBay, Amazon) or explain when the marketplace only queues the change.
     *
     * @param  list<string>  $pushed
     * @return array{state: string, note: string}  state: ok | warn | pending | fail | unchecked
     */
    private function verifyLiveImages(string $mp, string $sku, array $pushed, bool $isVariation = false): array
    {
        $n = count($pushed);
        try {
            if (in_array($mp, ['ebay', 'ebay2', 'ebay3'], true)) {
                $live = $this->fetchEbayGallery($sku, $mp);
                if (! ($live['success'] ?? false)) {
                    return ['state' => 'unchecked', 'note' => 'Not verified: could not read the live eBay listing back ('.($live['message'] ?? 'unknown error').').'];
                }
                $c = count($live['images'] ?? []);
                if ($c === 0) {
                    // eBay can take a moment to show a new picture set: read it once more before calling it a failure.
                    sleep(4);
                    $again = $this->fetchEbayGallery($sku, $mp);
                    if ($again['success'] ?? false) {
                        $live = $again;
                        $c = count($live['images'] ?? []);
                    }
                }
                $item = ($live['item_id'] ?? '') !== '' ? ' (item '.$live['item_id'].')' : '';
                if ($c === 0) {
                    return ['state' => 'fail', 'note' => "eBay accepted the push but the live listing{$item} shows no pictures, so nothing changed."];
                }
                // eBay keeps at most 12 pictures for one variation value (the listing gallery takes up to 24), so
                // sending more is not a failure: the first 12 are what the listing shows.
                $expected = $isVariation ? min($n, 12) : $n;
                if ($c !== $expected) {
                    return ['state' => 'warn', 'note' => "Live eBay listing{$item} shows {$c} picture(s) but {$expected} were expected ({$n} sent)."];
                }
                if ($expected !== $n) {
                    return ['state' => 'ok', 'note' => "Verified live: eBay listing{$item} shows {$c} picture(s). eBay allows 12 pictures per variation, so only the first 12 of the {$n} sent are used."];
                }

                return ['state' => 'ok', 'note' => "Verified live: eBay listing{$item} shows {$c} picture(s)."];
            }

            if ($mp === 'amazon') {
                $res = app(AmazonSpApiService::class)->getListingsItemMedia($sku);
                $c = count($res['images'] ?? []);

                return ['state' => 'pending', 'note' => 'Amazon accepted the update and applies it in the background (usually within about 15 minutes).'
                    .(($res['success'] ?? false) ? " Live listing shows {$c} image(s) right now." : '')];
            }

            if (in_array($mp, ['walmart', 'newegg'], true)) {
                return ['state' => 'pending', 'note' => ucfirst($mp).' received the images as a feed. It validates and applies the feed later, so check its feed status in the seller portal if the images do not change.'];
            }
        } catch (\Throwable $e) {
            return ['state' => 'unchecked', 'note' => 'Not verified: '.$e->getMessage()];
        }

        return ['state' => 'ok', 'note' => ''];
    }

    public function pushJobStatus(Request $request, ImageMasterPushJobStore $store)
    {
        $job = $store->load();

        // The worker died while a push was running (server restart, deploy, crash): the runner holds a lock while it
        // works, so "running" with a free lock and no progress for over a minute means nobody is processing it.
        // Continue the push from where it stopped instead of waiting 15 minutes and then stopping it.
        if ($store->isActive($job) && $store->isStale($job, 75)
            && ! app(\App\Services\Support\ImageMasterPushRunner::class)->isRunning()) {
            $resume = false;
            $skipped = false;
            $store->update(function (array $state) use (&$resume, &$skipped) {
                // Another status call may have handled it a moment ago.
                if (($state['status'] ?? '') !== 'running' || ! $this->jobIsStale($state, 75)) {
                    return $state;
                }
                $resumes = (int) ($state['resumes'] ?? 0);
                if ($resumes < 2) {
                    $state['resumes'] = $resumes + 1;
                    $resume = true;

                    return $state;
                }
                // The same marketplace stopped the worker again and again: mark it failed and go on with the next one.
                $index = (int) ($state['current_index'] ?? 0);
                if (isset($state['tasks'][$index]) && is_array($state['tasks'][$index])) {
                    $message = (string) ($state['tasks'][$index]['marketplace'] ?? '').': the push worker stopped three times while pushing this marketplace (too slow or too big). Push it again alone.';
                    $state['tasks'][$index]['status'] = 'failed';
                    $state['tasks'][$index]['result'] = ['success' => false, 'message' => $message];
                    $state['fail_count'] = (int) ($state['fail_count'] ?? 0) + 1;
                    $state['current_index'] = $index + 1;
                    $state['resumes'] = 0;
                    $state['last_message'] = $message;
                    $skipped = true;
                }
                $resume = true;

                return $state;
            });
            if ($resume) {
                $store->appendMessage($skipped
                    ? 'The push worker stopped again on the same marketplace; it is marked failed and the push goes on.'
                    : 'The push worker stopped (restart or crash). Continuing this push from where it stopped.', false);
                $this->releaseUniqueJobLock(RunImageMasterPushJob::class, 'image-master-push');
                try {
                    $this->dispatchImageMasterPushJob();
                } catch (\Throwable $e) {
                    Log::warning('ImageMaster push resume failed', ['error' => $e->getMessage()]);
                }
                $job = $store->load();
            }
        }

        // A job stuck on "running" (worker killed/crashed, no update for 15+ min) would make every open
        // Image Master page show the progress spinner and poll forever. Close it out so the page can finish loading.
        if ($store->isStale($job, 900)) {
            $job = $store->forceStop('Push stopped: the background worker stopped responding. Please push again.');
            $store->appendMessage('Push stopped: no progress for 15+ minutes (worker stopped). Push again if needed.', false);
            $job = $store->load();
            $store->archive($job);
            $this->releaseUniqueJobLock(RunImageMasterPushJob::class, 'image-master-push');
        }

        // Nothing is running but SKUs are waiting (the runner stopped between two jobs): start the next one.
        if (! $store->isActive($job) && $store->hasQueued() && ! app(\App\Services\Support\ImageMasterPushRunner::class)->isRunning()) {
            try {
                // A worker that was killed leaves its "unique job" lock behind, which makes a new dispatch a silent no-op.
                $this->releaseUniqueJobLock(RunImageMasterPushJob::class, 'image-master-push');
                $this->dispatchImageMasterPushJob();
            } catch (\Throwable $e) {
                Log::warning('ImageMaster push queue restart failed', ['error' => $e->getMessage()]);
            }
        }

        $payload = $store->toApiResponse($job);
        $payload['queue'] = $store->queueSummary();
        $ids = array_values(array_filter(array_map('trim', explode(',', (string) $request->query('ids', '')))));
        if ($ids !== []) {
            $jobs = [];
            foreach (array_slice($ids, 0, 60) as $id) {
                $found = $store->find($id);
                if (! $found) {
                    // The job file no longer holds this push (overwritten or cleared). What it did is still in the push
                    // history, so show that instead of "Push status lost".
                    $found = \App\Services\Support\ImageMasterPushHistory::jobState($id);
                }
                $jobs[$id] = $found ? $store->toApiResponse($found) : null;
            }
            $payload['jobs'] = $jobs;
        }

        return response()->json($payload);
    }

    /** GET /image-master/auto-push: is Auto Push ON for this user? (the server is the source of truth) */
    public function autoPushState(Request $request, ImageMasterPushJobStore $store)
    {
        $user = $request->user();

        return response()->json(['enabled' => $user ? $store->autoPushEnabled((int) $user->id) : false]);
    }

    /**
     * POST /image-master/auto-push  { enabled }
     * Switching it OFF also takes this user's waiting automatic pushes out of the queue.
     */
    public function setAutoPush(Request $request, ImageMasterPushJobStore $store)
    {
        $data = $request->validate(['enabled' => 'required|boolean']);
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Not signed in.'], 401);
        }
        $on = (bool) $data['enabled'];
        $store->setAutoPush((int) $user->id, $on);
        $removed = $on ? 0 : $store->removeQueuedAutoFor((int) $user->id);
        Log::info('ImageMaster Auto Push switched', ['user' => $user->email, 'enabled' => $on, 'removed_waiting' => $removed]);

        return response()->json(['success' => true, 'enabled' => $on, 'removed' => $removed]);
    }

    /** POST /image-master/push/cancel  { id }: takes a waiting SKU out of the push queue. */
    public function cancelQueuedPush(Request $request, ImageMasterPushJobStore $store)
    {
        $id = trim((string) $request->input('id', ''));
        if ($id === '') {
            return response()->json(['success' => false, 'message' => 'Job id is required.'], 422);
        }
        $removed = $store->removeQueued($id);

        return response()->json([
            'success' => $removed,
            'message' => $removed ? 'Removed from the push queue.' : 'That push is no longer waiting (it already started or finished).',
        ], $removed ? 200 : 409);
    }

    /**
     * Validate push readiness without calling marketplace write APIs (where supported).
     *
     * @return array<string, mixed>
     */
    private function dryRunPushToRemote(string $marketplace, string $sku, array $imageUrls, string $mode = 'replace'): array
    {
        if ($imageUrls === [] && $mode === 'replace' && in_array($marketplace, ['shopify_main', 'shopify_pls', 'shopify_b5c'], true)) {
            return ['success' => true, 'message' => 'Dry run OK: would clear all Shopify images.'];
        }

        if ($imageUrls === []) {
            return ['success' => false, 'message' => 'No images to push.'];
        }

        try {
            switch ($marketplace) {
                case 'amazon':
                    return app(AmazonSpApiService::class)->dryRunUpdateImages($sku, $imageUrls);
                case 'reverb':
                    return app(ReverbApiService::class)->dryRunUpdateImages($sku, $imageUrls);
                case 'ebay':
                case 'ebay2':
                case 'ebay3':
                    return $this->dryRunEbayPush($marketplace, $sku, $imageUrls);
                default:
                    return $this->dryRunGenericPush($marketplace, $sku, $imageUrls);
            }
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage(), 'dry_run' => true];
        }
    }

    /**
     * @param  list<string>  $imageUrls
     * @return array{success: bool, message: string, dry_run?: bool}
     */
    private function dryRunGenericPush(string $marketplace, string $sku, array $imageUrls): array
    {
        $table = $this->marketplaceTableMap()[$marketplace] ?? null;
        if ($table && Schema::hasTable($table) && Schema::hasColumn($table, 'sku')) {
            $hasRow = DB::table($table)->where('sku', $sku)->exists();
            if (! $hasRow) {
                return [
                    'success' => false,
                    'message' => "Dry run: no {$marketplace} metrics row for SKU (listing may be missing).",
                    'dry_run' => true,
                ];
            }
        }

        foreach ($imageUrls as $url) {
            if (! preg_match('#^https?://#i', $url)) {
                return ['success' => false, 'message' => 'Dry run: invalid image URL (must be http/https).', 'dry_run' => true];
            }
        }

        return [
            'success' => true,
            'dry_run' => true,
            'message' => 'Dry run OK: would push '.count($imageUrls).' image(s) to '.($marketplace).'.',
        ];
    }

    /**
     * @param  list<string>  $imageUrls
     * @return array{success: bool, message: string, dry_run?: bool}
     */
    private function dryRunEbayPush(string $marketplace, string $sku, array $imageUrls): array
    {
        $tableMap = [
            'ebay' => 'ebay_metrics',
            'ebay2' => 'ebay_2_metrics',
            'ebay3' => 'ebay_3_metrics',
        ];
        $table = $tableMap[$marketplace] ?? null;
        if (! $table || ! Schema::hasTable($table)) {
            return ['success' => false, 'message' => 'Dry run: metrics table missing.', 'dry_run' => true];
        }

        $row = DB::table($table)->where('sku', $sku)->first();
        if (! $row) {
            return [
                'success' => true,
                'message' => 'Dry run: no eBay metrics row; listing resolved via API on live push.',
                'dry_run' => true,
            ];
        }

        foreach ($imageUrls as $url) {
            if (! preg_match('#^https?://#i', $url)) {
                return ['success' => false, 'message' => 'Dry run: invalid image URL.', 'dry_run' => true];
            }
        }

        return [
            'success' => true,
            'dry_run' => true,
            'message' => 'Dry run OK: would push '.count($imageUrls).' image(s) to '.$marketplace.'.',
        ];
    }

    private const SLOT_PROMPT_COUNT = 14;

    private function slotPromptKind(int $slot): string
    {
        return 'im_slot_'.str_pad((string) $slot, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Saved prompt text per image slot (1–14), shared by all users.
     */
    /** Default titles of image columns 3–14 (keep in sync with IM_SLOT_TITLES in image-master.blade.php). */
    private const SLOT_DEFAULT_TITLES = ['LIFESTYLE', 'SOLUTION', 'PERFORMANCE', 'DIMENSIONS', 'COMPATIBILITY', 'MATERIAL', 'ANGLES', 'UGC', "WHAT'S INCLUDED", 'HOW TO USE', 'USE CASES', 'TRUST'];

    private const AUDIT_ASSIGNEE_EMAIL = 'images3@5core.com';

    /**
     * Attach the live status of the linked Task Manager task to each audit entry.
     *
     * @param  array<string, list<array<string, mixed>>>  $bySku
     * @return array<string, list<array<string, mixed>>>
     */
    private function auditsWithTaskStatus(array $bySku): array
    {
        $ids = [];
        foreach ($bySku as $list) {
            foreach ($list as $a) {
                foreach (($a['details']['task_ids'] ?? []) as $id) {
                    $ids[(int) $id] = true;
                }
            }
        }
        $tasks = [];
        if ($ids !== [] && Schema::hasTable('tasks')) {
            try {
                foreach (DB::table('tasks')->whereIn('id', array_keys($ids))->get(['id', 'status', 'deleted_at']) as $t) {
                    $tasks[(int) $t->id] = $t->deleted_at ? 'Deleted' : (string) $t->status;
                }
            } catch (\Throwable $e) {
                Log::warning('ImageMaster audit task status failed', ['error' => $e->getMessage()]);
            }
        }
        foreach ($bySku as &$list) {
            foreach ($list as &$a) {
                $statuses = [];
                foreach (($a['details']['task_ids'] ?? []) as $id) {
                    $statuses[] = $tasks[(int) $id] ?? '';
                }
                $a['task_status'] = trim((string) ($statuses[0] ?? ''));
            }
            unset($a);
        }
        unset($list);

        return $bySku;
    }

    /**
     * POST /image-master/audit — create a Task Manager task for the SKU's image text audit
     * (assignor = the signed-in user, assignee = images3@5core.com) and log it as audit history.
     */
    public function auditCreate(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:255',
            'group' => 'nullable|string|max:255',
            'title' => 'required|string|max:1000',
            'priority' => 'nullable|in:low,normal,high',
            'etc_minutes' => 'nullable|integer|min:1|max:100000',
            'screenshots' => 'nullable|array|max:12',
            'screenshots.*' => 'image|mimes:jpeg,png,jpg,gif,webp|max:10240',
        ]);

        $user = $request->user();
        $assignee = User::query()->whereRaw('LOWER(email) = ?', [self::AUDIT_ASSIGNEE_EMAIL])->first();
        if (! $assignee) {
            return response()->json(['success' => false, 'message' => 'Assignee '.self::AUDIT_ASSIGNEE_EMAIL.' was not found in Users.'], 422);
        }

        $taskRequest = Request::create('/tasks', 'POST', [
            'group' => (string) ($validated['group'] ?? ''),
            'title' => $validated['title'],
            'priority' => $validated['priority'] ?? 'normal',
            'assignor_id' => $user->id,
            'assignee_ids' => [$assignee->id],
            'etc_minutes' => $validated['etc_minutes'] ?? 10,
            'tid' => now()->format('Y-m-d\TH:i'),
        ], [], $request->allFiles());
        $taskRequest->headers->set('Accept', 'application/json');
        $taskRequest->setUserResolver(static fn () => $user);

        try {
            $response = app(\App\Http\Controllers\TaskController::class)->store($taskRequest);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first() ?: 'Task validation failed.'], 422);
        } catch (\Throwable $e) {
            Log::error('ImageMaster audit task create failed', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Could not create the task: '.$e->getMessage()], 500);
        }

        $payload = method_exists($response, 'getData') ? (array) $response->getData(true) : [];
        if (empty($payload['success'])) {
            return response()->json(['success' => false, 'message' => (string) ($payload['message'] ?? 'Could not create the task.')], 500);
        }

        $taskIds = array_values(array_map('intval', (array) ($payload['task_ids'] ?? [])));
        ImageMasterActivityLog::record(
            (string) $validated['sku'],
            'audit',
            'Audit task: '.mb_substr($validated['title'], 0, 200),
            [
                'task_ids' => $taskIds,
                'title' => $validated['title'],
                'group' => (string) ($validated['group'] ?? ''),
                'assignee' => $assignee->email,
                'assignee_name' => $assignee->name,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Audit task created'.($taskIds ? ' (#'.implode(', #', $taskIds).')' : '').' and assigned to '.$assignee->email.'.',
            'task_ids' => $taskIds,
        ]);
    }

    /**
     * GET /image-master/active-channels
     * Active channels (channel_master, same source as the Active Channels pages) that Image Master can push to,
     * with their logo. Matched to the Image Master marketplace keys by channel name / alias.
     */
    public function activeChannels(): \Illuminate\Http\JsonResponse
    {
        $out = [];
        $others = [];
        try {
            if (Schema::hasTable('channel_master')) {
                $norm = static fn ($v) => strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $v));
                $hasLogo = Schema::hasColumn('channel_master', 'logo');
                $hasAlias = Schema::hasColumn('channel_master', 'alias');
                $cols = array_values(array_filter(['id', 'channel', $hasLogo ? 'logo' : null, $hasAlias ? 'alias' : null]));
                $rows = DB::table('channel_master')
                    ->whereRaw('LOWER(TRIM(status)) = ?', ['active'])
                    ->whereNotNull('channel')->where('channel', '!=', '')
                    ->orderBy('channel')
                    ->get($cols);

                // Extra spellings that differ from the registry label (eBay1 / eBay One, Temu1 …).
                $extra = [
                    'ebay' => ['ebay', 'ebay1', 'ebayone'], 'ebay2' => ['ebaytwo'], 'ebay3' => ['ebaythree'],
                    'temu' => ['temu', 'temu1', 'temuone'], 'temu2' => ['temutwo'], 'temu3' => ['temuthree'],
                    'amazon_fba' => ['amazonfba', 'fba'], 'macy' => ['macys', 'macy'],
                    'shopify_main' => ['shopifyb2c', 'shopifymain', 'shopify'], 'shopify_pls' => ['shopifypls', 'pls'],
                    'shopify_b5c' => ['business5core', 'b5c', 'shopifyb5c'], 'bestbuy' => ['bestbuy'],
                    'tiktok' => ['tiktokshop', 'tiktok'], 'tiktok2' => ['tiktokshop2', 'tiktok2'],
                ];
                $registry = app(\App\Services\Support\AllMarketplaceChannelRegistry::class);
                $byName = [];
                foreach ($rows as $r) {
                    foreach ([$r->channel ?? '', $hasAlias ? ($r->alias ?? '') : ''] as $name) {
                        $n = $norm($name);
                        if ($n !== '' && ! isset($byName[$n])) {
                            $byName[$n] = $r;
                        }
                    }
                }
                $matchedIds = [];
                foreach ($registry->channels(true) as $ch) {
                    $cands = array_merge([$norm($ch['label']), $norm($ch['key'])], $extra[$ch['key']] ?? []);
                    foreach ($cands as $cand) {
                        if (isset($byName[$cand])) {
                            $r = $byName[$cand];
                            $matchedIds[$r->id ?? spl_object_id($r)] = true;
                            if ($ch['image'] ?? false) {
                                $out[] = [
                                    'key' => $ch['key'],
                                    'label' => $ch['label'],
                                    'channel' => (string) $r->channel,
                                    'logo' => $hasLogo && ! empty($r->logo) ? '/storage/'.ltrim((string) $r->logo, '/') : null,
                                ];
                            }
                            break;
                        }
                    }
                }
                // Active channel-master channels with no image-push support: listed (read-only) so every channel is visible.
                foreach ($rows as $r) {
                    if (! isset($matchedIds[$r->id ?? spl_object_id($r)])) {
                        $others[] = [
                            'channel' => (string) $r->channel,
                            'logo' => $hasLogo && ! empty($r->logo) ? '/storage/'.ltrim((string) $r->logo, '/') : null,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ImageMaster activeChannels failed', ['error' => $e->getMessage()]);
        }

        return response()->json(['success' => true, 'channels' => $out, 'others' => $others]);
    }

    /**
     * GET /image-master/marketplace-health?sku=
     * Which marketplaces really work for image pushes (from the push history): per marketplace the counts of the
     * last 60 days, its newest result / success / failure with the message, and this SKU's own newest result.
     */
    public function marketplaceHealth(Request $request): \Illuminate\Http\JsonResponse
    {
        $sku = trim((string) $request->query('sku', ''));

        return response()->json([
            'success' => true,
            'days' => 60,
            'health' => (object) \App\Services\Support\ImageMasterPushHistory::marketplaceHealth($sku !== '' ? $sku : null, 60),
        ]);
    }

    /**
     * GET /image-master/failed-skus?days=
     * SKUs whose newest image push to a marketplace failed, per marketplace, with the reason.
     */
    public function failedSkus(Request $request): \Illuminate\Http\JsonResponse
    {
        $days = max(1, min(365, (int) $request->query('days', 90)));
        $byMp = \App\Services\Support\ImageMasterPushHistory::failedByMarketplace($days);

        $channels = [];
        foreach ($byMp as $mp => $rows) {
            $channels[] = ['key' => (string) $mp, 'count' => count($rows), 'rows' => $rows];
        }
        usort($channels, fn ($a, $b) => $b['count'] <=> $a['count']);

        return response()->json([
            'success' => true,
            'days' => $days,
            'total' => array_sum(array_column($channels, 'count')),
            'channels' => $channels,
            'cleared_at' => \App\Services\Support\ImageMasterPushHistory::failedClearedAt(),
        ]);
    }

    /**
     * POST /image-master/failed-skus/clear
     * Empties the failed-updates list: only failures recorded from now on are listed. The push history stays.
     */
    public function failedSkusClear(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            $at = \App\Services\Support\ImageMasterPushHistory::clearFailedList();
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
        Log::info('ImageMaster failed-updates list cleared', ['at' => $at, 'user' => $request->user()?->name]);

        return response()->json(['success' => true, 'cleared_at' => $at]);
    }

    private const FLAG_DEFAULT_TYPES = ['Missing', 'Wrong details', 'Need improvement'];

    /** Error types for flagged images: the defaults plus any added from the editor (stored once, shared by everyone). */
    private function flagTypes(): array
    {
        $types = self::FLAG_DEFAULT_TYPES;
        try {
            if (Schema::hasTable('product_raw_image_ai_prompts')) {
                $raw = ProductRawImageAiPrompt::query()->where('kind', 'im_flag_types')->value('prompt');
                $extra = is_string($raw) ? json_decode($raw, true) : [];
                foreach (is_array($extra) ? $extra : [] as $t) {
                    $t = trim((string) $t);
                    if ($t !== '' && ! in_array(mb_strtolower($t), array_map('mb_strtolower', $types), true)) {
                        $types[] = $t;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ImageMaster flag types failed', ['error' => $e->getMessage()]);
        }

        return $types;
    }

    /** GET /image-master/flags?sku= — flagged images of one SKU + the error types list. */
    public function flagsGet(Request $request): \Illuminate\Http\JsonResponse
    {
        $sku = trim((string) $request->query('sku', ''));
        $flags = [];
        try {
            if ($sku !== '' && Schema::hasTable('image_master_image_flags')) {
                foreach (DB::table('image_master_image_flags')->where('sku', $sku)->get(['url', 'error_type']) as $r) {
                    $flags[] = ['url' => (string) $r->url, 'type' => (string) ($r->error_type ?? '')];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ImageMaster flags failed', ['error' => $e->getMessage()]);
        }

        return response()->json(['success' => true, 'flags' => $flags, 'types' => $this->flagTypes()]);
    }

    /** POST /image-master/flag — tick / untick the red-triangle flag on one image and set its error type. */
    public function flagSave(Request $request): \Illuminate\Http\JsonResponse
    {
        $v = $request->validate([
            'sku' => 'required|string|max:255',
            'url' => 'required|string|max:2000',
            'flagged' => 'required|boolean',
            'type' => 'nullable|string|max:120',
        ]);
        if (! Schema::hasTable('image_master_image_flags')) {
            return response()->json(['success' => false, 'message' => 'Flag storage is missing (run migrations).'], 500);
        }

        $hash = sha1($v['url']);
        try {
            if (! $v['flagged']) {
                DB::table('image_master_image_flags')->where('sku', $v['sku'])->where('url_hash', $hash)->delete();
            } else {
                $user = $request->user();
                $now = now();
                $exists = DB::table('image_master_image_flags')->where('sku', $v['sku'])->where('url_hash', $hash)->exists();
                $data = [
                    'url' => $v['url'],
                    'error_type' => trim((string) ($v['type'] ?? '')) ?: null,
                    'user_id' => $user?->id,
                    'user_name' => $user?->name,
                    'updated_at' => $now,
                ];
                if ($exists) {
                    DB::table('image_master_image_flags')->where('sku', $v['sku'])->where('url_hash', $hash)->update($data);
                } else {
                    DB::table('image_master_image_flags')->insert($data + ['sku' => $v['sku'], 'url_hash' => $hash, 'created_at' => $now]);
                }
            }
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }

        return response()->json(['success' => true]);
    }

    /** POST /image-master/flag-types — add a new error type to the dropdown. */
    public function flagTypeAdd(Request $request): \Illuminate\Http\JsonResponse
    {
        $v = $request->validate(['name' => 'required|string|max:60']);
        $name = trim($v['name']);
        if ($name === '') {
            return response()->json(['success' => false, 'message' => 'Enter a name.'], 422);
        }
        if (! Schema::hasTable('product_raw_image_ai_prompts')) {
            return response()->json(['success' => false, 'message' => 'Storage table is missing (run migrations).'], 500);
        }
        $types = $this->flagTypes();
        if (! in_array(mb_strtolower($name), array_map('mb_strtolower', $types), true)) {
            $extra = array_values(array_diff($types, self::FLAG_DEFAULT_TYPES));
            $extra[] = $name;
            try {
                ProductRawImageAiPrompt::query()->updateOrCreate(['kind' => 'im_flag_types'], ['prompt' => json_encode($extra, JSON_UNESCAPED_UNICODE)]);
            } catch (\Throwable $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
            }
        }

        return response()->json(['success' => true, 'types' => $this->flagTypes(), 'name' => $name]);
    }

    private function slotNameKind(int $slot): string
    {
        return 'im_name_'.str_pad((string) $slot, 2, '0', STR_PAD_LEFT);
    }

    /**
     * POST /image-master/slot-names — rename an image column (Hero 1, Hero 2, 3 … 14) for everyone.
     * An empty name resets the column to its default title.
     */
    public function saveSlotName(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'slot' => 'required|integer|min:1|max:'.self::SLOT_PROMPT_COUNT,
            'name' => 'nullable|string|max:24',
        ]);

        if (! Schema::hasTable('product_raw_image_ai_prompts')) {
            return response()->json(['success' => false, 'message' => 'Storage table is missing (run migrations).'], 500);
        }

        $slot = (int) $validated['slot'];
        $default = $slot === 1 ? 'Hero 1' : ($slot === 2 ? 'Hero 2' : (self::SLOT_DEFAULT_TITLES[$slot - 3] ?? (string) $slot));
        $name = trim((string) ($validated['name'] ?? ''));
        $kind = $this->slotNameKind($slot);

        try {
            if ($name === '' || $name === $default) {
                ProductRawImageAiPrompt::query()->where('kind', $kind)->delete();
            } else {
                ProductRawImageAiPrompt::query()->updateOrCreate(['kind' => $kind], ['prompt' => $name]);
            }
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }

        return response()->json(['success' => true]);
    }

    /**
     * GET /image-master/sku-text?sku=
     * Read-only specifications (Technical Specifications master) and descriptions (Description master)
     * of one SKU, for the Specs / Desc modals on Image Master.
     */
    public function skuText(Request $request): \Illuminate\Http\JsonResponse
    {
        $sku = trim((string) $request->query('sku', ''));
        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU is required.'], 422);
        }

        $columns = ['sku', 'parent', 'title150', 'product_description', 'description_1500', 'description_1000', 'description_800', 'description_600', 'description_v2_specifications'];
        $columns = array_values(array_filter($columns, static fn ($c) => Schema::hasColumn('product_master', $c)));

        $product = ProductMaster::query()->where('sku', $sku)->first($columns);
        if (! $product) {
            return response()->json(['success' => false, 'message' => 'SKU not found.'], 404);
        }

        $specs = [];
        $raw = $product->description_v2_specifications ?? null;
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        foreach (is_array($raw) ? $raw : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $key = trim((string) ($row['key'] ?? $row['Key'] ?? ''));
            $value = trim((string) ($row['value'] ?? $row['Value'] ?? ''));
            if ($key !== '' || $value !== '') {
                $specs[] = ['key' => $key, 'value' => $value];
            }
        }

        $descriptions = [];
        foreach ([
            'product_description' => 'Description',
            'description_1500' => '1500 characters',
            'description_1000' => '1000 characters',
            'description_800' => '800 characters',
            'description_600' => '600 characters',
        ] as $col => $label) {
            $text = trim((string) ($product->{$col} ?? ''));
            if ($text !== '') {
                $descriptions[] = ['label' => $label, 'text' => $text];
            }
        }

        return response()->json([
            'success' => true,
            'sku' => $product->sku,
            'parent' => $product->parent,
            'title' => $product->title150,
            'specs' => $specs,
            'descriptions' => $descriptions,
        ]);
    }

    public function slotPrompts(): \Illuminate\Http\JsonResponse
    {
        $out = [];
        try {
            if (Schema::hasTable('product_raw_image_ai_prompts')) {
                $kinds = [];
                for ($i = 1; $i <= self::SLOT_PROMPT_COUNT; $i++) {
                    $kinds[$this->slotPromptKind($i)] = $i;
                }
                foreach (ProductRawImageAiPrompt::query()->whereIn('kind', array_keys($kinds))->get() as $row) {
                    $out[$kinds[$row->kind]] = (string) $row->prompt;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ImageMaster slotPrompts failed', ['error' => $e->getMessage()]);
        }

        $names = [];
        try {
            if (Schema::hasTable('product_raw_image_ai_prompts')) {
                $kinds = [];
                for ($i = 1; $i <= self::SLOT_PROMPT_COUNT; $i++) {
                    $kinds[$this->slotNameKind($i)] = $i;
                }
                foreach (ProductRawImageAiPrompt::query()->whereIn('kind', array_keys($kinds))->get() as $row) {
                    $names[$kinds[$row->kind]] = (string) $row->prompt;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ImageMaster slot names failed', ['error' => $e->getMessage()]);
        }

        return response()->json(['success' => true, 'prompts' => (object) $out, 'names' => (object) $names]);
    }

    public function saveSlotPrompt(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'slot' => 'required|integer|min:1|max:'.self::SLOT_PROMPT_COUNT,
            'prompt' => 'nullable|string|max:20000',
        ]);

        if (! Schema::hasTable('product_raw_image_ai_prompts')) {
            return response()->json(['success' => false, 'message' => 'Prompt storage table is missing (run migrations).'], 500);
        }

        $kind = $this->slotPromptKind((int) $validated['slot']);
        $prompt = trim((string) ($validated['prompt'] ?? ''));

        try {
            if ($prompt === '') {
                ProductRawImageAiPrompt::query()->where('kind', $kind)->delete();
            } else {
                ProductRawImageAiPrompt::query()->updateOrCreate(['kind' => $kind], ['prompt' => $prompt]);
            }
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }

        return response()->json(['success' => true, 'message' => $prompt === '' ? 'Prompt cleared.' : 'Prompt saved.']);
    }

    private function aiEditFolder(string $sku): string
    {
        return 'image-master-ai/'.(preg_replace('/[^a-zA-Z0-9_\- ]/', '_', $sku) ?: 'sku').'/';
    }

    private function savedSlotPrompt(int $slot): string
    {
        try {
            if (Schema::hasTable('product_raw_image_ai_prompts')) {
                return trim((string) ProductRawImageAiPrompt::query()->where('kind', $this->slotPromptKind($slot))->value('prompt'));
            }
        } catch (\Throwable $e) {
            //
        }

        return '';
    }

    /**
     * Generate a new version of one of the SKU's images from a prompt (Nano Banana). Nothing is
     * changed on the product until aiEditApply() is called.
     */
    public function aiEditGenerate(Request $request): \Illuminate\Http\JsonResponse
    {
        $v = $request->validate([
            'sku' => 'required|string|max:255',
            'slot' => 'required|integer|min:1|max:'.self::PM_MAX_IMAGES,
            'prompt' => 'nullable|string|max:20000',
        ]);
        $sku = $this->normalizeSku($v['sku']);
        $slot = (int) $v['slot'];

        $product = ProductMaster::query()->where('sku', $sku)->first();
        $url = $this->productMasterImageArray($product)[$slot - 1] ?? null;
        if (! $url) {
            return response()->json(['success' => false, 'message' => 'This SKU has no image in that column.'], 422);
        }

        $prompt = trim((string) ($v['prompt'] ?? ''));
        if ($prompt === '') {
            $prompt = $this->savedSlotPrompt($slot);
        }
        if ($prompt === '') {
            return response()->json(['success' => false, 'message' => 'No prompt saved for this image. Write one first.'], 422);
        }

        $src = $this->fetchImageForDownload($url);
        if (isset($src['error'])) {
            return response()->json(['success' => false, 'message' => $src['error']], 422);
        }

        @set_time_limit(240);
        try {
            $out = app(\App\Services\RawImagesAiImageService::class)->editWithNanoBanana($src['bytes'], $prompt);
        } catch (\Throwable $e) {
            Log::warning('ImageMaster aiEditGenerate failed', ['sku' => $sku, 'slot' => $slot, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => $e->getMessage()], 502);
        }

        $path = $this->aiEditFolder($sku).'slot'.$slot.'_'.uniqid().'.jpg';
        Storage::disk('public')->put($path, $out);

        return response()->json([
            'success' => true,
            'path' => $path,
            'preview_url' => url('/storage/'.$path),
            'prompt' => $prompt,
        ]);
    }

    /**
     * Replace the SKU's image in the given column with a generated image (overwrites the old one).
     */
    public function aiEditApply(Request $request): \Illuminate\Http\JsonResponse
    {
        $v = $request->validate([
            'sku' => 'required|string|max:255',
            'slot' => 'required|integer|min:1|max:'.self::PM_MAX_IMAGES,
            'path' => 'required|string|max:500',
            'prompt' => 'nullable|string|max:20000',
        ]);
        $sku = $this->normalizeSku($v['sku']);
        $slot = (int) $v['slot'];
        $path = (string) $v['path'];

        if (! str_starts_with($path, $this->aiEditFolder($sku)) || str_contains($path, '..') || ! Storage::disk('public')->exists($path)) {
            return response()->json(['success' => false, 'message' => 'Generated image not found. Generate again.'], 422);
        }

        $product = ProductMaster::query()->where('sku', $sku)->first();
        if (! $product) {
            return response()->json(['success' => false, 'message' => 'Product not found'], 404);
        }

        // Image Master lists non-empty images in order, so slot N is the Nth non-empty image column.
        $columns = [];
        for ($i = 1; $i <= self::PM_MAX_IMAGES; $i++) {
            if (Schema::hasColumn('product_master', 'image'.$i) && trim((string) ($product->{'image'.$i} ?? '')) !== '') {
                $columns[] = 'image'.$i;
            }
        }
        if ($columns === [] && trim((string) ($product->main_image ?? '')) !== '' && $slot === 1) {
            $columns = ['image1'];
        }
        $target = $columns[$slot - 1] ?? null;
        if ($target === null) {
            return response()->json(['success' => false, 'message' => 'This SKU has no image in that column.'], 422);
        }

        $bytes = (string) Storage::disk('public')->get($path);
        $newUrl = url('/storage/'.$path);
        try {
            $cdn = app(ShopifyApiService::class)->uploadImageToShopifyCdn($bytes, 'ai_'.$slot.'_'.uniqid().'.jpg', 'image/jpeg');
            if (($cdn['success'] ?? false) && ! empty($cdn['url'])) {
                $newUrl = (string) $cdn['url'];
            }
        } catch (\Throwable $e) {
            Log::warning('ImageMaster aiEditApply: CDN upload failed, using local URL', ['sku' => $sku, 'error' => $e->getMessage()]);
        }

        $previous = trim((string) ($product->{$target} ?? ''));
        $product->{$target} = $newUrl;
        if ($slot === 1) {
            $product->main_image = $newUrl;
        }
        $product->save();

        ImageMasterActivityLog::record(
            $sku,
            'edit',
            'Image '.$slot.' replaced with a Nano Banana AI edit',
            ['slot' => $slot, 'column' => $target, 'before' => $previous, 'after' => $newUrl, 'prompt' => $v['prompt'] ?? null]
        );

        return response()->json(['success' => true, 'message' => 'Image '.$slot.' replaced.', 'url' => $newUrl]);
    }

    /**
     * Save ordered URLs to Product Master image1–image20 and main_image.
     */
    public function saveProductMasterImages(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:255',
            'images' => 'present|array|max:'.self::PM_MAX_IMAGES,
            'images.*' => 'nullable|string|max:2048',
            'main_by_marketplace' => 'nullable|array',
            'main_by_marketplace.*' => 'integer|min:0|max:'.self::PM_MAX_IMAGES,
            'removed_urls' => 'nullable|array|max:100',
            'removed_urls.*' => 'nullable|string|max:2048',
        ]);
        $sku = $this->normalizeSku($validated['sku']);
        $images = $this->normalizeStorageUrlsForImageMasterMetrics(
            array_values(array_slice($validated['images'], 0, self::PM_MAX_IMAGES))
        );
        $mainByMarketplace = $this->sanitizeMainByMarketplace(
            $validated['main_by_marketplace'] ?? [],
            count($images)
        );

        $product = ProductMaster::query()->where('sku', $sku)->first();
        if (! $product) {
            return response()->json(['success' => false, 'message' => 'Product not found'], 404);
        }

        $oldImages = $this->productMasterImageArray($product);
        $oldMainRaw = Schema::hasColumn('product_master', 'image_main_by_marketplace_json')
            ? (string) ($product->image_main_by_marketplace_json ?? '')
            : '';

        for ($i = 0; $i < self::PM_MAX_IMAGES; $i++) {
            $col = 'image'.($i + 1);
            $product->{$col} = $images[$i] ?? null;
        }
        $product->main_image = $images[0] ?? null;
        if (Schema::hasColumn('product_master', 'image_main_by_marketplace_json')) {
            $product->image_main_by_marketplace_json = $mainByMarketplace === []
                ? null
                : json_encode($mainByMarketplace, JSON_UNESCAPED_SLASHES);
        }

        try {
            $product->save();

            $this->logImageChanges($sku, $oldImages, $images, $oldMainRaw, $mainByMarketplace);

            // Clean up images the user removed in the modal — local file, DB row, and Shopify CDN
            // file. Heavily guarded (see purgeRemovedSkuImages) so a kept image can never be deleted.
            $purged = $this->purgeRemovedSkuImages($sku, $validated['removed_urls'] ?? [], $images);

            return response()->json([
                'success' => true,
                'message' => 'Product Master images saved.'.($purged > 0 ? " Removed {$purged} image(s)." : ''),
                'image_main_by_marketplace' => $mainByMarketplace,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Record what changed between the previously saved and newly saved image sets.
     *
     * @param  list<string>  $old
     * @param  list<string>  $new
     * @param  array<string, int>  $newMainByMarketplace
     */
    private function logImageChanges(string $sku, array $old, array $new, string $oldMainRaw, array $newMainByMarketplace): void
    {
        $oldKeys = $this->normalizedImageArray($old);
        $newKeys = $this->normalizedImageArray($new);

        $added = [];
        foreach ($new as $i => $url) {
            if (! in_array($newKeys[$i], $oldKeys, true)) {
                $added[] = $url;
            }
        }
        $removed = [];
        foreach ($old as $i => $url) {
            if (! in_array($oldKeys[$i], $newKeys, true)) {
                $removed[] = $url;
            }
        }

        $parts = [];
        if ($added !== []) {
            $parts[] = 'added '.count($added);
        }
        if ($removed !== []) {
            $parts[] = 'removed '.count($removed);
        }

        $reordered = $added === [] && $removed === [] && $oldKeys !== $newKeys;
        if ($reordered) {
            $parts[] = 'reordered';
        } elseif ($added !== [] || $removed !== []) {
            $keptOld = array_values(array_filter($oldKeys, fn ($k) => in_array($k, $newKeys, true)));
            $keptNew = array_values(array_filter($newKeys, fn ($k) => in_array($k, $oldKeys, true)));
            if ($keptOld !== $keptNew) {
                $parts[] = 'reordered';
            }
        }
        if (($oldKeys[0] ?? null) !== ($newKeys[0] ?? null) && $newKeys !== [] && $oldKeys !== []) {
            $parts[] = 'main image changed';
        }

        $oldMain = $this->decodeImageMainByMarketplaceJson($oldMainRaw);
        if ($oldMain != $newMainByMarketplace) {
            $parts[] = 'per-marketplace main image changed';
        }

        if ($parts === []) {
            return;
        }

        $action = match (true) {
            count($parts) > 1 => 'edit',
            $added !== [] => 'add',
            $removed !== [] => 'remove',
            $reordered => 'reorder',
            default => 'edit',
        };

        ImageMasterActivityLog::record(
            $sku,
            $action,
            ucfirst(implode(', ', $parts)).'. '.count($new).' image(s) now (was '.count($old).').',
            ['added' => $added, 'removed' => $removed, 'before' => $old, 'after' => $new]
        );
    }

    /**
     * Upload files to public disk under products/{sku}/, persist to product_images, return URLs.
     */
    public function uploadImages(Request $request)
    {
        $validated = $request->validate([
            'sku'    => 'required|string|max:255',
            'files'  => 'required|array|min:1|max:'.self::PM_MAX_IMAGES,
            'files.*' => 'file|mimes:jpg,jpeg,png,webp|max:10240',
        ]);

        $sku     = $this->normalizeSku($validated['sku']);
        $safeSku = preg_replace('/[^a-zA-Z0-9_\- ]/', '_', $sku);
        $folder  = "products/{$safeSku}";

        $urls    = [];
        $records = [];
        $now     = now();
        $shopify = app(ShopifyApiService::class);

        foreach ($request->file('files', []) as $file) {
            if (! $file) {
                continue;
            }

            $originalName = $file->getClientOriginalName();
            $baseName     = preg_replace('/[^A-Za-z0-9._-]+/', '_', pathinfo($originalName, PATHINFO_FILENAME)) ?: 'image';

            // Validate + normalize: enforce Shopify's 20-megapixel limit (downscale if over) so the
            // image is accepted by every marketplace. Skip files that are not valid images.
            $bytes = (string) @file_get_contents($file->getRealPath());
            $bytes = $shopify->downscaleImageBytes($bytes);
            $info  = $bytes !== '' ? @getimagesizefromstring($bytes) : false;
            if ($info === false) {
                Log::warning('Image Master upload: skipped invalid/unreadable image', ['sku' => $sku, 'file' => $originalName]);
                continue;
            }
            $mime      = $info['mime'] ?: ($file->getClientMimeType() ?: 'image/jpeg');
            $extByMime = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
            $extension = $extByMime[strtolower($mime)] ?? (strtolower($file->getClientOriginalExtension()) ?: 'jpg');
            $uniqueName = $baseName.'_'.uniqid().'.'.$extension;

            // Keep a (normalized) local copy as a fallback, but the marketplace-facing URL must be a
            // public CDN URL — a self-hosted /storage URL cannot be fetched by Reverb (and other
            // URL-fetching marketplaces), which is why newly uploaded images failed to push.
            $path = $folder.'/'.$uniqueName;
            Storage::disk('public')->put($path, $bytes);
            $localUrl = $this->normalizeStorageUrlsForImageMasterMetrics([asset('storage/'.$path)])[0] ?? asset('storage/'.$path);

            $cdnUrl    = null;
            $cdnFileId = null;
            try {
                $cdn = $shopify->uploadImageToShopifyCdn($bytes, $uniqueName, $mime);
                if (($cdn['success'] ?? false) && ! empty($cdn['url'])) {
                    $cdnUrl    = $cdn['url'];
                    $cdnFileId = $cdn['file_id'] ?? null;
                } else {
                    Log::warning('Image Master upload: Shopify CDN upload failed; using local URL', [
                        'sku' => $sku, 'file' => $originalName, 'error' => $cdn['message'] ?? 'unknown',
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('Image Master upload: Shopify CDN upload threw; using local URL', [
                    'sku' => $sku, 'file' => $originalName, 'error' => $e->getMessage(),
                ]);
            }

            $url = $cdnUrl ?: $localUrl;

            $record = ProductImage::create([
                'sku'           => $sku,
                'image_path'    => $path,
                'cdn_url'       => $cdnUrl,
                'cdn_file_id'   => $cdnFileId,
                'original_name' => $originalName,
                'file_size'     => strlen($bytes),
                'mime_type'     => $mime,
                'created_at'    => $now,
            ]);

            $urls[]  = $url;
            $records[] = [
                'id'    => $record->id,
                'url'   => $url,
                'name'  => $originalName,
            ];
        }

        if ($records !== []) {
            $names = array_map(fn ($r) => $r['name'], $records);
            ImageMasterActivityLog::record(
                $sku,
                'upload',
                'Uploaded '.count($records).' image(s): '.mb_substr(implode(', ', $names), 0, 300),
                ['files' => $names, 'urls' => $urls]
            );
        }

        return response()->json([
            'success' => true,
            'urls'    => $urls,
            'images'  => $records,
        ]);
    }

    /**
     * GET /image-master/download?url=...&sku=...&n=3 — download one image of the Edit images window.
     */
    public function downloadImage(Request $request)
    {
        $data = $request->validate([
            'url' => 'required|string|max:2000',
            'sku' => 'nullable|string|max:255',
            'n' => 'nullable|integer|min:1|max:99',
        ]);

        $image = $this->fetchImageForDownload($data['url']);
        if (isset($image['error'])) {
            return response()->json(['success' => false, 'message' => $image['error']], 422);
        }

        $name = $this->downloadBaseName((string) ($data['sku'] ?? ''), (int) ($data['n'] ?? 1)).'.'.$image['ext'];

        return response($image['bytes'], 200, [
            'Content-Type' => $image['mime'],
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Content-Length' => (string) strlen($image['bytes']),
        ]);
    }

    /**
     * POST /image-master/download-zip — every image of the Edit images window in one ZIP, in the shown order.
     */
    public function downloadImagesZip(Request $request)
    {
        $data = $request->validate([
            'sku' => 'nullable|string|max:255',
            'urls' => 'required|array|min:1|max:'.self::PM_MAX_IMAGES,
            'urls.*' => 'required|string|max:2000',
        ]);
        if (! class_exists(\ZipArchive::class)) {
            return response()->json(['success' => false, 'message' => 'The ZIP extension is not installed on the server.'], 500);
        }

        @set_time_limit(300);
        $zipPath = tempnam(sys_get_temp_dir(), 'imgzip');
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::OVERWRITE | \ZipArchive::CREATE) !== true) {
            return response()->json(['success' => false, 'message' => 'Could not create the ZIP file.'], 500);
        }

        $added = 0;
        $failed = [];
        foreach (array_values($data['urls']) as $index => $url) {
            $image = $this->fetchImageForDownload($url);
            if (isset($image['error'])) {
                $failed[] = 'Image '.($index + 1).': '.$image['error'];

                continue;
            }
            $zip->addFromString($this->downloadBaseName((string) ($data['sku'] ?? ''), $index + 1).'.'.$image['ext'], $image['bytes']);
            $added++;
        }
        if ($failed !== [] && $added > 0) {
            $zip->addFromString('not_downloaded.txt', implode("\n", $failed));
        }
        $zip->close();

        if ($added === 0) {
            @unlink($zipPath);

            return response()->json(['success' => false, 'message' => 'No image could be downloaded. '.implode(' ', array_slice($failed, 0, 3))], 422);
        }

        $name = trim(preg_replace('/[^A-Za-z0-9_\-]+/', '_', (string) ($data['sku'] ?? '')), '_') ?: 'images';

        return response()->download($zipPath, $name.'_images.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend(true);
    }

    private function downloadBaseName(string $sku, int $number): string
    {
        $safe = trim(preg_replace('/[^A-Za-z0-9_\-]+/', '_', $sku), '_');

        return ($safe !== '' ? $safe : 'image').'_'.str_pad((string) max(1, $number), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Bytes of an image link for download. Images stored on this server are read from the public disk; other links
     * are fetched from the internet (never from the server's own network). The file must be a real image.
     *
     * @return array{bytes: string, mime: string, ext: string}|array{error: string}
     */
    private function fetchImageForDownload(string $url): array
    {
        $url = trim($url);
        $parts = parse_url($url);
        if ($parts === false || $url === '') {
            return ['error' => 'Invalid image link.'];
        }

        $bytes = '';
        $path = rawurldecode((string) ($parts['path'] ?? ''));
        if (str_starts_with($path, '/storage/') && ! str_contains($path, '..') && (! isset($parts['host']) || $this->isOwnHost((string) $parts['host']))) {
            $relative = substr($path, strlen('/storage/'));
            $disk = Storage::disk('public');
            if (! $disk->exists($relative)) {
                return ['error' => 'The image file is missing on the server.'];
            }
            $bytes = (string) $disk->get($relative);
        } else {
            if (str_starts_with($url, '//')) {
                $url = 'https:'.$url;
                $parts = parse_url($url) ?: [];
            }
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = (string) ($parts['host'] ?? '');
            if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
                return ['error' => 'Invalid image link.'];
            }
            $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
            if ($ips === []) {
                return ['error' => 'The image host could not be found.'];
            }
            foreach ($ips as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    return ['error' => 'This image link is not allowed.'];
                }
            }
            try {
                $response = Http::timeout(30)->connectTimeout(10)
                    ->withOptions(['allow_redirects' => false])
                    ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; ImageMasterDownload/1.0)'])
                    ->get($url);
            } catch (\Throwable $e) {
                return ['error' => 'The image could not be downloaded ('.$e->getMessage().').'];
            }
            if (! $response->successful()) {
                return ['error' => 'The image host answered '.$response->status().'.'];
            }
            $bytes = (string) $response->body();
        }

        if ($bytes === '' || strlen($bytes) > 40 * 1024 * 1024) {
            return ['error' => 'The image is empty or too large.'];
        }
        $info = @getimagesizefromstring($bytes);
        if ($info === false) {
            return ['error' => 'The link is not an image.'];
        }
        $mime = (string) ($info['mime'] ?? 'image/jpeg');
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][strtolower($mime)] ?? 'jpg';

        return ['bytes' => $bytes, 'mime' => $mime, 'ext' => $ext];
    }

    private function isOwnHost(string $host): bool
    {
        $host = strtolower($host);
        $own = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            || ($own !== '' && $host === $own)
            || $host === strtolower((string) request()->getHost());
    }

    /**
     * Return all locally stored images for a SKU (from product_images table).
     */
    public function getSkuImages(Request $request)
    {
        $sku = $this->normalizeSku($request->get('sku', ''));
        if ($sku === '') {
            return response()->json(['success' => false, 'images' => []]);
        }

        $images = ProductImage::where('sku', $sku)
            ->orderBy('id')
            ->get()
            ->map(fn (ProductImage $img) => [
                'id'   => $img->id,
                'url'  => $this->normalizeStorageUrlsForImageMasterMetrics([asset('storage/'.$img->image_path)])[0] ?? asset('storage/'.$img->image_path),
                'name' => $img->original_name ?? basename($img->image_path),
                'path' => $img->image_path,
            ])
            ->values();

        return response()->json(['success' => true, 'images' => $images]);
    }

    /**
     * Delete a stored SKU image from DB and disk.
     */
    public function deleteSkuImage(Request $request, int $id)
    {
        $image = ProductImage::find($id);
        if (! $image) {
            return response()->json(['success' => false, 'message' => 'Not found'], 404);
        }

        // Remove the CDN copy too (by stored file id, or fall back to resolving from the URL).
        $cdnRef = $image->cdn_file_id ?: $image->cdn_url;
        if (! empty($cdnRef)) {
            try {
                if (! app(ShopifyApiService::class)->deleteCdnFile((string) $cdnRef)) {
                    Log::warning('Image Master delete: CDN file not removed', ['id' => $id, 'cdn' => $cdnRef]);
                }
            } catch (\Throwable $e) {
                Log::warning('Image Master delete: CDN delete threw', ['id' => $id, 'error' => $e->getMessage()]);
            }
        }

        if (! empty($image->image_path)) {
            Storage::disk('public')->delete($image->image_path);
        }
        $deletedSku = (string) $image->sku;
        $deletedName = (string) ($image->original_name ?: basename((string) $image->image_path));
        $image->delete();
        ImageMasterActivityLog::record($deletedSku, 'delete', 'Deleted stored image '.$deletedName, ['file' => $deletedName]);

        return response()->json(['success' => true]);
    }

    /**
     * Delete images the user removed in the modal (called from Save) — local file + DB row +
     * Shopify CDN file. A wrong delete is unrecoverable, so EVERY condition must hold before
     * deleting any row:
     *   1. the product_images row belongs to THIS sku;
     *   2. the row matches a URL the user actually removed (by cdn_url, or local file basename);
     *   3. the row's image is NOT in the final saved set.
     * Anything failing all three is skipped (logged), never deleted.
     *
     * @param  list<string>  $removedUrls  URLs the user removed this session
     * @param  list<string>  $keptImages   the final saved image URLs (must never be deleted)
     */
    private function purgeRemovedSkuImages(string $sku, array $removedUrls, array $keptImages): int
    {
        $removedUrls = array_values(array_filter(array_map('trim', $removedUrls), fn ($s) => $s !== ''));
        if ($removedUrls === [] || ! Schema::hasTable('product_images')) {
            return 0;
        }

        $kept = [];
        foreach ($keptImages as $u) {
            $kept[strtok((string) $u, '?')] = true;
        }
        $removed = [];
        foreach ($removedUrls as $u) {
            $removed[strtok((string) $u, '?')] = true;
        }

        $deleted = 0;
        foreach (ProductImage::where('sku', $sku)->get() as $img) {
            $cdn  = $img->cdn_url ? strtok((string) $img->cdn_url, '?') : '';
            $base = $img->image_path ? basename((string) $img->image_path) : '';

            // (2) must match a removed URL (by cdn_url or local basename)
            $matchesRemoved = ($cdn !== '' && isset($removed[$cdn]));
            if (! $matchesRemoved && $base !== '') {
                foreach (array_keys($removed) as $r) {
                    if (str_contains($r, $base)) {
                        $matchesRemoved = true;
                        break;
                    }
                }
            }
            if (! $matchesRemoved) {
                continue;
            }

            // (3) NEVER delete a row whose image is still in the saved/kept set
            $stillKept = ($cdn !== '' && isset($kept[$cdn]));
            if (! $stillKept && $base !== '') {
                foreach (array_keys($kept) as $k) {
                    if (str_contains($k, $base)) {
                        $stillKept = true;
                        break;
                    }
                }
            }
            if ($stillKept) {
                Log::warning('Image Master purge: skipped (image still in saved set)', ['sku' => $sku, 'id' => $img->id]);
                continue;
            }

            $cdnRef = $img->cdn_file_id ?: $img->cdn_url;
            $cdnResult = 'none'; // none = no CDN ref to delete
            if (! empty($cdnRef)) {
                try {
                    $cdnResult = app(ShopifyApiService::class)->deleteCdnFile((string) $cdnRef) ? 'deleted' : 'not_found';
                } catch (\Throwable $e) {
                    $cdnResult = 'error';
                    Log::warning('Image Master purge: CDN delete threw', ['id' => $img->id, 'ref' => (string) $cdnRef, 'error' => $e->getMessage()]);
                }
                if ($cdnResult === 'not_found') {
                    Log::warning('Image Master purge: CDN file NOT deleted (not found / no deletedFileIds)', ['id' => $img->id, 'ref' => (string) $cdnRef]);
                }
            }
            if (! empty($img->image_path)) {
                Storage::disk('public')->delete($img->image_path);
            }
            $imgId = $img->id;
            $imgCdn = $img->cdn_url;
            $img->delete();
            $deleted++;
            Log::info('Image Master purge: removed image', ['sku' => $sku, 'id' => $imgId, 'cdn' => $imgCdn, 'cdn_delete' => $cdnResult]);
        }

        return $deleted;
    }

    /**
     * @return array{success: bool, message: string}
     */
    private function pushImagesToRemote(string $marketplace, string $sku, array $imageUrls, string $mode = 'replace'): array
    {
        try {
            switch ($marketplace) {
                case 'ebay':
                    return app(EbayApiService::class)->updateListingImages($sku, $imageUrls);
                case 'ebay2':
                    return app(Ebay2ApiService::class)->updateListingImages($sku, $imageUrls);
                case 'ebay3':
                    return app(EbayThreeApiService::class)->updateListingImages($sku, $imageUrls);
                case 'amazon':
                    return app(AmazonSpApiService::class)->updateImages($sku, $imageUrls);
                case 'temu':
                    return app(TemuApiService::class)->updateImages($sku, $imageUrls);
                case 'temu2':
                    return app(Temu2ApiService::class)->updateImages($sku, $imageUrls);
                case 'temu3':
                    return app(\App\Services\Temu3ApiService::class)->updateImages($sku, $imageUrls);
                case 'wayfair':
                    return app(WayfairApiService::class)->updateImages($sku, $imageUrls);
                case 'bestbuy':
                    return app(BestBuyApiService::class)->updateImages($sku, $imageUrls);
                case 'shopify_main':
                    return app(ShopifyApiService::class)->updateImages($sku, $imageUrls, $mode);
                case 'shopify_pls':
                    return app(ShopifyPLSApiService::class)->updateImages($sku, $imageUrls, $mode);
                case 'shopify_b5c':
                    return app(ShopifyB5CApiService::class)->updateImages($sku, $imageUrls, $mode);
                case 'b5cb2b':
                    // Business 5 Core (B2B) store: upsert the listing by SKU with the new image_urls.
                    return app(DirectStoreListingPublishService::class)->updateB2bListing($sku, ['image_urls' => array_values($imageUrls)], 90);
                case 'macy':
                    return app(MacysApiService::class)->updateImages($sku, $imageUrls);
                case 'reverb':
                    return app(ReverbApiService::class)->updateImages($sku, $imageUrls, $mode);
                case 'doba':
                    return app(DobaApiService::class)->updateImages($sku, $imageUrls, $mode);
                case 'walmart':
                    return app(WalmartService::class)->updateImages($sku, $imageUrls, $mode);
                case 'faire':
                    return app(FaireService::class)->updateImages($sku, $imageUrls, $mode);
                case 'shein':
                    return app(SheinApiService::class)->updateImages($sku, $imageUrls, $mode);
                case 'aliexpress':
                    return app(AliExpressApiService::class)->updateImages($sku, $imageUrls, $mode);
                case 'alibaba':
                    return app(AlibabaApiService::class)->updateImages($sku, $imageUrls, $mode);
                case 'purchasing_power':
                    return app(PurchasingPowerApiService::class)->updateImages($sku, $imageUrls);
                case 'newegg':
                    return app(NeweggApiService::class)->updateImages($sku, $imageUrls, $mode);
                case 'topdawg':
                    return app(TopDawgApiService::class)->updateImages($sku, $imageUrls, $mode);
                case 'tiktok':
                    return app(TikTokShopService::class)->updateImages($sku, $imageUrls, $mode);
                case 'tiktok2':
                    return app(TikTok2ShopService::class)->updateImages($sku, $imageUrls, $mode);
                default:
                    return [
                        'success' => false,
                        'message' => 'Image push is not implemented for '.$marketplace.' yet.',
                    ];
            }
        } catch (\Throwable $e) {
            Log::warning('ImageMaster pushImagesToRemote failed', ['mp' => $marketplace, 'sku' => $sku, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    private function saveImageMetricsToTable(string $marketplace, string $sku, array $imageUrls): bool
    {
        $table = $this->marketplaceTableMap()[$marketplace] ?? null;
        if (! $table || ! Schema::hasTable($table)) {
            return false;
        }
        if (! Schema::hasColumn($table, 'sku')) {
            return false;
        }

        $isClear = $imageUrls === [];

        try {
            $now = now();
            $updatable = [];
            if ($isClear) {
                if (Schema::hasColumn($table, 'image_master_json')) {
                    $updatable['image_master_json'] = null;
                }
                if (Schema::hasColumn($table, 'image_urls')) {
                    $updatable['image_urls'] = null;
                }
            } else {
                $payload = json_encode(array_values($imageUrls), JSON_UNESCAPED_SLASHES);
                if ($payload === false) {
                    return false;
                }
                if (Schema::hasColumn($table, 'image_master_json')) {
                    $updatable['image_master_json'] = $payload;
                }
                if (Schema::hasColumn($table, 'image_urls')) {
                    $updatable['image_urls'] = $payload;
                }
            }

            if ($updatable === []) {
                return false;
            }
            if (Schema::hasColumn($table, 'updated_at')) {
                $updatable['updated_at'] = $now;
            }

            DB::table($table)->updateOrInsert(
                ['sku' => $sku],
                $updatable
            );

            // Ensure created_at on first insert when column exists and was null
            if (Schema::hasColumn($table, 'created_at')) {
                DB::table($table)->where('sku', $sku)->whereNull('created_at')->update(['created_at' => $now]);
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning("ImageMaster: could not save {$table}", ['sku' => $sku, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Marketplace key => metrics table name (same pattern as Description / Bullet masters).
     */
    private function marketplaceTableMap(): array
    {
        $map = ProductMasterMarketplaceMaps::imageTableMap();
        $map['reverb'] = 'reverb_products';

        return $map;
    }

    /**
     * @return list<string>
     */
    private function marketplacesSupportingAddMode(): array
    {
        return ['shopify_main', 'shopify_pls', 'shopify_b5c', 'reverb'];
    }

    private function marketplaceImageLimit(string $marketplace): int
    {
        return match ($marketplace) {
            'amazon' => 9,
            'reverb' => 25,
            'shopify_main', 'shopify_pls', 'shopify_b5c' => 20,
            // Doba API docs (Add New Products): SKU "images" = no more than 20 image ids.
            'doba' => 20,
            // eBay allows up to 24 gallery pictures per listing (PictureDetails).
            'ebay', 'ebay2', 'ebay3' => 24,
            // B2B store listings are published with at most 10 pictures (DirectStoreListingPublishService).
            'b5cb2b' => 10,
            default => 12,
        };
    }

    /**
     * @param  list<string|null>  $skus
     * @return array<string, array<string, int>>
     */
    private function loadImageMainByMarketplaceForSkus(array $skus): array
    {
        if (! Schema::hasTable('product_master') || ! Schema::hasColumn('product_master', 'image_main_by_marketplace_json')) {
            return [];
        }

        $skus = array_values(array_unique(array_filter(array_map(fn ($s) => $this->normalizeSku($s), $skus))));
        if ($skus === []) {
            return [];
        }

        $out = [];
        foreach (DB::table('product_master')->whereIn('sku', $skus)->get(['sku', 'image_main_by_marketplace_json']) as $row) {
            $sku = $this->normalizeSku($row->sku ?? null);
            if ($sku === '') {
                continue;
            }
            $out[$sku] = $this->decodeImageMainByMarketplaceJson((string) ($row->image_main_by_marketplace_json ?? ''));
        }

        return $out;
    }

    /**
     * @return array<string, int>
     */
    private function loadImageMainByMarketplace(string $sku): array
    {
        if (! Schema::hasTable('product_master') || ! Schema::hasColumn('product_master', 'image_main_by_marketplace_json')) {
            return [];
        }

        $raw = DB::table('product_master')->where('sku', $sku)->value('image_main_by_marketplace_json');

        return $this->decodeImageMainByMarketplaceJson((string) ($raw ?? ''));
    }

    /**
     * @return array<string, int>
     */
    private function decodeImageMainByMarketplaceJson(string $raw): array
    {
        $trim = trim($raw);
        if ($trim === '' || $trim === '{}') {
            return [];
        }

        $decoded = json_decode($trim, true);
        if (! is_array($decoded)) {
            return [];
        }

        $allowed = array_keys($this->marketplaceTableMap());
        $out = [];
        foreach ($decoded as $mp => $idx) {
            $mp = strtolower(trim((string) $mp));
            if (str_ends_with($mp, self::HERO2_SUFFIX)) {
                // Hero 2 is stored as image index + 1 (0 / absent = automatic).
                if (in_array(substr($mp, 0, -strlen(self::HERO2_SUFFIX)), $allowed, true)) {
                    $out[$mp] = max(0, min(self::PM_MAX_IMAGES, (int) $idx));
                }

                continue;
            }
            if (! in_array($mp, $allowed, true)) {
                continue;
            }
            $out[$mp] = max(0, min(self::PM_MAX_IMAGES - 1, (int) $idx));
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, int>  Only non-zero overrides are stored (0 = default first image).
     */
    private function sanitizeMainByMarketplace(array $input, int $imageCount): array
    {
        if ($imageCount <= 0) {
            return [];
        }

        $allowed = array_keys($this->marketplaceTableMap());
        $maxIdx = min(self::PM_MAX_IMAGES - 1, $imageCount - 1);
        $out = [];
        foreach ($input as $mp => $idx) {
            $mp = strtolower(trim((string) $mp));
            if (str_ends_with($mp, self::HERO2_SUFFIX)) {
                if (in_array(substr($mp, 0, -strlen(self::HERO2_SUFFIX)), $allowed, true)) {
                    $v = max(0, min($maxIdx + 1, (int) $idx));
                    if ($v > 0) {
                        $out[$mp] = $v;
                    }
                }

                continue;
            }
            if (! in_array($mp, $allowed, true)) {
                continue;
            }
            $idx = max(0, min($maxIdx, (int) $idx));
            if ($idx > 0) {
                $out[$mp] = $idx;
            }
        }

        return $out;
    }

    private function mainImageIndexForMarketplace(string $sku, string $marketplace, int $imageCount): int
    {
        return $this->mainImageIndexFromMap($this->loadImageMainByMarketplace($sku), $marketplace, $imageCount);
    }

    /**
     * @param  array<string, int>  $map
     */
    private function mainImageIndexFromMap(array $map, string $marketplace, int $imageCount): int
    {
        if ($imageCount <= 0) {
            return 0;
        }

        $idx = (int) ($map[$marketplace] ?? 0);

        return max(0, min($imageCount - 1, $idx));
    }

    /**
     * Hero 2 image index for a marketplace, or null when automatic (stored as index + 1; 0 / absent = auto).
     *
     * @param  array<string, int>  $map
     */
    private function hero2ImageIndexFromMap(array $map, string $marketplace, int $imageCount): ?int
    {
        if ($imageCount <= 1) {
            return null;
        }
        $v = (int) ($map[$marketplace.self::HERO2_SUFFIX] ?? 0);
        if ($v <= 0) {
            return null;
        }

        return max(0, min($imageCount - 1, $v - 1));
    }

    /**
     * Put Hero 1 first and Hero 2 second; remaining images keep their original order.
     *
     * @param  list<string>  $images
     * @return list<string>
     */
    private function reorderImagesWithHeroes(array $images, int $mainIndex, ?int $hero2Index): array
    {
        $count = count($images);
        if ($count <= 1) {
            return $images;
        }
        $mainIndex = max(0, min($mainIndex, $count - 1));
        $hero2Index = $hero2Index !== null && $hero2Index !== $mainIndex ? max(0, min($hero2Index, $count - 1)) : null;

        $out = [$images[$mainIndex]];
        if ($hero2Index !== null) {
            $out[] = $images[$hero2Index];
        }
        foreach ($images as $i => $url) {
            if ($i !== $mainIndex && $i !== $hero2Index) {
                $out[] = $url;
            }
        }

        return $out;
    }

    /**
     * DB settings merged with optional request override (request wins per marketplace).
     *
     * @return array<string, int>
     */
    private function resolveMainByMarketplaceForPush(string $sku, ?array $requestMain, int $imageCount): array
    {
        $fromDb = $this->loadImageMainByMarketplace($sku);
        if ($requestMain === null) {
            return $fromDb;
        }

        $fromRequest = $this->sanitizeMainByMarketplace($requestMain, $imageCount);

        return array_merge($fromDb, $fromRequest);
    }

    /**
     * @param  list<string>  $images
     * @return list<string>
     */
    private function reorderImagesWithMainFirst(array $images, int $mainIndex): array
    {
        $count = count($images);
        if ($count <= 1) {
            return $images;
        }

        $mainIndex = max(0, min($mainIndex, $count - 1));
        if ($mainIndex === 0) {
            return $images;
        }

        $picked = $images[$mainIndex];
        $rest = [];
        foreach ($images as $i => $url) {
            if ($i !== $mainIndex) {
                $rest[] = $url;
            }
        }

        return array_merge([$picked], $rest);
    }

    /**
     * @return array<string, string> sku => image_master_json raw or ''
     */
    private function loadImageMetricsBySku(string $table): array
    {
        try {
            // Schema::hasTable/hasColumn each run an information_schema query; resolve once per table and cache.
            $valueColumn = \Illuminate\Support\Facades\Cache::remember(
                'image_master:metrics_col:'.$table,
                now()->addHour(),
                function () use ($table) {
                    if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'sku')) {
                        return '';
                    }
                    if (Schema::hasColumn($table, 'image_master_json')) {
                        return 'image_master_json';
                    }

                    return Schema::hasColumn($table, 'image_urls') ? 'image_urls' : '';
                }
            );
            if ($valueColumn === '') {
                return [];
            }

            // Only rows that actually hold images; empty ones default to '' on the caller side.
            $out = [];
            $query = DB::table($table)
                ->select('sku', $valueColumn)
                ->whereNotNull('sku')
                ->whereNotNull($valueColumn)
                ->where($valueColumn, '!=', '')
                ->where($valueColumn, '!=', '[]');
            foreach ($query->cursor() as $row) {
                $trim = trim((string) ($row->{$valueColumn} ?? ''));
                if ($trim === '' || $trim === '[]') {
                    continue;
                }
                $out[$this->normalizeSku($row->sku)] = $trim;
            }

            return $out;
        } catch (\Throwable $e) {
            Log::warning("ImageMaster: load metrics failed for {$table}", ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Public wrapper for last-pushed marketplace gallery URLs (used by Batch +COO channel upload).
     *
     * @return list<string>
     */
    public function existingImageUrls(string $marketplace, string $sku): array
    {
        return $this->loadExistingMarketplaceImages(strtolower(trim($marketplace)), $this->normalizeSku($sku));
    }

    /**
     * Load the last-pushed image URLs for a marketplace/sku from the metrics table.
     * Used in "add" mode to append new images to whatever is already on the marketplace.
     *
     * @return list<string>
     */
    private function loadExistingMarketplaceImages(string $marketplace, string $sku): array
    {
        $table = $this->marketplaceTableMap()[$marketplace] ?? null;
        if (! $table || ! Schema::hasTable($table) || ! Schema::hasColumn($table, 'sku')) {
            return [];
        }

        $hasMasterJson = Schema::hasColumn($table, 'image_master_json');
        $hasImageUrls  = Schema::hasColumn($table, 'image_urls');
        if (! $hasMasterJson && ! $hasImageUrls) {
            return [];
        }

        $col = $hasMasterJson ? 'image_master_json' : 'image_urls';
        $row = DB::table($table)->where('sku', $sku)->first();
        if (! $row) {
            return [];
        }

        $json    = trim((string) ($row->{$col} ?? ''));
        $decoded = $json !== '' ? json_decode($json, true) : null;

        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_filter(array_map('trim', $decoded), fn ($s) => $s !== ''));
    }

    private function normalizeSku(?string $sku): string
    {
        if (! $sku) {
            return '';
        }

        return str_replace("\u{00a0}", ' ', trim((string) $sku));
    }

    /**
     * Prefer Shopify CDN URLs over local /storage/ links so marketplaces can fetch the files.
     *
     * @param  list<string>  $urls
     * @return list<string>
     */
    private function preferCdnImageUrls(string $sku, array $urls): array
    {
        if ($urls === [] || ! Schema::hasTable('product_images')) {
            return $urls;
        }

        try {
            $rows = ProductImage::query()
                ->where('sku', $sku)
                ->whereNotNull('cdn_url')
                ->where('cdn_url', '!=', '')
                ->get(['image_path', 'cdn_url']);
        } catch (\Throwable) {
            return $urls;
        }

        if ($rows->isEmpty()) {
            return $urls;
        }

        $byBasename = [];
        $byRelPath = [];
        foreach ($rows as $row) {
            $cdn = trim((string) $row->cdn_url);
            if ($cdn === '' || ! preg_match('#^https?://#i', $cdn)) {
                continue;
            }
            $path = str_replace('\\', '/', trim((string) $row->image_path));
            $base = strtolower(basename($path));
            if ($base !== '' && $base !== '.' && $base !== '..') {
                $byBasename[$base] = $cdn;
            }
            if ($path !== '') {
                $byRelPath[strtolower(ltrim($path, '/'))] = $cdn;
            }
        }

        if ($byBasename === [] && $byRelPath === []) {
            return $urls;
        }

        return array_values(array_map(function (string $url) use ($byBasename, $byRelPath) {
            $url = trim($url);
            $path = (string) (parse_url($url, PHP_URL_PATH) ?: $url);
            $path = str_replace('\\', '/', rawurldecode($path));
            $base = strtolower(basename($path));
            $isLocal = (bool) preg_match('#/(storage)/#i', $path)
                || (bool) preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?/#i', $url);

            if (preg_match('#/storage/(.+)$#i', $path, $m)) {
                $rel = strtolower(ltrim(str_replace('\\', '/', $m[1]), '/'));
                if (isset($byRelPath[$rel])) {
                    return $byRelPath[$rel];
                }
            }

            if ($isLocal && isset($byBasename[$base])) {
                return $byBasename[$base];
            }

            return $url;
        }, $urls));
    }

    /**
     * Convert localhost / 127.0.0.1 storage URLs to the publicly accessible URL so that
     * external marketplace APIs (eBay, Amazon, Temu, Macy's, Reverb, etc.) can download
     * the images. Shopify handles local files via base64, but all other APIs need a real URL.
     *
     * Public base URL precedence:
     *   1. REVERB_SKU_IMAGE_PUBLIC_BASE_URL (already set to https://inventory.5coremanagement.com)
     *   2. ASSET_URL
     *   3. APP_URL
     *
     * @param  list<string>  $urls
     * @return list<string>
     */
    private function rewriteLocalStorageUrlsToPublic(array $urls): array
    {
        $publicBase = rtrim((string) (
            config('services.reverb.sku_image_public_base_url') ?:
            config('app.asset_url') ?:
            config('app.url')
        ), '/');

        $appBase = rtrim((string) config('app.url'), '/');

        // Nothing to rewrite when public == local
        if ($publicBase === '' || $publicBase === $appBase) {
            return $urls;
        }

        return array_values(array_map(function (string $u) use ($publicBase, $appBase) {
            // Match both http://localhost/... and http://127.0.0.1:PORT/...
            if (preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?(/storage/.+)$#i', $u, $m)) {
                return $publicBase . $m[3];
            }
            // Also rewrite APP_URL-based localhost paths
            if ($appBase !== '' && str_starts_with($u, $appBase . '/storage/')) {
                return $publicBase . '/storage/' . substr($u, strlen($appBase) + 9);
            }

            return $u;
        }, $urls));
    }

    /**
     * Rebuild /storage/… URLs using APP_URL / ASSET_URL so metrics JSON stores publicly reachable
     * links (marketplaces and teammates see the same URLs as Reverb/Shopify ingest).
     *
     * @param  list<string>  $urls
     * @return list<string>
     */
    private function normalizeStorageUrlsForImageMasterMetrics(array $urls): array
    {
        $base = rtrim((string) (config('app.asset_url') ?: config('app.url')), '/');
        $out  = [];
        foreach ($urls as $u) {
            $u = trim((string) $u);
            if ($u === '') {
                continue;
            }
            $path = parse_url($u, PHP_URL_PATH);
            if (! is_string($path) || ! preg_match('#/storage/(.+)$#', $path, $m)) {
                $out[] = $u;

                continue;
            }
            $rel      = str_replace('\\', '/', rawurldecode($m[1]));
            $rel      = ltrim($rel, '/');
            $segments = array_values(array_filter(explode('/', $rel), fn ($s) => $s !== ''));
            if ($segments === []) {
                $out[] = $u;

                continue;
            }
            $out[] = $base.'/storage/'.implode('/', array_map('rawurlencode', $segments));
        }

        return array_values($out);
    }

    /**
     * First displayable image URL for table preview column.
     *
     * @param  array<string, mixed>  $row
     */
    private function firstPreviewUrl(array $row): ?string
    {
        foreach (['main_image', 'image1', 'image2', 'image3', 'image4', 'image5', 'image6'] as $k) {
            $v = $row[$k] ?? null;
            if (is_string($v) && trim($v) !== '') {
                $v = trim($v);
                if (str_starts_with($v, 'http') || str_starts_with($v, '//')) {
                    return $v;
                }

                return '/'.ltrim($v, '/');
            }
        }

        // Fall back to legacy/Shopify preview when Product Master image slots are empty.
        $fallback = $row['image_path'] ?? null;
        if (is_string($fallback) && trim($fallback) !== '') {
            $fallback = trim($fallback);
            if (str_starts_with($fallback, 'http') || str_starts_with($fallback, '//')) {
                return $fallback;
            }

            return '/'.ltrim($fallback, '/');
        }

        return null;
    }

    /**
     * Save image URLs to shopify_catalog_products when available.
     */
    private function saveShopifyCatalogImages(string $sku, string $marketplace, array $imageUrls): bool
    {
        try {
            if (! Schema::hasTable('shopify_catalog_products') || ! Schema::hasTable('shopify_catalog_variants')) {
                return false;
            }
            if (! Schema::hasColumn('shopify_catalog_products', 'images') || ! Schema::hasColumn('shopify_catalog_products', 'image_src')) {
                return false;
            }

            $store = match ($marketplace) {
                'shopify_pls' => 'pls',
                'shopify_b5c' => 'b5c',
                default => 'main',
            };

            $productId = DB::table('shopify_catalog_variants')
                ->where('store', $store)
                ->where(function ($q) use ($sku) {
                    $q->where('sku', $sku)
                        ->orWhere('sku', strtoupper($sku))
                        ->orWhere('sku', strtolower($sku));
                })
                ->value('shopify_catalog_product_id');
            if (! $productId) {
                return false;
            }

            if ($imageUrls === []) {
                $update = [
                    'image_src' => null,
                    'images' => null,
                ];
                if (Schema::hasColumn('shopify_catalog_products', 'image_urls')) {
                    $update['image_urls'] = null;
                }
                if (Schema::hasColumn('shopify_catalog_products', 'image_master_json')) {
                    $update['image_master_json'] = null;
                }
            } else {
                $payload = json_encode(array_values($imageUrls), JSON_UNESCAPED_SLASHES);
                if ($payload === false) {
                    return false;
                }
                $first = (string) ($imageUrls[0] ?? '');
                if ($first === '') {
                    return false;
                }
                $update = [
                    'image_src' => $first,
                    'images' => $payload,
                ];
                if (Schema::hasColumn('shopify_catalog_products', 'image_urls')) {
                    $update['image_urls'] = $payload;
                }
                if (Schema::hasColumn('shopify_catalog_products', 'image_master_json')) {
                    $update['image_master_json'] = $payload;
                }
            }

            if (Schema::hasColumn('shopify_catalog_products', 'updated_at')) {
                $update['updated_at'] = now();
            }

            DB::table('shopify_catalog_products')
                ->where('id', $productId)
                ->update($update);

            return true;
        } catch (\Throwable $e) {
            Log::warning('ImageMaster: failed saving shopify_catalog_products images', ['sku' => $sku, 'marketplace' => $marketplace, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Pull current Shopify product images into Product Master image1–image12 and main_image.
     */
    public function pullShopifyImagesToMaster(Request $request)
    {
        $pullLog = $this->shopifyImagePullLogger();
        $sku = '';
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'dry_run' => 'nullable|boolean',
            ]);

            $sku = $this->normalizeSku($validated['sku']);
            $dryRun = (bool) ($validated['dry_run'] ?? false);
            $pullLog->info('Shopify image pull started', ['sku' => $sku]);
            $product = $this->findProductMasterBySku($sku);
            if (! $product) {
                $pullLog->warning('Product Master row not found', ['sku' => $sku]);

                return response()->json([
                    'success' => false,
                    'sku' => $sku,
                    'status' => 'product_not_found',
                    'message' => 'Product Master row not found.',
                ], 404);
            }

            $currentImages = $this->productMasterImageArray($product);
            $shopify = $this->fetchShopifyImagesForSku($sku);
            if (! ($shopify['success'] ?? false)) {
                $pullLog->warning('Shopify image fetch failed', [
                    'sku' => $sku,
                    'message' => $shopify['message'] ?? 'Unable to fetch Shopify product.',
                    'variant_id' => $shopify['variant_id'] ?? null,
                    'product_id' => $shopify['product_id'] ?? null,
                ]);

                return response()->json([
                    'success' => false,
                    'sku' => $sku,
                    'status' => 'shopify_fetch_failed',
                    'message' => $shopify['message'] ?? 'Unable to fetch Shopify product.',
                    'current_images' => $currentImages,
                ], 422);
            }

            $shopifyImages = array_slice($shopify['images'] ?? [], 0, self::PM_MAX_IMAGES);
            if ($shopifyImages === []) {
                $pullLog->warning('No Shopify images detected', [
                    'sku' => $sku,
                    'shopify_product_id' => $shopify['product_id'] ?? null,
                    'variant_id' => $shopify['variant_id'] ?? null,
                    'source' => $shopify['source'] ?? null,
                ]);

                return response()->json([
                    'success' => false,
                    'sku' => $sku,
                    'status' => 'no_images_detected',
                    'message' => 'No Shopify product images detected.',
                    'current_images' => $currentImages,
                    'shopify_product_id' => $shopify['product_id'] ?? null,
                ], 422);
            }

            $matchedBefore = $this->normalizedImageArray($currentImages) === $this->normalizedImageArray($shopifyImages);

            if ($dryRun) {
                $pullLog->info('Shopify image pull dry run', [
                    'sku' => $sku,
                    'shopify_product_id' => $shopify['product_id'] ?? null,
                    'variant_id' => $shopify['variant_id'] ?? null,
                    'source' => $shopify['source'] ?? null,
                    'matched_before' => $matchedBefore,
                    'before_count' => count($currentImages),
                    'shopify_count' => count($shopifyImages),
                ]);

                return response()->json([
                    'success' => true,
                    'dry_run' => true,
                    'sku' => $sku,
                    'status' => $matchedBefore ? 'already_matched' : 'would_import',
                    'message' => $matchedBefore
                        ? 'Dry run: already matched Shopify images (no change).'
                        : 'Dry run: would import '.count($shopifyImages).' image(s) to Product Master.',
                    'source' => $shopify['source'] ?? 'shopify_admin',
                    'shopify_product_id' => $shopify['product_id'] ?? null,
                    'variant_id' => $shopify['variant_id'] ?? null,
                    'before_images' => $currentImages,
                    'shopify_images' => $shopifyImages,
                    'after_images' => $shopifyImages,
                ]);
            }

            for ($i = 1; $i <= self::PM_MAX_IMAGES; $i++) {
                $product->{'image'.$i} = $shopifyImages[$i - 1] ?? null;
            }
            $product->main_image = $shopifyImages[0] ?? null;
            $product->save();

            $newImages = $this->productMasterImageArray($product->fresh());
            if (! $matchedBefore) {
                ImageMasterActivityLog::record(
                    $sku,
                    'shopify_pull',
                    'Pulled '.count($newImages).' image(s) from Shopify (was '.count($currentImages).')',
                    ['before' => $currentImages, 'after' => $newImages]
                );
            }
            Log::info('ImageMaster: pulled Shopify images to Product Master', [
                'sku' => $sku,
                'shopify_product_id' => $shopify['product_id'] ?? null,
                'variant_id' => $shopify['variant_id'] ?? null,
                'source' => $shopify['source'] ?? null,
                'matched_before' => $matchedBefore,
                'image_count' => count($shopifyImages),
            ]);
            $pullLog->info('Shopify images saved to Product Master', [
                'sku' => $sku,
                'shopify_product_id' => $shopify['product_id'] ?? null,
                'variant_id' => $shopify['variant_id'] ?? null,
                'source' => $shopify['source'] ?? null,
                'matched_before' => $matchedBefore,
                'before_count' => count($currentImages),
                'shopify_count' => count($shopifyImages),
                'after_count' => count($newImages),
            ]);

            return response()->json([
                'success' => true,
                'dry_run' => false,
                'sku' => $sku,
                'status' => $matchedBefore ? 'already_matched' : 'imported_to_product_master',
                'message' => $matchedBefore ? 'Already matched Shopify images.' : 'Imported Shopify images to Product Master.',
                'source' => $shopify['source'] ?? 'shopify_admin',
                'shopify_product_id' => $shopify['product_id'] ?? null,
                'variant_id' => $shopify['variant_id'] ?? null,
                'before_images' => $currentImages,
                'shopify_images' => $shopifyImages,
                'after_images' => $newImages,
            ]);
        } catch (\Throwable $e) {
            Log::error('ImageMaster pullShopifyImagesToMaster failed', ['error' => $e->getMessage()]);
            $pullLog->error('Shopify image pull exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function startShopifyPullJob(Request $request, ShopifyImagePullJobStore $store)
    {
        $validated = $request->validate([
            'skus' => 'required|array|min:1',
            'skus.*' => 'required|string',
        ]);

        $current = $store->load();
        if ($store->isActive($current) && ! $store->isStale($current)) {
            return response()->json([
                'success' => false,
                'message' => 'A Shopify image pull is already running or paused. Stop it first to start a new one.',
                'job' => $current,
            ], 409);
        }
        // A stale "active" job (worker died/never ran) is auto-cleared so it can't block forever.
        if ($store->isActive($current)) {
            $store->forceStop('Cleared a stale pull job (no worker was processing it).');
            $this->releaseUniqueJobLock(RunShopifyImagePullJob::class, 'shopify-image-pull');
        }

        $job = $store->create($validated['skus'], 6);
        try {
            $this->dispatchShopifyImagePullJob();
        } catch (\Throwable $e) {
            $store->markFailed('Could not queue worker: '.$e->getMessage());
            $this->shopifyImagePullLogger()->error('Failed to queue Shopify image pull', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Could not queue Shopify image pull worker. Is the queue worker running?',
                'job' => $store->load(),
            ], 500);
        }
        $this->shopifyImagePullLogger()->info('Shopify image pull queued', [
            'total' => $job['total'] ?? 0,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Background Shopify image pull started.',
            'job' => $job,
        ]);
    }

    public function shopifyPullJobStatus(ShopifyImagePullJobStore $store)
    {
        return response()->json([
            'success' => true,
            'job' => $store->load(),
        ]);
    }

    public function pauseShopifyPullJob(ShopifyImagePullJobStore $store)
    {
        $job = $store->update(function (array $state) {
            if (($state['status'] ?? 'idle') === 'running') {
                $state['status'] = 'paused';
                $state['last_message'] = 'Pause requested. Current SKU will finish first.';
            }

            return $state;
        });
        $store->appendMessage('Pause requested. Current SKU will finish first.', false);

        return response()->json(['success' => true, 'job' => $job]);
    }

    public function resumeShopifyPullJob(ShopifyImagePullJobStore $store)
    {
        $job = $store->update(function (array $state) {
            if (($state['status'] ?? 'idle') === 'paused') {
                $state['status'] = 'running';
                $state['last_message'] = 'Resumed Shopify image pull.';
            }

            return $state;
        });
        $store->appendMessage('Resumed Shopify image pull.', true);
        try {
            $this->dispatchShopifyImagePullJob();
        } catch (\Throwable $e) {
            $this->shopifyImagePullLogger()->warning('Resume could not re-queue Shopify image pull', [
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json(['success' => true, 'job' => $job]);
    }

    public function stopShopifyPullJob(ShopifyImagePullJobStore $store)
    {
        // Force the job inactive immediately so Stop/Cancel always works — even if the worker is
        // gone and the job is stuck in "stopping"/"running" (which used to block new pulls forever).
        // A live worker checks isActive() each SKU and exits cleanly on its next iteration.
        $job = $store->forceStop('Stopped by user.');
        // Also release the ShouldBeUnique lock — otherwise it stays held (up to uniqueFor) and the
        // next pull dispatch is silently dropped even though the store is clear.
        $this->releaseUniqueJobLock(RunShopifyImagePullJob::class, 'shopify-image-pull');

        return response()->json(['success' => true, 'job' => $job]);
    }

    /**
     * Release a ShouldBeUnique job's cache lock so a stale/cleared job does not block new
     * dispatches. The lock is normally released only when a job finishes through the queue, so
     * clearing a stuck job's store leaves it held — this clears it explicitly.
     */
    /** True when a "running" job state has not been updated for more than $seconds. */
    private function jobIsStale(array $state, int $seconds): bool
    {
        $updatedAt = $state['updated_at'] ?? null;
        if (! is_string($updatedAt) || $updatedAt === '') {
            return true;
        }
        try {
            return abs(now()->diffInSeconds(\Illuminate\Support\Carbon::parse($updatedAt))) > $seconds;
        } catch (\Throwable) {
            return true;
        }
    }

    private function releaseUniqueJobLock(string $jobClass, string $uniqueId): void
    {
        try {
            \Illuminate\Support\Facades\Cache::lock('laravel_unique_job:'.$jobClass.':'.$uniqueId)->forceRelease();
        } catch (\Throwable) {
            // best-effort
        }
    }

    private function shopifyImagePullLogger(): \Psr\Log\LoggerInterface
    {
        return Log::build([
            'driver' => 'single',
            'path' => storage_path('logs/shopify-image-pull.log'),
            'level' => 'debug',
        ]);
    }

    private function findProductMasterBySku(string $sku): ?ProductMaster
    {
        $normalizedSku = $this->normalizeSku($sku);
        $skuWithNbsp = str_replace(' ', "\u{00a0}", $normalizedSku);

        return ProductMaster::query()
            ->where('sku', $normalizedSku)
            ->orWhere('sku', strtoupper($normalizedSku))
            ->orWhere('sku', strtolower($normalizedSku))
            ->orWhere('sku', $skuWithNbsp)
            ->first();
    }

    /**
     * @return array{success: bool, message?: string, images?: list<string>, product_id?: string, variant_id?: string, source?: string}
     */
    private function fetchShopifyImagesForSku(string $sku): array
    {
        $mapping = $this->resolveShopifyMappingForSku($sku);
        $store = (string) ($mapping['store'] ?? 'main');
        if ($store === 'pls') {
            $plsTokenService = app(ShopifyPlsTokenService::class);
            $domain = $plsTokenService->getDomain();
            $token = $plsTokenService->getAccessToken();
        } else {
            $domain = config('services.shopify.store_url') ?: config('services.shopify.domain');
            $token = config('services.shopify.access_token') ?: config('services.shopify.password');
        }

        if (! $domain || ! $token) {
            return ['success' => false, 'message' => strtoupper($store).' Shopify credentials not configured.'];
        }

        $domain = rtrim(preg_replace('#^https?://#', '', (string) $domain), '/');
        $variantId = $mapping['variant_id'] ?? null;
        $productId = $mapping['product_id'] ?? null;
        if (! $variantId) {
            return ['success' => false, 'message' => 'Shopify variant mapping not found.'];
        }

        if (! $productId) {
            $variantUrl = "https://{$domain}/admin/api/2024-01/variants/{$variantId}.json";
            $variantRes = $this->shopifyPullAdminGet($variantUrl, (string) $token);
            if (! $variantRes->successful()) {
                return ['success' => false, 'message' => 'Variant lookup failed: '.$variantRes->body(), 'variant_id' => (string) $variantId];
            }
            $productId = $variantRes->json('variant.product_id');
        }
        if (! $productId) {
            return ['success' => false, 'message' => 'Product ID missing from Shopify variant.', 'variant_id' => (string) $variantId];
        }

        $productUrl = "https://{$domain}/admin/api/2024-01/products/{$productId}.json";
        $productRes = $this->shopifyPullAdminGet($productUrl, (string) $token);
        if (! $productRes->successful()) {
            return [
                'success' => false,
                'message' => 'Product fetch failed: '.$productRes->body(),
                'variant_id' => (string) $variantId,
                'product_id' => (string) $productId,
            ];
        }

        $images = $this->extractShopifyImageUrls($productRes->json('product.images') ?? []);
        $source = 'shopify_admin';

        if ($images === []) {
            $publicImages = $this->fetchPublicShopifyProductImagesForSku($sku);
            if ($publicImages !== []) {
                $images = $publicImages;
                $source = 'shopify_storefront';
            }
        }

        if ($images === []) {
            $cachedImages = $this->fetchCachedShopifyImagesForSku($sku);
            if ($cachedImages !== []) {
                $images = $cachedImages;
                $source = 'shopify_catalog_cache';
            }
        }

        if ($images === []) {
            return [
                'success' => false,
                'message' => 'No Shopify product images found.',
                'variant_id' => (string) $variantId,
                'product_id' => (string) $productId,
            ];
        }

        return [
            'success' => true,
            'images' => $images,
            'variant_id' => (string) $variantId,
            'product_id' => (string) $productId,
            'store' => $store,
            'source' => $source,
        ];
    }

    /**
     * @param  mixed  $images
     * @return list<string>
     */
    private function extractShopifyImageUrls($images): array
    {
        if (! is_array($images)) {
            return [];
        }

        usort($images, static function ($a, $b) {
            return ((int) ($a['position'] ?? 0)) <=> ((int) ($b['position'] ?? 0));
        });

        $urls = [];
        foreach ($images as $image) {
            if (! is_array($image)) {
                continue;
            }
            $src = trim((string) ($image['src'] ?? ''));
            if ($src !== '') {
                $urls[] = $src;
            }
        }

        return $this->dedupeImageUrls($urls);
    }

    /**
     * @return list<string>
     */
    private function fetchPublicShopifyProductImagesForSku(string $sku): array
    {
        if (! Schema::hasTable('shopify_catalog_variants') || ! Schema::hasTable('shopify_catalog_products')) {
            return [];
        }

        $row = DB::table('shopify_catalog_variants as v')
            ->join('shopify_catalog_products as p', 'p.id', '=', 'v.shopify_catalog_product_id')
            ->whereRaw('LOWER(TRIM(COALESCE(v.sku, \'\'))) = ?', [mb_strtolower(trim($sku))])
            ->orderByDesc('v.synced_at')
            ->orderByDesc('v.id')
            ->select('p.handle')
            ->first();

        $handle = trim((string) ($row->handle ?? ''));
        if ($handle === '') {
            return [];
        }

        $domains = array_values(array_unique(array_filter([
            config('services.shopify_5core.domain'),
            'www.5core.com',
        ])));

        foreach ($domains as $domain) {
            $domain = rtrim(preg_replace('#^https?://#', '', (string) $domain), '/');
            if ($domain === '') {
                continue;
            }

            $url = "https://{$domain}/products/{$handle}.js";
            try {
                $response = Http::timeout(30)->connectTimeout(15)->get($url);
            } catch (\Throwable $e) {
                Log::warning('ImageMaster: public Shopify product fetch exception', [
                    'sku' => $sku,
                    'url' => $url,
                    'error' => $e->getMessage(),
                ]);
                continue;
            }

            if (! $response->successful()) {
                continue;
            }

            $images = $this->extractShopifyImageUrls($response->json('images') ?? []);
            if ($images !== []) {
                return $images;
            }
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function fetchCachedShopifyImagesForSku(string $sku): array
    {
        if (! Schema::hasTable('shopify_catalog_variants') || ! Schema::hasTable('shopify_catalog_products')) {
            return [];
        }

        $row = DB::table('shopify_catalog_variants as v')
            ->join('shopify_catalog_products as p', 'p.id', '=', 'v.shopify_catalog_product_id')
            ->whereRaw('LOWER(TRIM(COALESCE(v.sku, \'\'))) = ?', [mb_strtolower(trim($sku))])
            ->orderByDesc('v.synced_at')
            ->orderByDesc('v.id')
            ->select('p.image_src', 'p.images', 'p.image_urls')
            ->first();

        if (! $row) {
            return [];
        }

        $urls = [];
        if (Schema::hasColumn('shopify_catalog_products', 'image_urls')) {
            $decoded = json_decode((string) ($row->image_urls ?? ''), true);
            if (is_array($decoded)) {
                foreach ($decoded as $item) {
                    if (is_string($item) && trim($item) !== '') {
                        $urls[] = trim($item);
                    } elseif (is_array($item) && ! empty($item['src'])) {
                        $urls[] = trim((string) $item['src']);
                    }
                }
            }
        }

        if ($urls === [] && Schema::hasColumn('shopify_catalog_products', 'images')) {
            $decoded = json_decode((string) ($row->images ?? ''), true);
            if (is_array($decoded)) {
                foreach ($decoded as $item) {
                    if (is_string($item) && trim($item) !== '') {
                        $urls[] = trim($item);
                    } elseif (is_array($item) && ! empty($item['src'])) {
                        $urls[] = trim((string) $item['src']);
                    }
                }
            }
        }

        if ($urls === [] && ! empty($row->image_src)) {
            $urls[] = trim((string) $row->image_src);
        }

        return $this->dedupeImageUrls($urls);
    }

    /**
     * @param  list<string>  $urls
     * @return list<string>
     */
    private function dedupeImageUrls(array $urls): array
    {
        $seen = [];
        $out = [];
        foreach ($urls as $url) {
            $url = trim((string) $url);
            if ($url === '' || isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            $out[] = $url;
        }

        return array_slice($out, 0, self::PM_MAX_IMAGES);
    }

    /**
     * @return array{variant_id?: string, product_id?: string, store?: string}
     */
    private function resolveShopifyMappingForSku(string $sku): array
    {
        $trim = $this->normalizeSku($sku);
        if ($trim === '') {
            return [];
        }

        $lowerSku = mb_strtolower($trim);
        if (Schema::hasTable('shopify_catalog_variants')) {
            $catalogRow = DB::table('shopify_catalog_variants')
                ->whereRaw('LOWER(TRIM(COALESCE(sku, \'\'))) = ?', [$lowerSku])
                ->orderByDesc('synced_at')
                ->orderByDesc('id')
                ->first();
            if ($catalogRow && $catalogRow->shopify_variant_id) {
                return array_filter([
                    'variant_id' => (string) $catalogRow->shopify_variant_id,
                    'product_id' => $catalogRow->shopify_product_id ? (string) $catalogRow->shopify_product_id : null,
                    'store' => (string) ($catalogRow->store ?? 'main'),
                ]);
            }

            $cat = ShopifyVariant::query()
                ->whereRaw('LOWER(TRIM(COALESCE(sku, \'\'))) = ?', [$lowerSku])
                ->orderByDesc('synced_at')
                ->orderByDesc('id')
                ->first();
            if ($cat && $cat->shopify_variant_id) {
                return array_filter([
                    'variant_id' => (string) $cat->shopify_variant_id,
                    'product_id' => $cat->shopify_product_id ? (string) $cat->shopify_product_id : null,
                    'store' => (string) ($cat->store ?? 'main'),
                ]);
            }
        }

        $row = ShopifySku::query()
            ->where('sku', $trim)
            ->orWhereRaw('LOWER(TRIM(COALESCE(sku, \'\'))) = ?', [$lowerSku])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();

        return $row && $row->variant_id ? ['variant_id' => (string) $row->variant_id, 'store' => 'main'] : [];
    }

    /**
     * @return list<string>
     */
    private function productMasterImageArray(?ProductMaster $product): array
    {
        if (! $product) {
            return [];
        }

        $urls = [];
        for ($i = 1; $i <= self::PM_MAX_IMAGES; $i++) {
            $value = trim((string) ($product->{'image'.$i} ?? ''));
            if ($value !== '') {
                $urls[] = $value;
            }
        }

        if ($urls === [] && ! empty($product->main_image)) {
            $urls[] = trim((string) $product->main_image);
        }

        return $urls;
    }

    /**
     * @param  list<string>  $images
     * @return list<string>
     */
    private function normalizedImageArray(array $images): array
    {
        return array_values(array_map(function ($url) {
            $url = trim((string) $url);
            $path = parse_url($url, PHP_URL_PATH);
            if (is_string($path) && $path !== '') {
                $url = rawurldecode($path);
            }

            return mb_strtolower(preg_replace('/\s+/u', '', $url) ?? $url);
        }, $images));
    }

    private function dispatchShopifyImagePullJob(): void
    {
        RunShopifyImagePullJob::dispatch();
    }

    private function dispatchImageMasterPushJob(): void
    {
        RunImageMasterPushJob::dispatch();
        // Run after the HTTP response so a missing queue worker cannot stall the push.
        // ImageMasterPushRunner uses a file lock so this and the worker cannot double-push.
        dispatch(function () {
            app(\App\Services\Support\ImageMasterPushRunner::class)->run();
        })->afterResponse();
    }

    private function shopifyPullAdminGet(string $url, string $token): \Illuminate\Http\Client\Response
    {
        $last = null;
        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $last = Http::withHeaders([
                'X-Shopify-Access-Token' => $token,
                'Content-Type' => 'application/json',
            ])->timeout(30)->connectTimeout(15)->get($url);

            if ($last->status() !== 429 || $attempt >= 6) {
                return $last;
            }

            $retryAfter = $last->header('Retry-After');
            $waitMs = is_numeric($retryAfter)
                ? (int) ((float) $retryAfter * 1000000)
                : 2000000 * $attempt;
            usleep(max(2000000, min(10000000, $waitMs)));
        }

        return $last;
    }
}
