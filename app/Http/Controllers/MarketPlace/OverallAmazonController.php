<?php

namespace App\Http\Controllers\MarketPlace;

use App\Models\ShopifySku;
use Illuminate\Http\Request;
use App\Models\ProductMaster;
use App\Models\ProductStockMapping;
use App\Models\AmazonDataView;
use App\Models\AmazonBidCap;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use App\Services\AmazonSpApiService;
use App\Services\ShippingSlabRateService;
use App\Jobs\RunAmazonPushPrcJob;
use App\Services\Support\AmazonPushPrcJobStore;
use App\Models\MarketplacePercentage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\MarketPlace\CvrMasterController;
use App\Http\Controllers\Sales\AmazonSalesController;
use App\Jobs\UpdateAmazonSPriceJob;
use App\Models\AmazonDatasheet;
use App\Models\AmazonOrder;
use App\Models\AmazonProductReview;
use App\Models\AmazonSkuDailyData;
use App\Models\ChannelMaster;
use App\Models\ChannelTabulatorColumnSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Services\AmazonDataService;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use App\Models\AmazonFbmManual;
use App\Models\AmazonListingStatus;
use App\Models\AmazonChannelSummary;
use App\Models\AmazonDailyBadgeStat;
use App\Models\AmazonSeoAuditHistory;
use Illuminate\Support\Facades\Schema;
use App\Models\AmazonSkuCompetitor;
use App\Models\AmazonCompetitorAsin;
use App\Services\AmazonCvrCpnAutoPushService;
use App\Services\AmazonDilPrmtAutoPushService;
use App\Services\AmazonLivePriceFetcher;
use App\Services\AmazonSerpRawLookup;
use App\Services\AmazonPushedPricePullService;
use App\Services\LmpSkuGroupService;
use App\Support\AmazonDilGroiRule;

class OverallAmazonController extends Controller
{
    protected $apiController;
    protected $amazonDataService;

    public function __construct(
        ApiController $apiController,
        AmazonDataService $amazonDataService,
        private LmpSkuGroupService $lmpSkuGroupService
    ) {
        $this->apiController = $apiController;
        $this->amazonDataService = $amazonDataService;
    }

    public function updatePrice(Request $request)
    {
        $sku = $request["sku"];
        $price = $request["price"];

        $price = app(AmazonSpApiService::class)->updateAmazonPriceUS($sku, $price);

        return response()->json(['status' => 200, 'data' => $price]);
    }

    public function overallAmazon(Request $request)
    {
        $mode = $request->query('mode');
        $demo = $request->query('demo');

        $marketplaceData = MarketplacePercentage::where('marketplace', 'Amazon')->first();

        $percentage = $marketplaceData ? $marketplaceData->percentage : 100;
        $adUpdates = $marketplaceData ? $marketplaceData->ad_updates : 0;

        return view('market-places.overallAmazon', [
            'mode' => $mode,
            'demo' => $demo,
            'amazonPercentage' => $percentage,
            'amazonAdUpdates' => $adUpdates
        ]);
    }

    public function amazonPricingCVR(Request $request)
    {
        $mode = $request->query('mode');
        $demo = $request->query('demo');

        // Get fresh data from database instead of cache for immediate updates
        $marketplaceData = MarketplacePercentage::where('marketplace', 'Amazon')->first();

        $percentage = $marketplaceData ? $marketplaceData->percentage : 100;
        $adUpdates = $marketplaceData ? $marketplaceData->ad_updates : 0;


        return view('market-places.amazon_pricing_cvr', [
            'mode' => $mode,
            'demo' => $demo,
            'amazonPercentage' => $percentage,
            'amazonAdUpdates' => $adUpdates
        ]);
    }


    public function updateFbaStatus(Request $request)
    {
        $sku = $request->input('shopify_id');
        $fbaStatus = $request->input('fba');

        if (!$sku || !is_numeric($fbaStatus)) {
            return response()->json(['error' => 'SKU and FBA status are required.'], 400);
        }
        $amazonData = DB::table('amazon_data_view')
            ->where('sku', $sku)
            ->first();

        if (!$amazonData) {
            return response()->json(['error' => 'SKU not found.'], 404);
        }
        DB::table('amazon_data_view')
            ->where('sku', $sku)
            ->update(['fba' => $fbaStatus]);
        $updatedData = DB::table('amazon_data_view')
            ->where('sku', $sku)
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'FBA status updated successfully.',
            'data' => $updatedData
        ]);
    }


    public function getViewAmazonData(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        // Channel Ads% (same as /all-marketplace-master Amazon row) — used for
        // PFT% = GPFT% − Ads% and SPFT = SGPFT − Ads% on every row.
        $amazonAdsPercent = (float) (\App\Models\ChannelMasterCalculatedData::where('channel', 'Amazon')
            ->value('ads_percentage')
            ?? \App\Models\ChannelMasterCalculatedData::where('channel', 'like', 'Amazon%')
                ->value('ads_percentage')
            ?? 0);

        $productMasters = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        // LMP-only tab (?lmp_sku=): build that one SKU's row instead of the whole catalog.
        $lmpOnlySku = (string) $request->input('lmp_sku', '');
        if ($lmpOnlySku !== '') {
            $skuKey = static fn ($s) => strtoupper(trim(preg_replace('/\s+/u', ' ', str_replace("\xC2\xA0", ' ', (string) $s))));
            $wanted = $skuKey($lmpOnlySku);
            $productMasters = $productMasters->filter(fn ($pm) => $skuKey($pm->sku) === $wanted)->values();
        }

        $skus = $productMasters->pluck('sku')->filter()->unique()->values()->all();
        $shopifyData = ShopifySku::mapByProductSkus($skus);

        $this->lmpSkuGroupService->prepareForSkus($skus);

        // Build SKU variants for amazon_datsheets lookup: as-is, nbsp→space, and space-removed (so "PS 01 WH" and "PS01WH" both match)
        $cleanedSkus = array_map(function ($s) {
            return str_replace("\xC2\xA0", ' ', trim($s));
        }, $skus);
        $noSpaceSkus = array_values(array_unique(array_filter(array_map(function ($s) {
            return str_replace(' ', '', strtoupper(str_replace("\xC2\xA0", ' ', trim($s))));
        }, $skus))));
        $allSkusForLookup = array_values(array_unique(array_filter(array_merge($skus, $cleanedSkus, $noSpaceSkus))));

        // Group datasheet rows by the shared Amazon normalization (spaces removed +
        // PCS/PC piece-count fold) so product "SP 12120 8OHM GTR" matches "SP12120 8OHM GTR"
        // and "MS 080 WH 2 PCS" matches the datasheet's "MS 080 WH 2PC". Only ~1k rows.
        // Collisions (e.g. "SS ECO 2PK ORG WoB" vs "SSECO2PKORGWoB") are resolved per PM SKU.
        $amazonDatasheetsBySku = AmazonDatasheet::groupedByNormalizedSku();
        $amazonSitePriceBySku = $this->amazonSitePriceBySku();

        // A L30 = real Amazon order units in the same Pacific L30 window as /amazon/daily-sales.
        $amazonL30UnitsBySku = [];
        $amazonL7UnitsBySku = [];
        $amazonPushedMissingByCompact = [];
        try {
            [$dailySalesStart, $dailySalesEnd] = AmazonOrder::dailySalesL30Window(AmazonSalesController::DAILY_SALES_WINDOW_DAYS);
            $amazonL30UnitsBySku = AmazonOrder::unitsSoldBySkuForWindow($dailySalesStart, $dailySalesEnd);
            // A L7 = same real-order source, last 7 Pacific days ending yesterday (feeds AL7 Sold / PAL30).
            [$l7Start, $l7End] = AmazonOrder::dailySalesL30Window(7);
            $amazonL7UnitsBySku = AmazonOrder::unitsSoldBySkuForWindow($l7Start, $l7End);
            $amazonPushedMissingByCompact = AmazonOrder::unitsPushedMissingFromShopifyRaw($dailySalesStart, $dailySalesEnd);
        } catch (\Throwable $e) {
            Log::warning('Amazon tabulator: failed loading daily-sales L30 units', [
                'error' => $e->getMessage(),
            ]);
        }

        // Per-SKU L30 ad spend from the campaign reports (SP KW + SP PT + SB HL).
        $amazonSkuAdSpendL30 = $this->amazonSkuAdSpendL30Map();

        // Amazon Ads/SP cron ratings → amazon_product_reviews (Reviews column on tabulator)
        $amzReviewsBySku = [];
        try {
            $reviewRows = AmazonProductReview::query()
                ->where(function ($q) {
                    $q->where('channel', 'Amazon')->orWhereNull('channel')->orWhere('channel', '');
                })
                ->whereNotNull('sku')
                ->get(['sku', 'product_rating', 'review_count', 'asin', 'source', 'fetched_at']);
            foreach ($reviewRows as $rr) {
                $k = strtoupper(trim(str_replace("\xC2\xA0", ' ', (string) $rr->sku)));
                if ($k === '') {
                    continue;
                }
                $amzReviewsBySku[$k] = $rr;
                $compact = AmazonDatasheet::normalizeSkuForLookup($k);
                if ($compact !== '') {
                    $amzReviewsBySku['_c:'.$compact][] = $rr;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Amazon tabulator: failed loading amazon_product_reviews', [
                'error' => $e->getMessage(),
            ]);
        }

        // Previous recorded CVR day (amazon_sku_daily_data) — arrow trend vs last snapshot before today PT.
        $cvrPrevBySku = [];
        $cvrPrevDate = null;
        try {
            $todayPt = Carbon::now('America/Los_Angeles')->toDateString();
            $prevRaw = AmazonSkuDailyData::where('record_date', '<', $todayPt)->max('record_date');
            if ($prevRaw) {
                $cvrPrevDate = Carbon::parse($prevRaw)->toDateString();
                AmazonSkuDailyData::where('record_date', $cvrPrevDate)
                    ->orderBy('id')
                    ->chunkById(2000, function ($chunk) use (&$cvrPrevBySku) {
                        foreach ($chunk as $hist) {
                            $daily = is_array($hist->daily_data)
                                ? $hist->daily_data
                                : (json_decode($hist->daily_data ?? '{}', true) ?: []);
                            $views = (int) ($daily['views'] ?? 0);
                            $aL30 = (int) ($daily['a_l30'] ?? 0);
                            $cvr = $views > 0
                                ? round(($aL30 / $views) * 100, 2)
                                : round((float) ($daily['cvr_percent'] ?? 0), 2);
                            $skuKey = strtoupper(trim(str_replace("\xC2\xA0", ' ', (string) ($hist->sku ?? ''))));
                            if ($skuKey === '') {
                                continue;
                            }
                            $cvrPrevBySku[$skuKey] = [
                                'cvr' => $cvr,
                                'views' => $views,
                                'a_l30' => $aL30,
                            ];
                            $compact = AmazonDatasheet::normalizeSkuForLookup($skuKey);
                            if ($compact !== '' && $compact !== $skuKey) {
                                $cvrPrevBySku[$compact] = $cvrPrevBySku[$skuKey];
                            }
                        }
                    });
            }
        } catch (\Throwable $e) {
            Log::warning('Amazon tabulator: failed loading previous-day CVR snapshots', [
                'error' => $e->getMessage(),
            ]);
        }

        // Previous Shopify INV (last snapshot before today PT) so the INV history dot
        // can show yellow / red / green vs the current count.
        $invPrevBySku = $this->amazonPreviousShopifyInvBySku();

        // Get Amazon inventory from product_stock_mappings table
        $stockMappings = ProductStockMapping::whereIn('sku', $skus)
            ->get()
            ->keyBy('sku');

        $ratings = AmazonFbmManual::whereIn('sku', $skus)->pluck('data', 'sku')->toArray();

        // Load NR values from AmazonListingStatus model instead of AmazonDataView
        $nrListingStatuses = AmazonListingStatus::whereIn('sku', $skus)->get()->keyBy('sku');
        
        // Load AmazonDataView by exact SKU, then by normalized SKU (trim + collapse spaces) so NRL/NRA show when stored under a variant SKU
        $nrValues = AmazonDataView::whereIn('sku', $skus)->pluck('value', 'sku')->all();
        $normalizeSku = function ($s) {
            if ($s === null || $s === '') return '';
            $s = preg_replace('/\s+/', ' ', trim((string) $s));
            $s = preg_replace('/\s+2\s+PCS\b/i', ' 2PCS', $s);
            return $s;
        };
        $normalizedSkusSet = array_flip(array_unique(array_filter(array_map($normalizeSku, $skus))));
        foreach (AmazonDataView::select('sku', 'value')->get() as $r) {
            $n = $normalizeSku($r->sku);
            if ($n !== '' && isset($normalizedSkusSet[$n])) {
                if (!isset($nrValues[$r->sku])) {
                    $nrValues[$r->sku] = $r->value;
                }
                $nrValues[$n] = $r->value;
            }
        }
        // Case-insensitive copy: Product Master "GS EL POWER" vs data view "GS EL Power". MySQL matches them (whereIn above),
        // but PHP array keys are case-sensitive, so the row lost its STANDARD_PRICE / SPRICE / push status and the page
        // priced it differently from the Amazon cron (which matches on UPPER(sku)).
        $nrValuesCi = [];
        foreach ($nrValues as $k => $v) {
            $nrValuesCi[strtoupper((string) $k)] ??= $v;
        }

        // Load Bid Caps from dedicated table
        $bidCaps = AmazonBidCap::whereIn('sku', $skus)
            ->with('user')
            ->get()
            ->keyBy('sku');

        // Fetch LMP data from amazon_sku_competitors table
        $lmpLowestLookup = collect();
        $lmpDetailsLookup = collect();
        $lmpIgnoredIds = [];
        try {
            $lmpLookups = AmazonSkuCompetitor::buildGroupedLookup('amazon');
            $lmpDetailsLookup = $lmpLookups['details'];
            $lmpLowestLookup = $lmpLookups['lowest'];
        } catch (\Exception $e) {
            Log::warning('Could not fetch LMP data from amazon_sku_competitors: ' . $e->getMessage());
        }

        $marketplaceData = MarketplacePercentage::where('marketplace', 'Amazon')->first();

        $percentage = $marketplaceData ? ($marketplaceData->percentage / 100) : 1;
        $adUpdates = $marketplaceData ? $marketplaceData->ad_updates : 0;

        $parentSkuCounts = $productMasters
            ->filter(fn($pm) => $pm->parent && !str_starts_with(strtoupper($pm->sku), 'PARENT'))
            ->groupBy('parent')
            ->map->count();

        $agePushBySku = [];
        $ageLastSaleBySku = [];
        try {
            $ageSources = app(\App\Http\Controllers\ProductMaster\InvDaysController::class)->ageDaySources();
            $agePushBySku = $ageSources['push'] ?? [];
            $ageLastSaleBySku = $ageSources['last_sale'] ?? [];
        } catch (\Throwable $e) {
            Log::warning('Amazon tabulator: age days lookup failed', ['error' => $e->getMessage()]);
        }

        $result = [];
        $shipSlabs = app(ShippingSlabRateService::class);

        foreach ($productMasters as $pm) {
            $sku = strtoupper($pm->sku);
            $skuClean = strtoupper(str_replace("\xC2\xA0", ' ', trim($pm->sku)));
            $skuLookupKey = str_replace(' ', '', $skuClean);

            if (str_starts_with($sku, 'PARENT ')) {
                continue;
            }

            // Normalize parent: trim, collapse multiple spaces, so "10  FR" and "10 FR" group together and get one parent summary row
            $parent = preg_replace('/\s+/', ' ', trim((string) ($pm->parent ?? '')));
            // Amazon datasheet match uses the shared normalization (spaces removed + PCS/PC fold).
            // When multiple sheet rows share that key, prefer the exact Product Master MSKU.
            $amazonSheetKey = AmazonDatasheet::normalizeSkuForLookup($pm->sku);
            $amazonSheet = AmazonDatasheet::pickBestForProductSku(
                (string) $pm->sku,
                $amazonDatasheetsBySku->get($amazonSheetKey)
                    ?? $amazonDatasheetsBySku->get($skuLookupKey)
                    ?? $amazonDatasheetsBySku->get($skuClean)
                    ?? $amazonDatasheetsBySku->get($sku)
            );
            $shopify = $shopifyData[$pm->sku] ?? null;

            $row = [];

            // Reviews column: amazon:collect-reviews → amazon_product_reviews (avg rating + count)
            // Prefer the exact Product Master SKU so "WF 672 1 PC" does not
            // inherit a compact-key collision from "WF 672 1PC".
            $amzRev = $amzReviewsBySku[$sku]
                ?? $amzReviewsBySku[$skuClean]
                ?? $this->pickAmazonReviewForSku(
                    (string) $pm->sku,
                    $amzReviewsBySku['_c:'.$amazonSheetKey] ?? $amzReviewsBySku['_c:'.$skuLookupKey] ?? []
                );
            $row['amz_avg_rating'] = $amzRev && $amzRev->product_rating !== null
                ? (float) $amzRev->product_rating
                : null;
            $row['amz_review_count'] = $amzRev ? (int) ($amzRev->review_count ?? 0) : null;
            $row['amz_reviews_source'] = $amzRev->source ?? null;

            $row['Parent'] = $parent;
            $row['parent'] = $parent; // lowercase for any consumers expecting it
            $row['(Child) sku'] = $pm->sku;

            $sitePrice = null;
            if ($amazonSheet) {
                $row['asin'] = $amazonSheet->asin ?? null;
                $row['A_L15'] = $amazonSheet->units_ordered_l15 ?? 0;
                $row['A_L7'] = $amazonSheet->units_ordered_l7 ?? 0;
                $row['Sess30'] = $amazonSheet->sessions_l30 ?? 0;
                // NULL = the sessions sync never stored a value (not "0 sessions"); lets the
                // table show "—" instead of a misleading 0% CVR.
                $row['Sess30_missing'] = $amazonSheet->sessions_l30 === null;
                $row['Sess7'] = $amazonSheet->sessions_l7 ?? 0;
                $row['price'] = $amazonSheet->price;
                $row['price_lmpa'] = $amazonSheet->price_lmpa;
                $sitePrice = $amazonSitePriceBySku[$sku]
                    ?? $amazonSitePriceBySku[$skuClean]
                    ?? $amazonSitePriceBySku[$skuLookupKey]
                    ?? $amazonSitePriceBySku[$amazonSheetKey]
                    ?? null;
                if ($sitePrice !== null) {
                    $row['price'] = $sitePrice['price'];
                }
                $row['sessions_l60'] = $amazonSheet->sessions_l60 ?? 0;
                $row['units_ordered_l60'] = $amazonSheet->units_ordered_l60 ?? 0;
            } else {
                $row['asin'] = null;
                $row['A_L15'] = 0;
                $row['A_L7'] = 0;
                $row['Sess30'] = 0;
                $row['Sess7'] = 0;
                $row['price'] = 0;
                $row['price_lmpa'] = 0;
                $row['sessions_l60'] = 0;
                $row['units_ordered_l60'] = 0;
            }

            // A L30 from real Amazon orders — same source / window as /amazon/daily-sales.
            $row['A_L30'] = AmazonOrder::unitsSoldForProductSku(
                (string) $pm->sku,
                $amazonL30UnitsBySku,
                $amazonSheet->sku ?? null
            );
            $row['A_L7_sold'] = AmazonOrder::unitsSoldForProductSku(
                (string) $pm->sku,
                $amazonL7UnitsBySku,
                $amazonSheet->sku ?? null
            );

            // Previous recorded-day CVR for arrow trend (vs last amazon_sku_daily_data snapshot).
            $prevHit = $cvrPrevBySku[$sku]
                ?? $cvrPrevBySku[$skuClean]
                ?? $cvrPrevBySku[$amazonSheetKey]
                ?? $cvrPrevBySku[$skuLookupKey]
                ?? null;
            $row['cvr_prev'] = $prevHit !== null ? (float) $prevHit['cvr'] : null;
            $row['cvr_prev_views'] = $prevHit !== null ? (int) $prevHit['views'] : null;
            $row['cvr_prev_a_l30'] = $prevHit !== null ? (int) $prevHit['a_l30'] : null;
            $row['cvr_prev_date'] = $cvrPrevDate;

            $row['INV'] = ($shopify && $shopify->inv !== null) ? (float) $shopify->inv : 0;
            $invPrevKey = ShopifySku::normalizeSkuForShopifyLookup((string) ($shopify->sku ?? $pm->sku));
            $row['INV_PREV'] = ($invPrevKey !== '' && array_key_exists($invPrevKey, $invPrevBySku))
                ? (int) $invPrevBySku[$invPrevKey]
                : null;
            $row['age_days'] = app(\App\Http\Controllers\ProductMaster\InvDaysController::class)->ageDays(
                (string) $pm->sku,
                (float) $row['INV'],
                $agePushBySku,
                $ageLastSaleBySku
            );
            
            // Get Amazon inventory from stock mappings (null-safe, handle string values)
            $stockMapping = $stockMappings->get($pm->sku);
            $inventoryAmazon = $stockMapping ? ($stockMapping->inventory_amazon ?? 0) : 0;
            
            // Convert to numeric if possible, otherwise 0 (handle "Not Listed", "NRL", etc.)
            if (is_numeric($inventoryAmazon)) {
                $row['INV_AMZ'] = (int)$inventoryAmazon;
            } else {
                $row['INV_AMZ'] = 0; // Set to 0 for non-numeric values
            }
            
            // Check if SKU exists in amazon_datsheets (indicates it's listed on Amazon)
            // If it doesn't exist, mark as missing
            $row['is_missing_amazon'] = $amazonSheet ? false : true;
            
            // Same Shopify row as INV and the image. Not A_L30, shopify_l30, or a daily snapshot.
            // Shopify lines stored under the Amazon seller SKU still belong on this row:
            // A L30 already counts them, and those orders were pushed into Shopify.
            $row['ov_l30'] = ($shopify && $shopify->quantity !== null) ? (float) $shopify->quantity : 0;
            $sheetSku = isset($amazonSheet) ? ($amazonSheet->sku ?? null) : null;
            $productCompact = ShopifySku::compactSkuForLookup((string) $pm->sku);
            $sheetCompact = ShopifySku::compactSkuForLookup($sheetSku !== null ? (string) $sheetSku : '');
            if ($sheetCompact !== '' && $sheetCompact !== $productCompact) {
                $row['ov_l30'] += ShopifySku::ovL30SoldForSku((string) $sheetSku);
            }
            // Pushed to Shopify, but the order line never landed in shopify_raw_orders
            // (blank SKU), so the cached OV L30 stayed 0. A L30 already counts it.
            $row['ov_l30'] += (int) ($amazonPushedMissingByCompact[$productCompact] ?? 0);
            if ($sheetCompact !== '' && $sheetCompact !== $productCompact) {
                $row['ov_l30'] += (int) ($amazonPushedMissingByCompact[$sheetCompact] ?? 0);
            }
            $row['L30'] = $row['ov_l30'];
            $row['fba'] = $pm->fba;


            // LP & ship cost
            $values = is_array($pm->Values) ? $pm->Values : (is_string($pm->Values) ? json_decode($pm->Values, true) : []);
            $lp = 0;
            foreach ($values as $k => $v) {
                if (strtolower($k) === 'lp') {
                    $lp = floatval($v);
                    break;
                }
            }
            if ($lp === 0 && isset($pm->lp)) {
                $lp = floatval($pm->lp);
            }
            // CP Master / Shipping Master already stores calculated combo ship in Values.ship
            $ship = isset($values['ship']) ? floatval($values['ship']) : (isset($pm->ship) ? floatval($pm->ship) : 0);
            $labelQty = $this->extractLabelQtyFromValues($values);
            $ownShip = $ship;

            // Resolve the observed offer before computing margins so the metrics
            // and the Price cell use the same amount.
            $nrRaw = $nrValues[$pm->sku] ?? $nrValues[$normalizeSku($pm->sku)]
                ?? $nrValuesCi[strtoupper((string) $pm->sku)] ?? $nrValuesCi[strtoupper($normalizeSku($pm->sku))] ?? null;
            $raw = is_array($nrRaw) ? $nrRaw : (is_string($nrRaw) ? json_decode($nrRaw, true) : null);
            $price = AmazonPushedPricePullService::tabulatorPrice(
                (float) $row['price'], $sitePrice['fetched_at'] ?? null, is_array($raw) ? $raw : []
            );
            $row['price'] = $price;
            $units_ordered_l30 = isset($row['A_L30']) ? floatval($row['A_L30']) : 0;

            $row['Total_pft'] = round((($price * $percentage) - $lp - $ship) * $units_ordered_l30, 2);
            $row['T_Sale_l30'] = round($price * $units_ordered_l30, 2);
            $row['PFT_percentage'] = round($price > 0 ? ((($price * $percentage) - $lp - $ship) / $price) * 100 : 0, 2);
            $row['ROI_percentage'] = round($lp > 0 ? ((($price * $percentage) - $lp - $ship) / $lp) * 100 : 0, 2);
            $row['T_COGS'] = round($lp * $units_ordered_l30, 2);
            $row['ad_updates'] = $adUpdates;

            $row['percentage'] = $percentage;
            $row['LP_productmaster'] = $lp;
            $row['Ship_productmaster'] = $ship;
            $row['ship_slab'] = $shipSlabs->slabKeyFromValues(is_array($values) ? $values : []);
            $row['label_qty'] = $labelQty > 0 ? $labelQty : null;
            $row['Ship_own_productmaster'] = $ownShip;

            // Default values
            $row['NRL'] = '';
            $row['NRA'] = '';
            $row['FBA'] = null;
            $row['SPRICE'] = null;
            $row['STANDARD_PRICE'] = null;
            $row['Spft'] = null;
            $row['SROI'] = null;
            $row['SGROI'] = null;
            $row['ad_spend'] = null;
            $row['Listed'] = null;
            $row['Live'] = null;
            $row['APlus'] = null;
            $row['js_comp_manual_api_link'] = null;
            $row['js_comp_manual_link'] = null;
            $row['bid_cap'] = null;

            // LMP data — lowest entry plus all competitors (merged across Sku Link LMP group)
            $linkedLmpSkus = $this->linkedLmpSkusForProduct((string) $pm->sku);
            $row['linked_lmp_skus'] = $linkedLmpSkus;

            $allLmpEntries = collect();
            foreach ($linkedLmpSkus as $linkedSku) {
                $lookupKey = AmazonSkuCompetitor::normalizeSkuKey($linkedSku);
                $entries = $lmpDetailsLookup->get($lookupKey);
                if ($entries instanceof \Illuminate\Support\Collection) {
                    $allLmpEntries = $allLmpEntries->merge($entries);
                }
            }

            $allLmpEntries = AmazonSkuCompetitor::applyIgnoreToSameAsins($allLmpEntries);
            $allLmpEntries = AmazonSkuCompetitor::dedupeByAsin($allLmpEntries);

            $mappedLmpEntries = $allLmpEntries
                ->map(fn ($entry) => $this->mapAmazonLmpEntry($entry, $lmpIgnoredIds, false))
                ->values()
                ->all();
            $row['lmp_entries_total'] = count($mappedLmpEntries);
            // Grid stays light: L1 price + count only. The LMP modal loads the list.
            $row['lmp_entries'] = [];

            // L1 from the mapped entries (skip ignored). lmp_price is already landed.
            $lowestMapped = null;
            $lowestLanded = null;
            foreach ($mappedLmpEntries as $mapped) {
                if (! empty($mapped['ignored'])) {
                    continue;
                }
                $landed = isset($mapped['landed_price']) ? (float) $mapped['landed_price'] : (float) ($mapped['price'] ?? 0);
                if ($landed > 0 && ($lowestLanded === null || $landed < $lowestLanded)) {
                    $lowestLanded = $landed;
                    $lowestMapped = $mapped;
                }
            }
            $lowestLmp = null;
            if ($lowestMapped && ! empty($lowestMapped['id'])) {
                $lowestLmp = $allLmpEntries->first(fn ($e) => (int) $e->id === (int) $lowestMapped['id']);
            }

            $row['lmp_price'] = $lowestLanded;
            $row['lmp_link'] = is_array($lowestMapped)
                ? ($lowestMapped['product_link'] ?? null)
                : ($lowestLmp ? ($lowestLmp->product_link ?? null) : null);
            $row['lmp_asin'] = is_array($lowestMapped)
                ? ($lowestMapped['asin'] ?? null)
                : ($lowestLmp ? ($lowestLmp->asin ?? null) : null);
            $row['lmp_title'] = is_array($lowestMapped)
                ? ($lowestMapped['product_title'] ?? null)
                : ($lowestLmp ? ($lowestLmp->product_title ?? null) : null);
            $row['lmp_delivery'] = is_array($lowestMapped)
                ? ($lowestMapped['delivery'] ?? null)
                : ($lowestLmp ? $this->normalizeDeliveryText($lowestLmp->delivery ?? null) : null);
            
            // Competitor sales data from JungleScout
            $row['lmp_monthly_revenue'] = ($lowestLmp && isset($lowestLmp->monthly_revenue))
                ? (is_numeric($lowestLmp->monthly_revenue) ? floatval($lowestLmp->monthly_revenue) : null)
                : null;
            $row['lmp_monthly_units'] = ($lowestLmp && isset($lowestLmp->monthly_units_sold))
                ? intval($lowestLmp->monthly_units_sold)
                : null;
            $row['lmp_buy_box_owner'] = $lowestLmp ? ($lowestLmp->buy_box_owner ?? null) : null;
            $row['lmp_seller_type'] = $lowestLmp ? ($lowestLmp->seller_type_js ?? null) : null;

            // GPFT% Formula = ((price × 0.80 - ship - lp) / price) × 100
            $row['GPFT%'] = $price > 0
                ? round((($price * 0.80 - $ship - $lp) / $price) * 100, 2)
                : 0;

            // PFT% = GPFT% − Ads% (channel TACOS from /all-marketplace-master)
            $row['PFT%'] = round($row['GPFT%'] - $amazonAdsPercent, 2);

            // GROI% (Gross ROI) = ((price × 0.80 - ship - lp) / lp) × 100
            // Same numerator as GPFT, divided by LP instead of Price
            $row['GROI%'] = $lp > 0
                ? round((($price * 0.80 - $ship - $lp) / $lp) * 100, 2)
                : 0;

            // Load NR field from AmazonDataView (exact SKU or normalized SKU so spacing variants match)
            if ($nrRaw !== null) {
                if (is_array($raw)) {
                    // Read NRL field from amazon_data_view - "REQ" means RL, "NRL" means NRL
                    $nrlValue = $raw['NRL'] ?? null;
                    $row['NRL'] = $nrlValue; // So frontend shows correct NRL icon (REQ=green, NRL=red)
                    if ($nrlValue === 'NRL') {
                        $row['NR'] = 'NR';
                    } else if ($nrlValue === 'REQ') {
                        $row['NR'] = 'REQ';
                    } else {
                        $row['NR'] = null;
                    }
                    
                    // Load buyer and seller links
                    $row['buyer_link'] = $raw['buyer_link'] ?? null;
                    $row['seller_link'] = $raw['seller_link'] ?? null;
                    
                    $row['NRA'] = $raw['NRA'] ?? null;
                    $row['FBA'] = $raw['FBA'] ?? null;
                    $row['shopify_id'] = $shopify->id ?? null;
                    $row['SPRICE'] = $raw['SPRICE'] ?? null;
                    // Manual Standard Price (SP column) — only when set in LMP modal / SP editor
                    $stdPrice = $raw['STANDARD_PRICE'] ?? null;
                    $row['STANDARD_PRICE'] = (is_numeric($stdPrice) && (float) $stdPrice > 0)
                        ? round((float) $stdPrice, 2)
                        : null;
                    // Dil vs PRMT / CVR vs CPN — persist across refresh
                    $prmtPct = isset($raw['PEF_PRMT_PCT']) && is_numeric($raw['PEF_PRMT_PCT'])
                        ? round((float) $raw['PEF_PRMT_PCT'], 2)
                        : null;
                    $cpnPct = isset($raw['PEF_CPN_PCT']) && is_numeric($raw['PEF_CPN_PCT'])
                        ? round((float) $raw['PEF_CPN_PCT'], 2)
                        : null;
                    $row['prmt_pct'] = $prmtPct !== null ? (string) $prmtPct : null;
                    $row['cpn_pct'] = $cpnPct !== null ? (string) $cpnPct : null;
                    $row['_prmt_pct_applied'] = $prmtPct ?? 0;
                    $row['_cpn_pct_applied'] = $cpnPct ?? 0;
                    $row['PUSH_PRC_STATUS'] = $raw['PUSH_PRC_STATUS'] ?? null;
                    $row['PUSH_PRC_VALUE'] = isset($raw['PUSH_PRC_VALUE']) && is_numeric($raw['PUSH_PRC_VALUE'])
                        ? round((float) $raw['PUSH_PRC_VALUE'], 2)
                        : null;
                    $row['Spft%'] = $raw['SPFT'] ?? null;
                    $row['SROI'] = $raw['SROI'] ?? null;
                    $row['SGPFT'] = $raw['SGPFT'] ?? null;
                    $row['ad_spend'] = $raw['Spend_L30'] ?? null;
                    $row['SPRICE_STATUS'] = $raw['SPRICE_STATUS'] ?? null; // Status: 'pushed', 'applied', 'error'
                    $pushedSale = AmazonPushedPricePullService::pushedSaleFromValue($raw);
                    $row['PRICE_PULL_STATUS'] = $raw['PRICE_PULL_STATUS'] ?? null;

                    // Some push paths only write SPRICE_PUSHED_VALUE and leave an older AMAZON_PUSHED_SALE behind. When the
                    // last push succeeded, the newer SPRICE_PUSHED_VALUE is the price that went to Amazon.
                    $lastPushedValue = isset($raw['SPRICE_PUSHED_VALUE']) && is_numeric($raw['SPRICE_PUSHED_VALUE'])
                        ? round((float) $raw['SPRICE_PUSHED_VALUE'], 2)
                        : 0.0;
                    // SPRICE_PUSHED_VALUE / SPRICE_PUSHED_AT belong to SPRICE_STATUS (S PRC push). PUSH_PRC_STATUS is a separate,
                    // often older field, so it must not decide whether that push succeeded.
                    $spriceSt = strtolower((string) ($raw['SPRICE_STATUS'] ?? ''));
                    // SPRICE_STATUS can read 'saved' (S PRC edited after the push) or be blank. The push history only gets an
                    // entry when Amazon accepted the push, so a newest entry equal to SPRICE_PUSHED_VALUE proves it succeeded.
                    $lastHist = (isset($raw['SPRICE_PUSH_HISTORY'][0]) && is_array($raw['SPRICE_PUSH_HISTORY'][0]))
                        ? $raw['SPRICE_PUSH_HISTORY'][0]
                        : null;
                    $lastPushOk = in_array($spriceSt, ['pushed', 'applied'], true)
                        || ($spriceSt !== 'error' && $lastHist !== null && isset($lastHist['price'])
                            && is_numeric($lastHist['price']) && abs((float) $lastHist['price'] - $lastPushedValue) < 0.009);
                    if ($lastPushedValue > 0 && $lastPushOk
                        && ($pushedSale === null || abs($lastPushedValue - $pushedSale) > 0.009)) {
                        $pushedSale = $lastPushedValue;
                    }
                    $row['AMAZON_PUSHED_SALE'] = $pushedSale;

                    $row['Listed'] = isset($raw['Listed']) ? filter_var($raw['Listed'], FILTER_VALIDATE_BOOLEAN) : null;
                    $row['Live'] = isset($raw['Live']) ? filter_var($raw['Live'], FILTER_VALIDATE_BOOLEAN) : null;
                    $row['variation_display'] = (isset($raw['variation']) && in_array($raw['variation'], ['red', 'green'], true)) ? $raw['variation'] : 'red';
                }
            }
            if (!array_key_exists('variation_display', $row)) {
                $row['variation_display'] = 'red';
            }

            // SP inherits from Sku Link LMP siblings (same shared group as LMP)
            if (empty($row['STANDARD_PRICE'])) {
                $inheritedSp = $this->resolveStandardPriceFromLinkedGroup(
                    $linkedLmpSkus,
                    $nrValues,
                    $normalizeSku
                );
                if ($inheritedSp !== null) {
                    $row['STANDARD_PRICE'] = $inheritedSp;
                }
            }

            // Load Bid Cap from dedicated table
            if (isset($bidCaps[$pm->sku])) {
                $bidCapRecord = $bidCaps[$pm->sku];
                $row['bid_cap'] = $bidCapRecord->bid_cap;
                $row['bid_cap_user'] = $bidCapRecord->user ? $bidCapRecord->user->name : null;
                $row['bid_cap_updated_at'] = $bidCapRecord->last_updated_at ? $bidCapRecord->last_updated_at->format('Y-m-d H:i:s') : null;
            } else {
                $row['bid_cap'] = null;
                $row['bid_cap_user'] = null;
                $row['bid_cap_updated_at'] = null;
            }

            // Continue with other fields (APlus, checklist, etc.) – use same exact or normalized lookup
            if ($nrRaw !== null) {
                $raw = is_array($nrRaw) ? $nrRaw : (is_string($nrRaw) ? json_decode($nrRaw, true) : null);
                if (is_array($raw)) {
                    $row['APlus'] = isset($raw['APlus']) ? filter_var($raw['APlus'], FILTER_VALIDATE_BOOLEAN) : null;
                    $row['js_comp_manual_api_link'] = $raw['js_comp_manual_api_link'] ?? '';
                    $row['js_comp_manual_link'] = $raw['js_comp_manual_link'] ?? '';
                    $row['checklist'] = $raw['checklist'] ?? '';
                }
            }
            
            // Load SEO audit history from dedicated table
            // Fallback to AmazonListingStatus if NR not set from AmazonDataView
            if (!isset($row['NR']) || $row['NR'] === null) {
                $listingStatus = $nrListingStatuses->get($pm->sku);
                if ($listingStatus && $listingStatus->value) {
                    $listingValue = is_array($listingStatus->value) ? $listingStatus->value : [];
                    $row['NR'] = $listingValue['nr_req'] ?? null;
                    // Only set links from listing status if not already set from AmazonDataView
                    if (!isset($row['buyer_link'])) {
                        $row['buyer_link'] = $listingValue['buyer_link'] ?? null;
                    }
                    if (!isset($row['seller_link'])) {
                        $row['seller_link'] = $listingValue['seller_link'] ?? null;
                    }
                }
            }
            

            // S PRC is rule-owned. Do not fill empty SPRICE from listing price —
            // the grid overwrites stored SPRICE from Dil / PRMT / CVR / 0 Sold.
            if (empty($row['SPRICE'])) {
                $row['SPRICE'] = null;
                $row['has_custom_sprice'] = false;
            } else {
                $row['has_custom_sprice'] = true; // Flag to indicate custom SPRICE
                
                // Always recompute margins from the stored SPRICE (discounted or LMP-capped).
                $sprice = floatval($row['SPRICE']);
                $row['SGPFT'] = $sprice > 0
                    ? round((($sprice * 0.80 - $ship - $lp) / $sprice) * 100, 2)
                    : 0;
            }

            // SPFT = SGPFT − Ads% (always recompute from current SGPFT + channel Ads%)
            if (isset($row['SGPFT']) && $row['SGPFT'] !== null && $row['SGPFT'] !== '') {
                $row['Spft%'] = round((float) $row['SGPFT'] - $amazonAdsPercent, 2);
            }

            // Sroi (SGROI) — same formula as GROI% but with SPRICE:
            //   ((SPRICE × 0.80 − ship − lp) / lp) × 100
            // Net SROI (SNROI) — same shape as NROI badge: (gross PFT$ − ad spend$) / LP × 100
            // where ad spend$ = SPRICE × Ads%/100.
            $spriceForRoi = floatval($row['SPRICE'] ?? 0);
            if ($spriceForRoi > 0 && $lp > 0) {
                $grossPft = ($spriceForRoi * 0.80) - $ship - $lp;
                $row['SGROI'] = round(($grossPft / $lp) * 100, 2);
                $row['SGPFT'] = round(($grossPft / $spriceForRoi) * 100, 2);
                $row['Spft%'] = round($row['SGPFT'] - $amazonAdsPercent, 2);
                $adSpend = $spriceForRoi * ($amazonAdsPercent / 100);
                $row['SROI'] = round((($grossPft - $adSpend) / $lp) * 100, 2);
            }

            $row['image_path'] = $shopify->image_src ?? ($values['image_path'] ?? null);
            // Real L30 ad spend from campaign reports; keep the stored Spend_L30 only if none found.
            $adSpendFromCampaigns = $this->adSpendL30ForSku((string) $pm->sku, $amazonSkuAdSpendL30);
            if ($adSpendFromCampaigns !== null) {
                $row['ad_spend'] = $adSpendFromCampaigns;
            }
            $row['ACOS'] = self::skuAcosPercent($row['ad_spend'] ?? null, $row['T_Sale_l30'] ?? 0);

            $result[] = (object) $row;
        }

        // Parent-wise grouping
        $groupedByParent = collect($result)->groupBy('Parent');
        $parentSkus = $groupedByParent->keys()->filter(function ($p) { return $p !== '' && $p !== null; })->values()->toArray();
        $parentVariations = [];
        $parentNrData = []; // NRL/NRA from amazon_data_view for parent rows (sku = "PARENT {parent}")
        if (!empty($parentSkus)) {
            $parentViewRows = AmazonDataView::whereIn('sku', $parentSkus)->get();
            foreach ($parentViewRows as $r) {
                $val = is_array($r->value) ? $r->value : (is_string($r->value) ? json_decode($r->value, true) : []);
                $parentVariations[$r->sku] = (isset($val['variation']) && in_array($val['variation'], ['red', 'green'], true)) ? $val['variation'] : 'red';
            }
            // Load NRL/NRA for parent rows (stored under sku "PARENT {parent}")
            $parentRowSkus = array_map(function ($p) { return 'PARENT ' . $p; }, $parentSkus);
            $parentDataViewRows = AmazonDataView::whereIn('sku', $parentRowSkus)->get();
            foreach ($parentDataViewRows as $r) {
                $val = is_array($r->value) ? $r->value : (is_string($r->value) ? json_decode($r->value, true) : []);
                if (is_array($val)) {
                    $parentNrData[$r->sku] = [
                        'NRL' => trim((string) ($val['NRL'] ?? '')),
                        'NRA' => trim((string) ($val['NRA'] ?? '')),
                    ];
                }
            }
        }
        $finalResult = [];
        $parentKwPtSpend = $this->amazonParentKwPtSpendL30Map();

        foreach ($groupedByParent as $parent => $rows) {
            foreach ($rows as $row) {
                $finalResult[] = $row;
            }

            if (empty($parent)) {
                continue;
            }

            $sumRow = [
                '(Child) sku' => 'PARENT ' . $parent,
                'Parent' => $parent,
                'parent' => $parent,
                'INV' => $rows->sum('INV'),
                'INV_AMZ' => $rows->sum(function($row) {
                    $val = $row->INV_AMZ ?? 0;
                    return is_numeric($val) ? (int)$val : 0;
                }),
                'is_missing_amazon' => false, // Parent rows are never missing
                'L30' => $rows->sum('L30'),
                'ov_l30' => $rows->sum('ov_l30'),
                'price' => '',
                'price_lmpa' => '',
                'A_L30' => $rows->sum('A_L30'),
                'A_L7' => $rows->sum('A_L7'),
                'A_L7_sold' => $rows->sum('A_L7_sold'),
                'units_ordered_l60' => $rows->sum('units_ordered_l60'),
                'Sess30' => $rows->sum('Sess30'),
                'Sess7' => $rows->sum('Sess7'),
                'sessions_l60' => $rows->sum('sessions_l60'),
                'CVR_L30' => '',
                'CVR_L7' => '',
                'CVR_L60' => '',
                // Parent prev CVR = weighted from children previous-day views / A_L30
                'cvr_prev' => (function () use ($rows) {
                    $v = 0;
                    $a = 0;
                    foreach ($rows as $r) {
                        $v += (int) (data_get($r, 'cvr_prev_views') ?? 0);
                        $a += (int) (data_get($r, 'cvr_prev_a_l30') ?? 0);
                    }
                    return $v > 0 ? round(($a / $v) * 100, 2) : null;
                })(),
                'cvr_prev_date' => $cvrPrevDate,
                'NRL' => '', // Set below from children
                'NRA' => '', // Set below from children
                'FBA' => null,
                'shopify_id' => null,
                'SPRICE' => '',
                'STANDARD_PRICE' => '',
                'Spft%' => '',
                'SROI' => '',
                'SGROI' => '',
                'SGPFT' => '',
                'ad_spend' => $rows->sum(function ($r) {
                    $v = is_array($r) ? ($r['ad_spend'] ?? 0) : ($r->ad_spend ?? 0);

                    return is_numeric($v) ? (float) $v : 0;
                }),
                'Listed' => null,
                'Live' => null,
                'APlus' => null,
                'js_comp_manual_api_link' => '',
                'js_comp_manual_link' => '',
                'image_path' => '',
                'Total_pft' => round($rows->sum('Total_pft'), 2),
                'T_Sale_l30' => round($rows->sum('T_Sale_l30'), 2),
                'ACOS' => 0,
                'PFT_percentage' => '',
                'ROI_percentage' => '',
                'T_COGS' => round($rows->sum('T_COGS'), 2),
                'percentage' => $percentage,
                'LP_productmaster' => '',
                'Ship_productmaster' => '',
                'kw_spend_l30' => isset($parentKwPtSpend['kw'][self::normalizeCampaignName((string) $parent)])
                    ? round($parentKwPtSpend['kw'][self::normalizeCampaignName((string) $parent)], 2) : null,
                'pt_spend_l30' => isset($parentKwPtSpend['pt'][self::normalizeCampaignName((string) $parent)])
                    ? round($parentKwPtSpend['pt'][self::normalizeCampaignName((string) $parent)], 2) : null,
                'kw_pt_spend_l30' => (function () use ($parentKwPtSpend, $parent) {
                    $k = self::normalizeCampaignName((string) $parent);
                    $kw = $parentKwPtSpend['kw'][$k] ?? null;
                    $pt = $parentKwPtSpend['pt'][$k] ?? null;

                    return ($kw === null && $pt === null) ? null : round((float) $kw) + round((float) $pt);
                })(),
                'lt_spend' => isset($parentKwPtSpend['lt'][self::normalizeCampaignName((string) $parent)])
                    ? round($parentKwPtSpend['lt'][self::normalizeCampaignName((string) $parent)]) : null,
                'lt_sales' => isset($parentKwPtSpend['lts'][self::normalizeCampaignName((string) $parent)])
                    ? round($parentKwPtSpend['lts'][self::normalizeCampaignName((string) $parent)]) : null,
                // CPS = LT Spend ÷ LT Sales (blank when there are no lifetime sales).
                'lt_cps' => (function () use ($parentKwPtSpend, $parent) {
                    $k = self::normalizeCampaignName((string) $parent);
                    $spend = $parentKwPtSpend['lt'][$k] ?? null;
                    $sales = $parentKwPtSpend['lts'][$k] ?? null;

                    return ($spend !== null && $sales !== null && $sales > 0) ? round($spend / $sales, 2) : null;
                })(),
                // TCPS = CPS × 0.60, where CPS = LT Spend ÷ LT Sold.
                'lt_tcps' => (function () use ($parentKwPtSpend, $parent) {
                    $k = self::normalizeCampaignName((string) $parent);
                    $spend = $parentKwPtSpend['lt'][$k] ?? null;
                    $sold = $parentKwPtSpend['ltsold'][$k] ?? null;

                    return ($spend !== null && $sold !== null && $sold > 0) ? round(($spend / $sold) * 0.60, 2) : null;
                })(),
                // TCOS % = ACOS % × 0.60 (ACOS % = LT Spend ÷ LT Sales × 100).
                'lt_tcos' => (function () use ($parentKwPtSpend, $parent) {
                    $k = self::normalizeCampaignName((string) $parent);
                    $spend = $parentKwPtSpend['lt'][$k] ?? null;
                    $sales = $parentKwPtSpend['lts'][$k] ?? null;

                    return ($spend !== null && $sales !== null && $sales > 0) ? round(($spend / $sales) * 100 * 0.60, 2) : null;
                })(),
                // CPC = LT Spend ÷ LT Sold (blank when there are no lifetime sold units).
                'lt_cpc' => (function () use ($parentKwPtSpend, $parent) {
                    $k = self::normalizeCampaignName((string) $parent);
                    $spend = $parentKwPtSpend['lt'][$k] ?? null;
                    $sold = $parentKwPtSpend['ltsold'][$k] ?? null;

                    return ($spend !== null && $sold !== null && $sold > 0) ? round($spend / $sold, 2) : null;
                })(),
                'lt_sold' => isset($parentKwPtSpend['ltsold'][self::normalizeCampaignName((string) $parent)])
                    ? (int) round($parentKwPtSpend['ltsold'][self::normalizeCampaignName((string) $parent)]) : null,
                'GPFT%' => $rows->count() > 0 ? round($rows->avg('GPFT%'), 2) : 0,
                'PFT%' => $rows->count() > 0 ? round($rows->avg('PFT%'), 2) : 0,
                'GROI%' => $rows->count() > 0 ? round($rows->avg('GROI%'), 2) : 0,
                'ROI_percentage' => $rows->count() > 0 ? round($rows->avg('ROI_percentage'), 2) : 0,
                'is_parent_summary' => true,
                'ad_updates' => $adUpdates,
                'variation_display' => $parentVariations[$parent] ?? 'red'
            ];
            // Parent NRL/NRA: prefer stored values from amazon_data_view (sku = "PARENT {parent}"); else derive from children
            $parentRowSku = 'PARENT ' . $parent;
            $stored = $parentNrData[$parentRowSku] ?? null;
            if ($stored && ($stored['NRL'] !== '' || $stored['NRA'] !== '')) {
                $sumRow['NRL'] = $stored['NRL'] !== '' ? $stored['NRL'] : 'REQ';
                $sumRow['NRA'] = $stored['NRA'] !== '' ? $stored['NRA'] : 'RA';
                $sumRow['NR'] = ($sumRow['NRL'] === 'NRL') ? 'NR' : 'REQ';
            } else {
                // Fallback: from children - if any child is NRL/NRA, parent is NRL/NRA; else REQ/RA
                $hasNraChild = $rows->contains(function ($r) {
                    $nra = trim((string) (is_array($r) ? ($r['NRA'] ?? '') : ($r->NRA ?? '')));
                    if ($nra !== '') {
                        return $nra === 'NRA';
                    }
                    $nrl = trim((string) (is_array($r) ? ($r['NRL'] ?? 'REQ') : ($r->NRL ?? 'REQ')));
                    return $nrl === 'NRL';
                });
                $sumRow['NRL'] = $hasNraChild ? 'NRL' : 'REQ';
                $sumRow['NRA'] = $hasNraChild ? 'NRA' : 'RA';
                $sumRow['NR'] = $hasNraChild ? 'NR' : 'REQ';
            }

            // Price for parent (average of children with prices)
            $childPrices = $rows->pluck('price')->filter(fn($p) => is_numeric($p) && $p > 0);
            $sumRow['price'] = $childPrices->count() > 0 ? round($childPrices->avg(), 2) : 0;
            $sumRow['ACOS'] = self::skuAcosPercent($sumRow['ad_spend'] ?? 0, $sumRow['T_Sale_l30'] ?? 0);

            $finalResult[] = (object) $sumRow;
        }

        // Save PFT% and ROI_percentage to AmazonDataView value column after processing all rows
        // Load every existing row once. A per-SKU firstOrNew() here was ~1,000 queries on every
        // page data request. Keys are lowercased + right-trimmed to match MySQL's case-insensitive,
        // PAD SPACE `where sku = ?` lookup that firstOrNew() used.
        $dataViewBySku = [];
        foreach (collect($result)->pluck('(Child) sku')->filter()->unique()->chunk(1000) as $skuChunk) {
            foreach (AmazonDataView::whereIn('sku', $skuChunk->values()->all())->get() as $dv) {
                $dataViewBySku[strtolower(rtrim((string) $dv->sku))] = $dv;
            }
        }

        foreach ($result as $row) {
            try {
                if (!isset($row->{'(Child) sku'}) || empty($row->{'(Child) sku'})) {
                    continue;
                }
                
                $sku = $row->{'(Child) sku'};
                
                // Skip parent rows
                if (strpos($sku, 'PARENT ') === 0) {
                    continue;
                }
                
                $amazonDataView = $dataViewBySku[strtolower(rtrim((string) $sku))]
                    ?? AmazonDataView::firstOrNew(['sku' => $sku]);
                $existing = is_array($amazonDataView->value)
                    ? $amazonDataView->value
                    : (json_decode($amazonDataView->value ?? '{}', true) ?? []);
                
                $merged = array_merge($existing, [
                    'PFT' => $row->{'PFT%'} ?? 0,
                    'ROI' => $row->ROI_percentage ?? 0,
                    'GPFT' => $row->{'GPFT%'} ?? 0,
                ]);
                
                // Nothing changed for an existing row: skip the write (this is a read endpoint).
                if ($amazonDataView->exists && json_encode($merged) === json_encode($existing)) {
                    continue;
                }
                
                $amazonDataView->value = $merged;
                $amazonDataView->save();
            } catch (\Exception $e) {
                // Continue processing other SKUs if one fails
                Log::error('Error saving PFT/ROI for SKU: ' . ($sku ?? 'unknown') . ' - ' . $e->getMessage());
            }
        }

        return response()->json([
            'message' => 'Data fetched successfully',
            'data' => $finalResult,
            'status' => 200,
        ]);
    }



    public function updateAllAmazonSkus(Request $request)
    {
        try {
            $type = $request->input('type');
            $value = $request->input('value');

            // Current record fetch
            $marketplace = MarketplacePercentage::where('marketplace', 'Amazon')->first();

            $percent = $marketplace->percentage ?? 0;
            $adUpdates = $marketplace->ad_updates ?? 0;

            // Handle percentage update
            if ($type === 'percentage') {
                if (!is_numeric($value) || $value < 0 || $value > 100) {
                    return response()->json(['status' => 400, 'message' => 'Invalid percentage value'], 400);
                }
                $percent = $value;
            }

            // Handle ad_updates update
            if ($type === 'ad_updates') {
                if (!is_numeric($value) || $value < 0) {
                    return response()->json(['status' => 400, 'message' => 'Invalid ad_updates value'], 400);
                }
                $adUpdates = $value;
            }

            // Save both fields
            $marketplace = MarketplacePercentage::updateOrCreate(
                ['marketplace' => 'Amazon'],
                [
                    'percentage' => $percent,
                    'ad_updates' => $adUpdates,
                ]
            );

            // Clear the cache
            Cache::forget('amazon_marketplace_percentage');
            Cache::forget('amazon_marketplace_ad_updates');

            return response()->json([
                'status' => 200,
                'message' => ucfirst($type) . ' updated successfully!',
                'data' => [
                    'percentage' => $marketplace->percentage,
                    'ad_updates' => $marketplace->ad_updates
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 500,
                'message' => 'Error updating Amazon marketplace values',
                'error' => $e->getMessage()
            ], 500);
        }
    }


    public function saveNrToDatabase(Request $request) {
        $sku = $request->input('sku');
        $nr = $request->input('nr');     
        $fbaInput = $request->input('fba');   
        $spend = $request->input('spend');    
        $tpft = $request->input('tpft');      
        $spend_l30 = $request->input('spend_l30');

        if (!$sku) {
            return response()->json(['error' => 'SKU is required.'], 400);
        }

        // Fetch or create the record
        $amazonDataView = \App\Models\AmazonDataView::firstOrNew(['sku' => $sku]);

        // Decode existing value JSON
        $existing = is_array($amazonDataView->value)
            ? $amazonDataView->value
            : (json_decode($amazonDataView->value ?? '{}', true));

        // Handle NR - accept NRL, REQ, or JSON format with NR/REQ (for backward compatibility)
        if ($nr !== null) {
            $nrValue = $nr;
            
            // Handle JSON format from frontend: {"NR":"NR"} or {"NR":"REQ"}
            if (is_string($nr) && (strpos($nr, '{') === 0 || strpos($nr, '[') === 0)) {
                $decoded = json_decode($nr, true);
                if (is_array($decoded) && isset($decoded['NR'])) {
                    $nrValue = $decoded['NR']; // Extract 'NR' or 'REQ' from JSON
                }
            }
            
            // Map values: 'NR' -> 'NRL', 'REQ' -> 'REQ', 'NRL' -> 'NRL'
            if ($nrValue === 'NR' || $nrValue === 'NRL') {
                $existing['NRL'] = 'NRL';
                $existing['NRA'] = ''; // Clear NRA
            } elseif ($nrValue === 'REQ') {
                $existing['NRL'] = 'REQ';
                $existing['NRA'] = ''; // Clear NRA
            } elseif ($nrValue === '') {
                // Clear both when empty
                $existing['NRL'] = '';
                $existing['NRA'] = '';
            }
            // Ignore any other values (numbers, etc.)
        }

        // Handle FBA
        if ($fbaInput) {
            $fba = is_array($fbaInput) ? $fbaInput : json_decode($fbaInput, true);
            if (!is_array($fba) || !isset($fba['FBA'])) {
                return response()->json(['error' => 'Invalid FBA format.'], 400);
            }
            $existing['FBA'] = $fba['FBA'];
        }

        // Handle Spend
        if (!is_null($spend)) {
            $existing['Spend'] = $spend;
        }

        // Handle tpft (total profit percentage)
        if (!is_null($tpft)) {
            $existing['TPFT'] = $tpft;
        }

        // Handle spend_l30
        if (!is_null($spend_l30)) {
            $existing['Spend_L30'] = $spend_l30;
        }

        $newValueJson = json_encode($existing);
        if ($amazonDataView->value !== $newValueJson) {
            $amazonDataView->value = $existing;
            $amazonDataView->save();
        }

        // Create a user-friendly message based on what was updated
        $message = "Data updated successfully";
        if ($nr !== null) {
            $message = $nr === 'NRL' ? "NRL updated" : ($nr === 'REQ' ? "REQ updated" : "NR cleared");
        }

        return response()->json(['success' => true, 'data' => $amazonDataView, 'message' => $message]);
    }

    /**
     * Save variation display (red/green) for a SKU to amazon_data_view.
     * Used by the Variation column dot click in the Amazon tabulator.
     */
    public function saveVariationToDatabase(Request $request)
    {
        $sku = $request->input('sku');
        $variation = $request->input('variation'); // 'red' or 'green'

        if (!$sku) {
            return response()->json(['success' => false, 'error' => 'SKU is required.'], 400);
        }
        if (!in_array($variation, ['red', 'green'], true)) {
            return response()->json(['success' => false, 'error' => 'Variation must be red or green.'], 400);
        }

        $amazonDataView = AmazonDataView::firstOrNew(['sku' => $sku]);
        $existing = is_array($amazonDataView->value)
            ? $amazonDataView->value
            : (json_decode($amazonDataView->value ?? '{}', true) ?? []);
        $existing['variation'] = $variation;
        $amazonDataView->value = $existing;
        $amazonDataView->save();

        return response()->json(['success' => true, 'variation' => $variation, 'message' => 'Variation saved.']);
    }

    public function saveBidCap(Request $request)
    {
        Log::info('saveBidCap called', [
            'all_input' => $request->all(),
            'sku' => $request->input('sku'),
            'bid_cap' => $request->input('bid_cap')
        ]);

        $sku = $request->input('sku') ? strtoupper($request->input('sku')) : null;
        $bidCap = $request->input('bid_cap');
        $userId = auth()->id();

        if (!$sku) {
            Log::warning('saveBidCap: SKU is missing', ['request' => $request->all()]);
            return response()->json(['success' => false, 'message' => 'SKU is required. Received: ' . json_encode($request->all())], 400);
        }

        try {
            // Use dedicated amazon_bid_caps table
            $amazonBidCap = AmazonBidCap::updateOrCreate(
                ['sku' => $sku],
                [
                    'bid_cap' => $bidCap !== null && $bidCap !== '' ? floatval($bidCap) : null,
                    'user_id' => $userId,
                    'last_updated_at' => now()
                ]
            );

            // Get user name for response
            $userName = $userId ? ($amazonBidCap->user->name ?? 'Unknown') : 'Guest';

            Log::info('Bid Cap saved', [
                'sku' => $sku, 
                'bid_cap' => $bidCap,
                'user_id' => $userId,
                'user_name' => $userName
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Bid Cap saved successfully',
                'bid_cap' => $bidCap,
                'user_name' => $userName,
                'updated_at' => $amazonBidCap->last_updated_at->format('Y-m-d H:i:s')
            ]);
        } catch (\Exception $e) {
            Log::error('Error saving Bid Cap', [
                'sku' => $sku,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error saving Bid Cap: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Resolve STANDARD_PRICE for a SKU (and Sku Link LMP siblings).
     * Used by the shared LMP modal SP box across marketplace pages.
     */
    public function getAmazonStandardPrice(Request $request)
    {
        $sku = trim((string) $request->query('sku', ''));
        if ($sku === '') {
            return response()->json(['error' => 'SKU is required.'], 400);
        }

        $groupSkus = $this->expandLinkedLmpSkuGroup($sku);
        if ($groupSkus === []) {
            $groupSkus = [$sku];
        }

        $standardPrice = null;
        foreach ($groupSkus as $memberSku) {
            $display = trim((string) $memberSku);
            if ($display === '') {
                continue;
            }
            $amazonDataView = AmazonDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($display)])->first();
            if (! $amazonDataView) {
                continue;
            }
            $val = is_array($amazonDataView->value)
                ? $amazonDataView->value
                : (json_decode($amazonDataView->value ?? '{}', true) ?? []);
            $std = $val['STANDARD_PRICE'] ?? null;
            if (is_numeric($std) && (float) $std > 0) {
                $standardPrice = round((float) $std, 2);
                break;
            }
        }

        return response()->json([
            'sku' => $sku,
            'standard_price' => $standardPrice,
            'group_skus' => $groupSkus,
        ]);
    }

    public function saveSpriceToDatabase(Request $request)
    {
        Log::info('Saving Amazon pricing data', $request->all());
        $sku = strtoupper($request->input('sku'));
        $sprice = $request->input('sprice');
        $hasPrmt = $request->exists('prmt_pct');
        $hasCpn = $request->exists('cpn_pct');

        if (! $sku || (($sprice === null || $sprice === '') && ! $hasPrmt && ! $hasCpn)) {
            return response()->json(['error' => 'SKU and sprice (or PRMT%/CPN%) are required.'], 400);
        }

        // Persist Dil vs PRMT / CVR vs CPN percents without requiring a SPRICE rewrite.
        if (($sprice === null || $sprice === '') && ($hasPrmt || $hasCpn)) {
            return $this->saveAmazonPefPromoPercents($sku, $request);
        }

        // Manual Standard Price (SP) — filled from LMP modal when LMP cannot be determined.
        // Stored separately from SPRICE / S PRC so SP column stays blank unless set manually.
        // Propagates to Sku Link LMP siblings (same group as shared LMP).
        if ($request->boolean('is_standard_price')) {
            $std = round((float) $sprice, 2);
            if ($std <= 0) {
                return response()->json(['error' => 'Standard price must be > 0.'], 400);
            }

            $groupSkus = $this->expandLinkedLmpSkuGroup($sku);
            $appliedSkus = [];
            foreach ($groupSkus as $memberSku) {
                $display = trim((string) $memberSku);
                if ($display === '') {
                    continue;
                }
                $amazonDataView = AmazonDataView::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($display)])->first();
                if (! $amazonDataView) {
                    $amazonDataView = new AmazonDataView(['sku' => $display]);
                }
                $existing = is_array($amazonDataView->value)
                    ? $amazonDataView->value
                    : (json_decode($amazonDataView->value ?? '{}', true) ?? []);
                $existing['STANDARD_PRICE'] = $std;
                $amazonDataView->value = $existing;
                $amazonDataView->save();
                $appliedSkus[] = (string) $amazonDataView->sku;
            }

            return response()->json([
                'message' => 'Standard price saved successfully.',
                'data' => $std,
                'STANDARD_PRICE' => $std,
                'is_standard_price' => true,
                'applied_skus' => $appliedSkus,
            ]);
        }

        // Get current marketplace percentage
        $marketplaceData = MarketplacePercentage::where('marketplace', 'Amazon')->first();
        $percentage = $marketplaceData ? ($marketplaceData->percentage / 100) : 1;
        Log::info('Using percentage', ['percentage' => $percentage]);

        // Get ProductMaster for lp and ship
        $pm = ProductMaster::where('sku', $sku)->first();
        if (!$pm) {
            return response()->json(['error' => 'SKU not found in product master.'], 404);
        }

        // Extract lp and ship
        $values = is_array($pm->Values) ? $pm->Values : (is_string($pm->Values) ? json_decode($pm->Values, true) : []);
        $lp = 0;
        foreach ($values as $k => $v) {
            if (strtolower($k) === 'lp') {
                $lp = floatval($v);
                break;
            }
        }
        if ($lp === 0 && isset($pm->lp)) {
            $lp = floatval($pm->lp);
        }

        // CP Master already stores calculated combo ship — use Values.ship as-is
        $ship = isset($values['ship']) ? floatval($values['ship']) : (isset($pm->ship) ? floatval($pm->ship) : 0);
        $ownShip = $ship;
        $labelQty = $this->extractLabelQtyFromValues($values);
        Log::info('LP and Ship', ['lp' => $lp, 'ship' => $ship, 'own_ship' => $ownShip, 'label_qty' => $labelQty]);

        // Calculate SGPFT first (using 0.80 for Amazon)
        $spriceFloat = floatval($sprice);
        $sgpft = $spriceFloat > 0 ? round((($spriceFloat * 0.80 - $ship - $lp) / $spriceFloat) * 100, 2) : 0;

        // Channel Ads% — same source as /all-marketplace-master Amazon Ads%
        $adsPct = (float) (\App\Models\ChannelMasterCalculatedData::where('channel', 'Amazon')
            ->value('ads_percentage')
            ?? \App\Models\ChannelMasterCalculatedData::where('channel', 'like', 'Amazon%')
                ->value('ads_percentage')
            ?? 0);

        // SPFT = SGPFT − Ads%
        $spft = round($sgpft - $adsPct, 2);
        
        // Sroi (SGROI) — same formula as GROI% with SPRICE:
        //   ((SPRICE × 0.80 − ship − lp) / lp) × 100
        // Net SROI — same shape as NROI badge: (gross PFT$ − ad spend$) / LP × 100
        // where ad spend$ = SPRICE × Ads%/100.
        if ($lp > 0) {
            $grossPft = ($spriceFloat * 0.80) - $ship - $lp;
            $sgroi = round(($grossPft / $lp) * 100, 2);
            $adSpend = $spriceFloat * ($adsPct / 100);
            $sroi = round((($grossPft - $adSpend) / $lp) * 100, 2);
        } else {
            $sgroi = 0;
            $sroi = 0;
        }
        
        Log::info('Calculated values', ['sprice' => $spriceFloat, 'sgpft' => $sgpft, 'spft' => $spft, 'sgroi' => $sgroi, 'sroi' => $sroi]);

        $amazonDataView = AmazonDataView::firstOrNew(['sku' => $sku]);

        // Decode value column safely
        $existing = is_array($amazonDataView->value)
            ? $amazonDataView->value
            : (json_decode($amazonDataView->value ?? '{}', true) ?? []);

        // Merge new sprice data
        $merged = array_merge($existing, [
            'SPRICE' => $spriceFloat,
            'SPFT' => $spft,
            'SROI' => $sroi,
            'SGROI' => $sgroi,
            'SGPFT' => $sgpft,
        ]);

        if ($hasPrmt) {
            $merged['PEF_PRMT_PCT'] = max(0, round((float) $request->input('prmt_pct'), 2));
        }
        if ($hasCpn) {
            $merged['PEF_CPN_PCT'] = max(0, round((float) $request->input('cpn_pct'), 2));
        }
        if ($request->boolean('record_push_prc')) {
            $merged['PUSH_PRC_STATUS'] = 'pushed';
            $merged['PUSH_PRC_VALUE'] = $spriceFloat;
            $merged['PUSH_PRC_PUSHED_AT'] = now()->toDateTimeString();
        }

        $amazonDataView->value = $merged;
        $amazonDataView->save();
        Log::info('Data saved successfully', ['sku' => $sku]);

        // Keep today's SKU daily snapshot in sync so S PRC / PRMT% / CPN% / Push Prc history dots stay current (PDT)
        try {
            $today = Carbon::now('America/Los_Angeles')->toDateString();
            $daily = AmazonSkuDailyData::firstOrNew([
                'sku' => $sku,
                'record_date' => $today,
            ]);
            $dailyPayload = is_array($daily->daily_data)
                ? $daily->daily_data
                : (json_decode($daily->daily_data ?? '{}', true) ?: []);
            $dailyPayload['sprice'] = $spriceFloat;
            if ($hasPrmt) {
                $dailyPayload['prmt_pct'] = $merged['PEF_PRMT_PCT'];
            }
            if ($hasCpn) {
                $dailyPayload['cpn_pct'] = $merged['PEF_CPN_PCT'];
            }
            if ($request->boolean('record_push_prc')) {
                $dailyPayload['push_prc'] = $spriceFloat;
            }
            $daily->daily_data = $dailyPayload;
            $daily->save();
        } catch (\Throwable $e) {
            Log::warning('Could not sync SPRICE to amazon_sku_daily_data', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json([
            'message' => 'Data saved successfully.',
            'data' => $spriceFloat,
            'spft_percent' => $spft,
            'sroi_percent' => $sroi,
            'sgroi_percent' => $sgroi,
            'sgpft_percent' => $sgpft,
            'prmt_pct' => $merged['PEF_PRMT_PCT'] ?? null,
            'cpn_pct' => $merged['PEF_CPN_PCT'] ?? null,
            'PUSH_PRC_STATUS' => $merged['PUSH_PRC_STATUS'] ?? null,
            'PUSH_PRC_VALUE' => $merged['PUSH_PRC_VALUE'] ?? null,
        ]);
    }

    /**
     * Persist PEF PRMT%/CPN% on AmazonDataView + PDT daily history (no SPRICE rewrite).
     */
    protected function saveAmazonPefPromoPercents(string $sku, Request $request)
    {
        $amazonDataView = AmazonDataView::firstOrNew(['sku' => $sku]);
        $existing = is_array($amazonDataView->value)
            ? $amazonDataView->value
            : (json_decode($amazonDataView->value ?? '{}', true) ?? []);

        $out = [];
        if ($request->exists('prmt_pct')) {
            $existing['PEF_PRMT_PCT'] = max(0, round((float) $request->input('prmt_pct'), 2));
            $out['prmt_pct'] = $existing['PEF_PRMT_PCT'];
        }
        if ($request->exists('cpn_pct')) {
            $existing['PEF_CPN_PCT'] = max(0, round((float) $request->input('cpn_pct'), 2));
            $out['cpn_pct'] = $existing['PEF_CPN_PCT'];
        }

        $amazonDataView->value = $existing;
        $amazonDataView->save();

        try {
            $today = Carbon::now('America/Los_Angeles')->toDateString();
            $daily = AmazonSkuDailyData::firstOrNew([
                'sku' => $sku,
                'record_date' => $today,
            ]);
            $dailyPayload = is_array($daily->daily_data)
                ? $daily->daily_data
                : (json_decode($daily->daily_data ?? '{}', true) ?: []);
            if (array_key_exists('prmt_pct', $out)) {
                $dailyPayload['prmt_pct'] = $out['prmt_pct'];
            }
            if (array_key_exists('cpn_pct', $out)) {
                $dailyPayload['cpn_pct'] = $out['cpn_pct'];
            }
            $daily->daily_data = $dailyPayload;
            $daily->save();
        } catch (\Throwable $e) {
            Log::warning('Could not sync PEF promo % to amazon_sku_daily_data', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json(array_merge([
            'message' => 'Promo percents saved successfully.',
            'success' => true,
        ], $out));
    }

    /**
     * Clear SPRICE for selected SKUs
     */
    public function clearAmazonSprice(Request $request)
    {
        try {
            $updates = $request->input('updates', []);
            
            if (empty($updates)) {
                return response()->json(['error' => 'No SKUs provided'], 400);
            }

            $clearedCount = 0;
            
            foreach ($updates as $update) {
                $sku = strtoupper($update['sku'] ?? '');
                
                if (empty($sku)) {
                    continue;
                }
                
                // Find the amazon_data_view record
                $amazonDataView = AmazonDataView::where('sku', $sku)->first();
                
                if ($amazonDataView) {
                    // Decode value column safely
                    $existing = is_array($amazonDataView->value)
                        ? $amazonDataView->value
                        : (json_decode($amazonDataView->value ?? '{}', true) ?? []);
                    
                    // Clear SPRICE related fields
                    $existing['SPRICE'] = null;
                    $existing['SPFT'] = null;
                    $existing['SROI'] = null;
                    $existing['SGROI'] = null;
                    $existing['SGPFT'] = null;
                    $existing['SPRICE_STATUS'] = null;
                    
                    $amazonDataView->value = $existing;
                    $amazonDataView->save();
                    
                    $clearedCount++;
                }
            }
            
            Log::info('SPRICE cleared successfully', ['count' => $clearedCount]);
            
            return response()->json([
                'success' => true,
                'message' => "SPRICE cleared for {$clearedCount} SKU(s)",
                'cleared_count' => $clearedCount
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error clearing SPRICE', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'error' => 'Failed to clear SPRICE: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Push SPRICE to Amazon (Listings Items PATCH).
     *
     * Resolves seller MSKU from `amazon_datsheets` when:
     * - Request includes `asin` (e.g. B099LLZP2T), or
     * - `sku` looks like a typical retail ASIN (B + 9 alphanumeric) and matches a row's `asin` column.
     * The Listings API is then called with the datasheet `sku` (seller SKU) when lookup succeeds. If `asin` is
     * sent but the row is missing / has no SKU and a child `sku` is present, the child SKU is used (same as before).
     * SPRICE status is saved on the tabulator child SKU when provided, otherwise on the resolved seller SKU.
     */
    public function applyAmazonPrice(Request $request)
    {
        $rawChildSkuOriginal = trim(str_replace("\xc2\xa0", ' ', (string) $request->input('sku', '')));
        $rowChildSku = strtoupper($rawChildSkuOriginal);
        $asinParam = trim((string) $request->input('asin', ''));
        $price = $request->input('price');

        // Log the exact price received from the request for debugging
        Log::info('applyAmazonPrice: Request received', [
            'sku' => $rowChildSku,
            'asin' => $asinParam,
            'price_raw' => $price,
            'price_type' => gettype($price),
            'request_all' => $request->all()
        ]);

        if ($rowChildSku === '' && $asinParam === '') {
            return response()->json([
                'errors' => [[
                    'code' => 'InvalidInput',
                    'message' => 'SKU or ASIN is required.',
                ]],
            ], 400);
        }

        $skuForAmazon = $rowChildSku !== '' ? $rowChildSku : '';
        $statusSku = $rowChildSku;
        $amazonSkuLockedFromAsin = false;

        if ($asinParam !== '') {
            $resolved = $this->sellerSkuFromAmazonDatasheetByAsin($asinParam, $rawChildSkuOriginal);
            if ($resolved !== null && $resolved !== '') {
                // Stale/wrong ASIN on the row must not override Seller Central MSKU for a different listing.
                if ($rawChildSkuOriginal !== '' && ! $this->datasheetMskuMatchesChildSku($resolved, $rawChildSkuOriginal)) {
                    Log::warning('applyAmazonPrice: ignoring request ASIN — datasheet row MSKU does not match this child SKU (fix asin in amazon_datsheets)', [
                        'asin' => $asinParam,
                        'child_sku' => $rawChildSkuOriginal,
                        'asin_row_msku' => $resolved,
                    ]);
                } else {
                    $skuForAmazon = trim($resolved);
                    $amazonSkuLockedFromAsin = true;
                    $statusSku = $rowChildSku !== '' ? $rowChildSku : strtoupper(trim($resolved));
                }
            } elseif ($rowChildSku === '') {
                // ASIN-only request: must resolve from datasheet
                return response()->json([
                    'errors' => [[
                        'code' => 'InvalidInput',
                        'message' => 'ASIN not found in amazon_datsheets or row has no seller SKU.',
                    ]],
                ], 400);
            } else {
                // Child SKU present but datasheet ASIN lookup failed — behave like before (push by child SKU)
                Log::warning('applyAmazonPrice: ASIN not resolved from amazon_datsheets, using child SKU for Amazon API', [
                    'asin' => $asinParam,
                    'child_sku' => $rowChildSku,
                ]);
            }
        } elseif ($rowChildSku !== '' && $this->looksLikeTypicalRetailAsin($rowChildSku)) {
            $resolved = $this->sellerSkuFromAmazonDatasheetByAsin($rowChildSku);
            if ($resolved !== null && $resolved !== '') {
                $skuForAmazon = trim($resolved);
                $amazonSkuLockedFromAsin = true;
                $statusSku = $rowChildSku !== '' ? $rowChildSku : strtoupper(trim($resolved));
            }
        }

        // Product Master / grid SKU often differs from Seller Central MSKU (spaces, casing). Prefer exact `sku` from sync.
        if (! $amazonSkuLockedFromAsin && $rawChildSkuOriginal !== '') {
            $fromSheet = $this->sellerSkuFromAmazonDatasheetByProductKey($rawChildSkuOriginal);
            if ($fromSheet !== null && $fromSheet !== '') {
                $skuForAmazon = $fromSheet;
            }
        }

        if ($skuForAmazon === '') {
            return response()->json([
                'errors' => [[
                    'code' => 'InvalidInput',
                    'message' => 'Could not determine seller SKU for Amazon (missing sku / asin).',
                ]],
            ], 400);
        }

        // Validate price
        if ($price === null || $price === '') {
            $this->saveSpriceStatus($statusSku, 'error');
            return response()->json([
                'errors' => [[
                    'code' => 'InvalidInput',
                    'message' => 'Price is required.'
                ]]
            ], 400);
        }

        // Convert to float and validate
        $priceFloat = is_numeric($price) ? (float) $price : null;
        
        if ($priceFloat === null || $priceFloat <= 0) {
            $this->saveSpriceStatus($statusSku, 'error');
            return response()->json([
                'errors' => [[
                    'code' => 'InvalidInput',
                    'message' => 'Price must be a valid number greater than 0.'
                ]]
            ], 400);
        }

        // Validate price range (reasonable bounds: 0.01 to 999999.99)
        if ($priceFloat < 0.01 || $priceFloat > 999999.99) {
            $this->saveSpriceStatus($statusSku, 'error');
            return response()->json([
                'errors' => [[
                    'code' => 'InvalidInput',
                    'message' => 'Price must be between $0.01 and $999,999.99.'
                ]]
            ], 400);
        }

        // Round price to 2 decimal places
        $priceFloat = round($priceFloat, 2);

        // Optional Push Prc extras: Sale + Min/Max seller floors + Business (B2B)
        $extras = [];
        $saleRaw = $request->input('sale_price');
        if ($saleRaw !== null && $saleRaw !== '' && is_numeric($saleRaw)) {
            $saleFloat = round((float) $saleRaw, 2);
            if ($saleFloat > 0) {
                // Std cap: a suggested S PRC above Std stays at Std.
                // When Std is higher, Your Price stays Std and S PRC is the Sales Price.
                if ($saleFloat > $priceFloat) {
                    Log::info('applyAmazonPrice: std cap — S PRC above Std', [
                        'sku' => $statusSku,
                        'std' => $priceFloat,
                        'sprice' => $saleFloat,
                    ]);
                    $saleFloat = $priceFloat;
                }
                if ($saleFloat <= $priceFloat) {
                    $extras['sale_price'] = $saleFloat;
                }
            }
        }
        $minRaw = $request->input('min_price');
        if ($minRaw !== null && $minRaw !== '' && is_numeric($minRaw)) {
            $minFloat = round((float) $minRaw, 2);
            if ($minFloat > 0) {
                $extras['min_price'] = $minFloat;
            }
        }
        $maxRaw = $request->input('max_price');
        if ($maxRaw !== null && $maxRaw !== '' && is_numeric($maxRaw)) {
            $maxFloat = round((float) $maxRaw, 2);
            if ($maxFloat > 0) {
                $extras['max_price'] = $maxFloat;
            }
        }
        $businessRaw = $request->input('business_price');
        if ($businessRaw !== null && $businessRaw !== '' && is_numeric($businessRaw)) {
            $businessFloat = round((float) $businessRaw, 2);
            if ($businessFloat > 0) {
                $extras['business_price'] = $businessFloat;
            }
        }

        try {
            $service = new AmazonSpApiService();
            // Sale = S PRC. Business and Min = S PRC × 0.95.
            if (isset($extras['sale_price'])) {
                $fromSale = $service->saleBusinessMinFromSalePrice((float) $extras['sale_price']);
            } else {
                $fromSale = $service->matchingSaleAndMinFromSprice($priceFloat);
            }
            $extras['sale_price'] = $fromSale['sale_price'];
            $extras['min_price'] = $fromSale['min_price'];
            $extras['business_price'] = $fromSale['business_price'];
            $extras['push_reason'] = $extras['push_reason'] ?? 'manual / tabulator push';
            $result = $service->updateAmazonPriceUS(
                $skuForAmazon,
                $priceFloat,
                3,
                $extras !== [] ? $extras : null
            );

            // Check if the response indicates errors
            if (isset($result['errors']) && !empty($result['errors'])) {
                // Save error status
                $this->saveSpriceStatus($statusSku, 'error');
                
                // Log the error for debugging
                Log::error('Amazon price update failed', [
                    'status_sku' => $statusSku,
                    'amazon_api_sku' => $skuForAmazon,
                    'asin_param' => $asinParam,
                    'price' => $priceFloat,
                    'sale_price' => $extras['sale_price'] ?? null,
                    'min_price' => $extras['min_price'] ?? null,
                    'max_price' => $extras['max_price'] ?? null,
                    'business_price' => $extras['business_price'] ?? null,
                    'errors' => $result['errors']
                ]);
                
                return response()->json($result);
            }

            // Min is already on the main purchasable_offer patch. Do not send a second
            // PRODUCT-type merge — that can wipe Sale / Business / Min.
            $updateMinPriceConstraint = $request->boolean('update_amazon_min_price');
            $resolvedMin = isset($result['min_price'])
                ? (float) $result['min_price']
                : (float) ($extras['min_price'] ?? 0);
            $minPriceResult = null;

            Log::info('Checking Amazon min price update parameter', [
                'update_amazon_min_price_param' => $updateMinPriceConstraint,
                'raw_param' => $request->input('update_amazon_min_price'),
                'sku' => $skuForAmazon,
                'price' => $priceFloat,
                'sale_price' => $result['sale_price'] ?? $extras['sale_price'] ?? null,
                'business_price' => $result['business_price'] ?? $extras['business_price'] ?? null,
                'min_price' => $resolvedMin,
            ]);

            if ($updateMinPriceConstraint) {
                Log::info('Amazon min price included in offer patch (no separate PRODUCT patch)', [
                    'sku' => $skuForAmazon,
                    'our_price' => $priceFloat,
                    'sale_price' => $result['sale_price'] ?? $extras['sale_price'] ?? null,
                    'min_price' => $resolvedMin,
                ]);
                $minPriceResult = [
                    'ok' => true,
                    'min_price' => $resolvedMin,
                    'included_in_offer_patch' => true,
                ];
            }

            // Check if we should push to Shopify (default true for backward compatibility)
            $pushShopify = $request->input('push_shopify', true);
            
            $saleBaseForDefaults = isset($result['sale_price'])
                ? (float) $result['sale_price']
                : (float) ($extras['sale_price'] ?? $priceFloat);
            $pushedOffer = AmazonSpApiService::computeSaleBusinessMin($saleBaseForDefaults);
            $responseData = array_merge(is_array($result) ? $result : [], [
                'amazon_api_sku' => $skuForAmazon,
                'asin_used' => $asinParam !== '' ? strtoupper(str_replace([' ', "\xc2\xa0"], '', $asinParam)) : null,
                'our_price' => $priceFloat,
                'sale_price' => $pushedOffer['sale_price'],
                'min_price' => $result['min_price'] ?? $pushedOffer['min_price'],
                'max_price' => $result['max_price']
                    ?? AmazonSpApiService::maximumFromSale($saleBaseForDefaults, $priceFloat),
                'business_price' => $result['business_price'] ?? $pushedOffer['business_price'],
            ]);

            if ($minPriceResult !== null) {
                $responseData['min_price_push'] = $minPriceResult;
            }

            if ($pushShopify) {
                // Match Pricing Master CVR Shopify B2C behavior exactly by routing through
                // CvrMasterController::pushPriceToAmazon(marketplace=shopifyb2c).
                Log::info('applyAmazonPrice: About to push to Shopify', [
                    'sku' => $statusSku !== '' ? $statusSku : strtoupper(trim($skuForAmazon)),
                    'price_being_sent' => $priceFloat,
                    'price_original_from_request' => $price
                ]);
                
                $shopifyPush = $this->pushShopifyB2CViaCvrController(
                    $statusSku !== '' ? $statusSku : strtoupper(trim($skuForAmazon)),
                    $priceFloat
                );
                
                // Save status based on Shopify push result - only mark as pushed if Shopify succeeds
                $this->saveSpriceStatus(
                    $statusSku,
                    ($shopifyPush['ok'] ?? false) ? 'pushed' : 'error',
                    ($shopifyPush['ok'] ?? false) ? $saleBaseForDefaults : null
                );
                
                // Save Shopify status separately
                $this->saveShopifyStatus($statusSku, ($shopifyPush['ok'] ?? false) ? 'pushed' : 'error');
                
                Log::info('Amazon price update successful with Shopify', [
                    'status_sku' => $statusSku,
                    'amazon_api_sku' => $skuForAmazon,
                    'asin_param' => $asinParam,
                    'price' => $priceFloat,
                    'shopify_push_ok' => $shopifyPush['ok'] ?? false,
                    'shopify_push_message' => $shopifyPush['message'] ?? null,
                ]);
                
                $responseData['shopify_push'] = $shopifyPush;
                $responseData['S_STATUS'] = ($shopifyPush['ok'] ?? false) ? 'pushed' : 'error';
            } else {
                // Only save Amazon status when Shopify is skipped
                $this->saveSpriceStatus($statusSku, 'pushed', $saleBaseForDefaults);
                
                Log::info('Amazon price update successful (Shopify skipped)', [
                    'status_sku' => $statusSku,
                    'amazon_api_sku' => $skuForAmazon,
                    'asin_param' => $asinParam,
                    'price' => $priceFloat,
                ]);
                
                $responseData['SPRICE_STATUS'] = 'pushed';
            }

            $listingPrice = (float) ($pushedOffer['sale_price'] ?? $saleBaseForDefaults);
            if ($listingPrice < 0.01) {
                $listingPrice = $priceFloat;
            }
            $responseData['price'] = null;
            $responseData['price_pulled'] = false;
            try {
                $pulled = app(AmazonPushedPricePullService::class)->confirmAfterPush(
                    $statusSku !== '' ? $statusSku : strtoupper(trim($skuForAmazon)),
                    $skuForAmazon,
                    $listingPrice
                );
                if (! empty($pulled['from_live']) && ($pulled['price'] ?? 0) > 0) {
                    $responseData['price'] = $pulled['price'];
                    $responseData['price_pulled'] = true;
                }
            } catch (\Throwable $e) {
                Log::warning('Failed to pull Amazon Price column after push', [
                    'sku' => $statusSku,
                    'error' => $e->getMessage(),
                ]);
            }
            
            return response()->json($responseData);
        } catch (\Exception $e) {
            // Save error status
            $this->saveSpriceStatus($statusSku, 'error');
            Log::error('Exception in applyAmazonPrice', [
                'status_sku' => $statusSku,
                'amazon_api_sku' => $skuForAmazon,
                'price' => $priceFloat,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'errors' => [[
                    'code' => 'Exception',
                    'message' => 'An error occurred: ' . $e->getMessage()
                ]]
            ], 500);
        }
    }

    /**
     * Queue Amazon Push Prc jobs (background). Appends if a job is already running.
     */
    public function queueAmazonPushPrc(Request $request, AmazonPushPrcJobStore $store): JsonResponse
    {
        $items = $request->input('items', []);
        if (! is_array($items) || $items === []) {
            return response()->json(['success' => false, 'message' => 'No items to push'], 400);
        }

        $tasks = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $tasks[] = [
                'sku' => $item['sku'] ?? null,
                'asin' => $item['asin'] ?? null,
                'std' => $item['std'] ?? $item['price'] ?? null,
                'sale' => $item['sale'] ?? $item['sale_price'] ?? null,
                'max' => $item['max'] ?? $item['max_price'] ?? null,
                'min' => $item['min'] ?? $item['min_price'] ?? null,
                'business' => $item['business'] ?? $item['business_price'] ?? null,
                'effective' => $item['effective'] ?? null,
                'prmt' => $item['prmt'] ?? $item['prmt_pct'] ?? 0,
                'cpn' => $item['cpn'] ?? $item['cpn_pct'] ?? 0,
                'cvr_disc' => $item['cvr_disc'] ?? $item['cvrDisc'] ?? 0,
                'clearance' => ! empty($item['clearance']),
                // Manual "Push S PRC" button: push even when Price already equals S PRC.
                'force' => ! empty($item['force']),
            ];
        }

        $tasks = $this->dropPushPrcTasksAlreadyAtListingPrice($tasks, $store);
        $blocked = 0;
        $freshJob = ! $store->isActive($store->load());
        if ($request->boolean('retry_failed') || $freshJob) {
            $retrySkus = [];
            foreach ($tasks as $task) {
                $retrySkus[] = (string) ($task['sku'] ?? '');
            }
            $store->forgetBlocked($retrySkus);
        } else {
            $beforeBlock = count($tasks);
            $tasks = $store->dropBlockedTasks($tasks, $store->mergeFailedBlock($store->load()));
            $blocked = $beforeBlock - count($tasks);
        }
        $store->compactDuplicateSkus();
        $store->markPendingAlreadyAtListingPrice();
        if ($tasks === []) {
            $api = $store->toApiResponse($store->load());

            return response()->json(array_merge($api, [
                'success' => true,
                'mode' => 'noop',
                'worker_spawned' => false,
                'message' => $blocked > 0
                    ? 'Nothing new to queue — Amazon already rejected this S PRC. Push the row again to retry.'
                    : 'Nothing new to queue — Price already equals S PRC (blue triangle only).',
            ]));
        }

        $ready = 0;
        foreach ($tasks as $task) {
            $sku = trim((string) ($task['sku'] ?? ''));
            $std = is_numeric($task['std'] ?? null) ? (float) $task['std'] : 0.0;
            if ($sku !== '' && $std > 0) {
                $ready++;
            }
        }

        $result = $store->createOrAppend($tasks);
        $state = $result['state'];
        $mode = $result['mode'];
        if ((int) ($state['total'] ?? 0) === 0) {
            return response()->json([
                'success' => false,
                'message' => $ready > 0
                    ? 'Nothing queued — this S PRC is blocked after a failed Amazon push. Push the row again to retry.'
                    : 'No valid push items (need SKU + Std > 0)',
            ], 400);
        }

        $this->amazonPushPrcReleaseUniqueJobLock();
        $spawned = $this->spawnAmazonPushPrcWorker();
        if (! $spawned) {
            try {
                RunAmazonPushPrcJob::dispatch();
                Log::warning('Amazon Push Prc sync spawn failed — fell back to queue dispatch');
            } catch (\Throwable $e) {
                Log::error('Amazon Push Prc queue dispatch also failed', ['error' => $e->getMessage()]);
            }
        }

        $store->update(function (array $s) use ($spawned, $mode) {
            $s['worker_spawned_at'] = now()->toDateTimeString();
            if ($mode === 'append') {
                $s['last_message'] = $spawned
                    ? ('Appended — worker continuing ('.$s['total'].' total)…')
                    : ('Appended — waiting for worker ('.$s['total'].' total)');
            } else {
                $s['last_message'] = $spawned
                    ? ('Worker started — pushing '.$s['total'].' SKU(s)…')
                    : ('Queued — waiting for worker (run: php artisan amazon:push-prc-run --sync)');
            }

            return $s;
        });

        $api = $store->toApiResponse($store->load());

        return response()->json(array_merge($api, [
            'success' => true,
            'mode' => $mode,
            'worker_spawned' => $spawned,
            'message' => $mode === 'append'
                ? ('Added to running Push Prc queue ('.$api['total'].' total).')
                : ('Push Prc started in background ('.$api['total'].' SKU(s)). You can refresh or queue more.'),
        ]));
    }

    public function amazonPushPrcJobStatus(AmazonPushPrcJobStore $store): JsonResponse
    {
        $state = $store->load();

        // No worker holds the lock but a task is still 'pushing' = a worker died mid-push. Recover it (retry / fail)
        // so the job can finish instead of staying "running" with a frozen task for hours.
        if ($store->isActive($state) && ! $this->amazonPushPrcRunnerLockHeld()) {
            foreach ($state['tasks'] ?? [] as $task) {
                if (is_array($task) && (string) ($task['status'] ?? '') === 'pushing') {
                    $state = $store->recoverOrphanedPushing();
                    $this->amazonPushPrcReleaseUniqueJobLock();
                    $this->spawnAmazonPushPrcWorker();
                    break;
                }
            }
        }

        if ($store->isActive($state) && $this->amazonPushPrcLooksStuck($state) && ! $this->amazonPushPrcRunnerLockHeld()) {
            $this->amazonPushPrcReleaseUniqueJobLock();
            $kicked = $this->spawnAmazonPushPrcWorker();
            $store->update(function (array $s) use ($kicked) {
                $s['last_message'] = $kicked
                    ? 'Worker re-started after stall — continuing Push Prc…'
                    : 'Push Prc stalled — could not start worker. Cancel and retry, or run: php artisan amazon:push-prc-run --sync';
                $s['worker_spawned_at'] = now()->toDateTimeString();

                return $s;
            });
            $state = $store->load();
        }

        return response()->json($store->toApiResponse($state));
    }

    public function cancelAmazonPushPrc(AmazonPushPrcJobStore $store): JsonResponse
    {
        $job = $store->forceStop('Cancelled by user.');
        $this->amazonPushPrcReleaseUniqueJobLock();

        return response()->json(array_merge($store->toApiResponse($job), [
            'success' => true,
            'message' => 'Push Prc cancelled.',
        ]));
    }

    /**
     * After Push Prc, pull live Amazon Price for only the SKUs that were pushed.
     */
    public function pullPushedPricesNow(Request $request): JsonResponse
    {
        $skus = $request->input('skus', []);
        if (! is_array($skus) || $skus === []) {
            return response()->json(['success' => false, 'message' => 'skus required'], 422);
        }

        $results = app(AmazonPushedPricePullService::class)->pullSkusNow($skus);
        $ok = count(array_filter($results, static fn ($r) => ! empty($r['success'])));

        return response()->json([
            'success' => $ok > 0,
            'ok_count' => $ok,
            'fail_count' => count($results) - $ok,
            'results' => $results,
        ]);
    }

    /**
     * Blue triangle only: drop SKUs whose live listing Price already equals target S PRC.
     *
     * @param  list<array<string, mixed>>  $tasks
     * @return list<array<string, mixed>>
     */
    private function dropPushPrcTasksAlreadyAtListingPrice(array $tasks, AmazonPushPrcJobStore $store): array
    {
        $skus = [];
        foreach ($tasks as $task) {
            $sku = strtoupper(trim((string) ($task['sku'] ?? '')));
            if ($sku !== '') {
                $skus[] = $sku;
            }
        }
        $skus = array_values(array_unique($skus));
        if ($skus === []) {
            return [];
        }

        $priceBySku = $store->listingPricesForSkus($skus);

        $out = [];
        foreach ($tasks as $task) {
            $sku = strtoupper(trim((string) ($task['sku'] ?? '')));
            $target = $task['effective'] ?? $task['sale'] ?? $task['std'] ?? 0;
            $live = $priceBySku[$sku] ?? 0.0;
            if (empty($task['force']) && AmazonSpApiService::listingPriceMatchesSprice($live, $target)) {
                continue;
            }
            $out[] = $task;
        }

        return $out;
    }

    private function spawnAmazonPushPrcWorker(): bool
    {
        try {
            if ($this->amazonPushPrcRunnerLockHeld()) {
                return true;
            }
            $php = PHP_BINARY ?: 'php';
            if (stripos($php, 'fpm') !== false || stripos($php, 'cgi') !== false) {
                $cli = trim((string) shell_exec('command -v php 2>/dev/null'));
                if ($cli !== '') {
                    $php = $cli;
                }
            }
            $artisan = base_path('artisan');
            $log = storage_path('logs/amazon-push-prc.log');
            if (stripos(PHP_OS_FAMILY, 'Windows') === 0) {
                pclose(popen('start /B '.escapeshellarg($php).' '.escapeshellarg($artisan).' amazon:push-prc-run --sync', 'r'));

                return true;
            }

            $cmd = 'nohup '.escapeshellarg($php).' '.escapeshellarg($artisan)
                .' amazon:push-prc-run --sync >> '.escapeshellarg($log).' 2>&1 &';
            exec($cmd);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Amazon Push Prc spawn failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    private function amazonPushPrcRunnerLockHeld(): bool
    {
        $lockPath = storage_path('app/amazon-push-prc/runner.lock');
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
    private function amazonPushPrcLooksStuck(array $state): bool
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

    private function amazonPushPrcReleaseUniqueJobLock(): void
    {
        try {
            Cache::lock('laravel_unique_job:'.RunAmazonPushPrcJob::class.':amazon-push-prc')->forceRelease();
        } catch (\Throwable) {
            // best-effort
        }
    }

    /**
     * Push price to Shopify B2C independently
     */
    public function pushShopifyB2CPrice(Request $request)
    {
        $sku = strtoupper(trim(str_replace("\xc2\xa0", ' ', (string) $request->input('sku', ''))));
        $price = $request->input('price');
        
        // Log request
        Log::info('pushShopifyB2CPrice: Request received', [
            'sku' => $sku,
            'price' => $price
        ]);
        
        if ($sku === '') {
            return response()->json([
                'errors' => [['code' => 'InvalidInput', 'message' => 'SKU is required.']]
            ], 400);
        }
        
        if ($price === null || $price === '') {
            return response()->json([
                'errors' => [['code' => 'InvalidInput', 'message' => 'Price is required.']]
            ], 400);
        }
        
        $priceFloat = is_numeric($price) ? (float) $price : null;
        
        if ($priceFloat === null || $priceFloat <= 0 || $priceFloat < 0.01 || $priceFloat > 999999.99) {
            return response()->json([
                'errors' => [['code' => 'InvalidInput', 'message' => 'Price must be between $0.01 and $999,999.99.']]
            ], 400);
        }
        
        $priceFloat = round($priceFloat, 2);
        
        try {
            $shopifyPush = $this->pushShopifyB2CViaCvrController($sku, $priceFloat);
            
            // Save Shopify status separately
            $this->saveShopifyStatus($sku, ($shopifyPush['ok'] ?? false) ? 'pushed' : 'error');
            
            Log::info('Shopify B2C price push result', [
                'sku' => $sku,
                'price' => $priceFloat,
                'shopify_push_ok' => $shopifyPush['ok'] ?? false,
                'shopify_push_message' => $shopifyPush['message'] ?? null,
            ]);
            
            return response()->json([
                'shopify_push' => $shopifyPush,
                'price' => $priceFloat,
                'S_STATUS' => ($shopifyPush['ok'] ?? false) ? 'pushed' : 'error',
            ]);
        } catch (\Exception $e) {
            $this->saveShopifyStatus($sku, 'error');
            Log::error('Exception in pushShopifyB2CPrice', [
                'sku' => $sku,
                'price' => $priceFloat,
                'error' => $e->getMessage()
            ]);
            return response()->json([
                'errors' => [['code' => 'Exception', 'message' => 'An error occurred: ' . $e->getMessage()]]
            ], 500);
        }
    }

    /**
     * Save Shopify status to database
     */
    private function saveShopifyStatus($sku, $status)
    {
        try {
            $amazonDataView = AmazonDataView::firstOrNew(['sku' => $sku]);
            $existing = is_array($amazonDataView->value) ? $amazonDataView->value : (json_decode($amazonDataView->value ?? '{}', true) ?? []);
            if (!is_array($existing)) $existing = [];
            $existing['S_STATUS'] = $status;
            $existing['S_STATUS_UPDATED_AT'] = now()->toDateTimeString();
            $amazonDataView->value = $existing;
            $amazonDataView->save();
            Log::info('Shopify status saved', ['sku' => $sku, 'status' => $status]);
        } catch (\Exception $e) {
            Log::error('Failed to save Shopify status', ['sku' => $sku, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Push price to ProLightSounds (PLS) Shopify store
     */
    public function pushPlsPrice(Request $request)
    {
        $sku = strtoupper(trim(str_replace("\xc2\xa0", ' ', (string) $request->input('sku', ''))));
        $price = $request->input('price');
        
        Log::info('pushPlsPrice: Request received', [
            'sku' => $sku,
            'price' => $price
        ]);
        
        if ($sku === '') {
            return response()->json([
                'errors' => [['code' => 'InvalidInput', 'message' => 'SKU is required.']]
            ], 400);
        }
        
        if ($price === null || $price === '') {
            return response()->json([
                'errors' => [['code' => 'InvalidInput', 'message' => 'Price is required.']]
            ], 400);
        }
        
        $priceFloat = is_numeric($price) ? (float) $price : null;
        
        if ($priceFloat === null || $priceFloat <= 0 || $priceFloat < 0.01 || $priceFloat > 999999.99) {
            return response()->json([
                'errors' => [['code' => 'InvalidInput', 'message' => 'Price must be between $0.01 and $999,999.99.']]
            ], 400);
        }
        
        $priceFloat = round($priceFloat, 2);
        
        try {
            $plsPush = $this->pushPlsViaCvrController($sku, $priceFloat);
            
            // Save PLS status separately
            $this->savePlsStatus($sku, ($plsPush['ok'] ?? false) ? 'pushed' : 'error');
            
            Log::info('ProLightSounds price push result', [
                'sku' => $sku,
                'price' => $priceFloat,
                'pls_push_ok' => $plsPush['ok'] ?? false,
                'pls_push_message' => $plsPush['message'] ?? null,
            ]);
            
            return response()->json([
                'pls_push' => $plsPush,
                'PLS_STATUS' => ($plsPush['ok'] ?? false) ? 'pushed' : 'error',
            ]);
        } catch (\Exception $e) {
            $this->savePlsStatus($sku, 'error');
            Log::error('Exception in pushPlsPrice', [
                'sku' => $sku,
                'price' => $priceFloat,
                'error' => $e->getMessage()
            ]);
            return response()->json([
                'errors' => [['code' => 'Exception', 'message' => 'An error occurred: ' . $e->getMessage()]]
            ], 500);
        }
    }

    /**
     * Push price to ProLightSounds via CVR Master Controller
     */
    private function pushPlsViaCvrController(string $sku, float $price): array
    {
        try {
            $req = Request::create('/cvr-master-push-price', 'POST', [
                'sku' => strtoupper(trim($sku)),
                'price' => round($price, 2),
                'marketplace' => 'pls',
            ]);

            $res = app(CvrMasterController::class)->pushPriceToAmazon($req);
            $http = method_exists($res, 'getStatusCode') ? (int) $res->getStatusCode() : 200;
            $payload = [];
            if (method_exists($res, 'getContent')) {
                $raw = $res->getContent();
                if (is_string($raw) && $raw !== '') {
                    $decoded = json_decode($raw, true);
                    $payload = is_array($decoded) ? $decoded : [];
                }
            }
            if ($payload === [] && method_exists($res, 'getData')) {
                $d = $res->getData(true);
                $payload = is_array($d) ? $d : (is_object($d) ? json_decode(json_encode($d), true) : []);
            }
            $ok = !empty($payload['success']);
            if ($http >= 400) {
                $ok = false;
            }

            return [
                'ok' => $ok,
                'message' => $payload['message'] ?? ($ok ? 'ProLightSounds push successful.' : 'ProLightSounds push failed.'),
                'status_code' => $http,
                'errors' => $payload['errors'] ?? null,
                'data' => $payload['data'] ?? null,
            ];
        } catch (\Throwable $e) {
            Log::error('Amazon tab -> PLS push exception', [
                'sku' => $sku,
                'price' => $price,
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'message' => 'ProLightSounds push exception: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Save ProLightSounds status to database
     */
    private function savePlsStatus($sku, $status)
    {
        try {
            $amazonDataView = AmazonDataView::firstOrNew(['sku' => $sku]);
            $existing = is_array($amazonDataView->value) ? $amazonDataView->value : (json_decode($amazonDataView->value ?? '{}', true) ?? []);
            if (!is_array($existing)) $existing = [];
            $existing['PLS_STATUS'] = $status;
            $existing['PLS_STATUS_UPDATED_AT'] = now()->toDateTimeString();
            $amazonDataView->value = $existing;
            $amazonDataView->save();
            Log::info('PLS status saved', ['sku' => $sku, 'status' => $status]);
        } catch (\Exception $e) {
            Log::error('Failed to save PLS status', ['sku' => $sku, 'error' => $e->getMessage()]);
        }
    }

    /**
     * US retail ASINs are commonly "B" + nine alphanumeric characters (avoids treating arbitrary 10-char SKUs as ASINs).
     */
    private function looksLikeTypicalRetailAsin(string $s): bool
    {
        $n = strtoupper(str_replace([' ', "\xc2\xa0"], '', trim($s)));

        return (bool) preg_match('/^B[0-9A-Z]{9}$/', $n);
    }

    /**
     * Resolve seller SKU from `amazon_datsheets` using the ASIN column (case-insensitive, spaces stripped).
     */
    private function sellerSkuFromAmazonDatasheetByAsin(string $asinLike, ?string $preferredSku = null): ?string
    {
        $n = strtoupper(str_replace([' ', "\xc2\xa0"], '', trim($asinLike)));
        if ($n === '' || strlen($n) !== 10 || ! ctype_alnum($n)) {
            return null;
        }

        $rows = AmazonDatasheet::query()
            ->whereRaw('UPPER(REPLACE(TRIM(COALESCE(asin, "")), " ", "")) = ?', [$n])
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->orderBy('id')
            ->get();

        return AmazonDatasheet::sellerSkuFromAsinRows($rows, $preferredSku);
    }

    /**
     * Match Product Master / grid key to `amazon_datsheets.sku` (spaces + case insensitive) and return the stored MSKU string.
     */
    private function sellerSkuFromAmazonDatasheetByProductKey(string $productOrGridSku): ?string
    {
        return AmazonDatasheet::resolveSellerMskuByProductKey($productOrGridSku);
    }

    /**
     * True when MSKU from an ASIN datasheet row is the same listing as the grid child (spaces / case insensitive).
     */
    private function datasheetMskuMatchesChildSku(string $mskuFromAsinRow, string $rawChildSku): bool
    {
        $a = strtoupper(str_replace([' ', "\xc2\xa0"], '', trim($mskuFromAsinRow)));
        $b = strtoupper(str_replace([' ', "\xc2\xa0"], '', trim($rawChildSku)));
        if ($a === $b) {
            return true;
        }
        $spacedEq = strtoupper(preg_replace('/\s+/u', ' ', trim($mskuFromAsinRow)))
            === strtoupper(preg_replace('/\s+/u', ' ', trim($rawChildSku)));
        if ($spacedEq) {
            return true;
        }
        $fromKey = $this->sellerSkuFromAmazonDatasheetByProductKey($rawChildSku);
        if ($fromKey !== null && $fromKey !== '') {
            $k = strtoupper(str_replace([' ', "\xc2\xa0"], '', trim($fromKey)));

            return $k === $a;
        }

        return false;
    }

    /**
     * Use CVR controller's Shopify B2C push flow so Amazon tabulator and pricing-master-cvr stay aligned.
     */
    private function pushShopifyB2CViaCvrController(string $sku, float $price): array
    {
        try {
            $req = Request::create('/cvr-master-push-price', 'POST', [
                'sku' => strtoupper(trim($sku)),
                'price' => round($price, 2),
                'marketplace' => 'shopifyb2c',
            ]);

            $res = app(CvrMasterController::class)->pushPriceToAmazon($req);
            $http = method_exists($res, 'getStatusCode') ? (int) $res->getStatusCode() : 200;
            $payload = [];
            if (method_exists($res, 'getContent')) {
                $raw = $res->getContent();
                if (is_string($raw) && $raw !== '') {
                    $decoded = json_decode($raw, true);
                    $payload = is_array($decoded) ? $decoded : [];
                }
            }
            if ($payload === [] && method_exists($res, 'getData')) {
                $d = $res->getData(true);
                $payload = is_array($d) ? $d : (is_object($d) ? json_decode(json_encode($d), true) : []);
            }
            $ok = !empty($payload['success']);
            if ($http >= 400) {
                $ok = false;
            }

            return [
                'ok' => $ok,
                'message' => $payload['message'] ?? ($ok ? 'Shopify B2C push successful.' : 'Shopify B2C push failed.'),
                'status_code' => $http,
                'errors' => $payload['errors'] ?? null,
                'data' => $payload['data'] ?? null,
            ];
        } catch (\Throwable $e) {
            Log::error('Amazon tab -> CVR Shopify B2C push exception', [
                'sku' => $sku,
                'price' => $price,
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'message' => 'Shopify B2C push exception: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Save SPRICE status to database
     * Status: 'pushed', 'applied', 'error'
     */
    private function saveSpriceStatus($sku, $status, ?float $canonicalPrice = null)
    {
        try {
            $amazonDataView = AmazonDataView::firstOrNew(['sku' => $sku]);
            
            // Decode value column safely
            $existing = is_array($amazonDataView->value)
                ? $amazonDataView->value
                : (json_decode($amazonDataView->value ?? '{}', true) ?? []);
            
            // Save status
            $existing['SPRICE_STATUS'] = $status;
            $existing['SPRICE_STATUS_UPDATED_AT'] = now()->toDateTimeString();
            if ($status === 'pushed' && $canonicalPrice !== null && $canonicalPrice > 0) {
                $existing = AmazonSpApiService::stampPushedSaleBusinessMin($existing, $canonicalPrice);
                $existing['PUSH_PRC_STATUS'] = 'pushed';
                $existing['PUSH_PRC_VALUE'] = round($canonicalPrice, 2);
                $existing['PUSH_PRC_PUSHED_AT'] = now()->toDateTimeString();
            } elseif ($status === 'error') {
                $existing = AmazonSpApiService::stampPushError($existing, 'Amazon push failed');
            }
            
            $amazonDataView->value = $existing;
            $amazonDataView->save();
            
            Log::info('SPRICE status saved', ['sku' => $sku, 'status' => $status]);
        } catch (\Exception $e) {
            Log::error('Failed to save SPRICE status', [
                'sku' => $sku,
                'status' => $status,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Update SPRICE status manually
     */
    public function updateSpriceStatus(Request $request)
    {
        $request->validate([
            'sku' => 'required|string',
            'status' => 'required|in:pushed,applied,error'
        ]);

        $sku = strtoupper(trim($request->input('sku')));
        $status = $request->input('status');

        $this->saveSpriceStatus($sku, $status);

        return response()->json([
            'success' => true,
            'message' => 'Status updated successfully',
            'status' => $status
        ]);
    }

    /**
     * Dil vs PRMT → save SPRICE → push Amazon Listings API (only changed prices).
     * Body: { skus?: string[], dry_run?: bool, sleep_ms?: int }
     * Empty/missing skus = all listed candidates (same as cron).
     */
    public function pushAmazonDilPrmt(Request $request, AmazonDilPrmtAutoPushService $service)
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $dryRun = $request->boolean('dry_run');
        $sleepMs = max(0, (int) $request->input('sleep_ms', 250));
        $skusIn = $request->input('skus');
        $onlySkus = null;
        if (is_array($skusIn) && $skusIn !== []) {
            $onlySkus = array_values(array_filter(array_map(
                static fn ($s) => strtoupper(trim((string) $s)),
                $skusIn
            )));
        }

        $summary = $service->run(
            dryRun: $dryRun,
            skipPush: $dryRun,
            limit: null,
            sleepMs: $sleepMs,
            onlySkus: $onlySkus,
            logger: null,
            pushAll: $request->boolean('push_all')
        );

        $stats = $summary['stats'] ?? [];

        return response()->json([
            'success' => true,
            'message' => sprintf(
                'Dil vs PRMT: applied %d, pushed %d, unchanged %d, failed %d',
                (int) ($stats['applied'] ?? 0),
                (int) ($stats['pushed'] ?? 0),
                (int) ($stats['skipped_unchanged'] ?? 0),
                (int) ($stats['push_failed'] ?? 0)
            ),
            'stats' => $stats,
        ]);
    }

    /**
     * Push CPN%: CVR vs CPN rules → snap to Amazon coupons 5%/10% (1/day) → Listings our_price.
     * Empty/missing skus = all listed candidates (same as cron). Only changed prices are pushed.
     */
    public function pushAmazonCvrCpn(Request $request, AmazonCvrCpnAutoPushService $service)
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $dryRun = $request->boolean('dry_run');
        $sleepMs = max(0, (int) $request->input('sleep_ms', 250));
        $skusIn = $request->input('skus');
        $onlySkus = null;
        if (is_array($skusIn) && $skusIn !== []) {
            $onlySkus = array_values(array_filter(array_map(
                static fn ($s) => strtoupper(trim((string) $s)),
                $skusIn
            )));
        }

        $summary = $service->run(
            dryRun: $dryRun,
            skipPush: $dryRun,
            limit: null,
            sleepMs: $sleepMs,
            onlySkus: $onlySkus,
            logger: null,
            pushAll: $request->boolean('push_all')
        );

        $stats = $summary['stats'] ?? [];

        return response()->json([
            'success' => true,
            'message' => sprintf(
                'CVR vs CPN: applied %d, pushed %d, unchanged %d, 1/day skipped %d, failed %d',
                (int) ($stats['applied'] ?? 0),
                (int) ($stats['pushed'] ?? 0),
                (int) ($stats['skipped_unchanged'] ?? 0),
                (int) ($stats['skipped_one_per_day'] ?? 0),
                (int) ($stats['push_failed'] ?? 0)
            ),
            'stats' => $stats,
        ]);
    }

    /**
     * Default CVR% slabs → Disc% for Amazon tabulator CVR Disc. column.
     * Separate store from PEF / Cpn% (pef_cvr_vs_cpn).
     * No 0% CVR slab — CVR ≤ 0 maps to 0 Disc%.
     *
     * @return list<array{key:string,label:string,disc:float|int}>
     */
    private function amazonDefaultCvrDiscRules(): array
    {
        return [
            ['key' => '0.01-1', 'label' => '0.01–1%', 'disc' => 9],
            ['key' => '1-1.5', 'label' => '1–1.5%', 'disc' => 8],
            ['key' => '1.5-2', 'label' => '1.5–2%', 'disc' => 7],
            ['key' => '2-3', 'label' => '2–3%', 'disc' => 6],
            ['key' => '3-4', 'label' => '3–4%', 'disc' => 5],
            ['key' => '4-5', 'label' => '4–5%', 'disc' => 4],
            ['key' => '5-6', 'label' => '5–6%', 'disc' => 3],
            ['key' => '6-6.5', 'label' => '6–6.5%', 'disc' => 2],
            ['key' => '6.5-7', 'label' => '6.5–7%', 'disc' => 1],
            ['key' => 'gt-7', 'label' => '> 7%', 'disc' => 0],
        ];
    }

    /**
     * Load Amazon CVR Disc rules (channel amazon_cvr_vs_disc) — independent of Cpn% / pef_cvr_vs_cpn.
     */
    public function amazonCvrDiscRules()
    {
        $defaults = $this->amazonDefaultCvrDiscRules();
        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', 'amazon_cvr_vs_disc')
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
            $raw = $byKey[$k]['disc'] ?? $byKey[$k]['cpn'] ?? null;
            $disc = is_numeric($raw) ? (float) $raw : $def['disc'];
            $rules[] = [
                'key' => $k,
                'label' => $def['label'],
                'disc' => $disc,
            ];
        }

        return response()->json([
            'success' => true,
            'is_default' => false,
            'rules' => $rules,
        ]);
    }

    /**
     * Persist Amazon CVR Disc rules (does not touch Cpn% / pef_cvr_vs_cpn).
     */
    public function amazonCvrDiscSaveRules(Request $request)
    {
        $defaults = $this->amazonDefaultCvrDiscRules();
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
            $raw = $byKey[$k]['disc'] ?? $byKey[$k]['cpn'] ?? null;
            $disc = is_numeric($raw) ? round((float) $raw, 2) : (float) $def['disc'];
            if ($disc < 0) {
                $disc = 0;
            }
            $rules[] = [
                'key' => $k,
                'label' => $def['label'],
                'disc' => $disc,
            ];
        }

        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => 'amazon_cvr_vs_disc'],
            ['visibility' => $rules, 'column_order' => array_column($rules, 'key')]
        );

        return response()->json(['success' => true, 'rules' => $rules]);
    }

    /**
     * Default Review count slabs → Disc% for Amazon tabulator Rev Disc. column.
     * 1–2 and 2–3 take 4%. Review count at or above max (4) never takes a discount.
     *
     * @return list<array{key:string,min:int,max:int,label:string,disc:float|int}>
     */
    private function amazonDefaultReviewDiscRules(): array
    {
        return [
            ['key' => '1-2', 'min' => 1, 'max' => 2, 'label' => '1–2', 'disc' => 4],
            ['key' => '2-3', 'min' => 2, 'max' => 3, 'label' => '2–3', 'disc' => 4],
        ];
    }

    /**
     * @param  mixed  $incoming
     * @return list<array{key:string,min:int,max:int,label:string,disc:float}>
     */
    private function amazonNormalizeReviewDiscRules($incoming): array
    {
        if (! is_array($incoming)) {
            return $this->amazonDefaultReviewDiscRules();
        }

        $items = $incoming;
        if (isset($incoming['rules']) && is_array($incoming['rules'])) {
            $items = $incoming['rules'];
        }

        $rules = [];
        foreach ($items as $item) {
            if (! is_array($item) || (isset($item['max_reviews']) && ! isset($item['min']) && ! isset($item['key']))) {
                continue;
            }
            $min = isset($item['min']) && is_numeric($item['min']) ? (int) $item['min'] : null;
            $max = isset($item['max']) && is_numeric($item['max']) ? (int) $item['max'] : null;
            if ($min === null || $max === null) {
                $key = (string) ($item['key'] ?? '');
                if (preg_match('/^(\d+)\s*-\s*(\d+)$/', $key, $m)) {
                    $min = (int) $m[1];
                    $max = (int) $m[2];
                }
            }
            if ($min === null || $max === null) {
                continue;
            }
            if ($min < 0) {
                $min = 0;
            }
            if ($max < $min) {
                [$min, $max] = [$max, $min];
            }
            $disc = isset($item['disc']) && is_numeric($item['disc'])
                ? $this->amazonClampPromoDisc((float) $item['disc'])
                : 0.0;
            $rules[] = [
                'key' => $min.'-'.$max,
                'min' => $min,
                'max' => $max,
                'label' => $min.'–'.$max,
                'disc' => $disc,
            ];
        }

        usort($rules, static function ($a, $b) {
            return ($a['min'] <=> $b['min']) ?: ($a['max'] <=> $b['max']);
        });

        return $rules !== [] ? $rules : $this->amazonDefaultReviewDiscRules();
    }

    private function amazonReviewDiscMaxFromSaved($saved): int
    {
        if (is_array($saved) && isset($saved['max_reviews']) && is_numeric($saved['max_reviews'])) {
            $n = (int) $saved['max_reviews'];

            return $n > 0 ? $n : 4;
        }

        return 4;
    }

    private function amazonNoReviewsNoDiscountFromSaved($saved): bool
    {
        if (! is_array($saved) || ! array_key_exists('no_reviews_no_discount', $saved)) {
            return true;
        }

        return filter_var($saved['no_reviews_no_discount'], FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Load Amazon Review Disc rules (channel amazon_review_vs_disc).
     */
    public function amazonReviewDiscRules()
    {
        $defaults = $this->amazonDefaultReviewDiscRules();
        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', 'amazon_review_vs_disc')
            ->first();
        $saved = is_array($row?->visibility) ? $row->visibility : null;
        if (! is_array($saved) || $saved === []) {
            return response()->json([
                'success' => true,
                'is_default' => true,
                'max_reviews' => 4,
                'no_reviews_no_discount' => true,
                'rules' => $defaults,
            ]);
        }

        return response()->json([
            'success' => true,
            'is_default' => false,
            'max_reviews' => $this->amazonReviewDiscMaxFromSaved($saved),
            'no_reviews_no_discount' => $this->amazonNoReviewsNoDiscountFromSaved($saved),
            'rules' => $this->amazonNormalizeReviewDiscRules($saved),
        ]);
    }

    /**
     * Persist Amazon Review Disc rules (dynamic from–to review ranges + Disc%).
     */
    public function amazonReviewDiscSaveRules(Request $request)
    {
        $rules = $this->amazonNormalizeReviewDiscRules($request->input('rules'));
        $maxReviews = (int) $request->input('max_reviews', 4);
        if ($maxReviews < 1) {
            $maxReviews = 4;
        }
        $noReviewsNoDiscount = $request->exists('no_reviews_no_discount')
            ? $request->boolean('no_reviews_no_discount')
            : true;

        $payload = [
            'max_reviews' => $maxReviews,
            'no_reviews_no_discount' => $noReviewsNoDiscount,
            'rules' => $rules,
        ];

        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => 'amazon_review_vs_disc'],
            ['visibility' => $payload, 'column_order' => array_column($rules, 'key')]
        );

        return response()->json([
            'success' => true,
            'max_reviews' => $maxReviews,
            'no_reviews_no_discount' => $noReviewsNoDiscount,
            'rules' => $rules,
        ]);
    }

    /**
     * Std prc vs dil: promotional % off standard price for Dil, Age Days, CVR up/down, and Buss Discount.
     * Review ranges stay on amazon_review_vs_disc. CVR slabs stay on amazon_cvr_vs_disc.
     *
     * @return array{dil: list<array{min:float,max:float,disc:float}>, age: list<array{min:float,max:float,disc:float}>, cvr: array{down2_lt:float,down2_disc:float,down_lt:float,down_disc:float,up_gt:float,up_disc:float,up2_gt:float,up2_disc:float,flat_disc:float}, buss: list<array{min:float,max:float,disc:float}>}
     */
    private function amazonDefaultStdPrcVsDil(): array
    {
        return [
            'dil' => [
                ['min' => 0, 'max' => 0, 'disc' => 0],
                ['min' => 0.1, 'max' => 10, 'disc' => 0],
                ['min' => 10, 'max' => 25, 'disc' => 0],
                ['min' => 25, 'max' => 50, 'disc' => 0],
                ['min' => 50, 'max' => 100, 'disc' => 0],
                ['min' => 100, 'max' => 9999, 'disc' => 0],
            ],
            'age' => [
                ['min' => 0, 'max' => 30, 'disc' => 0],
                ['min' => 31, 'max' => 60, 'disc' => 0],
                ['min' => 61, 'max' => 90, 'disc' => 0],
                ['min' => 91, 'max' => 180, 'disc' => 0],
                ['min' => 181, 'max' => 365, 'disc' => 0],
                ['min' => 366, 'max' => 9999, 'disc' => 0],
            ],
            'cvr' => [
                'down2_lt' => 4,
                'down2_disc' => 0,
                'down_lt' => 7,
                'down_disc' => 0,
                'up_gt' => 10,
                'up_disc' => 0,
                'up2_gt' => 15,
                'up2_disc' => 0,
                'flat_disc' => 0,
            ],
            'buss' => [
                ['min' => 0, 'max' => 15, 'disc' => 0],
                ['min' => 15, 'max' => 50, 'disc' => 0],
                ['min' => 50, 'max' => 9999, 'disc' => 0],
            ],
            'roi' => [
                ['min' => -9999, 'max' => 0, 'disc' => 0],
                ['min' => 0, 'max' => 50, 'disc' => 0],
                ['min' => 50, 'max' => 75, 'disc' => 0],
                ['min' => 75, 'max' => 125, 'disc' => 0],
                ['min' => 125, 'max' => 9999, 'disc' => 0],
            ],
            'snroi_cap' => [],
            'lmp_reduce' => \App\Support\AmazonDilGroiRule::LMP_REDUCE_DEFAULTS,
            'clearance_snroi' => \App\Support\AmazonDilGroiRule::CLEARANCE_SNROI_DEFAULTS,
            'zero_sold_disc' => 0,
            'paused' => [],
        ];
    }

    /**
     * SNROI Cap: one row per Dil % slab with a Target SNROI %. A blank / non-numeric cap means no cap for that slab.
     *
     * @param  mixed  $incoming
     * @return list<array{min:float,max:float,cap:float|null}>
     */
    private function amazonNormalizeStdPrcSnroiCap($incoming): array
    {
        return \App\Support\StdPrcVsDilPricer::normalizeSnroiCapRules($incoming);
    }

    /**
     * @param  mixed  $incoming
     * @return list<array{min:float,max:float,disc:float}>
     */
    private function amazonNormalizeStdPrcRanges($incoming, array $fallback): array
    {
        if (! is_array($incoming)) {
            return $fallback;
        }
        $rules = [];
        foreach ($incoming as $item) {
            if (! is_array($item) || ! is_numeric($item['min'] ?? null) || ! is_numeric($item['max'] ?? null)) {
                continue;
            }
            $min = (float) $item['min'];
            $max = (float) $item['max'];
            if ($max < $min) {
                $swap = $min;
                $min = $max;
                $max = $swap;
            }
            $disc = is_numeric($item['disc'] ?? null) ? (float) $item['disc'] : 0;
            $rules[] = [
                'min' => round($min, 2),
                'max' => round($max, 2),
                'disc' => $this->amazonClampPromoDisc($disc),
            ];
        }

        return $rules !== [] ? $rules : $fallback;
    }

    /**
     * @param  mixed  $incoming
     * @return array{down2_lt:float,down2_disc:float,down_lt:float,down_disc:float,up_gt:float,up_disc:float,up2_gt:float,up2_disc:float,flat_disc:float}
     */
    private function amazonNormalizeStdPrcCvr($incoming): array
    {
        $out = $this->amazonDefaultStdPrcVsDil()['cvr'];
        if (! is_array($incoming)) {
            return $out;
        }
        $hadDown2Disc = is_numeric($incoming['down2_disc'] ?? null);
        $hadUp2Disc = is_numeric($incoming['up2_disc'] ?? null);
        foreach (['down2_lt', 'down_lt', 'up_gt', 'up2_gt'] as $key) {
            if (is_numeric($incoming[$key] ?? null) && (float) $incoming[$key] >= 0) {
                $out[$key] = round((float) $incoming[$key], 2);
            }
        }
        foreach (['down2_disc', 'down_disc', 'up_disc', 'up2_disc', 'flat_disc'] as $key) {
            if (! is_numeric($incoming[$key] ?? null)) {
                continue;
            }
            $n = (float) $incoming[$key];
            $out[$key] = $this->amazonClampPromoDisc($n);
        }
        if (! $hadDown2Disc) {
            $out['down2_disc'] = $out['down_disc'];
        }
        if (! $hadUp2Disc) {
            $out['up2_disc'] = $out['up_disc'];
        }

        return $out;
    }

    /** Disc % may be negative (raises price) or a decimal. Kept to two places, between -100 and 100. */
    private function amazonClampPromoDisc(float $disc): float
    {
        if ($disc < -100) {
            $disc = -100;
        }
        if ($disc > 100) {
            $disc = 100;
        }

        return round($disc, 2);
    }

    public function amazonStdPrcVsDilRules()
    {
        $defaults = $this->amazonDefaultStdPrcVsDil();
        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', 'amazon_std_prc_vs_dil')
            ->first();
        $saved = is_array($row?->visibility) ? $row->visibility : null;
        if (! is_array($saved) || $saved === []) {
            return response()->json([
                'success' => true,
                'is_default' => true,
                'dil' => $defaults['dil'],
                'age' => $defaults['age'],
                'cvr' => $defaults['cvr'],
                'buss' => $defaults['buss'],
                'roi' => $defaults['roi'],
                'snroi_cap' => $defaults['snroi_cap'],
                'lmp_reduce' => $defaults['lmp_reduce'],
                'clearance_snroi' => $defaults['clearance_snroi'],
                'zero_sold_disc' => $defaults['zero_sold_disc'],
                'paused' => [],
            ]);
        }

        return response()->json([
            'success' => true,
            'is_default' => false,
            'dil' => $this->amazonNormalizeStdPrcRanges($saved['dil'] ?? null, $defaults['dil']),
            'age' => $this->amazonNormalizeStdPrcRanges($saved['age'] ?? null, $defaults['age']),
            'cvr' => $this->amazonNormalizeStdPrcCvr($saved['cvr'] ?? null),
            'buss' => $this->amazonNormalizeStdPrcRanges($saved['buss'] ?? null, $defaults['buss']),
            'roi' => $this->amazonNormalizeStdPrcRanges($saved['roi'] ?? null, $defaults['roi']),
            'snroi_cap' => $this->amazonNormalizeStdPrcSnroiCap($saved['snroi_cap'] ?? null),
            'lmp_reduce' => \App\Support\AmazonDilGroiRule::normalizeLmpReduceRules(array_key_exists('lmp_reduce', $saved) ? $saved['lmp_reduce'] : null),
            'clearance_snroi' => \App\Support\AmazonDilGroiRule::normalizeClearanceSnroiRules(array_key_exists('clearance_snroi', $saved) ? $saved['clearance_snroi'] : null),
            'zero_sold_disc' => $this->amazonClampPromoDisc(is_numeric($saved['zero_sold_disc'] ?? null) ? (float) $saved['zero_sold_disc'] : 0),
            'paused' => \App\Services\AmazonSprcDilAutoPushService::normalizePausedRules($saved['paused'] ?? null),
        ]);
    }

    public function amazonStdPrcVsDilSaveRules(Request $request)
    {
        $defaults = $this->amazonDefaultStdPrcVsDil();
        // An old page that does not send snroi_cap must not wipe the caps already saved.
        // The page sends snroi_cap_sent so that deleting every slab still clears them.
        $existing = ChannelTabulatorColumnSetting::query()->where('channel_name', 'amazon_std_prc_vs_dil')->first();
        $existingVis = is_array($existing?->visibility) ? $existing->visibility : [];
        $snroiCapIn = ($request->has('snroi_cap') || $request->has('snroi_cap_sent'))
            ? $request->input('snroi_cap')
            : ($existingVis['snroi_cap'] ?? null);
        // LMP Reduce: an old page that does not send it keeps what is saved. lmp_reduce_sent lets an empty list turn it off.
        $lmpReduceIn = ($request->has('lmp_reduce') || $request->has('lmp_reduce_sent'))
            ? $request->input('lmp_reduce', [])
            : (array_key_exists('lmp_reduce', $existingVis) ? $existingVis['lmp_reduce'] : null);
        $clearanceSnroiIn = ($request->has('clearance_snroi') || $request->has('clearance_snroi_sent'))
            ? $request->input('clearance_snroi', [])
            : (array_key_exists('clearance_snroi', $existingVis) ? $existingVis['clearance_snroi'] : null);
        // Paused panels: an old page that does not send paused keeps what is saved; paused_sent lets an empty list resume all.
        $pausedIn = ($request->has('paused') || $request->has('paused_sent'))
            ? $request->input('paused', [])
            : ($existingVis['paused'] ?? []);
        $payload = [
            'dil' => $this->amazonNormalizeStdPrcRanges($request->input('dil'), $defaults['dil']),
            'age' => $this->amazonNormalizeStdPrcRanges($request->input('age'), $defaults['age']),
            'cvr' => $this->amazonNormalizeStdPrcCvr($request->input('cvr')),
            'buss' => $this->amazonNormalizeStdPrcRanges($request->input('buss'), $defaults['buss']),
            'roi' => $this->amazonNormalizeStdPrcRanges($request->input('roi'), $defaults['roi']),
            'snroi_cap' => $this->amazonNormalizeStdPrcSnroiCap($snroiCapIn),
            'lmp_reduce' => \App\Support\AmazonDilGroiRule::normalizeLmpReduceRules($lmpReduceIn),
            'clearance_snroi' => \App\Support\AmazonDilGroiRule::normalizeClearanceSnroiRules($clearanceSnroiIn),
            'zero_sold_disc' => $this->amazonClampPromoDisc(is_numeric($request->input('zero_sold_disc')) ? (float) $request->input('zero_sold_disc') : 0),
            'paused' => \App\Services\AmazonSprcDilAutoPushService::normalizePausedRules($pausedIn),
        ];

        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => 'amazon_std_prc_vs_dil'],
            ['visibility' => $payload, 'column_order' => ['dil', 'age', 'cvr', 'buss', 'roi', 'zero_sold', 'snroi_cap', 'lmp_reduce', 'clearance_snroi']]
        );

        return response()->json([
            'success' => true,
            'dil' => $payload['dil'],
            'age' => $payload['age'],
            'cvr' => $payload['cvr'],
            'buss' => $payload['buss'],
            'roi' => $payload['roi'],
            'snroi_cap' => $payload['snroi_cap'],
            'lmp_reduce' => $payload['lmp_reduce'],
            'clearance_snroi' => $payload['clearance_snroi'],
            'zero_sold_disc' => $payload['zero_sold_disc'],
            'paused' => $payload['paused'],
        ]);
    }

    /**
     * CVR Price Rule: a price change % (positive raises, negative lowers) for CVR down / within ±20% / up vs LT O CVR,
     * plus a Lower cap: when it is on, a price cut never takes NPFT% below Min NPFT% or NROI% below Min NROI%
     * (whichever is hit first holds the price). A blank or non-numeric value is stored as null.
     *
     * down_band / up_band are the CVR targets: CVR is "down" when it is more than down_band % below LT O CVR and "up" when it
     * is more than up_band % above it (both default to 20).
     *
     * enabled: when on, the S PRC column suggests the rule's new price next to its own value (display only).
     *
     * @return array{enabled: bool, down: float|null, same: float|null, up: float|null, lower_cap: bool, min_npft: float|null, min_nroi: float|null, down_band: float, up_band: float}
     */
    public static function amazonNormalizeCvrPriceRule(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $num = static function ($v, float $lo, float $hi): ?float {
            return (is_numeric($v) && $v !== '') ? round(min($hi, max($lo, (float) $v)), 2) : null;
        };

        return [
            'down' => $num($raw['down'] ?? null, -100.0, 100.0),
            'same' => $num($raw['same'] ?? null, -100.0, 100.0),
            'up' => $num($raw['up'] ?? null, -100.0, 100.0),
            // Pink-arrow slab: a SKU whose CVR L30 is above pink_above % gets this price change % (it always raises the price,
            // and takes the place of the down / within / up case). Blank = the slab is off.
            'pink' => $num($raw['pink'] ?? null, -100.0, 100.0),
            'pink_above' => $num($raw['pink_above'] ?? null, 0.0, 1000.0) ?? 12.99,
            'lower_cap' => filter_var($raw['lower_cap'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'min_npft' => $num($raw['min_npft'] ?? null, -100.0, 79.0),
            'min_nroi' => $num($raw['min_nroi'] ?? null, -100.0, 1000.0),
            // Upper cap: a new price never takes NPFT% above Max NPFT% or NROI% above Max NROI% (whichever is hit first holds it).
            'upper_cap' => filter_var($raw['upper_cap'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'max_npft' => $num($raw['max_npft'] ?? null, -100.0, 79.0),
            'max_nroi' => $num($raw['max_nroi'] ?? null, -100.0, 1000.0),
            'enabled' => filter_var($raw['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'down_band' => $num($raw['down_band'] ?? null, 0.0, 99.0) ?? 20.0,
            'up_band' => $num($raw['up_band'] ?? null, 0.0, 1000.0) ?? 20.0,
        ];
    }

    /**
     * Decrease Rule: a list of rules, each with up to 4 column conditions (column + from / to, inclusive) and a decrease %.
     * The page fills S PRC = Price minus the % for SKUs that match the first matching rule.
     *
     * @return list<array{c: list<array{col: string, from: float|null, to: float|null}>, trend: string, pct: float|null}>
     */
    public static function amazonNormalizeDecreaseRules(mixed $raw, float $maxPct = 100.0): array
    {
        $cols = ['dil', 'cvr', 'npft', 'nroi', 'sold'];
        $num = static fn ($v): ?float => (is_numeric($v) && $v !== '') ? round((float) $v, 4) : null;
        $rules = [];
        foreach (is_array($raw) ? $raw : [] as $rule) {
            if (! is_array($rule) || count($rules) >= 50) {
                continue;
            }
            $conds = [];
            foreach (array_slice(array_values((array) ($rule['c'] ?? [])), 0, 4) as $c) {
                $col = is_array($c) ? (string) ($c['col'] ?? '') : '';
                $conds[] = in_array($col, $cols, true)
                    ? ['col' => $col, 'from' => $num($c['from'] ?? null), 'to' => $num($c['to'] ?? null)]
                    : ['col' => '', 'from' => null, 'to' => null];
            }
            while (count($conds) < 4) {
                $conds[] = ['col' => '', 'from' => null, 'to' => null];
            }
            $pct = $num($rule['pct'] ?? null);
            if ($pct !== null && ($pct <= 0 || $pct > $maxPct)) {
                $pct = null;
            }
            // 5th condition: CVR trend (CVR L30 vs L31-L60).
            $trend = in_array((string) ($rule['trend'] ?? ''), ['up', 'down', 'same'], true) ? (string) $rule['trend'] : '';
            $hasAnything = $pct !== null || $trend !== '' || count(array_filter($conds, static fn ($c) => $c['col'] !== '')) > 0;
            if ($hasAnything) {
                $rules[] = ['c' => $conds, 'trend' => $trend, 'pct' => $pct];
            }
        }

        return $rules;
    }

    /** Saved Decrease Rules (used to render the page and by the GET endpoint). */
    public static function amazonDecreaseRulesConfig(): array
    {
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', 'amazon_decrease_rules')->first();
        } catch (\Throwable $e) {
            $row = null;
        }

        return self::amazonNormalizeDecreaseRules($row?->visibility['rules'] ?? []);
    }

    public function amazonDecreaseRulesGet()
    {
        return response()->json(['success' => true, 'rules' => self::amazonDecreaseRulesConfig()]);
    }

    public function amazonDecreaseRulesSave(Request $request)
    {
        $rules = self::amazonNormalizeDecreaseRules($request->input('rules', []));

        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => 'amazon_decrease_rules'],
            ['visibility' => ['rules' => $rules], 'column_order' => ['rules']]
        );

        return response()->json(['success' => true, 'rules' => $rules]);
    }

    /** Increase Rule: same shape as the Decrease Rule, but the % raises the price (up to +500%). */
    public static function amazonIncreaseRulesConfig(): array
    {
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', 'amazon_increase_rules')->first();
        } catch (\Throwable $e) {
            $row = null;
        }

        return self::amazonNormalizeDecreaseRules($row?->visibility['rules'] ?? [], 500.0);
    }

    public function amazonIncreaseRulesGet()
    {
        return response()->json(['success' => true, 'rules' => self::amazonIncreaseRulesConfig()]);
    }

    public function amazonIncreaseRulesSave(Request $request)
    {
        $rules = self::amazonNormalizeDecreaseRules($request->input('rules', []), 500.0);

        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => 'amazon_increase_rules'],
            ['visibility' => ['rules' => $rules], 'column_order' => ['rules']]
        );

        return response()->json(['success' => true, 'rules' => $rules]);
    }

    /** Saved CVR Price Rule (used to render the page and by the GET endpoint). */
    public static function amazonCvrPriceRuleConfig(): array
    {
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', 'amazon_cvr_price_rule')->first();
        } catch (\Throwable $e) {
            $row = null;
        }

        return self::amazonNormalizeCvrPriceRule($row?->visibility);
    }

    public function amazonCvrPriceRuleGet()
    {
        return response()->json(['success' => true] + self::amazonCvrPriceRuleConfig());
    }

    public function amazonCvrPriceRuleSave(Request $request)
    {
        $payload = self::amazonNormalizeCvrPriceRule($request->only(['enabled', 'down', 'same', 'up', 'pink', 'pink_above', 'lower_cap', 'min_npft', 'min_nroi', 'upper_cap', 'max_npft', 'max_nroi', 'down_band', 'up_band']));

        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => 'amazon_cvr_price_rule'],
            ['visibility' => $payload, 'column_order' => ['enabled', 'down', 'same', 'up', 'pink', 'pink_above', 'lower_cap', 'min_npft', 'min_nroi', 'upper_cap', 'max_npft', 'max_nroi', 'down_band', 'up_band']]
        );

        return response()->json(['success' => true] + $payload);
    }

    /**
     * Daily slab counts for Std prc vs dil history dots. One snapshot per PDT day.
     */
    public function amazonStdPrcVsDilHistory(Request $request)
    {
        $days = (int) $request->input('days', 30);
        if ($days < 7) {
            $days = 7;
        }
        if ($days > 90) {
            $days = 90;
        }

        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', 'amazon_std_prc_vs_dil_hist')
            ->first();
        $hist = is_array($row?->visibility) ? $row->visibility : [];
        $end = Carbon::now('America/Los_Angeles')->startOfDay();
        $start = $end->copy()->subDays($days - 1);
        $out = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $key = $d->toDateString();
            $counts = is_array($hist[$key] ?? null) ? $hist[$key] : [];
            $out[] = array_merge([
                'date' => $key,
                'label' => $d->format('m-d'),
            ], $counts);
        }

        return response()->json([
            'success' => true,
            'days' => $days,
            'data' => $out,
        ]);
    }

    public function amazonStdPrcVsDilSaveHistory(Request $request)
    {
        $incoming = $request->input('counts');
        if (! is_array($incoming)) {
            return response()->json(['success' => false, 'message' => 'counts required'], 422);
        }
        $counts = [];
        foreach ($incoming as $key => $value) {
            $key = (string) $key;
            if (! preg_match('/^[a-z][a-z0-9]*:[a-z0-9_-]{1,24}$/', $key) || ! is_numeric($value)) {
                continue;
            }
            $counts[$key] = round((float) $value, 2);
            if (count($counts) >= 200) {
                break;
            }
        }

        $today = Carbon::now('America/Los_Angeles')->toDateString();
        $cutoff = Carbon::now('America/Los_Angeles')->subDays(89)->toDateString();
        $row = ChannelTabulatorColumnSetting::query()->firstOrNew([
            'channel_name' => 'amazon_std_prc_vs_dil_hist',
        ]);
        $hist = is_array($row->visibility) ? $row->visibility : [];
        $hist[$today] = $counts;
        foreach (array_keys($hist) as $date) {
            if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < $cutoff) {
                unset($hist[$date]);
            }
        }
        ksort($hist);
        $row->visibility = $hist;
        $row->column_order = ['history'];
        $row->save();

        return response()->json([
            'success' => true,
            'date' => $today,
        ]);
    }

    public function amazonPriceIncreaseDecrease(Request $request)
    {
        $mode = $request->query('mode');
        $demo = $request->query('demo');

        // Get percentage from cache or database
        $percentage = Cache::remember('amazon_marketplace_percentage', now()->addDays(30), function () {
            $marketplaceData = MarketplacePercentage::where('marketplace', 'Amazon')->first();
            return $marketplaceData ? $marketplaceData->percentage : 100; // Default to 100 if not set
        });

        $adUpdates = Cache::remember('amazon_marketplace_ad_updates', now()->addDays(30), function () {
            $marketplaceData = MarketplacePercentage::where('marketplace', 'Amazon')->first();
            return $marketplaceData ? $marketplaceData->ad_updates : 0; // Default to 0 if not set
        });

        return view('market-places.amazon_pricing_increase_decrease', [
            'mode' => $mode,
            'demo' => $demo,
            'amazonPercentage' => $percentage,
            'amazonAdUpdates' => $adUpdates
        ]);
    }

    public function amazonPriceIncrease(Request $request)
    {
        $mode = $request->query('mode');
        $demo = $request->query('demo');

        // Get percentage from cache or database
        $percentage = Cache::remember('amazon_marketplace_percentage', now()->addDays(30), function () {
            $marketplaceData = MarketplacePercentage::where('marketplace', 'Amazon')->first();
            return $marketplaceData ? $marketplaceData->percentage : 100; // Default to 100 if not set
        });

        $adUpdates = Cache::remember('amazon_marketplace_ad_updates', now()->addDays(30), function () {
            $marketplaceData = MarketplacePercentage::where('marketplace', 'Amazon')->first();
            return $marketplaceData ? $marketplaceData->ad_updates : 0; // Default to 0 if not set
        });

        return view('market-places.amazon_pricing_increase', [
            'mode' => $mode,
            'demo' => $demo,
            'amazonPercentage' => $percentage,
            'amazonAdUpdates' => $adUpdates
        ]);
    }


    public function saveManualLink(Request $request)
    {
        $sku = $request->input('sku');
        $type = $request->input('type');
        $value = $request->input('value');

        if (!$sku || !$type) {
            return response()->json(['error' => 'SKU and type are required.'], 400);
        }

        $amazonDataView = AmazonDataView::firstOrNew(['sku' => $sku]);

        // Decode existing value array
        $existing = is_array($amazonDataView->value)
            ? $amazonDataView->value
            : (json_decode($amazonDataView->value, true) ?: []);

        $existing[$type] = $value;

        $amazonDataView->value = $existing;
        $amazonDataView->save();

        return response()->json(['message' => 'Manual link saved successfully.']);
    }

    public function saveLowProfit(Request $request)
    {
        $count = $request->input('count');

        $channel = ChannelMaster::where('channel', 'Amazon')->first();

        if (!$channel) {
            return response()->json(['success' => false, 'message' => 'Channel not found'], 404);
        }

        $channel->red_margin = $count;
        $channel->save();

        return response()->json(['success' => true]);
    }

    public function updateListedLive(Request $request)
    {
        $request->validate([
            'sku'   => 'required|string',
            'field' => 'required|in:Listed,Live,APlus',
            'value' => 'required|boolean' // validate as boolean
        ]);

        // Find or create the product without overwriting existing value
        $product = AmazonDataView::firstOrCreate(
            ['sku' => $request->sku],
            ['value' => []]
        );

        // Decode current value (ensure it's an array)
        $currentValue = is_array($product->value)
            ? $product->value
            : (json_decode($product->value, true) ?? []);

        // Store as actual boolean
        $currentValue[$request->field] = filter_var($request->value, FILTER_VALIDATE_BOOLEAN);

        // Save back to DB
        $product->value = $currentValue;
        $product->save();

        return response()->json(['success' => true]);
    }

    public function importAmazonAnalytics(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv'
        ]);

        try {
            $file = $request->file('excel_file');
            $spreadsheet = IOFactory::load($file->getPathName());
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            // Clean headers
            $headers = array_map(function ($header) {
                return strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '_', $header)));
            }, $rows[0]);

            unset($rows[0]);

            $allSkus = [];
            foreach ($rows as $row) {
                if (!empty($row[0])) {
                    $allSkus[] = $row[0];
                }
            }

            $existingSkus = ProductMaster::whereIn('sku', $allSkus)
                ->pluck('sku')
                ->toArray();

            $existingSkus = array_flip($existingSkus);

            $importCount = 0;
            foreach ($rows as $index => $row) {
                if (empty($row[0])) { // Check if SKU is empty
                    continue;
                }

                // Ensure row has same number of elements as headers
                $rowData = array_pad(array_slice($row, 0, count($headers)), count($headers), null);
                $data = array_combine($headers, $rowData);

                if (!isset($data['sku']) || empty($data['sku'])) {
                    continue;
                }

                // Only import SKUs that exist in product_masters (in-memory check)
                if (!isset($existingSkus[$data['sku']])) {
                    continue;
                }

                // Prepare values array
                $values = [];

                // Handle boolean fields
                if (isset($data['listed'])) {
                    $values['Listed'] = filter_var($data['listed'], FILTER_VALIDATE_BOOLEAN);
                }

                if (isset($data['live'])) {
                    $values['Live'] = filter_var($data['live'], FILTER_VALIDATE_BOOLEAN);
                }

                // Update or create record
                AmazonDataView::updateOrCreate(
                    ['sku' => $data['sku']],
                    ['value' => $values]
                );

                $importCount++;
            }

            return back()->with('success', "Successfully imported $importCount records!");
        } catch (\Exception $e) {
            return back()->with('error', 'Error importing file: ' . $e->getMessage());
        }
    }

    public function exportAmazonAnalytics()
    {
        $amazonData = AmazonDataView::all();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Header Row
        $headers = ['SKU', 'Listed', 'Live'];
        $sheet->fromArray($headers, NULL, 'A1');

        // Data Rows
        $rowIndex = 2;
        foreach ($amazonData as $data) {
            $values = is_array($data->value)
                ? $data->value
                : (json_decode($data->value, true) ?? []);

            $sheet->fromArray([
                $data->sku,
                isset($values['Listed']) ? ($values['Listed'] ? 'TRUE' : 'FALSE') : 'FALSE',
                isset($values['Live']) ? ($values['Live'] ? 'TRUE' : 'FALSE') : 'FALSE',
            ], NULL, 'A' . $rowIndex);

            $rowIndex++;
        }

        // Set column widths
        $sheet->getColumnDimension('A')->setWidth(20);
        $sheet->getColumnDimension('B')->setWidth(10);
        $sheet->getColumnDimension('C')->setWidth(10);

        // Output Download
        $fileName = 'Amazon_Analytics_Export_' . date('Y-m-d') . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    public function downloadSample()
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Header Row
        $headers = ['SKU', 'Listed', 'Live'];
        $sheet->fromArray($headers, NULL, 'A1');

        // Sample Data
        $sampleData = [
            ['SKU001', 'TRUE', 'FALSE'],
            ['SKU002', 'FALSE', 'TRUE'],
            ['SKU003', 'TRUE', 'TRUE'],
        ];

        $sheet->fromArray($sampleData, NULL, 'A2');

        // Set column widths
        $sheet->getColumnDimension('A')->setWidth(20);
        $sheet->getColumnDimension('B')->setWidth(10);
        $sheet->getColumnDimension('C')->setWidth(10);

        // Output Download
        $fileName = 'Amazon_Analytics_Sample.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    /**
     * @param  list<AmazonProductReview>  $candidates
     */
    private function pickAmazonReviewForSku(string $productSku, array $candidates): ?AmazonProductReview
    {
        if ($candidates === []) {
            return null;
        }
        $want = AmazonDatasheet::normalizeSkuSpaces($productSku);
        if ($want === '') {
            return $candidates[0] ?? null;
        }
        foreach ($candidates as $row) {
            if (AmazonDatasheet::normalizeSkuSpaces((string) ($row->sku ?? '')) === $want) {
                return $row;
            }
        }

        return $candidates[0] ?? null;
    }

    public function amazonTabulatorView(Request $request)
    {
        // Amazon Ads% (Total Ad Spend / L30 Sales), Ad Sales, and ACOS — same values as /all-marketplace-master.
        $amazonChannelCols = ['ads_percentage', 'ad_sales', 'acos', 'total_ad_spend', 'y_ad_spend', 'yesterday_sales', 'y_day_sales', 'l30_sales'];
        $amazonChannelCalc = \App\Models\ChannelMasterCalculatedData::where('channel', 'Amazon')
            ->first($amazonChannelCols);
        if ($amazonChannelCalc === null) {
            $amazonChannelCalc = \App\Models\ChannelMasterCalculatedData::where('channel', 'like', 'Amazon%')
                ->first($amazonChannelCols);
        }
        $amazonAdsPercent = $amazonChannelCalc?->ads_percentage;
        $amazonAdSales = $amazonChannelCalc?->ad_sales;
        $amazonAcosPercent = $amazonChannelCalc?->acos;

        // Authoritative 30-day units / sales from real Amazon orders — SAME window + query
        // /amazon/daily-sales uses. Per-SKU A_L30 in getViewAmazonData uses this same window.
        [$unitsStart, $unitsEnd] = AmazonOrder::dailySalesL30Window(AmazonSalesController::DAILY_SALES_WINDOW_DAYS);
        $amazonUnitsSoldL30 = (int) (\App\Models\AmazonOrder::constrainOrderDate(
            DB::table('amazon_orders as o')
                ->join('amazon_order_items as i', 'o.id', '=', 'i.amazon_order_id')
                ->where(function ($q) {
                    $q->whereNull('o.status')
                        ->orWhereNotIn('o.status', ['Canceled', 'Cancelled']);
                }),
            $unitsStart,
            $unitsEnd
        )->sum(DB::raw('COALESCE(i.quantity, 0)')));

        // Authoritative 30-day sales from real Amazon orders — identical to the /amazon/daily-sales
        // "Total Sales" badge (AMAZON_SALES_TOTAL_MODE, default = Ordered Product Sales).
        $amazonSalesL30 = (float) \App\Models\AmazonOrder::badgeTotalSalesByOrderDate($unitsStart, $unitsEnd);
        $amazonAdBadges = $this->amazonTabulatorAdBadges($amazonChannelCalc, $amazonSalesL30);

        // GPFT% / GROI% / NROI% — same real-order PFT + COGS /amazon/daily-sales sums.
        // Do not use sheet Total_pft (today's list price × A_L30); that is why this page
        // and /amazon/daily-sales used to disagree.
        $agg = AmazonSalesController::l30OrdersFinancials();
        $adsPct = (float) ($amazonAdsPercent ?? 0);
        $adSpendEst = ($adsPct / 100.0) * $amazonSalesL30;
        $ordersL30Nroi = ((float) $agg['cogs']) > 0
            ? round((((float) $agg['pft']) - $adSpendEst) / (float) $agg['cogs'] * 100, 1)
            : 0.0;

        $amazonProjected = $this->amazonTabulatorProjected(
            $amazonSalesL30,
            $amazonAdBadges['l30_spend'],
            $adsPct,
            $amazonAdBadges['l7_ad_sales']
        );
        $amazonYCvr = $this->amazonTabulatorYesterdayCvr();

        // Yesterday's total sales — same Pacific-day product sales (tax excluded) the
        // /amazon/daily-sales "Y Sales" badge shows.
        $amazonYSalesTotal = null;
        try {
            $yPacific = \Carbon\Carbon::yesterday('America/Los_Angeles');
            $amazonYSalesTotal = round((float) AmazonOrder::productSalesByOrderDate(
                $yPacific->copy()->startOfDay()->utc(),
                $yPacific->copy()->endOfDay()->utc()
            ), 2);
        } catch (\Throwable $e) {
            Log::warning('Amazon tabulator Y Sales total failed: '.$e->getMessage());
        }

        return view("market-places.amazon_tabulator_view", [
            'amazonYSalesTotal'  => $amazonYSalesTotal,
            'amazonProjected'    => $amazonProjected,
            'amazonAdsPercent'   => $amazonAdsPercent,
            'amazonAdSales'      => $amazonAdSales,
            'amazonAcosPercent'  => $amazonAcosPercent,
            'amazonL30Spend'     => $amazonAdBadges['l30_spend'],
            'amazonYSpend'       => $amazonAdBadges['y_spend'],
            'amazonYAcosPercent' => $amazonAdBadges['y_acos'],
            'amazonYTacosPercent' => $amazonAdBadges['y_tacos'],
            'amazonYSalesPercent' => $amazonAdBadges['y_sales_pct'],
            'amazonYBgtPercent'  => $amazonAdBadges['y_bgt_pct'],
            'amazonYBgt'         => $amazonAdBadges['y_bgt'],
            'amazonYUtilizedPercent' => $amazonAdBadges['y_utilized_pct'],
            'amazonYCvr'         => $amazonYCvr,
            'amazonUnitsSoldL30' => $amazonUnitsSoldL30,
            'amazonSalesL30'     => $amazonSalesL30,
            'ordersL30Gpft'      => $agg['gpft'],
            'ordersL30Groi'      => $agg['groi'],
            'ordersL30Pft'       => $agg['pft'],
            'ordersL30Cogs'      => $agg['cogs'],
            'ordersL30Nroi'      => $ordersL30Nroi,
            'shipSlabs'          => app(ShippingSlabRateService::class)->slabDefinitions(),
        ]);
    }

    /**
     * Projected (30-day pace from the last 7 days) badges for /amazon-tabulator-view.
     *
     * Same idea as the Projected block on All Marketplace Master: P-Sales = (L7 ÷ 7) × 30.
     * L7 = the 7 Pacific days ending yesterday, from the same real order lines as the L30 badges.
     * Projected PFT and COGS scale the same way, so P-GROI% equals L7 PFT ÷ L7 COGS.
     * Ad spend is the current L30 ad spend (not projected), so P TACOS% (p_ads) = L30 spend ÷ P-Sales.
     * P ACOS% = L30 spend ÷ projected ad sales, where projected ad sales = (L7 ad sales ÷ 7) × 30
     * (Amazon Ads L7 SP+SB pull, same sales field as Y ACOS%).
     *
     * @return array{p_sales: float, p_qty: float, p_groi: float, p_npft: float, p_nroi: float, p_ads: float, p_acos: float, l7_sales: float}
     */
    private function amazonTabulatorProjected(float $l30Sales, ?float $l30Spend, float $adsPct, ?float $l7AdSales = null): array
    {
        $blank = ['p_sales' => 0.0, 'p_qty' => 0.0, 'p_groi' => 0.0, 'p_npft' => 0.0, 'p_nroi' => 0.0, 'p_ads' => 0.0, 'p_acos' => 0.0, 'l7_sales' => 0.0];

        try {
            [$start, $end] = AmazonOrder::dailySalesL30Window(7);
            $l7Sales = (float) AmazonOrder::badgeTotalSalesByOrderDate($start, $end);
            $l7Units = (int) (AmazonOrder::constrainOrderDate(
                DB::table('amazon_orders as o')
                    ->join('amazon_order_items as i', 'o.id', '=', 'i.amazon_order_id')
                    ->where(function ($q) {
                        $q->whereNull('o.status')
                            ->orWhereNotIn('o.status', ['Canceled', 'Cancelled']);
                    }),
                $start,
                $end
            )->sum(DB::raw('COALESCE(i.quantity, 0)')));

            $fin = AmazonSalesController::l30OrdersFinancials($start, $end);

            $scale = 30.0 / 7.0;
            $pSales = $l7Sales * $scale;
            $pQty = $l7Units * $scale;
            $pPft = ((float) $fin['pft']) * $scale;
            $pCogs = ((float) $fin['cogs']) * $scale;
            $lineSales = (float) $fin['line_sales'];

            $spend = $l30Spend !== null ? $l30Spend : (($adsPct / 100.0) * $l30Sales);
            $pAds = $pSales > 0 ? ($spend / $pSales) * 100.0 : 0.0;
            $pAdSales = $l7AdSales !== null ? $l7AdSales * $scale : 0.0;
            $pAcos = $pAdSales > 0 ? ($spend / $pAdSales) * 100.0 : ($spend > 0 ? 100.0 : 0.0);
            $pGpft = $lineSales > 0 ? ((float) $fin['pft'] / $lineSales) * 100.0 : 0.0;

            return [
                'p_sales' => round($pSales, 2),
                'p_qty' => round($pQty, 2),
                'p_groi' => $pCogs > 0 ? round($pPft / $pCogs * 100.0, 1) : 0.0,
                'p_npft' => $pSales > 0 ? round($pGpft - $pAds, 1) : 0.0,
                'p_nroi' => $pCogs > 0 ? round(($pPft - $spend) / $pCogs * 100.0, 1) : 0.0,
                'p_ads' => round($pAds, 1),
                'p_acos' => round($pAcos, 1),
                'l7_sales' => round($l7Sales, 2),
            ];
        } catch (\Throwable $e) {
            Log::error('amazonTabulatorProjected error: ' . $e->getMessage());

            return $blank;
        }
    }

    /**
     * Y CVR% for /amazon-tabulator-view: units ordered ÷ sessions for one Pacific day × 100.
     *
     * Amazon traffic only settles about 3 days after a day ends, so yesterday's sessions are often not
     * in channel_yesterday_views yet (amazon_datsheets.sessions_l1 is a rolling column, not a real day).
     * Uses yesterday when its sessions are saved, otherwise the newest saved settled day within 10 days,
     * and returns that day so the badge can say which day it is. Never divides one day's units by another day's sessions.
     *
     * @return array{cvr: float|null, qty: int, views: int|null, date: string|null, is_yesterday: bool}
     */
    private function amazonTabulatorYesterdayCvr(): array
    {
        $blank = ['cvr' => null, 'qty' => 0, 'views' => null, 'date' => null, 'is_yesterday' => false];

        try {
            if (! Schema::hasTable('channel_yesterday_views')) {
                return $blank;
            }
            $tz = 'America/Los_Angeles';
            $yesterday = Carbon::yesterday($tz);
            $row = \App\Models\ChannelYesterdayView::query()
                ->where('channel', 'amazon')
                ->where('views', '>', 0)
                ->whereDate('snapshot_date', '<=', $yesterday->toDateString())
                ->whereDate('snapshot_date', '>=', $yesterday->copy()->subDays(10)->toDateString())
                ->orderByDesc('snapshot_date')
                ->first(['snapshot_date', 'views']);
            if (! $row) {
                return $blank;
            }
            $date = $row->snapshot_date instanceof \DateTimeInterface
                ? $row->snapshot_date->format('Y-m-d')
                : substr((string) $row->snapshot_date, 0, 10);
            $day = Carbon::parse($date, $tz);
            $views = (int) $row->views;

            $qty = (int) (AmazonOrder::constrainOrderDate(
                DB::table('amazon_orders as o')
                    ->join('amazon_order_items as i', 'o.id', '=', 'i.amazon_order_id')
                    ->where(function ($q) {
                        $q->whereNull('o.status')
                            ->orWhereNotIn('o.status', ['Canceled', 'Cancelled']);
                    }),
                $day->copy()->startOfDay(),
                $day->copy()->endOfDay()
            )->sum(DB::raw('COALESCE(i.quantity, 0)')));

            return [
                'cvr' => $views > 0 ? round(($qty / $views) * 100, 1) : null,
                'qty' => $qty,
                'views' => $views,
                'date' => $date,
                'is_yesterday' => $date === $yesterday->toDateString(),
            ];
        } catch (\Throwable $e) {
            Log::warning('Amazon tabulator Y CVR failed: '.$e->getMessage());

            return $blank;
        }
    }

    /**
     * Channel-level ad badges for /amazon-tabulator-view.
     *
     * L30 spend is All Marketplace Master Total Ad Spend.
     * Y spend / Y ACOS use the Amazon Ads L1 (yesterday) SP+SB pull.
     * Y Sales% is yesterday order sales versus the L30 daily average.
     * Y bgt % is the daily campaign budget versus that same daily average.
     * Y utilized % is L1 spend ÷ daily budget (the U1% ratio, totaled).
     *
     * @return array{l30_spend: float|null, l7_ad_sales: float|null, y_spend: float|null, y_acos: float|null, y_tacos: float|null, y_sales_pct: float|null, y_bgt_pct: float|null, y_utilized_pct: float|null}
     */
    private function amazonTabulatorAdBadges(?\App\Models\ChannelMasterCalculatedData $channel, float $l30OrderSales): array
    {
        $blank = [
            'l30_spend' => null,
            'l7_ad_sales' => null,
            'y_spend' => null,
            'y_acos' => null,
            'y_tacos' => null,
            'y_sales_pct' => null,
            'y_bgt_pct' => null,
            'y_bgt' => null,
            'y_utilized_pct' => null,
        ];

        $l30Spend = $channel !== null && $channel->total_ad_spend !== null
            ? (float) $channel->total_ad_spend
            : null;
        $ySales = null;
        if ($channel !== null) {
            if ($channel->yesterday_sales !== null) {
                $ySales = (float) $channel->yesterday_sales;
            } elseif ($channel->y_day_sales !== null) {
                $ySales = (float) $channel->y_day_sales;
            }
        }
        $paceBase = $l30OrderSales > 0
            ? $l30OrderSales
            : (float) ($channel?->l30_sales ?? 0);
        $dailyAvg = $paceBase > 0 ? $paceBase / 30 : 0.0;
        if ($dailyAvg > 0 && $ySales !== null) {
            $blank['y_sales_pct'] = round((($dailyAvg - $ySales) / $dailyAvg) * 100, 1);
        }

        $live = ['l30_spend' => 0.0, 'y_spend' => 0.0, 'y_sales' => 0.0, 'l7_sales' => 0.0, 'budget' => 0.0, 'found' => false];
        try {
            foreach ([
                'amazon_sp_campaign_reports' => true,
                'amazon_sb_campaign_reports' => false,
            ] as $table => $preferSpendCol) {
                if (! Schema::hasTable($table)) {
                    continue;
                }
                $cols = Schema::getColumnListing($table);
                if (! in_array('campaign_id', $cols, true) || ! in_array('report_date_range', $cols, true)) {
                    continue;
                }
                $spendExpr = in_array('cost', $cols, true)
                    ? ($preferSpendCol && in_array('spend', $cols, true) ? 'COALESCE(cost, spend, 0)' : 'COALESCE(cost, 0)')
                    : (in_array('spend', $cols, true) ? 'COALESCE(spend, 0)' : '0');
                $salesExpr = in_array('sales1d', $cols, true)
                    ? 'COALESCE(sales1d, 0)'
                    : (in_array('sales', $cols, true) ? 'COALESCE(sales, 0)' : '0');
                $hasBudget = in_array('campaignBudgetAmount', $cols, true);
                $hasStatus = in_array('campaignStatus', $cols, true);

                $slice = function (string $range) use ($table, $spendExpr, $salesExpr, $hasBudget, $hasStatus): array {
                    $q = DB::table($table)->where('report_date_range', $range);
                    if ($hasStatus) {
                        $q->where(function ($w) {
                            $w->whereNull('campaignStatus')
                                ->orWhereRaw("UPPER(TRIM(campaignStatus)) != 'ARCHIVED'");
                        });
                    }
                    $inner = $q->selectRaw('campaign_id')
                        ->selectRaw('MAX('.$spendExpr.') as spend')
                        ->selectRaw('MAX('.$salesExpr.') as sales')
                        ->groupBy('campaign_id');
                    if ($hasBudget) {
                        $inner->selectRaw('MAX(CASE WHEN campaignBudgetAmount > 0 THEN campaignBudgetAmount END) as bgt');
                    }
                    $sum = DB::query()->fromSub($inner, 'amz_badge_c')
                        ->selectRaw('COALESCE(SUM(spend), 0) as spend')
                        ->selectRaw('COALESCE(SUM(sales), 0) as sales');
                    if ($hasBudget) {
                        $sum->selectRaw('COALESCE(SUM(bgt), 0) as bgt');
                    }
                    $row = $sum->first();

                    return [
                        'spend' => (float) ($row->spend ?? 0),
                        'sales' => (float) ($row->sales ?? 0),
                        'bgt' => $hasBudget ? (float) ($row->bgt ?? 0) : 0.0,
                    ];
                };

                $l30 = $slice('L30');
                $l1 = $slice('L1');
                $l7 = $slice('L7');
                $live['found'] = true;
                $live['l7_sales'] += $l7['sales'];
                $live['l30_spend'] += $l30['spend'];
                $live['y_spend'] += $l1['spend'];
                $live['y_sales'] += $l1['sales'];
                $live['budget'] += $l30['bgt'] > 0 ? $l30['bgt'] : $l1['bgt'];
            }
        } catch (\Throwable $e) {
            Log::warning('Amazon tabulator ad badges failed: '.$e->getMessage());
            $live['found'] = false;
        }

        if ($l30Spend === null && $live['found']) {
            $l30Spend = round($live['l30_spend'], 2);
        }
        $blank['l30_spend'] = $l30Spend !== null ? round($l30Spend, 2) : null;
        $blank['l7_ad_sales'] = $live['found'] ? round($live['l7_sales'], 2) : null;

        $ySpend = $live['found'] ? round($live['y_spend'], 2) : null;
        if ($ySpend === null && $channel !== null && $channel->y_ad_spend !== null) {
            $ySpend = round((float) $channel->y_ad_spend, 2);
        }
        $blank['y_spend'] = $ySpend;

        // Y TACOS% = yesterday ad spend ÷ yesterday total (order) sales × 100.
        if ($ySpend !== null && $ySales !== null) {
            if ($ySales > 0) {
                $blank['y_tacos'] = round(($ySpend / $ySales) * 100, 1);
            } elseif ($ySpend > 0) {
                $blank['y_tacos'] = 100.0;
            } else {
                $blank['y_tacos'] = 0.0;
            }
        }

        if ($live['found']) {
            $yAdSales = $live['y_sales'];
            if ($yAdSales > 0 && $ySpend !== null) {
                $blank['y_acos'] = round(($ySpend / $yAdSales) * 100, 1);
            } elseif ($ySpend !== null && $ySpend > 0) {
                $blank['y_acos'] = 100.0;
            } elseif ($ySpend !== null) {
                $blank['y_acos'] = 0.0;
            }
            // Y bgt = same number as Y BGT on /amazon-ads/all (ENABLED campaigns, latest L1 row budget).
            $yBgt = null;
            try {
                $yBgt = \App\Http\Controllers\AmazonAdsController::yesterdayEnabledDailyBudget();
            } catch (\Throwable $e) {
                Log::warning('Amazon tabulator Y bgt failed: '.$e->getMessage());
            }
            if ($yBgt !== null) {
                $blank['y_bgt'] = $yBgt;
                if ($dailyAvg > 0) {
                    $blank['y_bgt_pct'] = round(($yBgt / $dailyAvg) * 100, 1);
                }
            }
            if ($live['budget'] > 0) {
                if ($ySpend !== null) {
                    $blank['y_utilized_pct'] = round(($ySpend / $live['budget']) * 100, 1);
                }
            }
        }

        return $blank;
    }

    public function amazonPricingCvrTabular(Request $request)
    {
        return view("market-places.amazonpricing_cvr_tabular");
    }

    /**
     * ACOS % = ad spend ÷ L30 sales × 100. Spend with $0 sales is 100%.
     */
    /** Uppercase, nbsp → space, collapse whitespace, trim, drop trailing dots. */
    private static function normalizeCampaignName(?string $name): string
    {
        $n = str_replace(["\xC2\xA0", "\xE2\x80\x80", "\xE2\x80\x81", "\xE2\x80\x82", "\xE2\x80\x83"], ' ', (string) $name);
        $n = preg_replace('/\s+/', ' ', $n);

        return rtrim(strtoupper(trim($n)), '.');
    }

    /**
     * L30 spend by normalized campaign name: Sponsored Products (spend) and Sponsored Brands (cost).
     * Latest row per campaign name, archived campaigns skipped (same rule as Channel Master).
     *
     * @return array<string, float>
     */
    private function amazonSkuAdSpendL30Map(): array
    {
        $map = [];

        try {
            $spIds = DB::table('amazon_sp_campaign_reports')
                ->selectRaw('MAX(id) as id')
                ->where('report_date_range', 'L30')
                ->whereRaw("(campaignStatus IS NULL OR campaignStatus != 'ARCHIVED')")
                ->groupBy('campaignName')
                ->pluck('id');
            foreach ($spIds->chunk(2000) as $chunk) {
                foreach (DB::table('amazon_sp_campaign_reports')->whereIn('id', $chunk)->get(['campaignName', 'spend']) as $r) {
                    $key = self::normalizeCampaignName($r->campaignName);
                    if ($key === '') {
                        continue;
                    }
                    $map[$key] = ($map[$key] ?? 0.0) + (float) ($r->spend ?? 0);
                }
            }

            $sbIds = DB::table('amazon_sb_campaign_reports')
                ->selectRaw('MAX(id) as id')
                ->where('report_date_range', 'L30')
                ->whereRaw("(campaignStatus IS NULL OR campaignStatus != 'ARCHIVED')")
                ->groupBy('campaignName')
                ->pluck('id');
            foreach ($sbIds->chunk(2000) as $chunk) {
                foreach (DB::table('amazon_sb_campaign_reports')->whereIn('id', $chunk)->get(['campaignName', 'cost']) as $r) {
                    $key = self::normalizeCampaignName($r->campaignName);
                    if ($key === '') {
                        continue;
                    }
                    $map['SB|' . $key] = ($map['SB|' . $key] ?? 0.0) + (float) ($r->cost ?? 0);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Amazon tabulator: failed loading per-SKU L30 ad spend', ['error' => $e->getMessage()]);
        }

        return $map;
    }

    /**
     * L30 spend (SPL30, same value as /amazon-ads/all) of "PARENT <parent> KW" / "PARENT <parent> PT"
     * Sponsored Products campaigns, keyed by normalized parent name.
     *
     * `lt` is the lifetime spend (LT Spend on /amazon-ads/all: total cost on all daily rows) of the same
     * KW + PT campaigns combined, keyed by normalized parent name.
     *
     * `ltsold` is the lifetime Ads Sold (`purchases30d` on all daily rows) of the same campaigns.
     * `lts` is the lifetime sales (LT Sales on /amazon-ads/all, `sales30d` on all daily rows) of the same campaigns.
     *
     * @return array{kw: array<string, float>, pt: array<string, float>, lt: array<string, float>, lts: array<string, float>}
     */
    private function amazonParentKwPtSpendL30Map(): array
    {
        $out = ['kw' => [], 'pt' => [], 'lt' => [], 'lts' => [], 'ltsold' => []];
        $parentByCampaignId = [];

        try {
            if (! Schema::hasTable('amazon_sp_campaign_reports')) {
                return $out;
            }
            $ids = DB::table('amazon_sp_campaign_reports')
                ->selectRaw('MAX(id) as id')
                ->where('report_date_range', 'L30')
                ->whereRaw("(campaignStatus IS NULL OR campaignStatus != 'ARCHIVED')")
                ->whereRaw("UPPER(campaignName) LIKE 'PARENT %'")
                ->groupBy('campaign_id')
                ->pluck('id');
            foreach ($ids->chunk(2000) as $chunk) {
                foreach (DB::table('amazon_sp_campaign_reports')->whereIn('id', $chunk)->get(['campaign_id', 'campaignName', 'cost', 'spend']) as $r) {
                    $name = self::normalizeCampaignName($r->campaignName);
                    if (! preg_match('/^PARENT\s+(.+?)\s+(KW|PT)$/', $name, $m)) {
                        continue;
                    }
                    if ($r->campaign_id !== null && $r->campaign_id !== '') {
                        $parentByCampaignId[(string) $r->campaign_id] = self::normalizeCampaignName($m[1]);
                    }
                    $spend = (float) ($r->cost ?? 0);
                    if ($spend <= 0) {
                        $spend = (float) ($r->spend ?? 0);
                    }
                    $bucket = $m[2] === 'KW' ? 'kw' : 'pt';
                    $parentKey = self::normalizeCampaignName($m[1]);
                    $out[$bucket][$parentKey] = ($out[$bucket][$parentKey] ?? 0.0) + $spend;
                }
            }

            // Lifetime spend: total cost on every daily row (report_date_range = YYYY-MM-DD) of those campaigns.
            foreach (array_chunk(array_keys($parentByCampaignId), 1000) as $cidChunk) {
                $lifeRows = DB::table('amazon_sp_campaign_reports')
                    ->whereRaw('CHAR_LENGTH(report_date_range) = 10')
                    ->whereIn('campaign_id', $cidChunk)
                    ->groupBy('campaign_id')
                    ->selectRaw('campaign_id, SUM(COALESCE(cost, spend, 0)) as life_cost, SUM(COALESCE(sales30d, 0)) as life_sales, SUM(COALESCE(purchases30d, 0)) as life_sold')
                    ->get();
                foreach ($lifeRows as $lr) {
                    $parentKey = $parentByCampaignId[(string) $lr->campaign_id] ?? null;
                    if ($parentKey === null) {
                        continue;
                    }
                    $out['lt'][$parentKey] = ($out['lt'][$parentKey] ?? 0.0) + (float) $lr->life_cost;
                    $out['lts'][$parentKey] = ($out['lts'][$parentKey] ?? 0.0) + (float) $lr->life_sales;
                    $out['ltsold'][$parentKey] = ($out['ltsold'][$parentKey] ?? 0.0) + (float) $lr->life_sold;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Amazon tabulator: failed loading parent KW/PT L30 spend', ['error' => $e->getMessage()]);
        }

        return $out;
    }

    /**
     * Total L30 ad spend for one SKU: KW campaign (name = SKU), PT campaign (SKU PT) and HL (SKU / SKU HEAD).
     * Returns null when no campaign matches, so callers can keep any stored value.
     *
     * @param  array<string, float>  $map
     */
    private function adSpendL30ForSku(string $sku, array $map): ?float
    {
        $s = self::normalizeCampaignName($sku);
        if ($s === '') {
            return null;
        }

        $total = 0.0;
        $found = false;
        foreach ([$s, $s . ' PT', $s . 'PT', 'SB|' . $s, 'SB|' . $s . ' HEAD'] as $key) {
            if (isset($map[$key])) {
                $total += $map[$key];
                $found = true;
            }
        }

        return $found ? round($total, 2) : null;
    }

    public static function skuAcosPercent(mixed $spend, mixed $sales): float
    {
        $spendN = is_numeric($spend) ? (float) $spend : 0.0;
        $salesN = is_numeric($sales) ? (float) $sales : 0.0;
        if ($salesN > 0) {
            return round(($spendN / $salesN) * 100, 2);
        }
        if ($spendN > 0) {
            return 100.0;
        }

        return 0.0;
    }

    public function amazonDataJson(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        try {
            $response = $this->getViewAmazonData($request);
            $today = now()->toDateString();
            $hasTodaySummary = AmazonChannelSummary::where('channel', 'amazon')
                ->where('snapshot_date', $today)
                ->exists();
            // A single-SKU response must never become the day's channel summary.
            if (! $hasTodaySummary && ! $request->filled('lmp_sku')) {
                $data = json_decode($response->getContent(), true);
                $this->saveDailySummaryIfNeeded($data['data'] ?? []);
                unset($data);
            }

            // Reuse the already-encoded payload. A second json_encode of ~1k fat
            // rows was exhausting the default 128MB limit (FatalError → 500).
            // Tabulator reads response.data; extra message/status keys are fine.
            return $response->withHeaders([
                'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'Expires' => '0',
                'Surrogate-Control' => 'no-store',
                'Vary' => '*',
            ]);
        } catch (\Throwable $e) {
            Log::error('Error fetching Amazon data for Tabulator: ' . $e->getMessage(), [
                'exception' => $e::class,
            ]);
            return response()->json(['error' => 'Failed to fetch data'], 500)
                ->withHeaders([
                    'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                    'Pragma' => 'no-cache',
                    'Expires' => '0',
                ]);
        }
    }

    /**
     * Amazon.com listing price (our offer), keyed by SKU. This is the price
     * customers see, which can differ from Your Price stored on the datasheet.
     *
     * @return array<string, array{price: float, fetched_at: string}>
     */
    private function amazonSitePriceBySku(): array
    {
        if (! Schema::hasTable('amazon_buybox_data')) {
            return [];
        }

        $map = [];
        foreach (\App\Models\AmazonBuyboxData::applyFreshSitePrice(DB::table('amazon_buybox_data'))->get(['sku', 'our_listing_price', 'fetched_at']) as $row) {
            $sku = strtoupper(trim(str_replace("\xC2\xA0", ' ', (string) $row->sku)));
            if ($sku === '') {
                continue;
            }
            $price = ['price' => round((float) $row->our_listing_price, 2), 'fetched_at' => $row->fetched_at];
            $map[$sku] = $price;
            $compact = AmazonDatasheet::normalizeSkuForLookup($sku);
            if ($compact !== '') {
                $map[$compact] = $price;
            }
        }

        return $map;
    }

    /**
     * Same Price > landed LMP count as the /amazon-tabulator-view badge.
     * Lean: Product Master children + datasheet price + Shopify INV + Sku Link LMP.
     * Does not load the full tabulator payload (reviews, ads, parent summaries).
     */
    public function countPriceGtLmp(): int
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        $productMasters = ProductMaster::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->get(['sku']);

        $skus = $productMasters->pluck('sku')->filter()->unique()->values()->all();
        $this->lmpSkuGroupService->prepareForSkus($skus);

        $amazonDatasheetsBySku = AmazonDatasheet::groupedByNormalizedSku();
        $amazonSitePriceBySku = $this->amazonSitePriceBySku();
        $shopifyData = ShopifySku::mapByProductSkus($skus);
        $nrValues = AmazonDataView::whereIn('sku', $skus)->pluck('value', 'sku')->all();
        $nrValuesCi = [];
        foreach ($nrValues as $k => $v) {
            $nrValuesCi[strtoupper((string) $k)] ??= $v;
        }

        $lmpDetailsLookup = collect();
        try {
            $lmpDetailsLookup = AmazonSkuCompetitor::buildGroupedLookup('amazon')['details'] ?? collect();
        } catch (\Throwable $e) {
            Log::warning('Amazon price>LMP count: competitor lookup failed', [
                'error' => $e->getMessage(),
            ]);
        }

        $n = 0;
        foreach ($productMasters as $pm) {
            $sku = strtoupper(trim((string) $pm->sku));
            if ($sku === '' || str_contains($sku, 'PARENT')) {
                continue;
            }

            $shopify = $shopifyData[$pm->sku] ?? null;
            $inv = (float) ($shopify->inv ?? 0);
            if (! ($inv > 0)) {
                continue;
            }

            $skuClean = strtoupper(str_replace("\xC2\xA0", ' ', trim((string) $pm->sku)));
            $skuLookupKey = str_replace(' ', '', $skuClean);
            $amazonSheetKey = AmazonDatasheet::normalizeSkuForLookup((string) $pm->sku);
            $amazonSheet = AmazonDatasheet::pickBestForProductSku(
                (string) $pm->sku,
                $amazonDatasheetsBySku->get($amazonSheetKey)
                    ?? $amazonDatasheetsBySku->get($skuLookupKey)
                    ?? $amazonDatasheetsBySku->get($skuClean)
                    ?? $amazonDatasheetsBySku->get($sku)
            );
            $sheetPrice = $amazonSheet ? (float) ($amazonSheet->price ?? 0) : 0.0;
            $sitePrice = $amazonSitePriceBySku[$sku]
                ?? $amazonSitePriceBySku[strtoupper(str_replace("\xC2\xA0", ' ', trim((string) $pm->sku)))]
                ?? $amazonSitePriceBySku[$amazonSheetKey]
                ?? null;
            $nrRaw = $nrValues[$pm->sku] ?? $nrValuesCi[$sku] ?? null;
            $raw = is_array($nrRaw) ? $nrRaw : (is_string($nrRaw) ? json_decode($nrRaw, true) : null);
            $price = AmazonPushedPricePullService::displayedPrice(
                $sheetPrice,
                is_array($sitePrice) ? $sitePrice : null,
                is_array($raw) ? $raw : []
            );
            if (! ($price > 0)) {
                continue;
            }

            $linkedLmpSkus = $this->linkedLmpSkusForProduct((string) $pm->sku);
            $allLmpEntries = collect();
            foreach ($linkedLmpSkus as $linkedSku) {
                $lookupKey = AmazonSkuCompetitor::normalizeSkuKey($linkedSku);
                $entries = $lmpDetailsLookup->get($lookupKey);
                if ($entries instanceof \Illuminate\Support\Collection) {
                    $allLmpEntries = $allLmpEntries->merge($entries);
                }
            }
            $allLmpEntries = AmazonSkuCompetitor::applyIgnoreToSameAsins($allLmpEntries);
            $allLmpEntries = AmazonSkuCompetitor::dedupeByAsin($allLmpEntries);

            $lmp = 0.0;
            foreach ($allLmpEntries as $entry) {
                $mapped = $this->mapAmazonLmpEntry($entry, [], false);
                if (! empty($mapped['ignored'])) {
                    continue;
                }
                $landed = isset($mapped['landed_price'])
                    ? (float) $mapped['landed_price']
                    : (float) ($mapped['price'] ?? 0);
                if ($landed > 0 && ($lmp <= 0 || $landed < $lmp)) {
                    $lmp = $landed;
                }
            }

            if ($lmp > 0 && $price > $lmp) {
                $n++;
            }
        }

        return $n;
    }

    public function getAmazonColumnVisibility(Request $request)
    {
        $userId = auth()->id() ?? 'guest';
        $key = "amazon_sales_tabulator_column_visibility_{$userId}";
        
        $visibility = Cache::get($key, []);
        
        return response()->json($visibility);
    }

    /**
     * Refresh links for Amazon listings (quick method using existing ASIN data)
     */
    public function refreshAmazonLinks(Request $request)
    {
        try {
            $sku = $request->input('sku');
            $updateAll = $request->input('update_all', false);

            if ($updateAll) {
                // Update all SKUs using ASIN from amazon_datsheets
                $skus = ProductMaster::whereNull('deleted_at')
                    ->whereNotNull('sku')
                    ->where('sku', '!=', '')
                    ->where('sku', 'NOT LIKE', '%PARENT%')
                    ->pluck('sku')
                    ->unique()
                    ->values();

                $updated = 0;
                $skipped = 0;

                foreach ($skus as $currentSku) {
                    $result = $this->updateLinksFromAsin($currentSku);
                    if ($result['success']) {
                        $updated++;
                    } else {
                        $skipped++;
                    }
                }

                return response()->json([
                    'status' => 'success',
                    'message' => "Updated {$updated} SKUs, {$skipped} skipped (no ASIN)",
                    'updated' => $updated,
                    'skipped' => $skipped
                ]);
            } else {
                if (!$sku) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'SKU is required'
                    ], 400);
                }

                $result = $this->updateLinksFromAsin($sku);
                
                if ($result['success']) {
                    return response()->json([
                        'status' => 'success',
                        'message' => 'Links updated successfully',
                        'data' => $result['data']
                    ]);
                } else {
                    return response()->json([
                        'status' => 'error',
                        'message' => $result['message']
                    ], 400);
                }
            }
        } catch (\Exception $e) {
            Log::error('Error refreshing Amazon links', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to refresh links: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update links from ASIN in amazon_datsheets (fast method, no API calls)
     */
    private function updateLinksFromAsin($sku)
    {
        try {
            $amazonSheet = AmazonDatasheet::where('sku', $sku)->first();
            
            if (!$amazonSheet || !$amazonSheet->asin) {
                return [
                    'success' => false,
                    'message' => 'ASIN not found for this SKU'
                ];
            }

            $asin = $amazonSheet->asin;
            $buyerLink = "https://www.amazon.com/dp/{$asin}";
            $sellerLink = "https://sellercentral.amazon.com/inventory/ref=xx_invmgr_dnav_xx?asin={$asin}";

            // Update links in amazon_data_view
            $status = AmazonDataView::where('sku', $sku)->first();
            $existing = $status ? $status->value : [];

            $existing['buyer_link'] = $buyerLink;
            $existing['seller_link'] = $sellerLink;

            AmazonDataView::updateOrCreate(
                ['sku' => $sku],
                ['value' => $existing]
            );

            return [
                'success' => true,
                'data' => [
                    'sku' => $sku,
                    'asin' => $asin,
                    'buyer_link' => $buyerLink,
                    'seller_link' => $sellerLink
                ]
            ];

        } catch (\Exception $e) {
            Log::error('Error updating links from ASIN', [
                'sku' => $sku,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'message' => 'Error: ' . $e->getMessage()
            ];
        }
    }

    public function exportAmazonPricingCVR(Request $request)
    {
        return $this->amazonDataService->exportPricingCVRToCSV($request);
    }

    public function exportAmazonSpriceUpload(Request $request)
    {
        return $this->amazonDataService->exportSpriceForUpload($request);
    }

    public function downloadAmazonRatingsSample(Request $request)
    {
        return $this->amazonDataService->downloadRatingsSampleTemplate($request);
    }

    public function importAmazonRatings(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt'
        ]);

        try {
            $file = $request->file('file');
            $content = file_get_contents($file->getRealPath());
            $content = preg_replace('/^\x{FEFF}/u', '', $content); // Remove BOM
            $content = mb_convert_encoding($content, 'UTF-8', 'UTF-8');
            $csvData = array_map('str_getcsv', explode("\n", $content));
            $csvData = array_filter($csvData, function($row) {
                return count($row) > 0 && !empty(trim(implode('', $row)));
            });
            $header = array_shift($csvData); // Remove header

            $imported = 0;
            $skipped = 0;

            foreach ($csvData as $row) {
                $row = array_map('trim', $row); // Trim all elements
                if (empty($row) || count($row) < 1 || empty($row[0])) {
                    $skipped++;
                    continue;
                }

                if (count($row) !== count($header)) {
                    $skipped++;
                    continue;
                }

                $sku = strtoupper($row[0]);
                $rowData = array_combine($header, $row);
                unset($rowData['sku']);

                AmazonFbmManual::create([
                    'sku' => $sku,
                    'data' => json_encode($rowData)
                ]);

                $imported++;
            }

            return response()->json(['success' => 'Imported ' . $imported . ' ratings successfully' . ($skipped > 0 ? ', skipped ' . $skipped . ' invalid rows' : '')]);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Error importing ratings: ' . $e->getMessage()]);
        }
    }

    /**
     * Daily Red / Green / Pink CVR 30 counts for the CVR UP/DN pie history dots.
     * Red [0, 7), Green [7, 13], Pink > 13. INV ≤ 0 skipped when inv is stored.
     */
    public function getCvrBandHistory(Request $request)
    {
        $days = (int) $request->input('days', 30);
        if ($days < 7) {
            $days = 7;
        }
        if ($days > 90) {
            $days = 90;
        }

        $end = Carbon::now('America/Los_Angeles')->startOfDay();
        $start = $end->copy()->subDays($days - 1);
        $out = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $key = $d->toDateString();
            $out[$key] = [
                'date' => $key,
                'label' => $d->format('M d'),
                'red' => 0,
                'green' => 0,
                'pink' => 0,
            ];
        }

        AmazonSkuDailyData::query()
            ->whereBetween('record_date', [$start->toDateString(), $end->toDateString()])
            ->select(['id', 'record_date', 'daily_data'])
            ->orderBy('id')
            ->chunkById(2000, function ($chunk) use (&$out) {
                foreach ($chunk as $record) {
                    $dateKey = Carbon::parse($record->record_date)->toDateString();
                    if (! isset($out[$dateKey])) {
                        continue;
                    }
                    $data = is_array($record->daily_data)
                        ? $record->daily_data
                        : (json_decode($record->daily_data ?? '{}', true) ?: []);
                    if (isset($data['inv']) && (int) $data['inv'] <= 0) {
                        continue;
                    }
                    $views = (int) ($data['views'] ?? $data['sessions_l30'] ?? $data['sess30'] ?? 0);
                    $aL30 = (int) ($data['a_l30'] ?? $data['units_ordered_l30'] ?? 0);
                    $cvr = $views > 0
                        ? ($aL30 / $views) * 100
                        : (float) ($data['cvr_percent'] ?? 0);
                    if ($cvr > 13) {
                        $out[$dateKey]['pink']++;
                    } elseif ($cvr >= 7) {
                        $out[$dateKey]['green']++;
                    } else {
                        $out[$dateKey]['red']++;
                    }
                }
            });

        return response()->json([
            'success' => true,
            'days' => $days,
            'data' => array_values($out),
        ]);
    }

    /**
     * Daily 0 Sold vs Sold counts for the 0 Sold pie history graph.
     * Same definition as the amazon-tabulator pie / badge: child SKU, INV > 0,
     * then A L30 = 0 (0 Sold) vs A L30 > 0 (Sold). Missing days carry forward
     * instead of plotting 0.
     */
    public function getZeroSoldHistory(Request $request)
    {
        $days = (int) $request->input('days', 30);
        if ($days < 7) {
            $days = 7;
        }
        if ($days > 90) {
            $days = 90;
        }

        $end = Carbon::now('America/Los_Angeles')->startOfDay();
        $start = $end->copy()->subDays($days - 1);
        $lookback = $start->copy()->subDays(7);

        $reconstructed = $this->amazonReconstructZeroSoldByDate($lookback, $end);
        $badgeByDate = $this->amazonBadgeZeroSoldByDate($lookback, $end);
        $summaryByDate = $this->amazonSummaryZeroSoldByDate($lookback, $end);

        $maxMetrics = 0;
        foreach ($reconstructed as $row) {
            $maxMetrics = max($maxMetrics, (int) ($row['metrics_skus'] ?? 0));
        }
        $minFullDay = $maxMetrics > 0 ? max(50, (int) floor($maxMetrics * 0.4)) : 100;

        $carry = null;
        for ($d = $lookback->copy(); $d->lt($start); $d->addDay()) {
            $picked = $this->amazonPickZeroSoldDay(
                $d->toDateString(),
                $reconstructed,
                $badgeByDate,
                $summaryByDate,
                $minFullDay
            );
            if ($picked) {
                $carry = $picked;
            }
        }

        $out = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $key = $d->toDateString();
            $picked = $this->amazonPickZeroSoldDay(
                $key,
                $reconstructed,
                $badgeByDate,
                $summaryByDate,
                $minFullDay
            );
            if ($picked) {
                $carry = $picked;
                $row = $picked;
            } elseif ($carry) {
                $row = $carry;
                $row['source'] = 'carried';
            } else {
                continue;
            }
            $out[] = [
                'date' => $key,
                'label' => $d->format('M d'),
                'zero' => (int) $row['zero'],
                'sold' => (int) $row['sold'],
                'source' => $row['source'] ?? 'snapshot',
            ];
        }

        return response()->json([
            'success' => true,
            'days' => $days,
            'data' => $out,
        ]);
    }

    /**
     * Daily CVR Disc slab counts (same keys as amazon-tabulator CVR Disc rules).
     * INV ≤ 0 skipped when inv is stored.
     */
    public function getCvrDiscSlabHistory(Request $request)
    {
        $days = (int) $request->input('days', 30);
        if ($days < 7) {
            $days = 7;
        }
        if ($days > 90) {
            $days = 90;
        }

        $keys = ['eq-0', '0.01-1', '1-1.5', '1.5-2', '2-3', '3-4', '4-5', '5-6', '6-6.5', '6.5-7', 'gt-7'];
        $empty = array_fill_keys($keys, 0);
        $end = Carbon::now('America/Los_Angeles')->startOfDay();
        $start = $end->copy()->subDays($days - 1);
        $out = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $key = $d->toDateString();
            $out[$key] = array_merge([
                'date' => $key,
                'label' => $d->format('M d'),
            ], $empty);
        }

        AmazonSkuDailyData::query()
            ->whereBetween('record_date', [$start->toDateString(), $end->toDateString()])
            ->select(['id', 'record_date', 'daily_data'])
            ->orderBy('id')
            ->chunkById(2000, function ($chunk) use (&$out) {
                foreach ($chunk as $record) {
                    $dateKey = Carbon::parse($record->record_date)->toDateString();
                    if (! isset($out[$dateKey])) {
                        continue;
                    }
                    $data = is_array($record->daily_data)
                        ? $record->daily_data
                        : (json_decode($record->daily_data ?? '{}', true) ?: []);
                    if (isset($data['inv']) && (int) $data['inv'] <= 0) {
                        continue;
                    }
                    $views = (int) ($data['views'] ?? $data['sessions_l30'] ?? $data['sess30'] ?? 0);
                    $aL30 = (int) ($data['a_l30'] ?? $data['units_ordered_l30'] ?? 0);
                    $cvr = $views > 0
                        ? ($aL30 / $views) * 100
                        : (float) ($data['cvr_percent'] ?? 0);
                    $slab = $this->amazonCvrDiscSlabKey($cvr);
                    $out[$dateKey][$slab] = ((int) ($out[$dateKey][$slab] ?? 0)) + 1;
                }
            });

        return response()->json([
            'success' => true,
            'days' => $days,
            'data' => array_values($out),
        ]);
    }

    /**
     * Daily Dil → Target NROI slab counts (same keys as /amazon-tabulator-view Sprc Dil).
     * Dil = OV L30 ÷ INV. INV ≤ 0 skipped. Dil = 0 uses the 0–0 slab.
     */
    public function getDilGroiSlabHistory(Request $request)
    {
        $days = (int) $request->input('days', 30);
        if ($days < 7) {
            $days = 7;
        }
        if ($days > 90) {
            $days = 90;
        }

        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', 'amazon_dil_vs_groi')
            ->first();
        $unpacked = AmazonDilGroiRule::unpackStored(is_array($row?->visibility) ? $row->visibility : null);
        $rules = $unpacked['rules'] === []
            ? AmazonDilGroiRule::amazonDefaults()
            : AmazonDilGroiRule::ensureZeroToZero($unpacked['rules']);
        $keys = array_values(array_filter(array_map(
            static fn (array $rule): string => (string) ($rule['key'] ?? ''),
            $rules
        )));
        $keys[] = '_outside';
        $empty = array_fill_keys($keys, 0);

        $end = Carbon::now('America/Los_Angeles')->startOfDay();
        $start = $end->copy()->subDays($days - 1);
        $out = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $key = $d->toDateString();
            $out[$key] = array_merge([
                'date' => $key,
                'label' => $d->format('M d'),
            ], $empty);
        }

        AmazonSkuDailyData::query()
            ->whereBetween('record_date', [$start->toDateString(), $end->toDateString()])
            ->select(['id', 'sku', 'record_date', 'daily_data'])
            ->orderBy('id')
            ->chunkById(2000, function ($chunk) use (&$out, $rules) {
                foreach ($chunk as $record) {
                    $sku = strtoupper(trim((string) ($record->sku ?? '')));
                    if ($sku === '' || str_contains($sku, 'PARENT')) {
                        continue;
                    }
                    $dateKey = Carbon::parse($record->record_date)->toDateString();
                    if (! isset($out[$dateKey])) {
                        continue;
                    }
                    $data = is_array($record->daily_data)
                        ? $record->daily_data
                        : (json_decode($record->daily_data ?? '{}', true) ?: []);
                    if (! array_key_exists('inv', $data) && ! array_key_exists('l30', $data)) {
                        continue;
                    }
                    $inv = (int) ($data['inv'] ?? 0);
                    if ($inv <= 0) {
                        continue;
                    }
                    $l30 = (int) ($data['l30'] ?? $data['quantity'] ?? 0);
                    $dil = ($l30 / $inv) * 100;
                    $rule = AmazonDilGroiRule::match($dil, $rules);
                    $slab = $rule['key'] ?? '_outside';
                    $out[$dateKey][$slab] = ((int) ($out[$dateKey][$slab] ?? 0)) + 1;
                }
            });

        return response()->json([
            'success' => true,
            'days' => $days,
            'data' => array_values($out),
        ]);
    }

    private function amazonCvrDiscSlabKey(float $cvr): string
    {
        if (! is_finite($cvr) || $cvr <= 0) {
            return 'eq-0';
        }
        if ($cvr > 7) {
            return 'gt-7';
        }
        if ($cvr >= 6.5) {
            return '6.5-7';
        }
        if ($cvr >= 6) {
            return '6-6.5';
        }
        if ($cvr >= 5) {
            return '5-6';
        }
        if ($cvr >= 4) {
            return '4-5';
        }
        if ($cvr >= 3) {
            return '3-4';
        }
        if ($cvr >= 2) {
            return '2-3';
        }
        if ($cvr >= 1.5) {
            return '1.5-2';
        }
        if ($cvr >= 1) {
            return '1-1.5';
        }

        return '0.01-1';
    }

    /**
     * @param  array<string, array<string, int>>  $reconstructed
     * @param  array<string, array<string, int>>  $badge
     * @param  array<string, array<string, int>>  $summary
     * @return array{zero:int,sold:int,source:string}|null
     */
    private function amazonPickZeroSoldDay(
        string $date,
        array $reconstructed,
        array $badge,
        array $summary,
        int $minFullDay
    ): ?array {
        $r = $reconstructed[$date] ?? null;
        $b = $badge[$date] ?? null;
        $s = $summary[$date] ?? null;
        $rTotal = $this->amazonZeroSoldRowTotal($r);
        $bTotal = $this->amazonZeroSoldRowTotal($b);
        $sTotal = $this->amazonZeroSoldRowTotal($s);
        $metrics = (int) ($r['metrics_skus'] ?? 0);

        if ($r && $rTotal > 0 && $metrics >= $minFullDay) {
            return ['zero' => (int) $r['zero'], 'sold' => (int) $r['sold'], 'source' => 'snapshot'];
        }
        if ($bTotal > 0) {
            return ['zero' => (int) $b['zero'], 'sold' => (int) $b['sold'], 'source' => 'badge'];
        }
        if ($sTotal > 0) {
            return ['zero' => (int) $s['zero'], 'sold' => (int) $s['sold'], 'source' => 'summary'];
        }
        if ($r && $rTotal > 0) {
            return ['zero' => (int) $r['zero'], 'sold' => (int) $r['sold'], 'source' => 'snapshot'];
        }

        return null;
    }

    private function amazonZeroSoldRowTotal(?array $row): int
    {
        if (! $row) {
            return 0;
        }

        return (int) ($row['zero'] ?? 0) + (int) ($row['sold'] ?? 0);
    }

    /**
     * Count INV > 0 child SKUs per day from amazon_sku_daily_data.
     * Price-only stub rows (no A L30 / views) are ignored.
     *
     * @return array<string, array{zero:int,sold:int,metrics_skus:int}>
     */
    private function amazonReconstructZeroSoldByDate(Carbon $start, Carbon $end): array
    {
        $invHist = $this->amazonInvHistoryBySkuDate($start, $end);
        $currentInv = $this->amazonCurrentShopifyInvBySku();
        $byDateSku = [];

        AmazonSkuDailyData::query()
            ->whereBetween('record_date', [$start->toDateString(), $end->toDateString()])
            ->select(['id', 'sku', 'record_date', 'daily_data'])
            ->orderBy('id')
            ->chunkById(2000, function ($chunk) use (&$byDateSku) {
                foreach ($chunk as $record) {
                    $skuRaw = strtoupper(trim((string) ($record->sku ?? '')));
                    if ($skuRaw === '' || str_contains($skuRaw, 'PARENT')) {
                        continue;
                    }
                    $dateKey = Carbon::parse($record->record_date)->toDateString();
                    $data = is_array($record->daily_data)
                        ? $record->daily_data
                        : (json_decode($record->daily_data ?? '{}', true) ?: []);
                    if (! $this->amazonDailyRowHasSalesMetrics($data)) {
                        continue;
                    }
                    $skuKey = ShopifySku::normalizeSkuForShopifyLookup($skuRaw) ?: $skuRaw;
                    $byDateSku[$dateKey][$skuKey] = [
                        'a_l30' => (int) ($data['a_l30'] ?? $data['units_ordered_l30'] ?? 0),
                        'inv' => array_key_exists('inv', $data) && $data['inv'] !== null && $data['inv'] !== ''
                            ? (int) $data['inv']
                            : null,
                    ];
                }
            });

        $out = [];
        foreach ($byDateSku as $dateKey => $skus) {
            $zero = 0;
            $sold = 0;
            foreach ($skus as $skuKey => $row) {
                $inv = $row['inv'];
                if ($inv === null) {
                    $inv = $this->amazonLookupInvOnDate($skuKey, $dateKey, $invHist, $currentInv);
                }
                if ($inv === null || $inv <= 0) {
                    continue;
                }
                if ((int) $row['a_l30'] > 0) {
                    $sold++;
                } else {
                    $zero++;
                }
            }
            $out[$dateKey] = [
                'zero' => $zero,
                'sold' => $sold,
                'metrics_skus' => count($skus),
            ];
        }

        return $out;
    }

    private function amazonDailyRowHasSalesMetrics(array $data): bool
    {
        return array_key_exists('a_l30', $data)
            || array_key_exists('units_ordered_l30', $data)
            || array_key_exists('views', $data)
            || array_key_exists('sessions_l30', $data);
    }

    /**
     * @return array<string, array<string, int>> sku-norm => date => closing inv
     */
    private function amazonInvHistoryBySkuDate(Carbon $start, Carbon $end): array
    {
        if (! Schema::hasTable('shopifysku_inventory_history')) {
            return [];
        }

        $bySku = [];
        $lookback = $start->copy()->subDays(30)->toDateString();
        DB::table('shopifysku_inventory_history')
            ->whereBetween('snapshot_date', [$lookback, $end->toDateString()])
            ->select(['id', 'sku', 'snapshot_date', 'closing_inventory'])
            ->orderBy('id')
            ->chunkById(3000, function ($rows) use (&$bySku) {
                foreach ($rows as $row) {
                    $norm = ShopifySku::normalizeSkuForShopifyLookup((string) ($row->sku ?? ''));
                    if ($norm === '') {
                        continue;
                    }
                    $d = Carbon::parse($row->snapshot_date)->toDateString();
                    $bySku[$norm][$d] = (int) ($row->closing_inventory ?? 0);
                }
            });

        return $bySku;
    }

    /**
     * Last Shopify closing INV before today PT, keyed by normalized SKU.
     *
     * @return array<string, int>
     */
    private function amazonPreviousShopifyInvBySku(): array
    {
        if (! Schema::hasTable('shopifysku_inventory_history')) {
            return [];
        }

        $todayPt = Carbon::now('America/Los_Angeles')->toDateString();
        $prevBySku = [];
        $prevDateBySku = [];
        DB::table('shopifysku_inventory_history')
            ->where('snapshot_date', '<', $todayPt)
            ->select(['id', 'sku', 'snapshot_date', 'closing_inventory'])
            ->orderBy('id')
            ->chunkById(3000, function ($rows) use (&$prevBySku, &$prevDateBySku) {
                foreach ($rows as $row) {
                    $norm = ShopifySku::normalizeSkuForShopifyLookup((string) ($row->sku ?? ''));
                    if ($norm === '') {
                        continue;
                    }
                    $date = Carbon::parse($row->snapshot_date)->toDateString();
                    if (isset($prevDateBySku[$norm]) && $prevDateBySku[$norm] > $date) {
                        continue;
                    }
                    $prevDateBySku[$norm] = $date;
                    $prevBySku[$norm] = (int) ($row->closing_inventory ?? 0);
                }
            });

        return $prevBySku;
    }

    /**
     * @return array<string, int>
     */
    private function amazonCurrentShopifyInvBySku(): array
    {
        $current = [];
        ShopifySku::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->select(['id', 'sku', 'inv'])
            ->orderBy('id')
            ->chunkById(3000, function ($rows) use (&$current) {
                foreach ($rows as $row) {
                    $norm = ShopifySku::normalizeSkuForShopifyLookup((string) $row->sku);
                    if ($norm === '' || isset($current[$norm])) {
                        continue;
                    }
                    $current[$norm] = (int) ($row->inv ?? 0);
                }
            });

        return $current;
    }

    /**
     * @param  array<string, array<string, int>>  $invHist
     * @param  array<string, int>  $currentInv
     */
    private function amazonLookupInvOnDate(string $skuNorm, string $date, array $invHist, array $currentInv): ?int
    {
        if ($skuNorm === '') {
            return $currentInv[$skuNorm] ?? null;
        }
        $hist = $invHist[$skuNorm] ?? null;
        if (is_array($hist) && $hist !== []) {
            if (isset($hist[$date])) {
                return (int) $hist[$date];
            }
            $best = null;
            foreach ($hist as $d => $qty) {
                if ($d <= $date && ($best === null || $d > $best)) {
                    $best = $d;
                }
            }
            if ($best !== null) {
                return (int) $hist[$best];
            }
        }

        return $currentInv[$skuNorm] ?? null;
    }

    /**
     * @return array<string, array{zero:int,sold:int}>
     */
    private function amazonBadgeZeroSoldByDate(Carbon $start, Carbon $end): array
    {
        $out = [];
        AmazonDailyBadgeStat::query()
            ->whereBetween('snapshot_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('snapshot_date')
            ->get(['snapshot_date', 'zero_sold_count', 'sold_count'])
            ->each(function ($row) use (&$out) {
                $d = Carbon::parse($row->snapshot_date)->toDateString();
                $zero = (int) $row->zero_sold_count;
                $sold = (int) $row->sold_count;
                if ($zero + $sold <= 0) {
                    return;
                }
                $out[$d] = ['zero' => $zero, 'sold' => $sold];
            });

        return $out;
    }

    /**
     * @return array<string, array{zero:int,sold:int}>
     */
    private function amazonSummaryZeroSoldByDate(Carbon $start, Carbon $end): array
    {
        $out = [];
        AmazonChannelSummary::query()
            ->where('channel', 'amazon')
            ->whereBetween('snapshot_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('snapshot_date')
            ->get(['snapshot_date', 'summary_data'])
            ->each(function ($row) use (&$out) {
                $data = is_array($row->summary_data) ? $row->summary_data : [];
                $d = Carbon::parse($row->snapshot_date)->toDateString();
                $zero = (int) ($data['zero_sold_count'] ?? 0);
                $sold = (int) ($data['sold_count'] ?? 0);
                if ($zero + $sold <= 0) {
                    return;
                }
                $out[$d] = ['zero' => $zero, 'sold' => $sold];
            });

        return $out;
    }

    public function getMetricsHistory(Request $request)
    {
        $days = (int) $request->input('days', 30); // Default L30; 0 = lifetime
        $sku = $request->input('sku'); // Optional SKU filter
        $skus = $request->input('skus'); // Optional array of SKUs (INV > 0 aggregate)
        $skuNorm = $sku ? strtoupper(trim(str_replace("\xC2\xA0", ' ', (string) $sku))) : null;

        // Pacific window — include today PT so live CVR L30 matches the tabulator.
        $endDate = Carbon::now('America/Los_Angeles')->startOfDay();
        if ($days === 0) {
            $startDate = null; // lifetime — no lower bound
        } else {
            if ($days < 7) {
                $days = 7;
            }
            $startDate = $endDate->copy()->subDays($days - 1);
        }

        $dataByDate = [];

        try {
            $query = AmazonSkuDailyData::where('record_date', '<=', $endDate->toDateString())
                ->orderBy('record_date', 'asc');
            if ($startDate) {
                $query->where('record_date', '>=', $startDate->toDateString());
            }

            if ($skuNorm) {
                $sellerMsku = AmazonDatasheet::resolveSellerMskuByProductKey($skuNorm);
                $skuCandidates = array_values(array_unique(array_filter([
                    $skuNorm,
                    $sellerMsku ? strtoupper(trim($sellerMsku)) : null,
                ])));
                $compact = AmazonDatasheet::normalizeSkuForLookup($skuNorm);

                $metricsData = (clone $query)->where(function ($q) use ($skuCandidates, $compact) {
                    if (! empty($skuCandidates)) {
                        $q->whereIn('sku', $skuCandidates);
                    }
                    if ($compact !== '') {
                        $q->orWhereRaw(
                            "UPPER(REPLACE(REPLACE(TRIM(COALESCE(sku,'')), UNHEX('C2A0'), ' '), ' ', '')) = ?",
                            [$compact]
                        );
                    }
                })->get();

                foreach ($metricsData as $record) {
                    $mapped = $this->amazonMapSkuDailyRecord($record);
                    if ($mapped) {
                        $dataByDate[$mapped['full_date']] = $mapped;
                    }
                }
            } else {
                if ($skus) {
                    $skuArray = is_string($skus) ? json_decode($skus, true) : $skus;
                    if (is_array($skuArray) && count($skuArray) > 0) {
                        $query->whereIn('sku', array_map(function ($s) {
                            return strtoupper(trim(str_replace("\xC2\xA0", ' ', (string) $s)));
                        }, $skuArray));
                    }
                }

                $metricsData = $query->get()->groupBy('record_date');

                foreach ($metricsData as $date => $records) {
                    $dateKey = Carbon::parse($date)->format('Y-m-d');

                    $totalWeightedPrice = 0;
                    $totalL30 = 0;
                    $totalViews = 0;
                    $totalAd = 0;
                    $adCount = 0;
                    foreach ($records as $record) {
                        $daily = is_array($record->daily_data)
                            ? $record->daily_data
                            : (json_decode($record->daily_data ?? '{}', true) ?: []);
                        $price = (float) ($daily['price'] ?? 0);
                        $aL30 = (float) ($daily['a_l30'] ?? 0);
                        $views = (float) ($daily['views'] ?? 0);
                        $totalWeightedPrice += $price * $aL30;
                        $totalL30 += $aL30;
                        $totalViews += $views;
                        $totalAd += (float) ($daily['ad_percent'] ?? 0);
                        $adCount++;
                    }
                    $avgPrice = $totalL30 > 0 ? ($totalWeightedPrice / $totalL30) : 0;
                    // Weighted CVR = Σ A_L30 / Σ views (matches summary badge / tabulator)
                    $avgCvr = $totalViews > 0 ? (($totalL30 / $totalViews) * 100) : 0;
                    if ($totalViews <= 0 && $avgCvr <= 0) {
                        continue;
                    }

                    $dataByDate[$dateKey] = [
                        'date' => $dateKey,
                        'date_formatted' => Carbon::parse($date)->format('M d'),
                        'avg_price' => round($avgPrice, 2),
                        'total_views' => (int) $totalViews,
                        'avg_cvr_percent' => round($avgCvr, 2),
                        'avg_ad_percent' => round($adCount > 0 ? ($totalAd / $adCount) : 0, 2),
                    ];
                }
            }

            // Only fall back when aggregate has nothing; SKU charts may still get a live overlay.
            if (empty($dataByDate) && ! $skuNorm) {
                throw new \Exception('No data in new table, trying fallback');
            }
        } catch (\Exception $e) {
            Log::info('No Amazon daily metrics data available. Historical data will be populated by metrics collection command.');
        }

        // 30-day window can start after the last full collect (views/cvr stopped ~Jul 18).
        // If this window has almost no real CVR rows, pull earlier collected days from the same table.
        if ($skuNorm && $startDate) {
            $realCvrDays = 0;
            foreach ($dataByDate as $row) {
                if ((int) ($row['views'] ?? 0) > 0) {
                    $realCvrDays++;
                }
            }
            if ($realCvrDays < 5) {
                $lookFrom = $startDate->copy()->subDays(90)->toDateString();
                $lookTo = $startDate->copy()->subDay()->toDateString();
                foreach ($this->amazonSkuDailyRecordsForSku($skuNorm, $lookFrom, $lookTo) as $record) {
                    $mapped = $this->amazonMapSkuDailyRecord($record);
                    if ($mapped && (int) ($mapped['views'] ?? 0) > 0) {
                        $dataByDate[$mapped['full_date']] = $mapped;
                    }
                }
                if ($dataByDate !== []) {
                    $keys = array_keys($dataByDate);
                    sort($keys);
                    $earliest = Carbon::parse($keys[0], 'America/Los_Angeles')->startOfDay();
                    if ($earliest->lt($startDate)) {
                        $startDate = $earliest;
                    }
                }
            }
        }

        // Overlay live amazon_datsheets for Pacific today so the chart matches CVR L30 on the tabulator.
        if ($skuNorm) {
            $live = $this->resolveAmazonDatasheetForMetrics($skuNorm);
            if ($live) {
                $todayKey = $endDate->toDateString();
                $views = (int) ($live->sessions_l30 ?? 0);
                // Today's saved snapshot holds A L30 from real Amz orders (same as the tabulator);
                // datasheet units_ordered_l30 is only a fallback when no snapshot exists yet.
                $aL30 = isset($dataByDate[$todayKey]['a_l30'])
                    ? (int) $dataByDate[$todayKey]['a_l30']
                    : (int) ($live->units_ordered_l30 ?? 0);
                $price = round((float) ($live->price ?? 0), 2);
                $cvr = $views > 0 ? round(($aL30 / $views) * 100, 2) : 0;
                if ($views > 0 || $aL30 > 0 || $cvr > 0) {
                    $liveSprice = $price;
                    $dataView = AmazonDataView::where('sku', $skuNorm)->first();
                    $prmtLive = $dataByDate[$todayKey]['prmt_pct'] ?? null;
                    if ($dataView) {
                        $dvVal = is_array($dataView->value)
                            ? $dataView->value
                            : (json_decode($dataView->value ?? '{}', true) ?: []);
                        $spLive = isset($dvVal['SPRICE']) ? round((float) $dvVal['SPRICE'], 2) : 0;
                        if ($spLive > 0) {
                            $liveSprice = $spLive;
                        }
                        if (isset($dvVal['PEF_PRMT_PCT']) && is_numeric($dvVal['PEF_PRMT_PCT'])) {
                            $prmtLive = round((float) $dvVal['PEF_PRMT_PCT'], 2);
                        }
                    }

                    $dataByDate[$todayKey] = [
                        'date' => $todayKey,
                        'full_date' => $todayKey,
                        'source' => 'live',
                        'date_formatted' => $endDate->format('M d'),
                        'price' => $price,
                        'sprice' => $liveSprice,
                        'views' => $views,
                        'cvr_percent' => $cvr,
                        'ad_percent' => round((float) ($dataByDate[$todayKey]['ad_percent'] ?? 0), 2),
                        'a_l30' => $aL30,
                        'inv' => $dataByDate[$todayKey]['inv'] ?? $this->amazonCurrentShopifyInvForSku($skuNorm),
                        'inv_amz' => $dataByDate[$todayKey]['inv_amz'] ?? null,
                        'l30' => $dataByDate[$todayKey]['l30'] ?? null,
                        'prmt_pct' => $prmtLive,
                        'cpn_pct' => $dataByDate[$todayKey]['cpn_pct'] ?? null,
                        'push_prc' => $dataByDate[$todayKey]['push_prc'] ?? null,
                    ];
                }
            }
        }

        // Seed carry-forward from the last snapshot before the window so early days
        // keep the last known CVR / price instead of blank or 0%.
        $carry = null;
        if ($skuNorm && $startDate) {
            $sellerMsku = AmazonDatasheet::resolveSellerMskuByProductKey($skuNorm);
            $skuCandidates = array_values(array_unique(array_filter([
                $skuNorm,
                $sellerMsku ? strtoupper(trim($sellerMsku)) : null,
            ])));
            $compact = AmazonDatasheet::normalizeSkuForLookup($skuNorm);
            $prior = AmazonSkuDailyData::query()
                ->where('record_date', '<', $startDate->toDateString())
                ->where(function ($q) use ($skuCandidates, $compact) {
                    if (! empty($skuCandidates)) {
                        $q->whereIn('sku', $skuCandidates);
                    }
                    if ($compact !== '') {
                        $q->orWhereRaw(
                            "UPPER(REPLACE(REPLACE(TRIM(COALESCE(sku,'')), UNHEX('C2A0'), ' '), ' ', '')) = ?",
                            [$compact]
                        );
                    }
                })
                ->orderByDesc('record_date')
                ->first();
            if ($prior) {
                $priorData = is_array($prior->daily_data)
                    ? $prior->daily_data
                    : (json_decode($prior->daily_data ?? '{}', true) ?: []);
                $pViews = (int) ($priorData['views'] ?? $priorData['sessions_l30'] ?? 0);
                $pAl30 = (int) ($priorData['a_l30'] ?? $priorData['units_ordered_l30'] ?? 0);
                $carry = [
                    'price' => round((float) ($priorData['price'] ?? 0), 2),
                    'sprice' => isset($priorData['sprice']) ? round((float) $priorData['sprice'], 2) : round((float) ($priorData['price'] ?? 0), 2),
                    'views' => $pViews,
                    'cvr_percent' => $pViews > 0
                        ? round(($pAl30 / $pViews) * 100, 2)
                        : round((float) ($priorData['cvr_percent'] ?? 0), 2),
                    'ad_percent' => round((float) ($priorData['ad_percent'] ?? 0), 2),
                    'a_l30' => $pAl30,
                    'inv' => isset($priorData['inv']) ? (int) $priorData['inv'] : null,
                    'inv_amz' => isset($priorData['inv_amz']) ? (int) $priorData['inv_amz'] : null,
                    'l30' => isset($priorData['l30']) ? (int) $priorData['l30'] : null,
                    'prmt_pct' => isset($priorData['prmt_pct']) && is_numeric($priorData['prmt_pct']) ? round((float) $priorData['prmt_pct'], 2) : null,
                    'cpn_pct' => isset($priorData['cpn_pct']) && is_numeric($priorData['cpn_pct']) ? round((float) $priorData['cpn_pct'], 2) : null,
                    'push_prc' => isset($priorData['push_prc']) && is_numeric($priorData['push_prc']) ? round((float) $priorData['push_prc'], 2) : null,
                ];
            }
        }

        // Full requested window, day-by-day. Missing collection days inherit the last
        // known values (forward-fill) — never invent 0% / $0 cliffs.
        if ($startDate) {
            $filled = [];
            $todayKey = $endDate->toDateString();
            $currentDate = $startDate->copy();
            while ($currentDate->lte($endDate)) {
                $dateKey = $currentDate->format('Y-m-d');
                if (isset($dataByDate[$dateKey]) && ! $this->amazonHistoryPointIsEmpty($dataByDate[$dateKey], (bool) $skuNorm)) {
                    $carry = $dataByDate[$dateKey];
                    $row = $dataByDate[$dateKey];
                    $row['full_date'] = $dateKey;
                    $row['source'] = ($row['source'] ?? null) === 'live' || $dateKey === $todayKey ? 'live' : 'snapshot';
                    $filled[$dateKey] = $row;
                } elseif ($carry !== null) {
                    $row = $carry;
                    $row['date'] = $dateKey;
                    $row['full_date'] = $dateKey;
                    $row['source'] = 'carried';
                    $row['date_formatted'] = $currentDate->format('M d');
                    $v = (int) ($carry['views'] ?? $carry['total_views'] ?? 0);
                    $a = (int) ($carry['a_l30'] ?? 0);
                    if ($skuNorm) {
                        $row['cvr_percent'] = $v > 0
                            ? round(($a / $v) * 100, 2)
                            : (float) ($carry['cvr_percent'] ?? 0);
                    } else {
                        $tv = (int) ($carry['total_views'] ?? 0);
                        $tl = (float) ($carry['total_l30'] ?? 0);
                        $row['avg_cvr_percent'] = $tv > 0
                            ? round(($tl / $tv) * 100, 2)
                            : (float) ($carry['avg_cvr_percent'] ?? 0);
                    }
                    $filled[$dateKey] = $row;
                }
                $currentDate->addDay();
            }
            if ($filled !== []) {
                $dataByDate = $filled;
            }
        }

        if ($skuNorm) {
            $this->amazonFillSkuInvOnHistory($dataByDate, $skuNorm, $startDate, $endDate);
        }

        ksort($dataByDate);

        return response()->json(array_values($dataByDate));
    }

    /**
     * INV chart reads amazon_sku_daily_data.inv. Snapshots stopped storing INV,
     * so fill missing days from Shopify inventory history and pin today to live INV.
     *
     * @param  array<string, array<string, mixed>>  $dataByDate
     */
    private function amazonFillSkuInvOnHistory(array &$dataByDate, string $skuNorm, ?Carbon $startDate, Carbon $endDate): void
    {
        $skuKey = ShopifySku::normalizeSkuForShopifyLookup($skuNorm) ?: $skuNorm;
        $liveInv = $this->amazonCurrentShopifyInvForSku($skuNorm);
        $histStart = $startDate ? $startDate->copy() : $endDate->copy()->subDays(29);
        if (! $startDate && $dataByDate !== []) {
            $keys = array_keys($dataByDate);
            sort($keys);
            $histStart = Carbon::parse((string) $keys[0], 'America/Los_Angeles')->startOfDay();
        }
        $invHist = [];
        $carryInv = null;
        if (Schema::hasTable('shopifysku_inventory_history')) {
            $skuMatch = function ($q) use ($skuNorm, $skuKey) {
                $q->where('sku', $skuNorm)->orWhere('sku', $skuKey);
            };
            $prior = DB::table('shopifysku_inventory_history')
                ->where($skuMatch)
                ->where('snapshot_date', '<', $histStart->toDateString())
                ->orderByDesc('snapshot_date')
                ->orderByDesc('id')
                ->first(['sku', 'snapshot_date', 'closing_inventory']);
            if ($prior) {
                $carryInv = (int) ($prior->closing_inventory ?? 0);
            }
            DB::table('shopifysku_inventory_history')
                ->whereBetween('snapshot_date', [$histStart->toDateString(), $endDate->toDateString()])
                ->where($skuMatch)
                ->orderBy('id')
                ->get(['sku', 'snapshot_date', 'closing_inventory'])
                ->each(function ($row) use (&$invHist, $skuKey) {
                    $norm = ShopifySku::normalizeSkuForShopifyLookup((string) ($row->sku ?? ''));
                    if ($norm !== $skuKey && strtoupper(trim((string) $row->sku)) !== $skuKey) {
                        return;
                    }
                    $invHist[Carbon::parse($row->snapshot_date)->toDateString()] = (int) ($row->closing_inventory ?? 0);
                });
        }

        $todayKey = $endDate->toDateString();
        $currentDate = $histStart->copy();
        while ($currentDate->lte($endDate)) {
            $dateKey = $currentDate->format('Y-m-d');
            $inv = null;
            if (isset($invHist[$dateKey])) {
                $inv = (int) $invHist[$dateKey];
            } elseif (isset($dataByDate[$dateKey]['inv']) && $dataByDate[$dateKey]['inv'] !== null && $dataByDate[$dateKey]['inv'] !== '') {
                $inv = (int) $dataByDate[$dateKey]['inv'];
            } elseif ($carryInv !== null) {
                $inv = $carryInv;
            } elseif ($liveInv !== null) {
                $inv = $liveInv;
            }

            if ($dateKey === $todayKey && $liveInv !== null) {
                $inv = $liveInv;
            }

            if ($inv !== null) {
                $carryInv = $inv;
                if (! isset($dataByDate[$dateKey])) {
                    $dataByDate[$dateKey] = [
                        'date' => $dateKey,
                        'full_date' => $dateKey,
                        'source' => $dateKey === $todayKey ? 'live' : 'snapshot',
                        'date_formatted' => $currentDate->format('M d'),
                        'price' => 0,
                        'sprice' => 0,
                        'views' => 0,
                        'cvr_percent' => 0,
                        'a_l30' => 0,
                        'inv' => $inv,
                        'inv_amz' => null,
                        'l30' => null,
                    ];
                } else {
                    $dataByDate[$dateKey]['inv'] = $inv;
                }
            }

            $currentDate->addDay();
        }
    }

    private function amazonCurrentShopifyInvForSku(string $skuNorm): ?int
    {
        $skuKey = ShopifySku::normalizeSkuForShopifyLookup($skuNorm) ?: $skuNorm;
        $row = ShopifySku::query()
            ->where(function ($q) use ($skuNorm, $skuKey) {
                $q->where('sku', $skuNorm)->orWhere('sku', $skuKey);
            })
            ->orderBy('id')
            ->first(['sku', 'inv']);
        if (! $row) {
            $row = ShopifySku::query()
                ->whereNotNull('sku')
                ->get(['sku', 'inv'])
                ->first(function ($item) use ($skuKey) {
                    return ShopifySku::normalizeSkuForShopifyLookup((string) $item->sku) === $skuKey;
                });
        }

        return $row && $row->inv !== null ? (int) $row->inv : null;
    }

    private function amazonSkuDailyRecordsForSku(string $skuNorm, ?string $fromDate, ?string $toDate)
    {
        $sellerMsku = AmazonDatasheet::resolveSellerMskuByProductKey($skuNorm);
        $skuCandidates = array_values(array_unique(array_filter([
            $skuNorm,
            $sellerMsku ? strtoupper(trim($sellerMsku)) : null,
        ])));
        $compact = AmazonDatasheet::normalizeSkuForLookup($skuNorm);

        $q = AmazonSkuDailyData::query()->orderBy('record_date', 'asc');
        if ($fromDate) {
            $q->where('record_date', '>=', $fromDate);
        }
        if ($toDate) {
            $q->where('record_date', '<=', $toDate);
        }

        return $q->where(function ($inner) use ($skuCandidates, $compact) {
            if (! empty($skuCandidates)) {
                $inner->whereIn('sku', $skuCandidates);
            }
            if ($compact !== '') {
                $inner->orWhereRaw(
                    "UPPER(REPLACE(REPLACE(TRIM(COALESCE(sku,'')), UNHEX('C2A0'), ' '), ' ', '')) = ?",
                    [$compact]
                );
            }
        })->get();
    }

    /** Map amazon_sku_daily_data row. Skip sprice-only / blank metric days. */
    private function amazonMapSkuDailyRecord($record): ?array
    {
        $data = is_array($record->daily_data)
            ? $record->daily_data
            : (json_decode($record->daily_data ?? '{}', true) ?: []);
        $dateKey = Carbon::parse($record->record_date)->format('Y-m-d');
        $views = (int) ($data['views'] ?? $data['sessions_l30'] ?? $data['sess30'] ?? 0);
        $aL30 = (int) ($data['a_l30'] ?? $data['units_ordered_l30'] ?? 0);
        $cvr = $views > 0
            ? round(($aL30 / $views) * 100, 2)
            : round((float) ($data['cvr_percent'] ?? 0), 2);
        $hasPrmt = isset($data['prmt_pct']) && is_numeric($data['prmt_pct']);
        $hasCpn = isset($data['cpn_pct']) && is_numeric($data['cpn_pct']);
        $hasPush = isset($data['push_prc']) && is_numeric($data['push_prc']) && (float) $data['push_prc'] > 0;
        $hasSprice = isset($data['sprice']) && is_numeric($data['sprice']) && (float) $data['sprice'] > 0;
        if ($views <= 0 && $aL30 <= 0 && $cvr <= 0 && ! $hasPrmt && ! $hasCpn && ! $hasPush && ! $hasSprice) {
            return null;
        }
        $spriceHist = isset($data['sprice']) ? round((float) $data['sprice'], 2) : null;

        return [
            'date' => $dateKey,
            'full_date' => $dateKey,
            'source' => 'snapshot',
            'date_formatted' => Carbon::parse($record->record_date)->format('M d'),
            'price' => round((float) ($data['price'] ?? 0), 2),
            'sprice' => ($spriceHist !== null && $spriceHist > 0)
                ? $spriceHist
                : round((float) ($data['price'] ?? 0), 2),
            'prmt_pct' => isset($data['prmt_pct']) && is_numeric($data['prmt_pct']) ? round((float) $data['prmt_pct'], 2) : null,
            'cpn_pct' => isset($data['cpn_pct']) && is_numeric($data['cpn_pct']) ? round((float) $data['cpn_pct'], 2) : null,
            'push_prc' => isset($data['push_prc']) && is_numeric($data['push_prc']) ? round((float) $data['push_prc'], 2) : null,
            'views' => $views,
            'cvr_percent' => $cvr,
            'ad_percent' => round((float) ($data['ad_percent'] ?? 0), 2),
            'a_l30' => $aL30,
            'inv' => isset($data['inv']) ? (int) $data['inv'] : null,
            'inv_amz' => isset($data['inv_amz']) ? (int) $data['inv_amz'] : null,
            'l30' => isset($data['l30']) ? (int) $data['l30'] : null,
        ];
    }

    /** True when a daily snapshot has no sessions/units — a collection gap, not a real 0% CVR. */
    private function amazonHistoryPointIsEmpty(array $row, bool $isSku): bool
    {
        if ($isSku) {
            return (int) ($row['views'] ?? 0) <= 0
                && (int) ($row['a_l30'] ?? 0) <= 0
                && (float) ($row['cvr_percent'] ?? 0) <= 0;
        }

        return (int) ($row['total_views'] ?? 0) <= 0
            && (float) ($row['avg_cvr_percent'] ?? 0) <= 0;
    }

    /**
     * Resolve amazon_datsheets row for SKU metrics chart live overlay
     * (same compact/space matching as amazon-tabulator-view).
     */
    private function resolveAmazonDatasheetForMetrics(string $skuNorm): ?AmazonDatasheet
    {
        $sellerMsku = AmazonDatasheet::resolveSellerMskuByProductKey($skuNorm);
        $candidates = AmazonDatasheet::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->where(function ($q) use ($skuNorm, $sellerMsku) {
                $q->whereRaw('UPPER(TRIM(REPLACE(sku, UNHEX(\'C2A0\'), \' \'))) = ?', [$skuNorm]);
                if ($sellerMsku) {
                    $q->orWhereRaw('UPPER(TRIM(REPLACE(sku, UNHEX(\'C2A0\'), \' \'))) = ?', [strtoupper(trim($sellerMsku))]);
                }
                $compact = AmazonDatasheet::normalizeSkuForLookup($skuNorm);
                if ($compact !== '') {
                    $q->orWhereRaw(
                        "UPPER(REPLACE(REPLACE(TRIM(COALESCE(sku,'')), UNHEX('C2A0'), ' '), ' ', '')) = ?",
                        [$compact]
                    );
                }
            })
            ->get();

        return AmazonDatasheet::pickBestForProductSku($skuNorm, $candidates);
    }

    public function saveAmazonColumnVisibility(Request $request)
    {
        $userId = auth()->id();
        $key = "amazon_sales_tabulator_column_visibility_{$userId}";
        $visibility = $request->input('visibility', []);
        Cache::put($key, $visibility, now()->addDays(30));
        return response()->json(['success' => true]);
    }

    public function updateAmazonRating(Request $request)
    {
        $sku = strtoupper(trim($request->input('sku')));
        $rating = $request->input('rating');

        // Validate rating
        if (!is_numeric($rating) || $rating < 0 || $rating > 5) {
            return response()->json([
                'success' => false,
                'error' => 'Rating must be a number between 0 and 5'
            ], 400);
        }

        try {
            // Find or create the manual data record
            $manual = AmazonFbmManual::firstOrNew(['sku' => $sku]);
            
            // Decode existing data
            $data = $manual->data ? json_decode($manual->data, true) : [];
            
            // Update rating
            $data['rating'] = floatval($rating);
            
            // Save
            $manual->data = json_encode($data);
            $manual->save();

            return response()->json([
                'success' => true,
                'message' => 'Rating updated successfully',
                'rating' => floatval($rating)
            ]);
        } catch (\Exception $e) {
            Log::error('Error updating Amazon rating: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => 'Error updating rating'
            ], 500);
        }
    }

    /**
     * Auto-save daily summary snapshot (only once per day)
     * Uses JSON storage - flexible and matches JavaScript exactly
     */
    private function saveDailySummaryIfNeeded($products)
    {
        try {
            $today = now()->toDateString();
            
            // No cache - always update when page loads
            // Uses updateOrCreate so it updates existing record for today
            
            // Filter: !is_parent_summary && INV > 0 && NR !== 'NR' (EXACT JavaScript logic with RL filter)
            $validProducts = collect($products)->filter(function($p) {
                // Same as JavaScript default filters
                $invCheck = !isset($p['is_parent_summary']) && floatval($p['INV'] ?? 0) > 0;
                $rlCheck = ($p['NR'] ?? '') !== 'NR'; // RL filter: exclude NR items
                
                return $invCheck && $rlCheck;
            });
            
            if ($validProducts->isEmpty()) {
                return; // No valid products
            }
            
            // Initialize counters (EXACT JavaScript variable names)
            $totalSkuCount = 0;
            $totalSoldCount = 0;
            $zeroSoldCount = 0;
            $prcGtLmpCount = 0;
            $totalPftAmt = 0;
            $totalSalesAmt = 0;
            $totalLpAmt = 0;
            $totalAmazonInv = 0;
            $totalAmazonInvAmz = 0;
            $totalAmazonL30 = 0;
            $totalViews = 0;
            $totalWeightedPrice = 0;
            $mapCount = 0;
            $nmapCount = 0;
            $missingAmazonCount = 0;
            
            // Loop through each row (EXACT JavaScript forEach logic)
            foreach ($validProducts as $row) {
                $totalSkuCount++;
                $totalPftAmt += floatval($row['Total_pft'] ?? 0);
                $totalSalesAmt += floatval($row['T_Sale_l30'] ?? 0);
                $totalLpAmt += floatval($row['LP_productmaster'] ?? 0) * floatval($row['A_L30'] ?? 0);
                $totalAmazonInv += floatval($row['INV'] ?? 0);
                
                // Handle INV_AMZ - only sum if numeric
                $invAmz = $row['INV_AMZ'] ?? 0;
                if (is_numeric($invAmz)) {
                    $totalAmazonInvAmz += floatval($invAmz);
                }
                
                $aL30 = floatval($row['A_L30'] ?? 0);
                $totalAmazonL30 += $aL30;
                
                // Count sold and 0-sold (EXACT JavaScript logic)
                if ($aL30 > 0) {
                    $totalSoldCount++;
                } else {
                    $zeroSoldCount++;
                }
                
                // Count Prc > LMP (EXACT JavaScript logic)
                $price = floatval($row['price'] ?? 0);
                $lmpPrice = floatval($row['lmp_price'] ?? 0);
                if ($lmpPrice > 0 && $price > $lmpPrice) {
                    $prcGtLmpCount++;
                }
                
                // Count Missing L, Map, N Map (aligned with amazon_tabulator_view: Map if |INV-INV_AMZ| <= 3 OR <= 3% of INV; exclude FBA from missing + nmap)
                $inv = floatval($row['INV'] ?? 0);
                $nrValue = $row['NR'] ?? '';
                $isMissingAmazon = $row['is_missing_amazon'] ?? false;
                $rowPrice = floatval($row['price'] ?? 0);
                $fbaFlag = $row['fba'] ?? null;
                $childSku = strtoupper((string) ($row['(Child) sku'] ?? ''));
                $parentSku = strtoupper((string) ($row['Parent'] ?? ''));
                $isFbaRow = ($fbaFlag === 1 || $fbaFlag === '1' || $fbaFlag === true)
                    || str_contains($childSku, 'FBA')
                    || str_contains($parentSku, 'FBA');

                if ($inv > 0 && $nrValue === 'REQ') {
                    if (($isMissingAmazon || $rowPrice <= 0) && ! $isFbaRow) {
                        // SKU doesn't exist in amazon_datsheets OR has blank/zero price (non-FBA only; NR rows excluded above)
                        $missingAmazonCount++;
                    } elseif (! $isMissingAmazon && $rowPrice > 0) {
                        // SKU exists with valid price, check inventory sync (within 3% of Shopify INV = Map)
                        $invAmzNum = floatval($row['INV_AMZ'] ?? 0);
                        $invDifference = abs($inv - $invAmzNum);
                        $invMapTolerance = $inv * 0.03;

                        if ($invDifference <= 3 + 1e-9 || $invDifference <= $invMapTolerance + 1e-9) {
                            $mapCount++;
                        } elseif (! $isFbaRow) {
                            $nmapCount++;
                        }
                    }
                }
                
                // Weighted price calculation
                $totalWeightedPrice += $price * floatval($row['A_L30'] ?? 0);
                
                // Views
                $totalViews += floatval($row['Sess30'] ?? 0);
            }
            
            // Calculate averages and percentages (EXACT JavaScript logic)
            $avgPrice = $totalAmazonL30 > 0 ? $totalWeightedPrice / $totalAmazonL30 : 0;
            $avgCVR = $totalViews > 0 ? ($totalAmazonL30 / $totalViews * 100) : 0;
            $groiPercent = $totalLpAmt > 0 ? (($totalPftAmt / $totalLpAmt) * 100) : 0;
            
            // Calculate GPFT % (average gross profit)
            $avgGpftPercent = $totalSalesAmt > 0 ? (($totalSalesAmt - $totalLpAmt) / $totalSalesAmt * 100) : 0;
            
            // Store ALL metrics in JSON (flexible!)
            $summaryData = [
                // Counts
                'total_sku_count' => $totalSkuCount,
                'sold_count' => $totalSoldCount,
                'zero_sold_count' => $zeroSoldCount,
                'prc_gt_lmp_count' => $prcGtLmpCount,
                
                // Map and Missing Counts (NEW)
                'map_count' => $mapCount,
                'nmap_count' => $nmapCount,
                'missing_amazon_count' => $missingAmazonCount,
                
                // Financial Totals
                'total_pft_amt' => round($totalPftAmt, 2),
                'total_sales_amt' => round($totalSalesAmt, 2),
                'total_lp_amt' => round($totalLpAmt, 2),
                
                // Inventory
                'total_amazon_inv' => round($totalAmazonInv, 2),
                'total_amazon_inv_amz' => round($totalAmazonInvAmz, 2),
                'total_amazon_l30' => round($totalAmazonL30, 2),
                'total_views' => $totalViews,
                
                // Calculated Percentages
                'groi_percent' => round($groiPercent, 2),
                'cvr_percent' => round($avgCVR, 2),
                'gpft_percent' => round($avgGpftPercent, 2),
                
                // Averages
                'avg_price' => round($avgPrice, 2),
                
                // Metadata
                'total_products_count' => count($products),
                'calculated_at' => now()->toDateTimeString(),
                
                // Active Filters
                'filters_applied' => [
                    'inventory' => 'more',  // INV > 0
                    'nrl' => 'req',        // RL only (exclude NR)
                ],
            ];
            
            // Save or update as JSON (channel-wise)
            AmazonChannelSummary::updateOrCreate(
                [
                    'channel' => 'amazon',
                    'snapshot_date' => $today
                ],
                [
                    'summary_data' => $summaryData,
                    'notes' => 'Auto-saved daily snapshot (INV > 0, RL only)',
                ]
            );
            
            Log::info("Daily Amazon summary snapshot saved for {$today}", [
                'sku_count' => $totalSkuCount,
                'sold_count' => $totalSoldCount,
            ]);
            
        } catch (\Exception $e) {
            // Don't break the main response if summary save fails
            Log::error('Error saving daily Amazon summary: ' . $e->getMessage());
        }
    }

    /**
     * Save checklist to history table
     */
    public function saveAmazonChecklistToHistory(Request $request)
    {
        try {
            $sku = strtoupper(trim($request->input('sku')));
            $checklistText = $request->input('checklist_text', '');
            
            // Enforce 180 character limit
            if (strlen($checklistText) > 180) {
                $checklistText = substr($checklistText, 0, 180);
            }
            
            if (!$sku) {
                return response()->json(['error' => 'SKU is required'], 400);
            }
            
            if (empty(trim($checklistText))) {
                return response()->json(['error' => 'Checklist text is required'], 400);
            }
            
            // Create new history entry in dedicated table
            AmazonSeoAuditHistory::create([
                'sku' => $sku,
                'checklist_text' => $checklistText,
                'user_id' => auth()->id() ?? null,
            ]);
            
            // Get all history for this SKU (for frontend update)
            $allHistory = AmazonSeoAuditHistory::where('sku', $sku)
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function($entry) {
                    return [
                        'id' => $entry->id,
                        'text' => $entry->checklist_text,
                        'user_id' => $entry->user_id,
                        'timestamp' => $entry->created_at->format('Y-m-d H:i:s')
                    ];
                })
                ->toArray();
            
            return response()->json([
                'success' => true,
                'message' => 'Added to SEO Audit History',
                'history' => $allHistory
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error saving checklist to history', [
                'sku' => $sku ?? 'unknown',
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'error' => 'Failed to save to history: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get SEO audit history for a SKU
     */
    public function getAmazonSeoHistory(Request $request)
    {
        try {
            $sku = strtoupper(trim($request->input('sku')));
            
            if (!$sku) {
                return response()->json(['error' => 'SKU is required'], 400);
            }
            
            $history = AmazonSeoAuditHistory::where('amazon_seo_audit_history.sku', $sku)
                ->leftJoin('users', 'amazon_seo_audit_history.user_id', '=', 'users.id')
                ->select('amazon_seo_audit_history.*', 'users.name as user_name')
                ->orderBy('amazon_seo_audit_history.created_at', 'desc')
                ->get()
                ->map(function($entry) {
                    return [
                        'id' => $entry->id,
                        'text' => $entry->checklist_text,
                        'user_name' => $entry->user_name ?? 'Guest',
                        'timestamp' => $entry->created_at ? $entry->created_at->format('Y-m-d H:i:s') : 'N/A'
                    ];
                })
                ->toArray();
            
            return response()->json([
                'success' => true,
                'history' => $history
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error fetching SEO history', [
                'sku' => $sku ?? 'unknown',
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'error' => 'Failed to fetch history: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * @return list<string>
     */
    private function linkedLmpSkusForProduct(string $sku): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return [];
        }

        $group = $this->lmpSkuGroupService->groupContaining($sku);

        return $this->normalizeLinkedSkuGroup($group !== [] ? $group : [$sku]);
    }

    /**
     * Expand Sku Link LMP group for writes (BFS via prepareForSkus so transitive links are included).
     *
     * @return list<string>
     */
    private function expandLinkedLmpSkuGroup(string $sku): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return [];
        }

        $group = [$sku];
        for ($i = 0; $i < 10; $i++) {
            $this->lmpSkuGroupService->prepareForSkus($group);
            $next = $this->linkedLmpSkusForProduct($sku);
            if ($next === []) {
                $next = [$sku];
            }
            $prevNorm = array_map('strtoupper', $group);
            $nextNorm = array_map('strtoupper', $next);
            sort($prevNorm);
            sort($nextNorm);
            if ($prevNorm === $nextNorm) {
                return $this->normalizeLinkedSkuGroup($next);
            }
            $group = $next;
        }

        return $this->normalizeLinkedSkuGroup($group);
    }

    /**
     * Resolve STANDARD_PRICE from any member of the Sku Link LMP group.
     *
     * @param  list<string>  $linkedSkus
     * @param  array<string, mixed>  $nrValues
     */
    private function resolveStandardPriceFromLinkedGroup(array $linkedSkus, array $nrValues, callable $normalizeSku): ?float
    {
        foreach ($linkedSkus as $memberSku) {
            $candidates = [
                $memberSku,
                strtoupper(trim((string) $memberSku)),
                $normalizeSku($memberSku),
            ];
            foreach ($candidates as $key) {
                if ($key === '' || ! isset($nrValues[$key])) {
                    continue;
                }
                $raw = $nrValues[$key];
                $val = is_array($raw) ? $raw : (is_string($raw) ? json_decode($raw, true) : null);
                if (! is_array($val)) {
                    continue;
                }
                $std = $val['STANDARD_PRICE'] ?? null;
                if (is_numeric($std) && (float) $std > 0) {
                    return round((float) $std, 2);
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $group
     * @return list<string>
     */
    private function normalizeLinkedSkuGroup(array $group): array
    {
        $seen = [];
        $normalized = [];

        foreach ($group as $memberSku) {
            $display = trim((string) $memberSku);
            $norm = strtoupper($display);
            if ($norm === '' || isset($seen[$norm])) {
                continue;
            }
            $seen[$norm] = true;
            $normalized[] = $display;
        }

        return $normalized;
    }

    /**
     * Normalize a competitor delivery value (array | json string | string) into a
     * short display string. Returns null when there is nothing to show.
     */
    private function normalizeDeliveryText($delivery)
    {
        if (is_array($delivery)) {
            return implode(', ', array_slice($delivery, 0, 2));
        }
        if (is_string($delivery) && $delivery !== '') {
            $decoded = json_decode($delivery, true);
            return is_array($decoded) ? implode(', ', array_slice($decoded, 0, 2)) : $delivery;
        }
        return null;
    }

    /**
     * One competitor shape for the Outer LMP column and the LMP Model (modal).
     * ignored is always 0/1 from the DB column (plus ignoredIdSet backup).
     * Grid ($full=false) stays lean so /amazon-data-json does not exhaust memory.
     *
     * @param  array<int, true>  $ignoredIds
     * @return array<string, mixed>
     */
    private function mapAmazonLmpEntry($entry, array $ignoredIds = [], bool $full = false): array
    {
        $id = (int) ($entry->id ?? 0);
        $ignored = ($id > 0 && isset($ignoredIds[$id])) || AmazonSkuCompetitor::isIgnored($entry);
        $landed = AmazonSkuCompetitor::landedPrice($entry);
        $delivery = $this->normalizeDeliveryText($entry->delivery ?? null);
        $asin = $entry->asin ?? null;
        $link = $entry->product_link ?? null;
        $title = $entry->product_title ?? null;
        $salesAt = $entry->sales_data_updated_at ?? null;
        if ($salesAt instanceof \DateTimeInterface) {
            $salesAt = $salesAt->format('Y-m-d H:i:s');
        } elseif ($salesAt !== null) {
            $salesAt = (string) $salesAt;
        }

        $row = [
            'id' => $id > 0 ? $id : null,
            'asin' => $asin,
            'price' => is_numeric($entry->price ?? null) ? floatval($entry->price) : null,
            'landed_price' => $landed,
            'ignored' => $ignored ? 1 : 0,
            'delivery' => $delivery,
            'product_link' => $link,
            'link' => $link,
            'product_title' => $title,
            'title' => $title,
            'seller_name' => $entry->seller_name ?? null,
            'image' => $entry->image ?? null,
        ];

        if ($full) {
            $row['sku'] = $entry->sku ?? null;
            $row['marketplace'] = $entry->marketplace ?? 'US';
            $row['rating'] = isset($entry->rating) && $entry->rating !== null ? floatval($entry->rating) : null;
            $row['reviews'] = isset($entry->reviews) && $entry->reviews !== null ? (int) $entry->reviews : null;
            $row['sales_rank'] = isset($entry->sales_rank) && $entry->sales_rank !== null ? (int) $entry->sales_rank : null;
            $row['sales_rank_category'] = $entry->sales_rank_category ?? null;
            $row['sales_rank_text'] = $entry->sales_rank_text ?? null;
            $row['stock'] = $entry->stock ?? null;
            $row['stock_quantity'] = isset($entry->stock_quantity) && $entry->stock_quantity !== null
                ? (int) $entry->stock_quantity
                : null;
            $row['monthly_revenue'] = (isset($entry->monthly_revenue) && is_numeric($entry->monthly_revenue))
                ? floatval($entry->monthly_revenue)
                : null;
            $row['monthly_units_sold'] = isset($entry->monthly_units_sold) && $entry->monthly_units_sold !== null
                ? (int) $entry->monthly_units_sold
                : null;
            $row['buy_box_owner'] = $entry->buy_box_owner ?? null;
            $row['seller_type'] = $entry->seller_type_js ?? null;
            $row['extracted_old_price'] = isset($entry->extracted_old_price) && $entry->extracted_old_price !== null
                ? floatval($entry->extracted_old_price)
                : null;
            $row['sales_data_updated_at'] = $salesAt;
            if (empty($row['image']) && $asin) {
                $row['image'] = 'https://m.media-amazon.com/images/P/' . $asin . '._AC_SL1000_.jpg';
            }
        }

        return $row;
    }

    /**
     * @param  list<string>  $groupSkus
     * @param  list<int>  $ids
     * @return array{competitors: \Illuminate\Support\Collection<int, array<string, mixed>>, lowest: ?array<string, mixed>}
     */
    private function amazonLmpMappedCompetitors(array $groupSkus, array $ids = []): array
    {
        $competitors = AmazonSkuCompetitor::getCompetitorsForSkus($groupSkus, 'amazon');
        if ($ids !== []) {
            $byIds = AmazonSkuCompetitor::query()
                ->whereIn('id', $ids)
                ->wherePositivePrice()
                ->get();
            $competitors = AmazonSkuCompetitor::dedupeByAsin($competitors->merge($byIds));
        }
        $competitors = AmazonSkuCompetitor::applyIgnoreToSameAsins($competitors);
        $competitors = AmazonSkuCompetitor::sortCollectionByNumericPrice($competitors);
        $mapped = $competitors->map(fn ($comp) => $this->mapAmazonLmpEntry($comp, [], true))->values();
        $lowest = null;
        foreach ($mapped as $row) {
            if (! empty($row['ignored'])) {
                continue;
            }
            $landed = isset($row['landed_price']) ? (float) $row['landed_price'] : (float) ($row['price'] ?? 0);
            if ($landed > 0 && ($lowest === null || $landed < (float) ($lowest['landed_price'] ?? $lowest['price'] ?? PHP_INT_MAX))) {
                $lowest = $row;
            }
        }

        return ['competitors' => $mapped, 'lowest' => $lowest];
    }

    /**
     * Get all competitors for a SKU (for modal display).
     * Opt-in live SerpApi refresh via ?refresh=1 (same pattern as eBay GET /ebay-lmp-data).
     * On refresh, updates price + delivery (ship) + Best Sellers Rank into amazon_sku_competitors.
     */
    public function getAmazonCompetitors(Request $request)
    {
        try {
            $sku = trim($request->input('sku'));
            $linkedSkus = $request->input('linked_lmp_skus', []);
            
            if (!$sku) {
                return response()->json(['error' => 'SKU is required'], 400);
            }

            // jQuery traditional:true sends a single-item array as a string
            if (is_string($linkedSkus) && trim($linkedSkus) !== '') {
                $linkedSkus = [trim($linkedSkus)];
            } elseif (! is_array($linkedSkus)) {
                $linkedSkus = [];
            }

            // Same Sku Link LMP group the outer table uses. Do not trust the
            // client list alone — GET query strings get truncated and then Pull
            // L1 (e.g. $75) does not match refresh L1 (sibling $29).
            $groupSkus = $this->expandLinkedLmpSkuGroup($sku);
            if ($groupSkus === []) {
                $groupSkus = array_values(array_unique(array_filter(array_map(
                    fn ($value) => trim((string) $value),
                    array_merge([$sku], $linkedSkus)
                ))));
            }

            $ids = $request->input('ids', []);
            if (is_string($ids) && trim($ids) !== '') {
                $ids = [trim($ids)];
            } elseif (! is_array($ids)) {
                $ids = [];
            }
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

            $competitors = AmazonSkuCompetitor::getCompetitorsForSkus($groupSkus, 'amazon');

            if ($ids !== []) {
                $byIds = AmazonSkuCompetitor::query()
                    ->whereIn('id', $ids)
                    ->wherePositivePrice()
                    ->get();
                $competitors = AmazonSkuCompetitor::dedupeByAsin($competitors->merge($byIds));
            }

            // Our own listing: always shown in the LMP modal, kept apart from competitors (no L1 / count).
            $ownAsin = strtoupper(trim((string) $request->input('own_asin', '')));
            if (! preg_match('/^[A-Z0-9]{10}$/', $ownAsin)) {
                $ownAsin = strtoupper(trim((string) \Illuminate\Support\Facades\DB::table('amazon_datsheets')->where('sku', $sku)->value('asin')));
            }

            // Live SerpApi refresh is opt-in (?refresh=1). Default is DB-only so the modal
            // opens quickly. Background `amazon:update-sku-prices` also keeps prices fresh.
            // Parallel ASIN fetch (Http::pool) — much faster than 1 SerpApi call per row.
            if ($request->boolean('refresh')) {
                @set_time_limit(120);

                $fetcher = app(AmazonLivePriceFetcher::class);

                // Rows never filled by the daily JungleScout job (Revenue / Units / Buy Box / Type).
                // Runs before the live pull so the live Buy Box seller wins.
                $neverFilled = $competitors->whereNull('sales_data_updated_at')
                    ->pluck('asin')->filter()->unique()->implode(',');
                if ($neverFilled !== '') {
                    try {
                        \Illuminate\Support\Facades\Artisan::call('app:process-competitor-sales-data', ['--asin' => $neverFilled]);
                    } catch (\Throwable $e) {
                        Log::warning('getAmazonCompetitors sales data fill skipped', ['sku' => $sku, 'error' => $e->getMessage()]);
                    }
                }

                // Group competitor rows by resolved ASIN (one live fetch per unique ASIN)
                $asinToCompetitors = [];
                $fetchRequests = [];
                foreach ($competitors as $competitor) {
                    $asin = $fetcher->resolveAsin($competitor->product_link, $competitor->asin);
                    if (!$asin) {
                        continue;
                    }
                    if (! isset($asinToCompetitors[$asin])) {
                        $asinToCompetitors[$asin] = [];
                        $fetchRequests[] = [
                            'asin' => $asin,
                            'marketplace' => $competitor->marketplace,
                        ];
                    }
                    $asinToCompetitors[$asin][] = $competitor;
                }

                // Pull our own listing too, so its Rank / Cat / Qty are filled.
                if ($ownAsin !== '' && ! isset($asinToCompetitors[$ownAsin])) {
                    $asinToCompetitors[$ownAsin] = [];
                    $fetchRequests[] = ['asin' => $ownAsin, 'marketplace' => 'US'];
                }

                $liveByAsin = $fetcher->fetchManyByAsin($fetchRequests, 8);

                foreach ($liveByAsin as $asin => $live) {
                    if (!$live) {
                        continue;
                    }
                    $livePrice = isset($live['price']) ? (float) $live['price'] : 0.0;
                    $stockText = isset($live['stock']) ? (string) $live['stock'] : '';
                    $stockQty = array_key_exists('stock_quantity', $live) ? $live['stock_quantity'] : null;
                    $liveOos = ($stockQty !== null && (int) $stockQty === 0)
                        || preg_match('/\bout\s+of\s+stock\b/i', $stockText);
                    if ($liveOos) {
                        $oosAsin = strtoupper(trim((string) $asin));
                        if ($oosAsin !== '') {
                            AmazonSkuCompetitor::persistIgnoredForAsin($oosAsin, true);
                        }
                        continue;
                    }
                    if ($livePrice <= 0) {
                        continue;
                    }

                    // Write every copy of the ASIN (all SKUs). The list dedupes by ASIN and keeps the
                    // lowest price, so a stale sibling copy would otherwise hide this fresh price.
                    $copies = AmazonSkuCompetitor::copiesForAsin((string) $asin, $asinToCompetitors[$asin] ?? []);
                    foreach ($copies as $competitor) {
                        try {
                            $competitor->update([
                                'asin' => $asin,
                                'price' => $live['price'],
                                'product_title' => $live['title'] ?? $competitor->product_title,
                                'product_link' => $live['link'] ?? $competitor->product_link,
                                'image' => $live['image'] ?? $competitor->image,
                                'rating' => $live['rating'] ?? $competitor->rating,
                                'reviews' => $live['reviews'] ?? $competitor->reviews,
                                'sales_rank' => $live['sales_rank'] ?? $competitor->sales_rank,
                                'sales_rank_category' => $live['sales_rank_category'] ?? $competitor->sales_rank_category,
                                'sales_rank_text' => $live['sales_rank_text'] ?? $competitor->sales_rank_text,
                                'extracted_old_price' => $live['extracted_old_price'] ?? $competitor->extracted_old_price,
                                // Ship / delivery text from SerpApi (FREE or "$X.XX delivery")
                                'delivery' => $live['delivery'] ?? $competitor->delivery,
                                'seller_name' => $live['seller_name'] ?? $competitor->seller_name,
                                'buy_box_owner' => $live['buy_box_owner'] ?? $competitor->buy_box_owner,
                                'seller_type_js' => $live['seller_type'] ?? $competitor->seller_type_js,
                                // Competitor inventory / stock status from SerpApi
                                'stock' => $live['stock'] ?? $competitor->stock,
                                'stock_quantity' => array_key_exists('stock_quantity', $live)
                                    ? $live['stock_quantity']
                                    : $competitor->stock_quantity,
                            ]);
                        } catch (\Throwable $e) {
                            Log::warning('getAmazonCompetitors refresh skipped competitor', [
                                'sku' => $sku,
                                'competitor_id' => $competitor->id ?? null,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }

                    // Best-effort cache sync — must not abort LMP pull.
                    try {
                        AmazonCompetitorAsin::where('asin', $asin)->update([
                            'price' => $live['price'],
                            'title' => $live['title'] ?? null,
                            'image' => $live['image'] ?? null,
                            'rating' => $live['rating'] ?? null,
                            'reviews' => $live['reviews'] ?? null,
                            'sales_rank' => $live['sales_rank'] ?? null,
                            'sales_rank_category' => $live['sales_rank_category'] ?? null,
                            'sales_rank_text' => $live['sales_rank_text'] ?? null,
                            'extracted_old_price' => $live['extracted_old_price'] ?? null,
                            'delivery' => $live['delivery'] ?? null,
                            'seller_name' => $live['seller_name'] ?? null,
                            'stock' => $live['stock'] ?? null,
                            'stock_quantity' => $live['stock_quantity'] ?? null,
                        ]);
                    } catch (\Throwable $e) {
                        Log::warning('getAmazonCompetitors cache sync skipped', [
                            'asin' => $asin,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                $competitors = AmazonSkuCompetitor::getCompetitorsForSkus($groupSkus, 'amazon');
                if ($ids !== []) {
                    $byIds = AmazonSkuCompetitor::query()
                        ->whereIn('id', $ids)
                        ->wherePositivePrice()
                        ->get();
                    $competitors = AmazonSkuCompetitor::dedupeByAsin($competitors->merge($byIds));
                }
            }

            // Same mapped rows the Outer LMP column uses (ignored from DB).
            $competitors = AmazonSkuCompetitor::applyIgnoreToSameAsins($competitors);
            $competitors = AmazonSkuCompetitor::sortCollectionByNumericPrice($competitors);
            $mapped = $competitors->map(fn ($comp) => $this->mapAmazonLmpEntry($comp, [], true))->values();
            $mapped = $this->fillSalesDataFromAsinCopies($mapped);
            $serpByAsin = app(AmazonSerpRawLookup::class)->forAsins(
                $mapped->pluck('asin')->push($ownAsin)->filter()->map(fn ($asin) => (string) $asin)->all()
            );
            $ownProduct = $this->amazonOwnLmpProduct($sku, $ownAsin);
            $ownProduct['serp_raw'] = $serpByAsin[$ownAsin] ?? [];
            $mapped = $mapped->map(function ($row) use ($serpByAsin) {
                $asin = strtoupper(trim((string) ($row['asin'] ?? '')));
                $row['serp_raw'] = $serpByAsin[$asin] ?? [];

                return $row;
            })->values();
            $lowest = null;
            foreach ($mapped as $row) {
                if (! empty($row['ignored'])) {
                    continue;
                }
                $landed = isset($row['landed_price']) ? (float) $row['landed_price'] : (float) ($row['price'] ?? 0);
                if ($landed > 0 && ($lowest === null || $landed < (float) ($lowest['landed_price'] ?? PHP_INT_MAX))) {
                    $lowest = $row;
                }
            }

            return response()->json([
                'success' => true,
                'sku' => $sku,
                'competitors' => $mapped,
                'own_product' => $ownProduct,
                'lowest_price' => is_array($lowest) ? ($lowest['landed_price'] ?? $lowest['price'] ?? null) : null,
                'lowest_delivery' => is_array($lowest) ? ($lowest['delivery'] ?? null) : null,
                'total_count' => $mapped->count(),
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error fetching Amazon competitors', [
                'sku' => $sku ?? 'unknown',
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'error' => 'Failed to fetch competitors: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Our listing for the LMP modal, from data already stored: the last live product pull
     * first, then the competitor-search cache. Price, sales and image come from the grid row.
     *
     * @return array<string, mixed>
     */
    private function amazonOwnLmpProduct(string $sku, string $asin): array
    {
        $cached = null;
        $body = [];
        $pulledAt = null;
        if ($asin !== '') {
            $cached = AmazonCompetitorAsin::where('asin', $asin)->orderByDesc('updated_at')->first();
            $pull = \App\Models\SerpApiRawResponse::where('marketplace', 'amazon_product')
                ->where('search_query', $asin)
                ->where('success', true)
                ->orderByDesc('id')
                ->first(['raw_body', 'created_at']);
            $raw = $pull?->raw_body;
            $pulledAt = $pull?->created_at;
            $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
            $body = is_array($decoded) ? $decoded : [];
        }

        $product = is_array($body['product_results'] ?? null) ? $body['product_results'] : [];
        $fetcher = app(AmazonLivePriceFetcher::class);
        $rank = $fetcher->extractBestSellersRank($body);
        $catalogRank = \App\Models\AmazonAsinSalesRank::forAsins([$asin])[strtoupper($asin)] ?? null;
        if ($catalogRank && (($rank['sales_rank'] ?? null) === null || $catalogRank->isNewerThan($pulledAt))) {
            $rank = $catalogRank->rankInfo();
        }
        $stock = $fetcher->extractStock($body, $product);
        $title = $product['title'] ?? $cached?->title
            ?? ProductMaster::where('sku', $sku)->value('title150');
        $rating = $product['rating'] ?? $cached?->rating;
        $reviews = $product['reviews'] ?? $cached?->reviews;

        return [
            'sku' => $sku,
            'asin' => $asin !== '' ? $asin : null,
            'title' => $title,
            'image' => $product['thumbnail'] ?? $cached?->image,
            'link' => $asin !== '' ? 'https://www.amazon.com/dp/'.$asin : null,
            'rating' => is_numeric($rating) ? (float) $rating : null,
            'reviews' => is_numeric($reviews) ? (int) $reviews : null,
            'sales_rank' => $rank['sales_rank'] ?? $cached?->sales_rank,
            'sales_rank_category' => $rank['sales_rank_category'] ?? $cached?->sales_rank_category,
            'sales_rank_text' => $rank['sales_rank_text'] ?? $cached?->sales_rank_text,
            'stock' => $stock['stock'] ?? $cached?->stock,
            'stock_quantity' => $stock['stock_quantity'] ?? $cached?->stock_quantity,
        ] + $fetcher->extractBuyBox($body);
    }

    /**
     * The list keeps one row per ASIN, but Revenue / Units / Buy Box / Type may sit on
     * another SKU's copy of it. Fill the blanks from the newest copy that has them.
     */
    private function fillSalesDataFromAsinCopies(\Illuminate\Support\Collection $rows): \Illuminate\Support\Collection
    {
        $fields = [
            'buy_box_owner' => 'buy_box_owner',
            'seller_type' => 'seller_type_js',
            'monthly_revenue' => 'monthly_revenue',
            'monthly_units_sold' => 'monthly_units_sold',
        ];
        $asins = $rows->filter(fn ($row) => collect(array_keys($fields))->contains(fn ($f) => ($row[$f] ?? null) === null || $row[$f] === ''))
            ->pluck('asin')->filter()->unique()->values()->all();
        if ($asins === []) {
            return $rows;
        }

        $copies = AmazonSkuCompetitor::query()
            ->whereIn('asin', $asins)
            ->orderByDesc('sales_data_updated_at')
            ->get(array_merge(['asin'], array_values($fields)))
            ->groupBy(fn ($c) => strtoupper(trim((string) $c->asin)));

        return $rows->map(function ($row) use ($copies, $fields) {
            $group = $copies->get(strtoupper(trim((string) ($row['asin'] ?? ''))));
            if (! $group) {
                return $row;
            }
            foreach ($fields as $key => $column) {
                if (($row[$key] ?? null) !== null && $row[$key] !== '') {
                    continue;
                }
                $value = $group->first(fn ($c) => $c->{$column} !== null && $c->{$column} !== '')?->{$column};
                if ($value !== null) {
                    $row[$key] = in_array($key, ['monthly_revenue', 'monthly_units_sold'], true) ? (float) $value : $value;
                }
            }

            return $row;
        })->values();
    }

    /**
     * Persist LMP Ignore on amazon_sku_competitors.ignored (DB is source of truth).
     */
    public function toggleAmazonLmpIgnored(Request $request)
    {
        $id = (int) $request->input('id');
        $ignored = filter_var($request->input('ignored'), FILTER_VALIDATE_BOOLEAN);
        $sku = trim((string) $request->input('sku', ''));

        if ($id < 1) {
            return response()->json(['success' => false, 'error' => 'Valid ID is required'], 400);
        }
        $row = AmazonSkuCompetitor::query()->find($id);
        if (! $row) {
            return response()->json(['success' => false, 'error' => 'LMP entry not found'], 404);
        }
        $asin = strtoupper(trim((string) ($row->asin ?? '')));
        $persisted = $asin !== ''
            ? AmazonSkuCompetitor::persistIgnoredForAsin($asin, $ignored) > 0
            : AmazonSkuCompetitor::persistIgnored($id, $ignored);
        if (! $persisted && ! AmazonSkuCompetitor::persistIgnored($id, $ignored)) {
            return response()->json(['success' => false, 'error' => 'LMP entry not found'], 404);
        }

        return response()->json([
            'success' => true,
            'ignored' => $ignored ? 1 : 0,
            'message' => $ignored ? 'Ignored for L1' : 'Included in L1',
            'sku' => $sku,
            'id' => $id,
            'asin' => $asin !== '' ? $asin : null,
        ]);
    }

    /**
     * Add LMP from competitor data
     */
    public function addAmazonLmp(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'asin' => 'required|string',
                'price' => 'required|numeric|min:0.01',
                'product_link' => 'nullable|string',
                'product_title' => 'nullable|string',
                'marketplace' => 'nullable|string',
            ]);
            
            $sku = trim($validated['sku']);
            // Default + persist as US (Amz / amazon / us are the same LMP pool)
            $marketplace = strtoupper(trim((string) ($validated['marketplace'] ?? 'US')));
            if (in_array(strtolower($marketplace), ['amazon', 'amz', 'us', ''], true)) {
                $marketplace = 'US';
            }
            
            // Check if this exact record already exists (treat Amz/US as the same)
            $existing = AmazonSkuCompetitor::where('sku', $sku)
                ->where('asin', $validated['asin'])
                ->forMarketplace('us')
                ->first();
            
            if ($existing) {
                return response()->json([
                    'error' => 'This competitor is already saved for this SKU'
                ], 409);
            }
            
            // Create new LMP entry
            DB::beginTransaction();
            
            $lmp = AmazonSkuCompetitor::create([
                'sku' => $sku,
                'asin' => $validated['asin'],
                'price' => $validated['price'],
                'product_link' => $validated['product_link'] ?? null,
                'product_title' => $validated['product_title'] ?? null,
                'marketplace' => $marketplace,
            ]);
            
            DB::commit();
            
            Log::info('LMP added successfully', [
                'sku' => $sku,
                'asin' => $validated['asin'],
                'price' => $validated['price']
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'LMP added successfully',
                'data' => [
                    'id' => $lmp->id,
                    'sku' => $lmp->sku,
                    'asin' => $lmp->asin,
                    'price' => floatval($lmp->price),
                    'product_link' => $lmp->product_link,
                    'product_title' => $lmp->product_title,
                ]
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'messages' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('Error adding LMP', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'error' => 'Failed to add LMP: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete LMP entry
     */
    public function deleteAmazonLmp(Request $request)
    {
        try {
            $id = $request->input('id');
            
            Log::info('Delete LMP request received', [
                'id' => $id,
                'all_input' => $request->all()
            ]);
            
            if (!$id || !is_numeric($id)) {
                Log::warning('Invalid ID provided for delete', ['id' => $id]);
                return response()->json([
                    'error' => 'Valid ID is required'
                ], 400);
            }
            
            $lmp = AmazonSkuCompetitor::find($id);
            
            if (!$lmp) {
                Log::warning('LMP entry not found', ['id' => $id]);
                return response()->json([
                    'error' => 'LMP entry not found'
                ], 404);
            }
            
            DB::beginTransaction();
            
            $sku = $lmp->sku;
            $asin = trim((string) ($lmp->asin ?? ''));
            $price = $lmp->price;

            // LMP modal merges Sku-Link group rows and dedupes by ASIN.
            // Delete every linked-SKU copy of this listing so it does not reappear.
            $toDelete = collect([$lmp]);
            if ($asin !== '') {
                $candidates = AmazonSkuCompetitor::query()
                    ->whereRaw('UPPER(TRIM(asin)) = ?', [strtoupper($asin)])
                    ->get();
                $filtered = LmpSkuGroupService::filterRowsToSkuGroup($candidates, (string) $sku);
                $toDelete = $filtered->isNotEmpty() ? $filtered : collect([$lmp]);
            }

            $deletedIds = [];
            foreach ($toDelete as $row) {
                $deletedIds[] = (int) $row->id;
                $row->delete();
            }
            
            DB::commit();
            
            Log::info('LMP deleted successfully', [
                'id' => $id,
                'sku' => $sku,
                'asin' => $asin,
                'price' => $price,
                'deleted_ids' => $deletedIds,
                'deleted_count' => count($deletedIds),
            ]);
            
            return response()->json([
                'success' => true,
                'message' => count($deletedIds) > 1
                    ? ('Competitor deleted successfully (' . count($deletedIds) . ' linked rows)')
                    : 'Competitor deleted successfully',
                'deleted_id' => $id,
                'deleted_ids' => $deletedIds,
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('Error deleting LMP', [
                'id' => $id ?? 'unknown',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'error' => 'Failed to delete competitor: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update an existing Amazon LMP competitor price/link.
     */
    public function updateAmazonLmp(Request $request)
    {
        try {
            $validated = $request->validate([
                'id' => 'required|integer',
                'price' => 'required|numeric|min:0.01',
                'product_link' => 'nullable|string',
                'asin' => 'nullable|string',
            ]);

            $lmp = AmazonSkuCompetitor::find($validated['id']);
            if (!$lmp) {
                return response()->json(['error' => 'LMP entry not found'], 404);
            }

            DB::beginTransaction();
            $lmp->price = $validated['price'];
            if (array_key_exists('product_link', $validated)) {
                $lmp->product_link = $validated['product_link'] ?: null;
            }
            if (!empty($validated['asin'])) {
                $lmp->asin = strtoupper(trim($validated['asin']));
            }
            $lmp->save();
            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'LMP updated successfully',
                'data' => [
                    'id' => $lmp->id,
                    'asin' => $lmp->asin,
                    'price' => floatval($lmp->price),
                    'product_link' => $lmp->product_link,
                ],
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'messages' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error updating Amazon LMP', ['error' => $e->getMessage()]);
            return response()->json([
                'error' => 'Failed to update LMP: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function getCampaignDataBySku(Request $request)
    {
        $sku = $request->input('sku');
        
        if (!$sku) {
            return response()->json(['error' => 'SKU is required'], 400);
        }

        $cleanSku = strtoupper(trim(rtrim($sku, '.')));
        
        // Get price for the SKU from AmazonDatasheet
        // Match AmazonSpBudgetController logic: for HL campaigns, price is stored with "PARENT" prefix
        // First, determine if this is a parent SKU or child SKU
        $isParentSku = stripos($cleanSku, 'PARENT') !== false;
        $parentSkuForPrice = $cleanSku;
        $parentValue = null;
        
        // If SKU doesn't contain PARENT, find parent SKU from ProductMaster (for HL campaigns)
        if (!$isParentSku) {
            $productMaster = ProductMaster::where('sku', $cleanSku)->first();
            if ($productMaster && $productMaster->parent) {
                $parentValue = strtoupper(trim($productMaster->parent));
                $parentSkuForPrice = 'PARENT ' . $parentValue;
            }
        } else {
            // Extract parent value from "PARENT DS 01" -> "DS 01"
            $parentValue = str_replace('PARENT ', '', $cleanSku);
        }
        
        // Fetch price using parent SKU (matching AmazonSpBudgetController line 2351)
        $amazonSheet = AmazonDatasheet::where('sku', $parentSkuForPrice)->first();
        $price = $amazonSheet ? floatval($amazonSheet->price ?? 0) : 0;
        
        // Fallback: if price is still 0 and we have parent value, calculate average from child SKUs
        if ($price == 0 && $parentValue) {
            // Get all child SKUs with this parent
            $childSkus = ProductMaster::where('parent', $parentValue)
                ->where('sku', 'NOT LIKE', 'PARENT %')
                ->pluck('sku')
                ->toArray();
            
            if (!empty($childSkus)) {
                // Get average price from child SKUs
                $childPrices = AmazonDatasheet::whereIn('sku', $childSkus)
                    ->whereNotNull('price')
                    ->where('price', '>', 0)
                    ->pluck('price')
                    ->toArray();
                
                if (!empty($childPrices)) {
                    $price = array_sum($childPrices) / count($childPrices);
                }
            }
        }
        
        // Final fallback: try without PARENT prefix
        if ($price == 0 && $isParentSku) {
            $parentSkuWithoutPrefix = str_replace('PARENT ', '', $cleanSku);
            $parentSheet = AmazonDatasheet::where('sku', $parentSkuWithoutPrefix)->first();
            if ($parentSheet) {
                $price = floatval($parentSheet->price ?? 0);
            }
        }
        
        // Fetch last_sbid from yesterday and day-before-yesterday for KW campaigns.
        // Prefer YESTERDAY so Last SBID shows the previous day's SBID (SBID that was in effect yesterday).
        $dayBeforeYesterday = date('Y-m-d', strtotime('-2 days'));
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $lastSbidMapKw = [];
        $lastSbidReportsKw = AmazonSpCampaignReport::where('ad_type', 'SPONSORED_PRODUCTS')
            ->where(function($q) use ($dayBeforeYesterday, $yesterday) {
                $q->where('report_date_range', $dayBeforeYesterday)
                  ->orWhere('report_date_range', $yesterday);
            })
            ->where('campaignStatus', '!=', 'ARCHIVED')
            ->where('campaignName', 'NOT LIKE', '%PT')
            ->where('campaignName', 'NOT LIKE', '%PT.')
            ->get()
            ->sortBy(function($report) use ($yesterday) {
                // Prioritize yesterday so Last SBID = previous day's SBID
                return $report->report_date_range === $yesterday ? 0 : 1;
            })
            ->groupBy('campaign_id');
        
        foreach ($lastSbidReportsKw as $campaignId => $reports) {
            // Get the first report (they should all have the same last_sbid for the same campaign_id)
            $report = $reports->first();
            // Normalize campaign_id to string for consistent matching
            $campaignIdStr = (string)$campaignId;
            // Allow 0 values, only exclude null and empty string (but allow numeric 0 and string '0')
            // Check: not null, not empty string, but allow 0 (numeric or string)
            // Note: Using isset() to check if property exists, then checking for null/empty
            if (!empty($campaignIdStr) && isset($report->last_sbid) && $report->last_sbid !== null && $report->last_sbid !== '') {
                $lastSbidMapKw[$campaignIdStr] = $report->last_sbid;
            } elseif (!empty($campaignIdStr) && isset($report->last_sbid) && ($report->last_sbid === 0 || $report->last_sbid === '0')) {
                // Explicitly allow 0 values
                $lastSbidMapKw[$campaignIdStr] = $report->last_sbid;
            }
            // Also create a map by campaignName for fallback matching
            $campaignName = $report->campaignName ?? '';
            if (!empty($campaignName) && $report->last_sbid !== null && $report->last_sbid !== '') {
                // Normalize campaign name for matching
                $normalizedName = str_replace(["\xC2\xA0", "\xE2\x80\x80", "\xE2\x80\x81", "\xE2\x80\x82", "\xE2\x80\x83"], ' ', $campaignName);
                $normalizedName = preg_replace('/\s+/', ' ', $normalizedName);
                $normalizedName = strtoupper(trim(rtrim($normalizedName, '.')));
                if (!empty($normalizedName)) {
                    $lastSbidMapKw['name_' . $normalizedName] = $report->last_sbid;
                }
            }
        }
        
        // Get KW campaigns (exact SKU match, excluding PT)
        $kwCampaigns = AmazonSpCampaignReport::where('ad_type', 'SPONSORED_PRODUCTS')
            ->where(function($q) use ($cleanSku) {
                $q->where('report_date_range', 'L30')
                  ->orWhere('report_date_range', 'L7')
                  ->orWhere('report_date_range', 'L1')
                  ->orWhere('report_date_range', 'L2');
            })
            ->where('campaignStatus', '!=', 'ARCHIVED')
            ->get()
            ->filter(function($item) use ($cleanSku) {
                $campaignName = str_replace(["\xC2\xA0", "\xE2\x80\x80", "\xE2\x80\x81", "\xE2\x80\x82", "\xE2\x80\x83"], ' ', $item->campaignName);
                $campaignName = preg_replace('/\s+/', ' ', $campaignName);
                $campaignName = strtoupper(trim(rtrim($campaignName, '.')));
                // Exclude PT campaigns
                if (stripos($campaignName, ' PT') !== false || stripos($campaignName, 'PT.') !== false) {
                    return false;
                }
                return $campaignName === $cleanSku;
            })
            ->groupBy('campaign_id')
            ->map(function($group) use ($price, $lastSbidMapKw, $dayBeforeYesterday, $yesterday) {
                $l30 = $group->where('report_date_range', 'L30')->first();
                $l7 = $group->where('report_date_range', 'L7')->first();
                $l1 = $group->where('report_date_range', 'L1')->first();
                $l2 = $group->where('report_date_range', 'L2')->first();
                
                $campaign = $l30 ?? $l7 ?? $l1;
                if (!$campaign) return null;
                
                $budget = floatval($campaign->campaignBudgetAmount ?? 0);
                $l7Spend = $l7 ? floatval($l7->spend ?? $l7->cost ?? 0) : 0;
                $l1Spend = $l1 ? floatval($l1->spend ?? $l1->cost ?? 0) : 0;
                $l2Spend = $l2 ? floatval($l2->spend ?? $l2->cost ?? 0) : 0;
                $l7Clicks = $l7 ? floatval($l7->clicks ?? 0) : 0;
                $l1Clicks = $l1 ? floatval($l1->clicks ?? 0) : 0;
                $l30Clicks = $l30 ? floatval($l30->clicks ?? 0) : 0;
                
                // Use costPerClick from records (matching AmazonSpBudgetController)
                $l7Cpc = $l7 ? floatval($l7->costPerClick ?? 0) : 0;
                $l1Cpc = $l1 ? floatval($l1->costPerClick ?? 0) : 0;
                $l2Cpc = $l2 ? floatval($l2->costPerClick ?? 0) : 0;
                
                // Calculate avg_cpc (lifetime average from daily records)
                $campaignId = $campaign->campaign_id ?? null;
                $avgCpc = 0;
                if ($campaignId) {
                    try {
                        $avgCpc = \App\Services\Amazon\AmazonBidUtilizationService::lifetimeAvgCpcFromDaily(
                            'amazon_sp_campaign_reports',
                            (string) $campaignId,
                            'SPONSORED_PRODUCTS'
                        );
                        if ($avgCpc > 0) {
                            $avgCpc = floatval($avgCpc);
                        }
                    } catch (\Exception $e) {
                        // Continue without avg_cpc if there's an error
                    }
                }
                
                $ub7 = $budget > 0 ? ($l7Spend / ($budget * 7)) * 100 : 0;
                $ub1 = $budget > 0 ? ($l1Spend / $budget) * 100 : 0;
                $ub2 = $budget > 0 ? ($l2Spend / $budget) * 100 : 0;
                
                $l30Spend = $l30 ? floatval($l30->spend ?? $l30->cost ?? 0) : 0;
                $l30Sales = $l30 ? floatval($l30->sales30d ?? 0) : 0;
                $l30Purchases = $l30 ? floatval($l30->purchases30d ?? 0) : 0;
                $l30UnitsSold = $l30 ? floatval($l30->unitsSoldClicks30d ?? 0) : 0;
                
                $adCvr = $l30Clicks > 0 ? (($l30Purchases / $l30Clicks) * 100) : 0;
                
                // Calculate ACOS for sbgt calculation
                if ($l30Spend > 0 && $l30Sales > 0) {
                    $acos = ($l30Spend / $l30Sales) * 100;
                } elseif ($l30Spend > 0 && $l30Sales == 0) {
                    $acos = 100;
                } else {
                    $acos = 0;
                }
                
                $sbgt = AmazonAcosSbgtRule::sbgtFromAcosL30((float) $acos);
                
                // Get last_sbid from day-before-yesterday's records
                // Normalize campaign_id to string for consistent matching
                $campaignIdStr = $campaignId ? (string)$campaignId : null;
                $lastSbid = '';
                // Try matching by campaign_id first
                if ($campaignIdStr && isset($lastSbidMapKw[$campaignIdStr])) {
                    $lastSbid = $lastSbidMapKw[$campaignIdStr];
                } else {
                    // Fallback: try matching by campaignName
                    $campaignName = $campaign->campaignName ?? '';
                    if (!empty($campaignName)) {
                        $normalizedName = str_replace(["\xC2\xA0", "\xE2\x80\x80", "\xE2\x80\x81", "\xE2\x80\x82", "\xE2\x80\x83"], ' ', $campaignName);
                        $normalizedName = preg_replace('/\s+/', ' ', $normalizedName);
                        $normalizedName = strtoupper(trim(rtrim($normalizedName, '.')));
                        $nameKey = 'name_' . $normalizedName;
                        if (isset($lastSbidMapKw[$nameKey])) {
                            $lastSbid = $lastSbidMapKw[$nameKey];
                        }
                    }
                }
                
                // Final fallback: Direct database query if still not found
                if ($lastSbid === '' && $campaignIdStr) {
                    try {
                        $directLastSbid = DB::table('amazon_sp_campaign_reports')
                            ->where('campaign_id', $campaignIdStr)
                            ->where('ad_type', 'SPONSORED_PRODUCTS')
                            ->where('campaignStatus', '!=', 'ARCHIVED')
                            ->whereIn('report_date_range', [$dayBeforeYesterday, $yesterday])
                            ->where(function($q) {
                                $q->where('campaignName', 'NOT LIKE', '%PT')
                                  ->where('campaignName', 'NOT LIKE', '%PT.');
                            })
                            ->orderByRaw("CASE WHEN report_date_range = ? THEN 0 ELSE 1 END", [$yesterday])
                            ->value('last_sbid');
                        
                        if ($directLastSbid !== null && $directLastSbid !== '') {
                            $lastSbid = $directLastSbid;
                        }
                    } catch (\Exception $e) {
                        // Continue without last_sbid if there's an error
                    }
                }
                
                // KW SBID rules (same as Blade/commands):
                // - 2UB red + 1UB red => L1*1.10, else L2*1.10, else L7*1.10, else 0.60
                // - 2UB pink + 1UB pink => L1*0.90
                $sbid = 0;
                $ub2Red = $ub2 < 66;
                $ub2Pink = $ub2 > 99;
                $ub1Red = $ub1 < 66;
                $ub1Pink = $ub1 > 99;

                if ($ub2Red && $ub1Red) {
                    if ($l1Cpc > 0) {
                        $sbid = floor($l1Cpc * 1.10 * 100) / 100;
                    } elseif ($l1Cpc <= 0 && $l2Cpc > 0) {
                        $sbid = floor($l2Cpc * 1.10 * 100) / 100;
                    } elseif ($l1Cpc <= 0 && $l2Cpc <= 0 && $l7Cpc > 0) {
                        $sbid = floor($l7Cpc * 1.10 * 100) / 100;
                    } else {
                        $sbid = 0.60;
                    }
                } elseif ($ub2Pink && $ub1Pink) {
                    $sbid = floor($l1Cpc * 0.90 * 100) / 100;
                }
                
                return [
                    'campaign_name' => $campaign->campaignName,
                    'bgt' => $budget,
                    'sbgt' => $sbgt,
                    'acos' => round($acos, 2),
                    'clicks' => $l30Clicks,
                    'ad_spend' => $l30Spend,
                    'ad_sales' => $l30Sales,
                    'ad_sold' => $l30UnitsSold,
                    'ad_cvr' => round($adCvr, 2),
                    '7ub' => round($ub7, 2),
                    '1ub' => round($ub1, 2),
                    '2ub' => round($ub2, 2),
                    'avg_cpc' => round($avgCpc, 2),
                    'l7cpc' => round($l7Cpc, 2),
                    'l1cpc' => round($l1Cpc, 2),
                    'l2cpc' => round($l2Cpc, 2),
                    'l_bid' => $lastSbid,
                    'sbid' => $sbid > 0 ? round($sbid, 2) : 0,
                ];
            })
            ->filter()
            ->values();
        
        // Fetch last_sbid from day-before-yesterday's date records for PT campaigns
        // This ensures last_sbid shows the PREVIOUS day's calculated SBID, not the current day's
        // Also try yesterday as fallback if day-before-yesterday doesn't have the record
        $lastSbidMapPt = [];
        $lastSbidReportsPt = AmazonSpCampaignReport::where('ad_type', 'SPONSORED_PRODUCTS')
            ->where(function($q) use ($dayBeforeYesterday, $yesterday) {
                $q->where('report_date_range', $dayBeforeYesterday)
                  ->orWhere('report_date_range', $yesterday);
            })
            ->where('campaignStatus', '!=', 'ARCHIVED')
            ->where(function($q) {
                $q->where('campaignName', 'LIKE', '% PT')
                  ->orWhere('campaignName', 'LIKE', '% PT.')
                  ->orWhere('campaignName', 'LIKE', '%PT')
                  ->orWhere('campaignName', 'LIKE', '%PT.');
            })
            ->get()
            ->sortBy(function($report) use ($dayBeforeYesterday) {
                // Prioritize day-before-yesterday over yesterday
                return $report->report_date_range === $dayBeforeYesterday ? 0 : 1;
            })
            ->groupBy('campaign_id');
        
        foreach ($lastSbidReportsPt as $campaignId => $reports) {
            // Get the first report (they should all have the same last_sbid for the same campaign_id)
            $report = $reports->first();
            // Normalize campaign_id to string for consistent matching
            $campaignIdStr = (string)$campaignId;
            // Allow 0 values, only exclude null and empty string (but allow numeric 0 and string '0')
            // Check if last_sbid is set (not null) and not empty string, but allow 0
            if (!empty($campaignIdStr) && isset($report->last_sbid) && $report->last_sbid !== '' && $report->last_sbid !== null) {
                $lastSbidMapPt[$campaignIdStr] = $report->last_sbid;
            }
            // Also create a map by campaignName for fallback matching
            $campaignName = $report->campaignName ?? '';
            if (!empty($campaignName) && isset($report->last_sbid) && $report->last_sbid !== null && $report->last_sbid !== '') {
                // Normalize campaign name for matching
                $normalizedName = str_replace(["\xC2\xA0", "\xE2\x80\x80", "\xE2\x80\x81", "\xE2\x80\x82", "\xE2\x80\x83"], ' ', $campaignName);
                $normalizedName = preg_replace('/\s+/', ' ', $normalizedName);
                $normalizedName = strtoupper(trim(rtrim($normalizedName, '.')));
                if (!empty($normalizedName)) {
                    $lastSbidMapPt['name_' . $normalizedName] = $report->last_sbid;
                }
            } elseif (!empty($campaignName) && isset($report->last_sbid) && ($report->last_sbid === 0 || $report->last_sbid === '0')) {
                // Explicitly allow 0 values for campaignName matching too
                $normalizedName = str_replace(["\xC2\xA0", "\xE2\x80\x80", "\xE2\x80\x81", "\xE2\x80\x82", "\xE2\x80\x83"], ' ', $campaignName);
                $normalizedName = preg_replace('/\s+/', ' ', $normalizedName);
                $normalizedName = strtoupper(trim(rtrim($normalizedName, '.')));
                if (!empty($normalizedName)) {
                    $lastSbidMapPt['name_' . $normalizedName] = $report->last_sbid;
                }
            }
        }
        
        // Get PT campaigns (ends with PT or PT.)
        $ptCampaigns = AmazonSpCampaignReport::where('ad_type', 'SPONSORED_PRODUCTS')
            ->where(function($q) use ($cleanSku) {
                $q->where('report_date_range', 'L30')
                  ->orWhere('report_date_range', 'L7')
                  ->orWhere('report_date_range', 'L1');
            })
            ->where('campaignStatus', '!=', 'ARCHIVED')
            ->get()
            ->filter(function($item) use ($cleanSku) {
                $campaignName = str_replace(["\xC2\xA0", "\xE2\x80\x80", "\xE2\x80\x81", "\xE2\x80\x82", "\xE2\x80\x83"], ' ', $item->campaignName);
                $campaignName = preg_replace('/\s+/', ' ', $campaignName);
                $cleanName = strtoupper(trim($campaignName));
                return ($cleanName === $cleanSku . ' PT' || $cleanName === $cleanSku . ' PT.' || 
                        $cleanName === $cleanSku . 'PT' || $cleanName === $cleanSku . 'PT.');
            })
            ->groupBy('campaign_id')
            ->map(function($group) use ($price, $lastSbidMapPt) {
                $l30 = $group->where('report_date_range', 'L30')->first();
                $l7 = $group->where('report_date_range', 'L7')->first();
                $l1 = $group->where('report_date_range', 'L1')->first();
                
                $campaign = $l30 ?? $l7 ?? $l1;
                if (!$campaign) return null;
                
                $budget = floatval($campaign->campaignBudgetAmount ?? 0);
                $l7Spend = $l7 ? floatval($l7->spend ?? $l7->cost ?? 0) : 0;
                $l1Spend = $l1 ? floatval($l1->spend ?? $l1->cost ?? 0) : 0;
                $l7Clicks = $l7 ? floatval($l7->clicks ?? 0) : 0;
                $l1Clicks = $l1 ? floatval($l1->clicks ?? 0) : 0;
                $l30Clicks = $l30 ? floatval($l30->clicks ?? 0) : 0;
                
                // Use costPerClick from records (matching AmazonSpBudgetController)
                $l7Cpc = $l7 ? floatval($l7->costPerClick ?? 0) : 0;
                $l1Cpc = $l1 ? floatval($l1->costPerClick ?? 0) : 0;
                
                // Calculate avg_cpc (lifetime average from daily records)
                $campaignId = $campaign->campaign_id ?? null;
                $avgCpc = 0;
                if ($campaignId) {
                    try {
                        $avgCpc = \App\Services\Amazon\AmazonBidUtilizationService::lifetimeAvgCpcFromDaily(
                            'amazon_sp_campaign_reports',
                            (string) $campaignId,
                            'SPONSORED_PRODUCTS'
                        );
                        if ($avgCpc > 0) {
                            $avgCpc = floatval($avgCpc);
                        }
                    } catch (\Exception $e) {
                        // Continue without avg_cpc if there's an error
                    }
                }
                
                $ub7 = $budget > 0 ? ($l7Spend / ($budget * 7)) * 100 : 0;
                $ub1 = $budget > 0 ? ($l1Spend / $budget) * 100 : 0;
                
                $l30Spend = $l30 ? floatval($l30->spend ?? $l30->cost ?? 0) : 0;
                $l30Sales = $l30 ? floatval($l30->sales30d ?? 0) : 0;
                $l30Purchases = $l30 ? floatval($l30->purchases30d ?? 0) : 0;
                $l30UnitsSold = $l30 ? floatval($l30->unitsSoldClicks30d ?? 0) : 0;
                
                $adCvr = $l30Clicks > 0 ? (($l30Purchases / $l30Clicks) * 100) : 0;
                
                // Calculate ACOS for sbgt calculation
                if ($l30Spend > 0 && $l30Sales > 0) {
                    $acos = ($l30Spend / $l30Sales) * 100;
                } elseif ($l30Spend > 0 && $l30Sales == 0) {
                    $acos = 100;
                } else {
                    $acos = 0;
                }
                
                $sbgt = AmazonAcosSbgtRule::sbgtFromAcosL30((float) $acos);
                
                // Get last_sbid from day-before-yesterday's records
                // Normalize campaign_id to string for consistent matching
                $campaignIdStr = $campaignId ? (string)$campaignId : null;
                $lastSbid = '';
                // Try matching by campaign_id first
                if ($campaignIdStr && isset($lastSbidMapPt[$campaignIdStr])) {
                    $lastSbid = $lastSbidMapPt[$campaignIdStr];
                } else {
                    // Fallback: try matching by campaignName
                    $campaignName = $campaign->campaignName ?? '';
                    if (!empty($campaignName)) {
                        $normalizedName = str_replace(["\xC2\xA0", "\xE2\x80\x80", "\xE2\x80\x81", "\xE2\x80\x82", "\xE2\x80\x83"], ' ', $campaignName);
                        $normalizedName = preg_replace('/\s+/', ' ', $normalizedName);
                        $normalizedName = strtoupper(trim(rtrim($normalizedName, '.')));
                        $nameKey = 'name_' . $normalizedName;
                        if (isset($lastSbidMapPt[$nameKey])) {
                            $lastSbid = $lastSbidMapPt[$nameKey];
                        }
                    }
                }
                
                // Calculate SBID dynamically based on utilization type (matching utilized-pt logic)
                $sbid = 0;
                $utilizationType = 'all';
                if ($ub7 > 99 && $ub1 > 99) {
                    $utilizationType = 'over';
                } elseif ($ub7 < 66 && $ub1 < 66) {
                    $utilizationType = 'under';
                } elseif ($ub7 >= 66 && $ub7 <= 99 && $ub1 >= 66 && $ub1 <= 99) {
                    $utilizationType = 'correctly';
                }
                
                // Special case: If UB7 and UB1 = 0%, use price-based default
                $isZeroUtilizationPt = ($ub7 == 0 && $ub1 == 0);
                if ($isZeroUtilizationPt) {
                    if ($price < 50) {
                        $sbid = 0.50;
                    } elseif ($price >= 50 && $price < 100) {
                        $sbid = 1.00;
                    } elseif ($price >= 100 && $price < 200) {
                        $sbid = 1.50;
                    } else {
                        $sbid = 2.00;
                    }
                } elseif ($utilizationType === 'over') {
                    // Over-utilized: Priority L1 CPC → L7 CPC → AVG CPC → 1.00, then decrease by 10%
                    if ($l1Cpc > 0) {
                        $sbid = floor($l1Cpc * 0.90 * 100) / 100;
                    } elseif ($l7Cpc > 0) {
                        $sbid = floor($l7Cpc * 0.90 * 100) / 100;
                    } elseif ($avgCpc > 0) {
                        $sbid = floor($avgCpc * 0.90 * 100) / 100;
                    } else {
                        $sbid = 1.00;
                    }
                } elseif ($utilizationType === 'under') {
                    // Under-utilized: Priority L1 CPC → L7 CPC → AVG CPC → 1.00, then increase by 10%
                    if ($l1Cpc > 0) {
                        $sbid = floor($l1Cpc * 1.10 * 100) / 100;
                    } elseif ($l7Cpc > 0) {
                        $sbid = floor($l7Cpc * 1.10 * 100) / 100;
                    } elseif ($avgCpc > 0) {
                        $sbid = floor($avgCpc * 1.10 * 100) / 100;
                    } else {
                        $sbid = 1.00;
                    }
                } else {
                    // Correctly-utilized or all: no SBID change needed
                    $sbid = 0;
                }
                
                // Apply price-based caps
                if ($price < 10 && $sbid > 0.10) {
                    $sbid = 0.10;
                } elseif ($price >= 10 && $price < 20 && $sbid > 0.20) {
                    $sbid = 0.20;
                }
                
                return [
                    'campaign_name' => $campaign->campaignName,
                    'bgt' => $budget,
                    'sbgt' => $sbgt,
                    'acos' => round($acos, 2),
                    'clicks' => $l30Clicks,
                    'ad_spend' => $l30Spend,
                    'ad_sales' => $l30Sales,
                    'ad_sold' => $l30UnitsSold,
                    'ad_cvr' => round($adCvr, 2),
                    '7ub' => round($ub7, 2),
                    '1ub' => round($ub1, 2),
                    'avg_cpc' => round($avgCpc, 2),
                    'l7cpc' => round($l7Cpc, 2),
                    'l1cpc' => round($l1Cpc, 2),
                    'l_bid' => $lastSbid,
                    'sbid' => (($utilizationType === 'over' || $utilizationType === 'under' || $isZeroUtilizationPt) && $sbid > 0) ? round($sbid, 2) : 0,
                    'utilization_type' => $utilizationType,
                ];
            })
            ->filter()
            ->values();
        
        // Check for HL campaigns (SPONSORED_BRANDS)
        // HL campaigns match by parent SKU (without "PARENT" prefix) or parent SKU + ' HEAD'
        // Use the price already fetched above (matching AmazonSpBudgetController logic)
        $hlMatchSku = $cleanSku;
        $hlPrice = $price; // Use price already fetched (matches AmazonSpBudgetController line 2351)
        
        // Determine matching SKU for HL campaigns (remove PARENT prefix for matching)
        if (stripos($cleanSku, 'PARENT') !== false) {
            $hlMatchSku = str_replace('PARENT ', '', $cleanSku);
        } else {
            // If SKU doesn't contain PARENT, find parent SKU from ProductMaster
            $productMaster = ProductMaster::where('sku', $cleanSku)->first();
            if ($productMaster && $productMaster->parent) {
                $hlMatchSku = strtoupper(trim($productMaster->parent));
            }
        }
        
        $hlCampaigns = AmazonSbCampaignReport::where('ad_type', 'SPONSORED_BRANDS')
            ->where(function($q) {
                $q->where('report_date_range', 'L30')
                  ->orWhere('report_date_range', 'L7')
                  ->orWhere('report_date_range', 'L1');
            })
            ->where('campaignStatus', '!=', 'ARCHIVED')
            ->get()
            ->filter(function($item) use ($hlMatchSku, $cleanSku) {
                $campaignName = strtoupper(trim($item->campaignName));
                // Check both with and without PARENT prefix
                // Some HL campaigns might be named "PARENT DS 01" or "DS 01"
                $expected1 = $hlMatchSku;
                $expected2 = $hlMatchSku . ' HEAD';
                $expected3 = $cleanSku; // Original SKU with PARENT prefix
                $expected4 = $cleanSku . ' HEAD';
                return ($campaignName === $expected1 || $campaignName === $expected2 || 
                        $campaignName === $expected3 || $campaignName === $expected4);
            })
            ->groupBy('campaign_id')
            ->map(function($group) use ($hlPrice, $dayBeforeYesterday, $yesterday) {
                $l30 = $group->where('report_date_range', 'L30')->first();
                $l7 = $group->where('report_date_range', 'L7')->first();
                $l1 = $group->where('report_date_range', 'L1')->first();
                
                $campaign = $l30 ?? $l7 ?? $l1;
                if (!$campaign) return null;
                
                // Get L7 and L1 from separate queries if not in group
                if (!$l7) {
                    $l7 = AmazonSbCampaignReport::where('ad_type', 'SPONSORED_BRANDS')
                        ->where('report_date_range', 'L7')
                        ->where('campaign_id', $campaign->campaign_id)
                        ->where('campaignStatus', '!=', 'ARCHIVED')
                        ->first();
                }
                if (!$l1) {
                    $l1 = AmazonSbCampaignReport::where('ad_type', 'SPONSORED_BRANDS')
                        ->where('report_date_range', 'L1')
                        ->where('campaign_id', $campaign->campaign_id)
                        ->where('campaignStatus', '!=', 'ARCHIVED')
                        ->first();
                }
                
                $budget = floatval($campaign->campaignBudgetAmount ?? 0);
                $l7Spend = $l7 ? floatval($l7->cost ?? $l7->spend ?? 0) : 0;
                $l1Spend = $l1 ? floatval($l1->cost ?? $l1->spend ?? 0) : 0;
                $l7Clicks = $l7 ? floatval($l7->clicks ?? 0) : 0;
                $l1Clicks = $l1 ? floatval($l1->clicks ?? 0) : 0;
                $l30Clicks = $l30 ? floatval($l30->clicks ?? 0) : 0;
                
                // For HL campaigns, calculate CPC as cost / clicks (not using costPerClick directly)
                $l7Cpc = 0;
                if ($l7 && $l7Clicks > 0) {
                    $l7Cpc = $l7Spend / $l7Clicks;
                }
                
                $l1Cpc = 0;
                if ($l1 && $l1Clicks > 0) {
                    $l1Cpc = $l1Spend / $l1Clicks;
                }
                
                $campaignId = $campaign->campaign_id ?? null;
                $avgCpc = 0;
                if ($campaignId) {
                    try {
                        // For HL campaigns, calculate avg_cpc as AVG(cost / clicks) from daily records
                        $avgCpcRecord = DB::table('amazon_sb_campaign_reports')
                            ->select(DB::raw('AVG(CASE WHEN clicks > 0 THEN cost / clicks ELSE 0 END) as avg_cpc'))
                            ->where('campaign_id', $campaignId)
                            ->where('ad_type', 'SPONSORED_BRANDS')
                            ->where('campaignStatus', '!=', 'ARCHIVED')
                            ->where('report_date_range', 'REGEXP', '^[0-9]{4}-[0-9]{2}-[0-9]{2}$')
                            ->whereNotNull('campaign_id')
                            ->first();
                        
                        if ($avgCpcRecord && $avgCpcRecord->avg_cpc > 0) {
                            $avgCpc = floatval($avgCpcRecord->avg_cpc);
                        }
                    } catch (\Exception $e) {
                        // Continue without avg_cpc if there's an error
                    }
                }
                
                $ub7 = $budget > 0 ? ($l7Spend / ($budget * 7)) * 100 : 0;
                $ub1 = $budget > 0 ? ($l1Spend / $budget) * 100 : 0;
                
                // For HL campaigns, use 'cost' and 'sales' (not 'spend' and 'sales30d')
                $l30Spend = $l30 ? floatval($l30->cost ?? 0) : 0;
                $l30Sales = $l30 ? floatval($l30->sales ?? 0) : 0;
                $l30Purchases = $l30 ? floatval($l30->unitsSold ?? 0) : 0;
                $l30UnitsSold = $l30 ? floatval($l30->unitsSold ?? 0) : 0;
                
                $adCvr = $l30Clicks > 0 ? (($l30Purchases / $l30Clicks) * 100) : 0;
                
                // Calculate ACOS for HL campaigns
                if ($l30Spend > 0 && $l30Sales > 0) {
                    $acos = ($l30Spend / $l30Sales) * 100;
                } elseif ($l30Spend > 0 && $l30Sales == 0) {
                    $acos = 100;
                } else {
                    $acos = 0;
                }
                
                $sbgt = AmazonAcosSbgtRule::sbgtFromAcosL30((float) $acos);
                
                // Fetch last_sbid from day-before-yesterday's records for HL campaigns
                $lastSbidMapHl = [];
                $lastSbidReportsHl = AmazonSbCampaignReport::where('ad_type', 'SPONSORED_BRANDS')
                    ->where(function($q) use ($dayBeforeYesterday, $yesterday) {
                        $q->where('report_date_range', $dayBeforeYesterday)
                          ->orWhere('report_date_range', $yesterday);
                    })
                    ->where('campaignStatus', '!=', 'ARCHIVED')
                    ->get()
                    ->sortBy(function($report) use ($dayBeforeYesterday) {
                        return $report->report_date_range === $dayBeforeYesterday ? 0 : 1;
                    })
                    ->groupBy('campaign_id');
                
                foreach ($lastSbidReportsHl as $campaignIdHl => $reports) {
                    $report = $reports->first();
                    $campaignIdStrHl = (string)$campaignIdHl;
                    if (!empty($campaignIdStrHl) && isset($report->last_sbid) && $report->last_sbid !== '' && $report->last_sbid !== null) {
                        $lastSbidMapHl[$campaignIdStrHl] = $report->last_sbid;
                    } elseif (!empty($campaignIdStrHl) && isset($report->last_sbid) && ($report->last_sbid === 0 || $report->last_sbid === '0')) {
                        $lastSbidMapHl[$campaignIdStrHl] = $report->last_sbid;
                    }
                }
                
                $campaignIdStr = $campaignId ? (string)$campaignId : null;
                $lastSbid = '';
                if ($campaignIdStr && isset($lastSbidMapHl[$campaignIdStr])) {
                    $lastSbid = $lastSbidMapHl[$campaignIdStr];
                }
                
                // Calculate SBID for HL (same tier idea as the removed HL utilized grid)
                $sbid = 0;
                $utilizationType = 'all';
                if ($ub7 > 99 && $ub1 > 99) {
                    $utilizationType = 'over';
                } elseif ($ub7 < 66 && $ub1 < 66) {
                    $utilizationType = 'under';
                } elseif ($ub7 >= 66 && $ub7 <= 99 && $ub1 >= 66 && $ub1 <= 99) {
                    $utilizationType = 'correctly';
                }
                
                // Special case: If UB7 and UB1 = 0%, use default value
                if ($ub7 == 0 && $ub1 == 0) {
                    $sbid = 1.00;
                } elseif ($utilizationType === 'over') {
                    // Over-utilized: Priority L1 CPC → L7 CPC → AVG CPC → 1.00, then decrease by 10%
                    if ($l1Cpc > 0) {
                        $sbid = floor($l1Cpc * 0.90 * 100) / 100;
                    } elseif ($l7Cpc > 0) {
                        $sbid = floor($l7Cpc * 0.90 * 100) / 100;
                    } elseif ($avgCpc > 0) {
                        $sbid = floor($avgCpc * 0.90 * 100) / 100;
                    } else {
                        $sbid = 1.00;
                    }
                } elseif ($utilizationType === 'under') {
                    // Under-utilized: Priority L1 CPC → L7 CPC → AVG CPC → 1.00, then increase by 10%
                    if ($l1Cpc > 0) {
                        $sbid = floor($l1Cpc * 1.10 * 100) / 100;
                    } elseif ($l7Cpc > 0) {
                        $sbid = floor($l7Cpc * 1.10 * 100) / 100;
                    } elseif ($avgCpc > 0) {
                        $sbid = floor($avgCpc * 1.10 * 100) / 100;
                    } else {
                        $sbid = 1.00;
                    }
                } else {
                    // Correctly-utilized or all: no SBID change needed (set to 0)
                    $sbid = 0;
                }
                
                return [
                    'campaign_name' => $campaign->campaignName,
                    'bgt' => $budget,
                    'sbgt' => $sbgt,
                    'acos' => round($acos, 2),
                    'clicks' => $l30Clicks,
                    'ad_spend' => $l30Spend,
                    'ad_sales' => $l30Sales,
                    'ad_sold' => $l30UnitsSold,
                    'ad_cvr' => round($adCvr, 2),
                    '7ub' => round($ub7, 2),
                    '1ub' => round($ub1, 2),
                    'avg_cpc' => round($avgCpc, 2),
                    'l7cpc' => round($l7Cpc, 2),
                    'l1cpc' => round($l1Cpc, 2),
                    'l_bid' => $lastSbid,
                    'sbid' => ($utilizationType === 'over' || $utilizationType === 'under') && $sbid > 0 ? round($sbid, 2) : 0,
                    'utilization_type' => $utilizationType,
                ];
            })
            ->filter()
            ->values();
        
        // If HL campaigns exist, only return HL campaigns (not KW/PT)
        if ($hlCampaigns->count() > 0) {
            return response()->json([
                'hl_campaigns' => $hlCampaigns,
                'kw_campaigns' => [],
                'pt_campaigns' => []
            ]);
        }
        
        return response()->json([
            'kw_campaigns' => $kwCampaigns,
            'pt_campaigns' => $ptCampaigns,
            'hl_campaigns' => []
        ]);
    }

    /**
     * Server-side daily snapshot of the Yesterday badges (same values /amazon-tabulator-view shows), so trend dots
     * and history charts keep filling on days nobody opens the page. Called by `app:snapshot-amazon-yesterday-badges`.
     *
     * Only the y_* columns are written. If today's row does not exist yet it is started from the latest earlier row
     * (L30 / Projected values carried over, which is what the charts do for a missing day anyway) instead of zeros;
     * opening the page later overwrites those with real values.
     *
     * @return array<string, float> the y_* values saved (empty when nothing could be saved)
     */
    public function snapshotYesterdayBadges(): array
    {
        try {
            if (! Schema::hasTable('amazon_daily_badge_stats')) {
                return [];
            }

            $cols = ['ads_percentage', 'ad_sales', 'acos', 'total_ad_spend', 'y_ad_spend', 'yesterday_sales', 'y_day_sales', 'l30_sales'];
            $channel = \App\Models\ChannelMasterCalculatedData::where('channel', 'Amazon')->first($cols)
                ?? \App\Models\ChannelMasterCalculatedData::where('channel', 'like', 'Amazon%')->first($cols);

            [$start, $end] = AmazonOrder::dailySalesL30Window(AmazonSalesController::DAILY_SALES_WINDOW_DAYS);
            $salesL30 = (float) AmazonOrder::badgeTotalSalesByOrderDate($start, $end);
            $ad = $this->amazonTabulatorAdBadges($channel, $salesL30);

            $yPacific = Carbon::yesterday('America/Los_Angeles');
            $ySales = round((float) AmazonOrder::productSalesByOrderDate(
                $yPacific->copy()->startOfDay()->utc(),
                $yPacific->copy()->endOfDay()->utc()
            ), 2);

            $candidates = [
                'y_spend' => $ad['y_spend'],
                'y_acos_pct' => $ad['y_acos'],
                'y_tacos_pct' => $ad['y_tacos'],
                'y_sales' => $ySales,
                'y_cvr_pct' => $this->amazonTabulatorYesterdayCvr()['cvr'] ?? null,
                'y_bgt' => $ad['y_bgt'],
                'y_utilized_pct' => $ad['y_utilized_pct'],
            ];

            $values = [];
            foreach ($candidates as $key => $v) {
                if ($v !== null && is_numeric($v) && Schema::hasColumn('amazon_daily_badge_stats', $key)) {
                    $values[$key] = round((float) $v, 2);
                }
            }
            if ($values === []) {
                return [];
            }

            $today = now('America/Los_Angeles')->toDateString();
            $row = \App\Models\AmazonDailyBadgeStat::query()->whereDate('snapshot_date', $today)->first();
            if (! $row) {
                $prev = \App\Models\AmazonDailyBadgeStat::query()
                    ->whereDate('snapshot_date', '<', $today)
                    ->orderByDesc('snapshot_date')
                    ->first();
                $row = $prev ? $prev->replicate() : new \App\Models\AmazonDailyBadgeStat();
                // Start the new day without the carried-over y_* values; today's own values are applied below.
                foreach (self::AMAZON_YESTERDAY_BADGE_METRICS as $yKey) {
                    if (array_key_exists($yKey, $row->getAttributes())) {
                        $row->setAttribute($yKey, null);
                    }
                }
                $row->snapshot_date = $today;
            }
            foreach ($values as $k => $v) {
                $row->setAttribute($k, $v);
            }
            $row->save();

            return $values;
        } catch (\Throwable $e) {
            Log::error('snapshotYesterdayBadges failed: '.$e->getMessage());

            return [];
        }
    }

    /** Yesterday-block badges on /amazon-tabulator-view that keep a daily history in amazon_daily_badge_stats. */
    private const AMAZON_YESTERDAY_BADGE_METRICS = [
        'y_spend', 'y_acos_pct', 'y_tacos_pct', 'y_sales', 'y_cvr_pct', 'y_bgt', 'y_utilized_pct',
    ];

    /** CVR Price Rule modal SKU counts (CVR Down / within target / CVR Up) that keep a daily history in amazon_daily_badge_stats. */
    private const AMAZON_CVR_RULE_BADGE_METRICS = [
        'cvr_down_count', 'cvr_same_count', 'cvr_up_count',
    ];

    /**
     * Re-save today's CVR Price Rule SKU counts after the rule targets change. Only touches today's existing row
     * (the page's daily badge save creates it), so no other badge value is ever overwritten.
     */
    public function saveAmazonCvrRuleCounts(Request $request)
    {
        try {
            $values = [];
            foreach (self::AMAZON_CVR_RULE_BADGE_METRICS as $key) {
                $raw = $request->input($key);
                if (is_numeric($raw) && \Illuminate\Support\Facades\Schema::hasColumn('amazon_daily_badge_stats', $key)) {
                    $values[$key] = max(0, intval($raw));
                }
            }
            if ($values === []) {
                return response()->json(['success' => true, 'saved' => false]);
            }

            $today = now('America/Los_Angeles')->toDateString();
            $row = \App\Models\AmazonDailyBadgeStat::query()->whereDate('snapshot_date', $today)->first();
            if (! $row) {
                return response()->json(['success' => true, 'saved' => false]);
            }
            $row->forceFill($values)->save();

            return response()->json(['success' => true, 'saved' => true]);
        } catch (\Throwable $e) {
            Log::error('saveAmazonCvrRuleCounts error: ' . $e->getMessage());

            return response()->json(['success' => false, 'message' => 'Error saving CVR rule counts'], 500);
        }
    }

    /**
     * Save daily badge stats (called from frontend after stats are computed)
     */
    public function saveAmazonBadgeStats(Request $request)
    {
        try {
            $today = now('America/Los_Angeles')->toDateString();

            $values = [
                    'sold_count' => intval($request->input('sold_count', 0)),
                    'zero_sold_count' => intval($request->input('zero_sold_count', 0)),
                    'map_count' => intval($request->input('map_count', 0)),
                    'nmap_count' => intval($request->input('nmap_count', 0)),
                    'missing_count' => intval($request->input('missing_count', 0)),
                    'prc_gt_lmp_count' => intval($request->input('prc_gt_lmp_count', 0)),
                    'campaign_count' => intval($request->input('campaign_count', 0)),
                    'missing_campaign_count' => intval($request->input('missing_campaign_count', 0)),
                    'nra_count' => intval($request->input('nra_count', 0)),
                    'ra_count' => intval($request->input('ra_count', 0)),
                    'paused_count' => intval($request->input('paused_count', 0)),
                    'ub7_count' => intval($request->input('ub7_count', 0)),
                    'ub7_ub1_count' => intval($request->input('ub7_ub1_count', 0)),
                    'kw_spend' => floatval($request->input('kw_spend', 0)),
                    'hl_spend' => floatval($request->input('hl_spend', 0)),
                    'pt_spend' => floatval($request->input('pt_spend', 0)),
                    'total_pft' => floatval($request->input('total_pft', 0)),
                    'total_sales' => floatval($request->input('total_sales', 0)),
                    'total_spend' => floatval($request->input('total_spend', 0)),
                    'gpft_pct' => floatval($request->input('gpft_pct', 0)),
                    'npft_pct' => floatval($request->input('npft_pct', 0)),
                    'groi_pct' => floatval($request->input('groi_pct', 0)),
                    'nroi_pct' => floatval($request->input('nroi_pct', 0)),
                    'tcos_pct' => floatval($request->input('tcos_pct', 0)),
                    'total_l30_orders' => intval($request->input('total_l30_orders', 0)),
            ];

            // Projected badge history — only when the page sent it and the migration has run.
            if ($request->has('p_sales') && \Illuminate\Support\Facades\Schema::hasColumn('amazon_daily_badge_stats', 'p_sales')) {
                foreach (['p_sales', 'p_qty', 'p_groi_pct', 'p_npft', 'p_nroi_pct', 'p_ads_pct', 'p_views'] as $pKey) {
                    $values[$pKey] = floatval($request->input($pKey, 0));
                }
                // P ACOS% has its own column (added later); only write it once that migration has run.
                if ($request->has('p_acos_pct') && \Illuminate\Support\Facades\Schema::hasColumn('amazon_daily_badge_stats', 'p_acos_pct')) {
                    $values['p_acos_pct'] = floatval($request->input('p_acos_pct', 0));
                }
            }

            // Yesterday badge history (only numeric values; N/A is skipped) — needs the y_* migration.
            foreach (self::AMAZON_YESTERDAY_BADGE_METRICS as $yKey) {
                $raw = $request->input($yKey);
                if (is_numeric($raw) && \Illuminate\Support\Facades\Schema::hasColumn('amazon_daily_badge_stats', $yKey)) {
                    $values[$yKey] = round((float) $raw, 2);
                }
            }

            // CVR Price Rule SKU counts (only numeric values; skipped when absent) — needs the cvr_* migration.
            foreach (self::AMAZON_CVR_RULE_BADGE_METRICS as $cKey) {
                $raw = $request->input($cKey);
                if (is_numeric($raw) && \Illuminate\Support\Facades\Schema::hasColumn('amazon_daily_badge_stats', $cKey)) {
                    $values[$cKey] = max(0, intval($raw));
                }
            }

            \App\Models\AmazonDailyBadgeStat::updateOrCreate(['snapshot_date' => $today], $values);

            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            Log::error('saveAmazonBadgeStats error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error saving badge stats'], 500);
        }
    }

    /**
     * Get badge stat chart data for a specific metric
     */
    public function getAmazonBadgeChartData(Request $request)
    {
        try {
            $metric = $request->input('metric', 'sold_count');
            $days = intval($request->input('days', 30));

            $allowedMetrics = [
                'sold_count', 'zero_sold_count', 'map_count', 'nmap_count',
                'missing_count', 'prc_gt_lmp_count', 'campaign_count',
                'missing_campaign_count', 'nra_count', 'ra_count',
                'paused_count', 'ub7_count', 'ub7_ub1_count',
                'kw_spend', 'hl_spend', 'pt_spend',
                'total_pft', 'total_sales', 'total_spend',
                'gpft_pct', 'npft_pct', 'groi_pct', 'nroi_pct', 'tcos_pct',
                'total_l30_orders',
                'p_sales', 'p_qty', 'p_groi_pct', 'p_npft', 'p_nroi_pct', 'p_ads_pct', 'p_acos_pct', 'p_views',
                ...self::AMAZON_YESTERDAY_BADGE_METRICS,
                ...self::AMAZON_CVR_RULE_BADGE_METRICS,
            ];

            if (!in_array($metric, $allowedMetrics)) {
                return response()->json(['success' => false, 'message' => 'Invalid metric'], 400);
            }
            // Yesterday / CVR rule metrics only exist after their migrations have run.
            if ((in_array($metric, self::AMAZON_YESTERDAY_BADGE_METRICS, true)
                    || in_array($metric, self::AMAZON_CVR_RULE_BADGE_METRICS, true))
                && ! \Illuminate\Support\Facades\Schema::hasColumn('amazon_daily_badge_stats', $metric)) {
                return response()->json(['success' => true, 'data' => []]);
            }

            $tz = 'America/Los_Angeles';
            $end = now($tz)->startOfDay();
            $start = $days > 0 ? $end->copy()->subDays(max(0, $days - 1)) : null;

            $query = \App\Models\AmazonDailyBadgeStat::orderBy('snapshot_date', 'asc');
            if ($start) {
                $query->where('snapshot_date', '>=', $start->copy()->subDays(7)->toDateString());
            }

            $byDate = [];
            foreach ($query->get() as $row) {
                if ($row->$metric === null) {
                    continue; // day was saved before this metric existed / value was N/A
                }
                $d = \Carbon\Carbon::parse($row->snapshot_date)->toDateString();
                $byDate[$d] = floatval($row->$metric);
            }

            if ($days <= 0) {
                $chartData = [];
                foreach ($byDate as $d => $val) {
                    $chartData[] = [
                        'date' => \Carbon\Carbon::parse($d)->format('M d'),
                        'full_date' => $d,
                        'value' => $val,
                        'source' => 'snapshot',
                    ];
                }

                return response()->json(['success' => true, 'data' => $chartData]);
            }

            $carry = null;
            foreach ($byDate as $d => $val) {
                if ($d < $start->toDateString()) {
                    $carry = $val;
                }
            }
            $chartData = [];
            $cursor = $start->copy();
            while ($cursor->lte($end)) {
                $key = $cursor->toDateString();
                $had = array_key_exists($key, $byDate);
                if ($had) {
                    $carry = $byDate[$key];
                }
                if ($carry !== null) {
                    $chartData[] = [
                        'date' => $cursor->format('M d'),
                        'full_date' => $key,
                        'value' => $carry,
                        'source' => $had ? 'snapshot' : 'carried',
                    ];
                }
                $cursor->addDay();
            }

            return response()->json(['success' => true, 'data' => $chartData]);
        } catch (\Exception $e) {
            Log::error('getAmazonBadgeChartData error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error fetching chart data'], 500);
        }
    }

    /**
     * Previous-day Amazon badge % metrics for day-over-day trend dots.
     * Uses the latest snapshot strictly before today (America/Los_Angeles).
     */
    public function getAmazonBadgePrevDay(Request $request)
    {
        try {
            $today = now('America/Los_Angeles')->toDateString();
            $row = \App\Models\AmazonDailyBadgeStat::query()
                ->where('snapshot_date', '<', $today)
                ->orderBy('snapshot_date', 'desc')
                ->first();

            if (! $row) {
                return response()->json(['success' => true, 'date' => null, 'metrics' => null]);
            }

            // Yesterday-block metrics: null (not captured) is left out so the dot stays grey instead of comparing to 0.
            $yMetrics = [];
            foreach ([...self::AMAZON_YESTERDAY_BADGE_METRICS, ...self::AMAZON_CVR_RULE_BADGE_METRICS] as $yKey) {
                if (! \Illuminate\Support\Facades\Schema::hasColumn('amazon_daily_badge_stats', $yKey)) {
                    continue;
                }
                // Latest earlier day that actually captured this metric (older rows predate the column).
                $v = \App\Models\AmazonDailyBadgeStat::query()
                    ->where('snapshot_date', '<', $today)
                    ->whereNotNull($yKey)
                    ->orderBy('snapshot_date', 'desc')
                    ->value($yKey);
                if ($v !== null) {
                    $yMetrics[$yKey] = (float) $v;
                }
            }

            return response()->json([
                'success' => true,
                'date' => \Carbon\Carbon::parse($row->snapshot_date)->toDateString(),
                'metrics' => $yMetrics + [
                    'gpft_pct' => (float) $row->gpft_pct,
                    'npft_pct' => (float) $row->npft_pct,
                    'groi_pct' => (float) $row->groi_pct,
                    'nroi_pct' => (float) $row->nroi_pct,
                    'total_sales' => (float) $row->total_sales,
                    'total_pft' => (float) $row->total_pft,
                    'tcos_pct' => (float) $row->tcos_pct,
                    'total_l30_orders' => (float) $row->total_l30_orders,
                    'sold_count' => (float) $row->sold_count,
                    'zero_sold_count' => (float) $row->zero_sold_count,
                    'prc_gt_lmp_count' => (float) $row->prc_gt_lmp_count,
                    'p_sales' => (float) $row->p_sales,
                    'p_qty' => (float) $row->p_qty,
                    'p_groi_pct' => (float) $row->p_groi_pct,
                    'p_npft' => (float) $row->p_npft,
                    'p_nroi_pct' => (float) $row->p_nroi_pct,
                    'p_ads_pct' => (float) $row->p_ads_pct,
                    'p_acos_pct' => (float) ($row->p_acos_pct ?? 0),
                    'p_views' => (float) $row->p_views,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('getAmazonBadgePrevDay error: ' . $e->getMessage());

            return response()->json(['success' => false, 'message' => 'Error fetching previous day'], 500);
        }
    }


    /**
     * Get KW Last SBID date-wise chart data for a campaign (daily last_sbid from amazon_sp_campaign_reports).
     */
    public function getAmazonKwLastSbidChartData(Request $request)
    {
        try {
            $campaignId = $request->input('campaign_id');
            $days = min(90, max(7, intval($request->input('days', 30))));

            if (empty($campaignId)) {
                return response()->json(['success' => false, 'message' => 'campaign_id required'], 400);
            }

            $startDate = date('Y-m-d', strtotime("-{$days} days"));
            $rows = DB::table('amazon_kw_last_sbid_daily')
                ->select('report_date', 'last_sbid', 'campaign_name')
                ->where('campaign_id', $campaignId)
                ->where('report_date', '>=', $startDate)
                ->orderBy('report_date', 'asc')
                ->get();

            $chartData = $rows->map(function ($row) {
                $val = $row->last_sbid;
                if ($val !== null && $val !== '') {
                    $val = floatval($val);
                } else {
                    $val = null;
                }
                $rawDate = $row->report_date instanceof \DateTimeInterface
                    ? $row->report_date->format('Y-m-d')
                    : (string) $row->report_date;
                return [
                    'date' => \Carbon\Carbon::parse($rawDate)->format('M d'),
                    'value' => $val,
                    'raw_date' => $rawDate,
                ];
            })->values()->toArray();

            $campaignName = $rows->isNotEmpty() ? ($rows->first()->campaign_name ?? '') : '';

            // Fallback: if no daily history, show current last_sbid (same source as KW Last SBID column)
            if (empty($chartData)) {
                $yesterday = date('Y-m-d', strtotime('-1 day'));
                $dayBefore = date('Y-m-d', strtotime('-2 days'));
                // Match table: yesterday, day-before, L1, L7 (KW only: exclude PT)
                $current = DB::table('amazon_sp_campaign_reports')
                    ->select('report_date_range', 'last_sbid', 'campaignName')
                    ->where('campaign_id', $campaignId)
                    ->where('ad_type', 'SPONSORED_PRODUCTS')
                    ->where(function ($q) {
                        $q->where('campaignName', 'NOT LIKE', '%PT')
                          ->where('campaignName', 'NOT LIKE', '%PT.');
                    })
                    ->where(function ($q) use ($yesterday, $dayBefore) {
                        $q->where('report_date_range', $yesterday)
                          ->orWhere('report_date_range', $dayBefore)
                          ->orWhereIn('report_date_range', ['L1', 'L7', 'L30']);
                    })
                    ->whereNotNull('last_sbid')
                    ->orderByRaw("CASE WHEN report_date_range = '{$yesterday}' THEN 0 WHEN report_date_range = '{$dayBefore}' THEN 1 WHEN report_date_range = 'L1' THEN 2 WHEN report_date_range = 'L7' THEN 3 ELSE 4 END")
                    ->first();
                $val = $current ? (trim((string)$current->last_sbid) !== '' ? floatval($current->last_sbid) : null) : null;
                if ($current && $val !== null) {
                    $rawDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $current->report_date_range) ? $current->report_date_range : $yesterday;
                    $chartData = [[
                        'date' => \Carbon\Carbon::parse($rawDate)->format('M d'),
                        'value' => $val,
                        'raw_date' => $rawDate,
                    ]];
                    if (empty($campaignName) && !empty($current->campaignName)) {
                        $campaignName = $current->campaignName;
                    }
                }
            }

            // If still empty, use value from table cell (passed as current_value) so chart always shows what table shows
            if (empty($chartData)) {
                $currentValue = $request->input('current_value');
                if ($currentValue !== null && $currentValue !== '' && is_numeric($currentValue)) {
                    $today = date('Y-m-d');
                    $chartData = [[
                        'date' => \Carbon\Carbon::parse($today)->format('M d'),
                        'value' => floatval($currentValue),
                        'raw_date' => $today,
                    ]];
                }
            }

            return response()->json([
                'success' => true,
                'data' => $chartData,
                'campaign_name' => $campaignName,
            ]);
        } catch (\Exception $e) {
            Log::error('getAmazonKwLastSbidChartData error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error fetching KW Last SBID chart data'], 500);
        }
    }

    private function normalizeSkuKeyForShipLookup(?string $sku): string
    {
        if ($sku === null) {
            return '';
        }

        return strtoupper(str_replace(' ', '', str_replace("\xC2\xA0", ' ', trim($sku))));
    }

    private function extractLabelQtyFromValues(array $values): int
    {
        $raw = $values['label_qty'] ?? $values['Label QTY'] ?? $values['Label_QTY'] ?? null;
        if ($raw === null || $raw === '') {
            return 0;
        }

        return is_numeric($raw) ? (int) $raw : 0;
    }

    /**
     * When Label QTY ≥ 2, shipping cost is the sum of package ship costs:
     * - Combo SKUs ("A + B"): sum of each component SKU's own ship
     * - Otherwise: own ship × Label QTY
     *
     * @param  array<string, float>  $shipBySkuKey
     */
    private function resolveMultiPackageShipCost(string $sku, float $ownShip, int $labelQty, array $shipBySkuKey): float
    {
        if ($labelQty < 2) {
            return round($ownShip, 2);
        }

        $components = preg_split('/\s*\+\s*/', trim(str_replace("\xC2\xA0", ' ', $sku))) ?: [];
        $components = array_values(array_filter(array_map(static function ($part) {
            return trim((string) $part);
        }, $components)));

        if (count($components) >= 2) {
            $parts = array_slice($components, 0, $labelQty);
            $sum = 0.0;
            $found = 0;
            foreach ($parts as $comp) {
                $key = $this->normalizeSkuKeyForShipLookup($comp);
                if ($key !== '' && array_key_exists($key, $shipBySkuKey)) {
                    $sum += (float) $shipBySkuKey[$key];
                    $found++;
                }
            }
            if ($found > 0) {
                return round($sum, 2);
            }
        }

        return round($ownShip * $labelQty, 2);
    }

    /**
     * Small lookup of own-ship for a SKU and its "+" components (used when saving SPRICE).
     * Ship lives in product_master.Values JSON — there is no ship column.
     *
     * @return array<string, float>
     */
    private function buildShipBySkuKeyLookupForSku(string $sku, float $ownShip): array
    {
        $map = [];
        $selfKey = $this->normalizeSkuKeyForShipLookup($sku);
        if ($selfKey !== '') {
            $map[$selfKey] = $ownShip;
        }

        $components = preg_split('/\s*\+\s*/', trim(str_replace("\xC2\xA0", ' ', $sku))) ?: [];
        $components = array_values(array_filter(array_map(static function ($part) {
            return trim((string) $part);
        }, $components)));

        if (count($components) < 2) {
            return $map;
        }

        // Only Values (JSON) — selecting a non-existent `ship` column 500s saves for combo SKUs ("A + B")
        $componentRows = ProductMaster::whereIn('sku', $components)->get(['sku', 'Values']);
        foreach ($componentRows as $row) {
            $vals = is_array($row->Values)
                ? $row->Values
                : (is_string($row->Values) ? json_decode($row->Values, true) : []);
            if (! is_array($vals)) {
                $vals = [];
            }
            $compShip = isset($vals['ship']) ? floatval($vals['ship']) : 0.0;
            $key = $this->normalizeSkuKeyForShipLookup($row->sku);
            if ($key !== '') {
                $map[$key] = $compShip;
            }
        }

        return $map;
    }
}
