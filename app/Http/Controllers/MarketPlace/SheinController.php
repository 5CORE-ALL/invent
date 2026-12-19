<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\EbaySalesController;
use Illuminate\Http\Request;
use App\Http\Controllers\ApiController;
use App\Models\MarketplacePercentage;
use App\Models\ProductMaster;
use App\Models\SheinDataView;
use App\Models\SheinDailyData;
use App\Models\SheinDailyDataL60;
use App\Models\SheinMetric;
use App\Models\ShopifySku;
use App\Services\SheinShopifySalesService;
use App\Services\SheinApiService;
use App\Services\LmpSkuGroupService;
use App\Services\ChannelPromoPricingService;
use App\Models\AmazonChannelSummary;
use App\Models\AmazonDataView;
use App\Models\ChannelMasterCalculatedData;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection as SupportCollection;
use Carbon\Carbon;
class SheinController extends Controller
{
    protected $apiController;

    public function __construct(ApiController $apiController)
    {
        $this->apiController = $apiController;
    }

    /**
     * Shein margin (0–100) from marketplace_percentages; default 100 when missing.
     */
    private function sheinMarketplaceMarginPercent(): float
    {
        $row = MarketplacePercentage::query()
            ->where('marketplace', 'Shein')
            ->first();

        if (! $row || $row->percentage === null || $row->percentage === '') {
            return 100.0;
        }

        return (float) $row->percentage;
    }

    /**
     * LP and ship from product_master.Values (keys lp, ship); optional model attributes as fallback.
     *
     * @return array{lp: float, ship: float}
     */
    private function lpAndShipFromProductMaster(?ProductMaster $pm): array
    {
        if (! $pm) {
            return ['lp' => 0.0, 'ship' => 0.0];
        }

        $values = is_array($pm->Values)
            ? $pm->Values
            : (is_string($pm->Values) ? (json_decode($pm->Values, true) ?: []) : []);

        $lp = 0.0;
        if (isset($values['lp'])) {
            $lp = (float) $values['lp'];
        } else {
            foreach ($values as $k => $v) {
                if (strtolower((string) $k) === 'lp') {
                    $lp = (float) $v;
                    break;
                }
            }
        }
        if ($lp === 0.0 && isset($pm->lp)) {
            $lp = (float) $pm->lp;
        }

        $ship = 0.0;
        if (isset($values['ship'])) {
            $ship = (float) $values['ship'];
        } else {
            foreach ($values as $k => $v) {
                if (strtolower((string) $k) === 'ship') {
                    $ship = (float) $v;
                    break;
                }
            }
        }
        if ($ship === 0.0 && isset($pm->ship)) {
            $ship = (float) $pm->ship;
        }

        return ['lp' => $lp, 'ship' => $ship];
    }

    /**
     * Robust SKU normalization for cross-table joins.
     *
     * Folds non-breaking spaces (NBSP / narrow NBSP / \xA0) to regular spaces,
     * strips invalid UTF-8, collapses any internal whitespace runs, then uppercases.
     * Without this, `shein_pricing_prices.sku` rarely matches `product_masters.sku`
     * because Excel/Shein CSV exports leak NBSP and double-spaces, and LP/Ship
     * silently fall back to 0. Mirrors AliexpressController::normalizeAeSkuExact.
     */
    private function normalizeSheinSkuExact(string $sku): string
    {
        $sku = str_replace(["\xC2\xA0", "\xE2\x80\xAF", "\xA0"], ' ', trim($sku));
        $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $sku);

