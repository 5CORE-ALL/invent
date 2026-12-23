<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProductMaster\InvDaysController;
use App\Models\AlibabaMetric;
use App\Models\AlibabaPricingPrice;
use App\Models\AlibabaSheetPrice;
use App\Models\AmazonDataView;
use App\Models\MarketplacePercentage;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Http\Controllers\Sales\AlibabaSalesController;
use App\Services\AlibabaApiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\StreamedResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
class AlibabaAnalyticsController extends Controller
{
    private const SYNC_CACHE = 'alibaba_analytics_api_sync';

    public function index(): View
    {
        $margin = MarketplacePercentage::takeHomeDecimalOrDefault(0.95, 'Alibaba');

        return view('market-places.alibaba_analytics', [
            'marginPercent' => round($margin * 100, 2),
        ]);
    }

    public function getColumnVisibility(): JsonResponse
    {
        $saved = Cache::get($this->columnVisibilityCacheKey(), []);

        return response()->json(is_array($saved) ? $saved : []);
    }

    public function setColumnVisibility(Request $request): JsonResponse
    {
        $visibility = $request->input('visibility', []);
        if (! is_array($visibility)) {
            $visibility = [];
        }
        $clean = [];
        foreach ($visibility as $field => $shown) {
            $key = trim((string) $field);
            if ($key === '' || strlen($key) > 80) {
                continue;
            }
            $clean[$key] = filter_var($shown, FILTER_VALIDATE_BOOLEAN);
        }
        Cache::put($this->columnVisibilityCacheKey(), $clean, now()->addDays(365));

        return response()->json(['success' => true]);
    }

    private function columnVisibilityCacheKey(): string
    {
        return 'alibaba_analytics_column_visibility_'.(auth()->id() ?? 'guest');
    }

