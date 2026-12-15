<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Controllers\ApiController;
use App\Models\ChannelMaster;
use App\Models\MarketplacePercentage;
use App\Models\MercariWShipDataView;
use App\Models\MercariWShipPriceSoldData;
use App\Models\MercariWShipListingStatus;
use App\Models\MercariDailyData;
use Illuminate\Support\Facades\Cache;
use App\Models\ProductMaster;
use App\Models\AmazonDataView;
use App\Models\ShopifySku;
use App\Services\ChannelPromoPricingService;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MercariWShipController extends Controller
{
    private const SOP_SHEET_SKU = '__MERC_WS_SOP_SHEET__';

    protected $apiController;

    public function __construct(ApiController $apiController)
    {
        $this->apiController = $apiController;
    }

    public function mercariWshipTabulatorView(Request $request)
    {
        return view('market-places.mercari_with_ship_tabulator_view', [
            'sopSheetUrl' => $this->loadSopSheetUrl(),
        ]);
    }

    public function saveMercariWshipSopSheet(Request $request)
    {
        $url = trim((string) $request->input('url', ''));
        if ($url !== '' && ! filter_var($url, FILTER_VALIDATE_URL)) {
            return response()->json([
                'success' => false,
                'message' => 'Enter a valid Google Sheet or Doc URL.',
            ], 422);
        }

        $view = MercariWShipDataView::firstOrNew(['sku' => self::SOP_SHEET_SKU]);
        $value = is_array($view->value)
            ? $view->value
            : (json_decode((string) ($view->value ?? ''), true) ?: []);
        if ($url === '') {
            unset($value['sop_sheet_url']);
        } else {
            $value['sop_sheet_url'] = $url;
        }
        $view->value = $value;
        $view->save();

        return response()->json([
            'success' => true,
            'url' => $url,
        ]);
    }

    private function loadSopSheetUrl(): string
    {
        $view = MercariWShipDataView::where('sku', self::SOP_SHEET_SKU)->first();
        if (! $view) {
            return '';
        }
        $value = is_array($view->value)
            ? $view->value
            : (json_decode((string) ($view->value ?? ''), true) ?: []);

        return trim((string) ($value['sop_sheet_url'] ?? ''));
    }

    public function getMercariWshipTabulatorData(Request $request)
    {
        $productMasterRows = ProductMaster::all();
        $skus = $productMasterRows->pluck('sku')->toArray();

        // Fetch Shopify data (inventory + image) for these SKUs
        $shopifyData = ShopifySku::mapByProductSkus($skus);

        // Fetch Mercari with-ship price & sold data keyed by SKU
        $priceSoldData = MercariWShipPriceSoldData::whereIn('sku', $skus)->get()->keyBy('sku');

        // Fetch listing statuses (buyer/seller links) keyed by SKU
        $listingStatusData = MercariWShipListingStatus::whereIn('sku', $skus)->get()->keyBy('sku');

        // Build ProductMaster lookup map for SKU matching against Mercari order titles
        $productMastersBySku = $productMasterRows->mapWithKeys(function ($pm) {
            $skuUpper = strtoupper(trim($pm->sku));
            $skuNoSpaces = str_replace([' ', '-', '_'], '', $skuUpper);
            return [
                $skuUpper => $pm,
                $skuNoSpaces => $pm,
            ];
        });

        // Get L30 sold counts from MercariDailyData (mercari-with-ship daily sales)
        $l30Data = $this->getL30OrderCounts($skus, $productMastersBySku);
        $orderCounts = $l30Data['orderCounts'];

        // MM L7 = units sold in the last 7 Pacific days (mercari_daily_data) — feeds MM L7 Sold and PMM L30.
        $l7OrderCounts = $this->getL7OrderCounts($skus, $productMastersBySku);

        // MercariWShip percentage (profit factor) from marketplace_percentages
        $percentage = MarketplacePercentage::where('marketplace', 'MercariWShip')->value('percentage');
        $factor = ($percentage !== null ? (float) $percentage : 100) / 100;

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

        $promoMap = app(ChannelPromoPricingService::class)->mapForSkus('mercari_wship', $skus);
        $dataViewSprice = [];
        $dataViewOpSprice = [];
        foreach (MercariWShipDataView::whereIn('sku', $skus)->get(['sku', 'value']) as $dv) {
            $val = is_array($dv->value) ? $dv->value : (json_decode((string) ($dv->value ?? ''), true) ?: []);
            $stored = $val['SPRICE'] ?? $val['sprice'] ?? null;
            if (is_numeric($stored) && (float) $stored > 0) {
                $dataViewSprice[strtoupper(trim((string) $dv->sku))] = round((float) $stored, 2);
            }
            $storedOp = $val['OP_SPRICE'] ?? $val['op_sprice'] ?? null;
            if (is_numeric($storedOp) && (float) $storedOp > 0) {
                $dataViewOpSprice[strtoupper(trim((string) $dv->sku))] = round((float) $storedOp, 2);
            }
        }

        $data = [];
        foreach ($productMasterRows as $productMaster) {
            $sku = $productMaster->sku;

            // Skip parent rows
            if (stripos($sku, 'PARENT') !== false) {
                continue;
            }

            $values = is_array($productMaster->Values)
                ? $productMaster->Values
                : (json_decode($productMaster->Values, true) ?: []);
            $shopifyItem = $shopifyData[$sku] ?? null;
            $priceSold = $priceSoldData[$sku] ?? null;
            $soldL30 = $orderCounts[$sku] ?? 0;

            // Buyer/Seller links from listing status
            $statusValue = $listingStatusData[$sku]->value ?? [];
            if (is_string($statusValue)) {
                $statusValue = json_decode($statusValue, true) ?: [];
            }

            $price = (float) ($priceSold->price ?? 0);
            $lp = (float) ($values['lp'] ?? 0);
            $ship = (float) ($values['ship'] ?? 0);
            $inv = (float) ($shopifyItem->inv ?? 0);

            // NR/REQ: default to REQ when INV > 0, else NR (same as listing page)
            $nrReq = $statusValue['nr_req'] ?? ($inv > 0 ? 'REQ' : 'NR');

            // PFT% and ROI% calculations
            $pft = $price > 0 ? (($price * $factor - $lp - $ship) / $price) * 100 : 0;
            $roi = $lp > 0 ? (($price * $factor - $lp - $ship) / $lp) * 100 : 0;

            // S Price (manual, saved in listing status) and its SPFT/SROI
            $sprice = isset($statusValue['sprice']) && $statusValue['sprice'] !== '' && $statusValue['sprice'] !== null
                ? (float) $statusValue['sprice']
                : null;
            if ($sprice === null || $sprice <= 0) {
                $fromView = $dataViewSprice[strtoupper(trim((string) $sku))] ?? null;
                if (is_numeric($fromView) && (float) $fromView > 0) {
                    $sprice = (float) $fromView;
                }
            }
            $spft = ($sprice !== null && $sprice > 0) ? (($sprice * $factor - $lp - $ship) / $sprice) * 100 : 0;
            $sroi = ($sprice !== null && $lp > 0) ? (($sprice * $factor - $lp - $ship) / $lp) * 100 : 0;

            $opSprice = isset($statusValue['op_sprice']) && $statusValue['op_sprice'] !== '' && $statusValue['op_sprice'] !== null
                ? (float) $statusValue['op_sprice']
                : null;
            if ($opSprice === null || $opSprice <= 0) {
                $fromViewOp = $dataViewOpSprice[strtoupper(trim((string) $sku))] ?? null;
                if (is_numeric($fromViewOp) && (float) $fromViewOp > 0) {
                    $opSprice = (float) $fromViewOp;
                }
            }
            $opMetrics = $this->mercariWshipSpriceProfitMetrics($opSprice, $lp, $ship, $factor, 0.0);
            $dilPct = $inv > 0 ? round((($shopifyItem->quantity ?? 0) / $inv) * 100, 2) : 0.0;

            $row = [
                'Parent' => $productMaster->parent ?? null,
                'image_path' => $shopifyItem->image_src ?? ($values['image_path'] ?? null),
                'sku' => $sku,
                'INV' => $shopifyItem->inv ?? 0,
                'L30' => $shopifyItem->quantity ?? 0,
                'Dil%' => $dilPct,
                'Dil' => $dilPct,
                'price' => $price,
                'sold' => $soldL30,
                'MM L7' => (int) ($l7OrderCounts[$sku] ?? 0),
                'PFT' => round($pft, 2),
                'ROI' => round($roi, 2),
                'sprice' => $sprice,
                'SPRICE' => ($sprice !== null && $sprice > 0) ? $sprice : null,
                'op_sprice' => ($opSprice !== null && $opSprice > 0) ? $opSprice : null,
                'OP_SPRICE' => ($opSprice !== null && $opSprice > 0) ? $opSprice : null,
                'OP_SGPFT' => $opMetrics['sgpft'],
                'OP_SGROI' => $opMetrics['sgroi'],
                'OP_SPFT' => $opMetrics['spft'],
                'OP_SNROI' => $opMetrics['snroi'],
                'percentage' => $factor,
                'SPFT' => round($spft, 2),
                'SROI' => round($sroi, 2),
                'nr_req' => $nrReq,
                'lp' => $lp,
                'ship' => $ship,
                'factor' => $factor,
                'buyer_link' => $statusValue['buyer_link'] ?? null,
                'seller_link' => $statusValue['seller_link'] ?? null,
                'approved' => $statusValue['approved'] ?? null,
                'STANDARD_PRICE' => $amazonStandardPrices[strtoupper(trim((string) $sku))] ?? null,
            ];
            $data[] = app(ChannelPromoPricingService::class)->applyToRow($row, $promoMap, (string) $sku);
        }

        return response()->json(['data' => $data]);
    }

    public function saveMercariWshipStatus(Request $request)
    {
        $updates = $request->input('updates');
        if (is_array($updates) && $updates !== []) {
            $saved = 0;
            foreach ($updates as $u) {
                if (! is_array($u)) {
                    continue;
                }
                $sku = trim((string) ($u['sku'] ?? ''));
                if ($sku === '' || stripos($sku, 'PARENT') === 0) {
                    continue;
                }
                $this->persistMercariWshipStatusRow($sku, $u);
                $saved++;
            }

            return response()->json(['success' => true, 'updated' => $saved]);
        }

        $request->validate([
            'sku' => 'required|string',
        ]);

        $this->persistMercariWshipStatusRow((string) $request->input('sku'), $request->all());

        return response()->json(['success' => true]);
    }

    /**
     * Same 4 Sprice profit results used by the OP modal:
     * SGPFT / SGROI (gross) and SPFT / SNROI (after Ads%).
     *
     * @return array{sgpft: float, sgroi: float, spft: float, snroi: float}
     */
    private function mercariWshipSpriceProfitMetrics(?float $sprice, float $lp, float $ship, float $factor, float $adsPct = 0.0): array
    {
        if ($sprice === null || $sprice <= 0) {
            return ['sgpft' => 0.0, 'sgroi' => 0.0, 'spft' => 0.0, 'snroi' => 0.0];
        }

        $sgpft = (($sprice * $factor - $lp - $ship) / $sprice) * 100;
        $sgroi = $lp > 0 ? (($sprice * $factor - $lp - $ship) / $lp) * 100 : 0.0;
        $spft = $sgpft - $adsPct;
        $snroi = $lp > 0
            ? (($sprice * $factor - $lp - $ship - $sprice * ($adsPct / 100)) / $lp) * 100
            : 0.0;

        return [
            'sgpft' => round($sgpft, 2),
            'sgroi' => round($sgroi, 2),
            'spft' => round($spft, 2),
            'snroi' => round($snroi, 2),
        ];
    }

    /**
     * Dil Apply / inline S PRC: listing status + mercari_w_ship_data_views.SPRICE.
     * OP Sprice is stored separately as op_sprice / OP_SPRICE and never writes SPRICE.
     *
     * @param  array<string, mixed>  $fields
     */
    private function persistMercariWshipStatusRow(string $sku, array $fields): void
    {
        $status = MercariWShipListingStatus::firstOrNew(['sku' => $sku]);
        $value = is_array($status->value)
            ? $status->value
            : (json_decode((string) $status->value, true) ?: []);

        foreach (['sprice', 'nr_req', 'approved'] as $field) {
            if (array_key_exists($field, $fields)) {
                $value[$field] = $fields[$field];
            }
        }
        if (array_key_exists('op_sprice', $fields)) {
            $opSprice = $fields['op_sprice'];
            if ($opSprice === null || $opSprice === '' || ! is_numeric($opSprice) || (float) $opSprice <= 0) {
                unset($value['op_sprice']);
            } else {
                $value['op_sprice'] = round((float) $opSprice, 2);
            }
        }

        $status->value = $value;
        $status->save();

        $needsView = array_key_exists('sprice', $fields) || array_key_exists('op_sprice', $fields);
        if (! $needsView) {
            return;
        }

        $view = MercariWShipDataView::firstOrNew(['sku' => $sku]);
        $viewVal = is_array($view->value)
            ? $view->value
            : (json_decode((string) ($view->value ?? ''), true) ?: []);

        if (array_key_exists('sprice', $fields)) {
            $sprice = $fields['sprice'];
            if ($sprice === null || $sprice === '' || ! is_numeric($sprice) || (float) $sprice <= 0) {
                unset($viewVal['SPRICE'], $viewVal['sprice']);
            } else {
                $viewVal['SPRICE'] = round((float) $sprice, 2);
                $viewVal['sprice'] = $viewVal['SPRICE'];
            }
        }

        if (array_key_exists('op_sprice', $fields)) {
            $opSprice = $fields['op_sprice'];
            if ($opSprice === null || $opSprice === '' || ! is_numeric($opSprice) || (float) $opSprice <= 0) {
                unset($viewVal['OP_SPRICE'], $viewVal['op_sprice']);
            } else {
                $viewVal['OP_SPRICE'] = round((float) $opSprice, 2);
                $viewVal['op_sprice'] = $viewVal['OP_SPRICE'];
            }
        }

        $view->value = $viewVal;
        $view->save();
    }

    public function importMercariWshipPriceSold(Request $request)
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

            $existingSkus = array_flip(
                ProductMaster::whereIn('sku', $allSkus)->pluck('sku')->toArray()
            );

            $importCount = 0;
            foreach ($rows as $row) {
                if (empty($row[0])) {
                    continue;
                }

                $rowData = array_pad(array_slice($row, 0, count($headers)), count($headers), null);
                $data = array_combine($headers, $rowData);

                if (empty($data['sku']) || !isset($existingSkus[$data['sku']])) {
                    continue;
                }

                MercariWShipPriceSoldData::updateOrCreate(
                    ['sku' => $data['sku']],
                    [
                        'price' => isset($data['price']) && $data['price'] !== null && $data['price'] !== ''
                            ? (float) preg_replace('/[^0-9.\-]/', '', (string) $data['price'])
                            : null,
                        'sold' => isset($data['sold']) && $data['sold'] !== null && $data['sold'] !== ''
                            ? (int) preg_replace('/[^0-9\-]/', '', (string) $data['sold'])
                            : null,
                    ]
                );

                $importCount++;
            }

            return back()->with('success', "Successfully imported $importCount price & sold records!");
        } catch (\Exception $e) {
            return back()->with('error', 'Error importing file: ' . $e->getMessage());
        }
    }

    public function downloadMercariWshipPriceSoldSample()
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $headers = ['SKU', 'Price'];
        $sheet->fromArray($headers, NULL, 'A1');

        $sampleData = [
            ['SKU001', 19.99],
            ['SKU002', 24.50],
            ['SKU003', 9.99],
        ];
        $sheet->fromArray($sampleData, NULL, 'A2');

        $sheet->getColumnDimension('A')->setWidth(20);
        $sheet->getColumnDimension('B')->setWidth(12);

        $fileName = 'MercariWShip_PriceSold_Sample.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

     public function overallMercariWship(Request $request)
    {
        $mode = $request->query('mode');
        $demo = $request->query('demo');

        $marketplaceData = ChannelMaster::where('channel', 'Mercari w ship')->first();

        $percentage = $marketplaceData ? $marketplaceData->channel_percentage : 100;
        $adUpdates = $marketplaceData ? $marketplaceData->ad_updates : 0;

        return view('market-places.mercariwshipAnalysis', [
            'mode' => $mode,
            'demo' => $demo,
            'percentage' => $percentage
        ]);
    }

    public function mercariWshipPricingCVR(Request $request)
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
     * Extract potential SKUs from item title and match with ProductMaster
     * Returns the matched ProductMaster SKU or null
     * Examples: 
     * - "Speaker Stand Tripod... SS ECO 2PK BLK WoB" -> matches "ECO 2PK BLK WoB"
     * - "... GRack 3N1" -> matches "GRack 3N1" or "GRACK 3N1"
     * - "... 20R WoB" -> matches "20R WoB"
     */
    private function extractAndMatchSkuFromTitle($itemTitle, $productMastersBySku)
    {
        if (empty($itemTitle)) {
            return null;
        }

        $variations = [];
        
        // Pattern 1: Extract last sequence (highest priority)
        // Match last sequence that contains letters/numbers/dashes/spaces (3+ chars)
        // This handles: "ECO 2PK BLK WoB", "SS ECO 2PK BLK WoB", "GRack 3N1", "20R WoB"
        if (preg_match('/\b([A-Za-z0-9\s\-]{3,})\s*$/', $itemTitle, $matches)) {
            $lastPart = trim($matches[1]);
            
            // Try the full last part first (preserve original case)
            $variations[] = $lastPart; // "GRack 3N1", "20R WoB", "SS ECO 2PK BLK WoB"
            $variations[] = strtoupper($lastPart); // "GRACK 3N1", "20R WOB"
            $variations[] = str_replace(' ', '', $lastPart); // "GRack3N1"
            $variations[] = str_replace(' ', '', strtoupper($lastPart)); // "GRACK3N1"
            $variations[] = str_replace([' ', '-'], '', strtoupper($lastPart)); // "GRACK3N1"
            
            // If last part has multiple words, try without the first word (in case of prefix like "SS")
            $words = explode(' ', $lastPart);
            if (count($words) > 1) {
                // Remove first word if it's short (likely a prefix like "SS")
                if (strlen($words[0]) <= 3) {
                    $withoutPrefix = trim(implode(' ', array_slice($words, 1)));
                    if (strlen($withoutPrefix) >= 3) {
                        $variations[] = $withoutPrefix; // "ECO 2PK BLK WoB", "3N1"
                        $variations[] = strtoupper($withoutPrefix); // "ECO 2PK BLK WOB"
                        $variations[] = str_replace(' ', '', $withoutPrefix);
                        $variations[] = str_replace(' ', '', strtoupper($withoutPrefix));
                        $variations[] = str_replace([' ', '-'], '', strtoupper($withoutPrefix));
                    }
                }
            }
        }

        // Pattern 2: Extract mixed case patterns (e.g., "GRack 3N1", "20R WoB")
        // Match sequences with letters (mixed case) and numbers
        if (preg_match_all('/\b([A-Za-z]{1,}[a-z]*\s*[A-Z0-9]{1,}(?:\s+[A-Za-z0-9]+){0,3})\b/', $itemTitle, $allMatches)) {
            foreach ($allMatches[1] as $match) {
                $trimmed = trim($match);
                if (strlen($trimmed) >= 3) {
                    $variations[] = $trimmed; // "GRack 3N1"
                    $variations[] = strtoupper($trimmed); // "GRACK 3N1"
                    $variations[] = str_replace(' ', '', $trimmed); // "GRack3N1"
                    $variations[] = str_replace(' ', '', strtoupper($trimmed)); // "GRACK3N1"
                }
            }
        }

        // Pattern 3: Extract patterns starting with numbers (e.g., "20R WoB")
        // Match sequences starting with digits followed by letters and words
        if (preg_match_all('/\b(\d+[A-Za-z]+\s+[A-Za-z0-9]+(?:\s+[A-Za-z0-9]+){0,2})\b/', $itemTitle, $allMatches)) {
            foreach ($allMatches[1] as $match) {
                $trimmed = trim($match);
                if (strlen($trimmed) >= 3) {
                    $variations[] = $trimmed; // "20R WoB"
                    $variations[] = strtoupper($trimmed); // "20R WOB"
                    $variations[] = str_replace(' ', '', $trimmed); // "20RWoB"
                    $variations[] = str_replace(' ', '', strtoupper($trimmed)); // "20RWOB"
                }
            }
        }

        // Pattern 4: Extract product code patterns (e.g., "SS ECO 2PK BLK", "HW 405 WH")
        // Match sequences like "XX XXX" or "XXX XX" (2+ uppercase letters followed by alphanumeric)
        if (preg_match_all('/\b([A-Z]{2,}\s+[A-Z0-9]{1,}(?:\s+[A-Z0-9]+){0,4})\b/', $itemTitle, $allMatches)) {
            foreach ($allMatches[1] as $match) {
                $trimmed = trim($match);
                if (strlen($trimmed) >= 4) {
                    $variations[] = $trimmed; // "SS ECO 2PK BLK"
                    $variations[] = str_replace(' ', '', $trimmed); // "SSECO2PKBLK"
                }
            }
        }

        // Pattern 5: Extract all alphanumeric sequences (potential SKUs)
        if (preg_match_all('/\b([A-Za-z0-9\-]{4,})\b/', $itemTitle, $allMatches)) {
            foreach ($allMatches[1] as $match) {
                $trimmed = trim($match);
                $variations[] = $trimmed;
                $variations[] = strtoupper($trimmed);
            }
        }

        // Remove duplicates and empty values
        $variations = array_values(array_unique(array_filter($variations)));

        // Try to match each variation with ProductMaster SKUs
        foreach ($variations as $variation) {
            $normalized = strtoupper(trim($variation));
            $normalizedNoSpaces = str_replace([' ', '-', '_'], '', $normalized);

            // Try exact match first
            if (isset($productMastersBySku[$normalized])) {
                return $productMastersBySku[$normalized]->sku;
            }
            if (isset($productMastersBySku[$normalizedNoSpaces])) {
                return $productMastersBySku[$normalizedNoSpaces]->sku;
            }

            // Try partial match with ProductMaster SKUs
            foreach ($productMastersBySku as $pmSku => $pm) {
                $pmSkuUpper = strtoupper(trim($pmSku));
                $pmSkuNoSpaces = str_replace([' ', '-', '_'], '', $pmSkuUpper);
                
                // Exact match
                if ($normalized === $pmSkuUpper || $normalizedNoSpaces === $pmSkuNoSpaces) {
                    return $pm->sku;
                }
                
                // Partial match (if variation contains or is contained in SKU)
                if (strlen($normalized) >= 3) {
                    if (stripos($pmSkuUpper, $normalized) !== false || 
                        stripos($normalized, $pmSkuUpper) !== false ||
                        stripos($pmSkuNoSpaces, $normalizedNoSpaces) !== false ||
                        stripos($normalizedNoSpaces, $pmSkuNoSpaces) !== false) {
                        return $pm->sku;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Get L30 order counts from MercariDailyData for all SKUs
     * Returns an array mapping SKU to order count and matched SKUs
     */
    private function getL30OrderCounts($skus, $productMastersBySku)
    {
        // Get last 30 days date
        $thirtyDaysAgo = Carbon::now()->subDays(30);

        // Get all Mercari daily data from last 30 days where buyer_shipping_fee is NOT null, excluding cancelled orders
        $mercariOrders = MercariDailyData::whereNotNull('buyer_shipping_fee')
            ->where('sold_date', '>=', $thirtyDaysAgo)
            ->whereNull('canceled_date')
            ->where(function($query) {
                $query->whereNull('order_status')
                      ->orWhere('order_status', 'not like', '%cancelled%')
                      ->orWhere('order_status', 'not like', '%canceled%');
            })
            ->get();

        // Create SKU lookup map (normalized versions)
        $skuLookup = [];
        foreach ($skus as $sku) {
            $skuUpper = strtoupper(trim($sku));
            $skuNoSpaces = str_replace([' ', '-', '_'], '', $skuUpper);
            $skuLookup[$skuUpper] = $sku;
            $skuLookup[$skuNoSpaces] = $sku;
        }

        // Initialize order counts
        $orderCounts = array_fill_keys($skus, 0);
        // Store matched SKUs for each ProductMaster SKU
        $matchedSkus = [];

        // Process each order
        foreach ($mercariOrders as $order) {
            if (empty($order->item_title)) {
                continue;
            }

            // Extract and match SKU from title with ProductMaster
            $matchedSku = $this->extractAndMatchSkuFromTitle($order->item_title, $productMastersBySku);

            // Increment count for matched SKU and store the matched SKU
            if ($matchedSku && isset($orderCounts[$matchedSku])) {
                $orderCounts[$matchedSku]++;
                // Store the exact matched ProductMaster SKU
                $matchedSkus[$matchedSku] = $matchedSku;
            }
        }

        return [
            'orderCounts' => $orderCounts,
            'matchedSkus' => $matchedSkus
        ];
    }

    /**
     * Units sold in the last 7 Pacific days (mercari_daily_data) per ProductMaster SKU.
     * Same order filter and title→SKU matching as getL30OrderCounts(), so it is like-for-like with "L30".
     */
    private function getL7OrderCounts($skus, $productMastersBySku)
    {
        $orderCounts = array_fill_keys($skus, 0);

        try {
            [$l7From, $l7To] = \App\Support\Marketplace\SoldWindows::localBounds(7, 0);

            $mercariOrders = MercariDailyData::whereNotNull('buyer_shipping_fee')
                ->where('sold_date', '>=', $l7From)
                ->where('sold_date', '<=', $l7To)
                ->whereNull('canceled_date')
                ->where(function ($query) {
                    $query->whereNull('order_status')
                        ->orWhereRaw('LOWER(order_status) NOT LIKE ?', ['%cancel%']);
                })
                ->get(['item_title']);

            foreach ($mercariOrders as $order) {
                if (empty($order->item_title)) {
                    continue;
                }

                $matchedSku = $this->extractAndMatchSkuFromTitle($order->item_title, $productMastersBySku);

                if ($matchedSku && isset($orderCounts[$matchedSku])) {
                    $orderCounts[$matchedSku]++;
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Mercari w/Ship L7 lookup failed: ' . $e->getMessage());
        }

        return $orderCounts;
    }

    public function getViewMercariWshipData(Request $request)
    {
        // Get percentage from cache or database
        $percentage = Cache::remember('MercariWShip', now()->addDays(30), function () {
            $marketplaceData = MarketplacePercentage::where('marketplace', 'MercariWShip')->first();
            return $marketplaceData ? $marketplaceData->percentage : 100;
        });
        $percentageValue = $percentage / 100;

        // Fetch all product master records
        $productMasterRows = ProductMaster::all()->keyBy('sku');

        // Get all unique SKUs from product master
        $skus = $productMasterRows->pluck('sku')->toArray();

        // Fetch shopify data for these SKUs
        $shopifyData = ShopifySku::mapByProductSkus($skus);

        // Fetch NR values for these SKUs from walmartDataView
        $walmartDataViews = MercariWShipDataView::whereIn('sku', $skus)->get()->keyBy('sku');
        $nrValues = [];
        $listedValues = [];
        $liveValues = [];

        foreach ($walmartDataViews as $sku => $dataView) {
            $value = is_array($dataView->value) ? $dataView->value : (json_decode($dataView->value, true) ?: []);
            $nrValues[$sku] = $value['NR'] ?? false;
            $listedValues[$sku] = isset($value['Listed']) ? (int) $value['Listed'] : false;
            $liveValues[$sku] = isset($value['Live']) ? (int) $value['Live'] : false;
        }

        // Create ProductMaster lookup map for SKU matching
        $productMastersBySku = ProductMaster::all()->mapWithKeys(function($pm) {
            $sku = strtoupper(trim($pm->sku));
            $skuNoSpaces = str_replace([' ', '-', '_'], '', $sku);
            return [
                $sku => $pm,
                $skuNoSpaces => $pm,
            ];
        });

        // Get L30 order counts from MercariDailyData for all SKUs at once
        $mercariData = $this->getL30OrderCounts($skus, $productMastersBySku);
        $mercariOrderCounts = $mercariData['orderCounts'];
        $matchedSkus = $mercariData['matchedSkus'];

        // Process data from product master and shopify tables
        $processedData = [];
        $slNo = 1;

        foreach ($productMasterRows as $productMaster) {
            $sku = $productMaster->sku;
            $isParent = stripos($sku, 'PARENT') !== false;

            // Initialize the data structure
            $processedItem = [
                'SL No.' => $slNo++,
                'Parent' => $productMaster->parent ?? null,
                'Sku' => $sku,
                'R&A' => false, // Default value, can be updated as needed
                'is_parent' => $isParent,
                'raw_data' => [
                    'parent' => $productMaster->parent,
                    'sku' => $sku,
                    'Values' => $productMaster->Values
                ]
            ];

            // Add values from product_master
            $values = $productMaster->Values ?: [];
            $processedItem['LP'] = $values['lp'] ?? 0;
            $processedItem['Ship'] = $values['ship'] ?? 0;
            $processedItem['COGS'] = $values['cogs'] ?? 0;

            // Add data from shopify_skus if available
            if (isset($shopifyData[$sku])) {
                $shopifyItem = $shopifyData[$sku];
                $processedItem['INV'] = $shopifyItem->inv ?? 0;
                // Use Mercari order count if available, otherwise use Shopify quantity
                $processedItem['L30'] = isset($mercariOrderCounts[$sku]) && $mercariOrderCounts[$sku] > 0 
                    ? $mercariOrderCounts[$sku] 
                    : ($shopifyItem->quantity ?? 0);
            } else {
                $processedItem['INV'] = 0;
                // Use Mercari order count if available
                $processedItem['L30'] = $mercariOrderCounts[$sku] ?? 0;
            }

            // Add matched SKU from Mercari orders (if found), otherwise use ProductMaster SKU
            $processedItem['Mercari_SKU'] = isset($matchedSkus[$sku]) ? $matchedSkus[$sku] : $sku;

            // Fetch NR value if available
            $processedItem['NR'] = $nrValues[$sku] ?? false;
            $processedItem['Listed'] = $listedValues[$sku] ?? false;
            $processedItem['Live'] = $liveValues[$sku] ?? false;

            // Default values for other fields
            $processedItem['A L30'] = 0;
            $processedItem['Sess30'] = 0;
            $processedItem['price'] = 0;
            $processedItem['TOTAL PFT'] = 0;
            $processedItem['T Sales L30'] = 0;
            $processedItem['PFT %'] = 0;
            $processedItem['Roi'] = 0;
            $processedItem['percentage'] = $percentageValue;

            $processedData[] = $processedItem;
        }

        return response()->json([
            'message' => 'Data fetched successfully',
            'data' => $processedData,
            'status' => 200
        ]);
    }

    public function updateAllMercariWshipSkus(Request $request)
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
                ['marketplace' => 'MercariWShip'],
                ['percentage' => $percent]
            );

            // Store in cache
            Cache::put('MercariWShip', $percent, now()->addDays(30));

            return response()->json([
                'status' => 200,
                'message' => 'Percentage updated successfully',
                'data' => [
                    'marketplace' => 'MercariWShip',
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

        $dataView = MercariWShipDataView::firstOrNew(['sku' => $sku]);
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

    public function updateListedLive(Request $request)
    {
        $request->validate([
            'sku'   => 'required|string',
            'field' => 'required|in:Listed,Live',
            'value' => 'required|boolean' // validate as boolean
        ]);

        // Find or create the product without overwriting existing value
        $product = MercariWShipDataView::firstOrCreate(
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

    public function importMercariWshipAnalytics(Request $request)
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
                MercariWShipDataView::updateOrCreate(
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

    public function exportMercariWshipAnalytics()
    {
        $mercariWShipData = MercariWShipDataView::all();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Header Row
        $headers = ['SKU', 'Listed', 'Live'];
        $sheet->fromArray($headers, NULL, 'A1');

        // Data Rows
        $rowIndex = 2;
        foreach ($mercariWShipData as $data) {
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
        $fileName = 'MercariWShip_Analytics_Export_' . date('Y-m-d') . '.xlsx';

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
        $fileName = 'MercariWShip_Analytics_Sample.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }
}
