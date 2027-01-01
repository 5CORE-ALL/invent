<?php

namespace App\Http\Controllers\MarketPlace;

use App\Models\Ebay2Metric;
use App\Models\Ebay3Metric;
use App\Models\EbayMetric;
use App\Models\ShopifySku;
use App\Models\EbayDataView;
use Illuminate\Http\Request;
use App\Models\EbayGeneralReport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\EbaySalesController;
use App\Models\MarketplacePercentage;
use Illuminate\Support\Facades\Cache;
use App\Http\Controllers\ApiController;
use App\Models\LmpCompetitorHistory;
use App\Services\LmpSkuGroupService;
use App\Models\ChannelMaster;
use App\Models\ChannelTabulatorColumnSetting;
use App\Models\EbayPriorityReport;
use App\Models\ProductMaster; 
use App\Models\EbaySkuDailyData;
use App\Support\EbayListingReportHistory;
use App\Support\EbayLtoCvr;
use App\Support\EbayYesterdaySpend;
use App\Models\AmazonDataView;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use App\Models\EbayListingStatus;
use App\Services\Ebay1CouponService;
use App\Services\EbaySpriceExportPercents;
use App\Services\Ebay1PromotionService;
use App\Services\EbayLivePriceFetcher;
use App\Services\EbayCompetitorVariationFamilySync;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Carbon\Carbon;
use Exception;
use App\Models\AmazonChannelSummary;
use App\Models\ChannelMasterSummary;
use App\Http\Controllers\Channels\ChannelMasterController;
use App\Services\ChannelPromoPricingService;
use App\Support\EbayDilCoupon;
use App\Support\EbayGetItemPrice;
use App\Support\Marketplace\ChannelMasterViewsGuard;
use App\Support\Marketplace\EbayListingEnded;

class EbayController extends Controller
{
    /**
     * Badges added with the grouped-block summary (Y Sales, Ads sales, ACOS, L30 spend, Projected, alert counts).
     * They are written to the daily ebay snapshot so every badge gets a history dot + chart.
     */
    private const EBAY_BLOCK_BADGE_METRICS = [
        'y_sales', 'y_sales_percent', 'ads_sales', 'acos_percent', 'l30_spend',
        'p_sales', 'p_qty', 'p_groi_percent', 'p_npft_percent', 'p_nroi_percent', 'p_ads_percent',
        'p_views', 'p_cvr_percent', 'y_views', 'y_cvr_percent', 'clearance_count', 'blue_triangle_count', 'red_triangle_count', 'price_lt80_lmp_count', 'price_eq_lmp_count',
        'sprice_eq_lmp_count', 'ended_listing_count', 'el30_cpn_count',
    ];

    /** Counts only the browser can compute (they need live S PRC / LMP rules). Reported by the page, kept on re-snapshot. */
    private const EBAY_CLIENT_BADGE_METRICS = [
        'p_views', 'p_cvr_percent', 'y_views', 'y_cvr_percent', 'clearance_count', 'blue_triangle_count', 'red_triangle_count', 'price_lt80_lmp_count', 'price_eq_lmp_count',
        'sprice_eq_lmp_count', 'ended_listing_count', 'el30_cpn_count',
    ];

    protected $apiController;

    /** Ads% reused while a Dil batch writes many SKUs. */
    private ?float $ebay1BatchAdsPercent = null;

    public function __construct(ApiController $apiController)
    {
        $this->apiController = $apiController;
    }

    public function ebayView(Request $request)
    {
        $mode = $request->query("mode");
        $demo = $request->query("demo");

        $marketplaceData = MarketplacePercentage::where('marketplace', 'Ebay')->first();

        $percentage = $marketplaceData ? $marketplaceData->percentage : 100;
        $adUpdates = $marketplaceData ? $marketplaceData->ad_updates : 0;


        return view("market-places.ebay", [
            "mode" => $mode,
            "demo" => $demo,
            "ebayPercentage" => $percentage,
            "ebayAdUpdates" => $adUpdates,
        ]);
    }

    public function ebayTabulatorView(Request $request)
    {
        // Sales / Qty / PFT / COGS / GPFT% / GROI% — all derived from the SAME real-orders
        // rows /ebay/daily-sales builds (EbaySalesController::getData), so every summary
        // badge on this page agrees with that page. The per-SKU datasheet is tax-excluded,
        // lags the Orders API, and only reflects filtered rows, so it can't match.
        $agg = $this->fetchEbayL30OrdersAggregate();

        // Ads% badge = TACOS = channel Total Ad Spend (31-day KW+PMT, same source as
        // /ebay/campaign-ads) ÷ the SAME real-orders L30 sales shown in the Sales badge,
        // so the Ads% is consistent with this page's Sales (not the marketplace_daily_metrics
        // sales the /all-marketplace-master value uses).
        $adTotals = app(ChannelMasterController::class)->getEbayMasterAdTotals();
        $ebayAdSpend = (float) $adTotals['spend'];
        $ebayAdSales = (float) $adTotals['sales'];
        $ebayAcosPercent = $ebayAdSales > 0 ? round(($ebayAdSpend / $ebayAdSales) * 100, 1) : 0.0;
        $channelAdsPercent = ((float) ($agg['sales'] ?? 0)) > 0
            ? round(($ebayAdSpend / (float) $agg['sales']) * 100, 1)
            : 0.0;
        $ySpendBadge = EbayYesterdaySpend::channelTotals();

        // NROI% = (GPFT$ − Ad Spend) / COGS × 100 — same shape as Amazon NROI badge
        // (do not cut Ads% from GROI%).
        $ordersL30Nroi = $agg['cogs'] > 0
            ? round((($agg['pft'] - $ebayAdSpend) / $agg['cogs']) * 100, 1)
            : 0.0;

        // Y Sales% = how far yesterday sits below a typical L30 day: ((L30 / 30) − Y Sales) / (L30 / 30) × 100.
        $ySalesTotal = (float) ($ySpendBadge['y_sales'] ?? 0);
        $l30Daily = ((float) ($agg['sales'] ?? 0)) / 30.0;
        $ySalesPercent = $l30Daily > 0 ? round((($l30Daily - $ySalesTotal) / $l30Daily) * 100, 1) : 0.0;

        return view("market-places.ebay_tabulator_view", [
            'ebayTakeHome'        => MarketplacePercentage::takeHomeDecimal('Ebay'),
            'channelAdsPercent'   => $channelAdsPercent,
            'ebayAdSpend'         => round((float) $ebayAdSpend, 2),
            'ordersL30TotalQty'   => $agg['qty'],
            'ordersL30TotalSales' => $agg['sales'],
            'ordersL30Gpft'       => $agg['gpft'],
            'ordersL30Groi'       => $agg['groi'],
            'ordersL30Pft'        => $agg['pft'],
            'ordersL30Cogs'       => $agg['cogs'],
            'ordersL30Nroi'       => $ordersL30Nroi,
            'ySpendTotal'         => $ySpendBadge['y_spend'],
            'ySalesTotal'         => $ySpendBadge['y_sales'],
            'yAdsPercent'         => $ySpendBadge['y_ads_percent'],
            'ySalesPercent'       => $ySalesPercent,
            'ebayAdSales'         => round($ebayAdSales, 2),
            'ebayAcosPercent'     => $ebayAcosPercent,
            'ebayProjected'       => $this->ebayTabulatorProjected($agg, $ebayAdSpend),
            'lastGoodCvrViews'    => (float) (ChannelMasterViewsGuard::lastTrusted('ebay')['views'] ?? 0),
        ]);
    }

    /**
     * Ads% the eBay 1 S PRC cell uses: Total Ad Spend ÷ this page's real-orders L30 sales, 1 decimal.
     */
    public function tabulatorChannelAdsPercent(?float $sales = null): float
    {
        if ($sales === null) {
            $sales = (float) ($this->fetchEbayL30OrdersAggregate()['sales'] ?? 0);
        }
        $spend = (float) app(ChannelMasterController::class)->getEbayMasterAdSpend();

        return $sales > 0 ? round(($spend / $sales) * 100, 1) : 0.0;
    }

    /**
     * Projected (30-day pace from the last 7 days) badges for /ebay-tabulator-view.
     *
     * Same idea as the Projected block on /amazon-tabulator-view: P-Sales = (L7 ÷ 7) × 30, where L7 is
     * the 7 Pacific days ending yesterday (same clock as Y Sales / L7 Sales). Projected PFT and COGS scale
     * the same way, so P-GROI% is L7 PFT ÷ L7 COGS. Ad spend is the current L30 ad spend (not projected),
     * so P Ads% = L30 spend ÷ P-Sales and P NPFT% = L7 GPFT% − P Ads%.
     *
     * @param  array<string, mixed>  $agg  fetchEbayL30OrdersAggregate()
     * @return array{p_sales: float, p_qty: float, p_groi: float, p_npft: float, p_nroi: float, p_ads: float, l7_sales: float}
     */
    private function ebayTabulatorProjected(array $agg, float $adSpend): array
    {
        $l7 = $agg['l7'] ?? [];
        $scale = 30.0 / 7.0;
        $l7Sales = (float) ($l7['sales'] ?? 0);
        $pSales = $l7Sales * $scale;
        $pQty = (float) ($l7['qty'] ?? 0) * $scale;
        $pPft = (float) ($l7['pft'] ?? 0) * $scale;
        $pCogs = (float) ($l7['cogs'] ?? 0) * $scale;
        $lineSales = (float) ($l7['line_sales'] ?? 0);

        $pAds = $pSales > 0 ? ($adSpend / $pSales) * 100.0 : 0.0;
        $pGpft = $lineSales > 0 ? ((float) ($l7['pft'] ?? 0) / $lineSales) * 100.0 : 0.0;

        return [
            'p_sales' => round($pSales, 2),
            'p_qty' => round($pQty, 2),
            'p_groi' => $pCogs > 0 ? round($pPft / $pCogs * 100.0, 1) : 0.0,
            'p_npft' => $pSales > 0 ? round($pGpft - $pAds, 1) : 0.0,
            'p_nroi' => $pCogs > 0 ? round(($pPft - $adSpend) / $pCogs * 100.0, 1) : 0.0,
            'p_ads' => round($pAds, 1),
            'l7_sales' => round($l7Sales, 2),
        ];
    }

    /**
     * L30 Sales / Qty / PFT / COGS / GPFT% / GROI% computed from the exact same rows
     * /ebay/daily-sales renders (EbaySalesController::getData), aggregated the same way
     * that page's summary does. Guarantees the tabulator badges match /ebay/daily-sales:
     *   - Sales  = Σ per-order total (tax incl.), once per order, excl. CANCELED/FULLY_REFUNDED
     *   - Qty    = Σ item quantity (same exclusions)
     *   - GPFT%  = Σ T PFT / Σ (qty × unit price) × 100
     *   - GROI%  = Σ T PFT / Σ COGS × 100
     * 'l7' holds the same sums for the 7 Pacific days ending yesterday (Projected block).
     */
    private function fetchEbayL30OrdersAggregate(): array
    {
        $emptyL7 = ['sales' => 0.0, 'qty' => 0, 'pft' => 0.0, 'cogs' => 0.0, 'line_sales' => 0.0];
        $empty = ['sales' => 0.0, 'qty' => 0, 'pft' => 0.0, 'cogs' => 0.0, 'gpft' => 0.0, 'groi' => 0.0, 'l7' => $emptyL7];
        try {
            if (! Schema::hasTable('ebay_orders') || ! Schema::hasTable('ebay_order_items')) {
                return $empty;
            }

            $orders = \App\Models\EbayOrder::with('items')->where('period', 'l30')->get();
            $skus = [];
            foreach ($orders as $order) {
                foreach ($order->items as $item) {
                    if (! empty($item->sku)) {
                        $skus[] = $item->sku;
                    }
                }
            }
            $skus = array_values(array_unique($skus));
            $productMasters = $skus !== []
                ? ProductMaster::whereIn('sku', $skus)->get()->keyBy('sku')
                : collect();
            [$slabService, $shipSlabRates] = EbaySalesController::shipSlabLookup();

            $qty = 0;
            $pft = 0.0;
            $cogs = 0.0;
            $l30Sales = 0.0;
            $orderSales = 0.0;

            // L7 = the 7 Pacific days ending yesterday (same clock as Y Sales). Feeds the Projected block.
            $tz = 'America/Los_Angeles';
            $l7End = Carbon::now($tz)->subDay()->toDateString();
            $l7Start = Carbon::now($tz)->subDays(7)->toDateString();
            $l7 = $emptyL7;

            foreach ($orders as $order) {
                $raw = is_array($order->raw_data)
                    ? $order->raw_data
                    : json_decode((string) $order->raw_data, true);
                if (is_array($raw)) {
                    $cancelState = $raw['cancelStatus']['cancelState'] ?? '';
                    $paymentStatus = $raw['orderPaymentStatus'] ?? '';
                    if ($cancelState === 'CANCELED' || $paymentStatus === 'FULLY_REFUNDED') {
                        continue;
                    }
                }

                $orderTotal = (float) ($order->total_amount ?? 0);
                if (is_array($raw)) {
                    $base = (float) ($raw['pricingSummary']['total']['value'] ?? 0);
                    $carTax = 0.0;
                    foreach (($raw['lineItems'] ?? []) as $li) {
                        foreach (($li['ebayCollectAndRemitTaxes'] ?? []) as $t) {
                            $carTax += (float) ($t['amount']['value'] ?? 0);
                        }
                    }
                    $computed = $base + $carTax;
                    if ($computed > 0) {
                        $orderTotal = $computed;
                    }
                }
                $orderSales += round($orderTotal, 2);

                $inL7 = false;
                $created = (is_array($raw) ? ($raw['creationDate'] ?? null) : null) ?: $order->order_date;
                if ($created) {
                    try {
                        $day = Carbon::parse($created)->setTimezone($tz)->toDateString();
                        $inL7 = $day >= $l7Start && $day <= $l7End;
                    } catch (\Throwable $e) {
                        $inL7 = false;
                    }
                }
                if ($inL7) {
                    $l7['sales'] += round($orderTotal, 2);
                }

                foreach ($order->items as $item) {
                    $pm = $productMasters[$item->sku] ?? null;
                    $lp = 0.0;
                    $values = [];
                    if ($pm) {
                        $values = is_array($pm->Values)
                            ? $pm->Values
                            : (is_string($pm->Values) ? json_decode($pm->Values, true) : []);
                        $values = is_array($values) ? $values : [];
                        foreach ($values as $k => $v) {
                            if (strtolower((string) $k) === 'lp') {
                                $lp = (float) $v;
                                break;
                            }
                        }
                        if ($lp === 0.0 && isset($pm->lp)) {
                            $lp = (float) $pm->lp;
                        }
                    }

                    $quantity = (float) ($item->quantity ?? 0);
                    $price = (float) ($item->price ?? 0);
                    $weightAct = EbaySalesController::actWeightLb($values);
                    $shipCost = EbaySalesController::cogsShipForSku($slabService, $shipSlabRates, (string) ($item->sku ?? ''), $values, $quantity, (string) ($pm?->parent ?? ''));
                    $lineCogs = $lp * $quantity;
                    $linePft = ($price * 0.85) - $lineCogs - $shipCost;

                    $qty += (int) $quantity;
                    $pft += $linePft;
                    $cogs += $lineCogs;
                    $l30Sales += $price;

                    if ($inL7) {
                        $l7['qty'] += (int) $quantity;
                        $l7['pft'] += $linePft;
                        $l7['cogs'] += $lineCogs;
                        $l7['line_sales'] += $price;
                    }
                }
            }

            return [
                'l7'    => [
                    'sales'      => round($l7['sales'], 2),
                    'qty'        => (int) $l7['qty'],
                    'pft'        => round($l7['pft'], 2),
                    'cogs'       => round($l7['cogs'], 2),
                    'line_sales' => round($l7['line_sales'], 2),
                ],
                'sales' => round($orderSales, 2),
                'qty'   => $qty,
                'pft'   => round($pft, 2),
                'cogs'  => round($cogs, 2),
                'gpft'  => round($l30Sales) != 0.0 ? (float) round(round($pft) / round($l30Sales) * 100) : 0.0,
                'groi'  => round($cogs) != 0.0 ? (float) round(round($pft) / round($cogs) * 100) : 0.0,
            ];
        } catch (\Throwable $e) {
            Log::warning('fetchEbayL30OrdersAggregate failed: ' . $e->getMessage());
            return $empty;
        }
    }

