<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Controllers\ApiController;
use App\Models\ChannelMaster;
use App\Models\MarketplacePercentage;
use App\Models\PLSDataView;
use App\Models\PLSProduct;
use App\Models\PlsListingStatus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Services\ChannelPromoPricingService;
use App\Services\MarketplaceManager\MarketplaceLiveInventoryRules;
use App\Services\ShopifyCatalogSyncService;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class PlsController extends Controller
{
    protected $apiController;

    public function __construct(ApiController $apiController)
    {
        $this->apiController = $apiController;
    }

    public function plsPricingCVR(Request $request)
    {
        $mode = $request->query('mode');
        $demo = $request->query('demo');

        $percentage = Cache::remember('Walmart', now()->addDays(30), function () {
            $marketplaceData = MarketplacePercentage::where('marketplace', 'Walmart')->first();
            return $marketplaceData ? $marketplaceData->percentage : 100;
        });

        return view('market-places.walmartPricingCvr', [
            'mode' => $mode,
            'demo' => $demo,
            'percentage' => $percentage
        ]);
    }

    /**
     * PLS Sales View - Shows last 30 days of sales
     */
    public function salesView(Request $request)
    {
        return view('market-places.pls_sales_view');
    }

    /**
     * PLS Sales Data JSON - Returns last 30 days of sales data
     */
    public function salesDataJson(Request $request)
    {
        $thirtyDaysAgo = now()->subDays(30);

        $sales = \App\Models\PlsSale::where('order_date', '>=', $thirtyDaysAgo)
            ->orderBy('order_date', 'desc')
            ->get();

        $skus = $sales->pluck('sku')->filter()->unique()->values()->all();
        $productMasters = $skus === []
            ? collect()
            : ProductMaster::whereIn('sku', $skus)->get()->keyBy(fn ($pm) => strtoupper(trim((string) $pm->sku)));
        $margin = MarketplacePercentage::takeHomeDecimal('PLS', 'Pls');
        [$slabService, $shipSlabRates] = \App\Http\Controllers\Sales\EbaySalesController::shipSlabLookup();

        $rows = $sales->map(function ($sale) use ($productMasters, $margin, $slabService, $shipSlabRates) {
            $quantity = (float) ($sale->quantity ?? 0);
            $unitPrice = (float) ($sale->price ?? 0);
            $saleAmount = (float) ($sale->total_amount ?? 0);
            if ($saleAmount <= 0) {
                $saleAmount = $unitPrice * $quantity;
            }

            $sku = strtoupper(trim((string) ($sale->sku ?? '')));
            $lp = 0.0;
            $values = [];
            $parent = '';
            $pm = $sku !== '' ? ($productMasters[$sku] ?? null) : null;
            if ($pm) {
                $values = is_array($pm->Values) ? $pm->Values : (is_string($pm->Values) ? json_decode($pm->Values, true) : []);
                $values = is_array($values) ? $values : [];
                $parent = (string) ($pm->parent ?? '');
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

            // price is the unit. total_amount is already unit × Qty, so sales is that amount once.
            // COGS Ship: one Shipping Master slab for the line's total weight (same rule as
            // the eBay / Shopify daily-sales pages), subtracted once from the line profit.
            $shipCost = $quantity > 0
                ? \App\Http\Controllers\Sales\EbaySalesController::cogsShipForSku($slabService, $shipSlabRates, (string) ($sale->sku ?? ''), $values, $quantity, $parent)
                : 0.0;
            $tWeight = \App\Http\Controllers\Sales\EbaySalesController::actWeightLb($values) * max($quantity, 0);
            $cogs = $lp * $quantity;
            $pft = ($saleAmount * $margin) - $cogs - $shipCost;
            $roi = $cogs > 0 ? ($pft / $cogs) * 100 : 0;

            return [
                'id' => $sale->id,
                'order_date' => $sale->order_date ? $sale->order_date->format('Y-m-d') : '',
                'order_number' => $sale->order_number,
                'order_name' => $sale->order_name,
                'sku' => $sale->sku,
                'product_title' => $sale->product_title,
                'variant_title' => $sale->variant_title,
                'quantity' => $sale->quantity,
                'price' => $sale->price,
                'total_amount' => $sale->total_amount,
                'sale_amount' => round($saleAmount, 2),
                'discount_amount' => $sale->discount_amount,
                'tax_amount' => $sale->tax_amount,
                'financial_status' => $sale->financial_status,
                'fulfillment_status' => $sale->fulfillment_status,
                'customer_email' => $sale->customer_email,
                'customer_name' => $sale->customer_name,
                'currency' => $sale->currency,
                'lp' => round($lp, 2),
                't_weight' => round($tWeight, 2),
                'ship_cost' => round($shipCost, 2),
                'cogs' => round($cogs, 2),
                'pft' => round($pft, 2),
                'roi' => round($roi, 2),
            ];
        });

        return response()->json($rows);
    }

    /**
     * Same integers the PLS sales badges use. Sales is the line amount once. Ship is one weight slab per line, already subtracted from PFT.
     *
     * @return array{l30: int, orders: int, qty: int, pft: int, cogs: int, ship: int, gpft: int, groi: int}|null
     */
    public function dailySalesBadgeTotals(): ?array
    {
        $response = $this->salesDataJson(request());
        if ($response->getStatusCode() >= 400) {
            return null;
        }
        $payload = $response->getData(true);
        if (! is_array($payload) || ! array_is_list($payload)) {
            return null;
        }

        $orders = [];
        $qty = 0;
        $sales = 0.0;
        $pft = 0.0;
        $cogs = 0.0;
        $ship = 0.0;
        foreach ($payload as $row) {
            if (! is_array($row)) {
                continue;
            }
            $orderName = trim((string) ($row['order_name'] ?? ''));
            if ($orderName !== '') {
                $orders[$orderName] = true;
            }
            $qty += (int) ($row['quantity'] ?? 0);
            $lineSales = isset($row['sale_amount']) ? (float) $row['sale_amount'] : NAN;
            $sales += is_finite($lineSales) ? $lineSales : (float) ($row['total_amount'] ?? 0);
            $pft += (float) ($row['pft'] ?? 0);
            $cogs += (float) ($row['cogs'] ?? 0);
            $ship += (float) ($row['ship_cost'] ?? 0);
        }

        $pftRounded = (int) round($pft);
        $salesRounded = (int) round($sales);
        $cogsRounded = (int) round($cogs);

        return [
            'l30' => $salesRounded,
            'orders' => count($orders),
            'qty' => $qty,
            'pft' => $pftRounded,
            'cogs' => $cogsRounded,
            'ship' => (int) round($ship),
            'gpft' => $salesRounded !== 0 ? (int) round(($pftRounded / $salesRounded) * 100) : 0,
            'groi' => $cogsRounded !== 0 ? (int) round(($pftRounded / $cogsRounded) * 100) : 0,
        ];
    }

    /**
     * Take-home decimal (0–1) from marketplace_percentages (PLS / Pls).
     */
    private function resolvePlsTakeHomeDecimal(): float
    {
        return MarketplacePercentage::takeHomeDecimal('PLS', 'Pls');
    }

    /**
     * PLS Pricing View - Shows pricing and inventory data
     */
    public function pricingView(Request $request)
    {
        $plsTakeHome = $this->resolvePlsTakeHomeDecimal();

        return view('market-places.pls_pricing_view', [
            'plsTakeHome' => $plsTakeHome,
            'plsPercentage' => $plsTakeHome * 100,
        ]);
    }

    /**
     * PLS Pricing Data JSON - Returns combined pricing and inventory data
     */
    public function pricingDataJson(Request $request)
    {
        // 1. Base ProductMaster fetch - Sort by SKU only (ascending order)
        $productMasters = ProductMaster::orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy("sku", "asc")
            ->get();

        // Filter out PARENT items
        $productMasters = $productMasters->filter(function ($item) {
            return stripos($item->sku, 'PARENT') === false;
        })->values();

        // 2. Get SKU list
        $skus = $productMasters->pluck("sku")
            ->filter()
            ->unique()
            ->values()
            ->all();

        $plsPercentage = $this->resolvePlsTakeHomeDecimal();

        // 3. Get inventory and L30 from shopify_skus table (like Purchasing Power page)
        $shopifyData = ShopifySku::mapByProductSkus($skus);

        // 4. Get PLS products data (price, L30, L60) — normalized keys (NBSP vs space tolerant)
        $plsProducts = PLSProduct::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->get()
            ->keyBy(fn ($item) => ShopifySku::normalizeSkuForShopifyLookup($item->sku));

        // 5. Get PLS inventory from shopify_catalog_variants — same normalization as shopify_skus
        $catalogVariants = \DB::table('shopify_catalog_variants')
            ->where('store', 'pls')
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->select('sku', 'inventory_quantity', 'price')
            ->get()
            ->groupBy(fn ($item) => ShopifySku::normalizeSkuForShopifyLookup($item->sku));

        $livePlsInv = [];
        try {
            $livePlsInv = app(ShopifyCatalogSyncService::class)->cachedInventoryByNormalizedSku('pls');
        } catch (\Throwable $e) {
            Log::warning('PlsController: live PLS inventory fetch failed', ['error' => $e->getMessage()]);
        }

        // 6. Get SPRICE, SGPFT, SROI from pls_data_views
        $plsDataViews = $this->buildPlsDataViewLookupByNormalizedSku($skus);

        // 6b. Get PLS_STATUS from amazon_data_views
        $amazonDataViews = $this->buildAmazonDataViewLookupByNormalizedSku($skus);

        // 6b-2. Get Amazon price from amazon_datsheets (normalized sku lookup)
        $amazonPriceBySku = [];
        foreach (\App\Models\AmazonDatasheet::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->get(['sku', 'price']) as $amzRow) {
            $key = ShopifySku::normalizeSkuForShopifyLookup($amzRow->sku);
            if ($key !== '' && ! isset($amazonPriceBySku[$key])) {
                $amazonPriceBySku[$key] = floatval($amzRow->price);
            }
        }

        $promoMap = app(ChannelPromoPricingService::class)->mapForSkus('pls', $skus);

        // 6c. Buyer / Seller links from pls_listing_statuses
        $plsLinkBySku = [];
        foreach (PlsListingStatus::whereIn('sku', $skus)->get() as $linkRow) {
            $key = ShopifySku::normalizeSkuForShopifyLookup($linkRow->sku);
            if ($key !== '' && ! isset($plsLinkBySku[$key])) {
                $plsLinkBySku[$key] = $linkRow;
            }
        }

        // PLS L7 = units sold in the last 7 Pacific days (pls_sales order lines) — feeds "PLS L7 Sold" and "PPLS L30".
        $plsL7Map = [];
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('pls_sales')) {
                [$l7From, $l7To] = \App\Support\Marketplace\SoldWindows::localBounds(7, 0);
                $plsL7Map = \App\Support\Marketplace\SoldWindows::sumBySku(
                    \Illuminate\Support\Facades\DB::table('pls_sales')
                        ->whereBetween('order_date', [$l7From, $l7To])
                        ->whereNotNull('sku')
                        ->where('sku', '!=', ''),
                    'sku',
                    'quantity'
                );
            }
        } catch (\Throwable $e) {
            Log::warning('PLS L7 lookup failed: ' . $e->getMessage());
        }

        // 7. Build Result
        $data = [];
        $couponPcts = \App\Support\ShopifyCouponRowPcts::forAccount('pls');
        $couponSales = [];
        try {
            $couponSales = app(\App\Services\ShopifyCoupons\ShopifyCouponSales::class)->classify('pls', $skus);
        } catch (\Throwable $e) {
            Log::warning('PLS coupon L30 lookup failed: '.$e->getMessage());
        }

        foreach ($productMasters as $pm) {
            $skuNorm = ShopifySku::normalizeSkuForShopifyLookup($pm->sku);
            
            // Get related data
            $shopify = $shopifyData->get($pm->sku);
            $plsProduct = $plsProducts->get($skuNorm);
            $plsCatalogVariants = $catalogVariants->get($skuNorm);
            
            // Basic info
            $row = [];
            $row['parent'] = $pm->parent ?? '';
            $row['sku'] = $pm->sku;
            $row['title'] = $pm->title ?? '';
            
            // Parse Values JSON for LP, Ship, and Image Path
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
            
            // Get image_path from Values JSON or ProductMaster direct property (same as Temu2)
            $imagePath = $values['image_path'] ?? ($pm->image_path ?? null);
            
            // Get inventory and OV L30 from shopify_skus (like Purchasing Power page)
            $inventory = $shopify ? (int) ($shopify->inv ?? 0) : 0;
            $ovl30 = $shopify ? (int) ($shopify->quantity ?? 0) : 0;

            // Sales data from pls_products (price, PLS L30, PLS L60)
            $price = $plsProduct ? floatval($plsProduct->price) : 0;
            $plsL30 = $plsProduct ? intval($plsProduct->p_l30) : 0;
            $l60 = $plsProduct ? intval($plsProduct->p_l60) : 0;

            // Get PLS inventory from live Shopify PLS API (cached), else catalog
            $onPlsApi = is_array($livePlsInv) && array_key_exists($skuNorm, $livePlsInv);
            $plsInventory = $onPlsApi
                ? (int) $livePlsInv[$skuNorm]
                : ($plsCatalogVariants ? (int) $plsCatalogVariants->sum('inventory_quantity') : 0);
            if ($price <= 0 && $plsCatalogVariants) {
                $catalogPrice = floatval($plsCatalogVariants->first()->price ?? 0);
                if ($catalogPrice > 0) {
                    $price = $catalogPrice;
                }
            }
            $plsDataView = $plsDataViews[$skuNorm] ?? null;
            $sprice = null;
            $sgpft = null;
            $sroi = null;
            $hasCustomSprice = false;
            $spricePushedValue = null;
            $spricePushedAt = null;
            
            if ($plsDataView) {
                $dataValue = is_array($plsDataView->value) 
                    ? $plsDataView->value 
                    : (is_string($plsDataView->value) ? json_decode($plsDataView->value, true) : []);
                
                if (is_array($dataValue)) {
                    $sprice = isset($dataValue['sprice']) ? floatval($dataValue['sprice']) : null;
                    $sgpft = isset($dataValue['sgpft']) ? floatval($dataValue['sgpft']) : null;
                    $sroi = isset($dataValue['sroi']) ? floatval($dataValue['sroi']) : null;
                    $hasCustomSprice = $sprice !== null && $sprice > 0;
                    $spricePushedValue = isset($dataValue['SPRICE_PUSHED_VALUE']) && is_numeric($dataValue['SPRICE_PUSHED_VALUE'])
                        ? floatval($dataValue['SPRICE_PUSHED_VALUE'])
                        : null;
                    $spricePushedAt = $dataValue['SPRICE_PUSHED_AT'] ?? null;
                }
            }
            
            $row['image_path'] = $imagePath;
            $row['price'] = $price;
            $row['amazon_price'] = $amazonPriceBySku[$skuNorm] ?? 0;
            $row['lp'] = $lp;
            $row['ship'] = $ship;
            $row['LP_productmaster'] = $lp;
            $row['Ship_productmaster'] = $ship;
            $row['coupon_pct'] = $couponPcts[strtoupper(trim((string) $pm->sku))] ?? null;
            $row['coupon_l30'] = $couponSales[$pm->sku]['l30'] ?? null;
            $liveCouponPct = (float) ($row['coupon_pct'] ?? 0);
            $row['zero_sold_coupon_code'] = $liveCouponPct >= 5
                ? ('SAVE'.str_pad((string) ((int) round($liveCouponPct)), 2, '0', STR_PAD_LEFT).'OFF')
                : null;
            $row['inventory'] = $inventory;
            $row['pls_inventory'] = $plsInventory;  // PLS marketplace inventory
            $row['l30'] = $ovl30;  // OV L30 - Our Velocity from Shopify
            $row['pls_l30'] = $plsL30;  // PLS marketplace L30 sold
            $row['PLS L7'] = \App\Support\Marketplace\SoldWindows::lookup($plsL7Map, $pm->sku, $skuNorm);  // PLS marketplace L7 sold (pls_sales)
            $row['pls_l60'] = $l60;     // PLS marketplace L60 sold
            
            // Calculate GPFT (with marketplace percentage)
            $gpft = 0;
            $gpftPct = 0;
            $roiPct = 0;
            
            if ($price > 0) {
                $gpft = ($price * $plsPercentage) - $lp - $ship;
                $gpftPct = ($gpft / $price) * 100;
            }
            
            if ($lp > 0) {
                $roiPct = ((($price * $plsPercentage) - $lp - $ship) / $lp) * 100;
            }
            
            $row['gpft'] = round($gpft, 2);
            $row['gpft_pct'] = round($gpftPct, 2);
            $row['roi_pct'] = round($roiPct, 2);
            // PLS has no ads, so NROI% = GROI%.
            $row['nroi_pct'] = round($roiPct, 2);
            $row['_margin'] = $plsPercentage;
            $row['percentage'] = $plsPercentage;
            
            // Add SPRICE, SGPFT%, SROI% from pls_data_views
            $row['sprice'] = $sprice;
            $row['SPRICE'] = $sprice;
            $row['sgpft'] = $sgpft;
            $row['sroi'] = $sroi;
            $row['has_custom_sprice'] = $hasCustomSprice;
            // Push meta the server auto push (pls:sprc-dil-auto-push) reads for its unchanged / cooldown checks.
            $row['sprice_pushed_value'] = $spricePushedValue;
            $row['sprice_pushed_at'] = $spricePushedAt;
            
            // Get PLS_STATUS from amazon_data_views
            $amazonDataView = $amazonDataViews[$skuNorm] ?? null;
            $plsStatus = null;
            $stdPrc = null;
            $plsStatusAt = null;
            
            if ($amazonDataView) {
                $amazonValue = is_array($amazonDataView->value) 
                    ? $amazonDataView->value 
                    : (is_string($amazonDataView->value) ? json_decode($amazonDataView->value, true) : []);
                
                if (is_array($amazonValue)) {
                    $plsStatus = isset($amazonValue['PLS_STATUS']) ? $amazonValue['PLS_STATUS'] : null;
                    $plsStatusAt = $amazonValue['PLS_STATUS_UPDATED_AT'] ?? null;
                    $stdRaw = $amazonValue['STANDARD_PRICE'] ?? null;
                    if (is_numeric($stdRaw) && (float) $stdRaw > 0) {
                        $stdPrc = round((float) $stdRaw, 2);
                    }
                }
            }
            
            $row['pls_status'] = $plsStatus;
            $row['pls_status_at'] = $plsStatusAt;

            // Buyer / Seller links
            $linkRecord = $plsLinkBySku[$skuNorm] ?? null;
            $linkVal = $linkRecord
                ? (is_array($linkRecord->value) ? $linkRecord->value : (json_decode($linkRecord->value, true) ?: []))
                : [];
            $row['buyer_link'] = $linkVal['buyer_link'] ?? '';
            $row['seller_link'] = $linkVal['seller_link'] ?? '';

            // Total profit based on OV L30 (our sales)
            $row['total_pft_l30'] = round($gpft * $ovl30, 2);
            
            // Sales value L30 (our sales)
            $row['sales_l30'] = round($price * $ovl30, 2);
            
            // DIL% (Days of Inventory Left based on OV L30 sales rate)
            $row['dil_pct'] = ($ovl30 > 0 && $inventory > 0) 
                ? round(($ovl30 / $inventory) * 100, 2) 
                : 0;
            
            // Calculate Missing status (same logic as Temu2)
            // Missing = not on PLS Shopify API / catalog and not in pls_products with price
            $inPricing = ($plsProduct !== null && $price > 0) || $onPlsApi || ($plsCatalogVariants && $plsCatalogVariants->count() > 0);
            $missing = $inPricing ? '' : 'M';
            if ($inPricing && $inventory > 0 && $price <= 0) {
                $missing = 'M';
            }
            if ($inPricing && $inventory <= 0 && $price > 0) {
                $missing = '';
            }
            
            $row['missing'] = $missing;
            $row['STANDARD_PRICE'] = $stdPrc;
            $row = app(ChannelPromoPricingService::class)->applyToRow($row, $promoMap, (string) $pm->sku);
            
            $data[] = $row;
        }
        
        return response()->json($data);
    }

    /**
     * @param  array<int, string>  $productSkus
     * @return array<string, PLSDataView>
     */
    private static function buildPlsDataViewLookupByNormalizedSku(array $productSkus): array
    {
        $lookup = [];
        foreach (PLSDataView::whereIn('sku', $productSkus)->get() as $row) {
            $key = ShopifySku::normalizeSkuForShopifyLookup($row->sku);
            if ($key !== '' && ! isset($lookup[$key])) {
                $lookup[$key] = $row;
            }
        }

        $missing = [];
        foreach ($productSkus as $pmSku) {
            $key = ShopifySku::normalizeSkuForShopifyLookup((string) $pmSku);
            if ($key !== '' && ! isset($lookup[$key])) {
                $missing[$key] = true;
            }
        }

        if ($missing !== []) {
            PLSDataView::query()
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->orderBy('id')
                ->chunkById(500, function ($rows) use (&$lookup, &$missing) {
                    foreach ($rows as $row) {
                        $key = ShopifySku::normalizeSkuForShopifyLookup($row->sku);
                        if ($key !== '' && isset($missing[$key]) && ! isset($lookup[$key])) {
                            $lookup[$key] = $row;
                            unset($missing[$key]);
                        }
                    }

                    return count($missing) > 0;
                });
        }

        return $lookup;
    }

    /**
     * @param  array<int, string>  $productSkus
     * @return array<string, \App\Models\AmazonDataView>
     */
    private static function buildAmazonDataViewLookupByNormalizedSku(array $productSkus): array
    {
        $lookup = [];
        foreach (\App\Models\AmazonDataView::whereIn('sku', $productSkus)->get() as $row) {
            $key = ShopifySku::normalizeSkuForShopifyLookup($row->sku);
            if ($key !== '' && ! isset($lookup[$key])) {
                $lookup[$key] = $row;
            }
        }

        $missing = [];
        foreach ($productSkus as $pmSku) {
            $key = ShopifySku::normalizeSkuForShopifyLookup((string) $pmSku);
            if ($key !== '' && ! isset($lookup[$key])) {
                $missing[$key] = true;
            }
        }

        if ($missing !== []) {
            \App\Models\AmazonDataView::query()
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->orderBy('id')
                ->chunkById(500, function ($rows) use (&$lookup, &$missing) {
                    foreach ($rows as $row) {
                        $key = ShopifySku::normalizeSkuForShopifyLookup($row->sku);
                        if ($key !== '' && isset($missing[$key]) && ! isset($lookup[$key])) {
                            $lookup[$key] = $row;
                            unset($missing[$key]);
                        }
                    }

                    return count($missing) > 0;
                });
        }

        return $lookup;
    }

    /**
     * N Map SKU rows from /pls-pricing — same rules as countPlsPricingBadgeTotals.
     * Used by /map-issues/channel/pls.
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
            if (! is_array($row) || ! self::isPlsNmapRow($row)) {
                continue;
            }

            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }

            $inv = (float) ($row['inventory'] ?? 0);
            $plsInv = (float) ($row['pls_inventory'] ?? 0);

            $out[] = [
                'sku' => $sku,
                'channel_sku' => $sku,
                'inv' => $inv,
                'channel_inv' => $plsInv,
                'diff' => abs($inv - $plsInv),
            ];
        }

        return $out;
    }

    /**
     * Listed PLS SKU whose Shopify INV does not match PLS stock beyond
     * max(3 units, 3% of Shopify INV). Both sides must have stock (Shein/Temu).
     * Marketplace higher than Shopify is always N Map.
     */
    public static function isPlsNmapRow(array $row): bool
    {
        if (strtoupper(trim((string) ($row['missing'] ?? ''))) === 'M') {
            return false;
        }

        $inv = (int) ($row['inventory'] ?? 0);
        if ($inv <= 0) {
            return false;
        }

        if (! array_key_exists('pls_inventory', $row)) {
            return false;
        }

        $plsInv = (int) $row['pls_inventory'];
        if ($plsInv <= 0) {
            return false;
        }

        return ! MarketplaceLiveInventoryRules::qtyWithinMismatchTolerance($inv, $plsInv, 'pls');
    }

    /**
     * Map / Miss / NMap for pls-pricing badges and all-marketplace-master PLS row.
     * Matches pls_pricing_view MAP / N MP column.
     *
     * Missing L: INV > 0 and not listed on PLS (API/catalog/price).
     * N Map: listed + INV > 0 + PLS stock > 0 + beyond max(3, 3% of Shopify).
     * Map: listed + both sides have stock + within that bar (or exact match).
     */
    public static function countPlsPricingBadgeTotals(iterable $rows): array
    {
        $map = 0;
        $miss = 0;
        $nmap = 0;

        foreach ($rows as $row) {
            if (is_object($row)) {
                $row = (array) $row;
            }
            if (! is_array($row)) {
                continue;
            }

            $inv = (float) ($row['inventory'] ?? 0);
            $price = (float) ($row['price'] ?? 0);
            $missing = (string) ($row['missing'] ?? '');
            $plsInv = (int) ($row['pls_inventory'] ?? 0);

            if ($inv > 0 && ($price <= 0 || $missing === 'M')) {
                $miss++;
            }

            if ($missing !== 'M' && $inv > 0 && $plsInv > 0) {
                if (self::isPlsNmapRow($row)) {
                    $nmap++;
                } else {
                    $map++;
                }
            }
        }

        return [
            'map' => $map,
            'miss' => $miss,
            'nmap' => $nmap,
            'total_views' => 0,
        ];
    }

    /**
     * Page open with blue triangles (Price ≠ S PRC): start the server push in the background right away, the way
     * Amazon starts its Push Prc worker, instead of waiting for the next 10-minute pls:push-blue-prices tick.
     * The server still owns every push; this only starts the same command (throttled, never two at once).
     */
    public function kickBluePush()
    {
        $started = \App\Support\PlsRuleSpriceApply::pushNow(true);

        return response()->json(['success' => true, 'started' => $started]);
    }

    /**
     * Save PLS SPRICE and calculate SGPFT% and SROI%
     */
    public function savePlsSprice(Request $request)
    {
        $sku = $request->input('sku');
        $sprice = $request->input('sprice');

        if (!$sku || !$sprice) {
            return response()->json(['error' => 'SKU and SPRICE are required'], 400);
        }

        // Get product master data for LP and Ship
        $productMaster = ProductMaster::where('sku', $sku)->first();
        
        if (!$productMaster) {
            return response()->json(['error' => 'Product not found'], 404);
        }

        // Parse Values JSON for LP and Ship
        $values = is_array($productMaster->Values) 
            ? $productMaster->Values 
            : (is_string($productMaster->Values) ? json_decode($productMaster->Values, true) : []);
        
        $lp = 0;
        foreach ($values as $k => $v) {
            if (strtolower($k) === "lp") {
                $lp = floatval($v);
                break;
            }
        }
        if ($lp === 0 && isset($productMaster->lp)) {
            $lp = floatval($productMaster->lp);
        }
        
        $ship = isset($values["ship"]) ? floatval($values["ship"]) : (isset($productMaster->ship) ? floatval($productMaster->ship) : 0);
        $margin = $this->resolvePlsTakeHomeDecimal();

        // SGPFT% / SROI% — same take-home as live GPFT/GROI (marketplace_percentages PLS)
        $sgpft_percent = 0;
        if ($sprice > 0) {
            $sgpft_percent = (($sprice * $margin - $lp - $ship) / $sprice) * 100;
        }

        $sroi_percent = 0;
        if ($lp > 0) {
            $sroi_percent = (($sprice * $margin - $lp - $ship) / $lp) * 100;
        }

        // Save to pls_data_views table (create or update)
        $dataView = PLSDataView::firstOrNew(['sku' => $sku]);
        
        $currentValue = $dataView->value;
        if (is_string($currentValue)) {
            $currentValue = json_decode($currentValue, true) ?: [];
        } elseif (!is_array($currentValue)) {
            $currentValue = [];
        }
        
        // A hand-set price (Price Increase modal) stays manual only while the page re-saves that same price
        if (! isset($currentValue['sprice']) || ! is_numeric($currentValue['sprice'])
            || abs((float) $currentValue['sprice'] - floatval($sprice)) > 0.004) {
            unset($currentValue['SPRICE_MANUAL']);
        }
        $currentValue['sprice'] = floatval($sprice);
        $currentValue['sgpft'] = round($sgpft_percent, 2);
        $currentValue['sroi'] = round($sroi_percent, 2);
        
        $dataView->value = $currentValue;
        $dataView->save();

        return response()->json([
            'success' => true,
            'data' => floatval($sprice),
            'sgpft_percent' => round($sgpft_percent, 2),
            'sroi_percent' => round($sroi_percent, 2),
            'has_custom_sprice' => true
        ]);
    }

    /**
     * Batch-clear SPRICE for multiple PLS SKUs
     */
    public function clearPlsSprice(Request $request)
    {
        $updates = $request->input('updates', []);

        if (empty($updates)) {
            return response()->json(['error' => 'No updates provided'], 400);
        }

        $cleared = 0;
        foreach ($updates as $item) {
            $sku = $item['sku'] ?? null;
            if (!$sku) continue;

            $dataView = PLSDataView::firstOrNew(['sku' => $sku]);
            $currentValue = $dataView->value;
            if (is_string($currentValue)) {
                $currentValue = json_decode($currentValue, true) ?: [];
            } elseif (!is_array($currentValue)) {
                $currentValue = [];
            }

            unset($currentValue['sprice'], $currentValue['sgpft'], $currentValue['sroi'], $currentValue['SPRICE_MANUAL']);
            $dataView->value = $currentValue;
            $dataView->save();
            $cleared++;
        }

        return response()->json([
            'success' => true,
            'message' => "SPRICE cleared for {$cleared} SKU(s)",
            'cleared' => $cleared
        ]);
    }

    /**
     * Save buyer / seller links for a SKU into pls_listing_statuses.value JSON.
     * Empty strings clear the link (URL validation only applies to non-empty values).
     */
    public function saveLinks(Request $request)
    {
        $sku = $request->input('sku');
        if (!$sku) {
            return response()->json(['success' => false, 'message' => 'SKU is required'], 422);
        }

        $buyerLink = trim((string) $request->input('buyer_link', ''));
        $sellerLink = trim((string) $request->input('seller_link', ''));

        foreach (['buyer_link' => $buyerLink, 'seller_link' => $sellerLink] as $field => $val) {
            if ($val !== '' && !filter_var($val, FILTER_VALIDATE_URL)) {
                return response()->json(['success' => false, 'message' => 'Invalid URL for ' . $field], 422);
            }
        }

        $status = PlsListingStatus::firstOrNew(['sku' => $sku]);
        $existing = is_array($status->value)
            ? $status->value
            : (json_decode($status->value, true) ?: []);

        $existing['buyer_link'] = $buyerLink !== '' ? $buyerLink : null;
        $existing['seller_link'] = $sellerLink !== '' ? $sellerLink : null;

        $status->value = $existing;
        $status->save();

        return response()->json([
            'success' => true,
            'buyer_link' => $existing['buyer_link'],
            'seller_link' => $existing['seller_link'],
        ]);
    }
}


