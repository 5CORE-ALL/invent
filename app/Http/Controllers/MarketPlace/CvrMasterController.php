<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Cache;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Models\ReverbProduct;
use App\Models\TopDawgProduct;
use App\Models\TopDawgDataView;
use App\Models\TopDawgOrderMetric;
use App\Models\AmazonDatasheet;
use App\Models\AmazonOrder;
use App\Models\MacyProduct;
use App\Models\MacysPriceData;
use App\Models\TemuMetric;
use App\Models\EbayMetric;
use App\Models\Ebay2Metric;
use App\Models\Ebay3Metric;
use App\Models\EbayDataView;
use App\Models\EbayTwoDataView;
use App\Models\EbayThreeDataView;
use App\Models\EbayPriorityReport;
use App\Models\Ebay3PriorityReport;
use App\Models\Ebay3GeneralReport;
use App\Models\AmazonDataView;
use App\Models\AmzCvrAuditHistory;
use App\Models\TemuDataView;
use App\Models\Temu2Pricing;
use App\Models\Temu2Metric;
use App\Models\Temu2DailyData;
use App\Models\Temu2DataView;
use App\Models\DobaDataView;
use App\Models\DepopPricing;
use App\Models\DobaWithoutShipDataView;
use App\Models\TiktokShopDataView;
use App\Models\TiktokCampaignReport;
use App\Models\TiktokSkuCompetitor;
use App\Models\NeweggSkuCompetitor;
use App\Models\SheinLmp;
use App\Models\BestbuyUSADataView;
use App\Models\MacyDataView;
use App\Models\ReverbViewData;
use App\Models\Shopifyb2cDataView;
use App\Models\ShopifyB2BDataView;
use App\Services\StorePricePushService;
use App\Support\MacysAmazonPriceCap;
use App\Models\DobaMetric;
use App\Models\WalmartPriceData;
use App\Models\WalmartOrderData;
use App\Models\WalmartListingViewsData;
use App\Models\WalmartCampaignReport;
use App\Models\WalmartDataView;
use App\Models\TikTokProduct;
use App\Models\TikTokProductTwo;
use App\Models\Tiktok2Order;
use App\Models\TiktokTwoShopDataView;
use App\Models\TiktokTwoShopListingStatus;
use App\Models\ChannelMaster;
use App\Models\BestbuyUsaProduct;
use App\Models\BestbuyPriceData;
use App\Models\ShopifyB2CDailyData;
use App\Models\ViewsPullData;
use App\Models\Temu2ViewData;
use App\Models\TemuViewData;
use App\Models\TemuCampaignReport;
use App\Models\Temu2CampaignReport;
use App\Models\TemuLmp;
use App\Models\MarketplacePercentage;
use App\Services\LmpSkuGroupService;
use App\Services\PricingMasterExtraChannels;
use App\Services\TemuShopifySalesService;
use App\Models\MarketplaceDailyMetric;
use App\Models\ChannelMasterCalculatedData;
use App\Models\ChannelTabulatorColumnSetting;
use App\Http\Controllers\Channels\ChannelMasterController;
use App\Models\AmazonSpCampaignReport;                    
use App\Models\AmazonSkuCompetitor;
use App\Models\GoogleSkuCompetitor;
use App\Models\EbaySkuCompetitor;
use App\Models\BestbuySkuCompetitor;
use App\Models\MacySkuCompetitor;
use App\Models\ReverbSkuCompetitor;
use App\Models\CvrRemark;
use App\Models\AmazonListingStatus;
use App\Models\EbayListingStatus;
use App\Models\EbayTwoListingStatus;
use App\Models\EbayThreeListingStatus;
use App\Models\DobaListingStatus;
use App\Models\WalmartListingStatus;
use App\Models\WalmartMetrics;
use App\Models\TiktokShopListingStatus;
use App\Models\ShopifyB2CListingStatus;
use App\Models\MacysListingStatus;
use App\Models\ReverbListingStatus;
use App\Models\TemuListingStatus;
use App\Models\BestbuyUSAListingStatus;
use App\Models\JungleScoutProductData;
use App\Models\PricingMasterDailySnapshotSku;
use App\Models\PricingMasterDailySnapshot;
use App\Models\FbaTable;
use App\Models\FbaPrice;
use App\Models\FbaMonthlySale;
use App\Models\FbaReportsMaster;
use App\Models\FbaManualData;
use App\Models\AliexpressDataView;
use App\Models\AliexpressLmpDataSheet;
use App\Models\PurchasingPowerDataView;
use App\Models\FaireMetric;
use App\Models\FaireDataView;
use App\Models\FaireListingStatus;
use Carbon\Carbon;
use App\Services\AmazonSpApiService;
use App\Services\FbaManualDataService;
use App\Services\FbaInventoryService;
use App\Services\DobaApiService;
use App\Services\WalmartService;
use App\Services\ReverbApiService;
use App\Services\TopDawgApiService;
use App\Services\AliExpressApiService;
use App\Services\FaireApiService;
use App\Services\TemuApiService;
use App\Services\Temu2ApiService;
use App\Services\EbayApiService;
use App\Services\Ebay2ApiService;
use App\Services\EbayThreeApiService;
use App\Services\BestBuyApiService;
use App\Services\MacysApiService;
use App\Services\PurchasingPowerApiService;
use App\Support\ProductMasterTemuShip;
use App\Support\ProductMasterShipBb;
use App\Support\TemuGoodsIdHelper;
use App\Jobs\RunPricingErrorsFixPushJob;
use App\Models\BadgeData;
use App\Services\PricingErrorsFixCvrCacheBuilder;
use App\Services\PrcCprReportService;
use App\Services\Support\PricingErrorsFixPushJobStore;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class CvrMasterController extends Controller
{
    /**
     * Display CVR Master tabulator view
     *
     * @param Request $request
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        $mode = $request->query("mode");
        $demo = $request->query("demo");

        return view("market-places.cvr_master_tabulator_view", [
            "mode" => $mode,
            "demo" => $demo,
        ]);
    }

    /**
     * Display Master Analytics CVR view (uses same data as CVR Master)
     */
    public function pricingMasterCvrView(Request $request)
    {
        $mode = $request->query("mode");
        $demo = $request->query("demo");

        return view("market-places.pricing_master_cvr_view", [
            "mode" => $mode,
            "demo" => $demo,
        ]);
    }

    /**
     * Price comparison report for selected pricing-master-cvr SKUs (Prc Cpr).
     */
    public function getPrcCprReport(Request $request, PrcCprReportService $reportService)
    {
        $skus = $request->input('skus', []);
        if (! is_array($skus)) {
            return response()->json(['error' => 'skus must be an array'], 422);
        }
        $skus = $reportService->normalizeRequestedSkus($skus);
        if ($skus === []) {
            return response()->json(['error' => 'Select at least one product'], 422);
        }
        if (count($skus) > PrcCprReportService::MAX_SKUS) {
            return response()->json([
                'error' => 'Select at most '.PrcCprReportService::MAX_SKUS.' products',
            ], 422);
        }

        try {
            $payload = $reportService->build($skus);

            return response()->json([
                'success' => true,
                'products' => $payload['products'],
                'excluded' => $payload['excluded'],
            ]);
        } catch (\Throwable $e) {
            Log::error('Prc Cpr report failed: '.$e->getMessage());

            return response()->json(['error' => 'Failed to generate report'], 500);
        }
    }

    /**
     * Display Price Increase view (same logic / datatable as pricing-master-cvr)
     */
    public function priceIncreaseView(Request $request)
    {
        // The compiled view is ~1.5MB; the 128M CLI-server default is not enough to render it.
        @ini_set('memory_limit', '512M');

        $mode = $request->query("mode");
        $demo = $request->query("demo");

        ['byType' => $channelsByType, 'logos' => $channelLogos] = $this->pricingChannelsByType();

        // Margin / ads rates behind the STD GROI/GPFT/GNROI/GNPFT columns — same saved formula as /std-pricing
        try {
            $stdFormula = app(StdPricingController::class)->savedFormula();
        } catch (\Throwable $e) {
            $stdFormula = ['sales_basis' => 'marketplace', 'margin' => 0.80, 'ads' => 0.10];
        }

        return view("market-places.price_increase_view", [
            "mode" => $mode,
            "demo" => $demo,
            "stdFormula" => $stdFormula,
            "channelsByType" => $channelsByType,
            "channelLogos" => $channelLogos,
            "ebayTakeHomeMap" => array_merge(
                MarketplacePercentage::ebayTakeHomeMap(),
                MarketplacePercentage::temuTakeHomeMap()
            ),
        ]);
    }

    /**
     * Active Channel Master channels grouped by type (B2C, B2B, C2C, Dropship, Wholesale, High Shipping ...).
     * Shared by /price-increase (Channels modal) and /lmp-overall (SPRICE $ rules) so both use the same grouping.
     *
     * @return array{byType: array<string, list<string>>, logos: array<string, string>}
     */
    public function pricingChannelsByType(): array
    {
        $channelsByType = [];
        $channelLogos = []; // channel name => logo URL (Channel Master "logo"), shown next to the channel name in the SKU modal
        try {
            $typeOrder = ['B2C' => 1, 'B2B' => 2, 'C2C' => 3, 'DROPSHIP' => 4, 'DS' => 4, 'WHOLESALE' => 5, 'HIGH SHIPPING' => 6];
            // Channels shown under the "High Shipping" column regardless of their Channel Master type.
            $highShippingChannels = ['bestbuy usa', 'purchasing power'];
            $hasLogoCol = Schema::hasColumn('channel_master', 'logo');
            $rows = ChannelMaster::query()
                ->where('status', 'Active')
                ->orderBy('channel')
                ->get($hasLogoCol ? ['channel', 'type', 'logo'] : ['channel', 'type']);
            foreach ($rows as $row) {
                $name = trim((string) $row->channel);
                if ($name === '') {
                    continue;
                }
                if ($hasLogoCol && ! empty($row->logo)) {
                    $channelLogos[$name] = '/storage/'.ltrim((string) $row->logo, '/');
                }
                $type = trim((string) ($row->type ?? ''));
                if (in_array(strtolower($name), $highShippingChannels, true)) {
                    $type = 'High Shipping';
                } elseif (str_contains(strtolower($name), 'mercari') || strtolower($name) === 'vinted') {
                    // Mercari (w/wo ship) and Vinted are listed under C2C
                    $type = 'C2C';
                }
                $channelsByType[$type !== '' ? $type : 'Other'][] = $name;
            }
            uksort($channelsByType, function ($a, $b) use ($typeOrder) {
                $oa = $typeOrder[strtoupper($a)] ?? 99;
                $ob = $typeOrder[strtoupper($b)] ?? 99;

                return $oa === $ob ? strcasecmp($a, $b) : $oa <=> $ob;
            });
        } catch (\Throwable $e) {
            Log::warning('Price Increase channels list failed: '.$e->getMessage());
        }

        return ['byType' => $channelsByType, 'logos' => $channelLogos];
    }

    /**
     * Pricing Errors Fix — same live CVR calculation as /price-increase, flat SKU×channel UI.
     */
    public function pricingErrorsFixView(Request $request): View
    {
        $channels = [];
        foreach ($this->pefChannelRegistry() as $key => $label) {
            $channels[] = ['key' => $key, 'label' => $label];
        }

        return view('market-places.pricing_errors_fix_view', [
            'mode' => $request->query('mode'),
            'demo' => $request->query('demo'),
            'channels' => $channels,
            'cache_calculated_at' => null,
            'initial_rows' => [],
            'dil_prmt_rules' => $this->pefDefaultDilPrmtRules(),
            'cvr_cpn_rules' => $this->pefDefaultCvrCpnRules(),
            'ebayTakeHomeMap' => array_merge(
                MarketplacePercentage::ebayTakeHomeMap(),
                MarketplacePercentage::temuTakeHomeMap()
            ),
        ]);
    }

    /**
     * Default Dil% slabs → PRMT% (first-time): >100% = 0 … 0–10% = 10.
     *
     * @return list<array{key:string,label:string,prmt:float|int}>
     */
    private function pefDefaultDilPrmtRules(): array
    {
        return ChannelPromoPricingController::sharedDilPrmtDefaults();
    }

    /**
     * Default CVR% slabs → CPN% (first-time): >7% = 0 … 0.01–1% = 9.
     * No 0% slab — CVR ≤ 0 maps to 0 CPN%.
     *
     * @return list<array{key:string,label:string,cpn:float|int}>
     */
    private function pefDefaultCvrCpnRules(): array
    {
        return [
            ['key' => '0.01-1', 'label' => '0.01–1%', 'cpn' => 9],
            ['key' => '1-1.5', 'label' => '1–1.5%', 'cpn' => 8],
            ['key' => '1.5-2', 'label' => '1.5–2%', 'cpn' => 7],
            ['key' => '2-3', 'label' => '2–3%', 'cpn' => 6],
            ['key' => '3-4', 'label' => '3–4%', 'cpn' => 5],
            ['key' => '4-5', 'label' => '4–5%', 'cpn' => 4],
            ['key' => '5-6', 'label' => '5–6%', 'cpn' => 3],
            ['key' => '6-6.5', 'label' => '6–6.5%', 'cpn' => 2],
            ['key' => '6.5-7', 'label' => '6.5–7%', 'cpn' => 1],
            ['key' => 'gt-7', 'label' => '> 7%', 'cpn' => 0],
        ];
    }

    /**
     * Load Dil vs PRMT rules (saved in channel_tabulator_column_settings, or defaults).
     */
    public function pricingErrorsFixDilPrmtRules(): JsonResponse
    {
        $defaults = $this->pefDefaultDilPrmtRules();
        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', ChannelPromoPricingController::DIL_PRMT_SHARED_STORE)
            ->first();
        $saved = is_array($row?->visibility) ? $row->visibility : null;
        if (! is_array($saved) || $saved === []) {
            return response()->json([
                'success' => true,
                'is_default' => true,
                'rules' => $defaults,
            ]);
        }

        // Merge saved PRMT values onto default slab keys/labels
        $byKey = [];
        foreach ($saved as $item) {
            if (! is_array($item)) {
                continue;
            }
            $k = (string) ($item['key'] ?? '');
            if ($k === '') {
                continue;
            }
            $byKey[$k] = $item;
        }
        $ranges = ChannelPromoPricingController::sanitizeSharedDilPrmtBuiltinRanges($saved);
        $rules = [];
        foreach ($defaults as $def) {
            $k = $def['key'];
            $prmt = array_key_exists($k, $byKey) && is_numeric($byKey[$k]['prmt'] ?? null)
                ? (float) $byKey[$k]['prmt']
                : $def['prmt'];
            $rules[] = ChannelPromoPricingController::withBuiltinDilPrmtRange([
                'key' => $k,
                'label' => $def['label'],
                'prmt' => $prmt,
            ], $ranges);
        }

        foreach (ChannelPromoPricingController::sanitizeSharedDilPrmtCustomRules($saved) as $custom) {
            $rules[] = $custom;
        }

        return response()->json([
            'success' => true,
            'is_default' => false,
            'rules' => $rules,
        ]);
    }

    /**
     * Persist Dil vs PRMT editable PRMT% rules.
     */
    public function pricingErrorsFixSaveDilPrmtRules(Request $request): JsonResponse
    {
        $defaults = $this->pefDefaultDilPrmtRules();
        $incoming = $request->input('rules');
        if (! is_array($incoming)) {
            return response()->json(['success' => false, 'message' => 'rules array required'], 422);
        }

        $byKey = [];
        foreach ($incoming as $item) {
            if (! is_array($item)) {
                continue;
            }
            $k = (string) ($item['key'] ?? '');
            if ($k === '') {
                continue;
            }
            $byKey[$k] = $item;
        }

        // Keep edited built-in ranges: client-sent ones, else what is already saved.
        $ranges = ChannelPromoPricingController::sharedDilPrmtBuiltinRangesFromStore();
        $ranges = array_merge($ranges, ChannelPromoPricingController::sanitizeSharedDilPrmtBuiltinRanges($incoming));

        $rules = [];
        foreach ($defaults as $def) {
            $k = $def['key'];
            $prmt = array_key_exists($k, $byKey) && is_numeric($byKey[$k]['prmt'] ?? null)
                ? round((float) $byKey[$k]['prmt'], 2)
                : (float) $def['prmt'];
            // Allow 0; clamp negatives
            if ($prmt < 0) {
                $prmt = 0;
            }
            $rules[] = ChannelPromoPricingController::withBuiltinDilPrmtRange([
                'key' => $k,
                'label' => $def['label'],
                'prmt' => $prmt,
            ], $ranges);
        }

        // Keep custom rows: use the ones sent by the client, else preserve what is already saved.
        $custom = ChannelPromoPricingController::sanitizeSharedDilPrmtCustomRules($incoming);
        if ($custom === []) {
            $custom = ChannelPromoPricingController::sharedDilPrmtCustomRulesFromStore();
        }
        foreach ($custom as $c) {
            $rules[] = $c;
        }

        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => ChannelPromoPricingController::DIL_PRMT_SHARED_STORE],
            ['visibility' => $rules, 'column_order' => array_column($rules, 'key')]
        );

        return response()->json(['success' => true, 'rules' => $rules]);
    }

    /**
     * Load CVR vs CPN rules (saved in channel_tabulator_column_settings, or defaults).
     */
    public function pricingErrorsFixCvrCpnRules(): JsonResponse
    {
        $defaults = $this->pefDefaultCvrCpnRules();
        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', 'pef_cvr_vs_cpn')
            ->first();
        $saved = is_array($row?->visibility) ? $row->visibility : null;
        if (! is_array($saved) || $saved === []) {
            return response()->json([
                'success' => true,
                'is_default' => true,
                'rules' => $defaults,
            ]);
        }

        $byKey = [];
        foreach ($saved as $item) {
            if (! is_array($item)) {
                continue;
            }
            $k = (string) ($item['key'] ?? '');
            if ($k === '') {
                continue;
            }
            $byKey[$k] = $item;
        }
        $rules = [];
        foreach ($defaults as $def) {
            $k = $def['key'];
            $cpn = array_key_exists($k, $byKey) && is_numeric($byKey[$k]['cpn'] ?? null)
                ? (float) $byKey[$k]['cpn']
                : $def['cpn'];
            $rules[] = [
                'key' => $k,
                'label' => $def['label'],
                'cpn' => $cpn,
            ];
        }

        return response()->json([
            'success' => true,
            'is_default' => false,
            'rules' => $rules,
        ]);
    }

    /**
     * Persist CVR vs CPN editable CPN% rules.
     */
    public function pricingErrorsFixSaveCvrCpnRules(Request $request): JsonResponse
    {
        $defaults = $this->pefDefaultCvrCpnRules();
        $incoming = $request->input('rules');
        if (! is_array($incoming)) {
            return response()->json(['success' => false, 'message' => 'rules array required'], 422);
        }

        $byKey = [];
        foreach ($incoming as $item) {
            if (! is_array($item)) {
                continue;
            }
            $k = (string) ($item['key'] ?? '');
            if ($k === '') {
                continue;
            }
            $byKey[$k] = $item;
        }

        $rules = [];
        foreach ($defaults as $def) {
            $k = $def['key'];
            $cpn = array_key_exists($k, $byKey) && is_numeric($byKey[$k]['cpn'] ?? null)
                ? round((float) $byKey[$k]['cpn'], 2)
                : (float) $def['cpn'];
            if ($cpn < 0) {
                $cpn = 0;
            }
            $rules[] = [
                'key' => $k,
                'label' => $def['label'],
                'cpn' => $cpn,
            ];
        }

        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => 'pef_cvr_vs_cpn'],
            ['visibility' => $rules, 'column_order' => array_column($rules, 'key')]
        );

        return response()->json(['success' => true, 'rules' => $rules]);
    }

    /**
     * PEF / channel CPN % → eBay1 public coded coupon (item_promotion / CODED_COUPON).
     * percent > 0: create campaign for that % (code SAVE{nn}PCT) or add SKU to existing same-% campaign.
     * percent = 0: remove SKU from coded coupon campaign(s).
     */
    public function pricingErrorsFixEbay1Coupon(Request $request): JsonResponse
    {
        $sku = trim((string) $request->input('sku', ''));
        $percent = $request->input('percent', $request->input('cpn_pct', null));
        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'sku required'], 422);
        }
        if (! is_numeric($percent)) {
            return response()->json(['success' => false, 'message' => 'percent required'], 422);
        }

        $result = app(\App\Services\Ebay1CouponService::class)
            ->syncSkuCouponPercent($sku, (float) $percent);

        return response()->json($result, ! empty($result['success']) ? 200 : 422);
    }

    /**
     * PEF PRMT % → eBay1 markdown sale event (item_price_markdown).
     * percent = 0 removes the SKU from sale campaign(s).
     */
    public function pricingErrorsFixEbay1Promotion(Request $request): JsonResponse
    {
        $sku = trim((string) $request->input('sku', ''));
        $percent = $request->input('percent', $request->input('prmt_pct', null));
        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'sku required'], 422);
        }
        if (! is_numeric($percent)) {
            return response()->json(['success' => false, 'message' => 'percent required'], 422);
        }

        // Each eBay account has its own listings/token: eBay 2 / eBay 3 pages must not push through the eBay 1 account.
        $channel = strtolower(trim((string) $request->input('channel', 'ebay1')));
        if (! in_array($channel, ['ebay1', 'ebay2', 'ebay2op', 'ebay3'], true)) {
            $channel = 'ebay1';
        }

        $result = \App\Services\Ebay1PromotionService::for($channel)
            ->syncSkuPromotionPercent($sku, (float) $percent);

        return response()->json($result, ! empty($result['success']) ? 200 : 422);
    }

    /**
     * PEF: pull live eBay 1/2/3 Price (GetItem) for only the given pushed SKUs.
     * Also returns SPRICE from each channel data_view for row patch (no full table reload).
     */
    public function pricingErrorsFixEbayPullPrices(Request $request): JsonResponse
    {
        $items = $request->input('items', []);
        if (! is_array($items) || $items === []) {
            return response()->json(['success' => false, 'message' => 'items required'], 422);
        }
        // Cap batch to avoid long GetItem storms
        $items = array_slice($items, 0, 100);
        $results = app(\App\Services\PefEbayPricePullService::class)->pullItems($items);
        $ok = count(array_filter($results, static fn ($r) => ! empty($r['success'])));

        return response()->json([
            'success' => $ok > 0,
            'ok_count' => $ok,
            'fail_count' => count($results) - $ok,
            'results' => $results,
        ]);
    }

    /**
     * Live PEF rows: unpivot getCvrDataJson(?for_pricing_errors_fix=1) via PricingErrorsFixCvrCacheBuilder.
     */
    public function pricingErrorsFixDataJson(Request $request): JsonResponse
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        try {
            $listedOnly = filter_var($request->query('listed_only', true), FILTER_VALIDATE_BOOLEAN);
            $wanted = $this->pefWantedChannelKeys($request);
            $built = app(PricingErrorsFixCvrCacheBuilder::class)->build($wanted, null, $listedOnly);

            return response()->json([
                'data' => $built['rows'],
                'meta' => [
                    'total' => count($built['rows']),
                    'channels' => $wanted,
                    'errors' => $built['errors'],
                    'source' => 'cvr-price-increase',
                    'calculated_at' => null,
                ],
            ])->withHeaders([
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
            ]);
        } catch (\Throwable $e) {
            Log::error('PEF dataJson: '.$e->getMessage());

            return response()->json(['error' => 'Failed to fetch pricing errors data', 'message' => $e->getMessage()], 500);
        }
    }

    public function pricingErrorsFixChannelsJson(): JsonResponse
    {
        $list = [];
        foreach ($this->pefChannelRegistry() as $key => $label) {
            $list[] = [
                'key' => $key,
                'label' => $label,
                'marketplace' => $key === 'ebay' ? 'ebay1' : $key,
            ];
        }

        return response()->json($list);
    }

    /**
     * Persist PEF toolbar badge counts into badges_data (+ daily history) for status dots / charts.
     */
    public function pricingErrorsFixBadgeSnapshot(Request $request): JsonResponse
    {
        $groiLt40 = $request->input('groi_lt40');
        $npftLt10 = $request->input('npft_lt10');
        if (! is_numeric($groiLt40) || ! is_numeric($npftLt10)) {
            return response()->json(['success' => false, 'message' => 'groi_lt40 and npft_lt10 are required'], 422);
        }

        $data = [
            'groi_lt40' => (int) $groiLt40,
            'npft_lt10' => (int) $npftLt10,
        ];
        BadgeData::saveForPage('pricing-errors-fix', $data);

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function pricingErrorsFixQueuePush(Request $request, PricingErrorsFixPushJobStore $store): JsonResponse
    {
        $items = $request->input('items', []);
        if (! is_array($items) || $items === []) {
            return response()->json(['success' => false, 'message' => 'No items to push'], 400);
        }

        $current = $store->load();
        if ($store->isActive($current) && ! $store->isStale($current)) {
            return response()->json(array_merge($store->toApiResponse($current), [
                'success' => false,
                'message' => 'A price push is already running. Wait for it to finish or cancel it.',
            ]), 409);
        }
        if ($store->isActive($current)) {
            $store->forceStop('Cleared a stale push job (no worker was processing it).');
            $this->pefReleaseUniqueJobLock(RunPricingErrorsFixPushJob::class, 'pricing-errors-fix-push');
        }

        $tasks = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $tasks[] = [
                'row_id' => $item['row_id'] ?? null,
                'sku' => $item['sku'] ?? null,
                'marketplace' => $item['marketplace'] ?? null,
                'channel' => $item['channel'] ?? null,
                'price' => $item['price'] ?? null,
                'sprice' => $item['sprice'] ?? null,
                'self_pick_price' => $item['self_pick_price'] ?? null,
                'goods_id' => $item['goods_id'] ?? null,
                'sku_id' => $item['sku_id'] ?? null,
                'product_id' => $item['product_id'] ?? null,
            ];
        }

        $skipMpOnCallLimit = filter_var(
            $request->input('skip_mp_on_call_limit', true),
            FILTER_VALIDATE_BOOLEAN
        );

        $job = $store->create($tasks, [
            'skip_mp_on_call_limit' => $skipMpOnCallLimit,
        ]);
        if ((int) ($job['total'] ?? 0) === 0) {
            return response()->json(['success' => false, 'message' => 'No valid push items (need SKU + price > 0)'], 400);
        }

        $this->pefReleaseUniqueJobLock(RunPricingErrorsFixPushJob::class, 'pricing-errors-fix-push');

        // Prefer a single CLI worker. Do not also dispatch to the queue — that boots a second
        // Laravel process and can exhaust MySQL max_connections on XAMPP during bulk push.
        $spawned = $this->spawnPricingErrorsFixPushWorker();
        if (! $spawned) {
            try {
                RunPricingErrorsFixPushJob::dispatch();
                Log::warning('PEF push sync spawn failed — fell back to queue dispatch');
            } catch (\Throwable $e) {
                Log::error('PEF push queue dispatch also failed', ['error' => $e->getMessage()]);
            }
        }

        $store->update(function (array $state) use ($spawned) {
            $state['last_message'] = $spawned
                ? 'Worker started — pushing '.$state['total'].' row(s)…'
                : 'Queued — waiting for worker (spawn failed; ensure queue:work --queue=pricing-errors-fix-push)';
            $state['worker_spawned_at'] = now()->toDateTimeString();

            return $state;
        });

        return response()->json(array_merge($store->toApiResponse($store->load()), [
            'success' => true,
            'message' => 'Price push started ('.$job['total'].' row(s)). Processing in background with retries…',
            'worker_spawned' => $spawned,
        ]));
    }

    public function pricingErrorsFixPushJobStatus(PricingErrorsFixPushJobStore $store): JsonResponse
    {
        $state = $store->load();

        // Only respawn when stuck AND no runner already holds the lock (avoids connection storms).
        if ($store->isActive($state) && $this->pefPushLooksStuck($state) && ! $this->pefPushRunnerLockHeld()) {
            $this->pefReleaseUniqueJobLock(RunPricingErrorsFixPushJob::class, 'pricing-errors-fix-push');
            $kicked = $this->spawnPricingErrorsFixPushWorker();
            $store->update(function (array $s) use ($kicked) {
                $s['last_message'] = $kicked
                    ? 'Worker re-started after stall — continuing push…'
                    : 'Push stalled — could not start worker. Click Cancel, then Push again, or run: php artisan pricing-errors:push-run --sync';
                $s['worker_spawned_at'] = now()->toDateTimeString();

                return $s;
            });
            $state = $store->load();
        }

        return response()->json($store->toApiResponse($state));
    }

    public function pricingErrorsFixCancelPush(PricingErrorsFixPushJobStore $store): JsonResponse
    {
        $job = $store->forceStop('Cancelled by user.');
        $this->pefReleaseUniqueJobLock(RunPricingErrorsFixPushJob::class, 'pricing-errors-fix-push');

        return response()->json(array_merge($store->toApiResponse($job), [
            'success' => true,
            'message' => 'Push cancelled.',
        ]));
    }

    /**
     * Display WMPNM Dil view (copy of price-increase; same datatable /cvr-master-data-json)
     */
    public function wmpnmDilView(Request $request)
    {
        $mode = $request->query("mode");
        $demo = $request->query("demo");

        return view("market-places.wmpnm_dil_view", [
            "mode" => $mode,
            "demo" => $demo,
        ]);
    }

    /**
     * Get CVR Master data as JSON for tabulator
     * Fetches data from ProductMaster and ShopifySku
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getCvrDataJson(Request $request)
    {
        // The full table build needs ~250MB+; the 128M default of php -S / artisan serve dies with a fatal
        // "Allowed memory size exhausted" and /price-increase never gets its data.
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        try {
            // When true: attach per-SKU pef_channels[] for Pricing Errors Fix cache (bulk, not channel tabulators)
            $forPef = filter_var($request->query('for_pricing_errors_fix', false), FILTER_VALIDATE_BOOLEAN);

            // Fetch product master (only columns needed for CVR table — avoid hydrating unused wide columns)
            $productMasterRows = ProductMaster::query()
                ->select(['id', 'sku', 'parent', 'Values'])
                ->get();

            // Get all unique SKUs from product master (excluding PARENT rows)
            $skus = $productMasterRows
                ->filter(function ($item) {
                    return stripos($item->sku, 'PARENT') === false;
                })
                ->pluck("sku")
                ->toArray();

            // Fetch shopify data for these SKUs (for inventory and overall L30)
            $shopifyData = ShopifySku::mapByProductSkus($skus);

            // Amazon channel Ads% — same as /all-marketplace-master & OV L30 Amazon tacos_ch
            // Used for Amz SPFT / SNROI on /price-increase (Sprice modal + table columns)
            $amazonChannelAdsPct = 0.0;
            try {
                $amzChRow = ChannelMasterCalculatedData::query()
                    ->whereRaw('LOWER(TRIM(channel)) = ?', ['amazon'])
                    ->first(['ads_percentage', 'tacos_percentage']);
                if ($amzChRow) {
                    if ($amzChRow->ads_percentage !== null && $amzChRow->ads_percentage !== '') {
                        $amazonChannelAdsPct = round((float) $amzChRow->ads_percentage, 2);
                    } elseif ($amzChRow->tacos_percentage !== null && $amzChRow->tacos_percentage !== '') {
                        $amazonChannelAdsPct = round((float) $amzChRow->tacos_percentage, 2);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('CVR Master: Amazon channel Ads% load failed: '.$e->getMessage());
            }

            // Amazon price / views — same datasheet match as /amazon-tabulator-view
            // (spaces removed + PCS/PC fold, then pickBestForProductSku).
            $amazonDatasheetsByNorm = AmazonDatasheet::groupedByNormalizedSku();
            $amazonDatasheets = $amazonDatasheetsByNorm->flatten(1);

            // A L30 — same Pacific window and order units as /amazon-tabulator-view.
            $amazonL30UnitsBySku = [];
            try {
                [$amazonL30Start, $amazonL30End] = AmazonOrder::dailySalesL30Window(
                    \App\Http\Controllers\Sales\AmazonSalesController::DAILY_SALES_WINDOW_DAYS
                );
                $amazonL30UnitsBySku = AmazonOrder::unitsSoldBySkuForWindow($amazonL30Start, $amazonL30End);
            } catch (\Throwable $e) {
                Log::warning('CVR Master: Amazon daily-sales L30 units failed: '.$e->getMessage());
            }
            
            Log::info('CVR Master - Amazon Data fetched', [
                'amazon_datasheets' => $amazonDatasheets->count(),
                'amazon_l30_skus' => count($amazonL30UnitsBySku),
            ]);

            // Normalize SKU function (matching WalmartSheetUploadController)
            $normalizeSku = fn($sku) => strtoupper(trim(preg_replace('/\s+/', ' ', str_replace("\xc2\xa0", ' ', $sku))));
            $normalizedSkus = collect($skus)->map($normalizeSku)->values()->all();
            
            // Fetch Walmart data (matching WalmartSheetUploadController)
            $walmartPriceData = WalmartPriceData::whereIn('sku', $skus)->get()->keyBy('sku');
            $walmartViewsData = WalmartListingViewsData::whereIn("sku", $skus)->get()->keyBy("sku");
            $walmartDataView = WalmartDataView::whereIn('sku', $skus)->get()->keyBy('sku');

            // Amazon SPRICE / STANDARD_PRICE from amazon_data_view (same store as /amazon-tabulator-view)
            // SP also resolves across Sku Link LMP siblings (same as /amazon-standard-price).
            $amazonSpLinkGroupService = null;
            try {
                $amazonSpLinkGroupService = app(LmpSkuGroupService::class);
                $amazonSpLinkGroupService->prepareForSkus($skus);
                $amazonSpLinkedMembers = [];
                foreach ($skus as $skuForLink) {
                    foreach ($amazonSpLinkGroupService->groupContaining((string) $skuForLink) as $member) {
                        $m = trim((string) $member);
                        if ($m !== '') {
                            $amazonSpLinkedMembers[] = $m;
                        }
                    }
                }
                $amazonSpLinkedMembers = array_values(array_unique($amazonSpLinkedMembers));
            } catch (\Throwable $e) {
                $amazonSpLinkedMembers = $skus;
            }
            $amazonDataViewRows = AmazonDataView::where(function ($q) use ($skus, $amazonSpLinkedMembers) {
                $q->whereIn('sku', $skus);
                if (! empty($amazonSpLinkedMembers)) {
                    $q->orWhereIn('sku', $amazonSpLinkedMembers);
                    $upperMembers = array_values(array_unique(array_map(
                        fn ($s) => strtoupper(trim((string) $s)),
                        $amazonSpLinkedMembers
                    )));
                    if ($upperMembers !== []) {
                        $q->orWhereIn(DB::raw('UPPER(TRIM(sku))'), $upperMembers);
                    }
                }
            })->get();
            $amazonDataViewBySku = $amazonDataViewRows->keyBy('sku');
            $amazonDataViewBySkuUpper = $amazonDataViewRows->keyBy(fn ($r) => strtoupper(trim((string) $r->sku)));

            // Temu SPRICE from temu_data_view (same store as /temu-decrease)
            $temuDataViewRows = Schema::hasTable('temu_data_view')
                ? TemuDataView::whereIn('sku', $skus)->get()
                : collect();
            $temuDataViewBySku = $temuDataViewRows->keyBy('sku');
            $temuDataViewBySkuUpper = $temuDataViewRows->keyBy(fn ($r) => strtoupper(trim((string) $r->sku)));

            // SPRICE of the /price-increase modal ("SPRICE $" box): Amazon's saved SPRICE, else the first channel that has one.
            // The Amz SPRICE column + its SGPFT / SGROI / SPFT / SNROI follow it, so the table matches the modal.
            $modalSpriceFallbackBySku = $this->loadModalSpriceFallbackBySku($skus);

            // The modal's own "SPRICE $" box value (price_increase_box_sprices, one row per SKU) — shown in the table's SPRICE $ column
            $boxSpriceBySku = [];
            try {
                if (Schema::hasTable('price_increase_box_sprices')) {
                    foreach (DB::table('price_increase_box_sprices')->where('sprice', '>', 0)->get(['sku', 'sprice']) as $boxRow) {
                        $boxSpriceBySku[strtoupper(trim((string) $boxRow->sku))] = round((float) $boxRow->sprice, 2);
                    }
                }
            } catch (\Throwable $e) {
                $boxSpriceBySku = [];
            }

            // Channels whose last price push did NOT go through (pending retry / gave up), counted per SKU — shown in red in the Hist column
            $pushFailedBySku = [];
            try {
                if (Schema::hasTable('price_push_pendings')) {
                    // Same rows as the red alert (no AliExpress, no "not listed" SKUs)
                    $pushFailedBySku = \App\Services\PricePushPendingService::alertableOutstanding()
                        ->groupBy('sku')
                        ->map(fn ($g) => $g->count())
                        ->all();
                }
            } catch (\Throwable $e) {
                $pushFailedBySku = [];
            }

            Log::info('CVR Master - Walmart Data fetched', [
                'price_data' => $walmartPriceData->count(),
                'views_data' => $walmartViewsData->count(),
                'data_view' => $walmartDataView->count()
            ]);

            // Fetch Walmart campaign data (L30)
            $walmartCampaignReportsL30 = WalmartCampaignReport::where('report_range', 'L30')
                ->whereIn('campaignName', $normalizedSkus)
                ->get()
                ->keyBy(fn($item) => $normalizeSku($item->campaignName));
            
            Log::info('CVR Master - Walmart Campaigns fetched', [
                'total_campaigns' => $walmartCampaignReportsL30->count(),
                'campaign_skus' => $walmartCampaignReportsL30->keys()->take(10)->toArray()
            ]);

            // Fetch Walmart order data for L30 totals
            $walmartOrderTotals = WalmartOrderData::whereIn('sku', $skus)
                ->where('status', '!=', 'Canceled')
                ->selectRaw('sku, SUM(qty) as total_qty, SUM(item_cost) as total_revenue')
                ->groupBy('sku')
                ->get()
                ->keyBy('sku');
            
            Log::info('CVR Master - Walmart Orders fetched', [
                'total_orders' => $walmartOrderTotals->count(),
                'sample_skus' => $walmartOrderTotals->keys()->take(10)->toArray()
            ]);

            // TikTok — same sources/formulas as /tiktok-pricing
            // Margin: marketplace_percentages.marketplace = TiktokShop only
            $tiktokMarketplace = MarketplacePercentage::where('marketplace', 'TiktokShop')->first();
            $tiktokPercentage = $tiktokMarketplace ? ((float) $tiktokMarketplace->percentage / 100) : 0;

            $skusUpperTt = array_values(array_unique(array_map(
                static fn ($s) => strtoupper((string) $s),
                $skus
            )));

            // Products keyed UPPER(sku)
            $tiktokProducts = TikTokProduct::whereIn('sku', $skusUpperTt)
                ->get()
                ->keyBy(fn ($item) => strtoupper((string) $item->sku));

            // L30 from tiktok_orders (last 30 California calendar days) — same as /tiktok-pricing
            $tiktokL30BySku = [];
            try {
                $tiktokL30BySku = \App\Models\TiktokOrder::soldQtyL30($skusUpperTt, 30);
            } catch (\Throwable $e) {
                Log::warning('CVR Master TikTok L30 (tiktok_orders): ' . $e->getMessage());
            }

            // Campaign spend L30+L7 by campaign_name (= SKU) — same as /tiktok-pricing TACOS%
            $tiktokSpendBySku = [];
            try {
                if (Schema::hasTable('tiktok_campaign_reports')) {
                    foreach (['L30', 'L7'] as $ttRange) {
                        TiktokCampaignReport::where('report_range', $ttRange)
                            ->where('creative_type', 'Product card')
                            ->whereNotNull('campaign_name')->where('campaign_name', '!=', '')
                            ->whereNotNull('product_id')->where('product_id', '!=', '')
                            ->selectRaw('UPPER(TRIM(campaign_name)) as sku_upper, SUM(cost) as total_cost')
                            ->groupBy(DB::raw('UPPER(TRIM(campaign_name))'))
                            ->get()
                            ->each(function ($row) use (&$tiktokSpendBySku) {
                                $k = (string) ($row->sku_upper ?? '');
                                if ($k === '') {
                                    return;
                                }
                                $tiktokSpendBySku[$k] = ($tiktokSpendBySku[$k] ?? 0) + (float) ($row->total_cost ?? 0);
                            });
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('CVR Master TikTok campaign spend: ' . $e->getMessage());
            }

            // Shop data view overrides for views / may hold SPRICE (keyed normalized UPPER)
            $tiktokShopByNormSku = [];
            try {
                if (Schema::hasTable('tiktok_shop_data_views') && $skusUpperTt !== []) {
                    TiktokShopDataView::query()
                        ->whereIn(DB::raw('UPPER(TRIM(sku))'), $skusUpperTt)
                        ->get()
                        ->each(function ($row) use (&$tiktokShopByNormSku) {
                            $k = strtoupper(str_replace("\u{00a0}", ' ', trim((string) $row->sku)));
                            if ($k !== '') {
                                $tiktokShopByNormSku[$k] = $row;
                            }
                        });
                }
            } catch (\Throwable $e) {
                Log::warning('CVR Master TikTok shop data views: ' . $e->getMessage());
            }

            Log::info('CVR Master - TikTok Data fetched', [
                'tiktok_products' => $tiktokProducts->count(),
                'tiktok_l30_skus' => count(array_filter($tiktokL30BySku, fn ($q) => (int) $q > 0)),
                'tiktok_spend_skus' => count($tiktokSpendBySku),
                'tiktok_percentage' => $tiktokPercentage * 100 . '%'
            ]);

            // TikTok 2 — same margin as TikTok 1: marketplace_percentages.marketplace = TiktokShop
            $tiktok2Marketplace = MarketplacePercentage::where('marketplace', 'TiktokShop')->first();
            $tiktok2Percentage = $tiktok2Marketplace ? ((float) $tiktok2Marketplace->percentage / 100) : 0;
            $tiktok2Products = collect();
            $tiktok2L30BySku = [];
            $tiktok2ShopByNormSku = [];
            try {
                if (Schema::hasTable('tiktok_products_two')) {
                    $tiktok2Products = TikTokProductTwo::whereIn('sku', $skusUpperTt)
                        ->get()
                        ->keyBy(fn ($item) => strtoupper((string) $item->sku));
                }
                if (Tiktok2Order::tableReady()) {
                    $tiktok2L30BySku = Tiktok2Order::soldQtyL30($skusUpperTt, 30);
                }
                if (Schema::hasTable('tiktok_two_shop_data_views') && $skusUpperTt !== []) {
                    TiktokTwoShopDataView::query()
                        ->whereIn(DB::raw('UPPER(TRIM(sku))'), $skusUpperTt)
                        ->get()
                        ->each(function ($row) use (&$tiktok2ShopByNormSku) {
                            $k = strtoupper(str_replace("\u{00a0}", ' ', trim((string) $row->sku)));
                            if ($k !== '') {
                                $tiktok2ShopByNormSku[$k] = $row;
                            }
                        });
                }
                Log::info('CVR Master - TikTok 2 Data fetched', [
                    'tiktok2_products' => $tiktok2Products->count(),
                    'tiktok2_l30_skus' => count(array_filter($tiktok2L30BySku, fn ($q) => (int) $q > 0)),
                    'tiktok2_percentage' => ($tiktok2Percentage * 100) . '%',
                ]);
            } catch (\Throwable $e) {
                Log::warning('CVR Master - TikTok 2 data fetch skipped: ' . $e->getMessage());
            }

            // Get BestBuy percentage from MarketplacePercentage (default 80%)
            $bestbuyMarketplace = MarketplacePercentage::where('marketplace', 'BestbuyUSA')->first();
            $bestbuyPercentage = $bestbuyMarketplace ? ($bestbuyMarketplace->percentage / 100) : 0.80;
            
            // Fetch BestBuy products (same as /bestbuy-pricing: live MCM OF21 only)
            $bestbuyProducts = collect(BestBuyPricingController::indexProductsByNormalizedSku(
                BestbuyUsaProduct::query()->get()
            ));
            $bbFreshAfter = BestBuyPricingController::latestMcmFreshAfter();

            Log::info('CVR Master - BestBuy Data fetched', [
                'bestbuy_products' => $bestbuyProducts->count(),
                'bestbuy_percentage' => $bestbuyPercentage * 100 . '%'
            ]);

            // Get Shopify B2C percentage from MarketplacePercentage (default 100%)
            $shopifyB2CMarketplace = MarketplacePercentage::where('marketplace', 'ShopifyB2C')->first();
            $shopifyB2CPercentage = $shopifyB2CMarketplace ? ($shopifyB2CMarketplace->percentage / 100) : 1.00;
            
            Log::info('CVR Master - Shopify B2C Data fetched', [
                'shopifyb2c_percentage' => $shopifyB2CPercentage * 100 . '%'
            ]);

            // Get Macy's percentage from MarketplacePercentage (default 80%)
            $macyMarketplace = MarketplacePercentage::where('marketplace', 'Macys')->first();
            $macyPercentage = $macyMarketplace ? ($macyMarketplace->percentage / 100) : 0.80;

            // Same price source as /macys-pricing: MCM OF21 → macy_products.price.
            $normalizeMacySku = static fn ($s) => strtoupper(trim(preg_replace('/\s+/u', ' ', str_replace("\u{00a0}", ' ', (string) $s))));
            $macyProducts = MacyProduct::whereIn('sku', $skus)->get()
                ->keyBy(fn ($m) => $normalizeMacySku($m->sku));
            $macyPriceSheet = MacysPriceData::whereIn('sku', array_values(array_unique(array_merge(
                    $skus,
                    array_map('strtoupper', $skus)
                ))))
                ->get()
                ->keyBy(fn ($m) => $normalizeMacySku($m->sku));

            Log::info('CVR Master - Macy Data fetched', [
                'macy_products' => $macyProducts->count(),
                'macy_price_sheet' => $macyPriceSheet->count(),
                'macy_percentage' => $macyPercentage * 100 . '%'
            ]);

            // Get Reverb percentage from MarketplacePercentage (default 85%) — same as /reverb-pricing
            $reverbMarketplace = MarketplacePercentage::where('marketplace', 'Reverb')->first();
            $reverbPercentage = $reverbMarketplace ? ((float) $reverbMarketplace->percentage / 100) : 0.85;

            // Channel Ads% (Bump ÷ L30 Sales) — same source as /reverb-pricing PFT% = GPFT% − Ads%
            $reverbChannelAdsPct = (float) (
                ChannelMasterCalculatedData::where('channel', 'Reverb')->value('ads_percentage')
                ?? ChannelMasterCalculatedData::where('channel', 'like', 'Reverb%')->value('ads_percentage')
                ?? 0
            );

            // Same normalized SKU lookup as /reverb-pricing (spacing / case / PCS drift)
            $reverbProductsByNorm = ReverbProduct::buildLookupByNormalizedSku($skus);

            Log::info('CVR Master - Reverb Data fetched', [
                'reverb_products' => count($reverbProductsByNorm),
                'reverb_percentage' => $reverbPercentage * 100 . '%'
            ]);

            // Get Doba percentage from MarketplacePercentage (same as /doba-tabulator; default 95%)
            $dobaMarketplace = MarketplacePercentage::where('marketplace', 'Doba')->first();
            $dobaPercentage = $dobaMarketplace ? ((float) $dobaMarketplace->percentage / 100) : 0.95;

            // Fetch Doba product data — key by normalized SKU like DobaController
            $normalizeDobaSku = static fn ($s) => strtoupper(trim((string) $s));
            $dobaMetrics = DobaMetric::whereIn('sku', $skus)->get()
                ->keyBy(fn ($m) => $normalizeDobaSku($m->sku));
            $missingDobaSkus = collect($skus)
                ->map($normalizeDobaSku)
                ->unique()
                ->reject(fn ($s) => $dobaMetrics->has($s))
                ->values();
            if ($missingDobaSkus->isNotEmpty()) {
                DobaMetric::query()
                    ->where(function ($q) use ($missingDobaSkus) {
                        foreach ($missingDobaSkus as $s) {
                            $q->orWhereRaw('UPPER(TRIM(sku)) = ?', [$s]);
                        }
                    })
                    ->get()
                    ->each(function ($m) use ($dobaMetrics, $normalizeDobaSku) {
                        $dobaMetrics->put($normalizeDobaSku($m->sku), $m);
                    });
            }

            Log::info('CVR Master - Doba Data fetched', [
                'doba_metrics' => $dobaMetrics->count(),
                'doba_percentage' => $dobaPercentage * 100 . '%'
            ]);

            // Fetch Temu data for GPFT/AD/PFT calculations
            // Pricing map onto ProductMaster SKUs via normalized SKU
            $temuPricingsAll = collect();
            if (Schema::hasTable('temu_metrics')) {
                $temuMetricCols = ['sku', 'base_price', 'goods_id', 'quantity'];
                if (Schema::hasColumn('temu_metrics', 'recommended_base_price')) {
                    $temuMetricCols[] = 'recommended_base_price';
                }
                if (Schema::hasColumn('temu_metrics', 'product_clicks_l30')) {
                    $temuMetricCols[] = 'product_clicks_l30';
                }
                if (Schema::hasColumn('temu_metrics', 'sku_id')) {
                    $temuMetricCols[] = 'sku_id';
                }
                $temuPricingsAll = TemuMetric::query()->get($temuMetricCols);
            }
            $temuPricingByProductSku = $this->buildTemuPricingMapForProductSkus($temuPricingsAll, $skus);
            $temuPricings = collect($temuPricingByProductSku)->filter(); // keyed by PM sku

            // L30 qty — same source as /temu-tabulator (/temu/daily-data → temu_orders)
            $temuL30ByProductSku = array_fill_keys($skus, 0);
            try {
                [$temuL30Start, $temuL30End] = TemuShopifySalesService::channelMasterL30Window();
                $temuOrderRows = TemuShopifySalesService::getOrdersTableRows($temuL30Start, $temuL30End);
                $temuNormToPmSku = [];
                $temuNoSpaceToPmSku = [];
                foreach ($skus as $pmSku) {
                    $n = self::normalizeTemuSkuForCvr((string) $pmSku);
                    $temuNormToPmSku[$n] = $pmSku;
                    $ns = str_replace(' ', '', $n);
                    if ($ns !== '') {
                        $temuNoSpaceToPmSku[$ns] = $pmSku;
                    }
                }
                foreach ($temuOrderRows as $orderRow) {
                    $raw = trim((string) ($orderRow['contribution_sku'] ?? ''));
                    if ($raw === '') {
                        continue;
                    }
                    $n = self::normalizeTemuSkuForCvr($raw);
                    $pmKey = $temuNormToPmSku[$n] ?? null;
                    if ($pmKey === null) {
                        $ns = str_replace(' ', '', $n);
                        $pmKey = $temuNoSpaceToPmSku[$ns] ?? null;
                    }
                    if ($pmKey === null) {
                        continue;
                    }
                    $temuL30ByProductSku[$pmKey] += (int) ($orderRow['quantity_purchased'] ?? 0);
                }
            } catch (\Throwable $e) {
                Log::warning('CVR Master Temu L30 (temu_orders / temu-tabulator): ' . $e->getMessage());
            }

            // Margin — marketplace_percentages Temu (temu-decrease / temu-tabulator)
            $temuPercentage = TemuShopifySalesService::temuMarginDecimal();

            // Temu views by goods_id — Seller Center sheet temu_view_data.product_clicks
            // (same as /temu-decrease). Fallback: Ads API temu_metrics.product_clicks_l30.
            $temuViewByGoodsId = [];
            if (Schema::hasTable('temu_view_data')) {
                TemuViewData::selectRaw('goods_id, SUM(product_clicks) as product_clicks')
                    ->whereNotNull('goods_id')
                    ->where('goods_id', '!=', '')
                    ->groupBy('goods_id')
                    ->get()
                    ->each(function ($row) use (&$temuViewByGoodsId) {
                        $key = TemuGoodsIdHelper::normalizeKey($row->goods_id);
                        $clicks = (int) ($row->product_clicks ?? 0);
                        if ($key !== null && $key !== '') {
                            $temuViewByGoodsId[$key] = $clicks;
                        }
                        $rawGid = (string) ($row->goods_id ?? '');
                        if ($rawGid !== '') {
                            $temuViewByGoodsId[$rawGid] = $clicks;
                        }
                    });
            }
            if (Schema::hasTable('temu_metrics') && Schema::hasColumn('temu_metrics', 'product_clicks_l30')) {
                TemuMetric::query()
                    ->select('goods_id', 'product_clicks_l30')
                    ->whereNotNull('goods_id')
                    ->where('goods_id', '!=', '')
                    ->get()
                    ->each(function ($row) use (&$temuViewByGoodsId) {
                        $key = TemuGoodsIdHelper::normalizeKey($row->goods_id);
                        if ($key === '' || $key === null) {
                            return;
                        }
                        // Sheet wins when present; only fill missing goods from Ads API
                        if (isset($temuViewByGoodsId[$key])) {
                            return;
                        }
                        $clicks = (int) ($row->product_clicks_l30 ?? 0);
                        $temuViewByGoodsId[$key] = $clicks;
                        $rawGid = (string) ($row->goods_id ?? '');
                        if ($rawGid !== '' && ! isset($temuViewByGoodsId[$rawGid])) {
                            $temuViewByGoodsId[$rawGid] = $clicks;
                        }
                    });
            }

            // Temu Ads spend — ads sheet → temu_campaign_reports (same as /temu-decrease)
            [$temuSpendByGoodsId, $temuSpendBySku, $temuSpendBySkuLoose] = $this->loadTemuCampaignSpendIndexes('L30');
            // Aggregate Ads% (~2.6%) applied to every Temu row — same as /temu-decrease badgeAvgAds
            $temuAggregateAdsPercent = $this->resolveTemuAggregateAdsPercent('L30');

            Log::info('CVR Master - Temu Data fetched', [
                'temu_pricings' => $temuPricings->count(),
                'temu_view_goods_ids' => count($temuViewByGoodsId),
                'temu_campaign_spend_goods' => count($temuSpendByGoodsId),
                'temu_aggregate_ads_percent' => $temuAggregateAdsPercent,
                'temu_percentage' => $temuPercentage * 100 . '%'
            ]);

            $temu2L30ByProductSku = array_fill_keys($skus, 0);
            $temu2PricingByProductSku = array_fill_keys($skus, null);
            $temu2ViewByGoodsId = [];
            $temu2SpendByGoodsId = [];
            if (Schema::hasTable('temu2_view_data')) {
                foreach (
                    Temu2ViewData::selectRaw('goods_id, SUM(product_clicks) as product_clicks')
                        ->groupBy('goods_id')
                        ->get() as $r
                ) {
                    $clicks = (int) ($r->product_clicks ?? 0);
                    $rawGid = (string) ($r->goods_id ?? '');
                    if ($rawGid !== '') {
                        $temu2ViewByGoodsId[$rawGid] = $clicks;
                    }
                    $nk = TemuGoodsIdHelper::normalizeKey($r->goods_id);
                    if ($nk) {
                        $temu2ViewByGoodsId[$nk] = $clicks;
                    }
                }
            }
            // L30 Ads spend from /temu2/ads upload (temu2_campaign_reports)
            if (Schema::hasTable('temu2_campaign_reports')) {
                try {
                    foreach (
                        Temu2CampaignReport::where('report_range', 'L30')
                            ->selectRaw('goods_id, COALESCE(SUM(spend), 0) as spend')
                            ->groupBy('goods_id')
                            ->get() as $r
                    ) {
                        $spend = round((float) ($r->spend ?? 0), 2);
                        $rawGid = (string) ($r->goods_id ?? '');
                        if ($rawGid !== '') {
                            $temu2SpendByGoodsId[$rawGid] = $spend;
                        }
                        $nk = TemuGoodsIdHelper::normalizeKey($r->goods_id);
                        if ($nk) {
                            $temu2SpendByGoodsId[$nk] = $spend;
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('CVR Master - Temu 2 campaign spend load skipped: ' . $e->getMessage());
                }
            }
            if (Schema::hasTable('temu2_pricing') && Schema::hasTable('temu2_daily_data')) {
                try {
                    $temu2L30ByProductSku = $this->buildTemu2L30ByProductSkusMap($skus, true);
                    $temu2MetricCols = ['sku', 'base_price', 'goods_id'];
                    if (Schema::hasColumn('temu2_metrics', 'sku_id')) {
                        $temu2MetricCols[] = 'sku_id';
                    }
                    $temu2PricingsAll = Temu2Metric::query()->get($temu2MetricCols);
                    $temu2PricingByProductSku = $this->buildTemu2PricingMapForProductSkus($temu2PricingsAll, $skus);
                    Log::info('CVR Master - Temu 2 Data fetched', [
                        'temu2_pricing_rows'   => $temu2PricingsAll->count(),
                        'temu2_skus_w_l30'     => count(array_filter($temu2L30ByProductSku, fn ($q) => (int) $q > 0)),
                        'temu2_spend_goods'    => count($temu2SpendByGoodsId),
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('CVR Master - Temu 2 batch load skipped: ' . $e->getMessage());
                    $temu2L30ByProductSku = array_fill_keys($skus, 0);
                    $temu2PricingByProductSku = array_fill_keys($skus, null);
                }
            } else {
                Log::info('CVR Master - temu2_pricing / temu2_daily_data not found; Temu 2 CVR fields skipped. Run: php artisan migrate (see 2026_04_20_000001_create_temu2_pricing_and_temu2_data_view_tables, 2026_03_14_100000_create_temu2_daily_data_table).');
            }

            // Fetch eBay data (eBay 1, 2, 3)
            $ebayMetrics = EbayMetric::whereIn('sku', $skus)->get()->keyBy('sku');
            $ebay2Metrics = Ebay2Metric::whereIn('sku', $skus)->get()->keyBy('sku');
            $ebay3Metrics = Ebay3Metric::whereIn('sku', $skus)->get()->keyBy('sku');
            
            // eBay take-home from marketplace_percentages (no hardcoded 0.85 / 0.80 / 1)
            $ebay1Percentage = MarketplacePercentage::takeHomeDecimal('Ebay');
            $ebay2Percentage = MarketplacePercentage::takeHomeDecimal('EbayTwo');
            $ebay3Percentage = MarketplacePercentage::takeHomeDecimal('EbayThree');

            // Channel Ads% — same sources as /ebay-tabulator-view, /ebay2-tabulator-view, /ebay3-tabulator-view
            // (PFT% = GPFT% − Ads% on every row)
            $channelMasterCtrl = app(ChannelMasterController::class);
            $ebay1ChannelAdsPct = (float) $channelMasterCtrl->getEbayMasterAdsPercent();
            $ebay2ChannelAdsPct = (float) $channelMasterCtrl->getEbaytwoMasterAdsPercent();
            $ebay3ChannelAdsPct = method_exists($channelMasterCtrl, 'getEbaythreeMasterAdsPercent')
                ? (float) $channelMasterCtrl->getEbaythreeMasterAdsPercent()
                : 0.0;
            
            Log::info('CVR Master - eBay Data fetched', [
                'ebay1_metrics' => $ebayMetrics->count(),
                'ebay2_metrics' => $ebay2Metrics->count(),
                'ebay3_metrics' => $ebay3Metrics->count()
            ]);

            // PEF: Doba Pre-Paid L30 (pickup-with-prepaid-label orders only) — same query as /doba_withoutship
            $dobaPickupL30BySku = [];
            $dobaRegularL30BySku = null; // null = doba_daily_data unavailable → keep metric quantity_l30
            if ($forPef) {
                try {
                    if (Schema::hasTable('doba_daily_data')) {
                        $dobaRegularL30BySku = DB::table('doba_daily_data')
                            ->selectRaw('UPPER(TRIM(sku)) as k, SUM(quantity) as q')
                            ->whereRaw("LOWER(period) = 'l30'")
                            ->whereRaw("UPPER(COALESCE(order_status, '')) NOT LIKE '%CANCEL%'")
                            ->whereRaw('LOWER(TRIM(COALESCE(order_type, ?))) <> ?', ['', 'pickup with a prepaid label'])
                            ->groupByRaw('UPPER(TRIM(sku))')
                            ->pluck('q', 'k')
                            ->map(fn ($q) => (int) $q)
                            ->all();
                        $dobaPickupL30BySku = DB::table('doba_daily_data')
                            ->selectRaw('UPPER(TRIM(sku)) as k, SUM(quantity) as q')
                            ->whereRaw("LOWER(period) = 'l30'")
                            ->whereRaw("UPPER(COALESCE(order_status, '')) NOT LIKE '%CANCEL%'")
                            ->whereRaw('LOWER(TRIM(COALESCE(order_type, ?))) = ?', ['', 'pickup with a prepaid label'])
                            ->groupByRaw('UPPER(TRIM(sku))')
                            ->pluck('q', 'k')
                            ->map(fn ($q) => (int) $q)
                            ->all();
                    }
                } catch (\Throwable $e) {
                    Log::warning('PEF Doba Pre-Paid L30 map failed: ' . $e->getMessage());
                }
            }

            // PEF: bulk-load SPRICE data views + channel Ads% (same as /price-increase modal)
            $pefDvBySku = [];
            $sb2bPercentagePef = 0.95;
            $pefAdsByKey = [];
            if ($forPef) {
                $keyDv = static function ($rows) {
                    $map = [];
                    foreach ($rows as $r) {
                        $k = strtoupper(trim((string) ($r->sku ?? '')));
                        if ($k !== '') {
                            $map[$k] = $r;
                        }
                    }

                    return $map;
                };
                try {
                    $loadPefDv = static function (string $modelClass, array $skusList) use ($keyDv): array {
                        try {
                            if (! Schema::hasTable((new $modelClass)->getTable())) {
                                return [];
                            }

                            return $keyDv($modelClass::whereIn('sku', $skusList)->get());
                        } catch (\Throwable $e) {
                            return [];
                        }
                    };
                    $pefDvBySku['ebay1'] = $loadPefDv(EbayDataView::class, $skus);
                    $pefDvBySku['ebay2'] = $loadPefDv(EbayTwoDataView::class, $skus);
                    $pefDvBySku['ebay3'] = $loadPefDv(EbayThreeDataView::class, $skus);
                    $pefDvBySku['doba'] = $loadPefDv(DobaDataView::class, $skus);
                    $pefDvBySku['bestbuy'] = $loadPefDv(BestbuyUSADataView::class, $skus);
                    $pefDvBySku['macy'] = $loadPefDv(MacyDataView::class, $skus);
                    $pefDvBySku['sb2c'] = $loadPefDv(Shopifyb2cDataView::class, $skus);
                    $pefDvBySku['sb2b'] = $loadPefDv(ShopifyB2BDataView::class, $skus);
                    $pefDvBySku['temu2'] = $loadPefDv(Temu2DataView::class, $skus);
                    $pefDvBySku['aliexpress'] = $loadPefDv(AliexpressDataView::class, $skus);
                    $pefDvBySku['ppower'] = $loadPefDv(PurchasingPowerDataView::class, $skus);
                    $pefDvBySku['faire'] = $loadPefDv(FaireDataView::class, $skus);
                    $pefDvBySku['topdawg'] = $loadPefDv(TopDawgDataView::class, $skus);
                    $pefDvBySku['tiktok'] = $tiktokShopByNormSku;
                    $pefDvBySku['tiktok2'] = $tiktok2ShopByNormSku ?? [];

                    $sb2bMp = MarketplacePercentage::where('marketplace', 'ShopifyB2B')->first()
                        ?: MarketplacePercentage::where('marketplace', 'Shopify B2B')->first();
                    if ($sb2bMp) {
                        $sb2bPercentagePef = ((float) $sb2bMp->percentage) / 100;
                    }

                    // Channel Ads% map — same resolve as getBreakdownData enrich
                    $resolvePefAds = static function ($channelLabel, $ads, $tacos) {
                        $norm = strtolower(preg_replace('/\s+/', '', (string) $channelLabel) ?? '');
                        if (in_array($norm, ['walmart', 'topdawg'], true)) {
                            if ($tacos !== null && $tacos !== '') {
                                return round((float) $tacos, 2);
                            }
                            if ($ads !== null && $ads !== '') {
                                return round((float) $ads, 2);
                            }

                            return 0.0;
                        }
                        if ($ads !== null && $ads !== '') {
                            return round((float) $ads, 2);
                        }
                        if ($tacos !== null && $tacos !== '') {
                            return round((float) $tacos, 2);
                        }

                        return 0.0;
                    };
                    foreach (ChannelMasterCalculatedData::select('channel', 'ads_percentage', 'tacos_percentage')->get() as $ch) {
                        $pefAdsByKey[strtolower(trim((string) $ch->channel))] = $resolvePefAds(
                            $ch->channel,
                            $ch->ads_percentage,
                            $ch->tacos_percentage
                        );
                    }
                    try {
                        $shopifySnap = $channelMasterCtrl->getShopifyDirectL30Snapshot();
                        $shopifyAdsPct = round((float) ($shopifySnap['tcos_pct'] ?? 0), 2);
                        if ($shopifyAdsPct > 0) {
                            $pefAdsByKey['shopify'] = $shopifyAdsPct;
                            $pefAdsByKey['shopify b2c'] = $shopifyAdsPct;
                            $pefAdsByKey['shopifyb2c'] = $shopifyAdsPct;
                        }
                    } catch (\Throwable $e) {
                        // keep AMM shopify if present
                    }
                } catch (\Throwable $e) {
                    Log::warning('CVR Master PEF data-view preload failed: '.$e->getMessage());
                }
            }

            $pefChannelAds = function (string $name) use (&$pefAdsByKey): float {
                $map = [
                    'amazon' => 'amazon',
                    'bestbuy' => 'best buy usa',
                    'macy' => 'macys',
                    'macys' => 'macys',
                    'shopify' => 'shopify',
                    'sb2c' => 'shopify',
                    'sb2b' => 'shopify b2b',
                    'tiktok2' => 'tiktok 2',
                    'aliexpress' => 'aliexpress',
                    'reverb' => 'reverb',
                ];
                $key = $map[strtolower(trim($name))] ?? strtolower(trim($name));
                if ($key === 'shopify') {
                    return (float) ($pefAdsByKey['shopify']
                        ?? $pefAdsByKey['shopify b2c']
                        ?? $pefAdsByKey['shopifyb2c']
                        ?? 0);
                }

                return (float) ($pefAdsByKey[$key] ?? 0);
            };

            $pefExtractSprice = static function (?array $dvMap, string $sku): array {
                if ($dvMap === null || $dvMap === []) {
                    return [0.0, null];
                }
                $k = strtoupper(trim($sku));
                $row = $dvMap[$k] ?? $dvMap[$sku] ?? null;
                if (! $row) {
                    return [0.0, null];
                }
                $val = is_array($row->value ?? null)
                    ? $row->value
                    : (json_decode($row->value ?? '{}', true) ?: []);
                if (! is_array($val)) {
                    return [0.0, null];
                }
                $sp = $val['SPRICE'] ?? $val['sprice'] ?? null;
                $sprice = ($sp !== null && $sp !== '' && floatval($sp) > 0) ? round(floatval($sp), 2) : 0.0;
                $status = $val['SPRICE_STATUS'] ?? $val['PUSH_STATUS'] ?? $val['push_status'] ?? null;

                return [$sprice, is_scalar($status) ? (string) $status : null];
            };

            // Shein — same sources/formulas as /shein-pricing (API, not sheet)
            // Price = special_offer_price only; LP/Ship from product_master; L30 from shein_daily_data
            // (exclude refund/return/cancel/closed/exchange); margin from marketplace_percentages; Ads% = 0
            $sheinMarketplace = MarketplacePercentage::where('marketplace', 'Shein')->first();
            $sheinPercentage = $sheinMarketplace ? ((float) $sheinMarketplace->percentage / 100) : 1.00;
            $sheinPricingsByNorm = [];
            $sheinL30ByNorm = [];
            try {
                if (Schema::hasTable('shein_pricing_prices')) {
                    foreach (\App\Models\SheinPricingPrice::all(['sku', 'price', 'special_offer_price', 'original_price', 'shein_stock']) as $row) {
                        $nk = $this->normalizeSheinSkuForCvr((string) ($row->sku ?? ''));
                        if ($nk !== '') {
                            $sheinPricingsByNorm[$nk] = $row;
                        }
                    }
                }
                if (Schema::hasTable('shein_daily_data')) {
                    $sheinL30ByNorm = $this->fetchSheinL30ByNormalizedSku();
                }
                Log::info('CVR Master - Shein Data fetched', [
                    'shein_pricings' => count($sheinPricingsByNorm),
                    'shein_l30_skus' => count($sheinL30ByNorm),
                    'shein_percentage' => ($sheinPercentage * 100) . '%',
                ]);
            } catch (\Exception $e) {
                Log::warning('CVR Master - Shein data fetch skipped: ' . $e->getMessage());
            }

            // Faire — same sources/formulas as /faire-pricing (products API → faire_metric; no sheet)
            // Price/inventory from faire_metric; L30 from faire_order_metrics; ship excluded; Ads% = 0
            $faireMarketplace = MarketplacePercentage::where('marketplace', 'Faire')->first();
            $fairePercentage = $faireMarketplace ? ((float) $faireMarketplace->percentage / 100) : 0.75;
            $faireMetricByNorm = [];
            $faireL30ByNorm = [];
            try {
                if (Schema::hasTable('faire_metric')) {
                    foreach (FaireMetric::query()->whereNotNull('sku')->where('sku', '!=', '')->get(['sku', 'price', 'inventory', 'product_id']) as $row) {
                        $nk = $this->normalizeFaireSkuForCvr((string) ($row->sku ?? ''));
                        if ($nk !== '') {
                            $faireMetricByNorm[$nk] = $row;
                        }
                    }
                }
                if (Schema::hasTable('faire_order_metrics')) {
                    $faireL30ByNorm = $this->fetchFaireL30ByNormalizedSku();
                }
                Log::info('CVR Master - Faire Data fetched', [
                    'faire_metrics' => count($faireMetricByNorm),
                    'faire_l30_skus' => count($faireL30ByNorm),
                    'faire_percentage' => ($fairePercentage * 100) . '%',
                ]);
            } catch (\Exception $e) {
                Log::warning('CVR Master - Faire data fetch skipped: ' . $e->getMessage());
            }

            // Depop — same sources/formulas as /depop/pricing (no ship, no ads).
            // Price from depop_pricing; L30 + sales from depop_sales_data (/depop/sheet).
            $depopMargin = DepopController::marginFactor();
            $depopPricingBySku = [];
            $depopSalesBySku = [];
            try {
                if (Schema::hasTable('depop_pricing')) {
                    foreach (DepopPricing::query()->whereNotNull('sku')->where('sku', '!=', '')->get(['sku', 'price', 'sprice']) as $row) {
                        $key = strtoupper(trim((string) $row->sku));
                        if ($key !== '') {
                            $depopPricingBySku[$key] = $row;
                        }
                    }
                }
                $depopSalesBySku = DepopController::salesL30BySku();
                Log::info('CVR Master - Depop Data fetched', [
                    'depop_pricings' => count($depopPricingBySku),
                    'depop_l30_skus' => count($depopSalesBySku),
                    'depop_percentage' => ($depopMargin * 100).'%',
                ]);
            } catch (\Throwable $e) {
                Log::warning('CVR Master - Depop data fetch skipped: '.$e->getMessage());
            }

            // TopDawg — same sources/formulas as /topdawg-pricing
            // Price/stock from topdawg_products (API); L30 from topdawg_order_metrics;
            // Margin from marketplace_percentages (TopDawg); no ship; Ads% = 0
            $tdMarketplace = MarketplacePercentage::where('marketplace', 'TopDawg')->first();
            $tdPercentage = $tdMarketplace ? ((float) $tdMarketplace->percentage / 100) : 0.0;
            $tdProductsByNorm = [];
            $tdOrderL30ByNorm = [];
            try {
                if (Schema::hasTable('topdawg_products')) {
                    $tdProductsByNorm = TopDawgProduct::buildLookupByNormalizedSku($skus, false, true);
                }
                if (Schema::hasTable('topdawg_order_metrics')) {
                    $tdOrderL30ByNorm = $this->fetchTopDawgL30OrderAggregatesBySku();
                }
                Log::info('CVR Master - TopDawg Data fetched', [
                    'topdawg_products' => count($tdProductsByNorm),
                    'topdawg_percentage' => ($tdPercentage * 100) . '%',
                ]);
            } catch (\Exception $e) {
                Log::warning('CVR Master - TopDawg data fetch skipped: ' . $e->getMessage());
            }

            // Purchasing Power — same sources/formulas as /purchasing-power-pricing
            // Margin default 65%; GPFT/ROI use Ship BB (Amazon shape); Ads% = 0
            $ppMarketplace = MarketplacePercentage::where('marketplace', 'Purchase')->first();
            $ppPercentage = $ppMarketplace ? ($ppMarketplace->percentage / 100) : 0.65;

            $ppProducts = collect();
            $ppFreshAfter = null;
            // Same inputs as /purchasing-power-pricing: L30 rollup (Pacific 30-day window) + listing "inactive" marks
            $ppSoldRollup = ['by_norm' => [], 'by_compact' => []];
            $ppListingStatuses = [];
            try {
                $ppSoldRollup = app(PurchasingPowerController::class)->l30SoldRollup();
                if (Schema::hasTable('purchasing_power_listing_statuses')) {
                    $ppListingStatuses = \App\Models\PurchasingPowerListingStatus::query()->get()
                        ->mapWithKeys(fn ($item) => [strtolower((string) $item->sku) => $item])
                        ->all();
                }
            } catch (\Throwable $e) {
                Log::warning('CVR Master - PP L30 / listing status skipped: ' . $e->getMessage());
            }
            try {
                $ppProducts = collect(PurchasingPowerController::indexProductsByNormalizedSku(
                    \App\Models\PurchasingPowerProduct::query()->get()
                ));
                $ppFreshAfter = PurchasingPowerController::latestMcmFreshAfter();
                Log::info('CVR Master - Purchasing Power Data fetched', [
                    'pp_products'  => $ppProducts->count(),
                    'pp_l30_skus'  => count($ppSoldRollup['by_norm'] ?? []),
                    'pp_percentage'=> $ppPercentage * 100 . '%',
                ]);
            } catch (\Exception $e) {
                Log::warning('CVR Master - Purchasing Power data fetch skipped: ' . $e->getMessage());
            }
            $aeMarketplace = MarketplacePercentage::where('marketplace', 'Aliexpress')
                ->orWhere('marketplace', 'AliExpress')->first();
            $aePercentage = $aeMarketplace ? ($aeMarketplace->percentage / 100) : 1.00;

            // Fetch AliExpress pricing + L30 data (same source as AliExpress pricing page)
            $aePricings = collect();
            $aeDailySales = collect();
            try {
                $aePricings = \App\Models\AliexpressPricingPrice::whereIn('sku', $skus)
                    ->get()->keyBy('sku');
                $aeDailySales = \App\Models\AliexpressDailyData::query()
                    ->selectRaw('sku_code, SUM(COALESCE(quantity, 0)) AS ae_l30, SUM(COALESCE(order_amount, 0)) AS ae_sales')
                    ->whereIn('sku_code', $skus)
                    ->groupBy('sku_code')
                    ->get()
                    ->keyBy('sku_code');
                Log::info('CVR Master - AliExpress Data fetched', [
                    'ae_pricings'    => $aePricings->count(),
                    'ae_daily_sales' => $aeDailySales->count(),
                    'ae_percentage'  => $aePercentage * 100 . '%',
                ]);
            } catch (\Exception $e) {
                Log::warning('CVR Master - AliExpress data fetch skipped: ' . $e->getMessage());
            }

            // Amazon marketplace percentage (for Amz PFT / ROI)
            $amazonMarketplace = MarketplacePercentage::where('marketplace', 'Amazon')->first();
            $amazonPercentage = $amazonMarketplace ? ($amazonMarketplace->percentage / 100) : 0.80;

            // Amazon / Google LMP — slim columns only (never full Eloquent + details collections)
            $amazonLmpLookup = collect();
            $amazonLmpCountLookup = collect();
            $googleLmpLookup = collect();
            $googleLmpCountLookup = collect();
            try {
                if (Schema::hasTable('amazon_sku_competitors')) {
                    $amazonGrouped = DB::table('amazon_sku_competitors')
                        ->select(['sku', 'price', 'product_link', 'ignored', 'delivery'])
                        // Same pool as AmazonSkuCompetitor::forMarketplace('amazon'): amazon / amz / us
                        ->whereRaw('LOWER(TRIM(marketplace)) IN (?, ?, ?)', ['amazon', 'amz', 'us'])
                        ->whereRaw('CAST(price AS DECIMAL(10,2)) > 0')
                        ->get()
                        ->groupBy(fn ($item) => AmazonSkuCompetitor::normalizeSkuKey($item->sku));
                    $amazonLmpLookup = $amazonGrouped->map(fn ($items) => AmazonSkuCompetitor::lowestFromCollection($items));
                    $amazonLmpCountLookup = $amazonGrouped->map(fn ($items) => $items->count());
                    unset($amazonGrouped);
                }

                if (Schema::hasTable('google_sku_competitors')) {
                    $googleGrouped = DB::table('google_sku_competitors')
                        ->selectRaw('sku, (price + COALESCE(shipping, 0)) as price, product_link, ignored')
                        ->where('marketplace', 'google')
                        ->where('price', '>', 0)
                        ->get()
                        ->groupBy(fn ($item) => GoogleSkuCompetitor::normalizeSkuKey($item->sku));
                    $googleLmpLookup = $googleGrouped->map(fn ($items) => GoogleSkuCompetitor::lowestFromCollection($items));
                    $googleLmpCountLookup = $googleGrouped->map(fn ($items) => $items->count());
                    unset($googleGrouped);
                }
            } catch (\Exception $e) {
                Log::warning('Could not fetch Amazon LMP: ' . $e->getMessage());
            }

            // eBay LMP — slim columns only
            $ebayLmpLookup = collect();
            $ebayLmpCountLookup = collect();
            try {
                if (Schema::hasTable('ebay_sku_competitors')) {
                    $ebayGrouped = DB::table('ebay_sku_competitors')
                        ->select(['sku', 'price', 'shipping_cost', 'total_price', 'product_link', 'ignored'])
                        ->where('marketplace', 'ebay')
                        ->where(function ($q) {
                            $q->where('total_price', '>', 0)
                              ->orWhere('price', '>', 0);
                        })
                        ->get()
                        ->groupBy(fn ($item) => EbaySkuCompetitor::normalizeSkuKey($item->sku));
                    $ebayLmpLookup = $ebayGrouped->map(function ($items) {
                        $active = $items->filter(fn ($i) => ! EbaySkuCompetitor::isIgnored($i));
                        if ($active->isEmpty()) {
                            return null;
                        }
                        return $active->sortBy(function ($i) {
                            $total = floatval($i->total_price ?? 0);
                            if ($total <= 0) {
                                $total = floatval($i->price ?? 0) + floatval($i->shipping_cost ?? 0);
                            }
                            return $total;
                        })->first();
                    });
                    $ebayLmpCountLookup = $ebayGrouped->map(
                        fn ($items) => $items->filter(fn ($i) => ! EbaySkuCompetitor::isIgnored($i))->count()
                    );
                    unset($ebayGrouped);
                }
            } catch (\Exception $e) {
                Log::warning('Could not fetch eBay LMP: ' . $e->getMessage());
            }

            // Temu / Temu 2 LMP — lmp_entries IS loaded: it is what the LMP drawer lists (edits / deletes / ignores live there),
            // the legacy lmp / lmp_2 columns can be stale, which made the column differ from the drawer
            $temuLmpByNormalizedSku = [];
            $temuLmpSkuGroupService = null;
            try {
                if (Schema::hasTable('temu_lmp')) {
                    foreach (
                        TemuLmp::query()
                            ->select(['id', 'sku', 'lmp', 'lmp_link', 'lmp_2', 'lmp_link_2', 'lmp_entries'])
                            ->get() as $temuLmpRow
                    ) {
                        $temuLmpByNormalizedSku[self::normalizeTemuSkuForCvr((string) ($temuLmpRow->sku ?? ''))] = $temuLmpRow;
                    }
                    $temuLmpSkuGroupService = app(LmpSkuGroupService::class);
                    $temuLmpSkuGroupService->prepareForSkus($skus);
                }
            } catch (\Exception $e) {
                Log::warning('Could not fetch Temu LMP: ' . $e->getMessage());
            }

            // BestBuy / Macy / Reverb / TikTok LMP — one aggregated query per channel (lowest non-ignored price per SKU),
            // only used for the channel-wise LMP column in the list view.
            $extraLmpLookups = ['bestbuy' => [], 'macy' => [], 'reverb' => [], 'tiktok' => []];
            foreach ([
                'bestbuy' => ['bestbuy_sku_competitors', 'total_price'],
                'macy' => ['macy_sku_competitors', 'total_price'],
                'reverb' => ['reverb_sku_competitors', 'total_price'],
                'tiktok' => ['tiktok_sku_competitors', '(CAST(price AS DECIMAL(10,2)) + CAST(COALESCE(shipping_cost, 0) AS DECIMAL(10,2)))'],
            ] as $lmpMp => [$lmpTable, $lmpExpr]) {
                try {
                    if (! Schema::hasTable($lmpTable)) {
                        continue;
                    }
                    $q = DB::table($lmpTable)
                        ->selectRaw('sku, MIN('.$lmpExpr.') as lmp')
                        ->where('marketplace', $lmpMp)
                        ->whereRaw($lmpExpr.' > 0');
                    if (Schema::hasColumn($lmpTable, 'ignored')) {
                        $q->where(function ($qq) {
                            $qq->where('ignored', false)->orWhereNull('ignored');
                        });
                    }
                    foreach ($q->groupBy('sku')->get() as $lmpRow) {
                        $key = strtoupper(preg_replace('/\s+/', ' ', trim((string) $lmpRow->sku)));
                        $val = round((float) $lmpRow->lmp, 2);
                        if ($val > 0 && (! isset($extraLmpLookups[$lmpMp][$key]) || $val < $extraLmpLookups[$lmpMp][$key])) {
                            $extraLmpLookups[$lmpMp][$key] = $val;
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('Could not fetch '.$lmpMp.' LMP: '.$e->getMessage());
                }
            }

            // AliExpress LMP (aliexpress_lmp_data_sheet, same store + landed price = price + ship as the LMP drawer)
            $extraLmpLookups['aliexpress'] = [];
            try {
                if (Schema::hasTable('aliexpress_lmp_data_sheet')) {
                    $aeNorm = static function ($v) {
                        $v = strtoupper(trim((string) $v));
                        $v = preg_replace('/(\d+)\s*(PCS?|PIECES?)$/i', '$1PC', $v);

                        return preg_replace('/\s+/', ' ', $v);
                    };
                    foreach (\App\Models\AliexpressLmpDataSheet::query()->select(['sku', 'lmp', 'lmp_2', 'lmp_entries'])->get() as $aeRow) {
                        $entries = is_array($aeRow->lmp_entries) ? $aeRow->lmp_entries : null;
                        $prices = [];
                        if (is_array($entries)) {
                            foreach ($entries as $e) {
                                if (! is_array($e) || ! empty($e['ignored'])) {
                                    continue;
                                }
                                $pp = isset($e['price']) && is_numeric($e['price']) ? (float) $e['price'] : 0;
                                if ($pp > 0) {
                                    $shipRaw = $e['ship'] ?? $e['delivery'] ?? 0;
                                    $prices[] = $pp + (is_numeric($shipRaw) ? max(0, (float) $shipRaw) : 0);
                                }
                            }
                        } else {
                            if ($aeRow->lmp !== null && (float) $aeRow->lmp > 0) {
                                $prices[] = (float) $aeRow->lmp;
                            }
                            if ($aeRow->lmp_2 !== null && (float) $aeRow->lmp_2 > 0) {
                                $prices[] = (float) $aeRow->lmp_2;
                            }
                        }
                        if (! count($prices)) {
                            continue;
                        }
                        $val = round(min($prices), 2);
                        foreach ([strtoupper(preg_replace('/\s+/', ' ', trim((string) $aeRow->sku))), $aeNorm($aeRow->sku)] as $aeKey) {
                            if (! isset($extraLmpLookups['aliexpress'][$aeKey]) || $val < $extraLmpLookups['aliexpress'][$aeKey]) {
                                $extraLmpLookups['aliexpress'][$aeKey] = $val;
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Could not fetch AliExpress LMP: '.$e->getMessage());
            }

            // Fetch latest remarks for all SKUs in one query
            $latestRemarks = CvrRemark::whereIn('sku', $skus)
                ->select('sku', 'remark', 'is_solved', 'created_at')
                ->orderBy('created_at', 'desc')
                ->get()
                ->groupBy('sku')
                ->map(function($remarks) {
                    return $remarks->first(); // Get latest remark for each SKU
                });
            
            Log::info('CVR Master - Latest Remarks fetched', [
                'total_remarks' => $latestRemarks->count()
            ]);

            // Jungle Scout — only rows for our SKUs / ASINs (never full-table get of JSON blobs)
            $jungleScoutBySku = collect();
            $jungleScoutByAsin = collect();
            try {
                if (Schema::hasTable((new JungleScoutProductData)->getTable())) {
                    $asinList = $amazonDatasheets
                        ->pluck('asin')
                        ->filter(fn ($a) => !empty($a))
                        ->map(fn ($a) => strtoupper(trim((string) $a)))
                        ->unique()
                        ->values()
                        ->all();

                    $jsRows = collect();
                    $jsSeenIds = [];
                    $pullJsChunk = function (array $chunk, string $column) use (&$jsRows, &$jsSeenIds) {
                        if ($chunk === []) {
                            return;
                        }
                        foreach (
                            JungleScoutProductData::query()
                                ->select(['id', 'sku', 'asin', 'data', 'updated_at'])
                                ->whereIn($column, $chunk)
                                ->orderByDesc('updated_at')
                                ->get() as $row
                        ) {
                            $id = $row->id ?? null;
                            if ($id !== null) {
                                if (isset($jsSeenIds[$id])) {
                                    continue;
                                }
                                $jsSeenIds[$id] = true;
                            }
                            $jsRows->push($row);
                        }
                    };
                    foreach (array_chunk($skus, 400) as $chunk) {
                        $pullJsChunk($chunk, 'sku');
                    }
                    foreach (array_chunk($asinList, 400) as $chunk) {
                        $pullJsChunk($chunk, 'asin');
                    }

                    $mapJsGroup = function ($group) {
                        $sorted = $group->sortByDesc(function ($item) {
                            $ts = $item->updated_at ?? null;
                            return $ts ? strtotime((string) $ts) : 0;
                        });
                        return [
                            'all_data' => $sorted->map(function ($item) {
                                $data = is_array($item->data) ? $item->data : json_decode($item->data ?? '[]', true);
                                if (!is_array($data)) {
                                    return [];
                                }
                                // Keep only fields used by CVR (drop bulky Jungle Scout payload)
                                return [
                                    'rating' => $data['rating'] ?? null,
                                    'reviews' => $data['reviews'] ?? null,
                                    'listing_quality_score' => $data['listing_quality_score'] ?? null,
                                ];
                            })->values()->toArray(),
                        ];
                    };

                    $jungleScoutBySku = $jsRows
                        ->filter(fn ($item) => !empty($item->sku))
                        ->groupBy(fn ($item) => strtoupper(trim($item->sku)))
                        ->map($mapJsGroup);
                    $jungleScoutByAsin = $jsRows
                        ->filter(fn ($item) => !empty($item->asin))
                        ->groupBy(fn ($item) => strtoupper(trim($item->asin)))
                        ->map($mapJsGroup);
                    unset($jsRows, $jsSeenIds);
                }
            } catch (\Exception $e) {
                Log::warning('CVR Master - Jungle Scout scoped load failed: ' . $e->getMessage());
            }

            // FBA L30: same as FBA Dispatch — resolve ProductMaster SKU → fba_table row, then fba_monthly_sales.l30_units by listing analytics key
            $fbaInventoryResolver = null;
            $fbaMonthlyByListingKey = collect();
            try {
                $fbaTableFbaRows = FbaTable::query()
                    ->select(['id', 'seller_sku', 'quantity_available'])
                    ->whereRaw("seller_sku LIKE '%FBA%' OR seller_sku LIKE '%fba%'")
                    ->get();
                $fbaInventoryResolver = FbaInventoryService::fromFbaRows($fbaTableFbaRows);
                $fbaMonthlyByListingKey = FbaMonthlySale::query()
                    ->select(['seller_sku', 'l30_units'])
                    ->whereRaw("seller_sku LIKE '%FBA%' OR seller_sku LIKE '%fba%'")
                    ->get()
                    ->keyBy(function ($item) {
                        return FbaInventoryService::sellerSkuToAnalyticsListingKey($item->seller_sku ?? '');
                    });
            } catch (\Exception $e) {
                Log::warning('CVR Master - FBA monthly / resolver batch load failed: ' . $e->getMessage());
                $fbaInventoryResolver = $fbaInventoryResolver ?? FbaInventoryService::fromFbaRows(collect());
            }

            // Process data (skip PARENT rows from database)
            $result = [];

            $scalarShip = static function (array $vals, string $key) {
                if (! array_key_exists($key, $vals) || $vals[$key] === null || $vals[$key] === '') {
                    return null;
                }
                $v = $vals[$key];
                if (is_numeric($v)) {
                    return 0 + $v;
                }

                return trim((string) $v);
            };

            // Temu / Temu 2: same tables + formulas as /new-temuone and /new-temu2 (bulk, once per request)
            $temuAnalytics1 = [];
            $temuAnalytics2 = [];
            try {
                $temuAnalytics1 = $this->temuAnalyticsBulk($productMasterRows, false);
                $temuAnalytics2 = $this->temuAnalyticsBulk($productMasterRows, true);
            } catch (\Throwable $e) {
                Log::warning('CVR Master: Temu analytics bulk failed: ' . $e->getMessage());
            }

            foreach ($productMasterRows as $productMaster) {
                $sku = $productMaster->sku;

                // Skip database PARENT rows (we'll create synthetic ones later)
                if (stripos($sku, 'PARENT') !== false) {
                    continue;
                }

                $parent = $productMaster->parent ?? '';

                // Add values from product_master
                $values = $productMaster->Values ?: [];
                
                // Image path - check shopify first, then product master Values, then product master direct field
                $imagePath = null;

                $inventory = 0;
                $overallL30 = 0;

                // Add data from shopify_skus if available
                if (isset($shopifyData[$sku])) {
                    $shopifyItem = $shopifyData[$sku];
                    $inventory = $shopifyItem->inv ?? 0;
                    // Shopify can report negative stock (oversold, e.g. -1): show 0 so the SKU — and the parent total, which
                    // is the sum of its SKUs — is never pulled down by a negative number.
                    if ($inventory < 0) {
                        $inventory = 0;
                    }
                    $overallL30 = $shopifyItem->quantity ?? 0;
                    // Get image from shopify if available
                    $imagePath = $shopifyItem->image_src ?? ($values["image_path"] ?? ($productMaster->image_path ?? null));
                } else {
                    // Fallback to product master for image
                    $imagePath = $values["image_path"] ?? ($productMaster->image_path ?? null);
                }

                // Calculate DIL% (Overall L30 / INV * 100)
                $dilPercent = $inventory > 0 ? round(($overallL30 / $inventory) * 100, 2) : 0;

                $fbaL30Units = 0;
                if ($fbaInventoryResolver !== null) {
                    $fbaResolved = $fbaInventoryResolver->resolve($sku);
                    if ($fbaResolved) {
                        $listingKey = FbaInventoryService::sellerSkuToAnalyticsListingKey($fbaResolved->seller_sku ?? '');
                        if ($listingKey !== '') {
                            $fbaMonthlyRow = $fbaMonthlyByListingKey->get($listingKey);
                            $fbaL30Units = $fbaMonthlyRow ? (int) ($fbaMonthlyRow->l30_units ?? 0) : 0;
                        }
                    }
                }
                $ovL30PlusFba = (int) $overallL30 + $fbaL30Units;

                // Get LP and Ship from ProductMaster Values
                $lp = 0;
                $ship = 0; // normal ship — TikTok uses same as Amazon
                $actWt = 0;
                if ($values) {
                    foreach ($values as $k => $v) {
                        if (strtolower($k) === "lp") $lp = floatval($v);
                        if (strtolower($k) === "ship") $ship = floatval($v);
                        if (strtolower($k) === "wt_act") $actWt = floatval($v);
                    }
                }
                $shipBb = ProductMasterShipBb::forPricing(is_array($values) ? $values : [], $productMaster);

                // Get Walmart views and CVR data from walmart_listing_views_data
                $walmartViews = 0;
                $walmartCVR = 0;
                if (isset($walmartViewsData[$sku])) {
                    $walmartItem = $walmartViewsData[$sku];
                    $walmartViews = $walmartItem->page_views ?? 0;
                    $walmartCVR = $walmartItem->conversion_rate ?? 0;
                }

                // Get Walmart PRICE - priority: WalmartDataView (sprice) > WalmartPriceData
                $walmartPrice = 0;
                $dataView = $walmartDataView->get($sku);
                if ($dataView && isset($dataView->value['sprice']) && $dataView->value['sprice'] > 0) {
                    // Use saved sprice from walmart_data_view (user-edited price)
                    $walmartPrice = floatval($dataView->value['sprice']);
                } else {
                    // Fallback to original walmart price
                    $priceItem = $walmartPriceData->get($sku);
                    if ($priceItem) {
                        $walmartPrice = floatval($priceItem->price ?? $priceItem->comparison_price ?? 0);
                    }
                }

                // Get Walmart campaign ad spend (normalize SKU for matching)
                $normalizedSku = $normalizeSku($sku);
                $walmartAdSpend = 0;
                $campaignL30 = $walmartCampaignReportsL30->get($normalizedSku);
                if ($campaignL30) {
                    $walmartAdSpend = floatval($campaignL30->spend ?? 0);
                }

                // Get Walmart L30 sales from order data
                $walmartL30Qty = 0;
                $walmartRevenue = 0;
                $orders = $walmartOrderTotals->get($sku);
                if ($orders) {
                    $walmartL30Qty = intval($orders->total_qty ?? 0);
                    $walmartRevenue = floatval($orders->total_revenue ?? 0);
                }

                // Calculate W L30 Sales Amount (SPRICE × Qty)
                $wL30 = $walmartPrice * $walmartL30Qty;

                // Calculate Walmart GPFT% (Gross Profit % BEFORE ads)
                // Formula: ((price × 0.80 - ship - lp) / price) × 100
                $walmartGPFT = $walmartPrice > 0 ? ((($walmartPrice * 0.80 - $ship - $lp) / $walmartPrice) * 100) : 0;

                // Calculate Walmart AD% (Ad Spend / Sales Revenue)
                $walmartAD = 0;
                if ($wL30 > 0) {
                    $walmartAD = ($walmartAdSpend / $wL30) * 100;
                } elseif ($walmartAdSpend > 0) {
                    $walmartAD = 100; // If there's spend but no sales
                }

                // Calculate Walmart PFT% (Net Profit % AFTER ads)
                // Formula: GPFT% - AD%
                $walmartPFT = $walmartGPFT - $walmartAD;

                // === TIKTOK (same as /tiktok-pricing) ===
                $skuUpperTt = strtoupper((string) $sku);
                $skuNormTt = strtoupper(str_replace("\u{00a0}", ' ', trim((string) $sku)));
                $tiktokProduct = $tiktokProducts->get($skuUpperTt);
                $tiktokPrice = $tiktokProduct ? floatval($tiktokProduct->price ?? 0) : 0;

                // Views = video_views + ads_views + affl_views (shop data view can override)
                $ttVideoViews = $tiktokProduct ? intval($tiktokProduct->video_views ?? $tiktokProduct->views ?? 0) : 0;
                $ttAdsViews = $tiktokProduct ? intval($tiktokProduct->ads_views ?? 0) : 0;
                $ttAfflViews = $tiktokProduct ? intval($tiktokProduct->affl_views ?? 0) : 0;
                $ttShopRow = $tiktokShopByNormSku[$skuNormTt] ?? null;
                if ($ttShopRow) {
                    $ttVal = is_array($ttShopRow->value)
                        ? $ttShopRow->value
                        : (json_decode($ttShopRow->value ?? '{}', true) ?: []);
                    if (array_key_exists('video_views', $ttVal)) {
                        $ttVideoViews = intval($ttVal['video_views']);
                    }
                    if (array_key_exists('ads_views', $ttVal)) {
                        $ttAdsViews = intval($ttVal['ads_views']);
                    }
                    if (array_key_exists('affl_views', $ttVal)) {
                        $ttAfflViews = intval($ttVal['affl_views']);
                    }
                }

                // L30 from tiktok_orders
                $tiktokL30 = (int) ($tiktokL30BySku[$skuUpperTt] ?? 0);

                // GPFT% uses normal product_master ship (same as Amazon)
                $tiktokGPFT = $tiktokPrice > 0
                    ? ((($tiktokPrice * $tiktokPercentage - $lp - $ship) / $tiktokPrice) * 100)
                    : 0;

                // TACOS% = spend(L30+L7) / (L30 × Price) × 100; spend>0 & L30=0 → 100
                $tiktokAdSpend = (float) ($tiktokSpendBySku[$skuUpperTt] ?? 0);
                $tiktokRevenue = $tiktokPrice * $tiktokL30;
                if ($tiktokRevenue > 0) {
                    $tiktokAD = ($tiktokAdSpend / $tiktokRevenue) * 100;
                } else {
                    $tiktokAD = $tiktokAdSpend > 0 ? 100.0 : 0.0;
                }
                // PFT% = GPFT% − TACOS% (same as /tiktok-pricing)
                $tiktokPFT = $tiktokGPFT - $tiktokAD;

                // === TIKTOK 2 (same as /tiktok-2-pricing; Ads% = 0) ===
                $tiktok2Product = $tiktok2Products->get($skuUpperTt);
                $tiktok2Price = $tiktok2Product ? floatval($tiktok2Product->price ?? 0) : 0;
                $tt2VideoViews = $tiktok2Product ? intval($tiktok2Product->video_views ?? $tiktok2Product->views ?? 0) : 0;
                $tt2AdsViews = $tiktok2Product ? intval($tiktok2Product->ads_views ?? 0) : 0;
                $tt2AfflViews = $tiktok2Product ? intval($tiktok2Product->affl_views ?? 0) : 0;
                $tt2ShopRow = $tiktok2ShopByNormSku[$skuNormTt] ?? null;
                if ($tt2ShopRow) {
                    $tt2Val = is_array($tt2ShopRow->value)
                        ? $tt2ShopRow->value
                        : (json_decode($tt2ShopRow->value ?? '{}', true) ?: []);
                    if (array_key_exists('video_views', $tt2Val)) {
                        $tt2VideoViews = intval($tt2Val['video_views']);
                    }
                    if (array_key_exists('ads_views', $tt2Val)) {
                        $tt2AdsViews = intval($tt2Val['ads_views']);
                    }
                    if (array_key_exists('affl_views', $tt2Val)) {
                        $tt2AfflViews = intval($tt2Val['affl_views']);
                    }
                }
                $tiktok2Views = $tt2VideoViews + $tt2AdsViews + $tt2AfflViews;
                $tiktok2L30 = (int) ($tiktok2L30BySku[$skuUpperTt] ?? 0);
                // Same formula as Amazon: GPFT = (Price × Margin − LP − Ship) / Price × 100
                $tiktok2GPFT = $tiktok2Price > 0
                    ? round((($tiktok2Price * $tiktok2Percentage - $lp - $ship) / $tiktok2Price) * 100, 2)
                    : 0;
                $tiktok2PFT = $tiktok2GPFT; // Ads applied later like Amazon / channel Ads%

                // BestBuy — same as /bestbuy-pricing: live MCM OF21 only
                $bestbuyProduct = $bestbuyProducts->get(BestBuyPricingController::normalizeOfferSku((string) $sku));
                $bbPrice = BestBuyPricingController::resolveListedPrice(
                    $bestbuyProduct,
                    BestBuyPricingController::productIsLiveOffer($bestbuyProduct, $bbFreshAfter)
                )['price'];

                // GPFT% = ((price × percentage − ship − lp) / price) × 100
                $bbGPFT = $bbPrice > 0
                    ? round((($bbPrice * $bestbuyPercentage - $lp - $shipBb) / $bbPrice) * 100, 2)
                    : 0;

                // BestBuy PFT% = GPFT% (no ads)
                $bbPFT = $bbGPFT;

                // Get Shopify B2C data - uses overall_l30 from shopify_skus (already fetched)
                // Price from shopify_skus table
                $sb2cPrice = isset($shopifyData[$sku]) ? floatval($shopifyData[$sku]->price ?? 0) : 0;
                
                // Calculate Shopify B2C GPFT% = ((price × percentage - ship - lp) / price) × 100
                // Shopify B2C uses 100% (no marketplace commission)
                $sb2cGPFT = $sb2cPrice > 0 ? ((($sb2cPrice * $shopifyB2CPercentage - $lp - $ship) / $sb2cPrice) * 100) : 0;
                
                // Shopify B2C PFT% = GPFT% (no ads)
                $sb2cPFT = $sb2cGPFT;

                // Macy's price — same as /macys-pricing: MCM OF21 → macy_products.price.
                $macySkuKey = $normalizeMacySku($sku);
                $macyProduct = $macyProducts->get($macySkuKey);
                $macySheetRow = $macyPriceSheet->get($macySkuKey);
                $macyPrice = MacyController::resolveListedPrice($macyProduct, $macySheetRow)['price'];

                // GPFT% = ((price × percentage − ship − lp) / price) × 100  (same as /macys-pricing)
                $macyGPFT = $macyPrice > 0
                    ? round((($macyPrice * $macyPercentage - $lp - $ship) / $macyPrice) * 100, 2)
                    : 0;

                // Macy's PFT% = GPFT% (no ads)
                $macyPFT = $macyGPFT;

                // Reverb — same as /reverb-pricing RV Price from reverb_products (normalized SKU)
                $reverbNormKey = ReverbProduct::normalizeSkuForLookup($sku);
                $reverbProduct = ($reverbNormKey !== '' && isset($reverbProductsByNorm[$reverbNormKey]))
                    ? $reverbProductsByNorm[$reverbNormKey]
                    : null;
                $reverbPrice = $reverbProduct ? floatval($reverbProduct->price ?? 0) : 0;

                // GPFT% = ((price × percentage − lp − ship) / price) × 100
                $reverbGPFT = $reverbPrice > 0
                    ? round((($reverbPrice * $reverbPercentage - $lp - $ship) / $reverbPrice) * 100, 2)
                    : 0;

                // Reverb PFT% = GPFT% − channel Ads% (same as /reverb-pricing)
                $reverbPFT = round($reverbGPFT - $reverbChannelAdsPct, 2);

                // === EBAY 1 CALCULATIONS ===
                $ebay1Metric = $ebayMetrics->get($sku);
                $ebay1Price = $ebay1Metric ? floatval($ebay1Metric->ebay_price ?? 0) : 0;
                
                // eBay 1 GPFT% = ((price × percentage - ship - lp) / price) × 100
                $ebay1GPFT = $ebay1Price > 0 ? ((($ebay1Price * $ebay1Percentage - $lp - $ship) / $ebay1Price) * 100) : 0;
                
                // eBay 1 PFT% = GPFT% − channel Ads% (same as /ebay-tabulator-view)
                $ebay1PFT = round($ebay1GPFT - $ebay1ChannelAdsPct, 2);
                
                // === EBAY 2 CALCULATIONS ===
                $ebay2Metric = $ebay2Metrics->get($sku);
                $ebay2Price = $ebay2Metric ? floatval($ebay2Metric->ebay_price ?? 0) : 0;
                
                // eBay 2 GPFT% = ((price × percentage - ship - lp) / price) × 100
                $ebay2GPFT = $ebay2Price > 0 ? ((($ebay2Price * $ebay2Percentage - $lp - $ship) / $ebay2Price) * 100) : 0;
                
                // eBay 2 PFT% = GPFT% − channel Ads% (same as /ebay2-tabulator-view)
                $ebay2PFT = round($ebay2GPFT - $ebay2ChannelAdsPct, 2);
                
                // === EBAY 3 CALCULATIONS ===
                $ebay3Metric = $ebay3Metrics->get($sku);
                $ebay3Price = $ebay3Metric ? floatval($ebay3Metric->ebay_price ?? 0) : 0;
                
                // eBay 3 GPFT% = ((price × percentage - ship - lp) / price) × 100
                $ebay3GPFT = $ebay3Price > 0 ? ((($ebay3Price * $ebay3Percentage - $lp - $ship) / $ebay3Price) * 100) : 0;
                
                // eBay 3 PFT% = GPFT% − channel Ads% (same as /ebay3-tabulator-view)
                $ebay3PFT = round($ebay3GPFT - $ebay3ChannelAdsPct, 2);

                // Get Doba data — same as /doba-tabulator: Price=anticipated_income, no ads
                $dobaMetric = $dobaMetrics->get($normalizeDobaSku($sku));
                $dobaPrice = $dobaMetric ? floatval($dobaMetric->anticipated_income ?? 0) : 0;

                // GPFT% = ((price × margin − LP − Ship) / price) × 100  (margin from MarketplacePercentage)
                $dobaGPFT = $dobaPrice > 0
                    ? round((($dobaPrice * $dobaPercentage - $lp - $ship) / $dobaPrice) * 100, 2)
                    : 0;

                // Doba PFT% = GPFT% (no ads — same as /doba-tabulator)
                $dobaPFT = $dobaGPFT;
                
                // === AMAZON CALCULATIONS (same source / formula as /amazon-tabulator-view) ===
                $amazonSheetKey = AmazonDatasheet::normalizeSkuForLookup((string) $sku);
                $amazonSheet = AmazonDatasheet::pickBestForProductSku(
                    (string) $sku,
                    $amazonDatasheetsByNorm->get($amazonSheetKey)
                );
                $amazonPrice = $amazonSheet ? floatval($amazonSheet->price ?? 0) : 0;
                $amazonL30 = AmazonOrder::unitsSoldForProductSku(
                    (string) $sku,
                    $amazonL30UnitsBySku,
                    $amazonSheet ? ($amazonSheet->sku ?? null) : null
                );

                // GPFT% / GROI% = ((price × 0.80 − ship − lp) / price|lp) × 100
                $amazonGPFT = $amazonPrice > 0 ? ((($amazonPrice * 0.80 - $ship - $lp) / $amazonPrice) * 100) : 0;
                $amzPft = $amazonPrice > 0 ? round((($amazonPrice * 0.80 - $lp - $ship) / $amazonPrice) * 100, 2) : null;
                $amzRoi = ($lp > 0 && $amazonPrice > 0) ? round((($amazonPrice * 0.80 - $lp - $ship) / $lp) * 100, 2) : null;

                // PFT% = GPFT% − channel Ads% (AMM), not per-SKU campaign spend
                $amazonRevenue = $amazonPrice * $amazonL30;
                $amazonAdSpend = $amazonRevenue * ($amazonChannelAdsPct / 100);
                $amazonAD = $amazonChannelAdsPct;
                $amazonPFT = $amazonGPFT - $amazonAD;

                // Rating/reviews and LQS from Jungle Scout
                // Priority: 1) exact ASIN match, 2) SKU group, 3) ASIN from data id (legacy fallback)
                $rating = null;
                $reviews = null;
                $listingQualityScore = null;

                // Build a candidate list: ASIN-exact match first, then all SKU entries
                $jsEntries = [];
                if ($amazonSheet && !empty($amazonSheet->asin)) {
                    $asinKey = strtoupper(trim($amazonSheet->asin));
                    $asinData = $jungleScoutByAsin->get($asinKey);
                    if ($asinData && !empty($asinData['all_data'])) {
                        foreach ($asinData['all_data'] as $entry) {
                            $jsEntries[] = $entry;
                        }
                    }
                }
                $skuData = $jungleScoutBySku->get($sku);
                if ($skuData && !empty($skuData['all_data'])) {
                    foreach ($skuData['all_data'] as $entry) {
                        $jsEntries[] = $entry;
                    }
                }

                // Pick the best entry: first one with a positive rating (most recent due to DESC ordering)
                foreach ($jsEntries as $jsEntry) {
                    if (isset($jsEntry['rating']) && $jsEntry['rating'] > 0) {
                        $rating = (float) $jsEntry['rating'];
                        $reviews = isset($jsEntry['reviews']) ? (int) $jsEntry['reviews'] : null;
                        if (isset($jsEntry['listing_quality_score']) && $jsEntry['listing_quality_score'] !== '' && $jsEntry['listing_quality_score'] !== null) {
                            $listingQualityScore = is_numeric($jsEntry['listing_quality_score'])
                                ? (float) $jsEntry['listing_quality_score']
                                : null; // discard non-numeric LQS values
                        }
                        break;
                    }
                }
                // If no rated entry, still try to get a numeric LQS from any entry
                if ($listingQualityScore === null) {
                    foreach ($jsEntries as $jsEntry) {
                        if (isset($jsEntry['listing_quality_score']) && is_numeric($jsEntry['listing_quality_score']) && $jsEntry['listing_quality_score'] !== '') {
                            $listingQualityScore = (float) $jsEntry['listing_quality_score'];
                            break;
                        }
                    }
                }

                // === TEMU CALCULATIONS (exact formulas from /temu-decrease) ===
                $temuPricing = $temuPricings->get($sku);
                $temuBasePrice = $temuPricing
                    ? TemuShopifySalesService::resolveListingBasePrice(
                        $temuPricing->base_price ?? 0,
                        $temuPricing->recommended_base_price ?? null
                    )
                    : 0;
                // FB Prc: +$2.99 when base ≤ $26.99
                $temuPrice = $temuBasePrice > 0 ? ($temuBasePrice <= 26.99 ? $temuBasePrice + 2.99 : $temuBasePrice) : 0;
                $temuFullPrice = TemuShopifySalesService::computeFullTemuPrice((float) $temuBasePrice);

                $temuL30 = (int) ($temuL30ByProductSku[$sku] ?? 0);

                $temuShip = ProductMasterTemuShip::forPricing(is_array($values) ? $values : [], $productMaster);
                // GPFT% on Full Temu Price — same as /temu-decrease
                $temuGPFT = $temuFullPrice > 0
                    ? TemuShopifySalesService::computeGpftPercent($temuFullPrice, $temuPercentage, $lp, $temuShip)
                    : 0;

                // Ads%: every row uses aggregate badge Ads% (~2.6%) — same as /temu-decrease formatter
                // Exception: spend > 0 and L30 = 0 → 100%
                $goodsId = $temuPricing ? ($temuPricing->goods_id ?? null) : null;
                $temuAdSpend = $this->lookupTemuCampaignSpend(
                    $goodsId,
                    $sku,
                    $temuSpendByGoodsId,
                    $temuSpendBySku,
                    $temuSpendBySkuLoose
                );
                $temuRevenue = $temuPrice * $temuL30;
                if ($temuAdSpend > 0 && $temuL30 == 0) {
                    $temuAD = 100;
                } else {
                    $temuAD = $temuAggregateAdsPercent;
                }
                // NPFT% = GPFT% − aggregate Ads% (skip subtract when Ads% = 100)
                $temuPFT = ($temuAD == 100) ? $temuGPFT : ($temuGPFT - $temuAD);

                // === TEMU 2 CALCULATIONS (same price/GPFT as /temu2-decrease; Ads% = 0) ===
                $temu2Pricing = $temu2PricingByProductSku[$sku] ?? null;
                $temu2BasePrice = $temu2Pricing ? floatval($temu2Pricing->base_price ?? 0) : 0;
                $temu2Price = $temu2BasePrice > 0 ? ($temu2BasePrice <= 26.99 ? $temu2BasePrice + 2.99 : $temu2BasePrice) : 0;
                $temu2FullPrice = TemuShopifySalesService::computeFullTemuPrice((float) $temu2BasePrice);
                $temu2L30 = (int) ($temu2L30ByProductSku[$sku] ?? 0);
                $temu2GPFT = $temu2FullPrice > 0
                    ? TemuShopifySalesService::computeGpftPercent($temu2FullPrice, $temuPercentage, $lp, $temuShip)
                    : 0;
                // Temu 2: Spend is display-only — no Ads% / NPFT-from-ads (same as /temu2-decrease)
                $temu2AdSpend = 0.0;
                $temu2Revenue = $temu2Price * $temu2L30;
                $temu2AD = 0;
                $temu2PFT = $temu2GPFT;
                $temu2Views = 0;
                if ($temu2Pricing) {
                    $temu2Views = $this->lookupTemuViewsByGoodsId(
                        $temu2Pricing->goods_id ?? null,
                        $temu2ViewByGoodsId
                    ) ?? 0;
                }

                // Same source + formulas as /new-temuone and /new-temu2 (base, Price, L30, GPFT, Ads%, NPFT)
                $temuAnaKey = strtoupper(trim((string) $sku));
                $tA1 = $temuAnalytics1[$temuAnaKey] ?? null;
                if ($tA1 && ! empty($tA1['listed'])) {
                    $temuBasePrice = (float) ($tA1['base_price'] ?? 0);
                    $temuPrice = (float) $tA1['price'];
                    $temuL30 = (int) $tA1['l30'];
                    $temuGPFT = (float) $tA1['gpft'];
                    $temuAD = (float) $tA1['ads'];
                    $temuPFT = (float) $tA1['npft'];
                    $temuRevenue = $temuPrice * $temuL30;
                }
                $tA2 = $temuAnalytics2[$temuAnaKey] ?? null;
                if ($tA2 && ! empty($tA2['listed'])) {
                    $temu2BasePrice = (float) ($tA2['base_price'] ?? 0);
                    $temu2Price = (float) $tA2['price'];
                    $temu2L30 = (int) $tA2['l30'];
                    $temu2GPFT = (float) $tA2['gpft'];
                    $temu2AD = (float) $tA2['ads'];
                    $temu2PFT = (float) $tA2['npft'];
                    $temu2Views = (int) $tA2['views'];
                    $temu2Revenue = $temu2Price * $temu2L30;
                }

                // === SHEIN (same as /shein-pricing) ===
                // Calc price = special_offer_price only; ship = product_master ship; Ads% = 0
                $sheinNormKey = $this->normalizeSheinSkuForCvr((string) $sku);
                $sheinPricing = ($sheinNormKey !== '' && isset($sheinPricingsByNorm[$sheinNormKey]))
                    ? $sheinPricingsByNorm[$sheinNormKey]
                    : null;
                $sheinPrice = $sheinPricing ? floatval($sheinPricing->special_offer_price ?? 0) : 0;
                $sheinViews = 0; // /shein-pricing does not track views
                $sheinL30 = ($sheinNormKey !== '') ? (int) ($sheinL30ByNorm[$sheinNormKey] ?? 0) : 0;
                $sheinGPFT = $sheinPrice > 0
                    ? round((($sheinPrice * $sheinPercentage - $lp - $ship) / $sheinPrice) * 100, 2)
                    : 0;
                $sheinPFT = $sheinGPFT; // No ads

                // === ALIEXPRESS CALCULATIONS ===
                // Price from aliexpress_pricing_prices; L30 from aliexpress_daily_data by sku_code
                $aePricing  = $aePricings->get($sku);
                $aePrice    = $aePricing ? floatval($aePricing->price ?? 0) : 0;
                $aeSaleRow  = $aeDailySales->get($sku);
                $aeL30      = $aeSaleRow ? intval($aeSaleRow->ae_l30 ?? 0) : 0;
                $aeGPFT     = $aePrice > 0 ? ((($aePrice * $aePercentage - $lp - $ship) / $aePrice) * 100) : 0;
                $aePFT      = $aeGPFT; // No ads for AliExpress

                // === PURCHASING POWER (same as /purchasing-power-pricing) ===
                // Listed price only from live PP MCM OF21. Leftover / Macy sheet = 0.
                $ppSkuKey = PurchasingPowerController::normalizeOfferSku((string) $sku);
                $ppProduct = $ppProducts->get($ppSkuKey);
                $ppResolved = PurchasingPowerController::resolveListedPrice(
                    $ppProduct,
                    PurchasingPowerController::productIsLiveOffer($ppProduct, $ppFreshAfter),
                    PurchasingPowerController::isListingMarkedInactive($ppListingStatuses[strtolower((string) $sku)] ?? null)
                );
                $ppPrice = $ppResolved['price'];
                // PP L30 = the pricing page's L30 rollup (Pacific 30-day window), not all-time sales
                $ppL30 = (int) (PurchasingPowerController::lookupL30Sold($ppSoldRollup, (string) $sku)['qty'] ?? 0);
                $ppGPFT = $ppPrice > 0 ? ((($ppPrice * $ppPercentage - $lp - $shipBb) / $ppPrice) * 100) : 0;
                $ppPFT = $ppGPFT; // No ads

                // === TOPDAWG (same as /topdawg-pricing) ===
                // Price from topdawg_products; L30 from order_metrics; no ship; Ads% = 0
                $tdNormKey = ShopifySku::normalizeSkuForShopifyLookup((string) $sku);
                $tdProduct = ($tdNormKey !== '' && isset($tdProductsByNorm[$tdNormKey]))
                    ? $tdProductsByNorm[$tdNormKey]
                    : null;
                $tdPrice = $tdProduct ? floatval($tdProduct->price ?? 0) : 0;
                $tdViews = $tdProduct ? intval($tdProduct->views ?? 0) : 0;
                if (!empty($tdOrderL30ByNorm)) {
                    $tdL30 = (int) (($tdOrderL30ByNorm[$tdNormKey]['qty'] ?? 0));
                } else {
                    $tdL30 = $tdProduct ? intval($tdProduct->r_l30 ?? 0) : 0;
                }
                $tdGPFT = $tdPrice > 0
                    ? round((($tdPrice * $tdPercentage - $lp) / $tdPrice) * 100, 2)
                    : 0;
                $tdPFT = $tdGPFT; // No ads

                // === FAIRE (same as /faire-pricing) ===
                // Price from faire_metric (products API); L30 from faire_order_metrics; no ship; Ads% = 0
                $faireNormKey = $this->normalizeFaireSkuForCvr((string) $sku);
                $faireMetric = ($faireNormKey !== '' && isset($faireMetricByNorm[$faireNormKey]))
                    ? $faireMetricByNorm[$faireNormKey]
                    : null;
                $fairePrice = $faireMetric ? floatval($faireMetric->price ?? 0) : 0;
                $faireViews = 0; // /faire-pricing does not track views
                $faireL30 = ($faireNormKey !== '') ? (int) ($faireL30ByNorm[$faireNormKey] ?? 0) : 0;
                $faireGPFT = $fairePrice > 0
                    ? round((($fairePrice * $fairePercentage - $lp) / $fairePrice) * 100, 2)
                    : 0;
                $fairePFT = $faireGPFT; // No ads

                // === DEPOP (same as /depop/pricing) ===
                // List price when uploaded; otherwise the sheet's sold unit price.
                // GPFT/GROI = ((price × margin) − LP) / price|LP. No ship. Ads% = 0.
                $depopKey = strtoupper(trim((string) $sku));
                $depopPricingRow = $depopPricingBySku[$depopKey] ?? null;
                $depopSale = $depopSalesBySku[$depopKey] ?? ['qty' => 0, 'sales' => 0.0];
                $depopListPrice = $depopPricingRow ? (float) ($depopPricingRow->price ?? 0) : 0.0;
                $depopL30 = (int) ($depopSale['qty'] ?? 0);
                $depopSalesAmt = (float) ($depopSale['sales'] ?? 0);
                $depopPrice = DepopController::effectiveSellPrice($depopListPrice, $depopSalesAmt, $depopL30);
                $depopSprice = $depopPricingRow ? (float) ($depopPricingRow->sprice ?? 0) : 0.0;
                $depopGPFT = DepopController::gpftPercent($depopPrice, $lp, $depopMargin);
                $depopPFT = $depopGPFT;

                // Channels that have an Analytics page but were not in this loop:
                // Vinted, Instagram Shop, Wayfair, Temu 3, Alibaba, Mercari w Ship,
                // Mercari w/o Ship, FB Marketplace, PLS, Newegg, Walmart.
                $extraChannelRows = PricingMasterExtraChannels::rowsFor((string) $sku, (float) $lp, (float) $ship, (float) $temuShip);
                $extraChannelViews = 0;
                $extraChannelL30 = 0;
                $temu3Views = 0;
                $temu3L30 = 0;
                foreach ($extraChannelRows as $extraChannelRow) {
                    $extraMp = strtolower(trim((string) ($extraChannelRow['marketplace'] ?? '')));
                    $isTemu3 = $extraMp === 'temu 3' || $extraMp === 'temu3';
                    if ($extraChannelRow['views'] !== null) {
                        if ($isTemu3) {
                            $temu3Views += (int) $extraChannelRow['views'];
                        }
                        $extraChannelViews += (int) $extraChannelRow['views'];
                    }
                    if ($isTemu3) {
                        $temu3L30 += (int) $extraChannelRow['l30'];
                    }
                    $extraChannelL30 += (int) $extraChannelRow['l30'];
                }

                // Calculate aggregated metrics across all marketplaces
                
                // Get views from all marketplaces
                $amazonViews = $amazonSheet ? intval($amazonSheet->sessions_l30 ?? 0) : 0;
                $ebay1Views = $ebay1Metric ? intval($ebay1Metric->views ?? 0) : 0;
                $ebay2Views = $ebay2Metric ? intval($ebay2Metric->views ?? 0) : 0;
                $ebay3Views = $ebay3Metric ? intval($ebay3Metric->views ?? 0) : 0;
                // Temu views = product_clicks_l30 from temu_metrics API (same as /temu-decrease)
                $temuViews = 0;
                if ($temuPricing) {
                    $temuViews = $this->lookupTemuViewsByGoodsId(
                        $temuPricing->goods_id ?? null,
                        $temuViewByGoodsId
                    ) ?? 0;
                    if ($temuViews === 0) {
                        $temuViews = (int) ($temuPricing->product_clicks_l30 ?? 0);
                    }
                }
                if ($tA1 && ! empty($tA1['listed'])) {
                    $temuViews = (int) $tA1['views'];
                }
                // TikTok views = video + ads + affl (same as /tiktok-pricing T Views)
                $tiktokViews = $ttVideoViews + $ttAdsViews + $ttAfflViews;
                $bbViews = 0; // BestBuy doesn't track views
                // Shopify L30 product page sessions (same shopify_skus.views as /shopify-b2c-pricing)
                $sb2cViews = isset($shopifyData[$sku]) ? intval($shopifyData[$sku]->views ?? 0) : 0;
                $macyViews = $macyProduct ? intval($macyProduct->views ?? 0) : 0;
                $reverbViews = $reverbProduct ? intval($reverbProduct->views ?? 0) : 0;
                $dobaViews = $dobaMetric ? intval($dobaMetric->impressions ?? 0) : 0;
                
                // Total Views (sum of all marketplace views) — Walmart excluded from this page
                $totalViews = $amazonViews + $ebay1Views + $ebay2Views + $ebay3Views + $temuViews + $temu2Views
                              + $tiktokViews + $tiktok2Views + $bbViews + $sb2cViews
                              + $macyViews + $reverbViews + $dobaViews + $sheinViews + $tdViews + $faireViews
                              + $extraChannelViews;
                // Get L30 from all marketplaces
                $ebay1L30 = $ebay1Metric ? intval($ebay1Metric->ebay_l30 ?? 0) : 0;
                $ebay2L30 = $ebay2Metric ? intval($ebay2Metric->ebay_l30 ?? 0) : 0;
                $ebay3L30 = $ebay3Metric ? intval($ebay3Metric->ebay_l30 ?? 0) : 0;
                // Walmart / Tiendamia excluded from SW L30 on this page
                $walmartL30 = 0;
                // $tiktokL30 / $tiktok2L30 already set above
                $bbL30 = $bestbuyProduct ? intval($bestbuyProduct->m_l30 ?? 0) : 0;
                $sb2cL30 = 0; // Shopify B2C L30 is in overall_l30 (already counted)
                $macyL30 = $macyProduct ? intval($macyProduct->m_l30 ?? 0) : 0;
                $reverbL30 = $reverbProduct ? intval($reverbProduct->r_l30 ?? 0) : 0;
                $dobaL30 = $dobaMetric ? intval($dobaMetric->quantity_l30 ?? 0) : 0;
                if ($dobaRegularL30BySku !== null) {
                    // same as /doba-tabulator: live L30 excluding pickup-prepaid orders
                    $dobaL30 = (int) ($dobaRegularL30BySku[strtoupper(trim((string) $sku))] ?? 0);
                }
                
                // Total L30 across marketplaces (Walmart / Tiendamia excluded)
                $totalL30 = $amazonL30 + $ebay1L30 + $ebay2L30 + $ebay3L30 + $temuL30 + $temu2L30
                           + $tiktokL30 + $tiktok2L30 + $bbL30 + $sb2cL30
                           + $macyL30 + $reverbL30 + $dobaL30 + $sheinL30 + $aeL30 + $ppL30 + $tdL30 + $faireL30 + $depopL30
                           + $extraChannelL30;
                
                // CVR% = (L30 / Views) × 100. Temu, Temu 2, and Temu 3 clicks are not part of this count.
                $cvrViews = max(0, $totalViews - $temuViews - $temu2Views - $temu3Views);
                $cvrL30 = max(0, $totalL30 - $temuL30 - $temu2L30 - $temu3L30);
                $avgCVR = $cvrViews > 0 ? round(($cvrL30 / $cvrViews) * 100, 2) : 0;
                
                // Collect all prices (non-zero)
                $prices = [];
                if ($amazonPrice > 0) $prices[] = $amazonPrice;
                if ($ebay1Price > 0) $prices[] = $ebay1Price;
                if ($ebay2Price > 0) $prices[] = $ebay2Price;
                if ($ebay3Price > 0) $prices[] = $ebay3Price;
                if ($temuPrice > 0) $prices[] = $temuPrice;
                if ($temu2Price > 0) $prices[] = $temu2Price;
                // Walmart excluded from this page
                if ($tiktokPrice > 0) $prices[] = $tiktokPrice;
                if ($tiktok2Price > 0) $prices[] = $tiktok2Price;
                if ($bbPrice > 0) $prices[] = $bbPrice;
                if ($sb2cPrice > 0) $prices[] = $sb2cPrice;
                if ($macyPrice > 0) $prices[] = $macyPrice;
                if ($reverbPrice > 0) $prices[] = $reverbPrice;
                if ($dobaPrice > 0) $prices[] = $dobaPrice;
                if ($sheinPrice > 0) $prices[] = $sheinPrice;
                if ($aePrice > 0) $prices[] = $aePrice;
                if ($ppPrice > 0) $prices[] = $ppPrice;
                if ($tdPrice > 0) $prices[] = $tdPrice;
                if ($fairePrice > 0) $prices[] = $fairePrice;
                if ($depopPrice > 0) $prices[] = $depopPrice;
                foreach ($extraChannelRows as $extraChannelRow) {
                    if ($extraChannelRow['price'] > 0) {
                        $prices[] = $extraChannelRow['price'];
                    }
                }
                
                // Collect all GPFT values (non-zero or negative)
                $gpftValues = [];
                if ($amazonPrice > 0) $gpftValues[] = $amazonGPFT;
                if ($ebay1Price > 0) $gpftValues[] = $ebay1GPFT;
                if ($ebay2Price > 0) $gpftValues[] = $ebay2GPFT;
                if ($ebay3Price > 0) $gpftValues[] = $ebay3GPFT;
                if ($temuPrice > 0) $gpftValues[] = $temuGPFT;
                if ($temu2Price > 0) $gpftValues[] = $temu2GPFT;
                // Walmart excluded from this page
                if ($tiktokPrice > 0) $gpftValues[] = $tiktokGPFT;
                if ($tiktok2Price > 0) $gpftValues[] = $tiktok2GPFT;
                if ($bbPrice > 0) $gpftValues[] = $bbGPFT;
                if ($sb2cPrice > 0) $gpftValues[] = $sb2cGPFT;
                if ($macyPrice > 0) $gpftValues[] = $macyGPFT;
                if ($reverbPrice > 0) $gpftValues[] = $reverbGPFT;
                if ($dobaPrice > 0) $gpftValues[] = $dobaGPFT;
                if ($sheinPrice > 0) $gpftValues[] = $sheinGPFT;
                if ($aePrice > 0) $gpftValues[] = $aeGPFT;
                if ($ppPrice > 0) $gpftValues[] = $ppGPFT;
                if ($tdPrice > 0) $gpftValues[] = $tdGPFT;
                if ($fairePrice > 0) $gpftValues[] = $faireGPFT;
                if ($depopPrice > 0) $gpftValues[] = $depopGPFT;
                foreach ($extraChannelRows as $extraChannelRow) {
                    if ($extraChannelRow['price'] > 0) {
                        $gpftValues[] = $extraChannelRow['gpft'];
                    }
                }
                
                // Sales-weighted Ads%: (Σ ad spend $) ÷ (Σ sales $) × 100
                // for marketplaces with ads (Amazon, Temu, Temu 2, TikTok) that have sales
                // Walmart excluded from this page
                $totalAdsAmount = 0.0;
                $totalAdSalesAmount = 0.0;
                if ($amazonRevenue > 0) {
                    $totalAdsAmount += $amazonAdSpend;
                    $totalAdSalesAmount += $amazonRevenue;
                }
                if ($temuRevenue > 0) {
                    $totalAdsAmount += $temuAdSpend;
                    $totalAdSalesAmount += $temuRevenue;
                }
                if ($tiktokRevenue > 0) {
                    $totalAdsAmount += $tiktokAdSpend;
                    $totalAdSalesAmount += $tiktokRevenue;
                }
                if ($temu2Revenue > 0) {
                    $totalAdsAmount += $temu2AdSpend;
                    $totalAdSalesAmount += $temu2Revenue;
                }

                // Collect all PFT values
                $pftValues = [];
                if ($amazonPrice > 0) $pftValues[] = $amazonPFT;
                if ($ebay1Price > 0) $pftValues[] = $ebay1PFT;
                if ($ebay2Price > 0) $pftValues[] = $ebay2PFT;
                if ($ebay3Price > 0) $pftValues[] = $ebay3PFT;
                if ($temuPrice > 0) $pftValues[] = $temuPFT;
                if ($temu2Price > 0) $pftValues[] = $temu2PFT;
                // Walmart excluded from this page
                if ($tiktokPrice > 0) $pftValues[] = $tiktokPFT;
                if ($tiktok2Price > 0) $pftValues[] = $tiktok2PFT;
                if ($bbPrice > 0) $pftValues[] = $bbPFT;
                if ($sb2cPrice > 0) $pftValues[] = $sb2cPFT;
                if ($macyPrice > 0) $pftValues[] = $macyPFT;
                if ($reverbPrice > 0) $pftValues[] = $reverbPFT;
                if ($dobaPrice > 0) $pftValues[] = $dobaPFT;
                if ($sheinPrice > 0) $pftValues[] = $sheinPFT;
                if ($aePrice > 0) $pftValues[] = $aePFT;
                if ($ppPrice > 0) $pftValues[] = $ppPFT;
                if ($tdPrice > 0) $pftValues[] = $tdPFT;
                if ($fairePrice > 0) $pftValues[] = $fairePFT;
                if ($depopPrice > 0) $pftValues[] = $depopPFT;
                foreach ($extraChannelRows as $extraChannelRow) {
                    if ($extraChannelRow['price'] > 0) {
                        $pftValues[] = $extraChannelRow['gpft'];
                    }
                }
                
                // Collect GROI% / NROI% per listed channel:
                // GROI = GPFT% × price / LP ; NROI = NPFT% × price / LP (after ads)
                $roiValues = [];
                $nroiValues = [];
                if ($lp > 0) {
                    if ($amazonPrice > 0) {
                        $roiValues[] = ($amazonGPFT * $amazonPrice) / $lp;
                        $nroiValues[] = ($amazonPFT * $amazonPrice) / $lp;
                    }
                    if ($ebay1Price > 0) {
                        $roiValues[] = ($ebay1GPFT * $ebay1Price) / $lp;
                        $nroiValues[] = ($ebay1PFT * $ebay1Price) / $lp;
                    }
                    if ($ebay2Price > 0) {
                        $roiValues[] = ($ebay2GPFT * $ebay2Price) / $lp;
                        $nroiValues[] = ($ebay2PFT * $ebay2Price) / $lp;
                    }
                    if ($ebay3Price > 0) {
                        $roiValues[] = ($ebay3GPFT * $ebay3Price) / $lp;
                        $nroiValues[] = ($ebay3PFT * $ebay3Price) / $lp;
                    }
                    if ($temuPrice > 0) {
                        // GROI% / NROI% — same as /temu-decrease: NROI = GROI − Ads% (skip when Ads%=100)
                        $temuGroi = (($temuPrice * $temuPercentage - $lp - $temuShip) / $lp) * 100;
                        $temuNroi = ($temuAD == 100) ? $temuGroi : ($temuGroi - $temuAD);
                        if ($tA1 && ! empty($tA1['listed'])) {
                            // /new-temuone GROI / NROI
                            $temuGroi = (float) $tA1['groi'];
                            $temuNroi = (float) $tA1['nroi'];
                        }
                        $roiValues[] = $temuGroi;
                        $nroiValues[] = $temuNroi;
                    }
                    if ($temu2Price > 0) {
                        // Temu 2: no ads — NROI = GROI (same as /temu2-decrease)
                        $temu2Groi = (($temu2Price * $temuPercentage - $lp - $temuShip) / $lp) * 100;
                        $temu2Nroi = $temu2Groi;
                        if ($tA2 && ! empty($tA2['listed'])) {
                            // /new-temu2 GROI / NROI
                            $temu2Groi = (float) $tA2['groi'];
                            $temu2Nroi = (float) $tA2['nroi'];
                        }
                        $roiValues[] = $temu2Groi;
                        $nroiValues[] = $temu2Nroi;
                    }
                    // Walmart excluded from this page
                    if ($tiktokPrice > 0) {
                        // GROI uses normal ship (same as Amazon); NROI via NPFT (GPFT − TACOS)
                        $tiktokGroi = (($tiktokPrice * $tiktokPercentage - $lp - $ship) / $lp) * 100;
                        $roiValues[] = $tiktokGroi;
                        $nroiValues[] = ($tiktokPFT * $tiktokPrice) / $lp;
                    }
                    if ($tiktok2Price > 0) {
                        // Same as Amazon: GROI uses product-master ship
                        $tiktok2Groi = (($tiktok2Price * $tiktok2Percentage - $lp - $ship) / $lp) * 100;
                        $roiValues[] = $tiktok2Groi;
                        $nroiValues[] = ($tiktok2PFT * $tiktok2Price) / $lp;
                    }
                    if ($bbPrice > 0) {
                        $roiValues[] = ($bbGPFT * $bbPrice) / $lp;
                        $nroiValues[] = ($bbPFT * $bbPrice) / $lp;
                    }
                    if ($sb2cPrice > 0) {
                        $roiValues[] = ($sb2cGPFT * $sb2cPrice) / $lp;
                        $nroiValues[] = ($sb2cPFT * $sb2cPrice) / $lp;
                    }
                    if ($macyPrice > 0) {
                        $roiValues[] = ($macyGPFT * $macyPrice) / $lp;
                        $nroiValues[] = ($macyPFT * $macyPrice) / $lp;
                    }
                    if ($reverbPrice > 0) {
                        $roiValues[] = ($reverbGPFT * $reverbPrice) / $lp;
                        $nroiValues[] = ($reverbPFT * $reverbPrice) / $lp;
                    }
                    if ($dobaPrice > 0) {
                        $roiValues[] = ($dobaGPFT * $dobaPrice) / $lp;
                        $nroiValues[] = ($dobaPFT * $dobaPrice) / $lp;
                    }
                    if ($sheinPrice > 0) {
                        // GROI% = (Price × Margin − LP − Ship) / LP × 100 — same as /shein-pricing
                        $sheinGroi = (($sheinPrice * $sheinPercentage - $lp - $ship) / $lp) * 100;
                        $roiValues[] = $sheinGroi;
                        $nroiValues[] = $sheinGroi; // Ads% = 0 → NROI = GROI
                    }
                    if ($aePrice > 0) {
                        $roiValues[] = ($aeGPFT * $aePrice) / $lp;
                        $nroiValues[] = ($aePFT * $aePrice) / $lp;
                    }
                    if ($ppPrice > 0) {
                        $roiValues[] = ($ppGPFT * $ppPrice) / $lp;
                        $nroiValues[] = ($ppPFT * $ppPrice) / $lp;
                    }
                    if ($tdPrice > 0) {
                        $roiValues[] = ($tdGPFT * $tdPrice) / $lp;
                        $nroiValues[] = ($tdPFT * $tdPrice) / $lp;
                    }
                    if ($fairePrice > 0) {
                        // GROI% = (Price × Margin − LP) / LP × 100 — same as /faire-pricing (no ship)
                        $faireGroi = (($fairePrice * $fairePercentage - $lp) / $lp) * 100;
                        $roiValues[] = $faireGroi;
                        $nroiValues[] = $faireGroi; // Ads% = 0 → NROI = GROI
                    }
                    if ($depopPrice > 0) {
                        // GROI% = ((price × margin) − LP) / LP × 100 — same as /depop/pricing (no ship)
                        $depopGroi = DepopController::groiPercent($depopPrice, $lp, $depopMargin);
                        $roiValues[] = $depopGroi;
                        $nroiValues[] = $depopGroi;
                    }
                    foreach ($extraChannelRows as $extraChannelRow) {
                        if ($extraChannelRow['price'] > 0) {
                            $roiValues[] = $extraChannelRow['groi'];
                            $nroiValues[] = $extraChannelRow['groi'];
                        }
                    }
                }

                // Calculate averages
                $avgPrice = count($prices) > 0 ? round(array_sum($prices) / count($prices), 2) : 0;
                $avgGPFT = count($gpftValues) > 0 ? round(array_sum($gpftValues) / count($gpftValues), 2) : 0;
                $avgAD = $totalAdSalesAmount > 0
                    ? round(($totalAdsAmount / $totalAdSalesAmount) * 100, 2)
                    : 0;
                $avgPFT = count($pftValues) > 0 ? round(array_sum($pftValues) / count($pftValues), 2) : 0;
                $avgRoi = count($roiValues) > 0 ? round(array_sum($roiValues) / count($roiValues), 2) : 0;
                $avgNroi = count($nroiValues) > 0 ? round(array_sum($nroiValues) / count($nroiValues), 2) : 0;

                // Get latest remark for this SKU
                $latestRemark = $latestRemarks->get($sku);
                $remarkText = $latestRemark ? $latestRemark->remark : null;
                $remarkSolved = $latestRemark ? $latestRemark->is_solved : false;

                // Amazon LMP and eBay LMP
                $skuLookupKey = strtoupper(preg_replace('/\s+/', ' ', trim($sku)));
                $amazonLmp = $amazonLmpLookup->get($skuLookupKey);
                $ebayLmp = $ebayLmpLookup->get($skuLookupKey);
                $googleLmp = $googleLmpLookup->get($skuLookupKey);
                // Landed LMP = price + paid delivery (FREE does not add)
                $amazonLmpPrice = $amazonLmp ? AmazonSkuCompetitor::landedPrice($amazonLmp) : null;
                $amazonLmpLink = ($amazonLmp && !empty($amazonLmp->product_link)) ? $amazonLmp->product_link : null;
                $ebayLmpTotal = null;
                $ebayLmpLink = null;
                if ($ebayLmp) {
                    $t = floatval($ebayLmp->total_price ?? 0);
                    if ($t <= 0) {
                        $t = floatval($ebayLmp->price ?? 0) + floatval($ebayLmp->shipping_cost ?? 0);
                    }
                    $ebayLmpTotal = $t > 0 ? round($t, 2) : null;
                    $ebayLmpLink = !empty($ebayLmp->product_link) ? $ebayLmp->product_link : null;
                }
                $ebayLmpPrice = $ebayLmpTotal;
                $amazonLmpCount = $amazonLmpCountLookup->get($skuLookupKey) ?? 0;
                $ebayLmpCount = $ebayLmpCountLookup->get($skuLookupKey) ?? 0;
                $googleLmpPrice = ($googleLmp && isset($googleLmp->price) && is_numeric($googleLmp->price))
                    ? round(floatval($googleLmp->price), 2) : null;
                $googleLmpLink = ($googleLmp && !empty($googleLmp->product_link)) ? $googleLmp->product_link : null;
                $googleLmpCount = $googleLmpCountLookup->get($skuLookupKey) ?? 0;

                $temuLmpResolved = $this->resolveTemuLmpForSku(
                    $sku,
                    $temuLmpByNormalizedSku,
                    $temuLmpSkuGroupService
                );
                // Direct Temu LMP (raw competitor price — no Recovery calculation)
                $temuLmpPrice = $temuLmpResolved['price'];
                $temuLmpLink = $temuLmpResolved['link'];
                $temuLmpCount = $temuLmpResolved['count'];

                $amazonDataViewRow = $amazonDataViewBySku->get($sku)
                    ?? $amazonDataViewBySkuUpper->get(strtoupper(trim((string) $sku)));
                $amazonSprice = null;
                $amazonStandardPrice = null;
                $suggestedStdPrice = null;
                $amazonSgpft = null;
                $amazonSpft = null;
                $amazonSroi = null;
                $amazonSnroi = null;
                if ($amazonDataViewRow && $amazonDataViewRow->value) {
                    $avVal = is_array($amazonDataViewRow->value) ? $amazonDataViewRow->value : (json_decode($amazonDataViewRow->value ?? '{}', true) ?? []);
                    $spr = $avVal['SPRICE'] ?? null;
                    $amazonSprice = ($spr !== null && $spr !== '' && floatval($spr) > 0) ? round(floatval($spr), 2) : null;
                    // Manual Standard Price (SP) — same field as /amazon-tabulator-view
                    $std = $avVal['STANDARD_PRICE'] ?? null;
                    $amazonStandardPrice = (is_numeric($std) && floatval($std) > 0) ? round(floatval($std), 2) : null;
                    // Suggested Std Price — editable "Sugg Std Prc" column (does not change the real Std Price)
                    $sugStd = $avVal['SUGGESTED_STD_PRICE'] ?? null;
                    $suggestedStdPrice = (is_numeric($sugStd) && floatval($sugStd) > 0) ? round(floatval($sugStd), 2) : null;
                    if (isset($avVal['SGPFT'])) $amazonSgpft = round(floatval($avVal['SGPFT']), 2);
                    if (isset($avVal['SPFT'])) $amazonSpft = round(floatval($avVal['SPFT']), 2);
                    if (isset($avVal['SROI'])) $amazonSroi = round(floatval($avVal['SROI']), 2);
                }
                // Amazon has no SPRICE → same as the modal's SPRICE $ box: the first channel with a saved SPRICE
                $amazonSpriceFrom = null;
                if (($amazonSprice === null || $amazonSprice <= 0)) {
                    $fb = $modalSpriceFallbackBySku[strtoupper(trim((string) $sku))] ?? null;
                    if ($fb) {
                        $amazonSprice = $fb['price'];
                        $amazonSpriceFrom = $fb['channel'];
                        // stale Amazon metrics (if any) must not be shown for a price that came from another channel
                        $amazonSgpft = $amazonSpft = $amazonSroi = $amazonSnroi = null;
                    }
                }
                // Live SGPFT / SGROI / SPFT / SNROI from SPRICE using Amazon channel Ads%
                // (same as /amazon-tabulator-view + /price-increase Sprice modal)
                if ($amazonSprice !== null && $amazonSprice > 0) {
                    $amzMarginForS = 0.80;
                    $amazonSgpft = round((($amazonSprice * $amzMarginForS - $ship - $lp) / $amazonSprice) * 100, 2);
                    $amazonSpft = round($amazonSgpft - $amazonChannelAdsPct, 2);
                    if ($lp > 0) {
                        $sGross = ($amazonSprice * $amzMarginForS) - $lp - $ship;
                        $amazonSroi = round(($sGross / $lp) * 100, 2);
                        $sAds = $amazonSprice * ($amazonChannelAdsPct / 100);
                        $amazonSnroi = round((($sGross - $sAds) / $lp) * 100, 2);
                    }
                }
                // Prefer SP from Sku Link LMP siblings when this SKU has none (or sync from group)
                if ($amazonStandardPrice === null && $amazonSpLinkGroupService) {
                    try {
                        foreach ($amazonSpLinkGroupService->groupContaining((string) $sku) as $memberSku) {
                            $memberKey = strtoupper(trim((string) $memberSku));
                            if ($memberKey === '') {
                                continue;
                            }
                            $memberRow = $amazonDataViewBySkuUpper->get($memberKey)
                                ?? $amazonDataViewBySku->get($memberSku);
                            if (! $memberRow || ! $memberRow->value) {
                                continue;
                            }
                            $mv = is_array($memberRow->value)
                                ? $memberRow->value
                                : (json_decode($memberRow->value ?? '{}', true) ?? []);
                            $mStd = $mv['STANDARD_PRICE'] ?? null;
                            if (is_numeric($mStd) && floatval($mStd) > 0) {
                                $amazonStandardPrice = round(floatval($mStd), 2);
                                break;
                            }
                        }
                    } catch (\Throwable $e) {
                        // keep per-SKU SP
                    }
                }

                // Temu SPRICE — same store as /temu-decrease (temu_data_view.value.sprice / SPRICE)
                $temuDataViewRow = $temuDataViewBySku->get($sku)
                    ?? $temuDataViewBySkuUpper->get(strtoupper(trim((string) $sku)));
                $temuSprice = null;
                // Approx push-history count for outer Hist column (amazon/temu; Walmart excluded from this page)
                $pushHistoryCount = 0;
                $pushHistoryLastAt = null; // newest push date (Y-m-d) — page hides rows pushed < 7 days ago
                foreach ([$amazonDataViewRow, $temuDataViewRow] as $dvHistRow) {
                    if (!$dvHistRow) {
                        continue;
                    }
                    $rawHist = $dvHistRow->value ?? null;
                    $valHist = is_array($rawHist)
                        ? $rawHist
                        : (is_string($rawHist) ? (json_decode($rawHist, true) ?: []) : []);
                    if (is_array($valHist) && $valHist !== []) {
                        $histEntries = $this->extractPushMeta($valHist)['push_history'];
                        $pushHistoryCount += count($histEntries);
                        foreach ($histEntries as $he) {
                            $heDay = isset($he['at']) ? substr((string) $he['at'], 0, 10) : '';
                            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $heDay) && ($pushHistoryLastAt === null || $heDay > $pushHistoryLastAt)) {
                                $pushHistoryLastAt = $heDay;
                            }
                        }
                    }
                }
                if ($temuDataViewRow && $temuDataViewRow->value) {
                    $tvVal = is_array($temuDataViewRow->value)
                        ? $temuDataViewRow->value
                        : (json_decode($temuDataViewRow->value ?? '{}', true) ?? []);
                    $tSpr = $tvVal['sprice'] ?? $tvVal['SPRICE'] ?? null;
                    $temuSprice = ($tSpr !== null && $tSpr !== '' && floatval($tSpr) > 0)
                        ? round(floatval($tSpr), 2)
                        : null;
                }
                // S PRC: same saved value /new-temuone shows (NTO_SPRICE), not the legacy /temu-decrease sprice
                if ($tA1 && ! empty($tA1['listed'])) {
                    $temuSprice = isset($tA1['sprice']) && (float) $tA1['sprice'] > 0 ? (float) $tA1['sprice'] : null;
                }
                $temuSkuId = $temuPricing ? ($temuPricing->sku_id ?? null) : null;

                // Determine if any channel is missing a listing (price = 0 / null)
                // eBay2 is excluded from the check if SKU weight > 0.75 LB
                // Walmart excluded – removed from this page
                $missingChannelPrices = [
                    $amazonPrice, $ebay1Price, $ebay3Price, $temuPrice, $temu2Price,
                    $tiktokPrice, $tiktok2Price, $bbPrice, $sb2cPrice,
                    $macyPrice, $reverbPrice, $dobaPrice, $sheinPrice, $aePrice, $fairePrice, $depopListPrice,
                ];
                if ($actWt <= 0.75) {
                    $missingChannelPrices[] = $ebay2Price;
                }
                foreach ($extraChannelRows as $extraChannelRow) {
                    $missingChannelPrices[] = $extraChannelRow['list_price'];
                }
                $missingL = in_array(true, array_map(fn($p) => floatval($p) <= 0, $missingChannelPrices));

                // Shipping Master Label fields (same source as /sales-order-fulfillment Label column)
                $labelType = isset($values['label_type']) ? trim((string) $values['label_type']) : '';
                if ($labelType === '') {
                    $labelType = 'STD';
                }

                // Pricing Errors Fix — unpivot CVR channel facts (price-increase source, one bulk pass)
                $pefChannels = null;
                if ($forPef) {
                    $sb2bPricePef = isset($shopifyData[$sku]) ? floatval($shopifyData[$sku]->b2b_price ?? 0) : 0.0;
                    [$ebay1Sp, $ebay1St] = $pefExtractSprice($pefDvBySku['ebay1'] ?? null, $sku);
                    [$ebay2Sp, $ebay2St] = $pefExtractSprice($pefDvBySku['ebay2'] ?? null, $sku);
                    [$ebay3Sp, $ebay3St] = $pefExtractSprice($pefDvBySku['ebay3'] ?? null, $sku);
                    [$dobaSp, $dobaSt] = $pefExtractSprice($pefDvBySku['doba'] ?? null, $sku);
                    [$bbSp, $bbSt] = $pefExtractSprice($pefDvBySku['bestbuy'] ?? null, $sku);
                    [$macySp, $macySt] = $pefExtractSprice($pefDvBySku['macy'] ?? null, $sku);
                    [$sb2cSp, $sb2cSt] = $pefExtractSprice($pefDvBySku['sb2c'] ?? null, $sku);
                    [$sb2bSp, $sb2bSt] = $pefExtractSprice($pefDvBySku['sb2b'] ?? null, $sku);
                    [$temu2Sp, $temu2St] = $pefExtractSprice($pefDvBySku['temu2'] ?? null, $sku);
                    if ($tA2 && ! empty($tA2['listed'])) {
                        // S PRC: same saved value /new-temu2 shows (NT2_SPRICE)
                        $temu2Sp = (isset($tA2['sprice']) && (float) $tA2['sprice'] > 0) ? (float) $tA2['sprice'] : 0.0;
                    }
                    [$aeSp, $aeSt] = $pefExtractSprice($pefDvBySku['aliexpress'] ?? null, $sku);
                    [$ppSp, $ppSt] = $pefExtractSprice($pefDvBySku['ppower'] ?? null, $sku);
                    [$faireSp, $faireSt] = $pefExtractSprice($pefDvBySku['faire'] ?? null, $sku);
                    [$tdSp, $tdSt] = $pefExtractSprice($pefDvBySku['topdawg'] ?? null, $sku);
                    [$ttSp, $ttSt] = $pefExtractSprice($pefDvBySku['tiktok'] ?? null, $sku);
                    [$tt2Sp, $tt2St] = $pefExtractSprice($pefDvBySku['tiktok2'] ?? null, $sku);
                    $amazonSpPef = ($amazonSprice !== null && $amazonSprice > 0) ? (float) $amazonSprice : 0.0;
                    $temuSpPef = ($temuSprice !== null && $temuSprice > 0) ? (float) $temuSprice : 0.0;

                    // STD-rule channels (same as /price-increase modal + getBreakdownData):
                    // TopDawg/Faire/SB2B: SPRICE = (STD × marketplace_percentages) − Ship
                    // PPower: SPRICE = (STD × 1.15) − Ship BB; GPFT/SGPFT also use Ship BB.
                    $stdPef = (is_numeric($amazonStandardPrice) && (float) $amazonStandardPrice > 0)
                        ? (float) $amazonStandardPrice
                        : 0.0;
                    $applyShipPef = ($ship > 0) ? (float) $ship : 0.0;
                    $applyShipBbPef = ($shipBb > 0) ? (float) $shipBb : 0.0;
                    $tdRatePef = $tdPercentage > 0 ? $tdPercentage : 0.80;
                    $faireRatePef = $fairePercentage > 0 ? $fairePercentage : 0.80;
                    $sb2bRatePef = $sb2bPercentagePef > 0 ? $sb2bPercentagePef : 0.80;
                    if ($stdPef > 0) {
                        $tdSp = max(0.01, round(($stdPef * $tdRatePef) - $applyShipPef, 2));
                        $faireSp = max(0.01, round(($stdPef * $faireRatePef) - $applyShipPef, 2));
                        $sb2bSp = max(0.01, round(($stdPef * $sb2bRatePef) - $applyShipPef, 2));
                        $ppSp = max(0.01, round(($stdPef * 1.15) - $applyShipBbPef, 2));
                    } else {
                        // No STD: fallback (price × marketplace%) − Ship when saved sprice empty
                        if (! ($tdSp > 0) && $tdPrice > 0) {
                            $tdSp = max(0.01, round(($tdPrice * $tdRatePef) - $applyShipPef, 2));
                        }
                        if (! ($faireSp > 0) && $fairePrice > 0) {
                            $faireSp = max(0.01, round(($fairePrice * $faireRatePef) - $applyShipPef, 2));
                        }
                        if (! ($sb2bSp > 0) && $sb2bPricePef > 0) {
                            $sb2bSp = max(0.01, round(($sb2bPricePef * $sb2bRatePef) - $applyShipPef, 2));
                        }
                        if (! ($ppSp > 0) && $ppPrice > 0) {
                            $ppSp = max(0.01, round(($ppPrice * 1.15) - $applyShipBbPef, 2));
                        }
                    }

                    // Ads%: Amazon/BestBuy/Macy/Shopify/TikTok2/AE = AMM channel Ads% (modal);
                    // TikTok = SKU TACOS; Temu = aggregate/row Ads%; eBay/Reverb = channel masters;
                    // Doba/Temu2/Shein/Faire/PPower/TopDawg = 0
                    $amzAdsPef = $pefChannelAds('amazon');
                    $bbAdsPef = $pefChannelAds('bestbuy');
                    $macyAdsPef = $pefChannelAds('macy');
                    $sb2cAdsPef = $pefChannelAds('shopify');
                    $sb2bAdsPef = $pefChannelAds('sb2b');
                    $tt2AdsPef = $pefChannelAds('tiktok2');
                    $aeAdsPef = $pefChannelAds('aliexpress');

                    $pefCvr = static function (float $l30Qty, float $viewsQty): float {
                        return $viewsQty > 0 ? round(($l30Qty / $viewsQty) * 100, 2) : 0.0;
                    };
                    $aeViewsPef = 0; // AliExpress views not in this bulk path
                    // Temu 1 / Temu 2: channel Ads% (spend ÷ order sales) — same as /new-temuone & /new-temu2
                    $pefTemuAds1 = $this->temuChannelAdsPercentForCvr(false);
                    $pefTemuAds2 = $this->temuChannelAdsPercentForCvr(true);
                    $pefChannels = [
                        // Amazon: tacos_ch = channel Ads% (NPFT); ad = SKU AD% (SPFT when L30>0) — same as modal
                        ['marketplace' => 'Amazon', 'price' => $amazonPrice, 'sprice' => $amazonSpPef, 'lp' => $lp, 'ship' => $ship, 'margin' => $amazonPercentage, 'ad' => round($amazonAD, 2), 'tacos_ch' => $amzAdsPef, 'l30' => $amazonL30, 'views' => $amazonViews, 'cvr' => $pefCvr((float) $amazonL30, (float) $amazonViews), 'push_status' => null],
                        ['marketplace' => 'Ebay1', 'price' => $ebay1Price, 'sprice' => $ebay1Sp, 'lp' => $lp, 'ship' => $ship, 'margin' => $ebay1Percentage, 'ad' => $ebay1ChannelAdsPct, 'tacos_ch' => $ebay1ChannelAdsPct, 'l30' => $ebay1L30, 'views' => $ebay1Views, 'cvr' => $pefCvr((float) $ebay1L30, (float) $ebay1Views), 'push_status' => $ebay1St],
                        ['marketplace' => 'Ebay2', 'price' => $ebay2Price, 'sprice' => $ebay2Sp, 'lp' => $lp, 'ship' => $ship, 'margin' => $ebay2Percentage, 'ad' => $ebay2ChannelAdsPct, 'tacos_ch' => $ebay2ChannelAdsPct, 'l30' => $ebay2L30, 'views' => $ebay2Views, 'cvr' => $pefCvr((float) $ebay2L30, (float) $ebay2Views), 'push_status' => $ebay2St],
                        ['marketplace' => 'Ebay3', 'price' => $ebay3Price, 'sprice' => $ebay3Sp, 'lp' => $lp, 'ship' => $ship, 'margin' => $ebay3Percentage, 'ad' => $ebay3ChannelAdsPct, 'tacos_ch' => $ebay3ChannelAdsPct, 'l30' => $ebay3L30, 'views' => $ebay3Views, 'cvr' => $pefCvr((float) $ebay3L30, (float) $ebay3Views), 'push_status' => $ebay3St],
                        ['marketplace' => 'Temu', 'price' => $temuPrice, 'base_price' => $temuBasePrice, 'sprice' => $temuSpPef, 'lp' => $lp, 'ship' => $temuShip, 'margin' => $temuPercentage, 'ad' => $pefTemuAds1, 'tacos_ch' => $pefTemuAds1, 'l30' => $temuL30, 'views' => $temuViews, 'cvr' => $pefCvr((float) $temuL30, (float) $temuViews), 'push_status' => null, 'goods_id' => $goodsId, 'sku_id' => $temuSkuId],
                        ['marketplace' => 'Temu2', 'price' => $temu2Price, 'base_price' => $temu2BasePrice, 'sprice' => $temu2Sp, 'lp' => $lp, 'ship' => $temuShip, 'margin' => TemuShopifySalesService::temu2MarginDecimal(), 'ad' => $pefTemuAds2, 'tacos_ch' => $pefTemuAds2, 'l30' => $temu2L30, 'views' => $temu2Views, 'cvr' => $pefCvr((float) $temu2L30, (float) $temu2Views), 'push_status' => $temu2St, 'goods_id' => $temu2Pricing ? ($temu2Pricing->goods_id ?? null) : null, 'sku_id' => $temu2Pricing ? ($temu2Pricing->sku_id ?? null) : null],
                        ['marketplace' => 'Doba', 'price' => $dobaPrice, 'sprice' => $dobaSp, 'lp' => $lp, 'ship' => $ship, 'margin' => $dobaPercentage, 'ad' => 0, 'tacos_ch' => 0, 'l30' => $dobaL30, 'views' => $dobaViews, 'cvr' => $pefCvr((float) $dobaL30, (float) $dobaViews), 'push_status' => $dobaSt],
                        ['marketplace' => 'TikTok', 'price' => $tiktokPrice, 'sprice' => $ttSp, 'lp' => $lp, 'ship' => $ship, 'margin' => $tiktokPercentage, 'ad' => round($tiktokAD, 2), 'tacos_ch' => round($tiktokAD, 2), 'l30' => $tiktokL30, 'views' => $tiktokViews, 'cvr' => $pefCvr((float) $tiktokL30, (float) $tiktokViews), 'push_status' => $ttSt],
                        ['marketplace' => 'TikTok 2', 'price' => $tiktok2Price, 'sprice' => $tt2Sp, 'lp' => $lp, 'ship' => $ship, 'margin' => $tiktok2Percentage, 'ad' => $tt2AdsPef, 'tacos_ch' => $tt2AdsPef, 'l30' => $tiktok2L30, 'views' => $tiktok2Views, 'cvr' => $pefCvr((float) $tiktok2L30, (float) $tiktok2Views), 'push_status' => $tt2St],
                        ['marketplace' => 'BestBuy', 'price' => $bbPrice, 'sprice' => $bbSp, 'lp' => $lp, 'ship' => $ship, 'margin' => $bestbuyPercentage, 'ad' => $bbAdsPef, 'tacos_ch' => $bbAdsPef, 'l30' => $bbL30, 'views' => $bbViews, 'cvr' => $pefCvr((float) $bbL30, (float) $bbViews), 'push_status' => $bbSt],
                        ['marketplace' => 'MACY', 'price' => $macyPrice, 'sprice' => $macySp, 'lp' => $lp, 'ship' => $ship, 'margin' => $macyPercentage, 'ad' => $macyAdsPef, 'tacos_ch' => $macyAdsPef, 'l30' => $macyL30, 'views' => $macyViews, 'cvr' => $pefCvr((float) $macyL30, (float) $macyViews), 'push_status' => $macySt],
                        ['marketplace' => 'Reverb', 'price' => $reverbPrice, 'sprice' => 0, 'lp' => $lp, 'ship' => $ship, 'margin' => $reverbPercentage, 'ad' => $reverbChannelAdsPct, 'tacos_ch' => $reverbChannelAdsPct, 'l30' => $reverbL30, 'views' => $reverbViews, 'cvr' => $pefCvr((float) $reverbL30, (float) $reverbViews), 'push_status' => null],
                        ['marketplace' => 'Shopify', 'price' => $sb2cPrice, 'sprice' => $sb2cSp, 'lp' => $lp, 'ship' => $ship, 'margin' => $shopifyB2CPercentage, 'ad' => $sb2cAdsPef, 'tacos_ch' => $sb2cAdsPef, 'l30' => 0, 'views' => $sb2cViews, 'cvr' => $pefCvr(0.0, (float) $sb2cViews), 'push_status' => $sb2cSt],
                        ['marketplace' => 'SB2B', 'price' => $sb2bPricePef, 'sprice' => $sb2bSp, 'lp' => $lp, 'ship' => 0, 'margin' => $sb2bPercentagePef, 'ad' => $sb2bAdsPef, 'tacos_ch' => $sb2bAdsPef, 'l30' => 0, 'views' => 0, 'cvr' => 0, 'push_status' => $sb2bSt],
                        ['marketplace' => 'Shein', 'price' => $sheinPrice, 'sprice' => 0, 'lp' => $lp, 'ship' => $ship, 'margin' => $sheinPercentage, 'ad' => 0, 'tacos_ch' => 0, 'l30' => $sheinL30, 'views' => $sheinViews, 'cvr' => $pefCvr((float) $sheinL30, (float) $sheinViews), 'push_status' => null],
                        ['marketplace' => 'Faire', 'price' => $fairePrice, 'sprice' => $faireSp, 'lp' => $lp, 'ship' => 0, 'margin' => $fairePercentage, 'ad' => 0, 'tacos_ch' => 0, 'l30' => $faireL30, 'views' => $faireViews, 'cvr' => $pefCvr((float) $faireL30, (float) $faireViews), 'push_status' => $faireSt, 'product_id' => $faireMetric ? ($faireMetric->product_id ?? null) : null],
                        ['marketplace' => 'AliExpress', 'price' => $aePrice, 'sprice' => $aeSp, 'lp' => $lp, 'ship' => $ship, 'margin' => $aePercentage, 'ad' => $aeAdsPef, 'tacos_ch' => $aeAdsPef, 'l30' => $aeL30, 'views' => $aeViewsPef, 'cvr' => $pefCvr((float) $aeL30, (float) $aeViewsPef), 'push_status' => $aeSt],
                        ['marketplace' => 'PPower', 'price' => $ppPrice, 'sprice' => $ppSp, 'lp' => $lp, 'ship' => $shipBb, 'margin' => $ppPercentage, 'ad' => 0, 'tacos_ch' => 0, 'l30' => $ppL30, 'views' => 0, 'cvr' => 0, 'push_status' => $ppSt],
                        ['marketplace' => 'TopDawg', 'price' => $tdPrice, 'sprice' => $tdSp, 'lp' => $lp, 'ship' => 0, 'margin' => $tdPercentage, 'ad' => 0, 'tacos_ch' => 0, 'l30' => $tdL30, 'views' => $tdViews, 'cvr' => $pefCvr((float) $tdL30, (float) $tdViews), 'push_status' => $tdSt],
                        // Depop — /depop/pricing (no ship, no ads)
                        ['marketplace' => 'Depop', 'price' => $depopPrice, 'sprice' => $depopSprice, 'lp' => $lp, 'ship' => 0, 'margin' => $depopMargin, 'ad' => 0, 'tacos_ch' => 0, 'l30' => $depopL30, 'views' => null, 'push_status' => null],
                    ];
                    // Doba Pre-Paid — /doba_withoutship (self-pick price, pickup orders only, no ship, no ads)
                    $pefDobaPpPrice = $dobaMetric ? floatval($dobaMetric->self_pick_price ?? 0) : 0;
                    $pefChannels[] = ['marketplace' => 'Doba Pre-Paid', 'price' => $pefDobaPpPrice, 'sprice' => 0, 'lp' => $lp, 'ship' => 0, 'margin' => $dobaPercentage, 'ad' => 0, 'tacos_ch' => 0, 'l30' => (int) ($dobaPickupL30BySku[strtoupper(trim((string) $sku))] ?? 0), 'views' => null, 'push_status' => null];
                    // Analytics-menu channels: Vinted, Instagram Shop, Wayfair, Temu 3, Alibaba, Mercari ×2, FB Marketplace, PLS, Newegg, Walmart
                    foreach ($extraChannelRows as $pefExtraRow) {
                        $pefChannels[] = PricingMasterExtraChannels::breakdownRow($pefExtraRow, (string) $sku, (float) $lp);
                    }
                    // LMP + LMP diff% = (Price − LMP) / LMP × 100 — for LMP vs DISC
                    $pefLmpDiff = static function ($price, $lmp): ?float {
                        $p = (float) $price;
                        $l = (float) $lmp;
                        if (! ($p > 0) || ! ($l > 0)) {
                            return null;
                        }

                        return round((($p - $l) / $l) * 100, 2);
                    };
                    $pefLmpByMp = [
                        'Amazon' => $amazonLmpPrice,
                        'Ebay1' => $ebayLmpPrice,
                        'Ebay2' => $ebayLmpPrice,
                        'Ebay3' => $ebayLmpPrice,
                        'Temu' => $temuLmpPrice,
                        'Temu2' => $temuLmpPrice,
                        'BestBuy' => null,
                        'MACY' => null,
                        'TikTok' => null,
                        'TikTok 2' => null,
                    ];
                    foreach ($pefChannels as &$pefCh) {
                        $mpLabel = (string) ($pefCh['marketplace'] ?? '');
                        $lmpVal = $pefLmpByMp[$mpLabel] ?? null;
                        $lmpNum = ($lmpVal !== null && is_numeric($lmpVal) && (float) $lmpVal > 0)
                            ? round((float) $lmpVal, 2)
                            : null;
                        $pefCh['lmp'] = $lmpNum;
                        $pefCh['lmp_diff'] = $pefLmpDiff($pefCh['price'] ?? 0, $lmpNum);
                        // Same SKU-level STANDARD_PRICE (STD PRC) as /price-increase OV L30
                        $pefCh['standard_price'] = (is_numeric($amazonStandardPrice) && (float) $amazonStandardPrice > 0)
                            ? round((float) $amazonStandardPrice, 2)
                            : null;
                    }
                    unset($pefCh);
                }

                $result[] = (object) [
                    "sku" => $sku,
                    "parent" => $parent,
                    "image_path" => $imagePath,
                    "inventory" => $inventory,
                    "amazon_price" => $amazonPrice > 0 ? round($amazonPrice, 2) : null,
                    // eBay 1 our listing — used for blue 5 Core row in LMP (same as /ebay-tabulator-view)
                    "ebay1_price" => $ebay1Price > 0 ? round($ebay1Price, 2) : null,
                    "ebay1_item_id" => $ebay1Metric ? ($ebay1Metric->item_id ?? null) : null,
                    "amazon_sprice" => $amazonSprice,
                    "amazon_sprice_from" => $amazonSpriceFrom,
                    "box_sprice" => $boxSpriceBySku[strtoupper(trim((string) $sku))] ?? null,
                    "amazon_standard_price" => $amazonStandardPrice,
                    "suggested_std_price" => $suggestedStdPrice,
                    "amazon_sgpft" => $amazonSgpft,
                    "amazon_spft" => $amazonSpft,
                    "amazon_sroi" => $amazonSroi,
                    "amazon_snroi" => $amazonSnroi,
                    "amazon_lp" => $lp,
                    "amazon_ship" => $ship,
                    "amazon_ad" => round($amazonAD, 2),
                    // Channel Ads% (AMM) — used for Amz SPFT / SNROI in Sprice modal
                    "amazon_ads" => $amazonChannelAdsPct,
                    "amazon_margin" => 0.80,
                    "amazon_l30" => $amazonL30,
                    "shein_l30" => $sheinL30,
                    "faire_l30" => $faireL30,
                    "tiktok2_l30" => $tiktok2L30,
                    "ae_l30"    => $aeL30,
                    "pp_l30"    => $ppL30,
                    "td_l30"    => $tdL30,
                    "amz_pft" => $amzPft,
                    "amz_roi" => $amzRoi,
                    "overall_l30" => $overallL30,
                    "fba_l30" => $fbaL30Units,
                    "ov_l30_plus_fba" => $ovL30PlusFba,
                    "m_l30" => $totalL30,
                    "dil_percent" => $dilPercent,
                    "total_views" => $totalViews,
                    // Temu 1 Views — same source as /temu-decrease (temu_metrics.product_clicks_l30)
                    "temu_views" => (int) $temuViews,
                    // Temu SPRICE / push fields — same as /temu-decrease
                    "temu_base_price" => $temuBasePrice > 0 ? round($temuBasePrice, 2) : null,
                    "temu_price" => $temuPrice > 0 ? round($temuPrice, 2) : null,
                    "temu_sprice" => $temuSprice,
                    "temu_goods_id" => $goodsId,
                    "temu_sku_id" => $temuSkuId,
                    "temu_ship" => $temuShip > 0 ? round($temuShip, 2) : 0,
                    "ship_bb" => $shipBb > 0 ? round($shipBb, 2) : 0,
                    "o_size_charge" => $values['o_size_charge'] ?? null,
                    "temu_margin" => $temuPercentage,
                    "temu_push_status" => null,
                    "cvr_views" => $cvrViews,
                    "cvr_l30" => $cvrL30,
                    "avg_cvr" => $avgCVR,
                    "avg_price" => $avgPrice,
                    "avg_roi" => $avgRoi,
                    "avg_nroi" => $avgNroi,
                    "avg_gpft" => $avgGPFT,
                    "avg_ad" => $avgAD,
                    "avg_pft" => $avgPFT,
                    "amazon_lmp_price" => $amazonLmpPrice,
                    "ebay_lmp_price" => $ebayLmpPrice,
                    "google_lmp_price" => $googleLmpPrice,
                    "temu_lmp_price" => $temuLmpPrice,
                    "bestbuy_lmp_price" => $extraLmpLookups['bestbuy'][$skuLookupKey] ?? null,
                    "macy_lmp_price" => $extraLmpLookups['macy'][$skuLookupKey] ?? null,
                    "reverb_lmp_price" => $extraLmpLookups['reverb'][$skuLookupKey] ?? null,
                    "tiktok_lmp_price" => $extraLmpLookups['tiktok'][$skuLookupKey] ?? null,
                    "aliexpress_lmp_price" => $extraLmpLookups['aliexpress'][$skuLookupKey]
                        ?? $extraLmpLookups['aliexpress'][preg_replace('/(\d+)\s*(PCS?|PIECES?)$/i', '$1PC', $skuLookupKey)]
                        ?? null,
                    "amazon_lmp_link" => $amazonLmpLink,
                    "ebay_lmp_link" => $ebayLmpLink,
                    "google_lmp_link" => $googleLmpLink,
                    "temu_lmp_link" => $temuLmpLink,
                    "amazon_lmp_count" => $amazonLmpCount,
                    "ebay_lmp_count" => $ebayLmpCount,
                    "google_lmp_count" => $googleLmpCount,
                    "temu_lmp_count" => $temuLmpCount,
                    "rating" => $rating,
                    "reviews" => $reviews,
                    "listing_quality_score" => $listingQualityScore,
                    "latest_remark" => $remarkText,
                    "remark_solved" => $remarkSolved,
                    "missing_l" => $missingL,
                    "push_history_count" => $pushHistoryCount,
                    "push_history_last_at" => $pushHistoryLastAt,
                    "push_failed_count" => (int) ($pushFailedBySku[strtoupper(trim((string) $sku))] ?? 0),
                    "label" => $labelType,
                    "label_qty" => $scalarShip($values, 'label_qty'),
                    "wt_act" => $scalarShip($values, 'wt_act'),
                    "l" => $scalarShip($values, 'l'),
                    "w" => $scalarShip($values, 'w'),
                    "h" => $scalarShip($values, 'h'),
                    "wt_decl" => $scalarShip($values, 'wt_decl'),
                    "l_decl" => $scalarShip($values, 'l_decl'),
                    "w_decl" => $scalarShip($values, 'w_decl'),
                    "h_decl" => $scalarShip($values, 'h_decl'),
                    // CP$ / FRG / LP — Product Master (Label details modal)
                    "cp" => $scalarShip($values, 'cp'),
                    "frght" => (function () use ($values, $scalarShip) {
                        $stored = $scalarShip($values, 'frght');
                        if ($stored !== null && $stored !== '' && is_numeric($stored)) {
                            return round((float) $stored, 2);
                        }
                        $l = $scalarShip($values, 'l');
                        $w = $scalarShip($values, 'w');
                        $h = $scalarShip($values, 'h');
                        if (! is_numeric($l) || ! is_numeric($w) || ! is_numeric($h)) {
                            return null;
                        }
                        $cbm = (((float) $l * 2.54) * ((float) $w * 2.54) * ((float) $h * 2.54)) / 1000000;

                        return round($cbm * 200, 2);
                    })(),
                    "lp" => $lp > 0 ? round($lp, 2) : $scalarShip($values, 'lp'),
                    "sku_image" => $imagePath,
                ];
                if ($forPef) {
                    $result[array_key_last($result)]->pef_channels = $pefChannels;
                }
            }

            // Audit history — same table/source as /amz-cvr-issues (amz_cvr_audit_histories)
            $auditBySku = $this->amzCvrAuditHistoryBySku(
                collect($result)->pluck('sku')->filter()->unique()->values()->all()
            );
            foreach ($result as &$rowObj) {
                $skuKey = trim((string) ($rowObj->sku ?? ''));
                $history = $auditBySku[$skuKey] ?? [];
                $rowObj->audit_history = $history;
                $rowObj->audit_history_latest = $history[0] ?? null;
                $rowObj->audit_history_ts = isset($history[0]['sort_ts']) ? (int) $history[0]['sort_ts'] : 0;
                $rowObj->audit_history_dates = array_values(array_unique(array_filter(array_map(
                    static fn ($h) => $h['date_key'] ?? null,
                    $history
                ))));
            }
            unset($rowObj);

            // Group by parent and create synthetic parent rows (like Amazon)
            $groupedByParent = collect($result)->groupBy('parent');
            $finalResult = [];
            $slNo = 1;

            foreach ($groupedByParent as $parent => $rows) {
                // Add child rows first
                foreach ($rows as $row) {
                    $row->{'SL No.'} = $slNo++;
                    $row->is_parent_summary = false;
                    $finalResult[] = $row;
                }

                // Skip creating parent row if parent is empty
                if (empty($parent)) {
                    continue;
                }

                // Create synthetic parent summary row (placed BELOW children)
                $amazonLmpVals = $rows->pluck('amazon_lmp_price')->filter(fn ($v) => $v !== null && $v > 0);
                $ebayLmpVals = $rows->pluck('ebay_lmp_price')->filter(fn ($v) => $v !== null && $v > 0);
                $googleLmpVals = $rows->pluck('google_lmp_price')->filter(fn ($v) => $v !== null && $v > 0);
                $temuLmpVals = $rows->pluck('temu_lmp_price')->filter(fn ($v) => $v !== null && $v > 0);
                $extraParentLmp = [];
                foreach (['bestbuy', 'macy', 'reverb', 'tiktok', 'aliexpress'] as $lmpMp) {
                    $vals = $rows->pluck($lmpMp.'_lmp_price')->filter(fn ($v) => $v !== null && $v > 0);
                    $extraParentLmp[$lmpMp.'_lmp_price'] = $vals->isNotEmpty() ? round($vals->avg(), 2) : null;
                }
                $amazonPriceVals = $rows->pluck('amazon_price')->filter(fn ($v) => $v !== null && $v > 0);
                $amazonSpriceVals = $rows->pluck('amazon_sprice')->filter(fn ($v) => $v !== null && $v > 0);
                $amazonStandardPriceVals = $rows->pluck('amazon_standard_price')->filter(fn ($v) => $v !== null && $v > 0);
                // Parent SP = average of child SPs (>0). Mixed when children differ; missing when any child lacks SP.
                $amazonStandardPriceUnique = $amazonStandardPriceVals
                    ->map(fn ($v) => round((float) $v, 2))
                    ->unique()
                    ->values();
                $amazonStandardPriceMissing = $rows->contains(function ($r) {
                    $sp = $r->amazon_standard_price ?? null;
                    return $sp === null || $sp === '' || !is_numeric($sp) || floatval($sp) <= 0;
                });
                $temuSpriceVals = $rows->pluck('temu_sprice')->filter(fn ($v) => $v !== null && $v > 0);
                $amazonSgpftVals = $rows->pluck('amazon_sgpft')->filter(fn ($v) => $v !== null);
                $amazonSpftVals = $rows->pluck('amazon_spft')->filter(fn ($v) => $v !== null);
                $amazonSroiVals = $rows->pluck('amazon_sroi')->filter(fn ($v) => $v !== null);
                $amazonSnroiVals = $rows->pluck('amazon_snroi')->filter(fn ($v) => $v !== null);
                // Parent CVR uses the same Temu-excluded views and L30 as each child avg_cvr.
                $parentSwL30 = (float) $rows->sum('cvr_l30');
                $parentTotalViews = (float) $rows->sum('total_views');
                $parentCvrViews = (float) $rows->sum('cvr_views');
                $parentAvgCvr = $parentCvrViews > 0
                    ? round(($parentSwL30 / $parentCvrViews) * 100, 2)
                    : 0;
                $parentRow = [
                    'SL No.' => $slNo++,
                    'sku' => 'PARENT ' . $parent,
                    'parent' => $parent,
                    'image_path' => null,
                    'inventory' => $rows->sum('inventory'),
                    'amazon_price' => $amazonPriceVals->isNotEmpty() ? round($amazonPriceVals->avg(), 2) : null,
                    'amazon_sprice' => $amazonSpriceVals->isNotEmpty() ? round($amazonSpriceVals->avg(), 2) : null,
                    'amazon_standard_price' => $amazonStandardPriceVals->isNotEmpty()
                        ? round((float) $amazonStandardPriceVals->avg(), 2)
                        : null,
                    'suggested_std_price' => (function () use ($rows) {
                        $vals = $rows->pluck('suggested_std_price')->filter(fn ($v) => $v !== null && $v > 0);

                        return $vals->isNotEmpty() ? round((float) $vals->avg(), 2) : null;
                    })(),
                    'amazon_standard_price_mixed' => $amazonStandardPriceUnique->count() > 1,
                    'amazon_standard_price_missing' => $amazonStandardPriceMissing,
                    'amazon_sgpft' => $amazonSgpftVals->isNotEmpty() ? round($amazonSgpftVals->avg(), 2) : null,
                    'amazon_spft' => $amazonSpftVals->isNotEmpty() ? round($amazonSpftVals->avg(), 2) : null,
                    'amazon_sroi' => $amazonSroiVals->isNotEmpty() ? round($amazonSroiVals->avg(), 2) : null,
                    'amazon_snroi' => $amazonSnroiVals->isNotEmpty() ? round($amazonSnroiVals->avg(), 2) : null,
                    'amazon_lp' => null,
                    'amazon_ship' => null,
                    'amazon_ad' => null,
                    'amazon_ads' => $amazonChannelAdsPct,
                    'amazon_margin' => 0.80,
                    'amazon_l30' => null,
                    'shein_l30' => $rows->sum('shein_l30'),
                    'faire_l30' => $rows->sum('faire_l30'),
                    'tiktok2_l30' => $rows->sum('tiktok2_l30'),
                    'ae_l30'    => $rows->sum('ae_l30'),
                    'pp_l30'    => $rows->sum('pp_l30'),
                    'td_l30'    => $rows->sum('td_l30'),
                    'amz_pft' => $rows->filter(fn ($r) => isset($r->amz_pft) && $r->amz_pft !== null)->isNotEmpty()
                        ? round($rows->filter(fn ($r) => isset($r->amz_pft) && $r->amz_pft !== null)->avg('amz_pft'), 2) : null,
                    'amz_roi' => $rows->filter(fn ($r) => isset($r->amz_roi) && $r->amz_roi !== null)->isNotEmpty()
                        ? round($rows->filter(fn ($r) => isset($r->amz_roi) && $r->amz_roi !== null)->avg('amz_roi'), 2) : null,
                    'overall_l30' => $rows->sum('overall_l30'),
                    'fba_l30' => $rows->sum('fba_l30'),
                    'ov_l30_plus_fba' => $rows->sum('ov_l30_plus_fba'),
                    'm_l30' => $rows->sum('m_l30'),
                    'dil_percent' => 0, // Calculate after: (Σ OV L30 / Σ INV) × 100
                    'total_views' => (int) $parentTotalViews,
                    'temu_views' => (int) $rows->sum('temu_views'),
                    'avg_cvr' => $parentAvgCvr,
                    'avg_price' => $rows->count() > 0 ? round($rows->avg('avg_price'), 2) : 0,
                    'avg_roi' => $rows->filter(fn ($r) => isset($r->avg_roi) && $r->avg_roi !== null)->isNotEmpty()
                        ? round($rows->filter(fn ($r) => isset($r->avg_roi) && $r->avg_roi !== null)->avg('avg_roi'), 2) : 0,
                    'avg_nroi' => $rows->filter(fn ($r) => isset($r->avg_nroi) && $r->avg_nroi !== null)->isNotEmpty()
                        ? round($rows->filter(fn ($r) => isset($r->avg_nroi) && $r->avg_nroi !== null)->avg('avg_nroi'), 2) : 0,
                    'avg_gpft' => $rows->count() > 0 ? round($rows->avg('avg_gpft'), 2) : 0,
                    // Sales-weighted Ads% across children: Σ(sales × avg_ad%) ÷ Σ sales
                    'avg_ad' => (function () use ($rows) {
                        $adsAmt = 0.0;
                        $salesAmt = 0.0;
                        foreach ($rows as $r) {
                            $sales = floatval($r->avg_price ?? 0) * floatval($r->overall_l30 ?? 0);
                            if ($sales <= 0) {
                                continue;
                            }
                            $salesAmt += $sales;
                            $adsAmt += $sales * (floatval($r->avg_ad ?? 0) / 100);
                        }
                        return $salesAmt > 0 ? round(($adsAmt / $salesAmt) * 100, 2) : 0;
                    })(),
                    'avg_pft' => $rows->count() > 0 ? round($rows->avg('avg_pft'), 2) : 0,
                    'amazon_lmp_price' => $amazonLmpVals->isNotEmpty() ? round($amazonLmpVals->avg(), 2) : null,
                    'ebay_lmp_price' => $ebayLmpVals->isNotEmpty() ? round($ebayLmpVals->avg(), 2) : null,
                    'google_lmp_price' => $googleLmpVals->isNotEmpty() ? round($googleLmpVals->avg(), 2) : null,
                    'temu_lmp_price' => $temuLmpVals->isNotEmpty() ? round($temuLmpVals->avg(), 2) : null,
                    'bestbuy_lmp_price' => $extraParentLmp['bestbuy_lmp_price'],
                    'macy_lmp_price' => $extraParentLmp['macy_lmp_price'],
                    'reverb_lmp_price' => $extraParentLmp['reverb_lmp_price'],
                    'tiktok_lmp_price' => $extraParentLmp['tiktok_lmp_price'],
                    'aliexpress_lmp_price' => $extraParentLmp['aliexpress_lmp_price'],
                    'amazon_lmp_link' => null,
                    'ebay_lmp_link' => null,
                    'temu_lmp_link' => null,
                    'amazon_lmp_count' => $rows->sum('amazon_lmp_count'),
                    'ebay_lmp_count' => $rows->sum('ebay_lmp_count'),
                    'temu_lmp_count' => $rows->sum('temu_lmp_count'),
                    'rating' => $rows->filter(fn ($r) => isset($r->rating) && $r->rating > 0)->isNotEmpty()
                        ? round($rows->filter(fn ($r) => isset($r->rating) && $r->rating > 0)->avg('rating'), 1) : null,
                    'reviews' => $rows->sum('reviews'),
                    'listing_quality_score' => $rows->filter(fn ($r) => isset($r->listing_quality_score) && is_numeric($r->listing_quality_score) && $r->listing_quality_score > 0)->isNotEmpty()
                        ? round($rows->filter(fn ($r) => isset($r->listing_quality_score) && is_numeric($r->listing_quality_score) && $r->listing_quality_score > 0)->avg('listing_quality_score'), 1) : null,
                    'is_parent_summary' => true,
                    'push_history_count' => 0,
                    // Hist dot on the parent: set only when EVERY child has push history; date = the oldest child's newest push
                    'push_failed_count' => (int) $rows->sum('push_failed_count'),
                    'push_history_children' => $rows->count(),
                    'push_history_children_done' => $rows->filter(fn ($r) => !empty($r->push_history_last_at))->count(),
                    'push_history_oldest_at' => ($rows->count() > 0 && $rows->every(fn ($r) => !empty($r->push_history_last_at)))
                        ? $rows->pluck('push_history_last_at')->min()
                        : null,
                    'label' => null,
                    'label_qty' => null,
                    'wt_act' => null,
                    'l' => null,
                    'w' => null,
                    'h' => null,
                    'wt_decl' => null,
                    'l_decl' => null,
                    'w_decl' => null,
                    'h_decl' => null,
                    'cp' => null,
                    'frght' => null,
                    'lp' => null,
                    'sku_image' => null,
                    'audit_history' => [],
                    'audit_history_latest' => null,
                    'audit_history_ts' => 0,
                    'audit_history_dates' => [],
                ];

                // Calculate parent DIL%
                $parentInv = $parentRow['inventory'];
                $parentL30 = $parentRow['overall_l30'];
                $parentRow['dil_percent'] = $parentInv > 0 ? round(($parentL30 / $parentInv) * 100, 2) : 0;
                // Parent missing_l = true if any child has missing listings
                $parentRow['missing_l'] = $rows->contains(fn ($r) => isset($r->missing_l) && $r->missing_l === true);

                $finalResult[] = (object) $parentRow;
            }

            // Daily SKU snapshots for charts — at most once/day, bulk upsert (was N× updateOrCreate on every refresh)
            try {
                $today = now('America/Los_Angeles')->toDateString();
                $snapDoneKey = 'cvr_master_sku_snapshot_done_' . $today;
                $gpftRoiKey = 'cvr_master_sku_gpft_roi_done_' . $today;
                $hasAvgGpft = Schema::hasColumn('pricing_master_daily_snapshots_sku', 'avg_gpft');
                $hasAvgRoi = Schema::hasColumn('pricing_master_daily_snapshots_sku', 'avg_roi');
                $needsGpftRoi = ($hasAvgGpft || $hasAvgRoi) && ! Cache::has($gpftRoiKey);
                if (! Cache::has($snapDoneKey) || $needsGpftRoi) {
                    $childRows = collect($finalResult)->filter(fn ($r) => empty($r->is_parent_summary));
                    $hasAvgPft = Schema::hasColumn('pricing_master_daily_snapshots_sku', 'avg_pft');
                    $hasAvgNroi = Schema::hasColumn('pricing_master_daily_snapshots_sku', 'avg_nroi');
                    $now = now()->toDateTimeString();
                    $batch = [];
                    foreach ($childRows as $row) {
                        $raw = is_string($row->sku ?? null) ? $row->sku : (string) ($row->sku ?? '');
                        $sku = preg_replace('/\s+/', ' ', trim($raw));
                        if ($sku === '') {
                            continue;
                        }
                        $payload = [
                            'snapshot_date' => $today,
                            'sku' => $sku,
                            'inventory' => max(0, (int) ($row->inventory ?? 0)),
                            'overall_l30' => max(0, (int) ($row->overall_l30 ?? 0)),
                            'avg_price' => isset($row->avg_price) && $row->avg_price > 0 ? round((float) $row->avg_price, 2) : null,
                            'avg_cvr' => isset($row->avg_cvr) && $row->avg_cvr !== null ? round((float) $row->avg_cvr, 2) : null,
                            'dil_percent' => isset($row->dil_percent) && $row->dil_percent !== null ? round((float) $row->dil_percent, 2) : null,
                            'amazon_price' => isset($row->amazon_price) && $row->amazon_price > 0 ? round((float) $row->amazon_price, 2) : null,
                            'rating' => isset($row->rating) && $row->rating > 0 ? round((float) $row->rating, 2) : null,
                            'total_views' => max(0, (int) ($row->total_views ?? 0)),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                        if ($hasAvgPft) {
                            $payload['avg_pft'] = isset($row->avg_pft) && $row->avg_pft !== null
                                ? round((float) $row->avg_pft, 2) : null;
                        }
                        if ($hasAvgNroi) {
                            $payload['avg_nroi'] = isset($row->avg_nroi) && $row->avg_nroi !== null
                                ? round((float) $row->avg_nroi, 2) : null;
                        }
                        if ($hasAvgGpft) {
                            $payload['avg_gpft'] = isset($row->avg_gpft) && $row->avg_gpft !== null
                                ? round((float) $row->avg_gpft, 2) : null;
                        }
                        if ($hasAvgRoi) {
                            $payload['avg_roi'] = isset($row->avg_roi) && $row->avg_roi !== null
                                ? round((float) $row->avg_roi, 2) : null;
                        }
                        $batch[] = $payload;
                    }
                    $updateCols = [
                        'inventory', 'overall_l30', 'avg_price', 'avg_cvr', 'dil_percent',
                        'amazon_price', 'rating', 'total_views', 'updated_at',
                    ];
                    if ($hasAvgPft) {
                        $updateCols[] = 'avg_pft';
                    }
                    if ($hasAvgNroi) {
                        $updateCols[] = 'avg_nroi';
                    }
                    if ($hasAvgGpft) {
                        $updateCols[] = 'avg_gpft';
                    }
                    if ($hasAvgRoi) {
                        $updateCols[] = 'avg_roi';
                    }
                    foreach (array_chunk($batch, 500) as $chunk) {
                        PricingMasterDailySnapshotSku::upsert($chunk, ['snapshot_date', 'sku'], $updateCols);
                    }
                    if ($batch !== []) {
                        $totalInv = $childRows->sum(fn ($r) => (int) ($r->inventory ?? 0));
                        $totalOvL30 = $childRows->sum(fn ($r) => (int) ($r->overall_l30 ?? 0));
                        $avgPrice = $childRows->filter(fn ($r) => isset($r->avg_price) && $r->avg_price > 0)->isNotEmpty()
                            ? round($childRows->filter(fn ($r) => isset($r->avg_price) && $r->avg_price > 0)->avg('avg_price'), 2) : null;
                        $totalViews = $childRows->sum(fn ($r) => (int) ($r->total_views ?? 0));
                        $totalSwL30 = $childRows->sum(fn ($r) => (float) ($r->m_l30 ?? 0));
                        // Same formula as the page badge and each row: (Σ SW L30 / Σ Views) × 100
                        $avgCvr = $totalViews > 0
                            ? round(($totalSwL30 / $totalViews) * 100, 2) : null;
                        PricingMasterDailySnapshot::updateOrCreate(
                            ['snapshot_date' => $today],
                            [
                                'total_inv' => $totalInv,
                                'total_ov_l30' => $totalOvL30,
                                'avg_price' => $avgPrice,
                                'avg_cvr' => $avgCvr,
                            ]
                        );
                    }
                    Cache::put($snapDoneKey, 1, now()->endOfDay());
                    if ($hasAvgGpft || $hasAvgRoi) {
                        Cache::put($gpftRoiKey, 1, now()->endOfDay());
                    }
                }
            } catch (\Exception $e) {
                Log::warning('Master Analytics SKU daily snapshot save failed: ' . $e->getMessage());
            }

            \App\Http\Controllers\MarketPlace\LmpOverallController::rememberCvrAvgMetrics($finalResult);

            // /sales-loss-order "Products selling at a loss" modal: same LMP by Channel / SPRICE $ / INV / L30 / Dil% as this table
            try {
                \App\Http\Controllers\Channels\SalesLossOrderController::rememberPriceIncreaseRows($finalResult);
            } catch (\Throwable $e) {
                Log::warning('Sales Loss Order: price-increase rows cache failed: '.$e->getMessage());
            }

            return response()->json($finalResult);
            
        } catch (\Exception $e) {
            Log::error('Error fetching CVR data: ' . $e->getMessage());
            Log::error('Stack trace: ' . $e->getTraceAsString());
            return response()->json(['error' => 'Failed to fetch CVR data: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Persist pricing-master-cvr Tabulator column visibility in channel_tabulator_column_settings.
     */
    public function saveColumnVisibility(Request $request)
    {
        try {
            $visibility = $request->input('visibility', []);
            if (!is_array($visibility)) {
                return response()->json(['error' => 'visibility must be an array'], 422);
            }

            $normalized = [];
            foreach ($visibility as $key => $val) {
                $field = trim((string) $key);
                if ($field === '' || strlen($field) > 190) {
                    continue;
                }
                $normalized[$field] = filter_var($val, FILTER_VALIDATE_BOOLEAN);
            }

            ChannelTabulatorColumnSetting::updateOrCreate(
                ['channel_name' => 'pricing_master_cvr'],
                ['visibility' => $normalized]
            );

            // Keep session in sync for any older clients still reading it
            session(['cvr_master_column_visibility' => $normalized]);

            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            Log::error('Error saving column visibility: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to save column visibility'], 500);
        }
    }

    /**
     * Load pricing-master-cvr column visibility from channel_tabulator_column_settings.
     */
    public function getColumnVisibility(Request $request)
    {
        try {
            $row = ChannelTabulatorColumnSetting::where('channel_name', 'pricing_master_cvr')->first();
            $visibility = ($row && is_array($row->visibility)) ? $row->visibility : [];

            // One-time fallback: migrate legacy session settings into DB if empty
            if ($visibility === []) {
                $sessionVisibility = session('cvr_master_column_visibility', []);
                if (is_array($sessionVisibility) && $sessionVisibility !== []) {
                    $visibility = $sessionVisibility;
                    ChannelTabulatorColumnSetting::updateOrCreate(
                        ['channel_name' => 'pricing_master_cvr'],
                        ['visibility' => $visibility]
                    );
                }
            }

            return response()->json($visibility);
        } catch (\Exception $e) {
            Log::error('Error getting column visibility: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to get column visibility'], 500);
        }
    }

    /**
     * Get marketplace breakdown data for specific SKU
     * Used for the OV L30 modal breakdown
     * SKU via query param to support slashes (e.g. 1/4M-3/8M Camera Screw 5Pcs)
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    /**
     * eBay L1 LMP across the Sku Link LMP group — same merge as /ebay-tabulator-view (applyLinkedGroupToRow).
     */
    private function ebayLinkedGroupLmpPrice(string $sku, ?string $fallbackSku = null): ?float
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }
        $svc = app(LmpSkuGroupService::class);
        $svc->prepareForSkus(array_values(array_filter([$sku, $fallbackSku])));
        $group = $svc->groupContaining($sku);
        if (! is_array($group) || $group === []) {
            $group = [$sku];
        }
        $seen = [];
        $members = [];
        foreach ($group as $m) {
            $display = trim((string) $m);
            $norm = strtoupper($display);
            if ($norm === '' || isset($seen[$norm])) {
                continue;
            }
            $seen[$norm] = true;
            $members[] = $display;
        }
        $details = collect();
        foreach ($members as $member) {
            $memberFallback = (strcasecmp($member, $sku) === 0) ? $fallbackSku : null;
            foreach (EbaySkuCompetitor::resolveLookupKeys($member, $memberFallback) as $key) {
                $entries = EbaySkuCompetitor::getCompetitorsForSku($key, 'ebay');
                if ($entries->isNotEmpty()) {
                    $details->put($key, $entries);
                }
            }
        }
        $row = [];
        EbaySkuCompetitor::applyLinkedGroupToRow($row, $sku, $details, $members, $fallbackSku);
        $price = $row['lmp_price'] ?? null;

        return ($price !== null && (float) $price > 0) ? round((float) $price, 2) : null;
    }

    /**
     * Shein views (shein_metrics.views, max across normalized-SKU matches) — same as /shein-pricing.
     */
    private function sheinViewsForSku(string $sku): ?int
    {
        try {
            if (! Schema::hasTable('shein_metrics') || ! Schema::hasColumn('shein_metrics', 'views')) {
                return null;
            }
            $compact = strtoupper(preg_replace('/\s+/', '', str_replace("\xC2\xA0", ' ', $sku)));
            if ($compact === '') {
                return null;
            }
            $max = DB::table('shein_metrics')
                ->whereRaw("UPPER(REPLACE(sku, ' ', '')) = ?", [$compact])
                ->max('views');

            return $max === null ? null : (int) $max;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Faire views (faire_products_sheets.views) — same as /faire-pricing.
     */
    private function faireViewsForSku(string $sku): ?int
    {
        try {
            if (! Schema::hasTable('faire_products_sheets') || ! Schema::hasColumn('faire_products_sheets', 'views')) {
                return null;
            }
            $compact = strtoupper(preg_replace('/\s+/', '', str_replace("\xC2\xA0", ' ', $sku)));
            if ($compact === '') {
                return null;
            }
            $max = DB::table('faire_products_sheets')
                ->whereRaw("UPPER(REPLACE(sku, ' ', '')) = ?", [$compact])
                ->max('views');

            return $max === null ? null : (int) $max;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Product Master row for a SKU typed/passed from the UI. The exact SKU always wins; only when none exists
     * do we fall back to a prefix match (shortened SKUs). Without this an un-ordered "= OR LIKE 'sku%'" lookup
     * could return an older SKU that merely starts with the same text (e.g. "WF 8" -> "WF 8 110 1PC"),
     * so the modal showed that other SKU's (empty) data and saved prices to it.
     */
    private function resolveProductMasterBySku(string $sku): ?ProductMaster
    {
        $clean = trim(str_replace("\xC2\xA0", ' ', $sku));
        if ($clean === '') {
            return null;
        }

        $exact = ProductMaster::where('sku', $sku)->first()
            ?? ProductMaster::where('sku', $clean)->first();
        if ($exact) {
            return $exact;
        }

        // Same SKU with different spacing / nbsp / case ("WF 8" vs "WF\u00a08")
        $compact = strtoupper(str_replace(' ', '', $clean));
        $loose = ProductMaster::whereRaw(
            "REPLACE(REPLACE(UPPER(sku), CHAR(194,160 USING utf8mb4), ''), ' ', '') = ?",
            [$compact]
        )->orderBy('id')->first();
        if ($loose) {
            return $loose;
        }

        return ProductMaster::where('sku', 'LIKE', $sku . '%')->orderBy('sku')->first();
    }

    public function getBreakdownData(Request $request)
    {
        try {
            $sku = $request->get('sku', '');
            if ($sku === '') {
                return response()->json(['error' => 'SKU required'], 400);
            }
            $breakdownData = [];

            Log::info('Fetching breakdown data for SKU: ' . $sku);
            
            // Channel Ads% — same metric as /all-marketplace-master (Total Ad Spend / L30 Sales × 100).
            // Prefer channel_master_calculated_data (AMM fast-path cache); fall back to marketplace_daily_metrics.
            $channelAdsData = [];

            $resolveAdsPercent = function ($channelLabel, $ads, $tacos) {
                $norm = strtolower(preg_replace('/\s+/', '', (string) $channelLabel));
                // Match AMM formatter: Walmart / TopDawg prefer TACOS % when Ads% is empty.
                // Shopify/Shopify B2C use live AMM Shopify Ads% overlay below (not stale TACOS).
                if (in_array($norm, ['walmart', 'topdawg'], true)) {
                    if ($tacos !== null && $tacos !== '') {
                        return round((float) $tacos, 2);
                    }
                    if ($ads !== null && $ads !== '') {
                        return round((float) $ads, 2);
                    }
                    return 0.0;
                }
                if ($ads !== null && $ads !== '') {
                    return round((float) $ads, 2);
                }
                if ($tacos !== null && $tacos !== '') {
                    return round((float) $tacos, 2);
                }
                return 0.0;
            };

            $dailyMetrics = MarketplaceDailyMetric::selectRaw('channel, MAX(date) as max_date')
                ->groupBy('channel')
                ->get();

            foreach ($dailyMetrics as $row) {
                $metric = MarketplaceDailyMetric::where('channel', $row->channel)
                    ->where('date', $row->max_date)
                    ->first();

                if ($metric) {
                    $key = strtolower(trim($metric->channel));
                    $channelAdsData[$key] = $resolveAdsPercent(
                        $metric->channel,
                        $metric->ads_percentage,
                        $metric->tacos_percentage
                    );
                }
            }

            foreach (ChannelMasterCalculatedData::select('channel', 'ads_percentage', 'tacos_percentage')->get() as $channel) {
                $key = strtolower(trim($channel->channel));
                $channelAdsData[$key] = $resolveAdsPercent(
                    $channel->channel,
                    $channel->ads_percentage,
                    $channel->tacos_percentage
                );
            }

            // Shopify Ads% on /all-marketplace-master is live (Spend ÷ Sales), overlaid on the
            // "Shopify" channel — not marketplace_daily_metrics "Shopify B2C" TACOS (~7.5%).
            // Master Analytics SB2C must use that same AMM Shopify Ads%.
            try {
                $shopifySnap = app(ChannelMasterController::class)->getShopifyDirectL30Snapshot();
                $shopifyAdsPct = round((float) ($shopifySnap['tcos_pct'] ?? 0), 2);
                if ($shopifyAdsPct > 0) {
                    $channelAdsData['shopify'] = $shopifyAdsPct;
                    $channelAdsData['shopify b2c'] = $shopifyAdsPct;
                    $channelAdsData['shopifyb2c'] = $shopifyAdsPct;
                }
            } catch (\Throwable $e) {
                Log::warning('Master Analytics: Shopify live Ads% overlay failed: ' . $e->getMessage());
            }

            // Helper: Ads% for a breakdown marketplace (maps to AMM / daily-metrics channel names)
            $getChannelAdsPercent = function ($channelName) use ($channelAdsData) {
                $channelMap = [
                    'amazon' => 'amazon',
                    'fba' => 'amazon',
                    'ebay' => 'ebay',
                    'ebay1' => 'ebay',
                    'ebaytwo' => 'ebay 2',
                    'ebay2' => 'ebay 2',
                    'ebaythree' => 'ebay 3',
                    'ebay3' => 'ebay 3',
                    'doba' => 'doba',
                    'tiktok' => 'tiktok',
                    'tiktok2' => 'tiktok 2',
                    // SB2C ↔ AMM "Shopify" Ads% (live overlay above)
                    'sb2c' => 'shopify',
                    'shopifyb2c' => 'shopify',
                    'shopify' => 'shopify',
                    'sb2b' => 'shopify b2b',
                    'shopifyb2b' => 'shopify b2b',
                    'macy' => 'macys',
                    'macys' => 'macys',
                    'reverb' => 'reverb',
                    'temu' => 'temu',
                    'temu2' => 'temu 2',
                    'bestbuy' => 'best buy usa',
                    'shein' => 'shein',
                    'faire' => 'faire',
                    'aliexpress' => 'aliexpress',
                    'purchasingpower' => 'purchasing power',
                    'ppower' => 'purchasing power',
                    'purchase' => 'purchasing power',
                    'topdawg' => 'topdawg',
                    'walmart' => 'walmart',
                ];

                $mappedName = $channelMap[strtolower(trim($channelName))] ?? strtolower(trim($channelName));
                // Prefer AMM Shopify key; fall back to shopify b2c if overlay missing
                if ($mappedName === 'shopify') {
                    return $channelAdsData['shopify']
                        ?? $channelAdsData['shopify b2c']
                        ?? $channelAdsData['shopifyb2c']
                        ?? 0;
                }
                return $channelAdsData[$mappedName] ?? 0;
            };

            // Backward-compatible alias used by a few NPFT calculations below
            $getChannelTACOS = $getChannelAdsPercent;

            // Helper to get buyer_link and seller_link from any marketplace listing_statuses table (same structure: sku, value JSON)
            $getListingLinks = function($modelClass, $sku) {
                if (!$sku || $sku === 'Not Listed') {
                    return [null, null];
                }
                $row = $modelClass::where('sku', $sku)->first();
                $val = $row && is_array($row->value) ? $row->value : [];
                return [$val['buyer_link'] ?? null, $val['seller_link'] ?? null];
            };

            // First, get the full SKU from ProductMaster (in case shortened SKU is passed)
            $productMaster = $this->resolveProductMasterBySku((string) $sku);
            
            // Use the full SKU from ProductMaster if found
            $fullSku = $productMaster ? $productMaster->sku : $sku;
            
            if ($fullSku !== $sku) {
                Log::info('Found full SKU in ProductMaster: ' . $fullSku . ' (from: ' . $sku . ')');
            }

            // Per-SKU LMP resolvers only (never load full competitor tables — OOM on 128MB)
            $lmpPriceCache = [];
            $cacheLmp = function (string $channel, string $key, $resolver) use (&$lmpPriceCache) {
                $ck = $channel . '|' . $key;
                if (array_key_exists($ck, $lmpPriceCache)) {
                    return $lmpPriceCache[$ck];
                }
                try {
                    $lmpPriceCache[$ck] = $resolver();
                } catch (\Throwable $e) {
                    $lmpPriceCache[$ck] = null;
                }
                return $lmpPriceCache[$ck];
            };

            $resolveAmazonLmpPrice = function (?string $lookupSku = null) use ($cacheLmp) {
                $key = AmazonSkuCompetitor::normalizeSkuKey($lookupSku);
                if ($key === '') {
                    return null;
                }
                return $cacheLmp('amazon', $key, function () use ($lookupSku) {
                    $lmp = AmazonSkuCompetitor::getLowestPriceForSku($lookupSku, 'amazon');
                    // Landed LMP = price + paid delivery (FREE does not add)
                    return $lmp ? AmazonSkuCompetitor::landedPrice($lmp) : null;
                });
            };
            $resolveEbayLmpPrice = function (?string $lookupSku = null) use ($cacheLmp) {
                $key = EbaySkuCompetitor::normalizeSkuKey($lookupSku);
                if ($key === '') {
                    return null;
                }
                return $cacheLmp('ebay', $key, function () use ($lookupSku) {
                    $lmp = EbaySkuCompetitor::getLowestPriceForSku($lookupSku, 'ebay');
                    if (!$lmp) {
                        return null;
                    }
                    $total = floatval($lmp->total_price ?? 0);
                    if ($total <= 0) {
                        $total = floatval($lmp->price ?? 0) + floatval($lmp->shipping_cost ?? 0);
                    }
                    return $total > 0 ? round($total, 2) : null;
                });
            };
            $resolveGoogleLmpPrice = function (?string $lookupSku = null) use ($cacheLmp) {
                $key = strtoupper(preg_replace('/\s+/', ' ', trim((string) ($lookupSku ?? ''))));
                if ($key === '') {
                    return null;
                }
                return $cacheLmp('google', $key, function () use ($lookupSku) {
                    $comps = GoogleSkuCompetitor::getCompetitorsForSku($lookupSku, 'google');
                    $active = $comps->filter(fn ($c) => empty($c->ignored));
                    $lmp = $active->isNotEmpty() ? $active->sortBy(fn ($c) => floatval($c->price ?? 0))->first() : null;
                    if ($lmp && isset($lmp->price) && is_numeric($lmp->price) && floatval($lmp->price) > 0) {
                        return round(floatval($lmp->price), 2);
                    }
                    return null;
                });
            };
            $resolveBestbuyLmpPrice = function (?string $lookupSku = null) use ($cacheLmp) {
                $key = BestbuySkuCompetitor::normalizeSkuKey($lookupSku);
                if ($key === '') {
                    return null;
                }
                return $cacheLmp('bestbuy', $key, function () use ($lookupSku) {
                    if (!Schema::hasTable('bestbuy_sku_competitors')) {
                        return null;
                    }
                    $lmp = BestbuySkuCompetitor::getLowestPriceForSku($lookupSku, 'bestbuy');
                    if (!$lmp) {
                        return null;
                    }
                    $total = floatval($lmp->total_price ?? 0);
                    if ($total <= 0) {
                        $total = floatval($lmp->price ?? 0) + floatval($lmp->shipping_cost ?? 0);
                    }
                    return $total > 0 ? round($total, 2) : null;
                });
            };
            $resolveMacyLmpPrice = function (?string $lookupSku = null) use ($cacheLmp) {
                $key = MacySkuCompetitor::normalizeSkuKey($lookupSku);
                if ($key === '') {
                    return null;
                }
                return $cacheLmp('macy', $key, function () use ($lookupSku) {
                    if (!Schema::hasTable('macy_sku_competitors')) {
                        return null;
                    }
                    $lmp = MacySkuCompetitor::getLowestPriceForSku($lookupSku, 'macy');
                    if (!$lmp) {
                        return null;
                    }
                    $total = floatval($lmp->total_price ?? 0);
                    if ($total <= 0) {
                        $total = floatval($lmp->price ?? 0) + floatval($lmp->shipping_cost ?? 0);
                    }
                    return $total > 0 ? round($total, 2) : null;
                });
            };
            $resolveReverbLmpPrice = function (?string $lookupSku = null) use ($cacheLmp) {
                $key = ReverbSkuCompetitor::normalizeSkuKey($lookupSku);
                if ($key === '') {
                    return null;
                }
                return $cacheLmp('reverb', $key, function () use ($lookupSku) {
                    if (!Schema::hasTable('reverb_sku_competitors')) {
                        return null;
                    }
                    $lmp = ReverbSkuCompetitor::getLowestPriceForSku($lookupSku, 'reverb');
                    if (!$lmp) {
                        return null;
                    }
                    $total = floatval($lmp->total_price ?? 0);
                    if ($total <= 0) {
                        $total = floatval($lmp->price ?? 0) + floatval($lmp->shipping_cost ?? 0);
                    }
                    return $total > 0 ? round($total, 2) : null;
                });
            };

            // Temu LMP: only load rows for this SKU's LMP group (never TemuLmp::all())
            $temuLmpByNormalizedSku = [];
            $temuLmpSkuGroupService = null;
            try {
                if (Schema::hasTable('temu_lmp')) {
                    $temuLmpSkuGroupService = app(LmpSkuGroupService::class);
                    $temuLmpSkuGroupService->prepareForSkus([$fullSku, $sku]);
                    $temuMemberSkus = [$fullSku, $sku];
                    try {
                        $group = $temuLmpSkuGroupService->groupContaining($fullSku);
                        if (!empty($group)) {
                            $temuMemberSkus = array_merge($temuMemberSkus, $group);
                        }
                    } catch (\Throwable $e) {
                        // keep seed SKUs
                    }
                    $temuMemberSkus = array_values(array_unique(array_filter(array_map(
                        fn ($s) => trim((string) $s),
                        $temuMemberSkus
                    ))));
                    if ($temuMemberSkus !== []) {
                        // Exact SKU match first
                        foreach (TemuLmp::whereIn('sku', $temuMemberSkus)->get() as $temuLmpRow) {
                            $temuLmpByNormalizedSku[self::normalizeTemuSkuForCvr((string) ($temuLmpRow->sku ?? ''))] = $temuLmpRow;
                        }
                        // Normalized fallback only for missing members (bounded OR, not full table)
                        $missingNorms = [];
                        foreach ($temuMemberSkus as $memberSku) {
                            $n = self::normalizeTemuSkuForCvr($memberSku);
                            if ($n !== '' && !isset($temuLmpByNormalizedSku[$n])) {
                                $missingNorms[$n] = true;
                            }
                        }
                        if ($missingNorms !== []) {
                            $q = TemuLmp::query();
                            $q->where(function ($qq) use ($missingNorms) {
                                foreach (array_keys($missingNorms) as $n) {
                                    $qq->orWhereRaw(
                                        'UPPER(REPLACE(REPLACE(REPLACE(REPLACE(TRIM(sku), CHAR(10), " "), CHAR(13), " "), CHAR(9), " "), "  ", " ")) = ?',
                                        [$n]
                                    );
                                }
                            });
                            foreach ($q->limit(50)->get() as $temuLmpRow) {
                                $temuLmpByNormalizedSku[self::normalizeTemuSkuForCvr((string) ($temuLmpRow->sku ?? ''))] = $temuLmpRow;
                            }
                        }
                    }
                }
            } catch (\Exception $e) {
                Log::warning('Could not fetch Temu LMP in breakdown: ' . $e->getMessage());
            }

            $resolveTemuLmpPrice = function (?string $lookupSku = null) use ($temuLmpByNormalizedSku, $temuLmpSkuGroupService) {
                $resolved = $this->resolveTemuLmpForSku(
                    (string) ($lookupSku ?? ''),
                    $temuLmpByNormalizedSku,
                    $temuLmpSkuGroupService
                );
                // Direct Temu LMP (raw competitor price — no Recovery calculation)
                return $resolved['price'];
            };

            // AliExpress LMP from aliexpress_lmp_data_sheet (/aliexpress-lmp)
            $resolveAliexpressLmpPrice = function (?string $lookupSku = null) use ($fullSku, $cacheLmp) {
                $skuVal = trim((string) ($lookupSku ?: $fullSku));
                if ($skuVal === '' || ! Schema::hasTable('aliexpress_lmp_data_sheet')) {
                    return null;
                }

                return $cacheLmp('aliexpress', $skuVal, function () use ($skuVal) {
                    $normalize = static function ($s) {
                        $s = strtoupper(trim((string) $s));
                        $s = preg_replace('/(\d+)\s*(PCS?|PIECES?)$/i', '$1PC', $s);
                        $s = preg_replace('/\s+/', ' ', $s);

                        return $s;
                    };
                    $target = $normalize($skuVal);
                    $row = \App\Models\AliexpressLmpDataSheet::where('sku', $skuVal)->first()
                        ?? \App\Models\AliexpressLmpDataSheet::query()
                            ->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($skuVal)])
                            ->first();
                    if (! $row) {
                        $row = \App\Models\AliexpressLmpDataSheet::query()
                            ->whereRaw(
                                'UPPER(REPLACE(REPLACE(REPLACE(TRIM(sku), CHAR(10), " "), CHAR(13), " "), CHAR(9), " ")) LIKE ?',
                                ['%'.str_replace(' ', '%', $target).'%']
                            )
                            ->limit(20)
                            ->get()
                            ->first(fn ($r) => $normalize((string) $r->sku) === $target);
                    }
                    if (! $row) {
                        return null;
                    }
                    $entries = is_array($row->lmp_entries) ? $row->lmp_entries : null;
                    $prices = [];
                    if (is_array($entries)) {
                        // Explicit [] means cleared — do not fall back to legacy columns
                        // Landed LMP = price + ship (same as Del / P+S in LMP drawer)
                        foreach ($entries as $e) {
                            if (! is_array($e) || ! empty($e['ignored'])) {
                                continue;
                            }
                            $p = isset($e['price']) && is_numeric($e['price']) ? (float) $e['price'] : 0;
                            if ($p > 0) {
                                $shipRaw = $e['ship'] ?? $e['delivery'] ?? 0;
                                $ship = is_numeric($shipRaw) ? max(0, (float) $shipRaw) : 0;
                                $prices[] = $p + $ship;
                            }
                        }
                    } else {
                        if ($row->lmp !== null && (float) $row->lmp > 0) {
                            $prices[] = (float) $row->lmp;
                        }
                        if ($row->lmp_2 !== null && (float) $row->lmp_2 > 0) {
                            $prices[] = (float) $row->lmp_2;
                        }
                    }

                    return count($prices) > 0 ? round(min($prices), 2) : null;
                });
            };

            // TikTok LMP: query only linked SKUs (not full tiktok_sku_competitors table)
            $tiktokLmpSkuGroupService = null;
            try {
                $tiktokLmpSkuGroupService = app(LmpSkuGroupService::class);
                $tiktokLmpSkuGroupService->prepareForSkus([$fullSku, $sku]);
            } catch (\Exception $e) {
                Log::warning('Could not init TikTok LMP groups in breakdown: ' . $e->getMessage());
            }
            $resolveTiktokLmpPrice = function (?string $lookupSku = null) use ($tiktokLmpSkuGroupService, $cacheLmp) {
                $skuVal = trim((string) ($lookupSku ?? ''));
                if ($skuVal === '') {
                    return null;
                }
                $cacheKey = TiktokSkuCompetitor::normalizeSkuKey($skuVal);
                return $cacheLmp('tiktok', $cacheKey, function () use ($skuVal, $tiktokLmpSkuGroupService) {
                    $members = [$skuVal];
                    if ($tiktokLmpSkuGroupService) {
                        try {
                            $group = $tiktokLmpSkuGroupService->groupContaining($skuVal);
                            if (!empty($group)) {
                                $members = $group;
                            }
                        } catch (\Throwable $e) {
                            // keep single-SKU fallback
                        }
                    }
                    $merged = collect();
                    foreach ($members as $linkedSku) {
                        $found = TiktokSkuCompetitor::getCompetitorsForSku((string) $linkedSku, 'tiktok');
                        if ($found->isNotEmpty()) {
                            $merged = $merged->merge($found);
                        }
                    }
                    if ($merged->isEmpty()) {
                        return null;
                    }
                    $merged = TiktokSkuCompetitor::dedupeByProductId($merged);
                    $lowest = TiktokSkuCompetitor::lowestFromCollection($merged);
                    if (!$lowest || !is_numeric($lowest->price ?? null)) {
                        return null;
                    }
                    $landed = floatval($lowest->price) + floatval($lowest->shipping_cost ?? 0);
                    return $landed > 0 ? round($landed, 2) : null;
                });
            };

            // Get LP and Ship from ProductMaster for profit calculations
            $values = $productMaster ? ($productMaster->Values ?: []) : [];
            $lp = 0;
            $ship = 0; // normal ship — TikTok uses same as Amazon
            $temuShip = ProductMasterTemuShip::forPricing(is_array($values) ? $values : [], $productMaster);
            $shipBb = ProductMasterShipBb::forPricing(is_array($values) ? $values : [], $productMaster);
            $actWt = 0;
            
            if ($values) {
                foreach ($values as $k => $v) {
                    if (strtolower($k) === "lp") $lp = floatval($v);
                    if (strtolower($k) === "ship") $ship = floatval($v);
                    if (strtolower($k) === "wt_act") $actWt = floatval($v);
                }
            }
            // Same fallback as the tabulators: product_master lp / ship columns when Values has none
            if ($productMaster && $lp == 0 && isset($productMaster->lp)) {
                $lp = floatval($productMaster->lp);
            }
            if ($productMaster && $ship == 0 && !(is_array($values) && isset($values['ship'])) && isset($productMaster->ship)) {
                $ship = floatval($productMaster->ship);
            }

            // Fetch views data from views_pull_data for marketplaces that use it
            $viewsPullData = ViewsPullData::where('sku', $fullSku)->first();

            // Amazon price / views — same datasheet match as /amazon-tabulator-view
            $amazonData = AmazonDatasheet::pickBestForProductSku(
                (string) $fullSku,
                AmazonDatasheet::groupedByNormalizedSku()->get(AmazonDatasheet::normalizeSkuForLookup((string) $fullSku))
            );

            // GPFT% = ((price × 0.80 − ship − lp) / price) × 100 — same as /amazon-tabulator-view
            $amazonPrice = $amazonData ? ($amazonData->price ?? 0) : 0;
            $amazonL30 = 0;
            try {
                [$amazonL30Start, $amazonL30End] = AmazonOrder::dailySalesL30Window(
                    \App\Http\Controllers\Sales\AmazonSalesController::DAILY_SALES_WINDOW_DAYS
                );
                $amazonL30 = AmazonOrder::unitsSoldForProductSku(
                    (string) $fullSku,
                    AmazonOrder::unitsSoldBySkuForWindow($amazonL30Start, $amazonL30End),
                    $amazonData ? ($amazonData->sku ?? null) : null
                );
            } catch (\Throwable $e) {
                Log::warning('CVR breakdown Amazon L30 failed for '.$fullSku.': '.$e->getMessage());
            }
            $amazonPrice = (float) $amazonPrice;

            // Price: Amazon.com listing price (Buy Box) when available — same as /amazon-tabulator-view
            if ($amazonData && Schema::hasTable('amazon_buybox_data')) {
                try {
                    $siteKeys = [];
                    $siteClean = strtoupper(str_replace("\xC2\xA0", ' ', trim((string) $fullSku)));
                    foreach ([strtoupper((string) $fullSku), $siteClean, str_replace(' ', '', $siteClean), AmazonDatasheet::normalizeSkuForLookup((string) $fullSku)] as $k) {
                        if ($k !== '') {
                            $siteKeys[$k] = true;
                        }
                    }
                    $sitePrice = null;
                    foreach (\App\Models\AmazonBuyboxData::applyFreshSitePrice(DB::table('amazon_buybox_data'))->get(['sku', 'our_listing_price']) as $bb) {
                        $bbSku = strtoupper(trim(str_replace("\xC2\xA0", ' ', (string) $bb->sku)));
                        $bbCompact = AmazonDatasheet::normalizeSkuForLookup($bbSku);
                        if (isset($siteKeys[$bbSku]) || ($bbCompact !== '' && isset($siteKeys[$bbCompact]))) {
                            $sitePrice = round((float) $bb->our_listing_price, 2);
                            break;
                        }
                    }
                    if ($sitePrice !== null && $sitePrice > 0) {
                        $amazonPrice = $sitePrice;
                    }
                } catch (\Throwable $e) {
                    Log::warning('CVR breakdown Amazon site price failed for '.$fullSku.': '.$e->getMessage());
                }
            }

            // Get Amazon suggested data from amazon_data_view
            $amazonDataView = AmazonDataView::where('sku', $fullSku)->first();
            $amazonSuggested = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            $amazonStandardPrice = null;
            $amazonPushedBy = null;
            $amazonPushedAt = null;
            if ($amazonDataView) {
                $val = is_array($amazonDataView->value) ? $amazonDataView->value : 
                       (is_string($amazonDataView->value) ? json_decode($amazonDataView->value, true) : []);
                if (is_array($val)) {
                    $amazonSuggested = [
                        'sprice' => $val['SPRICE'] ?? 0,
                        'sgpft' => $val['SGPFT'] ?? 0,
                        'sroi' => $val['SROI'] ?? 0,
                        'spft' => $val['SPFT'] ?? 0,
                    ];
                    // STANDARD_PRICE — same as /amazon-tabulator-view SP column
                    $stdRaw = $val['STANDARD_PRICE'] ?? null;
                    if (is_numeric($stdRaw) && (float) $stdRaw > 0) {
                        $amazonStandardPrice = round((float) $stdRaw, 2);
                    }
                    // Get pushed by information
                    $amazonPushedBy = $val['SPRICE_PUSHED_BY'] ?? null;
                    $amazonPushedAt = $val['SPRICE_PUSHED_AT'] ?? null;
                    // Format pushed at timestamp
                    if ($amazonPushedAt) {
                        try {
                            $amazonPushedAt = Carbon::parse($amazonPushedAt)->format('jM');
                        } catch (\Exception $e) {
                            $amazonPushedAt = null;
                        }
                    }

                    // Live pulled price / pushed Sale price — same as /amazon-tabulator-view
                    $pushedSale = \App\Services\AmazonPushedPricePullService::pushedSaleFromValue($val);
                    $pulledLive = isset($val['PRICE_PULLED_VALUE']) && is_numeric($val['PRICE_PULLED_VALUE'])
                        ? round((float) $val['PRICE_PULLED_VALUE'], 2) : 0.0;
                    $pullStatus = strtolower((string) ($val['PRICE_PULL_STATUS'] ?? ''));
                    $pushSt = strtolower((string) ($val['PUSH_PRC_STATUS'] ?? $val['SPRICE_STATUS'] ?? ''));
                    if ($pulledLive > 0 && $pullStatus === 'pulled') {
                        $amazonPrice = $pulledLive;
                    } elseif ($pushedSale !== null && $pushedSale > 0 && in_array($pushSt, ['pushed', 'applied'], true)) {
                        $amazonPrice = \App\Services\AmazonPushedPricePullService::tabulatorPriceAfterPush(
                            $amazonPrice > 0 ? $amazonPrice : null,
                            $pushedSale
                        );
                    }
                }
            }

            // GPFT% = ((price × 0.80 − ship − lp) / price) × 100; Ads% = Amazon channel Ads%; NPFT% = GPFT% − Ads%
            $amazonGPFT = $amazonPrice > 0 ? round((($amazonPrice * 0.80 - $ship - $lp) / $amazonPrice) * 100, 2) : 0;
            $amazonAD = (float) (ChannelMasterCalculatedData::where('channel', 'Amazon')->value('ads_percentage')
                ?? ChannelMasterCalculatedData::where('channel', 'like', 'Amazon%')->value('ads_percentage')
                ?? 0);
            $amazonNPFT = round($amazonGPFT - $amazonAD, 2);

            // SP from Sku Link LMP siblings when this SKU has none (same as /amazon-standard-price)
            if ($amazonStandardPrice === null) {
                $amazonStandardPrice = $this->resolveAmazonStandardPriceFromSkuLinkGroup($fullSku);
            }
            
            [$amazonBuyerLink, $amazonSellerLink] = $getListingLinks(AmazonListingStatus::class, $fullSku);
            
            $breakdownData[] = [
                'marketplace' => 'Amazon',
                'sku' => $amazonData ? $fullSku : 'Not Listed',
                'price' => $amazonPrice,
                'views' => $amazonData ? intval($amazonData->sessions_l30 ?? 0) : null,
                'l30' => $amazonL30,
                'gpft' => $amazonGPFT,
                'ad' => $amazonAD,
                'npft' => $amazonNPFT,
                'is_listed' => $amazonData ? true : false,
                'sprice' => $amazonSuggested['sprice'],
                'sgpft' => $amazonSuggested['sgpft'],
                'sroi' => $amazonSuggested['sroi'],
                'spft' => $amazonSuggested['spft'],
                'standard_price' => $amazonStandardPrice,
                'lp' => $lp,
                'ship' => $ship,
                'margin' => 0.80,
                'pushed_by' => $amazonPushedBy,
                'pushed_at' => $amazonPushedAt,
                'buyer_link' => $amazonBuyerLink,
                'seller_link' => $amazonSellerLink,
            ];

            // Get parent SKU for eBay 3 campaigns
            $parentSku = $productMaster->parent ?? $fullSku;
            
            // Fetch eBay campaigns
            $ebay12Campaigns = EbayPriorityReport::where('report_range', 'L30')
                ->whereIn('channels', ['ebay1', 'ebay2'])
                ->where('campaign_name', 'LIKE', '%' . $fullSku . '%')
                ->get();
            $ebay3Campaigns = Ebay3PriorityReport::where('report_range', 'L30')
                ->where(function($q) use ($parentSku) {
                    $q->where('campaign_name', 'LIKE', '%' . $parentSku . '%')
                      ->orWhere('campaign_name', 'LIKE', '%PARENT ' . $parentSku . '%');
                })->get();
            
            // eBay 1 — channel Ads% on every row (same as /ebay-tabulator-view AD% / PFT%)
            $ebayData = EbayMetric::where('sku', $fullSku)->first();
            $ebay1Margin = MarketplacePercentage::takeHomeDecimal('Ebay');
            $ebay1Price = $ebayData->ebay_price ?? 0;
            // E L30 prefers live ebay_orders (period l30, cancelled/refunded excluded) — same as /ebay-tabulator-view
            $ebay1L30 = (int) ($ebayData->ebay_l30 ?? 0);
            $ebay1OrderQty = $this->ebay1L30OrderQtyForSku($fullSku, $ebayData ? (string) ($ebayData->item_id ?? '') : '');
            if ($ebay1OrderQty['sku'] > 0) {
                $ebay1L30 = $ebay1OrderQty['sku'];
            } elseif ($ebay1OrderQty['item'] > 0) {
                $ebay1L30 = $ebay1OrderQty['item'];
            }
            $ebay1GPFT = $ebay1Price > 0 ? round((($ebay1Price * $ebay1Margin - $ship - $lp) / $ebay1Price) * 100, 2) : 0;
            $ebay1AD = (float) app(\App\Http\Controllers\MarketPlace\EbayController::class)->tabulatorChannelAdsPercent();
            $ebay1NPFT = round($ebay1GPFT - $ebay1AD, 2);
            
            $ebayDataView = EbayDataView::where('sku', $fullSku)->first();
            $ebay1Suggested = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            $ebay1PushedBy = null;
            $ebay1PushedAt = null;
            if ($ebayDataView) {
                $val = is_array($ebayDataView->value) ? $ebayDataView->value : json_decode($ebayDataView->value, true);
                if (is_array($val)) {
                    $ebay1Sgpft = floatval($val['SGPFT'] ?? 0);
                    $ebay1Sprice = floatval($val['SPRICE'] ?? 0);
                    $ebay1Suggested = [
                        'sprice' => $ebay1Sprice,
                        'sgpft' => $ebay1Sgpft,
                        'sroi' => floatval($val['SROI'] ?? 0),
                        // SPFT = SGPFT − Ads% (same as /ebay-tabulator-view)
                        'spft' => ($ebay1Sprice > 0 || $ebay1Sgpft != 0)
                            ? round($ebay1Sgpft - $ebay1AD, 2)
                            : floatval($val['SPFT'] ?? 0),
                    ];
                    $ebay1PushedBy = $val['SPRICE_PUSHED_BY'] ?? null;
                    $ebay1PushedAt = $val['SPRICE_PUSHED_AT'] ?? null;
                    if ($ebay1PushedAt) {
                        try {
                            $ebay1PushedAt = Carbon::parse($ebay1PushedAt)->format('jM');
                        } catch (\Exception $e) {
                            $ebay1PushedAt = null;
                        }
                    }
                }
            }
            
            $breakdownData[] = [
                'marketplace' => 'Ebay1',
                'sku' => $ebayData ? $fullSku : 'Not Listed',
                'price' => $ebay1Price,
                'views' => $ebayData ? intval($ebayData->views ?? 0) : null,
                'l30' => $ebay1L30,
                'gpft' => $ebay1GPFT,
                'ad' => $ebay1AD,
                'tacos_ch' => $ebay1AD,
                'npft' => $ebay1NPFT,
                'is_listed' => $ebayData ? true : false,
                'sprice' => $ebay1Suggested['sprice'],
                'sgpft' => $ebay1Suggested['sgpft'],
                'sroi' => $ebay1Suggested['sroi'],
                'spft' => $ebay1Suggested['spft'],
                'lp' => $lp,
                'ship' => $ship,
                'margin' => $ebay1Margin,
                'pushed_by' => $ebay1PushedBy,
                'pushed_at' => $ebay1PushedAt,
                'buyer_link' => ($ebay1Links = $getListingLinks(EbayListingStatus::class, $fullSku))[0],
                'seller_link' => $ebay1Links[1],
            ];

            // Fetch eBay 2 data from Ebay2Metric model (using full SKU)
            // Check exact match first
            $ebay2Data = Ebay2Metric::where('sku', $fullSku)->first();
            
            // Same exact-SKU match as /ebay2-tabulator-view (no OPEN BOX / USED LIKE fallback)
            if (!$ebay2Data) {
                $ebay2Data = Ebay2Metric::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim((string) $fullSku))])->first();
            }
            
            $ebay2Margin = MarketplacePercentage::takeHomeDecimal('EbayTwo');
            $ebay2Price = $ebay2Data->ebay_price ?? 0;
            $ebay2L30 = $ebay2Data->ebay_l30 ?? 0;
            // Same normal ship as eBay 1 (Values['ship'], not ebay2_ship)
            $ebay2GPFT = $ebay2Price > 0
                ? round((($ebay2Price * $ebay2Margin - $lp - $ship) / $ebay2Price) * 100, 2)
                : 0;
            $ebay2AD = (float) app(\App\Http\Controllers\MarketPlace\EbayTwoController::class)->tabulatorChannelAdsPercent();
            $ebay2NPFT = round($ebay2GPFT - $ebay2AD, 2);
            
            // A saved SPRICE is read even when the SKU has no eBay 2 listing row (it was saved from the Channels modal)
            $ebay2DataView = $ebay2Data ? EbayTwoDataView::where('sku', $ebay2Data->sku)->first() : null;
            if (!$ebay2DataView) {
                $ebay2DataView = EbayTwoDataView::where('sku', $fullSku)->first()
                    ?? EbayTwoDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim((string) $fullSku))])->first();
            }
            $ebay2Suggested = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            if ($ebay2DataView) {
                $val = is_array($ebay2DataView->value) ? $ebay2DataView->value : json_decode($ebay2DataView->value, true);
                if (is_array($val)) {
                    $ebay2Sprice = floatval($val['SPRICE'] ?? 0);
                    $ebay2Sgpft = floatval($val['SGPFT'] ?? 0);
                    // Recalc SGPFT when SPRICE exists but SGPFT missing (pricing page does the same)
                    if ($ebay2Sprice > 0 && $ebay2Sgpft == 0) {
                        $ebay2Sgpft = round((($ebay2Sprice * $ebay2Margin - $lp - $ship) / $ebay2Sprice) * 100, 2);
                    }
                    $ebay2Suggested = [
                        'sprice' => $ebay2Sprice,
                        'sgpft' => $ebay2Sgpft,
                        'sroi' => floatval($val['SROI'] ?? 0),
                        // SPFT = SGPFT − Ads% (same as /ebay2-tabulator-view)
                        'spft' => $ebay2Sprice > 0 ? round($ebay2Sgpft - $ebay2AD, 2) : floatval($val['SPFT'] ?? 0),
                    ];
                }
            }
            
            $breakdownData[] = [
                'marketplace' => 'Ebay2',
                'sku' => $ebay2Data ? $ebay2Data->sku : 'Not Listed',
                'price' => $ebay2Price,
                'views' => $ebay2Data ? intval($ebay2Data->views ?? 0) : null,
                'l30' => $ebay2L30,
                'gpft' => $ebay2GPFT,
                'ad' => $ebay2AD,
                'tacos_ch' => $ebay2AD,
                'npft' => $ebay2NPFT,
                'is_listed' => ($ebay2Data || ($ebay2Suggested['sprice'] ?? 0) > 0) ? true : false,
                'sprice' => $ebay2Suggested['sprice'],
                'sgpft' => $ebay2Suggested['sgpft'],
                'sroi' => $ebay2Suggested['sroi'],
                'spft' => $ebay2Suggested['spft'],
                'lp' => $lp,
                'ship' => $ship,
                'margin' => $ebay2Margin,
                'act_wt' => $actWt,
                'pushed_by' => null,
                'pushed_at' => null,
                'buyer_link' => ($ebay2Links = $getListingLinks(EbayTwoListingStatus::class, $ebay2Data ? $ebay2Data->sku : null))[0],
                'seller_link' => $ebay2Links[1],
            ];

            $ebay3SkuNorm = strtoupper(trim((string) $fullSku));
            $ebay3Data = Ebay3Metric::where('sku', $fullSku)->first()
                ?? Ebay3Metric::whereRaw('UPPER(TRIM(sku)) = ?', [$ebay3SkuNorm])->first();
            $ebay3Margin = MarketplacePercentage::takeHomeDecimal('EbayThree');
            $ebay3Price = $ebay3Data->ebay_price ?? 0;
            $ebay3L30 = $ebay3Data->ebay_l30 ?? 0;
            $ebay3GPFT = $ebay3Price > 0
                ? round((($ebay3Price * $ebay3Margin - $ship - $lp) / $ebay3Price) * 100, 2)
                : 0;
            $ebay3Ctrl = app(ChannelMasterController::class);
            $ebay3AD = method_exists($ebay3Ctrl, 'getEbaythreeMasterAdsPercent')
                ? (float) $ebay3Ctrl->getEbaythreeMasterAdsPercent()
                : 0.0;
            $ebay3NPFT = round($ebay3GPFT - $ebay3AD, 2);
            $ebay3ListedSku = $ebay3Data ? (string) ($ebay3Data->sku ?: $fullSku) : null;

            $ebay3DataView = null;
            if ($ebay3ListedSku) {
                $ebay3DataView = EbayThreeDataView::where('sku', $ebay3ListedSku)->first()
                    ?? EbayThreeDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($ebay3ListedSku))])->first()
                    ?? EbayThreeDataView::where('sku', $fullSku)->first();
            }
            // A saved SPRICE is read even when the SKU has no eBay 3 listing row (it was saved from the Channels modal)
            if (!$ebay3DataView) {
                $ebay3DataView = EbayThreeDataView::where('sku', $fullSku)->first()
                    ?? EbayThreeDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim((string) $fullSku))])->first();
            }
            $ebay3Suggested = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            $ebay3PushedBy = null;
            $ebay3PushedAt = null;
            if ($ebay3DataView) {
                $val = is_array($ebay3DataView->value) ? $ebay3DataView->value : json_decode($ebay3DataView->value, true);
                if (is_array($val)) {
                    $ebay3Sprice = floatval($val['SPRICE'] ?? 0);
                    $ebay3Sgpft = floatval($val['SGPFT'] ?? 0);
                    // Recalc SGPFT when SPRICE exists but SGPFT missing (same as pricing page)
                    if ($ebay3Sprice > 0 && $ebay3Sgpft == 0) {
                        $ebay3Sgpft = round((($ebay3Sprice * $ebay3Margin - $lp - $ship) / $ebay3Sprice) * 100, 2);
                    }
                    $ebay3Suggested = [
                        'sprice' => $ebay3Sprice,
                        'sgpft' => $ebay3Sgpft,
                        'sroi' => floatval($val['SROI'] ?? 0),
                        // SPFT = SGPFT − Ads% (same as /ebay3-tabulator-view)
                        'spft' => $ebay3Sprice > 0 ? round($ebay3Sgpft - $ebay3AD, 2) : floatval($val['SPFT'] ?? 0),
                    ];
                    $ebay3PushedBy = $val['SPRICE_PUSHED_BY'] ?? null;
                    $ebay3PushedAt = $val['SPRICE_PUSHED_AT'] ?? null;
                    if ($ebay3PushedAt) {
                        try {
                            $ebay3PushedAt = Carbon::parse($ebay3PushedAt)->format('jM');
                        } catch (\Exception $e) {
                            $ebay3PushedAt = null;
                        }
                    }
                }
            }
            
            $breakdownData[] = [
                'marketplace' => 'Ebay3',
                'sku' => $ebay3ListedSku ?: 'Not Listed',
                'price' => $ebay3Price,
                'views' => $ebay3Data ? intval($ebay3Data->views ?? 0) : null,
                'l30' => $ebay3L30,
                'gpft' => $ebay3GPFT,
                'ad' => $ebay3AD,
                'tacos_ch' => $ebay3AD,
                'npft' => $ebay3NPFT,
                'is_listed' => ($ebay3Data || ($ebay3Suggested['sprice'] ?? 0) > 0) ? true : false,
                'sprice' => $ebay3Suggested['sprice'],
                'sgpft' => $ebay3Suggested['sgpft'],
                'sroi' => $ebay3Suggested['sroi'],
                'spft' => $ebay3Suggested['spft'],
                'lp' => $lp,
                'ship' => $ship,
                'margin' => $ebay3Margin,
                'pushed_by' => $ebay3PushedBy,
                'pushed_at' => $ebay3PushedAt,
                'buyer_link' => ($ebay3Links = $getListingLinks(EbayThreeListingStatus::class, $ebay3ListedSku ?: $fullSku))[0],
                'seller_link' => $ebay3Links[1],
            ];

            // Temu breakdown row is built later (API metrics + ads sheet) — same as /temu-decrease

            // Doba — same as /doba-tabulator (with-ship):
            // Price = anticipated_income; margin from MarketplacePercentage (default 95%);
            // GPFT = NPFT (Ads% = 0); ship included in formulas.
            $dobaSkuNorm = strtoupper(trim((string) $fullSku));
            $dobaMetric = DobaMetric::where('sku', $fullSku)->first()
                ?? DobaMetric::whereRaw('UPPER(TRIM(sku)) = ?', [$dobaSkuNorm])->first();

            $dobaMarketplace = MarketplacePercentage::where('marketplace', 'Doba')->first();
            $dobaPercentage = $dobaMarketplace ? ((float) $dobaMarketplace->percentage / 100) : 0.95;

            $dobaPrice = $dobaMetric ? floatval($dobaMetric->anticipated_income ?? 0) : 0;

            // Same as DobaController PFT_percentage / ROI_percentage (with-ship)
            $dobaGPFT = $dobaPrice > 0
                ? round((($dobaPrice * $dobaPercentage - $lp - $ship) / $dobaPrice) * 100, 2)
                : 0;
            $dobaNPFT = $dobaGPFT; // no ads — same as /doba-tabulator
            
            // L30 = doba_daily_data (same query as /doba-tabulator): L30 period, not cancelled,
            // pickup-with-prepaid-label orders excluded
            $dobaL30 = $dobaMetric ? intval($dobaMetric->quantity_l30 ?? 0) : 0;
            try {
                if (Schema::hasTable('doba_daily_data')) {
                    $dobaL30 = (int) DB::table('doba_daily_data')
                        ->whereRaw("LOWER(period) = 'l30'")
                        ->whereRaw('UPPER(TRIM(sku)) = ?', [$dobaSkuNorm])
                        ->whereRaw("UPPER(COALESCE(order_status, '')) NOT LIKE '%CANCEL%'")
                        ->whereRaw('LOWER(TRIM(COALESCE(order_type, ?))) <> ?', ['', 'pickup with a prepaid label'])
                        ->sum('quantity');
                }
            } catch (\Throwable $e) {
                Log::warning('CVR breakdown Doba L30 (doba_daily_data) failed: ' . $e->getMessage());
            }

            $hasDobaData = (bool) $dobaMetric && ($dobaPrice > 0 || $dobaL30 > 0);
            
            // SPRICE from doba_data_view (with-ship table — same as /doba-tabulator)
            $dobaDataView = DobaDataView::where('sku', $fullSku)->first()
                ?? DobaDataView::whereRaw('UPPER(TRIM(sku)) = ?', [$dobaSkuNorm])->first();
            $dobaSuggested = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            $dobaPushedBy = null;
            $dobaPushedAt = null;
            if ($dobaDataView) {
                $val = is_array($dobaDataView->value) ? $dobaDataView->value : json_decode($dobaDataView->value, true);
                if (is_array($val)) {
                    $dobaSprice = floatval($val['SPRICE'] ?? 0);
                    // Live SGPFT/SPFT from SPRICE (same formula as /doba-tabulator frontend)
                    $dobaSgpft = $dobaSprice > 0
                        ? round((($dobaSprice * $dobaPercentage - $lp - $ship) / $dobaSprice) * 100, 2)
                        : 0;
                    $dobaSuggested = [
                        'sprice' => $dobaSprice,
                        'sgpft' => $dobaSgpft,
                        // SPFT = SGPFT (no ads)
                        'spft' => $dobaSgpft,
                        'sroi' => ($lp > 0 && $dobaSprice > 0)
                            ? round((($dobaSprice * $dobaPercentage - $lp - $ship) / $lp) * 100, 2)
                            : floatval($val['SROI'] ?? 0),
                    ];
                    $dobaPushedBy = $val['SPRICE_PUSHED_BY'] ?? null;
                    $dobaPushedAt = $val['SPRICE_PUSHED_AT'] ?? null;
                    if ($dobaPushedAt) {
                        try {
                            $dobaPushedAt = Carbon::parse($dobaPushedAt)->format('jM');
                        } catch (\Exception $e) {
                            $dobaPushedAt = null;
                        }
                    }
                }
            }
            
            $breakdownData[] = [
                'marketplace' => 'Doba',
                'sku' => $hasDobaData ? $fullSku : 'Not Listed',
                'price' => $dobaPrice,
                'views' => $dobaMetric ? intval($dobaMetric->impressions ?? 0) : null,
                'l30' => $dobaL30,
                'gpft' => $dobaGPFT,
                'ad' => 0,
                'tacos_ch' => 0,
                'npft' => $dobaNPFT,
                // GROI/NROI = ROI_percentage from /doba-tabulator (no ads)
                'groi' => ($lp > 0 && $dobaPrice > 0)
                    ? round((($dobaPrice * $dobaPercentage - $lp - $ship) / $lp) * 100, 2)
                    : 0,
                'nroi' => ($lp > 0 && $dobaPrice > 0)
                    ? round((($dobaPrice * $dobaPercentage - $lp - $ship) / $lp) * 100, 2)
                    : 0,
                'is_listed' => $hasDobaData,
                'sprice' => $dobaSuggested['sprice'],
                'sgpft' => $dobaSuggested['sgpft'],
                'sroi' => $dobaSuggested['sroi'],
                'spft' => $dobaSuggested['spft'],
                'lp' => $lp,
                'ship' => $ship,
                'margin' => $dobaPercentage,
                'pushed_by' => $dobaPushedBy,
                'pushed_at' => $dobaPushedAt,
                'buyer_link' => ($dobaLinks = $getListingLinks(DobaListingStatus::class, $fullSku))[0],
                'seller_link' => $dobaLinks[1],
            ];

            // Doba Pre-Paid — same as /doba_withoutship: price = self-pick price, only
            // "pickup with a prepaid label" orders for L30, ship excluded from PFT/ROI, no ads.
            $dobaPpPrice = $dobaMetric ? floatval($dobaMetric->self_pick_price ?? 0) : 0;
            $dobaPpL30 = 0;
            try {
                if (Schema::hasTable('doba_daily_data')) {
                    $dobaPpL30 = (int) DB::table('doba_daily_data')
                        ->whereRaw("LOWER(period) = 'l30'")
                        ->whereRaw('UPPER(TRIM(sku)) = ?', [$dobaSkuNorm])
                        ->whereRaw("UPPER(COALESCE(order_status, '')) NOT LIKE '%CANCEL%'")
                        ->whereRaw('LOWER(TRIM(COALESCE(order_type, ?))) = ?', ['', 'pickup with a prepaid label'])
                        ->sum('quantity');
                }
            } catch (\Throwable $e) {
                Log::warning('CVR breakdown Doba Pre-Paid L30 failed: ' . $e->getMessage());
            }
            $dobaPpGPFT = $dobaPpPrice > 0 ? round((($dobaPpPrice * $dobaPercentage - $lp) / $dobaPpPrice) * 100, 2) : 0;
            $dobaPpROI = ($lp > 0 && $dobaPpPrice > 0) ? round((($dobaPpPrice * $dobaPercentage - $lp) / $lp) * 100, 2) : 0;
            $dobaPpSprice = 0.0;
            try {
                $dobaPpView = \App\Models\DobaWithoutShipDataView::where('sku', $fullSku)->first()
                    ?? \App\Models\DobaWithoutShipDataView::whereRaw('UPPER(TRIM(sku)) = ?', [$dobaSkuNorm])->first();
                if ($dobaPpView) {
                    $ppVal = is_array($dobaPpView->value) ? $dobaPpView->value : json_decode($dobaPpView->value, true);
                    $dobaPpSprice = is_array($ppVal) ? floatval($ppVal['SPRICE'] ?? 0) : 0.0;
                }
            } catch (\Throwable $e) {
                // leave 0
            }
            $dobaPpSgpft = $dobaPpSprice > 0 ? round((($dobaPpSprice * $dobaPercentage - $lp) / $dobaPpSprice) * 100, 2) : 0;
            $hasDobaPpData = (bool) $dobaMetric && ($dobaPpPrice > 0 || $dobaPpL30 > 0);
            $breakdownData[] = [
                'marketplace' => 'Doba Pre-Paid',
                'sku' => $hasDobaPpData ? $fullSku : 'Not Listed',
                'price' => $dobaPpPrice,
                'views' => null,
                'l30' => $dobaPpL30,
                'gpft' => $dobaPpGPFT,
                'ad' => 0,
                'tacos_ch' => 0,
                'npft' => $dobaPpGPFT,
                'groi' => $dobaPpROI,
                'nroi' => $dobaPpROI,
                'is_listed' => $hasDobaPpData,
                'sprice' => $dobaPpSprice,
                'sgpft' => $dobaPpSgpft,
                'sroi' => ($lp > 0 && $dobaPpSprice > 0) ? round((($dobaPpSprice * $dobaPercentage - $lp) / $lp) * 100, 2) : 0,
                'spft' => $dobaPpSgpft,
                'lp' => $lp,
                'ship' => 0,
                'margin' => $dobaPercentage,
                'pushed_by' => null,
                'pushed_at' => null,
                'buyer_link' => $dobaLinks[0],
                'seller_link' => $dobaLinks[1],
            ];

            // Fetch TikTok data — same sources/formulas as /tiktok-pricing (TikTokPricingController)
            $skuNormTt = strtoupper(str_replace("\u{00a0}", ' ', trim((string) $fullSku)));
            // Row pick + Ship exactly like /tiktok-pricing (NBSP-safe SKU, live listing first, Shipping Master Ship)
            $tiktokData = $this->pickTiktokListingForSku(TikTokProduct::class, $skuNormTt);
            $ttShip = \App\Support\ProductMasterShip::forPricing(is_array($values) ? $values : [], $productMaster);

            // Margin: marketplace_percentages.marketplace = TiktokShop only
            $tiktokMarketplace = MarketplacePercentage::where('marketplace', 'TiktokShop')->first();
            $tiktokPercentage = $tiktokMarketplace ? ((float) $tiktokMarketplace->percentage / 100) : 0;

            // L30 from tiktok_orders — last 30 California calendar days
            $soldMap = \App\Models\TiktokOrder::soldQtyL30([strtoupper($fullSku)], 30);
            $tiktokL30 = (int) ($soldMap[strtoupper($fullSku)] ?? 0);

            $ttPrice = $tiktokData ? floatval($tiktokData->price ?? 0) : 0;

            // T views = (video_views || views) + ads_views + affl_views; shop data view may override components
            $ttVideoViews = 0;
            if ($tiktokData) {
                $ttVideoViews = (int) ($tiktokData->video_views ?? 0);
                if ($ttVideoViews <= 0) {
                    $ttVideoViews = (int) ($tiktokData->views ?? 0);
                }
            }
            $ttAdsViews = $tiktokData ? intval($tiktokData->ads_views ?? 0) : 0;
            $ttAfflViews = $tiktokData ? intval($tiktokData->affl_views ?? 0) : 0;

            // SPRICE from tiktok_shop_data_views (primary); fallback reverb_view_data — same as /tiktok-pricing
            $tiktokSuggested = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            $ttShopRow = TiktokShopDataView::whereRaw('UPPER(TRIM(sku)) = ?', [$skuNormTt])->first();
            $tiktokValArr = [];
            if ($ttShopRow) {
                $tiktokValArr = is_array($ttShopRow->value)
                    ? $ttShopRow->value
                    : (json_decode($ttShopRow->value ?? '{}', true) ?: []);
                // Shop JSON often holds 0 from SPRICE saves — only override with positive values (same as the page)
                if (intval($tiktokValArr['video_views'] ?? 0) > 0) {
                    $ttVideoViews = intval($tiktokValArr['video_views']);
                }
                if (intval($tiktokValArr['ads_views'] ?? 0) > 0) {
                    $ttAdsViews = intval($tiktokValArr['ads_views']);
                }
                if (intval($tiktokValArr['affl_views'] ?? 0) > 0) {
                    $ttAfflViews = intval($tiktokValArr['affl_views']);
                }
                $tiktokSuggested = [
                    'sprice' => isset($tiktokValArr['SPRICE']) ? floatval($tiktokValArr['SPRICE']) : 0,
                    'sgpft' => isset($tiktokValArr['SGPFT']) ? floatval($tiktokValArr['SGPFT']) : 0,
                    'sroi' => isset($tiktokValArr['SROI']) ? floatval(str_replace('%', '', (string) $tiktokValArr['SROI'])) : 0,
                    'spft' => isset($tiktokValArr['SPFT']) ? floatval(str_replace('%', '', (string) $tiktokValArr['SPFT'])) : 0,
                ];
            }
            if (!$ttShopRow) {
                $reverbFallback = ReverbViewData::where('sku', $fullSku)->first();
                if ($reverbFallback) {
                    $rv = is_array($reverbFallback->values) ? $reverbFallback->values : [];
                    $tiktokSuggested = [
                        'sprice' => isset($rv['SPRICE']) ? floatval($rv['SPRICE']) : 0,
                        'sgpft' => isset($rv['SGPFT']) ? floatval($rv['SGPFT']) : 0,
                        'sroi' => isset($rv['SROI']) ? floatval(str_replace('%', '', (string) ($rv['SROI'] ?? 0))) : 0,
                        'spft' => isset($rv['SPFT']) ? floatval(str_replace('%', '', (string) ($rv['SPFT'] ?? 0))) : 0,
                    ];
                }
            }

            $ttViews = $ttVideoViews + $ttAdsViews + $ttAfflViews;

            // GPFT% uses Shipping Master Ship (same as /tiktok-pricing)
            $ttGPFT = $ttPrice > 0
                ? round((($ttPrice * $tiktokPercentage - $lp - $ttShip) / $ttPrice) * 100, 2)
                : 0;

            // SKU TACOS% — ads spend (L30 + L7 Product card, SKU resolved via product_id) ÷ (L30 × price), like /tiktok-pricing
            $ttSpend = $this->tiktokSkuAdSpend($skuNormTt);
            $ttSalesValue = $tiktokL30 * $ttPrice;
            $ttTacos = $ttSalesValue > 0 ? round(($ttSpend / $ttSalesValue) * 100, 2) : 0.0;
            $ttNPFT = round($ttGPFT - $ttTacos, 2);
            // SPFT = SGPFT − TACOS% (recomputed like /tiktok-pricing)
            if (($tiktokSuggested['sprice'] ?? 0) > 0 || ($tiktokSuggested['sgpft'] ?? 0) != 0) {
                $tiktokSuggested['spft'] = round(floatval($tiktokSuggested['sgpft']) - $ttTacos, 2);
            }

            // Buyer / Seller links — UPPER(TRIM) match like /tiktok-pricing
            $ttBuyerLink = null;
            $ttSellerLink = null;
            try {
                $ttLinkRow = TiktokShopListingStatus::whereRaw('UPPER(TRIM(sku)) = ?', [$skuNormTt])->first();
                $ttLinkVal = ($ttLinkRow && is_array($ttLinkRow->value))
                    ? $ttLinkRow->value
                    : ($ttLinkRow ? (json_decode($ttLinkRow->value, true) ?: []) : []);
                $ttBuyerLink = $ttLinkVal['buyer_link'] ?? null;
                $ttSellerLink = $ttLinkVal['seller_link'] ?? null;
            } catch (\Throwable $e) {
                // leave null
            }

            // Listed = present in tiktok_products (same Missing logic as /tiktok-pricing)
            $hasTikTokData = (bool) $tiktokData;

            $breakdownData[] = [
                'marketplace' => 'TikTok',
                'sku' => $hasTikTokData ? $fullSku : 'Not Listed',
                'price' => $ttPrice,
                'views' => $hasTikTokData ? $ttViews : null,
                'l30' => $tiktokL30,
                'gpft' => $ttGPFT,
                'ad' => $ttTacos,
                'tacos_ch' => $ttTacos,
                'npft' => $ttNPFT,
                'is_listed' => $hasTikTokData,
                'sprice' => $tiktokSuggested['sprice'],
                'sgpft' => $tiktokSuggested['sgpft'],
                'sroi' => $tiktokSuggested['sroi'],
                'spft' => $tiktokSuggested['spft'],
                'lp' => $lp,
                'ship' => $ttShip, // Shipping Master Ship — same as /tiktok-pricing
                'margin' => $tiktokPercentage,
                'pushed_by' => null,
                'pushed_at' => null,
                'buyer_link' => $ttBuyerLink,
                'seller_link' => $ttSellerLink,
            ];

            // TikTok 2 — same margin as TikTok 1: marketplace_percentages.marketplace = TiktokShop
            $tiktok2MarketplacePerc = MarketplacePercentage::where('marketplace', 'TiktokShop')->first();
            $tiktok2MarginBd = $tiktok2MarketplacePerc ? ((float) $tiktok2MarketplacePerc->percentage / 100) : 0;
            $tt2ProductBd = null;
            $tiktok2L30Bd = 0;
            try {
                if (Schema::hasTable('tiktok_products_two')) {
                    $tt2ProductBd = $this->pickTiktokListingForSku(
                        TikTokProductTwo::class,
                        strtoupper(str_replace("\u{00a0}", ' ', trim((string) $fullSku)))
                    );
                }
                if (Tiktok2Order::tableReady()) {
                    $tiktok2L30Bd = (int) (Tiktok2Order::soldQtyL30([strtoupper(trim($fullSku))], 30)[strtoupper(trim($fullSku))] ?? 0);
                }
            } catch (\Throwable $e) {
                Log::warning('TikTok 2 breakdown data fetch skipped for SKU ' . $fullSku . ': ' . $e->getMessage());
            }
            $tt2PriceBd = $tt2ProductBd ? floatval($tt2ProductBd->price ?? 0) : 0;
            // Shipping Master Ship (same as /tiktok-2-pricing)
            $tt2ShipBd = \App\Support\ProductMasterShip::forPricing(is_array($values) ? $values : [], $productMaster);
            $tt2GPFTBd = $tt2PriceBd > 0
                ? round((($tt2PriceBd * $tiktok2MarginBd - $lp - $tt2ShipBd) / $tt2PriceBd) * 100, 2)
                : 0;
            $tt2SuggestedBd = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            $tt2BuyerLink = null;
            $tt2SellerLink = null;
            $tt2ViewsBd = null;
            try {
                $tt2ShopBd = TiktokTwoShopDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($fullSku))])->first();
                if ($tt2ShopBd) {
                    $val = is_array($tt2ShopBd->value) ? $tt2ShopBd->value : json_decode($tt2ShopBd->value ?? '{}', true);
                    if (is_array($val)) {
                        $tt2Sprice = floatval($val['SPRICE'] ?? $val['sprice'] ?? 0);
                        $tt2Sgpft = $tt2Sprice > 0
                            ? round((($tt2Sprice * $tiktok2MarginBd - $lp - $tt2ShipBd) / $tt2Sprice) * 100, 2)
                            : 0;
                        // SPFT like Amazon: SGPFT − Ads when L30 > 0 (Ads filled in enrich loop)
                        $tt2SuggestedBd = [
                            'sprice' => $tt2Sprice,
                            'sgpft' => $tt2Sgpft,
                            'spft' => $tt2Sgpft,
                            'sroi' => ($lp > 0 && $tt2Sprice > 0)
                                ? round((($tt2Sprice * $tiktok2MarginBd - $lp - $tt2ShipBd) / $lp) * 100, 2)
                                : 0,
                        ];
                    }
                }
                if ($tt2ProductBd) {
                    $tt2Video = (int) ($tt2ProductBd->video_views ?? 0);
                    if ($tt2Video <= 0) {
                        $tt2Video = (int) ($tt2ProductBd->views ?? 0);
                    }
                    $tt2ViewsBd = $tt2Video
                        + intval($tt2ProductBd->ads_views ?? 0)
                        + intval($tt2ProductBd->affl_views ?? 0);
                }
                [$tt2BuyerLink, $tt2SellerLink] = $getListingLinks(TiktokTwoShopListingStatus::class, $fullSku);
            } catch (\Throwable $e) {
                Log::warning('TikTok 2 DataView/ListingStatus fetch skipped for SKU ' . $fullSku . ': ' . $e->getMessage());
            }
            $hasTikTok2Data = (bool) $tt2ProductBd || $tt2PriceBd > 0 || $tiktok2L30Bd > 0 || ($tt2SuggestedBd['sprice'] > 0);
            // Per-SKU TACOS% like /tiktok-2-pricing: ads spend ÷ (TT2 L30 × TT2 price); PFT = GPFT − TACOS
            $tt2Spend = $this->tiktokSkuAdSpend(strtoupper(str_replace("\u{00a0}", ' ', trim((string) $fullSku))));
            $tt2SalesValue = $tiktok2L30Bd * $tt2PriceBd;
            $tt2Tacos = $tt2SalesValue > 0 ? round(($tt2Spend / $tt2SalesValue) * 100, 2) : 0.0;

            $breakdownData[] = [
                'marketplace' => 'TikTok 2',
                'sku' => $hasTikTok2Data ? $fullSku : 'Not Listed',
                'price' => round($tt2PriceBd, 2),
                'views' => $hasTikTok2Data ? $tt2ViewsBd : null,
                'l30' => $tiktok2L30Bd,
                'gpft' => $tt2GPFTBd,
                'ad' => $tt2Tacos,
                'tacos_ch' => $tt2Tacos,
                'ads_locked' => true,
                'npft' => round($tt2GPFTBd - $tt2Tacos, 2),
                'is_listed' => $hasTikTok2Data,
                'sprice' => $tt2SuggestedBd['sprice'],
                'sgpft' => $tt2SuggestedBd['sgpft'],
                'sroi' => $tt2SuggestedBd['sroi'],
                'spft' => $tt2SuggestedBd['spft'],
                'lp' => $lp,
                'ship' => $tt2ShipBd,
                'margin' => $tiktok2MarginBd,
                'pushed_by' => null,
                'pushed_at' => null,
                'buyer_link' => $tt2BuyerLink,
                'seller_link' => $tt2SellerLink,
            ];

            // Fetch Shopify B2C data
            // Price/views from shopify_skus, L30 from shopify_b2c_daily_data (count rows)
            $shopifySku = ShopifySku::where('sku', $fullSku)->first();
            if (!$shopifySku) {
                $byNorm = ShopifySku::buildShopifySkuLookupByNormalizedSku([$fullSku]);
                $normKey = ShopifySku::normalizeSkuForShopifyLookup($fullSku);
                $shopifySku = ($normKey !== '' && isset($byNorm[$normKey])) ? $byNorm[$normKey] : null;
            }
            $sb2cPrice = $shopifySku ? floatval($shopifySku->price ?? 0) : 0;
            // Shopify L30 product page sessions; null when no shopify_skus row → N/A
            $sb2cViews = $shopifySku ? intval($shopifySku->views ?? 0) : null;
            
            // L30: same as /shopify-b2c-pricing — SUM(quantity), period l30, refunded excluded
            $sb2cL30 = (int) ShopifyB2CDailyData::where('sku', $fullSku)
                ->where('period', 'l30')
                ->where('financial_status', '!=', 'refunded')
                ->sum('quantity');
            
            // Get Shopify B2C percentage
            $sb2cMarketplace = MarketplacePercentage::where('marketplace', 'ShopifyB2C')->first();
            $sb2cPercentage = $sb2cMarketplace ? ($sb2cMarketplace->percentage / 100) : 0.95;
            
            // Calculate Shopify B2C GPFT%
            $sb2cGPFT = $sb2cPrice > 0 ? ((($sb2cPrice * $sb2cPercentage - $lp - $ship) / $sb2cPrice) * 100) : 0;
            $sb2cNPFT = $sb2cL30 == 0 ? $sb2cGPFT : $sb2cGPFT;
            
            // Get suggested data
            $sb2cDataView = Shopifyb2cDataView::where('sku', $fullSku)->first();
            $sb2cSuggested = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            $sb2cPushedBy = null;
            $sb2cPushedAt = null;
            if ($sb2cDataView) {
                $val = is_array($sb2cDataView->value) ? $sb2cDataView->value : json_decode($sb2cDataView->value, true);
                if (is_array($val)) {
                    $sb2cSuggested = ['sprice' => floatval($val['SPRICE'] ?? 0), 'sgpft' => floatval($val['SGPFT'] ?? 0),
                                      'sroi' => floatval($val['SROI'] ?? 0), 'spft' => floatval($val['SPFT'] ?? 0)];
                    // Get pushed by information
                    $sb2cPushedBy = $val['SPRICE_PUSHED_BY'] ?? null;
                    $sb2cPushedAt = $val['SPRICE_PUSHED_AT'] ?? null;
                    // Format pushed at timestamp
                    if ($sb2cPushedAt) {
                        try {
                            $sb2cPushedAt = Carbon::parse($sb2cPushedAt)->format('jM');
                        } catch (\Exception $e) {
                            $sb2cPushedAt = null;
                        }
                    }
                }
            }
            
            $breakdownData[] = [
                'marketplace' => 'Shopify',
                'sku' => $fullSku, // Always show SKU (from ProductMaster)
                'price' => $sb2cPrice,
                'views' => $sb2cViews,
                'l30' => $sb2cL30,
                'gpft' => $sb2cGPFT,
                'ad' => 0,
                'tacos_ch' => $getChannelTACOS('Shopify'),
                'npft' => $sb2cNPFT,
                'is_listed' => true, // Always true - never "Not Listed"
                'sprice' => $sb2cSuggested['sprice'],
                'sgpft' => $sb2cSuggested['sgpft'],
                'sroi' => $sb2cSuggested['sroi'],
                'spft' => $sb2cSuggested['spft'],
                'lp' => $lp,
                'ship' => $ship,
                'margin' => $sb2cPercentage,
                'pushed_by' => $sb2cPushedBy,
                'pushed_at' => $sb2cPushedAt,
                'buyer_link' => ($sb2cLinks = $getListingLinks(ShopifyB2CListingStatus::class, $fullSku))[0],
                'seller_link' => $sb2cLinks[1],
            ];

            // Add Shopify B2B — L30 from shopify_b2b_daily_data (same as /shopify-b2b/daily-sales)
            $sb2bPrice = $shopifySku ? floatval($shopifySku->b2b_price ?? 0) : 0;
            $sb2bL30 = (int) (DB::table('shopify_b2b_daily_data')
                ->where('sku', $fullSku)
                ->where('period', 'l30')
                ->whereNotIn('financial_status', ['refunded', 'cancelled', 'canceled'])
                ->sum('quantity') ?? 0);
            
            $sb2bMarketplace = MarketplacePercentage::where('marketplace', 'ShopifyB2B')->first()
                ?: MarketplacePercentage::where('marketplace', 'Shopify B2B')->first();
            $sb2bMargin = $sb2bMarketplace ? ($sb2bMarketplace->percentage / 100) : 0.95;
            
            // GPFT% on listed B2B price — ship excluded (Apply uses STD × marketplace% − Ship separately)
            $sb2bGPFT = $sb2bPrice > 0 ? (($sb2bPrice * $sb2bMargin - $lp) / $sb2bPrice) * 100 : 0;
            $sb2bNPFT = $sb2bGPFT;

            // Suggested SPRICE = (STD PRC × ShopifyB2B marketplace%) − Ship (fallback: B2B price × %)
            $sb2bSpriceRate = $sb2bMargin > 0 ? $sb2bMargin : 0.80;
            $sb2bStdBase = (is_numeric($amazonStandardPrice) && (float) $amazonStandardPrice > 0)
                ? (float) $amazonStandardPrice
                : $sb2bPrice;
            $sb2bCalcSprice = $sb2bStdBase > 0
                ? max(0.01, round(($sb2bStdBase * $sb2bSpriceRate) - $ship, 2))
                : 0;
            
            $sb2bDataView = ShopifyB2BDataView::where('sku', $fullSku)->first();
            $sb2bSuggested = ['sprice' => $sb2bCalcSprice, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            $sb2bPushedBy = null;
            $sb2bPushedAt = null;
            if ($sb2bDataView) {
                $val = is_array($sb2bDataView->value) ? $sb2bDataView->value : json_decode($sb2bDataView->value, true);
                if (is_array($val)) {
                    // Keep push metadata; SPRICE itself is always recalculated from STD/Ship
                    $sb2bSuggested['sgpft'] = floatval($val['SGPFT'] ?? 0);
                    $sb2bSuggested['sroi'] = floatval($val['SROI'] ?? 0);
                    $sb2bSuggested['spft'] = floatval($val['SPFT'] ?? 0);
                    $sb2bPushedBy = $val['SPRICE_PUSHED_BY'] ?? null;
                    $sb2bPushedAt = $val['SPRICE_PUSHED_AT'] ?? null;
                    // Format pushed at timestamp
                    if ($sb2bPushedAt) {
                        try {
                            $sb2bPushedAt = Carbon::parse($sb2bPushedAt)->format('jM');
                        } catch (\Exception $e) {
                            $sb2bPushedAt = null;
                        }
                    }
                }
            }
            // Recalculate SGPFT/SROI from always-calculated SPRICE for modal display
            if ($sb2bCalcSprice > 0) {
                $sb2bGross = ($sb2bCalcSprice * $sb2bMargin) - $lp;
                $sb2bSuggested['sgpft'] = ($sb2bGross / $sb2bCalcSprice) * 100;
                $sb2bSuggested['spft'] = $sb2bSuggested['sgpft'];
                $sb2bSuggested['sroi'] = $lp > 0 ? ($sb2bGross / $lp) * 100 : 0;
            }
            
            $breakdownData[] = [
                'marketplace' => 'SB2B',
                'sku' => $fullSku,
                'price' => $sb2bPrice,
                'views' => null, // B2B has no separate page-view metric
                'l30' => $sb2bL30,
                'gpft' => $sb2bGPFT,
                'ad' => 0,
                'tacos_ch' => $getChannelTACOS('ShopifyB2B'),
                'npft' => $sb2bNPFT,
                'is_listed' => true,
                'sprice' => $sb2bCalcSprice,
                'sgpft' => $sb2bSuggested['sgpft'],
                'sroi' => $sb2bSuggested['sroi'],
                'spft' => $sb2bSuggested['spft'],
                'lp' => $lp,
                // Product-master ship for Apply: (STD × marketplace%) − Ship
                'ship' => $ship,
                'margin' => $sb2bMargin,
                'pushed_by' => $sb2bPushedBy,
                'pushed_at' => $sb2bPushedAt,
                'buyer_link' => null,
                'seller_link' => null,
            ];

            // Macy — same as /macys-pricing: Price = MCM OF21 → macy_products.price.
            $macySkuNorm = strtoupper(trim(preg_replace('/\s+/u', ' ', str_replace("\u{00a0}", ' ', (string) $fullSku))));
            $macyProduct = MacyProduct::where('sku', $fullSku)->first()
                ?? MacyProduct::whereRaw("UPPER(TRIM(REPLACE(sku, UNHEX('C2A0'), _utf8mb4' ' COLLATE utf8mb4_unicode_ci))) = ?", [$macySkuNorm])->first();
            $macySheetRow = MacysPriceData::where('sku', $fullSku)->first()
                ?? MacysPriceData::whereRaw('UPPER(TRIM(sku)) = ?', [$macySkuNorm])->first();

            $macyMarketplace = MarketplacePercentage::where('marketplace', 'Macys')->first();
            $macyPercentage = $macyMarketplace ? ((float) $macyMarketplace->percentage / 100) : 0.80;

            $resolvedMacy = MacyController::resolveListedPrice($macyProduct, $macySheetRow);
            $macyPrice = $resolvedMacy['price'];
            $hasMacyData = $resolvedMacy['listed'];

            $macyGPFT = $macyPrice > 0
                ? round((($macyPrice * $macyPercentage - $lp - $ship) / $macyPrice) * 100, 2)
                : 0;

            $macyL30 = $macyProduct ? intval($macyProduct->m_l30 ?? 0) : 0;
            $macyNPFT = $macyGPFT;

            // Get Macy suggested data from macy_data_view
            $macyDataView = MacyDataView::where('sku', $fullSku)->first()
                ?? MacyDataView::whereRaw('UPPER(TRIM(sku)) = ?', [$macySkuNorm])->first();
            $macySuggested = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            if ($macyDataView) {
                $val = is_array($macyDataView->value) ? $macyDataView->value : json_decode($macyDataView->value, true);
                if (is_array($val)) {
                    $macySuggested = ['sprice' => floatval($val['SPRICE'] ?? 0), 'sgpft' => floatval($val['SGPFT'] ?? 0),
                                      'sroi' => floatval($val['SROI'] ?? 0), 'spft' => floatval($val['SPFT'] ?? 0)];
                }
            }

            $breakdownData[] = [
                'marketplace' => 'MACY',
                'sku' => $hasMacyData ? $fullSku : 'Not Listed',
                'price' => $macyPrice,
                'views' => $macyProduct ? intval($macyProduct->views ?? 0) : null,
                'l30' => $macyL30,
                'gpft' => $macyGPFT,
                'ad' => 0,
                'npft' => $macyNPFT,
                'is_listed' => $hasMacyData,
                'sprice' => $macySuggested['sprice'],
                'sgpft' => $macySuggested['sgpft'],
                'sroi' => $macySuggested['sroi'],
                'spft' => $macySuggested['spft'],
                'lp' => $lp,
                'ship' => $ship,
                'margin' => $macyPercentage,
                'pushed_by' => null,
                'pushed_at' => null,
                'buyer_link' => ($macyLinks = $getListingLinks(MacysListingStatus::class, $fullSku))[0],
                'seller_link' => $macyLinks[1],
            ];

            // Reverb — same sources/formulas as /reverb-pricing:
            // RV Price = reverb_products.price via normalized SKU; PFT = GPFT − channel Ads%.
            $reverbNormKey = ReverbProduct::normalizeSkuForLookup($fullSku);
            $reverbLookup = ReverbProduct::buildLookupByNormalizedSku([$fullSku, $sku]);
            $reverbProduct = ($reverbNormKey !== '' && isset($reverbLookup[$reverbNormKey]))
                ? $reverbLookup[$reverbNormKey]
                : null;

            $reverbMarketplace = MarketplacePercentage::where('marketplace', 'Reverb')->first();
            $reverbPercentage = $reverbMarketplace ? ((float) $reverbMarketplace->percentage / 100) : 0.85;
            $reverbAdsPct = (float) $getChannelAdsPercent('Reverb');

            $rvPrice = $reverbProduct ? floatval($reverbProduct->price ?? 0) : 0;
            $rvGPFT = $rvPrice > 0
                ? round((($rvPrice * $reverbPercentage - $lp - $ship) / $rvPrice) * 100, 2)
                : 0;
            $reverbL30 = $reverbProduct ? intval($reverbProduct->r_l30 ?? 0) : 0;
            $rvNPFT = round($rvGPFT - $reverbAdsPct, 2);

            // SPRICE from reverb_view_data (normalized SKU, same as /reverb-pricing)
            $reverbViewLookup = ReverbProduct::buildModelLookupByNormalizedSku(ReverbViewData::class, [$fullSku, $sku]);
            $reverbDataView = ($reverbNormKey !== '' && isset($reverbViewLookup[$reverbNormKey]))
                ? $reverbViewLookup[$reverbNormKey]
                : null;
            $reverbSuggested = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            $reverbViewVal = [];
            if ($reverbDataView) {
                $reverbViewVal = is_array($reverbDataView->values) ? $reverbDataView->values :
                       (json_decode($reverbDataView->values, true) ?: []);
                if (is_array($reverbViewVal)) {
                    $rvSprice = floatval($reverbViewVal['SPRICE'] ?? 0);
                    // Same calculate-data as /reverb-pricing GPFT / GROI / NPFT (live from SPRICE)
                    if ($rvSprice > 0) {
                        $rvSgpft = round((($rvSprice * $reverbPercentage - $lp - $ship) / $rvSprice) * 100, 2);
                        $rvSroi = $lp > 0
                            ? round((($rvSprice * $reverbPercentage - $lp - $ship) / $lp) * 100, 2)
                            : 0;
                        $reverbSuggested = [
                            'sprice' => $rvSprice,
                            'sgpft' => $rvSgpft,
                            'sroi' => $rvSroi,
                            'spft' => round($rvSgpft - $reverbAdsPct, 2),
                        ];
                    }
                }
            }

            $listingStateRv = strtolower(trim((string) ($reverbProduct->listing_state ?? '')));
            $isActiveReverbListing = $reverbProduct && (
                ($listingStateRv === '' && !empty($reverbProduct->reverb_listing_id))
                || in_array($listingStateRv, ['live', 'active'], true)
            );
            $spricePushedRv = (($reverbViewVal['SPRICE_STATUS'] ?? null) === 'pushed');
            $hasReverbData = $rvPrice > 0 || $reverbL30 > 0 || $isActiveReverbListing || $spricePushedRv;

            $breakdownData[] = [
                'marketplace' => 'Reverb',
                'sku' => $hasReverbData ? $fullSku : 'Not Listed',
                'price' => $rvPrice,
                // Same as /reverb-pricing: bump impressions ÷ 1000
                'views' => $reverbProduct ? (int) round(\App\Support\ReverbPricingViews::scale((int) ($reverbProduct->views ?? 0))) : null,
                'l30' => $reverbL30,
                'gpft' => $rvGPFT,
                'ad' => $reverbAdsPct,
                'tacos_ch' => $reverbAdsPct,
                'npft' => $rvNPFT,
                'is_listed' => $hasReverbData,
                'sprice' => $reverbSuggested['sprice'],
                'sgpft' => $reverbSuggested['sgpft'],
                'sroi' => $reverbSuggested['sroi'],
                'spft' => $reverbSuggested['spft'],
                'lp' => $lp,
                'ship' => $ship,
                'margin' => $reverbPercentage,
                'pushed_by' => null,
                'pushed_at' => null,
                'buyer_link' => ($reverbLinks = $getListingLinks(ReverbListingStatus::class, $fullSku))[0],
                'seller_link' => $reverbLinks[1],
            ];

            // Add Temu — exact sources/formulas as /temu-decrease
            // Price/views/L30: Temu API (temu_metrics + temu_orders); Ads%: ads sheet (temu_campaign_reports)
            $temuMargin = TemuShopifySalesService::temuMarginDecimal();
            $temu2Margin = TemuShopifySalesService::temu2MarginDecimal();
            $normalizedSku = self::normalizeTemuSkuForCvr($fullSku);
            $temuPriceMapOne = [];
            if (Schema::hasTable('temu_metrics')) {
                $temuMetricColsOne = ['sku', 'base_price', 'goods_id', 'quantity'];
                if (Schema::hasColumn('temu_metrics', 'recommended_base_price')) {
                    $temuMetricColsOne[] = 'recommended_base_price';
                }
                if (Schema::hasColumn('temu_metrics', 'product_clicks_l30')) {
                    $temuMetricColsOne[] = 'product_clicks_l30';
                }
                $temuPriceMapOne = $this->buildTemuPricingMapForProductSkus(
                    TemuMetric::query()->get($temuMetricColsOne),
                    [$fullSku]
                );
            }
            $temuPricing = $temuPriceMapOne[$fullSku] ?? null;
            if (!$temuPricing && Schema::hasTable('temu_metrics')) {
                $temuPricing = TemuMetric::where(function ($query) use ($fullSku, $normalizedSku) {
                    $query->where('sku', $fullSku)->orWhere('sku', $normalizedSku);
                })->first();
            }
            $temuPrice = 0;
            $temuBasePriceBr = 0;
            if ($temuPricing) {
                $temuBasePriceBr = TemuShopifySalesService::resolveListingBasePrice(
                    $temuPricing->base_price ?? 0,
                    $temuPricing->recommended_base_price ?? null
                );
                // FB Prc — same +$2.99 rule as /temu-decrease
                $temuPrice = $temuBasePriceBr > 0
                    ? TemuShopifySalesService::computeFbPrice($temuBasePriceBr, 1)
                    : 0;
            }
            // Views: temu_metrics.product_clicks_l30 (API) — same as /temu-decrease Views
            $temuViews = $temuPricing
                ? $this->resolveTemuProductClicks($temuPricing->goods_id ?? null)
                : null;
            if (($temuViews === null || $temuViews === 0) && $temuPricing) {
                $fallbackClicks = (int) ($temuPricing->product_clicks_l30 ?? 0);
                if ($fallbackClicks > 0) {
                    $temuViews = $fallbackClicks;
                }
            }

            // L30 qty — temu_orders API window (same as /temu-decrease / temu-tabulator)
            $temuL30 = 0;
            try {
                [$apiStart, $apiEnd] = TemuShopifySalesService::channelMasterL30Window();
                $orderRows = TemuShopifySalesService::getOrdersTableRows($apiStart, $apiEnd);
                $normFull = $normalizedSku;
                $normNoSpace = str_replace(' ', '', $normFull);
                foreach ($orderRows as $row) {
                    $raw = trim((string) ($row['contribution_sku'] ?? ''));
                    if ($raw === '') {
                        continue;
                    }
                    $n = self::normalizeTemuSkuForCvr($raw);
                    if ($n === $normFull || str_replace(' ', '', $n) === $normNoSpace) {
                        $temuL30 += (int) ($row['quantity_purchased'] ?? 0);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('CVR breakdown Temu L30 (temu_orders / temu-tabulator): ' . $e->getMessage());
            }

            // GPFT% on Full Temu Price — same as /temu-decrease
            $temuFullPriceBr = TemuShopifySalesService::computeFullTemuPrice((float) $temuBasePriceBr);
            $temuGPFT = $temuFullPriceBr > 0
                ? round(TemuShopifySalesService::computeGpftPercent($temuFullPriceBr, $temuMargin, $lp, $temuShip), 2)
                : 0;

            // Ads%: aggregate badge Ads% on every row (~2.6%) — same as /temu-decrease
            // Exception: spend > 0 and L30 = 0 → 100%
            [$brSpendByGid, $brSpendBySku, $brSpendBySkuLoose] = $this->loadTemuCampaignSpendIndexes('L30');
            $temuAdSpendBr = $this->lookupTemuCampaignSpend(
                $temuPricing ? ($temuPricing->goods_id ?? null) : null,
                $fullSku,
                $brSpendByGid,
                $brSpendBySku,
                $brSpendBySkuLoose
            );
            $temuAggregateAdsBr = $this->resolveTemuAggregateAdsPercent('L30');
            if ($temuAdSpendBr > 0 && $temuL30 == 0) {
                $temuADS = 100.0;
            } else {
                $temuADS = round($temuAggregateAdsBr, 2);
            }
            // NPFT% = GPFT% − aggregate Ads% (do not subtract when Ads% = 100)
            $temuNPFT = ($temuADS == 100) ? $temuGPFT : round($temuGPFT - $temuADS, 2);

            // SPRICE: /temu-decrease stores lowercase sprice (+ sgprft_percent / sroi_percent)
            $temuDataView = TemuDataView::where(function ($query) use ($fullSku, $normalizedSku) {
                $query->where('sku', $fullSku)->orWhere('sku', $normalizedSku);
            })->first();
            $temuSuggested = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            if ($temuDataView) {
                $val = is_array($temuDataView->value) ? $temuDataView->value : json_decode($temuDataView->value, true);
                if (is_array($val)) {
                    $temuSprice = floatval($val['sprice'] ?? $val['SPRICE'] ?? 0);
                    $temuSug = TemuShopifySalesService::suggestedPercents(
                        $temuSprice, $temuMargin, $lp, $temuShip, (float) $temuADS, false
                    );
                    $temuSuggested = [
                        'sprice' => $temuSprice,
                        'sgpft' => $temuSug['sgpft'],
                        'sroi' => $temuSug['sroi'],
                        'spft' => $temuSug['spft'],
                    ];
                }
            }

            // Display values from /new-temuone (T price, R-price GPFT/GROI, channel Ads%, recovery LMP)
            $temuExtra = ['ads_locked' => false];
            try {
                if ($productMaster) {
                    $nt1 = $this->temuPageMetricsForModal($productMaster, false);
                    if (!empty($nt1['listed'])) {
                        $temuPrice = $nt1['price'];
                        $temuBasePriceBr = (float) ($nt1['base_price'] ?? 0);
                        $temuViews = $nt1['views'];
                        $temuL30 = $nt1['l30'];
                        $temuGPFT = $nt1['gpft'];
                        $temuADS = $nt1['ads'];
                        $temuNPFT = $nt1['npft'];
                        $temuMargin = $nt1['margin'];
                        // S PRC: saved NTO_SPRICE, same as /new-temuone
                        $ntSp = (float) ($nt1['sprice'] ?? 0);
                        $ntSug = TemuShopifySalesService::suggestedPercents(
                            $ntSp, $temuMargin, $lp, $temuShip, (float) $temuADS, false
                        );
                        $temuSuggested = [
                            'sprice' => $ntSp,
                            'sgpft' => $ntSug['sgpft'],
                            'sroi' => $ntSug['sroi'],
                            'spft' => $ntSug['spft'],
                        ];
                        $temuExtra = [
                            'ads_locked' => true,
                            'groi_pct' => $nt1['groi'],
                            'nroi_pct' => $nt1['nroi'],
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('CVR breakdown Temu (new-temuone metrics): ' . $e->getMessage());
            }
            $breakdownData[] = $temuExtra + [
                'marketplace' => 'Temu',
                'sku' => $temuPricing ? $fullSku : 'Not Listed',
                'price' => $temuPrice,
                'base_price' => $temuBasePriceBr > 0 ? round($temuBasePriceBr, 2) : null,
                'views' => $temuViews,
                'l30' => $temuL30,
                'gpft' => $temuGPFT,
                'ad' => $temuADS,
                'tacos_ch' => $temuADS,
                'npft' => $temuNPFT,
                'is_listed' => $temuPricing ? true : false,
                'sprice' => $temuSuggested['sprice'],
                'sgpft' => $temuSuggested['sgpft'],
                'sroi' => $temuSuggested['sroi'],
                'spft' => $temuSuggested['spft'],
                'lp' => $lp,
                'ship' => $temuShip,
                'margin' => $temuMargin,
                'goods_id' => $temuPricing ? ($temuPricing->goods_id ?? null) : null,
                'sku_id' => $temuPricing ? ($temuPricing->sku_id ?? null) : null,
                'pushed_by' => null,
                'pushed_at' => null,
                'buyer_link' => ($temuLinks = $getListingLinks(TemuListingStatus::class, $fullSku))[0],
                'seller_link' => $temuLinks[1],
            ];

            // Temu2 — same sources as /temu2-decrease
            $temu2PricingRow = null;
            $temu2PriceBr = 0;
            $temu2BaseBr = 0;
            $temu2L30Br = 0;
            $temu2GPFTBr = 0;
            $temu2NPFTBr = 0;
            $temu2ViewsBr = null; // null → N/A when no temu2_view_data
            $temu2DataView = null;
            $temu2Suggested = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            $temu2Buyer = null;
            $temu2Seller = null;
            if (Schema::hasTable('temu2_pricing') && Schema::hasTable('temu2_daily_data')) {
                try {
                    $l30MapOne = $this->buildTemu2L30ByProductSkusMap([$fullSku], true);
                    $temu2L30Br = (int) ($l30MapOne[$fullSku] ?? 0);
                    $temu2BrCols = ['sku', 'base_price', 'goods_id'];
                    if (Schema::hasColumn('temu2_metrics', 'sku_id')) {
                        $temu2BrCols[] = 'sku_id';
                    }
                    $temu2AllPricing = Temu2Metric::query()->get($temu2BrCols);
                    $t2PriceMap = $this->buildTemu2PricingMapForProductSkus($temu2AllPricing, [$fullSku]);
                    $temu2PricingRow = $t2PriceMap[$fullSku] ?? null;
                    if ($temu2PricingRow) {
                        $temu2BaseBr = $temu2PricingRow->base_price ?? 0;
                        $temu2PriceBr = $temu2BaseBr > 0 ? ($temu2BaseBr <= 26.99 ? $temu2BaseBr + 2.99 : $temu2BaseBr) : 0;
                    }
                    $temu2FullBr = TemuShopifySalesService::computeFullTemuPrice((float) $temu2BaseBr);
                    $temu2GPFTBr = $temu2FullBr > 0
                        ? round(TemuShopifySalesService::computeGpftPercent($temu2FullBr, $temu2Margin, $lp, $temuShip), 2)
                        : 0;
                    // NPFT recalculated below after channel Ads% (AMM / temu2_campaign_reports)
                    $temu2NPFTBr = $temu2GPFTBr;
                    if ($temu2PricingRow) {
                        $temu2ViewsBr = $this->resolveTemuProductClicks(
                            $temu2PricingRow->goods_id ?? null,
                            true // Temu 2 view table
                        );
                    }
                } catch (\Throwable $e) {
                    Log::warning('CVR breakdown Temu2 (pricing / daily): ' . $e->getMessage());
                }
            }
            if (Schema::hasTable('temu2_data_view')) {
                try {
                    $temu2DataView = Temu2DataView::whereIn('sku', array_filter([$fullSku, $normalizedSku]))->first();
                    if ($temu2DataView) {
                        $v2d = is_array($temu2DataView->value) ? $temu2DataView->value : json_decode($temu2DataView->value, true);
                        if (is_array($v2d)) {
                            $suggSp = floatval($v2d['sprice'] ?? $v2d['SPRICE'] ?? 0);
                            $temu2Sug = TemuShopifySalesService::suggestedPercents(
                                $suggSp, $temu2Margin, $lp, $temuShip, 0.0, true
                            );
                            $temu2Suggested = [
                                'sprice' => $suggSp,
                                'sgpft' => $temu2Sug['sgpft'],
                                'sroi' => $temu2Sug['sroi'],
                                'spft' => $temu2Sug['spft'],
                            ];
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('CVR breakdown Temu2 (temu2_data_view): ' . $e->getMessage());
                }
            }
            if ($temu2DataView && is_array($temu2DataView->value)) {
                $temu2Buyer = $temu2DataView->value['buyer_link'] ?? null;
                $temu2Seller = $temu2DataView->value['seller_link'] ?? null;
            }
            $suggSpT2 = (float) ($temu2Suggested['sprice'] ?? 0);
            $temu2HasListSignal = ($temu2PricingRow && (float) ($temu2PricingRow->base_price ?? 0) > 0)
                || $temu2L30Br > 0
                || $suggSpT2 > 0.01;
            // Temu 2: display values from /new-temu2 (T price, R-price GPFT/GROI, channel Ads%, recovery LMP)
            $temu2NPFTBr = round($temu2GPFTBr, 2);
            $temu2AdsPct = 0;
            $temu2Extra = ['ads_locked' => false];
            try {
                if ($productMaster) {
                    $nt2 = $this->temuPageMetricsForModal($productMaster, true);
                    if (!empty($nt2['listed'])) {
                        $temu2PriceBr = $nt2['price'];
                        $temu2BaseBr = (float) ($nt2['base_price'] ?? 0);
                        $temu2ViewsBr = $nt2['views'];
                        $temu2L30Br = $nt2['l30'];
                        $temu2GPFTBr = $nt2['gpft'];
                        $temu2AdsPct = $nt2['ads'];
                        $temu2NPFTBr = $nt2['npft'];
                        $temu2Margin = $nt2['margin'];
                        // S PRC: saved NT2_SPRICE, same as /new-temu2
                        $nt2Sp = (float) ($nt2['sprice'] ?? 0);
                        $nt2Sug = TemuShopifySalesService::suggestedPercents(
                            $nt2Sp, $temu2Margin, $lp, $temuShip, (float) $temu2AdsPct, true
                        );
                        $temu2Suggested = [
                            'sprice' => $nt2Sp,
                            'sgpft' => $nt2Sug['sgpft'],
                            'sroi' => $nt2Sug['sroi'],
                            'spft' => $nt2Sug['spft'],
                        ];
                        $temu2HasListSignal = true;
                        $temu2Extra = [
                            'ads_locked' => true,
                            'groi_pct' => $nt2['groi'],
                            'nroi_pct' => $nt2['nroi'],
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('CVR breakdown Temu2 (new-temu2 metrics): ' . $e->getMessage());
            }
            $breakdownData[] = $temu2Extra + [
                'marketplace' => 'Temu2',
                'sku' => $temu2HasListSignal ? $fullSku : 'Not Listed',
                'price' => $temu2PriceBr,
                'base_price' => $temu2BaseBr > 0 ? round((float) $temu2BaseBr, 2) : null,
                'views' => $temu2ViewsBr,
                'l30' => $temu2L30Br,
                'gpft' => $temu2GPFTBr,
                'ad' => $temu2AdsPct,
                'tacos_ch' => $temu2AdsPct,
                'npft' => $temu2NPFTBr,
                'is_listed' => $temu2HasListSignal,
                'sprice' => $temu2Suggested['sprice'],
                'sgpft' => $temu2Suggested['sgpft'],
                'sroi' => $temu2Suggested['sroi'],
                'spft' => $temu2Suggested['spft'],
                'lp' => $lp,
                'ship' => $temuShip,
                'margin' => $temu2Margin,
                'goods_id' => $temu2PricingRow ? ($temu2PricingRow->goods_id ?? null) : null,
                'sku_id' => $temu2PricingRow ? ($temu2PricingRow->sku_id ?? null) : null,
                'pushed_by' => null,
                'pushed_at' => null,
                'buyer_link' => $temu2Buyer,
                'seller_link' => $temu2Seller,
            ];

            // NOTE: Macy is added earlier as 'MACY' with enhanced suggested data (line ~1500)

            // BestBuy — same as /bestbuy-pricing: live MCM OF21 only. Sheet / leftover = 0.
            $bbSkuUpper = strtoupper(trim((string) $fullSku));
            $bbNorm = BestBuyPricingController::normalizeOfferSku((string) $fullSku);
            $bbFreshAfter = BestBuyPricingController::latestMcmFreshAfter();
            $bestbuyMatches = $bbNorm === ''
                ? collect()
                : BestbuyUsaProduct::query()
                    ->where('sku', $fullSku)
                    ->orWhereRaw('UPPER(TRIM(sku)) = ?', [$bbSkuUpper])
                    ->orWhereRaw("UPPER(TRIM(REPLACE(sku, UNHEX('C2A0'), _utf8mb4' ' COLLATE utf8mb4_unicode_ci))) = ?", [$bbNorm])
                    ->get();
            $bestbuyProduct = BestBuyPricingController::preferredProduct($bestbuyMatches->all(), $bbFreshAfter);
            $bestbuyResolved = BestBuyPricingController::resolveListedPrice(
                $bestbuyProduct,
                BestBuyPricingController::productIsLiveOffer($bestbuyProduct, $bbFreshAfter)
            );

            $bestbuyMarketplace = MarketplacePercentage::where('marketplace', 'BestbuyUSA')->first();
            $bestbuyMargin = $bestbuyMarketplace ? ((float) $bestbuyMarketplace->percentage / 100) : 0.80;

            $bestbuyPrice = $bestbuyResolved['price'];
            $bestbuyL30 = $bestbuyProduct ? intval($bestbuyProduct->m_l30 ?? 0) : 0;
            $bestbuyGPFT = $bestbuyPrice > 0
                ? round((($bestbuyPrice * $bestbuyMargin - $lp - $shipBb) / $bestbuyPrice) * 100, 2)
                : 0;
            $bestbuyNPFT = $bestbuyGPFT;

            $bestbuyDataView = BestbuyUSADataView::where('sku', $fullSku)->first()
                ?? BestbuyUSADataView::whereRaw('UPPER(TRIM(sku)) = ?', [$bbSkuUpper])->first();
            $bestbuySuggested = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            if ($bestbuyDataView) {
                $val = is_array($bestbuyDataView->value) ? $bestbuyDataView->value : json_decode($bestbuyDataView->value, true);
                if (is_array($val)) {
                    $bestbuySuggested = ['sprice' => floatval($val['SPRICE'] ?? 0), 'sgpft' => floatval($val['SGPFT'] ?? 0),
                                         'sroi' => floatval($val['SROI'] ?? 0), 'spft' => floatval($val['SPFT'] ?? 0)];
                }
            }

            $hasBestbuyData = $bestbuyProduct && ($bestbuyL30 > 0 || $bestbuyPrice > 0);

            $breakdownData[] = [
                'marketplace' => 'BestBuy',
                'sku' => $hasBestbuyData ? $fullSku : 'Not Listed',
                'price' => $bestbuyPrice,
                'views' => null, // BestBuy has no views metric
                'l30' => $bestbuyL30,
                'gpft' => $bestbuyGPFT,
                'ad' => 0,
                'tacos_ch' => 0,
                'npft' => $bestbuyNPFT,
                'is_listed' => $hasBestbuyData,
                'sprice' => $bestbuySuggested['sprice'],
                'sgpft' => $bestbuySuggested['sgpft'],
                'sroi' => $bestbuySuggested['sroi'],
                'spft' => $bestbuySuggested['spft'],
                'lp' => $lp,
                'ship' => $ship,
                'margin' => $bestbuyMargin,
                'pushed_by' => null,
                'pushed_at' => null,
                'buyer_link' => ($bestbuyLinks = $getListingLinks(BestbuyUSAListingStatus::class, $fullSku))[0],
                'seller_link' => $bestbuyLinks[1],
            ];

            // Tiendamia excluded from this page (not shown in OV L30 breakdown / SW L30)

            // Shein — same sources/formulas as /shein-pricing (API)
            $sheinMarketplacePerc = MarketplacePercentage::where('marketplace', 'Shein')->first();
            $sheinMarginBd = $sheinMarketplacePerc ? ((float) $sheinMarketplacePerc->percentage / 100) : 1.00;
            $sheinNormBd = $this->normalizeSheinSkuForCvr((string) $fullSku);
            $sheinPricingRowBd = null;
            $sheinL30Bd = 0;
            try {
                if (Schema::hasTable('shein_pricing_prices') && $sheinNormBd !== '') {
                    $direct = \App\Models\SheinPricingPrice::where('sku', $fullSku)->first()
                        ?? \App\Models\SheinPricingPrice::whereRaw('UPPER(TRIM(sku)) = ?', [$sheinNormBd])->first();
                    if ($direct && $this->normalizeSheinSkuForCvr((string) $direct->sku) === $sheinNormBd) {
                        $sheinPricingRowBd = $direct;
                    } else {
                        foreach (\App\Models\SheinPricingPrice::query()->select(['sku', 'price', 'special_offer_price', 'shein_stock'])->cursor() as $row) {
                            if ($this->normalizeSheinSkuForCvr((string) ($row->sku ?? '')) === $sheinNormBd) {
                                $sheinPricingRowBd = $row;
                                break;
                            }
                        }
                    }
                }
                if (Schema::hasTable('shein_daily_data') && $sheinNormBd !== '') {
                    $sheinL30Bd = $this->fetchSheinL30QtyForSku($fullSku);
                }
            } catch (\Exception $e) {
                Log::warning('Shein breakdown data fetch skipped for SKU ' . $fullSku . ': ' . $e->getMessage());
            }
            // special_offer_price only for calc (same as /shein-pricing); ship = product_master ship
            $sheinPriceBd = $sheinPricingRowBd ? floatval($sheinPricingRowBd->special_offer_price ?? 0) : 0;
            $sheinGPFTBd = $sheinPriceBd > 0
                ? round((($sheinPriceBd * $sheinMarginBd - $lp - $ship) / $sheinPriceBd) * 100, 2)
                : 0;
            $sheinNPFTBd = $sheinGPFTBd; // Ads% = 0
            $sheinSuggestedBd = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            $sheinBuyerLink = null;
            $sheinSellerLink = null;
            try {
                $sheinDataViewBd = \App\Models\SheinDataView::where('sku', $fullSku)->first()
                    ?? \App\Models\SheinDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim((string) $fullSku))])->first();
                if ($sheinDataViewBd) {
                    $val = is_array($sheinDataViewBd->value) ? $sheinDataViewBd->value : json_decode($sheinDataViewBd->value, true);
                    if (is_array($val)) {
                        $sheinSprice = floatval($val['SPRICE'] ?? $val['sprice'] ?? 0);
                        $sheinSgpft = $sheinSprice > 0
                            ? round((($sheinSprice * $sheinMarginBd - $lp - $ship) / $sheinSprice) * 100, 2)
                            : 0;
                        $sheinSuggestedBd = [
                            'sprice' => $sheinSprice,
                            'sgpft' => $sheinSgpft,
                            'spft' => $sheinSgpft, // SPFT = SGPFT (no ads)
                            'sroi' => ($lp > 0 && $sheinSprice > 0)
                                ? round((($sheinSprice * $sheinMarginBd - $lp - $ship) / $lp) * 100, 2)
                                : 0,
                        ];
                    }
                }
                [$sheinBuyerLink, $sheinSellerLink] = $getListingLinks(\App\Models\SheinListingStatus::class, $fullSku);
            } catch (\Exception $e) {
                Log::warning('Shein DataView/ListingStatus fetch skipped for SKU ' . $fullSku . ': ' . $e->getMessage());
            }
            // Listed when special_offer > 0 (pricing page) or has L30 / SPRICE
            $hasSheinData = $sheinPriceBd > 0 || $sheinL30Bd > 0 || ($sheinSuggestedBd['sprice'] > 0);

            $breakdownData[] = [
                'marketplace' => 'Shein',
                'sku'         => $hasSheinData ? $fullSku : 'Not Listed',
                'price'       => round($sheinPriceBd, 2),
                'views'       => $this->sheinViewsForSku((string) $fullSku), // shein_metrics.views — same as /shein-pricing
                'l30'         => $sheinL30Bd,
                'gpft'        => $sheinGPFTBd,
                'ad'          => 0,
                'tacos_ch'    => 0,
                'npft'        => $sheinNPFTBd,
                'is_listed'   => $hasSheinData,
                'sprice'      => $sheinSuggestedBd['sprice'],
                'sgpft'       => $sheinSuggestedBd['sgpft'],
                'sroi'        => $sheinSuggestedBd['sroi'],
                'spft'        => $sheinSuggestedBd['spft'],
                'lp'          => $lp,
                'ship'        => $ship, // product_master ship — same as /shein-pricing
                'margin'      => $sheinMarginBd,
                'pushed_by'   => null,
                'pushed_at'   => null,
                'buyer_link'  => $sheinBuyerLink,
                'seller_link' => $sheinSellerLink,
            ];

            // Faire — same sources/formulas as /faire-pricing (API → faire_metric)
            $faireMarketplacePerc = MarketplacePercentage::where('marketplace', 'Faire')->first();
            $faireMarginBd = $faireMarketplacePerc ? ((float) $faireMarketplacePerc->percentage / 100) : 0.75;
            $faireNormBd = $this->normalizeFaireSkuForCvr((string) $fullSku);
            $faireMetricRowBd = null;
            $faireL30Bd = 0;
            try {
                if (Schema::hasTable('faire_metric') && $faireNormBd !== '') {
                    $direct = FaireMetric::where('sku', $fullSku)->first()
                        ?? FaireMetric::whereRaw('UPPER(TRIM(sku)) = ?', [$faireNormBd])->first();
                    if ($direct && $this->normalizeFaireSkuForCvr((string) $direct->sku) === $faireNormBd) {
                        $faireMetricRowBd = $direct;
                    } else {
                        foreach (FaireMetric::query()->select(['sku', 'price', 'inventory', 'product_id'])->cursor() as $row) {
                            if ($this->normalizeFaireSkuForCvr((string) ($row->sku ?? '')) === $faireNormBd) {
                                $faireMetricRowBd = $row;
                                break;
                            }
                        }
                    }
                }
                if (Schema::hasTable('faire_order_metrics') && $faireNormBd !== '') {
                    $faireL30Bd = $this->fetchFaireL30QtyForSku($fullSku);
                }
            } catch (\Exception $e) {
                Log::warning('Faire breakdown data fetch skipped for SKU ' . $fullSku . ': ' . $e->getMessage());
            }
            $fairePriceBd = $faireMetricRowBd ? floatval($faireMetricRowBd->price ?? 0) : 0;
            $faireGPFTBd = $fairePriceBd > 0
                ? round((($fairePriceBd * $faireMarginBd - $lp) / $fairePriceBd) * 100, 2)
                : 0;
            $faireNPFTBd = $faireGPFTBd; // Ads% = 0
            $faireSuggestedBd = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            $faireBuyerLink = null;
            $faireSellerLink = null;
            try {
                $faireDataViewBd = FaireDataView::where('sku', $fullSku)->first()
                    ?? FaireDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim((string) $fullSku))])->first();
                if ($faireDataViewBd) {
                    $val = is_array($faireDataViewBd->value) ? $faireDataViewBd->value : json_decode($faireDataViewBd->value, true);
                    if (is_array($val)) {
                        $faireSprice = floatval($val['SPRICE'] ?? $val['sprice'] ?? 0);
                        $faireSgpft = $faireSprice > 0
                            ? round((($faireSprice * $faireMarginBd - $lp) / $faireSprice) * 100, 2)
                            : 0;
                        $faireSuggestedBd = [
                            'sprice' => $faireSprice,
                            'sgpft' => $faireSgpft,
                            'spft' => $faireSgpft, // SPFT = SGPFT (no ads)
                            'sroi' => ($lp > 0 && $faireSprice > 0)
                                ? round((($faireSprice * $faireMarginBd - $lp) / $lp) * 100, 2)
                                : 0,
                        ];
                    }
                }
                [$faireBuyerLink, $faireSellerLink] = $getListingLinks(FaireListingStatus::class, $fullSku);
            } catch (\Exception $e) {
                Log::warning('Faire DataView/ListingStatus fetch skipped for SKU ' . $fullSku . ': ' . $e->getMessage());
            }
            $hasFaireData = $faireMetricRowBd !== null
                || $fairePriceBd > 0
                || $faireL30Bd > 0
                || ($faireSuggestedBd['sprice'] > 0);

            // Apply rule: SPRICE = (STD PRC × Faire marketplace%) − Ship (fallback channel price)
            $faireSpriceRate = $faireMarginBd > 0 ? $faireMarginBd : 0.80;
            $faireStdBase = (is_numeric($amazonStandardPrice) && (float) $amazonStandardPrice > 0)
                ? (float) $amazonStandardPrice
                : $fairePriceBd;
            if ($faireStdBase > 0) {
                $faireCalcFromStd = max(0.01, round(($faireStdBase * $faireSpriceRate) - $ship, 2));
                if (is_numeric($amazonStandardPrice) && (float) $amazonStandardPrice > 0) {
                    $faireSuggestedBd['sprice'] = $faireCalcFromStd;
                    if ($faireCalcFromStd > 0 && $faireMarginBd > 0) {
                        $faireSuggestedBd['sgpft'] = round((($faireCalcFromStd * $faireMarginBd - $lp) / $faireCalcFromStd) * 100, 2);
                        $faireSuggestedBd['spft'] = $faireSuggestedBd['sgpft'];
                        $faireSuggestedBd['sroi'] = $lp > 0
                            ? round((($faireCalcFromStd * $faireMarginBd - $lp) / $lp) * 100, 2)
                            : 0;
                    }
                } elseif (!($faireSuggestedBd['sprice'] > 0)) {
                    $faireSuggestedBd['sprice'] = $faireCalcFromStd;
                }
            }

            $breakdownData[] = [
                'marketplace' => 'Faire',
                'sku'         => $hasFaireData ? $fullSku : 'Not Listed',
                'price'       => round($fairePriceBd, 2),
                'views'       => $this->faireViewsForSku((string) $fullSku), // faire_products_sheets.views — same as /faire-pricing
                'l30'         => $faireL30Bd,
                'gpft'        => $faireGPFTBd,
                'ad'          => 0,
                'tacos_ch'    => 0,
                'npft'        => $faireNPFTBd,
                'is_listed'   => $hasFaireData,
                'sprice'      => $faireSuggestedBd['sprice'],
                'sgpft'       => $faireSuggestedBd['sgpft'],
                'sroi'        => $faireSuggestedBd['sroi'],
                'spft'        => $faireSuggestedBd['spft'],
                'lp'          => $lp,
                // Product-master ship for SP Apply: (SP × marketplace%) − Ship.
                // GPFT/ROI formulas still exclude ship on the frontend/pricing page.
                'ship'        => $ship,
                'margin'      => $faireMarginBd,
                'pushed_by'   => null,
                'pushed_at'   => null,
                'buyer_link'  => $faireBuyerLink,
                'seller_link' => $faireSellerLink,
                'product_id'  => $faireMetricRowBd ? ($faireMetricRowBd->product_id ?? null) : null,
            ];

            // Depop — same as /depop/pricing: list price, else sheet unit price; no ship; Ads% = 0
            $depopMarginBd = DepopController::marginFactor();
            $depopSkuKey = strtoupper(trim((string) $fullSku));
            $depopPricingBd = null;
            $depopSaleBd = ['qty' => 0, 'sales' => 0.0];
            try {
                if (Schema::hasTable('depop_pricing')) {
                    $depopPricingBd = DepopPricing::where('sku', $fullSku)->first()
                        ?? DepopPricing::whereRaw('UPPER(TRIM(sku)) = ?', [$depopSkuKey])->first();
                }
                $depopSaleBd = DepopController::salesL30BySku()[$depopSkuKey] ?? $depopSaleBd;
            } catch (\Throwable $e) {
                Log::warning('Depop breakdown data fetch skipped for SKU '.$fullSku.': '.$e->getMessage());
            }
            $depopListBd = $depopPricingBd ? (float) ($depopPricingBd->price ?? 0) : 0.0;
            $depopL30Bd = (int) ($depopSaleBd['qty'] ?? 0);
            $depopSalesBd = (float) ($depopSaleBd['sales'] ?? 0);
            $depopPriceBd = DepopController::effectiveSellPrice($depopListBd, $depopSalesBd, $depopL30Bd);
            $depopSpriceBd = $depopPricingBd ? (float) ($depopPricingBd->sprice ?? 0) : 0.0;
            $depopGpftBd = DepopController::gpftPercent($depopPriceBd, $lp, $depopMarginBd);
            $depopSgpftBd = $depopSpriceBd > 0 ? DepopController::gpftPercent($depopSpriceBd, $lp, $depopMarginBd) : 0;
            $depopSroiBd = $depopSpriceBd > 0 ? DepopController::groiPercent($depopSpriceBd, $lp, $depopMarginBd) : 0;
            // A saved SPRICE alone makes the row editable (SKUs with no list price / L30 yet were shown as "Not Listed" and hid it)
            $hasDepopData = $depopPriceBd > 0 || $depopL30Bd > 0 || $depopSpriceBd > 0;
            $breakdownData[] = [
                'marketplace' => 'Depop',
                'sku' => $hasDepopData ? $fullSku : 'Not Listed',
                'price' => round($depopPriceBd, 2),
                'views' => null,
                'l30' => $depopL30Bd,
                'gpft' => $depopGpftBd,
                'ad' => 0,
                'tacos_ch' => 0,
                'npft' => $depopGpftBd,
                'is_listed' => $hasDepopData,
                'sprice' => $depopSpriceBd > 0 ? round($depopSpriceBd, 2) : 0,
                'sgpft' => $depopSgpftBd,
                'sroi' => $depopSroiBd,
                'spft' => $depopSgpftBd,
                'lp' => $lp,
                'ship' => 0,
                'margin' => $depopMarginBd,
                'pushed_by' => null,
                'pushed_at' => null,
                'buyer_link' => null,
                'seller_link' => null,
            ];

            foreach (PricingMasterExtraChannels::rowsFor((string) $fullSku, (float) $lp, (float) $ship, (float) $temuShip) as $extraChannelRow) {
                $breakdownData[] = PricingMasterExtraChannels::breakdownRow($extraChannelRow, (string) $fullSku, (float) $lp);
            }
            // CJdropshipping / B2B: no price page — their SPRICE is the only thing stored (channel_sprices)
            foreach (PricingMasterExtraChannels::savedOnlyRowsFor((string) $fullSku, (float) $lp) as $savedOnlyRow) {
                $breakdownData[] = PricingMasterExtraChannels::breakdownRow($savedOnlyRow, (string) $fullSku, (float) $lp);
            }

            // Add AliExpress
            // Same as /aliexpress-pricing: keep-rate from marketplace_percentages (default 89%),
            // L30 from aliexpress_daily_data minus refund/return/cancel/closed orders,
            // price from aliexpress_pricing_prices (0 when the listing is offline), views from aliexpress_metric.
            $aeMarketplacePerc = MarketplacePercentage::query()
                ->whereRaw('LOWER(TRIM(marketplace)) = ?', ['aliexpress'])
                ->orderBy('id')->first();
            $aeMarginBd = ($aeMarketplacePerc && is_numeric($aeMarketplacePerc->percentage ?? null) && (float) $aeMarketplacePerc->percentage > 0)
                ? ((float) $aeMarketplacePerc->percentage / 100)
                : 0.89;
            $aePricingRowBd = null;
            $aeL30Bd = 0;
            $aeViewsBd = null;
            $aeOfflineBd = false;
            try {
                $aeSkuExact = static function ($v) {
                    $v = str_replace(["\xC2\xA0", "\xE2\x80\xAF", "\xA0"], ' ', trim((string) $v));
                    $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $v);

                    return strtoupper(preg_replace('/\s+/u', ' ', $clean !== false ? $clean : $v));
                };
                $aeKey = $aeSkuExact($fullSku);
                $aePricingRowBd = \App\Models\AliexpressPricingPrice::where('sku', $fullSku)->first()
                    ?? \App\Models\AliexpressPricingPrice::whereRaw('UPPER(TRIM(sku)) = ?', [$aeKey])->first();
                $aeL30Query = \App\Models\AliexpressDailyData::query()
                    ->whereRaw('UPPER(TRIM(sku_code)) = ?', [$aeKey])
                    ->where(function ($query) {
                        foreach (['refund', 'return', 'cancel', 'closed'] as $status) {
                            $query->whereRaw('LOWER(COALESCE(order_status, "")) NOT LIKE ?', ['%' . $status . '%']);
                        }
                    });
                $aeL30Bd = (int) ($aeL30Query->selectRaw('SUM(COALESCE(quantity, 0)) as l30')->value('l30') ?? 0);

                if (Schema::hasTable('aliexpress_metric')) {
                    $aeHasViews = Schema::hasColumn('aliexpress_metric', 'views');
                    $aeHasStatus = Schema::hasColumn('aliexpress_metric', 'listing_status');
                    $aeCols = ['sku'];
                    if ($aeHasViews) {
                        $aeCols[] = 'views';
                    }
                    if ($aeHasStatus) {
                        $aeCols[] = 'listing_status';
                    }
                    $aeStatus = '';
                    foreach (\App\Models\AliexpressMetric::query()->whereRaw('UPPER(TRIM(sku)) = ?', [$aeKey])->get($aeCols) as $aeMetric) {
                        if ($aeHasViews) {
                            $aeViewsBd = max((int) ($aeViewsBd ?? 0), (int) ($aeMetric->views ?? 0));
                        }
                        if ($aeHasStatus) {
                            $st = strtolower(trim((string) ($aeMetric->listing_status ?? '')));
                            if ($st !== '' && ($aeStatus === '' || $st === 'onselling')) {
                                $aeStatus = $st;
                            }
                        }
                    }
                    $aeOfflineBd = in_array($aeStatus, ['offline', 'service_delete'], true);
                }
            } catch (\Exception $e) {
                Log::warning('AliExpress breakdown data fetch skipped for SKU ' . $fullSku . ': ' . $e->getMessage());
            }
            $aePriceBd = ($aePricingRowBd && ! $aeOfflineBd) ? floatval($aePricingRowBd->price ?? 0) : 0;
            // /aliexpress-pricing shows whole-number GPFT%
            $aeGPFTBd  = $aePriceBd > 0 ? round((($aePriceBd * $aeMarginBd - $lp - $ship) / $aePriceBd) * 100) : 0;
            $aeNPFTBd  = $aeGPFTBd; // No ads for AliExpress
            $aeSuggestedBd = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            $aeBuyerLink = null;
            $aeSellerLink = null;
            try {
                $aeDataViewBd = \App\Models\AliexpressDataView::where('sku', $fullSku)->first();
                if ($aeDataViewBd) {
                    $val = is_array($aeDataViewBd->value) ? $aeDataViewBd->value : json_decode($aeDataViewBd->value, true);
                    if (is_array($val)) {
                        $aeSuggestedBd = [
                            'sprice' => floatval($val['SPRICE'] ?? 0),
                            'sgpft'  => floatval($val['SGPFT'] ?? 0),
                            'sroi'   => floatval($val['SROI'] ?? 0),
                            'spft'   => floatval($val['SPFT'] ?? 0),
                        ];
                    }
                }
                [$aeBuyerLink, $aeSellerLink] = $getListingLinks(\App\Models\AliexpressListingStatus::class, $fullSku);
            } catch (\Exception $e) {
                Log::warning('AliExpress DataView/ListingStatus fetch skipped for SKU ' . $fullSku . ': ' . $e->getMessage());
            }
            $hasAeData = $aePricingRowBd && ($aePriceBd > 0 || $aeL30Bd > 0);

            $breakdownData[] = [
                'marketplace' => 'AliExpress',
                'sku'         => $hasAeData ? $fullSku : 'Not Listed',
                'price'       => round($aePriceBd, 2),
                'views'       => $aeViewsBd,
                'l30'         => $aeL30Bd,
                'gpft'        => round($aeGPFTBd, 2),
                'ad'          => 0,
                'tacos_ch'    => $getChannelTACOS('Aliexpress'),
                'npft'        => round($aeNPFTBd, 2),
                'is_listed'   => $hasAeData ? true : false,
                'sprice'      => $aeSuggestedBd['sprice'],
                'sgpft'       => $aeSuggestedBd['sgpft'],
                'sroi'        => $aeSuggestedBd['sroi'],
                'spft'        => $aeSuggestedBd['spft'],
                'lp'          => $lp,
                'ship'        => $ship,
                // Shipping Master "Diff" column = Ship BB − Ship (null when either is missing).
                // Price Increase › Channels modal adds it to the AliExpress price for High Shipping channels.
                'ship_diff'   => $this->shippingMasterDiff($values, $productMaster),
                'margin'      => $aeMarginBd,
                'pushed_by'   => null,
                'pushed_at'   => null,
                'buyer_link'  => $aeBuyerLink,
                'seller_link' => $aeSellerLink,
            ];

            // Add Purchasing Power — exact same sources/formulas as /purchasing-power-pricing
            $ppMarketplacePercBd = MarketplacePercentage::where('marketplace', 'Purchase')->first();
            $ppMarginBd = $ppMarketplacePercBd ? ($ppMarketplacePercBd->percentage / 100) : 0.65;
            $ppProductBd = null;
            $ppL30Bd = 0;
            $ppPriceBd = 0.0;
            $ppBuyerLink = null;
            $ppSellerLink = null;
            try {
                $ppSkuUpper = strtoupper((string) $fullSku);
                $ppProductBd = \App\Models\PurchasingPowerProduct::whereRaw('UPPER(sku) = ?', [$ppSkuUpper])->first()
                    ?? \App\Models\PurchasingPowerProduct::where('sku', $fullSku)->first();
                // L30: same Pacific L30 window as /purchasing-power-pricing (not all-time)
                [$ppL30Start, $ppL30End] = \App\Http\Controllers\MarketPlace\PurchasingPowerController::purchasingPowerL30Window();
                [$ppFromUtc, $ppToUtc] = \App\Http\Controllers\MarketPlace\PurchasingPowerController::purchasingPowerUtcRange($ppL30Start, $ppL30End);
                $ppSalesSum = \App\Models\PurchasingPowerSale::query()
                    ->where(fn ($q) => \App\Http\Controllers\MarketPlace\PurchasingPowerController::applyPurchasingPowerSaleFilter($q))
                    ->whereRaw('UPPER(offer_sku) = ?', [$ppSkuUpper])
                    ->where('date_created', '>=', $ppFromUtc)
                    ->where('date_created', '<=', $ppToUtc)
                    ->sum('quantity');
                $ppL30Bd = $ppSalesSum !== null && $ppSalesSum !== ''
                    ? (int) $ppSalesSum
                    : (int) ($ppProductBd->m_l30 ?? 0);

                // Price: live PP MCM offer only — same resolveListedPrice as /purchasing-power-pricing
                $ppListingStatusBd = Schema::hasTable('purchasing_power_listing_statuses')
                    ? \App\Models\PurchasingPowerListingStatus::where('sku', $fullSku)->first()
                    : null;
                $ppResolvedBd = \App\Http\Controllers\MarketPlace\PurchasingPowerController::resolveListedPrice(
                    $ppProductBd,
                    \App\Http\Controllers\MarketPlace\PurchasingPowerController::productIsLiveOffer(
                        $ppProductBd,
                        \App\Http\Controllers\MarketPlace\PurchasingPowerController::latestMcmFreshAfter()
                    ),
                    \App\Http\Controllers\MarketPlace\PurchasingPowerController::isListingMarkedInactive($ppListingStatusBd)
                );
                $ppPriceBd = (float) ($ppResolvedBd['price'] ?? 0);
            } catch (\Exception $e) {
                Log::warning('PP breakdown data fetch skipped for SKU ' . $fullSku . ': ' . $e->getMessage());
            }
            // PP formulas use Ship BB (same as /purchasing-power-pricing, Amazon shape)
            $ppGPFTBd = $ppPriceBd > 0 ? (($ppPriceBd * $ppMarginBd - $lp - $shipBb) / $ppPriceBd) * 100 : 0;
            $ppNPFTBd = round($ppGPFTBd, 2); // Ads% = 0
            $ppSuggestedBd = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            try {
                $ppDataViewBd = \App\Models\PurchasingPowerDataView::where('sku', $fullSku)->first()
                    ?? \App\Models\PurchasingPowerDataView::whereRaw('UPPER(sku) = ?', [strtoupper((string) $fullSku)])->first();
                if ($ppDataViewBd) {
                    $val = is_array($ppDataViewBd->value) ? $ppDataViewBd->value : json_decode($ppDataViewBd->value, true);
                    if (is_array($val)) {
                        $ppSprice = floatval($val['SPRICE'] ?? 0);
                        // Recalc suggested metrics with Ship BB (same as PP pricing page)
                        $ppSgpft = $ppSprice > 0 ? (($ppSprice * $ppMarginBd - $lp - $shipBb) / $ppSprice) * 100 : floatval($val['SGPFT'] ?? 0);
                        $ppSroi = $lp > 0 && $ppSprice > 0
                            ? (($ppSprice * $ppMarginBd - $lp - $shipBb) / $lp) * 100
                            : floatval($val['SROI'] ?? 0);
                        $ppSuggestedBd = [
                            'sprice' => $ppSprice,
                            'sgpft'  => round($ppSgpft, 2),
                            'sroi'   => round($ppSroi, 2),
                            'spft'   => round($ppSgpft, 2), // SPFT = SGPFT (no ads)
                        ];
                        $ppBuyerLink = $val['buyer_link'] ?? null;
                        $ppSellerLink = $val['seller_link'] ?? null;
                    }
                }
            } catch (\Exception $e) {
                Log::warning('PP DataView fetch skipped for SKU ' . $fullSku . ': ' . $e->getMessage());
            }
            $hasPpData = ($ppPriceBd > 0 || $ppL30Bd > 0);

            $breakdownData[] = [
                'marketplace' => 'PPower',
                'sku'         => $hasPpData ? $fullSku : 'Not Listed',
                'price'       => round($ppPriceBd, 2),
                'views'       => null, // Purchasing Power has no views metric
                'l30'         => $ppL30Bd,
                'gpft'        => round($ppGPFTBd, 2),
                'ad'          => 0,
                'tacos_ch'    => 0,
                'npft'        => $ppNPFTBd,
                'is_listed'   => $hasPpData ? true : false,
                'sprice'      => $ppSuggestedBd['sprice'],
                'sgpft'       => $ppSuggestedBd['sgpft'],
                'sroi'        => $ppSuggestedBd['sroi'],
                'spft'        => $ppSuggestedBd['spft'],
                'lp'          => $lp,
                // Ship BB for PP GPFT/ROI and SP Apply: (SP × 1.15) − Ship BB.
                'ship'        => $shipBb,
                'margin'      => $ppMarginBd,
                'pushed_by'   => null,
                'pushed_at'   => null,
                'buyer_link'  => $ppBuyerLink,
                'seller_link' => $ppSellerLink,
            ];

            // TopDawg — same sources/formulas as /topdawg-pricing (API products + order L30)
            $tdMarginBd = 0.0;
            $tdPctRow = MarketplacePercentage::where('marketplace', 'TopDawg')->value('percentage');
            if ($tdPctRow !== null) {
                $tdMarginBd = ((float) $tdPctRow) / 100;
            }
            $tdNormBd = ShopifySku::normalizeSkuForShopifyLookup((string) $fullSku);
            $tdLookupBd = Schema::hasTable('topdawg_products')
                ? TopDawgProduct::buildLookupByNormalizedSku([$fullSku, $sku], false, true)
                : [];
            $tdProductBd = ($tdNormBd !== '' && isset($tdLookupBd[$tdNormBd])) ? $tdLookupBd[$tdNormBd] : null;
            $tdPriceBd = $tdProductBd ? floatval($tdProductBd->price ?? 0) : 0;
            $tdViewsBd = $tdProductBd ? intval($tdProductBd->views ?? 0) : null;
            $tdL30Bd = 0;
            if (Schema::hasTable('topdawg_order_metrics') && $tdNormBd !== '') {
                $tdL30Bd = $this->fetchTopDawgL30QtyForSku($fullSku);
            } else {
                $tdL30Bd = $tdProductBd ? intval($tdProductBd->r_l30 ?? 0) : 0;
            }
            // No ship — same as /topdawg-pricing
            $tdGPFTBd = $tdPriceBd > 0
                ? round((($tdPriceBd * $tdMarginBd - $lp) / $tdPriceBd) * 100, 2)
                : 0;
            $tdNPFTBd = $tdGPFTBd; // Ads% = 0
            $tdSuggestedBd = ['sprice' => 0, 'sgpft' => 0, 'sroi' => 0, 'spft' => 0];
            $tdBuyerLink = null;
            $tdSellerLink = null;
            if (Schema::hasTable('topdawg_data_views')) {
                $tdDataViewBd = TopDawgDataView::where('sku', $fullSku)->first()
                    ?? TopDawgDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim((string) $fullSku))])->first();
                if ($tdDataViewBd) {
                    $val = is_array($tdDataViewBd->value) ? $tdDataViewBd->value : json_decode($tdDataViewBd->value, true);
                    if (is_array($val)) {
                        $tdSprice = floatval($val['sprice'] ?? $val['SPRICE'] ?? 0);
                        $tdSgpft = $tdSprice > 0
                            ? round((($tdSprice * $tdMarginBd - $lp) / $tdSprice) * 100, 2)
                            : 0;
                        $tdSuggestedBd = [
                            'sprice' => $tdSprice,
                            'sgpft' => $tdSgpft,
                            'spft' => $tdSgpft, // SPFT = SGPFT (no ads)
                            'sroi' => ($lp > 0 && $tdSprice > 0)
                                ? round((($tdSprice * $tdMarginBd - $lp) / $lp) * 100, 2)
                                : 0,
                        ];
                        $tdBuyerLink = $val['buyer_link'] ?? null;
                        $tdSellerLink = $val['seller_link'] ?? null;
                    }
                }
            }
            $listingStateTd = strtolower(trim((string) ($tdProductBd->listing_state ?? '')));
            $isActiveTdListing = $tdProductBd && (
                ($listingStateTd === '' && !empty($tdProductBd->topdawg_listing_id ?? $tdProductBd->tdid))
                || in_array($listingStateTd, ['live', 'active'], true)
            );
            $hasTdData = $tdPriceBd > 0 || $tdL30Bd > 0 || $isActiveTdListing || ($tdSuggestedBd['sprice'] > 0);

            // Apply rule: SPRICE = (STD PRC × TopDawg marketplace%) − Ship (fallback channel price)
            $tdSpriceRate = $tdMarginBd > 0 ? $tdMarginBd : 0.80;
            $tdStdBase = (is_numeric($amazonStandardPrice) && (float) $amazonStandardPrice > 0)
                ? (float) $amazonStandardPrice
                : $tdPriceBd;
            if ($tdStdBase > 0) {
                $tdCalcFromStd = max(0.01, round(($tdStdBase * $tdSpriceRate) - $ship, 2));
                // Prefer freshly calculated STD rule over stale saved sprice when STD is present
                if (is_numeric($amazonStandardPrice) && (float) $amazonStandardPrice > 0) {
                    $tdSuggestedBd['sprice'] = $tdCalcFromStd;
                    if ($tdCalcFromStd > 0 && $tdMarginBd > 0) {
                        $tdSuggestedBd['sgpft'] = round((($tdCalcFromStd * $tdMarginBd - $lp) / $tdCalcFromStd) * 100, 2);
                        $tdSuggestedBd['spft'] = $tdSuggestedBd['sgpft'];
                        $tdSuggestedBd['sroi'] = $lp > 0
                            ? round((($tdCalcFromStd * $tdMarginBd - $lp) / $lp) * 100, 2)
                            : 0;
                    }
                } elseif (!($tdSuggestedBd['sprice'] > 0)) {
                    $tdSuggestedBd['sprice'] = $tdCalcFromStd;
                }
            }

            $breakdownData[] = [
                'marketplace' => 'TopDawg',
                // Keep full SKU so Apply/save works even when listing metrics are missing
                'sku'         => $fullSku,
                'price'       => round($tdPriceBd, 2),
                'views'       => $tdViewsBd,
                'l30'         => $tdL30Bd,
                'gpft'        => $tdGPFTBd,
                'ad'          => 0,
                'tacos_ch'    => 0,
                'npft'        => $tdNPFTBd,
                'is_listed'   => true, // always editable for STD Apply: (STD×0.80)−Ship
                'sprice'      => $tdSuggestedBd['sprice'],
                'sgpft'       => $tdSuggestedBd['sgpft'],
                'sroi'        => $tdSuggestedBd['sroi'],
                'spft'        => $tdSuggestedBd['spft'],
                'lp'          => $lp,
                // Product-master ship for Apply: (STD × marketplace%) − Ship
                'ship'        => $ship,
                'margin'      => $tdMarginBd,
                'pushed_by'   => null,
                'pushed_at'   => null,
                'buyer_link'  => $tdBuyerLink,
                'seller_link' => $tdSellerLink,
                'has_listing' => $hasTdData,
            ];

            // FBA row – same structure as other marketplaces (scoped to this SKU only)
            try {
                $baseSku = strtoupper(trim($fullSku));
                $fbaRow = FbaTable::query()
                    ->where(function ($q) use ($baseSku, $fullSku) {
                        $q->whereRaw('UPPER(TRIM(seller_sku)) = ?', [$baseSku])
                            ->orWhereRaw('UPPER(TRIM(seller_sku)) = ?', [$baseSku . ' FBA'])
                            ->orWhereRaw('UPPER(REPLACE(REPLACE(seller_sku, " FBA", ""), "FBA", "")) = ?', [$baseSku])
                            ->orWhere('seller_sku', 'LIKE', $fullSku . '%FBA%')
                            ->orWhere('seller_sku', 'LIKE', $fullSku . '%fba%');
                    })
                    ->where(function ($q) {
                        $q->where('seller_sku', 'LIKE', '%FBA%')->orWhere('seller_sku', 'LIKE', '%fba%');
                    })
                    ->first();
                if ($fbaRow) {
                    $fbaSellerSku = trim((string) ($fbaRow->seller_sku ?? ''));
                    $fbaSellerSkuUpper = strtoupper($fbaSellerSku);
                    $fbaPriceInfo = FbaPrice::whereRaw('UPPER(TRIM(seller_sku)) = ?', [$fbaSellerSkuUpper])->first()
                        ?? FbaPrice::whereRaw('UPPER(REPLACE(REPLACE(seller_sku, " FBA", ""), "FBA", "")) = ?', [$baseSku])->first();
                    $fbaMonthly = FbaMonthlySale::whereRaw('UPPER(TRIM(seller_sku)) = ?', [$fbaSellerSkuUpper])->first()
                        ?? FbaMonthlySale::whereRaw('UPPER(REPLACE(REPLACE(seller_sku, " FBA", ""), "FBA", "")) = ?', [$baseSku])->first();
                    $fbaReports = FbaReportsMaster::whereRaw('UPPER(TRIM(seller_sku)) = ?', [$fbaSellerSkuUpper])->first()
                        ?? FbaReportsMaster::whereRaw('UPPER(REPLACE(REPLACE(seller_sku, " FBA", ""), "FBA", "")) = ?', [$baseSku])->first();
                    $fbaManual = FbaManualData::whereRaw('UPPER(TRIM(sku)) = ?', [$fbaSellerSkuUpper])->first()
                        ?? FbaManualData::whereRaw('UPPER(TRIM(sku)) = ?', [$baseSku])->first();

                    $fbaPrice = $fbaPriceInfo ? floatval($fbaPriceInfo->price ?? 0) : 0;
                    $fbaL30 = $fbaMonthly ? ($fbaMonthly->l30_units ?? 0) : 0;
                    $fbaViews = ($fbaReports && $fbaReports->current_month_views !== null)
                        ? intval($fbaReports->current_month_views)
                        : null;

                    $sendCost = 0;
                    if ($fbaManual) {
                        $manualData = $fbaManual->data;
                        if (is_string($manualData)) {
                            $manualData = json_decode($manualData, true) ?? [];
                        }
                        if (is_array($manualData)) {
                            $shippingAmount = floatval($manualData['shipping_amount'] ?? 0);
                            $qtyInBox = floatval($manualData['quantity_in_each_box'] ?? 0);
                            if ($qtyInBox > 0) {
                                $sendCost = round($shippingAmount / $qtyInBox, 2);
                            }
                        }
                    }
                    $fbaFeeManual = 0;
                    if ($fbaManual && is_array($fbaManual->data ?? null)) {
                        $fbaFeeManual = floatval($fbaManual->data['fba_fee_manual'] ?? 0);
                    } elseif ($fbaManual && is_string($fbaManual->data ?? '')) {
                        $dec = json_decode($fbaManual->data, true);
                        $fbaFeeManual = is_array($dec) ? floatval($dec['fba_fee_manual'] ?? 0) : 0;
                    }
                    $fbaShip = app(FbaManualDataService::class)->calculateFbaShipCalculation(
                        $fbaRow->seller_sku ?? '',
                        $fbaFeeManual,
                        $sendCost
                    );

                    $amazonMarketplace = MarketplacePercentage::where('marketplace', 'Amazon')->first();
                    $fbaMargin = $amazonMarketplace ? ($amazonMarketplace->percentage / 100) : 0.80;
                    $fbaGPFT = $fbaPrice > 0 ? (($fbaPrice * $fbaMargin - $fbaShip - $lp) / $fbaPrice) * 100 : 0;
                    $fbaAD = 0;
                    $fbaNPFT = $fbaL30 == 0 ? $fbaGPFT : ($fbaGPFT - $fbaAD);

                    // FBA row: use SPRICE from FbaManualData (same as FBA page) so row shows saved/pushed value
                    $fbaSprice = 0;
                    if ($fbaManual) {
                        $dm = $fbaManual->data;
                        if (is_string($dm)) {
                            $dm = json_decode($dm, true) ?? [];
                        }
                        $dm = is_array($dm) ? $dm : [];
                        $fbaSprice = floatval($dm['s_price'] ?? $dm['S_Price'] ?? 0);
                    }
                    if ($fbaSprice > 0) {
                        $fbaSgpft = (($fbaSprice * $fbaMargin - $fbaShip - $lp) / $fbaSprice) * 100;
                        $fbaSpft = $fbaL30 == 0 ? $fbaSgpft : ($fbaSgpft - $fbaAD);
                        $fbaSroi = $lp > 0 ? (($fbaSprice * $fbaMargin - $lp - $fbaShip) / $lp) * 100 : 0;
                    } else {
                        $fbaSprice = $amazonSuggested['sprice'] ?? 0;
                        $fbaSgpft = $amazonSuggested['sgpft'] ?? 0;
                        $fbaSpft = $amazonSuggested['spft'] ?? 0;
                        $fbaSroi = $amazonSuggested['sroi'] ?? 0;
                    }

                    // Get LMP data for FBA SKU by matching base SKU (remove "FBA" suffix)
                    $baseSkuForLmp = strtoupper(preg_replace('/\s*FBA\s*/i', '', $fullSku));
                    $baseSkuForLmp = preg_replace('/\s+/', ' ', trim($baseSkuForLmp));
                    $fbaLmp = AmazonSkuCompetitor::getLowestPriceForSku($baseSkuForLmp, 'amazon');
                    $fbaLmpPrice = $fbaLmp ? AmazonSkuCompetitor::landedPrice($fbaLmp) : null;
                    $fbaLmpLink = ($fbaLmp && !empty($fbaLmp->product_link)) ? $fbaLmp->product_link : null;

                    $breakdownData[] = [
                        'marketplace' => 'FBA',
                        'sku' => $fullSku,
                        'price' => round($fbaPrice, 2),
                        'lmp_price' => $fbaLmpPrice,
                        'lmp_link' => $fbaLmpLink,
                        'views' => $fbaViews,
                        'l30' => $fbaL30,
                        'gpft' => round($fbaGPFT, 2),
                        'ad' => $fbaAD,
                        'tacos_ch' => 0,
                        'npft' => round($fbaNPFT, 2),
                        'is_listed' => true,
                        'sprice' => round($fbaSprice, 2),
                        'sgpft' => round($fbaSgpft, 2),
                        'sroi' => round($fbaSroi, 2),
                        'spft' => round($fbaSpft, 2),
                        'lp' => $lp,
                        'ship' => $fbaShip,
                        'margin' => $fbaMargin,
                        'pushed_by' => $amazonPushedBy ?? null,
                        'pushed_at' => $amazonPushedAt ?? null,
                        'buyer_link' => $amazonBuyerLink ?? null,
                        'seller_link' => $amazonSellerLink ?? null,
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('FBA row skipped in breakdown for SKU ' . $fullSku . ': ' . $e->getMessage());
            }

            // Attach channel Ads%, NPFT = GPFT − Ads%, and channel-relevant LMP price
            $amazonLmpPrice = $resolveAmazonLmpPrice($fullSku);
            $ebayLmpPrice = $resolveEbayLmpPrice($fullSku);
            if ($ebayLmpPrice === null) {
                foreach (EbaySkuCompetitor::resolveLookupKeys($fullSku) as $ebayKey) {
                    $ebayLmpPrice = $resolveEbayLmpPrice($ebayKey);
                    if ($ebayLmpPrice !== null) {
                        break;
                    }
                }
            }
            $googleLmpPrice = $resolveGoogleLmpPrice($fullSku);
            $bestbuyLmpPrice = $resolveBestbuyLmpPrice($fullSku);
            if ($bestbuyLmpPrice === null) {
                foreach (BestbuySkuCompetitor::resolveLookupKeys($fullSku) as $bbKey) {
                    $bestbuyLmpPrice = $resolveBestbuyLmpPrice($bbKey);
                    if ($bestbuyLmpPrice !== null) {
                        break;
                    }
                }
            }
            $macyLmpPrice = $resolveMacyLmpPrice($fullSku);
            if ($macyLmpPrice === null) {
                foreach (MacySkuCompetitor::resolveLookupKeys($fullSku) as $macyKey) {
                    $macyLmpPrice = $resolveMacyLmpPrice($macyKey);
                    if ($macyLmpPrice !== null) {
                        break;
                    }
                }
            }
            $reverbLmpPrice = $resolveReverbLmpPrice($fullSku);
            if ($reverbLmpPrice === null) {
                foreach (ReverbSkuCompetitor::resolveLookupKeys($fullSku) as $reverbKey) {
                    $reverbLmpPrice = $resolveReverbLmpPrice($reverbKey);
                    if ($reverbLmpPrice !== null) {
                        break;
                    }
                }
            }
            $temuLmpPrice = $resolveTemuLmpPrice($fullSku);
            $tiktokLmpPrice = $resolveTiktokLmpPrice($fullSku);

            // Buyer / Seller links that nobody saved on the channel's listing page: build them from the listing id the
            // app already knows (ASIN, eBay item id, Temu goods id). A saved link always wins; built ones are flagged *_auto.
            $autoLinkIds = [
                'amazon' => $amazonData->asin ?? null,
                'fba' => $amazonData->asin ?? null,
                'ebay1' => $ebayData->item_id ?? null,
                'ebay2' => $ebay2Data->item_id ?? null,
                'ebay3' => $ebay3Data->item_id ?? null,
            ];
            foreach ($breakdownData as &$linkRow) {
                $lk = strtolower(trim((string) ($linkRow['marketplace'] ?? '')));
                $id = $autoLinkIds[$lk] ?? (in_array($lk, ['temu', 'temu2'], true) ? ($linkRow['goods_id'] ?? null) : null);
                $id = trim((string) $id);
                if ($id === '' || ! preg_match('/^[A-Za-z0-9._-]+$/', $id)) {
                    continue;
                }
                if ($lk === 'amazon' || $lk === 'fba') {
                    $buyer = 'https://www.amazon.com/dp/' . $id;
                    $seller = 'https://sellercentral.amazon.com/myinventory/inventory?fulfilledBy=all&page=1&pageSize=25&searchField=all&searchTerm=' . $id . '&status=all';
                } elseif (in_array($lk, ['ebay1', 'ebay2', 'ebay3'], true)) {
                    $buyer = 'https://www.ebay.com/itm/' . $id;
                    $seller = 'https://www.ebay.com/sh/lst/active?keyword=' . $id . '&action=search';
                } else { // Temu / Temu2
                    $buyer = 'https://www.temu.com/goods.html?_bg_fs=1&goods_id=' . $id;
                    $seller = 'https://seller.temu.com/product-info.html?add_method=1&click_type=1&goods_id=' . $id;
                }
                if (empty($linkRow['buyer_link'])) {
                    $linkRow['buyer_link'] = $buyer;
                    $linkRow['buyer_link_auto'] = true;
                }
                if (empty($linkRow['seller_link'])) {
                    $linkRow['seller_link'] = $seller;
                    $linkRow['seller_link_auto'] = true;
                }
            }
            unset($linkRow);

            foreach ($breakdownData as &$row) {
                $mp = strtolower(trim((string) ($row['marketplace'] ?? '')));
                $gpftPct = (float) ($row['gpft'] ?? 0);

                // TikTok: SKU TACOS; Temu: aggregate Ads% (/temu-decrease);
                // Reverb: channel Ads% (Bump ÷ L30 Sales) — PFT = GPFT − Ads% (/reverb-pricing);
                // Temu2/Doba/PPower: Ads% = 0; else channel Ads% from AMM
                if ($mp === 'tiktok') {
                    $adsPct = (float) ($row['tacos_ch'] ?? $row['ad'] ?? 0);
                    $row['ad'] = $adsPct;
                    $row['tacos_ch'] = $adsPct;
                    $row['npft'] = round($gpftPct - $adsPct, 2);
                } elseif ($mp === 'temu') {
                    // Every row: aggregate Ads% (~2.6%) — same as /temu-decrease ADS% column (badgeAvgAds)
                    // Keep 100% when already set (spend > 0, L30 = 0)
                    $adsPct = (float) ($row['ad'] ?? $row['tacos_ch'] ?? 0);
                    if ($adsPct != 100 && empty($row['ads_locked'])) {
                        $adsPct = round($this->resolveTemuAggregateAdsPercent('L30'), 2);
                    }
                    $row['ad'] = $adsPct;
                    $row['tacos_ch'] = $adsPct;
                    $row['npft'] = ($adsPct == 100)
                        ? round($gpftPct, 2)
                        : round($gpftPct - $adsPct, 2);
                } elseif ($mp === 'reverb') {
                    $adsPct = (float) $getChannelAdsPercent('Reverb');
                    $row['ad'] = $adsPct;
                    $row['tacos_ch'] = $adsPct;
                    $row['npft'] = round($gpftPct - $adsPct, 2);
                    $sgpftVal = (float) ($row['sgpft'] ?? 0);
                    $spriceVal = (float) ($row['sprice'] ?? 0);
                    if ($spriceVal > 0 || $sgpftVal != 0) {
                        $row['spft'] = round($sgpftVal - $adsPct, 2);
                    }
                } elseif (in_array($mp, ['ebay', 'ebay1', 'ebaytwo', 'ebay2', 'ebaythree', 'ebay3'], true)) {
                    // Channel Ads% on every row — same as /ebay-tabulator-view (+ ebay2/ebay3)
                    $cmc = app(ChannelMasterController::class);
                    if (in_array($mp, ['ebaytwo', 'ebay2'], true)) {
                        $adsPct = (float) app(\App\Http\Controllers\MarketPlace\EbayTwoController::class)->tabulatorChannelAdsPercent();
                    } elseif (in_array($mp, ['ebaythree', 'ebay3'], true)) {
                        $adsPct = method_exists($cmc, 'getEbaythreeMasterAdsPercent')
                            ? (float) $cmc->getEbaythreeMasterAdsPercent()
                            : 0.0;
                    } else {
                        $adsPct = (float) app(\App\Http\Controllers\MarketPlace\EbayController::class)->tabulatorChannelAdsPercent();
                    }
                    $row['ad'] = $adsPct;
                    $row['tacos_ch'] = $adsPct;
                    $row['npft'] = round($gpftPct - $adsPct, 2);
                    $sgpftVal = (float) ($row['sgpft'] ?? 0);
                    $spriceVal = (float) ($row['sprice'] ?? 0);
                    if ($spriceVal > 0 || $sgpftVal != 0) {
                        $row['spft'] = round($sgpftVal - $adsPct, 2);
                    }
                } elseif ($mp === 'temu2' && !empty($row['ads_locked'])) {
                    // Temu 2: channel Ads% from /new-temu2 (temu2 ads spend ÷ temu2 order sales)
                    $adsPct = (float) ($row['ad'] ?? 0);
                    $row['ad'] = $adsPct;
                    $row['tacos_ch'] = $adsPct;
                    $row['npft'] = round($gpftPct - $adsPct, 2);
                } elseif (in_array($mp, ['macy', 'macys', 'bestbuy', 'bestbuyusa', 'aliexpress', 'temu2', 'doba', 'doba pre-paid', 'ppower', 'purchasingpower', 'purchase', 'topdawg', 'shein', 'faire', 'depop', 'vinted', 'instagram shop', 'wayfair', 'temu 3', 'alibaba', 'mercari w ship', 'mercari w/o ship', 'fb marketplace', 'pls', 'newegg', 'walmart'], true)) {
                    // Temu2 / Doba / PPower / TopDawg / Shein / Faire: no ads (match channel pricing pages)
                    $row['ad'] = 0;
                    $row['tacos_ch'] = 0;
                    $row['npft'] = round($gpftPct, 2);
                    // TopDawg / Faire keep product-master ship for SP Apply only.
                    // PPower GPFT/ROI use Ship BB (same as /purchasing-power-pricing).
                } elseif (in_array($mp, ['tiktok2', 'tiktok 2'], true) && !empty($row['ads_locked'])) {
                    // TikTok 2: per-SKU TACOS% from /tiktok-2-pricing (already on the row)
                    $adsPct = (float) ($row['tacos_ch'] ?? 0);
                    $row['ad'] = $adsPct;
                    $row['tacos_ch'] = $adsPct;
                    $row['npft'] = round($gpftPct - $adsPct, 2);
                } elseif (in_array($mp, ['tiktok2', 'tiktok 2'], true)) {
                    // TikTok 2: same as Amazon — product-master ship already on row; Ads% from AMM;
                    // NPFT/SPFT = GPFT/SGPFT − Ads when L30 > 0
                    $adsPct = (float) $getChannelAdsPercent($row['marketplace'] ?? 'TikTok 2');
                    $row['ad'] = $adsPct;
                    $row['tacos_ch'] = $adsPct;
                    $l30Row = (int) ($row['l30'] ?? 0);
                    $row['npft'] = $l30Row == 0
                        ? round($gpftPct, 2)
                        : round($gpftPct - $adsPct, 2);
                    $sgpftVal = (float) ($row['sgpft'] ?? 0);
                    $spriceVal = (float) ($row['sprice'] ?? 0);
                    if ($spriceVal > 0 || $sgpftVal != 0) {
                        $row['spft'] = $l30Row == 0
                            ? round($sgpftVal, 2)
                            : round($sgpftVal - $adsPct, 2);
                    }
                } elseif ($mp === 'amazon') {
                    // Ads% / NPFT% already set from /amazon-tabulator-view source above
                    $adsPct = (float) ($row['ad'] ?? 0);
                    $row['tacos_ch'] = $adsPct;
                    $row['npft'] = round($gpftPct - $adsPct, 2);
                } else {
                    $adsPct = (float) $getChannelAdsPercent($row['marketplace'] ?? '');
                    $row['tacos_ch'] = $adsPct;
                    $row['npft'] = round($gpftPct - $adsPct, 2);
                }

                $lmpChannel = null;
                $lmpPrice = null;
                if ($mp === 'amazon') {
                    // L1 LMP across the Sku Link LMP group, ignored ASINs skipped — same as /amazon-tabulator-view
                    $lmpChannel = 'amazon';
                    $lmpSvc = app(LmpSkuGroupService::class);
                    $lmpSvc->prepareForSkus([$fullSku]);
                    $lmpGroup = $lmpSvc->groupContaining((string) $fullSku);
                    $lmpPrice = AmazonSkuCompetitor::lowestLandedForSkuGroup($lmpGroup ?: [$fullSku], 'amazon');
                } elseif ($mp === 'fba') {
                    $lmpChannel = 'amazon';
                    $rowSku = ($row['sku'] ?? null) && ($row['sku'] !== 'Not Listed') ? $row['sku'] : $fullSku;
                    $lmpPrice = $resolveAmazonLmpPrice($rowSku) ?? $amazonLmpPrice;
                } elseif (in_array($mp, ['ebay', 'ebay1', 'ebaytwo', 'ebay2', 'ebaythree', 'ebay3'], true)) {
                    $lmpChannel = 'ebay';
                    $rowSku = ($row['sku'] ?? null) && ($row['sku'] !== 'Not Listed') ? $row['sku'] : $fullSku;
                    // Same merge as /ebay-tabulator-view: Sku Link LMP group, ignored item ids, pack family, landed total
                    $lmpPrice = $this->ebayLinkedGroupLmpPrice((string) $rowSku, (string) $fullSku);
                } elseif ($mp === 'google') {
                    $lmpChannel = 'google';
                    $lmpPrice = $googleLmpPrice;
                } elseif (in_array($mp, ['bestbuy', 'bestbuyusa'], true)) {
                    $lmpChannel = 'bestbuy';
                    $rowSku = ($row['sku'] ?? null) && ($row['sku'] !== 'Not Listed') ? $row['sku'] : $fullSku;
                    $lmpPrice = $resolveBestbuyLmpPrice($rowSku);
                    if ($lmpPrice === null) {
                        foreach (BestbuySkuCompetitor::resolveLookupKeys($rowSku, $fullSku) as $bbKey) {
                            $lmpPrice = $resolveBestbuyLmpPrice($bbKey);
                            if ($lmpPrice !== null) {
                                break;
                            }
                        }
                    }
                    if ($lmpPrice === null) {
                        $lmpPrice = $bestbuyLmpPrice;
                    }
                } elseif (in_array($mp, ['macy', 'macys'], true)) {
                    $lmpChannel = 'macy';
                    $rowSku = ($row['sku'] ?? null) && ($row['sku'] !== 'Not Listed') ? $row['sku'] : $fullSku;
                    $lmpPrice = $resolveMacyLmpPrice($rowSku);
                    if ($lmpPrice === null) {
                        foreach (MacySkuCompetitor::resolveLookupKeys($rowSku, $fullSku) as $macyKey) {
                            $lmpPrice = $resolveMacyLmpPrice($macyKey);
                            if ($lmpPrice !== null) {
                                break;
                            }
                        }
                    }
                    if ($lmpPrice === null) {
                        $lmpPrice = $macyLmpPrice;
                    }
                } elseif ($mp === 'reverb') {
                    $lmpChannel = 'reverb';
                    $rowSku = ($row['sku'] ?? null) && ($row['sku'] !== 'Not Listed') ? $row['sku'] : $fullSku;
                    $lmpPrice = $resolveReverbLmpPrice($rowSku);
                    if ($lmpPrice === null) {
                        foreach (ReverbSkuCompetitor::resolveLookupKeys($rowSku, $fullSku) as $reverbKey) {
                            $lmpPrice = $resolveReverbLmpPrice($reverbKey);
                            if ($lmpPrice !== null) {
                                break;
                            }
                        }
                    }
                    if ($lmpPrice === null) {
                        $lmpPrice = $reverbLmpPrice;
                    }
                } elseif (in_array($mp, ['temu', 'temu2'], true)) {
                    // Same temu_lmp source used by /temu-decrease and /temu2-decrease
                    $lmpChannel = 'temu';
                    $rowSku = ($row['sku'] ?? null) && ($row['sku'] !== 'Not Listed') ? $row['sku'] : $fullSku;
                    $lmpPrice = $resolveTemuLmpPrice($rowSku) ?? $temuLmpPrice;
                    // /new-temuone & /new-temu2 show the recovery price of the LMP (85%, +$2.99 when ≤ $27)
                    if (!empty($row['ads_locked'])) {
                        $lmpPrice = $this->temuLmpRecoveryPriceForCvr($lmpPrice);
                    }
                } elseif (in_array($mp, ['tiktok', 'tiktok2', 'tiktok 2'], true)) {
                    // Same tiktok_sku_competitors + Sku Link LMP groups as /tiktok-pricing
                    $lmpChannel = 'tiktok';
                    $rowSku = ($row['sku'] ?? null) && ($row['sku'] !== 'Not Listed') ? $row['sku'] : $fullSku;
                    $lmpPrice = $resolveTiktokLmpPrice($rowSku) ?? $tiktokLmpPrice;
                } elseif ($mp === 'aliexpress') {
                    // Same aliexpress_lmp_data_sheet store as /aliexpress-lmp
                    $lmpChannel = 'aliexpress';
                    $rowSku = ($row['sku'] ?? null) && ($row['sku'] !== 'Not Listed') ? $row['sku'] : $fullSku;
                    $lmpPrice = $resolveAliexpressLmpPrice($rowSku);
                }

                $row['lmp_channel'] = $lmpChannel;
                $row['lmp_price'] = $lmpPrice;
                // Same SKU-level STANDARD_PRICE (SP / STD PRC) on every marketplace row
                $row['standard_price'] = $amazonStandardPrice;
            }
            unset($row);

            // Attach push history (date / price / user) per marketplace for OV L30 History column
            $this->enrichBreakdownPushHistory($breakdownData, $fullSku);

            // Rating + review count per channel for the OV L30 "Review" column
            $this->enrichBreakdownReviews($breakdownData, $fullSku);

            Log::info('Total marketplaces: ' . count($breakdownData));

            $this->snapshotChannelL30($breakdownData, $fullSku);

            return response()->json($breakdownData);
            
        } catch (\Exception $e) {
            Log::error('Error fetching breakdown data for SKU ' . $sku . ': ' . $e->getMessage());
            Log::error('Stack trace: ' . $e->getTraceAsString());
            return response()->json(['error' => 'Failed to fetch breakdown data'], 500);
        }
    }

    /**
     * Save a new remark for a SKU
     */
    public function saveRemark(Request $request)
    {
        try {
            $request->validate([
                'sku' => 'required|string',
                'remark' => 'required|string|max:200',
            ]);

            $remark = CvrRemark::create([
                'sku' => $request->sku,
                'remark' => $request->remark,
                'user_id' => auth()->id(),
                'is_solved' => false,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Remark saved successfully',
                'remark' => $remark->load('user'),
            ]);
        } catch (\Exception $e) {
            Log::error('Error saving CVR remark: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to save remark'], 500);
        }
    }

    /**
     * Get remark history for a SKU
     */
    public function getRemarkHistory($sku)
    {
        try {
            $remarks = CvrRemark::where('sku', $sku)
                ->with('user')
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function($remark) {
                    return [
                        'id' => $remark->id,
                        'remark' => $remark->remark,
                        'user_name' => $remark->user ? $remark->user->name : 'Unknown',
                        'is_solved' => $remark->is_solved,
                        'created_at' => $remark->created_at->format('Y-m-d H:i:s'),
                    ];
                });

            return response()->json($remarks);
        } catch (\Exception $e) {
            Log::error('Error fetching remark history for SKU ' . $sku . ': ' . $e->getMessage());
            return response()->json(['error' => 'Failed to fetch remark history'], 500);
        }
    }

    /**
     * Get latest remark for a SKU
     */
    public function getLatestRemark($sku)
    {
        try {
            $remark = CvrRemark::where('sku', $sku)
                ->latest()
                ->first();

            if ($remark) {
                return response()->json([
                    'remark' => $remark->remark,
                    'user_name' => $remark->user ? $remark->user->name : 'Unknown',
                    'created_at' => $remark->created_at->format('Y-m-d H:i:s'),
                    'is_solved' => $remark->is_solved,
                ]);
            }

            return response()->json(null);
        } catch (\Exception $e) {
            Log::error('Error fetching latest remark for SKU ' . $sku . ': ' . $e->getMessage());
            return response()->json(['error' => 'Failed to fetch latest remark'], 500);
        }
    }

    /**
     * Toggle solved status for a remark
     */
    public function toggleRemarkSolved(Request $request, $id)
    {
        try {
            $remark = CvrRemark::findOrFail($id);
            $remark->is_solved = !$remark->is_solved;
            $remark->save();

            return response()->json([
                'success' => true,
                'is_solved' => $remark->is_solved,
            ]);
        } catch (\Exception $e) {
            Log::error('Error toggling remark solved status: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to update remark'], 500);
        }
    }

    /**
     * Get Amazon SPRICE table data (from amazon_data_view only)
     */
    public function getAmazonSpriceTableData(Request $request)
    {
        $rows = [];
        $amazonViews = AmazonDataView::orderBy('sku')->get();
        $amazonMarketplace = MarketplacePercentage::where('marketplace', 'Amazon')->first();
        $defaultMargin = $amazonMarketplace ? ($amazonMarketplace->percentage / 100) : 0.80;

        foreach ($amazonViews as $av) {
            $val = is_array($av->value) ? $av->value : (json_decode($av->value ?? '{}', true) ?? []);
            $sprice = isset($val['SPRICE']) ? floatval($val['SPRICE']) : null;
            if ($sprice === null || $sprice <= 0) {
                continue;
            }
            $rows[] = [
                'sku' => $av->sku,
                'sprice' => round($sprice, 2),
                'sgpft' => isset($val['SGPFT']) ? round(floatval($val['SGPFT']), 2) : null,
                'spft' => isset($val['SPFT']) ? round(floatval($val['SPFT']), 2) : null,
                'sroi' => isset($val['SROI']) ? round(floatval($val['SROI']), 2) : null,
                'amazon_margin' => $defaultMargin,
                'avg_pft' => null,
                'updated_at' => $av->updated_at?->toDateTimeString(),
            ];
        }

        return response()->json([
            'success' => true,
            'data' => $rows,
            'count' => count($rows),
        ]);
    }

    /**
     * Build a continuous daily chart series for the selected window.
     * Missing snapshot days are forward-filled from the last known value (0 if none yet).
     *
     * @param  array<string, float>  $byDateKey  map of Y-m-d => value
     * @return array<int, array{date: string, value: float}>
     */
    /**
     * Latest audit history rows keyed by SKU — same source as /amz-cvr-issues.
     *
     * @param  list<string>  $skus
     * @return array<string, list<array<string, mixed>>>
     */
    private function amzCvrAuditHistoryBySku(array $skus): array
    {
        if ($skus === [] || ! Schema::hasTable('amz_cvr_audit_histories')) {
            return [];
        }

        try {
            $grouped = [];
            AmzCvrAuditHistory::query()
                ->whereIn('sku', $skus)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get()
                ->each(function (AmzCvrAuditHistory $row) use (&$grouped) {
                    $sku = trim((string) $row->sku);
                    if ($sku === '') {
                        return;
                    }
                    if (! isset($grouped[$sku])) {
                        $grouped[$sku] = [];
                    }
                    if (count($grouped[$sku]) >= 10) {
                        return;
                    }
                    $dt = $row->created_at;
                    $grouped[$sku][] = [
                        'id' => (int) $row->id,
                        'sku' => (string) $row->sku,
                        'user' => (string) ($row->user_name ?: 'Unknown'),
                        'user_id' => $row->user_id ? (int) $row->user_id : null,
                        'task_count' => (int) $row->task_count,
                        'cvr_l30' => $row->cvr_l30 !== null ? round((float) $row->cvr_l30, 2) : null,
                        'date_key' => $dt ? $dt->format('Y-m-d') : '',
                        'date_label' => $dt ? strtoupper($dt->format('j M')) : '',
                        'created_at' => $dt ? $dt->toIso8601String() : null,
                        'sort_ts' => $dt ? $dt->getTimestamp() : 0,
                    ];
                });

            foreach ($grouped as $sku => $rows) {
                usort($grouped[$sku], static function (array $a, array $b): int {
                    return ((int) ($b['sort_ts'] ?? 0)) <=> ((int) ($a['sort_ts'] ?? 0))
                        ?: ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
                });
            }

            return $grouped;
        } catch (\Throwable $e) {
            Log::warning('Price Increase: failed loading amz CVR audit history', [
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Build a calendar-day series for charts.
     * - Days with no datapoint are null (not fake 0) — avoids LOWEST=0 artifacts
     * - When $forwardFill is true, missing days after the first point keep last-known
     * - When false (sparse snapshot metrics), only real datapoints are plotted
     *
     * @param  array<string, float|int>  $byDateKey
     * @return list<array{date: string, value: float|null}>
     */
    private function fillDailyChartSeries(array $byDateKey, int $days, bool $forwardFill = true): array
    {
        $tz = 'America/Los_Angeles';
        $end = now($tz)->startOfDay();
        if ($days > 0) {
            // Inclusive window: "30 Days" is today plus the 29 days before it, not 31 dates.
            $start = $end->copy()->subDays($days - 1);
        } else {
            $keys = array_keys($byDateKey);
            sort($keys);
            $start = !empty($keys)
                ? Carbon::parse($keys[0], $tz)->startOfDay()
                : $end->copy();
        }

        $out = [];
        $last = null;
        $hasAny = false;
        $windowStart = $start->toDateString();
        if ($forwardFill) {
            $priorDate = null;
            foreach ($byDateKey as $date => $val) {
                if (! is_numeric($val) || (string) $date >= $windowStart) {
                    continue;
                }
                if ($priorDate === null || (string) $date > $priorDate) {
                    $priorDate = (string) $date;
                    $last = (float) $val;
                    $hasAny = true;
                }
            }
        }
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $key = $d->toDateString();
            if (array_key_exists($key, $byDateKey)) {
                $last = (float) $byDateKey[$key];
                $hasAny = true;
                $out[] = [
                    'date' => $d->format('M j'),
                    'value' => $last,
                ];
                continue;
            }
            $out[] = [
                'date' => $d->format('M j'),
                'value' => ($forwardFill && $hasAny) ? (float) $last : null,
            ];
        }

        return $out;
    }

    /**
     * Channel key used by the history tables / charts ("Mercari w Ship" -> "mercariwship", "Ebay" -> "ebay1" ...).
     */
    private function channelHistoryKey(string $marketplace): string
    {
        $key = strtolower(preg_replace('/\s+/', '', $marketplace));

        return match ($key) {
            'ebay', 'ebayone' => 'ebay1',
            'ebaytwo' => 'ebay2',
            'ebaythree' => 'ebay3',
            'macys' => 'macy',
            'bestbuyusa' => 'bestbuy',
            'shopifyb2c', 'sb2c' => 'shopify',
            'shopifyb2b' => 'sb2b',
            'purchasingpower', 'purchase' => 'ppower',
            default => $key,
        };
    }

    /**
     * Remember today's L30 for every channel row of the breakdown (one row per SKU / channel / day),
     * so the L30 history dot has a real series for every channel — not only those with a daily table.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function snapshotChannelL30(array $rows, string $sku): void
    {
        try {
            if (! Schema::hasTable('channel_l30_histories')) {
                return;
            }
            $skuStore = strtoupper(trim($sku));
            $today = now('America/Los_Angeles')->toDateString();
            $now = now();
            $payload = [];
            foreach ($rows as $row) {
                $listed = ! (($row['is_listed'] ?? true) === false || ($row['is_listed'] ?? true) === 0);
                $mp = $this->channelHistoryKey((string) ($row['marketplace'] ?? ''));
                if ($mp === '' || ! $listed) {
                    continue;
                }
                $payload[$mp] = [
                    'sku' => $skuStore,
                    'marketplace' => $mp,
                    'record_date' => $today,
                    'l30' => max(0, (int) ($row['l30'] ?? 0)),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            if ($payload) {
                DB::table('channel_l30_histories')->upsert(
                    array_values($payload),
                    ['sku', 'marketplace', 'record_date'],
                    ['l30', 'updated_at']
                );
            }
        } catch (\Throwable $e) {
            Log::warning('snapshotChannelL30 failed for ' . $sku . ': ' . $e->getMessage());
        }
    }

    /**
     * Per-channel L30 history for the L30 dot in the SKU modal.
     * Daily series come from the channel's own SKU daily table when it has one (older days),
     * and from channel_l30_histories (written on every modal load) for every channel.
     */
    public function getChannelL30ChartData(Request $request)
    {
        $sku = preg_replace('/\s+/', ' ', trim((string) $request->input('sku', '')));
        $mp = $this->channelHistoryKey((string) $request->input('marketplace', ''));
        $days = (int) $request->input('days', 30);
        $current = $request->input('current_value');

        if ($sku === '' || $mp === '') {
            return response()->json(['success' => false, 'message' => 'SKU and marketplace are required'], 400);
        }
        if ($days > 0 && $days < 7) {
            $days = 7;
        }

        $tz = 'America/Los_Angeles';
        $end = now($tz)->toDateString();
        $start = $days > 0 ? now($tz)->subDays($days)->toDateString() : null;
        $skuUpper = strtoupper(trim($sku));
        $byDate = [];

        // [table, channel filter, json keys / columns that hold the L30 units]
        $source = match ($mp) {
            'ebay1' => ['ebay_sku_daily_data', null, ['ebay_l30']],
            'ebay2' => ['ebay2_sku_daily_data', null, ['ebay_l30']],
            'ebay3' => ['ebay3_sku_daily_data', null, ['ebay_l30']],
            'tiktok' => ['tiktok_sku_daily_data', 'tiktok', ['tt_l30']],
            'temu' => ['temu_sku_daily_data', null, ['temu_l30']],
            'reverb' => ['reverb_sku_daily_data', null, ['rv_l30']],
            'fba' => ['fba_sku_daily_data', null, ['l30_units']],
            default => null,
        };

        try {
            if ($source && Schema::hasTable($source[0])) {
                [$table, $channel, $keys] = $source;
                $q = DB::table($table)
                    ->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])
                    ->where('record_date', '<=', $end)
                    ->orderBy('record_date', 'asc');
                if ($start) {
                    $q->where('record_date', '>=', $start);
                }
                if ($channel !== null && Schema::hasColumn($table, 'channel')) {
                    $q->where('channel', $channel);
                }
                foreach ($q->get() as $record) {
                    $json = is_array($record->daily_data ?? null)
                        ? $record->daily_data
                        : (json_decode((string) ($record->daily_data ?? ''), true) ?: []);
                    $val = null;
                    foreach ($keys as $k) {
                        if (isset($json[$k]) && is_numeric($json[$k])) {
                            $val = (float) $json[$k];
                            break;
                        }
                        if (isset($record->{$k}) && is_numeric($record->{$k})) {
                            $val = (float) $record->{$k};
                            break;
                        }
                    }
                    if ($val !== null) {
                        $byDate[Carbon::parse($record->record_date)->toDateString()] = $val;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('channel L30 daily table read failed: ' . $e->getMessage());
        }

        // Snapshots written by the modal (override daily-table values for the same day)
        if (Schema::hasTable('channel_l30_histories')) {
            $q = DB::table('channel_l30_histories')
                ->where('sku', $skuUpper)
                ->where('marketplace', $mp)
                ->where('record_date', '<=', $end)
                ->orderBy('record_date', 'asc');
            if ($start) {
                $q->where('record_date', '>=', $start);
            }
            foreach ($q->get(['record_date', 'l30']) as $r) {
                $byDate[Carbon::parse($r->record_date)->toDateString()] = (float) $r->l30;
            }
        }

        // Today = the value shown in the cell
        if (is_numeric($current)) {
            $byDate[now($tz)->toDateString()] = (float) $current;
        }

        if (empty($byDate)) {
            return response()->json(['success' => true, 'data' => [], 'marketplace' => $mp, 'metric' => 'channel_l30']);
        }

        return response()->json([
            'success' => true,
            // Real data points only; days we never recorded stay empty instead of inventing a flat line
            'data' => $this->fillDailyChartSeries($byDate, $days, false),
            'marketplace' => $mp,
            'metric' => 'channel_l30',
        ]);
    }

    /**
     * Per-channel Price / NPFT% / NROI% history for OV L30 + cost-calculator dots.
     * Uses each channel's SKU daily snapshot (not blended avg_price).
     * NPFT/NROI series are derived from historical listing prices × current LP/ship/margin/Ads%.
     */
    public function getChannelPriceChartData(Request $request)
    {
        $sku = preg_replace('/\s+/', ' ', trim((string) $request->input('sku', '')));
        $marketplace = strtolower(preg_replace('/\s+/', '', (string) $request->input('marketplace', '')));
        $days = (int) $request->input('days', 30);
        $currentPrice = $request->input('current_price');
        $metric = strtolower(trim((string) $request->input('metric', 'price')));
        if (! in_array($metric, ['price', 'npft', 'nroi'], true)) {
            $metric = 'price';
        }
        $currentMetricValue = $request->input('current_value');

        if ($sku === '' || $marketplace === '') {
            return response()->json(['success' => false, 'message' => 'SKU and marketplace are required'], 400);
        }

        // Normalize aliases used by OV L30 breakdown rows
        $marketplace = match ($marketplace) {
            'ebay', 'ebayone' => 'ebay1',
            'ebaytwo' => 'ebay2',
            'ebaythree' => 'ebay3',
            'macys' => 'macy',
            'bestbuyusa' => 'bestbuy',
            'shopifyb2c', 'sb2c' => 'shopify',
            'shopifyb2b' => 'sb2b',
            'purchasingpower', 'purchase' => 'ppower',
            default => $marketplace,
        };

        if ($days > 0 && $days < 7) {
            $days = 7;
        }

        $seedPrice = is_numeric($currentPrice) ? (float) $currentPrice : null;
        $this->ensureChannelPriceHistorySnapshot($sku, $marketplace, $seedPrice);

        $byDateKey = $this->loadChannelPriceHistoryByDate($sku, $marketplace, $days);

        if ($metric === 'price') {
            // Temu / Temu2 modal Price cells show Full Temu Price — convert history to displayed Price
            if (in_array($marketplace, ['temu', 'temu2'], true)) {
                foreach ($byDateKey as $k => $v) {
                    if ((float) $v > 0) {
                        $byDateKey[$k] = round(TemuShopifySalesService::computeFullTemuPrice((float) $v), 2);
                    }
                }
            }

            // Overlay today's live / displayed channel price so chart matches the Price cell
            $live = null;
            if (is_numeric($currentPrice) && (float) $currentPrice > 0) {
                $live = round((float) $currentPrice, 2);
            } else {
                $live = $this->resolveLiveChannelPriceForChart($sku, $marketplace);
                if ($live !== null && in_array($marketplace, ['temu', 'temu2'], true)) {
                    $live = round(TemuShopifySalesService::computeFullTemuPrice($live), 2);
                }
            }
            if ($live !== null && $live > 0) {
                $byDateKey[now('America/Los_Angeles')->toDateString()] = $live;
            }
        } else {
            // NPFT% / NROI%: convert raw listing prices using OV L30 formulas
            $inputs = $this->resolveChannelCalcInputsForMetricChart($sku, $marketplace);
            $converted = [];
            foreach ($byDateKey as $date => $rawPrice) {
                $calcPrice = $this->channelPriceForProfitCalc($marketplace, (float) $rawPrice);
                $val = $this->computeNpftOrNroiFromPrice($calcPrice, $inputs, $metric);
                if ($val !== null) {
                    $converted[$date] = $val;
                }
            }
            $byDateKey = $converted;

            $liveMetric = null;
            if (is_numeric($currentMetricValue)) {
                $liveMetric = round((float) $currentMetricValue, 2);
            } else {
                $liveRaw = null;
                if (is_numeric($currentPrice) && (float) $currentPrice > 0) {
                    // current_price for Temu cost-calculator is base; convert to FB for calc
                    $liveRaw = in_array($marketplace, ['temu', 'temu2'], true)
                        ? (float) $currentPrice
                        : (float) $currentPrice;
                } else {
                    $liveRaw = $this->resolveLiveChannelPriceForChart($sku, $marketplace);
                }
                if ($liveRaw !== null && $liveRaw > 0) {
                    $calcPrice = $this->channelPriceForProfitCalc($marketplace, (float) $liveRaw);
                    $liveMetric = $this->computeNpftOrNroiFromPrice($calcPrice, $inputs, $metric);
                }
            }
            if ($liveMetric !== null) {
                $byDateKey[now('America/Los_Angeles')->toDateString()] = $liveMetric;
            }
        }

        if (empty($byDateKey)) {
            return response()->json([
                'success' => true,
                'data' => [],
                'marketplace' => $marketplace,
                'metric' => $metric,
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => $this->fillDailyChartSeries($byDateKey, $days),
            'marketplace' => $marketplace,
            'metric' => $metric,
        ]);
    }

    /**
     * Listing price used in GPFT/NPFT/NROI formulas (Temu uses FB price from base).
     */
    private function channelPriceForProfitCalc(string $marketplace, float $rawPrice): float
    {
        if ($rawPrice <= 0) {
            return 0.0;
        }
        if (in_array($marketplace, ['temu', 'temu2'], true)) {
            try {
                return (float) TemuShopifySalesService::computeFbPrice($rawPrice, 1);
            } catch (\Throwable $e) {
                return $rawPrice;
            }
        }

        return $rawPrice;
    }

    /**
     * @param  array{lp: float, ship: float, margin: float, ads: float}  $inputs
     */
    private function computeNpftOrNroiFromPrice(float $price, array $inputs, string $metric): ?float
    {
        if ($price <= 0) {
            return null;
        }
        $lp = (float) ($inputs['lp'] ?? 0);
        $ship = (float) ($inputs['ship'] ?? 0);
        $margin = (float) ($inputs['margin'] ?? 0);
        $ads = (float) ($inputs['ads'] ?? 0);
        if ($margin <= 0) {
            return null;
        }

        $gpft = (($price * $margin - $ship - $lp) / $price) * 100;
        $npft = ($ads == 100.0) ? $gpft : ($gpft - $ads);

        if ($metric === 'npft') {
            return round($npft, 2);
        }

        if ($lp <= 0) {
            return null;
        }
        $grossProfit = $price * $margin - $lp - $ship;
        $groi = ($grossProfit / $lp) * 100;
        if ($ads == 100.0) {
            $nroi = $groi;
        } else {
            // Match OV L30: Temu uses GROI − Ads%; others use dollar-ads / LP
            $isTemuStyle = ! empty($inputs['temu_style']);
            $nroi = $isTemuStyle
                ? ($groi - $ads)
                : ((($grossProfit - ($price * ($ads / 100))) / $lp) * 100);
        }

        return round($nroi, 2);
    }

    /**
     * Shipping Master "Diff" column: Ship BB − Ship (same totals as the Ship / Ship BB columns).
     * Null when either side is missing, mirroring the "--" shown on the Shipping Master page.
     */
    private function shippingMasterDiff($values, $productMaster = null): ?float
    {
        $values = is_array($values) ? $values : [];
        $ship = \App\Support\ProductMasterShip::forPricing($values, $productMaster);
        $shipBb = ProductMasterShipBb::forPricing($values, $productMaster);
        if (! ($ship > 0) || ! ($shipBb > 0)) {
            return null;
        }

        return round($shipBb - $ship, 2);
    }

    /**
     * LP / ship / margin / Ads% for deriving NPFT/NROI from historical prices.
     *
     * @return array{lp: float, ship: float, margin: float, ads: float, temu_style?: bool}
     */
    private function resolveChannelCalcInputsForMetricChart(string $sku, string $marketplace): array
    {
        $lp = 0.0;
        $ship = 0.0;
        $temuShip = 0.0;
        $shipBb = 0.0;
        $product = ProductMaster::query()
            ->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])
            ->first();
        $values = $product ? ($product->Values ?: []) : [];
        if (is_array($values)) {
            foreach ($values as $k => $v) {
                $key = strtolower((string) $k);
                if ($key === 'lp') {
                    $lp = (float) $v;
                }
                if ($key === 'ship') {
                    $ship = (float) $v;
                }
            }
            $temuShip = ProductMasterTemuShip::forPricing($values, $product);
            $shipBb = ProductMasterShipBb::forPricing($values, $product);
        }

        $margin = 0.80;
        $ads = 0.0;
        $useShip = $ship;
        $temuStyle = false;

        try {
            $cmc = app(ChannelMasterController::class);
            switch ($marketplace) {
                case 'amazon':
                case 'fba':
                    $margin = 0.80;
                    $ads = $this->resolveChannelAdsPercentForChart('amazon');
                    break;
                case 'ebay1':
                    $margin = MarketplacePercentage::takeHomeDecimal('Ebay');
                    $ads = (float) $cmc->getEbayMasterAdsPercent();
                    break;
                case 'ebay2':
                    $margin = MarketplacePercentage::takeHomeDecimal('EbayTwo');
                    $ads = (float) $cmc->getEbaytwoMasterAdsPercent();
                    break;
                case 'bestbuy':
                case 'bestbuyusa':
                    $mp = MarketplacePercentage::where('marketplace', 'BestbuyUSA')->first();
                    $margin = $mp ? ((float) $mp->percentage / 100) : 0.80;
                    $useShip = $shipBb;
                    $ads = $this->resolveChannelAdsPercentForChart('bestbuy');
                    break;
                case 'ppower':
                case 'pp':
                case 'purchasingpower':
                case 'purchasing_power':
                case 'purchase':
                    $mp = MarketplacePercentage::where('marketplace', 'Purchase')->first();
                    $margin = $mp ? ((float) $mp->percentage / 100) : 0.65;
                    $useShip = $shipBb;
                    $ads = 0.0;
                    break;
                case 'temu':
                case 'temu2':
                    $margin = $marketplace === 'temu2'
                        ? (float) TemuShopifySalesService::temu2MarginDecimal()
                        : (float) TemuShopifySalesService::temuMarginDecimal();
                    $useShip = $temuShip;
                    $temuStyle = true;
                    $ads = $marketplace === 'temu2'
                        ? 0.0
                        : (float) $this->resolveTemuAggregateAdsPercent('L30');
                    break;
                case 'shopify':
                    $mp = MarketplacePercentage::where('marketplace', 'ShopifyB2C')->first();
                    $margin = $mp ? ((float) $mp->percentage / 100) : 0.95;
                    try {
                        $snap = $cmc->getShopifyDirectL30Snapshot();
                        $ads = round((float) ($snap['tcos_pct'] ?? 0), 2);
                    } catch (\Throwable $e) {
                        $ads = $this->resolveChannelAdsPercentForChart('shopify');
                    }
                    break;
                default:
                    $ads = $this->resolveChannelAdsPercentForChart($marketplace);
                    break;
            }
        } catch (\Throwable $e) {
            Log::warning('resolveChannelCalcInputsForMetricChart failed: ' . $e->getMessage());
        }

        return [
            'lp' => $lp,
            'ship' => $useShip,
            'margin' => $margin,
            'ads' => $ads,
            'temu_style' => $temuStyle,
        ];
    }

    private function resolveChannelAdsPercentForChart(string $channelKey): float
    {
        $aliases = match (strtolower($channelKey)) {
            'amazon', 'fba' => ['amazon'],
            'ebay', 'ebay1' => ['ebay'],
            'shopify', 'shopifyb2c', 'sb2c' => ['shopify', 'shopify b2c', 'shopifyb2c'],
            'temu' => ['temu'],
            default => [strtolower($channelKey)],
        };

        foreach (ChannelMasterCalculatedData::select('channel', 'ads_percentage', 'tacos_percentage')->get() as $row) {
            $key = strtolower(trim((string) $row->channel));
            if (in_array($key, $aliases, true)) {
                if ($row->ads_percentage !== null && $row->ads_percentage !== '') {
                    return round((float) $row->ads_percentage, 2);
                }
                if ($row->tacos_percentage !== null && $row->tacos_percentage !== '') {
                    return round((float) $row->tacos_percentage, 2);
                }
            }
        }

        foreach ($aliases as $alias) {
            $metric = MarketplaceDailyMetric::whereRaw('LOWER(TRIM(channel)) = ?', [$alias])
                ->orderByDesc('date')
                ->first();
            if ($metric) {
                if ($metric->ads_percentage !== null && $metric->ads_percentage !== '') {
                    return round((float) $metric->ads_percentage, 2);
                }
                if ($metric->tacos_percentage !== null && $metric->tacos_percentage !== '') {
                    return round((float) $metric->tacos_percentage, 2);
                }
            }
        }

        return 0.0;
    }

    /**
     * @return array<string, float> date => price
     */
    private function loadChannelPriceHistoryByDate(string $sku, string $marketplace, int $days): array
    {
        $tz = 'America/Los_Angeles';
        $end = now($tz)->toDateString();
        $start = $days > 0
            ? now($tz)->subDays($days)->toDateString()
            : null;
        $skuUpper = strtoupper(trim($sku));
        $byDateKey = [];

        $readJsonDaily = function (string $table, ?string $channel = null) use ($skuUpper, $start, $end, &$byDateKey) {
            if (! Schema::hasTable($table)) {
                return;
            }
            $q = DB::table($table)
                ->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])
                ->where('record_date', '<=', $end)
                ->orderBy('record_date', 'asc');
            if ($start) {
                $q->where('record_date', '>=', $start);
            }
            if ($channel !== null && Schema::hasColumn($table, 'channel')) {
                $q->where('channel', $channel);
            }
            foreach ($q->get() as $record) {
                $data = is_array($record->daily_data ?? null)
                    ? $record->daily_data
                    : (json_decode($record->daily_data ?? '{}', true) ?: []);
                $price = (float) ($data['price'] ?? $data['ebay_price'] ?? $data['base_price'] ?? $data['sprice'] ?? 0);
                if ($price <= 0) {
                    continue;
                }
                $byDateKey[Carbon::parse($record->record_date)->toDateString()] = round($price, 2);
            }

            // Last snapshot before the window so L30/L7 can draw from day 1.
            if ($start) {
                $priorQ = DB::table($table)
                    ->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])
                    ->where('record_date', '<', $start)
                    ->orderByDesc('record_date');
                if ($channel !== null && Schema::hasColumn($table, 'channel')) {
                    $priorQ->where('channel', $channel);
                }
                $prior = $priorQ->first();
                if ($prior) {
                    $data = is_array($prior->daily_data ?? null)
                        ? $prior->daily_data
                        : (json_decode($prior->daily_data ?? '{}', true) ?: []);
                    $price = (float) ($data['price'] ?? $data['ebay_price'] ?? $data['base_price'] ?? $data['sprice'] ?? 0);
                    if ($price > 0) {
                        $byDateKey[Carbon::parse($prior->record_date)->toDateString()] = round($price, 2);
                    }
                }
            }
        };

        switch ($marketplace) {
            case 'amazon':
                $readJsonDaily('amazon_sku_daily_data');
                break;
            case 'ebay1':
                $readJsonDaily('ebay_sku_daily_data');
                break;
            case 'ebay2':
                $readJsonDaily('ebay2_sku_daily_data');
                break;
            case 'fba':
                $readJsonDaily('fba_sku_daily_data');
                break;
            case 'tiktok':
                $readJsonDaily('tiktok_sku_daily_data', 'tiktok');
                break;
            case 'temu':
            case 'temu2':
                $table = 'temu_sku_daily_data';
                // Temu2 history still lives in temu_sku_daily_data keyed by SKU; live overlay distinguishes channels
                if (Schema::hasTable($table)) {
                    $q = DB::table($table)
                        ->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])
                        ->where('record_date', '<=', $end)
                        ->orderBy('record_date', 'asc');
                    if ($start) {
                        $q->where('record_date', '>=', $start);
                    }
                    foreach ($q->get() as $record) {
                        $json = [];
                        if (! empty($record->daily_data)) {
                            $json = is_array($record->daily_data)
                                ? $record->daily_data
                                : (json_decode((string) $record->daily_data, true) ?: []);
                        }
                        $price = (float) ($json['base_price'] ?? $json['price'] ?? $record->base_price ?? 0);
                        if ($price <= 0) {
                            continue;
                        }
                        $byDateKey[Carbon::parse($record->record_date)->toDateString()] = round($price, 2);
                    }
                    if ($start) {
                        $prior = DB::table($table)
                            ->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])
                            ->where('record_date', '<', $start)
                            ->orderByDesc('record_date')
                            ->first();
                        if ($prior && (float) ($prior->base_price ?? 0) > 0) {
                            $byDateKey[Carbon::parse($prior->record_date)->toDateString()] = round((float) $prior->base_price, 2);
                        }
                    }
                }
                break;
            default:
                // No SKU-daily history table for this channel yet
                break;
        }

        return $byDateKey;
    }

    /**
     * If this SKU has no price snapshot on the channel daily table, write today's
     * listing price into the same table the channel tabulator chart uses.
     * Existing cron snapshots (price already > 0) are left untouched.
     */
    public function ensureChannelPriceHistorySnapshot(string $sku, string $marketplace, ?float $currentPrice = null): bool
    {
        $sku = trim($sku);
        $marketplace = strtolower(preg_replace('/\s+/', '', $marketplace));
        $marketplace = match ($marketplace) {
            'ebay', 'ebayone' => 'ebay1',
            'shopifyb2c', 'sb2c' => 'shopify',
            default => $marketplace,
        };
        if ($sku === '' || $marketplace === '') {
            return false;
        }

        $live = $this->resolveLiveChannelPriceForChart($sku, $marketplace);
        $price = ($live !== null && $live > 0)
            ? (float) $live
            : ((is_numeric($currentPrice) && (float) $currentPrice > 0) ? (float) $currentPrice : 0.0);
        if ($price <= 0) {
            return false;
        }

        $today = now('America/Los_Angeles')->toDateString();
        $skuStore = strtoupper(trim($sku));

        try {
            return match ($marketplace) {
                'amazon' => $this->upsertJsonSkuDailyPrice('amazon_sku_daily_data', $skuStore, $today, $price),
                'ebay1' => $this->upsertJsonSkuDailyPrice('ebay_sku_daily_data', $skuStore, $today, $price),
                'ebay2' => $this->upsertJsonSkuDailyPrice('ebay2_sku_daily_data', $skuStore, $today, $price),
                'temu' => $this->upsertTemuSkuDailyBasePrice($skuStore, $today, $price),
                default => false,
            };
        } catch (\Throwable $e) {
            Log::warning('ensureChannelPriceHistorySnapshot failed', [
                'sku' => $sku,
                'marketplace' => $marketplace,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Insert today's price into amazon/ebay sku_daily_data JSON only when missing.
     */
    private function upsertJsonSkuDailyPrice(string $table, string $sku, string $date, float $price): bool
    {
        if (! Schema::hasTable($table) || $price <= 0) {
            return false;
        }

        $row = DB::table($table)
            ->whereRaw('UPPER(TRIM(sku)) = ?', [$sku])
            ->where('record_date', $date)
            ->first();

        $data = [];
        if ($row) {
            $data = is_array($row->daily_data ?? null)
                ? $row->daily_data
                : (json_decode($row->daily_data ?? '{}', true) ?: []);
            $existing = (float) ($data['price'] ?? $data['ebay_price'] ?? 0);
            if ($existing > 0) {
                return false;
            }
        }

        $data['price'] = round($price, 2);
        $payload = [
            'daily_data' => json_encode($data),
            'updated_at' => now(),
        ];

        if ($row) {
            DB::table($table)->where('id', $row->id)->update($payload);

            return true;
        }

        DB::table($table)->insert(array_merge($payload, [
            'sku' => $sku,
            'record_date' => $date,
            'created_at' => now(),
        ]));

        return true;
    }

    /**
     * Insert today's Temu base_price into temu_sku_daily_data only when missing.
     * Stores listing base (same as /temu-decrease collect), not R / Full price.
     */
    private function upsertTemuSkuDailyBasePrice(string $sku, string $date, float $price): bool
    {
        if (! Schema::hasTable('temu_sku_daily_data') || $price <= 0) {
            return false;
        }

        $row = DB::table('temu_sku_daily_data')
            ->whereRaw('UPPER(TRIM(sku)) = ?', [$sku])
            ->where('record_date', $date)
            ->first();

        if ($row && (float) ($row->base_price ?? 0) > 0) {
            return false;
        }

        $base = $price;
        // Comparison C Price is Temu R Price; persist listing base like the channel cron.
        $metric = TemuMetric::query()
            ->whereRaw('UPPER(TRIM(sku)) = ?', [$sku])
            ->first();
        if ($metric) {
            $metricBase = TemuShopifySalesService::resolveListingBasePrice(
                $metric->base_price ?? 0,
                $metric->recommended_base_price ?? null
            );
            if ($metricBase > 0) {
                $base = $metricBase;
            }
        }

        $payload = [
            'base_price' => round($base, 2),
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('temu_sku_daily_data', 'daily_data')) {
            $existingJson = [];
            if ($row && ! empty($row->daily_data)) {
                $existingJson = is_array($row->daily_data)
                    ? $row->daily_data
                    : (json_decode((string) $row->daily_data, true) ?: []);
            }
            $existingJson['price'] = round($base, 2);
            $existingJson['base_price'] = round($base, 2);
            $payload['daily_data'] = json_encode($existingJson);
        }

        if ($row) {
            DB::table('temu_sku_daily_data')->where('id', $row->id)->update($payload);

            return true;
        }

        DB::table('temu_sku_daily_data')->insert(array_merge($payload, [
            'sku' => $sku,
            'record_date' => $date,
            'product_clicks' => 0,
            'temu_l30' => 0,
            'cvr_percent' => 0,
            'spend' => 0,
            'created_at' => now(),
        ]));

        return true;
    }

    /**
     * Today's live listing price for a channel (same sources as OV L30 breakdown Price).
     */
    private function resolveLiveChannelPriceForChart(string $sku, string $marketplace): ?float
    {
        $skuUpper = strtoupper(trim($sku));

        try {
            $price = 0.0;
            switch ($marketplace) {
                case 'amazon':
                    $price = (float) (AmazonDatasheet::whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value('price') ?? 0);
                    break;
                case 'ebay1':
                    $price = (float) (EbayMetric::whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value('ebay_price') ?? 0);
                    break;
                case 'ebay2':
                    $price = (float) (Ebay2Metric::whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value('ebay_price') ?? 0);
                    break;
                case 'ebay3':
                    if (Schema::hasTable('ebay_3_metrics')) {
                        $price = (float) (DB::table('ebay_3_metrics')->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value('ebay_price') ?? 0);
                    }
                    break;
                case 'temu':
                    $price = (float) (TemuMetric::whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value('base_price') ?? 0);
                    break;
                case 'temu2':
                    if (Schema::hasTable('temu2_metrics')) {
                        $price = (float) (DB::table('temu2_metrics')->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value('base_price') ?? 0);
                    }
                    break;
                case 'fba':
                    if (Schema::hasTable('fba_prices')) {
                        $price = (float) (DB::table('fba_prices')->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value('price') ?? 0);
                    }
                    break;
                case 'tiktok':
                    if (Schema::hasTable('tiktok_metrics')) {
                        $price = (float) (DB::table('tiktok_metrics')->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value('price') ?? 0);
                    }
                    break;
                case 'shopify':
                case 'sb2b':
                    if (Schema::hasTable('shopify_skus')) {
                        $col = $marketplace === 'sb2b' && Schema::hasColumn('shopify_skus', 'b2b_price')
                            ? 'b2b_price'
                            : 'price';
                        $price = (float) (DB::table('shopify_skus')->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value($col) ?? 0);
                    }
                    break;
                case 'doba':
                    $price = (float) (DobaMetric::whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value('self_pick_price') ?? 0);
                    break;
                case 'shein':
                    if (Schema::hasTable('shein_metrics')) {
                        $price = (float) (DB::table('shein_metrics')->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value('price') ?? 0);
                    }
                    break;
                case 'faire':
                    if (Schema::hasTable('faire_metric')) {
                        $norm = $this->normalizeFaireSkuForCvr($sku);
                        foreach (FaireMetric::query()->select(['sku', 'price'])->cursor() as $row) {
                            if ($this->normalizeFaireSkuForCvr((string) ($row->sku ?? '')) === $norm) {
                                $price = (float) ($row->price ?? 0);
                                break;
                            }
                        }
                    }
                    break;
                case 'reverb':
                    if (Schema::hasTable('reverb_products')) {
                        $price = (float) (DB::table('reverb_products')->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value('price') ?? 0);
                    }
                    break;
                case 'macy':
                    if (Schema::hasTable('macy_products')) {
                        $price = (float) (DB::table('macy_products')->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value('price') ?? 0);
                    }
                    break;
                case 'bestbuy':
                    foreach (['bestbuy_products', 'bestbuy_usa_products', 'bestbuy_metrics'] as $bbTable) {
                        if (Schema::hasTable($bbTable) && Schema::hasColumn($bbTable, 'price')) {
                            $price = (float) (DB::table($bbTable)->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value('price') ?? 0);
                            if ($price > 0) {
                                break;
                            }
                        }
                    }
                    break;
                case 'topdawg':
                    if (Schema::hasTable('topdawg_metrics') && Schema::hasColumn('topdawg_metrics', 'price')) {
                        $price = (float) (DB::table('topdawg_metrics')->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value('price') ?? 0);
                    }
                    break;
                case 'ppower':
                    if (Schema::hasTable('purchasing_power_metrics') && Schema::hasColumn('purchasing_power_metrics', 'price')) {
                        $price = (float) (DB::table('purchasing_power_metrics')->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value('price') ?? 0);
                    }
                    break;
                case 'aliexpress':
                    if (Schema::hasTable('aliexpress_metrics') && Schema::hasColumn('aliexpress_metrics', 'price')) {
                        $price = (float) (DB::table('aliexpress_metrics')->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->value('price') ?? 0);
                    }
                    break;
            }
        } catch (\Throwable $e) {
            Log::warning('resolveLiveChannelPriceForChart failed', [
                'sku' => $sku,
                'marketplace' => $marketplace,
                'error' => $e->getMessage(),
            ]);
            return null;
        }

        return $price > 0 ? round($price, 2) : null;
    }

    /**
     * Daily share of rows in one Dil color band.
     * Red <25%, Green 25–50%, Pink 50%+. Same Dil formula as the page: OV L30 ÷ INV × 100.
     * Parent group rolls SKUs up to parent first. SKU group counts each SKU.
     * Today's point is the live badge when current_value is sent.
     */
    private function dilColorShareChart(Request $request, string $metric, int $days)
    {
        $group = strtolower(trim((string) $request->input('dil_group', 'parent')));
        if (! in_array($group, ['parent', 'sku'], true)) {
            $group = 'parent';
        }

        $start = $days > 0
            ? now('America/Los_Angeles')->subDays($days)->toDateString()
            : null;

        $byDate = $group === 'parent'
            ? $this->dilColorShareCountsByParent($start)
            : $this->dilColorShareCountsBySku($start);

        $band = match ($metric) {
            'dil_green' => 'green',
            'dil_pink' => 'pink',
            default => 'red',
        };

        $series = [];
        foreach ($byDate as $date => $counts) {
            $n = (int) ($counts['n'] ?? 0);
            $series[$date] = $n > 0 ? round(((int) ($counts[$band] ?? 0) / $n) * 100, 2) : 0;
        }

        $currentValue = $request->input('current_value');
        if (is_numeric($currentValue)) {
            $series[now('America/Los_Angeles')->toDateString()] = round((float) $currentValue, 2);
        }

        if ($series === []) {
            return response()->json(['success' => true, 'data' => []]);
        }

        return response()->json([
            'success' => true,
            'data' => $this->fillDailyChartSeries($series, $days, false),
        ]);
    }

    /**
     * @return array<string, array{n:int, red:int, green:int, pink:int}>
     */
    private function dilColorShareCountsBySku(?string $start): array
    {
        $query = DB::table('pricing_master_daily_snapshots_sku')
            ->selectRaw('
                snapshot_date,
                SUM(CASE WHEN inventory > 0 THEN 1 ELSE 0 END) AS n,
                SUM(CASE WHEN inventory > 0 AND (overall_l30 / NULLIF(inventory, 0)) * 100 < 25 THEN 1 ELSE 0 END) AS red,
                SUM(CASE WHEN inventory > 0 AND (overall_l30 / NULLIF(inventory, 0)) * 100 >= 25 AND (overall_l30 / NULLIF(inventory, 0)) * 100 < 50 THEN 1 ELSE 0 END) AS green,
                SUM(CASE WHEN inventory > 0 AND (overall_l30 / NULLIF(inventory, 0)) * 100 >= 50 THEN 1 ELSE 0 END) AS pink
            ')
            ->groupBy('snapshot_date')
            ->orderBy('snapshot_date');

        if ($start) {
            $query->where('snapshot_date', '>=', $start);
        }

        $out = [];
        foreach ($query->get() as $row) {
            $key = Carbon::parse($row->snapshot_date)->toDateString();
            $out[$key] = [
                'n' => (int) $row->n,
                'red' => (int) $row->red,
                'green' => (int) $row->green,
                'pink' => (int) $row->pink,
            ];
        }

        return $out;
    }

    /**
     * @return array<string, array{n:int, red:int, green:int, pink:int}>
     */
    private function dilColorShareCountsByParent(?string $start): array
    {
        $parentKey = "COALESCE(NULLIF(TRIM(pm.parent), ''), s.sku)";
        $query = DB::table('pricing_master_daily_snapshots_sku as s')
            ->leftJoin('product_master as pm', 'pm.sku', '=', 's.sku')
            ->selectRaw("
                s.snapshot_date as snapshot_date,
                {$parentKey} as parent_key,
                SUM(s.inventory) as inv,
                SUM(s.overall_l30) as l30
            ")
            ->groupBy('s.snapshot_date', DB::raw($parentKey))
            ->orderBy('s.snapshot_date');

        if ($start) {
            $query->where('s.snapshot_date', '>=', $start);
        }

        $out = [];
        foreach ($query->get() as $row) {
            $inv = (float) $row->inv;
            if ($inv <= 0) {
                continue;
            }
            $key = Carbon::parse($row->snapshot_date)->toDateString();
            $dil = ((float) $row->l30 / $inv) * 100;
            if (! isset($out[$key])) {
                $out[$key] = ['n' => 0, 'red' => 0, 'green' => 0, 'pink' => 0];
            }
            $out[$key]['n']++;
            if ($dil < 25) {
                $out[$key]['red']++;
            } elseif ($dil < 50) {
                $out[$key]['green']++;
            } else {
                $out[$key]['pink']++;
            }
        }

        return $out;
    }

    /**
     * Get Master Analytics chart data (Rolling L30) for Inv, OV L30, Price, CVR graphs.
     * Data is read from pricing_master_daily_snapshots_sku (SKU-wise, saved on page load/refresh).
     * When "parent" is provided, aggregates data for all SKUs under that parent by snapshot_date.
     * Returns one point per calendar day (missing days forward-filled).
     */
    public function getPricingMasterChartData(Request $request)
    {
        $metric = strtolower(trim($request->input('metric', 'inv')));
        $days = (int) $request->input('days', 30);
        $skuRaw = $request->input('sku', '');
        $parentRaw = preg_replace('/\s+/', ' ', trim($request->input('parent', '')));
        $aggregate = filter_var($request->input('aggregate', false), FILTER_VALIDATE_BOOLEAN);
        $allowed = ['inv', 'ov_l30', 'price', 'cvr', 'dil', 'dil_red', 'dil_green', 'dil_pink', 'amz_price', 'rating', 'total_views', 'avg_nroi', 'avg_npft'];
        if (!in_array($metric, $allowed)) {
            return response()->json(['success' => false, 'message' => 'Invalid metric'], 400);
        }

        $isParent = $parentRaw !== '';
        $isAggregate = $aggregate && $parentRaw === '' && trim($skuRaw) === '';

        if (in_array($metric, ['avg_nroi', 'avg_npft'], true)) {
            $pctCol = $metric === 'avg_nroi' ? 'avg_nroi' : 'avg_pft';
            if (! Schema::hasColumn('pricing_master_daily_snapshots_sku', $pctCol)) {
                return response()->json(['success' => true, 'data' => []]);
            }
        }

        if ($isAggregate && in_array($metric, ['dil_red', 'dil_green', 'dil_pink'], true)) {
            return $this->dilColorShareChart($request, $metric, $days);
        }

        // For aggregate chart, use daily totals table when metric has a direct column (correct totals like 180k)
        $aggregateUsesDailyTable = $isAggregate && in_array($metric, ['inv', 'ov_l30', 'price', 'cvr', 'dil'], true);

        if ($aggregateUsesDailyTable) {
            $query = PricingMasterDailySnapshot::orderBy('snapshot_date', 'asc');
            if ($days > 0) {
                $start = now('America/Los_Angeles')->subDays($days)->toDateString();
                $query->where('snapshot_date', '>=', $start);
            }
            $rows = $query->get();
            $byDateKey = [];
            foreach ($rows as $row) {
                $key = Carbon::parse($row->snapshot_date)->toDateString();
                $byDateKey[$key] = match ($metric) {
                    'inv' => (float) ($row->total_inv ?? 0),
                    'ov_l30' => (float) ($row->total_ov_l30 ?? 0),
                    'price' => $row->avg_price !== null ? (float) $row->avg_price : 0,
                    'cvr' => $row->avg_cvr !== null ? (float) $row->avg_cvr : 0,
                    'dil' => ($row->total_inv ?? 0) > 0
                        ? round(((float) ($row->total_ov_l30 ?? 0) / (float) $row->total_inv) * 100, 2)
                        : 0,
                    default => (float) ($row->total_inv ?? 0),
                };
            }
            // Today's Dil / CVR point is the live badge, not a stale daily snapshot.
            if (in_array($metric, ['dil', 'cvr'], true) && is_numeric($request->input('current_value'))) {
                $byDateKey[now('America/Los_Angeles')->toDateString()] = round((float) $request->input('current_value'), 2);
            }
            if (empty($byDateKey)) {
                return response()->json(['success' => true, 'data' => []]);
            }
            // Aggregate daily totals are dense enough to forward-fill
            $data = $this->fillDailyChartSeries($byDateKey, $days, true);
            return response()->json(['success' => true, 'data' => $data]);
        }

        if ($isAggregate) {
            // Summary-level: aggregate all SKUs by snapshot_date (for total_views, rating, amz_price)
            $query = PricingMasterDailySnapshotSku::orderBy('snapshot_date', 'asc');
        } elseif ($isParent) {
            // Parent-level: get all SKUs for this parent from ProductMaster
            $skus = ProductMaster::where('parent', $parentRaw)->pluck('sku')->toArray();
            if (empty($skus)) {
                return response()->json(['success' => true, 'data' => []]);
            }
            $query = PricingMasterDailySnapshotSku::whereIn('sku', $skus)->orderBy('snapshot_date', 'asc');
        } else {
            $sku = preg_replace('/\s+/', ' ', trim($skuRaw));
            if ($sku === '') {
                return response()->json(['success' => false, 'message' => 'SKU or parent is required for chart'], 400);
            }
            $skuNorm = strtolower($sku);
            $query = PricingMasterDailySnapshotSku::whereRaw('LOWER(TRIM(sku)) = ?', [$skuNorm])->orderBy('snapshot_date', 'asc');
        }

        if ($days > 0) {
            $start = now('America/Los_Angeles')->subDays($days)->toDateString();
            $query->where('snapshot_date', '>=', $start);
        }
        $rows = $query->get();

        if (($isParent || $isAggregate) && $rows->isEmpty()
            && ! (in_array($metric, ['avg_nroi', 'avg_npft'], true) && is_numeric($request->input('current_value')))) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $byDateKey = [];
        if ($isParent || $isAggregate) {
            // Aggregate by snapshot_date
            $byDate = $rows->groupBy(function ($row) {
                return Carbon::parse($row->snapshot_date)->format('Y-m-d');
            });
            foreach ($byDate as $dateStr => $dateRows) {
                if ($metric === 'avg_nroi' || $metric === 'avg_npft') {
                    $col = $metric === 'avg_nroi' ? 'avg_nroi' : 'avg_pft';
                    $vals = $dateRows->pluck($col)->filter(fn ($v) => $v !== null && $v !== '' && is_numeric($v));
                    if ($vals->isEmpty()) {
                        continue;
                    }
                    $byDateKey[$dateStr] = round((float) $vals->avg(), 2);
                    continue;
                }
                $invSum = $dateRows->sum('inventory');
                $l30Sum = $dateRows->sum('overall_l30');
                $viewsSum = $dateRows->sum('total_views');
                $byDateKey[$dateStr] = match ($metric) {
                    'inv' => (float) $invSum,
                    'ov_l30' => (float) $l30Sum,
                    'total_views' => (float) $viewsSum,
                    'price' => (float) $dateRows->avg('avg_price'),
                    'cvr' => $viewsSum > 0 ? round(($l30Sum / $viewsSum) * 100, 2) : 0,
                    'dil' => $invSum > 0 ? round(($l30Sum / $invSum) * 100, 2) : 0,
                    'amz_price' => (float) $dateRows->avg('amazon_price'),
                    'rating' => (float) $dateRows->avg('rating'),
                    default => (float) $invSum,
                };
            }
        } else {
            $column = match ($metric) {
                'inv' => 'inventory',
                'ov_l30' => 'overall_l30',
                'price' => 'avg_price',
                'cvr' => 'avg_cvr',
                'dil' => 'dil_percent',
                'amz_price' => 'amazon_price',
                'rating' => 'rating',
                'total_views' => 'total_views',
                'avg_nroi' => 'avg_nroi',
                'avg_npft' => 'avg_pft',
                default => 'inventory',
            };
            foreach ($rows as $row) {
                $key = Carbon::parse($row->snapshot_date)->toDateString();
                $val = $row->{$column};
                // Skip null snapshot cells — do not invent 0 (was causing fake LOWEST=0 on Inv)
                if ($val === null || $val === '') {
                    continue;
                }
                if (! is_numeric($val)) {
                    continue;
                }
                $byDateKey[$key] = (float) $val;
            }
        }

        // Overlay today's live INV / OV L30 / Dil so the chart matches the modal badges
        if (! $isAggregate && in_array($metric, ['inv', 'ov_l30', 'dil'], true)) {
            $todayKey = now('America/Los_Angeles')->toDateString();
            $currentValue = $request->input('current_value');
            if (is_numeric($currentValue)) {
                $byDateKey[$todayKey] = round((float) $currentValue, 2);
            } elseif (! $isParent) {
                $skuForLive = preg_replace('/\s+/', ' ', trim((string) $skuRaw));
                if ($skuForLive !== '') {
                    $shopifyLive = ShopifySku::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($skuForLive)])->first();
                    if ($shopifyLive) {
                        $liveInv = max(0, (int) ($shopifyLive->inv ?? 0));
                        $liveL30 = max(0, (int) ($shopifyLive->quantity ?? 0));
                        if ($metric === 'inv') {
                            $byDateKey[$todayKey] = (float) $liveInv;
                        } elseif ($metric === 'ov_l30') {
                            $byDateKey[$todayKey] = (float) $liveL30;
                        } elseif ($metric === 'dil' && $liveInv > 0) {
                            $byDateKey[$todayKey] = round(($liveL30 / $liveInv) * 100, 2);
                        }
                    }
                }
            }
        }

        if (in_array($metric, ['avg_nroi', 'avg_npft'], true) && is_numeric($request->input('current_value'))) {
            $byDateKey[now('America/Los_Angeles')->toDateString()] = round((float) $request->input('current_value'), 2);
        }

        if (empty($byDateKey)) {
            return response()->json(['success' => true, 'data' => []]);
        }

        // SKU snapshots are sparse (saved on refresh) — do not invent a flat plateau
        // across missing days (was showing fake Inv 323 for ~3 weeks).
        $data = $this->fillDailyChartSeries($byDateKey, $days, false);

        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * Save suggested pricing data (SPRICE, SGPFT, SPFT, SROI) to data_view tables
     */
    /**
     * Sibling SKUs = all ProductMaster children sharing the same parent
     * (excludes PARENT summary rows). Includes the seed SKU when found.
     */
    private function resolveSiblingSkus(string $sku): array
    {
        $sku = trim($sku);
        if ($sku === '' || strcasecmp($sku, 'Not Listed') === 0) {
            return [];
        }

        $pm = ProductMaster::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first();
        if (!$pm) {
            $pm = ProductMaster::where('sku', 'LIKE', $sku . '%')
                ->where('sku', 'NOT LIKE', 'PARENT %')
                ->first();
        }
        if (!$pm) {
            return [$sku];
        }

        $parent = trim((string) ($pm->parent ?? ''));
        if ($parent === '') {
            return [trim((string) $pm->sku)];
        }

        // Case/whitespace-insensitive parent match (ProductMaster parent values vary)
        $skus = ProductMaster::whereRaw('UPPER(TRIM(parent)) = ?', [strtoupper($parent)])
            ->where('sku', 'NOT LIKE', 'PARENT %')
            ->pluck('sku')
            ->map(fn ($s) => trim((string) $s))
            ->filter(fn ($s) => $s !== '')
            ->unique(fn ($s) => strtoupper($s))
            ->values()
            ->all();

        return !empty($skus) ? $skus : [trim((string) $pm->sku)];
    }

    /**
     * List sibling SKUs for the Details modal "Siblings Apply" checkbox.
     */
    public function getSiblingSkus(Request $request)
    {
        $sku = trim((string) $request->query('sku', $request->input('sku', '')));
        if ($sku === '') {
            return response()->json(['success' => false, 'error' => 'SKU required'], 400);
        }

        $all = $this->resolveSiblingSkus($sku);
        $others = array_values(array_filter(
            $all,
            fn ($s) => strtoupper(trim((string) $s)) !== strtoupper(trim($sku))
        ));

        return response()->json([
            'success' => true,
            'sku' => $sku,
            'parent' => optional(
                ProductMaster::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
            )->parent,
            'siblings' => $others,
            'all' => $all,
            'count' => count($others),
        ]);
    }

    /**
     * Aggregate SPRICE push history across all marketplaces for one SKU (outer table Hist column).
     */
    public function getSkuPushHistory(Request $request)
    {
        $sku = trim((string) $request->query('sku', $request->input('sku', '')));
        if ($sku === '') {
            return response()->json(['success' => false, 'error' => 'SKU required'], 400);
        }

        $productMaster = ProductMaster::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
            ?: ProductMaster::where('sku', $sku)->first();
        $fullSku = $productMaster ? $productMaster->sku : $sku;

        $markets = [
            'amazon' => 'Amazon',
            'ebay' => 'eBay',
            'ebay2' => 'eBay2',
            'ebay3' => 'eBay3',
            'doba' => 'Doba',
            // Walmart / Tiendamia excluded from this page
            'shopify' => 'Shopify',
            'sb2b' => 'SB2B',
            'tiktok' => 'TikTok',
            'temu' => 'Temu',
            'temu2' => 'Temu2',
            'bestbuy' => 'BestBuy',
            'macy' => "Macy's",
            'reverb' => 'Reverb',
            'topdawg' => 'TopDawg',
            'ppower' => 'PPower',
        ];

        $all = [];
        foreach ($markets as $mpKey => $mpLabel) {
            $val = $this->getMarketplaceDataViewValue($fullSku, $mpKey);
            if (empty($val) && strtoupper($fullSku) !== strtoupper($sku)) {
                $val = $this->getMarketplaceDataViewValue($sku, $mpKey);
            }
            $meta = $this->extractPushMeta($val);
            foreach ($meta['push_history'] as $h) {
                $h['marketplace'] = $h['marketplace'] ?: $mpLabel;
                // Per-row meta so the modal can hide same-day edit+push dynamically
                $h['pushed_at_iso'] = $meta['pushed_at_iso'] ?? null;
                $h['sprice_edited_at'] = $meta['sprice_edited_at'] ?? null;
                $h['pushed_price'] = $meta['pushed_price'] ?? null;
                $all[] = $h;
            }
        }

        usort($all, function ($a, $b) {
            $ta = strtotime((string) ($a['at'] ?? '')) ?: 0;
            $tb = strtotime((string) ($b['at'] ?? '')) ?: 0;
            return $tb <=> $ta;
        });

        return response()->json([
            'success' => true,
            'sku' => $fullSku,
            'history' => $all,
            'count' => count($all),
        ]);
    }

    public function saveSuggestedData(Request $request)
    {
        try {
            $sku = trim($request->input('sku', ''));
            // Normalize "TikTok 1" / "TikTok 2" / spaced labels to compact keys
            $marketplace = preg_replace('/\s+/', '', strtolower(trim((string) $request->input('marketplace', '')))) ?: '';
            if (in_array($marketplace, ['tiktok1', 'tiktokshop', 'tiktokshop1'], true)) {
                $marketplace = 'tiktok';
            } elseif ($marketplace === 'tiktokshop2') {
                $marketplace = 'tiktok2';
            }
            if (empty($sku) || empty($marketplace)) {
                return response()->json(['error' => 'SKU and marketplace are required'], 400);
            }

            // Resolve full SKU (same as getBreakdownData): use ProductMaster then Amazon datasheet for Amazon
            $productMaster = $this->resolveProductMasterBySku((string) $sku);
            $fullSku = $productMaster ? $productMaster->sku : $sku;

            // Channels without a price API (Depop, Vinted, Instagram Shop, Mercari, FB Marketplace): SPRICE is saved on the
            // channel's own store (e.g. depop_pricing.sprice) so /depop/pricing and this page show the same value.
            $saveOnlyKey = preg_replace('/[^a-z0-9]/', '', $marketplace);
            // Channels that have their own analytics / pricing page: use exactly that page's save, so both pages share one value.
            if (in_array($saveOnlyKey, ['wayfair', 'temu3', 'alibaba', 'cjdropshipping', 'b2b'], true)) {
                return $this->saveChannelSpriceLikeItsPage($saveOnlyKey, (string) $fullSku, round((float) $request->input('sprice', 0), 2));
            }
            if ($saveOnlyKey === 'newegg') {
                // Same save as /newegg-pricing-view (newegg_data_views.value.SPRICE + SPFT/SROI, raised to the Amazon floor)
                try {
                    $neReq = Request::create('/newegg-pricing-save-sprice', 'POST', [
                        'sku' => (string) $fullSku,
                        'sprice' => round((float) $request->input('sprice', 0), 2) > 0 ? round((float) $request->input('sprice', 0), 2) : '',
                    ]);
                    $neBody = app(NeweggPricingController::class)->saveSprice($neReq)->getData(true);
                } catch (\Throwable $e) {
                    $neBody = ['success' => false, 'error' => $e->getMessage()];
                }
                if (empty($neBody['success'])) {
                    return response()->json(['success' => false, 'message' => 'Could not save price for Newegg: ' . ($neBody['error'] ?? 'failed')], 500);
                }
                $neSaved = isset($neBody['sprice']) && is_numeric($neBody['sprice']) ? (float) $neBody['sprice'] : 0.0;
                $neAsked = round((float) $request->input('sprice', 0), 2);

                return response()->json([
                    'success' => true,
                    'saved_only' => true,
                    'sprice' => $neSaved > 0 ? $neSaved : null,
                    'sgpft_percent' => $neBody['sgpft_percent'] ?? null,
                    'sroi_percent' => $neBody['sroi_percent'] ?? null,
                    'message' => $neSaved > 0
                        ? ('Saved $' . number_format($neSaved, 2) . ' for Newegg (same as /newegg-pricing-view)'
                            . (abs($neSaved - $neAsked) >= 0.005 ? ' — raised from $' . number_format($neAsked, 2) . ' to the Amazon floor' : ''))
                        : 'Cleared SPRICE for Newegg',
                ]);
            }
            if ($saveOnlyKey === 'pls') {
                // Same store as /pls-pricing (pls_data_views.value.sprice)
                return $this->savePlsSpriceFromMaster((string) $fullSku, round((float) $request->input('sprice', 0), 2), (float) $request->input('sgpft', 0), (float) $request->input('sroi', 0));
            }
            if (in_array($saveOnlyKey, ['depop', 'vinted', 'instagramshop', 'mercariwship', 'mercariwoship', 'fbmarketplace'], true)) {
                return $this->saveOnlyChannelSprice($saveOnlyKey, (string) $fullSku, round((float) $request->input('sprice', 0), 2));
            }

            if ($marketplace === 'amazon') {
                // Use Amazon datasheet: prefer SKU as stored in amazon_datsheets for consistency
                $amazonData = AmazonDatasheet::where('sku', $fullSku)->first();
                $skuToUse = $amazonData ? $amazonData->sku : $fullSku;
            } else {
                $skuToUse = $fullSku;
            }

            $sprice = floatval($request->input('sprice', 0));
            $sgpft = floatval($request->input('sgpft', 0));
            $sroi = floatval($request->input('sroi', 0));
            $spft = floatval($request->input('spft', 0));
            // Gross suggested ROI (SGROI) — amazon-tabulator-view; optional from Pricing Errors Fix
            $sgroi = $request->has('sgroi') ? floatval($request->input('sgroi')) : null;
            $amazonMargin = $request->has('amazon_margin') ? floatval($request->input('amazon_margin')) : null;
            $avgPft = $request->has('avg_pft') ? floatval($request->input('avg_pft')) : null;

            // Determine which data_view table to use (use resolved SKU)
            if ($marketplace === 'amazon') {
                $dataView = AmazonDataView::firstOrNew(['sku' => $skuToUse]);
            } elseif ($marketplace === 'ebay' || $marketplace === 'ebay1') {
                $dataView = EbayDataView::firstOrNew(['sku' => $skuToUse]);
            } elseif ($marketplace === 'ebaytwo' || $marketplace === 'ebay2') {
                $dataView = EbayTwoDataView::firstOrNew(['sku' => $skuToUse]);
            } elseif ($marketplace === 'ebaythree' || $marketplace === 'ebay3') {
                $dataView = EbayThreeDataView::firstOrNew(['sku' => $skuToUse]);
            } elseif ($marketplace === 'temu') {
                $dataView = TemuDataView::firstOrNew(['sku' => $skuToUse]);
            } elseif ($marketplace === 'temu2') {
                if (!Schema::hasTable('temu2_data_view')) {
                    return response()->json(['error' => 'Temu 2 is not set up. Run migrations (temu2_data_view).'], 503);
                }
                $dataView = Temu2DataView::firstOrNew(['sku' => $skuToUse]);
            } elseif ($marketplace === 'doba') {
                $dataView = DobaDataView::firstOrNew(['sku' => $skuToUse]);
            } elseif ($marketplace === 'walmart') {
                $dataView = WalmartDataView::firstOrNew(['sku' => $skuToUse]);
            } elseif ($marketplace === 'tiktok') {
                // Same store as /tiktok-pricing (tiktok_shop_data_views)
                $existingTtView = TiktokShopDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($skuToUse))])->first();
                $dataView = $existingTtView ?: new TiktokShopDataView(['sku' => $skuToUse]);
            } elseif ($marketplace === 'tiktok2' || $marketplace === 'tiktok 2' || $marketplace === 'tiktokshop2') {
                if (!Schema::hasTable('tiktok_two_shop_data_views')) {
                    return response()->json(['error' => 'TikTok 2 is not set up. Run migrations (tiktok_two_shop_data_views).'], 503);
                }
                $existingTt2View = TiktokTwoShopDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($skuToUse))])->first();
                $dataView = $existingTt2View ?: new TiktokTwoShopDataView(['sku' => $skuToUse]);
            } elseif ($marketplace === 'bestbuy' || $marketplace === 'bestbuyusa') {
                $dataView = BestbuyUSADataView::firstOrNew(['sku' => $skuToUse]);
            } elseif ($marketplace === 'macy' || $marketplace === 'macys') {
                $dataView = MacyDataView::firstOrNew(['sku' => $skuToUse]);
            } elseif ($marketplace === 'reverb') {
                $dataView = ReverbViewData::firstOrNew(['sku' => $skuToUse]);
            } elseif ($marketplace === 'topdawg') {
                if (!Schema::hasTable('topdawg_data_views')) {
                    return response()->json(['error' => 'TopDawg is not set up. Run migrations (topdawg_data_views).'], 503);
                }
                $dataView = TopDawgDataView::firstOrNew(['sku' => $skuToUse]);
            } elseif ($marketplace === 'shein') {
                if (!Schema::hasTable('shein_data_views')) {
                    return response()->json(['error' => 'Shein is not set up. Run migrations (shein_data_views).'], 503);
                }
                $dataView = \App\Models\SheinDataView::firstOrNew(['sku' => $skuToUse]);
            } elseif ($marketplace === 'faire') {
                if (!Schema::hasTable('faire_data_views')) {
                    return response()->json(['error' => 'Faire is not set up. Run migrations (faire_data_views).'], 503);
                }
                $existingFaireView = FaireDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($skuToUse))])->first();
                $dataView = $existingFaireView ?: new FaireDataView(['sku' => $skuToUse]);
            } elseif ($marketplace === 'aliexpress') {
                // Same store as /aliexpress-pricing (aliexpress_data_views.value.SPRICE)
                if (!Schema::hasTable('aliexpress_data_views')) {
                    return response()->json(['error' => 'AliExpress is not set up. Run migrations (aliexpress_data_views).'], 503);
                }
                $existingAeView = AliexpressDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($skuToUse))])->first();
                $dataView = $existingAeView ?: new AliexpressDataView(['sku' => $skuToUse]);
            } elseif ($marketplace === 'ppower' || $marketplace === 'purchasingpower' || $marketplace === 'purchase') {
                // Same store as /purchasing-power-pricing (purchasing_power_data_views.value.SPRICE)
                if (!Schema::hasTable('purchasing_power_data_views')) {
                    return response()->json(['error' => 'Purchasing Power is not set up. Run migrations (purchasing_power_data_views).'], 503);
                }
                $existingPpView = PurchasingPowerDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($skuToUse))])->first();
                $dataView = $existingPpView ?: new PurchasingPowerDataView(['sku' => $skuToUse]);
            } elseif ($marketplace === 'shopifyb2c' || $marketplace === 'sb2c' || $marketplace === 'shopify') {
                $dataView = Shopifyb2cDataView::firstOrNew(['sku' => $skuToUse]);
            } elseif ($marketplace === 'shopifyb2b' || $marketplace === 'sb2b') {
                $dataView = ShopifyB2BDataView::firstOrNew(['sku' => $skuToUse]);
            } elseif ($marketplace === 'fba') {
                $dataView = null; // FBA uses FbaManualData, handled below
            } else {
                return response()->json(['error' => 'Marketplace not supported'], 400);
            }

            if ($marketplace === 'fba') {
                // FBA SPRICE is stored in fba_manual_data (same as FBA page). Resolve base SKU -> FBA seller SKU.
                $fbaSellerSku = $this->findFbaSellerSkuForBase($fullSku);
                if ($fbaSellerSku === null || $fbaSellerSku === '') {
                    return response()->json(['error' => 'No FBA listing found for this SKU'], 400);
                }
                $fbaSellerSku = strtoupper(trim($fbaSellerSku));
                $manual = FbaManualData::where('sku', $fbaSellerSku)->first();
                if (!$manual) {
                    $manual = new FbaManualData();
                    $manual->sku = $fbaSellerSku;
                    $manual->data = [];
                }
                $data = is_array($manual->data) ? $manual->data : [];
                // Never persist 0 as a suggested price (clear uses empty / omit)
                if ($sprice > 0) {
                    $data['s_price'] = $sprice;
                    $data['SPRICE_STATUS'] = 'applied'; // saved but not pushed
                } else {
                    unset($data['s_price']);
                    $data['SPRICE_STATUS'] = '';
                }
                $manual->data = $data;
                $manual->save();

                return $this->finishSuggestedSaveWithSiblings($request, $fullSku, $marketplace, [
                    'sprice' => $sprice,
                    'sgpft' => $sgpft,
                    'sroi' => $sroi,
                    'spft' => $spft,
                    'amazon_margin' => $amazonMargin,
                    'avg_pft' => $avgPft,
                ]);
            }

            // Get existing value (Reverb uses 'values', others use 'value')
            if ($marketplace === 'reverb') {
                $value = is_array($dataView->values) ? $dataView->values : 
                         (is_string($dataView->values) ? json_decode($dataView->values, true) : []);
            } else {
                $value = is_array($dataView->value) ? $dataView->value : 
                         (is_string($dataView->value) ? json_decode($dataView->value, true) : []);
            }
            if (!is_array($value)) $value = [];
            
            // Never write 0 as SPRICE for siblings-apply path; for primary clear, remove keys instead of storing 0
            if ($sprice > 0) {
                if ($marketplace === 'walmart' || $marketplace === 'temu' || $marketplace === 'temu2' || $marketplace === 'topdawg') {
                    $value['sprice'] = $sprice;
                } else {
                    $value['SPRICE'] = $sprice;
                }
                $value['SGPFT'] = $sgpft;
                $value['SROI'] = $sroi;
                $value['SPFT'] = $spft;
                if ($sgroi !== null) {
                    $value['SGROI'] = $sgroi;
                    // Amazon UI also reads Spft%
                    if ($marketplace === 'amazon') {
                        $value['Spft%'] = $spft;
                    }
                }
                // Track SPRICE edit time (used by Push History same-day hide)
                $value['SPRICE_EDITED_AT'] = now()->toDateTimeString();
                // Every channel's Sprc Dil auto-push (twice a day) and "push-blue-prices" catch-up (every 10 min) recompute the rule
                // price and overwrite the saved one. A price set here is flagged manual so those jobs (and the TikTok / Temu pages)
                // leave it as it is; clearing the price removes the flag again (below).
                $value['SPRICE_MANUAL'] = true;
                // Doba: /doba_withoutship (Doba Pre-Paid) shows S PRC = S Pick = SPRICE - Ship, kept in S_SELF_PICK on this row
                if ($marketplace === 'doba') {
                    $dobaPmValues = $productMaster ? ($productMaster->Values ?? []) : [];
                    $dobaPmValues = is_array($dobaPmValues) ? $dobaPmValues : (json_decode((string) $dobaPmValues, true) ?: []);
                    $dobaShip = isset($dobaPmValues['ship']) ? (float) $dobaPmValues['ship'] : (float) ($productMaster->ship ?? 0);
                    $value['S_SELF_PICK'] = max(0, round($sprice - $dobaShip, 2));
                }

                // Temu / Temu2: keep lowercase keys used by /temu-decrease and /temu2-decrease
                // TopDawg: lowercase sprice only (same as /topdawg-pricing)
                if ($marketplace === 'walmart' || $marketplace === 'topdawg') {
                    unset($value['SPRICE']);
                } elseif ($marketplace === 'temu' || $marketplace === 'temu2') {
                    $value['sprice'] = $sprice;
                    $value['SPRICE'] = $sprice; // keep both so CVR + decrease stay in sync
                    $value['sgprft_percent'] = round($sgpft, 2);
                    $value['sroi_percent'] = round($sroi, 2);
                } else {
                    unset($value['sprice'], $value['sgpft'], $value['sroi'], $value['spft']);
                }
            } else {
                // Clear SPRICE on this SKU only — never leave literal 0
                unset(
                    $value['SPRICE'], $value['sprice'],
                    $value['SGPFT'], $value['sgpft'], $value['sgprft_percent'],
                    $value['SROI'], $value['sroi'], $value['sroi_percent'],
                    $value['SPFT'], $value['spft'],
                    $value['SPRICE_EDITED_AT'], $value['SPRICE_MANUAL']
                );
                if ($marketplace === 'doba') {
                    unset($value['S_SELF_PICK']);
                }
            }
            
            // Save to correct field (Reverb uses 'values', others use 'value')
            if ($marketplace === 'reverb') {
                $dataView->values = $value;
            } else {
                $dataView->value = $value;
            }
            $dataView->save();

            // /shopify-b2c-tabulator-view serves a 60s cached payload — drop it so the saved SPRICE shows at once
            if ($marketplace === 'shopifyb2c' || $marketplace === 'sb2c' || $marketplace === 'shopify') {
                \App\Http\Controllers\MarketPlace\Shopifyb2cController::forgetTabularDataCache();
            }

            // Temu 1 / Temu 2: the New Temu One / Two analytics pages have their own S PRC — keep it equal to this one
            if ($marketplace === 'temu' || $marketplace === 'temu2') {
                $this->syncNewTemuoneSpriceFromSuggested((string) $fullSku, $productMaster, $sprice, $marketplace);
            }

            // When saving Amazon suggested price, also sync to FBA if this SKU has FBA (so FBA page shows same sprice)
            if ($marketplace === 'amazon' && $sprice > 0) {
                $fbaSellerSku = $this->findFbaSellerSkuForBase($fullSku);
                if ($fbaSellerSku) {
                    $fbaSellerSku = strtoupper(trim($fbaSellerSku));
                    $fbaManual = FbaManualData::where('sku', $fbaSellerSku)->first();
                    if (!$fbaManual) {
                        $fbaManual = new FbaManualData();
                        $fbaManual->sku = $fbaSellerSku;
                        $fbaManual->data = [];
                    }
                    $fbaData = is_array($fbaManual->data) ? $fbaManual->data : [];
                    $fbaData['s_price'] = $sprice;
                    if (!isset($fbaData['SPRICE_STATUS']) || $fbaData['SPRICE_STATUS'] === '') {
                        $fbaData['SPRICE_STATUS'] = 'applied';
                    }
                    $fbaManual->data = $fbaData;
                    $fbaManual->save();
                }
            }

            $payload = [
                'sprice' => $sprice,
                'sgpft' => $sgpft,
                'sroi' => $sroi,
                'spft' => $spft,
                'amazon_margin' => $amazonMargin,
                'avg_pft' => $avgPft,
            ];

            // Promo/CPN can skip pair sync so Temu-only apply does not copy to Temu2 / Ebay siblings
            $skipPairSync = filter_var($request->input('skip_pair_sync', false), FILTER_VALIDATE_BOOLEAN);

            // Temu ↔ Temu2: any suggested price on one auto-applies to the other (same SKU)
            if (!$skipPairSync && ($marketplace === 'temu' || $marketplace === 'temu2')) {
                $otherTemu = $marketplace === 'temu' ? 'temu2' : 'temu';
                try {
                    if ($sprice > 0) {
                        $this->applySuggestedSpriceToSku($skuToUse, $otherTemu, $payload);
                    } else {
                        $this->clearSuggestedSpriceOnSku($skuToUse, $otherTemu);
                    }
                } catch (\Throwable $e) {
                    Log::warning('CVR Temu↔Temu2 SPRICE cross-apply failed', [
                        'sku' => $skuToUse,
                        'from' => $marketplace,
                        'to' => $otherTemu,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // Ebay1 ↔ Ebay2 ↔ Ebay3: same SPRICE on any one applies to the other two (same SKU)
            foreach ($skipPairSync ? [] : $this->ebaySiblingChannels($marketplace) as $otherEbay) {
                try {
                    if ($sprice > 0) {
                        $this->applySuggestedSpriceToSku($skuToUse, $otherEbay, $payload);
                    } else {
                        $this->clearSuggestedSpriceOnSku($skuToUse, $otherEbay);
                    }
                } catch (\Throwable $e) {
                    Log::warning('CVR Ebay SPRICE cross-apply failed', [
                        'sku' => $skuToUse,
                        'from' => $marketplace,
                        'to' => $otherEbay,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return $this->finishSuggestedSaveWithSiblings($request, $fullSku, $marketplace, $payload);
        } catch (\Exception $e) {
            Log::error('Error saving suggested data: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            $message = config('app.debug') ? $e->getMessage() : 'Failed to save';
            return response()->json(['error' => $message], 500);
        }
    }

    /**
     * Resolve FBA seller SKU for a product base SKU (scoped query — never loads full fba_table).
     */
    private function findFbaSellerSkuForBase(string $sku): ?string
    {
        $baseSku = strtoupper(trim($sku));
        if ($baseSku === '') {
            return null;
        }
        $fbaRow = FbaTable::query()
            ->select(['seller_sku'])
            ->where(function ($q) use ($baseSku, $sku) {
                $q->whereRaw('UPPER(TRIM(seller_sku)) = ?', [$baseSku])
                    ->orWhereRaw('UPPER(TRIM(seller_sku)) = ?', [$baseSku . ' FBA'])
                    ->orWhereRaw('UPPER(REPLACE(REPLACE(seller_sku, " FBA", ""), "FBA", "")) = ?', [$baseSku])
                    ->orWhere('seller_sku', 'LIKE', $sku . '%FBA%')
                    ->orWhere('seller_sku', 'LIKE', $sku . '%fba%');
            })
            ->where(function ($q) {
                $q->where('seller_sku', 'LIKE', '%FBA%')->orWhere('seller_sku', 'LIKE', '%fba%');
            })
            ->first();

        $seller = $fbaRow ? trim((string) ($fbaRow->seller_sku ?? '')) : '';
        return $seller !== '' ? $seller : null;
    }

    /**
     * Lean SPRICE write for one SKU/channel. Never writes 0. Used by Siblings Apply.
     */
    private function applySuggestedSpriceToSku(string $sku, string $marketplace, array $payload): bool
    {
        $sprice = floatval($payload['sprice'] ?? 0);
        if (!($sprice > 0)) {
            return false; // Do NOT apply 0 anywhere
        }

        $marketplace = strtolower(trim($marketplace));
        $sku = trim($sku);
        if ($sku === '' || $marketplace === '') {
            return false;
        }

        $productMaster = ProductMaster::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
            ?: ProductMaster::where('sku', 'LIKE', $sku . '%')
                ->where('sku', 'NOT LIKE', 'PARENT %')
                ->first();
        $fullSku = $productMaster ? trim((string) $productMaster->sku) : $sku;

        $sgpft = floatval($payload['sgpft'] ?? 0);
        $sroi = floatval($payload['sroi'] ?? 0);
        $spft = floatval($payload['spft'] ?? 0);

        if ($marketplace === 'fba') {
            $fbaSellerSku = $this->findFbaSellerSkuForBase($fullSku);
            if (!$fbaSellerSku) {
                return false;
            }
            $fbaSellerSku = strtoupper(trim($fbaSellerSku));
            $manual = FbaManualData::firstOrNew(['sku' => $fbaSellerSku]);
            $data = is_array($manual->data) ? $manual->data : [];
            $data['s_price'] = $sprice;
            $data['SPRICE_STATUS'] = 'applied';
            $manual->data = $data;
            $manual->save();
            return true;
        }

        $skuToUse = $fullSku;
        if ($marketplace === 'amazon') {
            $amazonData = AmazonDatasheet::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($fullSku)])->first()
                ?: AmazonDatasheet::where('sku', $fullSku)->first();
            $skuToUse = $amazonData ? $amazonData->sku : $fullSku;
        }

        $dataView = null;
        $usesValues = false;
        if ($marketplace === 'amazon') {
            $dataView = AmazonDataView::firstOrNew(['sku' => $skuToUse]);
        } elseif ($marketplace === 'ebay' || $marketplace === 'ebay1') {
            $dataView = EbayDataView::firstOrNew(['sku' => $skuToUse]);
        } elseif ($marketplace === 'ebaytwo' || $marketplace === 'ebay2') {
            $dataView = EbayTwoDataView::firstOrNew(['sku' => $skuToUse]);
        } elseif ($marketplace === 'ebaythree' || $marketplace === 'ebay3') {
            $dataView = EbayThreeDataView::firstOrNew(['sku' => $skuToUse]);
        } elseif ($marketplace === 'temu') {
            $dataView = TemuDataView::firstOrNew(['sku' => $skuToUse]);
        } elseif ($marketplace === 'temu2') {
            if (!Schema::hasTable('temu2_data_view')) {
                return false;
            }
            $dataView = Temu2DataView::firstOrNew(['sku' => $skuToUse]);
        } elseif ($marketplace === 'doba') {
            $dataView = DobaDataView::firstOrNew(['sku' => $skuToUse]);
        } elseif ($marketplace === 'walmart') {
            $dataView = WalmartDataView::firstOrNew(['sku' => $skuToUse]);
        } elseif ($marketplace === 'tiktok') {
            $existingTtView = TiktokShopDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($skuToUse))])->first();
            $dataView = $existingTtView ?: new TiktokShopDataView(['sku' => $skuToUse]);
        } elseif ($marketplace === 'tiktok2' || $marketplace === 'tiktok 2' || $marketplace === 'tiktokshop2') {
            if (!Schema::hasTable('tiktok_two_shop_data_views')) {
                return false;
            }
            $existingTt2View = TiktokTwoShopDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($skuToUse))])->first();
            $dataView = $existingTt2View ?: new TiktokTwoShopDataView(['sku' => $skuToUse]);
        } elseif ($marketplace === 'bestbuy' || $marketplace === 'bestbuyusa') {
            $dataView = BestbuyUSADataView::firstOrNew(['sku' => $skuToUse]);
        } elseif ($marketplace === 'macy' || $marketplace === 'macys') {
            $dataView = MacyDataView::firstOrNew(['sku' => $skuToUse]);
        } elseif ($marketplace === 'reverb') {
            $dataView = ReverbViewData::firstOrNew(['sku' => $skuToUse]);
            $usesValues = true;
        } elseif ($marketplace === 'topdawg') {
            if (!Schema::hasTable('topdawg_data_views')) {
                return false;
            }
            $dataView = TopDawgDataView::firstOrNew(['sku' => $skuToUse]);
        } elseif ($marketplace === 'shein') {
            if (!Schema::hasTable('shein_data_views')) {
                return false;
            }
            $dataView = \App\Models\SheinDataView::firstOrNew(['sku' => $skuToUse]);
        } elseif ($marketplace === 'faire') {
            if (!Schema::hasTable('faire_data_views')) {
                return false;
            }
            $existingFaireView = FaireDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($skuToUse))])->first();
            $dataView = $existingFaireView ?: new FaireDataView(['sku' => $skuToUse]);
        } elseif ($marketplace === 'aliexpress') {
            if (!Schema::hasTable('aliexpress_data_views')) {
                return false;
            }
            $existingAeView = AliexpressDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($skuToUse))])->first();
            $dataView = $existingAeView ?: new AliexpressDataView(['sku' => $skuToUse]);
        } elseif ($marketplace === 'ppower' || $marketplace === 'purchasingpower' || $marketplace === 'purchase') {
            if (!Schema::hasTable('purchasing_power_data_views')) {
                return false;
            }
            $existingPpView = PurchasingPowerDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($skuToUse))])->first();
            $dataView = $existingPpView ?: new PurchasingPowerDataView(['sku' => $skuToUse]);
        } elseif ($marketplace === 'shopifyb2c' || $marketplace === 'sb2c' || $marketplace === 'shopify') {
            $dataView = Shopifyb2cDataView::firstOrNew(['sku' => $skuToUse]);
        } elseif ($marketplace === 'shopifyb2b' || $marketplace === 'sb2b') {
            $dataView = ShopifyB2BDataView::firstOrNew(['sku' => $skuToUse]);
        } else {
            return false;
        }

        $value = $usesValues
            ? (is_array($dataView->values) ? $dataView->values : (is_string($dataView->values) ? json_decode($dataView->values, true) : []))
            : (is_array($dataView->value) ? $dataView->value : (is_string($dataView->value) ? json_decode($dataView->value, true) : []));
        if (!is_array($value)) {
            $value = [];
        }

        if ($marketplace === 'walmart' || $marketplace === 'temu' || $marketplace === 'temu2' || $marketplace === 'topdawg') {
            $value['sprice'] = $sprice;
        } else {
            $value['SPRICE'] = $sprice;
        }
        $value['SGPFT'] = $sgpft;
        $value['SROI'] = $sroi;
        $value['SPFT'] = $spft;
        $value['SPRICE_EDITED_AT'] = now()->toDateTimeString();
        $value['SPRICE_MANUAL'] = true; // siblings: same manual flag as the main SKU (rule jobs / TikTok pages keep the price)

        if ($marketplace === 'walmart' || $marketplace === 'topdawg') {
            unset($value['SPRICE']);
        } elseif ($marketplace === 'temu' || $marketplace === 'temu2') {
            $value['sprice'] = $sprice;
            $value['SPRICE'] = $sprice;
            $value['sgprft_percent'] = round($sgpft, 2);
            $value['sroi_percent'] = round($sroi, 2);
        } else {
            unset($value['sprice'], $value['sgpft'], $value['sroi'], $value['spft']);
        }

        if ($usesValues) {
            $dataView->values = $value;
        } else {
            $dataView->value = $value;
        }
        $dataView->save();

        // Temu 1 / Temu 2 (also reached via Temu ↔ Temu2 pairing and Siblings Apply): New Temu One / Two pages follow this price
        if ($marketplace === 'temu' || $marketplace === 'temu2') {
            $this->syncNewTemuoneSpriceFromSuggested((string) $fullSku, $productMaster, $sprice, $marketplace);
        }

        if ($marketplace === 'amazon') {
            $fbaSellerSku = $this->findFbaSellerSkuForBase($fullSku);
            if ($fbaSellerSku) {
                $fbaSellerSku = strtoupper(trim($fbaSellerSku));
                $fbaManual = FbaManualData::firstOrNew(['sku' => $fbaSellerSku]);
                $fbaData = is_array($fbaManual->data) ? $fbaManual->data : [];
                $fbaData['s_price'] = $sprice;
                if (!isset($fbaData['SPRICE_STATUS']) || $fbaData['SPRICE_STATUS'] === '') {
                    $fbaData['SPRICE_STATUS'] = 'applied';
                }
                $fbaManual->data = $fbaData;
                $fbaManual->save();
            }
        }

        return true;
    }

    /**
     * Other eBay channels that should receive the same SPRICE (Ebay1 ↔ Ebay2 ↔ Ebay3).
     *
     * @return list<string>
     */
    private function ebaySiblingChannels(string $marketplace): array
    {
        $m = strtolower(trim($marketplace));
        if (in_array($m, ['ebay', 'ebay1'], true)) {
            return ['ebay2', 'ebay3'];
        }
        if (in_array($m, ['ebaytwo', 'ebay2'], true)) {
            return ['ebay1', 'ebay3'];
        }
        if (in_array($m, ['ebaythree', 'ebay3'], true)) {
            return ['ebay1', 'ebay2'];
        }

        return [];
    }

    /**
     * /new-temuone (Temu 1 analytics page) keeps its own S PRC (NTO_SPRICE: Dil + CVR + LMP rules) and ignores the
     * sprice / SPRICE keys this modal writes, so the two pages showed different prices for the same SKU.
     * A price saved for Temu here is written there as a MANUAL S PRC (the page keeps a manual value as it is and the Dil rule
     * does not recompute it); clearing it hands the SKU back to the rules. Nothing is pushed — the page's own push queue
     * still decides that from the S Promo Base Prc it paints.
     *
     * @param  mixed  $productMaster  ProductMaster|null
     */
    private function syncNewTemuoneSpriceFromSuggested(string $fullSku, $productMaster, float $sprice, string $marketplace = 'temu'): void
    {
        $fullSku = trim($fullSku);
        if ($fullSku === '') {
            return;
        }
        try {
            // Temu 2 (/new-temu2) has the same kind of store (NT2_* keys on temu2_data_view) with the same manual flag.
            $store = $marketplace === 'temu2'
                ? new \App\Services\Support\NewTemutwoSuggestedPriceStore()
                : new \App\Services\Support\NewTemuoneSuggestedPriceStore();
            $store->loadForSkus([$fullSku]);
            if ($sprice > 0) {
                $values = $productMaster ? ($productMaster->Values ?: []) : [];
                $values = is_array($values) ? $values : [];
                $lp = 0.0;
                foreach ($values as $k => $v) {
                    if (strtolower((string) $k) === 'lp' && is_numeric($v)) {
                        $lp = (float) $v;
                    }
                }
                if ($lp == 0.0 && $productMaster && isset($productMaster->lp) && is_numeric($productMaster->lp)) {
                    $lp = (float) $productMaster->lp;
                }
                $temuShip = $productMaster ? ProductMasterTemuShip::forPricing($values, $productMaster) : 0.0;
                $store->writeExactSprice($fullSku, round($sprice, 2), $lp, (float) $temuShip, 0.0, [], true);
            } else {
                $store->clearSprice($fullSku);
            }
            $store->flush();
        } catch (\Throwable $e) {
            Log::warning('CVR SPRICE → New Temu One/Two sync failed', ['sku' => $fullSku, 'marketplace' => $marketplace, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Temu 3 (/temu3-decrease) repaints S PRC from the Dil / Std rules and ignores the stored value unless the row is flagged.
     * A price set from the modal is flagged SPRICE_MANUAL on temu3_data_view (the page shows it as saved, and the 05:55 / 21:55
     * dil:rule-sprice-apply run leaves it alone). Clearing it, or saving a different price from the page, removes the flag.
     */
    private function markTemu3SpriceManual(string $sku, bool $manual): void
    {
        $sku = trim($sku);
        if ($sku === '' || ! Schema::hasTable('temu3_data_view')) {
            return;
        }
        try {
            $row = \App\Models\Temu3DataView::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first();
            if (! $row) {
                return;
            }
            $value = is_array($row->value) ? $row->value : (json_decode((string) $row->value, true) ?: []);
            if ($manual) {
                $value['SPRICE_MANUAL'] = true;
            } else {
                unset($value['SPRICE_MANUAL']);
            }
            $row->value = $value;
            $row->save();
        } catch (\Throwable $e) {
            Log::warning('CVR SPRICE → Temu 3 manual flag failed', ['sku' => $sku, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Clear SPRICE keys on one SKU/channel (used to keep Temu ↔ Temu2 / Ebay1↔2↔3 in sync on clear).
     */
    private function clearSuggestedSpriceOnSku(string $sku, string $marketplace): bool
    {
        $marketplace = strtolower(trim($marketplace));
        $sku = trim($sku);
        if ($sku === '' || $marketplace === '') {
            return false;
        }

        $productMaster = ProductMaster::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
            ?: ProductMaster::where('sku', 'LIKE', $sku . '%')
                ->where('sku', 'NOT LIKE', 'PARENT %')
                ->first();
        $fullSku = $productMaster ? trim((string) $productMaster->sku) : $sku;

        if ($marketplace === 'temu') {
            $dataView = TemuDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($fullSku)])->first()
                ?: TemuDataView::where('sku', $fullSku)->first();
        } elseif ($marketplace === 'temu2') {
            if (!Schema::hasTable('temu2_data_view')) {
                return false;
            }
            $dataView = Temu2DataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($fullSku)])->first()
                ?: Temu2DataView::where('sku', $fullSku)->first();
        } elseif ($marketplace === 'ebay' || $marketplace === 'ebay1') {
            $dataView = EbayDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($fullSku)])->first()
                ?: EbayDataView::where('sku', $fullSku)->first();
        } elseif ($marketplace === 'ebaytwo' || $marketplace === 'ebay2') {
            $dataView = EbayTwoDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($fullSku)])->first()
                ?: EbayTwoDataView::where('sku', $fullSku)->first();
        } elseif ($marketplace === 'ebaythree' || $marketplace === 'ebay3') {
            $dataView = EbayThreeDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($fullSku)])->first()
                ?: EbayThreeDataView::where('sku', $fullSku)->first();
        } else {
            return false;
        }

        if (!$dataView) {
            return true;
        }

        $value = is_array($dataView->value)
            ? $dataView->value
            : (is_string($dataView->value) ? json_decode($dataView->value, true) : []);
        if (!is_array($value)) {
            $value = [];
        }

        unset(
            $value['SPRICE'], $value['sprice'],
            $value['SGPFT'], $value['sgpft'], $value['sgprft_percent'],
            $value['SROI'], $value['sroi'], $value['sroi_percent'],
            $value['SPFT'], $value['spft']
        );
        $dataView->value = $value;
        $dataView->save();

        // Temu 1 / Temu 2 cleared here → the New Temu One / Two page goes back to its rule price
        if ($marketplace === 'temu' || $marketplace === 'temu2') {
            $this->syncNewTemuoneSpriceFromSuggested((string) $fullSku, $productMaster ?? null, 0.0, $marketplace);
        }

        return true;
    }

    /**
     * After a successful SPRICE save, optionally copy the same SPRICE to sibling child SKUs (same parent).
     * Never applies 0 to siblings.
     * Temu / Temu2: siblings get both channels (same as primary Temu↔Temu2 cross-apply).
     * Ebay1 / Ebay2 / Ebay3: siblings get all three channels.
     */
    /**
     * SKU (UPPER) => ['price' => x, 'channel' => 'eBay1'] : the first saved channel SPRICE of each SKU, in a fixed order
     * (consumer channels first, B2B-style channels last). Used when Amazon has no SPRICE of its own, exactly like the
     * modal's "SPRICE $" box (Amazon's, else any channel's).
     */
    private function loadModalSpriceFallbackBySku(array $skus): array
    {
        $skus = array_values(array_unique(array_filter(array_map(fn ($s) => trim((string) $s), $skus))));
        if (! $skus) {
            return [];
        }
        // [label, model, column, keys that hold the SPRICE]
        $sources = [
            ['eBay1', EbayDataView::class, 'value', ['SPRICE']],
            ['eBay2', EbayTwoDataView::class, 'value', ['SPRICE']],
            ['eBay3', EbayThreeDataView::class, 'value', ['SPRICE']],
            ['Temu', TemuDataView::class, 'value', ['sprice', 'SPRICE']],
            ['Temu2', Temu2DataView::class, 'value', ['sprice', 'SPRICE']],
            ['Walmart', WalmartDataView::class, 'value', ['sprice']],
            ['TikTok', TiktokShopDataView::class, 'value', ['SPRICE']],
            ['TikTok 2', TiktokTwoShopDataView::class, 'value', ['SPRICE']],
            ['Shopify B2C', Shopifyb2cDataView::class, 'value', ['SPRICE']],
            ['Doba', DobaDataView::class, 'value', ['SPRICE']],
            ['BestBuy', BestbuyUSADataView::class, 'value', ['SPRICE']],
            ['Macy', MacyDataView::class, 'value', ['SPRICE']],
            ['Reverb', ReverbViewData::class, 'values', ['SPRICE']],
            ['Shein', \App\Models\SheinDataView::class, 'value', ['SPRICE']],
            ['AliExpress', AliexpressDataView::class, 'value', ['SPRICE']],
            ['Faire', FaireDataView::class, 'value', ['SPRICE']],
            ['Purchasing Power', PurchasingPowerDataView::class, 'value', ['SPRICE']],
            ['TopDawg', TopDawgDataView::class, 'value', ['sprice']],
            ['Shopify B2B', ShopifyB2BDataView::class, 'value', ['SPRICE']],
        ];
        $out = [];
        foreach ($sources as [$label, $model, $col, $keys]) {
            try {
                if (! class_exists($model)) {
                    continue;
                }
                $table = (new $model())->getTable();
                if (! Schema::hasTable($table)) {
                    continue;
                }
                foreach (array_chunk($skus, 800) as $chunk) {
                    foreach ($model::whereIn('sku', $chunk)->get(['sku', $col]) as $row) {
                        $key = strtoupper(trim((string) $row->sku));
                        if ($key === '' || isset($out[$key])) {
                            continue;
                        }
                        $v = $row->{$col};
                        $v = is_array($v) ? $v : (is_string($v) ? json_decode($v, true) : []);
                        if (! is_array($v)) {
                            continue;
                        }
                        foreach ($keys as $k) {
                            if (isset($v[$k]) && is_numeric($v[$k]) && (float) $v[$k] > 0) {
                                $out[$key] = ['price' => round((float) $v[$k], 2), 'channel' => $label];
                                break;
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('CVR modal SPRICE fallback: ' . $label . ' skipped — ' . $e->getMessage());
            }
        }
        // B2B / CJdropshipping (stored in channel_sprices)
        try {
            if (Schema::hasTable('channel_sprices')) {
                foreach (array_chunk($skus, 800) as $chunk) {
                    foreach (\App\Models\ChannelSprice::whereIn('sku', $chunk)->where('sprice', '>', 0)->orderBy('id')->get(['sku', 'channel', 'sprice']) as $row) {
                        $key = strtoupper(trim((string) $row->sku));
                        if ($key !== '' && ! isset($out[$key])) {
                            $out[$key] = ['price' => round((float) $row->sprice, 2), 'channel' => (string) $row->channel];
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('CVR modal SPRICE fallback: channel_sprices skipped — ' . $e->getMessage());
        }

        return $out;
    }

    /** "+$ SPRICE" amount added to the siblings' price (0 when empty / invalid; negative values lower the siblings' price). */
    private function siblingsAddAmount(Request $request): float
    {
        $add = $request->input('siblings_add');
        if ($add === null || $add === '' || !is_numeric($add)) {
            return 0.0;
        }

        return max(-10000.0, min(10000.0, round((float) $add, 2)));
    }

    private function finishSuggestedSaveWithSiblings(Request $request, string $fullSku, string $marketplace, array $payload)
    {
        $applySiblings = filter_var($request->input('apply_siblings'), FILTER_VALIDATE_BOOLEAN);
        $siblingSaved = [];
        $sprice = floatval($payload['sprice'] ?? 0);
        $marketplace = strtolower(trim($marketplace));

        $channels = [$marketplace];
        if ($marketplace === 'temu' || $marketplace === 'temu2') {
            $channels[] = $marketplace === 'temu' ? 'temu2' : 'temu';
        }
        foreach ($this->ebaySiblingChannels($marketplace) as $ebayCh) {
            $channels[] = $ebayCh;
        }
        $channels = array_values(array_unique($channels));

        // Siblings Apply only when there is a real (non-zero) suggested price.
        // "+$ SPRICE" (siblings_add): siblings get this SPRICE + that amount (e.g. 7.44 + 0.01 = 7.45), never the same price.
        if ($applySiblings && $sprice > 0) {
            $siblingPayload = $payload;
            $siblingPayload['sprice'] = max(0.01, round($sprice + $this->siblingsAddAmount($request), 2)); // negative "+$" lowers it, never below $0.01
            foreach ($this->resolveSiblingSkus($fullSku) as $sibSku) {
                if (strtoupper(trim((string) $sibSku)) === strtoupper(trim($fullSku))) {
                    continue;
                }
                $anyOk = false;
                foreach ($channels as $ch) {
                    try {
                        if ($this->applySuggestedSpriceToSku((string) $sibSku, $ch, $siblingPayload)) {
                            $anyOk = true;
                        }
                    } catch (\Throwable $e) {
                        Log::warning('CVR siblings SPRICE save failed', [
                            'sku' => $sibSku,
                            'marketplace' => $ch,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
                if ($anyOk) {
                    $siblingSaved[] = $sibSku;
                }
            }
        }

        return response()->json([
            'success' => true,
            'siblings_applied' => $siblingSaved,
            'siblings_count' => count($siblingSaved),
            'temu_cross_applied' => in_array($marketplace, ['temu', 'temu2'], true),
            'message' => count($siblingSaved)
                ? ('Saved (+' . count($siblingSaved) . ' siblings)')
                : 'Saved',
        ]);
    }

    /**
     * Push price to marketplace (Amazon or Doba) for a specific SKU
     * Similar to OverallAmazonController::applyAmazonPrice
     */
    public function pushPriceToAmazon(Request $request)
    {
        try {
            // Log incoming request for debugging
            Log::info('CVR Master - Push price request received', [
                'sku' => $request->input('sku'),
                'price' => $request->input('price'),
                'marketplace' => $request->input('marketplace'),
                'apply_siblings' => $request->input('apply_siblings'),
                'all_input' => $request->all()
            ]);

            // Validate request
            $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
                'sku' => 'required|string',
                'price' => 'required|numeric|min:0.01|max:999999.99',
                'marketplace' => 'required|string'
            ]);

            if ($validator->fails()) {
                Log::warning('CVR Master - Validation failed', [
                    'errors' => $validator->errors()->toArray()
                ]);
                
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed: ' . $validator->errors()->first(),
                    'errors' => $validator->errors()->toArray()
                ], 400);
            }

            $skuRaw = trim((string) $request->input('sku'));
            $sku = strtoupper($skuRaw);
            $rawPrice = $request->input('price');
            // Normalize "Ebay 3" / "eBay3" / "ebaythree" → compact lowercase keys
            $marketplace = preg_replace('/\s+/', '', strtolower(trim((string) $request->input('marketplace'))));

            // Never push when price is null / empty / zero
            if ($rawPrice === null || $rawPrice === '' || !is_numeric($rawPrice)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Price is required and must be a number greater than 0.'
                ], 400);
            }

            $price = round(floatval($rawPrice), 2);
            if ($price <= 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot push — price is 0 or empty.'
                ], 400);
            }

            $selfPickPrice = $request->has('self_pick_price')
                ? round(floatval($request->input('self_pick_price')), 2)
                : null;

            // Handle different marketplaces (API push where available)
            if ($marketplace === 'amazon') {
                $response = $this->pushToAmazon($sku, $price);
            } elseif (in_array($marketplace, ['doba_withoutship', 'dobawithoutship'], true)) {
                $response = $this->pushToDoba($sku, $price, $selfPickPrice ?? $price, true);
            } elseif ($marketplace === 'doba') {
                $response = $this->pushToDoba($sku, $price, $selfPickPrice);
            } elseif ($marketplace === 'walmart') {
                $response = $this->pushToWalmart($sku, $price);
            } elseif ($marketplace === 'sb2c' || $marketplace === 'shopifyb2c' || $marketplace === 'shopify') {
                $response = $this->pushToShopifyB2C($sku, $price);
            } elseif ($marketplace === 'sb2b' || $marketplace === 'shopifyb2b') {
                $response = $this->pushToShopifyB2B($sku, $price);
            } elseif ($marketplace === 'pls' || $marketplace === 'prolightsounds') {
                $response = $this->pushToPls($skuRaw !== '' ? $skuRaw : $sku, $price);
            } elseif ($marketplace === 'reverb') {
                $response = $this->pushToReverb($sku, $price);
            } elseif ($marketplace === 'fba') {
                $response = $this->pushToFba($sku, $price);
            } elseif ($marketplace === 'ebay' || $marketplace === 'ebay1') {
                $response = $this->pushToEbay($sku, $price);
            } elseif ($marketplace === 'ebay2' || $marketplace === 'ebaytwo') {
                $response = $this->pushToEbay2($sku, $price);
            } elseif ($marketplace === 'ebay3' || $marketplace === 'ebaythree') {
                $response = $this->pushToEbay3($sku, $price);
            } elseif ($marketplace === 'bestbuy' || $marketplace === 'bestbuyusa') {
                $response = $this->pushToBestBuy($sku, $price);
            } elseif ($marketplace === 'macy' || $marketplace === 'macys') {
                $response = $this->pushToMacy($sku, $price);
            } elseif ($marketplace === 'ppower' || $marketplace === 'purchasingpower' || $marketplace === 'purchase') {
                // Keep original SKU case. Mirakl OF21 sku match is case-sensitive.
                $response = $this->pushToPurchasingPower($skuRaw !== '' ? $skuRaw : $sku, $price);
            } elseif ($marketplace === 'wayfair') {
                // Keep original SKU case: Wayfair supplier part numbers are matched as sent.
                $response = $this->pushToWayfair($skuRaw !== '' ? $skuRaw : $sku, $price);
            } elseif ($marketplace === 'topdawg') {
                $response = $this->pushToTopDawg($sku, $price);
            } elseif ($marketplace === 'faire') {
                // Keep original SKU case/spacing for Faire metric + API lookup
                $response = $this->pushToFaire(
                    $skuRaw !== '' ? $skuRaw : $sku,
                    $price,
                    $request->input('product_id')
                );
            } elseif ($marketplace === 'temu') {
                // Keep original SKU case for Temu metric lookup; resolve goods_id/sku_id when omitted (PEF)
                [$temuGoodsId, $temuSkuId] = $this->resolveTemuPushIds(
                    $skuRaw !== '' ? $skuRaw : $sku,
                    $request->input('goods_id'),
                    $request->input('sku_id'),
                    false
                );
                $response = $this->pushToTemu(
                    $skuRaw !== '' ? $skuRaw : $sku,
                    $price,
                    $temuGoodsId,
                    $temuSkuId
                );
            } elseif ($marketplace === 'temu2') {
                [$temu2GoodsId, $temu2SkuId] = $this->resolveTemuPushIds(
                    $skuRaw !== '' ? $skuRaw : $sku,
                    $request->input('goods_id'),
                    $request->input('sku_id'),
                    true
                );
                $response = $this->pushToTemu2(
                    $skuRaw !== '' ? $skuRaw : $sku,
                    $price,
                    $temu2GoodsId,
                    $temu2SkuId
                );
            } elseif (in_array($marketplace, ['tiktok', 'tiktok1', 'tiktokshop', 'tiktokshop1'], true)) {
                $response = $this->pushToTikTok($sku, $price);
            } elseif (in_array($marketplace, ['tiktok2', 'tiktokshop2'], true)) {
                $response = $this->pushToTikTok2($sku, $price);
            } elseif ($marketplace === 'aliexpress') {
                $response = $this->pushToAliexpress($skuRaw !== '' ? $skuRaw : $sku, $price);
            } elseif ($marketplace === 'shein') {
                $response = $this->pushToShein($skuRaw !== '' ? $skuRaw : $sku, $price);
            } elseif ($marketplace === 'alibaba') {
                // Same API push as /alibaba analytics page (AlibabaAnalyticsController::pushPrice)
                $response = $this->pushViaChannelController('Alibaba', $skuRaw !== '' ? $skuRaw : $sku, $price, function (Request $subReq) {
                    return app(AlibabaAnalyticsController::class)->pushPrice($subReq, app(\App\Services\AlibabaApiService::class));
                });
            } elseif ($marketplace === 'temu3') {
                // Temu 3 has no price API: this only saves the base price on the Temu 3 price sheet.
                $response = $this->pushViaChannelController('Temu 3', $skuRaw !== '' ? $skuRaw : $sku, $price, function (Request $subReq) {
                    return app(Temu3Controller::class)->pushTemu3Price($subReq);
                }, true);
            } elseif (in_array(preg_replace('/[^a-z0-9]/', '', $marketplace), ['vinted', 'instagramshop', 'depop', 'mercariwship', 'mercariwoship', 'fbmarketplace'], true)) {
                // No price API for these channels: store the suggested price on the channel's own pricing store.
                $response = $this->saveOnlyChannelSprice(preg_replace('/[^a-z0-9]/', '', $marketplace), $skuRaw !== '' ? $skuRaw : $sku, $price);
            } elseif (in_array($marketplace, ['b2b', 'cjdropshipping'], true)) {
                // No price API and no own pricing page: the price is stored as that channel's SPRICE (channel_sprices) — saved only
                $pm = $this->resolveProductMasterBySku($skuRaw !== '' ? $skuRaw : $sku);
                $response = $this->saveChannelSpriceLikeItsPage($marketplace, (string) ($pm ? $pm->sku : ($skuRaw !== '' ? $skuRaw : $sku)), $price);
            } elseif ($marketplace === 'newegg') {
                // Same API push as /newegg pricing page (NeweggPricingController::pushPriceToNewegg)
                $response = $this->pushViaChannelController('Newegg', $skuRaw !== '' ? $skuRaw : $sku, $price, function (Request $subReq) {
                    return app(NeweggPricingController::class)->pushPriceToNewegg($subReq, app(\App\Services\NeweggApiService::class));
                });
            } else {
                return response()->json([
                    'success' => false,
                    'message' => "Price push is not available for this channel ($marketplace). Supported: Amazon, eBay1/2/3, Doba, Walmart, Shopify, SB2B, BestBuy, Macy, PPower, Wayfair, Reverb, TopDawg, Faire, Temu, Temu2, TikTok, TikTok 2, AliExpress, Shein, Alibaba, Newegg, PLS, FBA."
                ], 400);
            }

            $applySiblings = filter_var($request->input('apply_siblings'), FILTER_VALIDATE_BOOLEAN);
            // Never push 0 / empty to siblings
            if (!$applySiblings || !($price > 0)) {
                return $response;
            }

            $primaryData = method_exists($response, 'getData') ? $response->getData(true) : [];
            if (empty($primaryData['success'])) {
                return $response;
            }

            $siblingResults = [];
            foreach ($this->resolveSiblingSkus($sku) as $sibSku) {
                if (strtoupper(trim((string) $sibSku)) === strtoupper(trim($sku))) {
                    continue;
                }
                $sibPayload = [
                    'sku' => $sibSku,
                    'price' => round($price + $this->siblingsAddAmount($request), 2),
                    'marketplace' => $marketplace,
                    'apply_siblings' => 0,
                ];
                if ($selfPickPrice !== null && $selfPickPrice > 0) {
                    $sibPayload['self_pick_price'] = $selfPickPrice;
                }
                $subReq = Request::create('/cvr-master-push-price', 'POST', $sibPayload);
                $subReq->headers->set('Accept', 'application/json');
                try {
                    $sibResp = $this->pushPriceToAmazon($subReq);
                    $sibData = method_exists($sibResp, 'getData') ? $sibResp->getData(true) : [];
                    $siblingResults[] = [
                        'sku' => $sibSku,
                        'success' => !empty($sibData['success']),
                        'message' => $sibData['message'] ?? ($sibData['error'] ?? ''),
                    ];
                } catch (\Throwable $e) {
                    $siblingResults[] = [
                        'sku' => $sibSku,
                        'success' => false,
                        'message' => $e->getMessage(),
                    ];
                }
            }

            $okSiblings = count(array_filter($siblingResults, fn ($r) => !empty($r['success'])));
            $baseMsg = $primaryData['message'] ?? 'Price pushed';
            if (count($siblingResults) > 0) {
                $baseMsg .= ' (+' . $okSiblings . '/' . count($siblingResults) . ' siblings)';
            }

            return response()->json([
                'success' => true,
                'message' => $baseMsg,
                'siblings' => $siblingResults,
                'siblings_count' => $okSiblings,
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::error('CVR Master - Validation exception', [
                'errors' => $e->errors()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Validation error: ' . $e->getMessage(),
                'errors' => $e->errors()
            ], 400);
            
        } catch (\Exception $e) {
            Log::error('CVR Master - Exception in pushPriceToAmazon', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'An error occurred: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delegate a push to an existing channel controller (same code path as that channel's own pricing page)
     * and normalise its JSON into the {success, message} shape the Price Increase UI expects.
     */
    private function pushViaChannelController(string $label, string $sku, float $price, callable $call, bool $savedOnly = false): JsonResponse
    {
        try {
            $subReq = Request::create('/cvr-master-channel-push', 'POST', ['sku' => $sku, 'price' => $price]);
            $subReq->headers->set('Accept', 'application/json');
            $resp = $call($subReq);
            $data = method_exists($resp, 'getData') ? $resp->getData(true) : [];
            if (! empty($data['success'])) {
                return response()->json([
                    'success' => true,
                    'message' => $data['message'] ?? ('Price $' . number_format($price, 2) . " pushed to {$label} for SKU: {$sku}"),
                    'saved_only' => $savedOnly,
                    'result' => $data,
                ]);
            }
            $first = is_array($data['results'][0] ?? null) ? $data['results'][0] : [];
            $msg = $data['message'] ?? $data['error'] ?? ($first['message'] ?? $first['error'] ?? null);

            return response()->json([
                'success' => false,
                'message' => is_string($msg) && $msg !== '' ? $msg : "Failed to push price to {$label}",
            ], 400);
        } catch (\Throwable $e) {
            Log::error("CVR Master - {$label} push exception", ['sku' => $sku, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => "{$label} API error: " . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Wayfair / Temu 3 / Alibaba save through their own page's endpoint (same store, same rules);
     * CJdropshipping and B2B have no page, so their SPRICE lives in channel_sprices.
     */
    private function saveChannelSpriceLikeItsPage(string $key, string $sku, float $price): JsonResponse
    {
        $labels = ['wayfair' => 'Wayfair', 'temu3' => 'Temu 3', 'alibaba' => 'Alibaba', 'cjdropshipping' => 'CJdropshipping', 'b2b' => 'B2B'];
        $label = $labels[$key] ?? $key;
        try {
            if ($key === 'wayfair') {
                $body = app(WayfairController::class)->saveWayfairSpriceUpdates(
                    Request::create('/wayfair/pricing-save-sprice', 'POST', ['manual' => 1, 'updates' => [['sku' => $sku, 'sprice' => $price]]])
                )->getData(true);
            } elseif ($key === 'temu3') {
                $body = app(Temu3Controller::class)->saveTemu3Sprice(
                    Request::create('/temu3-pricing/save-sprice', 'POST', ['sku' => $sku, 'sprice' => $price > 0 ? $price : 0])
                )->getData(true);
            } elseif ($key === 'alibaba') {
                $body = app(AlibabaAnalyticsController::class)->saveSprice(
                    Request::create('/alibaba-analytics/save-sprice', 'POST', ['updates' => [['sku' => $sku, 'sprice' => $price > 0 ? $price : null]]])
                )->getData(true);
            } else {
                if (! Schema::hasTable('channel_sprices')) {
                    return response()->json(['success' => false, 'message' => "Could not save price for {$label}: run php artisan migrate (channel_sprices)"], 503);
                }
                if ($price > 0) {
                    \App\Models\ChannelSprice::updateOrCreate(['sku' => trim($sku), 'channel' => $key], ['sprice' => $price]);
                } else {
                    \App\Models\ChannelSprice::where('sku', trim($sku))->where('channel', $key)->delete();
                }
                $body = ['success' => true];
            }
            if (empty($body['success'])) {
                return response()->json(['success' => false, 'message' => "Could not save price for {$label}: " . ($body['message'] ?? $body['error'] ?? 'failed')], 500);
            }
            if ($key === 'temu3') {
                // Page repaints from its rules; flag this row so /temu3-decrease shows the price saved here
                $this->markTemu3SpriceManual($sku, $price > 0);
            }

            return response()->json([
                'success' => true,
                'saved_only' => true,
                'message' => $price > 0 ? ('Saved $' . number_format($price, 2) . " for {$label}") : "Cleared SPRICE for {$label}",
            ]);
        } catch (\Throwable $e) {
            Log::error("CVR Master - {$label} SPRICE save failed", ['sku' => $sku, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => "Could not save price for {$label}: " . $e->getMessage()], 500);
        }
    }

    /**
     * PLS SPRICE — exactly what /pls-pricing stores: pls_data_views.value.sprice (+ sgpft / sroi).
     * The row is found like /pls-pricing does (normalized SKU: dashes / underscores / spaces / case), so both pages share one row.
     */
    private function savePlsSpriceFromMaster(string $sku, float $price, float $sgpft, float $sroi): JsonResponse
    {
        try {
            $row = \App\Models\PLSDataView::where('sku', $sku)->first()
                ?: \App\Models\PLSDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->first();
            if (! $row) {
                $norm = \App\Models\ShopifySku::normalizeSkuForShopifyLookup($sku);
                \App\Models\PLSDataView::query()->whereNotNull('sku')->where('sku', '!=', '')->orderBy('id')
                    ->chunkById(500, function ($rows) use (&$row, $norm) {
                        foreach ($rows as $r) {
                            if (\App\Models\ShopifySku::normalizeSkuForShopifyLookup($r->sku) === $norm) {
                                $row = $r;

                                return false;
                            }
                        }

                        return true;
                    });
            }
            $row = $row ?: new \App\Models\PLSDataView(['sku' => trim($sku)]);
            $value = is_array($row->value) ? $row->value : (json_decode((string) ($row->value ?? ''), true) ?: []);
            if ($price > 0) {
                $value['sprice'] = $price;
                $value['SPRICE'] = $price;
                $value['sgpft'] = round($sgpft, 2);
                $value['sroi'] = round($sroi, 2);
                $value['SPRICE_MANUAL'] = true; // pls:sprc-dil-auto-push / pls:push-blue-prices leave a hand-set price alone
            } else {
                unset($value['sprice'], $value['SPRICE'], $value['sgpft'], $value['sroi'], $value['SPRICE_MANUAL']);
            }
            $row->value = $value;
            $row->save();

            return response()->json([
                'success' => true,
                'saved_only' => true,
                'message' => $price > 0 ? ('Saved $' . number_format($price, 2) . ' for PLS (same as /pls-pricing)') : 'Cleared SPRICE for PLS',
            ]);
        } catch (\Throwable $e) {
            Log::error('CVR Master - PLS SPRICE save failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Could not save price for PLS: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Channels without a price API (Vinted, Instagram Shop, Depop, Mercari, FB Marketplace):
     * save the suggested price (SPRICE) on that channel's own store. Nothing is sent to the marketplace.
     */
    private function saveOnlyChannelSprice(string $key, string $sku, float $price): JsonResponse
    {
        $labels = [
            'vinted' => 'Vinted', 'instagramshop' => 'Instagram Shop', 'depop' => 'Depop',
            'mercariwship' => 'Mercari w Ship', 'mercariwoship' => 'Mercari w/o Ship', 'fbmarketplace' => 'FB Marketplace',
        ];
        $label = $labels[$key] ?? $key;
        try {
            $skuUpper = strtoupper(trim($sku));
            if (in_array($key, ['vinted', 'instagramshop', 'depop'], true)) {
                $model = ['vinted' => \App\Models\VintedPricing::class, 'instagramshop' => \App\Models\InstagramPricing::class, 'depop' => \App\Models\DepopPricing::class][$key];
                $row = $model::query()->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->first();
                if ($row) {
                    $row->sprice = $price > 0 ? $price : null; // 0 / empty clears the saved SPRICE
                    $row->save();
                } elseif ($price > 0) {
                    $model::query()->create(['sku' => trim($sku), 'sprice' => $price]);
                }
            } else {
                $model = [
                    'mercariwship' => \App\Models\MercariWShipDataView::class,
                    'mercariwoship' => \App\Models\MercariWoShipDataView::class,
                    'fbmarketplace' => \App\Models\FBMarketplaceDataView::class,
                ][$key];
                $row = $model::query()->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->first() ?: new $model(['sku' => trim($sku)]);
                $value = is_array($row->value) ? $row->value : [];
                if ($price > 0) {
                    $value['SPRICE'] = $price;
                    if (array_key_exists('sprice', $value)) {
                        $value['sprice'] = $price; // keep the lower-case twin (rule job) in step
                    }
                    $value['SPRICE_MANUAL'] = true; // typed by hand: the dil:rule-sprice-apply job (FB) leaves it alone
                } else {
                    unset($value['SPRICE'], $value['SPRICE_MANUAL']); // 0 / empty clears the saved SPRICE
                }
                $value['SPRICE_EDITED_AT'] = now()->toDateTimeString();
                $row->value = $value;
                // The channel's analytics page (/mercari-*-tabulator-view, /fb-marketplace-tabulator-view) reads the
                // listing-status `sprice` first — keep it in step so both pages show the same price.
                $statusModel = [
                    'mercariwship' => \App\Models\MercariWShipListingStatus::class,
                    'mercariwoship' => \App\Models\MercariWoShipListingStatus::class,
                    'fbmarketplace' => \App\Models\FBMarketplaceListingStatus::class,
                ][$key];
                $status = $statusModel::query()->whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->first() ?: new $statusModel(['sku' => trim($sku)]);
                $statusVal = is_array($status->value) ? $status->value : (json_decode((string) ($status->value ?? ''), true) ?: []);
                if ($price > 0) {
                    $statusVal['sprice'] = $price;
                    $statusVal['sprice_manual'] = true; // the channel page then shows it exactly as saved
                } else {
                    unset($statusVal['sprice'], $statusVal['sprice_manual']);
                }
                $status->value = $statusVal;
                $status->save();
                $row->save();
            }

            return response()->json([
                'success' => true,
                'saved_only' => true,
                'message' => $price > 0
                    ? "Saved \$" . number_format($price, 2) . " for {$label} — not pushed (no price API for this channel)"
                    : "Cleared SPRICE for {$label}",
            ]);
        } catch (\Throwable $e) {
            Log::error("CVR Master - {$label} save-only failed", ['sku' => $sku, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => "Could not save price for {$label}: " . $e->getMessage()], 500);
        }
    }

    /**
     * Push price to Amazon
     */
    private function pushToAmazon($sku, $price)
    {
        try {
            // Prefer exact seller MSKU from `amazon_datsheets` (same as OverallAmazonController::applyAmazonPrice);
            // CVR was passing strtoupper($sku) only, which can miss case/spacing and fail Listings API lookup.
            $resolved = \App\Models\AmazonDatasheet::resolveSellerMskuByProductKey(
                str_replace("\xc2\xa0", ' ', (string) $sku)
            );
            $apiSku = ($resolved !== null && $resolved !== '') ? $resolved : (string) $sku;

            // Push to Amazon using SP API
            $service = new AmazonSpApiService();
            $result = $service->updateAmazonPriceUS($apiSku, $price);

            // Check if the response indicates errors
            if (isset($result['errors']) && !empty($result['errors'])) {
                // Save error status to amazon_data_view
                $this->savePricePushStatus($sku, 'amazon', 'error', $price);

                $errDetail = collect($result['errors'])
                    ->map(function ($e) {
                        if (is_string($e)) {
                            return $e;
                        }
                        if (! is_array($e)) {
                            return null;
                        }

                        return $e['message'] ?? $e['code'] ?? null;
                    })
                    ->filter()
                    ->unique()
                    ->implode('; ');
                $failMessage = $errDetail !== ''
                    ? 'Failed to push price to Amazon: '.$errDetail
                    : 'Failed to push price to Amazon.';
                
                Log::error('CVR Master - Amazon price push failed', [
                    'sku' => $sku,
                    'price' => $price,
                    'errors' => $result['errors']
                ]);
                
                return response()->json([
                    'success' => false,
                    'message' => $failMessage,
                    'errors' => $result['errors']
                ], 400);
            }

            // Save success status
            $this->savePricePushStatus($sku, 'amazon', 'pushed', $price);
            
            Log::info('CVR Master - Amazon price push successful', [
                'sku' => $sku,
                'price' => $price
            ]);
            
            return response()->json([
                'success' => true,
                'message' => "Price $" . number_format($price, 2) . " pushed to Amazon for SKU: $sku",
                'result' => $result
            ]);

        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'amazon', 'error', $price);
            
            Log::error('CVR Master - Amazon push exception', [
                'sku' => $sku,
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Amazon API error: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Push price to Doba
     * Matches DobaController::pushPriceToDoba + /doba-tabulator (self pick = SPRICE − Ship)
     * $pickupOnly: /doba_withoutship — update Pick Up only (selfPickAnticipatedIncome), leave Delivery unchanged.
     */
    private function pushToDoba($sku, $price, $selfPickPrice = null, $pickupOnly = false)
    {
        $statusChannel = $pickupOnly ? 'doba_withoutship' : 'doba';
        try {
            // Case-insensitive SKU lookup (DB may store "CAPO BLUE 1Pc")
            $dobaMetric = DobaMetric::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim((string) $sku))])->first();
            if (!$dobaMetric) {
                $dobaMetric = DobaMetric::where('sku', $sku)->first();
            }
            
            if (!$dobaMetric || !$dobaMetric->item_id) {
                $this->savePricePushStatus($sku, $statusChannel, 'error', $price);
                
                Log::warning('CVR Master - Doba SKU not found', [
                    'sku' => $sku,
                    'price' => $price,
                    'pickup_only' => $pickupOnly,
                ]);
                
                return response()->json([
                    'success' => false,
                    'message' => "Item ID not found for SKU: $sku. Please run Doba metrics fetch first.",
                    'errors' => [['message' => 'Item ID not found for this SKU']]
                ], 404);
            }

            $itemId = $dobaMetric->item_id;
            $metricSku = trim((string) $dobaMetric->sku);

            if ($pickupOnly) {
                if ($selfPickPrice === null || !is_numeric($selfPickPrice) || floatval($selfPickPrice) <= 0) {
                    $selfPickPrice = $price;
                }
                $selfPickPrice = round(floatval($selfPickPrice), 2);
                if ($selfPickPrice < 0.01) {
                    $this->savePricePushStatus($metricSku, $statusChannel, 'error', $price);
                    return response()->json([
                        'success' => false,
                        'message' => 'Pickup price is required.',
                        'errors' => [['message' => 'Pickup price (self_pick_price) is required.']]
                    ], 400);
                }
                // Doba requires anticipatedIncome (Delivery). Re-send the current
                // listing price so only Pick Up changes.
                $listingPrice = round(floatval($dobaMetric->anticipated_income ?? 0), 2);
                if ($listingPrice < 0.01) {
                    $this->savePricePushStatus($metricSku, $statusChannel, 'error', $selfPickPrice);
                    return response()->json([
                        'success' => false,
                        'message' => 'Current Delivery price is missing. Run Doba metrics fetch first, then retry the pickup push.',
                        'errors' => [['message' => 'Current Delivery price is missing for this SKU.']]
                    ], 400);
                }
            } else {
                // Same as /doba-tabulator: Self Pick = SPRICE − Ship (ProductMaster ship)
                if ($selfPickPrice === null || !is_numeric($selfPickPrice) || floatval($selfPickPrice) < 0) {
                    $ship = 0.0;
                    $pm = ProductMaster::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($metricSku)])->first();
                    if ($pm) {
                        // ProductMaster stores ship inside Values JSON
                        $vals = is_array($pm->Values) ? $pm->Values
                            : (json_decode($pm->Values ?? '{}', true) ?: []);
                        $ship = floatval($vals['ship'] ?? 0);
                    }
                    if ($ship <= 0 && is_numeric($dobaMetric->self_pick_price ?? null)
                        && is_numeric($dobaMetric->anticipated_income ?? null)
                        && floatval($dobaMetric->anticipated_income) > 0) {
                        // Infer ship from last known anticipated − self_pick
                        $ship = max(0, floatval($dobaMetric->anticipated_income) - floatval($dobaMetric->self_pick_price));
                    }
                    $selfPickPrice = round(max(0, floatval($price) - $ship), 2);
                } else {
                    $selfPickPrice = round(floatval($selfPickPrice), 2);
                }
                $listingPrice = $price;
            }
            
            // Push to Doba using API (matching DobaController implementation)
            $dobaApiService = new DobaApiService();
            $priceResult = $dobaApiService->updateItemPrice($itemId, $listingPrice, $selfPickPrice);

            // Check if the response indicates real errors
            // Some API responses include an "errors" key even when empty.
            if (!empty($priceResult['errors'])) {
                $errorMessage = is_array($priceResult['errors'])
                    ? json_encode($priceResult['errors'])
                    : (string) $priceResult['errors'];

                $this->savePricePushStatus($metricSku, $statusChannel, 'error', $pickupOnly ? $selfPickPrice : $price);
                
                Log::warning('CVR Master - Doba price push failed', [
                    'sku' => $metricSku,
                    'item_id' => $itemId,
                    'price' => $listingPrice,
                    'self_pick_price' => $selfPickPrice,
                    'pickup_only' => $pickupOnly,
                    'error' => $errorMessage,
                    'debug' => $priceResult['debug'] ?? null,
                ]);
                
                return response()->json([
                    'success' => false,
                    'message' => 'Price update failed: ' . $errorMessage,
                    'errors' => [['message' => 'Price update: ' . $errorMessage]]
                ], 400);
            }

            // Keep local metrics in sync (same as DobaController::pushPriceToDoba)
            if (!$pickupOnly) {
                $dobaMetric->anticipated_income = $price;
            }
            $dobaMetric->self_pick_price = $selfPickPrice;
            $dobaMetric->save();

            $this->savePricePushStatus($metricSku, $statusChannel, 'pushed', $pickupOnly ? $selfPickPrice : $price);
            
            Log::info('CVR Master - Doba price push successful', [
                'sku' => $metricSku,
                'item_id' => $itemId,
                'price' => $listingPrice,
                'self_pick_price' => $selfPickPrice,
                'pickup_only' => $pickupOnly,
            ]);
            
            return response()->json([
                'success' => true,
                'message' => $pickupOnly
                    ? "Pickup price $" . number_format($selfPickPrice, 2) . " pushed to Doba for SKU: $metricSku"
                    : "Price $" . number_format($price, 2) . " pushed to Doba successfully for SKU: $metricSku",
                'price' => $pickupOnly ? $selfPickPrice : $price,
                'data' => [
                    'price_update' => $priceResult
                ]
            ]);

        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, $statusChannel, 'error', $price);
            
            Log::error('CVR Master - Doba push exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'API Exception: ' . $e->getMessage(),
                'errors' => [['message' => 'API Exception: ' . $e->getMessage()]]
            ], 500);
        }
    }

    /**
     * Push price to Walmart
     * Matches PricingMasterViewsController::pushPricewalmart implementation
     */
    private function pushToWalmart($sku, $price)
    {
        try {
            $walmartSku = WalmartMetrics::where('sku', $sku)->value('sku');
            
            if (!$walmartSku) {
                $this->savePricePushStatus($sku, 'walmart', 'error', $price);
                
                Log::warning('CVR Master - Walmart SKU not found', [
                    'sku' => $sku,
                    'price' => $price
                ]);
                
                return response()->json([
                    'success' => false,
                    'message' => "SKU: $sku not found in Walmart API data.",
                    'errors' => [['message' => 'SKU not found in Walmart listings']]
                ], 404);
            }
            
            // Push to Walmart using API (matching PricingMasterViewsController)
            $walmartService = new WalmartService();
            $result = $walmartService->updatePrice($sku, $price);

            // Check if the response indicates errors
            if (isset($result['errors']) && !empty($result['errors'])) {
                // Save error status to walmart_data_view
                $this->savePricePushStatus($sku, 'walmart', 'error', $price);
                
                $reason = is_array($result['errors']) ? json_encode($result['errors']) : $result['errors'];
                
                Log::error('CVR Master - Walmart price push failed', [
                    'sku' => $sku,
                    'price' => $price,
                    'error' => $reason
                ]);
                
                return response()->json([
                    'success' => false,
                    'message' => 'Price update failed: ' . $reason,
                    'errors' => [['message' => 'Price update: ' . $reason]]
                ], 400);
            }

            // Save success status
            $this->savePricePushStatus($sku, 'walmart', 'pushed', $price);
            
            Log::info('CVR Master - Walmart price push successful', [
                'sku' => $sku,
                'price' => $price
            ]);
            
            return response()->json([
                'success' => true,
                'message' => "Price $" . number_format($price, 2) . " pushed to Walmart successfully for SKU: $sku",
                'data' => $result
            ]);

        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'walmart', 'error', $price);
            
            Log::error('CVR Master - Walmart push exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Walmart API error: ' . $e->getMessage(),
                'errors' => [['message' => 'API Exception: ' . $e->getMessage()]]
            ], 500);
        }
    }

    /**
     * Push price to Shopify B2C
     * Matches PricingMasterViewsController Shopify implementation
     */
    private function pushToShopifyB2C($sku, $price)
    {
        try {
            // Normalized match (case / NBSP / hyphen). Exact whereIn used to omit variant_id,
            // so a real listing (e.g. "MR 6.5 BLT R 4oHM") looked like it had no variant.
            $shopifyRecord = ShopifySku::firstForProductSku($sku);
            if (! $shopifyRecord) {
                $shopifyRecord = ShopifySku::where('sku', $sku)->first();
            }
            if ($shopifyRecord && trim((string) ($shopifyRecord->variant_id ?? '')) === '') {
                $fromCatalog = ShopifySku::mainCatalogVariantId($sku);
                if ($fromCatalog) {
                    $shopifyRecord->variant_id = $fromCatalog;
                }
            }
            
            if (!$shopifyRecord) {
                $this->savePricePushStatus($sku, 'shopifyb2c', 'error', $price);
                
                Log::error('CVR Master - Shopify B2C SKU not found', [
                    'sku' => $sku
                ]);
                
                return response()->json([
                    'success' => false,
                    'message' => "SKU: $sku not found in Shopify.",
                    'errors' => [['message' => 'SKU not found in Shopify listings']]
                ], 404);
            }

            $variantId = $shopifyRecord->variant_id;
            
            if (!$variantId) {
                $this->savePricePushStatus($sku, 'shopifyb2c', 'error', $price);
                
                Log::error('CVR Master - Shopify B2C Variant ID is null', [
                    'sku' => $sku,
                    'shopify_record' => $shopifyRecord
                ]);
                
                return response()->json([
                    'success' => false,
                    'message' => "Variant ID not found for SKU: $sku",
                    'errors' => [['message' => 'Variant ID is null']]
                ], 404);
            }
            
            Log::info('CVR Master - Calling Shopify API to update B2C price', [
                'sku' => $sku,
                'variant_id' => $variantId,
                'price' => $price
            ]);

            // Push to Shopify using API
            $result = \App\Http\Controllers\UpdatePriceApiController::updateShopifyVariantPrice($variantId, $price);

            if ($result['status'] === 'success') {
                $verifiedPrice = $result['verified_price'] ?? $price;
                $shopifyRecord->price = $verifiedPrice;
                if (Schema::hasColumn('shopify_skus', 'b2c_price')) {
                    $shopifyRecord->b2c_price = $verifiedPrice;
                }
                if (Schema::hasColumn('shopify_skus', 'price_updated_manually_at')) {
                    $shopifyRecord->price_updated_manually_at = now();
                }
                $shopifyRecord->save();
                $this->savePricePushStatus($sku, 'shopifyb2c', 'pushed', $verifiedPrice);
                // /shopify-b2c-pricing serves a cached SKU list; drop it so a refresh shows the pushed Price.
                \App\Http\Controllers\MarketPlace\Shopifyb2cController::forgetTabularDataCache();
                
                Log::info('CVR Master - Shopify B2C price push successful', [
                    'sku' => $sku,
                    'variant_id' => $variantId,
                    'price' => $verifiedPrice
                ]);
                
                return response()->json([
                    'success' => true,
                    'message' => "Price $" . number_format($verifiedPrice, 2) . " pushed to Shopify B2C successfully for SKU: $sku",
                    'data' => $result
                ]);
            } else {
                $reason = $result['message'] ?? 'API error';
                
                $this->savePricePushStatus($sku, 'shopifyb2c', 'error', $price);
                
                Log::error('CVR Master - Shopify B2C price push failed', [
                    'sku' => $sku,
                    'variant_id' => $variantId,
                    'price' => $price,
                    'reason' => $reason,
                    'result' => $result
                ]);
                
                return response()->json([
                    'success' => false,
                    'message' => 'Shopify B2C price update failed: ' . $reason,
                    'errors' => [['message' => $reason]]
                ], 400);
            }

        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'shopifyb2c', 'error', $price);
            
            Log::error('CVR Master - Shopify B2C push exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Shopify B2C API error: ' . $e->getMessage(),
                'errors' => [['message' => 'API Exception: ' . $e->getMessage()]]
            ], 500);
        }
    }

    /**
     * Push price to ProLightSounds (PLS) Shopify store
     */
    /**
     * PLS (ProLightSounds) catalog variant for a SKU: exact, then case/space-insensitive, then the same
     * NBSP / hyphen / space-insensitive match the other Shopify lookups use ("LS 180-6" = "LS180-6").
     */
    private function findPlsVariantBySku(string $sku): ?\App\Models\ShopifyPlsVariant
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }
        $variant = \App\Models\ShopifyPlsVariant::where('sku', $sku)->first();
        if (! $variant) {
            $variant = \App\Models\ShopifyPlsVariant::query()
                ->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])
                ->first();
        }
        if (! $variant) {
            $wanted = \App\Models\ShopifySku::normalizeSkuForShopifyLookup($sku);
            $wantedCompact = \App\Models\ShopifySku::compactSkuForLookup($sku);
            foreach (\App\Models\ShopifyPlsVariant::query()->whereNotNull('sku')->get(['id', 'sku', 'shopify_variant_id']) as $row) {
                $rowSku = (string) $row->sku;
                if (\App\Models\ShopifySku::normalizeSkuForShopifyLookup($rowSku) === $wanted
                    || ($wantedCompact !== '' && \App\Models\ShopifySku::compactSkuForLookup($rowSku) === $wantedCompact)) {
                    $variant = $row;
                    break;
                }
            }
        }

        return $variant;
    }

    private function pushToPls($sku, $price)
    {
        try {
            // Get variant_id from shopify_catalog_variants for PLS store
            $plsVariant = $this->findPlsVariantBySku((string) $sku);

            if (!$plsVariant) {
                $this->savePricePushStatus($sku, 'pls', 'error', $price);

                Log::error('CVR Master - PLS SKU not found', [
                    'sku' => $sku
                ]);

                return response()->json([
                    'success' => false,
                    'message' => "SKU: $sku not found in ProLightSounds.",
                    'errors' => [['message' => 'SKU not found in ProLightSounds listings']]
                ], 404);
            }

            $variantId = $plsVariant->shopify_variant_id;

            if (!$variantId) {
                $this->savePricePushStatus($sku, 'pls', 'error', $price);

                Log::error('CVR Master - PLS Variant ID is null', [
                    'sku' => $sku,
                    'pls_variant' => $plsVariant
                ]);

                return response()->json([
                    'success' => false,
                    'message' => "Variant ID not found for SKU: $sku",
                    'errors' => [['message' => 'Variant ID is null']]
                ], 404);
            }

            Log::info('CVR Master - Calling Shopify API to update PLS price', [
                'sku' => $sku,
                'variant_id' => $variantId,
                'price' => $price
            ]);

            // Push to ProLightSounds Shopify using UpdatePriceApiController
            $result = \App\Http\Controllers\UpdatePriceApiController::updateShopifyVariantPrice(
                $variantId, 
                $price,
                'pls'  // Pass store identifier
            );

            if ($result['status'] === 'success') {
                $verifiedPrice = $result['verified_price'] ?? $price;
                $this->savePricePushStatus($sku, 'pls', 'pushed', $verifiedPrice);

                Log::info('CVR Master - PLS price push successful', [
                    'sku' => $sku,
                    'variant_id' => $variantId,
                    'price' => $verifiedPrice
                ]);

                return response()->json([
                    'success' => true,
                    'message' => "Price $" . number_format($verifiedPrice, 2) . " pushed to ProLightSounds successfully for SKU: $sku",
                    'data' => $result
                ]);
            } else {
                $reason = $result['message'] ?? 'API error';

                $this->savePricePushStatus($sku, 'pls', 'error', $price);

                Log::error('CVR Master - PLS price push failed', [
                    'sku' => $sku,
                    'variant_id' => $variantId,
                    'price' => $price,
                    'reason' => $reason,
                    'result' => $result
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'ProLightSounds price update failed: ' . $reason,
                    'errors' => [['message' => $reason]]
                ], 400);
            }

        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'pls', 'error', $price);

            Log::error('CVR Master - PLS push exception', [
                'sku' => $sku,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'ProLightSounds API error: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Push S PRC to business5core.com special/selling price
     * (same listing shown on GET /api/listings/prices).
     */
    private function pushToShopifyB2B($sku, $price)
    {
        try {
            // Exactly the push of /shopify-b2b-pricing (Shopifyb2bController::pushSpriceToWebsite): push the S PRC to
            // business5core.com, pull the live Price / Views back from the site and store it as the SKU's SPRICE.
            $siteResp = app(\App\Http\Controllers\MarketPlace\Shopifyb2bController::class)->pushSpriceToWebsite(
                Request::create('/shopify-b2b/push-website-sprice', 'POST', ['sku' => (string) $sku, 'sprice' => (float) $price]),
                app(StorePricePushService::class),
                app(\App\Services\StorePriceSyncService::class)
            );
            $push = $siteResp->getData(true);
            $push = is_array($push) ? $push : [];
            if (! ($push['success'] ?? false)) {
                $this->savePricePushStatus($sku, 'shopifyb2b', 'error', $price);

                return response()->json([
                    'success' => false,
                    'message' => $push['message'] ?? 'Failed to push S PRC to business5core.com',
                    'errors' => [['message' => $push['message'] ?? 'Store price push failed']],
                ], 422);
            }

            $live = (float) ($push['price'] ?? $price);
            $shopifyRecord = ShopifySku::where('sku', $sku)->first()
                ?: ShopifySku::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim((string) $sku))])->first();
            if ($shopifyRecord) {
                $shopifyRecord->b2b_price = $live;
                $shopifyRecord->save();
            }

            $this->savePricePushStatus($sku, 'shopifyb2b', 'pushed', $live);

            return response()->json([
                'success' => true,
                'message' => $push['message'] ?? ('Pushed $' . number_format($live, 2) . ' to business5core.com for SKU ' . $sku),
                'price' => $live,
                'ebay_price' => $live,
                'views' => $push['views'] ?? null,
                'sold' => $push['sold'] ?? null,
            ]);
        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'shopifyb2b', 'error', $price);

            Log::error('CVR Master - Shopify B2B website push exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Shopify B2B website push failed: '.$e->getMessage(),
                'errors' => [['message' => $e->getMessage()]],
            ], 500);
        }
    }

    /**
     * Push price to eBay 1 — same path as /push-ebay-price-tabulator (EbayController::pushEbayPrice).
     */
    private function pushToEbay($sku, $price)
    {
        try {
            $ebayMetric = EbayMetric::where('sku', $sku)->first();
            if (!$ebayMetric) {
                $ebayMetric = EbayMetric::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->first();
            }

            if (!$ebayMetric || !$ebayMetric->item_id) {
                $this->savePricePushStatus($sku, 'ebay', 'error', $price);
                Log::warning('CVR Master - eBay item_id not found', ['sku' => $sku]);
                return response()->json([
                    'success' => false,
                    'message' => "eBay listing not found for SKU: $sku",
                    'errors' => [['message' => 'eBay listing not found for this SKU']]
                ], 404);
            }

            // Prefer metric SKU casing so multi-variation listings match (same as eBay3).
            $apiSku = trim((string) ($ebayMetric->sku ?: $sku));

            $ebayService = new EbayApiService();
            $result = $ebayService->reviseFixedPriceItem($ebayMetric->item_id, $price, null, $apiSku);

            if (isset($result['success']) && $result['success']) {
                if (isset($ebayMetric->ebay_price)) {
                    $ebayMetric->ebay_price = $price;
                    $ebayMetric->save();
                }
                $this->savePricePushStatus($sku, 'ebay', 'pushed', $price);
                Log::info('CVR Master - eBay price push successful', [
                    'sku' => $sku,
                    'price' => $price,
                    'item_id' => $ebayMetric->item_id,
                    'api_sku' => $apiSku,
                ]);
                return response()->json([
                    'success' => true,
                    'message' => "Price $" . number_format($price, 2) . " pushed to eBay for SKU: $sku",
                    'result' => $result
                ]);
            }

            $isAccountRestricted = !empty($result['accountRestricted']);
            $this->savePricePushStatus($sku, 'ebay', $isAccountRestricted ? 'account_restricted' : 'error', $price);

            $firstMsg = $this->extractEbayPushErrorMessage($result, 'Failed to update eBay price');

            return response()->json([
                'success' => false,
                'message' => $firstMsg,
                'errors' => $result['errors'] ?? [['message' => $firstMsg]],
            ], 400);
        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'ebay', 'error', $price);
            Log::error('CVR Master - eBay push exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'eBay API error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Push price to eBay 2 — same path as /push-ebay2-price (EbayTwoController::pushEbay2Price).
     */
    private function pushToEbay2($sku, $price)
    {
        try {
            // A SKU can have several ebay_2_metrics rows (stale / MISSING ones whose item_id is empty or the SKU text).
            // Use the row with a real numeric eBay Item ID; taking "first()" sent ItemID="<sku>" → eBay #37.
            $isRealItemId = static fn ($id) => (bool) preg_match('/^\d{9,}$/', trim((string) $id));
            $ebayMetric = null;
            $anyRow = false;
            foreach ([
                fn () => Ebay2Metric::where('sku', $sku)->orderByDesc('id')->get(),
                fn () => Ebay2Metric::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->orderByDesc('id')->get(),
            ] as $finder) {
                $rows = $finder();
                $anyRow = $anyRow || $rows->isNotEmpty();
                $ebayMetric = $rows->first(fn ($r) => $isRealItemId($r->item_id));
                if ($ebayMetric) {
                    break;
                }
            }
            if (! $ebayMetric && ! $anyRow) {
                $ebayMetric = Ebay2Metric::where('sku', 'LIKE', '%' . $sku . '%')->get()
                    ->first(fn ($r) => $isRealItemId($r->item_id));
            }

            if (!$ebayMetric || !$isRealItemId($ebayMetric->item_id)) {
                $this->savePricePushStatus($sku, 'ebay2', 'error', $price);
                return response()->json([
                    'success' => false,
                    'message' => "NOT LISTED on eBay 2: \"$sku\" has no live listing on eBay 2, so the price can't be pushed. Create the listing on eBay 2 first, then push again.",
                ], 404);
            }

            // Multi-variation listings need the variation SKU (same as eBay3 / EbayThreeApiService).
            $apiSku = trim((string) ($ebayMetric->sku ?: $sku));

            $result = (new Ebay2ApiService())->reviseFixedPriceItem(
                itemId: $ebayMetric->item_id,
                price: $price,
                sku: $apiSku
            );

            if (!empty($result['success'])) {
                $ebayMetric->ebay_price = $price;
                $ebayMetric->save();
                $this->savePricePushStatus($sku, 'ebay2', 'pushed', $price);
                return response()->json([
                    'success' => true,
                    'message' => "Price $" . number_format($price, 2) . " pushed to eBay2 for SKU: $apiSku",
                    'result' => $result,
                ]);
            }

            $this->savePricePushStatus($sku, 'ebay2', !empty($result['accountRestricted']) ? 'account_restricted' : 'error', $price);
            $message = $this->extractEbayPushErrorMessage($result, 'Failed to update price on eBay2');
            return response()->json(['success' => false, 'message' => $message, 'errors' => $result['errors'] ?? []], 400);
        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'ebay2', 'error', $price);
            Log::error('CVR Master - eBay2 push exception', ['sku' => $sku, 'error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'eBay2 API error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Normalize Trading API Errors (single object or list) into a readable message for PEF UI.
     */
    /**
     * eBay took the listing down (e.g. #21920397 "removed for violating Electronic equipment policy"): no price can be set.
     * Returns a plain-language message, or null when the error is something else.
     */
    private function ebayListingRemovedMessage(string $msg, string $code = ''): ?string
    {
        if ($code !== '21920397' && ! preg_match('/listing has been removed for violating/i', $msg) && stripos($msg, '#21920397') === false) {
            return null;
        }
        $why = trim((string) preg_replace('/^.*removed for violating\s*/i', '', $msg), " .");
        if ($why === '' || stripos($why, '#21920397') !== false) {
            $why = '';
        }

        return 'eBay REMOVED this listing' . ($why !== '' ? ' for violating the ' . $why : ' for a policy violation')
            . ', so the price can\'t be pushed. Open the listing in eBay Seller Hub to fix or relist it, then push again.';
    }

    private function extractEbayPushErrorMessage(array $result, string $fallback): string
    {
        if (! empty($result['message']) && is_string($result['message'])) {
            return $this->ebayListingRemovedMessage($result['message']) ?? $result['message'];
        }

        $errors = $result['errors'] ?? [];
        if ($errors !== [] && ! isset($errors[0]) && is_array($errors)) {
            $errors = [$errors];
        }
        if (! is_array($errors)) {
            $errors = [$errors];
        }

        $first = $errors[0] ?? null;
        if (is_string($first) && $first !== '') {
            return $first;
        }
        if (! is_array($first)) {
            return $fallback;
        }

        $msg = (string) ($first['message'] ?? $first['LongMessage'] ?? $first['ShortMessage'] ?? $fallback);
        $code = (string) ($first['code'] ?? $first['ErrorCode'] ?? '');
        if (($removed = $this->ebayListingRemovedMessage($msg, $code)) !== null) {
            return $removed;
        }
        // eBay often answers "Unknown Error." and puts the real reason in ErrorParameters (e.g. #17460 FCC ID rules).
        if (stripos($msg, 'unknown error') !== false && is_array($first['ErrorParameters'] ?? null)) {
            $vals = [];
            foreach ($first['ErrorParameters'] as $p) {
                $v = trim((string) (is_array($p) ? ($p['Value'] ?? '') : $p));
                $vals[] = $v;
            }
            $detail = '';
            foreach ($vals as $v) {
                if (strlen($v) > 25 && stripos($v, 'structure data error') === false) {
                    $detail = $v;
                    break;
                }
            }
            if ($detail !== '') {
                $field = (($vals[3] ?? '') !== '' && ! is_numeric($vals[3])) ? ' Listing field: "' . $vals[3] . '"' . (($vals[4] ?? '') !== '' ? ' currently "' . $vals[4] . '"' : '') . '.' : '';
                $msg = rtrim($msg, '. ') . '. eBay says: ' . $detail . $field . ' Fix it on the listing in eBay Seller Hub, then push again.';
            }
        }
        if ($code !== '' && ! str_contains($msg, $code)) {
            $msg = '[eBay #'.$code.'] '.$msg;
        }

        return $msg !== '' ? $msg : $fallback;
    }

    /**
     * Push price to eBay 3 — same path as /push-ebay3-price-tabulator.
     */
    private function pushToEbay3($sku, $price)
    {
        try {
            $skuNorm = strtoupper(trim((string) $sku));
            $ebayMetric = Ebay3Metric::where('sku', $sku)->first();
            if (!$ebayMetric) {
                $ebayMetric = Ebay3Metric::whereRaw('UPPER(TRIM(sku)) = ?', [$skuNorm])->first();
            }
            if (!$ebayMetric && $skuNorm !== '') {
                // Same fallback as eBay2 — some rows store OPEN BOX / USED prefixes.
                $ebayMetric = Ebay3Metric::where('sku', 'LIKE', '%' . $sku . '%')->first();
            }

            if (!$ebayMetric || !$ebayMetric->item_id) {
                $this->savePricePushStatus($sku, 'ebay3', 'error', $price);
                return response()->json([
                    'success' => false,
                    'message' => "eBay3 listing not found for SKU: $sku",
                ], 404);
            }

            // Prefer the metric's exact SKU casing so variation listings match on eBay.
            $apiSku = trim((string) ($ebayMetric->sku ?: $sku));

            $result = (new EbayThreeApiService())->reviseFixedPriceItem(
                $ebayMetric->item_id,
                $price,
                null,
                $apiSku
            );

            if (!empty($result['success'])) {
                // Keep /pricing-master-cvr modal in sync after reload (same as eBay2).
                $ebayMetric->ebay_price = $price;
                $ebayMetric->save();
                $this->savePricePushStatus($apiSku, 'ebay3', 'pushed', $price);
                return response()->json([
                    'success' => true,
                    'message' => "Price $" . number_format($price, 2) . " pushed to eBay3 for SKU: $apiSku",
                    'result' => $result,
                ]);
            }

            $this->savePricePushStatus($apiSku, 'ebay3', !empty($result['accountRestricted']) ? 'account_restricted' : 'error', $price);
            $firstMsg = $this->extractEbayPushErrorMessage($result, 'Failed to update eBay3 price');
            return response()->json([
                'success' => false,
                'message' => $firstMsg,
                'errors' => $result['errors'] ?? [['message' => $firstMsg]],
            ], 400);
        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'ebay3', 'error', $price);
            Log::error('CVR Master - eBay3 push exception', ['sku' => $sku, 'error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'eBay3 API error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Push price to Best Buy (Mirakl) via BestBuyApiService.
     */
    private function pushToBestBuy($sku, $price)
    {
        $applied = MacysAmazonPriceCap::applyForSku((string) $sku, (float) $price);
        $price = (float) $applied['price'];
        $block = BestBuyPricingController::pricePushBlockReason((string) $sku);
        if ($block !== null) {
            return response()->json(['success' => false, 'message' => $block], 400);
        }
        try {
            $result = app(BestBuyApiService::class)->updatePrice($sku, $price);
            if (!empty($result['success'])) {
                $this->savePricePushStatus($sku, 'bestbuy', 'pushed', $price);
                $message = $result['message'] ?? ("Price $" . number_format($price, 2) . " pushed to BestBuy for SKU: $sku");
                if ($applied['capped']) {
                    $message .= ' (raised to Amazon $' . number_format($price, 2) . ')';
                }
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'price' => $price,
                    'capped' => $applied['capped'],
                    'amazon_price' => $applied['amazon_price'],
                    'result' => $result,
                ]);
            }
            $this->savePricePushStatus($sku, 'bestbuy', 'error', $price);
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Failed to push price to BestBuy',
                'price' => $price,
                'capped' => $applied['capped'],
                'amazon_price' => $applied['amazon_price'],
            ], 400);
        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'bestbuy', 'error', $price);
            Log::error('CVR Master - BestBuy push exception', ['sku' => $sku, 'error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'BestBuy API error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Push price to Macy's (Mirakl) via MacysApiService.
     */
    private function pushToMacy($sku, $price)
    {
        $applied = MacysAmazonPriceCap::applyForSku((string) $sku, (float) $price, true);
        $price = (float) $applied['price'];
        try {
            $result = app(MacysApiService::class)->updatePrice($sku, $price);
            if (!empty($result['success'])) {
                $this->savePricePushStatus($sku, 'macy', 'pushed', $price);
                $message = $result['message'] ?? ("Price $" . number_format($price, 2) . " pushed to Macy for SKU: $sku");
                if ($applied['capped']) {
                    $message .= ' (raised to Amazon $' . number_format($price, 2) . ')';
                }
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'price' => $price,
                    'capped' => $applied['capped'],
                    'amazon_price' => $applied['amazon_price'],
                    'result' => $result,
                ]);
            }
            $this->savePricePushStatus($sku, 'macy', 'error', $price);
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Failed to push price to Macy',
                'price' => $price,
                'capped' => $applied['capped'],
                'amazon_price' => $applied['amazon_price'],
            ], 400);
        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'macy', 'error', $price);
            Log::error('CVR Master - Macy push exception', ['sku' => $sku, 'error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Macy API error: ' . $e->getMessage(),
                'price' => $price,
                'capped' => $applied['capped'],
                'amazon_price' => $applied['amazon_price'],
            ], 500);
        }
    }

    /**
     * Push price to Purchasing Power via Mirakl MCM PRI01 (PURCHASING_POWER_MCM_API_KEY).
     */
    /**
     * Push many Purchasing Power prices in one MCM import (background S PRC runner). Same rules as pushToPurchasingPower:
     * not-listed / inactive block, Amazon price floor, push status saved per SKU.
     *
     * @param  list<array{sku: string, price: float}>  $items
     * @return array<string, array{success: bool, price: float, message: string}> keyed by SKU as given
     */
    public function pushPurchasingPowerBatch(array $items): array
    {
        $toPush = [];
        foreach ($items as $item) {
            $sku = trim((string) ($item['sku'] ?? ''));
            $price = round((float) ($item['price'] ?? 0), 2);
            if ($sku === '' || $price <= 0) {
                continue;
            }
            $applied = MacysAmazonPriceCap::applyForSku($sku, $price, true);
            $toPush[] = ['sku' => $sku, 'price' => (float) $applied['price']];
        }

        $results = app(PurchasingPowerApiService::class)->updatePricesBatch($toPush);

        $out = [];
        foreach ($toPush as $item) {
            $res = $results[$item['sku']] ?? ['success' => false, 'message' => 'No result from Purchasing Power batch push'];
            $ok = ! empty($res['success']);
            $retryable = ! $ok && ! empty($res['retryable']);
            if (! $retryable) {
                // A rate-limited SKU was not judged at all: no "error" stamp (that would park it for the error cooldown).
                $this->savePricePushStatus($item['sku'], 'ppower', $ok ? 'pushed' : 'error', $item['price']);
            }
            $out[$item['sku']] = [
                'success' => $ok,
                'retryable' => $retryable,
                'price' => $item['price'],
                'message' => (string) ($res['message'] ?? ''),
            ];
        }

        return $out;
    }

    private function pushToPurchasingPower($sku, $price)
    {
        $block = PurchasingPowerController::pricePushBlockReason((string) $sku);
        if ($block !== null) {
            $this->savePricePushStatus($sku, 'ppower', 'error', $price);
            return response()->json([
                'success' => false,
                'skipped' => true,
                'message' => $block,
                'price' => $price,
            ], 422);
        }
        $applied = MacysAmazonPriceCap::applyForSku((string) $sku, (float) $price, true);
        $price = (float) $applied['price'];
        try {
            $result = app(PurchasingPowerApiService::class)->updatePrice($sku, $price);
            if (!empty($result['success'])) {
                $this->savePricePushStatus($sku, 'ppower', 'pushed', $price);
                $message = $result['message'] ?? ("Price $" . number_format($price, 2) . " pushed to PPower for SKU: $sku");
                if ($applied['capped']) {
                    $message .= ' (raised to Amazon $' . number_format($price, 2) . ')';
                }
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'price' => $price,
                    'capped' => $applied['capped'],
                    'amazon_price' => $applied['amazon_price'],
                    'result' => $result,
                ]);
            }
            if (empty($result['retryable'])) {
                $this->savePricePushStatus($sku, 'ppower', 'error', $price);
            }
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Failed to push price to Purchasing Power',
                'price' => $price,
                'capped' => $applied['capped'],
                'amazon_price' => $applied['amazon_price'],
            ], 400);
        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'ppower', 'error', $price);
            Log::error('CVR Master - Purchasing Power push exception', ['sku' => $sku, 'error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Purchasing Power API error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * "Push" a Wayfair price.
     *
     * Wayfair has no live price API for us (the old pricing-feed endpoint returns 404), so a push
     * saves the S PRC the upload file is built from and updates the Price column right away.
     * wayfair:daily-price-upload (every 30 min) then sends the changed prices to Partner Home.
     */
    private function pushToWayfair($sku, $price)
    {
        try {
            $price = round((float) $price, 2);
            if (! ($price > 0)) {
                return response()->json(['success' => false, 'message' => 'Cannot push — price is 0 or empty.'], 400);
            }

            // The upload file is built from the saved S PRC, so make sure it equals the pushed price.
            $view = \App\Models\WayfairDataView::query()
                ->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim((string) $sku))])
                ->first() ?: new \App\Models\WayfairDataView(['sku' => $sku]);
            $stored = is_array($view->value) ? $view->value : (json_decode((string) $view->value, true) ?: []);
            if (! isset($stored['SPRICE']) || abs((float) $stored['SPRICE'] - $price) >= 0.005) {
                $stored['SPRICE'] = $price;
                $view->value = $stored;
                $view->save();
            }

            // Price column = wayfair_pricing_prices.price. Keep the Wayfair stock already stored.
            \App\Models\WayfairPricingPrice::upsertBySku((string) $sku, ['price' => $price]);

            $this->savePricePushStatus($sku, 'wayfair', 'pushed', $price);

            return response()->json([
                'success' => true,
                'price' => $price,
                'message' => 'Price $' . number_format($price, 2) . ' saved for Wayfair SKU: ' . $sku
                    . '. It goes to Wayfair in the next price upload (every 30 min).',
            ]);
        } catch (\Throwable $e) {
            $this->savePricePushStatus($sku, 'wayfair', 'error', $price);
            Log::error('CVR Master - Wayfair push exception', ['sku' => $sku, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Wayfair push error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Push price to TikTok Shop 1 via Product prices/update API.
     * Requires tiktok_products.product_id + sku_id (from Sync API).
     */
    private function pushToTikTok($sku, $price)
    {
        return $this->pushToTikTokChannel($sku, $price, 'tiktok');
    }

    /**
     * Push price to TikTok Shop 2 via Product prices/update API.
     * Requires tiktok_products_two.product_id + sku_id (from Sync API).
     */
    private function pushToTikTok2($sku, $price)
    {
        return $this->pushToTikTokChannel($sku, $price, 'tiktok2');
    }

    /**
     * @param  'tiktok'|'tiktok2'  $channel
     */
    private function pushToTikTokChannel(string $sku, float $price, string $channel)
    {
        $label = $channel === 'tiktok2' ? 'TikTok 2' : 'TikTok';
        $statusKey = $channel === 'tiktok2' ? 'tiktok2' : 'tiktok';

        try {
            if (! ($price > 0)) {
                return response()->json([
                    'success' => false,
                    'message' => "Invalid {$label} price (must be > 0)",
                ], 400);
            }

            $skuUpper = strtoupper(trim($sku));
            if ($channel === 'tiktok2') {
                $product = TikTokProductTwo::whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->first();
                $service = app(\App\Services\TikTok2ShopService::class);
            } else {
                $product = TikTokProduct::whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->first();
                $service = app(\App\Services\TikTokShopService::class);
            }

            if (! $service->isAuthenticated()) {
                $cfgKey = $channel === 'tiktok2' ? 'tiktok2' : 'tiktok';
                $access = config("services.{$cfgKey}.access_token");
                $refresh = config("services.{$cfgKey}.refresh_token");
                if ($access) {
                    $service->setTokens((string) $access, $refresh ? (string) $refresh : null);
                }
            }

            $productId = trim((string) ($product?->product_id ?? ''));
            $skuId = trim((string) ($product?->sku_id ?? ''));
            $cachedLive = $product && \App\Services\TikTokShopService::isLiveListingStatus($product->listing_status ?? '');
            if (! $product || $productId === '' || $skuId === '' || ! $cachedLive) {
                $live = $service->findActiveListingBySellerSku($sku);
                if ($live) {
                    $product = $this->persistTikTokActiveListing($channel, $sku, $live, $product);
                    $productId = $live['product_id'];
                    $skuId = $live['sku_id'];
                }
            }

            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => "{$label} listing not found for SKU {$sku}. Run Sync API first.",
                ], 404);
            }

            if ($productId === '' || $skuId === '') {
                return response()->json([
                    'success' => false,
                    'message' => "{$label} product_id/sku_id missing for SKU {$sku}. Run Sync API (products) first.",
                ], 400);
            }

            $pushedProductId = $productId;
            $pushedSkuId = $skuId;
            $result = $service->updateProductPrice($productId, $skuId, (float) $price, 'USD');
            $failMsg = (string) ($result['message'] ?? '');
            if (empty($result['success']) && $failMsg !== '' && $service->isPriceUpdateBlockedByProductStatus($failMsg)) {
                $live = $service->findActiveListingBySellerSku($sku);
                if ($live && ($live['product_id'] !== $productId || $live['sku_id'] !== $skuId)) {
                    $product = $this->persistTikTokActiveListing($channel, $sku, $live, $product);
                    $pushedProductId = $live['product_id'];
                    $pushedSkuId = $live['sku_id'];
                    $result = $service->updateProductPrice($live['product_id'], $live['sku_id'], (float) $price, 'USD');
                }
            }

            if (! empty($result['success'])) {
                $pushedPrice = round((float) $price, 2);
                $pulled = null;
                $livePrice = 0.0;
                foreach ([0, 800000] as $waitUs) {
                    if ($waitUs > 0) {
                        usleep($waitUs);
                    }
                    $pulled = $service->pullLiveSkuPrice($sku, $pushedProductId, $pushedSkuId);
                    $livePrice = ($pulled['price'] ?? 0) > 0 ? round((float) $pulled['price'], 2) : 0.0;
                    if ($livePrice > 0 && abs($livePrice - $pushedPrice) < 0.05) {
                        break;
                    }
                }
                $savePrice = $livePrice > 0
                    ? (\App\Support\PushedListingPrice::keepCalculated($livePrice, $pushedPrice) ?? $pushedPrice)
                    : $pushedPrice;
                if ($pulled) {
                    $product = $this->persistTikTokActiveListing($channel, $sku, $pulled, $product);
                }
                $product->price = $savePrice;
                $product->listing_status = 'active';
                $product->save();
                $this->savePricePushStatus($sku, $statusKey, 'pushed', $savePrice);

                return response()->json([
                    'success' => true,
                    'message' => $result['message'] ?? ("Price $".number_format($savePrice, 2)." pushed to {$label} for SKU: {$sku}"),
                    'price' => $savePrice,
                    'new_price' => $savePrice,
                    'ebay_price' => $savePrice,
                    'pulled_price' => $livePrice > 0 ? $livePrice : null,
                    'result' => $result,
                ]);
            }

            $this->savePricePushStatus($sku, $statusKey, 'error', $price);

            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? "Failed to push price to {$label}",
                'errors' => [['message' => $result['message'] ?? "Failed to push price to {$label}"]],
            ], 400);
        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, $statusKey, 'error', $price);
            Log::error("CVR Master - {$label} push exception", [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => "{$label} API error: ".$e->getMessage(),
                'errors' => [['message' => $e->getMessage()]],
            ], 500);
        }
    }

    /**
     * @param  array{product_id: string, sku_id: string, seller_sku?: string, price?: float, stock?: int}  $live
     */
    private function persistTikTokActiveListing(string $channel, string $sku, array $live, $product = null)
    {
        $model = $channel === 'tiktok2' ? TikTokProductTwo::class : TikTokProduct::class;
        if (! $product) {
            $skuUpper = strtoupper(trim($sku));
            $product = $model::whereRaw('UPPER(TRIM(sku)) = ?', [$skuUpper])->first();
        }
        if (! $product) {
            $product = new $model;
            $product->sku = strtoupper(trim($sku));
        }
        $product->product_id = (string) $live['product_id'];
        $product->sku_id = (string) $live['sku_id'];
        if (isset($live['price']) && (float) $live['price'] > 0) {
            $product->price = round((float) $live['price'], 2);
        }
        if (array_key_exists('stock', $live) && $live['stock'] !== null) {
            $product->stock = (int) $live['stock'];
        }
        $product->listing_status = 'active';
        $product->save();

        return $product;
    }

    /**
     * Push price to Reverb via ReverbApiService (uses reverb_products.reverb_listing_id when available).
     */
    private function pushToReverb($sku, $price)
    {
        try {
            $service = new ReverbApiService();
            $result = $service->updatePrice($sku, $price);

            if ($result['success']) {
                $this->savePricePushStatus($sku, 'reverb', 'pushed', $price);
                return response()->json([
                    'success' => true,
                    'message' => $result['message'],
                    'data' => $result
                ]);
            }

            $this->savePricePushStatus($sku, 'reverb', 'error', $price);
            return response()->json([
                'success' => false,
                'message' => $result['message'],
                'errors' => [['message' => $result['message']]]
            ], 400);
        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'reverb', 'error', $price);
            Log::error('CVR Master - Reverb push exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Reverb error: ' . $e->getMessage(),
                'errors' => [['message' => $e->getMessage()]]
            ], 500);
        }
    }

    /**
     * Resolve Temu / Temu2 goods_id + sku_id for price push (PEF often omits them).
     *
     * @return array{0:?string,1:?string}
     */
    private function resolveTemuPushIds(string $sku, $goodsId, $skuId, bool $temu2 = false): array
    {
        $goodsId = ($goodsId !== null && $goodsId !== '') ? (string) $goodsId : null;
        $skuId = ($skuId !== null && $skuId !== '') ? (string) $skuId : null;
        if ($goodsId && $skuId) {
            return [$goodsId, $skuId];
        }

        $sku = trim($sku);
        if ($sku === '') {
            return [$goodsId, $skuId];
        }

        try {
            if ($temu2) {
                if (! Schema::hasTable('temu2_metrics')) {
                    return [$goodsId, $skuId];
                }
                $row = Temu2Metric::query()
                    ->where(function ($q) use ($sku) {
                        $q->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])
                            ->orWhere('sku', $sku);
                    })
                    ->first(['goods_id', 'sku_id']);
            } else {
                if (! Schema::hasTable('temu_metrics')) {
                    return [$goodsId, $skuId];
                }
                $row = TemuMetric::query()
                    ->where(function ($q) use ($sku) {
                        $q->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])
                            ->orWhere('sku', $sku);
                    })
                    ->first(['goods_id', 'sku_id']);
            }
            if ($row) {
                if (! $goodsId && $row->goods_id !== null && $row->goods_id !== '') {
                    $goodsId = (string) $row->goods_id;
                }
                if (! $skuId && $row->sku_id !== null && $row->sku_id !== '') {
                    $skuId = (string) $row->sku_id;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('resolveTemuPushIds failed', [
                'sku' => $sku,
                'temu2' => $temu2,
                'error' => $e->getMessage(),
            ]);
        }

        return [$goodsId, $skuId];
    }

    /**
     * Temu answers "Please wait for Temu to review your last application." while an earlier price change of the SAME
     * SKU is still under review. When that earlier change is the price we are pushing now (we already pushed it
     * successfully), nothing is wrong: it only waits for Temu's approval, so it must not be a failure / alert.
     */
    private function temuAlreadySubmittedForReview(string $sku, string $marketplace, float $price, string $message): bool
    {
        if (! preg_match('/wait\s+for\s+temu\s+to\s+review/i', $message)) {
            return false;
        }
        try {
            if (! Schema::hasTable('price_push_pendings')) {
                return false;
            }
            $row = \App\Models\PricePushPending::where('sku', strtoupper(trim($sku)))
                ->where('marketplace', $marketplace)
                ->first();

            return $row
                && $row->pushed_at !== null
                && abs((float) $row->price - $price) < 0.005;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function temuAwaitingReviewResponse(string $label, float $price, array $result)
    {
        return response()->json([
            'success' => true,
            'awaiting_review' => true,
            'message' => $label . ' $' . number_format($price, 2)
                . ' was already submitted — waiting for Temu to review it (not live until Temu approves).',
            'result' => $result,
        ]);
    }

    /**
     * Push price to Temu via TemuApiService::updateSkuBasePrice (same as /temu-decrease → /temu/push-price).
     */
    private function pushToTemu($sku, $price, $goodsId = null, $skuId = null)
    {
        try {
            if (!($price > 0)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid Temu price (must be > 0)',
                ], 400);
            }

            $result = app(TemuApiService::class)->updateSkuBasePrice(
                (string) $sku,
                (float) $price,
                $goodsId !== null && $goodsId !== '' ? (string) $goodsId : null,
                $skuId !== null && $skuId !== '' ? (string) $skuId : null
            );

            if (!empty($result['success'])) {
                $this->savePricePushStatus($sku, 'temu', 'pushed', $price);

                return response()->json([
                    'success' => true,
                    'message' => $result['message'] ?? ("Price $" . number_format($price, 2) . " pushed to Temu for SKU: $sku"),
                    'result' => $result,
                ]);
            }

            if ($this->temuAlreadySubmittedForReview((string) $sku, 'temu', (float) $price, (string) ($result['message'] ?? ''))) {
                return $this->temuAwaitingReviewResponse('Temu', (float) $price, $result);
            }

            $this->savePricePushStatus($sku, 'temu', 'error', $price);

            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Failed to push price to Temu',
                'errors' => [['message' => $result['message'] ?? 'Failed to push price to Temu']],
            ], 400);
        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'temu', 'error', $price);
            Log::error('CVR Master - Temu push exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Temu API error: ' . $e->getMessage(),
                'errors' => [['message' => $e->getMessage()]],
            ], 500);
        }
    }

    /**
     * Push price to Temu2 via Temu2ApiService::updateSkuBasePrice (same SPRICE→base rule as Temu on Price Increase).
     */
    private function pushToTemu2($sku, $price, $goodsId = null, $skuId = null)
    {
        try {
            if (!($price > 0)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid Temu2 price (must be > 0)',
                ], 400);
            }

            $result = app(Temu2ApiService::class)->updateSkuBasePrice(
                (string) $sku,
                (float) $price,
                $goodsId !== null && $goodsId !== '' ? (string) $goodsId : null,
                $skuId !== null && $skuId !== '' ? (string) $skuId : null
            );

            if (!empty($result['success'])) {
                $this->savePricePushStatus($sku, 'temu2', 'pushed', $price);

                return response()->json([
                    'success' => true,
                    'message' => $result['message'] ?? ("Price $" . number_format($price, 2) . " pushed to Temu2 for SKU: $sku"),
                    'result' => $result,
                ]);
            }

            if ($this->temuAlreadySubmittedForReview((string) $sku, 'temu2', (float) $price, (string) ($result['message'] ?? ''))) {
                return $this->temuAwaitingReviewResponse('Temu2', (float) $price, $result);
            }

            $this->savePricePushStatus($sku, 'temu2', 'error', $price);

            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Failed to push price to Temu2',
                'errors' => [['message' => $result['message'] ?? 'Failed to push price to Temu2']],
            ], 400);
        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'temu2', 'error', $price);
            Log::error('CVR Master - Temu2 push exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Temu2 API error: ' . $e->getMessage(),
                'errors' => [['message' => $e->getMessage()]],
            ], 500);
        }
    }

    /**
     * TopDawg answers with raw JSON like {"errors":["Request throttled. ..."],"code":400}; turn it into a sentence
     * that tells the user what is wrong.
     */
    private function friendlyTopDawgError(string $raw, string $sku): string
    {
        $text = $raw;
        $decoded = json_decode($raw, true);
        if (is_array($decoded) && isset($decoded['errors'])) {
            $text = is_array($decoded['errors']) ? implode(' ', array_map('strval', $decoded['errors'])) : (string) $decoded['errors'];
        }

        if (stripos($text, 'throttled') !== false) {
            return 'TopDawg is busy (it allows only 5 price updates per 10 seconds). Not a problem with the SKU or price; it will be retried automatically.';
        }
        if (preg_match('/product code.*not found/i', $text)) {
            return 'NOT LISTED on TopDawg: product code "' . $sku . '" was not found on TopDawg, so the price can\'t be pushed. Create or link the product on TopDawg first, then push again.';
        }
        if (stripos($text, 'product code format is invalid') !== false) {
            $special = [];
            foreach (preg_split('//u', $sku, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
                if (! preg_match('/^[A-Za-z0-9 \-]$/u', $ch)) {
                    $special[$ch === '"' ? 'quote (")' : "'" . $ch . "'"] = true;
                }
            }
            $why = $special !== []
                ? 'it contains ' . implode(', ', array_keys($special)) . ', which TopDawg does not accept in a product code'
                : 'TopDawg rejected its format';

            return 'TopDawg does not accept the product code "' . $sku . '" (' . $why . ') so the price can\'t be pushed. Rename the product code on TopDawg to plain letters, numbers, spaces and hyphens, then push again.';
        }

        return $raw;
    }

    /**
     * Push price to TopDawg via TopDawgApiService::pushPrice (same as /topdawg-pricing).
     */
    private function pushToTopDawg($sku, $price)
    {
        try {
            if (!($price > 0)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid TopDawg price (must be > 0)',
                ], 400);
            }
            if (!Schema::hasTable('topdawg_products') || !Schema::hasTable('topdawg_data_views')) {
                return response()->json([
                    'success' => false,
                    'message' => 'TopDawg is not set up. Run migrations (topdawg_products / topdawg_data_views).',
                ], 503);
            }

            $result = app(TopDawgApiService::class)->pushPrice((string) $sku, (float) $price);
            if (!empty($result['ok'])) {
                $this->savePricePushStatus($sku, 'topdawg', 'pushed', $price);
                $msg = is_array($result['response'] ?? null)
                    ? ($result['response']['message'] ?? ($result['response']['error'] ?? null))
                    : (is_string($result['response'] ?? null) ? $result['response'] : null);

                return response()->json([
                    'success' => true,
                    'message' => $msg ?: ("Price $" . number_format($price, 2) . " pushed to TopDawg for SKU: $sku"),
                    'result' => $result,
                ]);
            }

            $this->savePricePushStatus($sku, 'topdawg', 'error', $price);
            $errMsg = is_array($result['response'] ?? null)
                ? ($result['response']['message'] ?? ($result['response']['error'] ?? json_encode($result['response'])))
                : (string) ($result['response'] ?? 'Failed to push price to TopDawg');
            $errMsg = $this->friendlyTopDawgError($errMsg, (string) $sku);

            return response()->json([
                'success' => false,
                'message' => $errMsg,
                'status' => $result['status'] ?? 0,
            ], 400);
        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'topdawg', 'error', $price);
            Log::error('CVR Master - TopDawg push exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'TopDawg API error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Push sale price to Shein (same API as /shein-pricing → SheinController::pushPricingPrice).
     */
    private function pushToShein($sku, $price)
    {
        try {
            if (! ($price > 0)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid Shein price (must be > 0)',
                ], 400);
            }

            $sku = trim((string) $sku);
            $rounded = round((float) $price, 2);
            $req = Request::create('/shein/pricing-push-price', 'POST', [
                'updates' => [
                    ['sku' => $sku, 'price' => $rounded],
                ],
            ]);
            $req->headers->set('Accept', 'application/json');

            $response = app(SheinController::class)->pushPricingPrice(
                $req,
                app(\App\Services\SheinApiService::class)
            );
            $data = method_exists($response, 'getData') ? $response->getData(true) : [];
            $ok = ! empty($data['success']) || ((int) ($data['pushed'] ?? 0) > 0);
            if ($ok) {
                $this->savePricePushStatus($sku, 'shein', 'pushed', $rounded);

                return response()->json([
                    'success' => true,
                    'message' => $data['message'] ?? ('Price $'.number_format($rounded, 2).' pushed to Shein for SKU: '.$sku),
                    'price' => $rounded,
                    'result' => $data,
                ]);
            }

            $err = (string) ($data['message'] ?? 'Failed to push price to Shein');
            $first = is_array($data['results'] ?? null) ? ($data['results'][0] ?? []) : [];
            if (! empty($first['error'])) {
                $err = (string) $first['error'];
            }
            $this->savePricePushStatus($sku, 'shein', 'error', $rounded);

            return response()->json([
                'success' => false,
                'message' => $err,
                'result' => $data,
            ], 400);
        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'shein', 'error', $price);
            Log::error('CVR Master - Shein push exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Shein API error: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Push price to AliExpress (same API as /aliexpress-pricing → AliexpressController::pushPricingPrice).
     */
    private function pushToAliexpress($sku, $price)
    {
        try {
            if (! ($price > 0)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid AliExpress price (must be > 0)',
                ], 400);
            }

            $sku = trim((string) $sku);
            $rounded = round((float) $price, 2);
            $req = Request::create('/aliexpress/pricing-push-price', 'POST', [
                'updates' => [
                    ['sku' => $sku, 'price' => $rounded],
                ],
            ]);
            $req->headers->set('Accept', 'application/json');

            $response = app(AliexpressController::class)->pushPricingPrice(
                $req,
                app(AliExpressApiService::class)
            );
            $data = method_exists($response, 'getData') ? $response->getData(true) : [];
            $ok = ! empty($data['success']) || ((int) ($data['pushed'] ?? 0) > 0);
            if ($ok) {
                $this->savePricePushStatus($sku, 'aliexpress', 'pushed', $rounded);

                return response()->json([
                    'success' => true,
                    'message' => $data['message'] ?? ('Price $'.number_format($rounded, 2).' pushed to AliExpress for SKU: '.$sku),
                    'price' => $rounded,
                    'result' => $data,
                ]);
            }

            $err = (string) ($data['message'] ?? 'Failed to push price to AliExpress');
            $first = is_array($data['results'] ?? null) ? ($data['results'][0] ?? []) : [];
            if (! empty($first['error'])) {
                $err = (string) $first['error'];
            }
            $this->savePricePushStatus($sku, 'aliexpress', 'error', $rounded);

            return response()->json([
                'success' => false,
                'message' => $err,
                'result' => $data,
            ], 400);
        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'aliexpress', 'error', $price);
            Log::error('CVR Master - AliExpress push exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'AliExpress API error: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Push wholesale price to Faire (same API as /faire-pricing → FaireApiService::updateSkuWholesalePrice).
     */
    private function pushToFaire($sku, $price, $productId = null)
    {
        try {
            if (! ($price > 0)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid Faire price (must be > 0)',
                ], 400);
            }

            $sku = trim((string) $sku);
            $productId = trim((string) ($productId ?? ''));
            $productId = $productId !== '' ? $productId : null;

            $result = app(FaireApiService::class)->updateSkuWholesalePrice($sku, (float) $price, $productId);
            if (! empty($result['success'])) {
                // Keep local faire_metric.price in sync (same as FaireController::pushPriceToFaire)
                try {
                    if (Schema::hasTable('faire_metric')) {
                        $norm = $this->normalizeFaireSkuForCvr($sku);
                        $metric = FaireMetric::query()
                            ->whereNotNull('sku')->where('sku', '!=', '')
                            ->get()
                            ->first(fn ($r) => $this->normalizeFaireSkuForCvr((string) $r->sku) === $norm);
                        if ($metric) {
                            $metric->price = round((float) $price, 2);
                            $metric->save();
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('CVR Master - Faire metric sync after push failed', [
                        'sku' => $sku,
                        'error' => $e->getMessage(),
                    ]);
                }

                $this->savePricePushStatus($sku, 'faire', 'pushed', $price);

                return response()->json([
                    'success' => true,
                    'message' => $result['message']
                        ?? ('Price $'.number_format((float) $price, 2)." pushed to Faire for SKU: {$sku}"),
                    'data' => $result,
                ]);
            }

            $this->savePricePushStatus($sku, 'faire', 'error', $price);
            $errMsg = (string) ($result['message'] ?? 'Failed to push price to Faire');

            return response()->json([
                'success' => false,
                'message' => $errMsg,
                'status' => $result['status'] ?? 0,
                'data' => $result,
            ], 400);
        } catch (\Exception $e) {
            $this->savePricePushStatus($sku, 'faire', 'error', $price);
            Log::error('CVR Master - Faire push exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Faire API error: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Push price to FBA (Amazon Fulfillment). Resolves base SKU to FBA seller SKU and calls SP API.
     */
    private function pushToFba($sku, $price)
    {
        $fbaSellerSku = null;
        try {
            if (!($price > 0)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot push — price is 0 or empty.'
                ], 400);
            }

            $fbaSellerSku = $this->findFbaSellerSkuForBase($sku);
            if ($fbaSellerSku === null || $fbaSellerSku === '') {
                return response()->json([
                    'success' => false,
                    'message' => "No FBA listing found for SKU: $sku"
                ], 400);
            }

            $fbaSellerSku = trim((string) $fbaSellerSku);
            $service = new \App\Services\AmazonSpApiService();
            $result = $service->updateAmazonPriceUS($fbaSellerSku, $price);

            if (isset($result['errors']) && !empty($result['errors'])) {
                $this->saveFbaSpriceStatus($fbaSellerSku, 'error');
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to push price to FBA.',
                    'errors' => $result['errors']
                ], 400);
            }

            $this->saveFbaSpriceStatus($fbaSellerSku, 'pushed', $price);
            $this->savePricePushStatus($sku, 'amazon', 'pushed', $price);

            Log::info('CVR Master - FBA price push successful', [
                'sku' => $sku,
                'fba_seller_sku' => $fbaSellerSku,
                'price' => $price
            ]);

            return response()->json([
                'success' => true,
                'message' => "Price $" . number_format($price, 2) . " pushed to FBA for SKU: $sku",
                'result' => $result
            ]);
        } catch (\Exception $e) {
            Log::error('CVR Master - FBA push exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            if ($fbaSellerSku !== null) {
                $this->saveFbaSpriceStatus($fbaSellerSku, 'error');
            }
            return response()->json([
                'success' => false,
                'message' => 'FBA error: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Save FBA suggested price and push status to FbaManualData (keyed by FBA seller SKU).
     */
    private function saveFbaSpriceStatus($fbaSellerSku, $status, $pushedPrice = null)
    {
        try {
            $manual = FbaManualData::where('sku', strtoupper(trim($fbaSellerSku)))->first();
            if (!$manual) {
                $manual = new FbaManualData();
                $manual->sku = strtoupper(trim($fbaSellerSku));
                $manual->data = [];
            }
            $data = $manual->data ?? [];
            $data['SPRICE_STATUS'] = $status;
            $data['SPRICE_STATUS_UPDATED_AT'] = now()->toDateTimeString();
            if ($pushedPrice !== null) {
                $data['s_price'] = $pushedPrice;
            }
            $manual->data = $data;
            $manual->save();
        } catch (\Exception $e) {
            Log::error('CVR Master - Failed to save FBA SPRICE status', [
                'sku' => $fbaSellerSku,
                'status' => $status,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Read marketplace data_view JSON value for a SKU (for push history enrichment).
     */
    private function getMarketplaceDataViewValue(string $sku, string $marketplace): array
    {
        $marketplace = strtolower(trim($marketplace));
        $sku = trim($sku);
        if ($sku === '' || $marketplace === '') {
            return [];
        }

        $dataView = null;
        $usesValues = false;
        try {
            if ($marketplace === 'amazon') {
                $dataView = AmazonDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: AmazonDataView::where('sku', $sku)->first();
            } elseif ($marketplace === 'doba') {
                $dataView = DobaDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: DobaDataView::where('sku', $sku)->first();
            } elseif ($marketplace === 'walmart') {
                $dataView = WalmartDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: WalmartDataView::where('sku', $sku)->first();
            } elseif ($marketplace === 'ebay' || $marketplace === 'ebay1') {
                $dataView = EbayDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: EbayDataView::where('sku', $sku)->first();
            } elseif ($marketplace === 'ebay2' || $marketplace === 'ebaytwo') {
                $dataView = EbayTwoDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: EbayTwoDataView::where('sku', $sku)->first();
            } elseif ($marketplace === 'ebay3' || $marketplace === 'ebaythree') {
                $dataView = EbayThreeDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: EbayThreeDataView::where('sku', $sku)->first();
            } elseif ($marketplace === 'bestbuy' || $marketplace === 'bestbuyusa') {
                $dataView = BestbuyUSADataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: BestbuyUSADataView::where('sku', $sku)->first();
            } elseif ($marketplace === 'macy' || $marketplace === 'macys') {
                $dataView = MacyDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: MacyDataView::where('sku', $sku)->first();
            } elseif (in_array($marketplace, ['shopifyb2c', 'sb2c', 'shopify'], true)) {
                $dataView = Shopifyb2cDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: Shopifyb2cDataView::where('sku', $sku)->first();
            } elseif (in_array($marketplace, ['shopifyb2b', 'sb2b'], true)) {
                $dataView = ShopifyB2BDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: ShopifyB2BDataView::where('sku', $sku)->first();
            } elseif ($marketplace === 'reverb') {
                $dataView = ReverbViewData::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: ReverbViewData::where('sku', $sku)->first();
                $usesValues = true;
            } elseif ($marketplace === 'topdawg' && Schema::hasTable('topdawg_data_views')) {
                $dataView = TopDawgDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: TopDawgDataView::where('sku', $sku)->first();
            } elseif ($marketplace === 'faire' && Schema::hasTable('faire_data_views')) {
                $dataView = FaireDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: FaireDataView::where('sku', $sku)->first();
            } elseif ($marketplace === 'temu') {
                $dataView = TemuDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: TemuDataView::where('sku', $sku)->first();
            } elseif ($marketplace === 'temu2' && Schema::hasTable('temu2_data_view')) {
                $dataView = Temu2DataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: Temu2DataView::where('sku', $sku)->first();
            } elseif ($marketplace === 'tiktok') {
                $dataView = TiktokShopDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: TiktokShopDataView::where('sku', $sku)->first();
            } elseif (in_array($marketplace, ['ppower', 'purchasingpower', 'purchase'], true)
                && Schema::hasTable('purchasing_power_data_views')) {
                $dataView = PurchasingPowerDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                    ?: PurchasingPowerDataView::where('sku', $sku)->first();
            }
        } catch (\Throwable $e) {
            return [];
        }

        if (!$dataView) {
            return [];
        }

        $raw = $usesValues ? ($dataView->values ?? null) : ($dataView->value ?? null);
        $val = is_array($raw) ? $raw : (is_string($raw) ? (json_decode($raw, true) ?: []) : []);
        return is_array($val) ? $val : [];
    }

    /**
     * Normalize push meta + history from a data_view value array.
     *
     * @return array{pushed_by:?string,pushed_at:?string,pushed_price:?float,push_history:array}
     */
    private function extractPushMeta(array $val): array
    {
        $history = [];
        if (isset($val['SPRICE_PUSH_HISTORY']) && is_array($val['SPRICE_PUSH_HISTORY'])) {
            foreach ($val['SPRICE_PUSH_HISTORY'] as $h) {
                if (!is_array($h)) {
                    continue;
                }
                $history[] = $h;
            }
        }

        // Backfill a single entry from last-push fields when history is empty
        if (empty($history) && !empty($val['SPRICE_PUSHED_AT'])) {
            $history[] = [
                'price' => isset($val['SPRICE_PUSHED_VALUE']) ? floatval($val['SPRICE_PUSHED_VALUE']) : null,
                'by' => $val['SPRICE_PUSHED_BY'] ?? null,
                'at' => $val['SPRICE_PUSHED_AT'],
                'marketplace' => $val['SPRICE_PUSHED_MARKETPLACE'] ?? null,
            ];
        }

        $formatted = [];
        foreach (array_slice($history, 0, 30) as $h) {
            $atRaw = $h['at'] ?? null;
            $atFmt = null;
            if ($atRaw) {
                try {
                    $atFmt = Carbon::parse($atRaw)->format('Y-m-d H:i');
                } catch (\Throwable $e) {
                    $atFmt = is_string($atRaw) ? $atRaw : null;
                }
            }
            $price = isset($h['price']) && is_numeric($h['price']) ? round(floatval($h['price']), 2) : null;
            if ($price === null && $atFmt === null && empty($h['by'])) {
                continue;
            }
            $formatted[] = [
                'price' => $price,
                'by' => $h['by'] ?? null,
                'at' => $atFmt,
                'marketplace' => $h['marketplace'] ?? null,
            ];
        }

        $pushedAtShort = null;
        $pushedAtIso = null;
        if (!empty($val['SPRICE_PUSHED_AT'])) {
            try {
                $pushedAtCarbon = Carbon::parse($val['SPRICE_PUSHED_AT']);
                $pushedAtShort = $pushedAtCarbon->format('jM');
                $pushedAtIso = $pushedAtCarbon->format('Y-m-d H:i:s');
            } catch (\Throwable $e) {
                $pushedAtShort = null;
                $pushedAtIso = is_string($val['SPRICE_PUSHED_AT']) ? $val['SPRICE_PUSHED_AT'] : null;
            }
        }

        $spriceEditedAt = null;
        if (!empty($val['SPRICE_EDITED_AT'])) {
            try {
                $spriceEditedAt = Carbon::parse($val['SPRICE_EDITED_AT'])->format('Y-m-d H:i:s');
            } catch (\Throwable $e) {
                $spriceEditedAt = is_string($val['SPRICE_EDITED_AT']) ? $val['SPRICE_EDITED_AT'] : null;
            }
        }

        return [
            'pushed_by' => $val['SPRICE_PUSHED_BY'] ?? null,
            'pushed_at' => $pushedAtShort,
            'pushed_at_iso' => $pushedAtIso,
            'pushed_price' => isset($val['SPRICE_PUSHED_VALUE']) && is_numeric($val['SPRICE_PUSHED_VALUE'])
                ? round(floatval($val['SPRICE_PUSHED_VALUE']), 2)
                : null,
            'sprice_edited_at' => $spriceEditedAt,
            'push_history' => $formatted,
        ];
    }

    /**
     * Attach review_rating / review_count onto each OV L30 breakdown row (null when the channel has no data).
     * Amazon/FBA = Jungle Scout; TikTok / TikTok 2 / AliExpress / Shein = their metric tables;
     * any other channel = lqs_marketplace_scores (rating + reviews) when present.
     */
    private function enrichBreakdownReviews(array &$breakdownData, string $fullSku): void
    {
        $norm = fn ($v) => strtoupper(trim((string) $v));
        $pick = function (?float $rating, $count): ?array {
            $rating = $rating !== null && $rating > 0 ? round($rating, 1) : null;
            $count = $count !== null && (int) $count > 0 ? (int) $count : null;
            return ($rating === null && $count === null) ? null : ['rating' => $rating, 'reviews' => $count];
        };
        $lqsMap = [
            'ebay1' => 'ebay', 'ebayone' => 'ebay', 'ebay2' => 'ebay2', 'ebaytwo' => 'ebay2',
            'ebay3' => 'ebay3', 'ebaythree' => 'ebay3', 'ppower' => 'purchasingpower', 'purchase' => 'purchasingpower',
            'shopifyb2b' => 'b5cb2b', 'sb2b' => 'b5cb2b', 'tiktok2' => 'tiktok2', 'temutwo' => 'temu2',
        ];

        foreach ($breakdownData as &$row) {
            $row['review_rating'] = null;
            $row['review_count'] = null;
            try {
                $mp = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) ($row['marketplace'] ?? '')));
                $rowSku = ($row['sku'] ?? null) && ($row['sku'] !== 'Not Listed') ? (string) $row['sku'] : $fullSku;
                $found = null;

                if ($mp === 'amazon' || $mp === 'fba') {
                    if (Schema::hasTable((new JungleScoutProductData)->getTable())) {
                        foreach (JungleScoutProductData::query()
                            ->select(['id', 'sku', 'data', 'updated_at'])
                            ->whereRaw('UPPER(TRIM(sku)) = ?', [$norm($rowSku)])
                            ->orderByDesc('updated_at')->limit(8)->get() as $js) {
                            $d = is_array($js->data) ? $js->data : json_decode($js->data ?? '[]', true);
                            if (is_array($d) && (float) ($d['rating'] ?? 0) > 0) {
                                $found = $pick((float) $d['rating'], $d['reviews'] ?? null);
                                break;
                            }
                        }
                    }
                } elseif ($mp === 'tiktok' && Schema::hasTable('tiktok_products')) {
                    $r = DB::table('tiktok_products')->whereRaw('UPPER(TRIM(sku)) = ?', [$norm($rowSku)])->orderByDesc('updated_at')->first(['rating', 'reviews']);
                    $found = $r ? $pick((float) $r->rating, $r->reviews) : null;
                } elseif ($mp === 'tiktok2' && Schema::hasTable('tiktok_products_two')) {
                    $r = DB::table('tiktok_products_two')->whereRaw('UPPER(TRIM(sku)) = ?', [$norm($rowSku)])->orderByDesc('updated_at')->first(['rating', 'reviews']);
                    $found = $r ? $pick((float) $r->rating, $r->reviews) : null;
                } elseif ($mp === 'aliexpress' && Schema::hasTable('aliexpress_metric')) {
                    $r = DB::table('aliexpress_metric')->whereRaw('UPPER(TRIM(sku)) = ?', [$norm($rowSku)])->orderByDesc('updated_at')->first(['avg_rating', 'reviews']);
                    $found = $r ? $pick((float) $r->avg_rating, $r->reviews) : null;
                } elseif ($mp === 'shein' && Schema::hasTable('shein_metrics')) {
                    $r = DB::table('shein_metrics')->whereRaw('UPPER(TRIM(sku)) = ?', [$norm($rowSku)])->orderByDesc('updated_at')->first(['rating', 'review_count']);
                    $found = $r ? $pick((float) $r->rating, $r->review_count) : null;
                }

                if ($found === null && Schema::hasTable('lqs_marketplace_scores')) {
                    $r = DB::table('lqs_marketplace_scores')
                        ->where('marketplace', $lqsMap[$mp] ?? $mp)
                        ->whereRaw('UPPER(TRIM(sku)) = ?', [$norm($rowSku)])
                        ->orderByDesc('updated_at')->first(['rating', 'reviews']);
                    $found = $r ? $pick((float) $r->rating, $r->reviews) : null;
                }

                if ($found) {
                    $row['review_rating'] = $found['rating'];
                    $row['review_count'] = $found['reviews'];
                }
            } catch (\Throwable $e) {
                Log::debug('Breakdown review lookup failed: ' . $e->getMessage());
            }
        }
        unset($row);
    }

    /**
     * Attach push_history / pushed_price onto each OV L30 breakdown row.
     */
    private function enrichBreakdownPushHistory(array &$breakdownData, string $fullSku): void
    {
        foreach ($breakdownData as &$row) {
            $mp = strtolower(trim((string) ($row['marketplace'] ?? '')));
            $rowSku = ($row['sku'] ?? null) && ($row['sku'] !== 'Not Listed')
                ? (string) $row['sku']
                : $fullSku;
            $val = $this->getMarketplaceDataViewValue($rowSku, $mp);
            if (empty($val) && strtoupper($rowSku) !== strtoupper($fullSku)) {
                $val = $this->getMarketplaceDataViewValue($fullSku, $mp);
            }
            $meta = $this->extractPushMeta($val);
            if (empty($row['pushed_by']) && !empty($meta['pushed_by'])) {
                $row['pushed_by'] = $meta['pushed_by'];
                $row['pushed_at'] = $meta['pushed_at'];
            }
            $row['pushed_price'] = $meta['pushed_price'];
            $row['pushed_at_iso'] = $meta['pushed_at_iso'] ?? null;
            $row['sprice_edited_at'] = $meta['sprice_edited_at'] ?? null;
            // Ensure marketplace label is on each history row for display
            $hist = [];
            foreach ($meta['push_history'] as $h) {
                $h['marketplace'] = $h['marketplace'] ?: ($row['marketplace'] ?? $mp);
                $h['pushed_at_iso'] = $meta['pushed_at_iso'] ?? null;
                $h['sprice_edited_at'] = $meta['sprice_edited_at'] ?? null;
                $h['pushed_price'] = $meta['pushed_price'] ?? null;
                $hist[] = $h;
            }
            $row['push_history'] = $hist;
        }
        unset($row);
    }

    /**
     * Save price push status to the appropriate data_view table
     */
    private function savePricePushStatus($sku, $marketplace, $status, $pushedPrice = null)
    {
        try {
            $dataView = null;
            
            if ($marketplace === 'amazon') {
                $dataView = AmazonDataView::firstOrNew(['sku' => $sku]);
            } elseif ($marketplace === 'doba') {
                $dataView = DobaDataView::firstOrNew(['sku' => $sku]);
            } elseif (in_array($marketplace, ['doba_withoutship', 'dobawithoutship'], true)) {
                $dataView = DobaWithoutShipDataView::firstOrNew(['sku' => $sku]);
            } elseif ($marketplace === 'walmart') {
                $dataView = WalmartDataView::firstOrNew(['sku' => $sku]);
            } elseif ($marketplace === 'ebay' || $marketplace === 'ebay1') {
                $dataView = EbayDataView::firstOrNew(['sku' => $sku]);
            } elseif ($marketplace === 'ebay2' || $marketplace === 'ebaytwo') {
                $dataView = EbayTwoDataView::firstOrNew(['sku' => $sku]);
            } elseif ($marketplace === 'ebay3' || $marketplace === 'ebaythree') {
                $dataView = EbayThreeDataView::firstOrNew(['sku' => $sku]);
            } elseif ($marketplace === 'bestbuy' || $marketplace === 'bestbuyusa') {
                $dataView = BestbuyUSADataView::firstOrNew(['sku' => $sku]);
            } elseif ($marketplace === 'macy' || $marketplace === 'macys') {
                $dataView = MacyDataView::firstOrNew(['sku' => $sku]);
            } elseif (in_array($marketplace, ['ppower', 'purchasingpower', 'purchase'], true)
                && Schema::hasTable('purchasing_power_data_views')) {
                $existingPp = PurchasingPowerDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->first();
                $dataView = $existingPp ?: new PurchasingPowerDataView(['sku' => $sku]);
            } elseif ($marketplace === 'shopifyb2c' || $marketplace === 'sb2c' || $marketplace === 'shopify') {
                $dataView = Shopifyb2cDataView::firstOrNew(['sku' => $sku]);
            } elseif ($marketplace === 'shopifyb2b' || $marketplace === 'sb2b') {
                $dataView = ShopifyB2BDataView::firstOrNew(['sku' => $sku]);
            } elseif ($marketplace === 'reverb') {
                $dataView = ReverbViewData::firstOrNew(['sku' => $sku]);
            } elseif ($marketplace === 'topdawg') {
                if (Schema::hasTable('topdawg_data_views')) {
                    $dataView = TopDawgDataView::firstOrNew(['sku' => $sku]);
                }
            } elseif ($marketplace === 'aliexpress') {
                if (Schema::hasTable('aliexpress_data_views')) {
                    $existingAe = AliexpressDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->first();
                    $dataView = $existingAe ?: new AliexpressDataView(['sku' => $sku]);
                }
            } elseif ($marketplace === 'shein') {
                if (Schema::hasTable('shein_data_views')) {
                    $existingShein = \App\Models\SheinDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->first();
                    $dataView = $existingShein ?: new \App\Models\SheinDataView(['sku' => $sku]);
                }
            } elseif ($marketplace === 'faire') {
                if (Schema::hasTable('faire_data_views')) {
                    $existingFaire = FaireDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->first();
                    $dataView = $existingFaire ?: new FaireDataView(['sku' => $sku]);
                }
            } elseif ($marketplace === 'temu') {
                $dataView = TemuDataView::firstOrNew(['sku' => $sku]);
            } elseif ($marketplace === 'temu2' && Schema::hasTable('temu2_data_view')) {
                $dataView = Temu2DataView::firstOrNew(['sku' => $sku]);
            } elseif (in_array($marketplace, ['tiktok', 'tiktok1', 'tiktokshop', 'tiktokshop1'], true)) {
                $existingTt = TiktokShopDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->first();
                $dataView = $existingTt ?: new TiktokShopDataView(['sku' => $sku]);
            } elseif (in_array($marketplace, ['tiktok2', 'tiktokshop2'], true)
                && Schema::hasTable('tiktok_two_shop_data_views')) {
                $existingTt2 = TiktokTwoShopDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->first();
                $dataView = $existingTt2 ?: new TiktokTwoShopDataView(['sku' => $sku]);
            }
            
            if ($dataView) {
                // ReverbViewData uses 'values', others use 'value'
                if ($marketplace === 'reverb') {
                    $existing = is_array($dataView->values) ? $dataView->values : (json_decode($dataView->values ?? '{}', true) ?? []);
                } else {
                    $existing = is_array($dataView->value) ? $dataView->value : (json_decode($dataView->value ?? '{}', true) ?? []);
                }
                if (!is_array($existing)) $existing = [];
                
                // Save status
                $existing['SPRICE_STATUS'] = $status;
                $existing['SPRICE_STATUS_UPDATED_AT'] = now()->toDateTimeString();
                // /faire-pricing reads PUSH_STATUS; keep both in sync for Faire rows
                if ($marketplace === 'faire') {
                    $existing['PUSH_STATUS'] = $status;
                    $existing['PUSH_STATUS_UPDATED_AT'] = now()->format('Y-m-d H:i:s');
                }

                // Save pushed by information
                $pushedBy = null;
                if (auth()->check()) {
                    $pushedBy = auth()->user()->name ?? auth()->user()->email;
                    $existing['SPRICE_PUSHED_BY'] = $pushedBy;
                    $existing['SPRICE_PUSHED_BY_ID'] = auth()->id();
                }
                $pushedAt = now()->toDateTimeString();
                $existing['SPRICE_PUSHED_AT'] = $pushedAt;
                
                // Save the pushed price
                if ($pushedPrice !== null) {
                    $existing['SPRICE_PUSHED_VALUE'] = $pushedPrice;
                    // Amazon's Price column prefers AMAZON_PUSHED_SALE (+ Business / Min). Leaving the previous push's
                    // values behind made /amazon-tabulator-view show the OLD price after a newer push (LS 100: 59.99 vs 42.99).
                    if ($marketplace === 'amazon' && $status === 'pushed' && floatval($pushedPrice) > 0) {
                        $existing = AmazonSpApiService::stampPushedSaleBusinessMin($existing, floatval($pushedPrice));
                        // A pull recorded before this push is now out of date.
                        unset($existing['PRICE_PULLED_VALUE'], $existing['PRICE_PULLED_AT']);
                    }
                }

                // Append to rolling push history (newest first, keep 30)
                if ($status === 'pushed' && $pushedPrice !== null && floatval($pushedPrice) > 0) {
                    $hist = isset($existing['SPRICE_PUSH_HISTORY']) && is_array($existing['SPRICE_PUSH_HISTORY'])
                        ? $existing['SPRICE_PUSH_HISTORY']
                        : [];
                    array_unshift($hist, [
                        'price' => round(floatval($pushedPrice), 2),
                        'by' => $pushedBy ?: 'Unknown',
                        'at' => $pushedAt,
                        'marketplace' => $marketplace,
                    ]);
                    $existing['SPRICE_PUSH_HISTORY'] = array_slice($hist, 0, 30);
                }
                
                if ($marketplace === 'reverb') {
                    $dataView->values = $existing;
                } else {
                    $dataView->value = $existing;
                }
                $dataView->save();
            }
            
            Log::info('CVR Master - Price push status saved', [
                'sku' => $sku,
                'marketplace' => $marketplace,
                'status' => $status,
                'pushed_by' => auth()->check() ? auth()->user()->name : 'Unknown'
            ]);

        } catch (\Exception $e) {
            Log::error('CVR Master - Failed to save price push status', [
                'sku' => $sku,
                'marketplace' => $marketplace,
                'status' => $status,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Bulk change price for selected SKUs across all marketplaces.
     * - Doba: 25% discount (price * 0.75)
     * - Shopify B2B: SPRICE/price = (base × ShopifyB2B marketplace%) − Ship
     * - Others (Amazon, Walmart, Shopify B2C): Full price
     */
    public function bulkChangePrice(Request $request)
    {
        // Prefer per-SKU items (Decrease / Increase / Same Price modes).
        // Legacy: single `price` + `skus[]` still supported.
        $rawItems = $request->input('items');
        $skuPrices = [];

        if (is_array($rawItems) && count($rawItems) > 0) {
            foreach ($rawItems as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $sku = strtoupper(trim((string) ($item['sku'] ?? '')));
                $price = isset($item['price']) ? round(floatval($item['price']), 2) : 0;
                if ($sku !== '' && $price >= 0.01) {
                    $skuPrices[$sku] = $price;
                }
            }
        } else {
            $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
                'price' => 'required|numeric|min:0.01|max:999999.99',
                'skus' => 'required|array',
                'skus.*' => 'string',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed: ' . $validator->errors()->first(),
                ], 400);
            }

            $basePrice = round(floatval($request->input('price')), 2);
            $skus = array_map(fn ($s) => strtoupper(trim($s)), $request->input('skus', []));
            $skus = array_values(array_filter(array_unique($skus)));
            foreach ($skus as $sku) {
                $skuPrices[$sku] = $basePrice;
            }
        }

        if ($skuPrices === []) {
            return response()->json(['success' => false, 'message' => 'No valid SKUs / prices provided'], 400);
        }

        $mode = strtolower(trim((string) $request->input('mode', 'same')));
        $pushableMarketplaces = ['amazon', 'doba', 'walmart', 'sb2c', 'shopify', 'sb2b', 'reverb'];
        $updated = 0;
        $errors = [];
        $sb2bMpBulk = MarketplacePercentage::where('marketplace', 'ShopifyB2B')->first()
            ?: MarketplacePercentage::where('marketplace', 'Shopify B2B')->first();
        $sb2bRateBulk = $sb2bMpBulk && (float) $sb2bMpBulk->percentage > 0
            ? ((float) $sb2bMpBulk->percentage / 100)
            : 0.80;

        foreach ($skuPrices as $sku => $basePrice) {
            $dobaPrice = round($basePrice * 0.75, 2);
            // SB2B: (Price × ShopifyB2B marketplace%) − Ship
            $sb2bShip = 0.0;
            $pmForShip = ProductMaster::where('sku', $sku)->first();
            if ($pmForShip) {
                $pmVals = is_array($pmForShip->Values)
                    ? $pmForShip->Values
                    : (is_string($pmForShip->Values) ? json_decode($pmForShip->Values, true) : []);
                if (is_array($pmVals)) {
                    foreach ($pmVals as $k => $v) {
                        if (strtolower((string) $k) === 'ship') {
                            $sb2bShip = floatval($v);
                            break;
                        }
                    }
                }
                if ($sb2bShip <= 0 && isset($pmForShip->ship)) {
                    $sb2bShip = floatval($pmForShip->ship);
                }
            }
            $sb2bPrice = max(0.01, round(($basePrice * $sb2bRateBulk) - $sb2bShip, 2));

            foreach ($pushableMarketplaces as $mp) {
                $price = match ($mp) {
                    'doba' => $dobaPrice,
                    'sb2b' => $sb2bPrice,
                    default => $basePrice
                };

                try {
                    // Keep suggested SPRICE in sync with bulk pricing rules,
                    // so Doba/Shopify wholesale shows 25% reduced price in UI.
                    if (in_array($mp, ['doba', 'sb2b'], true)) {
                        $this->saveSpriceToView($sku, $mp, $price);
                    }

                    $req = Request::create('/cvr-master-push-price', 'POST', [
                        'sku' => $sku,
                        'price' => $price,
                        'marketplace' => $mp,
                        '_token' => $request->input('_token'),
                    ]);
                    $req->setUserResolver($request->getUserResolver());
                    $response = $this->pushPriceToAmazon($req);
                    $data = json_decode($response->getContent(), true);
                    if ($data['success'] ?? false) {
                        $this->saveSpriceToView($sku, $mp, $price);
                        $updated++;
                    } else {
                        $errors[] = "{$sku}/{$mp}: " . ($data['message'] ?? 'Failed');
                    }
                } catch (\Exception $e) {
                    $errors[] = "{$sku}/{$mp}: " . $e->getMessage();
                    Log::error('Bulk change price error', ['sku' => $sku, 'mp' => $mp, 'error' => $e->getMessage()]);
                }
            }
        }

        $skuCount = count($skuPrices);
        $modeLabel = match ($mode) {
            'increase' => 'Increase',
            'decrease' => 'Decrease',
            default => 'Same Price',
        };

        return response()->json([
            'success' => true,
            'updated' => $updated,
            'errors' => array_slice($errors, 0, 10),
            'message' => "{$modeLabel} applied to {$skuCount} SKU(s) across marketplaces.",
        ]);
    }

    private function saveSpriceToView($sku, $marketplace, $sprice)
    {
        $dataView = null;
        if ($marketplace === 'amazon') {
            $dataView = AmazonDataView::firstOrNew(['sku' => $sku]);
        } elseif ($marketplace === 'doba') {
            $dataView = DobaDataView::firstOrNew(['sku' => $sku]);
        } elseif ($marketplace === 'walmart') {
            $dataView = WalmartDataView::firstOrNew(['sku' => $sku]);
        } elseif ($marketplace === 'sb2c' || $marketplace === 'shopifyb2c' || $marketplace === 'shopify') {
            $dataView = Shopifyb2cDataView::firstOrNew(['sku' => $sku]);
        } elseif ($marketplace === 'sb2b' || $marketplace === 'shopifyb2b') {
            $dataView = ShopifyB2BDataView::firstOrNew(['sku' => $sku]);
        }

        if ($dataView) {
            $value = is_array($dataView->value) ? $dataView->value : (json_decode($dataView->value ?? '{}', true) ?? []);
            if (!is_array($value)) $value = [];
            if ($marketplace === 'walmart') {
                $value['sprice'] = $sprice;
            } else {
                $value['SPRICE'] = $sprice;
            }
            $dataView->value = $value;
            $dataView->save();
        }
    }

    /**
     * Same as TemuController::buildTemuDecreaseDataResponse: normalize for Temu / Temu 2 SKU + order line matching
     */
    private static function normalizeTemuSkuForCvr(string $sku): string
    {
        $sku = str_replace("\xc2\xa0", ' ', (string) $sku);
        $sku = strtoupper(trim($sku));
        $sku = preg_replace('/(\d+)\s*(PCS?|PIECES?)$/i', '$1PC', $sku);
        $sku = preg_replace('/\s+/', ' ', $sku);
        return $sku;
    }

    /**
     * Loose SKU key (alphanumeric only) — same fallback as /temu-decrease campaign join.
     */
    private static function normalizeTemuSkuLooseForCvr(string $sku): string
    {
        $s = strtoupper(trim((string) $sku));
        if ($s === '') {
            return '';
        }
        return preg_replace('/[^A-Z0-9]/', '', $s) ?? '';
    }

    /**
     * Aggregate Temu Ads% — same formula as /temu-decrease badgeAvgAds:
     * (SUM temu_campaign_reports.spend for range) ÷ marketplace_daily_metrics Temu total_sales × 100.
     */
    private function resolveTemuAggregateAdsPercent(string $reportRange = 'L30'): float
    {
        static $cache = [];
        $key = strtoupper($reportRange);
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        $aggregate = 0.0;
        try {
            $totalSales = 0.0;
            if (Schema::hasTable('marketplace_daily_metrics')) {
                $metrics = MarketplaceDailyMetric::where('channel', 'Temu')->latest('date')->first();
                $totalSales = (float) ($metrics->total_sales ?? 0);
            }
            $totalAdSpend = 0.0;
            if (Schema::hasTable('temu_campaign_reports')) {
                $totalAdSpend = (float) (TemuCampaignReport::where('report_range', $key)
                    ->selectRaw('SUM(spend) as total_spend')
                    ->value('total_spend') ?? 0);
            }
            $aggregate = $totalSales > 0 ? ($totalAdSpend / $totalSales) * 100 : 0.0;
        } catch (\Throwable $e) {
            Log::warning('CVR Master Temu aggregate Ads% failed: ' . $e->getMessage());
        }

        $cache[$key] = round($aggregate, 2);
        return $cache[$key];
    }

    /**
     * Load Temu ads-sheet spend indexes from temu_campaign_reports (same as /temu-decrease).
     *
     * @return array{0: array<string, float>, 1: array<string, float>, 2: array<string, float>}
     */
    private function loadTemuCampaignSpendIndexes(string $reportRange = 'L30'): array
    {
        $byGoods = [];
        $bySku = [];
        $bySkuLoose = [];
        if (!Schema::hasTable('temu_campaign_reports')) {
            return [$byGoods, $bySku, $bySkuLoose];
        }
        try {
            $rows = TemuCampaignReport::where('report_range', $reportRange)
                ->selectRaw('goods_id, sku, SUM(spend) as spend_l30')
                ->groupBy('goods_id', 'sku')
                ->get();
            foreach ($rows as $r) {
                $spend = round((float) ($r->spend_l30 ?? 0), 2);
                $gidKey = TemuGoodsIdHelper::normalizeKey($r->goods_id);
                if ($gidKey) {
                    $byGoods[$gidKey] = ($byGoods[$gidKey] ?? 0) + $spend;
                }
                $skuKey = self::normalizeTemuSkuForCvr((string) ($r->sku ?? ''));
                if ($skuKey !== '') {
                    $bySku[$skuKey] = ($bySku[$skuKey] ?? 0) + $spend;
                }
                $loose = self::normalizeTemuSkuLooseForCvr((string) ($r->sku ?? ''));
                if ($loose !== '') {
                    $bySkuLoose[$loose] = ($bySkuLoose[$loose] ?? 0) + $spend;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('CVR Master Temu campaign spend load skipped: ' . $e->getMessage());
        }
        return [$byGoods, $bySku, $bySkuLoose];
    }

    /**
     * Resolve Temu ad spend — goods_id → strict SKU → loose SKU (same chain as /temu-decrease).
     *
     * @param  array<string, float>  $byGoods
     * @param  array<string, float>  $bySku
     * @param  array<string, float>  $bySkuLoose
     */
    private function lookupTemuCampaignSpend(
        $goodsId,
        string $sku,
        array $byGoods,
        array $bySku,
        array $bySkuLoose
    ): float {
        $gidKey = TemuGoodsIdHelper::normalizeKey($goodsId);
        if ($gidKey && isset($byGoods[$gidKey])) {
            return (float) $byGoods[$gidKey];
        }
        $skuKey = self::normalizeTemuSkuForCvr($sku);
        if ($skuKey !== '' && isset($bySku[$skuKey])) {
            return (float) $bySku[$skuKey];
        }
        $loose = self::normalizeTemuSkuLooseForCvr($sku);
        if ($loose !== '' && isset($bySkuLoose[$loose])) {
            return (float) $bySkuLoose[$loose];
        }
        return 0.0;
    }

    /**
     * Effective Temu LMP = Price + Delivery.
     * Default Delivery = $2.99 when Price is below $27 (manual delivery overrides).
     *
     * @param  array{price?: mixed, delivery?: mixed}|null  $entry
     */
    private function temuLmpEntryEffectivePriceForCvr(?array $entry): ?float
    {
        if (! is_array($entry)) {
            return null;
        }
        $price = $entry['price'] ?? null;
        if ($price === null || $price === '' || ! is_numeric($price)) {
            return null;
        }
        $p = (float) $price;
        if (! ($p > 0) && $p !== 0.0) {
            return null;
        }
        $delivery = $entry['delivery'] ?? 0;
        $d = (is_numeric($delivery) && (float) $delivery > 0) ? (float) $delivery : 0.0;
        if ($d <= 0 && $p < 27) {
            $d = 2.99;
        }

        return round($p + $d, 2);
    }

    /**
     * Temu LMP entries from a temu_lmp row — same logic as TemuController::extractTemuLmpEntries.
     *
     * @param  TemuLmp|object|null  $temuLmpRow
     * @return list<array{price: mixed, link: mixed}>
     */
    private function extractTemuLmpEntriesFromRow($temuLmpRow): array
    {
        if (!$temuLmpRow) {
            return [];
        }

        $entries = $temuLmpRow->lmp_entries ?? null;
        if (is_string($entries)) {
            $entries = json_decode($entries, true);
        }
        // Trust lmp_entries when present (including []) so deletes are not undone by legacy lmp/lmp_2.
        if (is_array($entries)) {
            return array_values($entries);
        }

        $lmpEntries = [];
        if (($temuLmpRow->lmp ?? null) !== null || !empty($temuLmpRow->lmp_link)) {
            $lmpEntries[] = ['price' => $temuLmpRow->lmp, 'link' => $temuLmpRow->lmp_link ?? null];
        }
        if (($temuLmpRow->lmp_2 ?? null) !== null || !empty($temuLmpRow->lmp_link_2)) {
            $lmpEntries[] = ['price' => $temuLmpRow->lmp_2, 'link' => $temuLmpRow->lmp_link_2 ?? null];
        }

        return $lmpEntries;
    }

    /**
     * Load temu_lmp rows for a SKU (and its LMP Sku Link group). Never TemuLmp::all().
     *
     * @param  list<string>  $seedSkus
     * @return array{0: array<string, TemuLmp>, 1: LmpSkuGroupService|null}
     */
    private function loadTemuLmpMapForSkus(array $seedSkus): array
    {
        $map = [];
        $groupService = null;
        $seedSkus = array_values(array_unique(array_filter(array_map(
            fn ($s) => trim((string) $s),
            $seedSkus
        ))));
        if ($seedSkus === [] || !Schema::hasTable('temu_lmp')) {
            return [$map, $groupService];
        }

        try {
            $groupService = app(LmpSkuGroupService::class);
            $groupService->prepareForSkus($seedSkus);
        } catch (\Throwable $e) {
            $groupService = null;
        }

        $memberSkus = $seedSkus;
        if ($groupService) {
            foreach ($seedSkus as $s) {
                try {
                    $group = $groupService->groupContaining($s);
                    if (!empty($group)) {
                        $memberSkus = array_merge($memberSkus, $group);
                    }
                } catch (\Throwable $e) {
                    // keep seed SKUs
                }
            }
        }
        $memberSkus = array_values(array_unique(array_filter(array_map(
            fn ($s) => trim((string) $s),
            $memberSkus
        ))));

        foreach (array_chunk($memberSkus, 400) as $chunk) {
            foreach (
                TemuLmp::query()
                    ->select(['id', 'sku', 'lmp', 'lmp_link', 'lmp_2', 'lmp_link_2', 'lmp_entries'])
                    ->whereIn('sku', $chunk)
                    ->get() as $temuLmpRow
            ) {
                $map[self::normalizeTemuSkuForCvr((string) ($temuLmpRow->sku ?? ''))] = $temuLmpRow;
            }
        }

        // Normalized fallback only for missing members (bounded OR, not full table)
        $missingNorms = [];
        foreach ($memberSkus as $memberSku) {
            $n = self::normalizeTemuSkuForCvr($memberSku);
            if ($n !== '' && !isset($map[$n])) {
                $missingNorms[$n] = true;
            }
        }
        if ($missingNorms !== []) {
            $q = TemuLmp::query()->select(['id', 'sku', 'lmp', 'lmp_link', 'lmp_2', 'lmp_link_2', 'lmp_entries']);
            $q->where(function ($qq) use ($missingNorms) {
                foreach (array_keys($missingNorms) as $n) {
                    $qq->orWhereRaw(
                        'UPPER(REPLACE(REPLACE(REPLACE(REPLACE(TRIM(sku), CHAR(10), " "), CHAR(13), " "), CHAR(9), " "), "  ", " ")) = ?',
                        [$n]
                    );
                }
            });
            foreach ($q->limit(50)->get() as $temuLmpRow) {
                $map[self::normalizeTemuSkuForCvr((string) ($temuLmpRow->sku ?? ''))] = $temuLmpRow;
            }
        }

        return [$map, $groupService];
    }

    /**
     * @param  list<array{price: mixed, link: mixed}>  $entries
     * @return list<array{price: mixed, link: mixed}>
     */
    private function dedupeTemuLmpEntriesList(array $entries): array
    {
        $seen = [];
        $out = [];
        foreach ($entries as $entry) {
            $price = $entry['price'] ?? null;
            $link = strtoupper(trim((string) ($entry['link'] ?? '')));
            $key = (string) $price . '|' . $link;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $entry;
        }
        usort($out, function ($a, $b) {
            $pa = ($a['price'] ?? null) !== null && $a['price'] !== '' ? (float) $a['price'] : PHP_FLOAT_MAX;
            $pb = ($b['price'] ?? null) !== null && $b['price'] !== '' ? (float) $b['price'] : PHP_FLOAT_MAX;
            return $pa <=> $pb;
        });
        return $out;
    }

    /**
     * Resolve Amazon STANDARD_PRICE (SP) from Sku Link LMP siblings.
     * Same behavior as /amazon-standard-price — first positive SP in the linked group.
     */
    private function resolveAmazonStandardPriceFromSkuLinkGroup(
        string $sku,
        ?LmpSkuGroupService $groupService = null
    ): ?float {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }

        $groupSkus = [$sku];
        try {
            $svc = $groupService ?? app(LmpSkuGroupService::class);
            if ($groupService === null) {
                $svc->prepareForSkus([$sku]);
            }
            $group = $svc->groupContaining($sku);
            if (is_array($group) && $group !== []) {
                $groupSkus = $group;
            }
        } catch (\Throwable $e) {
            // fall back to single SKU
        }

        foreach ($groupSkus as $memberSku) {
            $display = trim((string) $memberSku);
            if ($display === '') {
                continue;
            }
            $row = AmazonDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($display)])->first();
            if (! $row) {
                continue;
            }
            $val = is_array($row->value)
                ? $row->value
                : (json_decode($row->value ?? '{}', true) ?? []);
            if (! is_array($val)) {
                continue;
            }
            $std = $val['STANDARD_PRICE'] ?? null;
            if (is_numeric($std) && (float) $std > 0) {
                return round((float) $std, 2);
            }
        }

        return null;
    }

    /**
     * Live eBay 1 L30 units for one SKU from ebay_orders / ebay_order_items (same exclusions
     * as /ebay-tabulator-view: CANCELED and FULLY_REFUNDED orders are dropped).
     *
     * @return array{sku: int, item: int}
     */
    private function ebay1L30OrderQtyForSku(string $sku, string $itemId = ''): array
    {
        $out = ['sku' => 0, 'item' => 0];
        $skuUpper = strtoupper(trim($sku));
        $skuNoSpace = str_replace(' ', '', $skuUpper);
        $itemId = trim($itemId);
        if ($skuUpper === '' || ! Schema::hasTable('ebay_orders') || ! Schema::hasTable('ebay_order_items')) {
            return $out;
        }
        try {
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            $useItem = ($itemId !== '' && $itemId !== '0');
            $rows = DB::table('ebay_order_items as i')
                ->join('ebay_orders as o', 'o.id', '=', 'i.ebay_order_id')
                ->where('o.period', 'l30')
                ->where(function ($q) use ($skuUpper, $skuNoSpace, $itemId, $useItem) {
                    $q->whereRaw('UPPER(TRIM(i.sku)) = ?', [$skuUpper])
                        ->orWhereRaw("REPLACE(UPPER(TRIM(i.sku)), ' ', '') = ?", [$skuNoSpace]);
                    if ($useItem) {
                        $q->orWhere('i.item_id', $itemId);
                    }
                })
                ->get(['i.sku', 'i.item_id', 'i.quantity', 'o.raw_data']);
            foreach ($rows as $row) {
                $raw = is_array($row->raw_data) ? $row->raw_data : json_decode((string) $row->raw_data, true);
                if (is_array($raw)) {
                    $cancelState = $raw['cancelStatus']['cancelState'] ?? '';
                    $paymentStatus = $raw['orderPaymentStatus'] ?? '';
                    if ($cancelState === 'CANCELED' || $paymentStatus === 'FULLY_REFUNDED') {
                        continue;
                    }
                }
                $qty = (int) ($row->quantity ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                if (ShopifySku::normalizeSkuForShopifyLookup((string) ($row->sku ?? '')) === $norm) {
                    $out['sku'] += $qty;
                }
                if ($useItem && trim((string) ($row->item_id ?? '')) === $itemId) {
                    $out['item'] += $qty;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('CVR breakdown eBay1 L30 (ebay_orders) failed: ' . $e->getMessage());
        }

        return $out;
    }

    /**
     * Pick the tiktok_products(_two) row the pricing page uses for a SKU:
     * NBSP-safe SKU match, live listing first, then one with a price.
     */
    private function pickTiktokListingForSku(string $modelClass, string $skuNorm)
    {
        if ($skuNorm === '') {
            return null;
        }
        $best = null;
        $rows = $modelClass::query()
            ->whereRaw("UPPER(TRIM(REPLACE(sku, ?, ' '))) = ?", ["\u{00a0}", $skuNorm])
            ->get();
        foreach ($rows as $item) {
            $itemLive = \App\Services\TikTokShopService::isLiveListingStatus($item->listing_status ?? '');
            $bestLive = $best
                ? \App\Services\TikTokShopService::isLiveListingStatus($best->listing_status ?? '')
                : false;
            if ($best === null
                || ($itemLive && ! $bestLive)
                || ((float) ($best->price ?? 0) <= 0 && (float) ($item->price ?? 0) > 0 && $itemLive === $bestLive)) {
                $best = $item;
            }
        }

        return $best;
    }

    /**
     * L30 + L7 Product-card ad spend for one SKU, campaigns resolved to the SKU the way
     * /tiktok-pricing does (product_id → seller SKU, else campaign name).
     */
    private function tiktokSkuAdSpend(string $skuUpper): float
    {
        if ($skuUpper === '' || ! Schema::hasTable('tiktok_campaign_reports')) {
            return 0.0;
        }
        try {
            $productIds = [];
            foreach (\App\Support\TikTokAdsSkuResolver::productIdToSkuMap() as $pid => $mappedSku) {
                if (strtoupper(trim((string) $mappedSku)) === $skuUpper) {
                    $productIds[] = (string) $pid;
                }
            }
            $rows = TiktokCampaignReport::query()
                ->whereIn('report_range', ['L30', 'L7'])
                ->where('creative_type', 'Product card')
                ->whereNotNull('campaign_name')->where('campaign_name', '!=', '')
                ->whereNotNull('product_id')->where('product_id', '!=', '')
                ->where(function ($q) use ($skuUpper, $productIds) {
                    $q->whereRaw('UPPER(TRIM(campaign_name)) = ?', [$skuUpper]);
                    if ($productIds !== []) {
                        $q->orWhereIn('product_id', $productIds);
                    }
                })
                ->get(['campaign_name', 'product_id', 'cost']);
            $spend = 0.0;
            foreach ($rows as $r) {
                if (\App\Support\TikTokAdsSkuResolver::skuFor($r->product_id, $r->campaign_name) === $skuUpper) {
                    $spend += (float) ($r->cost ?? 0);
                }
            }

            return round($spend, 2);
        } catch (\Throwable $e) {
            Log::warning('CVR breakdown TikTok ad spend failed for ' . $skuUpper . ': ' . $e->getMessage());

            return 0.0;
        }
    }

    private function temuLmpRecoveryPriceForCvr($price): ?float
    {
        if ($price === null || $price === '' || ! is_numeric($price)) {
            return null;
        }
        $p = (float) $price;
        if (! ($p > 0)) {
            return null;
        }
        if ($p <= 27) {
            return round(($p * 0.85) + 2.99, 2);
        }

        return round($p * 0.85, 2);
    }

    /**
     * Channel Ads% for /new-temuone ($second = false) or /new-temu2 ($second = true):
     * L30 ads spend ÷ L30 order revenue (channel-master window).
     */
    private function temuChannelAdsPercentForCvr(bool $second): float
    {
        static $memo = [];
        $memoKey = $second ? 'temu2' : 'temu';
        if (isset($memo[$memoKey])) {
            return $memo[$memoKey];
        }

        // Same 10-minute cached summary the analytics pages use, so both show the identical Ads%
        try {
            $cached = Cache::get($second ? 'newtemutwo_channel_ads_summary_v3' : 'newtemuone_channel_ads_summary');
            if (is_array($cached) && isset($cached['percent'])) {
                return $memo[$memoKey] = round((float) $cached['percent'], 2);
            }
        } catch (\Throwable $e) {
            // fall through and compute
        }

        $spend = 0.0;
        $sales = 0.0;
        try {
            if ($second) {
                if (Schema::hasTable('temu2_campaign_reports')) {
                    $spend = (float) (Temu2CampaignReport::badgeTotals('L30')['spend'] ?? 0);
                }
            } elseif (Schema::hasTable('temu_ads_api_reports')) {
                $spend = (float) (\App\Models\TemuAdsApiReport::badgeTotals('L30')['spend'] ?? 0);
            }
        } catch (\Throwable $e) {
            Log::warning('CVR breakdown Temu ads spend failed: ' . $e->getMessage());
        }
        try {
            [$start, $end] = TemuShopifySalesService::channelMasterL30Window();
            $m = TemuShopifySalesService::computeMetricsFromOrders($start, $end, $second);
            // /new-temuone uses 'sales'; /new-temu2 uses 'base_sales' (falls back to 'sales')
            $sales = $second
                ? (float) ($m['base_sales'] ?? $m['sales'] ?? 0)
                : (float) ($m['sales'] ?? 0);
        } catch (\Throwable $e) {
            Log::warning('CVR breakdown Temu ads sales failed: ' . $e->getMessage());
        }

        return $memo[$memoKey] = ($sales > 0 ? round(($spend / $sales) * 100, 2) : 0.0);
    }

    /**
     * Temu / Temu 2 numbers for ONE product, read exactly like the /new-temuone and /new-temu2 grids.
     *
     * @return array<string, mixed>
     */
    private function temuPageMetricsForModal(ProductMaster $pm, bool $second): array
    {
        $key = strtoupper(trim((string) $pm->sku));
        $rows = $this->temuAnalyticsBulk([$pm], $second);

        return $rows[$key] ?? [
            'listed' => false,
            'price' => 0.0,
            'base_price' => null,
            'views' => 0,
            'l30' => 0,
            'gpft' => 0.0,
            'groi' => 0.0,
            'ads' => $this->temuChannelAdsPercentForCvr($second),
            'npft' => 0.0,
            'nroi' => 0.0,
            'margin' => $second ? TemuShopifySalesService::temu2MarginDecimal() : TemuShopifySalesService::temuMarginDecimal(),
            'sprice' => null,
            'goods_id' => null,
            'sku_id' => null,
        ];
    }

    /**
     * Temu ($second = false) / Temu 2 ($second = true) values for many products, from the same tables and
     * formulas as /new-temuone and /new-temu2, so /price-increase never disagrees with the analytics pages:
     *  - base price: temu_metrics / temu2_metrics (Temu 2: temu2_pricing sheet wins)
     *  - Temu 1: Price = (base [+2.99 under 30]) / 0.88, GPFT/GROI on the recovered base (new-temuone)
     *  - Temu 2: same as Temu 1 (new-temu2 matches new-temuone)
     *  - L30: temu_orders (Temu 1) / the /temu2-tabulator order rows (Temu 2), channel-master L30 window
     *  - Views: *_view_data clicks, else metric clicks + ads clicks
     *  - Ads%: channel Ads% (ads spend / L30 order sales), Margin: temuMarginDecimal / temu2MarginDecimal
     *  - S PRC: saved NTO_SPRICE (temu_data_view) / NT2_SPRICE (temu2_data_view)
     * Read only. Returns rows keyed by UPPER(TRIM(sku)).
     *
     * @param  iterable<int, ProductMaster>  $pms
     * @return array<string, array<string, mixed>>
     */
    private function temuAnalyticsBulk(iterable $pms, bool $second): array
    {
        $list = [];
        foreach ($pms as $pm) {
            if ($pm && trim((string) $pm->sku) !== '' && stripos((string) $pm->sku, 'PARENT') === false) {
                $list[] = $pm;
            }
        }
        if ($list === []) {
            return [];
        }

        $normalizeSku = static function ($s) use ($second) {
            if ($second) {
                return TemuShopifySalesService::normalizeTemuSku((string) $s);
            }
            $s = strtoupper(trim((string) $s));
            $s = preg_replace('/(\d+)\s*(PCS?|PIECES?)$/i', '$1PC', $s);

            return preg_replace('/\s+/', ' ', $s);
        };

        $normalizedByPm = [];
        $noSpaceToNormalized = [];
        foreach ($list as $pm) {
            $n = $normalizeSku($pm->sku);
            $normalizedByPm[strtoupper(trim((string) $pm->sku))] = $n;
            $noSpaceToNormalized[str_replace(' ', '', $n)] = $n;
        }
        $wanted = array_flip(array_values($normalizedByPm));

        // Base price / ids / clicks from the API metrics table
        $metricModel = $second ? Temu2Metric::class : TemuMetric::class;
        $metricByNorm = [];
        try {
            foreach ($metricModel::query()->get(['sku', 'base_price', 'goods_id', 'sku_id', 'product_clicks_l30']) as $metric) {
                $n = $normalizeSku($metric->sku);
                if (! isset($wanted[$n])) {
                    continue;
                }
                $price = (float) ($metric->base_price ?? 0);
                if (! isset($metricByNorm[$n]) || ($price > 0 && (float) ($metricByNorm[$n]->base_price ?? 0) <= 0)) {
                    $metricByNorm[$n] = $metric;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('CVR Temu analytics metrics failed: ' . $e->getMessage());
        }

        // Temu 2: the uploaded temu2_pricing sheet wins over the API base price (same as /new-temu2)
        $sheetBaseByNorm = [];
        if ($second && Schema::hasTable('temu2_pricing')) {
            try {
                foreach (Temu2Pricing::query()->get(['sku', 'base_price']) as $sheet) {
                    $n = $normalizeSku($sheet->sku);
                    if (isset($wanted[$n]) && ! isset($sheetBaseByNorm[$n]) && is_numeric($sheet->base_price) && (float) $sheet->base_price > 0) {
                        $sheetBaseByNorm[$n] = (float) $sheet->base_price;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('CVR Temu2 pricing sheet failed: ' . $e->getMessage());
            }
        }

        // L30 units
        $l30ByNorm = array_fill_keys(array_keys($wanted), 0);
        $addQty = function (string $raw, int $qty) use (&$l30ByNorm, $normalizeSku, $noSpaceToNormalized): void {
            $n = $normalizeSku($raw);
            if (isset($l30ByNorm[$n])) {
                $l30ByNorm[$n] += $qty;
            } else {
                $ns = str_replace(' ', '', $n);
                if (isset($noSpaceToNormalized[$ns])) {
                    $l30ByNorm[$noSpaceToNormalized[$ns]] += $qty;
                }
            }
        };
        try {
            [$l30Start, $l30End] = TemuShopifySalesService::channelMasterL30Window();
            if ($second) {
                foreach (TemuShopifySalesService::getTemu2OrdersTableRows($l30Start, $l30End) as $tabRow) {
                    $rawSku = trim((string) ($tabRow['contribution_sku'] ?? ''));
                    if ($rawSku === '' || trim((string) ($tabRow['order_id'] ?? '')) === '' || stripos($rawSku, 'PARENT') !== false) {
                        continue;
                    }
                    if (($tabRow['pm_matched'] ?? true) === false) {
                        continue;
                    }
                    $qty = (int) ($tabRow['quantity_purchased'] ?? 0);
                    if ($qty > 0) {
                        $addQty($rawSku, $qty);
                    }
                }
            } elseif (Schema::hasTable('temu_orders')) {
                $appTz = config('app.timezone');
                $orderRows = \App\Models\TemuOrder::query()
                    ->whereBetween('parent_order_time', [$l30Start->copy()->setTimezone($appTz), $l30End->copy()->setTimezone($appTz)])
                    ->where(function ($q) {
                        $q->whereNull('order_status_text')
                            ->orWhereRaw('UPPER(order_status_text) NOT IN (?, ?)', ['CANCELED', 'CANCELLED']);
                    })
                    ->selectRaw('ext_code, display_sku, SUM(quantity) as units')
                    ->groupBy('ext_code', 'display_sku')
                    ->get();
                foreach ($orderRows as $row) {
                    $raw = trim((string) ($row->ext_code ?? ''));
                    if ($raw === '') {
                        $raw = trim((string) ($row->display_sku ?? ''));
                    }
                    if ($raw !== '') {
                        $addQty($raw, (int) $row->units);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('CVR Temu analytics L30 failed: ' . $e->getMessage());
        }

        // Views: *_view_data clicks by goods id, plus ads clicks by goods id
        $viewClicksByGid = [];
        $viewTable = $second ? 'temu2_view_data' : 'temu_view_data';
        if (Schema::hasTable($viewTable)) {
            try {
                $viewModel = $second ? Temu2ViewData::class : TemuViewData::class;
                foreach ($viewModel::selectRaw('goods_id, SUM(product_clicks) as product_clicks')->groupBy('goods_id')->get() as $r) {
                    $g = TemuGoodsIdHelper::normalizeKey($r->goods_id);
                    if ($g) {
                        // keyBy() on the analytics pages: last row wins
                        $viewClicksByGid[$g] = max(0, (int) $r->product_clicks);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('CVR Temu analytics views failed: ' . $e->getMessage());
            }
        }
        $adsClicksByGid = [];
        try {
            if ($second) {
                if (Schema::hasTable('temu2_campaign_reports')) {
                    $ids = Temu2CampaignReport::latestRowIdsByGoodsId('L30');
                    if ($ids->isNotEmpty()) {
                        $adsRows = Temu2CampaignReport::query()
                            ->whereIn('id', $ids)
                            ->whereRaw("LOWER(TRIM(COALESCE(status, ''))) != 'not created'")
                            ->whereNotNull('goods_id')
                            ->get(['goods_id', 'clicks']);
                    }
                }
            } elseif (Schema::hasTable('temu_ads_api_reports')) {
                $adsRows = \App\Models\TemuAdsApiReport::query()
                    ->liveAds()
                    ->inLatestWindow('L30')
                    ->whereNotNull('goods_id')
                    ->get(['goods_id', 'clicks']);
            }
            foreach (($adsRows ?? []) as $r) {
                $g = TemuGoodsIdHelper::normalizeKey($r->goods_id);
                if ($g) {
                    // keyBy() on the analytics pages: last row wins
                    $adsClicksByGid[$g] = max(0, (int) ($r->clicks ?? 0));
                }
            }
        } catch (\Throwable $e) {
            Log::warning('CVR Temu analytics ads clicks failed: ' . $e->getMessage());
        }

        // Saved S PRC (NTO_SPRICE / NT2_SPRICE)
        $spriceKey = $second ? \App\Services\Support\NewTemutwoSuggestedPriceStore::KEY_SPRICE : \App\Services\Support\NewTemuoneSuggestedPriceStore::KEY_SPRICE;
        $spriceByNorm = [];
        try {
            $viewDataModel = $second ? Temu2DataView::class : TemuDataView::class;
            foreach ($viewDataModel::query()->get(['sku', 'value']) as $row) {
                $n = $normalizeSku($row->sku);
                if (! isset($wanted[$n]) || isset($spriceByNorm[$n])) {
                    continue;
                }
                $val = is_array($row->value) ? $row->value : (json_decode((string) $row->value, true) ?: []);
                $sp = $val[$spriceKey] ?? null;
                if (is_numeric($sp) && (float) $sp > 0) {
                    $spriceByNorm[$n] = round((float) $sp, 2);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('CVR Temu analytics S PRC failed: ' . $e->getMessage());
        }

        $margin = $second ? TemuShopifySalesService::temu2MarginDecimal() : TemuShopifySalesService::temuMarginDecimal();
        $adsPercent = $this->temuChannelAdsPercentForCvr($second);

        $out = [];
        foreach ($list as $pm) {
            $upper = strtoupper(trim((string) $pm->sku));
            $n = $normalizedByPm[$upper];
            $metric = $metricByNorm[$n] ?? null;

            $values = is_array($pm->Values)
                ? $pm->Values
                : (is_string($pm->Values) ? (json_decode($pm->Values, true) ?: []) : []);
            $lp = 0.0;
            foreach ($values as $k => $v) {
                if (strtolower((string) $k) === 'lp' && is_numeric($v)) {
                    $lp = (float) $v;
                    break;
                }
            }
            if ($lp <= 0 && isset($pm->lp) && is_numeric($pm->lp)) {
                $lp = (float) $pm->lp;
            }
            $ship = ProductMasterTemuShip::forPricing($values, $pm);

            $basePrice = $metric ? (float) ($metric->base_price ?? 0) : 0.0;
            if ($second && isset($sheetBaseByNorm[$n])) {
                $basePrice = $sheetBaseByNorm[$n];
            }

            // Temu 1 and Temu 2 share one formula (new-temu2 now matches new-temuone).
            $recovery = TemuShopifySalesService::newTemuoneRecoveryFromBase($basePrice);
            $tPrice = $basePrice > 0 ? round(TemuShopifySalesService::newTemuonePriceFromBase($basePrice), 2) : 0.0;
            $priceBasis = $recovery > 0 ? $recovery / TemuShopifySalesService::S_RECOVERY_RATE : 0.0;
            $gpftDollars = TemuShopifySalesService::computeGroiProfit($recovery, $margin, $lp, $ship);
            $hasCalc = $recovery > 0 && $priceBasis > 0;
            $gpft = ($hasCalc && $priceBasis > 0) ? round(($gpftDollars / $priceBasis) * 100, 2) : 0.0;
            $groi = ($hasCalc && $lp > 0) ? round(($gpftDollars / $lp) * 100, 2) : 0.0;
            $npftDollars = $gpftDollars - ($priceBasis * ($adsPercent / 100));
            $npft = ($hasCalc && $priceBasis > 0) ? round(($npftDollars / $priceBasis) * 100, 2) : 0.0;
            $nroi = ($hasCalc && $lp > 0) ? round(($npftDollars / $lp) * 100, 2) : 0.0;

            $gid = $metric ? TemuGoodsIdHelper::normalizeKey($metric->goods_id ?? null) : null;
            $oClicks = $gid ? ($viewClicksByGid[$gid] ?? 0) : 0;
            $productClicks = ($gid && isset($viewClicksByGid[$gid])) ? $oClicks : max(0, (int) ($metric?->product_clicks_l30 ?? 0));
            $views = $oClicks > 0 ? $oClicks : ($productClicks + ($gid ? ($adsClicksByGid[$gid] ?? 0) : 0));

            $out[$upper] = [
                'listed' => $metric !== null || $basePrice > 0,
                'price' => $tPrice,
                'base_price' => $basePrice > 0 ? round($basePrice, 2) : null,
                'views' => $views,
                'l30' => (int) ($l30ByNorm[$n] ?? 0),
                'gpft' => $gpft,
                'groi' => $groi,
                'ads' => $adsPercent,
                'npft' => $npft,
                'nroi' => $nroi,
                'margin' => $margin,
                'sprice' => $spriceByNorm[$n] ?? null,
                'goods_id' => $metric->goods_id ?? null,
                'sku_id' => $metric->sku_id ?? null,
            ];
        }

        return $out;
    }

    /**
     * Resolve Temu/Temu2 LMP for a SKU from temu_lmp (same source as /temu-decrease).
     *
     * @param  array<string, TemuLmp|object>  $temuLmpByNormalizedSku
     * @return array{price: float|null, link: string|null, count: int, entries: list<array{price: mixed, link: mixed}>}
     */
    private function resolveTemuLmpForSku(
        string $sku,
        array $temuLmpByNormalizedSku,
        ?LmpSkuGroupService $lmpSkuGroupService = null
    ): array {
        $empty = ['price' => null, 'link' => null, 'count' => 0, 'entries' => []];
        $sku = trim($sku);
        if ($sku === '' || $temuLmpByNormalizedSku === []) {
            return $empty;
        }

        $linkedSkus = [$sku];
        if ($lmpSkuGroupService) {
            try {
                $group = $lmpSkuGroupService->groupContaining($sku);
                if (is_array($group) && $group !== []) {
                    $linkedSkus = $group;
                }
            } catch (\Throwable $e) {
                // fall back to the single SKU
            }
        }

        $lmpEntries = [];
        foreach ($linkedSkus as $linkedSku) {
            $row = $temuLmpByNormalizedSku[self::normalizeTemuSkuForCvr((string) $linkedSku)] ?? null;
            if (! $row) {
                continue;
            }
            foreach ($this->extractTemuLmpEntriesFromRow($row) as $e) {
                if (! is_array($e)) {
                    continue;
                }
                // Preserve which temu_lmp row owns this entry (edit/delete write back here)
                $e['source_sku'] = (string) ($row->sku ?? $linkedSku);
                $lmpEntries[] = $e;
            }
        }
        $lmpEntries = $this->dedupeTemuLmpEntriesList($lmpEntries);

        // L1 = lowest non-ignored entry (Price + Delivery; same as /temu-decrease)
        $prices = [];
        $l1Link = null;
        foreach ($lmpEntries as $entry) {
            if (! empty($entry['ignored'])) {
                continue;
            }
            $eff = $this->temuLmpEntryEffectivePriceForCvr($entry);
            if ($eff !== null && $eff > 0) {
                $prices[] = $eff;
            }
        }
        if (count($prices) > 0) {
            $minPrice = min($prices);
            foreach ($lmpEntries as $entry) {
                if (! empty($entry['ignored'])) {
                    continue;
                }
                $eff = $this->temuLmpEntryEffectivePriceForCvr($entry);
                if ($eff !== null && abs($eff - (float) $minPrice) < 0.00001) {
                    $l1Link = $entry['link'] ?? null;
                    break;
                }
            }
        }

        $ownRow = $temuLmpByNormalizedSku[self::normalizeTemuSkuForCvr($sku)] ?? null;
        $price = count($prices) > 0
            ? round(min($prices), 2)
            : ((empty($lmpEntries) && $ownRow && $ownRow->lmp !== null && floatval($ownRow->lmp) > 0) ? round(floatval($ownRow->lmp), 2) : null);
        $link = $l1Link ?? ($ownRow->lmp_link ?? null);

        return [
            'price' => $price,
            'link' => $link ? (string) $link : null,
            'count' => count($lmpEntries),
            'entries' => $lmpEntries,
        ];
    }

    /**
     * Temu LMP competitors for Master Analytics LMP drawer (from temu_lmp /temu-decrease).
     */
    public function getTemuLmpData(Request $request)
    {
        try {
            $sku = trim((string) $request->query('sku', ''));
            if ($sku === '') {
                return response()->json(['success' => false, 'error' => 'SKU required'], 400);
            }

            [$temuLmpByNormalizedSku, $groupService] = $this->loadTemuLmpMapForSkus([$sku]);

            $resolved = $this->resolveTemuLmpForSku($sku, $temuLmpByNormalizedSku, $groupService);
            $competitors = [];
            foreach ($resolved['entries'] as $entry) {
                $price = isset($entry['price']) && $entry['price'] !== '' ? floatval($entry['price']) : 0;
                $deliveryRaw = $entry['delivery'] ?? 0;
                $delivery = (is_numeric($deliveryRaw) && (float) $deliveryRaw > 0) ? (float) $deliveryRaw : 0.0;
                // Default Temu Del $2.99 when Price < $27
                if ($delivery <= 0 && $price > 0 && $price < 27) {
                    $delivery = 2.99;
                }
                $effective = round($price + $delivery, 2);
                if ($price <= 0) {
                    continue;
                }
                // Dense id (temu-1..) must match returned competitors[] index used by frontend delete/edit
                $competitors[] = [
                    'id' => 'temu-' . (count($competitors) + 1),
                    // Keep item Price as base; Del/P+S use delivery separately in the LMP drawer
                    'price' => round($price, 2),
                    'base_price' => round($price, 2),
                    'delivery' => $delivery,
                    'shipping_cost' => $delivery,
                    'total_price' => $effective,
                    'ignored' => ! empty($entry['ignored']),
                    'product_link' => $entry['link'] ?? null,
                    'link' => $entry['link'] ?? null,
                    'source_sku' => $entry['source_sku'] ?? $sku,
                    'product_title' => '',
                    'image' => null,
                ];
            }

            return response()->json([
                'success' => true,
                'sku' => $sku,
                'lmp' => $resolved['price'],
                'competitors' => $competitors,
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching Temu LMP data: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => 'Failed to fetch Temu LMP'], 500);
        }
    }

    /**
     * Toggle LMP competitor ignored flag (same behavior as /temu-decrease ignore for L1).
     * Amazon / eBay / Google: column on *_sku_competitors.
     * Temu / AliExpress: lmp_entries[].ignored.
     */
    public function toggleLmpIgnored(Request $request)
    {
        $marketplace = strtolower(trim((string) $request->input('marketplace', '')));
        $ignored = filter_var($request->input('ignored'), FILTER_VALIDATE_BOOLEAN);
        $id = $request->input('id');
        $sku = trim((string) $request->input('sku', ''));

        if (!in_array($marketplace, ['amazon', 'ebay', 'google', 'bestbuy', 'macy', 'reverb', 'temu', 'aliexpress', 'tiktok', 'newegg', 'shein'], true)) {
            return response()->json(['success' => false, 'error' => 'Invalid marketplace'], 400);
        }

        try {
            if ($marketplace === 'aliexpress') {
                if ($sku === '') {
                    return response()->json(['success' => false, 'error' => 'SKU required'], 400);
                }
                if (! Schema::hasTable('aliexpress_lmp_data_sheet')) {
                    return response()->json(['success' => false, 'error' => 'AliExpress LMP table not available'], 404);
                }
                $idx = preg_match('/^aliexpress-(\d+)$/i', (string) $id, $mm) ? ((int) $mm[1] - 1) : -1;
                if ($idx < 0) {
                    return response()->json(['success' => false, 'error' => 'Invalid AliExpress LMP id'], 400);
                }

                $row = AliexpressLmpDataSheet::where('sku', $sku)->first()
                    ?? AliexpressLmpDataSheet::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first();
                if (! $row) {
                    // Loose match (same normalize idea as AliexpressController)
                    $target = strtoupper(trim(preg_replace('/\s+/', ' ', $sku)));
                    $target = preg_replace('/(\d+)\s*(PCS?|PIECES?)$/i', '$1PC', $target);
                    $row = AliexpressLmpDataSheet::query()
                        ->whereRaw(
                            'UPPER(REPLACE(REPLACE(REPLACE(TRIM(sku), CHAR(10), " "), CHAR(13), " "), CHAR(9), " ")) LIKE ?',
                            ['%'.str_replace(' ', '%', $target).'%']
                        )
                        ->get()
                        ->first(function ($r) use ($target) {
                            $s = strtoupper(trim(preg_replace('/\s+/', ' ', (string) $r->sku)));
                            $s = preg_replace('/(\d+)\s*(PCS?|PIECES?)$/i', '$1PC', $s);

                            return $s === $target;
                        });
                }
                if (! $row) {
                    return response()->json(['success' => false, 'error' => 'AliExpress LMP entry not found'], 404);
                }

                $entries = is_array($row->lmp_entries) ? $row->lmp_entries : [];
                // Same dense list as getAliexpressLmpData (skip price <= 0) so aliexpress-N ids match
                $dense = [];
                $denseMap = []; // dense index => original entries index
                foreach ($entries as $ei => $entry) {
                    if (! is_array($entry)) {
                        continue;
                    }
                    $p = isset($entry['price']) && $entry['price'] !== '' && $entry['price'] !== null
                        ? (float) $entry['price']
                        : 0.0;
                    if ($p <= 0) {
                        continue;
                    }
                    $denseMap[count($dense)] = $ei;
                    $dense[] = $entry;
                }
                if ($idx >= count($dense)) {
                    return response()->json(['success' => false, 'error' => 'AliExpress LMP entry not found'], 404);
                }

                $origIdx = $denseMap[$idx];
                $entries[$origIdx]['ignored'] = $ignored;

                $activeLanded = [];
                $firstLink = null;
                foreach ($entries as $e) {
                    if (! is_array($e) || ! empty($e['ignored'])) {
                        continue;
                    }
                    $p = isset($e['price']) && is_numeric($e['price']) ? (float) $e['price'] : 0;
                    if ($p <= 0) {
                        continue;
                    }
                    $shipRaw = $e['ship'] ?? $e['delivery'] ?? 0;
                    $ship = is_numeric($shipRaw) ? max(0, (float) $shipRaw) : 0;
                    $landed = round($p + $ship, 2);
                    $activeLanded[] = $landed;
                    if ($firstLink === null && ! empty($e['link'])) {
                        $firstLink = $e['link'];
                    }
                }
                $firstPrice = count($activeLanded) > 0 ? min($activeLanded) : null;
                if ($firstPrice !== null && $firstLink === null) {
                    foreach ($entries as $e) {
                        if (! is_array($e) || ! empty($e['ignored'])) {
                            continue;
                        }
                        $p = isset($e['price']) && is_numeric($e['price']) ? (float) $e['price'] : 0;
                        if ($p <= 0) {
                            continue;
                        }
                        $shipRaw = $e['ship'] ?? $e['delivery'] ?? 0;
                        $ship = is_numeric($shipRaw) ? max(0, (float) $shipRaw) : 0;
                        if (abs(round($p + $ship, 2) - (float) $firstPrice) < 0.00001) {
                            $firstLink = $e['link'] ?? null;
                            break;
                        }
                    }
                }

                $row->update([
                    'lmp' => $firstPrice,
                    'lmp_link' => $firstLink,
                    'lmp_entries' => array_values($entries),
                    'lmp_2' => null,
                    'lmp_link_2' => null,
                ]);

                return response()->json(['success' => true, 'ignored' => $ignored, 'message' => $ignored ? 'Ignored for L1' : 'Included in L1']);
            }

            if ($marketplace === 'temu') {
                if ($sku === '') {
                    return response()->json(['success' => false, 'error' => 'SKU required'], 400);
                }
                $idx = preg_match('/^temu-(\d+)$/i', (string) $id, $mm) ? ((int) $mm[1] - 1) : -1;
                if ($idx < 0) {
                    return response()->json(['success' => false, 'error' => 'Invalid Temu LMP id'], 400);
                }

                [$temuLmpByNormalizedSku, $groupService] = $this->loadTemuLmpMapForSkus([$sku]);
                $resolved = $this->resolveTemuLmpForSku($sku, $temuLmpByNormalizedSku, $groupService);
                // Same dense list as getTemuLmpData (skip price <= 0) so temu-N ids match
                $merged = [];
                foreach ($resolved['entries'] as $entry) {
                    if (! is_array($entry)) {
                        continue;
                    }
                    $p = isset($entry['price']) && $entry['price'] !== '' ? floatval($entry['price']) : 0;
                    if ($p <= 0) {
                        continue;
                    }
                    $merged[] = $entry;
                }
                if ($idx >= count($merged)) {
                    return response()->json(['success' => false, 'error' => 'Temu LMP entry not found'], 404);
                }

                $targetEntry = $merged[$idx];
                $sourceSku = trim((string) ($targetEntry['source_sku'] ?? $sku));
                if ($sourceSku === '') {
                    $sourceSku = $sku;
                }
                $sourceKey = self::normalizeTemuSkuForCvr($sourceSku);
                $row = $temuLmpByNormalizedSku[$sourceKey] ?? null;

                // Mutate the owning temu_lmp row only (not the full merged list)
                $ownEntries = $row ? $this->extractTemuLmpEntriesFromRow($row) : [];
                $matched = false;
                $op = isset($targetEntry['price']) && is_numeric($targetEntry['price']) ? (float) $targetEntry['price'] : null;
                $ol = strtoupper(trim((string) ($targetEntry['link'] ?? '')));
                foreach ($ownEntries as $i => $own) {
                    $ep = isset($own['price']) && is_numeric($own['price']) ? (float) $own['price'] : null;
                    $el = strtoupper(trim((string) ($own['link'] ?? '')));
                    if ($op !== null && $ep !== null && abs($ep - $op) < 0.001 && $el === $ol) {
                        $ownEntries[$i]['ignored'] = $ignored;
                        $matched = true;
                        break;
                    }
                }
                if (! $matched) {
                    // Fallback: update by merged index when this SKU owns the whole list
                    if ($sourceKey === self::normalizeTemuSkuForCvr($sku) && $idx < count($ownEntries)) {
                        $ownEntries[$idx]['ignored'] = $ignored;
                        $matched = true;
                    }
                }
                if (! $matched) {
                    return response()->json(['success' => false, 'error' => 'Temu LMP entry not found on source SKU'], 404);
                }

                if (! $row) {
                    if (! Schema::hasTable('temu_lmp')) {
                        return response()->json(['success' => false, 'error' => 'Temu LMP table not available'], 404);
                    }
                    $row = TemuLmp::create([
                        'sku' => $sourceSku,
                        'lmp_entries' => $ownEntries,
                    ]);
                }

                $active = array_values(array_filter($ownEntries, fn ($e) => empty($e['ignored'])));
                $effectivePrices = [];
                foreach ($active as $e) {
                    $eff = $this->temuLmpEntryEffectivePriceForCvr($e);
                    if ($eff !== null) {
                        $effectivePrices[] = $eff;
                    }
                }
                $firstPrice = count($effectivePrices) > 0 ? min($effectivePrices) : null;
                $firstLink = null;
                if ($firstPrice !== null) {
                    foreach ($active as $e) {
                        $eff = $this->temuLmpEntryEffectivePriceForCvr($e);
                        if ($eff !== null && abs($eff - (float) $firstPrice) < 0.00001) {
                            $firstLink = $e['link'] ?? null;
                            break;
                        }
                    }
                }

                $row->update([
                    'lmp' => $firstPrice,
                    'lmp_link' => $firstLink,
                    'lmp_entries' => $ownEntries,
                    'lmp_2' => null,
                    'lmp_link_2' => null,
                ]);

                return response()->json(['success' => true, 'ignored' => $ignored, 'message' => $ignored ? 'Ignored for L1' : 'Included in L1']);
            }

            if ($marketplace === 'shein') {
                if ($sku === '') {
                    return response()->json(['success' => false, 'error' => 'SKU required'], 400);
                }
                $slot = preg_match('/^shein-(\d+)$/i', (string) $id, $mm) ? (int) $mm[1] : (int) $id;
                if ($slot < 1 || $slot > 4) {
                    return response()->json(['success' => false, 'error' => 'Invalid Shein LMP slot'], 400);
                }
                if (! Schema::hasTable('shein_lmp')) {
                    return response()->json(['success' => false, 'error' => 'Shein LMP table not available'], 404);
                }
                if (! Schema::hasColumn('shein_lmp', 'ignored_'.$slot)) {
                    return response()->json(['success' => false, 'error' => 'Ignore column missing — run migrations'], 500);
                }
                $target = strtoupper(trim(preg_replace('/\s+/', ' ', $sku)));
                $row = SheinLmp::whereRaw('UPPER(TRIM(sku)) = ?', [$target])->first()
                    ?? SheinLmp::all()->first(function ($r) use ($target) {
                        $s = strtoupper(trim(preg_replace('/\s+/', ' ', (string) $r->sku)));

                        return $s === $target;
                    });
                if (! $row) {
                    return response()->json(['success' => false, 'error' => 'Shein LMP entry not found'], 404);
                }
                if ($row->{'price_'.$slot} === null) {
                    return response()->json(['success' => false, 'error' => 'Shein LMP slot is empty'], 404);
                }
                $row->{'ignored_'.$slot} = $ignored;
                $row->save();

                return response()->json(['success' => true, 'ignored' => $ignored, 'message' => $ignored ? 'Ignored for L1' : 'Included in L1']);
            }

            $model = match ($marketplace) {
                'amazon' => AmazonSkuCompetitor::class,
                'ebay' => EbaySkuCompetitor::class,
                'google' => GoogleSkuCompetitor::class,
                'bestbuy' => BestbuySkuCompetitor::class,
                'macy' => MacySkuCompetitor::class,
                'reverb' => ReverbSkuCompetitor::class,
                'tiktok' => \App\Models\TiktokSkuCompetitor::class,
                'newegg' => NeweggSkuCompetitor::class,
            };
            $table = (new $model)->getTable();
            if (!Schema::hasColumn($table, 'ignored')) {
                return response()->json(['success' => false, 'error' => 'Ignore column missing — run migrations'], 500);
            }
            if (!$id || !is_numeric($id)) {
                return response()->json(['success' => false, 'error' => 'Valid ID is required'], 400);
            }
            if ($marketplace === 'amazon') {
                if (! AmazonSkuCompetitor::persistIgnored((int) $id, $ignored)) {
                    return response()->json(['success' => false, 'error' => 'LMP entry not found'], 404);
                }

                return response()->json(['success' => true, 'ignored' => $ignored ? 1 : 0, 'message' => $ignored ? 'Ignored for L1' : 'Included in L1']);
            }
            if ($marketplace === 'ebay') {
                if (! EbaySkuCompetitor::persistIgnored((int) $id, $ignored)) {
                    return response()->json(['success' => false, 'error' => 'LMP entry not found'], 404);
                }

                return response()->json(['success' => true, 'ignored' => $ignored ? 1 : 0, 'message' => $ignored ? 'Ignored for L1' : 'Included in L1']);
            }
            if ($marketplace === 'google') {
                if (! GoogleSkuCompetitor::persistIgnored((int) $id, $ignored)) {
                    return response()->json(['success' => false, 'error' => 'LMP entry not found'], 404);
                }

                return response()->json(['success' => true, 'ignored' => $ignored ? 1 : 0, 'message' => $ignored ? 'Ignored for L1' : 'Included in L1']);
            }
            $comp = $model::find((int) $id);
            if (!$comp) {
                return response()->json(['success' => false, 'error' => 'LMP entry not found'], 404);
            }
            $comp->ignored = $ignored;
            $comp->save();

            return response()->json(['success' => true, 'ignored' => $ignored, 'message' => $ignored ? 'Ignored for L1' : 'Included in L1']);
        } catch (\Throwable $e) {
            Log::error('toggleLmpIgnored failed', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'error' => 'Failed to update ignore: ' . $e->getMessage()], 500);
        }
    }

    /**
     * L30 from temu2_daily_data, rolled up to Product Master SKUs (same as Temu 2 decrease / temu2-decrease-data).
     *
     * @param  string[]  $productSkus
     * @return array<string, int> product sku => quantity L30
     */
    private function buildTemu2L30ByProductSkusMap(array $productSkus, bool $tablesOk): array
    {
        $out = array_fill_keys($productSkus, 0);
        if (!$tablesOk) {
            return $out;
        }
        if (!Schema::hasTable('temu2_daily_data')) {
            return $out;
        }
        $l30ByNormalizedPm = [];
        foreach ($productSkus as $s) {
            $l30ByNormalizedPm[self::normalizeTemuSkuForCvr($s)] = 0;
        }
        $noSpaceToNormalized = [];
        foreach (array_keys($l30ByNormalizedPm) as $nk) {
            $ns = str_replace(' ', '', $nk);
            if ($ns !== '') {
                $noSpaceToNormalized[$ns] = $nk;
            }
        }
        try {
            $groups = Temu2DailyData::query()
                ->selectRaw('contribution_sku, SUM(quantity_purchased) as t')
                ->whereNotNull('contribution_sku')
                ->where('contribution_sku', '!=', '')
                ->groupBy('contribution_sku')
                ->get();
        } catch (\Throwable $e) {
            Log::warning('buildTemu2L30ByProductSkusMap: ' . $e->getMessage());
            return $out;
        }
        foreach ($groups as $row) {
            $raw = trim((string) ($row->contribution_sku ?? ''));
            if ($raw === '') {
                continue;
            }
            $n = self::normalizeTemuSkuForCvr($raw);
            $qty = (int) ($row->t ?? 0);
            if (isset($l30ByNormalizedPm[$n])) {
                $l30ByNormalizedPm[$n] += $qty;
            } else {
                $nNoSpace = str_replace(' ', '', $n);
                if (isset($noSpaceToNormalized[$nNoSpace])) {
                    $pk = $noSpaceToNormalized[$nNoSpace];
                    $l30ByNormalizedPm[$pk] += $qty;
                }
            }
        }
        foreach ($productSkus as $s) {
            $k = self::normalizeTemuSkuForCvr($s);
            $out[$s] = (int) ($l30ByNormalizedPm[$k] ?? 0);
        }
        return $out;
    }

    /**
     * @param  \Illuminate\Support\Collection|array  $temu2PricingAll
     * @param  string[]  $productSkus
     * @return array<string, \App\Models\Temu2Pricing|null>
     */
    private function buildTemu2PricingMapForProductSkus($temu2PricingAll, array $productSkus): array
    {
        return $this->buildTemuPricingMapForProductSkus($temu2PricingAll, $productSkus);
    }

    /**
     * Map Temu/Temu2 pricing rows onto ProductMaster SKUs (normalized + no-space), same as /temu-decrease.
     *
     * @param  \Illuminate\Support\Collection|array  $pricingAll
     * @param  string[]  $productSkus
     * @return array<string, mixed|null>
     */
    private function buildTemuPricingMapForProductSkus($pricingAll, array $productSkus): array
    {
        $out = array_fill_keys($productSkus, null);
        $byNorm = [];
        $byNoSpace = [];
        foreach ($pricingAll as $p) {
            $n = self::normalizeTemuSkuForCvr((string) ($p->sku ?? ''));
            if ($n === '') {
                continue;
            }
            if (!isset($byNorm[$n])) {
                $byNorm[$n] = $p;
            }
            $byNoSpace[str_replace(' ', '', $n)] = $p;
        }
        foreach ($productSkus as $s) {
            $ns = self::normalizeTemuSkuForCvr($s);
            if (isset($byNorm[$ns])) {
                $out[$s] = $byNorm[$ns];
            } else {
                $k = str_replace(' ', '', $ns);
                if (isset($byNoSpace[$k])) {
                    $out[$s] = $byNoSpace[$k];
                }
            }
        }
        return $out;
    }

    /**
     * Lookup pre-aggregated Temu product_clicks by goods_id (raw + normalized keys).
     *
     * @param  array<string, int>  $viewByGoodsId
     */
    private function lookupTemuViewsByGoodsId($goodsId, array $viewByGoodsId): ?int
    {
        if ($goodsId === null || $goodsId === '') {
            return null;
        }
        $raw = (string) $goodsId;
        if (array_key_exists($raw, $viewByGoodsId)) {
            return (int) $viewByGoodsId[$raw];
        }
        $nk = TemuGoodsIdHelper::normalizeKey($goodsId);
        if ($nk !== null && $nk !== '' && array_key_exists($nk, $viewByGoodsId)) {
            return (int) $viewByGoodsId[$nk];
        }
        // goods_id present but no view rows → 0 (same as /temu-decrease)
        return 0;
    }

    /**
     * Product clicks for a goods_id — same metric as /temu-decrease Views.
     * Temu 1: SUM(product_clicks) from temu_view_data sheet; fallback Ads API product_clicks_l30.
     * Temu 2: SUM(product_clicks) from temu2_view_data sheet.
     * Returns null when goods_id is missing (N/A), otherwise the click total (may be 0).
     */
    private function resolveTemuProductClicks($goodsId, bool $isTemu2 = false): ?int
    {
        if ($goodsId === null || $goodsId === '') {
            return null;
        }
        if (!$isTemu2) {
            $nk = TemuGoodsIdHelper::normalizeKey($goodsId);
            if (Schema::hasTable('temu_view_data')) {
                $sum = (int) TemuViewData::where('goods_id', $goodsId)->sum('product_clicks');
                if ($sum === 0 && $nk && (string) $goodsId !== $nk) {
                    $sum = (int) TemuViewData::where('goods_id', $nk)->sum('product_clicks');
                }
                // If sheet has any rows for this goods_id, use sheet total (even 0)
                $hasSheet = TemuViewData::where('goods_id', $goodsId)->exists()
                    || ($nk && TemuViewData::where('goods_id', $nk)->exists());
                if ($hasSheet) {
                    return $sum;
                }
            }
            if (!Schema::hasTable('temu_metrics') || !Schema::hasColumn('temu_metrics', 'product_clicks_l30')) {
                return null;
            }
            $max = (int) TemuMetric::where('goods_id', $goodsId)->max('product_clicks_l30');
            if ($max === 0 && $nk && (string) $goodsId !== $nk) {
                $max = (int) TemuMetric::where('goods_id', $nk)->max('product_clicks_l30');
            }
            return $max;
        }
        if (!Schema::hasTable('temu2_view_data')) {
            return null;
        }
        $nk = TemuGoodsIdHelper::normalizeKey($goodsId);
        $sum = (int) Temu2ViewData::where('goods_id', $goodsId)->sum('product_clicks');
        if ($sum === 0 && $nk && (string) $goodsId !== $nk) {
            $sum = (int) Temu2ViewData::where('goods_id', $nk)->sum('product_clicks');
        }
        return $sum;
    }

    /**
     * Normalize Shein SKU the same way as /shein-pricing (SheinController::normalizeSheinSkuExact).
     */
    private function normalizeSheinSkuForCvr(string $sku): string
    {
        $sku = str_replace(["\xC2\xA0", "\xE2\x80\xAF", "\xA0"], ' ', trim($sku));
        $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $sku);

        return strtoupper(preg_replace('/\s+/u', ' ', $clean !== false ? $clean : $sku) ?? '');
    }

    /**
     * Normalize Faire SKU the same way as /faire-pricing (FaireController::normalizeFaireSkuExact).
     */
    private function normalizeFaireSkuForCvr(string $sku): string
    {
        $sku = str_replace(["\xC2\xA0", "\xE2\x80\xAF", "\xA0"], ' ', trim($sku));
        $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $sku);

        return strtoupper(preg_replace('/\s+/u', ' ', $clean !== false ? $clean : $sku) ?? '');
    }

    /**
     * Faire AL30 qty per normalized SKU from faire_order_metrics (same grain as /faire-pricing).
     *
     * @return array<string, int>
     */
    private function fetchFaireL30ByNormalizedSku(): array
    {
        try {
            $out = [];
            FaireController::queryFaireL30SalesBySku()
                ->each(function ($row) use (&$out) {
                    $key = $this->normalizeFaireSkuForCvr((string) ($row->sku ?? ''));
                    if ($key === '') {
                        return;
                    }
                    $out[$key] = ($out[$key] ?? 0) + (int) round((float) ($row->al30 ?? 0));
                });

            return $out;
        } catch (\Throwable $e) {
            Log::warning('CVR Master fetchFaireL30ByNormalizedSku: ' . $e->getMessage());

            return [];
        }
    }

    /** Faire AL30 for one SKU (normalized), same source as /faire-pricing. */
    private function fetchFaireL30QtyForSku(string $sku): int
    {
        $norm = $this->normalizeFaireSkuForCvr($sku);
        if ($norm === '') {
            return 0;
        }

        return (int) (($this->fetchFaireL30ByNormalizedSku())[$norm] ?? 0);
    }

    /**
     * Shein AL30 qty per normalized seller_sku from shein_daily_data.
     * Same status exclusions as /shein-pricing.
     *
     * @return array<string, int>
     */
    private function fetchSheinL30ByNormalizedSku(): array
    {
        if (!Schema::hasTable('shein_daily_data')) {
            return [];
        }

        try {
            $excludedStatuses = ['refund', 'return', 'cancel', 'closed', 'exchange'];
            $out = [];
            \App\Models\SheinDailyData::query()
                ->whereNotNull('seller_sku')->where('seller_sku', '!=', '')
                ->where(function ($q) use ($excludedStatuses) {
                    foreach ($excludedStatuses as $s) {
                        $q->whereRaw('LOWER(COALESCE(order_status, "")) NOT LIKE ?', ["%{$s}%"]);
                    }
                })
                ->get(['seller_sku', 'quantity'])
                ->each(function ($row) use (&$out) {
                    $key = $this->normalizeSheinSkuForCvr((string) ($row->seller_sku ?? ''));
                    if ($key === '') {
                        return;
                    }
                    $qty = max(1, (int) ($row->quantity ?? 0));
                    $out[$key] = ($out[$key] ?? 0) + $qty;
                });

            return $out;
        } catch (\Throwable $e) {
            Log::warning('CVR Master fetchSheinL30ByNormalizedSku: ' . $e->getMessage());

            return [];
        }
    }

    /** Shein AL30 for one SKU (normalized), same source as /shein-pricing. */
    private function fetchSheinL30QtyForSku(string $sku): int
    {
        $norm = $this->normalizeSheinSkuForCvr($sku);
        if ($norm === '') {
            return 0;
        }

        return (int) (($this->fetchSheinL30ByNormalizedSku())[$norm] ?? 0);
    }

    /**
     * L30 qty + sales $ per normalized SKU from topdawg_order_metrics.
     * Same window / status exclusions as /topdawg-pricing (America/Los_Angeles, last 30 days).
     *
     * @return array<string, array{qty: int, sales: float}>
     */
    private function fetchTopDawgL30OrderAggregatesBySku(): array
    {
        if (!Schema::hasTable('topdawg_order_metrics')) {
            return [];
        }

        try {
            $today = Carbon::now('America/Los_Angeles')->startOfDay();
            $l30Start = $today->copy()->subDays(30)->toDateString();
            $l30End = $today->toDateString();
            $excluded = ['returned', 'refunded', 'cancelled', 'declined', 'failed'];

            $rows = TopDawgOrderMetric::query()
                ->whereBetween('order_date', [$l30Start, $l30End])
                ->whereNotIn('status', $excluded)
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->get(['sku', 'quantity', 'amount']);

            $out = [];
            foreach ($rows as $row) {
                $key = ShopifySku::normalizeSkuForShopifyLookup((string) ($row->sku ?? ''));
                if ($key === '') {
                    continue;
                }
                $qty = (int) ($row->quantity ?? 1);
                $qty = $qty >= 1 ? $qty : 1;
                $amount = (float) ($row->amount ?? 0);

                if (!isset($out[$key])) {
                    $out[$key] = ['qty' => 0, 'sales' => 0.0];
                }
                $out[$key]['qty'] += $qty;
                $out[$key]['sales'] += $amount;
            }

            return $out;
        } catch (\Throwable $e) {
            Log::warning('CVR Master fetchTopDawgL30OrderAggregatesBySku: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * TopDawg L30 qty for one SKU (normalized), same source as /topdawg-pricing.
     */
    private function fetchTopDawgL30QtyForSku(string $sku): int
    {
        $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
        if ($norm === '') {
            return 0;
        }
        $agg = $this->fetchTopDawgL30OrderAggregatesBySku();

        return (int) ($agg[$norm]['qty'] ?? 0);
    }

    /**
     * Display the Sold Master view
     * 
     * @param Request $request
     * @return \Illuminate\View\View
     */
    public function soldMasterView(Request $request)
    {
        $mode = $request->query("mode");
        $demo = $request->query("demo");

        return view("market-places.sold_master_view", [
            "mode" => $mode,
            "demo" => $demo,
        ]);
    }

    /**
     * @return array<string, string> pull_key => label
     */
    private function pefChannelRegistry(): array
    {
        return [
            'amazon' => 'Amazon',
            'ebay' => 'eBay 1',
            'ebay2' => 'eBay 2',
            'ebay3' => 'eBay 3',
            'temu' => 'Temu',
            'temu2' => 'Temu 2',
            'doba' => 'Doba',
            'tiktok' => 'TikTok 1',
            'tiktok2' => 'TikTok 2',
            'bestbuy' => 'Best Buy',
            'macy' => "Macy's",
            'reverb' => 'Reverb',
            'topdawg' => 'TopDawg',
            'sb2c' => 'Shopify B2C',
            'sb2b' => 'Shopify B2B',
            'ppower' => 'Purchasing Power',
            'shein' => 'Shein',
            'faire' => 'Faire',
            'aliexpress' => 'AliExpress',
            'depop' => 'Depop',
            'doba_prepaid' => 'Doba Pre-Paid',
            'vinted' => 'Vinted',
            'instagram' => 'Instagram Shop',
            'wayfair' => 'Wayfair',
            'temu3' => 'Temu 3',
            'alibaba' => 'Alibaba',
            'mercari_wship' => 'Mercari w Ship',
            'mercari_woship' => 'Mercari w/o Ship',
            'fbmarketplace' => 'FB Marketplace',
            'pls' => 'PLS',
            'newegg' => 'Newegg',
            'walmart' => 'Walmart',
        ];
    }

    /**
     * @return array<int, string>
     */
    private function pefWantedChannelKeys(Request $request): array
    {
        $all = array_keys($this->pefChannelRegistry());
        $raw = trim((string) $request->query('channel', ''));
        if ($raw === '') {
            return $all;
        }
        $wanted = array_values(array_filter(array_map(
            static fn ($k) => strtolower(trim((string) $k)),
            explode(',', $raw)
        )));
        $wanted = array_values(array_intersect($wanted, $all));

        return $wanted !== [] ? $wanted : $all;
    }

    private function spawnPricingErrorsFixPushWorker(): bool
    {
        try {
            if ($this->pefPushRunnerLockHeld()) {
                return true; // already running
            }
            $php = PHP_BINARY ?: 'php';
            if (stripos($php, 'fpm') !== false || stripos($php, 'cgi') !== false) {
                $cli = trim((string) shell_exec('command -v php 2>/dev/null'));
                if ($cli !== '') {
                    $php = $cli;
                }
            }
            $artisan = base_path('artisan');
            $log = storage_path('logs/pricing-errors-fix-push.log');
            if (stripos(PHP_OS_FAMILY, 'Windows') === 0) {
                pclose(popen('start /B '.escapeshellarg($php).' '.escapeshellarg($artisan).' pricing-errors:push-run --sync', 'r'));

                return true;
            }

            $cmd = 'nohup '.escapeshellarg($php).' '.escapeshellarg($artisan)
                .' pricing-errors:push-run --sync >> '.escapeshellarg($log).' 2>&1 &';
            exec($cmd);

            return true;
        } catch (\Throwable $e) {
            Log::warning('PEF push spawn failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /** True when another PEF push runner process already holds runner.lock. */
    private function pefPushRunnerLockHeld(): bool
    {
        $lockPath = storage_path('app/pricing-errors-fix-push/runner.lock');
        if (! is_file($lockPath)) {
            return false;
        }
        $handle = @fopen($lockPath, 'c+');
        if (! $handle) {
            return false;
        }
        $held = ! flock($handle, LOCK_EX | LOCK_NB);
        if (! $held) {
            flock($handle, LOCK_UN);
        }
        fclose($handle);

        return $held;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function pefPushLooksStuck(array $state): bool
    {
        if ((int) ($state['current_index'] ?? 0) > 0) {
            return false;
        }
        if (($state['current_sku'] ?? null) !== null) {
            return false;
        }
        $updatedAt = $state['worker_spawned_at'] ?? $state['updated_at'] ?? $state['started_at'] ?? null;
        if (! is_string($updatedAt) || $updatedAt === '') {
            return true;
        }
        try {
            return abs(now()->diffInSeconds(Carbon::parse($updatedAt))) >= 45;
        } catch (\Throwable) {
            return true;
        }
    }

    private function pefReleaseUniqueJobLock(string $jobClass, string $uniqueId): void
    {
        try {
            Cache::lock('laravel_unique_job:'.$jobClass.':'.$uniqueId)->forceRelease();
        } catch (\Throwable) {
            // best-effort
        }
    }
}
