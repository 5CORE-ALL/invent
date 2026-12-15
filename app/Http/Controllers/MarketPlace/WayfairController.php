<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\ApiController;
use App\Http\Controllers\Controller;
use App\Models\ChannelMaster;
use App\Models\MarketplacePercentage;
use App\Models\ShopifySku;
use App\Models\JungleScoutProductData;
use App\Models\ProductMaster;
use App\Models\WayfairDataView;
use App\Models\WayfairDailyData;
use App\Models\WayfairPricingPrice;
use App\Models\WayfairListingStatus;
use App\Models\AmazonChannelSummary;
use App\Models\AmazonDataView;
use App\Services\ChannelPromoPricingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class WayfairController extends Controller
{
    protected $apiController;

    public function __construct(ApiController $apiController)
    {
        $this->apiController = $apiController;
    }

    public function wayfairView(Request $request)
    {
        $mode = $request->query('mode');
        $demo = $request->query('demo');

        // Get percentage from cache or database
        // $percentage = Cache::remember('wayfair_marketplace_percentage', now()->addDays(30), function () {
        //     $marketplaceData = MarketplacePercentage::where('marketplace', 'Wayfair')->first();
        //     return $marketplaceData ? $marketplaceData->percentage : 100; // Default to 100 if not set
        // });

        // The % shown here is the Marketplace % page value (what every Wayfair profit calculation uses),
        // not the separate Channel Master copy.
        $mpRow = MarketplacePercentage::where('marketplace', 'Wayfair')->first();
        $percentage = ($mpRow && $mpRow->percentage !== null) ? round((float) $mpRow->percentage, 2) : 100;

        return view('market-places.Wayfair', [
            'mode' => $mode,
            'demo' => $demo,
            'wayfairPercentage' => $percentage

        ]);
    }

    public function getAllData()
    {
        $amazonDatas = $this->apiController->fetchExternalData2();
        return response()->json($amazonDatas);
    }

    public function getViewWayfairData(Request $request)
    {
        $response = $this->apiController->fetchDataFromWayfairMasterGoogleSheet();

        if ($response->getStatusCode() === 200) {
            $data = $response->getData();

            // Get JungleScout data with proper price handling
            $jungleScoutData = JungleScoutProductData::all()
                ->groupBy('parent')
                ->map(function ($group) {
                    // Get all valid numeric prices > 0
                    $validPrices = $group->filter(function ($item) {
                        $price = $item->data['price'] ?? null;
                        return is_numeric($price) && $price > 0;
                    })->pluck('data.price');

                    return [
                        'scout_parent' => $group->first()->parent,
                        'min_price' => $validPrices->isNotEmpty() ? $validPrices->min() : null,
                        'product_count' => $group->count(),
                        'all_data' => $group->map(function ($item) {
                            // Ensure price is properly formatted
                            $data = $item->data;
                            if (isset($data['price'])) {
                                $data['price'] = is_numeric($data['price']) ? (float) $data['price'] : null;
                            }
                            return $data;
                        })->toArray()
                    ];
                });

            $skus = collect($data->data)
                ->filter(function ($item) {
                    $childSku = $item->{'(Child) sku'} ?? '';
                    return !empty($childSku) && stripos($childSku, 'PARENT') === false;
                })
                ->pluck('(Child) sku')
                ->unique()
                ->toArray();

            $shopifyData = ShopifySku::mapByProductSkus($skus);

            // Fetch NR values before processing data
            $nrValues = WayfairDataView::pluck('value', 'sku');

            $filteredData = array_filter($data->data, function ($item) {
                $parent = $item->Parent ?? '';
                $childSku = $item->{'(Child) sku'} ?? '';
                return !(empty(trim($parent)) && empty(trim($childSku)));
            });

            $processedData = array_map(function ($item) use ($shopifyData, $jungleScoutData, $nrValues) {
                $childSku = $item->{'(Child) sku'} ?? '';
                $parentAsin = $item->Parent ?? '';

                // Add JungleScout data if parent ASIN matches
                if (!empty($parentAsin) && $jungleScoutData->has($parentAsin)) {
                    $scoutData = $jungleScoutData[$parentAsin];
                    $item->scout_data = [
                        'scout_parent' => $scoutData['scout_parent'],
                        'min_price' => $scoutData['min_price'],
                        'product_count' => $scoutData['product_count'],
                        'all_data' => $scoutData['all_data']
                    ];
                }

                if (!empty($childSku) && stripos($childSku, 'PARENT') === false) {
                    if ($shopifyData->has($childSku)) {
                        $item->INV = $shopifyData[$childSku]->inv;
                        $item->L30 = $shopifyData[$childSku]->quantity;
                    } else {
                        $item->INV = 0;
                        $item->L30 = 0;
                    }

                    // NR value
                    $item->NR = false;
                    $item->Listed = false;
                    $item->Live = false;

                    if ($childSku && isset($nrValues[$childSku])) {
                        $val = $nrValues[$childSku];
                        if (is_array($val)) {
                            $item->NR = $val['NRP'] ?? $val['NR'] ?? '';
                            $item->Listed = !empty($val['Listed']) ? (int)$val['Listed'] : false;
                            $item->Live = !empty($val['Live']) ? (int)$val['Live'] : false;
                        } else {
                            $decoded = json_decode($val, true);
                            if (! is_array($decoded)) {
                                $decoded = [];
                            }
                            $item->NR = $decoded['NRP'] ?? $decoded['NR'] ?? '';
                            $item->Listed = ! empty($decoded['Listed']) ? (int) $decoded['Listed'] : false;
                            $item->Live = ! empty($decoded['Live']) ? (int) $decoded['Live'] : false;
                        }
                    }
                }

                return $item;
            }, $filteredData);

            $processedData = array_values($processedData);

            return response()->json([
                'message' => 'Data fetched successfully',
                'data' => $processedData,
                'status' => 200,
                'debug' => [
                    'jungle_scout_parents' => $jungleScoutData->keys()->take(5),
                    'matched_parents' => collect($processedData)
                        ->filter(fn($item) => isset($item->scout_data))
                        ->pluck('Parent')
                        ->unique()
                        ->values()
                ]
            ]);
        } else {
            return response()->json([
                'message' => 'Failed to fetch data from Google Sheet',
                'status' => $response->getStatusCode()
            ], $response->getStatusCode());
        }
    }


    public function updateAllWayfairSkus(Request $request)
    {
        try {
            $percent = $request->input('percent');

            if (!is_numeric($percent) || $percent < 0 || $percent > 100) {
                return response()->json([
                    'status' => 400,
                    'message' => 'Invalid percentage value. Must be between 0 and 100.'
                ], 400);
            }

            // Update database
            MarketplacePercentage::updateOrCreate(
                ['marketplace' => 'Wayfair'],
                ['percentage' => $percent]
            );

            // Store in cache
            Cache::put('wayfair_marketplace_percentage', $percent, now()->addDays(30));

            return response()->json([
                'status' => 200,
                'message' => 'Percentage updated successfully',
                'data' => [
                    'marketplace' => 'Wayfair',
                    'percentage' => $percent
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 500,
                'message' => 'Error updating percentage',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Persist Wayfair NRP into wayfair_data_view.value JSON (same merge pattern as eBay update-ebay-nr-data:
     * decode existing JSON, merge field(s), save).
     * REQ|NR → only key "NRP" (no duplicate "NR"). Other values (e.g. NRA) → key "NR" only.
     * Accepts eBay-style JSON `{ sku, field: "NRP", value }`, or form fields `nr` / `nrp`.
     */
    public function saveNrToDatabase(Request $request)
    {
        $skuRaw = trim((string) $request->input('sku'));
        $field = $request->input('field');
        $nr = null;
        if ($field !== null && strtoupper(trim((string) $field)) === 'NRP' && $request->has('value')) {
            $nr = $request->input('value');
        }
        if ($nr === null || $nr === '') {
            $nr = $request->input('nrp', $request->input('nr'));
        }

        if ($skuRaw === '' || $nr === null || $nr === '') {
            return response()->json(['success' => false, 'error' => 'SKU and nr, nrp, or field NRP + value are required.'], 400);
        }

        $normalized = strtoupper(str_replace("\u{00a0}", ' ', $skuRaw));

        $dataView = WayfairDataView::query()
            ->whereRaw('UPPER(TRIM(sku)) = ?', [$normalized])
            ->first();

        if (! $dataView) {
            $dataView = new WayfairDataView;
            $dataView->sku = $skuRaw;
        }

        $value = is_array($dataView->value)
            ? $dataView->value
            : (json_decode($dataView->value ?? '{}', true) ?: []);
        if (is_string($nr)) {
            $u = strtoupper(trim($nr));
            if (in_array($u, ['REQ', 'NR'], true)) {
                $value['NRP'] = $u;
                unset($value['NR']);
            } else {
                $value['NR'] = $nr;
                unset($value['NRP']);
            }
        } else {
            $value['NR'] = $nr;
            unset($value['NRP']);
        }
        $dataView->value = $value;
        $dataView->save();

        return response()->json([
            'success' => true,
            'status' => 200,
            'message' => 'Field updated successfully',
            'updated_json' => $value,
            'data' => $dataView,
        ]);
    }


    public function updateListedLive(Request $request)
    {
        $request->validate([
            'sku'   => 'required|string',
            'field' => 'required|in:Listed,Live',
            'value' => 'required|boolean' // validate as boolean
        ]);

        // Find or create the product without overwriting existing value
        $product = WayfairDataView::firstOrCreate(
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

        $channel = ChannelMaster::where('channel', 'Wayfair')->first();

        if (!$channel) {
            return response()->json(['success' => false, 'message' => 'Channel not found'], 404);
        }

        $channel->red_margin = $count;
        $channel->save();

        return response()->json(['success' => true]);
    }

    public function importWayfairAnalytics(Request $request)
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
                WayfairDataView::updateOrCreate(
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

    public function exportWayfairAnalytics()
    {
        $wayfairData = WayfairDataView::all();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Header Row
        $headers = ['SKU', 'Listed', 'Live'];
        $sheet->fromArray($headers, NULL, 'A1');

        // Data Rows
        $rowIndex = 2;
        foreach ($wayfairData as $data) {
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
        $fileName = 'Wayfair_Analytics_Export_' . date('Y-m-d') . '.xlsx';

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
        $fileName = 'Wayfair_Analytics_Sample.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    public function wayfairPricingView()
    {
        return view('market-places.wayfair_pricing_view');
    }

    public function downloadWayfairPricingPriceSample()
    {
        $fileName = 'wayfair_pricing_sample.csv';
        // Maps to wayfair_pricing_prices: sku ← Supplier Part Number (or column "sku"), price, wayfair_stock
        $rows = [
            ['Supplier Part Number', 'price', 'wayfair stock'],
            ['WF-DEMO-001', '24.99', '180'],
            ['WF-DEMO-002', '19.50', '0'],
            ['BREQ-EXAMPLE-03', '42.00', '25'],
            ['MY-PART-KEY-04', '12.25', '1000'],
        ];

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment;filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        $handle = fopen('php://output', 'w');
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        fclose($handle);
        exit;
    }

    /**
     * Excel/CSV exports often embed NBSP (U+00A0) or raw 0xA0 bytes; invalid as lone bytes in utf8mb4.
     * Map NBSP variants to ASCII space; drop invalid UTF-8 (aligned with getWayfairPricingData $normalizeSku).
     */
    private function normalizeWayfairPricingSku(string $raw): string
    {
        $s = (string) $raw;
        $s = str_replace(["\xC2\xA0", "\xE2\x80\xAF", "\xA0"], ' ', $s);
        $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $s);
        $s = trim($clean !== false ? $clean : $s);

        return preg_replace('/\s+/u', ' ', $s);
    }

    public function uploadWayfairPricingPriceSheet(Request $request)
    {
        $request->validate([
            'price_file' => 'required|file',
        ]);

        try {
            $file = $request->file('price_file');
            $path = $file->getPathName();
            $extension = strtolower($file->getClientOriginalExtension());

            if (in_array($extension, ['xlsx', 'xls'], true) || $this->isExcelFileForWayfairPricing($path)) {
                $spreadsheet = IOFactory::load($path);
                $allRows = ($spreadsheet->getSheetByName('Pricing') ?? $spreadsheet->getActiveSheet())->toArray();
                $spreadsheet->disconnectWorksheets();
            } else {
                $handle = fopen($path, 'r');
                if (!$handle) {
                    return response()->json(['success' => false, 'message' => 'Cannot open uploaded file.'], 422, [], JSON_INVALID_UTF8_SUBSTITUTE);
                }

                $bom = fread($handle, 3);
                if ($bom !== "\xEF\xBB\xBF") {
                    rewind($handle);
                }

                $firstLine = fgets($handle);
                rewind($handle);
                if ($bom === "\xEF\xBB\xBF") {
                    fread($handle, 3);
                }

                $delimiter = (substr_count($firstLine, "\t") > substr_count($firstLine, ',')) ? "\t" : ',';

                $allRows = [];
                while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                    $allRows[] = $row;
                }
                fclose($handle);
            }

            $allRows = $this->dropWayfairPricingHeaderRows($allRows);
            $indexes = $this->resolveWayfairPricingColumnIndexes(array_shift($allRows) ?? []);
            if ($indexes['sku'] === false || $indexes['price'] === false) {
                return response()->json([
                    'success' => false,
                    'message' => 'Expected Supplier Part Number (or SKU) and Current Base Cost (or price). New Base Cost is a proposed change.',
                ], 422);
            }

            $updated = 0;
            $trackSource = \Illuminate\Support\Facades\Schema::hasColumns('wayfair_pricing_prices', ['price_po_number', 'price_po_date', 'price_synced_at']);
            $trackStock = \Illuminate\Support\Facades\Schema::hasColumns('wayfair_pricing_prices', ['wayfair_stock_source', 'wayfair_stock_synced_at']);
            foreach ($allRows as $row) {
                $sku = $this->normalizeWayfairPricingSku(trim((string) ($row[$indexes['sku']] ?? '')));
                $raw = trim((string) ($row[$indexes['price']] ?? ''));
                if ($sku === '' || !preg_match('/^\$?\s*(?:\d+|\d{1,3}(?:,\d{3})+)(?:\.\d+)?$/', $raw)) {
                    continue;
                }
                $price = round((float) str_replace(['$', ','], '', $raw), 2);
                if ($price <= 0) {
                    continue;
                }
                $attrs = ['price' => $price];
                $stock = $indexes['stock'] !== false ? trim((string) ($row[$indexes['stock']] ?? '')) : '';
                if (is_numeric($stock)) {
                    $attrs['wayfair_stock'] = max(0, (int) $stock);
                    if ($trackStock) {
                        // A quantity read from a Wayfair sheet is what Wayfair holds, unlike our own push target.
                        $attrs['wayfair_stock_source'] = WayfairPricingPrice::STOCK_SOURCE_SHEET;
                        $attrs['wayfair_stock_synced_at'] = now();
                    }
                }
                if ($trackSource) {
                    $attrs += ['price_po_number' => 'BASE_COST_SHEET', 'price_po_date' => null, 'price_synced_at' => now()];
                }
                WayfairPricingPrice::upsertBySku($sku, $attrs);
                $updated++;
            }
            if (!$updated) {
                return response()->json(['success' => false, 'message' => 'No valid current base costs found. No prices changed.'], 422);
            }

            return response()->json([
                'success' => true,
                'message' => "Price sheet uploaded successfully. {$updated} SKU rows updated.",
                'updated' => $updated,
            ], 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (\Throwable $e) {
            Log::error('Wayfair pricing upload failed: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Price upload failed: ' . $e->getMessage(),
            ], 500, [], JSON_INVALID_UTF8_SUBSTITUTE);
        }
    }

    public function getWayfairPricingData(Request $request)
    {
        try {
            // 1. ProductMaster — same pattern as eBay tabulator view:
            //    order by parent then sku at DB level, filter PARENT rows in PHP.
            $productMasters = ProductMaster::orderBy('parent', 'asc')
                ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
                ->orderBy('sku', 'asc')
                ->get()
                ->filter(fn ($item) => stripos($item->sku, 'PARENT') === false)
                ->values();

            // 2. SKU list (original casing from ProductMaster, same as eBay).
            $skus = $productMasters->pluck('sku')->filter()->unique()->values()->all();

            if (empty($skus)) {
                return response()->json([], 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
            }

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

            // PRMT%/CPN%/DSC%/Appr/Push Prc — wayfair_promo_pricing (site-specific)
            $promoMap = app(ChannelPromoPricingService::class)->mapForSkus('wayfair', $skus);

            // 3. Normalizer — NBSP → space, trim, uppercase (matches ShopifySku keying).
            $normalizeSku = static fn ($value) => strtoupper(str_replace("\u{00a0}", ' ', trim((string) $value)));

            // Index ProductMasters by normalized SKU for O(1) lookup.
            $productMastersBySku = $productMasters->keyBy(fn ($row) => $normalizeSku($row->sku));

            // 4. Sales data (L30).
            $salesBySku = WayfairDailyData::query()
                ->selectRaw(
                    'sku, SUM(COALESCE(quantity, 0)) as al30, '
                    . 'SUM(COALESCE(unit_price, 0) * COALESCE(quantity, 0)) as sales'
                )
                ->where('period', 'l30')
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->groupBy('sku')
                ->get()
                ->keyBy(fn ($row) => $normalizeSku($row->sku));

            // W L7 = units on POs dated in the last 7 Pacific days (wayfair_daily_data) — feeds "W L7 Sold" and "PW L30".
            $wL7Map = [];
            try {
                [$l7Start, $l7End] = \App\Support\Marketplace\SoldWindows::bounds(7, 0);
                $wL7Map = \App\Support\Marketplace\SoldWindows::sumBySku(
                    DB::table('wayfair_daily_data')
                        ->whereNotNull('sku')
                        ->where('sku', '!=', '')
                        ->whereBetween('po_date', [$l7Start->toDateString(), $l7End->toDateString()]),
                    'sku',
                    'quantity'
                );
            } catch (\Throwable $e) {
                Log::warning('Wayfair W L7 lookup failed: ' . $e->getMessage());
            }

            // 5. Uploaded Wayfair prices / stock.
            $uploadedPriceBySku = WayfairPricingPrice::all()
                ->keyBy(fn ($row) => $normalizeSku($row->sku));

            // Normalized SKU list derived from product masters (same as eBay using $skus).
            $normalizedSkus = collect($skus)->map($normalizeSku)->unique()->values();

            // 6. NRP / meta from wayfair_data_views.
            $viewMetaBySku = WayfairDataView::query()
                ->whereIn(DB::raw('UPPER(TRIM(sku))'), $normalizedSkus)
                ->get()
                ->keyBy(fn ($row) => $normalizeSku($row->sku));

            // 7. Shopify INV / OV L30 from the Product Master SKU (normalize + compact).
            $shopifyByProductSku = ShopifySku::mapByProductSkus($productMasters->pluck('sku')->filter()->unique()->values()->all());

            // 8. Wayfair listing status (buyer/seller links).
            $listingStatusBySku = WayfairListingStatus::query()
                ->whereIn(DB::raw('UPPER(TRIM(sku))'), $normalizedSkus)
                ->get()
                ->keyBy(fn ($row) => $normalizeSku($row->sku));

            $marketplaceData = MarketplacePercentage::where('marketplace', 'Wayfair')->first();
            $percentage = $marketplaceData ? (float) ($marketplaceData->percentage ?? 100) : 100;
            $margin = $percentage / 100;

            // 9. Build rows — iterate ProductMaster collection in DB order (same as eBay).
            $rows = [];
            foreach ($productMasters as $productMaster) {
                $normalizedSku = $normalizeSku($productMaster->sku);

                $sale        = $salesBySku->get($normalizedSku);
                $metaRecord  = $viewMetaBySku->get($normalizedSku);
                $metaRaw     = $metaRecord ? ($metaRecord->value ?? []) : [];
                $meta        = is_array($metaRaw) ? $metaRaw : (is_string($metaRaw) ? (json_decode($metaRaw, true) ?: []) : []);
                if (! is_array($meta)) {
                    $meta = [];
                }

                $values = is_array($productMaster->Values)
                    ? $productMaster->Values
                    : (is_string($productMaster->Values) ? json_decode($productMaster->Values, true) : []);
                $values = is_array($values) ? $values : [];

                $lp = isset($values['lp']) ? (float) $values['lp'] : (isset($productMaster->lp) ? (float) $productMaster->lp : 0);
                // Ship from Shipping Master (base + handling + o-size + PR). The Std prc vs dil rule subtracts it from S PRC after the discount.
                $ship = \App\Support\ProductMasterShip::forPricing($values, $productMaster);

                $al30  = (float) ($sale->al30 ?? 0);
                $sales = (float) ($sale->sales ?? 0);

                $sprice       = isset($meta['SPRICE']) ? (float) $meta['SPRICE'] : 0;
                $priceRow     = $uploadedPriceBySku->get($normalizedSku);
                $uploadedPrice = $priceRow ? (float) $priceRow->price : 0;
                $wfStock      = $priceRow ? (int) ($priceRow->wayfair_stock ?? 0) : 0;

                $shopifyRow = $shopifyByProductSku[$productMaster->sku] ?? null;
                $inv        = $shopifyRow ? (int) ($shopifyRow->inv ?? 0) : 0;
                $ovL30      = $shopifyRow ? (int) ($shopifyRow->quantity ?? 0) : 0;
                $imageSrc   = $shopifyRow ? ($shopifyRow->image_src ?? null) : null;

                $price  = $uploadedPrice;
                $profit = ($price * $margin) - $lp;
                $gpft   = $price > 0 ? ($profit / $price) * 100 : 0;
                $groi   = $lp > 0 ? ($profit / $lp) * 100 : 0;

                // NRP from wayfair_data_view JSON ({"NRP":"NR"} → excluded from Missing L).
                $nrOut = $this->wayfairNrpStatusFromMeta($meta);

                // Missing L: no uploaded Wayfair price (product master always exists here).
                $isMissing = $price <= 0 && strtoupper($nrOut) !== 'NR';

                $mapValue = '';
                if (! $isMissing && $inv > 0 && $price > 0) {
                    $diff     = abs($inv - $wfStock);
                    $mapValue = $diff <= 3 ? 'Map' : "N Map|{$diff}";
                }

                $sgpft = $sprice > 0 ? (int) round((($sprice * $margin - $lp) / $sprice) * 100) : 0;
                $sroi  = $lp > 0 ? (int) round((($sprice * $margin - $lp) / $lp) * 100) : 0;

                $listingRecord  = $listingStatusBySku->get($normalizedSku);
                $listingPayload = ($listingRecord && is_array($listingRecord->value)) ? $listingRecord->value : [];
                $buyerLink      = isset($listingPayload['buyer_link']) ? trim((string) $listingPayload['buyer_link']) : '';
                $sellerLink     = isset($listingPayload['seller_link']) ? trim((string) $listingPayload['seller_link']) : '';
                $buyerLink      = $buyerLink !== '' ? $buyerLink : null;
                $sellerLink     = $sellerLink !== '' ? $sellerLink : null;

                $row = [
                    'sku'         => trim((string) $productMaster->sku),
                    'parent'      => trim((string) ($productMaster->parent ?? '')) ?: null,
                    'is_parent'   => false,
                    'image'       => $imageSrc,
                    'price'       => round($price, 2),
                    'price_source' => match ($priceRow?->price_po_number) {
                        \App\Services\Wayfair\WayfairBaseCostPullService::SOURCE_MARK => 'Partner Home export',
                        'BASE_COST_SHEET' => 'Base cost sheet',
                        null, '' => 'Stored price (unverified)',
                        default => 'Purchase order (may include discounts)',
                    },
                    'price_synced_at' => $priceRow?->price_synced_at,
                    'STANDARD_PRICE' => $amazonStandardPrices[strtoupper(trim((string) $productMaster->sku))] ?? null,
                    'lmp'         => null,
                    'lmp_link'    => null,
                    'lmp_entries' => [],
                    'missing'     => $isMissing ? 'M' : '',
                    'map'         => $mapValue,
                    'buyer_link'  => $buyerLink,
                    'seller_link' => $sellerLink,
                    'gpft'        => (int) round($gpft),
                    'groi'        => (int) round($groi),
                    'profit'      => round($profit, 2),
                    'sales'       => round($sales, 2),
                    'al30'        => (int) round($al30),
                    'W L7'        => \App\Support\Marketplace\SoldWindows::lookup($wL7Map, $productMaster->sku),
                    'lp'          => round($lp, 2),
                    'LP_productmaster' => round($lp, 2),
                    'ship'        => round($ship, 2),
                    'Ship_productmaster' => round($ship, 2),
                    'sprice'      => round($sprice, 2),
                    'sprice_manual' => $sprice > 0 && ! empty($meta['SPRICE_MANUAL']),
                    'sgpft'       => $sgpft,
                    'sroi'        => $sroi,
                    '_margin'     => round($margin, 4),
                    'inv'         => $inv,
                    'ov_l30'      => $ovL30,
                    'ae_stock'    => $wfStock,
                    // pushed = our own inventory push target (Wayfair has not confirmed it); sheet/wayfair = read from Wayfair.
                    'ae_stock_source' => $priceRow?->wayfair_stock_source,
                    'ae_stock_confirmed' => WayfairPricingPrice::stockSourceIsConfirmed($priceRow?->wayfair_stock_source),
                    'ae_stock_synced_at' => $priceRow?->wayfair_stock_synced_at,
                    'dil_percent' => $inv > 0 ? round(($ovL30 / $inv) * 100, 2) : 0,
                    'nr'          => $nrOut,
                    'cvr'         => $ovL30 > 0 ? round(($al30 / $ovL30) * 100, 2) : 0,
                ];
                $rows[] = app(ChannelPromoPricingService::class)->applyToRow(
                    $row,
                    $promoMap,
                    trim((string) $productMaster->sku)
                );
            }

            $rows = $this->insertWayfairParentRows($rows);
            $this->saveWayfairPricingSnapshot($rows);

            return response()->json($rows, 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (\Exception $e) {
            Log::error('Error fetching Wayfair pricing data: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'error' => 'Failed to fetch pricing data: ' . $e->getMessage(),
            ], 500, [], JSON_INVALID_UTF8_SUBSTITUTE);
        }
    }

    /**
     * Map / Miss / NMap for wayfair-pricing badges and all-marketplace-master Wayfair row.
     * Matches wayfair_pricing_view updateSummary() + Missing L / Map columns (Macys-style):
     *
     * Missing L: not NR + INV > 0 + no uploaded Wayfair price.
     * Map / NMap: not missing + INV > 0 + price > 0 + |INV − Wayfair stock| ≤ 3 (map) or > 3 (NMap).
     */
    public static function countWayfairPricingBadgeTotals(iterable $rows): array
    {
        $map = 0;
        $mapUnconfirmed = 0;
        $miss = 0;
        $nmap = 0;

        foreach ($rows as $row) {
            if (is_object($row)) {
                $row = (array) $row;
            }
            if (! is_array($row) || ! empty($row['is_parent'])) {
                continue;
            }

            $nr = strtoupper(trim((string) ($row['nr'] ?? '')));
            $inv = (int) ($row['inv'] ?? 0);
            $price = (float) ($row['price'] ?? 0);
            $wfStock = (int) ($row['ae_stock'] ?? 0);

            $isMissing = $nr !== 'NR' && $price <= 0;

            if ($isMissing && $inv > 0) {
                $miss++;
                continue;
            }

            if ($inv > 0 && $price > 0) {
                $diff = abs($inv - $wfStock);
                if ($diff <= 3) {
                    $map++;
                    if (empty($row['ae_stock_confirmed'])) {
                        $mapUnconfirmed++;
                    }
                } else {
                    $nmap++;
                }
            }
        }

        return [
            'map' => $map,
            // Subset of `map` whose Wayfair stock is our own push target, not a value Wayfair confirmed.
            'map_unconfirmed' => $mapUnconfirmed,
            'miss' => $miss,
            'nmap' => $nmap,
            'total_views' => 0,
        ];
    }

    public function saveWayfairSpriceUpdates(Request $request)
    {
        try {
            $updates = $request->input('updates', []);
            if (empty($updates) && $request->has('sku')) {
                $updates = [['sku' => $request->input('sku'), 'sprice' => $request->input('sprice')]];
            }

            $marketplaceData = MarketplacePercentage::where('marketplace', 'Wayfair')->first();
            $percentage = $marketplaceData ? (float) ($marketplaceData->percentage ?? 100) : 100;
            $margin = $percentage / 100;

            $updatedCount = 0;
            foreach ($updates as $update) {
                $sku = $update['sku'] ?? null;
                $sprice = $update['sprice'] ?? null;
                if (!$sku || $sprice === null) {
                    continue;
                }

                $sprice = (float) $sprice;

                $productMaster = ProductMaster::where('sku', $sku)->first();
                $lp = 0;
                if ($productMaster) {
                    $values = is_array($productMaster->Values)
                        ? $productMaster->Values
                        : (is_string($productMaster->Values) ? json_decode($productMaster->Values, true) : []);
                    $lp = isset($values['lp']) ? (float) $values['lp'] : 0;
                }

                $sgpft = $sprice > 0 ? (int) round((($sprice * $margin - $lp) / $sprice) * 100) : 0;
                $sroi = $lp > 0 ? (int) round((($sprice * $margin - $lp) / $lp) * 100) : 0;

                $view = WayfairDataView::firstOrNew(['sku' => $sku]);
                $stored = is_array($view->value) ? $view->value
                    : (json_decode($view->value, true) ?: []);

                // Set by hand in the Price Increase modal ('manual'): the page shows it exactly as saved.
                // Any other save (the page's own S PRC cell / bulk tools) that changes the price drops the flag.
                $prevSprice = isset($stored['SPRICE']) ? (float) $stored['SPRICE'] : 0.0;
                if ($sprice > 0 && $request->boolean('manual')) {
                    $stored['SPRICE_MANUAL'] = true;
                } elseif ($sprice <= 0 || abs($prevSprice - $sprice) > 0.004) {
                    unset($stored['SPRICE_MANUAL']);
                }

                $stored['SPRICE'] = $sprice;
                $stored['SGPFT'] = $sgpft;
                $stored['SROI'] = $sroi;

                $view->value = $stored;
                $view->save();
                $updatedCount++;
            }

            return response()->json(['success' => true, 'updated' => $updatedCount]);
        } catch (\Exception $e) {
            Log::error('Wayfair SPRICE save failed: ' . $e->getMessage());

            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /** Save Buyer (B) / Seller (S) links for a SKU into wayfair_listing_statuses.value JSON. */
    public function saveWayfairLinks(Request $request)
    {
        $validated = $request->validate([
            'sku'         => 'required|string',
            'buyer_link'  => 'nullable|string|max:1000',
            'seller_link' => 'nullable|string|max:1000',
        ]);

        $sku = trim($validated['sku']);

        $buyerLink  = isset($validated['buyer_link']) ? trim((string) $validated['buyer_link']) : '';
        $sellerLink = isset($validated['seller_link']) ? trim((string) $validated['seller_link']) : '';

        foreach (['buyer_link' => $buyerLink, 'seller_link' => $sellerLink] as $label => $link) {
            if ($link !== '' && !filter_var($link, FILTER_VALIDATE_URL)) {
                return response()->json([
                    'success' => false,
                    'message' => ucfirst(str_replace('_', ' ', $label)) . ' must be a valid URL.',
                ], 422);
            }
        }

        $status   = WayfairListingStatus::firstOrNew(['sku' => $sku]);
        $existing = is_array($status->value) ? $status->value : (json_decode($status->value, true) ?? []);
        $existing['buyer_link']  = $buyerLink;
        $existing['seller_link'] = $sellerLink;
        $status->value = $existing;
        $status->save();

        return response()->json([
            'success'     => true,
            'message'     => 'Links saved.',
            'buyer_link'  => $buyerLink !== '' ? $buyerLink : null,
            'seller_link' => $sellerLink !== '' ? $sellerLink : null,
        ]);
    }

    /**
     * Metrics stored in amazon_channel_summary_data (channel = wayfair) that feed the badge
     * rolling-history dots / graph. Keys in CLIENT_BADGE_METRICS are computed in the browser
     * (they depend on LMP / S PRC state) and saved via wayfairBadgeSnapshot().
     */
    private const WAYFAIR_BADGE_METRICS = [
        'total_pft', 'total_sales', 'avg_gpft', 'avg_roi',
        'total_al30', 'avg_dil', 'missing_count', 'map_count', 'nmap_count',
        'total_sku', 'zero_sold', 'more_sold',
        'total_views', 'cvr_percent',
        'blue_triangle_count', 'prc_gt_lmp_count', 'price_lt80_lmp_count',
    ];

    private const WAYFAIR_CLIENT_BADGE_METRICS = [
        'blue_triangle_count', 'prc_gt_lmp_count', 'price_lt80_lmp_count',
    ];

    private static function wayfairSummaryArray($row): array
    {
        if (! $row) {
            return [];
        }

        return is_array($row->summary_data)
            ? $row->summary_data
            : (json_decode($row->summary_data ?? '{}', true) ?: []);
    }

    public function wayfairBadgeChartData(Request $request)
    {
        try {
            $metric = (string) $request->input('metric', 'avg_gpft');
            $days = max(0, (int) $request->input('days', 30));

            if (!in_array($metric, self::WAYFAIR_BADGE_METRICS, true)) {
                return response()->json(['success' => false, 'message' => 'Invalid metric'], 400);
            }

            $query = AmazonChannelSummary::where('channel', 'wayfair')
                ->orderBy('snapshot_date', 'asc');
            if ($days > 0) {
                // Inclusive window: 30 days = today + 29 prior days.
                $query->where('snapshot_date', '>=', now('America/Los_Angeles')->subDays($days - 1)->toDateString());
            }
            $rows = $query->get(['snapshot_date', 'summary_data']);

            $data = [];
            foreach ($rows as $row) {
                $sd = self::wayfairSummaryArray($row);
                // Days saved before a metric existed have no key: skip them instead of drawing a 0.
                if (! array_key_exists($metric, $sd) || $sd[$metric] === null) {
                    continue;
                }
                $data[] = [
                    'date' => optional($row->snapshot_date)->format('M d'),
                    'full_date' => optional($row->snapshot_date)->format('Y-m-d'),
                    'value' => (float) $sd[$metric],
                ];
            }

            return response()->json(['success' => true, 'data' => $data]);
        } catch (\Exception $e) {
            Log::error('Wayfair badge chart data error: ' . $e->getMessage());

            return response()->json(['success' => false, 'data' => []], 500);
        }
    }

    /** Previous-day snapshot metrics for the up / down / same history dots on the summary badges. */
    public function wayfairBadgePrevDay(Request $request)
    {
        try {
            $today = now('America/Los_Angeles')->toDateString();
            $row = AmazonChannelSummary::where('channel', 'wayfair')
                ->where('snapshot_date', '<', $today)
                ->orderBy('snapshot_date', 'desc')
                ->first();

            if (! $row) {
                return response()->json(['success' => true, 'date' => null, 'metrics' => null]);
            }

            $sd = self::wayfairSummaryArray($row);
            $metrics = [];
            foreach (self::WAYFAIR_BADGE_METRICS as $key) {
                $metrics[$key] = (array_key_exists($key, $sd) && $sd[$key] !== null) ? (float) $sd[$key] : null;
            }

            return response()->json([
                'success' => true,
                'date' => optional($row->snapshot_date)->format('Y-m-d'),
                'metrics' => $metrics,
            ]);
        } catch (\Exception $e) {
            Log::error('Wayfair badge prev day error: ' . $e->getMessage());

            return response()->json(['success' => false, 'metrics' => null], 500);
        }
    }

    /**
     * Save today's browser-computed badge counts (blue triangle, Price > LMP, Price < 80% LMP)
     * into today's Wayfair summary row without touching the server-computed keys.
     */
    public function wayfairBadgeSnapshot(Request $request)
    {
        try {
            $incoming = [];
            foreach (self::WAYFAIR_CLIENT_BADGE_METRICS as $key) {
                if ($request->has($key) && is_numeric($request->input($key))) {
                    $incoming[$key] = max(0, (int) $request->input($key));
                }
            }
            if ($incoming === []) {
                return response()->json(['success' => false, 'message' => 'No metrics'], 422);
            }

            $today = now('America/Los_Angeles')->toDateString();
            $row = AmazonChannelSummary::firstOrNew(['channel' => 'wayfair', 'snapshot_date' => $today]);
            $summary = self::wayfairSummaryArray($row);
            $row->summary_data = array_merge($summary, $incoming);
            if (! $row->exists) {
                $row->notes = 'Auto-saved Wayfair badge snapshot';
            }
            $row->save();

            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            Log::error('Wayfair badge snapshot error: ' . $e->getMessage());

            return response()->json(['success' => false], 500);
        }
    }

    /**
     * Remove Wayfair export title / instruction rows; return rows starting at the real header
     * (Supplier Part Number and/or SKU column).
     *
     * @param  array<int, array>  $rows
     * @return array<int, array>
     */
    private function dropWayfairPricingHeaderRows(array $rows): array
    {
        foreach ($rows as $i => $row) {
            $joined = strtolower(implode(' ', array_map(fn ($c) => (string) $c, $row)));
            if (str_contains($joined, 'pre-filled')
                || str_contains($joined, 'do not edit')
                || (str_contains($joined, 'enter a numerical') && str_contains($joined, 'decimal'))) {
                continue;
            }
            $norm = array_map(fn ($h) => $this->normalizeWayfairPricingHeaderCell($h), $row);
            $hasSkuHeader = false;
            foreach ($norm as $cell) {
                if ($cell === 'supplier part number' || ($cell !== '' && str_contains($cell, 'supplier part number'))) {
                    $hasSkuHeader = true;
                    break;
                }
                if ($cell === 'sku' || ($cell !== '' && preg_match('/\bsku\b/', $cell))) {
                    $hasSkuHeader = true;
                    break;
                }
            }
            if ($hasSkuHeader) {
                return array_slice($rows, $i);
            }
        }

        return $rows;
    }

    private function normalizeWayfairPricingHeaderCell($value): string
    {
        // Partner Home uses machine headers like SupplierPartNumber and CurrentBaseCost.
        $value = preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', (string) $value);
        $s = strtolower(trim(preg_replace('/[^a-zA-Z0-9_ ]/', ' ', $value)));

        return trim(preg_replace('/\s+/', ' ', $s));
    }

    /**
     * @return array{sku:int|false,price:int|false,stock:int|false}
     */
    private function resolveWayfairPricingColumnIndexes(array $headerRow): array
    {
        $headers = [];
        foreach ($headerRow as $i => $h) {
            $headers[$i] = $this->normalizeWayfairPricingHeaderCell($h);
        }

        $findExact = static function (array $headers, array $names) {
            foreach ($names as $name) {
                foreach ($headers as $idx => $h) {
                    if ($h === $name) {
                        return $idx;
                    }
                }
            }

            return false;
        };

        $findContains = static function (array $headers, array $needlesInOrder) {
            foreach ($needlesInOrder as $needle) {
                foreach ($headers as $idx => $h) {
                    if ($h !== '' && str_contains($h, $needle)) {
                        return $idx;
                    }
                }
            }

            return false;
        };

        // Primary key for matching inventory/sales: Supplier Part Number (Wayfair export).
        $supplierPartExact = ['supplier part number', 'supplier part no', 'supplier part #'];
        $skuIndex = $findExact($headers, $supplierPartExact);
        if ($skuIndex === false) {
            $skuIndex = $findContains($headers, ['supplier part number']);
        }
        if ($skuIndex === false) {
            $skuNames = ['sku', 'wayfair sku', 'supplier sku', 'child sku'];
            $skuIndex = $findExact($headers, $skuNames);
        }
        if ($skuIndex === false) {
            foreach ($headers as $idx => $h) {
                if ($h !== '' && preg_match('/\bsku\b/', $h)) {
                    $skuIndex = $idx;
                    break;
                }
            }
        }

        // Never substitute the proposed New Base Cost, MAP or MSRP for the current supplier cost.
        $priceIndex = $findExact($headers, ['current base cost usd', 'current base cost']);
        if ($priceIndex === false) {
            // BaseCost is the writable (proposed) field in a Partner Home machine header.
            $priceIndex = $findExact($headers, ['price', 'base cost usd', 'base cost']);
            if ($priceIndex !== false && strcasecmp(trim((string) $headerRow[$priceIndex]), 'BaseCost') === 0) {
                $priceIndex = false;
            }
        }

        $stockNames = [
            'wayfair stock',
            'wayfair_stock',
            'stock',
            'inventory',
            'on hand',
            'quantity',
            'qty',
        ];
        $stockIndex = $findExact($headers, $stockNames);
        if ($stockIndex === false) {
            $stockIndex = $findContains($headers, ['wayfair stock', 'wayfair_stock', 'inventory', 'on hand']);
        }

        return [
            'sku' => $skuIndex,
            'price' => $priceIndex,
            'stock' => $stockIndex !== false ? $stockIndex : false,
        ];
    }

    private function insertWayfairParentRows(array $rows): array
    {
        $result = [];
        $group = [];
        $currentParent = null;

        foreach ($rows as $row) {
            $p = $row['parent'] ?? null;
            $p = ($p !== null && $p !== '') ? (string) $p : null;

            if ($p === null) {
                if (!empty($group)) {
                    foreach ($group as $r) {
                        $result[] = $r;
                    }
                    $result[] = $this->buildWayfairParentRow($currentParent, $group);
                    $group = [];
                    $currentParent = null;
                }
                $result[] = $row;
                continue;
            }

            if ($p !== $currentParent) {
                if (!empty($group)) {
                    foreach ($group as $r) {
                        $result[] = $r;
                    }
                    $result[] = $this->buildWayfairParentRow($currentParent, $group);
                    $group = [];
                }
                $currentParent = $p;
            }
            $group[] = $row;
        }

        if (!empty($group)) {
            foreach ($group as $r) {
                $result[] = $r;
            }
            $result[] = $this->buildWayfairParentRow($currentParent, $group);
        }

        return $result;
    }

    private function buildWayfairParentRow(string $parentName, array $childRows): array
    {
        $sumInv = $sumOvL30 = $sumAeStock = $sumAl30 = $sumSales = 0;
        $sumProfit = 0;

        foreach ($childRows as $r) {
            $sumInv += (float) ($r['inv'] ?? 0);
            $sumOvL30 += (float) ($r['ov_l30'] ?? 0);
            $sumAeStock += (float) ($r['ae_stock'] ?? 0);
            $sumAl30 += (float) ($r['al30'] ?? 0);
            $sumSales += (float) ($r['sales'] ?? 0);
            $al30 = (float) ($r['al30'] ?? 0);
            $profit = (float) ($r['profit'] ?? 0);
            $sumProfit += $al30 * $profit;
        }

        $dilPct = $sumInv > 0 ? round(($sumOvL30 / $sumInv) * 100, 2) : 0;
        $gpftPct = $sumSales > 0 ? (int) round(($sumProfit / $sumSales) * 100) : 0;

        $key = 'PARENT ' . $parentName;

        return [
            'sku' => $key,
            'parent' => $key,
            'is_parent' => true,
            'image' => null,
            'price' => '-',
            'missing' => '-',
            'map' => '-',
            'buyer_link' => null,
            'seller_link' => null,
            'gpft' => $gpftPct,
            'groi' => '-',
            'profit' => round($sumProfit, 2),
            'sales' => round($sumSales, 2),
            'al30' => (int) round($sumAl30),
            'lp' => '-',
            'LP_productmaster' => '-',
            'ship' => '-',
            'sprice' => '-',
            'sgpft' => '-',
            'sroi' => '-',
            'inv' => (int) $sumInv,
            'ov_l30' => (int) $sumOvL30,
            'ae_stock' => (int) $sumAeStock,
            'dil_percent' => $dilPct,
            'lmp' => null,
            'lmp_link' => null,
            'lmp_entries' => [],
            'nr' => '',
        ];
    }

    private function saveWayfairPricingSnapshot(array $rows): void
    {
        try {
            $today = now()->toDateString();

            $allChildRows = collect($rows)->filter(fn ($r) => !($r['is_parent'] ?? false));
            if ($allChildRows->isEmpty()) {
                return;
            }

            $marketplaceData = MarketplacePercentage::where('marketplace', 'Wayfair')->first();
            $pct = $marketplaceData ? (float) ($marketplaceData->percentage ?? 100) : 100;
            $orderKeep = $pct / 100;

            $totalSales = 0;
            $totalProfit = 0;
            $totalCogs = 0;
            $totalAl30 = 0;
            $dilSum = 0;
            $dilCount = 0;
            $missingCount = 0;
            $mapCount = 0;
            $nmapCount = 0;
            $zeroSold = 0;
            $moreSold = 0;

            $badgeTotals = self::countWayfairPricingBadgeTotals($allChildRows);
            $missingCount = $badgeTotals['miss'];
            $mapCount = $badgeTotals['map'];
            $nmapCount = $badgeTotals['nmap'];

            foreach ($allChildRows as $r) {
                $sales = (float) ($r['sales'] ?? 0);
                $al30r = (float) ($r['al30'] ?? 0);
                $lp = (float) ($r['lp'] ?? 0);
                $listProfit = (float) ($r['profit'] ?? 0);
                $isMissing = (($r['missing'] ?? '') === 'M');

                $totalSales += $sales;
                $totalCogs += $lp * $al30r;

                if ($sales > 0 && $al30r > 0) {
                    $totalProfit += ($orderKeep * $sales) - ($lp * $al30r);
                } elseif ($al30r > 0 && ! $isMissing) {
                    $totalProfit += $al30r * $listProfit;
                }
            }

            $totalViews = 0;
            foreach ($allChildRows as $r) {
                $inv = (float) ($r['inv'] ?? 0);
                $ovL30 = (float) ($r['ov_l30'] ?? 0);
                $al30 = (float) ($r['al30'] ?? 0);

                $totalViews += $ovL30;
                $totalAl30 += $al30;
                if ($al30 === 0.0) {
                    $zeroSold++;
                } else {
                    $moreSold++;
                }
                if ($inv > 0) {
                    $dilSum += ($ovL30 / $inv) * 100;
                    $dilCount++;
                }
            }

            $totalSkuCount = $allChildRows->count();

            $pftPct = $totalSales > 0 ? ($totalProfit / $totalSales) * 100 : 0;
            $roiPct = $totalCogs > 0 ? ($totalProfit / $totalCogs) * 100 : 0;

            $summaryData = [
                'total_sku' => $totalSkuCount,
                'total_sales' => round($totalSales, 2),
                'total_pft' => round($totalProfit, 2),
                'total_cogs' => round($totalCogs, 2),
                'total_al30' => round($totalAl30, 0),
                'avg_gpft' => round($pftPct, 2),
                'avg_roi' => round($roiPct, 2),
                'avg_dil' => $dilCount > 0 ? round($dilSum / $dilCount, 2) : 0,
                'missing_count' => $missingCount,
                'map_count' => $mapCount,
                'nmap_count' => $nmapCount,
                'zero_sold' => $zeroSold,
                'more_sold' => $moreSold,
                'total_views' => round($totalViews, 0),
                'cvr_percent' => $totalViews > 0 ? round(($totalAl30 / $totalViews) * 100, 2) : 0,
                'calculated_at' => now()->toDateTimeString(),
            ];

            // Keep browser-saved badge counts (blue triangle, Price > LMP, ...) already stored for today.
            $existing = AmazonChannelSummary::where('channel', 'wayfair')
                ->whereDate('snapshot_date', $today)
                ->first();
            $summaryData = array_merge(self::wayfairSummaryArray($existing), $summaryData);

            AmazonChannelSummary::updateOrCreate(
                ['channel' => 'wayfair', 'snapshot_date' => $today],
                ['summary_data' => $summaryData, 'notes' => 'Auto-saved Wayfair pricing snapshot']
            );
        } catch (\Exception $e) {
            Log::error('Wayfair daily snapshot save failed: ' . $e->getMessage());
        }
    }

    private function isExcelFileForWayfairPricing(string $path): bool
    {
        $handle = fopen($path, 'rb');
        if (!$handle) {
            return false;
        }
        $magic = fread($handle, 4);
        fclose($handle);

        return str_starts_with($magic, "\x50\x4B\x03\x04")
            || str_starts_with($magic, "\xD0\xCF\x11\xE0");
    }

    public function getWayfairPricingColumnVisibility(Request $request)
    {
        $userId = auth()->id() ?? 'guest';
        $key = "wayfair_pricing_tabulator_column_visibility_{$userId}";

        return response()->json(Cache::get($key, []));
    }

    public function setWayfairPricingColumnVisibility(Request $request)
    {
        $userId = auth()->id() ?? 'guest';
        $key = "wayfair_pricing_tabulator_column_visibility_{$userId}";
        $visibility = $request->input('visibility', []);
        Cache::put($key, $visibility, now()->addDays(365));

        return response()->json(['success' => true]);
    }

    /**
     * Read REQ | NR | empty from wayfair_data_view JSON (NRP first, then legacy string NR).
     */
    private function wayfairNrpStatusFromMeta(array $meta): string
    {
        foreach (['NRP', 'NR'] as $key) {
            if (! isset($meta[$key])) {
                continue;
            }
            $v = $meta[$key];
            if (! is_string($v)) {
                continue;
            }
            $t = strtoupper(trim($v));
            if (in_array($t, ['REQ', 'NR'], true)) {
                return $t;
            }
        }

        return '';
    }
}