    /**
     * Σ ebay_order_items.quantity for orders with period='l30' — same query path
     * EbaySalesController::getData walks for /ebay/daily-sales.
     */
    private function fetchEbayL30OrderQty(): int
    {
        try {
            $total = 0;
            \App\Models\EbayOrder::with('items')
                ->where('period', 'l30')
                ->get()
                ->each(function ($order) use (&$total) {
                    foreach ($order->items as $item) {
                        $qty = (int) ($item->quantity ?? 0);
                        if ($qty > 0) $total += $qty;
                    }
                });
            return $total;
        } catch (\Throwable $e) {
            Log::warning('fetchEbayL30OrderQty failed: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Per-SKU and per-listing L30 units from ebay_orders (period=l30).
     * Same cancel/refund exclusions as fetchEbayL30OrdersAggregate / Qty badge.
     * Used to overlay the E L30 column so CVR vs CPN Apply sees real sales
     * when ebay_metrics.ebay_l30 is stale or still 0.
     *
     * @return array{sku: array<string,int>, item: array<string,int>}
     */
    private function fetchEbayL30OrderQtyMaps(): array
    {
        $bySku = [];
        $byItem = [];
        $l7BySku = [];
        $l7ByItem = [];
        try {
            if (! Schema::hasTable('ebay_orders') || ! Schema::hasTable('ebay_order_items')) {
                return ['sku' => $bySku, 'item' => $byItem, 'l7_sku' => $l7BySku, 'l7_item' => $l7ByItem];
            }

            // L7 = the 7 Pacific days ending yesterday (same window as the Projected block / Y Sales clock).
            $tz = 'America/Los_Angeles';
            $l7End = Carbon::now($tz)->subDay()->toDateString();
            $l7Start = Carbon::now($tz)->subDays(7)->toDateString();

            $orders = \App\Models\EbayOrder::with('items')->where('period', 'l30')->get();
            foreach ($orders as $order) {
                $raw = is_array($order->raw_data)
                    ? $order->raw_data
                    : json_decode((string) $order->raw_data, true);
                if (is_array($raw)) {
                    $cancelState = $raw['cancelStatus']['cancelState'] ?? '';
                    $paymentStatus = $raw['orderPaymentStatus'] ?? '';
                    if ($cancelState === 'CANCELED' || $paymentStatus === 'FULLY_REFUNDED') {
                        continue;
                    }
                }

                $inL7 = false;
                $created = (is_array($raw) ? ($raw['creationDate'] ?? null) : null) ?: $order->order_date;
                if ($created) {
                    try {
                        $day = Carbon::parse($created)->setTimezone($tz)->toDateString();
                        $inL7 = $day >= $l7Start && $day <= $l7End;
                    } catch (\Throwable $e) {
                        $inL7 = false;
                    }
                }

                foreach ($order->items as $line) {
                    $qty = (int) ($line->quantity ?? 0);
                    if ($qty <= 0) {
                        continue;
                    }
                    $norm = ShopifySku::normalizeSkuForShopifyLookup((string) ($line->sku ?? ''));
                    if ($norm !== '') {
                        $bySku[$norm] = ($bySku[$norm] ?? 0) + $qty;
                        if ($inL7) {
                            $l7BySku[$norm] = ($l7BySku[$norm] ?? 0) + $qty;
                        }
                    }
                    $itemId = trim((string) ($line->item_id ?? ''));
                    if ($itemId !== '' && $itemId !== '0') {
                        $byItem[$itemId] = ($byItem[$itemId] ?? 0) + $qty;
                        if ($inL7) {
                            $l7ByItem[$itemId] = ($l7ByItem[$itemId] ?? 0) + $qty;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('fetchEbayL30OrderQtyMaps failed: ' . $e->getMessage());
        }

        return ['sku' => $bySku, 'item' => $byItem, 'l7_sku' => $l7BySku, 'l7_item' => $l7ByItem];
    }

    /** Cast a request value to float, treating blanks/nulls as "no bound". */
    private function numOrNull($v)
    {
        if ($v === null || $v === '' || !is_numeric($v)) return null;
        return (float) $v;
    }

    /**
     * Previous same 7-day period for L7 Views.
     * Uses the rolling `l7_views` snapshot from ~7 days ago in ebay_sku_daily_data
     * (that snapshot = views in what is now days 8–14). California calendar.
     *
     * @param  array<int, string>  $skus
     * @return array<string, int|null>  normalized SKU => prior L7 (null = no snapshot yet)
     */
    private function previousPeriodL7ViewsBySku(array $skus): array
    {
        $out = [];
        $normalize = static fn ($s) => ShopifySku::normalizeSkuForShopifyLookup((string) $s);
        foreach ($skus as $s) {
            $k = $normalize($s);
            if ($k !== '') {
                $out[$k] = null;
            }
        }
        if ($out === []) {
            return $out;
        }

        $today = Carbon::now('America/Los_Angeles')->startOfDay();
        // Prefer exact day-7 snapshot; allow nearby days if that date is missing.
        $targetDate = $today->copy()->subDays(7)->toDateString();
        $loadStart = $today->copy()->subDays(10)->toDateString();
        $loadEnd = $today->copy()->subDays(5)->toDateString();

        $skuCandidates = array_values(array_unique(array_filter(array_merge(
            array_map('strval', $skus),
            array_keys($out)
        ))));

        /** @var array<string, array<string, int>> $bySku date => l7_views */
        $bySku = [];
        foreach (array_chunk($skuCandidates, 400) as $chunk) {
            $rows = DB::table('ebay_sku_daily_data')
                ->where('record_date', '>=', $loadStart)
                ->where('record_date', '<=', $loadEnd)
                ->whereIn('sku', $chunk)
                ->get(['sku', 'record_date', 'daily_data']);

            foreach ($rows as $r) {
                $canon = $normalize($r->sku);
                if ($canon === '' || ! array_key_exists($canon, $out)) {
                    continue;
                }
                $data = is_string($r->daily_data)
                    ? (json_decode($r->daily_data, true) ?: [])
                    : (array) ($r->daily_data ?? []);
                if (! array_key_exists('l7_views', $data)) {
                    continue; // older snapshots without L7 — ignore
                }
                $d = Carbon::parse($r->record_date)->toDateString();
                $bySku[$canon][$d] = (int) ($data['l7_views'] ?? 0);
            }
        }

        foreach ($bySku as $canon => $dates) {
            // All-zero window usually means l7_views was not collected yet — treat as no snapshot.
            $windowMax = max(array_values($dates));
            if ($windowMax <= 0) {
                continue;
            }

            if (isset($dates[$targetDate])) {
                $out[$canon] = $dates[$targetDate];
                continue;
            }
            // Nearest snapshot to day-7 (prefer earlier dates when tied).
            $bestDate = null;
            $bestDist = PHP_INT_MAX;
            foreach ($dates as $d => $_) {
                $dist = abs(Carbon::parse($d)->diffInDays(Carbon::parse($targetDate)));
                if ($dist < $bestDist || ($dist === $bestDist && ($bestDate === null || $d < $bestDate))) {
                    $bestDist = $dist;
                    $bestDate = $d;
                }
            }
            if ($bestDate !== null) {
                $out[$canon] = $dates[$bestDate];
            }
        }

        return $out;
    }

       public function ebayViewData(Request $request)
    {
        return view("market-places.ebay_pricing_data");
    }

    /**
     * eBay 1 CVR Price Rule (same rule as Amazon): a price change % for SKUs whose CVR 30 is down, within target of, or
     * up vs LT O CVR, plus a Lower cap. When enabled the % is taken off the S PRC the other rules produce (LMP cap and Std Prc
     * maximum done), so S PRC, S GROI/SNROI and Push Prc all show and send the same price (server twin: EbayCvrPriceRule).
     */
    public static function ebayCvrPriceRuleConfig(): array
    {
        return \App\Support\EbayCvrPriceRule::config('ebay1');
    }

    public function ebayCvrPriceRuleGet()
    {
        return response()->json(['success' => true] + self::ebayCvrPriceRuleConfig());
    }

    public function ebayCvrPriceRuleSave(Request $request)
    {
        $payload = \App\Support\EbayCvrPriceRule::save('ebay1', $request->all());
        // The rule changes S PRC itself: re-save S PRC for every SKU right away (the Sprc Dil modal does the same).
        // Saving applies the rule now: the % comes off the live Price even when the saved S PRC already equals it.
        \App\Support\EbayRuleSpriceApply::dispatch('ebay1', true);

        return response()->json(['success' => true] + $payload);
    }

    public function ebayDataJson(Request $request)
    {
        // The full eBay payload (every SKU, decoded and re-encoded) outgrows PHP's default 128M.
        @ini_set('memory_limit', '1024M');

        // Read-only pages (Volume Pricing) pass ?cache=1 and accept data up to 2 minutes old,
        // so a second open does not rebuild the full payload (dozens of queries) again.
        $useShortCache = $request->boolean('cache');
        $shortCacheKey = 'ebay_data_json_short_v1';
        if ($useShortCache) {
            $hit = Cache::get($shortCacheKey);
            if (is_string($hit) && $hit !== '') {
                return response($hit, 200)
                    ->header('Content-Type', 'application/json; charset=UTF-8');
            }
        }

        try {
            $obLevel = ob_get_level();
            ob_start();
            $response = $this->getViewEbayData($request);
            $leaked = '';
            while (ob_get_level() > $obLevel) {
                $leaked .= (string) ob_get_clean();
            }
            if ($leaked !== '') {
                Log::warning('ebayDataJson: discarded leaked output during data build', [
                    'bytes' => strlen($leaked),
                    'snippet' => substr($leaked, 0, 400),
                ]);
            }

            $data = json_decode($response->getContent(), true);
            if (!is_array($data)) {
                Log::error('ebayDataJson: getViewEbayData returned non-JSON or invalid JSON', [
                    'snippet' => substr((string) $response->getContent(), 0, 400),
                ]);
                return response()->json(['error' => 'Invalid data payload from server'], 500);
            }
            $rows = $data['data'] ?? [];
            unset($data, $response);
            if (!is_array($rows)) {
                $rows = [];
            }
            $rows = app(\App\Http\Controllers\ProductMaster\InvDaysController::class)->attachAgeDays($rows);

            array_walk_recursive($rows, static function (&$value) {
                if (is_float($value) && !is_finite($value)) {
                    $value = null;
                }
            });

            // Save snapshot after the JSON is sent so the table is not blocked.
            // Buffer any notices/html so they cannot append after the JSON body.
            dispatch(function () use ($rows) {
                $level = ob_get_level();
                ob_start();
                try {
                    app(self::class)->saveDailySummaryIfNeeded($rows);
                } catch (\Throwable $e) {
                    Log::error('Error saving daily eBay summary: ' . $e->getMessage());
                } finally {
                    while (ob_get_level() > $level) {
                        ob_end_clean();
                    }
                }
            })->afterResponse();

            $json = json_encode(
                $rows,
                JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
            );
            if ($json === false) {
                Log::error('ebayDataJson: json_encode failed', [
                    'error' => json_last_error_msg(),
                ]);
                return response()->json(['error' => 'Failed to encode data'], 500);
            }

            if ($useShortCache) {
                try {
                    Cache::put($shortCacheKey, $json, 120);
                } catch (\Throwable $e) {
                    Log::warning('ebayDataJson: short cache write failed: ' . $e->getMessage());
                }
            }

            return response($json, 200)
                ->header('Content-Type', 'application/json; charset=UTF-8');
        } catch (\Throwable $e) {
            Log::error('Error fetching eBay data for Tabulator: ' . $e->getMessage(), [
                'exception' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            $message = config('app.debug') ? $e->getMessage() : 'Failed to fetch data';
            return response()->json(['error' => $message], 500);
        }
    }

    public function ebayPricingCVR(Request $request)
    {
        $mode = $request->query("mode");
        $demo = $request->query("demo");

        // Get percentage from cache or database
        $percentage = Cache::remember(
            "ebay_marketplace_percentage",
            now()->addDays(30),
            function () {
                $marketplaceData = MarketplacePercentage::where(
                    "marketplace",
                    "Ebay"
                )->first();
                return $marketplaceData ? $marketplaceData->percentage : 100;
            }
        );

        return view("market-places.ebay_pricing_cvr", [
            "mode" => $mode,
            "demo" => $demo,
            "ebayPercentage" => $percentage,
        ]);
    }


    public function ebayPricingIncreaseDecrease(Request $request)
    {
        $mode = $request->query("mode");
        $demo = $request->query("demo");

        // Get percentage from cache or database
        $percentage = Cache::remember(
            "ebay_marketplace_percentage",
            now()->addDays(30),
            function () {
                $marketplaceData = MarketplacePercentage::where(
                    "marketplace",
                    "Ebay"
                )->first();
                return $marketplaceData ? $marketplaceData->percentage : 100;
            }
        );

        $marketplaceData = MarketplacePercentage::where("marketplace", "Ebay")->first();
        $adUpdates = $marketplaceData ? $marketplaceData->ad_updates : 0;

        $listingStatus = EbayListingStatus::select("sku", "value")->get()->keyBy("sku");

        return view("market-places.ebay_pricing_increase_decrease", [
            "mode" => $mode,
            "demo" => $demo,
            "ebayPercentage" => $percentage,
            "listingStatus" => $listingStatus,
            "ebayAdUpdates" => $adUpdates,
        ]);
    }
    
    public function ebayPricingIncrease(Request $request)
    {
        $mode = $request->query("mode");
        $demo = $request->query("demo");

        // Get percentage from cache or database
        $percentage = Cache::remember(
            "ebay_marketplace_percentage",
            now()->addDays(30),
            function () {
                $marketplaceData = MarketplacePercentage::where(
                    "marketplace",
                    "Ebay"
                )->first();
                return $marketplaceData ? $marketplaceData->percentage : 100;
            }
        );

        return view("market-places.ebay_pricing_increase", [
            "mode" => $mode,
            "demo" => $demo,
            "ebayPercentage" => $percentage,
        ]);
    }
    public function updateFbaStatusEbay(Request $request)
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
        DB::table('ebay_data_view')
            ->where('sku', $sku)
            ->update(['fba' => $fbaStatus]);
        $updatedData = DB::table('ebay_data_view')
            ->where('sku', $sku)
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'FBA status updated successfully.',
            'data' => $updatedData
        ]);
    }

    public function getViewEbayData(Request $request)
    {
        // 1. Base ProductMaster fetch
        $productMasters = ProductMaster::query()
            ->whereRaw("UPPER(TRIM(sku)) NOT LIKE 'PARENT%'")
            ->orderBy("parent", "asc")
            ->orderBy("sku", "asc")
            ->get();


        // 2. SKU list
        $skus = $productMasters->pluck("sku")
            ->filter()
            ->unique()
            ->values()
            ->all();

            $nonParentSkus = $skus;

        if (empty($skus)) {
            return response()->json([
                'message' => 'eBay Data Fetched Successfully',
                'data' => [],
                'status' => 200,
            ]);
        }

        // 3. Related Models (NBSP / Unicode space–safe PM ↔ shopify_skus match)
        $shopifyData = ShopifySku::mapByProductSkus($skus);

        // Forecast Analysis NRP (forecast_analysis.nr) — same source as /forecast.analysis NRP column.
        $normalizeSkuFa = static fn ($value) => strtoupper(str_replace("\u{00a0}", ' ', trim((string) $value)));
        $forecastNrpBySku = [];
        $pmKeysForFa = collect($skus)->map(fn ($s) => $normalizeSkuFa($s))->unique()->filter(fn ($s) => $s !== '')->values();
        if ($pmKeysForFa->isNotEmpty()) {
            $faRows = DB::table('forecast_analysis')
                ->whereIn(DB::raw('UPPER(TRIM(sku))'), $pmKeysForFa->all())
                ->get(['sku', 'parent', 'nr', 'stage']);
            foreach ($faRows->groupBy(fn ($r) => $normalizeSkuFa($r->sku)) as $k => $group) {
                $withStage = $group->first(function ($r) {
                    return $r->stage !== null && trim((string) $r->stage) !== '';
                });
                if ($withStage) {
                    $forecastNrpBySku[$k] = $withStage;

                    continue;
                }
                $withNr = $group->first(function ($r) {
                    return $r->nr !== null && trim((string) $r->nr) !== '';
                });
                $forecastNrpBySku[$k] = $withNr ?? $group->first();
            }
        }

        // Key by NBSP / Unicode space–safe normalized SKU: ebay_metrics.sku can contain
        // non-breaking spaces (U+00A0) while product_masters.sku uses normal spaces, which
        // otherwise breaks the lookup (item_id/price missing → row wrongly shows as Missing L).
        $ebayMetrics = EbayMetric::select(EbayListingEnded::withStatusColumn('ebay_metrics', [
                'sku',
                'ebay_l30',
                'ebay_l60',
                'ebay_l7',
                'ebay_price',
                'views',
                'l7_views',
                'item_id',
                'ebay_stock',
            ]))
            ->whereIn('sku', $skus)
            ->get()
            ->keyBy(function ($metric) {
                return ShopifySku::normalizeSkuForShopifyLookup($metric->sku);
            });

        // LT O CVR: rolling-30-day views saved 30 days ago (the prior 30-day window), per SKU.
        $ltoPriorViewsBySku = EbayLtoCvr::priorViewsBySku();

        $orderL30Maps = $this->fetchEbayL30OrderQtyMaps();
        $orderL30BySku = $orderL30Maps['sku'];
        $orderL30ByItem = $orderL30Maps['item'];
        $orderL7BySku = $orderL30Maps['l7_sku'] ?? [];
        $orderL7ByItem = $orderL30Maps['l7_item'] ?? [];

        // Prior-day Price / INV / OV L30 (California) for green/red/gray trend dots.
        // Latest snapshot before today (exact yesterday when collect ran; otherwise last known day).
        $todayPt = Carbon::now('America/Los_Angeles')->toDateString();
        $priceYesterdayBySku = [];
        $priceYesterdayDateBySku = [];
        $spriceYesterdayBySku = [];
        $spriceYesterdayDateBySku = [];
        $invYesterdayBySku = [];
        $l30YesterdayBySku = [];
        $latestPriorRows = collect();
        foreach (array_chunk($skus, 400) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $sub = '(SELECT sku, MAX(record_date) AS max_date FROM ebay_sku_daily_data WHERE record_date < ? AND sku IN ('.$placeholders.') GROUP BY sku) as x';
            $latestPriorRows = $latestPriorRows->concat(
                DB::table('ebay_sku_daily_data as d')
                    ->join(DB::raw($sub), function ($join) {
                        $join->on('d.sku', '=', 'x.sku')->on('d.record_date', '=', 'x.max_date');
                    })
                    ->addBinding(array_merge([$todayPt], array_values($chunk)), 'join')
                    ->whereIn('d.sku', $chunk)
                    ->select('d.sku', 'd.daily_data', 'd.record_date')
                    ->get()
            );
        }
        foreach ($latestPriorRows as $hist) {
            $norm = ShopifySku::normalizeSkuForShopifyLookup((string) ($hist->sku ?? ''));
            if ($norm === '') {
                continue;
            }
            $data = is_array($hist->daily_data ?? null)
                ? $hist->daily_data
                : (json_decode($hist->daily_data ?? '{}', true) ?: []);
            $priceYesterdayBySku[$norm] = round((float) ($data['price'] ?? 0), 2);
            $recDate = $hist->record_date ?? null;
            $priceYesterdayDateBySku[$norm] = $recDate
                ? Carbon::parse($recDate, 'America/Los_Angeles')->toDateString()
                : null;
            if (isset($data['sprice']) && is_numeric($data['sprice']) && (float) $data['sprice'] > 0) {
                $spriceYesterdayBySku[$norm] = round((float) $data['sprice'], 2);
                $spriceYesterdayDateBySku[$norm] = $priceYesterdayDateBySku[$norm];
            }
            if (array_key_exists('ovl30', $data)) {
                $l30YesterdayBySku[$norm] = (int) $data['ovl30'];
            }
            if (array_key_exists('inv', $data)) {
                $invYesterdayBySku[$norm] = (int) $data['inv'];
            }
        }

        // Prefer shopifysku_inventory_history.closing_inventory for INV prior-day
        // (true inventory snapshots; daily_data inv is used only as fallback).
        if (Schema::hasTable('shopifysku_inventory_history')) {
            $invHistRows = collect();
            foreach (array_chunk($skus, 400) as $chunk) {
                $placeholders = implode(',', array_fill(0, count($chunk), '?'));
                $sub = '(SELECT sku, MAX(snapshot_date) AS max_date FROM shopifysku_inventory_history WHERE snapshot_date < ? AND sku IN ('.$placeholders.') GROUP BY sku) as x';
                $invHistRows = $invHistRows->concat(
                    DB::table('shopifysku_inventory_history as h')
                        ->join(DB::raw($sub), function ($join) {
                            $join->on('h.sku', '=', 'x.sku')->on('h.snapshot_date', '=', 'x.max_date');
                        })
                        ->addBinding(array_merge([$todayPt], array_values($chunk)), 'join')
                        ->whereIn('h.sku', $chunk)
                        ->select('h.sku', 'h.closing_inventory')
                        ->get()
                );
            }
            foreach ($invHistRows as $hist) {
                $norm = ShopifySku::normalizeSkuForShopifyLookup((string) ($hist->sku ?? ''));
                if ($norm === '') {
                    continue;
                }
                $invYesterdayBySku[$norm] = (int) ($hist->closing_inventory ?? 0);
            }
        }

        // Prior same period for L7 Views (days 8–14) — for L7 % change column.
        $prevL7ViewsBySku = $this->previousPeriodL7ViewsBySku($skus);

        // Std Prc — amazon_data_view.STANDARD_PRICE (same shared store as /amazon-tabulator-view)
        $amazonStandardPrices = [];
        foreach (AmazonDataView::whereIn('sku', $skus)->get(['sku', 'value']) as $adv) {
            $val = is_array($adv->value)
                ? $adv->value
                : (json_decode((string) ($adv->value ?? ''), true) ?: []);
            $std = $val['STANDARD_PRICE'] ?? null;
            if (is_numeric($std) && (float) $std > 0) {
                $amazonStandardPrices[strtoupper(trim((string) $adv->sku))] = round((float) $std, 2);
            }
        }

        // Temu Price — same figure as the Price column on /new-temuone (temu_metrics.base_price → S PRC that pushes it).
        $normalizeTemuSku = static function ($sku) {
            $sku = strtoupper(trim((string) $sku));
            $sku = preg_replace('/(\d+)\s*(PCS?|PIECES?)$/i', '$1PC', $sku);

            return preg_replace('/\s+/', ' ', $sku);
        };
        $temuPriceBySku = [];
        try {
            if (Schema::hasTable('temu_metrics')) {
                foreach (\App\Models\TemuMetric::query()->get(['sku', 'base_price']) as $temuMetric) {
                    $key = $normalizeTemuSku($temuMetric->sku);
                    $base = (float) ($temuMetric->base_price ?? 0);
                    if ($key === '' || $base <= 0) {
                        continue;
                    }
                    $temuPriceBySku[$key] = \App\Services\TemuShopifySalesService::newTemuonePriceFromBase($base);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('eBay tabulator: Temu price lookup failed: ' . $e->getMessage());
        }

        // PRMT%/CPN%/DSC%/Appr/Push Prc — ebay_data_view.value (Amazon-format PEF_* / PUSH_PRC_* keys)
        $ebay1PromoMap = app(ChannelPromoPricingService::class)->mapForSkus('ebay1', $skus);

        // Same prioritization as /ebay/campaign-ads page: latest COST_PER_SALE row per listing
        // (fallback to overall latest), source is the local `ebay_campaign_ads` table — the page's
        // own data feed — so C Bid / ES Bid / Promote here mirror that page exactly.
        $ebayCampaignAdsByListing = [];
        try {
            $ebayCampaignAdsByListing = DB::table('ebay_campaign_ads as t')
                ->join(DB::raw('(SELECT listing_id,
                                        MAX(CASE WHEN funding_strategy = "COST_PER_SALE" AND UPPER(TRIM(COALESCE(campaign_status, ""))) != "NOT_IN_CAMPAIGN" THEN id END) AS max_cps_id,
                                        MAX(id) AS max_id
                                 FROM ebay_campaign_ads
                                 GROUP BY listing_id) x'),
                    function ($join) {
                        $join->on('t.id', '=', DB::raw('COALESCE(x.max_cps_id, x.max_id)'));
                    })
                ->select('t.listing_id', 't.bid_percentage', 't.suggested_bid', 't.promote_with_ad', 't.funding_strategy', 't.campaign_status')
                ->get()
                ->keyBy('listing_id')
                ->toArray();
        } catch (\Throwable $e) {
            Log::warning('eBay getViewEbayData: ebay_campaign_ads unavailable: ' . $e->getMessage());
        }
        $ebayReportByListing = EbayListingReportHistory::latestByListing();
        // Latest NR/REQ + links from Listing eBay page (source of truth).
        // Key by a normalized SKU (UPPER + trim) so saved rows — which saveSpriceToDatabase
        // stores uppercased/trimmed — are still matched on read regardless of the SKU's
        // original case/spacing (otherwise manual SPRICE would appear "not saved" on refresh).
        // Use UPPER(TRIM(sku)) IN (…) so casing drift from auto-push / saves cannot hide SPRICE.
        $nrValues = collect();
        if (! empty($skus)) {
            $upperSkus = array_values(array_unique(array_map(
                static fn ($s) => strtoupper(trim((string) $s)),
                $skus
            )));
            $placeholders = implode(',', array_fill(0, count($upperSkus), '?'));
            $nrValues = EbayDataView::query()
                ->whereRaw('UPPER(TRIM(sku)) IN ('.$placeholders.')', $upperSkus)
                ->get()
                ->keyBy(fn ($r) => strtoupper(trim((string) $r->sku)))
                ->map(fn ($r) => $r->value);
        }
        
        // Legacy listing status data for nr_req field (used as fallback)
        // Key listing status by lowercase SKU for case-insensitive lookup (UI sends upper/lower mixed)
        $listingStatusData = EbayListingStatus::whereIn("sku", $skus)
            ->get()
            ->mapWithKeys(function ($item) {
                return [strtolower($item->sku) => $item];
            });

        $ebayCampaignReportsByRange = EbayPriorityReport::whereIn('report_range', ['L30', 'L7', 'L1'])
            ->whereIn('campaignStatus', ['RUNNING', 'PAUSED'])
            ->orderByRaw("CASE WHEN campaignStatus = 'RUNNING' THEN 0 ELSE 1 END")
            ->get();
        $ebayCampaignReportsL30 = [];
        $ebayCampaignReportsL7 = [];
        $ebayCampaignReportsL1 = [];
        foreach ($ebayCampaignReportsByRange as $report) {
            $key = strtoupper(trim((string) $report->campaign_name));
            if ($key === '') {
                continue;
            }
            $range = (string) $report->report_range;
            if ($range === 'L30' && ! isset($ebayCampaignReportsL30[$key])) {
                $ebayCampaignReportsL30[$key] = $report;
            } elseif ($range === 'L7' && ! isset($ebayCampaignReportsL7[$key])) {
                $ebayCampaignReportsL7[$key] = $report;
            } elseif ($range === 'L1' && ! isset($ebayCampaignReportsL1[$key])) {
                $ebayCampaignReportsL1[$key] = $report;
            }
        }

        // Fetch last_sbid from day-before-yesterday records (for KW Ads LBID column)
        $dayBeforeYesterday = date('Y-m-d', strtotime('-2 days'));
        $yesterday = date('Y-m-d', strtotime('-1 day'));

        // Only the columns used below (not select *), and ONE query for sbid_m + apprSbid (they were two identical queries).
        $lastSbidReports = EbayPriorityReport::where('report_range', $dayBeforeYesterday)
            ->where('campaignStatus', 'RUNNING')
            ->where('campaign_name', 'NOT LIKE', 'Campaign %')
            ->where('campaign_name', 'NOT LIKE', 'General - %')
            ->where('campaign_name', 'NOT LIKE', 'Default%')
            ->get(['campaign_id', 'last_sbid']);

        $lastSbidMap = [];
        foreach ($lastSbidReports as $report) {
            if (!empty($report->campaign_id) && !empty($report->last_sbid)) {
                $lastSbidMap[$report->campaign_id] = $report->last_sbid;
            }
        }

        // Fetch sbid_m and apprSbid from yesterday's records first, then L1 as fallback
        $sbidReportsByCampaign = EbayPriorityReport::where(function($q) use ($yesterday) {
                $q->where('report_range', $yesterday)
                  ->orWhere('report_range', 'L1');
            })
            ->where('campaignStatus', 'RUNNING')
            ->where('campaign_name', 'NOT LIKE', 'Campaign %')
            ->where('campaign_name', 'NOT LIKE', 'General - %')
            ->where('campaign_name', 'NOT LIKE', 'Default%')
            ->get(['campaign_id', 'report_range', 'sbid_m', 'apprSbid'])
            ->sortBy(function($report) use ($yesterday) {
                return $report->report_range === $yesterday ? 0 : 1;
            })
            ->groupBy('campaign_id');

        $sbidMMap = [];
        $apprSbidMap = [];
        foreach ($sbidReportsByCampaign as $campaignId => $reports) {
            $report = $reports->first();
            if (!empty($report->campaign_id) && !empty($report->sbid_m)) {
                $sbidMMap[$report->campaign_id] = $report->sbid_m;
            }
            if (!empty($report->campaign_id) && !empty($report->apprSbid)) {
                $apprSbidMap[$report->campaign_id] = $report->apprSbid;
            }
        }

        $itemIds = $ebayMetrics->pluck('item_id')->filter()->unique()->values()->all();
        $ebayGeneralReportsL30 = $itemIds !== []
            ? EbayGeneralReport::where('report_range', 'L30')->whereIn('listing_id', $itemIds)->get()
            : collect();
        $ebayGeneralReportsL7 = $itemIds !== []
            ? EbayGeneralReport::where('report_range', 'L7')->whereIn('listing_id', $itemIds)->get()
            : collect();
        $ebayGeneralReportsL30ByListing = $ebayGeneralReportsL30->keyBy(function ($r) {
            return trim((string) $r->listing_id);
        });
        $ebayGeneralReportsL7ByListing = $ebayGeneralReportsL7->keyBy(function ($r) {
            return trim((string) $r->listing_id);
        });

        // Build item_id → SKU map from ebayMetrics (matching PMP Ads controller logic)
        $itemIdToSkuMap = [];
        foreach ($ebayMetrics as $metric) {
            if (!empty($metric->item_id)) {
                $itemIdToSkuMap[$metric->item_id] = strtoupper($metric->sku);
            }
        }

        // Aggregate PMT metrics by SKU from ALL general reports (matching PMP Ads adMetricsBySku)
        $pmtAdMetricsBySku = [];
        foreach ($ebayGeneralReportsL30 as $report) {
            $reportSku = $itemIdToSkuMap[$report->listing_id] ?? null;
            if (!$reportSku) continue;
            $pmtAdMetricsBySku[$reportSku]['Clk'] = ($pmtAdMetricsBySku[$reportSku]['Clk'] ?? 0) + (int) $report->clicks;
            $pmtAdMetricsBySku[$reportSku]['Imp'] = ($pmtAdMetricsBySku[$reportSku]['Imp'] ?? 0) + (int) $report->impressions;
            $pmtAdMetricsBySku[$reportSku]['Sls'] = ($pmtAdMetricsBySku[$reportSku]['Sls'] ?? 0) + (int) $report->sales;
            $pmtAdMetricsBySku[$reportSku]['GENERAL_SPENT'] = ($pmtAdMetricsBySku[$reportSku]['GENERAL_SPENT'] ?? 0) + (float) str_replace('USD ', '', $report->ad_fees ?? 0);
            $pmtAdMetricsBySku[$reportSku]['SALE_AMOUNT'] = ($pmtAdMetricsBySku[$reportSku]['SALE_AMOUNT'] ?? 0) + (float) str_replace('USD ', '', $report->sale_amount ?? 0);
        }

        // Aggregate PMT L7 metrics by SKU
        $pmtAdMetricsBySkuL7 = [];
        foreach ($ebayGeneralReportsL7 as $report) {
            $reportSku = $itemIdToSkuMap[$report->listing_id] ?? null;
            if (!$reportSku) continue;
            $pmtAdMetricsBySkuL7[$reportSku]['Clk'] = ($pmtAdMetricsBySkuL7[$reportSku]['Clk'] ?? 0) + (int) $report->clicks;
            $pmtAdMetricsBySkuL7[$reportSku]['GENERAL_SPENT'] = ($pmtAdMetricsBySkuL7[$reportSku]['GENERAL_SPENT'] ?? 0) + (float) str_replace('USD ', '', $report->ad_fees ?? 0);
        }

        // Extra clicks data by listing_id (matching PMP Ads extraClicksData)
        $extraClicksData = $ebayGeneralReportsL30->pluck('clicks', 'listing_id')->toArray();

        // Fetch LMP data from ebay_sku_competitors table (disconnected from repricer)
        $lmpLowestLookup = collect();
        $lmpDetailsLookup = collect();
        try {
            // Fetch all competitors and group by normalized SKU (handle line breaks, spaces, case)
            $lmpRecords = \App\Models\EbaySkuCompetitor::where('marketplace', 'ebay')
                ->where('total_price', '>', 0)
                ->orderBy('total_price', 'asc')
                ->get()
                ->groupBy(function ($item) {
                    return strtoupper(preg_replace('/\s+/', ' ', trim($item->sku)));
                });

            $lmpDetailsLookup = $lmpRecords;
            // L1 = lowest non-ignored (EbaySkuCompetitor::buildGroupedLookup)
            $lmpLowestLookup = $lmpRecords->map(function ($items) {
                $active = \App\Models\EbaySkuCompetitor::withoutIgnored($items);

                return $active->isNotEmpty() ? $active->sortBy('total_price')->first() : null;
            });
        } catch (\Exception $e) {
            Log::warning('Could not fetch LMP data from ebay_sku_competitors: ' . $e->getMessage());
        }

        // Sku Link LMP — build the linked-SKU groups (shared lmp_sku_links table) so a
        // row's LMP merges competitors across every SKU linked to it (same as Amazon).
        $lmpGroupService = new \App\Services\LmpSkuGroupService();
        try {
            $lmpGroupService->prepareForSkus(
                $productMasters->pluck('sku')->filter()->map(fn($s) => (string) $s)->all()
            );
        } catch (\Throwable $e) {
            Log::warning('LmpSkuGroupService prepare failed (eBay): ' . $e->getMessage());
        }

        // 5. Marketplace percentage
        $marketplaceData = MarketplacePercentage::where('marketplace', 'Ebay')->first();

        $percentage = MarketplacePercentage::takeHomeDecimal('Ebay');
        $adUpdates  = $marketplaceData ? $marketplaceData->ad_updates : 0; 

        // Yesterday ad spend (L1) + the day before, for the Y Spend history dot.
        $ySpendMaps = EbayYesterdaySpend::maps();

        // 6. Build Result
        $result = [];
        $weightSlabs = app(\App\Services\ShippingSlabRateService::class);
        $excelCategoryBySku = app(\App\Services\ExcelCategoryLookupService::class)->map();

        // "Category 2": the eBay category of each SKU from Category Masters (/category-masters).
        $categoryMasterEbayBySku = [];
        try {
            if (Schema::hasTable('category_masters') && Schema::hasColumn('category_masters', 'category_ebay')) {
                foreach (DB::table('category_masters')->select(['sku', 'category_ebay'])->get() as $cmRow) {
                    $cmCategory = trim((string) ($cmRow->category_ebay ?? ''));
                    if ($cmCategory !== '') {
                        // The stored value is the full path ("Vehicle Electronics > Car Audio > Car Speakers ..."): keep the last level only.
                        $cmParts = preg_split('/\s*>\s*/u', $cmCategory) ?: [$cmCategory];
                        $cmCategory = trim((string) end($cmParts)) ?: $cmCategory;
                        $categoryMasterEbayBySku[strtoupper(trim(str_replace("\u{00a0}", ' ', (string) $cmRow->sku)))] = $cmCategory;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('eBay data: Category Masters lookup failed: ' . $e->getMessage());
        }

        // Fallback for SKUs with no Category Masters entry: the most common category among the SKUs of the same parent.
        $categoryByParent = [];
        foreach ($productMasters as $pmCat) {
            $pmParent = trim((string) ($pmCat->parent ?? ''));
            $pmCategory = $categoryMasterEbayBySku[strtoupper(trim(str_replace("\u{00a0}", ' ', (string) $pmCat->sku)))] ?? '';
            if ($pmParent !== '' && $pmCategory !== '') {
                $categoryByParent[$pmParent][$pmCategory] = ($categoryByParent[$pmParent][$pmCategory] ?? 0) + 1;
            }
        }
        foreach ($categoryByParent as $pmParent => $counts) {
            arsort($counts);
            $categoryByParent[$pmParent] = (string) array_key_first($counts);
        }

        foreach ($productMasters as $pm) {
            $sku = strtoupper($pm->sku);
            $parent = $pm->parent;

            $shopify = $shopifyData->get($pm->sku);
            $ebayMetric = $ebayMetrics[ShopifySku::normalizeSkuForShopifyLookup($pm->sku)] ?? null;
            $listingStatus = $listingStatusData[strtolower($pm->sku)] ?? null;

            $row = [];
            $row["Parent"] = $parent;
            $row["(Child) sku"] = $pm->sku;
            $row['fba'] = $pm->fba;

            // Shopify
            $row["INV"] = $shopify->inv ?? 0;
            $row["L30"] = $shopify->quantity ?? 0;
            $pmNormInv = ShopifySku::normalizeSkuForShopifyLookup((string) $pm->sku);
            $row['inv_yesterday'] = $invYesterdayBySku[$pmNormInv] ?? null;
            $row['l30_yesterday'] = $l30YesterdayBySku[$pmNormInv] ?? null;
            
            // ==== Rating from EbayDataView ====
            $row['rating'] = null;
            if (isset($nrValues[strtoupper(trim((string) $pm->sku))])) {
                $raw = $nrValues[strtoupper(trim((string) $pm->sku))];
                if (!is_array($raw)) {
                    $raw = json_decode($raw, true) ?? [];
                }
                if (is_array($raw) && isset($raw['rating'])) {
                    $row['rating'] = floatval($raw['rating']);
                }
            }
            
            // ==== NRL/REQ + Links ====
            // Default values
            $row['nr_req'] = 'REQ';
            $row['B Link'] = '';
            $row['S Link'] = '';

            // 1) Prefer data from EbayDataView (Listing eBay page) via NRL field
            if (isset($nrValues[strtoupper(trim((string) $pm->sku))])) {
                $raw = $nrValues[strtoupper(trim((string) $pm->sku))];

                if (!is_array($raw)) {
                    $raw = json_decode($raw, true) ?? [];
                }

                if (is_array($raw)) {
                    // NRL mapping: 'NRL' => NRL, 'REQ' => REQ
                    $nrlValue = $raw['NRL'] ?? null;
                    if ($nrlValue === 'NRL') {
                        $row['nr_req'] = 'NRL';
                    } elseif ($nrlValue === 'REQ') {
                        $row['nr_req'] = 'REQ';
                    }

                    // Buyer / Seller links from Listing eBay if present
                    if (!empty($raw['buyer_link'])) {
                        $row['B Link'] = $raw['buyer_link'];
                    }
                    if (!empty($raw['seller_link'])) {
                        $row['S Link'] = $raw['seller_link'];
                    }
                }
            }

            // 2) Fallback: Only use EbayListingStatus for buyer/seller links (not for nr_req)
            // nr_req should ONLY come from EbayDataView to match listingEbay page
            if ($listingStatus) {
                $statusValue = is_array($listingStatus->value)
                    ? $listingStatus->value
                    : (json_decode($listingStatus->value, true) ?? []);

                // Only use links from EbayListingStatus if not already set from EbayDataView
                if (empty($row['B Link']) && !empty($statusValue['buyer_link'])) {
                    $row['B Link'] = $statusValue['buyer_link'];
                }
                if (empty($row['S Link']) && !empty($statusValue['seller_link'])) {
                    $row['S Link'] = $statusValue['seller_link'];
                }
            }

            // eBay Metrics. E L30 prefers live ebay_orders (same source as the Qty badge)
            // so CVR vs CPN / Dil vs PRMT Apply can see sales when ebay_metrics.ebay_l30 is 0.
            $pmNorm = ShopifySku::normalizeSkuForShopifyLookup((string) $pm->sku);
            $itemId = trim((string) ($ebayMetric?->item_id ?? ''));
            $orderSkuL30 = (float) ($orderL30BySku[$pmNorm] ?? 0);
            $orderItemL30 = ($itemId !== '' && $itemId !== '0')
                ? (float) ($orderL30ByItem[$itemId] ?? 0)
                : 0.0;
            $metricL30 = (float) ($ebayMetric?->ebay_l30 ?? 0);
            // S Bid uses these metric totals, same as /ebay/campaign-ads. The eBay L30
            // column below can still prefer live orders.
            $row['metric_ebay_l30'] = $metricL30;
            $row['metric_ebay_l60'] = (float) ($ebayMetric?->ebay_l60 ?? 0);
            $row["eBay L30"] = $orderSkuL30 > 0
                ? $orderSkuL30
                : ($orderItemL30 > 0 ? $orderItemL30 : $metricL30);
            $row["eBay L60"] = $ebayMetric?->ebay_l60 ?? 0;
            $row["eBay L45"] = round((($row["eBay L30"] ?? 0) + ($row["eBay L60"] ?? 0)) / 2, 2);
            // E L7 prefers live ebay_orders (7 Pacific days ending yesterday), same source as E L30.
            $orderSkuL7 = (float) ($orderL7BySku[$pmNorm] ?? 0);
            $orderItemL7 = ($itemId !== '' && $itemId !== '0')
                ? (float) ($orderL7ByItem[$itemId] ?? 0)
                : 0.0;
            $row["eBay L7"] = $orderSkuL7 > 0
                ? $orderSkuL7
                : ($orderItemL7 > 0 ? $orderItemL7 : (float) ($ebayMetric?->ebay_l7 ?? 0));
            $row["eBay Price"] = $ebayMetric?->ebay_price ?? 0;
            $row = array_merge($row, EbayListingEnded::fields($ebayMetric));
            $row['price_yesterday'] = $priceYesterdayBySku[$pmNorm] ?? null;
            $row['price_yesterday_date'] = $priceYesterdayDateBySku[$pmNorm] ?? null;
            $ySpend = EbayYesterdaySpend::forSku($pmNorm, $itemId, $ySpendMaps);
            $row['y_spend'] = $ySpend['y_spend'];
            $row['y_spend_prev'] = $ySpend['y_spend_prev'];
            $row['y_spend_prev_date'] = $ySpend['y_spend_prev_date'];
            $row['sprice_yesterday'] = $spriceYesterdayBySku[$pmNorm] ?? null;
            $row['sprice_yesterday_date'] = $spriceYesterdayDateBySku[$pmNorm] ?? null;
            // inv_yesterday / l30_yesterday already set above with INV / L30
            $row['eBay Stock'] = $ebayMetric?->ebay_stock ?? 0;
            $row['price_lmpa'] = $ebayMetric?->price_lmpa ?? null;
            $row['eBay_item_id'] = $ebayMetric?->item_id ?? null;
            $rpt = $ebayReportByListing[(string) ($ebayMetric?->item_id ?? '')] ?? null;
            $row['rpt_clicks'] = $rpt['clicks'] ?? null;
            $row['rpt_clicks_prev'] = $rpt['clicks_prev'] ?? null;
            $row['rpt_clicks_prev_date'] = $rpt['clicks_prev_date'] ?? null;
            $row['rpt_spend'] = $rpt['spend'] ?? null;
            $row['rpt_spend_prev'] = $rpt['spend_prev'] ?? null;
            $row['rpt_spend_prev_date'] = $rpt['spend_prev_date'] ?? null;
            $row['rpt_sales'] = $rpt['sales'] ?? null;
            $row['rpt_sales_prev'] = $rpt['sales_prev'] ?? null;
            $row['rpt_sales_prev_date'] = $rpt['sales_prev_date'] ?? null;
            $row['rpt_range'] = $rpt['range'] ?? null;
            $row['views'] = $ebayMetric?->views ?? 0;

            if ($ebayMetric && isset($ebayCampaignAdsByListing[$ebayMetric->item_id])) {
                $row['bid_percentage'] = $ebayCampaignAdsByListing[$ebayMetric->item_id]->bid_percentage ?? null;
                $row['suggested_bid'] = $ebayCampaignAdsByListing[$ebayMetric->item_id]->suggested_bid ?? null;
            } else {
                $row['bid_percentage'] = null;
                $row['suggested_bid'] = null;
            }

            // C BID / ES BID / PROMOTE — same source as /ebay/campaign-ads page (ebay_campaign_ads table).
            // Matched by listing_id (= ebay_metrics.item_id, i.e. SKU-wise via the metric row).
            // Rows whose SKU has no campaign-ads record stay visible with nulls — formatter renders '—'.
            $caRow = ($ebayMetric && isset($ebayCampaignAdsByListing[$ebayMetric->item_id]))
                ? $ebayCampaignAdsByListing[$ebayMetric->item_id]
                : null;
            $row['ca_bid_percentage'] = $caRow->bid_percentage ?? null;
            $row['ca_suggested_bid']  = $caRow->suggested_bid  ?? null;
            $row['ca_promote_with_ad'] = $caRow->promote_with_ad ?? null;
            $row['ca_funding_strategy'] = $caRow->funding_strategy ?? null;
            $row['ca_campaign_status'] = $caRow->campaign_status ?? null;

            // LMP data — merged across the Sku Link LMP group so linked SKUs share LMP.
            // Group members come from lmp_sku_links; competitor rows are matched with the
            // SAME normalization used to group them (uppercase + trim + collapse whitespace),
            // which also fixes SKUs like `WF 8"-890 4PC` that have irregular spacing.
            $linkedGroup = $lmpGroupService->groupContaining((string) $pm->sku);
            if (empty($linkedGroup)) {
                $linkedGroup = [(string) $pm->sku];
            }
            $seenLinked = [];
            $linkedLmpSkus = [];
            foreach ($linkedGroup as $member) {
                $display = trim((string) $member);
                $normMember = strtoupper($display);
                if ($normMember === '' || isset($seenLinked[$normMember])) {
                    continue;
                }
                $seenLinked[$normMember] = true;
                $linkedLmpSkus[] = $display;
            }
            $row['linked_lmp_skus'] = $linkedLmpSkus;

            // Std Prc — shared amazon_data_view.STANDARD_PRICE; inherit from Sku Link LMP siblings
            $stdPrc = $amazonStandardPrices[strtoupper(trim((string) $pm->sku))] ?? null;
            if ($stdPrc === null) {
                foreach ($linkedLmpSkus as $linkedSku) {
                    $linkedKey = strtoupper(trim((string) $linkedSku));
                    if ($linkedKey !== '' && isset($amazonStandardPrices[$linkedKey])) {
                        $stdPrc = $amazonStandardPrices[$linkedKey];
                        break;
                    }
                }
            }
            $row['STANDARD_PRICE'] = $stdPrc;

            $row['temu_price'] = $temuPriceBySku[$normalizeTemuSku($pm->sku)] ?? null;

            // Site-specific promo columns from ebay_data_view (PEF_PRMT_PCT / PEF_CPN_PCT / PUSH_PRC_*)
            $row = app(ChannelPromoPricingService::class)->applyToRow($row, $ebay1PromoMap, (string) $pm->sku);

            // Same merge / ignore / landed dedupe as the LMP modal (do not unique()
            // the cheapest sibling copy — that kept stale FREE $49.99 as L1).
            \App\Models\EbaySkuCompetitor::applyLinkedGroupToRow(
                $row,
                (string) $pm->sku,
                $lmpDetailsLookup,
                $linkedLmpSkus
            );

            $row["E Dil%"] = ($row["eBay L30"] && $row["INV"] > 0)
                ? round(($row["eBay L30"] / $row["INV"]), 2)
                : 0;

            $matchedCampaignL30 = $ebayCampaignReportsL30[strtoupper(trim((string) $sku))] ?? null;

            $listingKey = ($ebayMetric && ! empty($ebayMetric->item_id))
                ? trim((string) $ebayMetric->item_id)
                : '';
            $matchedGeneralL30 = $listingKey !== '' ? ($ebayGeneralReportsL30ByListing[$listingKey] ?? null) : null;
            $matchedGeneralL7 = $listingKey !== '' ? ($ebayGeneralReportsL7ByListing[$listingKey] ?? null) : null;

            // Keyword campaign
            $kw_spend_l30 = (float) str_replace('USD ', '', $matchedCampaignL30->cpc_ad_fees_payout_currency ?? 0);
            $kw_sales_l30 = (float) str_replace('USD ', '', $matchedCampaignL30->cpc_sale_amount_payout_currency ?? 0);
            $kw_sold_l30  = (int) ($matchedCampaignL30->cpc_attributed_sales ?? 0);

            // General ads (PMT) - use aggregated data matching PMP Ads controller
            $skuUpper = strtoupper($sku);
            $pmtMetrics = $pmtAdMetricsBySku[$skuUpper] ?? [];
            $pmt_spend_l30 = $pmtMetrics['GENERAL_SPENT'] ?? (float) str_replace('USD ', '', $matchedGeneralL30->ad_fees ?? 0);
            $pmt_sales_l30 = $pmtMetrics['SALE_AMOUNT'] ?? (float) str_replace('USD ', '', $matchedGeneralL30->sale_amount ?? 0);
            $pmt_sold_l30  = $pmtMetrics['Sls'] ?? (int) ($matchedGeneralL30->sales ?? 0);
            $pmt_impressions_l30 = $pmtMetrics['Imp'] ?? (int) ($matchedGeneralL30->impressions ?? 0);

            // PMT Clicks L30: aggregated SKU clicks + extra clicks from primary listing (matching PMP formula)
            $pmt_clicks_l30 = $pmtMetrics['Clk'] ?? 0;
            if ($ebayMetric && isset($extraClicksData[$ebayMetric->item_id])) {
                $pmt_clicks_l30 += (int) $extraClicksData[$ebayMetric->item_id];
            }

            // PMT L7 data - use aggregated data matching PMP Ads controller
            $pmtMetricsL7 = $pmtAdMetricsBySkuL7[$skuUpper] ?? [];
            $pmt_clicks_l7 = $pmtMetricsL7['Clk'] ?? (int) ($matchedGeneralL7->clicks ?? 0);
            $pmt_spend_l7 = $pmtMetricsL7['GENERAL_SPENT'] ?? (float) str_replace('USD ', '', $matchedGeneralL7->ad_fees ?? 0);

            // Final AD totals
            $AD_Spend_L30 = $kw_spend_l30 + $pmt_spend_l30;
            $AD_Sales_L30 = $kw_sales_l30 + $pmt_sales_l30;
            $AD_Units_L30 = $kw_sold_l30 + $pmt_sold_l30;

            $row["AD_Spend_L30"] = round($AD_Spend_L30, 2);
            $row["kw_spend_L30"] = round($kw_spend_l30, 2);
            $row["pmt_spend_L30"] = round($pmt_spend_l30, 2);
            $row["AD_Sales_L30"] = round($AD_Sales_L30, 2);
            $row["AD_Units_L30"] = $AD_Units_L30;

            // === PMT Ads section data ===
            $row['pmt_clicks_l30'] = $pmt_clicks_l30;
            $row['pmt_clicks_l7'] = $pmt_clicks_l7;
            $row['pmt_impressions_l30'] = $pmt_impressions_l30;
            $row['pmt_sold_l30'] = $pmt_sold_l30;
            $row['pmt_sales_l30'] = round($pmt_sales_l30, 2);
            $row['pmt_spend_l7'] = round($pmt_spend_l7, 2);

            // === KW Ads section data ===
            $row['l7_views'] = $ebayMetric->l7_views ?? 0;
            // L7 % vs previous same period (days 8–14) — snapshot of l7_views from ~7 days ago.
            $skuNormKey = ShopifySku::normalizeSkuForShopifyLookup($pm->sku);
            $l7Cur = (int) ($row['l7_views'] ?? 0);
            $l7Prev = $prevL7ViewsBySku[$skuNormKey] ?? null;
            $row['l7_views_prev'] = $l7Prev; // null = no prior snapshot yet
            $row['l7_views_chg_pct'] = ($l7Prev !== null && (int) $l7Prev > 0)
                ? round((($l7Cur - (int) $l7Prev) / (int) $l7Prev) * 100, 1)
                : null;

            // Match L7 and L1 campaign reports
            $matchedCampaignL7 = $ebayCampaignReportsL7[strtoupper(trim((string) $sku))] ?? null;
            $matchedCampaignL1 = $ebayCampaignReportsL1[strtoupper(trim((string) $sku))] ?? null;

            // KW Campaign budget
            $row['kw_campaignBudgetAmount'] = (float) ($matchedCampaignL30->campaignBudgetAmount ?? 0);
            $row['kw_campaignStatus'] = $matchedCampaignL30->campaignStatus ?? '';
            $row['kw_campaign_id'] = $matchedCampaignL30->campaign_id ?? '';

            // KW L30 clicks and ad_sold
            $kw_clicks_l30 = (int) ($matchedCampaignL30->cpc_clicks ?? 0);
            $row['kw_clicks'] = $kw_clicks_l30;
            $row['kw_ad_sold'] = $kw_sold_l30;

            // KW ACOS
            $row['kw_acos'] = $kw_sales_l30 > 0
                ? round(($kw_spend_l30 / $kw_sales_l30) * 100, 2)
                : ($kw_spend_l30 > 0 ? 100 : 0);

            // KW CVR (ad_sold / clicks * 100)
            $row['kw_cvr'] = $kw_clicks_l30 > 0
                ? round(($kw_sold_l30 / $kw_clicks_l30) * 100, 2)
                : 0;

            // KW L7 spend and CPC
            $kw_l7_spend = $matchedCampaignL7
                ? (float) str_replace(['USD ', ','], '', $matchedCampaignL7->cpc_ad_fees_payout_currency ?? '0')
                : 0;
            $kw_l7_cpc = $matchedCampaignL7
                ? (float) str_replace(['USD ', ','], '', $matchedCampaignL7->cost_per_click ?? '0')
                : 0;
            $row['kw_l7_spend'] = round($kw_l7_spend, 2);
            $row['kw_l7_cpc'] = round($kw_l7_cpc, 2);

            // KW L1 spend and CPC
            $kw_l1_spend = $matchedCampaignL1
                ? (float) str_replace(['USD ', ','], '', $matchedCampaignL1->cpc_ad_fees_payout_currency ?? '0')
                : 0;
            $kw_l1_cpc = $matchedCampaignL1
                ? (float) str_replace(['USD ', ','], '', $matchedCampaignL1->cost_per_click ?? '0')
                : 0;
            $row['kw_l1_spend'] = round($kw_l1_spend, 2);
            $row['kw_l1_cpc'] = round($kw_l1_cpc, 2);

            // KW last_sbid, sbid_m, apprSbid
            $kwCampaignId = $row['kw_campaign_id'];
            $row['kw_last_sbid'] = isset($lastSbidMap[$kwCampaignId]) ? $lastSbidMap[$kwCampaignId] : '';
            $row['kw_sbid_m'] = isset($sbidMMap[$kwCampaignId]) ? $sbidMMap[$kwCampaignId] : '';
            $row['kw_apprSbid'] = isset($apprSbidMap[$kwCampaignId]) ? $apprSbidMap[$kwCampaignId] : '';

            // AD% Formula = (spend_l30 / (price * ebay_l30)) * 100
            $price = floatval($row["eBay Price"] ?? 0);
            $ebay_l30 = floatval($row["eBay L30"] ?? 0);
            $totalRevenue = $price * $ebay_l30;

            $row["AD%"] = $totalRevenue > 0
                ? round(($AD_Spend_L30 / $totalRevenue) * 100, 4)
                : 0;


            // Initialize ad metrics with zero values since we're using EbayMetric data
            foreach (['L60', 'L30', 'L7'] as $range) {
                foreach (['Imp', 'Clk', 'Ctr', 'Sls', 'GENERAL_SPENT', 'PRIORITY_SPENT'] as $suffix) {
                    $key = "Pmt{$suffix}{$range}";
                    $row[$key] = 0;
                }
            }

            // Values: LP & Ship
            $values = is_array($pm->Values) ? $pm->Values : (is_string($pm->Values) ? json_decode($pm->Values, true) : []);
            $lp = 0;
            foreach ($values as $k => $v) {
                if (strtolower($k) === "lp") {
                    $lp = floatval($v);
                    break;
                }
            }
            if ($lp === 0 && isset($pm->lp)) {
                $lp = floatval($pm->lp);
            }

            $ship = isset($values["ship"]) ? floatval($values["ship"]) : (isset($pm->ship) ? floatval($pm->ship) : 0);

            // Price and units for calculations
            $price = floatval($row["eBay Price"] ?? 0);

            $units_ordered_l30 = floatval($row["eBay L30"] ?? 0);

            // Profit/Sales
            $row["Total_pft"] = round(($price * $percentage - $lp - $ship) * $units_ordered_l30, 2);
            $row["Profit"] = $row["Total_pft"]; // Add this for frontend compatibility
            $row["T_Sale_l30"] = round($price * $units_ordered_l30, 2);
            $row["Sales L30"] = $row["T_Sale_l30"]; // Add this for frontend compatibility
            
            // Tacos Formula: TOTAL AD SPENT / TOTAL SALES
            // Total Sales = eBay L30 * eBay Price
            $totalSales = $row["T_Sale_l30"]; // Already calculated as price * units_ordered_l30
            $row["TacosL30"] = $totalSales > 0 ? round($AD_Spend_L30 / $totalSales, 4) : 0;
            
            // Calculate GPFT%
            $gpft = $price > 0 ? (($price * $percentage - $ship - $lp) / $price) * 100 : 0;
            
            // PFT% = GPFT% - AD%
            $row["PFT %"] = round($gpft - $row["AD%"], 2);
            $totalPercentage = $percentage + $adUpdates; 

            // ROI% = ((price * percentage - lp - ship) / lp) * 100
            $row["ROI%"] = round(
                $lp > 0 ? (($price * $percentage - $lp - $ship) / $lp) * 100 : 0,
                2
            );


            $row["GPFT%"] = round(
                $price  > 0 ? (($price * $percentage - $ship - $lp) / $price) * 100 : 0,
                2
            );
            $row["percentage"] = $percentage;
            $row['ad_updates'] = $adUpdates;
            $row["LP_productmaster"] = $lp;
            $row["Ship_productmaster"] = $ship;
            $row['wt_act'] = isset($values['wt_act']) && is_numeric($values['wt_act']) ? (float) $values['wt_act'] : null;
            try {
                $row['weight_slab'] = $weightSlabs->slabKeyFromValues(is_array($values) ? $values : []);
            } catch (\Throwable $e) {
                $row['weight_slab'] = 'lb_0';
            }

            // Calculate CVR 30 (SCVR): (eBay L30 / views) * 100; CVR 45, CVR 60 for L45/L60
            $views = floatval($row['views'] ?? 0);
            $ebayL30 = floatval($row["eBay L30"] ?? 0);
            $ebayL45 = floatval($row["eBay L45"] ?? 0);
            $ebayL60 = floatval($row["eBay L60"] ?? 0);
            $row['SCVR'] = $views > 0 ? round(($ebayL30 / $views) * 100, 2) : 0;
            $row['CVR_45'] = $views > 0 ? round(($ebayL45 / $views) * 100, 2) : 0;
            $row['CVR_60'] = $views > 0 ? round(($ebayL60 / $views) * 100, 2) : 0;
            // LT O CVR: (L30 + L31-60 units) ÷ (L30 + prior-30-day views) × 100, same idea as Amazon's LT O CVR.
            $row['views_prior'] = $ltoPriorViewsBySku[$pmNorm] ?? null;
            $row['LT_O_CVR'] = EbayLtoCvr::compute($ebayL30, $ebayL60, $views, $row['views_prior']);
            $cvr = $row['SCVR']; // Use SCVR for SPRICE calculation

            // NR & Hide (load from database, but not SPRICE/SPFT/SROI/SGROI/SGPFT)
            $row['NR'] = "";
            $row['Listed'] = null;
            $row['Live'] = null;
            $row['APlus'] = null;
            $row['spend_l30'] = null;
            if (isset($nrValues[strtoupper(trim((string) $pm->sku))])) {
                $raw = $nrValues[strtoupper(trim((string) $pm->sku))];
                if (!is_array($raw)) {
                    $raw = json_decode($raw, true);
                }
                if (is_array($raw)) {
                    $row['NR'] = $raw['NR'] ?? null;
                    $row['NRL'] = $raw['NRL'] ?? null;
                    // Don't load SPRICE, SPFT, SROI, SGROI, SGPFT from database - always calculate
                    $row['spend_l30'] = $raw['Spend_L30'] ?? null;
                    $row['Listed'] = isset($raw['Listed']) ? filter_var($raw['Listed'], FILTER_VALIDATE_BOOLEAN) : null;
                    $row['Live'] = isset($raw['Live']) ? filter_var($raw['Live'], FILTER_VALIDATE_BOOLEAN) : null;
                    $row['APlus'] = isset($raw['APlus']) ? filter_var($raw['APlus'], FILTER_VALIDATE_BOOLEAN) : null;
                }
            }
            
            // Always calculate SPRICE based on CVR (ignore saved values)
            $calculatedSprice = null;
            if ($price > 0) {
                // Determine multiplier based on CVR
                if ($cvr >= 0 && $cvr <= 1) {
                    // 0-1%: multiply by 0.99
                    $spriceMultiplier = 0.99;
                } elseif ($cvr > 1 && $cvr <= 3) {
                    // 1%-3%: multiply by 0.995
                    $spriceMultiplier = 0.995;
                } else {
                    // >3%: increase by 1% (multiply by 1.01)
                    $spriceMultiplier = 1.01;
                }
                
                $calculatedSprice = round($price * $spriceMultiplier, 2);
                
                // Check if there's a saved SPRICE that differs from calculated
                $savedSprice = null;
                if (isset($nrValues[strtoupper(trim((string) $pm->sku))])) {
                    $raw = $nrValues[strtoupper(trim((string) $pm->sku))];
                    if (!is_array($raw)) {
                        $raw = json_decode($raw, true);
                    }
                    if (is_array($raw) && isset($raw['SPRICE'])) {
                        $savedSprice = floatval($raw['SPRICE']);
                    }
                }
                
                // Check for SPRICE_STATUS in database (pushed/applied/error)
                $savedStatus = null;
                if (isset($nrValues[strtoupper(trim((string) $pm->sku))])) {
                    $raw = $nrValues[strtoupper(trim((string) $pm->sku))];
                    if (!is_array($raw)) {
                        $raw = json_decode($raw, true);
                    }
                    if (is_array($raw) && isset($raw['SPRICE_STATUS'])) {
                        $savedStatus = $raw['SPRICE_STATUS'];
                    }
                }
                
                // Apply clears then saves SPRICE. Cell, S GPFT, and this JSON all read that saved value.
                // Do not overwrite it with Std × (1 − PRMT%) on every load.
                if ($savedSprice !== null && $savedSprice > 0) {
                    $row['SPRICE'] = $savedSprice;
                    $row['has_custom_sprice'] = true;
                    $row['SPRICE_STATUS'] = $savedStatus ?: 'saved';
                    $sprice = $savedSprice;
                } else {
                    $row['SPRICE'] = null;
                    $row['has_custom_sprice'] = false;
                    $row['SPRICE_STATUS'] = $savedStatus;
                    $sprice = 0;
                }
                
                $sgpft = $sprice > 0 ? round((($sprice * $percentage - $ship - $lp) / $sprice) * 100, 2) : 0;
                $row['SGPFT'] = $sprice > 0 ? $sgpft : null;
                $row['SPFT'] = $sprice > 0 ? $sgpft : null;
                $row['SGROI'] = $sprice > 0 ? round($lp > 0 ? (($sprice * $percentage - $lp - $ship) / $lp) * 100 : 0, 2) : null;
                $row['SROI'] = $sprice > 0 ? round($lp > 0 ? (($sprice * $percentage - $lp - $ship) / $lp) * 100 : 0, 2) : null;
            } else {
                // If price is 0, set all to null/0
                $row['SPRICE'] = null;
                $row['SPFT'] = null;
                $row['SROI'] = null;
                $row['SGROI'] = null;
                $row['SGPFT'] = null;
                $row['has_custom_sprice'] = false;
                $row['SPRICE_STATUS'] = null;
            }

            // Image
            $row["image_path"] = $shopify->image_src ?? ($values["image_path"] ?? ($pm->image_path ?? null));
            $row['_parent_sort'] = 0; // child row: keep before parent summary row when sorting

            $faRecNrp = $forecastNrpBySku[$normalizeSkuFa($pm->sku)] ?? null;
            $nrpOut = '';
            if ($faRecNrp && $faRecNrp->nr !== null && trim((string) $faRecNrp->nr) !== '') {
                $nrpOut = strtoupper(trim((string) $faRecNrp->nr));
                if (! in_array($nrpOut, ['REQ', 'NR', 'LATER'], true)) {
                    $nrpOut = 'REQ';
                }
            }
            $row['nrp'] = $nrpOut;

            // eBay category (last level) from Category Masters (/category-masters), by SKU.
            // The "Category" column now shows this instead of the /excel worksheet name.
            $row['category2'] = $categoryMasterEbayBySku[strtoupper(trim(str_replace("\u{00a0}", ' ', (string) $pm->sku)))]
                ?? ($categoryByParent[trim((string) ($pm->parent ?? ''))] ?? '');
            // Same category the Ads Rule PMT uses (Category Masters by item id, plus the manual "+" Category picks).
            $excelItemKey = \App\Services\ExcelCategoryLookupService::normalizeItemId($ebayMetric?->item_id ?? '');
            $row['excel_category'] = ($excelItemKey !== '' ? ($excelCategoryBySku[$excelItemKey] ?? '') : '') ?: $row['category2'];

            $result[] = (object) $row;
        }

        // AD% = channel-level Ads% (same as /all-marketplace-master), every row identical
        $channelAdsPct = app(ChannelMasterController::class)->getEbayMasterAdsPercent();
        foreach ($result as $r) {
            $r->{'AD%'} = $channelAdsPct;
            $gpft = (float) ($r->{'GPFT%'} ?? 0);
            $r->{'PFT %'} = round($gpft - $channelAdsPct, 2);
            if (isset($r->SGPFT) && $r->SGPFT !== null && $r->SGPFT !== '') {
                $r->SPFT = round((float) $r->SGPFT - $channelAdsPct, 2);
                $sprice = (float) ($r->SPRICE ?? 0);
                $lp = (float) ($r->LP_productmaster ?? 0);
                $ship = (float) ($r->Ship_productmaster ?? 0);
                $pct = (float) ($r->percentage ?? $percentage);
                if ($sprice > 0 && $lp > 0) {
                    $grossPft = ($sprice * $pct) - $ship - $lp;
                    $adSpend = $sprice * ($channelAdsPct / 100);
                    $r->SROI = round((($grossPft - $adSpend) / $lp) * 100, 2);
                }
            }
        }

        // Inject parent summary rows so "View: Parent" filter shows them (one row per unique Parent)
        $byParent = [];
        foreach ($result as $r) {
            $p = isset($r->Parent) ? trim((string) $r->Parent) : '';
            if ($p !== '') {
                if (!isset($byParent[$p])) {
                    $byParent[$p] = [];
                }
                $byParent[$p][] = $r;
            }
        }
        $parentNames = array_keys($byParent);
        sort($parentNames);
        $final = [];
        foreach ($parentNames as $p) {
            $children = $byParent[$p];
            $first = $children[0];
            $parentRow = new \stdClass;
            $parentRow->Parent = 'PARENT ' . $p;
            $parentRow->{'(Child) sku'} = 'PARENT ' . $p;
            $parentRow->is_parent_summary = true;
            $parentRow->fba = $first->fba ?? null;
            $parentRow->INV = array_sum(array_map(function ($c) { return (int) ($c->INV ?? 0); }, $children));
            $parentRow->L30 = array_sum(array_map(function ($c) { return (int) ($c->L30 ?? 0); }, $children));
            $parentRow->rating = null;
            $parentRow->nr_req = 'REQ';
            $parentRow->{'B Link'} = '';
            $parentRow->{'S Link'} = '';
            $parentRow->{'eBay L30'} = array_sum(array_map(function ($c) { return (float) ($c->{'eBay L30'} ?? 0); }, $children));
            $parentRow->{'eBay L45'} = array_sum(array_map(function ($c) { return (float) ($c->{'eBay L45'} ?? 0); }, $children));
            $parentRow->{'eBay L60'} = array_sum(array_map(function ($c) { return (float) ($c->{'eBay L60'} ?? 0); }, $children));
            $parentRow->{'eBay L7'} = array_sum(array_map(function ($c) { return (float) ($c->{'eBay L7'} ?? 0); }, $children));
            $parentRow->{'eBay Price'} = 0;
            $parentRow->{'eBay Stock'} = 0;
            $parentRow->price_lmpa = null;
            $parentRow->eBay_item_id = null;
            $parentRow->views = array_sum(array_map(function ($c) { return (int) ($c->views ?? 0); }, $children));
            $parentRow->bid_percentage = null;
            $parentRow->suggested_bid = null;
            $parentRow->lmp_price = null;
            $parentRow->lmp_link = null;
            $parentRow->lmp_item_id = null;
            $parentRow->lmp_title = null;
            $parentRow->lmp_entries = [];
            $parentRow->lmp_entries_total = 0;
            $parentRow->linked_lmp_skus = [];
            $parentRow->{'E Dil%'} = 0;
            $parentRow->AD_Spend_L30 = array_sum(array_map(function ($c) { return (float) ($c->AD_Spend_L30 ?? 0); }, $children));
            $parentRow->kw_spend_L30 = array_sum(array_map(function ($c) { return (float) ($c->kw_spend_L30 ?? 0); }, $children));
            $parentRow->pmt_spend_L30 = array_sum(array_map(function ($c) { return (float) ($c->pmt_spend_L30 ?? 0); }, $children));
            $parentRow->AD_Sales_L30 = array_sum(array_map(function ($c) { return (float) ($c->AD_Sales_L30 ?? 0); }, $children));
            $parentRow->AD_Units_L30 = array_sum(array_map(function ($c) { return (int) ($c->AD_Units_L30 ?? 0); }, $children));
            $parentRow->pmt_clicks_l30 = 0;
            $parentRow->pmt_clicks_l7 = 0;
            $parentRow->pmt_impressions_l30 = 0;
            $parentRow->pmt_sold_l30 = 0;
            $parentRow->pmt_sales_l30 = 0;
            $parentRow->pmt_spend_l7 = 0;
            $parentRow->l7_views = array_sum(array_map(function ($c) { return (int) ($c->l7_views ?? 0); }, $children));
            $parentPrevVals = array_map(function ($c) {
                return $c->l7_views_prev;
            }, $children);
            $parentHasPrev = false;
            $parentL7Prev = 0;
            foreach ($parentPrevVals as $pv) {
                if ($pv !== null && $pv !== '') {
                    $parentHasPrev = true;
                    $parentL7Prev += (int) $pv;
                }
            }
            $parentRow->l7_views_prev = $parentHasPrev ? $parentL7Prev : null;
            $parentRow->l7_views_chg_pct = ($parentHasPrev && $parentL7Prev > 0)
                ? round((((int) $parentRow->l7_views - $parentL7Prev) / $parentL7Prev) * 100, 1)
                : null;
            $parentRow->kw_campaignBudgetAmount = 0;
            $parentRow->kw_campaignStatus = '';
            $parentRow->kw_campaign_id = '';
            $parentRow->kw_clicks = 0;
            $parentRow->kw_ad_sold = 0;
            $parentRow->kw_acos = 0;
            $parentRow->kw_cvr = 0;
            $parentRow->kw_l7_spend = 0;
            $parentRow->kw_l7_cpc = 0;
            $parentRow->kw_l1_spend = 0;
            $parentRow->kw_l1_cpc = 0;
            $parentRow->kw_last_sbid = '';
            $parentRow->kw_sbid_m = '';
            $parentRow->kw_apprSbid = '';
            $parentRow->{'AD%'} = $channelAdsPct;
            $parentRow->{'Total_pft'} = array_sum(array_map(function ($c) { return (float) ($c->{'Total_pft'} ?? 0); }, $children));
            $parentRow->Profit = $parentRow->{'Total_pft'};
            $parentRow->{'T_Sale_l30'} = array_sum(array_map(function ($c) { return (float) ($c->{'T_Sale_l30'} ?? 0); }, $children));
            $parentRow->{'Sales L30'} = $parentRow->{'T_Sale_l30'};
            $parentRow->TacosL30 = 0;
            $parentRow->{'PFT %'} = 0;
            $parentRow->{'ROI%'} = 0;
            $parentRow->{'GPFT%'} = 0;
            $parentRow->percentage = $percentage;
            $parentRow->ad_updates = $adUpdates;
            $parentRow->LP_productmaster = 0;
            $parentRow->Ship_productmaster = 0;
            $childCount = count($children);
            $parentRow->SCVR = $childCount > 0
                ? round(array_sum(array_map(function ($c) { return (float) ($c->SCVR ?? 0); }, $children)) / $childCount, 2)
                : 0;
            $parentRow->CVR_45 = $childCount > 0
                ? round(array_sum(array_map(function ($c) { return (float) ($c->CVR_45 ?? 0); }, $children)) / $childCount, 2)
                : 0;
            $parentRow->CVR_60 = $childCount > 0
                ? round(array_sum(array_map(function ($c) { return (float) ($c->CVR_60 ?? 0); }, $children)) / $childCount, 2)
                : 0;
            // LT O CVR of the family: only SKUs with a known prior-period view count (units and views stay matched).
            $ltoUnits = 0.0;
            $ltoViews = 0.0;
            $ltoKnown = false;
            foreach ($children as $c) {
                if (isset($c->views_prior) && is_numeric($c->views_prior)) {
                    $ltoKnown = true;
                    $ltoUnits += (float) ($c->{'eBay L30'} ?? 0) + (float) ($c->{'eBay L60'} ?? 0);
                    $ltoViews += (float) ($c->views ?? 0) + (float) $c->views_prior;
                }
            }
            $parentRow->views_prior = null;
            $parentRow->LT_O_CVR = ($ltoKnown && $ltoViews > 0) ? round(($ltoUnits / $ltoViews) * 100, 2) : null;
            $parentRow->NR = '';
            $parentRow->NRL = 'REQ';
            $parentRow->Listed = null;
            $parentRow->Live = null;
            $parentRow->APlus = null;
            $parentRow->spend_l30 = null;
            $parentRow->SPRICE = null;
            $parentRow->SPFT = null;
            $parentRow->SROI = null;
            $parentRow->SGROI = null;
            $parentRow->SGPFT = null;
            $parentRow->has_custom_sprice = false;
            $parentRow->SPRICE_STATUS = null;
            $parentRow->image_path = $first->image_path ?? null;
            $parentRow->_parent_sort = 1; // parent summary row: always sort after children (bottom of group)
            foreach ($children as $c) {
                $final[] = $c;
            }
            $final[] = $parentRow;
        }
        // Rows with no parent (empty Parent) stay at the end
        foreach ($result as $r) {
            $p = isset($r->Parent) ? trim((string) $r->Parent) : '';
            if ($p === '') {
                $final[] = $r;
            }
        }

        return response()->json([
            "message" => "eBay Data Fetched Successfully",
            "data" => $final,
            "status" => 200,
        ]);
    }


    // Helper function
    private function extractNumber($value)
    {
        if (empty($value)) return 0;
        return (float) preg_replace('/[^\d.]/', '', $value);
    }


    public function updateAllEbaySkus(Request $request)
    {
        try {
            $type = $request->input('type');
            $value = $request->input('value');

            // Current record fetch
            $marketplace = MarketplacePercentage::where('marketplace', 'Ebay')->first();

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
                ['marketplace' => 'Ebay'],
                [
                    'percentage' => $percent,
                    'ad_updates' => $adUpdates,
                ]
            );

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
                'message' => 'Error updating Ebay marketplace values',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    // Save NR value for a SKU
    public function saveNrToDatabase(Request $request)
    {
        $skus = $request->input("skus");
        $hideValues = $request->input("hideValues"); // <-- add this
        $sku = $request->input("sku");
        $nr = $request->input("nr");
        $hide = $request->input("hide");

        // Decode hideValues if it's a JSON string
        if (is_string($hideValues)) {
            $hideValues = json_decode($hideValues, true);
        }

        // Bulk update with individual hide values
        if (is_array($skus) && is_array($hideValues)) {
            foreach ($skus as $skuItem) {
                $ebayDataView = EbayDataView::firstOrNew(["sku" => $skuItem]);
                $value = is_array($ebayDataView->value)
                    ? $ebayDataView->value
                    : (json_decode($ebayDataView->value, true) ?:
                        []);
                // Use the value from hideValues for each SKU
                $value["Hide"] = filter_var(
                    $hideValues[$skuItem] ?? false,
                    FILTER_VALIDATE_BOOLEAN
                );
                $ebayDataView->value = $value;
                $ebayDataView->save();
            }
            return response()->json([
                "success" => true,
                "updated" => count($skus),
            ]);
        }

        // Bulk update if 'skus' is present and 'hide' is a single value (legacy)
        if (is_array($skus) && $hide !== null) {
            foreach ($skus as $skuItem) {
                $ebayDataView = EbayDataView::firstOrNew(["sku" => $skuItem]);
                $value = is_array($ebayDataView->value)
                    ? $ebayDataView->value
                    : (json_decode($ebayDataView->value, true) ?:
                        []);
                $value["Hide"] = filter_var($hide, FILTER_VALIDATE_BOOLEAN);
                $ebayDataView->value = $value;
                $ebayDataView->save();
            }
            return response()->json([
                "success" => true,
                "updated" => count($skus),
            ]);
        }

        // Single update (existing logic)
        if (!$sku || ($nr === null && $hide === null)) {
            return response()->json(
                ["error" => "SKU and at least one of NR or Hide is required."],
                400
            );
        }

        $ebayDataView = EbayDataView::firstOrNew(["sku" => $sku]);
        $value = is_array($ebayDataView->value)
            ? $ebayDataView->value
            : (json_decode($ebayDataView->value, true) ?:
                []);

        if ($nr !== null) {
            $value["NR"] = $nr;
        }

        if ($hide !== null) {
            $value["Hide"] = filter_var($hide, FILTER_VALIDATE_BOOLEAN);
        }

        $ebayDataView->value = $value;
        $ebayDataView->save();

        // Create a user-friendly message based on what was updated
        $message = "Data updated successfully";
        if ($nr !== null) {
            $message = $nr === 'NRL' ? "NRL updated" : ($nr === 'REQ' ? "REQ updated" : "NR updated to {$nr}");
        } elseif ($hide !== null) {
            $message = "Hide status updated";
        }

        return response()->json(["success" => true, "data" => $ebayDataView, "message" => $message]);
    }


    public function saveSpriceToDatabase(Request $request)
    {
        // Dil auto-apply posts the painted S PRC cell: { updates: [{ sku, sprice }, ...] }.
        $updates = $request->input('updates');
        if (! $request->filled('sku') && (is_array($updates) || is_object($updates))) {
            return $this->saveEbay1SpriceUpdates(is_array($updates) ? $updates : (array) $updates);
        }

        Log::info('Saving eBay pricing data', $request->all());
        $sku = strtoupper(trim($request->input('sku') ?? ''));
        $sprice = $request->input('sprice');

        if (!$sku) {
            Log::error('SKU missing', ['sku' => $sku]);
            return response()->json(['error' => 'SKU is required.'], 400);
        }

        $spriceFloat = $sprice !== null && $sprice !== '' ? floatval($sprice) : null;
        $isClear = ($spriceFloat === null || $spriceFloat <= 0);

        if ($isClear) {
            // Clear suggested price: remove SPRICE/SPFT/SROI/SGROI/SGPFT from stored value so refresh shows calculated price
            $ebayDataView = EbayDataView::whereRaw('LOWER(TRIM(sku)) = ?', [strtolower(trim($sku))])->first();
            if (!$ebayDataView) {
                $ebayDataView = new EbayDataView();
                $ebayDataView->sku = $sku;
            }
            $existing = is_array($ebayDataView->value)
                ? $ebayDataView->value
                : (json_decode($ebayDataView->value, true) ?: []);
            $merged = $existing;
            unset($merged['SPRICE'], $merged['SPFT'], $merged['SROI'], $merged['SGROI'], $merged['SGPFT'], $merged['SPRICE_STATUS'], $merged['SPRICE_STATUS_UPDATED_AT']);
            $ebayDataView->value = $merged;
            $ebayDataView->save();
            Log::info('SPRICE cleared for SKU', ['sku' => $sku]);
            return response()->json([
                'message' => 'SPRICE cleared.',
                'spft_percent' => null,
                'sroi_percent' => null,
                'sgroi_percent' => null,
                'sgpft_percent' => null
            ]);
        }

        // Get current marketplace percentage
        $marketplaceData = MarketplacePercentage::where('marketplace', 'Ebay')->first();
        $percentage = MarketplacePercentage::takeHomeDecimal('Ebay');
        Log::info('Using percentage', ['percentage' => $percentage]);

        // Get ProductMaster for lp and ship
        $pm = ProductMaster::whereRaw('UPPER(TRIM(sku)) = ?', [$sku])->first()
            ?? ProductMaster::where('sku', $sku)->first();
        if (!$pm) {
            Log::error('SKU not found in ProductMaster', ['sku' => $sku]);
            return response()->json(['error' => 'SKU not found in ProductMaster.'], 404);
        }

        // Extract lp and ship
        $values = is_array($pm->Values) ? $pm->Values : (is_string($pm->Values) ? json_decode($pm->Values, true) : []);
        $lp = 0;
        foreach ($values as $k => $v) {
            if (strtolower($k) === "lp") {
                $lp = floatval($v);
                break;
            }
        }
        if ($lp === 0 && isset($pm->lp)) {
            $lp = floatval($pm->lp);
        }

        $ship = isset($values["ship"]) ? floatval($values["ship"]) : (isset($pm->ship) ? floatval($pm->ship) : 0);
        Log::info('LP and Ship', ['lp' => $lp, 'ship' => $ship]);

        $sgpft = $spriceFloat > 0 ? round((($spriceFloat * $percentage - $ship - $lp) / $spriceFloat) * 100, 2) : 0;

        // Channel Ads% (TACOS) — same source as /ebay-tabulator-view Ads badge /
        // /all-marketplace-master eBay Ads% (not per-SKU ACOS).
        $adPercent = $this->ebay1BatchAdsPercent
            ?? (float) app(ChannelMasterController::class)->getEbayMasterAdsPercent();

        $spft = round($sgpft - $adPercent, 2);
        $sgroi = round($lp > 0 ? (($spriceFloat * $percentage - $lp - $ship) / $lp) * 100 : 0, 2);
        $adDecimal = $adPercent / 100;
        $sroi = round(
            $lp > 0 ? ((($spriceFloat * $percentage - $ship - $lp) - ($spriceFloat * $adDecimal)) / $lp) * 100 : 0,
            2
        );
        Log::info('Calculated values', ['sprice' => $spriceFloat, 'sgpft' => $sgpft, 'sgroi' => $sgroi, 'ad_percent' => $adPercent, 'spft' => $spft, 'sroi' => $sroi]);

        // Lock + merge so concurrent Dil/CPN promo saves cannot wipe PEF_* / other keys.
        $this->syncEbay1DailySprice($sku, $spriceFloat);

        $saved = DB::transaction(function () use ($sku, $spriceFloat, $spft, $sroi, $sgroi, $sgpft) {
            $ebayDataView = EbayDataView::whereRaw('LOWER(TRIM(sku)) = ?', [strtolower(trim($sku))])
                ->lockForUpdate()
                ->first();
            if (! $ebayDataView) {
                $ebayDataView = new EbayDataView();
                $ebayDataView->sku = $sku;
            }

            $existing = is_array($ebayDataView->value)
                ? $ebayDataView->value
                : (json_decode($ebayDataView->value, true) ?: []);

            $merged = array_merge($existing, [
                'SPRICE' => $spriceFloat,
                'SPFT' => $spft,
                'SROI' => $sroi,
                'SGROI' => $sgroi,
                'SGPFT' => $sgpft,
            ]);

            $ebayDataView->value = $merged;
            $ebayDataView->save();

            return $merged;
        });
        Log::info('Data saved successfully', ['sku' => $sku]);

        // eBay prices are never pushed from here: S PRC is only saved.
        $this->saveSpriceStatus($sku, 'saved');

        return response()->json([
            'message' => 'Data saved successfully.',
            'spft_percent' => $spft,
            'sroi_percent' => $sroi,
            'sgroi_percent' => $sgroi,
            'sgpft_percent' => $sgpft,
            'price_push_success' => false,
            'price_push_status' => 'saved',
            'price_push_message' => 'Saved only — eBay price push is disabled',
            'ebay_price' => null,
            'SPRICE_STATUS' => 'saved',
        ]);
    }

    /**
     * Dil Save sends { updates: [{ sku, sprice }, ...] } — the same $ the S PRC cell paints.
     *
     * @param  array<int, mixed>  $updates
     */
    private function saveEbay1SpriceUpdates(array $updates)
    {
        $saved = 0;
        $skipped = 0;
        $this->ebay1BatchAdsPercent = (float) app(ChannelMasterController::class)->getEbayMasterAdsPercent();
        try {
            foreach ($updates as $update) {
                $update = (array) $update;
                $sku = strtoupper(trim((string) ($update['sku'] ?? '')));
                $sprice = $update['sprice'] ?? $update['price'] ?? null;
                if ($sku === '' || $sprice === null || $sprice === '') {
                    $skipped++;
                    continue;
                }
                $sub = Request::create('/ebay-one/save-sprice', 'POST', [
                    'sku' => $sku,
                    'sprice' => $sprice,
                    'skip_push' => 1,
                ]);
                $response = $this->saveSpriceToDatabase($sub);
                if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
                    $saved++;
                } else {
                    $skipped++;
                }
            }
        } finally {
            $this->ebay1BatchAdsPercent = null;
        }

        return response()->json([
            'success' => true,
            'message' => 'SPRICE saved for '.$saved.' SKU(s)',
            'saved' => $saved,
            'skipped' => $skipped,
        ]);
    }

    /**
     * Clear SPRICE for selected SKUs (batch, same pattern as Amazon amazon-clear-sprice).
     */
    public function clearEbaySprice(Request $request)
    {
        try {
            $updates = $request->input('updates', []);
            if (is_object($updates)) {
                $updates = (array) $updates;
            }
            if (! is_array($updates)) {
                return response()->json(['error' => 'Invalid updates format'], 400);
            }

            if (empty($updates)) {
                return response()->json(['error' => 'No SKUs provided'], 400);
            }

            $clearedCount = 0;

            foreach ($updates as $update) {
                $update = (array) $update;
                $sku = trim($update['sku'] ?? '');
                if (empty($sku)) {
                    continue;
                }

                $ebayDataView = EbayDataView::whereRaw('LOWER(TRIM(sku)) = ?', [strtolower($sku)])->first();
                if (!$ebayDataView) {
                    continue;
                }

                $existing = is_array($ebayDataView->value)
                    ? $ebayDataView->value
                    : (json_decode($ebayDataView->value ?? '{}', true) ?? []);

                unset(
                    $existing['SPRICE'],
                    $existing['SPFT'],
                    $existing['SROI'],
                    $existing['SGROI'],
                    $existing['SGPFT'],
                    $existing['SPRICE_STATUS'],
                    $existing['SPRICE_STATUS_UPDATED_AT']
                );
                $ebayDataView->value = $existing;
                $ebayDataView->save();
                $clearedCount++;
            }

            Log::info('eBay SPRICE cleared', ['count' => $clearedCount]);

            return response()->json([
                'success' => true,
                'message' => "SPRICE cleared for {$clearedCount} SKU(s)",
                'cleared_count' => $clearedCount
            ]);
        } catch (\Exception $e) {
            Log::error('Error clearing eBay SPRICE', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'error' => 'Failed to clear SPRICE: ' . $e->getMessage()
            ], 500);
        }
    }

    public function updateListedLive(Request $request)
    {
        // Handle NRL updates
        if ($request->has('nr_req')) {
            Log::info('NRL Update Request', $request->all());
            
            $request->validate([
                'sku'    => 'required|string',
                'nr_req' => 'required|in:REQ,NR,LATER',
            ]);

            // Update EbayListingStatus for NRL
            $listingStatus = EbayListingStatus::firstOrCreate(
                ['sku' => $request->sku],
                ['value' => []]
            );

            $currentValue = is_array($listingStatus->value)
                ? $listingStatus->value
                : (json_decode($listingStatus->value, true) ?? []);

            $currentValue['nr_req'] = $request->nr_req;
            $listingStatus->value = $currentValue;
            $listingStatus->save();

            Log::info('NRL Update Success', ['sku' => $request->sku, 'nr_req' => $request->nr_req]);
            return response()->json(['success' => true]);
        }

        // Original validation for Listed/Live
        $request->validate([
            'sku'   => 'required|string',
            'field' => 'required|in:Listed,Live',
            'value' => 'required|boolean' // validate as boolean
        ]);

        // Find or create the product without overwriting existing value
        $product = EbayDataView::firstOrCreate(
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

    public function saveLowProfit(Request $request)
    {
        $count = $request->input('count');

        $channel = ChannelMaster::where('channel', 'eBay')->first();

        if (!$channel) {
            return response()->json(['success' => false, 'message' => 'Channel not found'], 404);
        }

        $channel->red_margin = $count;
        $channel->save();

        return response()->json(['success' => true]);
    }

    public function importEbayAnalytics(Request $request)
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
                EbayDataView::updateOrCreate(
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

    public function exportEbayAnalytics()
    {
        try {
            $ebayData = EbayDataView::all();

            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('eBay Analytics');

            // Set document properties
            $spreadsheet->getProperties()
                ->setCreator('eBay Analytics System')
                ->setTitle('eBay Analytics Export')
                ->setSubject('eBay Listing Data')
                ->setDescription('Export of eBay listing status data');

            // Header Row with styling
            $headers = ['SKU', 'Listed', 'Live'];
            $sheet->fromArray($headers, NULL, 'A1');

            // Style header row
            $headerStyle = [
                'font' => [
                    'bold' => true,
                    'size' => 12,
                    'color' => ['rgb' => 'FFFFFF']
                ],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '4472C4']
                ],
                'alignment' => [
                    'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                        'color' => ['rgb' => '000000']
                    ]
                ]
            ];
            $sheet->getStyle('A1:C1')->applyFromArray($headerStyle);

            // Data Rows
            $rowIndex = 2;
            foreach ($ebayData as $data) {
                $values = is_array($data->value)
                    ? $data->value
                    : (json_decode($data->value, true) ?? []);

                // Convert boolean values to proper Excel format
                $listed = isset($values['Listed']) ? ($values['Listed'] ? 'TRUE' : 'FALSE') : 'FALSE';
                $live = isset($values['Live']) ? ($values['Live'] ? 'TRUE' : 'FALSE') : 'FALSE';

                $sheet->setCellValue('A' . $rowIndex, $data->sku);
                $sheet->setCellValue('B' . $rowIndex, $listed);
                $sheet->setCellValue('C' . $rowIndex, $live);

                // Apply data row styling
                $dataStyle = [
                    'alignment' => [
                        'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                        'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
                    ],
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                            'color' => ['rgb' => 'CCCCCC']
                        ]
                    ]
                ];
                $sheet->getStyle('A' . $rowIndex . ':C' . $rowIndex)->applyFromArray($dataStyle);

                // Alternate row colors
                if ($rowIndex % 2 == 0) {
                    $sheet->getStyle('A' . $rowIndex . ':C' . $rowIndex)->getFill()
                        ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                        ->setStartColor(new \PhpOffice\PhpSpreadsheet\Style\Color('F8F9FA'));
                }

                $rowIndex++;
            }

            // Set column widths and formatting
            $sheet->getColumnDimension('A')->setWidth(25);
            $sheet->getColumnDimension('B')->setWidth(12);
            $sheet->getColumnDimension('C')->setWidth(12);

            // Auto-filter for headers
            $sheet->setAutoFilter('A1:C' . ($rowIndex - 1));

            // Freeze header row
            $sheet->freezePane('A2');

            // Generate filename with timestamp
            $fileName = 'Ebay_Analytics_Export_' . date('Y-m-d_H-i-s') . '.xlsx';

            // Clear any output buffer
            if (ob_get_level()) {
                ob_end_clean();
            }

            // Set proper headers for Excel download
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $fileName . '"');
            header('Cache-Control: max-age=0');
            header('Cache-Control: max-age=1');
            header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');
            header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
            header('Cache-Control: cache, must-revalidate');
            header('Pragma: public');

            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            
            // Clean up memory
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
            
            exit;
            
        } catch (\Exception $e) {
            Log::error('Error exporting eBay analytics: ' . $e->getMessage());
            return back()->with('error', 'Failed to export data: ' . $e->getMessage());
        }
    }

    public function downloadSample()
    {
        try {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Sample Data');

            // Set document properties
            $spreadsheet->getProperties()
                ->setCreator('eBay Analytics System')
                ->setTitle('eBay Analytics Sample')
                ->setSubject('Sample Import Format')
                ->setDescription('Sample file showing correct format for eBay analytics import');

            // Header Row
            $headers = ['SKU', 'Listed', 'Live'];
            $sheet->fromArray($headers, NULL, 'A1');

            // Style header row
            $headerStyle = [
                'font' => [
                    'bold' => true,
                    'size' => 12,
                    'color' => ['rgb' => 'FFFFFF']
                ],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '4472C4']
                ],
                'alignment' => [
                    'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                        'color' => ['rgb' => '000000']
                    ]
                ]
            ];
            $sheet->getStyle('A1:C1')->applyFromArray($headerStyle);

            // Sample Data with proper cell setting
            $sampleData = [
                ['SKU001', 'TRUE', 'FALSE'],
                ['SKU002', 'FALSE', 'TRUE'],
                ['SKU003', 'TRUE', 'TRUE'],
                ['SKU004', 'FALSE', 'FALSE'],
                ['SKU005', 'TRUE', 'TRUE'],
            ];

            $rowIndex = 2;
            foreach ($sampleData as $row) {
                $sheet->setCellValue('A' . $rowIndex, $row[0]);
                $sheet->setCellValue('B' . $rowIndex, $row[1]);
                $sheet->setCellValue('C' . $rowIndex, $row[2]);

                // Apply styling to data rows
                $dataStyle = [
                    'alignment' => [
                        'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                        'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
                    ],
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                            'color' => ['rgb' => 'CCCCCC']
                        ]
                    ]
                ];
                $sheet->getStyle('A' . $rowIndex . ':C' . $rowIndex)->applyFromArray($dataStyle);

                $rowIndex++;
            }

            // Set column widths
            $sheet->getColumnDimension('A')->setWidth(25);
            $sheet->getColumnDimension('B')->setWidth(12);
            $sheet->getColumnDimension('C')->setWidth(12);

            // Auto-filter for headers
            $sheet->setAutoFilter('A1:C' . ($rowIndex - 1));

            // Freeze header row
            $sheet->freezePane('A2');

            // Add instructions in a comment
            $sheet->getComment('A1')->getText()->createTextRun('Instructions: Use TRUE/FALSE for Listed and Live columns. SKU must match existing products.');

            // Clear any output buffer
            if (ob_get_level()) {
                ob_end_clean();
            }

            // Output Download
            $fileName = 'Ebay_Analytics_Sample_' . date('Y-m-d') . '.xlsx';

            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $fileName . '"');
            header('Cache-Control: max-age=0');
            header('Cache-Control: max-age=1');
            header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');
            header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
            header('Cache-Control: cache, must-revalidate');
            header('Pragma: public');

            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            
            // Clean up memory
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
            
            exit;
            
        } catch (\Exception $e) {
            Log::error('Error downloading sample file: ' . $e->getMessage());
            return back()->with('error', 'Failed to download sample: ' . $e->getMessage());
        }
    }

    public function getEbayColumnVisibility(Request $request)
    {
        $userId = auth()->id() ?? 'guest';
        $key = "ebay_tabulator_column_visibility_{$userId}";
        
        $visibility = Cache::get($key, []);
        
        return response()->json($visibility);
    }

    public function setEbayColumnVisibility(Request $request)
    {
        $userId = auth()->id() ?? 'guest';
        $key = "ebay_tabulator_column_visibility_{$userId}";
        
        $visibility = $request->input('visibility', []);
        
        Cache::put($key, $visibility, now()->addDays(365));
        
        return response()->json(['success' => true]);
    }

    public function exportEbayPricingData(Request $request)
    {
        try {
            $response = $this->getViewEbayData($request);
            $data = json_decode($response->getContent(), true);
            $ebayData = $data['data'] ?? [];
            // S PRC is the saved SPRICE (no Dil rule). S GPFT / S GROI / SNROI / SNPFT use that price.
            $spriceService = EbaySpriceExportPercents::for('ebay1');
            $channelAdsPct = $spriceService->channelAdsPercent();
            $paintedSprice = function (array $item): float {
                if (! empty($item['is_parent_summary'])) {
                    return 0.0;
                }
                $saved = $item['SPRICE'] ?? null;
                $price = is_numeric($saved) ? (float) $saved : 0;

                return ($price > 0) ? (float) $price : 0.0;
            };
            $fmtPct = function ($value): string {
                return ($value === null || $value === '') ? '' : number_format((float) $value, 0);
            };

            // Get selected columns from request
            $selectedColumns = [];
            if ($request->has('columns')) {
                $columnsJson = $request->input('columns');
                $selectedColumns = json_decode($columnsJson, true) ?: [];
            }

            // Column mapping: field => [header_name, data_extractor]
            $columnMap = [
                'Parent' => ['Parent', function($item) { return $item['Parent'] ?? ''; }],
                '(Child) sku' => ['SKU', function($item) { return $item['(Child) sku'] ?? ''; }],
                'INV' => ['INV', function($item) { return $item['INV'] ?? 0; }],
                'L30' => ['L30', function($item) { return $item['L30'] ?? 0; }],
                'E Dil%' => ['Dil%', function($item) { 
                    return ($item['INV'] > 0) ? round(($item['L30'] / $item['INV']) * 100, 2) : 0; 
                }],
                'eBay L30' => ['eBay L30', function($item) { return $item['eBay L30'] ?? 0; }],
                'eBay L60' => ['eBay L60', function($item) { return $item['eBay L60'] ?? 0; }],
                'eBay Price' => ['eBay Price', function($item) { return number_format($item['eBay Price'] ?? 0, 2); }],
                'lmp_price' => ['LMP', function($item) { return $item['lmp_price'] ? number_format($item['lmp_price'], 2) : ''; }],
                'AD_Spend_L30' => ['AD Spend L30', function($item) { return number_format($item['AD_Spend_L30'] ?? 0, 2); }],
                'AD_Sales_L30' => ['AD Sales L30', function($item) { return number_format($item['AD_Sales_L30'] ?? 0, 2); }],
                'AD_Units_L30' => ['AD Units L30', function($item) { return $item['AD_Units_L30'] ?? 0; }],
                // AD% is already a percent (channel Ads%). TacosL30 is still a ratio.
                'AD%' => ['AD%', function($item) { return number_format((float) ($item['AD%'] ?? 0), 2); }],
                'TacosL30' => ['TACOS L30', function($item) { return number_format(($item['TacosL30'] ?? 0) * 100, 2); }],
                'T_Sale_l30' => ['Total Sales L30', function($item) { return number_format($item['T_Sale_l30'] ?? 0, 2); }],
                'Total_pft' => ['Total Profit', function($item) { return number_format($item['Total_pft'] ?? 0, 2); }],
                'PFT %' => ['NPFT%', function($item) { return number_format($item['PFT %'] ?? 0, 0); }],
                'ROI%' => ['GROI%', function($item) { return number_format($item['ROI%'] ?? 0, 0); }],
                'GPFT%' => ['GPFT%', function($item) { return number_format($item['GPFT%'] ?? 0, 0); }],
                'views' => ['Views', function($item) { return $item['views'] ?? 0; }],
                'nr_req' => ['NR/REQ', function($item) { return $item['nr_req'] ?? ''; }],
                'SPRICE' => ['SPRICE', function ($item) use ($paintedSprice) {
                    $price = $paintedSprice($item);

                    return ($price > 0) ? number_format($price, 2) : '';
                }],
                'NROI' => ['NROI%', function ($item) use ($spriceService, $channelAdsPct, $fmtPct) {
                    $price = (float) ($item['eBay Price'] ?? 0);
                    $pcts = $spriceService->paintedPercentsFromSprice($item, $price, $channelAdsPct);

                    return $fmtPct($pcts['snroi']);
                }],
                'SPFT' => ['SNPFT%', function ($item) use ($spriceService, $channelAdsPct, $paintedSprice, $fmtPct) {
                    $pcts = $spriceService->paintedPercentsFromSprice($item, $paintedSprice($item), $channelAdsPct);

                    return $fmtPct($pcts['snpft']);
                }],
                'SROI' => ['SNROI%', function ($item) use ($spriceService, $channelAdsPct, $paintedSprice, $fmtPct) {
                    $pcts = $spriceService->paintedPercentsFromSprice($item, $paintedSprice($item), $channelAdsPct);

                    return $fmtPct($pcts['snroi']);
                }],
                'SGROI' => ['SGROI%', function ($item) use ($spriceService, $channelAdsPct, $paintedSprice, $fmtPct) {
                    $pcts = $spriceService->paintedPercentsFromSprice($item, $paintedSprice($item), $channelAdsPct);

                    return $fmtPct($pcts['sgroi']);
                }],
                'SGPFT' => ['SGPFT%', function ($item) use ($spriceService, $channelAdsPct, $paintedSprice, $fmtPct) {
                    $pcts = $spriceService->paintedPercentsFromSprice($item, $paintedSprice($item), $channelAdsPct);

                    return $fmtPct($pcts['sgpft']);
                }],
                'SCVR' => ['SCVR', function($item) { return number_format($item['SCVR'] ?? 0, 1); }],
                'kw_spend_L30' => ['KW Spend L30', function($item) { return number_format($item['kw_spend_L30'] ?? 0, 2); }],
                'pmt_spend_L30' => ['PMT Spend L30', function($item) { return number_format($item['pmt_spend_L30'] ?? 0, 2); }],
            ];

            // If no columns selected, export all
            if (empty($selectedColumns)) {
                $selectedColumns = array_keys($columnMap);
            }

            // Header labels sent by the page (field => title) for columns that have no special formatter above.
            $labels = [];
            if ($request->has('labels')) {
                $labels = json_decode((string) $request->input('labels'), true) ?: [];
            }

            // Selected columns in the order the page sent them. A field with its own formatter in $columnMap uses it;
            // every other field on the page is exported as its raw value, so no selected column is dropped.
            $selectedColumnMap = [];
            foreach ($selectedColumns as $field) {
                $field = (string) $field;
                if ($field === '' || isset($selectedColumnMap[$field])) {
                    continue;
                }
                if (isset($columnMap[$field])) {
                    $selectedColumnMap[$field] = $columnMap[$field];
                    continue;
                }
                $header = trim((string) ($labels[$field] ?? '')) ?: $field;
                $selectedColumnMap[$field] = [$header, function ($item) use ($field) {
                    $value = $item[$field] ?? '';
                    if (is_bool($value)) {
                        return $value ? 'Yes' : 'No';
                    }
                    if (is_array($value) || is_object($value)) {
                        return json_encode($value, JSON_UNESCAPED_UNICODE);
                    }

                    return $value ?? '';
                }];
            }

            // Set headers for CSV download
            $fileName = 'eBay_Pricing_Data_' . date('Y-m-d_H-i-s') . '.csv';
            
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment;filename="' . $fileName . '"');
            header('Cache-Control: max-age=0');

            // Open output stream
            $output = fopen('php://output', 'w');

            // Add BOM for UTF-8
            fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

            // Header Row (only selected columns)
            $headers = array_column($selectedColumnMap, 0);
            fputcsv($output, $headers);

            // Data Rows
            foreach ($ebayData as $item) {
                $item = (array) $item;
                $row = [];
                
                foreach ($selectedColumnMap as $extractor) {
                    $row[] = $extractor[1]($item);
                }
                
                fputcsv($output, $row);
            }

            fclose($output);
            exit;
        } catch (\Exception $e) {
            Log::error('Error exporting eBay pricing data: ' . $e->getMessage());
            return back()->with('error', 'Failed to export data: ' . $e->getMessage());
        }
    }

    /**
     * Daily snapshot series for eBay 1 summary badges (amazon_channel_summary_data.channel = ebay).
     * avg_l30_view = round(total_views / 30) — average daily L30 views.
     */
    public function getEbayBadgeChartData(Request $request)
    {
        try {
            $metric = $request->input('metric', 'avg_l30_view');
            $days = intval($request->input('days', 30));

            $allowedMetrics = [
                'zero_sold_count',
                'sold_count',
                'total_sales_amt',
                'total_ebay_l30', // Qty
                'gpft_percent',
                'groi_percent',
                'tcos_percent', // Ads%
                'npft_percent',
                'nroi_percent',
                'cvr_percent',
                'total_views',
                'avg_l30_view',
                'avg_l7_views',
                'missing_count', // M L
                'dil_ov_percent',
                'dil_eb1_percent',
                'lmp_missing_count',
                'y_spend',
                'y_ads_percent',
                ...self::EBAY_BLOCK_BADGE_METRICS,
            ];

            if (! in_array($metric, $allowedMetrics, true)) {
                return response()->json(['success' => false, 'message' => 'Invalid metric'], 400);
            }

            // CVR / Views badges use E Stock > 0 listing views (collapse-guarded).
            // amazon_channel_summary_data still stores the older INV>0+REQ sum (~2×).
            if ($metric === 'cvr_percent') {
                return response()->json([
                    'success' => true,
                    'data' => $this->ebay1CvrChartSeries($days),
                    'metric' => $metric,
                ]);
            }
            if ($metric === 'total_views' || $metric === 'avg_l30_view') {
                return response()->json([
                    'success' => true,
                    'data' => $this->ebay1ViewsChartSeries($days, $metric === 'avg_l30_view'),
                    'metric' => $metric,
                ]);
            }

            $query = AmazonChannelSummary::where('channel', 'ebay')
                ->orderBy('snapshot_date', 'asc');

            $dilMetrics = ['dil_ov_percent', 'dil_eb1_percent'];
            // Dil Ov / Dil EB1: always load from the first saved day (no empty-day padding).
            if ($days > 0 && ! in_array($metric, $dilMetrics, true)) {
                // Inclusive window: 30 days = today + 29 prior days (not 31).
                $query->where('snapshot_date', '>=', now()->subDays(max(0, $days - 1))->toDateString());
            }

            $rows = $query->get();

            // Sales / Qty / profit % switched to real-orders L30 on 2026-07-30.
            // Older amazon_channel_summary_data rows still store Σ T_Sale_l30 (~2×).
            $ordersSwitchDate = '2026-07-30';
            $ordersBackedMetrics = [
                'total_sales_amt', 'total_ebay_l30', 'gpft_percent', 'groi_percent',
                'nroi_percent', 'npft_percent', 'tcos_percent',
            ];
            $mdmByDate = [];
            if (in_array($metric, $ordersBackedMetrics, true) && Schema::hasTable('marketplace_daily_metrics')) {
                $from = $days > 0
                    ? now()->subDays(max(0, $days - 1))->toDateString()
                    : null;
                $mdmQ = DB::table('marketplace_daily_metrics')->where('channel', 'eBay');
                if ($from) {
                    $mdmQ->where('date', '>=', $from);
                }
                foreach ($mdmQ->get() as $m) {
                    $mdmByDate[Carbon::parse($m->date)->toDateString()] = $m;
                }
            }

            $postSwitchVals = [];
            foreach ($rows as $row) {
                $sd = $row->snapshot_date;
                $d = $sd instanceof \DateTimeInterface
                    ? $sd->format('Y-m-d')
                    : date('Y-m-d', strtotime((string) $sd));
                if ($d < $ordersSwitchDate) {
                    continue;
                }
                $s = is_array($row->summary_data)
                    ? $row->summary_data
                    : (json_decode($row->summary_data ?? '{}', true) ?: []);
                $postSwitchVals[] = floatval($s[$metric] ?? 0);
            }
            $trusted = array_values(array_filter($postSwitchVals, fn ($v) => $v > 0));
            sort($trusted);
            $baseline = $trusted !== []
                ? $trusted[(int) floor((count($trusted) - 1) / 2)]
                : 0.0;

            $chartData = $rows->map(function ($row) use ($metric, $ordersSwitchDate, $ordersBackedMetrics, $mdmByDate, $baseline) {
                $summary = is_array($row->summary_data)
                    ? $row->summary_data
                    : (json_decode($row->summary_data ?? '{}', true) ?: []);
                $totalViews = floatval($summary['total_views'] ?? 0);

                if ($metric === 'avg_l30_view') {
                    $raw = array_key_exists('avg_l30_view', $summary)
                        ? $summary['avg_l30_view']
                        : round($totalViews / 30);
                } elseif ($metric === 'npft_percent') {
                    // Derive when older snapshots lack npft_percent
                    $raw = array_key_exists('npft_percent', $summary)
                        ? $summary['npft_percent']
                        : (floatval($summary['gpft_percent'] ?? 0) - floatval($summary['tcos_percent'] ?? 0));
                } else {
                    $raw = $summary[$metric] ?? 0;
                }

                if (in_array($metric, ['dil_ov_percent', 'dil_eb1_percent'], true)) {
                    if (! array_key_exists($metric, $summary) || floatval($raw) <= 0) {
                        return null;
                    }
                }
                // Older snapshots have no LMP M. key. Do not plot those days as 0.
                if ($metric === 'lmp_missing_count' && ! array_key_exists('lmp_missing_count', $summary)) {
                    return null;
                }
                // Y Spend / Y Ads% start the day they are first saved. Do not plot older days as 0.
                if (in_array($metric, ['y_spend', 'y_ads_percent'], true) && ! array_key_exists($metric, $summary)) {
                    return null;
                }
                // Grouped-block badges (Y Sales, Ads sales, ACOS, Projected, alert counts) also start when first saved.
                if (in_array($metric, self::EBAY_BLOCK_BADGE_METRICS, true) && ! array_key_exists($metric, $summary)) {
                    return null;
                }

                $sd = $row->snapshot_date;
                $captureYmd = '';
                if ($sd) {
                    $captureYmd = $sd instanceof \DateTimeInterface
                        ? $sd->format('Y-m-d')
                        : date('Y-m-d', strtotime((string) $sd));
                }
                $asOf = $captureYmd !== ''
                    ? $this->ebay1ChartAsOfLabel($captureYmd)
                    : ['date' => '', 'full_date' => ''];
                $dateStr = $asOf['date'];
                $fullDate = $asOf['full_date'];
                $snapshotYmd = $captureYmd;

                $usedOrders = (($summary['sales_source'] ?? '') === 'orders_l30');
                $preSwitch = $snapshotYmd !== '' && $snapshotYmd < $ordersSwitchDate;
                if (in_array($metric, $ordersBackedMetrics, true)) {
                    $mdmVal = $this->ebay1MetricFromMarketplaceDaily($mdmByDate[$snapshotYmd] ?? $mdmByDate[$fullDate] ?? null, $metric);
                    if ($mdmVal !== null && $mdmVal > 0) {
                        $raw = $mdmVal;
                    }
                    // Drop pre-switch T_Sale_l30 / ebay_metrics figures (~2× real orders).
                    if ($preSwitch && ! $usedOrders && $baseline > 0 && (float) $raw > ($baseline * 1.35)) {
                        return null;
                    }
                    if ($preSwitch && ! $usedOrders && ($mdmVal === null || $mdmVal <= 0) && $baseline > 0) {
                        return null;
                    }
                }

                return [
                    'date' => $dateStr,
                    'full_date' => $fullDate,
                    'value' => floatval($raw ?? 0),
                ];
            })->filter()->values()->toArray();

            if ($days > 0 && count($chartData) > $days) {
                $chartData = array_slice($chartData, -$days);
            }

            return response()->json(['success' => true, 'data' => $chartData, 'metric' => $metric]);
        } catch (\Exception $e) {
            Log::error('getEbayBadgeChartData error: ' . $e->getMessage());

            return response()->json(['success' => false, 'message' => 'Error fetching chart data'], 500);
        }
    }

    /**
     * Daily item qty from real eBay orders (L30 + L60), same exclusions as /ebay/daily-sales:
     * skip CANCELED and FULLY_REFUNDED. Keyed by Pacific calendar date.
     */
    private function ebay1DailyOrderQtyByDate(): array
    {
        $tz = 'America/Los_Angeles';
        $daily = [];
        if (! Schema::hasTable('ebay_orders') || ! Schema::hasTable('ebay_order_items')) {
            return $daily;
        }

        $orders = \App\Models\EbayOrder::with('items')
            ->whereIn('period', ['l30', 'l60'])
            ->get();

        foreach ($orders as $order) {
            $raw = is_array($order->raw_data)
                ? $order->raw_data
                : json_decode((string) $order->raw_data, true);
            if (is_array($raw)) {
                $cancelState = $raw['cancelStatus']['cancelState'] ?? '';
                $paymentStatus = $raw['orderPaymentStatus'] ?? '';
                if ($cancelState === 'CANCELED' || $paymentStatus === 'FULLY_REFUNDED') {
                    continue;
                }
            }
            $created = (is_array($raw) ? ($raw['creationDate'] ?? null) : null) ?: $order->order_date;
            if (! $created) {
                continue;
            }
            $day = Carbon::parse($created)->setTimezone($tz)->toDateString();
            $qty = 0;
            foreach ($order->items as $item) {
                $qty += (int) ($item->quantity ?? 0);
            }
            if ($qty > 0) {
                $daily[$day] = ($daily[$day] ?? 0) + $qty;
            }
        }

        return $daily;
    }

    /**
     * Daily sold qty for one SKU (Pacific day), same cancel/refund exclusions as channel totals.
     *
     * @return array<string, int> keyed by Y-m-d
     */
    private function ebay1SkuDailyOrderQty(string $skuNorm): array
    {
        $tz = 'America/Los_Angeles';
        $daily = [];
        if ($skuNorm === '' || ! Schema::hasTable('ebay_orders') || ! Schema::hasTable('ebay_order_items')) {
            return $daily;
        }

        $rows = DB::table('ebay_order_items as i')
            ->join('ebay_orders as o', 'o.id', '=', 'i.ebay_order_id')
            ->whereRaw('UPPER(TRIM(i.sku)) = ?', [$skuNorm])
            ->whereIn('o.period', ['l30', 'l60'])
            ->get(['i.quantity', 'o.order_date', 'o.raw_data']);

        foreach ($rows as $row) {
            $raw = is_array($row->raw_data)
                ? $row->raw_data
                : json_decode((string) $row->raw_data, true);
            if (is_array($raw)) {
                $cancelState = $raw['cancelStatus']['cancelState'] ?? '';
                $paymentStatus = $raw['orderPaymentStatus'] ?? '';
                if ($cancelState === 'CANCELED' || $paymentStatus === 'FULLY_REFUNDED') {
                    continue;
                }
            }
            $created = (is_array($raw) ? ($raw['creationDate'] ?? null) : null) ?: $row->order_date;
            if (! $created) {
                continue;
            }
            $day = Carbon::parse($created)->setTimezone($tz)->toDateString();
            $qty = (int) ($row->quantity ?? 0);
            if ($qty > 0) {
                $daily[$day] = ($daily[$day] ?? 0) + $qty;
            }
        }

        return $daily;
    }

    /**
     * Rewrite SKU chart CVR with the same formula as the CVR 30 column:
     * rolling L30 order qty ÷ listing views. Live ebay_metrics views are the
     * trusted denominator (what the table uses). Snapshot views are kept only
     * when they stay in band vs live — a lone collapsed snapshot (e.g. 18 vs
     * live 106) must not produce a 27% chart against a 4.7% table.
     *
     * @param  array<string, array<string, mixed>>  $dataByDate
     */
    private function ebay1ApplySkuOrderCvr(array &$dataByDate, string $skuNorm, string $asOfEnd): void
    {
        $dailyQty = $this->ebay1SkuDailyOrderQty($skuNorm);
        $live = EbayMetric::query()
            ->whereRaw('UPPER(TRIM(sku)) = ?', [$skuNorm])
            ->first();
        $liveViews = $live ? (int) ($live->views ?? 0) : 0;
        $liveL30 = $live ? (int) ($live->ebay_l30 ?? 0) : 0;

        $trustedViews = $liveViews;
        if ($trustedViews <= 0) {
            foreach ($dataByDate as $row) {
                $v = (int) ($row['views'] ?? 0);
                if ($v > 0) {
                    $trustedViews = $v;
                    break;
                }
            }
        }

        foreach ($dataByDate as $dateKey => &$row) {
            $qty = $this->ebay1RollingL30OrderQty($dailyQty, $dateKey);
            $snapViews = (int) ($row['views'] ?? 0);
            $views = $trustedViews;
            if ($snapViews > 0 && $trustedViews > 0
                && ! ChannelMasterViewsGuard::isUnstable((float) $snapViews, (float) $trustedViews)) {
                $views = $snapViews;
            } elseif ($snapViews > 0 && $trustedViews <= 0) {
                $views = $snapViews;
            }
            if ($dateKey === $asOfEnd && $liveViews > 0) {
                $views = $liveViews;
                $qty = $liveL30;
            }
            if ($views > 0) {
                $row['cvr_percent'] = round(($qty / $views) * 100, 2);
                $row['ebay_l30'] = $qty;
                $row['views'] = $views;
            }
        }
        unset($row);
    }

    /**
     * After the last collected price snapshot, use the live table price
     * (same as the Price column). Avoids a 3-week stale plateau then a
     * last-day cliff when ebay:collect-metrics has not run.
     *
     * @param  array<string, array<string, mixed>>  $dataByDate
     */
    private function ebay1ApplySkuLivePrice(array &$dataByDate, string $skuNorm, string $asOfEnd, ?string $lastSnapAsOf): void
    {
        $live = EbayMetric::query()
            ->whereRaw('UPPER(TRIM(sku)) = ?', [$skuNorm])
            ->first();
        $livePrice = $live ? round((float) ($live->ebay_price ?? 0), 2) : 0.0;
        if ($livePrice <= 0) {
            return;
        }

        foreach ($dataByDate as $dateKey => &$row) {
            if ($dateKey === $asOfEnd || ($lastSnapAsOf !== null && $dateKey > $lastSnapAsOf)) {
                $row['price'] = $livePrice;
            } elseif ($lastSnapAsOf === null) {
                $row['price'] = $livePrice;
            }
        }
        unset($row);
    }

    /** Rolling L30 qty as of $asOfDate — same window as app:fetch-ebay-orders (asOf − 30 days through asOf). */
    private function ebay1RollingL30OrderQty(array $dailyQty, string $asOfDate): int
    {
        $end = Carbon::parse($asOfDate, 'America/Los_Angeles')->startOfDay();
        $cursor = $end->copy()->subDays(30);
        $sum = 0;
        while ($cursor->lte($end)) {
            $sum += (int) ($dailyQty[$cursor->toDateString()] ?? 0);
            $cursor->addDay();
        }

        return $sum;
    }

    /**
     * Active Channel chart convention: snapshot/capture day D is labeled as
     * the last completed Pacific day (D − 1). Marketplace APIs only close
     * through yesterday PT.
     *
     * @return array{date: string, full_date: string}
     */
    private function ebay1ChartAsOfLabel(string $captureYmd): array
    {
        $asOf = Carbon::parse($captureYmd, 'America/Los_Angeles')->startOfDay()->subDay();

        return [
            'date' => $asOf->format('M d'),
            'full_date' => $asOf->toDateString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{prmt_pct: ?float, cpn_pct: ?float, push_prc: ?float, sprice: ?float}
     */
    private function ebay1PromoFromDaily(array $data): array
    {
        $push = null;
        if (isset($data['push_prc']) && is_numeric($data['push_prc'])) {
            $push = round((float) $data['push_prc'], 2);
        } elseif (isset($data['PUSH_PRC_VALUE']) && is_numeric($data['PUSH_PRC_VALUE'])) {
            $push = round((float) $data['PUSH_PRC_VALUE'], 2);
        }
        $sprice = null;
        if (isset($data['sprice']) && is_numeric($data['sprice']) && (float) $data['sprice'] > 0) {
            $sprice = round((float) $data['sprice'], 2);
        } elseif (isset($data['SPRICE']) && is_numeric($data['SPRICE']) && (float) $data['SPRICE'] > 0) {
            $sprice = round((float) $data['SPRICE'], 2);
        }

        return [
            'prmt_pct' => isset($data['prmt_pct']) && is_numeric($data['prmt_pct'])
                ? round((float) $data['prmt_pct'], 2)
                : null,
            'cpn_pct' => isset($data['cpn_pct']) && is_numeric($data['cpn_pct'])
                ? round((float) $data['cpn_pct'], 2)
                : null,
            'push_prc' => $push,
            'sprice' => $sprice,
        ];
    }

    /**
     * Current PEF promo % / S PRC from ebay_data_view (live overlay for the history graph).
     *
     * @return array{prmt_pct: ?float, cpn_pct: ?float, push_prc: ?float, sprice: ?float}
     */
    private function ebay1LivePromoPercents(string $skuNorm): array
    {
        $empty = ['prmt_pct' => null, 'cpn_pct' => null, 'push_prc' => null, 'sprice' => null];
        try {
            $row = EbayDataView::query()->whereRaw('UPPER(TRIM(sku)) = ?', [$skuNorm])->first();
            if (! $row) {
                return $empty;
            }
            $val = is_array($row->value)
                ? $row->value
                : (json_decode($row->value ?? '{}', true) ?: []);
            $sprice = isset($val['SPRICE']) && is_numeric($val['SPRICE']) && (float) $val['SPRICE'] > 0
                ? round((float) $val['SPRICE'], 2)
                : null;

            return [
                'prmt_pct' => isset($val['PEF_PRMT_PCT']) && is_numeric($val['PEF_PRMT_PCT'])
                    ? round((float) $val['PEF_PRMT_PCT'], 2)
                    : null,
                'cpn_pct' => isset($val['PEF_CPN_PCT']) && is_numeric($val['PEF_CPN_PCT'])
                    ? round((float) $val['PEF_CPN_PCT'], 2)
                    : null,
                'push_prc' => isset($val['PUSH_PRC_VALUE']) && is_numeric($val['PUSH_PRC_VALUE'])
                    ? round((float) $val['PUSH_PRC_VALUE'], 2)
                    : null,
                'sprice' => $sprice,
            ];
        } catch (\Throwable $e) {
            return $empty;
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $dataByDate
     */
    private function ebay1OverlayLivePromo(array &$dataByDate, string $skuNorm, string $asOfEnd): void
    {
        $live = $this->ebay1LivePromoPercents($skuNorm);
        if ($live['prmt_pct'] === null && $live['cpn_pct'] === null && $live['push_prc'] === null && $live['sprice'] === null) {
            return;
        }
        if (! isset($dataByDate[$asOfEnd])) {
            return;
        }
        if ($live['prmt_pct'] !== null) {
            $dataByDate[$asOfEnd]['prmt_pct'] = $live['prmt_pct'];
        }
        if ($live['cpn_pct'] !== null) {
            $dataByDate[$asOfEnd]['cpn_pct'] = $live['cpn_pct'];
        }
        if ($live['push_prc'] !== null) {
            $dataByDate[$asOfEnd]['push_prc'] = $live['push_prc'];
        }
        if ($live['sprice'] !== null) {
            $dataByDate[$asOfEnd]['sprice'] = $live['sprice'];
        }
    }

    private function syncEbay1DailySprice(string $skuNorm, float $sprice): void
    {
        try {
            $today = Carbon::now('America/Los_Angeles')->toDateString();
            $daily = EbaySkuDailyData::firstOrNew([
                'sku' => $skuNorm,
                'record_date' => $today,
            ]);
            $payload = is_array($daily->daily_data) ? $daily->daily_data : [];
            $payload['sprice'] = round($sprice, 2);
            $daily->daily_data = $payload;
            $daily->save();
        } catch (\Throwable $e) {
            Log::warning('Could not sync eBay1 S PRC to daily history', [
                'sku' => $skuNorm,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Daily E Stock > 0 views + rolling L30 qty, collapse-carried.
     *
     * @return list<array{date: string, full_date: string, views: float, qty: float}>
     */
    private function ebay1GuardedDailyViews(int $days): array
    {
        $tz = 'America/Los_Angeles';
        $end = Carbon::now($tz)->startOfDay();
        $start = $days > 0 ? $end->copy()->subDays(max(0, $days - 1)) : null;
        $lookback = $start ? $start->copy()->subDays(14)->toDateString() : null;

        $viewsByDate = $this->ebay1CvrViewsByDate($lookback);
        $dailyQty = $this->ebay1DailyOrderQtyByDate();
        $liveQty = (float) ($this->fetchEbayL30OrdersAggregate()['qty'] ?? 0);

        if ($days <= 0) {
            $keys = array_keys($viewsByDate);
            sort($keys);
            if ($keys === []) {
                return [];
            }
            $cursor = Carbon::parse($keys[0], $tz)->startOfDay();
            $end = Carbon::parse(end($keys), $tz)->startOfDay();
            $windowStart = $cursor->toDateString();
        } else {
            $cursor = $start->copy();
            $windowStart = $start->toDateString();
        }

        $carryViews = null;
        $carryQty = null;
        foreach ($viewsByDate as $d => $v) {
            if ($d < $windowStart && $v > 0) {
                $carryViews = $v;
            }
        }

        $todayKey = $end->toDateString();
        $out = [];
        while ($cursor->lte($end)) {
            $key = $cursor->toDateString();
            $qty = ($key === $todayKey && $liveQty > 0)
                ? $liveQty
                : $this->ebay1RollingL30OrderQty($dailyQty, $key);
            $dayViews = $viewsByDate[$key] ?? null;
            if ($dayViews !== null && $dayViews > 0) {
                if ($carryViews !== null && ChannelMasterViewsGuard::isUnstable((float) $dayViews, $carryViews, (float) $qty, $carryQty ?? 0.0)) {
                    $dayViews = $carryViews;
                } else {
                    $carryViews = $dayViews;
                    $carryQty = (float) $qty;
                }
            }
            $useViews = $dayViews ?: $carryViews;
            if ($useViews && $useViews > 0) {
                $asOf = $this->ebay1ChartAsOfLabel($key);
                $out[] = [
                    'date' => $asOf['date'],
                    'full_date' => $asOf['full_date'],
                    'views' => (float) $useViews,
                    'qty' => (float) $qty,
                ];
            }
            $cursor->addDay();
        }

        return $out;
    }

    /**
     * eBay 1 CVR% history — same formula as the live badge and /all-marketplace-master:
     *   (real orders L30 qty) ÷ (E Stock > 0 listing views) × 100
     */
    private function ebay1CvrChartSeries(int $days): array
    {
        $out = [];
        foreach ($this->ebay1GuardedDailyViews($days) as $row) {
            if ($row['qty'] <= 0 || $row['views'] <= 0) {
                continue;
            }
            $out[] = [
                'date' => $row['date'],
                'full_date' => $row['full_date'],
                'value' => round(($row['qty'] / $row['views']) * 100, 1),
            ];
        }

        return $out;
    }

    /**
     * Views (or average daily L30 views) on the same guarded E Stock series as CVR.
     */
    private function ebay1ViewsChartSeries(int $days, bool $asDailyAvg = false): array
    {
        $out = [];
        foreach ($this->ebay1GuardedDailyViews($days) as $row) {
            $out[] = [
                'date' => $row['date'],
                'full_date' => $row['full_date'],
                'value' => $asDailyAvg
                    ? (int) round($row['views'] / 30)
                    : (float) $row['views'],
            ];
        }

        return $out;
    }

    /**
     * Listing views for CVR: channel_master (E Stock > 0 / REQ, collapse-repaired)
     * first, then amazon_channel_summary gaps.
     *
     * @return array<string, float> keyed by Y-m-d
     */
    private function ebay1CvrViewsByDate(?string $fromDate = null): array
    {
        $views = [];

        $masterQ = ChannelMasterSummary::query()
            ->where('channel', 'ebay')
            ->orderBy('snapshot_date');
        if ($fromDate) {
            $masterQ->whereDate('snapshot_date', '>=', $fromDate);
        }
        foreach ($masterQ->get() as $row) {
            $sd = ChannelMasterSummary::decodeSummaryData($row->summary_data ?? []);
            $v = (float) ($sd['total_views'] ?? 0);
            if ($v <= 0) {
                continue;
            }
            $d = $row->snapshot_date instanceof \DateTimeInterface
                ? $row->snapshot_date->format('Y-m-d')
                : date('Y-m-d', strtotime((string) $row->snapshot_date));
            $views[$d] = $v;
        }

        $snapQ = AmazonChannelSummary::where('channel', 'ebay')->orderBy('snapshot_date');
        if ($fromDate) {
            $snapQ->where('snapshot_date', '>=', $fromDate);
        }
        foreach ($snapQ->get() as $row) {
            $s = is_array($row->summary_data)
                ? $row->summary_data
                : (json_decode($row->summary_data ?? '{}', true) ?: []);
            $v = (float) ($s['total_views'] ?? 0);
            $d = $row->snapshot_date instanceof \DateTimeInterface
                ? $row->snapshot_date->format('Y-m-d')
                : date('Y-m-d', strtotime((string) $row->snapshot_date));
            if ($v <= 0 || isset($views[$d])) {
                continue;
            }
            // Skip the older INV>0+REQ tabulator sum (~2× E Stock views).
            $prior = 0.0;
            foreach ($views as $pd => $pv) {
                if ($pd < $d && $pv > 0) {
                    $prior = $pv;
                }
            }
            if ($prior > 0 && $v > $prior * 1.35) {
                continue;
            }
            $views[$d] = $v;
        }

        ksort($views);

        return $views;
    }

    /** Map marketplace_daily_metrics (channel eBay) onto tabulator badge chart keys. */
    private function ebay1MetricFromMarketplaceDaily($row, string $metric): ?float
    {
        if (! $row) {
            return null;
        }
        $map = [
            'total_sales_amt' => (float) ($row->total_sales ?? $row->l30_sales ?? 0),
            'total_ebay_l30' => (float) ($row->total_quantity ?? 0),
            'gpft_percent' => (float) ($row->pft_percentage ?? 0),
            'groi_percent' => (float) ($row->roi_percentage ?? 0),
            'tcos_percent' => (float) ($row->tacos_percentage ?? $row->ads_percentage ?? 0),
            'nroi_percent' => (float) ($row->n_roi ?? 0),
            'npft_percent' => (float) ($row->n_pft ?? 0),
        ];

        return array_key_exists($metric, $map) ? $map[$metric] : null;
    }

    /**
     * Previous-day eBay summary metrics for 3-color trend dots on summary badges.
     */
    public function getEbayBadgePrevDay(Request $request)
    {
        try {
            $today = now('America/Los_Angeles')->toDateString();
            $row = AmazonChannelSummary::where('channel', 'ebay')
                ->where('snapshot_date', '<', $today)
                ->orderBy('snapshot_date', 'desc')
                ->first();

            if (! $row) {
                return response()->json(['success' => true, 'date' => null, 'metrics' => null]);
            }

            $s = is_array($row->summary_data)
                ? $row->summary_data
                : (json_decode($row->summary_data ?? '{}', true) ?: []);

            $gpft = floatval($s['gpft_percent'] ?? 0);
            $tcos = floatval($s['tcos_percent'] ?? 0);
            $npft = array_key_exists('npft_percent', $s)
                ? floatval($s['npft_percent'])
                : ($gpft - $tcos);

            $prevDate = Carbon::parse($row->snapshot_date)->toDateString();
            $prevQty = $this->ebay1RollingL30OrderQty($this->ebay1DailyOrderQtyByDate(), $prevDate);
            $viewsByDate = $this->ebay1CvrViewsByDate(Carbon::parse($prevDate)->subDays(14)->toDateString());
            $prevViews = (float) ($viewsByDate[$prevDate] ?? ($s['total_views'] ?? 0));
            $trusted = ChannelMasterViewsGuard::lastTrusted('ebay', $prevDate);
            if ($trusted && ChannelMasterViewsGuard::isCollapsed($prevViews, $trusted['views'], (float) $prevQty, $trusted['qty'])) {
                $prevViews = $trusted['views'];
            }
            $prevCvr = ($prevViews > 0 && $prevQty > 0)
                ? round(($prevQty / $prevViews) * 100, 1)
                : floatval($s['cvr_percent'] ?? 0);

            $metrics = [
                    'zero_sold_count' => floatval($s['zero_sold_count'] ?? 0),
                    'sold_count' => floatval($s['sold_count'] ?? 0),
                    'total_sales_amt' => floatval($s['total_sales_amt'] ?? 0),
                    'total_ebay_l30' => floatval($s['total_ebay_l30'] ?? 0),
                    'gpft_percent' => $gpft,
                    'groi_percent' => floatval($s['groi_percent'] ?? 0),
                    'tcos_percent' => $tcos,
                    'npft_percent' => $npft,
                    'nroi_percent' => floatval($s['nroi_percent'] ?? 0),
                    'cvr_percent' => $prevCvr,
                    'total_views' => $prevViews,
                    'avg_l30_view' => floatval($s['avg_l30_view'] ?? 0),
                    'avg_l7_views' => floatval($s['avg_l7_views'] ?? 0),
                    'missing_count' => floatval($s['missing_count'] ?? 0),
                    'dil_ov_percent' => floatval($s['dil_ov_percent'] ?? 0),
                    'dil_eb1_percent' => floatval($s['dil_eb1_percent'] ?? 0),
                    'lmp_missing_count' => array_key_exists('lmp_missing_count', $s)
                        ? floatval($s['lmp_missing_count'])
                        : null,
                    // Without these two the Y Spend / Y Ads% badge dots never had a prior day and stayed grey.
                    // Snapshots saved before they were stored have no key: null keeps the dot grey.
                    'y_spend' => array_key_exists('y_spend', $s) ? floatval($s['y_spend']) : null,
                    'y_ads_percent' => array_key_exists('y_ads_percent', $s) ? floatval($s['y_ads_percent']) : null,
            ];
            foreach (self::EBAY_BLOCK_BADGE_METRICS as $blockKey) {
                $metrics[$blockKey] = (array_key_exists($blockKey, $s) && is_numeric($s[$blockKey]))
                    ? floatval($s[$blockKey])
                    : null;
            }

            // The history chart swaps the saved snapshot value for the real-orders figure of that day
            // (marketplace_daily_metrics). The badge dot has to compare against the same number, or the
            // dot colour and the chart colour disagree for Sales / Qty / GPFT / GROI / Ads% / NPFT / NROI.
            if (Schema::hasTable('marketplace_daily_metrics')) {
                $asOfDate = $this->ebay1ChartAsOfLabel($prevDate)['full_date'];
                $mdmRows = DB::table('marketplace_daily_metrics')
                    ->where('channel', 'eBay')
                    ->whereIn('date', [$prevDate, $asOfDate])
                    ->get();
                $mdmByDate = [];
                foreach ($mdmRows as $m) {
                    $mdmByDate[Carbon::parse($m->date)->toDateString()] = $m;
                }
                $mdm = $mdmByDate[$prevDate] ?? $mdmByDate[$asOfDate] ?? null;
                foreach (['total_sales_amt', 'total_ebay_l30', 'gpft_percent', 'groi_percent', 'nroi_percent', 'npft_percent', 'tcos_percent'] as $key) {
                    $val = $this->ebay1MetricFromMarketplaceDaily($mdm, $key);
                    if ($val !== null && $val > 0) {
                        $metrics[$key] = $val;
                    }
                }
            }

            return response()->json([
                'success' => true,
                'date' => $prevDate,
                'metrics' => $metrics,
            ]);
        } catch (\Throwable $e) {
            Log::error('getEbayBadgePrevDay error: ' . $e->getMessage());

            return response()->json(['success' => false, 'message' => 'Error fetching previous day'], 500);
        }
    }

    public function getMetricsHistory(Request $request)
    {
        $days = (int) $request->input('days', 30); // Default to last 30 days; 0 = lifetime
        $sku = $request->input('sku'); // Optional SKU filter
        $skuNorm = $sku ? strtoupper(trim($sku)) : null;

        // California window, Active Channel as-of: last completed Pacific day (today − 1).
        $tz = 'America/Los_Angeles';
        $todayPt = Carbon::now($tz)->startOfDay();
        $endDate = $todayPt->copy()->subDay();
        if ($days === 0) {
            $startDate = null; // lifetime — no lower bound
        } else {
            if ($days < 7) {
                $days = 7;
            }
            $startDate = $endDate->copy()->subDays($days - 1);
        }

        $dataByDate = []; // Store data by date for filling gaps

        try {
            // Try to use the new table for JSON format data
            $query = EbaySkuDailyData::where('record_date', '<=', $todayPt->toDateString())
                ->orderBy('record_date', 'asc');
            if ($startDate) {
                // Extra lookback so the first window day can inherit the last known CVR/views.
                $query->where('record_date', '>=', $startDate->copy()->subDays(14)->toDateString());
            }

            // If SKU is provided, return data for specific SKU
            if ($skuNorm) {
                $metricsData = (clone $query)->whereRaw('UPPER(TRIM(sku)) = ?', [$skuNorm])->get();

                foreach ($metricsData as $record) {
                    $data = is_array($record->daily_data) ? $record->daily_data : (json_decode($record->daily_data ?? '{}', true) ?: []);
                    $asOf = $this->ebay1ChartAsOfLabel(
                        Carbon::parse($record->record_date, $tz)->toDateString()
                    );
                    $dateKey = $asOf['full_date'];
                    $views = (int) ($data['views'] ?? 0);
                    $ebayL30 = (int) ($data['ebay_l30'] ?? 0);
                    // Same formula as the CVR 30 column: eBay L30 ÷ views × 100
                    $cvr = $views > 0
                        ? round(($ebayL30 / $views) * 100, 2)
                        : round((float) ($data['cvr_percent'] ?? 0), 2);
                    $dataByDate[$dateKey] = array_merge([
                        'date' => $dateKey,
                        'date_formatted' => $asOf['date'],
                        'price' => round((float) ($data['price'] ?? 0), 2),
                        'views' => $views,
                        'l7_views' => (int) ($data['l7_views'] ?? 0),
                        'cvr_percent' => $cvr,
                        'ad_percent' => round((float) ($data['ad_percent'] ?? 0), 2),
                        'ebay_l30' => $ebayL30,
                        'inv' => array_key_exists('inv', $data) && $data['inv'] !== null && $data['inv'] !== ''
                            ? (int) $data['inv']
                            : null,
                        'recorded' => true,
                    ], $this->ebay1PromoFromDaily($data));
                }
            } else {
                // Aggregate data for all SKUs
                $metricsData = $query->get()->groupBy('record_date');

                foreach ($metricsData as $date => $records) {
                    $dateKey = Carbon::parse($date)->format('Y-m-d');

                    // Calculate weighted average price (same as summary badge: price * ebay_l30 / sum ebay_l30)
                    $totalWeightedPrice = 0;
                    $totalL30 = 0;
                    foreach ($records as $record) {
                        $daily = is_array($record->daily_data) ? $record->daily_data : (json_decode($record->daily_data ?? '{}', true) ?: []);
                        $price = floatval($daily['price'] ?? 0);
                        $ebayL30 = floatval($daily['ebay_l30'] ?? 0);
                        $totalWeightedPrice += $price * $ebayL30;
                        $totalL30 += $ebayL30;
                    }
                    $avgPrice = $totalL30 > 0 ? ($totalWeightedPrice / $totalL30) : 0;

                    $dataByDate[$dateKey] = [
                        'date' => $dateKey,
                        'date_formatted' => Carbon::parse($date)->format('M d'),
                        'avg_price' => round($avgPrice, 2),
                        'total_views' => $records->sum(function ($r) {
                            $daily = is_array($r->daily_data) ? $r->daily_data : (json_decode($r->daily_data ?? '{}', true) ?: []);
                            return $daily['views'] ?? 0;
                        }),
                        'avg_cvr_percent' => round($records->avg(function ($r) {
                            $daily = is_array($r->daily_data) ? $r->daily_data : (json_decode($r->daily_data ?? '{}', true) ?: []);
                            $views = (float) ($daily['views'] ?? 0);
                            $ebayL30 = (float) ($daily['ebay_l30'] ?? 0);
                            return $views > 0 ? (($ebayL30 / $views) * 100) : (float) ($daily['cvr_percent'] ?? 0);
                        }), 2),
                        'avg_ad_percent' => round($records->avg(function ($r) {
                            $daily = is_array($r->daily_data) ? $r->daily_data : (json_decode($r->daily_data ?? '{}', true) ?: []);
                            return $daily['ad_percent'] ?? 0;
                        }), 2),
                    ];
                }
            }

            // If no data found in new table, try fallback
            if (empty($dataByDate) && ! $skuNorm) {
                throw new \Exception('No data in new table, trying fallback');
            }

        } catch (\Exception $e) {
            // Fallback: historical rows missing — live overlay below can still return today's point
            Log::info('No eBay daily metrics data available. Historical data will be populated by metrics collection command.');
        }

        // Last real snapshot as-of (before live overlay) — days after this
        // have no collect, so Price must use the live table value, not a
        // 3-week-old carry that cliffs on the last day.
        $lastSnapAsOf = null;
        if ($skuNorm) {
            foreach ($dataByDate as $d => $row) {
                if (! empty($row['recorded']) && (float) ($row['price'] ?? 0) > 0) {
                    $lastSnapAsOf = $d;
                }
            }
        }

        // Overlay live price (and L7 only when it does not cliff) on the last
        // completed Pacific day. Views / CVR stay on the snapshot series —
        // ebay1ApplySkuOrderCvr recomputes them with the same guarded formula.
        if ($skuNorm) {
            $live = EbayMetric::query()
                ->whereRaw('UPPER(TRIM(sku)) = ?', [$skuNorm])
                ->first();
            if ($live) {
                $asOfKey = $endDate->toDateString();
                $existing = $dataByDate[$asOfKey] ?? [];
                $price = round((float) ($live->ebay_price ?? 0), 2);
                $liveL7 = (int) ($live->l7_views ?? 0);
                $prevL7 = (int) ($existing['l7_views'] ?? 0);
                $l7 = $liveL7;
                if ($prevL7 > 0 && $liveL7 > 0
                    && ChannelMasterViewsGuard::isUnstable((float) $liveL7, (float) $prevL7)) {
                    $l7 = $prevL7;
                }

                $livePromo = $this->ebay1LivePromoPercents($skuNorm);
                $dataByDate[$asOfKey] = [
                    'date' => $asOfKey,
                    'date_formatted' => $endDate->format('M d'),
                    'price' => $price,
                    'views' => (int) ($existing['views'] ?? 0),
                    'l7_views' => $l7 > 0 ? $l7 : $prevL7,
                    'cvr_percent' => $existing['cvr_percent'] ?? null,
                    'ad_percent' => round((float) ($existing['ad_percent'] ?? 0), 2),
                    'ebay_l30' => (int) ($existing['ebay_l30'] ?? 0),
                    'recorded' => true,
                    'prmt_pct' => $livePromo['prmt_pct'] ?? ($existing['prmt_pct'] ?? null),
                    'cpn_pct' => $livePromo['cpn_pct'] ?? ($existing['cpn_pct'] ?? null),
                    'push_prc' => $livePromo['push_prc'] ?? ($existing['push_prc'] ?? null),
                    'sprice' => $livePromo['sprice'] ?? ($existing['sprice'] ?? null),
                ];
            }
        }

        // Seed carry-forward from the last snapshot before the window so early L30 days
        // still show the price that existed (instead of blank / $0).
        $carry = null;
        if ($skuNorm && $startDate) {
            $prior = EbaySkuDailyData::query()
                ->whereRaw('UPPER(TRIM(sku)) = ?', [$skuNorm])
                ->where('record_date', '<', $startDate->toDateString())
                ->orderByDesc('record_date')
                ->first();
            if ($prior) {
                $priorData = is_array($prior->daily_data)
                    ? $prior->daily_data
                    : (json_decode($prior->daily_data ?? '{}', true) ?: []);
                $pViews = (int) ($priorData['views'] ?? 0);
                $pL30 = (int) ($priorData['ebay_l30'] ?? 0);
                $priorPrice = round((float) ($priorData['price'] ?? 0), 2);
                // A $0 collect is a failed snapshot, not a real list price.
                if ($priorPrice <= 0) {
                    $older = EbaySkuDailyData::query()
                        ->whereRaw('UPPER(TRIM(sku)) = ?', [$skuNorm])
                        ->where('record_date', '<', Carbon::parse($prior->record_date)->toDateString())
                        ->orderByDesc('record_date')
                        ->limit(90)
                        ->get(['daily_data']);
                    foreach ($older as $old) {
                        $oldData = is_array($old->daily_data)
                            ? $old->daily_data
                            : (json_decode($old->daily_data ?? '{}', true) ?: []);
                        $oldPrice = round((float) ($oldData['price'] ?? 0), 2);
                        if ($oldPrice > 0) {
                            $priorPrice = $oldPrice;
                            break;
                        }
                    }
                }
                $carry = array_merge([
                    'price' => $priorPrice,
                    'views' => $pViews,
                    'l7_views' => (int) ($priorData['l7_views'] ?? 0),
                    'cvr_percent' => $pViews > 0
                        ? round(($pL30 / $pViews) * 100, 2)
                        : round((float) ($priorData['cvr_percent'] ?? 0), 2),
                    'ad_percent' => round((float) ($priorData['ad_percent'] ?? 0), 2),
                    'ebay_l30' => $pL30,
                    'recorded' => false,
                ], $this->ebay1PromoFromDaily($priorData));
            }
        }

        // Build the full requested window day-by-day. Missing collection days inherit the
        // last known daily values (forward-fill) so Price stays continuous — never invent $0 cliffs.
        if ($skuNorm && $startDate) {
            $windowStart = $startDate->toDateString();
            foreach ($dataByDate as $d => $row) {
                if ($d < $windowStart && ! empty($row['recorded'])) {
                    $carry = $row;
                }
            }
            $leadCarry = $carry;
            $lastPrice = ($carry !== null && (float) ($carry['price'] ?? 0) > 0)
                ? (float) $carry['price']
                : null;
            $filled = [];
            $currentDate = $startDate->copy();
            while ($currentDate->lte($endDate)) {
                $dateKey = $currentDate->format('Y-m-d');
                if (isset($dataByDate[$dateKey])) {
                    $row = $dataByDate[$dateKey];
                    $rowPrice = (float) ($row['price'] ?? 0);
                    // Keep the last real price when a collect stored $0 or the day is blank.
                    if ($rowPrice <= 0 && $lastPrice !== null) {
                        $row['price'] = $lastPrice;
                    } elseif ($rowPrice > 0) {
                        $lastPrice = $rowPrice;
                    }
                    $carry = $row;
                    $filled[$dateKey] = $row;
                } elseif ($carry !== null) {
                    $filled[$dateKey] = [
                        'date' => $dateKey,
                        'date_formatted' => $currentDate->format('M d'),
                        'price' => $lastPrice !== null ? $lastPrice : (float) ($carry['price'] ?? 0),
                        'views' => (int) ($carry['views'] ?? 0),
                        'l7_views' => (int) ($carry['l7_views'] ?? 0),
                        'cvr_percent' => $carry['cvr_percent'] !== null
                            ? (float) $carry['cvr_percent']
                            : null,
                        'ad_percent' => (float) ($carry['ad_percent'] ?? 0),
                        'ebay_l30' => (int) ($carry['ebay_l30'] ?? 0),
                        'prmt_pct' => $carry['prmt_pct'] ?? null,
                        'cpn_pct' => $carry['cpn_pct'] ?? null,
                        'push_prc' => $carry['push_prc'] ?? null,
                        'sprice' => $carry['sprice'] ?? null,
                        'recorded' => false,
                    ];
                }
                $currentDate->addDay();
            }
            $dataByDate = $filled;
            // Leading holes: inherit the pre-window snapshot only — never the
            // live last-day price (that painted $19.67 onto Jul 16).
            $cursor = $startDate->copy();
            while ($cursor->lte($endDate)) {
                $dateKey = $cursor->format('Y-m-d');
                if (! isset($dataByDate[$dateKey]) && $leadCarry !== null) {
                    $leadPrice = (float) ($leadCarry['price'] ?? 0);
                    $dataByDate[$dateKey] = [
                        'date' => $dateKey,
                        'date_formatted' => $cursor->format('M d'),
                        'price' => $leadPrice > 0 ? $leadPrice : 0,
                        'views' => (int) ($leadCarry['views'] ?? 0),
                        'l7_views' => (int) ($leadCarry['l7_views'] ?? 0),
                        'cvr_percent' => $leadCarry['cvr_percent'] !== null
                            ? (float) $leadCarry['cvr_percent']
                            : null,
                        'ad_percent' => (float) ($leadCarry['ad_percent'] ?? 0),
                        'ebay_l30' => (int) ($leadCarry['ebay_l30'] ?? 0),
                        'prmt_pct' => $leadCarry['prmt_pct'] ?? null,
                        'cpn_pct' => $leadCarry['cpn_pct'] ?? null,
                        'push_prc' => $leadCarry['push_prc'] ?? null,
                        'sprice' => $leadCarry['sprice'] ?? null,
                        'recorded' => false,
                    ];
                }
                $cursor->addDay();
            }
            $this->ebay1ApplySkuOrderCvr($dataByDate, $skuNorm, $endDate->toDateString());
            $this->ebay1ApplySkuLivePrice($dataByDate, $skuNorm, $endDate->toDateString(), $lastSnapAsOf);
        } elseif (! empty($dataByDate) && $startDate) {
            // Aggregate (no SKU) — fill interior gaps only, still no $0 invent for avg_price
            $realKeys = array_keys($dataByDate);
            sort($realKeys);
            $fillStart = Carbon::parse($realKeys[0], 'America/Los_Angeles')->startOfDay();
            $fillEnd = Carbon::parse($realKeys[count($realKeys) - 1], 'America/Los_Angeles')->startOfDay();
            if ($fillStart->lt($startDate)) {
                $fillStart = $startDate->copy();
            }
            if ($fillEnd->gt($endDate)) {
                $fillEnd = $endDate->copy();
            }
            $carryAgg = null;
            $currentDate = $fillStart->copy();
            $filledAgg = [];
            while ($currentDate->lte($fillEnd)) {
                $dateKey = $currentDate->format('Y-m-d');
                if (isset($dataByDate[$dateKey])) {
                    $carryAgg = $dataByDate[$dateKey];
                    $filledAgg[$dateKey] = $dataByDate[$dateKey];
                } elseif ($carryAgg !== null) {
                    $filledAgg[$dateKey] = [
                        'date' => $dateKey,
                        'date_formatted' => $currentDate->format('M d'),
                        'avg_price' => (float) ($carryAgg['avg_price'] ?? 0),
                        'total_views' => (int) ($carryAgg['total_views'] ?? 0),
                        'avg_cvr_percent' => (float) ($carryAgg['avg_cvr_percent'] ?? 0),
                        'avg_ad_percent' => (float) ($carryAgg['avg_ad_percent'] ?? 0),
                    ];
                }
                $currentDate->addDay();
            }
            $dataByDate = $filledAgg;
        }

        if ($skuNorm) {
            $this->ebay1OverlayLivePromo($dataByDate, $skuNorm, $endDate->toDateString());
            $this->ebayFillSkuInvOnHistory($dataByDate, $skuNorm, $startDate, $todayPt);
        }

        // Sort by date and convert to array
        ksort($dataByDate);
        $chartData = array_values($dataByDate);

        return response()->json($chartData);
    }

    /**
     * INV chart needs a count on every day. Daily eBay snapshots can miss INV,
     * so fill from Shopify inventory history and pin today to live Shopify INV.
     *
     * @param  array<string, array<string, mixed>>  $dataByDate
     */
    private function ebayFillSkuInvOnHistory(array &$dataByDate, string $skuNorm, ?Carbon $startDate, Carbon $todayPt): void
    {
        $skuKey = ShopifySku::normalizeSkuForShopifyLookup($skuNorm) ?: $skuNorm;
        $liveInv = $this->ebayCurrentShopifyInvForSku($skuNorm);
        $histStart = $startDate ? $startDate->copy() : $todayPt->copy()->subDays(29);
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
                ->whereBetween('snapshot_date', [$histStart->toDateString(), $todayPt->toDateString()])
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

        $todayKey = $todayPt->toDateString();
        $currentDate = $histStart->copy();
        while ($currentDate->lte($todayPt)) {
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
                        'date_formatted' => $currentDate->format('M d'),
                        'price' => null,
                        'views' => 0,
                        'l7_views' => 0,
                        'cvr_percent' => 0,
                        'ad_percent' => 0,
                        'ebay_l30' => 0,
                        'inv' => $inv,
                        'recorded' => $dateKey === $todayKey,
                    ];
                } else {
                    $dataByDate[$dateKey]['inv'] = $inv;
                }
            }

            $currentDate->addDay();
        }
    }

    private function ebayCurrentShopifyInvForSku(string $skuNorm): ?int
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

    /**
     * @param  array<string, mixed>  $item
     */
    private function ebay1LivePriceFromGetItem(array $item, string $sku): ?float
    {
        return EbayGetItemPrice::fromItem($item, $sku);
    }

    private function ebay1ParseMoney(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_numeric($raw)) {
            $n = round((float) $raw, 2);

            return $n > 0 ? $n : null;
        }
        if (is_array($raw)) {
            foreach (['@content', '#text', '_', 'value', 'Value'] as $key) {
                if (isset($raw[$key]) && is_numeric($raw[$key])) {
                    $n = round((float) $raw[$key], 2);

                    return $n > 0 ? $n : null;
                }
            }
            if (isset($raw[0]) && is_numeric($raw[0])) {
                $n = round((float) $raw[0], 2);

                return $n > 0 ? $n : null;
            }
            foreach ($raw as $val) {
                if (is_numeric($val)) {
                    $n = round((float) $val, 2);

                    return $n > 0 ? $n : null;
                }
            }
        }
        if (is_string($raw) && preg_match('/[\d.]+/', $raw, $m)) {
            $n = round((float) $m[0], 2);

            return $n > 0 ? $n : null;
        }

        return null;
    }

    private function ebay1SyncDailyPrice(string $skuNorm, float $price): void
    {
        try {
            $today = Carbon::now('America/Los_Angeles')->toDateString();
            $daily = EbaySkuDailyData::firstOrNew([
                'sku' => $skuNorm,
                'record_date' => $today,
            ]);
            $payload = is_array($daily->daily_data) ? $daily->daily_data : [];
            $payload['price'] = round($price, 2);
            $daily->daily_data = $payload;
            $daily->save();
        } catch (\Throwable $e) {
            Log::warning('Could not sync eBay1 live price to daily history', [
                'sku' => $skuNorm,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function saveSpriceStatus($sku, $status)
    {
        try {
            $ebayDataView = EbayDataView::firstOrNew(['sku' => $sku]);
            
            $existing = is_array($ebayDataView->value)
                ? $ebayDataView->value
                : (json_decode($ebayDataView->value, true) ?: []);

            $merged = array_merge($existing, [
                'SPRICE_STATUS' => $status,
                'SPRICE_STATUS_UPDATED_AT' => now()->toDateTimeString()
            ]);

            $ebayDataView->value = $merged;
            $ebayDataView->save();
        } catch (\Exception $e) {
            Log::error('Error saving SPRICE_STATUS', ['sku' => $sku, 'status' => $status, 'error' => $e->getMessage()]);
        }
    }

    public function updateEbaySpriceStatus(Request $request)
    {
        $sku = strtoupper(trim($request->input('sku')));
        $status = $request->input('status');

        if (empty($sku) || !in_array($status, ['pushed', 'applied', 'error'])) {
            return response()->json(['success' => false, 'error' => 'Invalid SKU or status'], 400);
        }

        $this->saveSpriceStatus($sku, $status);
        return response()->json(['success' => true, 'message' => 'Status updated successfully']);
    }

    public function getEbayAdsSpend()
    {
        try {
            // Get the latest eBay ads spend from marketplace_daily_metrics
            $latestData = DB::table('marketplace_daily_metrics')
                ->where('channel', 'ebay')
                ->orderBy('date', 'desc')
                ->select('date', 'kw_spent', 'pmt_spent')
                ->first();

            return response()->json([
                'success' => true,
                'date' => $latestData->date ?? null,
                'kw_spent' => floatval($latestData->kw_spent ?? 0),
                'pmt_spent' => floatval($latestData->pmt_spent ?? 0),
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching eBay ads spend: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => 'Failed to fetch ads spend data'
            ], 500);
        }
    }

    /**
     * Get KW and PMT spend totals from reports (matches KW/PMP ads pages exactly)
     * Uses the same queries as EbayKwAdsController and EbayPMPAdsController
     */
    public function getKwPmtSpendTotals()
    {
        try {
            // Use daily data sum (individual date report_ranges) instead of L30 aggregate
            // Daily data is closer to eBay Seller Hub dashboard values
            $startDate = Carbon::now()->subDays(31)->format('Y-m-d');
            $endDate = Carbon::now()->format('Y-m-d');

            // KW Spend: Sum daily reports from ebay_priority_reports
            // Matches ChannelMasterController::fetchAdMetricsFromTables() exactly
            $kwSpend = DB::table('ebay_priority_reports')
                ->where('report_range', '>=', $startDate)
                ->where('report_range', '<=', $endDate)
                ->where('report_range', 'NOT LIKE', 'L%')
                ->selectRaw('SUM(REPLACE(REPLACE(cpc_ad_fees_payout_currency, "USD ", ""), ",", "")) as total_spend')
                ->value('total_spend') ?? 0;

            // PMT Spend: Sum daily reports from ebay_general_reports
            // Matches ChannelMasterController::fetchAdMetricsFromTables() exactly
            $pmtSpend = DB::table('ebay_general_reports')
                ->where('report_range', '>=', $startDate)
                ->where('report_range', '<=', $endDate)
                ->where('report_range', 'NOT LIKE', 'L%')
                ->selectRaw('SUM(REPLACE(REPLACE(ad_fees, "USD ", ""), ",", "")) as total_spend')
                ->value('total_spend') ?? 0;

            $totalSpend = round(floatval($kwSpend) + floatval($pmtSpend), 2);

            return response()->json([
                'success' => true,
                'kw_spend' => round(floatval($kwSpend), 2),
                'pmt_spend' => round(floatval($pmtSpend), 2),
                'total_spend' => $totalSpend,
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching eBay KW/PMT spend totals: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => 'Failed to fetch spend totals'
            ], 500);
        }
    }

    public function updateEbayRating(Request $request)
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
            // Find or create the data view record
            $ebayDataView = EbayDataView::firstOrNew(['sku' => $sku]);
            
            // Decode existing value
            $currentValue = is_array($ebayDataView->value)
                ? $ebayDataView->value
                : (json_decode($ebayDataView->value, true) ?? []);
            
            // Update rating
            $currentValue['rating'] = floatval($rating);
            
            // Save
            $ebayDataView->value = $currentValue;
            $ebayDataView->save();

            return response()->json([
                'success' => true,
                'message' => 'Rating updated successfully',
                'rating' => floatval($rating)
            ]);
        } catch (\Exception $e) {
            Log::error('Error updating eBay rating: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => 'Error updating rating'
            ], 500);
        }
    }

    public function downloadEbayRatingsSample()
    {
        try {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();

            // Set headers
            $sheet->setCellValue('A1', 'sku');
            $sheet->setCellValue('B1', 'rating');

            // Add sample data
            $sheet->setCellValue('A2', 'SAMPLE-SKU-001');
            $sheet->setCellValue('B2', '4.5');
            $sheet->setCellValue('A3', 'SAMPLE-SKU-002');
            $sheet->setCellValue('B3', '4.0');
            $sheet->setCellValue('A4', 'SAMPLE-SKU-003');
            $sheet->setCellValue('B4', '3.5');

            // Style header row
            $headerStyle = [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '4472C4']],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER]
            ];
            $sheet->getStyle('A1:B1')->applyFromArray($headerStyle);

            // Auto-size columns
            foreach (range('A', 'B') as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }

            // Generate file
            $writer = new Xlsx($spreadsheet);
            $fileName = 'ebay_ratings_sample_' . date('Y-m-d') . '.xlsx';
            $tempFile = tempnam(sys_get_temp_dir(), $fileName);
            $writer->save($tempFile);

            return response()->download($tempFile, $fileName)->deleteFileAfterSend(true);
        } catch (\Exception $e) {
            Log::error('Error generating eBay ratings sample: ' . $e->getMessage());
            return back()->with('error', 'Failed to generate sample file');
        }
    }

    public function importEbayRatings(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt,xlsx'
        ]);

        try {
            $file = $request->file('file');
            $imported = 0;
            $skipped = 0;

            // Check if it's CSV or Excel
            $extension = $file->getClientOriginalExtension();

            if ($extension === 'xlsx') {
                // Handle Excel file
                $spreadsheet = IOFactory::load($file->getRealPath());
                $worksheet = $spreadsheet->getActiveSheet();
                $rows = $worksheet->toArray();
                
                // Remove header
                array_shift($rows);

                foreach ($rows as $row) {
                    if (empty($row[0])) {
                        $skipped++;
                        continue;
                    }

                    $sku = strtoupper(trim($row[0]));
                    $rating = isset($row[1]) ? floatval($row[1]) : null;

                    // Validate rating
                    if ($rating === null || $rating < 0 || $rating > 5) {
                        $skipped++;
                        continue;
                    }

                    // Update or create
                    $ebayDataView = EbayDataView::firstOrNew(['sku' => $sku]);
                    $currentValue = is_array($ebayDataView->value)
                        ? $ebayDataView->value
                        : (json_decode($ebayDataView->value, true) ?? []);
                    
                    $currentValue['rating'] = $rating;
                    $ebayDataView->value = $currentValue;
                    $ebayDataView->save();

                    $imported++;
                }
            } else {
                // Handle CSV file
                $content = file_get_contents($file->getRealPath());
                $content = preg_replace('/^\x{FEFF}/u', '', $content); // Remove BOM
                $content = mb_convert_encoding($content, 'UTF-8', 'UTF-8');
                $csvData = array_map('str_getcsv', explode("\n", $content));
                $csvData = array_filter($csvData, function($row) {
                    return count($row) > 0 && !empty(trim(implode('', $row)));
                });
                
                // Remove header
                array_shift($csvData);

                foreach ($csvData as $row) {
                    $row = array_map('trim', $row);
                    if (empty($row[0])) {
                        $skipped++;
                        continue;
                    }

                    $sku = strtoupper($row[0]);
                    $rating = isset($row[1]) ? floatval($row[1]) : null;

                    // Validate rating
                    if ($rating === null || $rating < 0 || $rating > 5) {
                        $skipped++;
                        continue;
                    }

                    // Update or create
                    $ebayDataView = EbayDataView::firstOrNew(['sku' => $sku]);
                    $currentValue = is_array($ebayDataView->value)
                        ? $ebayDataView->value
                        : (json_decode($ebayDataView->value, true) ?? []);
                    
                    $currentValue['rating'] = $rating;
                    $ebayDataView->value = $currentValue;
                    $ebayDataView->save();

                    $imported++;
                }
            }

            return response()->json([
                'success' => 'Imported ' . $imported . ' ratings successfully' . 
                            ($skipped > 0 ? ', skipped ' . $skipped . ' invalid rows' : '')
            ]);
        } catch (\Exception $e) {
            Log::error('Error importing eBay ratings: ' . $e->getMessage());
            return response()->json([
                'error' => 'Error importing ratings: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * INV > 0 child SKUs with no LMP. Same rule as LmpMissingBadge.isMissingLmp on /ebay-tabulator-view.
     *
     * @param  array<int, mixed>  $products
     */
    private function ebay1CountLmpMissing(array $products): int
    {
        $n = 0;
        foreach ($products as $row) {
            if (is_object($row)) {
                $row = json_decode(json_encode($row), true) ?: [];
            }
            if (! is_array($row) || $this->ebay1RowIsParent($row)) {
                continue;
            }
            $inv = $this->ebay1RowInv($row);
            if ($inv !== null && ! ($inv > 0)) {
                continue;
            }
            if (! $this->ebay1RowHasLmp($row)) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function ebay1RowIsParent(array $row): bool
    {
        if (! empty($row['is_parent_summary']) || ! empty($row['is_parent']) || ! empty($row['is_parent_row'])) {
            return true;
        }
        if (! empty($row['_children']) && is_array($row['_children'])) {
            return true;
        }
        $sku = strtoupper(trim((string) ($row['(Child) sku'] ?? $row['sku'] ?? $row['Sku'] ?? $row['SKU'] ?? '')));

        return str_contains($sku, 'PARENT');
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function ebay1RowInv(array $row): ?float
    {
        foreach (['inventory', 'INV', 'inv', 'Inv', 'QTY AVAIL', 'qty_avail'] as $field) {
            if (! array_key_exists($field, $row) || $row[$field] === null || $row[$field] === '') {
                continue;
            }
            if (is_numeric($row[$field])) {
                return (float) $row[$field];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function ebay1RowHasLmp(array $row): bool
    {
        $entries = $row['lmp_entries'] ?? null;
        if (is_array($entries) && $entries !== []) {
            foreach ($entries as $entry) {
                if (! is_array($entry) || $this->ebay1LmpEntryIgnored($entry)) {
                    continue;
                }
                $price = $entry['total_price'] ?? ($entry['price'] ?? ($entry['lmp'] ?? null));
                if (is_numeric($price) && (float) $price > 0) {
                    return true;
                }
            }

            return false;
        }
        foreach (['lmp_price', 'lmp', 'LMP', 'LMP 1', 'lmp_1'] as $field) {
            if (isset($row[$field]) && is_numeric($row[$field]) && (float) $row[$field] > 0) {
                return true;
            }
        }
        if (isset($row['lmp_entries_total']) && is_numeric($row['lmp_entries_total']) && (float) $row['lmp_entries_total'] > 0) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function ebay1LmpEntryIgnored(array $entry): bool
    {
        $v = $entry['ignored'] ?? null;
        if ($v === true || $v === 1 || $v === '1') {
            return true;
        }
        if (is_string($v)) {
            return in_array(strtolower(trim($v)), ['true', 'yes', 'on'], true);
        }

        return false;
    }

    /**
     * Snapshot values for the grouped-block badges that the server can compute.
     *
     * @param  array<string, mixed>  $ordersAgg  fetchEbayL30OrdersAggregate()
     * @return array<string, float>
     */
    private function ebayBadgeExtras(array $ordersAgg, float $adSpend, float $adSales): array
    {
        $out = [];
        $yBadge = EbayYesterdaySpend::channelTotals();
        $ySales = (float) ($yBadge['y_sales'] ?? 0);
        $l30Sales = (float) ($ordersAgg['sales'] ?? 0);
        $l30Daily = $l30Sales / 30.0;
        $out['y_sales'] = round($ySales, 2);
        $out['y_sales_percent'] = $l30Daily > 0 ? round((($l30Daily - $ySales) / $l30Daily) * 100, 1) : 0.0;
        $out['ads_sales'] = round($adSales, 2);
        $out['acos_percent'] = $adSales > 0 ? round(($adSpend / $adSales) * 100, 1) : 0.0;
        $out['l30_spend'] = round($adSpend, 2);

        $p = $this->ebayTabulatorProjected($ordersAgg, $adSpend);
        $out['p_sales'] = $p['p_sales'];
        $out['p_qty'] = $p['p_qty'];
        $out['p_groi_percent'] = $p['p_groi'];
        $out['p_npft_percent'] = $p['p_npft'];
        $out['p_nroi_percent'] = $p['p_nroi'];
        $out['p_ads_percent'] = $p['p_ads'];

        return $out;
    }

    /**
     * The page POSTs the badge counts only the browser can work out (they depend on live S PRC / LMP rules).
     * They are merged into today's ebay snapshot so those badges get a history dot like the rest.
     */
    public function storeEbayBadgeClientMetrics(Request $request)
    {
        $today = now()->toDateString();
        $incoming = [];
        foreach (self::EBAY_CLIENT_BADGE_METRICS as $key) {
            $v = $request->input($key);
            if ($v !== null && is_numeric($v) && (float) $v >= 0) {
                $incoming[$key] = round((float) $v, 2);
            }
        }
        if ($incoming === []) {
            return response()->json(['success' => false, 'message' => 'No metrics'], 422);
        }

        $row = AmazonChannelSummary::firstOrNew(['channel' => 'ebay', 'snapshot_date' => $today]);
        $data = is_array($row->summary_data) ? $row->summary_data : [];
        $row->summary_data = array_merge($data, $incoming);
        if (! $row->exists) {
            $row->notes = 'Badge counts reported by the page';
        }
        $row->save();

        return response()->json(['success' => true]);
    }

    /**
     * Auto-save daily eBay summary snapshot (channel-wise)
     * Matches JavaScript updateSummary() logic exactly
     */
    public function saveDailySummaryIfNeeded($products)
    {
        try {
            $today = now()->toDateString();
            
            // No cache - always update when page loads
            // Uses updateOrCreate so it updates existing record for today
            
            // ALL data with INV > 0 (for grand totals)
            $allData = collect($products)->filter(function($p) {
                return floatval($p['INV'] ?? 0) > 0;
            });
            
            // Filtered data: INV > 0 && nr_req === 'REQ' (for other metrics)
            $filteredData = collect($products)->filter(function($p) {
                $invCheck = floatval($p['INV'] ?? 0) > 0;
                $reqCheck = ($p['nr_req'] ?? '') === 'REQ';
                return $invCheck && $reqCheck;
            });
            
            if ($filteredData->isEmpty()) {
                return; // No valid products
            }
            
            // Initialize counters (EXACT JavaScript variable names)
            $totalSkuCount = $filteredData->count();
            $moreSoldCount = 0;   // eBay L30 > 0
            $zeroSoldCount = 0;   // eBay L30 = 0
            $missingCount = 0;    // No eBay item ID
            $mapCount = 0;        // INV = eBay Stock
            $notMapCount = 0;     // INV != eBay Stock
            $prcGtLmpCount = 0;   // eBay Price > LMP Price
            
            $totalPftAmt = 0;
            $totalSalesAmt = 0;
            $totalLpAmt = 0;
            $totalFbaInv = 0;
            $totalEbayL30 = 0;
            $totalWeightedPrice = 0;
            $totalViews = 0;
            $totalL7Views = 0;
            $l7ViewsCount = 0;
            
            // Grand totals (from ALL data)
            $grandTotalKwSpend = 0;
            $grandTotalPmtSpend = 0;
            $grandTotalSpend = 0;
            
            // Calculate grand totals from ALL data (no REQ filter - matches JavaScript)
            foreach ($allData as $row) {
                $grandTotalKwSpend += floatval($row['kw_spend_L30'] ?? 0);
                $grandTotalPmtSpend += floatval($row['pmt_spend_L30'] ?? 0);
                $grandTotalSpend += floatval($row['AD_Spend_L30'] ?? 0);
            }
            
            // Loop through FILTERED data (with REQ filter - matches JavaScript)
            foreach ($filteredData as $row) {
                $inv = floatval($row['INV'] ?? 0);
                $ebayL30 = floatval($row['eBay L30'] ?? 0);
                $ebayStock = floatval($row['eBay Stock'] ?? $row['E Stock'] ?? 0);
                
                $totalPftAmt += floatval($row['Total_pft'] ?? 0);
                $totalSalesAmt += floatval($row['T_Sale_l30'] ?? 0);
                $totalLpAmt += floatval($row['LP_productmaster'] ?? 0) * $ebayL30;
                $totalFbaInv += $inv;
                $totalEbayL30 += $ebayL30;

                // Avg L7 badge: same as JS — rows with E Stock > 0
                if ($ebayStock > 0) {
                    $totalL7Views += floatval($row['l7_views'] ?? 0);
                    $l7ViewsCount++;
                }
                
                // Count sold and 0-sold (EXACT JavaScript logic)
                if ($ebayL30 == 0) {  // Use == for proper float comparison
                    $zeroSoldCount++;
                } else {
                    $moreSoldCount++;
                }
                
                // Count Missing (no eBay item ID)
                $itemId = $row['eBay_item_id'] ?? '';
                if (!$itemId || $itemId === null || $itemId === '') {
                    $missingCount++;
                }
                
                // Count Map and N MP (only if exists in eBay)
                if ($itemId && $itemId !== null && $itemId !== '') {
                    $ebayStock = floatval($row['eBay Stock'] ?? 0);
                    if ($inv > 0 && $ebayStock > 0 && $inv === $ebayStock) {
                        $mapCount++;
                    } else if ($inv > 0 && ($ebayStock === 0 || ($ebayStock > 0 && $inv !== $ebayStock))) {
                        $notMapCount++;
                    }
                }
                
                $ebayPrice = floatval($row['eBay Price'] ?? 0);

                // Count Prc > LMP
                $lmpPrice = floatval($row['lmp_price'] ?? 0);
                if ($lmpPrice > 0 && $ebayPrice > $lmpPrice) {
                    $prcGtLmpCount++;
                }
                
                // Weighted price
                $totalWeightedPrice += $ebayPrice * $ebayL30;
            }
            
            // Calculate averages and percentages (EXACT JavaScript logic)
            $avgPrice = $totalEbayL30 > 0 ? $totalWeightedPrice / $totalEbayL30 : 0;
            $avgL7Views = $l7ViewsCount > 0 ? ($totalL7Views / $l7ViewsCount) : 0;
            $tcosPercent = $totalSalesAmt > 0 ? (($grandTotalSpend / $totalSalesAmt) * 100) : 0;
            $groiPercent = $totalLpAmt > 0 ? (($totalPftAmt / $totalLpAmt) * 100) : 0;
            // NROI% = (GPFT$ − Ad Spend) / COGS × 100 — same as Amazon / ebay-tabulator badge
            $nroiPercent = $totalLpAmt > 0 ? ((($totalPftAmt - $grandTotalSpend) / $totalLpAmt) * 100) : 0;
            $gpftPercent = $totalSalesAmt > 0 ? (($totalSalesAmt - $totalLpAmt) / $totalSalesAmt * 100) : 0;
            $npftPercent = $gpftPercent - $tcosPercent;
            // Views: same scope as the live CVR badge (E Stock > 0, non-parent).
            // INV>0+REQ used to include ended listings and inflated the denominator (~95k vs ~45k).
            foreach ($products as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $parent = trim((string) ($row['Parent'] ?? ''));
                $isParent = (($row['is_parent_summary'] ?? false) === true)
                    || ($parent !== '' && stripos($parent, 'PARENT') === 0);
                if ($isParent) {
                    continue;
                }
                $eStock = (float) ($row['eBay Stock'] ?? ($row['E Stock'] ?? 0));
                if ($eStock > 0) {
                    $totalViews += (float) ($row['views'] ?? 0);
                }
            }

            $cvrPercent = $totalViews > 0 ? (($totalEbayL30 / $totalViews) * 100) : 0;
            $listingEbayL30 = $totalEbayL30;
            $totalInvAvailable = $totalFbaInv;

            // Prefer real-orders L30 (same source as live summary badges) when available.
            // $badgeExtras = the grouped-block badges (Y Sales, Ads sales, ACOS, L30 spend, Projected) for history dots.
            $badgeExtras = [];
            try {
                $ordersAgg = $this->fetchEbayL30OrdersAggregate();
                $adTotals = app(ChannelMasterController::class)->getEbayMasterAdTotals();
                $ebayAdSpend = (float) $adTotals['spend'];
                $badgeExtras = $this->ebayBadgeExtras($ordersAgg, $ebayAdSpend, (float) $adTotals['sales']);
                if (($ordersAgg['sales'] ?? 0) > 0) {
                    $totalSalesAmt = (float) $ordersAgg['sales'];
                    $totalEbayL30 = (float) ($ordersAgg['qty'] ?? $totalEbayL30);
                    $totalPftAmt = (float) ($ordersAgg['pft'] ?? $totalPftAmt);
                    $totalLpAmt = (float) ($ordersAgg['cogs'] ?? $totalLpAmt);
                    $gpftPercent = (float) ($ordersAgg['gpft'] ?? $gpftPercent);
                    $groiPercent = (float) ($ordersAgg['groi'] ?? $groiPercent);
                    $tcosPercent = $totalSalesAmt > 0 ? (($ebayAdSpend / $totalSalesAmt) * 100) : 0;
                    $npftPercent = $gpftPercent - $tcosPercent;
                    $nroiPercent = $totalLpAmt > 0
                        ? ((($totalPftAmt - $ebayAdSpend) / $totalLpAmt) * 100)
                        : 0;
                    $cvrPercent = $totalViews > 0 ? (($totalEbayL30 / $totalViews) * 100) : 0;
                }
            } catch (\Throwable $e) {
                Log::warning('eBay summary: orders aggregate unavailable for snapshot', [
                    'error' => $e->getMessage(),
                ]);
            }

            $totalViews = ChannelMasterViewsGuard::stabilize('ebay', (float) $totalViews, (float) $totalEbayL30, $today);
            $cvrPercent = $totalViews > 0 ? (($totalEbayL30 / $totalViews) * 100) : 0;

            // Store ALL metrics in JSON (flexible!)
            $summaryData = [
                // Counts
                'total_sku_count' => $totalSkuCount,
                'sold_count' => $moreSoldCount,
                'zero_sold_count' => $zeroSoldCount,
                'missing_count' => $missingCount,
                'map_count' => $mapCount,
                'nmap_count' => $notMapCount,  // Renamed from not_map_count for consistency
                'not_map_count' => $notMapCount,  // Keep for backward compatibility
                'less_amz_count' => 0,
                'more_amz_count' => 0,
                'prc_gt_lmp_count' => $prcGtLmpCount,
                'lmp_missing_count' => $this->ebay1CountLmpMissing($products),

                // Financial Totals
                'grand_total_kw_spend' => round($grandTotalKwSpend, 2),
                'grand_total_pmt_spend' => round($grandTotalPmtSpend, 2),
                'grand_total_spend' => round($grandTotalSpend, 2),
                'total_pft_amt' => round($totalPftAmt, 2),
                'total_sales_amt' => round($totalSalesAmt, 2),
                'total_lp_amt' => round($totalLpAmt, 2),
                
                // Inventory
                'total_fba_inv' => round($totalFbaInv, 2),
                'total_ebay_l30' => round($totalEbayL30, 2),
                'total_views' => (int) $totalViews,
                // Average daily L30 views (Σ L30 views / 30), rounded
                'avg_l30_view' => (int) round($totalViews / 30),
                // Avg L7 views across E Stock > 0 rows, rounded (matches L7 badge)
                'avg_l7_views' => (int) round($avgL7Views),
                
                // Calculated Percentages (match live summary badges)
                'tcos_percent' => round($tcosPercent, 2),
                'groi_percent' => round($groiPercent, 2),
                'nroi_percent' => round($nroiPercent, 2),
                'gpft_percent' => round($gpftPercent, 2),
                'npft_percent' => round($npftPercent, 2),
                'cvr_percent' => round($cvrPercent, 2),
                'y_spend' => ($yBadge = EbayYesterdaySpend::channelTotals())['y_spend'],
                'y_ads_percent' => $yBadge['y_ads_percent'],
                'total_inv' => round($totalInvAvailable, 2),
                'total_ebay_listing_l30' => round($listingEbayL30, 2),
                'dil_ov_percent' => $totalInvAvailable > 0
                    ? round(($totalEbayL30 / $totalInvAvailable) * 100, 2)
                    : 0,
                'dil_eb1_percent' => $totalInvAvailable > 0
                    ? round(($listingEbayL30 / $totalInvAvailable) * 100, 2)
                    : 0,
                
                // Averages
                'avg_price' => round($avgPrice, 2),
                
                // Metadata
                'total_products_count' => count($products),
                'calculated_at' => now()->toDateTimeString(),
                'sales_source' => 'orders_l30',
                
                // Active Filters (eBay specific)
                'filters_applied' => [
                    'inventory' => 'more',  // INV > 0
                    'nrl' => 'REQ',        // REQ only
                ],
            ];
            
            $summaryData = array_merge($summaryData, $badgeExtras ?? []);
            // Counts the page reported today (blue / purple / = / S PRC = LMP / ended / P Views) are not
            // computable here. Re-saving the snapshot on each page load must not wipe them.
            $prevToday = AmazonChannelSummary::where('channel', 'ebay')->where('snapshot_date', $today)->first();
            $prevData = $prevToday && is_array($prevToday->summary_data) ? $prevToday->summary_data : [];
            foreach (self::EBAY_CLIENT_BADGE_METRICS as $clientKey) {
                if (array_key_exists($clientKey, $prevData) && is_numeric($prevData[$clientKey])) {
                    $summaryData[$clientKey] = $prevData[$clientKey];
                }
            }

            // Save or update as JSON (channel-wise)
            AmazonChannelSummary::updateOrCreate(
                [
                    'channel' => 'ebay',
                    'snapshot_date' => $today
                ],
                [
                    'summary_data' => $summaryData,
                    'notes' => 'Auto-saved daily snapshot (INV > 0, REQ only)',
                ]
            );
            
            Log::info("Daily eBay summary snapshot saved for {$today}", [
                'sku_count' => $totalSkuCount,
                'sold_count' => $moreSoldCount,
            ]);
            
        } catch (\Exception $e) {
            // Don't break the main response if summary save fails
            Log::error('Error saving daily eBay summary: ' . $e->getMessage());
        }
    }

    /**
     * Get KW and PMT campaign data by SKU for ACOS modal (eBay tabulator view).
     */
    public function getCampaignDataBySku(Request $request)
    {
        $sku = $request->input('sku');
        if (!$sku) {
            return response()->json(['error' => 'SKU is required'], 400);
        }
        $cleanSku = strtoupper(trim((string) $sku));

        $ebayMetric = EbayMetric::where('sku', $sku)->first();
        if (!$ebayMetric) {
            $ebayMetric = EbayMetric::whereRaw('UPPER(TRIM(sku)) = ?', [$cleanSku])->first();
        }
        $itemId = $ebayMetric && !empty($ebayMetric->item_id) ? trim((string) $ebayMetric->item_id) : null;

        $shopify = ShopifySku::firstForProductSku($sku);
        $inv = $shopify ? (float) ($shopify->inv ?? 0) : 0.0;

        $dayBeforeYesterday = date('Y-m-d', strtotime('-2 days'));
        $lastSbidMap = [];
        $lastSbidReports = EbayPriorityReport::where('report_range', $dayBeforeYesterday)
            ->where('campaignStatus', 'RUNNING')
            ->where('campaign_name', 'NOT LIKE', 'Campaign %')
            ->where('campaign_name', 'NOT LIKE', 'General - %')
            ->where('campaign_name', 'NOT LIKE', 'Default%')
            ->get();
        foreach ($lastSbidReports as $report) {
            if (empty($report->campaign_id)) {
                continue;
            }
            $v = $report->last_sbid;
            if ($v === null || $v === '' || $v === '0' || $v === 0 || (is_numeric($v) && (float) $v === 0.0)) {
                continue;
            }
            $lastSbidMap[(string) $report->campaign_id] = $v;
        }

        $kwCampaigns = [];
        $kwL30 = EbayPriorityReport::where('report_range', 'L30')
            ->whereRaw('UPPER(TRIM(campaign_name)) = ?', [$cleanSku])
            ->get();
        $kwL7 = EbayPriorityReport::where('report_range', 'L7')
            ->whereRaw('UPPER(TRIM(campaign_name)) = ?', [$cleanSku])
            ->get()
            ->keyBy('campaign_id');
        $kwL1 = EbayPriorityReport::where('report_range', 'L1')
            ->whereRaw('UPPER(TRIM(campaign_name)) = ?', [$cleanSku])
            ->get()
            ->keyBy('campaign_id');
        $price = $ebayMetric ? (float) ($ebayMetric->ebay_price ?? 0) : 0;

        foreach ($kwL30 as $r) {
            $campaignId = $r->campaign_id ?? null;
            $cid = $campaignId !== null ? (string) $campaignId : null;
            $rL7 = $cid ? $kwL7->get($cid) : null;
            $rL1 = $cid ? $kwL1->get($cid) : null;
            if (!$rL7 && $cid) {
                $rL7 = $kwL7->first(fn ($x) => (string) ($x->campaign_id ?? '') === $cid);
            }
            if (!$rL1 && $cid) {
                $rL1 = $kwL1->first(fn ($x) => (string) ($x->campaign_id ?? '') === $cid);
            }

            $spend = (float) str_replace(['USD ', 'USD'], '', $r->cpc_ad_fees_payout_currency ?? '0');
            $sales = (float) str_replace(['USD ', 'USD'], '', $r->cpc_sale_amount_payout_currency ?? '0');
            $clicks = (int) ($r->cpc_clicks ?? 0);
            $sold = (int) ($r->cpc_attributed_sales ?? 0);
            $acos = ($sales > 0) ? (($spend / $sales) * 100) : (($spend > 0) ? 100 : 0);
            $adCvr = $clicks > 0 ? (($sold / $clicks) * 100) : 0;
            $bgt = (float) ($r->campaignBudgetAmount ?? 0);

            $l7Spend = $rL7 ? (float) str_replace(['USD ', 'USD'], '', $rL7->cpc_ad_fees_payout_currency ?? '0') : 0;
            $l1Spend = $rL1 ? (float) str_replace(['USD ', 'USD'], '', $rL1->cpc_ad_fees_payout_currency ?? '0') : 0;
            $l7Cpc = $rL7 ? (float) str_replace(['USD ', 'USD'], '', $rL7->cost_per_click ?? '0') : null;
            $l1Cpc = $rL1 ? (float) str_replace(['USD ', 'USD'], '', $rL1->cost_per_click ?? '0') : null;

            $ub7 = ($bgt > 0) ? (($l7Spend / ($bgt * 7)) * 100) : 0;
            $ub1 = ($bgt > 0) ? (($l1Spend / $bgt) * 100) : 0;

            // SBGT: ebay/utilized rule – ACOS-based only
            $acosForSbgt = $acos;
            if ($acosForSbgt === 0 && $spend > 0) {
                $acosForSbgt = 100;
            }
            if ($acosForSbgt < 4) {
                $sbgt = 9;
            } elseif ($acosForSbgt >= 4 && $acosForSbgt < 8) {
                $sbgt = 6;
            } else {
                $sbgt = 3;
            }

            $lastSbidRaw = $cid && isset($lastSbidMap[$cid]) ? $lastSbidMap[$cid] : ($r->last_sbid ?? $r->apprSbid ?? null);
            $lastSbid = null;
            if ($lastSbidRaw !== null && $lastSbidRaw !== '' && $lastSbidRaw !== '0') {
                $f = is_numeric($lastSbidRaw) ? (float) $lastSbidRaw : null;
                if ($f !== null && $f > 0) {
                    $lastSbid = $f;
                }
            }
            $l1CpcVal = $l1Cpc !== null ? (float) $l1Cpc : 0;
            $l7CpcVal = $l7Cpc !== null ? (float) $l7Cpc : 0;

            $sbid = $this->calculateSbidUtilized($ub7, $ub1, $inv, $bgt, $l1CpcVal, $l7CpcVal, $lastSbid, $price);

            $kwCampaigns[] = [
                'campaign_name' => $r->campaign_name ?? 'N/A',
                'bgt' => $bgt,
                'sbgt' => $sbgt,
                'acos' => $acos,
                'clicks' => $clicks,
                'ad_spend' => $spend,
                'ad_sales' => $sales,
                'ad_sold' => $sold,
                'ad_cvr' => $adCvr,
                '7ub' => $ub7,
                '1ub' => $ub1,
                'l7cpc' => $l7Cpc,
                'l1cpc' => $l1Cpc,
                'l_bid' => $lastSbid,
                'sbid' => $sbid,
            ];
        }

        $ptCampaigns = [];
        if ($itemId) {
            // Match ebay/pmp/ads: prefer COST_PER_SALE row per listing (EbayPMPAdsController)
            $campaignListing = null;
            try {
                $campaignListing = DB::table('ebay_campaign_ads')
                    ->where('listing_id', $itemId)
                    ->select('listing_id', 'bid_percentage', 'suggested_bid')
                    ->orderByRaw('CASE WHEN funding_strategy = "COST_PER_SALE" THEN 0 ELSE 1 END')
                    ->orderByDesc('id')
                    ->first();
            } catch (\Exception $e) {
                // ebay_campaign_ads may be unavailable
            }
            $cbid = $campaignListing ? (float) ($campaignListing->bid_percentage ?? 0) : null;
            $esBid = $campaignListing ? (float) ($campaignListing->suggested_bid ?? 0) : null;
            $views = $ebayMetric ? (float) ($ebayMetric->views ?? 0) : 0;
            $l7Views = $ebayMetric ? (float) ($ebayMetric->l7_views ?? 0) : 0;
            $ebayL30 = $ebayMetric ? (float) ($ebayMetric->ebay_l30 ?? 0) : 0;
            $scvr = $views > 0 ? round(($ebayL30 / $views) * 100, 2) : null;

            $ptReports = EbayGeneralReport::where('report_range', 'L30')
                ->where('listing_id', $itemId)
                ->get();
            foreach ($ptReports as $r) {
                $ptCampaigns[] = [
                    'campaign_name' => 'PMT - ' . ($r->listing_id ?? 'N/A'),
                    'cbid' => $cbid,
                    'es_bid' => $esBid,
                    't_views' => $views > 0 ? $views : null,
                    'l7_views' => $l7Views,
                    'scvr' => $scvr,
                ];
            }
        }

        return response()->json([
            'kw_campaigns' => $kwCampaigns,
            'pt_campaigns' => $ptCampaigns,
        ]);
    }

    /**
     * SBID calculation – same logic as ebay/utilized (all mode, per-campaign).
     * No SBID when UB7/UB1 colors don't match (utilized formatter).
     * Under-utilized: !over && budget>0 && ub7<66 && ub1<66 && inv>0 (match EbayOverUtilizedBgtController).
     */
    private function calculateSbidUtilized(
        float $ub7,
        float $ub1,
        float $inv,
        float $bgt,
        float $l1Cpc,
        float $l7Cpc,
        ?float $lastSbid,
        float $price
    ): ?float {
        $getUbColor = function (float $ub): string {
            if ($ub >= 66 && $ub <= 99) {
                return 'green';
            }
            if ($ub > 99) {
                return 'pink';
            }
            return 'red';
        };

        if ($getUbColor($ub7) !== $getUbColor($ub1)) {
            return null;
        }

        $sbid = 0.0;
        $over = $ub7 > 99 && $ub1 > 99;
        $under = !$over && $bgt > 0 && $ub7 < 66 && $ub1 < 66 && $inv > 0;

        if ($over) {
            if ($l1Cpc > 1.25) {
                $sbid = floor($l1Cpc * 0.80 * 100) / 100;
            } elseif ($l1Cpc > 0) {
                $sbid = floor($l1Cpc * 0.90 * 100) / 100;
            } elseif ($l7Cpc > 0) {
                $sbid = floor($l7Cpc * 0.90 * 100) / 100;
            } else {
                $sbid = 0.0;
            }
            if ($price < 20 && $sbid > 0.20) {
                $sbid = 0.20;
            }
        } elseif ($under) {
            $baseBid = $lastSbid > 0 ? $lastSbid : ($l1Cpc > 0 ? $l1Cpc : ($l7Cpc > 0 ? $l7Cpc : 0));
            if ($baseBid > 0) {
                if ($ub1 < 33) {
                    $sbid = floor(($baseBid + 0.10) * 100) / 100;
                } elseif ($ub1 >= 33 && $ub1 < 66) {
                    $sbid = floor($baseBid * 1.10 * 100) / 100;
                } else {
                    $sbid = floor($baseBid * 100) / 100;
                }
            } else {
                $sbid = 0.0;
            }
        } else {
            if ($l1Cpc > 0) {
                $sbid = floor($l1Cpc * 0.90 * 100) / 100;
            } elseif ($l7Cpc > 0) {
                $sbid = floor($l7Cpc * 0.90 * 100) / 100;
            } else {
                $sbid = 0.0;
            }
        }

        return $sbid > 0 ? $sbid : null;
    }

    /**
     * Competitors for the opened SKU and its Sku Link group, limited to the same pack size.
     *
     * @param  list<string>  $groupSkus
     */
    private function ebayLmpCompetitorsForGroup(array $groupSkus, string $sku)
    {
        $competitors = collect();
        foreach ($groupSkus as $groupSku) {
            foreach (\App\Models\EbaySkuCompetitor::resolveLookupKeys($groupSku) as $lookupSku) {
                $found = \App\Models\EbaySkuCompetitor::getCompetitorsForSku($lookupSku, 'ebay');
                if ($found->isNotEmpty()) {
                    $competitors = $competitors->merge($found);
                }
            }
        }

        $competitors = $competitors
            ->filter(fn ($comp) => \App\Models\EbaySkuCompetitor::samePackFamily($sku, $comp->sku ?? null))
            ->values();

        return \App\Models\EbaySkuCompetitor::dedupeByItemId($competitors, $sku);
    }

    /**
     * Get eBay LMP data for a specific SKU
     * Merges competitors across the Sku Link LMP group so the modal matches the LMP column.
     */
    public function getEbayLmpData(Request $request)
    {
        try {
            $sku = trim((string) $request->input('sku'));
            $linkedSkus = $request->input('linked_lmp_skus', []);
            
            if ($sku === '') {
                return response()->json([
                    'error' => 'SKU is required'
                ], 400);
            }

            if (! is_array($linkedSkus)) {
                $linkedSkus = [];
            }

            // Resolve Sku Link LMP group (same source as /ebay-tabulator-view LMP column).
            $groupSkus = [$sku];
            try {
                $lmpGroupService = new \App\Services\LmpSkuGroupService();
                $seed = array_values(array_filter(array_map(
                    fn ($value) => trim((string) $value),
                    array_merge([$sku], $linkedSkus)
                )));
                $lmpGroupService->prepareForSkus($seed);
                $resolved = $lmpGroupService->groupContaining($sku);
                if (! empty($resolved)) {
                    $groupSkus = $resolved;
                }
            } catch (\Throwable $e) {
                Log::warning('LmpSkuGroupService in getEbayLmpData failed: ' . $e->getMessage());
            }

            $groupSkus = array_values(array_unique(array_filter(array_map(
                fn ($value) => trim((string) $value),
                array_merge($groupSkus, $linkedSkus, [$sku])
            ))));

            // Collect competitors from every linked SKU (not just the opened row).
            // Pack size stays isolated: a 4PCS row must not show the 1-piece price.
            $competitors = $this->ebayLmpCompetitorsForGroup($groupSkus, $sku);

            // Live SerpApi refresh is opt-in (?refresh=1). Default is DB-only so LMP modal
            // opens quickly. Background `ebay:update-sku-prices` keeps prices fresh.
            // We DO NOT overwrite a stored price with a degenerate SerpApi response
            // (total_price <= 0 means listing ended / sold out / no price).
            if ($request->boolean('refresh')) {
                // Live refresh can take a while (1 SerpApi call per competitor).
                @set_time_limit(300);

                $fetcher = app(EbayLivePriceFetcher::class);
                $familySync = app(EbayCompetitorVariationFamilySync::class);
                $familySkus = $familySync->resolveFamilySkus($sku, $groupSkus);

                foreach ($competitors as $competitor) {
                    try {
                        $listingId = $fetcher->resolveListingId($competitor->product_link, $competitor->item_id);
                        if (!$listingId) {
                            continue;
                        }

                        $syncResult = $familySync->syncListing(
                            $listingId,
                            $familySkus,
                            $competitor->product_link,
                            'ebay',
                            false,
                            $sku
                        );
                        $upserted = $syncResult['assigned'] ?? [];
                        $variationCount = (int) ($syncResult['variation_count'] ?? 0);

                        if ($variationCount > 0 || $upserted !== []) {
                            $live = $upserted[$sku]
                                ?? collect($upserted)->first(function ($payload, $familySku) use ($sku) {
                                    return strcasecmp(trim((string) $familySku), trim($sku)) === 0;
                                });
                            if (is_array($live)) {
                                \App\Models\EbayCompetitorItem::syncLiveListingData(
                                    (string) $listingId,
                                    $competitor->item_id !== null ? (string) $competitor->item_id : null,
                                    $live
                                );
                            }
                            continue;
                        }

                        $live = $fetcher->fetchByListingId($listingId, $sku, $competitor->product_link);
                        if (!$live) {
                            continue;
                        }

                        $live = \App\Support\Marketplace\EbayShippingCostParser::preferExisting(
                            $live,
                            $competitor->shipping_cost
                        );

                        $liveTotal = isset($live['total_price']) ? (float) $live['total_price'] : 0.0;
                        if ($liveTotal <= 0) {
                            continue;
                        }

                        $originalItemId = $competitor->item_id;
                        $competitor->update([
                            'item_id' => $listingId,
                            'price' => $live['price'],
                            'shipping_cost' => $live['shipping_cost'],
                            'total_price' => $liveTotal,
                            'product_title' => $live['title'] ?? $competitor->product_title,
                            'product_link' => $live['link'] ?? $competitor->product_link,
                            'image' => $live['image'] ?? $competitor->image,
                        ]);

                        // Best-effort cache sync — must not abort LMP pull on unique conflicts.
                        \App\Models\EbayCompetitorItem::syncLiveListingData(
                            (string) $listingId,
                            $originalItemId !== null ? (string) $originalItemId : null,
                            $live
                        );
                    } catch (\Throwable $e) {
                        Log::warning('getEbayLmpData refresh skipped competitor', [
                            'sku' => $sku,
                            'competitor_id' => $competitor->id ?? null,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                $competitors = $this->ebayLmpCompetitorsForGroup($groupSkus, $sku);
            }

            // Live/cached ship repair is Pull-only. Opening the modal must stay DB-only
            // so L1 matches the outer column after refresh.
            if ($request->boolean('refresh')) {
                $competitors = $this->backfillEbayLmpShipping($competitors);
            }

            $competitors = $competitors
                ->filter(function ($comp) {
                    return (float) ($comp->total_price ?? 0) > 0;
                })
                ->sortBy(function ($comp) { return (float) $comp->total_price; })
                ->values();
            $competitors = \App\Models\EbaySkuCompetitor::applyIgnoreToSameItemIds($competitors);
            // L1 = lowest non-ignored competitor
            $lowestPrice = $competitors->first(fn ($comp) => ! \App\Models\EbaySkuCompetitor::isIgnored($comp));
            
            return response()->json([
                'success' => true,
                'sku' => $sku,
                'competitors' => $competitors->map(function ($comp) {
                    return [
                        'id' => $comp->id,
                        'item_id' => $comp->item_id,
                        'price' => floatval($comp->price ?? 0),
                        'shipping_cost' => floatval($comp->shipping_cost ?? 0),
                        'total_price' => floatval($comp->total_price ?? 0),
                        'ignored' => \App\Models\EbaySkuCompetitor::isIgnored($comp),
                        'link' => $comp->product_link,
                        'title' => $comp->product_title,
                        'image' => $comp->image ?? null,
                        'created_at' => $comp->created_at ? $comp->created_at->format('Y-m-d H:i:s') : null,
                    ];
                }),
                'lowest_price' => $lowestPrice ? floatval($lowestPrice->total_price) : null,
                'total_count' => $competitors->filter(fn ($comp) => ! \App\Models\EbaySkuCompetitor::isIgnored($comp))->count(),
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error fetching eBay LMP data', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'error' => 'Failed to fetch LMP data: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Add LMP from competitor data
     */
    public function addEbayLmp(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'item_id' => 'required|string',
                'price' => 'required|numeric|min:0',
                'shipping_cost' => 'nullable|numeric|min:0',
                'product_link' => 'nullable|string',
                'product_title' => 'nullable|string',
                'image' => 'nullable|string',
            ]);
            
            $sku = $validated['sku'];
            $fetcher = app(EbayLivePriceFetcher::class);
            $itemId = $fetcher->resolveListingId(
                $validated['product_link'] ?? null,
                $validated['item_id']
            ) ?? $validated['item_id'];
            $price = $validated['price'];
            $shippingCost = $validated['shipping_cost'] ?? 0;
            $totalPrice = $price + $shippingCost;
            
            // Check if this item_id already exists for this SKU
            $exists = \App\Models\EbaySkuCompetitor::where('sku', $sku)
                ->where('item_id', $itemId)
                ->exists();
            
            if ($exists) {
                return response()->json([
                    'error' => 'This eBay item is already added as a competitor for this SKU'
                ], 409);
            }
            
            // Create new LMP entry
            DB::beginTransaction();
            
            $lmp = \App\Models\EbaySkuCompetitor::create([
                'sku' => $sku,
                'item_id' => $itemId,
                'price' => $price,
                'shipping_cost' => $shippingCost,
                'total_price' => $totalPrice,
                'marketplace' => 'ebay',
                'product_link' => $validated['product_link'] ?? null,
                'product_title' => $validated['product_title'] ?? null,
                'image' => $validated['image'] ?? null,
            ]);

            $parent = ProductMaster::query()
                ->whereRaw('TRIM(UPPER(sku)) = ?', [strtoupper(trim($sku))])
                ->value('parent');

            LmpCompetitorHistory::logAction(
                sku: $sku,
                action: 'added',
                itemId: $itemId,
                competitorId: (int) $lmp->id,
                productTitle: $validated['product_title'] ?? null,
                totalPrice: $totalPrice,
                parent: $parent ? (string) $parent : null,
                updatedBy: Auth::user()?->name ?? 'N/A',
            );
            
            DB::commit();
            
            Log::info('eBay LMP added successfully', [
                'sku' => $sku,
                'item_id' => $itemId,
                'total_price' => $totalPrice
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'LMP added successfully',
                'data' => [
                    'id' => $lmp->id,
                    'sku' => $lmp->sku,
                    'item_id' => $lmp->item_id,
                    'price' => floatval($lmp->price),
                    'shipping_cost' => floatval($lmp->shipping_cost),
                    'total_price' => floatval($lmp->total_price),
                    'product_link' => $lmp->product_link,
                    'product_title' => $lmp->product_title,
                ]
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('Error adding eBay LMP', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'error' => 'Failed to add LMP: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update an existing eBay LMP competitor price/link.
     */
    public function updateEbayLmp(Request $request)
    {
        try {
            $validated = $request->validate([
                'id' => 'required|integer',
                'price' => 'required|numeric|min:0',
                'shipping_cost' => 'nullable|numeric|min:0',
                'product_link' => 'nullable|string',
                'item_id' => 'nullable|string',
            ]);

            $lmp = \App\Models\EbaySkuCompetitor::find($validated['id']);
            if (!$lmp) {
                return response()->json(['error' => 'LMP entry not found'], 404);
            }

            $price = (float) $validated['price'];
            $shippingCost = array_key_exists('shipping_cost', $validated) && $validated['shipping_cost'] !== null
                ? (float) $validated['shipping_cost']
                : (float) ($lmp->shipping_cost ?? 0);

            DB::beginTransaction();
            $lmp->price = $price;
            $lmp->shipping_cost = $shippingCost;
            $lmp->total_price = $price + $shippingCost;
            if (array_key_exists('product_link', $validated)) {
                $lmp->product_link = $validated['product_link'] ?: null;
            }
            if (!empty($validated['item_id'])) {
                $lmp->item_id = $validated['item_id'];
            }
            $lmp->save();
            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'LMP updated successfully',
                'data' => [
                    'id' => $lmp->id,
                    'item_id' => $lmp->item_id,
                    'price' => floatval($lmp->price),
                    'total_price' => floatval($lmp->total_price),
                    'product_link' => $lmp->product_link,
                ],
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error updating eBay LMP', ['error' => $e->getMessage()]);
            return response()->json([
                'error' => 'Failed to update LMP: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Repair LMP rows stored as FREE when the live listing actually charges shipping.
     */
    private function backfillEbayLmpShipping($competitors)
    {
        $fetcher = app(EbayLivePriceFetcher::class);
        $repaired = 0;

        foreach ($competitors as $competitor) {
            if ((float) ($competitor->shipping_cost ?? 0) > 0) {
                continue;
            }

            $listingId = $fetcher->resolveListingId($competitor->product_link, $competitor->item_id);
            if (! $listingId) {
                continue;
            }

            $shipCost = 0.0;
            $cached = \App\Models\EbayCompetitorItem::query()
                ->where(function ($query) use ($listingId, $competitor) {
                    $query->where('item_id', $listingId);
                    if (! empty($competitor->item_id)) {
                        $query->orWhere('item_id', $competitor->item_id);
                    }
                })
                ->where('shipping_cost', '>', 0)
                ->orderByDesc('updated_at')
                ->first();
            if ($cached) {
                $shipCost = (float) $cached->shipping_cost;
            }

            if ($shipCost <= 0) {
                try {
                    $ship = $fetcher->fetchListingShipping($listingId);
                    $shipCost = (float) ($ship['cost'] ?? 0);
                } catch (\Throwable $e) {
                    Log::warning('backfillEbayLmpShipping skipped competitor', [
                        'id' => $competitor->id ?? null,
                        'error' => $e->getMessage(),
                    ]);
                    continue;
                }
            }

            if ($shipCost <= 0) {
                continue;
            }

            $price = (float) ($competitor->price ?? 0);
            $competitor->shipping_cost = $shipCost;
            $competitor->total_price = round($price + $shipCost, 2);
            try {
                $asinKey = strtolower(trim((string) ($listingId ?: $competitor->item_id)));
                if ($asinKey !== '') {
                    \App\Models\EbaySkuCompetitor::persistShippingForItemId($asinKey, $shipCost, 'ebay');
                    $competitor->refresh();
                } else {
                    $competitor->save();
                }
                \App\Models\EbayCompetitorItem::syncLiveListingData(
                    (string) $listingId,
                    $competitor->item_id !== null ? (string) $competitor->item_id : null,
                    [
                        'price' => $price,
                        'shipping_cost' => $shipCost,
                        'shipping_known' => true,
                        'link' => $competitor->product_link,
                        'title' => $competitor->product_title,
                    ]
                );
                $repaired++;
            } catch (\Throwable $e) {
                Log::warning('backfillEbayLmpShipping save failed', [
                    'id' => $competitor->id ?? null,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($repaired > 0) {
            Log::info('backfillEbayLmpShipping repaired competitors', ['count' => $repaired]);
        }

        return $competitors;
    }

    /**
     * Delete LMP entry
     */
    public function deleteEbayLmp(Request $request)
    {
        try {
            $id = $request->input('id');
            $requestItemId = trim((string) $request->input('item_id', ''));
            
            Log::info('Delete eBay LMP request received', [
                'id' => $id,
                'item_id' => $requestItemId,
                'all_input' => $request->all()
            ]);
            
            if (!$id && $requestItemId === '') {
                return response()->json([
                    'error' => 'LMP ID is required'
                ], 400);
            }
            
            $lmp = $id ? \App\Models\EbaySkuCompetitor::find($id) : null;
            if (!$lmp && $requestItemId !== '') {
                $lmp = \App\Models\EbaySkuCompetitor::query()
                    ->where('item_id', $requestItemId)
                    ->orderBy('id')
                    ->first();
            }
            
            if (!$lmp) {
                Log::warning('eBay LMP entry not found', ['id' => $id, 'item_id' => $requestItemId]);
                return response()->json([
                    'error' => 'LMP entry not found'
                ], 404);
            }
            
            DB::beginTransaction();
            
            $sku = $lmp->sku;
            $itemId = trim((string) ($lmp->item_id ?: $requestItemId));
            $totalPrice = $lmp->total_price;

            // LMP modal merges Sku-Link group rows and dedupes by item_id.
            // Deleting only one row lets the same listing reappear from a linked SKU.
            $toDelete = collect([$lmp]);
            if ($itemId !== '') {
                $candidates = \App\Models\EbaySkuCompetitor::query()
                    ->where('item_id', $itemId)
                    ->get();
                $filtered = LmpSkuGroupService::filterRowsToSkuGroup($candidates, (string) $sku);
                $toDelete = $filtered->isNotEmpty() ? $filtered : collect([$lmp]);
            }

            $deletedIds = [];
            foreach ($toDelete as $row) {
                $parent = ProductMaster::query()
                    ->whereRaw('TRIM(UPPER(sku)) = ?', [strtoupper(trim((string) $row->sku))])
                    ->value('parent');

                LmpCompetitorHistory::logAction(
                    sku: (string) $row->sku,
                    action: 'deleted',
                    itemId: (string) ($row->item_id ?: $itemId),
                    competitorId: (int) $row->id,
                    productTitle: $row->product_title,
                    totalPrice: is_numeric($row->total_price) ? (float) $row->total_price : (is_numeric($totalPrice) ? (float) $totalPrice : null),
                    parent: $parent ? (string) $parent : null,
                    updatedBy: Auth::user()?->name ?? 'N/A',
                );

                $deletedIds[] = (int) $row->id;
                $row->delete();
            }
            
            DB::commit();
            
            Log::info('eBay LMP deleted successfully', [
                'id' => $id,
                'sku' => $sku,
                'item_id' => $itemId,
                'total_price' => $totalPrice,
                'deleted_ids' => $deletedIds,
                'deleted_count' => count($deletedIds),
            ]);
            
            return response()->json([
                'success' => true,
                'message' => count($deletedIds) > 1
                    ? ('LMP deleted successfully (' . count($deletedIds) . ' linked rows)')
                    : 'LMP deleted successfully',
                'deleted_ids' => $deletedIds,
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('Error deleting eBay LMP', [
                'id' => $id ?? 'unknown',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'error' => 'Failed to delete LMP: ' . $e->getMessage()
            ], 500);
        }
    }

    public function ebayZeroSoldCouponSetting(string $channel = 'ebay1')
    {
        return response()->json($this->ebayZeroSoldCouponConfig($this->normalizeZeroSoldChannel($channel)));
    }

    /**
     * "Running coupons" section of the EL30 Dil % Coupons modal: the 0-sold coupons RUNNING on one eBay account,
     * with the SKUs and eBay links on them. Read-only (eBay GET calls only), cached 5 minutes; ?refresh=1 re-reads eBay.
     */
    public function ebayZeroSoldRunning(Request $request)
    {
        $channel = strtolower(trim((string) $request->query('channel', 'ebay1')));
        if (! in_array($channel, ['ebay1', 'ebay2', 'ebay3'], true)) {
            return response()->json(['ok' => false, 'message' => 'channel must be ebay1, ebay2 or ebay3', 'campaigns' => []], 422);
        }
        try {
            $data = Ebay1CouponService::for($channel)->runningZeroSoldCoupons($request->boolean('refresh'));
        } catch (\Throwable $e) {
            Log::warning('eBay running 0-sold coupons failed', ['channel' => $channel, 'error' => $e->getMessage()]);
            $data = ['ok' => false, 'message' => 'Could not read the running coupons: '.$e->getMessage(), 'channel' => $channel, 'campaigns' => [], 'warnings' => []];
        }
        $data['generated_at'] = now()->toIso8601String();

        return response()->json($data);
    }

    public function saveEbayZeroSoldCoupon(Request $request, string $channel = 'ebay1')
    {
        $channel = $this->normalizeZeroSoldChannel($channel);
        $enabled = filter_var($request->input('enabled'), FILTER_VALIDATE_BOOLEAN);
        $cfg = $this->ebayZeroSoldCouponConfig($channel);

        $rawSlabs = $request->input('slabs');
        $slabs = is_array($rawSlabs)
            ? EbayDilCoupon::normalize($rawSlabs)
            : $cfg['slabs'];
        if ($slabs === []) {
            $slabs = EbayDilCoupon::fromLegacy($cfg['pct']);
        }

        $items = $request->input('items', []);
        if (! is_array($items)) {
            $items = [];
        }
        $items = array_slice($items, 0, 6);

        // Which SKUs the coupon runs on. Only sent when the page saves the setting; a plain push keeps what is saved.
        $scope = $cfg['scope'];
        $selected = $cfg['selected_skus'];
        if ($request->has('scope')) {
            $selected = EbayDilCoupon::normalizeSkus($request->input('selected_skus', []));
            $scope = EbayDilCoupon::effectiveScope($request->input('scope'), $selected);
        }

        $promos = $cfg['promotions'];
        $service = Ebay1CouponService::for($channel);
        // Save the switch and slabs before the eBay call. A refresh during a
        // slow push must still read On, instead of Off and then removing coupons.
        $this->persistZeroSoldCouponSetting($channel, $enabled, $slabs, $promos, $scope, $selected);

        $payload = $this->dilCouponPayload($items, $enabled, $slabs, $channel, $scope, $selected);
        // Coupon Automation owns enrolment for this account (strict EL30 = 0). The browser may still send removals,
        // but never an enrolment: a slab above 0 could otherwise put a SKU that has sold back on the 0-sold coupon.
        if (\App\Support\EbayCouponAutomation::isEnabled($channel)) {
            $payload = array_values(array_filter($payload, static fn (array $row): bool => ! $row['on']));
        }
        $results = [];
        $ok = true;
        $message = null;
        $groups = [];
        foreach ($payload as $row) {
            $key = $row['on'] ? (string) $row['pct'] : 'off';
            $groups[$key][] = $row;
        }
        foreach ($groups as $key => $rows) {
            $pct = $key === 'off' ? 5 : (int) $key;
            $promoId = $key === 'off' ? null : ($promos[(string) $pct] ?? null);
            $syncItems = [];
            foreach ($rows as $row) {
                $syncItems[] = ['sku' => $row['sku'], 'on' => $key !== 'off'];
            }
            try {
                $result = $service->syncZeroSoldCoupons($syncItems, $pct, $promoId);
            } catch (\Throwable $e) {
                Log::error('eBay EL30 coupon sync crashed', ['channel' => $channel, 'pct' => $pct, 'error' => $e->getMessage()]);
                $result = ['success' => false, 'message' => 'Coupon sync error: '.$e->getMessage(), 'results' => []];
            }
            if ($key !== 'off') {
                $savedId = trim((string) ($result['promotion_id'] ?? ''));
                if ($savedId !== '') {
                    $promos[(string) $pct] = $savedId;
                }
            }
            $groupResults = is_array($result['results'] ?? null) ? $result['results'] : [];
            if ($groupResults === [] && empty($result['success'])) {
                $ok = false;
                $message = $result['message'] ?? $message;
                foreach ($rows as $row) {
                    $results[] = [
                        'sku' => $row['sku'],
                        'success' => false,
                        'on' => false,
                        'message' => $message ?? 'eBay coupon update failed',
                    ];
                }

                continue;
            }
            foreach ($groupResults as $resultRow) {
                $results[] = $resultRow;
                if (empty($resultRow['success'])) {
                    $ok = false;
                }
            }
        }

        // A slow push can finish after the user flipped the switch (or edited slabs) in another request.
        // Keep the newer switch/slabs and only merge the promotion ids this run created.
        $latest = $this->ebayZeroSoldCouponConfig($channel);
        $enabled = $latest['enabled'];
        $slabs = $latest['slabs'];
        $scope = $latest['scope'];
        $selected = $latest['selected_skus'];
        // array_replace keeps the percent keys. array_merge renumbered them to 0, 1, … and every
        // saved promotion id was then dropped (promotions stayed empty), forcing a full coupon scan per push.
        $promos = array_replace($latest['promotions'], $promos);
        $this->persistZeroSoldCouponSetting($channel, $enabled, $slabs, $promos, $scope, $selected);
        $legacyPct = EbayDilCoupon::legacyPct($slabs);
        $code = $legacyPct >= 5 ? $service->zeroSoldCouponCode($legacyPct) : '';
        $promoId = $legacyPct >= 5 ? ($promos[(string) $legacyPct] ?? '') : '';

        return response()->json([
            'success' => $ok,
            'enabled' => $enabled,
            'slabs' => $slabs,
            'scope' => $scope,
            'selected_count' => count($selected),
            'pct' => $legacyPct,
            'coupon_code' => $code,
            'promotion_id' => $promoId !== '' ? $promoId : null,
            'promotions' => $promos,
            'message' => $message,
            'results' => $results,
        ], ($ok || $results !== []) ? 200 : 422);
    }

    /**
     * @param  list<mixed>  $items
     * @param  list<array{min:float,max:float,pct:int}>  $slabs
     * @param  list<string>  $selected  SKUs the coupon runs on when $scope is "selected"; every other SKU gets no coupon
     * @return list<array{sku:string,on:bool,pct:int}>
     */
    private function dilCouponPayload(array $items, bool $enabled, array $slabs, string $channel = 'ebay1', string $scope = EbayDilCoupon::SCOPE_ALL, array $selected = []): array
    {
        $selectedSet = EbayDilCoupon::skuSet($selected);
        // Slabs follow EL30 Dil % = E L30 ÷ INV × 100. E L30 is the eBay L30 the grid shows for the SKU,
        // so the page sends it with each item. INV always comes from Shopify here.
        $el30Fallback = [];
        $needFallback = [];
        foreach ($items as $item) {
            if (is_array($item) && ! is_numeric($item['el30'] ?? null)) {
                $sku = trim((string) ($item['sku'] ?? ''));
                if ($sku !== '') {
                    $needFallback[] = $sku;
                }
            }
        }
        if ($needFallback !== []) {
            $metricModel = match ($channel) {
                'ebay2' => \App\Models\Ebay2Metric::class,
                'ebay3' => \App\Models\Ebay3Metric::class,
                default => \App\Models\EbayMetric::class,
            };
            foreach ($metricModel::whereIn('sku', $needFallback)->get(['sku', 'ebay_l30']) as $m) {
                $el30Fallback[strtoupper(trim((string) $m->sku))] = (float) ($m->ebay_l30 ?? 0);
            }
        }

        $skus = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $sku = trim((string) ($item['sku'] ?? ''));
            if ($sku !== '') {
                $skus[] = $sku;
            }
        }
        $byUpper = [];
        if ($skus !== []) {
            foreach (ShopifySku::mapByProductSkus($skus) as $key => $shop) {
                $byUpper[strtoupper(trim((string) $key))] = $shop;
            }
        }

        $out = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $sku = trim((string) ($item['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $shop = $byUpper[strtoupper($sku)] ?? null;
            $el30 = is_numeric($item['el30'] ?? null)
                ? max(0.0, (float) $item['el30'])
                : (float) ($el30Fallback[strtoupper($sku)] ?? 0);
            $inv = $shop ? (float) ($shop->inv ?? 0) : 0.0;
            // eBay 2 slabs by parent: the page sends the parent's summed E L30 and INV for every child SKU.
            if ($channel === 'ebay2' && is_numeric($item['family_el30'] ?? null) && is_numeric($item['family_inv'] ?? null)) {
                $el30 = max(0.0, (float) $item['family_el30']);
                $inv = (float) $item['family_inv'];
            }
            $pct = $enabled && EbayDilCoupon::skuInScope($scope, $selectedSet, $sku)
                ? EbayDilCoupon::percentFor($el30, $inv, $slabs)
                : 0;
            $out[] = ['sku' => $sku, 'on' => $pct >= 5, 'pct' => $pct];
        }

        return $out;
    }

    /**
     * @param  list<array{min:float,max:float,pct:int}>  $slabs
     * @param  array<string, string>  $promotions
     * @param  list<string>  $selected
     */
    private function persistZeroSoldCouponSetting(string $channel, bool $enabled, array $slabs, array $promotions, string $scope = EbayDilCoupon::SCOPE_ALL, array $selected = []): void
    {
        $legacyPct = EbayDilCoupon::legacyPct($slabs);
        $service = Ebay1CouponService::for($channel);
        $code = $legacyPct >= 5 ? $service->zeroSoldCouponCode($legacyPct) : '';
        $promoId = ($legacyPct >= 5 && isset($promotions[(string) $legacyPct]))
            ? $promotions[(string) $legacyPct]
            : null;
        $cleanPromos = [];
        foreach ($promotions as $pct => $id) {
            $id = trim((string) $id);
            $pctInt = (int) $pct;
            if ($id !== '' && $pctInt >= 5 && $pctInt <= 80) {
                $cleanPromos[(string) $pctInt] = $id;
            }
        }

        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => $channel.'_zero_sold_coupon'],
            [
                'visibility' => [
                    'enabled' => $enabled,
                    'pct' => $legacyPct,
                    'slabs' => $slabs,
                    'promotions' => $cleanPromos,
                    'promotion_id' => ($promoId !== null && $promoId !== '') ? $promoId : null,
                    'coupon_code' => $code,
                    'scope' => EbayDilCoupon::effectiveScope($scope, $selected),
                    'selected_skus' => $selected,
                ],
                'column_order' => [],
            ]
        );
    }

    private const EL30_CPN_HISTORY_DAYS = 400;

    private function el30CpnHistoryRow(string $channel): ?ChannelTabulatorColumnSetting
    {
        return ChannelTabulatorColumnSetting::query()
            ->where('channel_name', $channel.'_el30_cpn_history')
            ->first();
    }

    /**
     * Daily SKU count per EL30 Dil % slab: { today, days: { 'YYYY-MM-DD': { '0-0': 353, '0.01-5': 204, ... } } }.
     * Drives the history dot next to each SKUs count in the EL30 Dil % Coupons modal.
     */
    public function el30CpnHistory(string $channel = 'ebay1')
    {
        $channel = $this->normalizeZeroSoldChannel($channel);
        $vis = $this->el30CpnHistoryRow($channel)?->visibility;
        $days = is_array($vis) && is_array($vis['days'] ?? null) ? $vis['days'] : [];
        ksort($days);

        return response()->json([
            'success' => true,
            'today' => now()->toDateString(),
            'days' => $days,
        ]);
    }

    /**
     * Saves today's SKU count for each slab (last write of the day wins).
     * Body: counts = [{ min, max, count }, ...]
     */
    public function saveEl30CpnHistory(Request $request, string $channel = 'ebay1')
    {
        $channel = $this->normalizeZeroSoldChannel($channel);
        $raw = $request->input('counts');
        if (! is_array($raw) || $raw === []) {
            return response()->json(['success' => false, 'message' => 'No counts'], 422);
        }
        $today = now()->toDateString();
        $counts = [];
        foreach (array_slice($raw, 0, 40) as $row) {
            if (! is_array($row) || ! is_numeric($row['min'] ?? null) || ! is_numeric($row['max'] ?? null) || ! is_numeric($row['count'] ?? null)) {
                continue;
            }
            $min = (float) $row['min'];
            $max = (float) $row['max'];
            if ($max < $min) {
                [$min, $max] = [$max, $min];
            }
            $counts[EbayDilCoupon::slabKey($min, $max)] = max(0, (int) $row['count']);
        }
        if ($counts === []) {
            return response()->json(['success' => false, 'message' => 'No valid counts'], 422);
        }

        DB::transaction(function () use ($channel, $today, $counts) {
            $row = ChannelTabulatorColumnSetting::query()
                ->where('channel_name', $channel.'_el30_cpn_history')
                ->lockForUpdate()
                ->first();
            $vis = $row && is_array($row->visibility) ? $row->visibility : [];
            $days = is_array($vis['days'] ?? null) ? $vis['days'] : [];
            $days[$today] = array_merge(is_array($days[$today] ?? null) ? $days[$today] : [], $counts);
            ksort($days);
            if (count($days) > self::EL30_CPN_HISTORY_DAYS) {
                $days = array_slice($days, -self::EL30_CPN_HISTORY_DAYS, null, true);
            }
            ChannelTabulatorColumnSetting::query()->updateOrCreate(
                ['channel_name' => $channel.'_el30_cpn_history'],
                ['visibility' => ['days' => $days], 'column_order' => []]
            );
        });

        return response()->json(['success' => true, 'date' => $today]);
    }

    private function normalizeZeroSoldChannel(string $channel): string
    {
        $channel = strtolower(trim($channel));

        return in_array($channel, ['ebay1', 'ebay2', 'ebay3'], true) ? $channel : 'ebay1';
    }

    /**
     * @return array{enabled:bool,pct:int,coupon_code:string,promotion_id:string,slabs:list<array{min:float,max:float,pct:int}>,promotions:array<string,string>,scope:string,selected_skus:list<string>}
     */
    private function ebayZeroSoldCouponConfig(string $channel = 'ebay1'): array
    {
        $channel = $this->normalizeZeroSoldChannel($channel);
        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', $channel.'_zero_sold_coupon')
            ->first();
        $vis = is_array($row?->visibility) ? $row->visibility : [];
        $pct = isset($vis['pct']) && is_numeric($vis['pct']) ? (int) round((float) $vis['pct']) : 5;
        if ($pct < 5 || $pct > 80) {
            $pct = 5;
        }
        $slabs = EbayDilCoupon::normalize($vis['slabs'] ?? null);
        if ($slabs === []) {
            $slabs = EbayDilCoupon::fromLegacy($row ? $pct : 5);
        }
        $legacyPct = EbayDilCoupon::legacyPct($slabs);
        $service = Ebay1CouponService::for($channel);
        $storedCode = isset($vis['coupon_code']) ? trim((string) $vis['coupon_code']) : '';
        $enabled = $row
            ? filter_var($vis['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)
            : false;
        $promos = [];
        foreach (is_array($vis['promotions'] ?? null) ? $vis['promotions'] : [] as $promoPct => $promoId) {
            $promoId = trim((string) $promoId);
            $promoPctInt = (int) $promoPct;
            if ($promoId !== '' && $promoPctInt >= 5 && $promoPctInt <= 80) {
                $promos[(string) $promoPctInt] = $promoId;
            }
        }
        $selectedSkus = EbayDilCoupon::normalizeSkus($vis['selected_skus'] ?? []);
        $scope = EbayDilCoupon::effectiveScope($vis['scope'] ?? null, $selectedSkus);
        $legacyPromo = isset($vis['promotion_id']) ? trim((string) $vis['promotion_id']) : '';
        if ($legacyPromo !== '' && $legacyPct >= 5 && ! isset($promos[(string) $legacyPct])) {
            $promos[(string) $legacyPct] = $legacyPromo;
        }

        return [
            'enabled' => $enabled,
            'pct' => $legacyPct,
            'slabs' => $slabs,
            'coupon_code' => $storedCode !== '' ? $storedCode : ($legacyPct >= 5 ? $service->zeroSoldCouponCode($legacyPct) : ''),
            'promotion_id' => $legacyPct >= 5 ? ($promos[(string) $legacyPct] ?? $legacyPromo) : '',
            'promotions' => $promos,
            'scope' => $scope,
            'selected_skus' => $selectedSkus,
            // Coupon Automation (its own switch, default OFF). When ON the server job owns the coupon: the page no
            // longer pushes it, so the browser can never enrol an SKU the strict 0-sold rule would remove.
            'automation' => \App\Support\EbayCouponAutomation::isEnabled($channel),
        ];
    }

    /** The per-account Coupon Automation switch + its last scheduled run (read-only). */
    public function ebayCouponAutomationSetting(string $channel = 'ebay1')
    {
        $channel = $this->normalizeZeroSoldChannel($channel);
        $last = \Illuminate\Support\Facades\Cache::get('ebay-coupon-automation:last-run:'.$channel);
        $cfg = $this->ebayZeroSoldCouponConfig($channel);

        return response()->json([
            'channel' => $channel,
            'enabled' => \App\Support\EbayCouponAutomation::isEnabled($channel),
            'coupon_switch' => $cfg['enabled'],
            'last_run' => is_array($last) ? array_intersect_key($last, array_flip([
                'status', 'skipped_reason', 'finished_at', 'enrolled', 'removed', 'failed', 'in_sync', 'eligible', 'orphans', 'stale_metrics', 'blocked_stale', 'sales_probe_ok',
            ])) : null,
        ]);
    }

    /**
     * Turn Coupon Automation ON/OFF for ONE account. It changes only that account's switch row: no coupon is sent to eBay
     * by this request, and Push on Reload / the coupon slabs / the page coupon switch are not touched.
     */
    public function saveEbayCouponAutomation(Request $request, string $channel = 'ebay1')
    {
        $channel = $this->normalizeZeroSoldChannel($channel);
        $enabled = filter_var($request->input('enabled'), FILTER_VALIDATE_BOOLEAN);
        \App\Support\EbayCouponAutomation::set($channel, $enabled);
        Log::info('eBay Coupon Automation switch changed', ['channel' => $channel, 'enabled' => $enabled, 'user' => Auth::user()?->name]);

        return $this->ebayCouponAutomationSetting($channel);
    }
}
