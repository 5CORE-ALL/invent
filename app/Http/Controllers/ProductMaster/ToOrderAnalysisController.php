<?php

namespace App\Http\Controllers\ProductMaster;

use App\Http\Controllers\ApiController;
use App\Http\Controllers\Controller;
use App\Models\InstructionsItemPkg;
use App\Models\InstructionsCartonDesign;
use App\Models\JungleScoutProductData;
use App\Models\MfrgProgress;
use App\Models\ShopifySku;
use App\Models\Supplier;
use App\Models\ToOrderAnalysis;
use App\Models\ToOrderPreChecklist;
use App\Models\ToOrderReview;
use App\Models\AmazonSkuCompetitor;
use App\Models\ChannelMasterSummary;
use App\Models\ComparisonData;
use App\Services\LinkedSkuGroupService;
use App\Services\PurchasePageExecService;
use App\Services\SupplierCategorySync;
use App\Services\ToOrderSkuFieldSync;
use App\Services\ToOrderSupplierSync;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ToOrderAnalysisController extends Controller
{
    private const DAYS_HISTORY_CHANNEL = 'to_order_avg_days';

    private const DAYS_HISTORY_TZ = 'America/Los_Angeles';

    /** Summary badges that have a history dot. Allowed `metric` values for the history endpoints. */
    private const BADGE_HISTORY_METRICS = [
        'days', 'pending', 'suppliers', 'find_supplier', 'link_m', 'categories', 'value', 'cbm',
    ];

    protected $apiController;

    public function __construct(ApiController $apiController)
    {
        $this->apiController = $apiController;
    }

    //only for testing purpose
    public function test()
    {
                
        try {
            // Step 1: Get Product Master Sheet
            $response = $this->apiController->fetchDataFromProductMasterGoogleSheet();
            if ($response->getStatusCode() !== 200) {
                return response()->json(['message' => 'Failed to fetch Product Master data'], $response->getStatusCode());
            }

            $data = $response->getData();

            // Step 2: Get Product Master DB
            $productListData = DB::table('product_master')->orderBy('id')->get();

            // Step 3: Get Supplier Info
            $skus = collect($data->data ?? [])
                ->filter(fn($item) => !empty($item->{'SKU'}) && stripos($item->{'SKU'}, 'PARENT') === false)
                ->pluck('SKU')->unique()->toArray();

            $supplierData = \App\Models\Supplier::whereIn('sku', $skus)->get()->keyBy('sku');

            // Step 4: Filter and build result
            $processedData = [];

            foreach ($data->data ?? [] as $item) {
                $sheetSku = strtoupper(trim($item->{'SKU'} ?? ''));
                $sheetParent = strtoupper(trim($item->Parent ?? ''));

                if (empty($sheetSku) || stripos($sheetSku, 'PARENT') !== false) {
                    continue;
                }

                $prodData = $productListData->firstWhere('sku', $sheetSku);
                if ($prodData) {
                    $item->Parent = $prodData->parent ?? $item->Parent;
                    $item->SKU = $prodData->sku ?? $item->SKU;
                }

                $item->Supplier = $supplierData[$sheetSku]->supplier_name ?? '';

                $processedData[] = (object)[
                    'Parent' => $item->Parent ?? '',
                    'SKU' => $item->SKU ?? '',
                    'Approved QTY' => $item->{'Approved QTY'} ?? '',
                    'Supplier' => $item->Supplier ?? '',
                ];
            }

            return response()->json([
                'message' => 'Filtered data fetched successfully',
                'data' => $processedData,
                'status' => 200,
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Something went wrong!',
                'error' => $e->getMessage()
            ], 500);
        }
       
    }

    public function index(Request $request)
    {
        try {
            $search = strtolower($request->get('search', ''));
            $stageFilter = strtolower($request->get('stage', ''));
            $showNR = $request->get('showNR', '0') === '1';
            $showLATER = $request->get('showLATER', '0') === '1';

            // Do not keyBy sku — duplicate SKUs must each appear and update row-wise by id
            $toOrderRecords = ToOrderAnalysis::query()->orderBy('id')->get();
            $productData = DB::table('product_master')->get()->keyBy(fn($item) => strtoupper(trim($item->sku)));
            $forecastData = DB::table('forecast_analysis')->get()->keyBy(fn($row) => strtoupper(trim($row->sku)));

            // ✅ Shopify image support
            $shopifySkus = ShopifySku::all()->keyBy(fn($item) => strtoupper(trim($item->sku)));

            $skusForReviews = $toOrderRecords->pluck('sku')->map(fn($s) => strtoupper(trim((string) $s)))->unique()->filter()->values()->all();
            $ratingReviewsMap = $this->getRatingReviewsBySku($skusForReviews);

            // MSL: from movement_analysis (Total/Total month)*4
            $movementMap = DB::table('movement_analysis')->get()->keyBy(fn($item) => strtoupper(trim($item->sku ?? '')));

            $processedData = [];

            foreach ($toOrderRecords as $toOrder) {
                $sheetSku = strtoupper(trim((string) ($toOrder->sku ?? '')));
                if (empty($sheetSku)) {
                    continue;
                }

                $product = $productData->get($sheetSku);
                $forecast = $forecastData->get($sheetSku);
                
                // Skip if SKU has NR or LATER in forecast_analysis table
                $nrValue = strtoupper(trim($forecast->nr ?? ''));
                if ($forecast && ($nrValue === 'NR' || $nrValue === 'LATER')) {
                    continue; // Skip this SKU - don't show in to-order-analysis
                }
                
                $parent = $toOrder->parent ?? $product->parent ?? '';
                $supplierName = '';

                $parentList = explode(',', $parent);
                foreach ($parentList as $singleParent) {
                    $singleParent = trim($singleParent);
                    $supplierRecord = DB::table('suppliers')
                        ->whereRaw("FIND_IN_SET(?, REPLACE(REPLACE(parent, ' ', ''), '\n', ''))", [str_replace(' ', '', $singleParent)])
                        ->first();

                    if ($supplierRecord) {
                        $supplierName = $supplierRecord->name;
                        break;
                    }
                }

                $cbm = 0;
                $imagePath = null;

                $lp = 0;
                if (!empty($product?->Values)) {
                    $valuesArray = json_decode($product->Values, true);
                    if (is_array($valuesArray)) {
                        $cbm = (float)($valuesArray['cbm'] ?? 0);
                        $imagePath = $valuesArray['image_path'] ?? null;
                        $lp = (float)($valuesArray['lp'] ?? 0);
                    }
                }
                $pmSpecsBarcode = $this->productMasterSpecsAndBarcode($product);

                // ✅ Image resolution
                $shopifyImage = $shopifySkus[$sheetSku]->image_src ?? null;
                $finalImage = $shopifyImage ?: $imagePath;

                $approvedQty = (int)($toOrder->approved_qty ?? 0);

                $mslValue = $this->computeMslForSku($sheetSku, $movementMap, $forecast);
                $lpMsl = ($mslValue > 0 && $lp > 0) ? round($mslValue * $lp / 4, 2) : null;

                $rr = $ratingReviewsMap[$sheetSku] ?? ['rating' => null, 'reviews' => null];
                $processedData[] = (object)[
                    'id'              => $toOrder->id,
                    'Parent'          => $parent,
                    'SKU'             => $sheetSku,
                    'specs'           => $pmSpecsBarcode['specs'],
                    'barcode'         => $pmSpecsBarcode['barcode'],
                    'barcode_image'   => $pmSpecsBarcode['barcode_image'],
                    'Approved QTY'    => $approvedQty,
                    'Date of Appr'    => $toOrder->date_apprvl ?? '',
                    'Clink'           => ($forecast ? ($forecast->clink ?? '') : ''),
                    // Use stored supplier; only fallback to parent lookup when never set (null). Empty = user chose "Select" so keep blank.
                    'Supplier'        => $toOrder->supplier_name !== null ? (string) $toOrder->supplier_name : ($supplierName ?? ''),
                    'msl'             => $mslValue,
                    'lp_msl'          => $lpMsl,
                    'rating'          => $rr['rating'],
                    'reviews'         => $rr['reviews'],
                    'RFQ Form Link'   => $toOrder->rfq_form_link ?? '',
                    'sheet_link'      => $toOrder->sheet_link ?? '',
                    'Rfq Report Link' => $toOrder->rfq_report_link ?? '',
                    'stage'           => ($forecast ? ($forecast->stage ?? '') : ''),
                    'nrl'             => $toOrder->nrl ?? '',
                    'Adv date'        => $toOrder->advance_date ?? '',
                    'order_qty'       => $toOrder->order_qty ?? '',
                    'is_parent'       => stripos($sheetSku, 'PARENT') !== false,
                    'cbm'             => $cbm,
                    'total_cbm'       => $cbm * $approvedQty,
                    'Image'           => $finalImage,
                ];
            }

            // ✅ Apply stage + search filter BEFORE pagination
            $filteredChildren = collect($processedData)->filter(function ($item) use ($search, $stageFilter) {
                $matchSearch = $search === '' || str_contains(strtolower($item->SKU . $item->Supplier . $item->Parent), $search);
                $matchStage = $stageFilter === '' || strtolower($item->stage ?? '') === $stageFilter;

                return !$item->is_parent &&
                    ((int)$item->{'Approved QTY'} > 0) &&
                    strtolower($item->stage ?? '') !== 'mip' &&
                    $matchSearch &&
                    $matchStage;
            })->values();

            // ✅ Pagination logic
            $page = $request->get('page', 1);
            $perPage = 25;
            $offset = ($page - 1) * $perPage;
            $paginatedChildren = $filteredChildren->slice($offset, $perPage)->values();

            $finalRows = collect();

            foreach ($paginatedChildren as $child) {
                $parent = $child->Parent;

                if (!$finalRows->contains(fn($item) => $item->is_parent && $item->Parent === $parent)) {
                    $parentRow = collect($processedData)->first(function ($item) use ($parent) {
                        return $item->is_parent && $item->Parent === $parent;
                    });

                    if ($parentRow) {
                        $totalApprovedQty = $filteredChildren->filter(fn($childItem) => $childItem->Parent === $parent)
                            ->sum(fn($item) => (int)$item->{'Approved QTY'});
                        $parentRow->{'Approved QTY'} = $totalApprovedQty;
                        $finalRows->push($parentRow);
                    }
                }

                $finalRows->push($child);
            }

            $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
                $finalRows->values(),
                $filteredChildren->count(),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );

            $groupedData = collect($processedData)->filter(fn($row) => !$row->is_parent)->groupBy('Parent');
            $processedArray = collect($processedData)->filter()->map(function ($item) {
                return (array) $item;
            });

            $filtered = $processedArray->filter(function ($item) {
                return isset($item['Approved QTY']) && floatval($item['Approved QTY']) > 0;
            });

            $groupedDataBySupplier = $filtered->groupBy('Supplier')->map(function ($group) {
                return $group->keyBy(fn ($item) => (string) ($item['id'] ?? ''));
            });

            $groupedSupplierJson = $groupedDataBySupplier->toJson();

            $totalCBM = $filteredChildren->sum('total_cbm');
            // Same name catalog as /supplier.list (no type filter) and /supplier.list.json
            $suppliers = Supplier::distinctNamesForListPage();

            $viewData = [
                'data' => $paginator,
                'groupedDataJson' => $groupedData,
                'totalCBM' => $totalCBM,
                'allProcessedData' => $processedData,
                'groupedSupplierJson' => $groupedSupplierJson,
                'suppliers' => $suppliers,
            ];

            return $request->ajax()
                ? view('product-master.partials.to_order_table', $viewData)
                : view('product-master.to_order_analysis', $viewData);

        } catch (\Throwable $e) {
            return response()->json(['message' => 'Something went wrong!', 'error' => $e->getMessage()], 500);
        }
    }

    public function toOrderAnalysisNew(){
        $allSuppliers = Supplier::distinctNamesForListPage()->all();
        $allCategories = DB::table('categories')
            ->whereNull('deleted_at')
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->orderBy('name')
            ->pluck('name')
            ->unique()
            ->values()
            ->all();
        // Category id+name list for the "Add Supplier" modal (mirrors the supplier list page).
        $categories = \App\Models\Category::orderBy('name')->get(['id', 'name']);
        $execService = app(PurchasePageExecService::class);

        // Executive list — dynamic from the users table so the Exec column matches
        // the Forecast Analysis page (same source, same names).
        $execUsers = \App\Models\User::query()
            ->active()
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->orderBy('name')
            ->pluck('name')
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return view('purchase-master.to-order-analysis', [
            'allSuppliers' => $allSuppliers,
            'allCategories' => $allCategories,
            'categories' => $categories,
            'execUsers' => $execUsers,
            'execOptions' => $execService->getOptions(),
            'pageExec' => $execService->getAssignment('to_order') ?? '',
            'execCanEdit' => PurchasePageExecService::userCanEdit(),
        ]);
    }

    /**
     * @return array<string, int> normalized category name => supplier count
     */
    private function categorySupplierCountMap(): array
    {
        $map = [];
        foreach (DB::table('categories')->select('id', 'name')->get() as $cat) {
            $name = strtoupper(trim((string) ($cat->name ?? '')));
            if ($name === '') {
                continue;
            }
            $map[$name] = (int) DB::table('suppliers')
                ->whereRaw('FIND_IN_SET(?, category_id)', [$cat->id])
                ->count();
        }

        return $map;
    }

    private function attachCategorySupplierCounts(array &$rows, array $countMap): void
    {
        foreach ($rows as &$row) {
            $cat = strtoupper(trim((string) ($row['Category'] ?? '')));
            $row['category_supplier_count'] = $cat !== '' ? ($countMap[$cat] ?? 0) : null;
        }
        unset($row);
    }

    /**
     * "Itm pkg Cover" as shown on /dim-wt-master (item masters): Values.item_pkg_cover,
     * else the first packing image. Returned as a site-root URL (or full URL), '' when none.
     */
    private function itemPkgCoverUrl($product): string
    {
        if (! $product || empty($product->Values)) {
            return '';
        }
        $values = is_array($product->Values) ? $product->Values : json_decode((string) $product->Values, true);
        if (! is_array($values)) {
            return '';
        }

        $path = trim((string) ($values['item_pkg_cover'] ?? ''));
        if ($path === '') {
            $first = ($values['packing_images'] ?? [])[0] ?? null;
            if (is_string($first)) {
                $path = trim($first);
            } elseif (is_array($first)) {
                $path = trim((string) ($first['path'] ?? ''));
            }
        }
        if ($path === '') {
            return '';
        }
        if (preg_match('/^https?:\/\//i', $path)) {
            return $path;
        }

        return '/'.ltrim($path, '/');
    }

    /**
     * Item (package) dimensions as shown on /dim-wt-master: Item L/W/H IN (Values.l/w/h) and
     * Item Length/Width/Height CM (Values.l_cm/w_cm/h_cm; derived from inches when not stored).
     *
     * @return array<string, string>
     */
    private function itemPkgDimensions($product): array
    {
        $out = [
            'item_l' => '', 'item_w' => '', 'item_h' => '',
            'item_l_cm' => '', 'item_w_cm' => '', 'item_h_cm' => '',
            'ctn_l' => '', 'ctn_w' => '', 'ctn_h' => '', 'ctn_qty' => '',
            'save_also_to_siblings' => 0,
        ];
        if (! $product || empty($product->Values)) {
            return $out;
        }
        $values = is_array($product->Values) ? $product->Values : json_decode((string) $product->Values, true);
        if (! is_array($values)) {
            return $out;
        }
        $fmt = static function ($v): string {
            if ($v === null || $v === '' || ! is_numeric($v)) {
                return '';
            }

            return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        };
        foreach (['l', 'w', 'h'] as $k) {
            $in = $fmt($values[$k] ?? null);
            $cm = $fmt($values[$k.'_cm'] ?? null);
            if ($cm === '' && $in !== '') {
                $cm = $fmt((float) $in * 2.54);
            }
            $out['item_'.$k] = $in;
            $out['item_'.$k.'_cm'] = $cm;
        }
        // Outer carton (CTN) L/W/H are stored in cm on the Dim & Wt Master; QTY is free text/number.
        foreach (['l', 'w', 'h'] as $k) {
            $out['ctn_'.$k] = $fmt($values['ctn_'.$k] ?? null);
        }
        $out['save_also_to_siblings'] = filter_var($values['save_also_to_siblings'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $qty = $values['ctn_qty'] ?? null;
        $out['ctn_qty'] = ($qty === null || $qty === '') ? '' : trim((string) $qty);

        return $out;
    }

    /**
     * Specs + barcode data, resolved the same way as the Masters Barcode page (/masters-barcode):
     * barcode code = product_master.barcode, falling back to the UPC; barcode image = Values.barcode_image
     * (served from the site root, like the Masters page).
     *
     * @return array{specs: string, barcode: string, barcode_image: string}
     */
    private function productMasterSpecsAndBarcode($product): array
    {
        $specs = '';
        $barcode = '';
        $barcodeImage = '';

        if (! $product) {
            return ['specs' => $specs, 'barcode' => $barcode, 'barcode_image' => $barcodeImage];
        }

        $barcode = trim((string) ($product->barcode ?? ''));
        $upc = '';

        if (! empty($product->Values)) {
            $valuesArray = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
            if (is_array($valuesArray)) {
                $specs = isset($valuesArray['specs']) ? trim((string) $valuesArray['specs']) : '';
                $barcodeImage = trim((string) ($valuesArray['barcode_image'] ?? $valuesArray['barcode_sku'] ?? ''));
                foreach (['upc', 'UPC', 'gtin', 'ean', 'EAN'] as $key) {
                    $raw = trim((string) ($valuesArray[$key] ?? ''));
                    if ($raw === '' || $raw === '-') {
                        continue;
                    }
                    if (is_numeric($raw)) {
                        $raw = preg_replace('/\D/', '', (string) $raw) ?? '';
                    }
                    $raw = preg_replace('/\s+/', '', $raw) ?? '';
                    if ($raw !== '') {
                        $upc = $raw;
                        break;
                    }
                }
            }
        }

        if ($barcode === '') {
            $barcode = $upc;
        }
        if ($barcodeImage !== '' && ! preg_match('/^https?:\/\//i', $barcodeImage) && ! str_starts_with($barcodeImage, 'data:')) {
            $barcodeImage = '/'.ltrim($barcodeImage, '/');
        }

        return ['specs' => $specs, 'barcode' => $barcode, 'barcode_image' => $barcodeImage];
    }

    public function getToOrderAnalysis()
    {
        try {
            // Same cohort as Forecast Analysis Order column > 0
            // (forecastRowOrderQty in forecastAnalysis.blade.php).
            $snapshotRows = app(ForecastAnalysisController::class)->getForecastAnalysisSnapshotRows();
            $yellowForecastBySku = [];
            foreach ($snapshotRows as $faRow) {
                $skuRaw = (string) ($faRow->SKU ?? '');
                if ($skuRaw === '' || stripos($skuRaw, 'PARENT') !== false || ! empty($faRow->is_parent)) {
                    continue;
                }

                if (! $this->forecastRowHasPositiveOrderColumn($faRow)) {
                    continue;
                }

                $norm = strtoupper(trim($skuRaw));
                if ($norm !== '') {
                    $yellowForecastBySku[$norm] = $faRow;
                }
            }
            $allSkus = array_keys($yellowForecastBySku);
            sort($allSkus);

            // orderBy id asc: last row per normalized SKU wins for most fields,
            // but keep the newest non-null DOA so duplicate SKU rows don't blank DOA.
            $toOrderByNorm = [];
            $doaByNorm = [];
            foreach (DB::table('to_order_analysis')->whereNull('deleted_at')->orderBy('id', 'asc')->get() as $row) {
                $norm = strtoupper(trim((string) ($row->sku ?? '')));
                if ($norm === '') {
                    continue;
                }
                $toOrderByNorm[$norm] = $row;
                if (! empty($row->date_apprvl)) {
                    $doaByNorm[$norm] = $row->date_apprvl;
                }
            }
            foreach ($toOrderByNorm as $norm => $row) {
                if (empty($row->date_apprvl) && ! empty($doaByNorm[$norm])) {
                    $row->date_apprvl = $doaByNorm[$norm];
                    $toOrderByNorm[$norm] = $row;
                }
            }

            $productData = DB::table('product_master')->get()->keyBy(fn($item) => strtoupper(trim($item->sku)));
            $instructionsPkgByProductId = InstructionsItemPkg::query()
                ->whereIn('product_master_id', $productData->pluck('id')->filter()->unique()->values())
                ->get()
                ->keyBy('product_master_id');
            $instructionsCartonDesignByProductId = InstructionsCartonDesign::query()
                ->whereIn('product_master_id', $productData->pluck('id')->filter()->unique()->values())
                ->get()
                ->keyBy('product_master_id');
            $forecastData = DB::table('forecast_analysis')->get()->keyBy(fn($row) => strtoupper(trim($row->sku)));
            $amazonDataMap = DB::table('amazon_data_view')
                ->select('sku', 'value')
                ->get()
                ->keyBy(fn($item) => strtoupper(trim($item->sku)));

            $shopifySkus = ShopifySku::all()->keyBy(fn($item) => strtoupper(trim($item->sku)));
            $shopifyBuyerLinks = $this->shopifyBuyerLinksBySku($allSkus);
            $lmpLookups = AmazonSkuCompetitor::buildGroupedLookup('amazon');
            $lmpDetailsLookup = $lmpLookups['details'];
            $lmpLowestLookup = $lmpLookups['lowest'];
            $allReviews = \App\Models\ToOrderReview::all()->keyBy(fn($r) => strtoupper(trim($r->sku)) . '|' . strtoupper(trim($r->parent)));

            $skusForReviews = $allSkus;
            $ratingReviewsMap = $this->getRatingReviewsBySku($skusForReviews);

            // MSL: from movement_analysis (Total/Total month)*4
            $movementMap = DB::table('movement_analysis')->get()->keyBy(fn($item) => strtoupper(trim($item->sku ?? '')));
            $qcIssuesBySku = $this->buildQcPackingIssuesBySku($allSkus);

            $processedData = [];
            $doaToday = now()->toDateString();
            $doaToStamp = [];
            $execService = app(PurchasePageExecService::class);
            $pageExec = $execService->getAssignment('to_order') ?? '';
            $categorySupplierCountMap = $this->categorySupplierCountMap();
            $categoryBySku = SupplierCategorySync::resolveCategoryMapForSkus(array_values($allSkus));

            foreach ($allSkus as $sheetSku) {
                if ($sheetSku === '') {
                    continue;
                }

                $faItem = $yellowForecastBySku[$sheetSku] ?? null;
                if ($faItem === null) {
                    continue;
                }

                $toOrder = $toOrderByNorm[$sheetSku] ?? null;
                $forecast = $forecastData->get($sheetSku);
                if ($toOrder === null) {
                    $toOrder = $this->virtualToOrderRowFromForecast($sheetSku, $forecast);
                }

                $product = $productData->get($sheetSku);
                $amazonData = $amazonDataMap->get($sheetSku);
                $amazonValue = [];
                if ($amazonData) {
                    $amazonValue = is_array($amazonData->value)
                        ? $amazonData->value
                        : (json_decode($amazonData->value ?? '{}', true) ?: []);
                }
                
                // Cohort already excludes NR/LATER via forecastRowHasPositiveOrderColumn
                // (same as Forecast Order column). Keep showNR/showLATER hooks unused here.

                $parent = trim((string) ($faItem->Parent ?? $toOrder->parent ?? $product?->parent ?? ''));
                $supplierName = '';

                $parentList = explode(',', $parent);
                foreach ($parentList as $singleParent) {
                    $singleParent = trim($singleParent);
                    $supplierRecord = DB::table('suppliers')
                        ->whereRaw("FIND_IN_SET(?, REPLACE(REPLACE(parent, ' ', ''), '\n', ''))", [str_replace(' ', '', $singleParent)])
                        ->first();

                    if ($supplierRecord) {
                        $supplierName = $supplierRecord->name;
                        break;
                    }
                }

                $cbm = 0;
                $imagePath = null;

                $lp = 0;
                $ctnInstructions = '';
                $packingInstructions = '';
                $packingCdrPath = '';
                $cp = 0;
                $productMasterMoq = 0.0;
                if (!empty($product?->Values)) {
                    $valuesArray = json_decode($product->Values, true);
                    if (is_array($valuesArray)) {
                        $cbm = (float)($valuesArray['cbm'] ?? 0);
                        $imagePath = $valuesArray['image_path'] ?? null;
                        $lp = (float)($valuesArray['lp'] ?? 0);
                        $cp = (float)($valuesArray['cp'] ?? 0);
                        $productMasterMoq = (isset($valuesArray['moq']) && $valuesArray['moq'] !== '' && is_numeric($valuesArray['moq']))
                            ? (float) $valuesArray['moq']
                            : 0.0;
                        $ctnInstructions = isset($valuesArray['ctn_instructions']) ? (string) $valuesArray['ctn_instructions'] : '';
                        $packingInstructions = isset($valuesArray['packing_instructions']) ? trim((string) $valuesArray['packing_instructions']) : '';
                        $packingCdrPath = isset($valuesArray['packing_cdr_path']) ? trim((string) $valuesArray['packing_cdr_path']) : '';
                    }
                }
                if ($cp <= 0 && $faItem) {
                    $cp = (float) ($faItem->CP ?? 0);
                }
                // Sourcing products have no CP Master row: take CBM / image from the Forecast row they came from.
                if (! $product && $faItem) {
                    if ($cbm <= 0) {
                        $cbm = (float) ($faItem->{'CBM MSL'} ?? 0);
                    }
                    if (empty($imagePath)) {
                        $imagePath = $faItem->Image ?? null;
                    }
                }
                $pmSpecsBarcode = $this->productMasterSpecsAndBarcode($product);

                $shopifyImage = $shopifySkus->get($sheetSku)?->image_src ?? null;
                $finalImage = $shopifyImage ?: $imagePath;

                // MOQ must match /forecast.analysis — same tables & resolution:
                //   1) forecast_analysis.approved_qty when set (incl. explicit 0)
                //   2) else product_master.Values.moq
                // Prefer the shared snapshot field ($faItem->MOQ), which Forecast already
                // resolved that way. Do NOT use to_order_analysis.approved_qty here — a
                // stale/zero row there was causing mismatched values vs forecast.
                $faMoq = $faItem->{'MOQ'} ?? null;
                if ($faMoq !== null && $faMoq !== '' && is_numeric($faMoq)) {
                    $approvedQty = (int) $faMoq;
                } else {
                    $forecastApproved = ($forecast && $forecast->approved_qty !== null && $forecast->approved_qty !== '')
                        ? $forecast->approved_qty
                        : null;
                    $approvedQty = ($forecastApproved !== null && $forecastApproved !== '')
                        ? (int) $forecastApproved
                        : (int) $productMasterMoq;
                }

                $reviewKey = strtoupper(trim($sheetSku)) . '|' . strtoupper(trim($parent));
                $review = $allReviews->get($reviewKey);
                $rr = $ratingReviewsMap[$sheetSku] ?? ['rating' => null, 'reviews' => null];
                $mslValue = $this->computeMslForSku($sheetSku, $movementMap, $forecast, $faItem);
                $lpMsl = ($mslValue > 0 && $lp > 0) ? round($mslValue * $lp / 4, 2) : null;

                $instructionsItemPkg = '';
                if ($product && $product->id) {
                    $pkgRow = $instructionsPkgByProductId->get($product->id);
                    $instructionsItemPkg = $pkgRow && $pkgRow->instructions !== null ? (string) $pkgRow->instructions : '';
                }

                $instructionsCartonDesign = '';
                if ($product && $product->id) {
                    $cartonDesignRow = $instructionsCartonDesignByProductId->get($product->id);
                    $instructionsCartonDesign = $cartonDesignRow && $cartonDesignRow->instructions !== null
                        ? (string) $cartonDesignRow->instructions
                        : '';
                }

                // Monthly data for MONTH VIEW modal (Jan–Dec, same as forecast)
                $monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                $monthData = array_fill_keys($monthNames, 0);
                if ($movementMap->has($sheetSku)) {
                    $months = json_decode($movementMap->get($sheetSku)->months ?? '{}', true);
                    if (is_array($months)) {
                        foreach ($monthNames as $month) {
                            $monthData[$month] = isset($months[$month]) && is_numeric($months[$month]) ? (int)$months[$month] : 0;
                        }
                    }
                }
                // Same monthly sales as the /forecast.analysis MSL modal (trailing 12 months + L30 + top-4 basis).
                foreach ($monthNames as $month) {
                    if (isset($faItem->{$month}) && is_numeric($faItem->{$month})) {
                        $monthData[$month] = (int) $faItem->{$month};
                    }
                }
                $monthData['L30'] = (int) ($faItem->L30 ?? 0);
                $monthData['msl_basis_qty'] = (int) ($faItem->msl_basis_qty ?? 0);
                $monthData['msl_basis_months'] = (int) ($faItem->msl_basis_months ?? 0);
                $monthData['msl_top_months'] = array_values((array) ($faItem->msl_top_months ?? []));
                $monthData['m_avg'] = (float) ($faItem->m_avg ?? 0);

                // DOA auto-fill: every SKU on this page has Order qty > 0 (2 Ord hit).
                // If no DOA exists yet (to_order or forecast), stamp today and persist below.
                $doaValue = trim((string) ($toOrder->date_apprvl ?? '')) !== ''
                    ? $toOrder->date_apprvl
                    : trim((string) ($forecast?->date_apprvl ?? ''));
                // Once the order is placed (MIP / R2S / Transit / All good) the DOA stays blank until
                // the SKU needs a new order again — only stamp while it is still waiting to be ordered.
                $rowStageForDoa = strtolower(trim((string) ($faItem->stage ?? ($forecast?->stage ?? ''))));
                if ($doaValue === '' && ! in_array($rowStageForDoa, ['mip', 'r2s', 'transit', 'all_good'], true)) {
                    $doaValue = $doaToday;
                    $doaToStamp[$sheetSku] = ['sku' => $sheetSku, 'parent' => $parent, 'to_order_id' => $toOrder->id ?? null];
                }

                $processedData[] = array_merge([
                    'id'              => $toOrder->id,
                    'product_master_id' => $product->id ?? null,
                    'Parent'          => $parent,
                    'SKU'             => $sheetSku,
                    'specs'           => $pmSpecsBarcode['specs'],
                    'barcode'         => $pmSpecsBarcode['barcode'],
                    'barcode_image'   => $pmSpecsBarcode['barcode_image'],
                    'approved_qty'    => $approvedQty,
                    'CP'              => $cp,
                    'ctn_instructions' => mb_substr($ctnInstructions, 0, 100),
                    'packing_instructions' => $packingInstructions,
                    'packing_cdr_path' => $packingCdrPath,
                    'instructions_item_pkg' => $instructionsItemPkg,
                    'item_pkg_cover' => $this->itemPkgCoverUrl($product),
                    ...$this->itemPkgDimensions($product),
                    'instructions_carton_design' => $instructionsCartonDesign,
                    // Prefer to_order DOA; fall back to forecast_analysis.date_apprvl; else auto-stamped today.
                    'Date of Appr'    => $doaValue,
                    'Clink'           => ($forecast ? ($forecast->clink ?? '') : ''),
                    // Use stored supplier; only fallback to parent lookup when never set (null). Empty = user chose "Select" so keep blank.
                    'Supplier'        => $toOrder->supplier_name !== null ? (string) $toOrder->supplier_name : ($supplierName ?? ''),
                    'Category'        => $categoryBySku[$sheetSku] ?? '',
                    'Exec'            => isset($toOrder->exec) && $toOrder->exec !== null ? (string) $toOrder->exec : '',
                    'msl'             => $mslValue,
                    'lp_msl'          => $lpMsl,
                    'rating'          => $rr['rating'],
                    'reviews'         => $rr['reviews'],
                    'sheet_link'      => $toOrder->sheet_link ?? '',
                    // Saved sourcing link wins; otherwise autofill the Shopify buyer link when the SKU matches.
                    'Sourcing'        => trim((string) ($toOrder->sourcing_link ?? '')) !== ''
                        ? (string) $toOrder->sourcing_link
                        : ($shopifyBuyerLinks[$sheetSku] ?? ''),
                    'sourcing_is_auto' => trim((string) ($toOrder->sourcing_link ?? '')) === '' && isset($shopifyBuyerLinks[$sheetSku]),
                    'Rfq Report Link' => $toOrder->rfq_report_link ?? '',
                    'stage'           => strtolower(trim((string) ($faItem->stage ?? ($forecast?->stage ?? '')))),
                    'nr'              => ($forecast ? ($forecast->nr ?? '') : ''),
                    'nrl'             => $toOrder->nrl ?? '',
                    'issues'          => $qcIssuesBySku[$sheetSku] ?? '',
                    'Adv date'        => $toOrder->advance_date ?? '',
                    'order_qty'       => $toOrder->order_qty ?? '',
                    'is_parent'       => stripos($sheetSku, 'PARENT') !== false,
                    'cbm'             => $cbm,
                    'total_cbm'       => $cbm * $approvedQty,
                    'Image'           => $finalImage,
                    'buyer_link'      => $amazonValue['buyer_link'] ?? '',
                    'seller_link'     => $amazonValue['seller_link'] ?? '',

                    'Reviews'         => $review ? (string) ($review->reviews_note ?? '') : '',
                    'has_review'      => $review && (
                        trim((string) ($review->positive_review ?? '')) !== ''
                        || trim((string) ($review->negative_review ?? '')) !== ''
                        || trim((string) ($review->improvement ?? '')) !== ''
                    ),
                    'positive_review' => $review->positive_review ?? null,
                    'negative_review' => $review->negative_review ?? null,
                    'improvement'     => $review->improvement ?? null,
                    'date_updated'    => $review->date_updated ?? null,
                ], $monthData, $this->lmpFieldsForSku($sheetSku, $lmpDetailsLookup, $lmpLowestLookup));
            }

            $this->persistAutoDoa($doaToStamp, $doaToday);

            $this->attachToOrderPreChecklists($processedData);
            $this->attachCategorySupplierCounts($processedData, $categorySupplierCountMap);
            $this->attachComparisonCdFields($processedData);

            return response()->json([
                'data' => $processedData,
                'month_window' => app(ForecastAnalysisController::class)->getForecastMonthWindow(),
                'exec_options' => $execService->getOptions(),
                'page_exec' => $pageExec,
                'exec_can_edit' => PurchasePageExecService::userCanEdit(),
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Something went wrong!',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Shopify B2C listing "buyer_link" per upper-case SKU (used to autofill the Sourcing column).
     *
     * @param  list<string>  $skus  upper-case SKUs
     * @return array<string, string>
     */
    private function shopifyBuyerLinksBySku(array $skus): array
    {
        $map = [];
        try {
            if ($skus === [] || ! Schema::hasTable('shopify_b2c_listing_statuses')) {
                return [];
            }
            foreach (array_chunk($skus, 500) as $chunk) {
                $rows = \App\Models\ShopifyB2CListingStatus::query()
                    ->whereIn(DB::raw('UPPER(TRIM(sku))'), $chunk)
                    ->get(['sku', 'value']);
                foreach ($rows as $row) {
                    $val = is_array($row->value) ? $row->value : (json_decode((string) $row->value, true) ?: []);
                    $link = trim((string) ($val['buyer_link'] ?? ''));
                    if ($link !== '') {
                        $map[strtoupper(trim((string) $row->sku))] = $link;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ToOrderAnalysis shopify buyer link lookup failed: '.$e->getMessage());
        }

        return $map;
    }

    /**
     * Persist auto-filled DOA (only where DOA is still empty) so the date is stable across reloads.
     * Writes forecast_analysis (insert if missing) and any existing to_order_analysis rows for the SKU.
     *
     * @param  array<string, array{sku:string,parent:string,to_order_id:mixed}>  $items
     */
    private function persistAutoDoa(array $items, string $today): void
    {
        if (empty($items)) {
            return;
        }

        try {
            foreach ($items as $item) {
                $sku = trim((string) $item['sku']);
                if ($sku === '') {
                    continue;
                }
                $skuLower = strtolower($sku);

                $faRows = DB::table('forecast_analysis')
                    ->whereRaw('TRIM(LOWER(sku)) = ?', [$skuLower])
                    ->get(['id', 'date_apprvl']);
                if ($faRows->isEmpty()) {
                    $parent = trim((string) $item['parent']);
                    DB::table('forecast_analysis')->insert([
                        'sku'         => $sku,
                        'parent'      => $parent !== '' ? $parent : null,
                        'date_apprvl' => $today,
                        'created_at'  => now(),
                        'updated_at'  => now(),
                    ]);
                } else {
                    DB::table('forecast_analysis')
                        ->whereIn('id', $faRows->filter(fn ($r) => trim((string) ($r->date_apprvl ?? '')) === '')->pluck('id')->all())
                        ->update(['date_apprvl' => $today, 'updated_at' => now()]);
                }

                DB::table('to_order_analysis')
                    ->whereNull('deleted_at')
                    ->whereRaw('TRIM(LOWER(sku)) = ?', [$skuLower])
                    ->where(function ($q) {
                        $q->whereNull('date_apprvl');
                    })
                    ->update(['date_apprvl' => $today, 'updated_at' => now()]);
            }
        } catch (\Throwable $e) {
            \Log::warning('Auto DOA stamp failed on to-order-analysis: ' . $e->getMessage());
        }
    }

    /**
     * PKG + QC icon data (same fields as the To Order Analysis rows) for every SKU,
     * keyed by upper-case SKU. Powers the PKG / QC columns on /forecast.analysis.
     */
    public function forecastPkgQcData(Request $request)
    {
        try {
            $productData = DB::table('product_master')->get()
                ->filter(fn ($p) => trim((string) ($p->sku ?? '')) !== '')
                ->keyBy(fn ($p) => strtoupper(trim((string) $p->sku)));
            $skus = $productData->keys()
                ->filter(fn ($s) => stripos((string) $s, 'PARENT') === false)
                ->values()
                ->all();

            $productIds = $productData->pluck('id')->filter()->unique()->values();
            $pkgById = InstructionsItemPkg::query()->whereIn('product_master_id', $productIds)->get()->keyBy('product_master_id');
            $designById = InstructionsCartonDesign::query()->whereIn('product_master_id', $productIds)->get()->keyBy('product_master_id');

            $reviewsByKey = [];
            $reviewsBySku = [];
            foreach (ToOrderReview::all() as $r) {
                $s = strtoupper(trim((string) $r->sku));
                $reviewsByKey[$s.'|'.strtoupper(trim((string) $r->parent))] = $r;
                $reviewsBySku[$s] = $reviewsBySku[$s] ?? $r;
            }

            $ratingMap = [];
            foreach (array_chunk($skus, 800) as $chunk) {
                $ratingMap += $this->getRatingReviewsBySku($chunk);
            }

            $lmpLookups = AmazonSkuCompetitor::buildGroupedLookup('amazon');
            $qcIssuesBySku = $this->buildQcPackingIssuesBySku($skus);

            $out = [];
            foreach ($skus as $sku) {
                $product = $productData->get($sku);
                $ctn = '';
                $packing = '';
                $cdr = '';
                if (! empty($product->Values)) {
                    $values = json_decode($product->Values, true);
                    if (is_array($values)) {
                        $ctn = isset($values['ctn_instructions']) ? (string) $values['ctn_instructions'] : '';
                        $packing = isset($values['packing_instructions']) ? trim((string) $values['packing_instructions']) : '';
                        $cdr = isset($values['packing_cdr_path']) ? trim((string) $values['packing_cdr_path']) : '';
                    }
                }
                $specs = $this->productMasterSpecsAndBarcode($product);
                $pkgRow = $pkgById->get($product->id);
                $designRow = $designById->get($product->id);
                $review = $reviewsByKey[$sku.'|'.strtoupper(trim((string) ($product->parent ?? '')))] ?? ($reviewsBySku[$sku] ?? null);
                $rr = $ratingMap[$sku] ?? ['rating' => null, 'reviews' => null];

                $out[$sku] = array_merge([
                    'product_master_id' => $product->id ?? null,
                    'barcode' => $specs['barcode'],
                    'ctn_instructions' => mb_substr($ctn, 0, 100),
                    'packing_instructions' => $packing,
                    'packing_cdr_path' => $cdr,
                    'instructions_item_pkg' => $pkgRow && $pkgRow->instructions !== null ? (string) $pkgRow->instructions : '',
                    'item_pkg_cover' => $this->itemPkgCoverUrl($product),
                    ...$this->itemPkgDimensions($product),
                    'instructions_carton_design' => $designRow && $designRow->instructions !== null ? (string) $designRow->instructions : '',
                    'issues' => $qcIssuesBySku[$sku] ?? '',
                    'qc_rating' => $rr['rating'],
                    'qc_reviews' => $rr['reviews'],
                    'Reviews' => $review ? (string) ($review->reviews_note ?? '') : '',
                    'has_review' => (bool) ($review && (
                        trim((string) ($review->positive_review ?? '')) !== ''
                        || trim((string) ($review->negative_review ?? '')) !== ''
                        || trim((string) ($review->improvement ?? '')) !== ''
                    )),
                    'positive_review' => $review->positive_review ?? null,
                    'negative_review' => $review->negative_review ?? null,
                    'improvement' => $review->improvement ?? null,
                    'date_updated' => $review->date_updated ?? null,
                ], $this->lmpFieldsForSku($sku, $lmpLookups['details'], $lmpLookups['lowest']));
            }

            return response()->json(['success' => true, 'data' => $out]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Get rating and reviews from Jungle Scout by SKU (same source as Amazon tabulator).
     *
     * @param array<int, string> $skus Uppercase SKUs
     * @return array<string, array{rating: float|null, reviews: int|null}>
     */
    private function getRatingReviewsBySku(array $skus): array
    {
        if (empty($skus)) {
            return [];
        }
        $jungleScout = JungleScoutProductData::whereNotNull('sku')
            ->whereRaw('UPPER(TRIM(sku)) IN (' . implode(',', array_fill(0, count($skus), '?')) . ')', $skus)
            ->get();
        $bySku = $jungleScout->groupBy(fn($item) => strtoupper(trim($item->sku)));
        $result = [];
        foreach ($skus as $sku) {
            $group = $bySku->get($sku);
            $rating = null;
            $reviews = null;
            if ($group) {
                foreach ($group as $item) {
                    $data = is_array($item->data) ? $item->data : (array) json_decode($item->data, true);
                    if (isset($data['rating']) && (float) $data['rating'] > 0) {
                        $rating = (float) $data['rating'];
                        $reviews = isset($data['reviews']) ? (int) $data['reviews'] : null;
                        break;
                    }
                }
            }
            $result[$sku] = ['rating' => $rating, 'reviews' => $reviews];
        }
        return $result;
    }

    /**
     * LMP fields from amazon_sku_competitors (same source as /amazon-tabulator-view).
     *
     * @return array{lmp_price: float|null, lmp_link: string|null, lmp_entries_total: int}
     */
    private function lmpFieldsForSku(string $sku, $lmpDetailsLookup, $lmpLowestLookup): array
    {
        $skuLookupKey = AmazonSkuCompetitor::normalizeSkuKey($sku);
        $lmpEntries = $lmpDetailsLookup->get($skuLookupKey);
        if (! $lmpEntries instanceof \Illuminate\Support\Collection) {
            $lmpEntries = collect();
        }

        $lowestLmp = $lmpLowestLookup->get($skuLookupKey);

        return [
            'lmp_price' => ($lowestLmp && isset($lowestLmp->price) && is_numeric($lowestLmp->price))
                ? (float) $lowestLmp->price
                : null,
            'lmp_link' => $lowestLmp->product_link ?? null,
            'lmp_entries_total' => $lmpEntries->count(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function attachComparisonCdFields(array &$rows): void
    {
        $skuList = collect($rows)
            ->pluck('SKU')
            ->map(fn ($sku) => trim((string) $sku))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($skuList === []) {
            return;
        }

        $sheetBySku = ComparisonData::query()
            ->whereIn('sku', $skuList)
            ->get(['sku', 'sheet_data'])
            ->keyBy(fn ($row) => strtoupper(trim((string) $row->sku)));

        foreach ($rows as &$row) {
            $sku = trim((string) ($row['SKU'] ?? ''));
            $skuKey = strtoupper($sku);
            $clink = trim((string) ($row['Clink'] ?? ''));
            $record = $sheetBySku->get($skuKey);
            $cells = is_array($record?->sheet_data['cells'] ?? null) ? $record->sheet_data['cells'] : [];
            $hasSheet = $this->comparisonSheetHasContent($cells);

            $row['has_sheet_data'] = $hasSheet;
            $row['sheet_sku'] = $sku;
            $row['clink'] = $clink;
            $row['clink_is_sheet'] = $this->isComparisonGoogleSheetUrl($clink);
            $row['sheet_supplier_count'] = $hasSheet ? $this->countComparisonSupplierColumns($cells) : 0;
        }
        unset($row);
    }

    private function isComparisonGoogleSheetUrl(string $url): bool
    {
        return (bool) preg_match('/^https?:\/\/(docs|sheets)\.google\.com\/spreadsheets/i', trim($url));
    }

    /**
     * @param  array<int, array<int, string>>  $cells
     */
    private function comparisonSheetHasContent(array $cells): bool
    {
        foreach ($cells as $row) {
            if (! is_array($row)) {
                continue;
            }
            foreach ($row as $value) {
                if (trim((string) $value) !== '') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<int, string>>  $cells
     */
    private function countComparisonSupplierColumns(array $cells): int
    {
        if ($cells === []) {
            return 0;
        }

        $headerRow = null;
        foreach ($cells as $row) {
            if (! is_array($row)) {
                continue;
            }
            $joined = strtolower(implode(' ', $row));
            if (str_contains($joined, 'person name review') || str_contains($joined, 'product photo')) {
                $headerRow = $row;
                break;
            }
        }

        if ($headerRow === null) {
            $headerRow = $cells[0] ?? [];
        }

        return count(array_filter($headerRow, fn ($value) => trim((string) $value) !== ''));
    }

    /**
     * MSL for a SKU. When the Forecast Analysis row is supplied, use its MSL directly
     * (sum of top 4 highest-selling months) so both pages always show the same value.
     * Falls back to movement_analysis (Total/Total month)*4 only when no forecast row exists.
     */
    private function computeMslForSku(string $sheetSku, $movementMap, $forecast, ?object $faItem = null): int
    {
        if ($faItem !== null && isset($faItem->msl) && is_numeric($faItem->msl)) {
            return (int) round((float) $faItem->msl);
        }

        if ($movementMap->has($sheetSku)) {
            $movement = $movementMap->get($sheetSku);
            $months = json_decode($movement->months ?? '{}', true);
            $months = is_array($months) ? $months : [];
            $monthNames = ['Dec', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov'];
            $totalMonthCount = 0;
            $totalSum = 0;
            foreach ($monthNames as $month) {
                $value = isset($months[$month]) && is_numeric($months[$month]) ? (int) $months[$month] : 0;
                if ($value !== 0) {
                    $totalMonthCount++;
                }
                $totalSum += $value;
            }
            if ($totalMonthCount > 0) {
                $msl = ($totalSum / $totalMonthCount) * 4;
                return max(1, (int) round($msl));
            }
        }
        // No MSL available → default 1.
        return 1;
    }

    private function forecastNullOrDashQtyForYellow(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }
        $raw = trim((string) $value);
        if ($raw === '' || $raw === '-' || $raw === '—') {
            return true;
        }
        $n = (float) $raw;

        return !is_finite($n) || $n === 0.0;
    }

    /**
     * Mirror forecastAnalysis.blade.php ajaxResponse map for one row (fields used by apprReqYellowRowVisible).
     */
    private function forecastBuildClientRowForYellowCheck(object $item): \stdClass
    {
        $sku = (string) ($item->SKU ?? '');
        $total = (float) ($item->{'Total'} ?? 0);
        $totalMonth = (float) ($item->{'Total month'} ?? 0);
        $inv = (float) ($item->INV ?? 0);
        $transit = (float) ($item->{'Transit'} ?? $item->transit ?? 0);
        $orderGiven = (float) ($item->order_given ?? $item->{'Order Given'} ?? 0);
        $r2s = (float) ($item->readyToShipQty ?? 0);

        // JS: parseFloat(item.msl) || (totalMonth > 0 ? (total / totalMonth) * 4 : 0) — 0 is falsy, use movement MSL
        $mslFromProp = isset($item->msl) && $item->msl !== '' && is_numeric($item->msl) ? (float) $item->msl : null;
        $msl = ($mslFromProp !== null && abs($mslFromProp) > 1e-9)
            ? $mslFromProp
            : ($totalMonth > 0 ? ($total / $totalMonth) * 4 : 0.0);

        $effectiveMslForToOrder = $msl;

        $itemStage = strtolower(trim((string) ($item->stage ?? '')));

        $effectiveOrderGiven = $itemStage === 'mip' ? $orderGiven : 0.0;
        $effectiveR2s = $itemStage === 'r2s' ? $r2s : 0.0;
        $effectiveTransit = $transit;

        $toOrder = (float) round($effectiveMslForToOrder - $inv - $effectiveTransit - $effectiveOrderGiven - $effectiveR2s);

        $twoOrderQty = $itemStage === 'to_order_analysis'
            ? (float) ($item->two_order_qty ?? $item->{'MOQ'} ?? $item->{'Approved QTY'} ?? 0)
            : 0.0;

        $originalOrderGiven = (float) ($item->order_given ?? $item->{'Order Given'} ?? 0);
        $originalReadyToShipQty = (float) ($item->readyToShipQty ?? 0);
        $originalTransit = (float) ($item->transit ?? $item->{'Transit'} ?? 0);

        $finalOrderGiven = $itemStage === 'mip' ? $originalOrderGiven : 0.0;
        $finalReadyToShipQty = $itemStage === 'r2s' ? $originalReadyToShipQty : 0.0;
        $finalTransit = $originalTransit;

        $ip = $item->is_parent ?? false;
        $isParent = $ip === true || $ip === 'true' || $ip === 1 || $ip === '1' || stripos($sku, 'PARENT') !== false;

        $row = new \stdClass();
        $row->to_order = $toOrder;
        $row->two_order_qty = $twoOrderQty;
        $row->transit = $finalTransit;
        $row->order_given = $finalOrderGiven;
        $row->readyToShipQty = $finalReadyToShipQty;
        $row->nr = (string) ($item->nr ?? '');
        $row->is_parent = $isParent;

        return $row;
    }

    /**
     * SKUs visible on the Order page (to-order-analysis) for a supplier.
     * Same cohort as getToOrderAnalysis(): Forecast "Order" column > 0, then supplier match.
     * Only includes rows whose Order-column qty is > 0 (skips Order qty = 0).
     *
     * @return array<int, array{sku: string, order_qty: float, supplier: string}>
     */
    public function orderPageRowsForSupplier(string $supplierName): array
    {
        $supplierName = trim($supplierName);
        if ($supplierName === '') {
            return [];
        }
        $supplierKey = mb_strtolower($supplierName);

        $snapshotRows = app(ForecastAnalysisController::class)->getForecastAnalysisSnapshotRows();

        $toaByNorm = [];
        foreach (DB::table('to_order_analysis')->whereNull('deleted_at')->orderBy('id', 'asc')->get(['sku', 'supplier_name', 'parent']) as $row) {
            $norm = strtoupper(trim((string) ($row->sku ?? '')));
            if ($norm !== '') {
                $toaByNorm[$norm] = $row;
            }
        }

        $out = [];
        $seen = [];
        foreach ($snapshotRows as $faRow) {
            $skuRaw = (string) ($faRow->SKU ?? '');
            if ($skuRaw === '' || stripos($skuRaw, 'PARENT') !== false || ! empty($faRow->is_parent)) {
                continue;
            }
            if (! $this->forecastRowHasPositiveOrderColumn($faRow)) {
                continue;
            }

            $orderQty = $this->forecastRowOrderColumnQty($faRow);
            if ($orderQty <= 0) {
                continue;
            }

            $norm = strtoupper(trim($skuRaw));
            $toa = $toaByNorm[$norm] ?? null;

            $resolvedSupplier = '';
            if ($toa !== null && $toa->supplier_name !== null) {
                $resolvedSupplier = (string) $toa->supplier_name;
            } else {
                $parent = trim((string) ($faRow->Parent ?? ($toa->parent ?? '')));
                foreach (explode(',', $parent) as $singleParent) {
                    $singleParent = trim($singleParent);
                    if ($singleParent === '') {
                        continue;
                    }
                    $supplierRecord = DB::table('suppliers')
                        ->whereRaw("FIND_IN_SET(?, REPLACE(REPLACE(parent, ' ', ''), '\n', ''))", [str_replace(' ', '', $singleParent)])
                        ->first();
                    if ($supplierRecord) {
                        $resolvedSupplier = (string) ($supplierRecord->name ?? '');
                        break;
                    }
                }
            }

            if (mb_strtolower(trim($resolvedSupplier)) !== $supplierKey) {
                continue;
            }
            if (isset($seen[$norm])) {
                continue;
            }
            $seen[$norm] = true;

            $out[] = [
                'sku' => trim(preg_replace('/\s+/u', ' ', str_replace("\u{00a0}", ' ', $skuRaw)) ?? ''),
                'order_qty' => $orderQty,
                'supplier' => trim($resolvedSupplier),
            ];
        }

        usort($out, static fn ($a, $b) => strcasecmp($a['sku'], $b['sku']));

        return array_values(array_filter($out, static fn ($r) => ($r['sku'] ?? '') !== ''));
    }

    /**
     * Forecast Analysis "Order" column display qty (mirrors forecastRowOrderQty in blade).
     */
    private function forecastRowOrderColumnQty(object $item): float
    {
        if (! $this->forecastRowHasPositiveOrderColumn($item)) {
            return 0.0;
        }

        $approved = (float) ($item->two_order_qty ?? 0);
        if (is_finite($approved) && $approved > 0) {
            return $approved;
        }

        $moq = (float) ($item->MOQ ?? $item->{'Approved QTY'} ?? 0);

        return (is_finite($moq) && $moq > 0) ? $moq : 0.0;
    }

    /**
     * True when /forecast.analysis "Order" column would display a value > 0.
     * Mirrors forecastRowOrderQty() in forecastAnalysis.blade.php:
     *   - non-parent, NRP not 2BDC/LATER
     *   - 2 Ord (msl − inv − transit − mip − r2s) ≥ 0
     *   - no MIP qty and no R2S qty
     *   - two_order_qty > 0, else MOQ > 0
     */
    private function forecastRowHasPositiveOrderColumn(object $item): bool
    {
        $sku = (string) ($item->SKU ?? '');
        if ($sku === '' || stripos($sku, 'PARENT') !== false || ! empty($item->is_parent)) {
            return false;
        }

        $nr = strtoupper(trim((string) ($item->nr ?? '')));
        if ($nr === 'NR' || $nr === 'LATER') {
            return false;
        }

        $msl = (float) ($item->msl ?? 0);
        $inv = (float) ($item->INV ?? $item->inv ?? 0);
        $transit = (float) ($item->transit ?? $item->{'Transit'} ?? 0);
        $mip = (float) ($item->order_given ?? $item->{'Order Given'} ?? 0);
        $r2s = (float) ($item->readyToShipQty ?? 0);

        // Same multi-stage 2 Ord formula as forecastAnalysis.blade.php ajaxResponse.
        $toOrd = (float) round($msl - $inv - $transit - $mip - $r2s);
        if (! is_finite($toOrd) || $toOrd < 0) {
            return false;
        }
        if ($mip != 0.0 || $r2s != 0.0) {
            return false;
        }

        $approved = (float) ($item->two_order_qty ?? 0);
        if (is_finite($approved) && $approved > 0) {
            return true;
        }

        $moq = (float) ($item->MOQ ?? $item->{'Approved QTY'} ?? 0);

        return is_finite($moq) && $moq > 0;
    }

    /**
     * Appr Req rule — mirrors getEffectiveApprReqValue() in forecastAnalysis.blade.php and
     * approvalRequired.blade.php. Includes a SKU when it would display a numeric value in
     * the Forecast Analysis "Appr Req" column:
     *   - non-parent
     *   - AND stage NOT IN ('mip','r2s','transit','all_good')  (already in pipeline → exclude)
     *   - AND (appr_req_qty > 0  OR  (to_order >= 0 AND MOQ > 0))
     * Pipeline qty and NR status are not excluded here; use the page's dropdowns to narrow.
     */
    private function forecastRowMatchesYellowApprReqQueue(object $item): bool
    {
        $row = $this->forecastBuildClientRowForYellowCheck($item);
        if ($row->is_parent) {
            return false;
        }

        // Rows already moved into a downstream pipeline stage no longer need approval —
        // exclude them so bulk-stage updates from this page don't have the row reappear after refresh.
        $stage = strtolower(trim((string) ($item->stage ?? '')));
        if (in_array($stage, ['mip', 'r2s', 'transit', 'all_good'], true)) {
            return false;
        }

        // Explicit appr_req_qty (set when stage='appr_req')
        $explicitApprReq = (float) ($item->appr_req_qty ?? 0);
        if (is_finite($explicitApprReq) && $explicitApprReq > 0) {
            return true;
        }

        // MOQ fallback: to_order >= 0 and a positive MOQ to display
        $twoOrdVal = (float) $row->to_order;
        if (!is_finite($twoOrdVal) || $twoOrdVal < 0) {
            return false;
        }
        $moqVal = (float) ($item->MOQ ?? $item->{'Approved QTY'} ?? 0);

        return is_finite($moqVal) && $moqVal > 0;
    }

    /**
     * Minimal to_order_analysis-shaped row when there is no DB row yet (still used for yellow-cohort SKUs).
     */
    private function virtualToOrderRowFromForecast(string $sheetSku, $forecast): object
    {
        return (object) [
            'id' => null,
            'sku' => $sheetSku,
            'parent' => $forecast?->parent ?? null,
            // Preserve NULL when forecast has no approved_qty so the caller can fall back
            // to the product-master MOQ (matching the Forecast Analysis page). Forcing 0
            // here would make an unset MOQ show as 0 on to-order while forecast shows the
            // product-master MOQ.
            'approved_qty' => ($forecast && $forecast->approved_qty !== null && $forecast->approved_qty !== '')
                ? (int) $forecast->approved_qty
                : null,
            'date_apprvl' => $forecast?->date_apprvl ?? null,
            'rfq_form_link' => $forecast?->rfq_form_link ?? null,
            'sheet_link' => null,
            'sourcing_link' => null,
            'rfq_report_link' => $forecast?->rfq_report ?? null,
            'supplier_name' => null,
            'exec' => null,
            'nrl' => null,
            'issues' => null,
            'advance_date' => null,
            'order_qty' => null,
        ];
    }

    public function updateLink(Request $request)
    {
        $sku = trim(strtoupper((string) $request->input('sku', '')));
        $parent = trim((string) $request->input('parent', ''));
        $column = $request->input('column');
        $value = $request->input('value');
        $rowId = (int) $request->input('row_id', 0);

        if (empty($sku)) {
            return response()->json(['success' => false, 'message' => 'SKU is required']);
        }

        if (!in_array($column, ['approved_qty','Date of Appr', 'RFQ Form Link', 'Rfq Report Link', 'sheet_link', 'Stage', 'nrl', 'Supplier', 'Category', 'order_qty', 'Adv date', 'Clink', 'Reviews', 'Exec', 'Sourcing'])) {
            return response()->json(['success' => false, 'message' => 'Invalid column']);
        }

        if ($column === 'Sourcing') {
            $value = trim((string) $value);
            if ($value !== '' && ! preg_match('#^https?://#i', $value)) {
                $value = 'https://'.$value;
            }
            if ($value !== '' && ! filter_var($value, FILTER_VALIDATE_URL)) {
                return response()->json(['success' => false, 'message' => 'Enter a valid link.'], 422);
            }
        }

        // DOA (Date of Approval) may only be edited by the president account.
        if ($column === 'Date of Appr' && strtolower((string) (auth()->user()->email ?? '')) !== 'president@5core.com') {
            return response()->json(['success' => false, 'message' => 'You are not allowed to edit DOA'], 403);
        }

        if ($column === 'Reviews') {
            $parent = trim((string) $request->input('parent', ''));
            $note = $value === null ? '' : (string) $value;

            try {
                ToOrderReview::updateOrCreate(
                    [
                        'parent' => $parent,
                        'sku' => $sku,
                    ],
                    [
                        'reviews_note' => $note,
                        'date_updated' => now()->format('Y-m-d'),
                    ]
                );

                return response()->json(['success' => true]);
            } catch (\Throwable $e) {
                Log::error('ToOrderAnalysis updateLink Reviews failed', ['sku' => $sku, 'error' => $e->getMessage()]);

                return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
            }
        }

        // When user chooses "-- Select --" for Supplier, ensure we store empty string (not null) so refresh shows blank
        if ($column === 'Supplier') {
            $value = trim((string) $value);
        }

        if ($column === 'Clink') {
            $value = trim((string) $value);
            try {
                /** @var LinkedSkuGroupService $linkedSkuGroupService */
                $linkedSkuGroupService = app(LinkedSkuGroupService::class);
                if ($request->boolean('sku_only')) {
                    $linkedSkuGroupService->setClinkForSku($sku, $value);

                    return response()->json([
                        'success' => true,
                        'affected' => [['sku' => $sku, 'clink' => $value]],
                    ]);
                }

                $linkedSkus = is_array($request->input('linked_skus')) ? $request->input('linked_skus') : [];
                $affected = $linkedSkuGroupService->propagateClink(
                    trim((string) $request->input('sku', $sku)),
                    $value,
                    $linkedSkus
                );

                return response()->json([
                    'success' => true,
                    'affected' => $affected,
                ]);
            } catch (\Throwable $e) {
                Log::error('ToOrderAnalysis updateLink Clink failed', ['sku' => $sku, 'error' => $e->getMessage()]);

                return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
            }
        }

        if ($column === 'Category') {
            try {
                SupplierCategorySync::setCategoryForSku($sku, trim((string) $value), $parent !== '' ? $parent : null);

                return response()->json(['success' => true]);
            } catch (\InvalidArgumentException $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            } catch (\Throwable $e) {
                Log::error('ToOrderAnalysis updateLink Category failed', ['sku' => $sku, 'error' => $e->getMessage()]);

                return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
            }
        }

        // Supplier: unified pipeline sync (to-order, MIP, R2S, transit, forecast)
        if ($column === 'Supplier') {
            try {
                ToOrderSupplierSync::setSupplierForSku($sku, $value, $parent !== '' ? $parent : null);
            } catch (\Throwable $e) {
                Log::error('ToOrderAnalysis updateLink supplier sync failed', ['sku' => $sku, 'error' => $e->getMessage()]);

                return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
            }

            return response()->json(['success' => true]);
        }

        // Appr Req removed from Purchase stage dropdowns — reject set attempts.
        if ($column === 'Stage' && strtolower(trim((string) $value)) === 'appr_req') {
            return response()->json(['success' => false, 'message' => 'Appr Req stage has been removed.'], 422);
        }

        try {
            $parentArg = $parent !== '' ? $parent : null;

            match ($column) {
                'approved_qty' => ToOrderSkuFieldSync::setMoqForSku($sku, $value, $parentArg),
                'Date of Appr' => ToOrderSkuFieldSync::setDateApprForSku($sku, $value, $parentArg),
                'Adv date' => ToOrderSkuFieldSync::setAdvanceDateForSku($sku, $value, $parentArg),
                'Exec' => ToOrderSkuFieldSync::setExecForSku($sku, $value, $parentArg),
                'Stage' => ToOrderSkuFieldSync::setStageForSku($sku, $value, $parentArg),
                'nrl' => ToOrderSkuFieldSync::setNrlForSku($sku, $value, $parentArg),
                'order_qty' => ToOrderSkuFieldSync::setOrderQtyForSku($sku, $value, $parentArg),
                'RFQ Form Link' => ToOrderSkuFieldSync::upsertToOrderField($sku, 'rfq_form_link', $value, $parentArg),
                'Rfq Report Link' => ToOrderSkuFieldSync::upsertToOrderField($sku, 'rfq_report_link', $value, $parentArg),
                'sheet_link' => ToOrderSkuFieldSync::upsertToOrderField($sku, 'sheet_link', $value, $parentArg),
                'Sourcing' => ToOrderSkuFieldSync::upsertToOrderField($sku, 'sourcing_link', $value !== '' ? $value : null, $parentArg),
                default => null,
            };

            if ($column === 'Sourcing') {
                return response()->json(['success' => true, 'value' => $value]);
            }

            return response()->json(['success' => true]);
        } catch (\Throwable $e) {
            Log::error('ToOrderAnalysis updateLink failed', ['sku' => $sku, 'column' => $column, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Bulk update supplier for selected SKUs (by checkbox).
     */
    public function bulkUpdateSupplier(Request $request)
    {
        $skus = $request->input('skus', []);
        $supplierName = trim((string) $request->input('supplier_name', ''));

        if (empty($skus) || !is_array($skus)) {
            return response()->json(['success' => false, 'message' => 'No rows selected'], 400);
        }

        if ($supplierName === '') {
            return response()->json(['success' => false, 'message' => 'Please select a supplier'], 400);
        }

        $skus = array_map(fn($s) => trim(strtoupper((string) $s)), $skus);
        $skus = array_filter($skus);

        if (empty($skus)) {
            return response()->json(['success' => false, 'message' => 'No valid SKUs'], 400);
        }

        try {
            $updatedRows = 0;
            foreach ($skus as $skuOne) {
                ToOrderSupplierSync::setSupplierForSku($skuOne, $supplierName);
                $updatedRows++;
            }

            return response()->json([
                'success' => true,
                'message' => $updatedRows . ' SKU(s) updated across all pipeline tables.',
                'updated' => $updatedRows,
                'created' => 0,
            ]);
        } catch (\Throwable $e) {
            Log::error('ToOrderAnalysis bulkUpdateSupplier failed', ['skus' => $skus, 'error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Bulk update category for selected SKUs (writes to_order_analysis.category_name per SKU).
     */
    public function bulkUpdateCategory(Request $request)
    {
        $skus = $request->input('skus', []);
        $categoryName = trim((string) $request->input('category', ''));

        if (empty($skus) || ! is_array($skus)) {
            return response()->json(['success' => false, 'message' => 'No rows selected'], 400);
        }

        if ($categoryName === '') {
            return response()->json(['success' => false, 'message' => 'Please select a category'], 400);
        }

        if (! DB::table('categories')->whereRaw('TRIM(LOWER(name)) = ?', [strtolower($categoryName)])->exists()) {
            return response()->json(['success' => false, 'message' => 'Unknown category: ' . $categoryName], 422);
        }

        $skus = array_values(array_unique(array_filter(array_map(
            fn ($sku) => trim(strtoupper((string) $sku)),
            $skus
        ))));

        if ($skus === []) {
            return response()->json(['success' => false, 'message' => 'No valid SKUs'], 400);
        }

        $rowsUpdated = 0;
        $rowsUnchanged = 0;
        $appliedSkus = [];

        try {
            foreach ($skus as $sku) {
                try {
                    $result = SupplierCategorySync::setCategoryForSku($sku, $categoryName);
                } catch (\InvalidArgumentException $e) {
                    return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
                } catch (\RuntimeException $e) {
                    return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
                }

                if ($result['applied'] ?? false) {
                    $appliedSkus[] = $sku;
                    if ($result['unchanged'] ?? false) {
                        $rowsUnchanged++;
                    } else {
                        $rowsUpdated++;
                    }
                }
            }

            $rowsSucceeded = $rowsUpdated + $rowsUnchanged;
            if ($rowsSucceeded > 0) {
                $msg = 'Category set to "'.$categoryName.'" on '.$rowsSucceeded.' row(s)';
                if ($rowsUpdated > 0 && $rowsUnchanged > 0) {
                    $msg .= ' ('.$rowsUpdated.' changed, '.$rowsUnchanged.' already had this category)';
                } elseif ($rowsUnchanged > 0 && $rowsUpdated === 0) {
                    $msg = 'Category "'.$categoryName.'" was already set on '.$rowsUnchanged.' row(s)';
                }
            } else {
                $msg = 'Category could not be set on any selected row(s)';
            }

            return response()->json([
                'success' => true,
                'message' => $msg.'.',
                'updated' => $rowsUpdated,
                'rows_unchanged' => $rowsUnchanged,
                'rows_succeeded' => $rowsSucceeded,
                'applied_skus' => $appliedSkus,
            ]);
        } catch (\Throwable $e) {
            Log::error('ToOrderAnalysis bulkUpdateCategory failed', ['skus' => $skus, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Return all suppliers that belong to a given category name (JSON).
     * Used by the "view suppliers in this category" magnifier on the
     * To Order Analysis Supplier column.
     */
    public function suppliersByCategory(Request $request)
    {
        $categoryName = trim((string) $request->input('category', ''));
        if ($categoryName === '') {
            return response()->json(['success' => true, 'category' => '', 'suppliers' => []]);
        }

        $category = \App\Models\Category::whereRaw('TRIM(LOWER(name)) = ?', [strtolower($categoryName)])->first();
        if (!$category) {
            return response()->json(['success' => true, 'category' => $categoryName, 'suppliers' => []]);
        }

        // category_id is stored as a comma-separated list of ids on the supplier row.
        $suppliers = DB::table('suppliers')
            ->whereRaw('FIND_IN_SET(?, REPLACE(category_id, " ", ""))', [$category->id])
            ->orderBy('name')
            ->get(['name', 'company', 'phone', 'email', 'whatsapp', 'city', 'approval_status']);

        return response()->json([
            'success' => true,
            'category' => $categoryName,
            'suppliers' => $suppliers,
        ]);
    }

    /**
     * Import supplier assignments from an Excel/CSV file.
     * Expected columns (header row, case-insensitive): "SKU", "Supplier" and an
     * optional "Category". For each row, sets supplier_name on the matching
     * to_order_analysis record (creating the record when the SKU does not exist).
     * When a Category is given (and matches an existing category by name), the
     * supplier's category is updated so the derived Category column reflects it.
     */
    public function importSupplier(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv,txt|max:10240',
        ]);

        try {
            $spreadsheet = IOFactory::load($request->file('file')->getPathName());
            $rows = $spreadsheet->getActiveSheet()->toArray(null, true, false, false);
        } catch (\Throwable $e) {
            Log::error('ToOrderAnalysis importSupplier read failed', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Could not read the file: ' . $e->getMessage()], 422);
        }

        if (empty($rows)) {
            return response()->json(['success' => false, 'message' => 'The file is empty'], 422);
        }

        // Locate the SKU, Supplier and (optional) Category columns from the header row.
        $header = array_map(fn($h) => strtolower(trim((string) $h)), $rows[0]);
        $skuIdx = null;
        $supplierIdx = null;
        $categoryIdx = null;
        foreach ($header as $idx => $name) {
            if ($skuIdx === null && $name === 'sku') {
                $skuIdx = $idx;
            }
            if ($supplierIdx === null && in_array($name, ['supplier', 'supplier name', 'supplier_name'], true)) {
                $supplierIdx = $idx;
            }
            if ($categoryIdx === null && in_array($name, ['category', 'category name', 'category_name'], true)) {
                $categoryIdx = $idx;
            }
        }

        if ($skuIdx === null || $supplierIdx === null) {
            return response()->json([
                'success' => false,
                'message' => 'File must contain "SKU" and "Supplier" column headers.',
            ], 422);
        }

        $updated = 0;
        $created = 0;
        $skipped = 0;
        $categoryUpdated = 0;
        $categoryUnmatched = [];

        try {
            foreach (array_slice($rows, 1) as $row) {
                $sku = trim(strtoupper((string) ($row[$skuIdx] ?? '')));
                $supplier = trim((string) ($row[$supplierIdx] ?? ''));
                $category = $categoryIdx !== null ? trim((string) ($row[$categoryIdx] ?? '')) : '';

                if ($sku === '') {
                    $skipped++;
                    continue;
                }

                ToOrderSupplierSync::setSupplierForSku($sku, $supplier);

                $updated++;

                if ($category !== '') {
                    try {
                        SupplierCategorySync::setCategoryForSku($sku, $category);
                        $categoryUpdated++;
                    } catch (\InvalidArgumentException $e) {
                        if (! in_array($category, $categoryUnmatched, true)) {
                            $categoryUnmatched[] = $category;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::error('ToOrderAnalysis importSupplier failed', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }

        $msg = "Import complete: {$updated} updated, {$created} created";
        if ($categoryUpdated > 0) {
            $msg .= ", {$categoryUpdated} supplier category link(s) updated";
        }
        if ($skipped > 0) {
            $msg .= ", {$skipped} skipped (no SKU)";
        }
        if (!empty($categoryUnmatched)) {
            $msg .= '. Unknown categories ignored: ' . implode(', ', array_slice($categoryUnmatched, 0, 10));
        }

        return response()->json([
            'success' => true,
            'message' => $msg . '.',
            'updated' => $updated,
            'created' => $created,
            'skipped' => $skipped,
            'category_updated' => $categoryUpdated,
        ]);
    }

    /**
     * Download a sample CSV template for the supplier import.
     */
    public function importSupplierSample()
    {
        $rows = [
            ['SKU', 'Supplier', 'Category'],
            ['ABC-123', 'Acme Co', 'Electronics'],
            ['XYZ-9', 'Globex', 'Drum Stool'],
        ];

        $callback = function () use ($rows) {
            $handle = fopen('php://output', 'w');
            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        };

        return response()->streamDownload($callback, 'supplier-import-sample.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function bulkUpdateExec(Request $request)
    {
        $skus = $request->input('skus', []);
        $execName = trim((string) $request->input('exec_name', ''));

        if (empty($skus) || !is_array($skus)) {
            return response()->json(['success' => false, 'message' => 'No rows selected'], 400);
        }

        // Executive names are dynamic (driven by the users table), matching the
        // Forecast Analysis page. Allow blank (unassign) or any real user name; the
        // /update-link "Exec" path forecast uses does no name restriction, so this
        // mirrors that while still guarding against arbitrary values.
        if ($execName !== '') {
            $isKnownUser = \App\Models\User::query()
                ->whereRaw('TRIM(name) = ?', [$execName])
                ->exists();
            if (!$isKnownUser) {
                return response()->json(['success' => false, 'message' => 'Invalid executive name'], 400);
            }
        }

        $skus = array_map(fn($s) => trim(strtoupper((string) $s)), $skus);
        $skus = array_filter($skus);

        if (empty($skus)) {
            return response()->json(['success' => false, 'message' => 'No valid SKUs'], 400);
        }

        try {
            $updated = 0;
            $created = 0;
            foreach ($skus as $skuOne) {
                ToOrderSkuFieldSync::setExecForSku($skuOne, $execName);
                $updated++;
            }

            return response()->json([
                'success' => true,
                'message' => $updated . ' SKU(s) updated.',
                'updated' => $updated,
                'created' => $created,
            ]);
        } catch (\Throwable $e) {
            Log::error('ToOrderAnalysis bulkUpdateExec failed', ['skus' => $skus, 'error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function storeMFRG(Request $request)
    {
        try {
            $sku      = trim((string) $request->input('sku', ''));
            $parent   = trim((string) $request->input('parent', ''));
            $qty      = (int) ($request->input('order_qty') ?? 0);
            $supplier = trim((string) ($request->input('supplier') ?? ''));
            $advDate  = $request->input('adv_date') ?: null;

            if ($sku === '') {
                return response()->json(['success' => false, 'message' => 'SKU is required'], 400);
            }

            // Match by normalized SKU only — mirrors the /update-forecast-data stage='mip' branch
            // in ForecastAnalysisController so the two writes touch the SAME row (no duplicates).
            // Use DB::table to bypass the SoftDeletes global scope and include soft-deleted rows;
            // if found, we restore them by clearing deleted_at instead of creating a duplicate.
            $skuLower = strtolower($sku);
            $existing = DB::table('mfrg_progress')
                ->whereRaw('TRIM(LOWER(sku)) = ?', [$skuLower])
                ->orderByRaw('CASE WHEN deleted_at IS NULL THEN 0 ELSE 1 END')
                ->orderByRaw("CASE WHEN ready_to_ship = 'No' THEN 0 ELSE 1 END")
                ->orderByDesc('updated_at')
                ->first();

            $now = now();

            if ($existing) {
                $update = [
                    'ready_to_ship' => 'No',
                    'deleted_at'    => null,
                    'updated_at'    => $now,
                ];
                if ($qty > 0) {
                    $update['qty'] = $qty;
                }
                if ($parent !== '') {
                    $update['parent'] = $parent;
                }
                if ($supplier !== '') {
                    $update['supplier'] = $supplier;
                }
                if ($advDate !== null && $advDate !== '') {
                    $update['adv_date'] = $advDate;
                }
                DB::table('mfrg_progress')->where('id', $existing->id)->update($update);
            } else {
                DB::table('mfrg_progress')->insert([
                    'sku'           => $sku,
                    'parent'        => $parent !== '' ? $parent : null,
                    'qty'           => $qty > 0 ? $qty : null,
                    'supplier'      => $supplier !== '' ? $supplier : null,
                    'adv_date'      => $advDate,
                    'ready_to_ship' => 'No',
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);
            }

            if ($supplier !== '') {
                ToOrderSupplierSync::setSupplierForSku($sku, $supplier, $parent !== '' ? $parent : null);
            }

            return response()->json(['success' => true]);
        } catch (\Throwable $e) {
            Log::error('ToOrderAnalysis storeMFRG failed', [
                'sku'    => $request->input('sku'),
                'parent' => $request->input('parent'),
                'error'  => $e->getMessage(),
            ]);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }


    public function storeToOrderReview(Request $request)
    {
        $data = [
            'supplier' => $request->input('supplier'),
            'positive_review' => $request->input('positive_review'),
            'negative_review' => $request->input('negative_review'),
            'improvement' => $request->input('improvement'),
            'date_updated' => $request->input('date_updated'),
        ];
        if ($request->has('reviews_note')) {
            $data['reviews_note'] = $request->input('reviews_note');
        }

        ToOrderReview::updateOrCreate(
            [
                'parent' => trim((string) $request->input('parent', '')),
                'sku' => trim((string) $request->input('sku', '')),
            ],
            $data
        );

        return response()->json(['success' => true]);
    }

    /**
     * Active QC & Packing issues keyed by normalized SKU (from qc_and_packing_issues).
     *
     * @param array<int, string> $skus
     * @return array<string, string>
     */
    /**
     * Return QC & Packing issues (and their history) for a single SKU as JSON.
     * Powers the "Improvement Required" modal on the To Order Analysis page.
     * Source data is the same as /customer-care/qc-and-packing.
     */
    public function qcIssuesForSku(Request $request)
    {
        $sku = strtoupper(trim((string) $request->input('sku', '')));
        if ($sku === '') {
            return response()->json(['success' => true, 'sku' => '', 'issues' => [], 'history' => []]);
        }

        $cols = ['id', 'sku', 'what_happened', 'issue', 'issue_remark', 'c_action_1', 'c_action_1_remark', 'created_by', 'created_at'];

        $issues = DB::table('qc_and_packing_issues')
            ->whereRaw('TRIM(UPPER(sku)) = ?', [$sku])
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->orderByDesc('id')
            ->get($cols);

        $history = DB::table('qc_and_packing_issue_histories')
            ->whereRaw('TRIM(UPPER(sku)) = ?', [$sku])
            ->orderByDesc('id')
            ->get(['id', 'sku', 'event_type', 'revision_no', 'what_happened', 'issue', 'issue_remark', 'c_action_1', 'c_action_1_remark', 'created_by', 'logged_at', 'created_at']);

        return response()->json([
            'success' => true,
            'sku' => $sku,
            'issues' => $issues,
            'history' => $history,
        ]);
    }

    private function buildQcPackingIssuesBySku(array $skus): array
    {
        $normalized = array_values(array_unique(array_filter(array_map(
            fn ($s) => strtoupper(trim((string) $s)),
            $skus
        ))));

        if ($normalized === []) {
            return [];
        }

        $wanted = array_fill_keys($normalized, true);
        $bySku = [];

        $rows = DB::table('qc_and_packing_issues')
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->orderByDesc('id')
            ->get(['sku', 'what_happened', 'issue', 'issue_remark']);

        foreach ($rows as $row) {
            $skuKey = strtoupper(trim((string) ($row->sku ?? '')));
            if ($skuKey === '' || ! isset($wanted[$skuKey])) {
                continue;
            }
            $line = $this->formatQcPackingIssueLine($row);
            if ($line === '') {
                continue;
            }
            $bySku[$skuKey] = isset($bySku[$skuKey])
                ? $bySku[$skuKey] . "\n" . $line
                : $line;
        }

        return $bySku;
    }

    private function formatQcPackingIssueLine(object $row): string
    {
        $issue = trim((string) ($row->issue ?? ''));
        $remark = trim((string) ($row->issue_remark ?? ''));
        $whatHappened = trim((string) ($row->what_happened ?? ''));

        if ($issue !== '' && $remark !== '') {
            return $issue . ': ' . $remark;
        }
        if ($issue !== '') {
            return $issue;
        }
        if ($remark !== '') {
            return $remark;
        }

        return $whatHappened;
    }

    public function deleteToOrderAnalysis(Request $request)
    {
        try {
            $ids = $request->input('ids', []);

            if (!empty($ids)) {
                $user = auth()->check() ? auth()->user()->name : 'System';

                ToOrderAnalysis::whereIn('id', $ids)->update([
                    'auth_user' => $user,
                    'deleted_at' => now(),
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Records soft-deleted successfully by ' . $user,
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'No IDs provided',
            ], 400);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error deleting records: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function getPreOrderChecklist(Request $request)
    {
        $sku = strtoupper(trim((string) $request->input('sku', '')));
        $rowId = (int) $request->input('to_order_analysis_id', 0);

        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU is required.'], 422);
        }

        $record = ToOrderPreChecklist::query()
            ->where('sku', $sku)
            ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'to_order_analysis_id' => $rowId > 0 ? $rowId : ($record?->to_order_analysis_id),
                'sku' => $sku,
                'items' => ToOrderPreChecklist::mergeWithDefaults($record?->items),
                'status' => $record?->status,
                'escalation_note' => $record?->escalation_note,
            ],
        ]);
    }

    public function savePreOrderChecklist(Request $request)
    {
        $validated = $request->validate([
            'to_order_analysis_id' => 'nullable|integer|min:1',
            'sku' => 'required|string|max:255',
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|string|max:120',
            'items.*.label' => 'required|string|max:500',
            'items.*.checked' => 'boolean',
            'action' => 'required|in:clear_to_load,escalate',
            'escalation_note' => 'nullable|string|max:2000',
        ]);

        $sku = strtoupper(trim($validated['sku']));
        $items = $this->normalizeToOrderChecklistItems($validated['items']);
        $action = $validated['action'];
        $userName = $request->user()->name ?? 'Unknown';

        if ($action === 'clear_to_load' && ! ToOrderPreChecklist::allItemsChecked($items)) {
            return response()->json([
                'success' => false,
                'message' => 'All checklist points must be met before Clear to load.',
            ], 422);
        }

        if ($action === 'escalate' && ToOrderPreChecklist::allItemsChecked($items)) {
            return response()->json([
                'success' => false,
                'message' => 'All points are met — use Clear to load instead.',
            ], 422);
        }

        $rowId = (int) ($validated['to_order_analysis_id'] ?? 0);
        if ($rowId <= 0) {
            $rowId = (int) ToOrderAnalysis::query()
                ->whereRaw('UPPER(TRIM(sku)) = ?', [$sku])
                ->value('id');
        }

        $record = ToOrderPreChecklist::query()->updateOrCreate(
            ['sku' => $sku],
            [
                'to_order_analysis_id' => $rowId > 0 ? $rowId : null,
                'items' => $items,
                'status' => $action === 'clear_to_load' ? 'clear_to_load' : 'escalated',
                'escalation_note' => $action === 'escalate' ? ($validated['escalation_note'] ?? null) : null,
                'updated_by' => $userName,
                'escalated_by' => $action === 'escalate' ? $userName : null,
                'escalated_at' => $action === 'escalate' ? now() : null,
            ]
        );

        return response()->json([
            'success' => true,
            'data' => $this->formatToOrderChecklistPayload($record),
        ]);
    }

    public function bulkSavePreOrderChecklist(Request $request)
    {
        $validated = $request->validate([
            'rows' => 'required|array|min:1',
            'rows.*.to_order_analysis_id' => 'nullable|integer|min:1',
            'rows.*.sku' => 'required|string|max:255',
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|string|max:120',
            'items.*.label' => 'required|string|max:500',
            'items.*.checked' => 'boolean',
            'action' => 'required|in:clear_to_load,escalate',
            'escalation_note' => 'nullable|string|max:2000',
        ]);

        $items = $this->normalizeToOrderChecklistItems($validated['items']);
        $action = $validated['action'];
        $userName = $request->user()->name ?? 'Unknown';

        if ($action === 'clear_to_load' && ! ToOrderPreChecklist::allItemsChecked($items)) {
            return response()->json([
                'success' => false,
                'message' => 'All checklist points must be met before Clear to load.',
            ], 422);
        }

        if ($action === 'escalate' && ToOrderPreChecklist::allItemsChecked($items)) {
            return response()->json([
                'success' => false,
                'message' => 'All points are met — use Clear to load instead.',
            ], 422);
        }

        $results = [];
        foreach ($validated['rows'] as $row) {
            $sku = strtoupper(trim((string) ($row['sku'] ?? '')));
            if ($sku === '') {
                continue;
            }
            $rowId = (int) ($row['to_order_analysis_id'] ?? 0);
            if ($rowId <= 0) {
                $rowId = (int) ToOrderAnalysis::query()
                    ->whereRaw('UPPER(TRIM(sku)) = ?', [$sku])
                    ->value('id');
            }

            $record = ToOrderPreChecklist::query()->updateOrCreate(
                ['sku' => $sku],
                [
                    'to_order_analysis_id' => $rowId > 0 ? $rowId : null,
                    'items' => $items,
                    'status' => $action === 'clear_to_load' ? 'clear_to_load' : 'escalated',
                    'escalation_note' => $action === 'escalate' ? ($validated['escalation_note'] ?? null) : null,
                    'updated_by' => $userName,
                    'escalated_by' => $action === 'escalate' ? $userName : null,
                    'escalated_at' => $action === 'escalate' ? now() : null,
                ]
            );

            $results[] = array_merge(
                ['sku' => $sku, 'to_order_analysis_id' => $record->to_order_analysis_id],
                $this->formatToOrderChecklistPayload($record)
            );
        }

        return response()->json([
            'success' => true,
            'data' => $results,
        ]);
    }

    private function normalizeToOrderChecklistItems(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            $id = Str::slug((string) ($item['id'] ?? ''), '_');
            if ($id === '') {
                $id = Str::slug((string) ($item['label'] ?? ''), '_');
            }
            if ($id === '') {
                continue;
            }
            $out[] = [
                'id' => $id,
                'label' => trim((string) ($item['label'] ?? $id)),
                'checked' => (bool) ($item['checked'] ?? false),
            ];
        }

        return $out;
    }

    private function formatToOrderChecklistPayload(ToOrderPreChecklist $record): array
    {
        $items = ToOrderPreChecklist::mergeWithDefaults($record->items);
        $met = count(array_filter($items, fn ($i) => ! empty($i['checked'])));

        return [
            'items' => $items,
            'status' => $record->status,
            'escalation_note' => $record->escalation_note,
            'met_count' => $met,
            'total_count' => count($items),
        ];
    }

    private function attachToOrderPreChecklists(array &$rows): void
    {
        if ($rows === []) {
            return;
        }

        $skus = [];
        foreach ($rows as $row) {
            $sku = strtoupper(trim((string) ($row['SKU'] ?? '')));
            if ($sku !== '') {
                $skus[] = $sku;
            }
        }
        $skus = array_values(array_unique($skus));
        if ($skus === []) {
            return;
        }

        $map = ToOrderPreChecklist::query()
            ->whereIn('sku', $skus)
            ->get()
            ->keyBy(fn ($r) => strtoupper(trim((string) $r->sku)));

        foreach ($rows as &$row) {
            $sku = strtoupper(trim((string) ($row['SKU'] ?? '')));
            $rec = $map->get($sku);
            $items = ToOrderPreChecklist::mergeWithDefaults($rec?->items);
            $met = count(array_filter($items, fn ($i) => ! empty($i['checked'])));
            $row['pre_order_checklist_items'] = $items;
            $row['pre_order_checklist_status'] = $rec?->status;
            $row['pre_order_checklist_escalation_note'] = $rec?->escalation_note;
            $row['pre_order_checklist_met_count'] = $met;
            $row['pre_order_checklist_total_count'] = count($items);
        }
        unset($row);
    }

    /**
     * Persist today's average Days (since DOA) snapshot for the history graph.
     */
    private function persistDaysSnapshot(float $days): void
    {
        $this->persistBadgeSnapshot('days', $days);
    }

    /** channel + JSON key where a badge metric's daily snapshot is stored. */
    private function badgeHistoryStore(string $metric): array
    {
        if ($metric === 'days') {
            return [self::DAYS_HISTORY_CHANNEL, 'avg_days'];
        }

        return ['to_order_badge_'.$metric, 'value'];
    }

    /**
     * Persist today's snapshot of one summary badge (Pacific day) for its history graph.
     */
    private function persistBadgeSnapshot(string $metric, float $value): void
    {
        if (! in_array($metric, self::BADGE_HISTORY_METRICS, true)) {
            return;
        }
        try {
            if (! Schema::hasTable('channel_master_daily_data')) {
                return;
            }

            [$channel, $key] = $this->badgeHistoryStore($metric);
            $today = Carbon::now(self::DAYS_HISTORY_TZ)->toDateString();
            $existing = ChannelMasterSummary::query()
                ->where('channel', $channel)
                ->whereDate('snapshot_date', $today)
                ->first();
            $sd = is_array($existing?->summary_data) ? $existing->summary_data : [];
            $sd[$key] = round($value, 1);
            $sd['captured_at'] = Carbon::now(self::DAYS_HISTORY_TZ)->toDateTimeString();

            ChannelMasterSummary::updateOrCreate(
                ['channel' => $channel, 'snapshot_date' => $today],
                [
                    'summary_data' => $sd,
                    'notes' => 'Order page badge snapshot: '.$metric.' (Pacific)',
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('persistBadgeSnapshot failed: '.$e->getMessage());
        }
    }

    /**
     * Previous-day value per badge (latest snapshot before today) — drives the history dot colour.
     * GET /to-order-analysis/badge-trends
     */
    public function getBadgeTrends()
    {
        $prev = [];
        try {
            if (Schema::hasTable('channel_master_daily_data')) {
                $today = Carbon::now(self::DAYS_HISTORY_TZ)->toDateString();
                foreach (self::BADGE_HISTORY_METRICS as $metric) {
                    [$channel, $key] = $this->badgeHistoryStore($metric);
                    $row = ChannelMasterSummary::query()
                        ->where('channel', $channel)
                        ->whereDate('snapshot_date', '<', $today)
                        ->orderBy('snapshot_date', 'desc')
                        ->first(['snapshot_date', 'summary_data']);
                    $sd = is_array($row?->summary_data) ? $row->summary_data : [];
                    $prev[$metric] = isset($sd[$key]) && is_numeric($sd[$key]) ? (float) $sd[$key] : null;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('getBadgeTrends failed: '.$e->getMessage());
        }

        return response()->json(['success' => true, 'prev' => $prev]);
    }

    /**
     * History graph for Days badge — same response shape as Forecast Available % history.
     * GET /to-order-analysis/days-history?days=30&badge_value=43
     */
    public function getDaysHistory(Request $request)
    {
        $days = (int) $request->input('days', 30);
        $metric = (string) $request->input('metric', 'days');
        if (! in_array($metric, self::BADGE_HISTORY_METRICS, true)) {
            return response()->json(['success' => false, 'message' => 'Unknown metric'], 422);
        }
        [$historyChannel, $historyKey] = $this->badgeHistoryStore($metric);
        $badgeValue = $request->input('badge_value');
        $live = ($badgeValue !== null && $badgeValue !== '' && is_numeric($badgeValue))
            ? round((float) $badgeValue, 1)
            : 0.0;

        // Lightweight persist-only ping from the badges (no chart payload needed).
        // `metrics[name]=value` persists several badges in one request.
        if ($request->boolean('persist_only')) {
            $batch = $request->input('metrics');
            if (is_array($batch)) {
                foreach ($batch as $name => $val) {
                    if (is_numeric($val)) {
                        $this->persistBadgeSnapshot((string) $name, (float) $val);
                    }
                }
            } else {
                $this->persistBadgeSnapshot($metric, $live);
            }

            return response()->json(['success' => true]);
        }

        $chartData = [];
        if (Schema::hasTable('channel_master_daily_data')) {
            $query = ChannelMasterSummary::query()
                ->where('channel', $historyChannel)
                ->orderBy('snapshot_date', 'asc');

            if ($days > 0) {
                $start = Carbon::now(self::DAYS_HISTORY_TZ)->subDays(max($days - 1, 0))->toDateString();
                $query->whereDate('snapshot_date', '>=', $start);
            }

            $rows = $query->get(['snapshot_date', 'summary_data']);
            foreach ($rows as $row) {
                $dateKey = Carbon::parse($row->snapshot_date)->timezone(self::DAYS_HISTORY_TZ)->toDateString();
                $sd = is_array($row->summary_data) ? $row->summary_data : [];
                $chartData[] = [
                    'date' => Carbon::parse($dateKey, self::DAYS_HISTORY_TZ)->format('M d'),
                    'date_key' => $dateKey,
                    'value' => round((float) ($sd[$historyKey] ?? 0), 1),
                ];
            }
        }

        $todayKey = Carbon::now(self::DAYS_HISTORY_TZ)->toDateString();
        $todayLabel = Carbon::now(self::DAYS_HISTORY_TZ)->format('M d');
        $replaced = false;
        foreach ($chartData as &$point) {
            if (($point['date_key'] ?? '') === $todayKey) {
                $point['value'] = $live;
                $replaced = true;
            }
        }
        unset($point);

        if (! $replaced) {
            $chartData[] = [
                'date' => $todayLabel,
                'date_key' => $todayKey,
                'value' => $live,
            ];
        }

        $this->persistBadgeSnapshot($metric, $live);

        return response()->json([
            'success' => true,
            'data' => array_map(static function (array $p) {
                return [
                    'date' => $p['date'],
                    'value' => $p['value'],
                ];
            }, $chartData),
        ]);
    }

}