    public function data(): JsonResponse
    {
        $sheetRows = AlibabaSheetPrice::query()
            ->orderBy('sku')
            ->orderBy('product_id')
            ->get();

        $namesByProduct = $this->productNamesByProductId($sheetRows->pluck('product_id')->filter()->all());
        // Product ids per stored sheet SKU, so a title-derived display SKU can never take another listing's identity.
        $sheetPidsBySku = [];
        foreach ($sheetRows as $row) {
            $sheetPidsBySku[strtoupper(trim((string) $row->sku))][trim((string) $row->product_id)] = true;
        }
        // Normalized product master SKUs: a SKU that product master already has is never renamed by a title / metrics hint.
        $pmKeys = [];
        foreach (ProductMaster::query()->whereNotNull('sku')->where('sku', '!=', '')->pluck('sku') as $pmSkuRaw) {
            $pmKeys[$this->stdKey((string) $pmSkuRaw)] = true;
        }
        $displaySkus = [];
        foreach ($sheetRows as $row) {
            $displaySkus[] = $this->listingDisplaySku((string) $row->sku, trim((string) $row->product_id), $namesByProduct[trim((string) $row->product_id)] ?? '', $sheetPidsBySku, $pmKeys);
        }
        $skus = array_values(array_unique(array_filter(array_merge(
            $sheetRows->pluck('sku')->filter()->all(),
            $displaySkus
        ))));
        // Product master first (normalized SKU), then everything else keys off the matched product master SKU too.
        // Product master drives the list: every child SKU is shown, Alibaba data is overlaid by normalized SKU.
        $allPmSkus = ProductMaster::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->whereRaw('UPPER(sku) NOT LIKE ?', ['%PARENT%'])
            ->pluck('sku')
            ->map(fn ($v) => trim((string) $v))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $pmByNorm = $this->productMasterByNormalizedSku(array_merge($skus, $allPmSkus));
        $pmSkus = [];
        foreach ($pmByNorm as $pmRow) {
            $pmSkus[] = (string) $pmRow->sku;
        }
        $lookupSkus = array_values(array_unique(array_merge($skus, $pmSkus, $allPmSkus)));
        $shopifyData = $lookupSkus === [] ? collect() : ShopifySku::mapByProductSkus($lookupSkus);
        $margin = MarketplacePercentage::takeHomeDecimalOrDefault(0.95, 'Alibaba');
        $l30 = app(AlibabaSalesController::class)->l30SkuTotals();
        $spriceBySku = $this->spriceBySku();
        $pushMetaBySku = $this->pushMetaBySku();
        $stdBySku = $this->amazonStdBySku($lookupSkus);
        $salesUsed = [];

        // Product master SKUs that already have an Alibaba listing (normalized SKU match).
        $listedPm = [];
        foreach ($sheetRows as $row) {
            $stored = trim((string) $row->sku);
            $disp = $this->listingDisplaySku($stored, trim((string) $row->product_id), $namesByProduct[trim((string) $row->product_id)] ?? '', $sheetPidsBySku, $pmKeys);
            $hit = $pmByNorm[$this->stdKey($disp)] ?? null;
            if ($hit === null && $disp === $stored) {
                $hit = $pmByNorm[$this->stdKey($stored)] ?? null;
            }
            if ($hit !== null) {
                $listedPm[$this->stdKey((string) $hit->sku)] = true;
            }
        }
        // Alibaba price / product id also live in alibaba_pricing_prices and alibaba_metrics (written by sync + import).
        // Used when the sheet row has no sku_price, or the SKU has no sheet row at all.
        [$fallbackPrice, $fallbackProductId] = $this->alibabaFallbackPrices();

        $listRows = $sheetRows->all();
        foreach ($allPmSkus as $pmSku) {
            if (! isset($listedPm[$this->stdKey($pmSku)])) {
                $k = $this->stdKey($pmSku);
                // Not in the Alibaba sheet: still shown, with price / product id from pricing or metrics when known.
                $fallbackPid = trim((string) ($fallbackProductId[$k] ?? ''));
                $listRows[] = (object) [
                    'sku' => $pmSku,
                    'product_id' => $fallbackPid,
                    'status' => null,
                    // A leftover Price with no product id is not a live Alibaba listing.
                    'sku_price' => $fallbackPid !== '' ? ($fallbackPrice[$k] ?? null) : null,
                    'soh' => null,
                    'inv_update' => null,
                    'from_sheet' => false,
                ];
            }
        }

        $children = [];
        foreach ($listRows as $row) {
            $storedSku = trim((string) $row->sku);
            $productId = trim((string) $row->product_id);
            $sku = $this->listingDisplaySku($storedSku, $productId, $namesByProduct[$productId] ?? '', $sheetPidsBySku, $pmKeys);
            $skuKey = strtoupper($sku);
            $pmExact = $pmByNorm[$this->stdKey($sku)] ?? null;
            $pm = $pmExact ?? $pmByNorm[$this->stdKey($storedSku)] ?? null;
            $shopify = $shopifyData->get($sku) ?? $shopifyData->get($storedSku)
                ?? ($pm ? $shopifyData->get((string) $pm->sku) : null);
            $inv = (int) ($shopify->inv ?? 0);
            $ovL30 = (int) ($shopify->quantity ?? 0);
            $dil = $inv > 0 ? round(($ovL30 / $inv) * 100, 2) : 0.0;
            $parent = trim((string) ($pm->parent ?? ''));
            $price = $row->sku_price !== null ? (float) $row->sku_price : 0.0;
            $fromSheet = $row instanceof AlibabaSheetPrice;
            if (! ($price > 0) && ! $fromSheet && $productId !== '') {
                // Display SKU only: a pack listing (… 2PCS) never borrows the single-unit price.
                $price = (float) ($fallbackPrice[$this->stdKey($sku)] ?? 0);
            }
            $lp = $pm ? (float) ($pm->unitLandedPrice() ?? 0) : 0.0;
            $bucket = $l30[$skuKey] ?? ['qty' => 0, 'sales' => 0.0];
            if ($skuKey !== '' && isset($salesUsed[$skuKey])) {
                $abL30 = 0;
                $sales = 0.0;
            } else {
                if ($skuKey !== '') {
                    $salesUsed[$skuKey] = true;
                }
                $abL30 = (int) ($bucket['qty'] ?? 0);
                $sales = round((float) ($bucket['sales'] ?? 0), 2);
            }
            $metrics = $this->priceMetrics($price, $lp, $margin);
            $sprice = (float) ($spriceBySku[$skuKey] ?? $spriceBySku[strtoupper($storedSku)] ?? 0);
            if ($sprice <= 0) {
                $sprice = 0.0;
            }
            $sMetrics = $sprice > 0 ? $this->priceMetrics($sprice, $lp, $margin) : ['gpft' => 0.0, 'roi' => 0.0];
            $cvr = $ovL30 > 0 ? round(($abL30 / $ovL30) * 100, 2) : 0.0;
            $image = $this->productImage($pm, $shopify);
            $pushMeta = $pushMetaBySku[$skuKey] ?? $pushMetaBySku[strtoupper($storedSku)] ?? [];

            $children[] = [
                'Parent' => $parent,
                'parent' => $parent,
                'sku' => $sku,
                '(Child) sku' => $sku,
                'image_path' => $image,
                'image' => $image,
                'product_id' => $productId,
                'not_listed' => $productId === '',
                'product_url' => $this->productPageUrl($productId),
                'status' => $row->status,
                'sku_price' => $row->sku_price !== null ? (float) $row->sku_price : null,
                'soh' => $row->soh !== null ? (int) $row->soh : null,
                'inv_update' => $row->inv_update,
                'INV' => $inv,
                'inv' => $inv,
                'L30' => $ovL30,
                'ov_l30' => $ovL30,
                'dil_percent' => $dil,
                'al30' => $abL30,
                'AB L30' => $abL30,
                'price' => $price,
                'gpft' => $metrics['gpft'],
                'groi' => $metrics['roi'],
                'GPFT%' => $metrics['gpft'],
                'ROI%' => $metrics['roi'],
                'profit' => $metrics['profit_each'],
                'sales' => $sales,
                'lp' => round($lp, 2),
                'ship' => $pm ? round($this->shipFromProductMaster($pm), 2) : 0.0,
                'sprice' => $sprice > 0 ? round($sprice, 2) : null,
                'SPRICE' => $sprice > 0 ? round($sprice, 2) : null,
                'sgpft' => $sMetrics['gpft'],
                'sgroi' => $sMetrics['roi'],
                'sroi' => $sMetrics['roi'],
                'snroi' => $sMetrics['roi'],
                'sngpft' => $sMetrics['gpft'],
                'SGPFT' => $sMetrics['gpft'],
                'SGROI' => $sMetrics['roi'],
                'SROI' => $sMetrics['roi'],
                'SNROI' => $sMetrics['roi'],
                'SNGPFT' => $sMetrics['gpft'],
                'has_custom_sprice' => $sprice > 0,
                // Amazon Std Prc for this exact SKU. Pack listings (… 2PCS) never borrow the single-unit Std.
                'STANDARD_PRICE' => $stdBySku[$this->stdKey($pmExact ? (string) $pmExact->sku : $sku)] ?? null,
                // Push meta written by the server auto push (alibaba:sprc-dil-auto-push).
                'SPRICE_STATUS' => $pushMeta['status'] ?? null,
                'SPRICE_STATUS_UPDATED_AT' => $pushMeta['status_at'] ?? null,
                'SPRICE_PUSHED_VALUE' => $pushMeta['pushed_value'] ?? null,
                'SPRICE_PUSHED_AT' => $pushMeta['pushed_at'] ?? null,
                'cvr' => $cvr,
                '_margin' => $margin,
                'is_parent' => false,
                'is_parent_summary' => false,
                'is_parent_row' => false,
            ];
        }

        // Why the last push failed, for the red X on Push Prc.
        $failedSkus = [];
        foreach ($children as $child) {
            if (strtolower((string) ($child['SPRICE_STATUS'] ?? '')) === 'error') {
                $failedSkus[] = (string) $child['sku'];
            }
        }
        if ($failedSkus !== []) {
            $pushErrors = \App\Support\AlibabaPushError::many($failedSkus);
            foreach ($children as &$child) {
                $hit = $pushErrors[strtoupper(trim((string) $child['sku']))] ?? null;
                if ($hit !== null) {
                    $child['PUSH_PRC_ERROR'] = $hit['message'];
                    $child['PUSH_PRC_ERROR_AT'] = $hit['at'];
                    // Dead product id / no category: retrying cannot fix it, so the page does not count it as a blue triangle.
                    $child['PUSH_PRC_BLOCKED'] = \App\Support\AlibabaPushError::isPermanentMessage($hit['message']);
                }
            }
            unset($child);
        }

        usort($children, function (array $a, array $b): int {
            $p = strcasecmp((string) $a['Parent'], (string) $b['Parent']);
            if ($p !== 0) {
                return $p;
            }
            $s = strcasecmp((string) $a['sku'], (string) $b['sku']);
            if ($s !== 0) {
                return $s;
            }

            return strcasecmp((string) $a['product_id'], (string) $b['product_id']);
        });

        $rows = collect(app(InvDaysController::class)->attachAgeDays($this->insertAlibabaParentRows($children)));
        // Stats cover Alibaba listings only; product master SKUs not yet listed are shown but not counted.
        $childRows = $rows->where(fn ($r) => empty($r['is_parent_summary']) && empty($r['not_listed']));

        $active = $childRows->where(fn ($r) => strcasecmp((string) ($r['status'] ?? ''), 'Active') === 0)->count();
        $bulk = $childRows->where(fn ($r) => strcasecmp((string) ($r['inv_update'] ?? ''), 'Bulk') === 0)->count();
        $manual = $childRows->where(fn ($r) => strcasecmp((string) ($r['inv_update'] ?? ''), 'Manual') === 0)->count();

        return response()->json([
            'message' => 'Data fetched successfully',
            'data' => $rows->values(),
            'stats' => [
                'total' => $childRows->count(),
                'active' => $active,
                'bulk' => $bulk,
                'manual' => $manual,
                'soh' => (int) $childRows->sum(fn ($r) => (int) ($r['soh'] ?? 0)),
                'inv' => (int) $childRows->sum(fn ($r) => (int) ($r['INV'] ?? 0)),
                'ov_l30' => (int) $childRows->sum(fn ($r) => (int) ($r['L30'] ?? 0)),
            ],
            'status' => 200,
        ]);
    }

