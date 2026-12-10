<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Models\MarketplacePercentage;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;

class CjDropshippingAnalyticsController extends Controller
{
    public function index(): View
    {
        return view('market-places.cjdropshipping_analytics');
    }

    public function data(): JsonResponse
    {
        try {
            $productMasters = ProductMaster::query()
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->where('sku', 'NOT LIKE', 'PARENT %')
                ->orderBy('parent')
                ->orderBy('sku')
                ->get();

            $skus = $productMasters->pluck('sku')->filter()->unique()->values()->all();
            $shopifyBySku = $skus === [] ? collect() : ShopifySku::mapByProductSkus($skus);

            $cjBySku = $this->uploadedCjRowsBySku();
            $spriceBySku = $this->savedSpricesBySku();

            // Take-home % (Marketplace % page) and ads % — same source and math as /doba-tabulator.
            [$margin, $adsPct] = $this->marginAndAds();

            $children = [];
            foreach ($productMasters as $pm) {
                $sku = trim((string) $pm->sku);
                if ($sku === '' || stripos($sku, 'PARENT') !== false) {
                    continue;
                }

                $shopify = $shopifyBySku->get($sku);
                $inv = $shopify ? (int) ($shopify->inv ?? 0) : 0;
                if ($inv < 0) {
                    $inv = 0;
                }
                $ovL30 = $shopify ? (int) ($shopify->quantity ?? 0) : 0;
                if ($ovL30 < 0) {
                    $ovL30 = 0;
                }
                $dil = $inv > 0 ? round(($ovL30 / $inv) * 100, 2) : 0.0;
                $parent = trim((string) ($pm->parent ?? ''));
                $image = $this->productImage($pm, $shopify);
                $cj = $cjBySku[strtoupper($sku)] ?? null;
                $cjOption = $cj ? trim(implode(' / ', array_filter([
                    trim(($cj->option1 ?? '').': '.($cj->option1_value ?? ''), ': '),
                    trim(($cj->option2 ?? '').': '.($cj->option2_value ?? ''), ': '),
                    trim(($cj->option3 ?? '').': '.($cj->option3_value ?? ''), ': '),
                ]))) : null;

                $values = is_array($pm->Values)
                    ? $pm->Values
                    : (is_string($pm->Values) ? (json_decode($pm->Values, true) ?: []) : []);
                $lp = 0.0;
                foreach ($values as $k => $v) {
                    if (strtolower((string) $k) === 'lp') {
                        $lp = (float) $v;
                        break;
                    }
                }
                if ($lp == 0.0 && isset($pm->lp)) {
                    $lp = (float) $pm->lp;
                }
                $ship = isset($values['ship']) ? (float) $values['ship'] : (isset($pm->ship) ? (float) $pm->ship : 0.0);

                $price = $cj && (float) $cj->commodity_price > 0 ? (float) $cj->commodity_price : 0.0;
                $sprice = (float) ($spriceBySku[strtoupper($sku)] ?? 0);
                $now = $this->profitMetrics($price, $lp, $ship, $margin, $adsPct);
                $sNow = $this->profitMetrics($sprice, $lp, $ship, $margin, $adsPct);

                $children[] = [
                    'LP_productmaster' => $lp,
                    'Ship_productmaster' => $ship,
                    'cj_margin' => $margin,
                    'cj_ads_pct' => $adsPct,
                    'gpft' => $now['gpft'],
                    'groi' => $now['groi'],
                    'npft' => $now['npft'],
                    'nroi' => $now['nroi'],
                    'sprice' => $sprice > 0 ? $sprice : null,
                    // S Pick Price = SPRICE − Ship (never below 0), same as /doba-tabulator.
                    's_self_pick' => $sprice > 0 ? round(max(0.0, $sprice - $ship), 2) : null,
                    'sgpft' => $sNow['gpft'],
                    'sgroi' => $sNow['groi'],
                    'snpft' => $sNow['npft'],
                    'snroi' => $sNow['nroi'],
                    'cj_spu' => $cj->cj_spu ?? null,
                    'cj_sku' => $cj->sku ?? null,
                    'cj_option' => $cjOption !== '' ? $cjOption : null,
                    'cj_commodity_price' => $cj && (float) $cj->commodity_price > 0 ? (float) $cj->commodity_price : null,
                    // Pickup price: the sheet's "Self-pickup Price ($)" column only (blank stays blank).
                    'cj_self_pickup_price' => $cj && (float) $cj->self_pickup_price > 0 ? (float) $cj->self_pickup_price : null,
                    'cj_declaration_price' => $cj && (float) $cj->declaration_price > 0 ? (float) $cj->declaration_price : null,
                    'id' => $pm->id,
                    'Parent' => $parent,
                    'parent' => $parent,
                    'sku' => $sku,
                    '(Child) sku' => $sku,
                    'image' => $image,
                    'image_path' => $image,
                    'inv' => $inv,
                    'INV' => $inv,
                    'ov_l30' => $ovL30,
                    'L30' => $ovL30,
                    'dil' => $dil,
                    'dil_percent' => $dil,
                    'is_parent' => false,
                    'is_parent_summary' => false,
                    'is_parent_row' => false,
                ];
            }

            return response()->json([
                'success' => true,
                'data' => $this->insertParentRows($children),
                'count' => count($children),
            ]);
        } catch (\Throwable $e) {
            Log::error('CJ Dropshipping analytics data failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Take-home decimal (0-1) and ads % for the CJ page. Uses a "CJ Dropshipping" row on the
     * Marketplace % page when one exists, otherwise the Doba row (this page copies Doba's math).
     *
     * @return array{0: float, 1: float}
     */
    private function marginAndAds(): array
    {
        $names = ['CJ Dropshipping', 'CJ Dropshipping ', 'CJDropshipping', 'CJ', 'Doba'];
        $margin = MarketplacePercentage::takeHomeDecimalOrDefault(0.95, ...$names);
        $ads = 0.0;
        foreach ($names as $name) {
            $row = MarketplacePercentage::query()->where('marketplace', trim($name))->first();
            if ($row !== null && (float) $row->percentage > 0) {
                $ads = max(0.0, (float) ($row->ad_updates ?? 0));
                break;
            }
        }

        return [$margin, $ads];
    }

    /**
     * Same formulas as /doba-tabulator (SGROI% / SNROI% / SGPFT% / SNPFT%):
     *   G (gross)  = (P × margin − Ship − LP)
     *   N (net)    = G − P × Ads%
     *   PFT%  = ÷ P × 100      ROI% = ÷ LP × 100
     *
     * @return array{gpft: ?float, groi: ?float, npft: ?float, nroi: ?float}
     */
    private function profitMetrics(float $price, float $lp, float $ship, float $margin, float $adsPct): array
    {
        $none = ['gpft' => null, 'groi' => null, 'npft' => null, 'nroi' => null];
        if (! ($price > 0)) {
            return $none;
        }
        $gross = ($price * $margin) - $ship - $lp;
        $net = $gross - ($price * ($adsPct / 100));

        return [
            'gpft' => round($gross / $price * 100, 2),
            'groi' => $lp > 0 ? round($gross / $lp * 100, 2) : null,
            'npft' => round($net / $price * 100, 2),
            'nroi' => $lp > 0 ? round($net / $lp * 100, 2) : null,
        ];
    }

    /**
     * @return array<string, float>
     */
    private function savedSpricesBySku(): array
    {
        if (! Schema::hasTable('cj_sprices')) {
            return [];
        }
        $map = [];
        foreach (DB::table('cj_sprices')->get(['sku', 'sprice']) as $row) {
            $map[strtoupper(trim((string) $row->sku))] = (float) $row->sprice;
        }

        return $map;
    }

    /**
     * Save (or clear, with an empty / 0 value) the S PRC of one or more SKUs.
     * Body: { sku, sprice } or { updates: [{ sku, sprice }, ...] }.
     */
    public function saveSprice(Request $request): JsonResponse
    {
        $updates = $request->input('updates');
        if (! is_array($updates)) {
            $updates = [['sku' => $request->input('sku'), 'sprice' => $request->input('sprice')]];
        }
        if (! Schema::hasTable('cj_sprices')) {
            return response()->json(['success' => false, 'message' => 'cj_sprices table is missing — run php artisan migrate.'], 500);
        }

        $saved = 0;
        foreach ($updates as $u) {
            $sku = trim((string) ($u['sku'] ?? ''));
            if ($sku === '' || stripos($sku, 'PARENT') === 0) {
                continue;
            }
            $raw = str_replace(['$', ',', ' '], '', (string) ($u['sprice'] ?? ''));
            if ($raw !== '' && (! is_numeric($raw) || (float) $raw < 0 || (float) $raw > 99999)) {
                continue;
            }
            $price = $raw === '' ? 0.0 : round((float) $raw, 2);
            if ($price <= 0) {
                DB::table('cj_sprices')->where('sku', $sku)->delete();
            } else {
                DB::table('cj_sprices')->updateOrInsert(
                    ['sku' => $sku],
                    ['sprice' => $price, 'updated_at' => now(), 'created_at' => now()]
                );
            }
            $saved++;
        }

        if ($saved === 0) {
            return response()->json(['success' => false, 'message' => 'SKU and a valid sprice are required.'], 422);
        }

        return response()->json(['success' => true, 'updated' => $saved]);
    }

    /**
     * Normalised header text => DB column of the CJ "SKU Sales Information" sheet.
     */
    private const UPLOAD_HEADER_MAP = [
        'cjspu' => 'cj_spu',
        'spuitemnumber' => 'spu_item_number',
        'productname' => 'product_name',
        'sku' => 'sku',
        'skuitemnumber' => 'sku_item_number',
        'option1' => 'option1',
        'option1value' => 'option1_value',
        'option2' => 'option2',
        'option2value' => 'option2_value',
        'option3' => 'option3',
        'option3value' => 'option3_value',
        'commodityprice' => 'commodity_price',
        'selfpickupprice' => 'self_pickup_price',
        'declarationprice' => 'declaration_price',
        'count1' => 'count1',
        'price1' => 'price1',
        'count2' => 'count2',
        'price2' => 'price2',
        'count3' => 'count3',
        'price3' => 'price3',
    ];

    private const UPLOAD_STRING_LIMITS = [
        'cj_spu' => 60,
        'spu_item_number' => 200,
        'product_name' => 500,
        'sku' => 80,
        'sku_item_number' => 200,
        'option1' => 100,
        'option1_value' => 200,
        'option2' => 100,
        'option2_value' => 200,
        'option3' => 100,
        'option3_value' => 200,
    ];

    private const UPLOAD_DECIMAL_COLUMNS = [
        'commodity_price', 'self_pickup_price', 'declaration_price', 'price1', 'price2', 'price3',
    ];

    private const UPLOAD_INT_COLUMNS = ['count1', 'count2', 'count3'];

    /**
     * Upload the CJ Dropshipping sheet (xlsx / xls / csv / tab-separated txt).
     * The file is parsed and validated first; only then is cj_analytics_uploads
     * truncated and refilled.
     */
    public function upload(Request $request): JsonResponse
    {
        $request->validate([
            'cj_file' => 'required|file|max:51200',
        ]);

        try {
            set_time_limit(300);
            ini_set('memory_limit', '512M');

            $rows = $this->readUploadRows($request->file('cj_file'));
            if ($rows === []) {
                return response()->json(['success' => false, 'message' => 'File is empty.'], 422);
            }

            $headerIndex = $this->findUploadHeaderRow($rows);
            if ($headerIndex === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Could not find the header row (expected "CJ SPU" and "SKU" columns).',
                ], 422);
            }

            $fieldByIndex = [];
            foreach ($rows[$headerIndex] as $i => $header) {
                $key = $this->normalizeUploadHeader($header);
                if (isset(self::UPLOAD_HEADER_MAP[$key]) && ! in_array(self::UPLOAD_HEADER_MAP[$key], $fieldByIndex, true)) {
                    $fieldByIndex[$i] = self::UPLOAD_HEADER_MAP[$key];
                }
            }

            $now = now();
            $records = [];
            $skipped = 0;
            foreach (array_slice($rows, $headerIndex + 1) as $row) {
                $record = $this->buildUploadRecord($row, $fieldByIndex);
                if ($record === null) {
                    $skipped++;

                    continue;
                }
                $record['created_at'] = $now;
                $record['updated_at'] = $now;
                $records[] = $record;
            }

            if ($records === []) {
                return response()->json([
                    'success' => false,
                    'message' => 'No valid SKU rows found in the file. Existing data was not changed.',
                ], 422);
            }

            DB::table('cj_analytics_uploads')->truncate();
            foreach (array_chunk($records, 500) as $chunk) {
                DB::table('cj_analytics_uploads')->insert($chunk);
            }

            return response()->json([
                'success' => true,
                'message' => 'Uploaded '.count($records).' rows (old data replaced).',
                'inserted' => count($records),
                'skipped' => $skipped,
            ]);
        } catch (\Throwable $e) {
            Log::error('CJ Dropshipping analytics upload failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Upload failed: '.$e->getMessage()], 500);
        }
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function readUploadRows(UploadedFile $file): array
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (in_array($extension, ['xlsx', 'xls'], true)) {
            $spreadsheet = IOFactory::load($file->getRealPath());
            $best = [];
            foreach ($spreadsheet->getAllSheets() as $sheet) {
                $rows = [];
                foreach ($sheet->toArray(null, true, false, false) as $row) {
                    $row = array_map(fn ($v) => trim((string) $v), $row);
                    if (array_filter($row, fn ($v) => $v !== '') !== []) {
                        $rows[] = $row;
                    }
                }
                if ($rows !== [] && $this->findUploadHeaderRow($rows) !== null) {
                    return $rows;
                }
                if ($best === []) {
                    $best = $rows;
                }
            }

            return $best;
        }

        // csv / tsv / txt (the CJ template is tab separated, with multi-line quoted cells)
        $handle = fopen($file->getRealPath(), 'rb');
        if ($handle === false) {
            return [];
        }
        $firstLine = (string) fgets($handle);
        rewind($handle);
        $delimiter = substr_count($firstLine, "\t") >= substr_count($firstLine, ',') ? "\t" : ',';

        $rows = [];
        $first = true;
        while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            if ($first) {
                $first = false;
                if (isset($row[0])) {
                    $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $row[0]);
                }
            }
            $row = array_map(fn ($v) => trim((string) $v), $row);
            if (array_filter($row, fn ($v) => $v !== '') !== []) {
                $rows[] = $row;
            }
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     */
    private function findUploadHeaderRow(array $rows): ?int
    {
        foreach (array_slice($rows, 0, 25, true) as $index => $row) {
            $keys = array_map(fn ($v) => $this->normalizeUploadHeader($v), $row);
            if (in_array('cjspu', $keys, true) && in_array('sku', $keys, true)) {
                return $index;
            }
        }

        return null;
    }

    private function normalizeUploadHeader($value): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower((string) $value)) ?? '';
    }

    /**
     * @param  array<int, string>  $row
     * @param  array<int, string>  $fieldByIndex
     * @return array<string, mixed>|null
     */
    private function buildUploadRecord(array $row, array $fieldByIndex): ?array
    {
        $record = array_fill_keys(array_values(self::UPLOAD_HEADER_MAP), null);

        foreach ($fieldByIndex as $i => $field) {
            $value = trim((string) ($row[$i] ?? ''));
            if ($value === '') {
                continue;
            }
            if (in_array($field, self::UPLOAD_DECIMAL_COLUMNS, true)) {
                $number = str_replace([',', '$', ' '], '', $value);
                $price = is_numeric($number) ? round((float) $number, 2) : null;
                // CJ prices start at 0.01, so 0 means "not filled in".
                $record[$field] = $price !== null && $price <= 0 && in_array($field, ['commodity_price', 'self_pickup_price', 'declaration_price'], true) ? null : $price;
            } elseif (in_array($field, self::UPLOAD_INT_COLUMNS, true)) {
                $number = str_replace([',', ' '], '', $value);
                $record[$field] = is_numeric($number) ? (int) $number : null;
            } else {
                $record[$field] = mb_substr($value, 0, self::UPLOAD_STRING_LIMITS[$field] ?? 255);
            }
        }

        // Skips blank rows and the template's "1. Ensure the SKU already exists..." instruction row.
        $sku = (string) ($record['sku'] ?? '');
        if ($sku === '' || preg_match('/\s/', $sku) || preg_match('/^\d+\./', $sku)) {
            return null;
        }

        return $record;
    }

    /**
     * Uploaded CJ sheet rows keyed by upper-cased "SKU Item Number" (= our SKU).
     * If a SKU appears more than once, the first uploaded row wins.
     *
     * @return array<string, object>
     */
    private function uploadedCjRowsBySku(): array
    {
        if (! Schema::hasTable('cj_analytics_uploads')) {
            return [];
        }

        $map = [];
        foreach (DB::table('cj_analytics_uploads')->orderBy('id')->get() as $row) {
            $key = strtoupper(trim((string) $row->sku_item_number));
            if ($key !== '' && ! isset($map[$key])) {
                $map[$key] = $row;
            }
        }

        return $map;
    }

    /**
     * @param  mixed  $shopify
     */
    private function productImage(ProductMaster $pm, $shopify): ?string
    {
        $shopifyImage = is_object($shopify) ? ($shopify->image_src ?? null) : null;
        if (is_string($shopifyImage) && trim($shopifyImage) !== '') {
            return $shopifyImage;
        }

        $values = is_array($pm->Values) ? $pm->Values : [];
        $path = $values['image_path'] ?? ($pm->main_image ?? null);

        return is_string($path) && trim($path) !== '' ? $path : null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function insertParentRows(array $rows): array
    {
        $result = [];
        $group = [];
        $currentParent = null;

        foreach ($rows as $row) {
            $parent = trim((string) ($row['Parent'] ?? ''));
            $parent = $parent !== '' ? $parent : null;

            if ($parent === null) {
                if ($group !== []) {
                    foreach ($group as $child) {
                        $result[] = $child;
                    }
                    $result[] = $this->parentRow((string) $currentParent, $group);
                    $group = [];
                    $currentParent = null;
                }
                $result[] = $row;
                continue;
            }

            if ($parent !== $currentParent) {
                if ($group !== []) {
                    foreach ($group as $child) {
                        $result[] = $child;
                    }
                    $result[] = $this->parentRow((string) $currentParent, $group);
                    $group = [];
                }
                $currentParent = $parent;
            }
            $group[] = $row;
        }

        if ($group !== []) {
            foreach ($group as $child) {
                $result[] = $child;
            }
            $result[] = $this->parentRow((string) $currentParent, $group);
        }

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $childRows
     * @return array<string, mixed>
     */
    private function parentRow(string $parentName, array $childRows): array
    {
        $sumInv = 0;
        $sumOvL30 = 0;
        $seen = [];

        foreach ($childRows as $row) {
            $skuKey = strtoupper(trim((string) ($row['sku'] ?? '')));
            if ($skuKey !== '' && isset($seen[$skuKey])) {
                continue;
            }
            if ($skuKey !== '') {
                $seen[$skuKey] = true;
            }
            $sumInv += (int) ($row['INV'] ?? 0);
            $sumOvL30 += (int) ($row['L30'] ?? 0);
        }

        $dil = $sumInv > 0 ? round(($sumOvL30 / $sumInv) * 100, 2) : 0.0;
        $key = 'PARENT '.$parentName;

        return [
            'id' => null,
            'Parent' => $key,
            'parent' => $parentName,
            'sku' => $key,
            '(Child) sku' => $key,
            'image' => null,
            'image_path' => null,
            'inv' => $sumInv,
            'INV' => $sumInv,
            'ov_l30' => $sumOvL30,
            'L30' => $sumOvL30,
            'dil' => $dil,
            'dil_percent' => $dil,
            'is_parent' => true,
            'is_parent_summary' => true,
            'is_parent_row' => true,
        ];
    }
}