        return strtoupper(preg_replace('/\s+/u', ' ', $clean !== false ? $clean : $sku));
    }

    /**
     * Key product_master rows by normalized SKU using a base Collection (not Eloquent\Collection) for safe key lookups.
     */
    private function productMasterByNormalizedSku(): SupportCollection
    {
        $pm = new ProductMaster;
        if (! Schema::hasTable($pm->getTable())) {
            return new SupportCollection;
        }

        $pmCols = ['sku', 'parent', 'Values'];
        foreach (['lp', 'ship'] as $col) {
            if (Schema::hasColumn($pm->getTable(), $col)) {
                $pmCols[] = $col;
            }
        }

        return SupportCollection::make(
            ProductMaster::query()
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->get($pmCols)
                ->all()
        )->keyBy(fn (ProductMaster $r) => $this->normalizeSheinSkuExact((string) $r->sku));
    }

    // Save NR value for a SKU
    public function saveNrToDatabase(Request $request)
    {
        $sku = $request->input('sku');
        $nr = $request->input('nr');

        if (!$sku || $nr === null) {
            return response()->json(['error' => 'SKU and nr are required.'], 400);
        }

        // Flatten properly
        $nrValue = is_array($nr) && isset($nr['NR']) ? $nr['NR'] : $nr;

        $dataView = SheinDataView::firstOrNew(['sku' => $sku]);
        $value = is_array($dataView->value)
            ? $dataView->value
            : (json_decode($dataView->value, true) ?: []);

        // Save correctly
        $value['NR'] = $nrValue;

        $dataView->value = $value;
        $dataView->save();

        return response()->json([
            'success' => true,
            'data' => $dataView
        ]);
    }

    /**
     * Sync L30/L60 orders from Shein API into shein_daily_data / shein_daily_data_l60.
     */
    public function syncOrdersFromApi(Request $request, SheinApiService $sheinApi)
    {
        try {
            $target = strtolower((string) $request->input('target', 'l30')) === 'l60' ? 'l60' : 'l30';
            $days = (int) $request->input('days', $target === 'l60' ? 60 : 30);
            $result = $sheinApi->syncOrdersToDailyData($days, $target);

            return response()->json($result, ($result['success'] ?? false) ? 200 : 500, [], JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (\Throwable $e) {
            Log::error('Shein syncOrdersFromApi failed: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Orders API sync failed: '.$e->getMessage(),
            ], 500, [], JSON_INVALID_UTF8_SUBSTITUTE);
        }
    }

    /**
     * Sync price/stock from Shein API into shein_pricing_prices.
     */
    public function syncPricingFromApi(SheinApiService $sheinApi)
    {
        try {
            $result = $sheinApi->syncPricingPricesFromApi();

            return response()->json($result, ($result['success'] ?? false) ? 200 : 500, [], JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (\Throwable $e) {
            Log::error('Shein syncPricingFromApi failed: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Pricing API sync failed: '.$e->getMessage(),
            ], 500, [], JSON_INVALID_UTF8_SUBSTITUTE);
        }
    }

    /**
     * Get L60 sales statistics from shein_daily_data_l60 (Shein API sync).
     */
    public function getL60Sales(Request $request)
    {
        try {
            $excludedStatuses = ['refund', 'return', 'cancel', 'closed', 'exchange'];
            $rows = SheinDailyDataL60::query()
                ->where(function ($q) use ($excludedStatuses) {
                    foreach ($excludedStatuses as $s) {
                        $q->whereRaw('LOWER(COALESCE(order_status, "")) NOT LIKE ?', ["%{$s}%"]);
                    }
                })
                ->get();

            $totalOrders = 0;
            $totalQuantity = 0;
            $totalSales = 0.0;
            foreach ($rows as $row) {
                $orderNum = trim((string) ($row->order_number ?? ''));
                $sellerSku = trim((string) ($row->seller_sku ?? ''));
                if ($orderNum === '' && $sellerSku === '') {
                    continue;
                }
                $totalOrders++;
                $quantity = max(1, (int) ($row->quantity ?? 0));
                $productPrice = (float) ($row->product_price ?? 0);
                // Sales = Product Price × qty (Seller Hub GMV)
                $lineRevenue = $productPrice * $quantity;
                $totalQuantity += $quantity;
                $totalSales += $lineRevenue;
            }

            $totals = [
                'total_sales' => round($totalSales, 2),
                'total_orders' => $totalOrders,
                'total_quantity' => $totalQuantity,
            ];

            return response()->json([
                'success' => true,
                'data' => $totals,
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching Shein L60 sales from shein_daily_data_l60: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get daily data for Shein tabulator view.
     * Source: Shein Open API sync → shein_daily_data.
     */
    public function getDailyData(Request $request)
    {
        try {
            $productMasters = $this->productMasterByNormalizedSku();
            $normalizeSku = fn ($v) => $this->normalizeSheinSkuExact((string) $v);
            $margin = $this->sheinMarketplaceMarginPercent() / 100;
            [$slabService, $shipSlabRates] = EbaySalesController::shipSlabLookup();

            $data = SheinDailyData::query()
                ->orderByDesc('order_processed_on')
                ->orderByDesc('id')
                ->get()
                ->map(function ($item) use ($productMasters, $normalizeSku, $margin, $slabService, $shipSlabRates) {
                    $key = $item->seller_sku ? $normalizeSku($item->seller_sku) : '';
                    $pm = $key !== '' ? $productMasters->get($key) : null;
                    if (! $pm instanceof ProductMaster) {
                        $pm = null;
                    }
                    $resolved = $this->lpAndShipFromProductMaster($pm);
                    $values = [];
                    if ($pm) {
                        $values = is_array($pm->Values) ? $pm->Values : (is_string($pm->Values) ? json_decode($pm->Values, true) : []);
                        $values = is_array($values) ? $values : [];
                    }
                    $qty = max(1, (int) ($item->quantity ?? 0));
                    $productPrice = (float) ($item->product_price ?? 0);
                    $sales = $productPrice * $qty;
                    $weightAct = EbaySalesController::actWeightLb($values);
                    $tWeight = $weightAct * $qty;
                    $shipCost = EbaySalesController::cogsShipForSku(
                        $slabService,
                        $shipSlabRates,
                        (string) ($item->seller_sku ?? ''),
                        $values,
                        $qty,
                        (string) ($pm->parent ?? '')
                    );
                    $cogs = $resolved['lp'] * $qty;
                    $row = $item->toArray();
                    $row['lp'] = $resolved['lp'];
                    $row['ship'] = $resolved['ship'];
                    $row['t_weight'] = round($tWeight, 2);
                    $row['ship_cost'] = round($shipCost, 2);
                    $row['cogs'] = round($cogs, 2);
                    $row['pft'] = round(($sales * $margin) - $cogs - $shipCost, 2);
                    // Ensure dates are plain strings for Tabulator
                    foreach (['order_processed_on', 'collection_deadline', 'requested_shipping_time', 'delivery_deadline', 'delivery_time'] as $dateField) {
                        if (! empty($row[$dateField]) && ! is_string($row[$dateField])) {
                            try {
                                $row[$dateField] = Carbon::parse($row[$dateField])->format('Y-m-d H:i:s');
                            } catch (\Throwable $e) {
                                $row[$dateField] = (string) $row[$dateField];
                            }
                        }
                    }

                    return $row;
                })
                ->values()
                ->all();

            Log::info('Shein daily data fetched from shein_daily_data (API sync)', [
                'result_count' => count($data),
            ]);

            return response()->json([
                'data' => $data,
                'source' => 'shein_api',
                'marketplace_margin_decimal' => SheinShopifySalesService::sheinMarginDecimal(),
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching Shein daily data: '.$e->getMessage());

            return response()->json(['error' => $e->getMessage(), 'data' => []], 500);
        }
    }

    /**
     * Show Shein tabulator view
     */
    public function sheinTabulatorView()
    {
        $yesterday = Carbon::yesterday('America/Los_Angeles');

        return view('market-places.shein_tabulator_view', [
            'marginPercent' => (int) round($this->sheinMarketplaceMarginPercent()),
            'salesYesterday' => $this->sheinSalesForPacificDay($yesterday),
            'yesterdayLabel' => $yesterday->format('M j, Y'),
        ]);
    }

    /**
     * Y Sales: one complete Pacific day from shein_daily_data. Same definition as the
     * tabulator Total Revenue badge: product price × qty (qty min 1), skipping
     * refunded / returned / cancelled / closed / exchanged orders.
     */
    private function sheinSalesForPacificDay(Carbon $day): float
    {
        try {
            [$from, $to] = \App\Services\SheinApiService::shanghaiSqlBounds(
                $day->copy()->startOfDay(),
                $day->copy()->endOfDay()
            );

            $sales = 0.0;
            SheinDailyData::query()
                ->whereBetween('order_processed_on', [$from, $to])
                ->get(['order_number', 'seller_sku', 'order_status', 'quantity', 'product_price'])
                ->each(function ($row) use (&$sales) {
                    if (trim((string) $row->order_number) === '' && trim((string) $row->seller_sku) === '') {
                        return;
                    }
                    $status = strtolower((string) ($row->order_status ?? ''));
                    foreach (['refund', 'return', 'cancel', 'closed', 'exchange'] as $skip) {
                        if (str_contains($status, $skip)) {
                            return;
                        }
                    }
                    $sales += (float) ($row->product_price ?? 0) * max(1, (int) ($row->quantity ?? 0));
                });

            return round($sales, 2);
        } catch (\Throwable $e) {
            Log::warning('Shein Y Sales failed: '.$e->getMessage());

            return 0.0;
        }
    }

    /**
     * Save column visibility preferences
     */
    public function saveSheinColumnVisibility(Request $request)
    {
        try {
            $visibility = $request->input('visibility', []);
            $userId = auth()->id() ?? 'guest';
            
            cache()->put("shein_column_visibility_{$userId}", $visibility, now()->addYear());
            
            return response()->json([
                'success' => true,
                'message' => 'Column visibility saved'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get column visibility preferences
     */
    public function getSheinColumnVisibility()
    {
        $userId = auth()->id() ?? 'guest';
        $visibility = cache()->get("shein_column_visibility_{$userId}", []);
        
        return response()->json($visibility);
    }

    // =========================================================================
    // SHEIN PRICING PAGE  (mirrors AliExpress pricing page exactly)
    // =========================================================================

    public function sheinBadgeChartData(\Illuminate\Http\Request $request)
    {
        try {
            $metric = (string) $request->input('metric', 'avg_gpft');
            $days = max(0, (int) $request->input('days', 30));

            $validMetrics = [
                'total_pft', 'total_sales', 'avg_gpft', 'avg_roi',
                'total_al30', 'avg_dil', 'total_cogs', 'missing_count', 'map_count', 'nmap_count',
                'total_sku', 'zero_sold', 'more_sold', 'total_views', 'cvr',
            ];
            if (!in_array($metric, $validMetrics, true)) {
                return response()->json(['success' => false, 'message' => 'Invalid metric'], 400);
            }

            $query = AmazonChannelSummary::where('channel', 'shein')
                ->orderBy('snapshot_date', 'asc');
            if ($days > 0) {
                $startDate = now('America/Los_Angeles')->subDays($days)->toDateString();
                $query->where('snapshot_date', '>=', $startDate);
            }
            $rows = $query->get(['snapshot_date', 'summary_data']);

            $data = [];
            foreach ($rows as $row) {
                $sd    = is_array($row->summary_data)
                       ? $row->summary_data
                       : (json_decode($row->summary_data ?? '{}', true) ?: []);
                $value = (float) ($sd[$metric] ?? 0);
                $data[] = [
                    'date'  => optional($row->snapshot_date)->format('M d'),
                    'value' => $value,
                ];
            }

            return response()->json(['success' => true, 'data' => $data]);
        } catch (\Exception $e) {
            Log::error('Shein badge chart data error: ' . $e->getMessage());
            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    public function sheinPricingView()
    {
        return view('market-places.shein_pricing_view');
    }

    /**
     * Strip invalid UTF-8 from a string (legacy DB / CSV bytes mis-labeled as UTF-8).
     */
    private function sanitizeUtf8String(string $s): string
    {
        if ($s === '') {
            return $s;
        }
        $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $s);

        return $clean !== false ? $clean : '';
    }

    /**
     * @param  mixed  $data
     * @return mixed
     */
    private function sanitizeUtf8Recursive($data)
    {
        if (is_array($data)) {
            $out = [];
            foreach ($data as $k => $v) {
                $key = is_string($k) ? $this->sanitizeUtf8String($k) : $k;
                $out[$key] = $this->sanitizeUtf8Recursive($v);
            }

            return $out;
        }
        if (is_string($data)) {
            return $this->sanitizeUtf8String($data);
        }

        return $data;
    }

    public function getSheinPricingData(Request $request)
    {
        try {
            $normalizeSku = fn($v) => $this->normalizeSheinSkuExact((string) $v);

            // ── 1. All uploaded prices (base SKU list)
            $pricingBySku = SupportCollection::make(
                \App\Models\SheinPricingPrice::query()
                    ->get(['sku', 'price', 'original_price', 'special_offer_price', 'shein_stock'])
                    ->all()
            )->keyBy(fn ($r) => $normalizeSku($r->sku));

            // ── 2. Product master → LP / Ship (Support Collection keyed by normalized SKU)
            $pmTable = (new ProductMaster)->getTable();
            $productMasterBySku = new SupportCollection();
            $pmHasLpCol = false;
            $pmHasShipCol = false;
            if (Schema::hasTable($pmTable)) {
                $pmHasLpCol = Schema::hasColumn($pmTable, 'lp');
                $pmHasShipCol = Schema::hasColumn($pmTable, 'ship');
                $pmLiteCols = ['id', 'sku', 'parent', 'Values'];
                if ($pmHasLpCol) {
                    $pmLiteCols[] = 'lp';
                }
                if ($pmHasShipCol) {
                    $pmLiteCols[] = 'ship';
                }
                $productMasterBySku = SupportCollection::make(
                    ProductMaster::query()
                        ->whereNotNull('sku')->where('sku', '!=', '')
                        ->whereRaw('UPPER(sku) NOT LIKE ?', ['%PARENT%'])
                        ->get($pmLiteCols)
                        ->all()
                )->keyBy(fn ($r) => $normalizeSku($r->sku));
            }

            // ── 3. Shein sales — one live GROUP BY (no second daily-data scan)
            $percentage = $this->sheinMarketplaceMarginPercent();
            $margin = $percentage / 100;
            [$slabService, $shipSlabRates] = EbaySalesController::shipSlabLookup();
            $excludedStatuses = ['refund', 'return', 'cancel', 'closed', 'exchange'];
            $groupedSales = SheinDailyData::query()
                ->whereNotNull('seller_sku')->where('seller_sku', '!=', '')
                ->where(function ($q) use ($excludedStatuses) {
                    foreach ($excludedStatuses as $s) {
                        $q->whereRaw('LOWER(COALESCE(order_status, "")) NOT LIKE ?', ["%{$s}%"]);
                    }
                })
                ->selectRaw('seller_sku, SUM(GREATEST(COALESCE(quantity, 0), 1)) as al30, SUM(COALESCE(product_price, 0) * GREATEST(COALESCE(quantity, 0), 1)) as sales, SUM(COALESCE(commission, 0)) as commission, COUNT(*) as orders')
                ->groupBy('seller_sku')
                ->get();
            // Sh L7 = units sold in the last 7 Pacific days (shein_daily_data, same status exclusions as the L30 above)
            // — feeds "Sh L7 Sold" and "PSh L30".
            $shL7Map = [];
            try {
                [$l7Start, $l7End] = \App\Support\Marketplace\SoldWindows::bounds(7, 0);
                [$l7From, $l7To] = SheinApiService::shanghaiSqlBounds($l7Start, $l7End);
                $shL7Map = \App\Support\Marketplace\SoldWindows::sumBySku(
                    DB::table('shein_daily_data')
                        ->whereNotNull('seller_sku')->where('seller_sku', '!=', '')
                        ->whereBetween('order_processed_on', [$l7From, $l7To])
                        ->where(function ($q) use ($excludedStatuses) {
                            foreach ($excludedStatuses as $s) {
                                $q->whereRaw('LOWER(COALESCE(order_status, "")) NOT LIKE ?', ["%{$s}%"]);
                            }
                        }),
                    'seller_sku',
                    'quantity'
                );
            } catch (\Throwable $e) {
                Log::warning('Shein Sh L7 lookup failed: ' . $e->getMessage());
            }
            $salesAggArr = [];
            $spCogs = 0.0;
            $spPft = 0.0;
            $spOrders = 0;
            $spQty = 0.0;
            $spSales = 0.0;
            $spCommission = 0.0;
            foreach ($groupedSales as $row) {
                $key = $normalizeSku($row->seller_sku);
                $qty = (float) ($row->al30 ?? 0);
                $rev = (float) ($row->sales ?? 0);
                $spOrders += (int) ($row->orders ?? 0);
                $spQty += $qty;
                $spSales += $rev;
                $spCommission += (float) ($row->commission ?? 0);
                if ($key === '') {
                    continue;
                }
                if (! isset($salesAggArr[$key])) {
                    $salesAggArr[$key] = ['al30' => 0, 'sales' => 0.0];
                }
                $salesAggArr[$key]['al30'] += $qty;
                $salesAggArr[$key]['sales'] += $rev;
            }
            $lineRows = SheinDailyData::query()
                ->whereNotNull('seller_sku')->where('seller_sku', '!=', '')
                ->where(function ($q) use ($excludedStatuses) {
                    foreach ($excludedStatuses as $s) {
                        $q->whereRaw('LOWER(COALESCE(order_status, "")) NOT LIKE ?', ["%{$s}%"]);
                    }
                })
                ->get(['seller_sku', 'quantity', 'product_price']);
            foreach ($lineRows as $line) {
                $key = $normalizeSku($line->seller_sku);
                $qty = max(1, (int) ($line->quantity ?? 0));
                $sales = (float) ($line->product_price ?? 0) * $qty;
                $pm = $productMasterBySku->get($key);
                $pm = $pm instanceof ProductMaster ? $pm : null;
                $resolved = $this->lpAndShipFromProductMaster($pm);
                $values = [];
                if ($pm) {
                    $values = is_array($pm->Values) ? $pm->Values : (is_string($pm->Values) ? json_decode($pm->Values, true) : []);
                    $values = is_array($values) ? $values : [];
                }
                $weightAct = EbaySalesController::actWeightLb($values);
                $shipCost = EbaySalesController::cogsShipForSku(
                    $slabService,
                    $shipSlabRates,
                    (string) ($line->seller_sku ?? ''),
                    $values,
                    $qty,
                    (string) ($pm->parent ?? '')
                );
                $lineCogs = $resolved['lp'] * $qty;
                $spCogs += $lineCogs;
                $spPft += ($sales * $margin) - $lineCogs - $shipCost;
            }
            $salesAgg = SupportCollection::make($salesAggArr)->map(fn ($a) => (object) $a);
            $salesPage = [
                'total_orders' => $spOrders,
                'total_quantity' => (int) $spQty,
                'total_sales' => round($spSales, 2),
                'total_cogs' => round($spCogs, 2),
                'total_pft' => round($spPft, 2),
                'pft_percentage' => round($spSales) != 0.0 ? (float) round(round($spPft) / round($spSales) * 100) : 0.0,
                'roi_percentage' => round($spCogs) != 0.0 ? (float) round(round($spPft) / round($spCogs) * 100) : 0.0,
                'avg_price' => round($spQty > 0 ? $spSales / $spQty : 0.0, 2),
                'total_commission' => round($spCommission, 2),
            ];

            // ── 4. Shopify → INV / OV L30. Product Master map first, then Shopify SKU.
            $shopifyByProductSku = ShopifySku::mapByProductSkus(
                $productMasterBySku->map(fn ($pm) => (string) ($pm->sku ?? ''))->filter()->unique()->values()->all()
            );
            $shopifyBySku = SupportCollection::make(
                ShopifySku::query()->get(['sku', 'inv', 'quantity', 'image_src'])->all()
            )->keyBy(fn ($r) => $normalizeSku($r->sku));

            $viewMetaBySku = SupportCollection::make(
                SheinDataView::query()->get(['sku', 'value'])->all()
            )->keyBy(fn ($r) => $normalizeSku($r->sku));

            // ── 5a. API page views from shein_metrics (FetchSheinData / shein:sync)
            $viewsBySku = [];
            // SKUs that have a Shein skuCode (shein_metrics, filled by the Shein sync). A price row without one is a leftover
            // of a SKU that is no longer on Shein (renamed / delisted): it cannot be pushed, so it is "missing", not blue.
            $sheinCodeBySku = [];
            if (Schema::hasTable('shein_metrics') && Schema::hasColumn('shein_metrics', 'views')) {
                foreach (SheinMetric::query()->whereNotNull('sku')->where('sku', '!=', '')->get(['sku', 'views', 'shein_sku_code']) as $metric) {
                    $nk = $normalizeSku($metric->sku);
                    $views = (int) ($metric->views ?? 0);
                    if ($nk === '') {
                        continue;
                    }
                    if (trim((string) ($metric->shein_sku_code ?? '')) !== '') {
                        $sheinCodeBySku[$nk] = trim((string) $metric->shein_sku_code);
                    }
                    if (! isset($viewsBySku[$nk]) || $views >= (int) ($viewsBySku[$nk] ?? 0)) {
                        $viewsBySku[$nk] = $views;
                    }
                }
            }

            // ── 5b. Buyer / Seller links from shein_listing_statuses
            $linksBySku = SupportCollection::make(
                \App\Models\SheinListingStatus::query()->get(['sku', 'value'])->all()
            )->keyBy(fn ($r) => $normalizeSku($r->sku));

            // ── 5c. LMP competitor prices/links from shein_lmp
            $lmpBySku = new SupportCollection();
            if (Schema::hasTable('shein_lmp')) {
                $lmpCols = ['sku', 'price_1', 'url_1', 'price_2', 'url_2', 'price_3', 'url_3', 'price_4', 'url_4'];
                if (Schema::hasColumn('shein_lmp', 'ignored_1')) {
                    $lmpCols = array_merge($lmpCols, ['ignored_1', 'ignored_2', 'ignored_3', 'ignored_4']);
                }
                $lmpBySku = SupportCollection::make(
                    \App\Models\SheinLmp::query()->get($lmpCols)->all()
                )->keyBy(fn ($r) => $normalizeSku($r->sku));
            }

            // Listed Shein SKUs stay on the page. In-stock Product Master SKUs stay too.
            $skuSet = [];
            foreach ($pricingBySku->keys() as $k) {
                $skuSet[(string) $k] = true;
            }
            foreach ($productMasterBySku->keys() as $k) {
                $pm = $productMasterBySku->get($k);
                $shopifyRow = ($pm && isset($shopifyByProductSku[$pm->sku]))
                    ? $shopifyByProductSku[$pm->sku]
                    : $shopifyBySku->get($k);
                if ($shopifyRow && (int) ($shopifyRow->inv ?? 0) > 0) {
                    $skuSet[(string) $k] = true;
                }
            }
            $allNormalizedSkus = collect(array_keys($skuSet));

            if (! $pmHasLpCol || ! $pmHasShipCol) {
                $neededPmIds = [];
                foreach ($allNormalizedSkus as $nk) {
                    $pm = $productMasterBySku->get($nk);
                    if ($pm && isset($pm->id)) {
                        $neededPmIds[] = (int) $pm->id;
                    }
                }
                $valuesById = [];
                foreach (array_chunk(array_values(array_unique($neededPmIds)), 400) as $chunk) {
                    foreach (ProductMaster::query()->whereIn('id', $chunk)->get(['id', 'Values']) as $pm) {
                        $valuesById[(int) $pm->id] = $pm->Values;
                    }
                }
                foreach ($productMasterBySku as $pm) {
                    $pm->Values = $valuesById[(int) ($pm->id ?? 0)] ?? [];
                }
            }

            $promoService = app(ChannelPromoPricingService::class);
            $decodedPromo = [];
            foreach ($viewMetaBySku as $rec) {
                $meta = $rec->value ?? [];
                if (! is_array($meta)) {
                    $meta = is_string($meta) ? (json_decode($meta, true) ?: []) : [];
                }
                $key = strtoupper(trim((string) ($rec->sku ?? '')));
                if ($key !== '' && $meta !== []) {
                    $decodedPromo[$key] = $meta;
                }
            }
            $promoMap = $promoService->mapFromDecodedValues($decodedPromo);

            // Std Prc only for listed Shein SKUs — skip the full-catalog amazon_data_view scan.
            $amazonStandardPrices = [];
            $listedSkus = [];
            foreach ($pricingBySku as $pr) {
                $s = trim((string) ($pr->sku ?? ''));
                if ($s !== '') {
                    $listedSkus[] = $s;
                }
            }
            foreach (array_chunk(array_values(array_unique($listedSkus)), 400) as $chunk) {
                foreach (AmazonDataView::query()->whereIn('sku', $chunk)->get(['sku', 'value']) as $adv) {
                    $val = is_array($adv->value)
                        ? $adv->value
                        : (json_decode((string) ($adv->value ?? ''), true) ?: []);
                    $std = $val['STANDARD_PRICE'] ?? null;
                    if (is_numeric($std) && (float) $std > 0) {
                        $amazonStandardPrices[strtoupper(trim((string) $adv->sku))] = round((float) $std, 2);
                    }
                }
            }

            $lmpLookupSkus = [];
            foreach ($allNormalizedSkus as $nk) {
                $pm = $productMasterBySku->get($nk);
                $pr = $pricingBySku->get($nk);
                $sku = trim((string) (($pm->sku ?? null) ?: ($pr->sku ?? $nk)));
                if ($sku !== '') {
                    $lmpLookupSkus[] = $sku;
                }
            }
            $lmpGroupService = new LmpSkuGroupService();
            try {
                $lmpGroupService->prepareForSkus($lmpLookupSkus);
            } catch (\Throwable $e) {
                Log::warning('LmpSkuGroupService prepare failed (Shein): ' . $e->getMessage());
            }

            // ── 6. Build rows
            $rows = [];
            foreach ($allNormalizedSkus as $normalizedSku) {
                $priceRow   = $pricingBySku->get($normalizedSku);
                $origPrice  = $priceRow ? (float) ($priceRow->original_price      ?? 0) : 0;
                $spOffer    = $priceRow ? (float) ($priceRow->special_offer_price  ?? 0) : 0;
                $sheinStock = $priceRow ? (int)   ($priceRow->shein_stock          ?? 0) : 0;

                $productMaster = $productMasterBySku->get($normalizedSku);
                if (! $productMaster instanceof ProductMaster) {
                    $productMaster = null;
                }
                $resolved = $this->lpAndShipFromProductMaster($productMaster);
                $lp   = $resolved['lp'];
                $ship = $resolved['ship'];

                $sale  = $salesAgg->get($normalizedSku);
                $al30  = $sale ? (float) $sale->al30 : 0;
                // Actual L30 revenue from API-synced shein_daily_data.
                // Fall back to theoretical al30 × special_offer only when qty exists but revenue missing.
                $sales = $sale ? (float) ($sale->sales ?? 0) : 0;
                if ($sales <= 0 && $al30 > 0 && $spOffer > 0) {
                    $sales = $al30 * $spOffer;
                }

                $shopifyRow = ($productMaster && isset($shopifyByProductSku[$productMaster->sku]))
                    ? $shopifyByProductSku[$productMaster->sku]
                    : $shopifyBySku->get($normalizedSku);
                $inv        = $shopifyRow ? (int) ($shopifyRow->inv      ?? 0) : 0;
                $ovL30      = $shopifyRow ? (int) ($shopifyRow->quantity ?? 0) : 0;
                $imageSrc   = $shopifyRow ? ($shopifyRow->image_src      ?? null) : null;

                $metaRecord = $viewMetaBySku->get($normalizedSku);
                $meta       = $metaRecord ? ($metaRecord->value ?? []) : [];
                if (! is_array($meta)) {
                    $meta = [];
                }
                $nr         = $this->resolveSheinNrFromMeta($meta, $productMaster !== null);
                $sprice     = isset($meta['SPRICE']) ? (float) $meta['SPRICE'] : 0;

                // Use special_offer_price only for all calculations
                $calcPrice  = $spOffer;
                $profit = ($calcPrice * $margin) - $lp - $ship;
                $gpft   = $calcPrice > 0 ? ($profit / $calcPrice) * 100 : 0;
                $groi   = $lp        > 0 ? ($profit / $lp)         * 100 : 0;
                $sgpft  = $sprice > 0 ? round((($sprice * $margin - $lp - $ship) / $sprice) * 100, 2) : 0;
                $sroi   = ($sprice > 0 && $lp > 0) ? round((($sprice * $margin - $lp - $ship) / $lp) * 100, 2) : 0;

                $displaySku = $productMaster?->sku ?? ($priceRow->sku ?? $normalizedSku);
                // Shein answered "invalid skuCode" for the code we still hold: the listing is gone, nothing can be pushed.
                $deadSheinCode = trim((string) (is_array($meta) ? ($meta['SHEIN_SKU_INVALID_CODE'] ?? '') : ''));
                $isMissingShein = ! $priceRow || $spOffer <= 0
                    || ($sheinCodeBySku !== [] && ! isset($sheinCodeBySku[$normalizedSku]))
                    || ($deadSheinCode !== '' && ($sheinCodeBySku[$normalizedSku] ?? null) === $deadSheinCode);

                if ($isMissingShein) {
                    $mapValue = '';
                } else {
                    $adiff = abs($inv - $sheinStock);
                    $mapValue = $this->sheinInvWithinMapTolerance((float) $inv, (float) $sheinStock)
                        ? 'Map'
                        : 'N Map|' . (int) round($adiff);
                }

                // Buyer / Seller links
                $linkRecord = $linksBySku->get($normalizedSku);
                $linkVal = $linkRecord
                    ? (is_array($linkRecord->value) ? $linkRecord->value : (json_decode($linkRecord->value, true) ?: []))
                    : [];
                $buyerLink  = $linkVal['buyer_link']  ?? '';
                $sellerLink = $linkVal['seller_link'] ?? '';
                // NR/REQ status — prefer shein_listing_statuses.nr_req (same source as listing-shein),
                // fall back to meta-derived value, then INV-based default.
                $nrReq = $linkVal['nr_req'] ?? $nr ?? ($inv > 0 ? 'REQ' : 'NR');

                // LMP competitor entries merged across Sku Link LMP group (same as ebay-tabulator-view)
                $linkedLmpSkus = $this->sheinLinkedLmpSkusFor($lmpGroupService, (string) $displaySku);
                $lmpEntries = [];
                $seenLmp = [];
                foreach ($linkedLmpSkus as $linkedSku) {
                    $linkedNorm = $normalizeSku($linkedSku);
                    foreach ($this->sheinLmpEntriesFrom($lmpBySku->get($linkedNorm)) as $entry) {
                        $dedupeKey = ((string) ($entry['price'] ?? '')) . '|' . strtoupper(trim((string) ($entry['link'] ?? '')));
                        if (isset($seenLmp[$dedupeKey])) {
                            continue;
                        }
                        $seenLmp[$dedupeKey] = true;
                        $entry['source_sku'] = $linkedSku;
                        $lmpEntries[] = $entry;
                    }
                }
                $lmpPrice = $this->sheinLowestFromEntries($lmpEntries);
                $lmpLink = null;
                foreach ($lmpEntries as $entry) {
                    if (! empty($entry['ignored'])) {
                        continue;
                    }
                    if ($lmpPrice !== null && (float) ($entry['price'] ?? 0) === (float) $lmpPrice) {
                        $lmpLink = $entry['link'] ?? null;
                        break;
                    }
                }

                $stdPrc = $amazonStandardPrices[strtoupper(trim((string) $displaySku))] ?? null;
                if ($stdPrc === null && ! empty($linkedLmpSkus)) {
                    foreach ($linkedLmpSkus as $linkedSku) {
                        $linkedKey = strtoupper(trim((string) $linkedSku));
                        if ($linkedKey !== '' && isset($amazonStandardPrices[$linkedKey])) {
                            $stdPrc = $amazonStandardPrices[$linkedKey];
                            break;
                        }
                    }
                }

                $row = [
                    'sku'          => trim((string) $displaySku),
                    'parent'       => $productMaster ? (trim((string) ($productMaster->parent ?? '')) ?: null) : null,
                    'is_parent'    => false,
                    'image'        => $imageSrc,
                    'B Link'       => $buyerLink,
                    'S Link'       => $sellerLink,
                    'NR'           => $nr,
                    'nr_req'       => $nrReq,
                    'is_missing_shein' => $isMissingShein,
                    'missing'      => $isMissingShein ? 'M' : '',
                    'map'          => $mapValue,
                    'gpft'         => round($gpft,  2),
                    'groi'         => round($groi,  2),
                    'profit'       => round($profit, 2),
                    'sales'        => round($sales,  2),
                    'al30'         => (int) round($al30),
                    'zs_l30'       => (int) round($al30),   // 0 Sold Automation: same units the server job counts
                    'Sh L7'        => \App\Support\Marketplace\SoldWindows::lookup($shL7Map, $productMaster->sku ?? null, (string) $normalizedSku),
                    'lp'           => round($lp,   2),
                    'ship'         => round($ship,  2),
                    'sprice'       => round($sprice, 2),
                    'sgpft'        => round($sgpft, 2),
                    'sroi'         => round($sroi,  2),
                    '_margin'      => round($margin, 4),
                    'inv'          => $inv,
                    'shein_stock'      => $sheinStock,
                    'original_price'   => round($origPrice, 2),
                    'special_offer'    => round($spOffer,   2),
                    'calc_price'       => round($calcPrice, 2),
                    'ov_l30'       => $ovL30,
                    'views'        => (int) ($viewsBySku[$normalizedSku] ?? 0),
                    'cvr'          => ((int) ($viewsBySku[$normalizedSku] ?? 0)) > 0
                        ? round(($al30 / (int) $viewsBySku[$normalizedSku]) * 100, 2)
                        : 0,
                    'dil_percent'  => $inv > 0 ? round(($ovL30 / $inv) * 100, 2) : 0,
                    'lmp_price'    => $lmpPrice,
                    'lmp_link'     => $lmpLink,
                    'lmp_entries'  => $lmpEntries,
                    'linked_lmp_skus' => $linkedLmpSkus,
                    'STANDARD_PRICE' => $stdPrc,
                    // Push meta written by the server auto push (shein:sprc-dil-auto-push) and the page push.
                    'SPRICE_STATUS' => $meta['SPRICE_STATUS'] ?? null,
                    'SPRICE_STATUS_UPDATED_AT' => $meta['SPRICE_STATUS_UPDATED_AT'] ?? null,
                    'SPRICE_PUSHED_VALUE' => isset($meta['SPRICE_PUSHED_VALUE']) && is_numeric($meta['SPRICE_PUSHED_VALUE'])
                        ? (float) $meta['SPRICE_PUSHED_VALUE']
                        : null,
                    'SPRICE_PUSHED_AT' => $meta['SPRICE_PUSHED_AT'] ?? null,
                ];
                $rows[] = $promoService->applyToRow($row, $promoMap, (string) $displaySku);
            }

            // Sort by parent groups then by SKU
            usort($rows, static function ($a, $b) {
                $pa = (string) ($a['parent'] ?? '');
                $pb = (string) ($b['parent'] ?? '');
                if ($pa === '' && $pb === '') return strnatcasecmp($a['sku'], $b['sku']);
                if ($pa === '') return 1;
                if ($pb === '') return -1;
                $cmp = strnatcasecmp($pa, $pb);
                return $cmp !== 0 ? $cmp : strnatcasecmp($a['sku'], $b['sku']);
            });

            foreach ($rows as $i => $row) {
                foreach (['sku', 'parent', 'image', 'B Link', 'S Link'] as $field) {
                    if (isset($row[$field]) && is_string($row[$field])) {
                        $rows[$i][$field] = $this->sanitizeUtf8String($row[$field]);
                    }
                }
            }

            $snapshotRows = $rows;
            $snapshotSales = $salesPage;
            dispatch(function () use ($snapshotRows, $snapshotSales) {
                try {
                    app(self::class)->persistSheinPricingSnapshot($snapshotRows, $snapshotSales);
                } catch (\Throwable $e) {
                    Log::error('Shein pricing snapshot afterResponse failed: '.$e->getMessage());
                }
            })->afterResponse();

            $jsonFlags = JSON_INVALID_UTF8_SUBSTITUTE;
            if (defined('JSON_UNESCAPED_UNICODE')) {
                $jsonFlags |= JSON_UNESCAPED_UNICODE;
            }

            // Wrap rows + sales-page totals so pricing badges match /shein-tabulator
            return response()->json([
                'data' => $rows,
                'sales_page' => $salesPage,
            ], 200, [], $jsonFlags);
        } catch (\Exception $e) {
            Log::error('Shein pricing data error: ' . $e->getMessage());
            $msg = $this->sanitizeUtf8String($e->getMessage());

            return response()->json(['error' => $msg], 500, [], JSON_INVALID_UTF8_SUBSTITUTE);
        }
    }

    /**
     * NR for map/missing rules — mirrors Amazon NRL → NR (REQ vs NR).
     *
     * @param  array<string, mixed>  $meta
     */
    private function resolveSheinNrFromMeta(array $meta, bool $hasProductMaster): ?string
    {
        $nrl = strtoupper(trim((string) ($meta['NRL'] ?? '')));
        if ($nrl === 'NRL') {
            return 'NR';
        }
        if ($nrl === 'REQ') {
            return 'REQ';
        }

        $nr = $meta['NR'] ?? $meta['NRP'] ?? null;
        if (is_bool($nr)) {
            return $nr ? 'NR' : ($hasProductMaster ? 'REQ' : null);
        }
        $nrOut = strtoupper(trim((string) $nr));
        if ($nrOut === 'NR' || $nrOut === 'NRL') {
            return 'NR';
        }
        if ($nrOut === 'REQ' || $nrOut === 'TRUE' || $nrOut === '1') {
            return $nrOut === 'REQ' ? 'REQ' : ($hasProductMaster ? 'REQ' : null);
        }

        return $hasProductMaster ? 'REQ' : null;
    }

    /** INV vs Shein stock = Map if diff ≤ 3 units OR ≤ 3% of Shopify INV (amazon INV vs INV_AMZ). */
    private function sheinInvWithinMapTolerance(float $inv, float $sheinStock): bool
    {
        if ($inv <= 0) {
            return true;
        }
        $diff = abs($inv - $sheinStock);
        if ($diff <= 3.0) {
            return true;
        }

        return $diff <= ($inv * 0.03);
    }

    /**
     * N Map SKU rows from /shein-pricing tabular data — same rules as countSheinPricingBadgeTotals.
     * Used by /map-issues/channel/shein (same pattern as TikTok nmapSkuRowsFromTabular).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{sku: string, channel_sku: string, inv: float, channel_inv: float, diff: float}>
     */
    public static function nmapSkuRowsFromPricing(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (is_object($row)) {
                $row = (array) $row;
            }
            if (! is_array($row) || ! empty($row['is_parent'])) {
                continue;
            }

            $inv = (float) ($row['inv'] ?? 0);
            $nrValue = strtoupper(trim((string) (($row['nr_req'] ?? '') ?: ($row['NR'] ?? ''))));
            $isMissingShein = (bool) ($row['is_missing_shein'] ?? false)
                || strtoupper(trim((string) ($row['missing'] ?? ''))) === 'M';
            $rowPrice = (float) ($row['special_offer'] ?? 0);
            $sheinStock = (float) ($row['shein_stock'] ?? 0);

            if ($inv <= 0 || $nrValue !== 'REQ') {
                continue;
            }
            if ($isMissingShein || $rowPrice <= 0) {
                continue;
            }
            if ($sheinStock <= 0) {
                continue;
            }

            $diff = abs($inv - $sheinStock);
            $within = $diff <= 3.0 || $diff <= ($inv * 0.03);
            if ($within) {
                continue;
            }

            $sku = trim((string) ($row['sku'] ?? $row['(Child) sku'] ?? ''));
            if ($sku === '') {
                continue;
            }

            $out[] = [
                'sku' => $sku,
                'channel_sku' => $sku,
                'inv' => $inv,
                'channel_inv' => $sheinStock,
                'diff' => $diff,
            ];
        }

        return $out;
    }

    /**
     * Map / Miss / NMap — same rules as shein_pricing_view badges (ebay2-aligned):
     * Map/NMap only when listed + both INV and Shein stock > 0.
     */
    public static function unwrapSheinPricingRows($payload): array
    {
        if (! is_array($payload)) {
            return [];
        }
        if (isset($payload['data']) && is_array($payload['data'])) {
            return $payload['data'];
        }

        return array_is_list($payload) ? $payload : [];
    }

    public static function countSheinPricingBadgeTotals(iterable $rows): array
    {
        if (is_array($rows) && isset($rows['data']) && is_array($rows['data'])) {
            $rows = $rows['data'];
        }

        $map = 0;
        $miss = 0;
        $nmap = 0;
        $sumViews = 0;
        $sumAl30 = 0;

        foreach ($rows as $row) {
            if (is_object($row)) {
                $row = (array) $row;
            }
            if (! is_array($row) || ! empty($row['is_parent'])) {
                continue;
            }

            $sumViews += (int) ($row['views'] ?? 0);
            $sumAl30 += (float) ($row['al30'] ?? 0);

            $inv = (float) ($row['inv'] ?? 0);
            $nrValue = strtoupper(trim((string) (($row['nr_req'] ?? '') ?: ($row['NR'] ?? ''))));
            $isMissingShein = (bool) ($row['is_missing_shein'] ?? false)
                || strtoupper(trim((string) ($row['missing'] ?? ''))) === 'M';
            $rowPrice = (float) ($row['special_offer'] ?? 0);
            $sheinStock = (float) ($row['shein_stock'] ?? 0);

            if ($inv <= 0 || $nrValue !== 'REQ') {
                continue;
            }

            if ($isMissingShein || $rowPrice <= 0) {
                $miss++;
                continue;
            }

            // Both sides need stock (same as sheinRowIsListedForMap)
            if ($sheinStock <= 0) {
                continue;
            }

            $diff = abs($inv - $sheinStock);
            $within = $diff <= 3.0 || $diff <= ($inv * 0.03);
            if ($within) {
                $map++;
            } else {
                $nmap++;
            }
        }

        return [
            'map' => $map,
            'miss' => $miss,
            'nmap' => $nmap,
            'total_views' => $sumViews,
            'cvr_pct' => $sumViews > 0 ? round(($sumAl30 / $sumViews) * 100, 2) : 0.0,
        ];
    }

    /**
     * Persist daily summary for badge charts.
     * Sales / GPFT / GROI use /shein-tabulator sales_page totals; other counts use pricing rows.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $salesPage
     */
    public function persistSheinPricingSnapshot(array $rows, array $salesPage = []): void
    {
        $this->saveSheinPricingSnapshot($rows, $salesPage);
    }

    private function saveSheinPricingSnapshot(array $rows, array $salesPage = []): void
    {
        try {
            $today = now()->toDateString();
            $children = collect($rows)->filter(fn ($r) => empty($r['is_parent']));
            if ($children->isEmpty()) {
                return;
            }

            $totalAl30 = 0.0;
            $zeroSold = 0;
            $moreSold = 0;
            $dilSum = 0.0;
            $dilCount = 0;
            $badgeTotals = self::countSheinPricingBadgeTotals($children);
            $missingCount = $badgeTotals['miss'];
            $mapCount = $badgeTotals['map'];
            $nmapCount = $badgeTotals['nmap'];

            foreach ($children as $row) {
                $inv = (float) ($row['inv'] ?? 0);
                $al30 = (float) ($row['al30'] ?? 0);
                $ovL30 = (float) ($row['ov_l30'] ?? 0);

                $totalAl30 += $al30;
                if ($al30 === 0.0) {
                    $zeroSold++;
                } else {
                    $moreSold++;
                }
                if ($inv > 0.0) {
                    $dilSum += ($ovL30 / $inv) * 100;
                    $dilCount++;
                }
            }

            if ($salesPage === []) {
                $salesPage = SheinShopifySalesService::computeSalesPageTotals();
            }

            $totalSku = $children->count();
            $avgDil = $dilCount > 0 ? $dilSum / $dilCount : 0.0;

            $summaryData = [
                'total_sku' => $totalSku,
                'total_sales' => round((float) ($salesPage['total_sales'] ?? 0), 2),
                'total_pft' => round((float) ($salesPage['total_pft'] ?? 0), 2),
                'total_cogs' => round((float) ($salesPage['total_cogs'] ?? 0), 2),
                'total_al30' => (int) ($salesPage['total_quantity'] ?? round($totalAl30)),
                'avg_gpft' => round((float) ($salesPage['pft_percentage'] ?? 0), 2),
                'avg_dil' => round($avgDil, 2),
                'avg_roi' => round((float) ($salesPage['roi_percentage'] ?? 0), 2),
                'missing_count' => $missingCount,
                'map_count' => $mapCount,
                'nmap_count' => $nmapCount,
                'zero_sold' => $zeroSold,
                'more_sold' => $moreSold,
                'total_views' => (int) ($badgeTotals['total_views'] ?? 0),
                'cvr' => (float) ($badgeTotals['cvr_pct'] ?? 0),
                'calculated_at' => now()->toDateTimeString(),
            ];

            AmazonChannelSummary::updateOrCreate(
                ['channel' => 'shein', 'snapshot_date' => $today],
                ['summary_data' => $summaryData, 'notes' => 'Auto-saved Shein pricing snapshot (sales-page Sales/GPFT/GROI)']
            );

            if (Schema::hasTable('channel_master_calculated_data')) {
                $calcUpdate = ['total_views' => (int) ($badgeTotals['total_views'] ?? 0)];
                if (Schema::hasColumn('channel_master_calculated_data', 'listing_cvr')) {
                    $calcUpdate['listing_cvr'] = (float) ($badgeTotals['cvr_pct'] ?? 0);
                }
                ChannelMasterCalculatedData::query()
                    ->where('channel', 'Shein')
                    ->update($calcUpdate);
            }
        } catch (\Exception $e) {
            Log::error('Shein daily snapshot save failed: '.$e->getMessage());
        }
    }

    public function saveSheinSpriceUpdates(Request $request)
    {
        try {
            $updates = $request->input('updates', []);
            if (empty($updates) && $request->has('sku')) {
                $updates = [['sku' => $request->input('sku'), 'sprice' => $request->input('sprice')]];
            }
            $margin = $this->sheinMarketplaceMarginPercent() / 100;

            $updatedCount = 0;
            foreach ($updates as $update) {
                $sku    = $update['sku']    ?? null;
                $sprice = $update['sprice'] ?? null;
                if (!$sku || $sprice === null) continue;
                $sprice = (float) $sprice;
                if ($sprice <= 0) continue;

                $n = $this->normalizeSheinSkuExact((string) $sku);
                $pm = null;
                if (Schema::hasTable((new ProductMaster)->getTable())) {
                    // SQL UPPER(TRIM) won't fold NBSP / multi-space variants — match in PHP.
                    $pm = ProductMaster::query()
                        ->whereNotNull('sku')->where('sku', '!=', '')
                        ->get()
                        ->first(fn ($r) => $this->normalizeSheinSkuExact((string) $r->sku) === $n);
                }
                $resolved = $this->lpAndShipFromProductMaster($pm instanceof ProductMaster ? $pm : null);
                $lp   = $resolved['lp'];
                $ship = $resolved['ship'];

                $sgpft = $sprice > 0 ? round((($sprice * $margin - $lp - $ship) / $sprice) * 100, 2) : 0;
                $sroi  = $lp     > 0 ? round((($sprice * $margin - $lp - $ship) / $lp)     * 100, 2) : 0;

                $view   = SheinDataView::firstOrNew(['sku' => $sku]);
                $stored = is_array($view->value) ? $view->value : (json_decode($view->value, true) ?: []);
                $stored['SPRICE'] = $sprice;
                $stored['SGPFT']  = $sgpft;
                $stored['SROI']   = $sroi;
                $view->value = $stored;
                $view->save();
                $updatedCount++;
            }
            return response()->json(['success' => true, 'updated' => $updatedCount]);
        } catch (\Exception $e) {
            Log::error('Shein SPRICE save failed: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Push S PRC to live Shein listings (product/price/save).
     */
    public function pushPricingPrice(Request $request, SheinApiService $sheinApi)
    {
        $updates = $request->input('updates', []);
        if (! is_array($updates) || $updates === []) {
            $sku = trim((string) $request->input('sku', ''));
            $price = $request->input('price', $request->input('sprice'));
            if ($sku !== '' && is_numeric($price)) {
                $updates = [['sku' => $sku, 'price' => $price]];
            }
        }
        if (! is_array($updates) || $updates === []) {
            return response()->json([
                'success' => false,
                'message' => 'No updates provided.',
                'pushed' => 0,
                'failed' => 0,
                'results' => [],
            ], 422, [], JSON_INVALID_UTF8_SUBSTITUTE);
        }

        $items = [];
        $prefail = [];
        foreach ($updates as $u) {
            if (! is_array($u)) {
                continue;
            }
            $sku = trim((string) ($u['sku'] ?? ''));
            $price = isset($u['price']) ? (float) $u['price'] : (float) ($u['sprice'] ?? 0);
            if ($sku === '' || $price <= 0) {
                $prefail[] = [
                    'sku' => $sku,
                    'success' => false,
                    'error' => $sku === '' ? 'SKU is required.' : 'Price must be > 0.',
                ];

                continue;
            }
            $items[] = [
                'sku' => $sku,
                'price' => round($price, 2),
                'shop_price' => isset($u['shop_price']) && is_numeric($u['shop_price'])
                    ? (float) $u['shop_price']
                    : null,
            ];
        }

        if ($items === []) {
            return response()->json([
                'success' => false,
                'message' => 'No valid SKU/price pairs to push.',
                'pushed' => 0,
                'failed' => count($prefail),
                'results' => $prefail,
            ], 422, [], JSON_INVALID_UTF8_SUBSTITUTE);
        }

        // Shein reviews price changes, so the Sp. Price column is not overwritten here. A live pull / sync does it.
        $bulk = $sheinApi->updateItemPriceBulk($items, null, false);
        $results = array_merge($prefail, $bulk['results'] ?? []);
        // Shein refused a price because it no longer knows the skuCode: park the SKU as Missing instead of leaving it blue
        // and being re-pushed (and refused) on every catch-up run.
        foreach ($results as $r) {
            if (! empty($r['invalid_sku_code']) && ! empty($r['sku']) && ! empty($r['sku_code'])) {
                app(\App\Services\ChannelPushedPricePullService::class)->markSheinSkuCodeInvalid(
                    (string) $r['sku'],
                    (string) $r['sku_code'],
                    'Shein skuCode '.$r['sku_code'].' is invalid (listing no longer on Shein) — resync Shein products'
                );
            }
        }
        $pushed = (int) ($bulk['pushed'] ?? 0);
        $failed = (int) ($bulk['failed'] ?? 0) + count($prefail);
        $ok = $pushed > 0 && $failed === 0;
        $firstOk = null;
        foreach ($results as $row) {
            if (! empty($row['success']) && isset($row['price'])) {
                $firstOk = $row;
                break;
            }
        }

        return response()->json([
            'success' => $ok,
            'message' => $ok
                ? ('Pushed '.$pushed.' Shein price'.($pushed === 1 ? '' : 's').'.')
                : (string) ($bulk['error_message'] ?? ($results[0]['error'] ?? 'Shein price push failed.')),
            'pushed' => $pushed,
            'failed' => $failed,
            'price' => isset($firstOk['price']) ? (float) $firstOk['price'] : null,
            'results' => $results,
        ], $ok ? 200 : 400, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Save buyer / seller links for a SKU into shein_listing_statuses.value JSON.
     * Empty strings clear the link (URL validation only applies to non-empty values).
     */
    public function saveLinks(Request $request)
    {
        $sku = trim((string) $request->input('sku'));
        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU is required'], 422);
        }

        $buyerLink = trim((string) $request->input('buyer_link', ''));
        $sellerLink = trim((string) $request->input('seller_link', ''));

        foreach (['buyer_link' => $buyerLink, 'seller_link' => $sellerLink] as $field => $val) {
            if ($val !== '' && !filter_var($val, FILTER_VALIDATE_URL)) {
                return response()->json(['success' => false, 'message' => 'Invalid URL for ' . $field], 422);
            }
        }

        $status = \App\Models\SheinListingStatus::where('sku', $sku)->first();
        $existing = $status
            ? (is_array($status->value) ? $status->value : (json_decode($status->value, true) ?: []))
            : [];

        $existing['buyer_link'] = $buyerLink !== '' ? $buyerLink : null;
        $existing['seller_link'] = $sellerLink !== '' ? $sellerLink : null;

        \App\Models\SheinListingStatus::updateOrCreate(
            ['sku' => $sku],
            ['value' => $existing]
        );

        return response()->json([
            'success' => true,
            'buyer_link' => $existing['buyer_link'],
            'seller_link' => $existing['seller_link'],
        ]);
    }

    /**
     * Build the LMP competitor entries (slot, price, link) from a shein_lmp row.
     * Only non-empty price slots are returned.
     *
     * @return array<int, array{slot:int, price:float, link:string|null, ignored:bool}>
     */
    private function sheinLinkedLmpSkusFor(LmpSkuGroupService $lmpGroupService, string $sku): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return [];
        }

        try {
            $group = $lmpGroupService->groupContaining($sku);
        } catch (\Throwable $e) {
            $group = [];
        }

        $members = $group !== [] ? $group : [$sku];
        $seen = [];
        $out = [];
        foreach ($members as $member) {
            $display = trim((string) $member);
            $norm = strtoupper($display);
            if ($norm === '' || isset($seen[$norm])) {
                continue;
            }
            $seen[$norm] = true;
            $out[] = $display;
        }

        return $out;
    }

    private function sheinLmpEntriesFrom($lmpRow): array
    {
        $entries = [];
        if (! $lmpRow) {
            return $entries;
        }
        $hasIgnored = Schema::hasColumn('shein_lmp', 'ignored_1');
        for ($i = 1; $i <= 4; $i++) {
            $p = $lmpRow->{'price_' . $i};
            $u = $lmpRow->{'url_' . $i};
            if ($p !== null && (float) $p > 0) {
                $entries[] = [
                    'slot'    => $i,
                    'price'   => round((float) $p, 2),
                    'link'    => $u ?: null,
                    'ignored' => $hasIgnored ? (bool) $lmpRow->{'ignored_' . $i} : false,
                ];
            }
        }
        return $entries;
    }

    private function sheinLowestFromEntries(array $entries): ?float
    {
        $prices = [];
        foreach ($entries as $e) {
            if (! empty($e['ignored'])) {
                continue;
            }
            $p = isset($e['price']) ? (float) $e['price'] : 0;
            if ($p > 0) {
                $prices[] = $p;
            }
        }

        return $prices ? min($prices) : null;
    }

    /** Locate an existing shein_lmp row by normalized SKU. */
    private function findSheinLmpRow(string $normalizedSku)
    {
        if (! Schema::hasTable('shein_lmp')) {
            return null;
        }
        return \App\Models\SheinLmp::all()
            ->first(fn($r) => $this->normalizeSheinSkuExact((string) $r->sku) === $normalizedSku);
    }

    /**
     * Add a competitor LMP (price + link) into the next free slot for a SKU.
     * Creates the shein_lmp row if it does not exist yet.
     */
    public function saveLmpEntry(Request $request)
    {
        $sku   = trim((string) $request->input('sku'));
        $price = $request->input('price');
        $link  = trim((string) $request->input('link', ''));

        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU is required'], 422);
        }
        if (! is_numeric($price) || (float) $price <= 0) {
            return response()->json(['success' => false, 'message' => 'A valid price greater than 0 is required'], 422);
        }
        if ($link !== '' && ! filter_var($link, FILTER_VALIDATE_URL)) {
            return response()->json(['success' => false, 'message' => 'Invalid product link URL'], 422);
        }
        if (! Schema::hasTable('shein_lmp')) {
            return response()->json(['success' => false, 'message' => 'shein_lmp table does not exist'], 500);
        }

        $normalized = $this->normalizeSheinSkuExact($sku);
        $row = $this->findSheinLmpRow($normalized) ?? new \App\Models\SheinLmp(['sku' => $sku]);

        // Find the next empty slot (price_1 … price_4).
        $slot = null;
        for ($i = 1; $i <= 4; $i++) {
            if ($row->{'price_' . $i} === null) {
                $slot = $i;
                break;
            }
        }
        if ($slot === null) {
            return response()->json(['success' => false, 'message' => 'Maximum of 4 LMP entries reached for this SKU'], 422);
        }

        $row->{'price_' . $slot} = round((float) $price, 2);
        $row->{'url_' . $slot}   = $link !== '' ? $link : null;
        $row->is_not_found       = false;
        $row->save();

        $entries = $this->sheinLmpEntriesFrom($row->fresh());
        $lowest  = $this->sheinLowestFromEntries($entries);

        return response()->json([
            'success'   => true,
            'message'   => 'LMP added',
            'entries'   => $entries,
            'lmp_price' => $lowest,
        ]);
    }

    /**
     * Update an existing competitor LMP slot (price + link) for a SKU.
     */
    public function updateLmpEntry(Request $request)
    {
        $sku   = trim((string) $request->input('sku'));
        $slot  = (int) $request->input('slot');
        $price = $request->input('price');
        $link  = trim((string) $request->input('link', ''));

        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU is required'], 422);
        }
        if ($slot < 1 || $slot > 4) {
            return response()->json(['success' => false, 'message' => 'Invalid slot'], 422);
        }
        if (! is_numeric($price) || (float) $price <= 0) {
            return response()->json(['success' => false, 'message' => 'A valid price greater than 0 is required'], 422);
        }
        if ($link !== '' && ! filter_var($link, FILTER_VALIDATE_URL)) {
            return response()->json(['success' => false, 'message' => 'Invalid product link URL'], 422);
        }
        if (! Schema::hasTable('shein_lmp')) {
            return response()->json(['success' => false, 'message' => 'shein_lmp table does not exist'], 500);
        }

        $normalized = $this->normalizeSheinSkuExact($sku);
        $row = $this->findSheinLmpRow($normalized);
        if (! $row) {
            return response()->json(['success' => false, 'message' => 'No LMP data found for this SKU'], 404);
        }
        if ($row->{'price_' . $slot} === null) {
            return response()->json(['success' => false, 'message' => 'LMP slot is empty'], 404);
        }

        $row->{'price_' . $slot} = round((float) $price, 2);
        $row->{'url_' . $slot}   = $link !== '' ? $link : null;
        $row->is_not_found       = false;
        $row->save();

        $entries = $this->sheinLmpEntriesFrom($row->fresh());
        $lowest  = $this->sheinLowestFromEntries($entries);

        return response()->json([
            'success'   => true,
            'message'   => 'LMP updated',
            'entries'   => $entries,
            'lmp_price' => $lowest,
        ]);
    }

    /** Remove a single competitor LMP slot for a SKU. */
    public function deleteLmpEntry(Request $request)
    {
        $sku  = trim((string) $request->input('sku'));
        $slot = (int) $request->input('slot');

        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU is required'], 422);
        }
        if ($slot < 1 || $slot > 4) {
            return response()->json(['success' => false, 'message' => 'Invalid slot'], 422);
        }

        $normalized = $this->normalizeSheinSkuExact($sku);
        $row = $this->findSheinLmpRow($normalized);
        if (! $row) {
            return response()->json(['success' => false, 'message' => 'No LMP data found for this SKU'], 404);
        }

        $row->{'price_' . $slot} = null;
        $row->{'url_' . $slot}   = null;
        if (Schema::hasColumn('shein_lmp', 'ignored_' . $slot)) {
            $row->{'ignored_' . $slot} = false;
        }

        $hasPrice = false;
        for ($i = 1; $i <= 4; $i++) {
            if ($row->{'price_' . $i} !== null) {
                $hasPrice = true;
                break;
            }
        }
        $row->is_not_found = ! $hasPrice;
        $row->save();

        $entries = $this->sheinLmpEntriesFrom($row->fresh());
        $lowest  = $this->sheinLowestFromEntries($entries);

        return response()->json([
            'success'   => true,
            'message'   => 'LMP removed',
            'entries'   => $entries,
            'lmp_price' => $lowest,
        ]);
    }
}