    public function exportCsv(): StreamedResponse
    {
        $payload = $this->data()->getData(true);
        $rows = array_values(array_filter(
            $payload['data'] ?? [],
            fn ($row) => empty($row['is_parent_summary']) && empty($row['is_parent_row'])
        ));

        $filename = 'Alibaba_Analytics_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Parent', 'SKU', 'Link', 'INV', 'AL INV', 'OV L30', 'Dil%', 'AB L30',
                'Price', 'GPFT%', 'GROI%', 'S PRC', 'SGROI%', 'SGPFT%',
                'Profit', 'Sales', 'SNROI%', 'SNGPFT%', 'Product Id', 'Status',
            ]);

            foreach ($rows as $row) {
                $sprice = (float) ($row['SPRICE'] ?? $row['sprice'] ?? 0);
                fputcsv($out, [
                    $row['Parent'] ?? '',
                    $row['sku'] ?? '',
                    $row['product_url'] ?? '',
                    (int) ($row['INV'] ?? 0),
                    $row['soh'] === null || $row['soh'] === '' ? '' : (int) $row['soh'],
                    (int) ($row['L30'] ?? 0),
                    number_format((float) ($row['dil_percent'] ?? 0), 2, '.', ''),
                    (int) ($row['al30'] ?? 0),
                    number_format((float) ($row['price'] ?? 0), 2, '.', ''),
                    number_format((float) ($row['gpft'] ?? 0), 2, '.', ''),
                    number_format((float) ($row['groi'] ?? 0), 2, '.', ''),
                    $sprice > 0 ? number_format($sprice, 2, '.', '') : '',
                    $sprice > 0 ? number_format((float) ($row['sgroi'] ?? 0), 2, '.', '') : '',
                    $sprice > 0 ? number_format((float) ($row['sgpft'] ?? 0), 2, '.', '') : '',
                    number_format((float) ($row['profit'] ?? 0), 2, '.', ''),
                    number_format((float) ($row['sales'] ?? 0), 2, '.', ''),
                    $sprice > 0 ? number_format((float) ($row['snroi'] ?? 0), 2, '.', '') : '',
                    $sprice > 0 ? number_format((float) ($row['sngpft'] ?? 0), 2, '.', '') : '',
                    $row['product_id'] ?? '',
                    $row['status'] ?? '',
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function saveSprice(Request $request): JsonResponse
    {
        if (! Schema::hasTable('alibaba_pricing_prices') || ! Schema::hasColumn('alibaba_pricing_prices', 'sprice')) {
            return response()->json([
                'success' => false,
                'message' => 'S PRC column is missing. Run the Alibaba sprice migration.',
            ], 500);
        }

        if ($request->filled('sku') && ! $request->has('updates')) {
            $request->merge([
                'updates' => [[
                    'sku' => $request->input('sku'),
                    'sprice' => $request->input('sprice'),
                ]],
            ]);
        }

        $validated = $request->validate([
            'updates' => 'required|array|min:1',
            'updates.*.sku' => 'required|string|max:255',
            'updates.*.sprice' => 'nullable|numeric',
        ]);

        $saved = 0;
        DB::transaction(function () use ($validated, &$saved): void {
            foreach ($validated['updates'] as $update) {
                $sku = trim((string) ($update['sku'] ?? ''));
                if ($sku === '' || stripos($sku, 'PARENT') === 0) {
                    continue;
                }
                $raw = $update['sprice'] ?? null;
                $sprice = ($raw === null || $raw === '') ? null : round((float) $raw, 2);
                if ($sprice !== null && $sprice <= 0) {
                    $sprice = null;
                }
                AlibabaPricingPrice::updateOrCreate(
                    ['sku' => $sku],
                    ['sprice' => $sprice]
                );
                $saved++;
            }
        });

        return response()->json([
            'success' => true,
            'updated' => $saved,
            'message' => "Saved S PRC for {$saved} SKU(s)",
        ]);
    }

    /** Day boundary for the once-a-day page push (same timezone as the other Alibaba schedules). */
    public const DAILY_PUSH_TIMEZONE = 'Asia/Kolkata';

    /**
     * Once-a-day gate for the push that starts when /alibaba-analytics is opened.
     * The first page open of the day gets allowed = true and takes the slot; every later open that day gets false.
     * The manual "Push now" button does not use this gate.
     */
    public function claimDailyPush(): JsonResponse
    {
        $now = now(self::DAILY_PUSH_TIMEZONE);
        $key = 'alibaba:page-push-claimed:'.$now->toDateString();
        $claimed = Cache::add($key, $now->toDateTimeString(), $now->copy()->endOfDay()->addMinutes(5));

        return response()->json([
            'success' => true,
            'allowed' => (bool) $claimed,
            'date' => $now->toDateString(),
            'claimed_at' => $claimed ? $now->toDateTimeString() : (string) Cache::get($key, ''),
        ]);
    }

    public function pushPrice(Request $request, AlibabaApiService $api): JsonResponse
    {
        if (empty(config('services.alibaba.access_token'))) {
            return response()->json([
                'success' => false,
                'message' => 'ALIBABA_ACCESS_TOKEN is missing in .env.',
            ], 422);
        }

        $updates = $request->input('updates');
        if (! is_array($updates) || $updates === []) {
            $updates = [[
                'sku' => $request->input('sku'),
                'price' => $request->input('price', $request->input('sprice')),
            ]];
        }

        @set_time_limit(180);

        $pushed = 0;
        $failed = 0;
        $results = [];
        $lastPrice = null;
        $lastSku = '';

        foreach ($updates as $update) {
            if (! is_array($update)) {
                continue;
            }
            $sku = trim((string) ($update['sku'] ?? ''));
            $price = round((float) ($update['price'] ?? $update['sprice'] ?? 0), 2);
            if ($sku === '' || stripos($sku, 'PARENT') === 0) {
                $failed++;
                $results[] = ['sku' => $sku, 'success' => false, 'message' => 'SKU is required.'];
                continue;
            }
            if ($price < 0.01) {
                $failed++;
                $results[] = ['sku' => $sku, 'success' => false, 'message' => 'Price must be greater than 0.'];
                continue;
            }

            // The listing(s) to push to. An explicit product id (the push job sends one per listing) pushes that listing
            // only. Without one, every Alibaba listing of the SKU gets the price: the SKU alone used to resolve to ONE
            // product, so a SKU live on two products kept the other at its old price (blue badge for ever).
            $explicitPid = trim((string) ($update['product_id'] ?? ''));
            if ($explicitPid !== '') {
                if (! $this->isKnownAlibabaProductId($explicitPid)) {
                    $failed++;
                    $results[] = ['sku' => $sku, 'success' => false, 'product_id' => $explicitPid, 'message' => 'Unknown Alibaba product id for this SKU.'];
                    continue;
                }
                $productIds = [$explicitPid];
            } else {
                $productIds = $this->productIdsForPushSku($sku);
            }
            if ($productIds === []) {
                $failed++;
                $results[] = ['sku' => $sku, 'success' => false, 'message' => 'No Alibaba product id for this SKU.'];
                continue;
            }

            foreach ($productIds as $productId) {
                $result = $api->pushListedPrice($productId, $price, $sku);
                if (empty($result['success'])) {
                    $failed++;
                    $results[] = [
                        'sku' => $sku,
                        'success' => false,
                        'product_id' => $productId,
                        'message' => (string) ($result['message'] ?? 'Alibaba price update failed.'),
                    ];
                    continue;
                }

                // Alibaba reviews listing changes, so the Price column is not overwritten here. A live pull / sync does it.
                $pushed++;
                $lastPrice = $price;
                $lastSku = $sku;
                $results[] = [
                    'sku' => $sku,
                    'success' => true,
                    'product_id' => $productId,
                    'price' => $price,
                ];
            }
        }

        if ($pushed === 0) {
            $message = (string) ($results[0]['message'] ?? 'No Alibaba prices were pushed.');

            return response()->json([
                'success' => false,
                'message' => $message,
                'pushed' => 0,
                'failed' => $failed,
                'results' => $results,
            ], 422);
        }

        return response()->json([
            'success' => $failed === 0,
            'message' => $failed === 0
                ? 'Pushed $'.number_format((float) $lastPrice, 2).' to Alibaba for '.$lastSku.'.'
                : "Pushed {$pushed} Alibaba price(s); {$failed} failed.",
            'sku' => $lastSku,
            'price' => $lastPrice,
            'pushed' => $pushed,
            'failed' => $failed,
            'results' => $results,
        ], $failed === 0 ? 200 : 422);
    }

    /** A product id the app already knows (sheet or metrics): keeps a pasted id from pushing to a foreign listing. */
    protected function isKnownAlibabaProductId(string $productId): bool
    {
        if (AlibabaSheetPrice::query()->where('product_id', $productId)->exists()) {
            return true;
        }

        return Schema::hasTable('alibaba_metrics')
            && AlibabaMetric::query()->where('product_id', $productId)->exists();
    }

    /**
     * Every Alibaba product id a SKU's price goes to. All listings whose sheet SKU is exactly this SKU; otherwise the one
     * product sheetRowForPushSku() resolves (pack-suffix match), then the metrics row. Same single product as before
     * for a SKU that is on one listing.
     *
     * @return list<string>
     */
    protected function productIdsForPushSku(string $sku): array
    {
        $want = strtoupper(trim($sku));
        $exact = AlibabaSheetPrice::query()
            ->whereRaw('UPPER(TRIM(sku)) = ?', [$want])
            ->pluck('product_id')
            ->map(fn ($p) => trim((string) $p))
            ->filter(fn ($p) => $p !== '')
            ->unique()
            ->values()
            ->all();
        if ($exact !== []) {
            return $exact;
        }

        $sheet = $this->sheetRowForPushSku($sku);
        $productId = $sheet ? trim((string) $sheet->product_id) : '';
        if ($productId === '' && Schema::hasTable('alibaba_metrics')) {
            $productId = trim((string) AlibabaMetric::query()
                ->whereRaw('UPPER(TRIM(sku)) = ?', [$want])
                ->value('product_id'));
        }

        return $productId === '' ? [] : [$productId];
    }

    protected function sheetRowForPushSku(string $sku): ?AlibabaSheetPrice
    {
        $want = strtoupper(trim($sku));
        $stripped = strtoupper(trim((string) preg_replace('/\s+\d+\s*PCS$/i', '', $want)));
        $rows = AlibabaSheetPrice::query()
            ->where(function ($query) use ($want, $stripped): void {
                $query->whereRaw('UPPER(TRIM(sku)) = ?', [$want]);
                if ($stripped !== '' && $stripped !== $want) {
                    $query->orWhereRaw('UPPER(TRIM(sku)) = ?', [$stripped]);
                }
            })
            ->get();
        if ($rows->count() === 1) {
            return $rows->first();
        }

        $exact = $rows->filter(fn (AlibabaSheetPrice $row): bool => strtoupper(trim((string) $row->sku)) === $want)->values();

        return $exact->count() === 1 ? $exact->first() : null;
    }

    /**
     * @return array<string, float>
     */
    protected function spriceBySku(): array
    {
        if (! Schema::hasTable('alibaba_pricing_prices') || ! Schema::hasColumn('alibaba_pricing_prices', 'sprice')) {
            return [];
        }

        $map = [];
        foreach (AlibabaPricingPrice::query()->whereNotNull('sprice')->get(['sku', 'sprice']) as $row) {
            $key = strtoupper(trim((string) $row->sku));
            $value = (float) $row->sprice;
            if ($key === '' || $value <= 0) {
                continue;
            }
            $map[$key] = $value;
        }

        return $map;
    }

    /**
     * Last push meta per SKU (empty until the push-meta migration has run).
     *
     * @return array<string, array{status:?string,status_at:?string,pushed_value:?float,pushed_at:?string}>
     */
    protected function pushMetaBySku(): array
    {
        if (! Schema::hasTable('alibaba_pricing_prices') || ! Schema::hasColumn('alibaba_pricing_prices', 'sprice_pushed_at')) {
            return [];
        }

        $map = [];
        foreach (AlibabaPricingPrice::query()
            ->where(function ($q) {
                $q->whereNotNull('sprice_status')->orWhereNotNull('sprice_pushed_at');
            })
            ->get(['sku', 'sprice_status', 'sprice_status_at', 'sprice_pushed_value', 'sprice_pushed_at']) as $row) {
            $key = strtoupper(trim((string) $row->sku));
            if ($key === '') {
                continue;
            }
            $map[$key] = [
                'status' => $row->sprice_status,
                'status_at' => $row->sprice_status_at ? (string) $row->sprice_status_at : null,
                'pushed_value' => $row->sprice_pushed_value !== null ? (float) $row->sprice_pushed_value : null,
                'pushed_at' => $row->sprice_pushed_at ? (string) $row->sprice_pushed_at : null,
            ];
        }

        return $map;
    }

    /**
     * Amazon STANDARD_PRICE by upper-case SKU, only for the SKUs on this page.
     *
     * @param  list<string>  $skus
     * @return array<string, float>
     */
    protected function amazonStdBySku(array $skus): array
    {
        $wanted = [];
        foreach ($skus as $s) {
            $k = $this->stdKey((string) $s);
            if ($k !== '') {
                $wanted[$k] = (string) $s;
            }
        }
        if ($wanted === []) {
            return [];
        }

        // Key by whitespace-collapsed upper-case SKU so double spaces / NBSP in either table still match.
        $all = [];
        try {
            $rows = DB::table('amazon_data_view')
                ->select('sku')
                ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(value, '$.STANDARD_PRICE')) as std_price")
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->get();
            foreach ($rows as $row) {
                if (is_numeric($row->std_price ?? null) && (float) $row->std_price > 0) {
                    $all[$this->stdKey((string) $row->sku)] = round((float) $row->std_price, 2);
                }
            }
        } catch (\Throwable $e) {
            foreach (array_chunk(array_values($wanted), 400) as $chunk) {
                AmazonDataView::query()
                    ->whereRaw('UPPER(TRIM(sku)) IN ('.implode(',', array_fill(0, count($chunk), '?')).')', array_map('strtoupper', array_map('trim', $chunk)))
                    ->get(['sku', 'value'])
                    ->each(function ($row) use (&$all) {
                        $val = is_array($row->value)
                            ? $row->value
                            : (json_decode((string) ($row->value ?? ''), true) ?: []);
                        $std = is_array($val) ? ($val['STANDARD_PRICE'] ?? null) : null;
                        if (is_numeric($std) && (float) $std > 0) {
                            $all[$this->stdKey((string) $row->sku)] = round((float) $std, 2);
                        }
                    });
            }
        }

        $out = [];
        $missing = [];
        foreach ($wanted as $k => $raw) {
            if (isset($all[$k])) {
                $out[$k] = $all[$k];
            } else {
                $missing[$k] = $raw;
            }
        }

        // No Std Prc of its own: inherit from the Sku Link LMP group (same as /doba-tabulator, /tiktok-pricing).
        if ($missing !== []) {
            try {
                $groups = app(\App\Services\LmpSkuGroupService::class);
                $groups->prepareForSkus(array_values($wanted));
                foreach ($missing as $k => $raw) {
                    foreach ($groups->groupContaining($raw) as $member) {
                        $mk = $this->stdKey((string) $member);
                        if (isset($all[$mk])) {
                            $out[$k] = $all[$mk];
                            break;
                        }
                    }
                }
            } catch (\Throwable $e) {
                // keep exact matches only
            }
        }

        return $out;
    }

    /**
     * Alibaba listing price / product id by normalized SKU from alibaba_pricing_prices and alibaba_metrics.
     *
     * @return array{0: array<string, float>, 1: array<string, string>}
     */
    protected function alibabaFallbackPrices(): array
    {
        $prices = [];
        $productIds = [];
        try {
            if (Schema::hasTable('alibaba_pricing_prices')) {
                foreach (AlibabaPricingPrice::query()->whereNotNull('price')->where('price', '>', 0)->get(['sku', 'price']) as $r) {
                    $k = $this->stdKey((string) $r->sku);
                    if ($k !== '') {
                        $prices[$k] = (float) $r->price;
                    }
                }
            }
            if (Schema::hasTable('alibaba_metrics')) {
                foreach (AlibabaMetric::query()->whereNotNull('sku')->get(['sku', 'product_id', 'price']) as $r) {
                    $k = $this->stdKey((string) $r->sku);
                    if ($k === '') {
                        continue;
                    }
                    if (! isset($prices[$k]) && $r->price !== null && (float) $r->price > 0) {
                        $prices[$k] = (float) $r->price;
                    }
                    $pid = trim((string) ($r->product_id ?? ''));
                    if ($pid !== '' && ! isset($productIds[$k])) {
                        $productIds[$k] = $pid;
                    }
                }
            }
        } catch (\Throwable $e) {
            // keep whatever was loaded
        }

        return [$prices, $productIds];
    }

    /** Ship cost for one unit from product_master Values.ship (case-insensitive key). */
    protected function shipFromProductMaster(ProductMaster $pm): float
    {
        foreach ($this->productValues($pm) as $k => $v) {
            if (strtolower((string) $k) === 'ship' && is_numeric($v)) {
                return (float) $v;
            }
        }

        return 0.0;
    }

    protected function stdKey(string $sku): string
    {
        return ShopifySku::normalizeSkuForShopifyLookup($sku);
    }

    public function sync(Request $request, AlibabaApiService $api): JsonResponse
    {
        @set_time_limit(180);

        $page = max(1, (int) $request->input('page', 1));
        $result = $this->syncApiPage($api, $page, $request->boolean('reset') || $page === 1);
        $status = ! empty($result['success']) ? 200 : 422;

        return response()->json($result, $status);
    }

    /**
     * One page of /alibaba/icbu/product/list plus product detail. Used by the page and the scheduler.
     *
     * @return array{success: bool, message: string, page: int, page_size?: int, saved?: int, total_item?: int|null, synced?: int, done: bool}
     */
    public function syncApiPage(AlibabaApiService $api, int $page, bool $reset): array
    {
        $page = max(1, $page);
        $pageSize = 8;
        if ($reset || $page === 1) {
            Cache::put(self::SYNC_CACHE, ['ids' => [], 'listed_ids' => [], 'skus' => [], 'first_id' => ''], now()->addHours(6));
        }

        $list = $api->listIcbuProducts($page, $pageSize);
        if (empty($list['success'])) {
            return [
                'success' => false,
                'message' => $list['message'] ?? 'Alibaba product list failed.',
                'page' => $page,
                'done' => true,
            ];
        }
        // Alibaba sometimes answers one page with no products while later pages still have listings.
        for ($try = 0; $try < 3 && ($list['products'] ?? []) === []; $try++) {
            usleep(400000);
            $list = $api->listIcbuProducts($page, $pageSize);
            if (empty($list['success'])) {
                break;
            }
        }

        $state = Cache::get(self::SYNC_CACHE, ['ids' => [], 'listed_ids' => [], 'skus' => [], 'first_id' => '']);
        $ids = is_array($state['ids'] ?? null) ? $state['ids'] : [];
        $listedIds = is_array($state['listed_ids'] ?? null) ? $state['listed_ids'] : [];
        $skusByProduct = is_array($state['skus'] ?? null) ? $state['skus'] : [];
        $saved = 0;
        $pageFirstId = '';

        foreach ($list['products'] as $brief) {
            if (! is_array($brief)) {
                continue;
            }
            $productId = trim((string) ($brief['id'] ?? $brief['product_id'] ?? ''));
            if ($productId === '') {
                continue;
            }
            if ($pageFirstId === '') {
                $pageFirstId = $productId;
            }
            // Keep every live product id, even when this page could not read a SKU. Deleting those
            // rows is what dropped FOB listings (no SKU code) and left Price stuck on a stale value.
            $listedIds[] = $productId;
            $rows = $api->icbuAnalyticsRows($productId);
            if ($rows === []) {
                continue;
            }

            foreach ($rows as $row) {
                AlibabaSheetPrice::updateOrCreate(
                    [
                        'product_id' => $row['product_id'],
                        'sku' => $row['sku'],
                    ],
                    [
                        'status' => $row['status'],
                        'sku_price' => $row['sku_price'],
                        'soh' => $row['soh'],
                        'inv_update' => null,
                    ]
                );

                if (Schema::hasTable('alibaba_metrics')) {
                    AlibabaMetric::updateOrCreate(
                        ['sku' => $row['sku']],
                        array_filter([
                            'product_id' => $row['product_id'],
                            'price' => $row['sku_price'],
                        ], static fn ($value) => $value !== null)
                    );
                }
                if (Schema::hasTable('alibaba_pricing_prices') && $row['sku_price'] !== null) {
                    AlibabaPricingPrice::updateOrCreate(
                        ['sku' => $row['sku']],
                        array_filter([
                            'price' => $row['sku_price'],
                            'ab_stock' => $row['soh'],
                        ], static fn ($value) => $value !== null)
                    );
                }

                $skusByProduct[$row['product_id']][$row['sku']] = true;
                $saved++;
            }

            $ids[] = $productId;
        }

        $ids = array_values(array_unique(array_filter($ids)));
        $listedIds = array_values(array_unique(array_filter($listedIds)));
        $total = $list['total_item'];
        $fetched = count($list['products'] ?? []);
        $seen = count($listedIds);
        $totalN = is_numeric($total) ? (int) $total : 0;
        // Alibaba can return a short or empty page while more products remain. Keep going until the
        // catalog count is reached, the last page repeats, or an empty page arrives after a full catalog.
        $repeated = $pageFirstId !== '' && $pageFirstId === (string) ($state['first_id'] ?? '') && $page > 1;
        $catalogComplete = $totalN > 0 && $seen >= $totalN;
        $done = $repeated || $catalogComplete || ($fetched === 0 && ($totalN === 0 || $seen >= (int) floor($totalN * 0.95)));

        if ($done && $listedIds !== [] && ($totalN === 0 || $seen >= (int) floor($totalN * 0.95))) {
            AlibabaSheetPrice::query()->whereNotIn('product_id', $listedIds)->delete();
            foreach ($skusByProduct as $seenProductId => $seenSkus) {
                $keep = array_keys(is_array($seenSkus) ? $seenSkus : []);
                if ($keep === []) {
                    continue;
                }
                AlibabaSheetPrice::query()
                    ->where('product_id', $seenProductId)
                    ->whereNotIn('sku', $keep)
                    ->delete();
            }
            $this->clearResolvedMissingProductIdErrors();
        }

        Cache::put(self::SYNC_CACHE, [
            'ids' => $ids,
            'listed_ids' => $listedIds,
            'skus' => $skusByProduct,
            'first_id' => $pageFirstId !== '' ? $pageFirstId : (string) ($state['first_id'] ?? ''),
        ], now()->addHours(6));

        return [
            'success' => true,
            'page' => $page,
            'page_size' => $pageSize,
            'saved' => $saved,
            'total_item' => $total,
            'synced' => count($listedIds),
            'done' => $done,
            'message' => $done
                ? 'Loaded '.count($listedIds).' products from the Alibaba API.'
                : 'API page '.$page.' saved '.$saved.' product(s).',
        ];
    }

    /**
     * @param  array<int, mixed>  $productIds
     * @return array<string, string>
     */
    protected function productNamesByProductId(array $productIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            fn ($id) => trim((string) $id),
            $productIds
        ))));
        if ($ids === [] || ! Schema::hasTable('alibaba_metrics')) {
            return [];
        }

        $names = [];
        foreach (AlibabaMetric::query()->whereIn('product_id', $ids)->get(['product_id', 'sku', 'product_name']) as $metric) {
            $id = trim((string) $metric->product_id);
            $text = trim((string) ($metric->product_name ?? ''));
            $sku = trim((string) ($metric->sku ?? ''));
            $names[$id] = trim($text.' '.$sku);
        }

        return $names;
    }

    /** After a full catalog sync, drop "No Alibaba product id" on SKUs that are listed again. */
    protected function clearResolvedMissingProductIdErrors(): void
    {
        if (! Schema::hasTable('alibaba_pricing_prices') || ! Schema::hasColumn('alibaba_pricing_prices', 'sprice_error')) {
            return;
        }
        $listed = [];
        foreach (AlibabaSheetPrice::query()->whereNotNull('sku')->pluck('sku') as $sku) {
            $key = strtoupper(trim((string) $sku));
            if ($key !== '') {
                $listed[$key] = true;
            }
        }
        if ($listed === []) {
            return;
        }
        foreach (AlibabaPricingPrice::query()->whereNotNull('sprice_error')->where('sprice_error', '!=', '')->get(['sku', 'sprice_error']) as $row) {
            $message = (string) $row->sprice_error;
            if (stripos($message, 'No Alibaba product id') === false) {
                continue;
            }
            $key = strtoupper(trim((string) $row->sku));
            if ($key !== '' && isset($listed[$key])) {
                \App\Support\AlibabaPushError::forget((string) $row->sku);
            }
        }
    }

    protected function productPageUrl(string $productId): ?string
    {
        $productId = trim($productId);
        if ($productId === '' || preg_match('/^\d+$/', $productId) !== 1) {
            return null;
        }

        return 'https://www.alibaba.com/product-detail/x_'.$productId.'.html';
    }

    /**
     * The SKU the page (and so the S PRC rule and the push job) uses for one listing: the stored sheet SKU plus the pack
     * size read from the product title. That title suffix can turn "GS EL" into "GS EL 6PCS", which is ANOTHER listing's
     * own SKU (product …43390518). The listing then borrowed that SKU's S PRC and was pushed the wrong price, and
     * flipped back and forth as the title text changed. A suffixed SKU that is already the stored SKU of a different
     * Alibaba product is never used: the listing keeps its stored SKU.
     *
     * @param  array<string, array<string, bool>>  $sheetPidsBySku  UPPER(TRIM(sku)) => [product_id => true] over the sheet
     */
    protected function listingDisplaySku(string $stored, string $productId, string $hint, array $sheetPidsBySku, array $pmKeys = []): string
    {
        $stored = trim($stored);
        $display = $this->skuWithPieceCount($stored, $hint);
        if ($display === $stored) {
            return $display;
        }
        // The stored SKU is already a product master SKU while the suffixed one is not (DM E9 BLU vs DM E9 BLU 9PCS): the
        // suffix only came from the hint text (e.g. a stale alibaba_metrics row "… 9PCS" for the same product), so the page
        // would show a SKU that product master does not have and add a second, unmatched row. Product master wins.
        if ($pmKeys !== [] && isset($pmKeys[$this->stdKey($stored)]) && ! isset($pmKeys[$this->stdKey($display)])) {
            return $stored;
        }
        $owners = $sheetPidsBySku[strtoupper($display)] ?? [];
        if ($owners !== [] && ! isset($owners[trim($productId)])) {
            return $stored;
        }

        return $display;
    }

    protected function skuWithPieceCount(string $sku, string $hint): string
    {
        $sku = trim($sku);
        if ($sku === '' || preg_match('/\b\d+\s*pcs?\b/i', $sku) === 1) {
            return $sku;
        }
        if (preg_match('/\b(\d+)\s*(?:pcs?|pieces?)\b/i', $hint, $match) !== 1) {
            return $sku;
        }

        return trim($sku.' '.$match[1].'PCS');
    }

    /**
     * Unit profit = (price × Alibaba margin) − LP. Ship is not subtracted.
     *
     * @return array{profit_each: float, gpft: float, roi: float}
     */
    protected function priceMetrics(float $price, float $lp, float $margin): array
    {
        $profitEach = ($price * $margin) - $lp;

        return [
            'profit_each' => round($profitEach, 2),
            'gpft' => $price > 0 ? round(($profitEach / $price) * 100, 2) : 0.0,
            'roi' => $lp > 0 ? round(($profitEach / $lp) * 100, 2) : 0.0,
        ];
    }

    protected function productImage(?ProductMaster $pm, mixed $shopify): ?string
    {
        $shopifyImage = is_object($shopify) ? ($shopify->image_src ?? null) : null;
        if (is_string($shopifyImage) && trim($shopifyImage) !== '') {
            return $shopifyImage;
        }
        if (! $pm) {
            return null;
        }
        $values = $this->productValues($pm);
        $path = $values['image_path'] ?? ($pm->image_path ?? null);

        return is_string($path) && trim($path) !== '' ? $path : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function productValues(ProductMaster $pm): array
    {
        $values = is_array($pm->Values)
            ? $pm->Values
            : (is_string($pm->Values) ? json_decode($pm->Values, true) : []);

        return is_array($values) ? $values : [];
    }

    /**
     * @param  array<int, string>  $skus
     * @return array<string, ProductMaster>
     */
    protected function productMasterByNormalizedSku(array $skus): array
    {
        $wanted = [];
        foreach ($skus as $s) {
            $raw = trim((string) $s);
            if ($raw !== '') {
                $wanted[$this->stdKey($raw)] = $raw;
            }
        }
        if ($wanted === []) {
            return [];
        }

        // Normalized (NBSP / hyphen / spacing / case) match against product_master.sku, compact form as the last resort.
        $byNorm = [];
        $byCompact = [];
        foreach (ProductMaster::query()->whereNotNull('sku')->where('sku', '!=', '')->pluck('sku') as $pmSku) {
            $pmSku = (string) $pmSku;
            $byNorm[$this->stdKey($pmSku)] ??= $pmSku;
            $c = ShopifySku::compactSkuForLookup($pmSku);
            if ($c !== '') {
                $byCompact[$c] ??= $pmSku;
            }
        }

        $resolved = [];
        foreach ($wanted as $key => $raw) {
            $hit = $byNorm[$key] ?? null;
            if ($hit === null) {
                $c = ShopifySku::compactSkuForLookup($raw);
                $hit = $c !== '' ? ($byCompact[$c] ?? null) : null;
            }
            if ($hit !== null) {
                $resolved[$key] = $hit;
            }
        }
        if ($resolved === []) {
            return [];
        }

        $models = [];
        foreach (array_chunk(array_values(array_unique($resolved)), 400) as $chunk) {
            ProductMaster::query()->whereIn('sku', $chunk)->get()->each(function (ProductMaster $pm) use (&$models) {
                $models[(string) $pm->sku] ??= $pm;
            });
        }

        $map = [];
        foreach ($resolved as $key => $pmSku) {
            if (isset($models[$pmSku])) {
                $map[$key] = $models[$pmSku];
            }
        }

        return $map;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    protected function insertAlibabaParentRows(array $rows): array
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
                    $result[] = $this->buildAlibabaParentRow((string) $currentParent, $group);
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
                    $result[] = $this->buildAlibabaParentRow((string) $currentParent, $group);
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
            $result[] = $this->buildAlibabaParentRow((string) $currentParent, $group);
        }

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $childRows
     * @return array<string, mixed>
     */
    protected function buildAlibabaParentRow(string $parentName, array $childRows): array
    {
        $sumInv = 0;
        $sumOvL30 = 0;
        $sumSoh = 0;
        $sumAbL30 = 0;
        $sumSales = 0.0;
        $seenSku = [];

        foreach ($childRows as $row) {
            $skuKey = strtoupper(trim((string) ($row['sku'] ?? '')));
            if ($skuKey !== '' && isset($seenSku[$skuKey])) {
                $sumSoh += (int) ($row['soh'] ?? 0);
                continue;
            }
            if ($skuKey !== '') {
                $seenSku[$skuKey] = true;
            }
            $sumInv += (int) ($row['INV'] ?? 0);
            $sumOvL30 += (int) ($row['L30'] ?? 0);
            $sumSoh += (int) ($row['soh'] ?? 0);
            $sumAbL30 += (int) ($row['al30'] ?? 0);
            $sumSales += (float) ($row['sales'] ?? 0);
        }

        $dil = $sumInv > 0 ? round(($sumOvL30 / $sumInv) * 100, 2) : 0.0;
        $key = 'PARENT '.$parentName;

        return [
            'Parent' => $key,
            'parent' => $parentName,
            'sku' => $key,
            '(Child) sku' => $key,
            'image_path' => null,
            'image' => null,
            'product_id' => '',
            'product_url' => null,
            'status' => '',
            'sku_price' => null,
            'soh' => $sumSoh,
            'inv_update' => '',
            'INV' => $sumInv,
            'inv' => $sumInv,
            'L30' => $sumOvL30,
            'ov_l30' => $sumOvL30,
            'dil_percent' => $dil,
            'al30' => $sumAbL30,
            'AB L30' => $sumAbL30,
            'price' => null,
            'gpft' => null,
            'groi' => null,
            'GPFT%' => null,
            'ROI%' => null,
            'profit' => null,
            'sales' => round($sumSales, 2),
            'lp' => null,
            'sprice' => null,
            'SPRICE' => null,
            'sgpft' => null,
            'sgroi' => null,
            'sroi' => null,
            'snroi' => null,
            'sngpft' => null,
            'cvr' => 0,
            'is_parent' => true,
            'is_parent_summary' => true,
            'is_parent_row' => true,
        ];
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, skipped: int, error: string|null}
     */
    public function parseSheetFile(string $path, string $originalName = ''): array
    {
        $extension = strtolower(pathinfo($originalName !== '' ? $originalName : $path, PATHINFO_EXTENSION));
        $matrix = [];

        if (in_array($extension, ['xlsx', 'xls'], true)) {
            $spreadsheet = IOFactory::load($path);
            $matrix = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        } else {
            $contents = @file_get_contents($path);
            if ($contents === false) {
                return ['rows' => [], 'skipped' => 0, 'error' => 'Could not read the uploaded file.'];
            }
            $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
            $lines = preg_split('/\r\n|\r|\n/', $contents) ?: [];
            $first = $lines[0] ?? '';
            $delimiter = (substr_count($first, "\t") >= 2) ? "\t" : ',';
            foreach ($lines as $line) {
                if (trim((string) $line) === '') {
                    continue;
                }
                $matrix[] = str_getcsv($line, $delimiter);
            }
        }

        if ($matrix === []) {
            return ['rows' => [], 'skipped' => 0, 'error' => 'File is empty.'];
        }

        $headerRow = array_shift($matrix);
        $indexes = $this->resolveColumnIndexes($headerRow);
        if ($indexes['product_id'] === null || $indexes['sku'] === null) {
            $seen = implode(', ', array_slice(array_map(fn ($h) => $this->normalizeHeader((string) $h), $headerRow), 0, 12));

            return [
                'rows' => [],
                'skipped' => 0,
                'error' => 'Could not find Product Id and SKU columns. Expected: Product Id, SKU, Status, SKU Price.1, SOH, Inv Update. Seen: [' . $seen . '].',
            ];
        }

        $rows = [];
        $skipped = 0;
        foreach ($matrix as $row) {
            $productId = trim((string) ($row[$indexes['product_id']] ?? ''));
            $sku = (string) ($row[$indexes['sku']] ?? '');
            $sku = trim($sku);
            if ($productId === '' || $sku === '') {
                $skipped++;
                continue;
            }

            $rows[] = [
                'product_id' => $productId,
                'sku' => $sku,
                'status' => $this->nullableString($row[$indexes['status']] ?? null),
                'sku_price' => $this->nullablePrice($row[$indexes['sku_price']] ?? null),
                'soh' => $this->nullableInt($row[$indexes['soh']] ?? null),
                'inv_update' => $this->nullableString($row[$indexes['inv_update']] ?? null),
            ];
        }

        return ['rows' => $rows, 'skipped' => $skipped, 'error' => null];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function upsertSheetRows(array $rows): int
    {
        $saved = 0;

        foreach ($rows as $row) {
            $productId = trim((string) ($row['product_id'] ?? ''));
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($productId === '' || $sku === '') {
                continue;
            }

            AlibabaSheetPrice::updateOrCreate(
                [
                    'product_id' => $productId,
                    'sku' => $sku,
                ],
                [
                    'status' => $row['status'] ?? null,
                    'sku_price' => $row['sku_price'] ?? null,
                    'soh' => $row['soh'] ?? null,
                    'inv_update' => $row['inv_update'] ?? null,
                ]
            );

            if (Schema::hasTable('alibaba_pricing_prices')) {
                $pricing = AlibabaPricingPrice::query()
                    ->where('sku', $sku)
                    ->orWhereRaw('UPPER(sku) = ?', [strtoupper($sku)])
                    ->first();
                if ($pricing) {
                    $pricing->fill([
                        'price' => $row['sku_price'] ?? null,
                        'ab_stock' => $row['soh'] ?? null,
                    ])->save();
                } else {
                    AlibabaPricingPrice::create([
                        'sku' => $sku,
                        'price' => $row['sku_price'] ?? null,
                        'ab_stock' => $row['soh'] ?? null,
                    ]);
                }
            }

            if (Schema::hasTable('alibaba_metrics')) {
                $metric = AlibabaMetric::query()
                    ->where('product_id', $productId)
                    ->where(function ($q) use ($sku) {
                        $q->where('sku', $sku)->orWhereRaw('UPPER(sku) = ?', [strtoupper($sku)]);
                    })
                    ->first();
                if ($metric) {
                    $metric->fill(['sku' => $sku, 'price' => $row['sku_price'] ?? null])->save();
                } else {
                    AlibabaMetric::create([
                        'product_id' => $productId,
                        'sku' => $sku,
                        'price' => $row['sku_price'] ?? null,
                    ]);
                }
            }

            $saved++;
        }

        return $saved;
    }

    /**
     * @param  array<int, mixed>  $headerRow
     * @return array{product_id: int|null, sku: int|null, status: int|null, sku_price: int|null, soh: int|null, inv_update: int|null}
     */
    protected function resolveColumnIndexes(array $headerRow): array
    {
        $indexes = [
            'product_id' => null,
            'sku' => null,
            'status' => null,
            'sku_price' => null,
            'soh' => null,
            'inv_update' => null,
        ];

        foreach ($headerRow as $i => $header) {
            $key = $this->normalizeHeader((string) $header);
            if ($key === '') {
                continue;
            }

            if ($indexes['product_id'] === null && in_array($key, ['product_id', 'productid', 'id'], true)) {
                $indexes['product_id'] = (int) $i;
            } elseif ($indexes['sku'] === null && $key === 'sku') {
                $indexes['sku'] = (int) $i;
            } elseif ($indexes['status'] === null && $key === 'status') {
                $indexes['status'] = (int) $i;
            } elseif ($indexes['sku_price'] === null && in_array($key, ['sku_price_1', 'sku_price', 'price', 'skuprice', 'skuprice1'], true)) {
                $indexes['sku_price'] = (int) $i;
            } elseif ($indexes['soh'] === null && in_array($key, ['soh', 'stock', 'ab_stock', 'inv', 'inventory'], true)) {
                $indexes['soh'] = (int) $i;
            } elseif ($indexes['inv_update'] === null && in_array($key, ['inv_update', 'inventory_update', 'invupdate'], true)) {
                $indexes['inv_update'] = (int) $i;
            }
        }

        return $indexes;
    }

    protected function normalizeHeader(string $header): string
    {
        $header = strtolower(trim($header));
        $header = str_replace(['.', '-'], '_', $header);

        return trim((string) preg_replace('/[^a-z0-9_]+/', '_', $header), '_');
    }

    protected function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' || $text === '-' ? null : $text;
    }

    protected function nullablePrice(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);
        if ($text === '' || $text === '-') {
            return null;
        }
        $text = str_replace([',', '$'], '', $text);

        return is_numeric($text) ? round((float) $text, 2) : null;
    }

    protected function nullableInt(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);
        if ($text === '' || $text === '-') {
            return null;
        }

        return is_numeric($text) ? (int) $text : null;
    }

}
