<?php

namespace App\Http\Controllers\InventoryManagement;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\ShopifyApiInventoryController;
use App\Models\ShopifySku;
use App\Models\ProductMaster;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\Inventory;
use App\Models\StockBalance;
use App\Models\ShopifySkuInventoryHistory;
use App\Models\InventoryLog;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use App\Models\ShopifyInventory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use App\Models\ShopifyInventoryLog;
use App\Jobs\UpdateShopifyInventoryJob;
use App\Models\LostGainAqHistory;
use App\Services\ShopifyAdminCallGate;
use App\Services\ShopifyStockTransferGraphql;
use App\Services\Support\Concerns\ShopifyAdminRateLimitRetry;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;


class VerificationAdjustmentController extends Controller
{
    use ShopifyAdminRateLimitRetry;

    protected $shopifyDomain;
    protected $shopifyApiKey;
    protected $shopifyPassword;

    protected $apiController;

    public function __construct(ApiController $apiController)
    {
        $this->apiController = $apiController;
        $this->shopifyDomain = config('services.shopify.store_url');
        $this->shopifyApiKey = config('services.shopify.api_key');
        $this->shopifyPassword = config('services.shopify.password');
    }

    /**
     * Shopify Admin API client. Custom apps require X-Shopify-Access-Token (same as inventory sync);
     * Basic auth only applies to legacy private apps.
     */
    protected function shopifyHttp(): \Illuminate\Http\Client\PendingRequest
    {
        $token = config('services.shopify.access_token') ?: $this->shopifyPassword;

        if ($token !== null && $token !== '') {
            return Http::withHeaders([
                'X-Shopify-Access-Token' => $token,
                'Content-Type' => 'application/json',
            ]);
        }

        return Http::withBasicAuth($this->shopifyApiKey, $this->shopifyPassword)
            ->withHeaders(['Content-Type' => 'application/json']);
    }

    /**
     * One Shopify Admin REST call, sharing the app-wide 2/sec gate, retried on 429.
     */
    protected function sendShopify(callable $call, int $attempts = 8): \Illuminate\Http\Client\Response
    {
        return $this->retryOnRateLimit(function () use ($call) {
            ShopifyAdminCallGate::acquire();
            $response = $call();
            ShopifyAdminCallGate::record($response);

            return $response;
        }, $attempts, 0.0);
    }

    public static function isShopifyRateLimitError(?string $message): bool
    {
        $text = strtolower((string) $message);

        return $text !== ''
            && (str_contains($text, '429')
                || str_contains($text, 'calls per second')
                || str_contains($text, 'rate limited')
                || str_contains($text, 'exceeded 2')
                || str_contains($text, 'throttled'));
    }

    /**
     * Ohio / dashboard location used by sync — not necessarily inventory_levels[0] when multiple locations exist.
     */
    protected function getPreferredShopifyLocationId(): ?string
    {
        return \App\Services\ShopifyOhioLocationResolver::preferredLocationId();
    }

    /**
     * @param  array<int, array<string, mixed>>  $levels
     */
    protected function resolveLocationIdFromLevels(array $levels): ?string
    {
        return \App\Services\ShopifyOhioLocationResolver::fromLevels($levels);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return view('inventory-management.verification-adjustment');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }


    // public function getViewVerificationAdjustmentData(Request $request)
    // {
    //     $normalizeSku = fn($sku) => strtoupper(trim(preg_replace('/\s+/', ' ', $sku)));

    //     // Fetch all product_master data
    //     $productMasterData = ProductMaster::all();
    //     if ($productMasterData->isEmpty()) {
    //         return response()->json([
    //             'message' => 'Failed to fetch data from product_master table',
    //             'status' => 500
    //         ], 500);
    //     }

    //     // Get all SKUs
    //     $skus = $productMasterData->pluck('sku')
    //         ->filter()
    //         ->unique()
    //         ->map(fn($sku) => $normalizeSku($sku))
    //         ->toArray();

    //     // Fetch Shopify SKU data from local DB (shopify_skus table)
    //     $shopifyData = ShopifySku::whereIn('sku', $skus)
    //         ->get()
    //         ->keyBy(fn($item) => $normalizeSku($item->sku));

    //     // Fetch latest verified inventory
    //     $latestInventoryIds = Inventory::select(DB::raw('MAX(id) as latest_id'))
    //         ->whereIn('sku', $skus)
    //         ->groupBy('sku')
    //         ->pluck('latest_id');

    //     $latestInventoryData = Inventory::whereIn('id', $latestInventoryIds)->get();

    //     $verifiedStockData = $latestInventoryData
    //         ->filter(fn($inv) => $inv->is_hide == 0)
    //         ->keyBy(fn($inv) => $normalizeSku($inv->sku));

    //     $hiddenSkuSet = $latestInventoryData
    //         ->filter(fn($inv) => $inv->is_hide == 1)
    //         ->pluck('sku')
    //         ->map(fn($sku) => $normalizeSku($sku))
    //         ->toArray();

    //     // Filter out hidden SKUs
    //     $filteredData = $productMasterData->filter(fn($item) => !in_array($normalizeSku($item->sku ?? ''), $hiddenSkuSet));

    //     $mergedData = $filteredData->map(function ($item) use ($shopifyData, $verifiedStockData, $normalizeSku) {
    //         $childSku = $normalizeSku($item->sku ?? '');
    //         $isParent = stripos($childSku, 'PARENT') === 0;
    //         $item->IS_PARENT = $isParent;

    //         $values = $item->values;
    //         $lp = $values['lp'] ?? 0;

    //         if (!$isParent) {
    //             // Shopify SKU data
    //             if ($shopifyData->has($childSku)) {
    //                 $shopifyRow = $shopifyData[$childSku];
    //                 $item->INV = $shopifyRow->inv;
    //                 $item->L30 = $shopifyRow->quantity;
    //                 $item->ON_HAND = $shopifyRow->on_hand;
    //                 $item->COMMITTED = $shopifyRow->committed;
    //                 $item->AVAILABLE_TO_SELL = $shopifyRow->available_to_sell;
    //                 $item->IMAGE_URL = $shopifyRow->image_src ?? null;
    //             } else {
    //                 $item->INV = 0;
    //                 $item->L30 = 0;
    //                 $item->ON_HAND = 0;
    //                 $item->COMMITTED = 0;
    //                 $item->AVAILABLE_TO_SELL = 0;
    //                 $item->IMAGE_URL = null;
    //             }

    //             // Verified stock data
    //             if ($verifiedStockData->has($childSku)) {
    //                 $inv = $verifiedStockData[$childSku];
    //                 $item->VERIFIED_STOCK = $inv->verified_stock ?? null;
    //                 $item->TO_ADJUST = $inv->to_adjust ?? null;
    //                 $item->REASON = $inv->reason ?? null;
    //                 $item->REMARKS = $inv->REMARKS ?? null;
    //                 $item->APPROVED = (bool) $inv->approved;
    //                 $item->APPROVED_BY = $inv->approved_by ?? null;
    //                 $item->APPROVED_AT = $inv->approved_at ?? null;
    //             } else {
    //                 $item->VERIFIED_STOCK = null;
    //                 $item->TO_ADJUST = null;
    //                 $item->REASON = null;
    //                 $item->REMARKS = null;
    //                 $item->APPROVED = false;
    //                 $item->APPROVED_BY = null;
    //                 $item->APPROVED_AT = null;
    //             }

    //             // Calculate loss/gain
    //             $adjustedQty = isset($item->TO_ADJUST) && is_numeric($item->TO_ADJUST) ? floatval($item->TO_ADJUST) : 0;
    //             $item->LOSS_GAIN = round($adjustedQty * $lp, 2);

    //             // Update ShopifyInventory table
    //             ShopifyInventory::updateOrCreate(
    //                 ['sku' => $childSku],
    //                 [
    //                     'parent' => $item->parent ?? null,
    //                     'on_hand' => $item->ON_HAND,
    //                     'committed' => $item->COMMITTED,
    //                     'available_to_sell' => $item->AVAILABLE_TO_SELL,
    //                     'updated_at' => now(),
    //                 ]
    //             );
    //         }

    //         return $item;
    //     });

    //     return response()->json([
    //         'message' => 'Data fetched successfully',
    //         'data' => $mergedData->values(),
    //         'status' => 200
    //     ]);
    // }

    /**
     * Returns merged verification-adjustment data: product master + Shopify + inventory.
     * Optimized: single queries per source, eager loading, cached product master.
     */
    public function getViewVerificationAdjustmentData(Request $request)
    {
        $normalizeSku = function ($sku) {
            $sku = strtoupper(trim((string) $sku));
            $sku = preg_replace('/\s+/u', ' ', $sku);
            $sku = preg_replace('/[^\S\r\n]+/u', ' ', $sku);
            return $sku;
        };

        // Cache product master 5 min to reduce DB load on repeated page loads
        $productMasterData = Cache::remember('verification_adjustment_product_master', 300, function () {
            return ProductMaster::all();
        });

        $originalSkus = $productMasterData->pluck('sku')->filter()->unique()->values()->toArray();
        if (empty($originalSkus)) {
            return response()->json([
                'message' => 'Data fetched successfully',
                'data' => [],
                'status' => 200,
            ]);
        }

        // Shopify rows keyed by product_master.sku (NBSP / unicode space safe)
        $shopifyData = ShopifySku::mapByProductSkus($originalSkus);

        // The loose match above can pick a different shopify_skus row than CP master (for example a duplicate
        // "ND-58" / "ND 58" row next to the real "ND.58"), so INV here differed from CP master. When a row
        // with exactly the product SKU exists, use it, the same way CP master does (last row wins).
        $exactRows = [];
        foreach (ShopifySku::query()->whereIn('sku', $originalSkus)->orderBy('id')->get() as $exactRow) {
            $exactRows[(string) $exactRow->sku] = $exactRow;
        }
        if ($exactRows !== []) {
            $exactByProductSku = collect();
            foreach ($originalSkus as $pmSku) {
                if (isset($exactRows[$pmSku])) {
                    $exactByProductSku->put($pmSku, $exactRows[$pmSku]);
                }
            }
            ShopifySku::overlayOvL30FromOrders($exactByProductSku);
            foreach ($exactByProductSku as $pmSku => $exactRow) {
                $shopifyData->put($pmSku, $exactRow);
            }
        }

        // Fetch Amazon prices from amazon_datsheets table (gracefully handle if table doesn't exist)
        $amazonPrices = collect();
        try {
            if (\Schema::hasTable('amazon_datsheets')) {
                $amazonPrices = DB::table('amazon_datsheets')
                    ->whereIn('sku', $originalSkus)
                    ->select('sku', 'price')
                    ->get()
                    ->keyBy(function($item) use ($normalizeSku) {
                        return $normalizeSku($item->sku);
                    });
            }
        } catch (\Exception $e) {
            \Log::warning('Could not fetch Amazon prices from amazon_datsheets table: ' . $e->getMessage());
        }

        // Latest inventory per SKU (one query for ids, one with eager load - avoids N+1)
        $latestInventoryIds = Inventory::whereIn('sku', $originalSkus)
            ->select(DB::raw('MAX(id) as latest_id'))
            ->groupBy('sku')
            ->pluck('latest_id');

        $verifiedInventory = Inventory::whereIn('id', $latestInventoryIds)
            ->with('verifiedByUser')
            ->get()
            ->keyBy(fn($inv) => $normalizeSku($inv->sku));

        // Latest approved date per SKU: single query, group in PHP (no N+1)
        $latestApprovedHistory = Inventory::whereIn('sku', $originalSkus)
            ->where('is_approved', true)
            ->whereNotNull('approved_at')
            ->select('sku', 'approved_at', 'approved_by', 'verified_stock')
            ->orderByDesc('approved_at')
            ->get()
            ->groupBy(fn($item) => $normalizeSku($item->sku))
            ->map(fn($group) => $group->first());

        // OVERRIDE: Merge everything - return ALL SKUs from product_master without any filtering
        $data = $productMasterData->map(function ($item) use ($shopifyData, $verifiedInventory, $latestApprovedHistory, $amazonPrices, $normalizeSku) {
            $sku = $normalizeSku($item->sku ?? '');
            $values = $item->values;
            $lp = $values['lp'] ?? 0;

            $item->IS_PARENT = stripos($sku, 'PARENT') === 0;

            // Product Master STATUS (Active / Inactive / DC / Coming / 2BDC), same value CP master shows.
            $statusValue = ProductMaster::statusValueFromValues($values);
            $item->STATUS = $statusValue;
            $item->STATUS_LABEL = ProductMaster::statusDisplayLabel($statusValue);

            if (!$item->IS_PARENT) {
                $shopify = $shopifyData->get($item->sku);
                $inv = $verifiedInventory[$sku] ?? null;

                // Inventory from shopify_skus: written by syncLiveInventoryToDb() using Shopify Admin GraphQL
                // for the Ohio location only (available, committed, on_hand, unavailable, incoming).
                // ON_HAND uses Shopify on_hand; INV (Main-INV column) matches AVAILABLE_TO_SELL.
                if ($shopify) {
                    $availableToSell = (int) ($shopify->available_to_sell ?? $shopify->inv ?? 0);
                    $item->AVAILABLE_TO_SELL = $availableToSell;
                    $item->COMMITTED = (int) ($shopify->committed ?? 0);
                    $item->UNAVAILABLE = (int) ($shopify->getAttribute('unavailable') ?? 0);
                    $item->INCOMING = (int) ($shopify->getAttribute('incoming') ?? 0);
                    $item->ON_HAND = (int) ($shopify->on_hand ?? $shopify->inv ?? $availableToSell);
                    $item->INV = $availableToSell;
                    $item->L30 = $shopify->quantity ?? 0;
                    $item->IMAGE_URL = $shopify->image_src ?? null;
                    $item->SHOPIFY_SKU = $shopify->sku ?? null;
                    $item->SHOPIFY_VARIANT_ID = $shopify->variant_id ?? null;
                } else {
                    $item->INV = 0;
                    $item->L30 = 0;
                    $item->ON_HAND = 0;
                    $item->COMMITTED = 0;
                    $item->AVAILABLE_TO_SELL = 0;
                    $item->UNAVAILABLE = 0;
                    $item->INCOMING = 0;
                    $item->IMAGE_URL = null;
                }

                // Add Amazon price from amazon_datsheet table
                $amazonPrice = $amazonPrices[$sku] ?? null;
                $item->AMAZON_PRICE = $amazonPrice ? (float) $amazonPrice->price : 0;

                $item->VERIFIED_STOCK = $inv?->verified_stock;
                $item->REASON = $inv?->reason;
                $item->REMARKS = $inv?->remarks;
                $item->APPROVED = (bool) ($inv?->is_approved ?? false);
                $item->APPROVED_BY = $inv?->approved_by;
                $item->APPROVED_AT = $inv?->approved_at;

                // HISTORY column - Latest approved date from Adjustment History
                $latestHistory = $latestApprovedHistory[$sku] ?? null;
                $item->HISTORY = $latestHistory ? $latestHistory->approved_at : null;
                $item->LAST_VERIFIED_QTY = $latestHistory && $latestHistory->verified_stock !== null && $latestHistory->verified_stock !== ''
                    ? $latestHistory->verified_stock
                    : null;

                $historyAt = $latestHistory?->approved_at;
                $lastVerifiedAt = $historyAt;
                if (! $lastVerifiedAt && ($inv?->is_verified ?? false)) {
                    $lastVerifiedAt = $inv?->updated_at;
                }

                $item->is_verified = (bool) ($inv?->is_verified ?? false);
                $item->is_doubtful = (bool) ($inv?->is_doubtful ?? false);
                // Also set uppercase versions for compatibility
                $item->IS_VERIFIED = (bool) ($inv?->is_verified ?? false);
                $item->IS_DOUBTFUL = (bool) ($inv?->is_doubtful ?? false);

                // Get verified by user's first name
                $verifiedByUser = $inv?->verifiedByUser;
                if ($verifiedByUser && $verifiedByUser->name) {
                    // Extract first name from full name (assumes "First Last" format)
                    $nameParts = explode(' ', trim($verifiedByUser->name));
                    $item->VERIFIED_BY_FIRST_NAME = $nameParts[0] ?? $verifiedByUser->name;
                } else {
                    $item->VERIFIED_BY_FIRST_NAME = null;
                }

                $tz = 'America/New_York';
                $ta = $inv?->to_adjust;

                $adjustedQty = isset($ta) && is_numeric($ta) ? floatval($ta) : 0;
                $item->LOSS_GAIN = round($adjustedQty * $lp, 2);

                $approvedAtYmd = $inv?->approved_at
                    ? Carbon::parse($inv->approved_at)->timezone($tz)->format('Y-m-d')
                    : null;

                // OVERRIDE: Explicitly set IS_HIDE to 0 for all items to override any filtering
                $item->IS_HIDE = 0;
                $item->is_hide = 0;

                // Eloquent serializes dynamic attributes with broken snake_case keys (e.g. TO_ADJUST -> t_o__a_d_j_u_s_t).
                // Return a plain array with stable snake_case keys for the UI.
                return array_merge($item->toArray(), [
                    'status' => $statusValue,
                    'status_label' => $item->STATUS_LABEL,
                    'to_adjust' => $ta,
                    'approved_at_ymd' => $approvedAtYmd,
                    'last_verified_at' => $lastVerifiedAt
                        ? Carbon::parse($lastVerifiedAt)->timezone($tz)->toIso8601String()
                        : null,
                    'last_verified_qty' => $item->LAST_VERIFIED_QTY,
                    'shopify_sku' => $shopify?->sku,
                    'shopify_variant_id' => $shopify?->variant_id,
                    'shopify_adjustment_status' => $inv?->shopify_adjustment_status,
                    'shopify_adjustment_error' => $inv?->shopify_adjustment_error,
                    'shopify_adjustment_succeeded_at' => $inv?->shopify_adjustment_succeeded_at?->toIso8601String(),
                ]);
            }

            // Parent rows
            // For parent rows, set default values
            $item->IS_VERIFIED = false;
            $item->is_verified = false;
            $item->IS_DOUBTFUL = false;
            $item->is_doubtful = false;
            $item->VERIFIED_BY_FIRST_NAME = null;
            $item->HISTORY = null;
            $item->AMAZON_PRICE = 0;

            // OVERRIDE: Explicitly set IS_HIDE to 0 for all items to override any filtering
            $item->IS_HIDE = 0;
            $item->is_hide = 0;

            return array_merge($item->toArray(), [
                'status' => $statusValue,
                'status_label' => $item->STATUS_LABEL,
            ]);
        });

        return response()->json([
            'message' => 'Data fetched successfully',
            'data' => $data->values(),
            'status' => 200
        ]);
    }

    /**
     * Pull live inventory from Shopify for one SKU and return updated Main-INV fields.
     */
    /**
     * Pull live Shopify inventory for one SKU into shopify_skus and return UI fields.
     *
     * @return array{success: bool, message?: string, data?: array<string, int|float>}
     */
    protected function pullShopifyInventoryDataForSku(string $sku): array
    {
        $sku = trim($sku);
        $normalized = strtoupper(preg_replace('/\s+/u', ' ', $sku));

        if ($sku === '' || str_starts_with($normalized, 'PARENT')) {
            return [
                'success' => false,
                'message' => 'Cannot refresh inventory for a parent row.',
            ];
        }

        $shopifyController = app(ShopifyApiInventoryController::class);
        if (! $shopifyController->syncLiveInventoryForSku($sku, 0)) {
            return [
                'success' => false,
                'message' => $shopifyController->lastLiveInventorySyncMessage
                    ?: 'Could not refresh from Shopify. Ensure this SKU exists in shopify_skus with a variant_id.',
            ];
        }

        $row = ShopifySku::firstForProductSku($sku)
            ?: ShopifySku::whereRaw('UPPER(TRIM(sku)) = ?', [$normalized])->first();
        if (! $row) {
            return [
                'success' => false,
                'message' => 'SKU not found after Shopify sync.',
            ];
        }

        $availableToSell = (int) ($row->available_to_sell ?? $row->inv ?? 0);
        $onHand = (int) ($row->on_hand ?? $row->inv ?? $availableToSell);
        $l30 = (float) ($row->quantity ?? 0);
        $inv = $availableToSell;

        $dil = 0;
        if ($inv > 0 && $l30 === 0.0) {
            $dil = 0;
        } elseif ($inv !== 0) {
            $dil = round($l30 / $inv, 2);
        }

        return [
            'success' => true,
            'message' => 'Inventory refreshed from Shopify.',
            'data' => [
                'INV' => $inv,
                'L30' => $l30,
                'DIL' => $dil,
                'ON_HAND' => $onHand,
                'COMMITTED' => (int) ($row->committed ?? 0),
                'AVAILABLE_TO_SELL' => $availableToSell,
                'UNAVAILABLE' => (int) ($row->unavailable ?? 0),
                'INCOMING' => (int) ($row->incoming ?? 0),
            ],
        ];
    }

    public function refreshShopifyInventoryForSku(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:255',
        ]);

        $result = $this->pullShopifyInventoryDataForSku($validated['sku']);

        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Could not refresh from Shopify.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'] ?? 'Inventory refreshed from Shopify.',
            'data' => $result['data'],
        ]);
    }


    // public function updateVerifiedStock(Request $request)   //current
    // {
    //     $validated = $request->validate([
    //         'sku' => 'nullable|string',
    //         'verified_stock' => 'required|numeric',
    //         'on_hand' => 'nullable|numeric',
    //         'reason' => 'required|string',
    //         'remarks' => 'nullable|string',
    //         'is_approved' => 'required|boolean',
    //     ]);

    //     $lp = 0;
    //     $sku = trim($validated['sku']);
    //     $product = ProductMaster::whereRaw('LOWER(sku) = ?', [strtolower($sku)])->first();

    //     if ($product) {
    //         // $values = json_decode($product->Values, true);
    //         $values = $product->Values; 
    //         if (isset($values['lp']) && is_numeric($values['lp'])) {
    //             $lp = floatval($values['lp']);
    //         }
    //     } 
    //     // $response = $this->apiController->fetchDataFromProductMasterGoogleSheet(); 
    //     // if ($response->getStatusCode() === 200) { 
    //     //     $sheetData = $response->getData()->data; 
    //     //     foreach ($sheetData as $row) { 
    //     //         if (isset($row->SKU) && strtoupper(trim($row->SKU)) === strtoupper(trim($validated['sku']))) { 
    //     //             $lp = isset($row->LP) && is_numeric($row->LP) ? floatval($row->LP) : 0; 
    //     //             break; 
    //     //         }
    //     //     }
    //     // }

    //     $toAdjust = $validated['verified_stock'] - ($validated['on_hand'] ?? 0);
    //     $lossGain = round($toAdjust * $lp, 2);


    //     // Save record in DB
    //     $record = new Inventory();
    //     $record->sku = $validated['sku'];
    //     $record->on_hand = $validated['on_hand'];
    //     $record->verified_stock = $validated['verified_stock'];
    //     $record->reason = $validated['reason'];
    //     $record->remarks = $validated['remarks'];
    //     $record->is_approved = $validated['is_approved'];
    //     $record->approved_by = $validated['is_approved'] ? Auth::user()->name : null;
    //     $record->approved_at = $validated['is_approved'] ? Carbon::now('America/New_York') : null;
    //     $record->to_adjust = $toAdjust;
    //     $record->loss_gain = $lossGain;
    //     $record->is_hide = 0;
    //     $record->save();

    //     if ($validated['is_approved']) {
    //         $sku = $validated['sku'];
    //         // $verifiedToAdd = $validated['verified_stock']; // This is the value to add

    //         // 1. Fetch all products (with pagination to ensure all SKUs are fetched)
    //         $inventoryItemId = null;
    //         $pageInfo = null;

    //         do {
    //             $queryParams = ['limit' => 250];
    //             if ($pageInfo) {
    //                 $queryParams['page_info'] = $pageInfo;
    //             }

    //             $response = Http::withBasicAuth($this->shopifyApiKey, $this->shopifyPassword)
    //                 ->get("https://{$this->shopifyDomain}/admin/api/2025-01/products.json", $queryParams);

    //             $products = $response->json('products');

    //             foreach ($products as $product) {
    //                 foreach ($product['variants'] as $variant) {
    //                     if ($variant['sku'] === $sku) {
    //                         $inventoryItemId = $variant['inventory_item_id'];
    //                         break 2;
    //                     }
    //                 }
    //             }

    //             // Handle pagination
    //             $linkHeader = $response->header('Link');
    //             $pageInfo = null;
    //             if ($linkHeader && preg_match('/<([^>]+page_info=([^&>]+)[^>]*)>; rel="next"/', $linkHeader, $matches)) {
    //                 $pageInfo = $matches[2];
    //             }

    //         } while (!$inventoryItemId && $pageInfo);

    //         if (!$inventoryItemId) {
    //             return response()->json(['success' => false, 'message' => 'Inventory item ID not found for SKU.']);
    //         }

    //         // 2. Get location ID and current available
    //         $invLevelResponse = Http::withBasicAuth($this->shopifyApiKey, $this->shopifyPassword)
    //             ->get("https://{$this->shopifyDomain}/admin/api/2025-01/inventory_levels.json", [
    //                 'inventory_item_ids' => $inventoryItemId
    //             ]);

    //         $levels = $invLevelResponse->json('inventory_levels');
    //         $locationId = $levels[0]['location_id'] ?? null;
    //         // $currentAvailable = $levels[0]['available'] ?? 0;

    //         if (!$locationId) {
    //             return response()->json(['success' => false, 'message' => 'Location ID not found for inventory item.']);
    //         }

    //         // 4. Send inventory adjustment to Shopify
    //         $adjustResponse = Http::withBasicAuth($this->shopifyApiKey, $this->shopifyPassword)
    //             ->post("https://{$this->shopifyDomain}/admin/api/2025-01/inventory_levels/adjust.json", [
    //                 'inventory_item_id' => $inventoryItemId,
    //                 'location_id' => $locationId,
    //                 'available_adjustment' => $toAdjust,
    //             ]);

    //         Log::info('Shopify Adjust Response:', $adjustResponse->json());

    //         if (!$adjustResponse->successful()) {
    //             return response()->json(['success' => false, 'message' => 'Failed to update Shopify inventory.']);
    //         }
    //     }

    //     return response()->json([
    //         'success' => true,
    //         'data' => [
    //             'sku' => $record->sku,
    //             'verified_stock' => $record->verified_stock,
    //             'reason' => $record->reason,
    //             'remarks' => $record->remarks,
    //             'is_approved' => $record->is_approved,
    //             'approved_by' => $record->approved_by,
    //             'approved_at' => optional($record->approved_at)->format('Y-m-d\TH:i:s.u\Z'),
    //             'created_at' => optional($record->created_at)->format('Y-m-d\TH:i:s.u\Z'),
    //             'updated_at' => optional($record->updated_at)->format('Y-m-d\TH:i:s.u\Z'),
    //             'to_adjust' => $record->to_adjust,
    //             'loss_gain' => $lossGain, // Only used in response, not stored
    //         ]
    //     ]);
    // }


    public function updateVerifiedStock(Request $request)
    {
        // Make reason required only when is_approved is true
        $rules = [
            'sku' => 'nullable|string',
            'verified_stock' => 'required|numeric',
            'on_hand' => 'nullable|numeric',
            'remarks' => 'nullable|string',
            'is_approved' => 'required|boolean',
        ];
        
        // Only require reason when approving
        if ($request->input('is_approved', false)) {
            $rules['reason'] = 'required|string';
        } else {
            $rules['reason'] = 'nullable|string';
        }
        
        $validated = $request->validate($rules);

        $lp = 0;
        $sku = trim($validated['sku']);
        $product = ProductMaster::whereRaw('LOWER(sku) = ?', [strtolower($sku)])->first();

        if ($product) {
            $values = $product->Values; 
            if (isset($values['lp']) && is_numeric($values['lp'])) {
                $lp = floatval($values['lp']);
            }
        }

        $toAdjust = $validated['verified_stock'] - ($validated['on_hand'] ?? 0);
        $lossGain = round($toAdjust * $lp, 2);

        $shopifyAdjustmentStatus = null;
        $shopifyAdjustmentError = null;

        // Save first and return. Shopify runs in a follow-up request so the user can move to the next row.
        if ($validated['is_approved'] && $toAdjust != 0) {
            $shopifyAdjustmentStatus = 'pending';
        } elseif ($validated['is_approved'] && $toAdjust == 0) {
            $shopifyAdjustmentStatus = 'na';
        }

        // Save to database
        try {
            DB::beginTransaction();

            $record = new Inventory();
            $record->sku = $sku;
            $record->on_hand = $validated['on_hand'];
            $record->verified_stock = $validated['verified_stock'];
            $record->reason = $validated['reason'];
            $record->remarks = $validated['remarks'];
            $record->is_approved = $validated['is_approved'];
            $record->approved_by = $validated['is_approved'] ? Auth::user()->name : null;
            $record->approved_at = $validated['is_approved'] ? Carbon::now('America/New_York') : null;
            $record->to_adjust = $toAdjust;
            $record->loss_gain = $lossGain;
            $record->is_hide = 0;
            $record->is_verified = true;  // Auto-verify when any row value is updated
            $record->verified_by = Auth::id();
            $record->shopify_adjustment_status = $shopifyAdjustmentStatus;
            $record->shopify_adjustment_error = $shopifyAdjustmentError
                ? Str::limit((string) $shopifyAdjustmentError, 65000, '')
                : null;
            $record->shopify_retry_count = 0;
            $record->shopify_adjustment_succeeded_at = null;
            if ($shopifyAdjustmentStatus === 'success') {
                $record->shopify_adjustment_succeeded_at = Carbon::now('America/New_York');
            }
            $record->save();

            DB::commit();

            $this->forgetSkuHistoryCache($sku);

            $successYmd = $record->shopify_adjustment_succeeded_at
                ? Carbon::parse($record->shopify_adjustment_succeeded_at)->timezone('America/New_York')->format('Y-m-d')
                : null;

            $verifiedByFirstName = null;
            if (Auth::check() && Auth::user()?->name) {
                $nameParts = explode(' ', trim(Auth::user()->name));
                $verifiedByFirstName = $nameParts[0] ?? Auth::user()->name;
            }

            $shopifyPull = null;

            $message = 'Record saved successfully';
            if ($validated['is_approved']) {
                if ($toAdjust != 0) {
                    $message = 'Saved. Shopify update is running for this row.';
                } else {
                    $message = 'Record saved. Shopify was not changed because verified quantity matches on hand (no adjustment).';
                }
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'shopify_updated' => $shopifyAdjustmentStatus === 'success',
                'shopify_adjustment_status' => $shopifyAdjustmentStatus,
                'shopify_pull' => $shopifyPull,
                'data' => [
                    'sku' => $record->sku,
                    'inventory_id' => $record->id,
                    'verified_stock' => $record->verified_stock,
                    'reason' => $record->reason,
                    'remarks' => $record->remarks,
                    'is_approved' => $record->is_approved,
                    'approved_by' => $record->approved_by,
                    'approved_at' => optional($record->approved_at)->format('Y-m-d\TH:i:s.u\Z'),
                    'created_at' => optional($record->created_at)->format('Y-m-d\TH:i:s.u\Z'),
                    'updated_at' => optional($record->updated_at)->format('Y-m-d\TH:i:s.u\Z'),
                    'to_adjust' => $record->to_adjust,
                    'loss_gain' => $lossGain,
                    'shopify_adjustment_status' => $record->shopify_adjustment_status,
                    'shopify_adjustment_error' => $record->shopify_adjustment_error,
                    'shopify_retry_count' => (int) $record->shopify_retry_count,
                    'shopify_success_ymd' => $successYmd,
                    'shopify_adjustment_succeeded_at' => $record->shopify_adjustment_succeeded_at?->toIso8601String(),
                    'approved_at_ymd' => $record->approved_at
                        ? Carbon::parse($record->approved_at)->timezone('America/New_York')->format('Y-m-d')
                        : null,
                    'verified_by_first_name' => $verifiedByFirstName,
                    'shopify_pull' => ($shopifyPull['success'] ?? false) ? ($shopifyPull['data'] ?? null) : null,
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('Failed to save inventory record', [
                'sku' => $sku,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Shopify updated but failed to save to database: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * One lookup + one adjust. No catalog scan and no sleeps, so Accept returns in a few seconds.
     * Failed pushes stay on the row for Retry.
     *
     * @return array{success: bool, error?: string, available?: int, message?: string}
     */
    protected function adjustShopifyInventoryFast(string $sku, int $adjustment): array
    {
        $normalizedSku = strtoupper(preg_replace('/\s+/u', ' ', trim($sku)));
        $inventoryItemId = $this->resolveInventoryItemIdFast($normalizedSku);
        if (! $inventoryItemId) {
            return ['success' => false, 'error' => 'SKU not found in Shopify: '.$normalizedSku];
        }

        $locationId = $this->resolveMainWarehouseLocationId();
        if (! $locationId) {
            return ['success' => false, 'error' => 'Main Warehouse was not found in Shopify. Inventory was not sent to another warehouse.'];
        }

        try {
            $available = $this->postInventoryAdjustment($inventoryItemId, $locationId, $adjustment);
        } catch (\Exception $e) {
            if (! $this->inventoryNotStockedAtLocation($e)) {
                return ['success' => false, 'error' => $e->getMessage()];
            }

            try {
                $this->connectInventoryToMainWarehouse($inventoryItemId, $locationId);
                $available = $this->postInventoryAdjustment($inventoryItemId, $locationId, $adjustment);
            } catch (\Exception $retryError) {
                return ['success' => false, 'error' => $retryError->getMessage()];
            }
        }

        $result = [
            'success' => true,
            'message' => 'Updated',
        ];
        if ($available !== null) {
            $result['available'] = $available;
        }

        return $result;
    }

    protected function resolveInventoryItemIdFast(string $normalizedSku): ?string
    {
        $cacheKey = 'va:shopify_iid:'.$normalizedSku;
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $row = ShopifySku::whereRaw('UPPER(TRIM(sku)) = ?', [$normalizedSku])->first(['variant_id']);
        $inventoryItemId = null;

        // GraphQL has its own cost bucket. The REST variant lookup used to wait on the
        // shared 2 calls/second gate (price push, inventory sync) for up to 45s, then
        // retry with multi-second sleeps, all inside this Accept request.
        if ($row && $row->variant_id) {
            $inventoryItemId = $this->findInventoryItemIdByVariantGraphQl((string) $row->variant_id);
        }

        if (! $inventoryItemId) {
            $inventoryItemId = $this->findInventoryItemIdBySkuGraphQl($normalizedSku);
        }

        if ($inventoryItemId) {
            Cache::put($cacheKey, (string) $inventoryItemId, 86400);

            return (string) $inventoryItemId;
        }

        return null;
    }

    protected function findInventoryItemIdByVariantGraphQl(string $variantId): ?string
    {
        $numeric = preg_replace('/\D/', '', $variantId);
        if ($numeric === null || $numeric === '') {
            return null;
        }

        $query = <<<'GQL'
query ($id: ID!) {
  productVariant(id: $id) {
    inventoryItem { id }
  }
}
GQL;

        $json = $this->postShopifyGraphql($query, [
            'id' => 'gid://shopify/ProductVariant/'.$numeric,
        ], 'variant inventory item');

        return $this->numericIdFromShopifyGid($json['data']['productVariant']['inventoryItem']['id'] ?? null);
    }

    protected function findInventoryItemIdBySkuGraphQl(string $normalizedSku): ?string
    {
        $query = <<<'GQL'
query ($q: String!) {
  productVariants(first: 1, query: $q) {
    nodes {
      inventoryItem { id }
    }
  }
}
GQL;

        $json = $this->postShopifyGraphql($query, [
            'q' => 'sku:"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $normalizedSku).'"',
        ], 'SKU inventory item');

        return $this->numericIdFromShopifyGid($json['data']['productVariants']['nodes'][0]['inventoryItem']['id'] ?? null);
    }

    /**
     * Main Warehouse id from the GraphQL cost bucket. locations.json shares the REST
     * 2/sec gate, so a cold cache used to stall Accept behind other Shopify jobs.
     */
    protected function resolveMainWarehouseLocationId(): ?string
    {
        $cached = Cache::get('shopify_main_warehouse_location_id');
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $query = <<<'GQL'
query VerificationLocations {
  locations(first: 50) {
    nodes {
      id
      name
      isActive
    }
  }
}
GQL;

        try {
            $json = $this->postShopifyGraphql($query, [], 'Main Warehouse location');
        } catch (\Exception $e) {
            if (! self::isShopifyRateLimitError($e->getMessage())) {
                return \App\Services\ShopifyOhioLocationResolver::mainWarehouseLocationId();
            }

            throw $e;
        }

        foreach ($json['data']['locations']['nodes'] ?? [] as $node) {
            if (! is_array($node) || ($node['isActive'] ?? true) === false) {
                continue;
            }
            $name = strtolower((string) preg_replace('/\s+/', '', (string) ($node['name'] ?? '')));
            if ($name !== 'mainwarehouse') {
                continue;
            }
            $id = $this->numericIdFromShopifyGid($node['id'] ?? null);
            if ($id) {
                Cache::put('shopify_main_warehouse_location_id', $id, 3600);

                return $id;
            }
        }

        return \App\Services\ShopifyOhioLocationResolver::mainWarehouseLocationId();
    }

    /**
     * One GraphQL call, retried once on throttle. Does not enter the REST call gate.
     *
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    protected function postShopifyGraphql(string $query, array $variables, string $purpose): array
    {
        $payload = ['query' => $query];
        if ($variables !== []) {
            $payload['variables'] = $variables;
        }

        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $response = $this->shopifyHttp()->timeout(8)
                    ->post("https://{$this->shopifyDomain}/admin/api/2025-01/graphql.json", $payload);
            } catch (\Throwable $e) {
                Log::warning('Verification Shopify GraphQL failed', [
                    'purpose' => $purpose,
                    'error' => $e->getMessage(),
                ]);

                return [];
            }

            $json = $response->json();
            $json = is_array($json) ? $json : [];
            $throttled = $response->status() === 429 || ShopifyStockTransferGraphql::isThrottled($json);
            if ($throttled) {
                if ($attempt === 0) {
                    $this->pauseForGraphqlThrottle($response->header('Retry-After'), $json);

                    continue;
                }

                throw new \Exception('Shopify is busy (rate limited). Automatic retry scheduled.');
            }

            if (! $response->successful()) {
                Log::warning('Verification Shopify GraphQL failed', [
                    'purpose' => $purpose,
                    'status' => $response->status(),
                ]);

                return [];
            }

            return $json;
        }

        throw new \Exception('Shopify is busy (rate limited). Automatic retry scheduled.');
    }

    protected function numericIdFromShopifyGid(mixed $gid): ?string
    {
        if (! is_string($gid) || ! preg_match('/(\d+)$/', $gid, $matches)) {
            return null;
        }

        return $matches[1];
    }

    protected function pauseForGraphqlThrottle(?string $retryAfter, ?array $json): void
    {
        if (is_numeric($retryAfter)) {
            $seconds = min(2.0, max(0.0, (float) $retryAfter));
        } else {
            $seconds = min(2.0, (float) ShopifyStockTransferGraphql::throttleWaitSeconds($retryAfter, $json, 2));
        }

        if ($seconds > 0) {
            usleep((int) round($seconds * 1_000_000));
        }
    }

    /**
     * GraphQL first (separate cost bucket from REST 2/sec). REST adjust.json is the fallback.
     *
     * @return int|null New available qty when Shopify returns it
     */
    protected function postInventoryAdjustment(string $inventoryItemId, string $locationId, int $adjustment): ?int
    {
        $viaGraphql = $this->adjustInventoryViaGraphQl($inventoryItemId, $locationId, $adjustment);
        if ($viaGraphql !== null) {
            return $viaGraphql['available'];
        }

        $response = $this->sendShopify(function () use ($inventoryItemId, $locationId, $adjustment) {
            return $this->shopifyHttp()->timeout(8)
                ->post("https://{$this->shopifyDomain}/admin/api/2025-01/inventory_levels/adjust.json", [
                    'inventory_item_id' => $inventoryItemId,
                    'location_id' => $locationId,
                    'available_adjustment' => $adjustment,
                ]);
        }, 2);

        if (! $response->successful()) {
            $errorMessage = "HTTP {$response->status()}";
            $responseData = $response->json();
            if (isset($responseData['errors'])) {
                $errorMessage .= ' - '.json_encode($responseData['errors']);
            }

            throw new \Exception($errorMessage);
        }

        return (int) ($response->json('inventory_level.available') ?? 0);
    }

    /**
     * @return array{available: int|null}|null null means fall back to REST
     */
    protected function adjustInventoryViaGraphQl(string $inventoryItemId, string $locationId, int $adjustment): ?array
    {
        $payload = [
            'query' => ShopifyStockTransferGraphql::ADJUST_MUTATION,
            'variables' => [
                'input' => [
                    'reason' => 'correction',
                    'name' => 'available',
                    'changes' => [[
                        'delta' => $adjustment,
                        'inventoryItemId' => 'gid://shopify/InventoryItem/'.$inventoryItemId,
                        'locationId' => 'gid://shopify/Location/'.$locationId,
                    ]],
                ],
            ],
        ];

        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $response = $this->shopifyHttp()->timeout(12)
                    ->post("https://{$this->shopifyDomain}/admin/api/2025-01/graphql.json", $payload);
            } catch (\Throwable $e) {
                Log::warning('Verification GraphQL inventory adjust failed', [
                    'error' => $e->getMessage(),
                ]);

                return null;
            }

            $json = $response->json();
            $json = is_array($json) ? $json : null;
            $throttled = $response->status() === 429
                || ($json !== null && ShopifyStockTransferGraphql::isThrottled($json));

            if ($throttled) {
                if ($attempt === 0) {
                    $this->pauseForGraphqlThrottle($response->header('Retry-After'), $json);

                    continue;
                }

                throw new \Exception('Shopify is busy (rate limited). Automatic retry scheduled.');
            }

            if (! $response->successful() || $json === null) {
                return null;
            }

            $topError = strtolower((string) ($json['errors'][0]['message'] ?? ''));
            if (str_contains($topError, "doesn't exist") || str_contains($topError, 'does not exist')) {
                return null;
            }

            $parsed = ShopifyStockTransferGraphql::parseAdjust($json);
            if ($parsed['success'] ?? false) {
                return ['available' => $parsed['available'] ?? null];
            }

            $error = (string) ($parsed['error'] ?? '');
            if ($error !== '' && $this->inventoryNotStockedAtLocation(new \Exception($error))) {
                throw new \Exception($error);
            }

            return null;
        }

        throw new \Exception('Shopify is busy (rate limited). Automatic retry scheduled.');
    }

    protected function inventoryNotStockedAtLocation(\Exception $e): bool
    {
        return str_contains(strtolower($e->getMessage()), 'not stocked');
    }

    /**
     * Stock the item at Main Warehouse so the adjustment stays on that location.
     */
    protected function connectInventoryToMainWarehouse(string $inventoryItemId, string $locationId): void
    {
        $response = $this->sendShopify(function () use ($inventoryItemId, $locationId) {
            return $this->shopifyHttp()->timeout(8)
                ->post("https://{$this->shopifyDomain}/admin/api/2025-01/inventory_levels/connect.json", [
                    'inventory_item_id' => $inventoryItemId,
                    'location_id' => $locationId,
                ]);
        }, 2);

        if (! $response->successful()) {
            $errorMessage = "HTTP {$response->status()}";
            $responseData = $response->json();
            if (isset($responseData['errors'])) {
                $errorMessage .= ' - '.json_encode($responseData['errors']);
            }

            throw new \Exception($errorMessage);
        }
    }

    /**
     * Write the adjusted available qty onto shopify_skus and return the row payload the page already expects.
     *
     * @return array<string, int|float>|null
     */
    protected function applyAdjustmentToLocalShopifySku(string $sku, int $adjustment, ?int $newAvailable): ?array
    {
        $normalized = strtoupper(preg_replace('/\s+/u', ' ', trim($sku)));
        $row = ShopifySku::whereRaw('UPPER(TRIM(sku)) = ?', [$normalized])->first();
        if (! $row) {
            return null;
        }

        $oldAvailable = (int) ($row->available_to_sell ?? $row->inv ?? 0);
        $available = $newAvailable !== null ? $newAvailable : $oldAvailable + $adjustment;
        $onHand = (int) ($row->on_hand ?? $oldAvailable) + ($available - $oldAvailable);
        $l30 = (float) ($row->quantity ?? 0);

        $row->available_to_sell = $available;
        $row->inv = $available;
        $row->on_hand = $onHand;
        $row->save();

        $dil = ($available !== 0) ? round($l30 / $available, 2) : 0;

        return [
            'INV' => $available,
            'L30' => $l30,
            'DIL' => $dil,
            'ON_HAND' => $onHand,
            'COMMITTED' => (int) ($row->committed ?? 0),
            'AVAILABLE_TO_SELL' => $available,
            'UNAVAILABLE' => (int) ($row->unavailable ?? 0),
            'INCOMING' => (int) ($row->incoming ?? 0),
        ];
    }

    /**
     * Quick Shopify update with timeout protection
     */
    protected function updateShopifyInventoryQuick(string $sku, int $adjustment, int $maxSeconds = 25): array
    {
        $startTime = time();
        $normalizedSku = strtoupper(preg_replace('/\s+/u', ' ', trim($sku)));
        
        // Step 1: Find inventory_item_id (max 2 attempts)
        if (time() - $startTime > $maxSeconds) {
            return ['success' => false, 'error' => 'Timeout exceeded'];
        }

        $inventoryItemId = null;
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $inventoryItemId = $this->findInventoryItemIdFast($normalizedSku);
                if ($inventoryItemId) break;
            } catch (\Exception $e) {
                if ($attempt >= 2) return ['success' => false, 'error' => 'SKU lookup failed'];
                sleep(1);
            }
        }

        if (!$inventoryItemId) {
            return ['success' => false, 'error' => 'SKU not found'];
        }

        // Step 2: Get location_id
        if (time() - $startTime > $maxSeconds) {
            return ['success' => false, 'error' => 'Timeout during location lookup'];
        }

        $locationId = null;
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $locationId = $this->getLocationIdFast($inventoryItemId);
                if ($locationId) break;
            } catch (\Exception $e) {
                if ($attempt >= 2) return ['success' => false, 'error' => 'Location lookup failed'];
                sleep(1);
            }
        }

        if (!$locationId) {
            return ['success' => false, 'error' => 'Location not found'];
        }

        // Step 3: Adjust inventory
        if (time() - $startTime > $maxSeconds) {
            return ['success' => false, 'error' => 'Timeout before adjustment'];
        }

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $this->adjustInventoryFast($inventoryItemId, $locationId, $adjustment);
                return ['success' => true, 'message' => 'Updated'];
            } catch (\Exception $e) {
                if ($attempt >= 2) return ['success' => false, 'error' => 'Adjustment failed'];
                sleep(1);
            }
        }

        return ['success' => false, 'error' => 'Unknown error'];
    }

    protected function findInventoryItemIdFast(string $normalizedSku): ?string
    {
        $shopifyRow = ShopifySku::whereRaw('UPPER(TRIM(sku)) = ?', [$normalizedSku])->first();
        
        if ($shopifyRow && $shopifyRow->variant_id) {
            try {
                $response = $this->shopifyHttp()->timeout(8)
                    ->get("https://{$this->shopifyDomain}/admin/api/2025-01/variants/{$shopifyRow->variant_id}.json");

                if ($response->successful()) {
                    return (string) $response->json('variant.inventory_item_id');
                }
            } catch (\Exception $e) {}
        }

        return $this->searchProductsForSkuFast($normalizedSku, 3);
    }

    protected function searchProductsForSkuFast(string $normalizedSku, int $maxPages = 3): ?string
    {
        $pageInfo = null;
        $currentPage = 0;

        do {
            $currentPage++;
            if ($currentPage > $maxPages) break;

            $queryParams = ['limit' => 250, 'fields' => 'id,variants'];
            if ($pageInfo) $queryParams['page_info'] = $pageInfo;

            try {
                $response = $this->shopifyHttp()->timeout(8)
                    ->get("https://{$this->shopifyDomain}/admin/api/2025-01/products.json", $queryParams);

                if ($response->status() === 429 || !$response->successful()) {
                    throw new \Exception("HTTP {$response->status()}");
                }

                foreach ($response->json('products') ?? [] as $product) {
                    foreach ($product['variants'] ?? [] as $variant) {
                        if (strtoupper(preg_replace('/\s+/u', ' ', trim($variant['sku'] ?? ''))) === $normalizedSku) {
                            return (string) ($variant['inventory_item_id'] ?? '');
                        }
                    }
                }

                $linkHeader = $response->header('Link');
                $pageInfo = null;
                if ($linkHeader && preg_match('/<[^>]+page_info=([^&>]+)[^>]*>;\s*rel="next"/', $linkHeader, $matches)) {
                    $pageInfo = $matches[1];
                }

            } catch (\Exception $e) {
                throw $e;
            }

        } while ($pageInfo && $currentPage < $maxPages);

        return null;
    }

    protected function getLocationIdFast(string $inventoryItemId): ?string
    {
        $cacheKey = 'va:shopify_loc:'.$inventoryItemId;
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        // Shopify often answers 429 while other syncs are running. Retry before failing Accept.
        $response = $this->retryOnRateLimit(function () use ($inventoryItemId) {
            return $this->shopifyHttp()->timeout(8)
                ->get("https://{$this->shopifyDomain}/admin/api/2025-01/inventory_levels.json", [
                    'inventory_item_ids' => $inventoryItemId,
                ]);
        }, 4, 0.5);

        if (!$response->successful()) {
            throw new \Exception("HTTP {$response->status()}");
        }

        $levels = $response->json('inventory_levels') ?? [];
        $locationId = $this->resolveLocationIdFromLevels($levels);
        if (is_string($locationId) && $locationId !== '') {
            Cache::put($cacheKey, $locationId, 86400);
        }

        return $locationId;
    }

    protected function adjustInventoryFast(string $inventoryItemId, string $locationId, int $adjustment): void
    {
        $response = $this->shopifyHttp()->timeout(8)
            ->post("https://{$this->shopifyDomain}/admin/api/2025-01/inventory_levels/adjust.json", [
                'inventory_item_id' => $inventoryItemId,
                'location_id' => $locationId,
                'available_adjustment' => $adjustment,
            ]);

        if (!$response->successful()) {
            throw new \Exception("HTTP {$response->status()}");
        }
    }

    /**
     * Update Shopify inventory with comprehensive retry logic (for queue jobs)
     */
    protected function updateShopifyInventoryWithRetry(string $sku, int $adjustment, int $maxAttempts = 10): array
    {
        $normalizedSku = strtoupper(preg_replace('/\s+/u', ' ', trim($sku)));
        $inventoryItemId = null;
        $locationId = null;

        // Step 1: Find inventory_item_id with retry - KEEP TRYING UNTIL SUCCESS
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $inventoryItemId = $this->findInventoryItemId($normalizedSku);
                if ($inventoryItemId) {
                    Log::info('Inventory item ID found', ['sku' => $sku, 'attempt' => $attempt]);
                    break;
                }
                
                // If not found, wait and retry
                Log::info('SKU not found in current products, retrying...', ['sku' => $sku, 'attempt' => $attempt]);
                sleep(min(2 * $attempt, 10)); // Progressive wait: 2s, 4s, 6s... max 10s
                
            } catch (\Exception $e) {
                Log::warning('Attempt to find inventory_item_id failed, retrying', [
                    'sku' => $sku,
                    'attempt' => $attempt,
                    'error' => $e->getMessage()
                ]);
                
                // If rate limited, wait longer
                if (strpos($e->getMessage(), '429') !== false) {
                    sleep(5);
                } else {
                    sleep(min(pow(2, $attempt - 1), 10));
                }
            }
        }

        if (!$inventoryItemId) {
            return ['success' => false, 'error' => 'SKU not found in Shopify: ' . $normalizedSku . '. Please verify the SKU exists in Shopify.'];
        }

        // Step 2: Get location_id with retry - KEEP TRYING UNTIL SUCCESS
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $locationId = $this->getLocationId($inventoryItemId);
                if ($locationId) {
                    Log::info('Location ID found', ['sku' => $sku, 'attempt' => $attempt]);
                    break;
                }
                
                Log::info('Location not found, retrying...', ['sku' => $sku, 'attempt' => $attempt]);
                sleep(min(2 * $attempt, 10));
                
            } catch (\Exception $e) {
                Log::warning('Attempt to get location_id failed, retrying', [
                    'sku' => $sku,
                    'attempt' => $attempt,
                    'error' => $e->getMessage()
                ]);
                
                if (strpos($e->getMessage(), '429') !== false) {
                    sleep(5);
                } else {
                    sleep(min(pow(2, $attempt - 1), 10));
                }
            }
        }

        if (!$locationId) {
            return ['success' => false, 'error' => 'Location not found in Shopify. Please contact support.'];
        }

        // Step 3: Adjust inventory with retry - KEEP TRYING UNTIL SUCCESS
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $this->adjustInventory($inventoryItemId, $locationId, $adjustment);
                
                Log::info('Shopify inventory adjusted successfully', [
                    'sku' => $sku,
                    'adjustment' => $adjustment,
                    'attempt' => $attempt,
                    'total_attempts' => $attempt
                ]);
                
                return ['success' => true, 'message' => 'Inventory updated successfully'];
                
            } catch (\Exception $e) {
                $isLastAttempt = ($attempt >= $maxAttempts);
                
                Log::warning('Attempt to adjust inventory failed' . ($isLastAttempt ? ' (final attempt)' : ', retrying'), [
                    'sku' => $sku,
                    'attempt' => $attempt,
                    'max_attempts' => $maxAttempts,
                    'error' => $e->getMessage()
                ]);
                
                if ($isLastAttempt) {
                    return ['success' => false, 'error' => 'Unable to update Shopify after ' . $maxAttempts . ' attempts. Please try again.'];
                }
                
                // Determine wait time based on error type
                if (strpos($e->getMessage(), '429') !== false) {
                    // Rate limited - wait longer
                    $waitTime = 5 + ($attempt * 2); // 7s, 9s, 11s...
                    Log::info('Rate limited, waiting before retry', ['wait_seconds' => $waitTime]);
                    sleep($waitTime);
                } elseif (strpos($e->getMessage(), 'timeout') !== false || strpos($e->getMessage(), 'timed out') !== false) {
                    // Timeout - wait a bit
                    sleep(3);
                } else {
                    // Other errors - exponential backoff
                    sleep(min(pow(2, $attempt - 1), 10));
                }
            }
        }

        return ['success' => false, 'error' => 'Unable to complete Shopify update. Please try again.'];
    }

    /**
     * Find inventory_item_id for a SKU
     */
    protected function findInventoryItemId(string $normalizedSku): ?string
    {
        // Try local database first (fast path)
        $shopifyRow = ShopifySku::whereRaw('UPPER(TRIM(sku)) = ?', [$normalizedSku])->first();
        
        if ($shopifyRow && $shopifyRow->variant_id) {
            try {
                $response = $this->shopifyHttp()
                    ->timeout(60)
                    ->retry(2, 1000)
                    ->get("https://{$this->shopifyDomain}/admin/api/2025-01/variants/{$shopifyRow->variant_id}.json");

                if ($response->successful()) {
                    $inventoryItemId = $response->json('variant.inventory_item_id');
                    if ($inventoryItemId) {
                        Log::info('Found inventory_item_id from local cache', ['sku' => $normalizedSku]);
                        return (string) $inventoryItemId;
                    }
                } elseif ($response->status() === 429) {
                    $retryAfter = $response->header('Retry-After') ?? 3;
                    Log::info('Rate limited looking up variant, waiting', ['retry_after' => $retryAfter]);
                    sleep((int)$retryAfter + 2);
                    throw new \Exception('Rate limited (429), retry needed');
                }
            } catch (\Exception $e) {
                Log::debug('Variant lookup failed, will search products', [
                    'variant_id' => $shopifyRow->variant_id,
                    'error' => $e->getMessage()
                ]);
                // Continue to product search
            }
        }

        // Fallback: Search through products
        Log::info('Searching products for SKU', ['sku' => $normalizedSku]);
        return $this->searchProductsForSku($normalizedSku);
    }

    /**
     * Search products for SKU
     */
    protected function searchProductsForSku(string $normalizedSku): ?string
    {
        $pageInfo = null;
        $maxPages = 100; // Increased to search more products
        $currentPage = 0;

        do {
            $currentPage++;
            
            if ($currentPage > $maxPages) {
                Log::warning('Max pages reached during product search', [
                    'sku' => $normalizedSku,
                    'max_pages' => $maxPages
                ]);
                break;
            }

            $queryParams = ['limit' => 250, 'fields' => 'id,variants'];
            if ($pageInfo) {
                $queryParams['page_info'] = $pageInfo;
            }

            try {
                $response = $this->shopifyHttp()
                    ->timeout(60)
                    ->retry(2, 1000)
                    ->get("https://{$this->shopifyDomain}/admin/api/2025-01/products.json", $queryParams);

                // Handle rate limiting
                if ($response->status() === 429) {
                    $retryAfter = $response->header('Retry-After') ?? 3;
                    Log::info('Rate limited during product search, waiting', ['retry_after' => $retryAfter]);
                    sleep((int)$retryAfter + 2);
                    continue; // Retry this page
                }

                if (!$response->successful()) {
                    Log::warning('Failed to fetch products page', ['status' => $response->status(), 'page' => $currentPage]);
                    sleep(2);
                    continue; // Try next iteration
                }

                $products = $response->json('products') ?? [];

                foreach ($products as $product) {
                    foreach ($product['variants'] ?? [] as $variant) {
                        $variantSku = strtoupper(preg_replace('/\s+/u', ' ', trim($variant['sku'] ?? '')));
                        
                        if ($variantSku === $normalizedSku) {
                            Log::info('SKU found in products', ['sku' => $normalizedSku, 'page' => $currentPage]);
                            return (string) ($variant['inventory_item_id'] ?? '');
                        }
                    }
                }

                // Handle pagination
                $linkHeader = $response->header('Link');
                $pageInfo = null;
                if ($linkHeader && preg_match('/<[^>]+page_info=([^&>]+)[^>]*>;\s*rel="next"/', $linkHeader, $matches)) {
                    $pageInfo = $matches[1];
                }
                
            } catch (\Exception $e) {
                Log::warning('Exception during product search', ['page' => $currentPage, 'error' => $e->getMessage()]);
                sleep(2);
                continue;
            }

        } while ($pageInfo);

        return null;
    }

    /**
     * Get location_id for inventory item
     */
    protected function getLocationId(string $inventoryItemId): ?string
    {
        $response = $this->shopifyHttp()
            ->timeout(60)
            ->retry(3, 1000)
            ->get("https://{$this->shopifyDomain}/admin/api/2025-01/inventory_levels.json", [
                'inventory_item_ids' => $inventoryItemId
            ]);

        // Handle rate limiting
        if ($response->status() === 429) {
            $retryAfter = $response->header('Retry-After') ?? 3;
            Log::info('Rate limited getting location, waiting', ['retry_after' => $retryAfter]);
            sleep((int)$retryAfter + 2);
            throw new \Exception('Rate limited (429), retry needed');
        }

        if (!$response->successful()) {
            Log::warning('Failed to fetch inventory levels', ['status' => $response->status()]);
            throw new \Exception("HTTP {$response->status()}");
        }

        $levels = $response->json('inventory_levels') ?? [];

        return $this->resolveLocationIdFromLevels($levels);
    }

    /**
     * Adjust inventory level
     */
    protected function adjustInventory(string $inventoryItemId, string $locationId, int $adjustment): void
    {
        $response = $this->shopifyHttp()
            ->timeout(60) // Increased timeout to 60 seconds
            ->retry(3, 1000) // Auto-retry 3 times with 1s delay
            ->post("https://{$this->shopifyDomain}/admin/api/2025-01/inventory_levels/adjust.json", [
                'inventory_item_id' => $inventoryItemId,
                'location_id' => $locationId,
                'available_adjustment' => $adjustment,
            ]);

        // Handle rate limiting
        if ($response->status() === 429) {
            $retryAfter = $response->header('Retry-After') ?? 3;
            Log::info('Rate limited (429), waiting before retry', ['retry_after' => $retryAfter]);
            sleep((int)$retryAfter + 2);
            throw new \Exception('Rate limited (429), retry needed');
        }

        if (!$response->successful()) {
            $errorBody = $response->body();
            $errorMessage = "HTTP {$response->status()}";
            
            // Parse Shopify error if available
            $responseData = $response->json();
            if (isset($responseData['errors'])) {
                $errorMessage .= " - " . json_encode($responseData['errors']);
            } elseif ($errorBody) {
                $errorMessage .= " - {$errorBody}";
            }
            
            Log::warning('Shopify adjustment API returned non-success status', [
                'status' => $response->status(),
                'body' => $errorBody,
                'inventory_item_id' => $inventoryItemId,
                'location_id' => $locationId,
                'adjustment' => $adjustment
            ]);
            
            throw new \Exception($errorMessage);
        }

        // Verify the response has expected structure
        $responseData = $response->json();
        if (!isset($responseData['inventory_level'])) {
            Log::warning('Shopify response missing inventory_level, but status was successful', [
                'response' => $responseData,
                'inventory_item_id' => $inventoryItemId
            ]);
            // Don't throw error if status was successful, Shopify might have different response format
        }

        // Log successful adjustment
        Log::info('Shopify inventory adjustment confirmed', [
            'inventory_item_id' => $inventoryItemId,
            'location_id' => $locationId,
            'adjustment' => $adjustment,
            'new_available' => $responseData['inventory_level']['available'] ?? 'unknown',
            'response_status' => $response->status()
        ]);
    }


    public function getVerifiedStock()
    {
        $data = Inventory::query()
            ->select([
                'sku', 'is_ra_checked', 'verified_stock', 'reason',
                'is_approved', 'approved_by_ih', 'approved_by', 'approved_at',
            ])
            ->orderByDesc('id')
            ->get()
            ->map(static function ($item) {
                return [
                    'sku' => strtoupper(trim((string) $item->sku)),
                    'R&A' => (bool) $item->is_ra_checked,
                    'verified_stock' => $item->verified_stock,
                    'reason' => $item->reason,
                    'is_approved' => (bool) $item->is_approved,
                    'approved_by_ih' => (bool) $item->approved_by_ih,
                    'approved_by' => $item->approved_by,
                    'approved_at' => $item->approved_at,
                ];
            })
            ->values();

        return response()->json(['data' => $data]);
    }

    public function updateApprovedByIH(Request $request)
    {
        $request->validate([
            'sku' => 'required|string',
            'approved_by_ih' => 'required|boolean',
        ]);

        $inventory = Inventory::where('sku', $request->sku)->first();

        if (!$inventory) {
            return response()->json(['success' => false, 'message' => 'SKU not found.']);
        }

        $inventory->approved_by_ih = $request->approved_by_ih;
        $inventory->save();

        return response()->json(['success' => true]);
    }


    public function updateRAStatus(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string',
            'is_ra_checked' => 'required|boolean'
        ]);

        $inventory = Inventory::where('sku', $validated['sku'])->first();

        if ($inventory) {
            // SKU exists → Only update is_ra_checked
            $inventory->is_ra_checked = $validated['is_ra_checked'];
            $inventory->save();
        } else {
            //  SKU not found → Create new record
            $inventory = Inventory::create([
                'sku' => $validated['sku'],
                'is_ra_checked' => $validated['is_ra_checked'],
            ]);
        }

        return response()->json(['success' => true]);
    }

    public function updateVerifiedStatus(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string',
            'is_verified' => 'required'
        ]);

        // Normalize SKU to match data loading logic
        $normalizeSku = function ($sku) {
            $sku = strtoupper(trim($sku));
            $sku = preg_replace('/\s+/u', ' ', $sku);         // collapse spaces
            $sku = preg_replace('/[^\S\r\n]+/u', ' ', $sku);  // remove hidden whitespace
            return $sku;
        };
        $normalizedSku = $normalizeSku($validated['sku']);

        // Convert various boolean formats to actual boolean
        $isVerified = filter_var($request->input('is_verified'), FILTER_VALIDATE_BOOLEAN);
        
        // Also accept string/numeric values
        if (is_string($request->input('is_verified'))) {
            $isVerified = in_array(strtolower($request->input('is_verified')), ['true', '1', 'yes', 'on']);
        } elseif (is_numeric($request->input('is_verified'))) {
            $isVerified = (bool)$request->input('is_verified');
        }

        // Get the latest inventory record for this SKU (same logic as data loading)
        // Use raw query to match normalized SKU (case-insensitive, space-normalized)
        $latestInventory = Inventory::whereRaw('UPPER(TRIM(sku)) = ?', [$normalizedSku])
            ->orderBy('id', 'desc')
            ->first();

        $verifiedByFirstName = null;
        
        if ($latestInventory) {
            // Update the latest record
            $latestInventory->is_verified = $isVerified;
            // Only set verified_by when marking as verified (true)
            if ($isVerified && Auth::check()) {
                $latestInventory->verified_by = Auth::id();
            } elseif (!$isVerified) {
                // Clear verified_by when unverifying
                $latestInventory->verified_by = null;
            }
            $latestInventory->save();
            
            // Load the verified_by user relationship
            $latestInventory->load('verifiedByUser');
            $inventory = $latestInventory;
        } else {
            // SKU not found → Create new record using DB facade to handle AUTO_INCREMENT properly
            try {
                $id = DB::table('inventories')->insertGetId([
                    'sku' => $normalizedSku,
                    'is_verified' => $isVerified,
                    'verified_by' => ($isVerified && Auth::check()) ? Auth::id() : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $inventory = Inventory::find($id);
            } catch (\Exception $e) {
                // Fallback: Try using Eloquent create (might work if table structure is fixed)
                $inventory = new Inventory();
                $inventory->sku = $normalizedSku;
                $inventory->is_verified = $isVerified;
                $inventory->verified_by = ($isVerified && Auth::check()) ? Auth::id() : null;
                $inventory->save();
            }
            
            // Load the verified_by user relationship
            $inventory->load('verifiedByUser');
        }
        
        // Get the first name of the user who verified
        if ($inventory->verifiedByUser && $inventory->verifiedByUser->name) {
            $nameParts = explode(' ', trim($inventory->verifiedByUser->name));
            $verifiedByFirstName = $nameParts[0] ?? $inventory->verifiedByUser->name;
        }

        return response()->json([
            'success' => true,
            'verified_by_first_name' => $verifiedByFirstName
        ]);
    }

    public function updateDoubtfulStatus(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string',
            'is_doubtful' => 'required'
        ]);

        // Normalize SKU to match data loading logic
        $normalizeSku = function ($sku) {
            $sku = strtoupper(trim($sku));
            $sku = preg_replace('/\s+/u', ' ', $sku);         // collapse spaces
            $sku = preg_replace('/[^\S\r\n]+/u', ' ', $sku);  // remove hidden whitespace
            return $sku;
        };
        $normalizedSku = $normalizeSku($validated['sku']);

        // Convert various boolean formats to actual boolean
        $isDoubtful = filter_var($request->input('is_doubtful'), FILTER_VALIDATE_BOOLEAN);
        
        // Also accept string/numeric values
        if (is_string($request->input('is_doubtful'))) {
            $isDoubtful = in_array(strtolower($request->input('is_doubtful')), ['true', '1', 'yes', 'on']);
        } elseif (is_numeric($request->input('is_doubtful'))) {
            $isDoubtful = (bool)$request->input('is_doubtful');
        }

        // Get the latest inventory record for this SKU (same logic as data loading)
        // Use raw query to match normalized SKU (case-insensitive, space-normalized)
        $latestInventory = Inventory::whereRaw('UPPER(TRIM(sku)) = ?', [$normalizedSku])
            ->orderBy('id', 'desc')
            ->first();

        if ($latestInventory) {
            // Update the latest record
            $latestInventory->is_doubtful = $isDoubtful;
            $latestInventory->save();
        } else {
            // SKU not found → Create new record using DB facade to handle AUTO_INCREMENT properly
            try {
                $id = DB::table('inventories')->insertGetId([
                    'sku' => $normalizedSku,
                    'is_doubtful' => $isDoubtful,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $latestInventory = Inventory::find($id);
            } catch (\Exception $e) {
                // Fallback: Try using Eloquent create (might work if table structure is fixed)
                $latestInventory = new Inventory();
                $latestInventory->sku = $normalizedSku;
                $latestInventory->is_doubtful = $isDoubtful;
                $latestInventory->save();
            }
        }

        return response()->json(['success' => true]);
    }

    public function saveRemark(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string',
            'remark' => 'nullable|string',
        ]);

        // Normalize SKU to match data loading logic
        $normalizeSku = function ($sku) {
            $sku = strtoupper(trim($sku));
            $sku = preg_replace('/\s+/u', ' ', $sku);         // collapse spaces
            $sku = preg_replace('/[^\S\r\n]+/u', ' ', $sku);  // remove hidden whitespace
            return $sku;
        };
        $normalizedSku = $normalizeSku($validated['sku']);
        $remark = trim((string) ($validated['remark'] ?? ''));

        // Empty blur must not create a row or wipe remarks already stored on earlier entries.
        if ($remark === '') {
            return response()->json([
                'success' => true,
                'message' => 'No remark to save',
                'data' => [
                    'sku' => $normalizedSku,
                    'remarks' => '',
                ],
            ]);
        }

        try {
            DB::beginTransaction();

            $latest = Inventory::whereRaw('UPPER(TRIM(sku)) = ?', [$normalizedSku])
                ->orderByDesc('id')
                ->first();

            // Remarks belong to the entry they were written for. Never rewrite an
            // already-approved history row, and never rewrite a stock-movement
            // row such as an All Issues Replacement / Wrong Item outgoing.
            $canUpdateOwnDraft = $latest
                && ! $latest->is_approved
                && empty($latest->type)
                && (int) $latest->verified_by === (int) Auth::id();

            if ($canUpdateOwnDraft) {
                $record = $latest;
                $record->remarks = $remark;
                $record->updated_at = Carbon::now('America/New_York');
                $record->is_verified = true;
                $record->verified_by = Auth::id();
                $record->approved_by = Auth::user()?->name;
                $record->save();
            } else {
                $record = new Inventory();
                $record->sku = $latest?->sku ?: $normalizedSku;
                if ($latest) {
                    // Keep the grid's latest-row snapshot intact after this insert.
                    $record->on_hand = $latest->on_hand;
                    $record->verified_stock = $latest->verified_stock;
                    $record->to_adjust = $latest->to_adjust;
                    $record->reason = $latest->reason;
                    $record->loss_gain = $latest->loss_gain;
                    $record->available_qty = $latest->available_qty;
                }
                $record->remarks = $remark;
                $record->is_approved = false;
                $record->is_hide = 0;
                $record->is_verified = true;
                $record->verified_by = Auth::id();
                $record->approved_by = Auth::user()?->name;
                $record->created_at = Carbon::now('America/New_York');
                $record->updated_at = Carbon::now('America/New_York');
                $record->save();
            }

            DB::commit();

            $this->forgetSkuHistoryCache($normalizedSku);

            $verifiedByFirstName = null;
            if (Auth::check() && Auth::user()?->name) {
                $nameParts = explode(' ', trim(Auth::user()->name));
                $verifiedByFirstName = $nameParts[0] ?? Auth::user()->name;
            }

            return response()->json([
                'success' => true,
                'message' => 'Remark saved successfully',
                'data' => [
                    'sku' => $record->sku,
                    'remarks' => $record->remarks,
                    'updated_at' => $record->updated_at->format('Y-m-d H:i:s'),
                    'verified_by_first_name' => $verifiedByFirstName,
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('Failed to save remark', [
                'sku' => $normalizedSku,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to save remark: ' . $e->getMessage()
            ], 500);
        }
    }

    public function getVerifiedStockActivityLog(Request $request)
    {
        // By default only manual verification adjustments (type = null) are
        // returned — this endpoint is shared by several inventory pages.
        // The Lost/Gain page opts in with `include_outgoing=1` so that stock
        // sent out (type = 'outgoing', e.g. All Issues Replacement / Wrong-Item
        // and /outgoing-view) is also reflected there.
        $includeOutgoing = $request->boolean('include_outgoing');

        $query = Inventory::where('is_approved', true)
            ->where(function ($q) use ($includeOutgoing) {
                $q->whereNull('type');
                if ($includeOutgoing) {
                    $q->orWhere('type', 'outgoing');
                }
            });
        
        // Apply reason filter - handle comma-separated values
        if ($request->filled('reason')) {
            $reason = trim($request->reason);
            if ($reason !== '') {
                // Check if reason exists in the field (handles comma-separated values)
                // Match exact value or as part of comma-separated list
                $query->where(function($q) use ($reason) {
                    $q->where('reason', '=', $reason)
                      ->orWhere('reason', 'LIKE', "{$reason},%")
                      ->orWhere('reason', 'LIKE', "%,{$reason},%")
                      ->orWhere('reason', 'LIKE', "%,{$reason}");
                });
            }
        }
        
        // Apply approved_by filter
        if ($request->filled('approved_by')) {
            $approvedBy = trim($request->approved_by);
            if ($approvedBy !== '') {
                $query->where('approved_by', 'LIKE', "%{$approvedBy}%");
            }
        }
        
        // Apply date range filter (using approved_at)
        $hasDateFrom = $request->filled('date_from');
        $hasDateTo = $request->filled('date_to');
        
        if ($hasDateFrom || $hasDateTo) {
            $query->whereNotNull('approved_at');
            
            if ($hasDateFrom) {
                $dateFrom = trim($request->date_from);
                if ($dateFrom !== '') {
                    try {
                        // Parse date and set to start of day in America/New_York, then convert to UTC
                        $dateFromCarbon = Carbon::createFromFormat('Y-m-d', $dateFrom, 'America/New_York')
                            ->startOfDay()
                            ->setTimezone('UTC');
                        $query->where('approved_at', '>=', $dateFromCarbon);
                    } catch (\Exception $e) {
                        Log::warning('Invalid date_from format', ['date' => $dateFrom, 'error' => $e->getMessage()]);
                    }
                }
            }
            
            if ($hasDateTo) {
                $dateTo = trim($request->date_to);
                if ($dateTo !== '') {
                    try {
                        // Parse date and set to end of day in America/New_York, then convert to UTC
                        $dateToCarbon = Carbon::createFromFormat('Y-m-d', $dateTo, 'America/New_York')
                            ->endOfDay()
                            ->setTimezone('UTC');
                        $query->where('approved_at', '<=', $dateToCarbon);
                    } catch (\Exception $e) {
                        Log::warning('Invalid date_to format', ['date' => $dateTo, 'error' => $e->getMessage()]);
                    }
                }
            }
        }
        
        // Display timezone. `approved_at` is stored as America/New_York
        // wall-clock (all writers use Carbon::now('America/New_York')), so it
        // MUST be parsed with that source zone before converting — parsing it
        // as the app zone (Asia/Kolkata) was double-shifting and showing the
        // wrong time. `updated_at`/`created_at` are Eloquent timestamps stored
        // in the app zone, so they parse with the default zone.
        // Timestamps are shown in US California (Pacific) time by default.
        $allowedTz = ['America/New_York', 'America/Los_Angeles'];
        $displayTz = $request->input('display_tz', 'America/Los_Angeles');
        if (! in_array($displayTz, $allowedTz, true)) {
            $displayTz = 'America/Los_Angeles';
        }

        // Order: latest update/approval first (approved_at then updated_at)
        $activityLogs = $query->orderByDesc('approved_at')
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(function ($item) use ($displayTz) {
                return [
                    'id' => $item->id,
                    'sku' => $item->sku,
                    'verified_stock' => $item->verified_stock,
                    'to_adjust' => $item->to_adjust,
                    'loss_gain' => $item->loss_gain,
                    'reason' => $item->reason,
                    'remarks' => $item->remarks,
                    'approved_by' => $item->approved_by,
                    'approved_at' => $item->approved_at
                        ? Carbon::parse($item->approved_at, 'America/New_York')->timezone($displayTz)->format('j M, g:i A T')
                        : '-',
                    'updated_at' => $item->updated_at
                        ? Carbon::parse($item->updated_at)->timezone($displayTz)->format('j M, g:i A T')
                        : '-',
                    'is_ia' => (bool) $item->is_ia,
                ];
            });

        return response()->json(['data' => $activityLogs]);
    }

    public function lostGain()
    {
        return view('inventory-management.lost-gain');
    }

    public function getLostGainProductData(Request $request)
    {
        $skus = $request->input('skus', []);
        
        if (empty($skus)) {
            return response()->json(['data' => []]);
        }
        
        $productMasters = ProductMaster::whereIn('sku', $skus)->get();
        
        $productData = $productMasters->map(function ($product) {
            $values = is_array($product->Values) ? $product->Values : (is_string($product->Values) ? json_decode($product->Values, true) : []);
            if (!is_array($values)) {
                $values = [];
            }
            $lp = $values['lp'] ?? $product->lp ?? 0;

            // Unit lives in Values JSON (e.g. "Pair"); fall back to product_master.unit column.
            $unit = $values['unit'] ?? $product->unit ?? null;
            if ($unit !== null && $unit !== '' && is_scalar($unit)) {
                $unit = (string) $unit;
            } else {
                $unit = null;
            }

            return [
                'sku' => $product->sku,
                'parent' => $product->parent ?? '(No Parent)',
                'lp' => floatval($lp),
                'unit' => $unit,
            ];
        });
        
        return response()->json(['data' => $productData]);
    }

    public function updateIAStatus(Request $request)
    {
        $validated = $request->validate([
            'skus' => 'required|array',
            'is_ia' => 'required',
        ]);

        // Convert is_ia to boolean (handles "true"/"false" strings, 1/0, true/false)
        $isIA = filter_var($request->input('is_ia'), FILTER_VALIDATE_BOOLEAN);

        $updated = 0;
        $notFound = [];
        
        foreach ($validated['skus'] as $sku) {
            // Normalize SKU (trim and handle case-insensitive matching)
            $normalizedSku = trim($sku);
            
            // Try exact match first - update ALL matching records (not just the first one)
            $inventories = Inventory::where('sku', $normalizedSku)
                ->where('type', null)
                ->where('is_approved', true)
                ->get();
            
            // If not found, try case-insensitive match
            if ($inventories->isEmpty()) {
                $inventories = Inventory::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($normalizedSku)])
                    ->where('type', null)
                    ->where('is_approved', true)
                    ->get();
            }
            
            if ($inventories->isNotEmpty()) {
                // Update ALL matching records for this SKU
                $inventoryIds = [];
                foreach ($inventories as $inventory) {
                    $inventory->is_ia = $isIA;
                    $inventory->save();
                    $inventoryIds[] = $inventory->id;
                    $updated++;
                }
                
                Log::info('I&A status updated for all matching records', [
                    'sku' => $normalizedSku,
                    'is_ia' => $isIA,
                    'inventory_ids' => $inventoryIds,
                    'count' => count($inventoryIds)
                ]);
            } else {
                $notFound[] = $normalizedSku;
                Log::warning('I&A update failed: SKU not found', [
                    'sku' => $normalizedSku,
                    'is_ia' => $isIA
                ]);
            }
        }

        $message = "Updated {$updated} record(s).";
        if (count($notFound) > 0) {
            $message .= " " . count($notFound) . " SKU(s) not found: " . implode(', ', array_slice($notFound, 0, 5));
            if (count($notFound) > 5) {
                $message .= " and " . (count($notFound) - 5) . " more.";
            }
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'updated' => $updated,
            'not_found' => $notFound
        ]);
    }


    public function viewInventory()
    {
        return view('inventory-management.view-inventory');
    }

    /**
     * SKU-wise activity log: returns all approved inventory records for a SKU,
     * ordered by most recent activity (updated_at) for easy-to-understand history.
     */
    /**
     * Unified SKU inventory movement history for the eye button on /view-inventory-data.
     * Includes purchases, sales returns, stock transfers, adjustments, outgoing/deletions,
     * SKU↔SKU stock balances, daily sales/restocks, and inventory logs.
     */
    public function getSkuWiseHistory(Request $request)
    {
        $sku = trim((string) $request->input('sku', ''));
        if ($sku === '') {
            return response()->json(['data' => [], 'movements' => []]);
        }

        $normalizedSku = strtoupper(preg_replace('/\s+/u', ' ', $sku));
        $cacheKey = 'sku-hist:v3:'.$normalizedSku;
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['movements'])) {
            return response()->json($cached);
        }

        // Index-friendly SKU variants only (no UPPER(TRIM()) full scans)
        $skuCandidates = array_values(array_unique(array_filter([
            $sku,
            $normalizedSku,
            strtoupper($sku),
            trim($sku),
            preg_replace('/\s+/u', ' ', $sku),
        ], static fn ($v) => $v !== null && $v !== '')));

        $tz = 'America/New_York';
        $flags = Cache::remember('sku-hist:schema-flags', 3600, static function () {
            return [
                'has_is_hide' => Schema::hasColumn('inventories', 'is_hide'),
                'has_stock_balances' => Schema::hasTable('stock_balances'),
                'has_shopify_hist' => Schema::hasTable('shopifysku_inventory_history'),
                'has_inventory_logs' => Schema::hasTable('inventory_logs'),
            ];
        });
        $warehouses = Cache::remember('warehouses:id-name-map', 600, static function () {
            return Warehouse::query()->pluck('name', 'id')->all();
        });

        $toTs = static function ($value): int {
            if (! $value) {
                return 0;
            }
            if ($value instanceof Carbon) {
                return $value->getTimestamp();
            }
            try {
                return Carbon::parse($value)->getTimestamp();
            } catch (\Throwable $e) {
                return 0;
            }
        };

        $fmtAt = static function ($value) use ($tz): string {
            if (! $value) {
                return '—';
            }
            try {
                $dt = $value instanceof Carbon ? $value->copy() : Carbon::parse($value);

                return $dt->timezone($tz)->format('j M Y, g:i A');
            } catch (\Throwable $e) {
                return (string) $value;
            }
        };

        $typeLabel = static function (?string $type): string {
            return match (strtolower((string) $type)) {
                'incoming' => 'Purchase / Incoming',
                'incoming_return' => 'Sales Return',
                'outgoing' => 'Outgoing / Deletion',
                'transfer' => 'Stock Transfer (WH)',
                'adjustment' => 'Stock Adjustment',
                default => 'Verification Adjustment',
            };
        };

        $movements = [];
        $invLimit = 120;
        $balanceLimit = 80;
        $snapLimit = 90;
        $logLimit = 50;
        $maxPayload = 200;

        // 1) inventories ledger (purchases, returns, transfers, outgoing, adjustments, verification)
        $invCols = [
            'id', 'sku', 'type', 'to_adjust', 'verified_stock', 'on_hand', 'warehouse_id', 'to_warehouse',
            'reason', 'remarks', 'comment', 'approved_by', 'verified_by', 'approved_at', 'updated_at',
            'created_at', 'order_id', 'channel', 'is_archived', 'is_approved',
        ];
        if (! empty($flags['has_is_hide'])) {
            $invCols[] = 'is_hide';
        }

        $invQuery = Inventory::query()
            ->select($invCols)
            ->whereIn('sku', $skuCandidates)
            ->where(function ($q) {
                $q->whereNotNull('type')
                    ->orWhere('is_approved', true)
                    ->orWhere(function ($remarkOnly) {
                        $remarkOnly->whereNotNull('remarks')
                            ->where('remarks', '!=', '');
                    });
            });

        if (! empty($flags['has_is_hide'])) {
            $invQuery->where(function ($q) {
                $q->whereNull('is_hide')->orWhere('is_hide', false)->orWhere('is_hide', 0);
            });
        }

        $invRows = $invQuery
            ->orderByDesc('id')
            ->limit($invLimit)
            ->get();

        foreach ($invRows as $item) {
            $type = $item->type;
            $qty = $item->to_adjust;
            if ($qty === null || $qty === '') {
                $base = (int) ($item->verified_stock ?? 0);
                $qty = in_array(strtolower((string) $type), ['outgoing'], true) ? -$base : $base;
            } else {
                $qty = (float) $qty;
            }

            $fromWh = $warehouses[$item->warehouse_id] ?? null;
            $toWh = $warehouses[$item->to_warehouse] ?? null;
            $location = ($fromWh && $toWh) ? ($fromWh.' → '.$toWh) : ($fromWh ?: ($toWh ?: '—'));

            $occurred = $item->approved_at ?: ($item->updated_at ?: $item->created_at);
            $metaParts = [];
            if (! empty($item->order_id)) {
                $metaParts[] = 'Order: '.$item->order_id;
            }
            if (! empty($item->channel)) {
                $metaParts[] = 'Channel: '.$item->channel;
            }
            if (! empty($item->is_archived)) {
                $metaParts[] = 'Archived';
            }

            $movements[] = [
                'source' => 'inventories',
                'movement_type' => $type ?: 'verification_adjustment',
                'type_label' => $typeLabel($type),
                'sku' => $item->sku,
                'qty' => $qty,
                'on_hand' => $item->on_hand,
                'verified_stock' => $item->verified_stock,
                'to_adjust' => $item->to_adjust,
                'location' => $location,
                'reason' => $item->reason ?: ($item->remarks ?: ($item->comment ?: '—')),
                'by' => $item->approved_by ?: ($item->verified_by ?: '—'),
                'at' => $fmtAt($occurred),
                'at_raw' => $toTs($occurred),
                'meta' => implode(' · ', $metaParts),
                'approved_by' => $item->approved_by,
                'approved_at' => $item->approved_at ? $fmtAt($item->approved_at) : $fmtAt($item->updated_at),
                'remarks' => $item->remarks ?? '-',
                'updated_at' => $fmtAt($item->updated_at),
            ];
        }

        // 2) SKU↔SKU stock balance transfers
        if (! empty($flags['has_stock_balances'])) {
            $balRows = StockBalance::query()
                ->select([
                    'id', 'from_sku', 'to_sku', 'from_adjust_qty', 'to_adjust_qty',
                    'from_available_qty', 'to_available_qty', 'from_warehouse_id', 'to_warehouse_id',
                    'transferred_by', 'transferred_at', 'created_at',
                ])
                ->where(function ($q) use ($skuCandidates) {
                    $q->whereIn('from_sku', $skuCandidates)
                        ->orWhereIn('to_sku', $skuCandidates);
                })
                ->orderByDesc('id')
                ->limit($balanceLimit)
                ->get();

            foreach ($balRows as $row) {
                $fromSku = strtoupper(trim((string) $row->from_sku));
                $toSku = strtoupper(trim((string) $row->to_sku));
                $isFrom = $fromSku === $normalizedSku;
                $qty = $isFrom
                    ? -1 * abs((float) ($row->from_adjust_qty ?? 0))
                    : abs((float) ($row->to_adjust_qty ?? 0));
                $fromWh = $warehouses[$row->from_warehouse_id] ?? null;
                $toWh = $warehouses[$row->to_warehouse_id] ?? null;
                $occurred = $row->transferred_at ?: $row->created_at;
                $movements[] = [
                    'source' => 'stock_balances',
                    'movement_type' => 'stock_balance',
                    'type_label' => 'Stock Balance (SKU↔SKU)',
                    'sku' => $isFrom ? $row->from_sku : $row->to_sku,
                    'qty' => $qty,
                    'on_hand' => $isFrom ? $row->from_available_qty : $row->to_available_qty,
                    'verified_stock' => null,
                    'to_adjust' => $qty,
                    'location' => ($fromWh && $toWh) ? ($fromWh.' → '.$toWh) : ($fromWh ?: ($toWh ?: '—')),
                    'reason' => ($row->from_sku ?: '?').' → '.($row->to_sku ?: '?'),
                    'by' => $row->transferred_by ?: '—',
                    'at' => $fmtAt($occurred),
                    'at_raw' => $toTs($occurred),
                    'meta' => '',
                    'approved_by' => $row->transferred_by,
                    'approved_at' => $fmtAt($occurred),
                    'remarks' => '-',
                    'updated_at' => $fmtAt($occurred),
                ];
            }
        }

        // 3) Daily sales / restocks from Shopify INV snapshots (recent window only)
        if (! empty($flags['has_shopify_hist'])) {
            $snapStart = now('America/Los_Angeles')->subDays($snapLimit)->toDateString();
            $snapRows = ShopifySkuInventoryHistory::query()
                ->select([
                    'sku', 'sold_quantity', 'restocked_quantity', 'closing_inventory',
                    'opening_inventory', 'snapshot_date', 'pst_end_datetime',
                ])
                ->whereIn('sku', $skuCandidates)
                ->where('snapshot_date', '>=', $snapStart)
                ->where(function ($q) {
                    $q->where('sold_quantity', '>', 0)
                        ->orWhere('restocked_quantity', '>', 0);
                })
                ->orderByDesc('snapshot_date')
                ->limit($snapLimit)
                ->get();

            foreach ($snapRows as $row) {
                $snapDate = $row->snapshot_date
                    ? Carbon::parse($row->snapshot_date)
                    : null;
                $meta = $snapDate ? $snapDate->format('j M') : '';
                $day = $snapDate ? $snapDate->copy()->startOfDay() : null;

                if ((int) ($row->sold_quantity ?? 0) > 0) {
                    $occurred = $row->pst_end_datetime ?: $day;
                    $soldQty = -1 * abs((int) $row->sold_quantity);
                    $movements[] = [
                        'source' => 'shopifysku_inventory_history',
                        'movement_type' => 'sale',
                        'type_label' => 'Sales',
                        'sku' => $row->sku,
                        'qty' => $soldQty,
                        'on_hand' => $row->closing_inventory,
                        'verified_stock' => $row->opening_inventory,
                        'to_adjust' => $soldQty,
                        'location' => 'Shopify',
                        'reason' => 'Daily sold (snapshot)',
                        'by' => 'System',
                        'at' => $fmtAt($occurred),
                        'at_raw' => $toTs($occurred),
                        'meta' => $meta,
                        'approved_by' => 'System',
                        'approved_at' => $fmtAt($occurred),
                        'remarks' => '-',
                        'updated_at' => $fmtAt($occurred),
                    ];
                }
                if ((int) ($row->restocked_quantity ?? 0) > 0) {
                    $occurred = $row->pst_end_datetime ?: $day;
                    $restockQty = abs((int) $row->restocked_quantity);
                    $movements[] = [
                        'source' => 'shopifysku_inventory_history',
                        'movement_type' => 'restock',
                        'type_label' => 'Restock / Return (snapshot)',
                        'sku' => $row->sku,
                        'qty' => $restockQty,
                        'on_hand' => $row->closing_inventory,
                        'verified_stock' => $row->opening_inventory,
                        'to_adjust' => $restockQty,
                        'location' => 'Shopify',
                        'reason' => 'Daily restocked (snapshot)',
                        'by' => 'System',
                        'at' => $fmtAt($occurred),
                        'at_raw' => $toTs($occurred),
                        'meta' => $meta,
                        'approved_by' => 'System',
                        'approved_at' => $fmtAt($occurred),
                        'remarks' => '-',
                        'updated_at' => $fmtAt($occurred),
                    ];
                }
            }
        }

        // 4) Manual / CSV inventory logs
        if (! empty($flags['has_inventory_logs'])) {
            $logRows = InventoryLog::query()
                ->select([
                    'sku', 'qty_change', 'new_qty', 'old_qty', 'change_source',
                    'notes', 'created_by', 'created_at', 'pushed_to_shopify',
                ])
                ->whereIn('sku', $skuCandidates)
                ->orderByDesc('id')
                ->limit($logLimit)
                ->get();

            foreach ($logRows as $row) {
                $qty = $row->qty_change;
                if ($qty === null || $qty === '') {
                    $qty = ((int) ($row->new_qty ?? 0)) - ((int) ($row->old_qty ?? 0));
                }
                $occurred = $row->created_at;
                $movements[] = [
                    'source' => 'inventory_logs',
                    'movement_type' => 'inventory_log',
                    'type_label' => 'Inventory Log / Push',
                    'sku' => $row->sku,
                    'qty' => (float) $qty,
                    'on_hand' => $row->new_qty,
                    'verified_stock' => $row->old_qty,
                    'to_adjust' => $qty,
                    'location' => '—',
                    'reason' => $row->change_source ?: ($row->notes ?: 'Qty change'),
                    'by' => $row->created_by ?: '—',
                    'at' => $fmtAt($occurred),
                    'at_raw' => $toTs($occurred),
                    'meta' => $row->pushed_to_shopify ? 'Pushed to Shopify' : '',
                    'approved_by' => $row->created_by,
                    'approved_at' => $fmtAt($occurred),
                    'remarks' => $row->notes ?? '-',
                    'updated_at' => $fmtAt($occurred),
                ];
            }
        }

        usort($movements, static function ($a, $b) {
            return ($b['at_raw'] ?? 0) <=> ($a['at_raw'] ?? 0);
        });

        if (count($movements) > $maxPayload) {
            $movements = array_slice($movements, 0, $maxPayload);
        }

        $payload = array_map(static function (array $m) {
            unset($m['at_raw']);

            return $m;
        }, $movements);

        $result = [
            'data' => $payload,
            'movements' => $payload,
            'sku' => $sku,
            'truncated' => count($payload) >= $maxPayload,
        ];
        Cache::put($cacheKey, $result, 60);

        return response()->json($result);
    }

    /**
     * Returns Shopify Admin URL for this SKU's inventory adjustment history.
     * Shopify does not expose adjustment rows via API; inventoryHistoryUrl is the supported link.
     */
    public function getShopifyInventoryHistoryUrl(Request $request)
    {
        $sku = trim((string) $request->input('sku', ''));
        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU is required.'], 422);
        }

        $normalized = strtoupper(preg_replace('/\s+/u', ' ', $sku));
        $row = ShopifySku::whereRaw('UPPER(TRIM(sku)) = ?', [$normalized])->first();
        if (!$row || empty($row->variant_id)) {
            return response()->json([
                'success' => false,
                'message' => 'SKU not found in Shopify sync or variant ID missing. Run Shopify SKU sync first.',
            ], 404);
        }

        $base = $this->shopifyDomain;
        if (!str_starts_with($base, 'http')) {
            $base = 'https://' . ltrim($base, '/');
        }
        $base = rtrim($base, '/');
        $graphqlUrl = $base . '/admin/api/2025-01/graphql.json';

        $variantGid = str_starts_with((string) $row->variant_id, 'gid://')
            ? $row->variant_id
            : 'gid://shopify/ProductVariant/' . $row->variant_id;

        $query = <<<'GQL'
query GetInventoryHistoryUrl($variantId: ID!) {
  productVariant(id: $variantId) {
    inventoryItem {
      inventoryHistoryUrl
    }
  }
}
GQL;

        $response = Http::timeout(20)->withHeaders([
            'Content-Type' => 'application/json',
            'X-Shopify-Access-Token' => config('services.shopify.access_token') ?: $this->shopifyPassword,
        ])->post($graphqlUrl, [
            'query' => $query,
            'variables' => ['variantId' => $variantGid],
        ]);

        $historyUrl = null;
        if ($response->successful()) {
            $json = $response->json();
            if (!empty($json['errors'])) {
                Log::warning('Shopify GraphQL inventoryHistoryUrl errors', ['errors' => $json['errors']]);
            } else {
                $historyUrl = data_get($json, 'data.productVariant.inventoryItem.inventoryHistoryUrl');
            }
        }

        if (empty($historyUrl)) {
            $vid = (string) $row->variant_id;
            if (preg_match('/(\d+)\s*$/', $vid, $m)) {
                $variantNumericId = $m[1];
            } else {
                $variantNumericId = preg_replace('/\D/', '', $vid);
            }
            $restVariant = $this->shopifyHttp()->timeout(15)
                ->get($base . '/admin/api/2025-01/variants/' . $variantNumericId . '.json');
            $invItemId = data_get($restVariant->json(), 'variant.inventory_item_id');
            if ($invItemId) {
                $itemGid = 'gid://shopify/InventoryItem/' . $invItemId;
                $q2 = <<<'GQL'
query GetInvHistory($id: ID!) {
  inventoryItem(id: $id) {
    inventoryHistoryUrl
  }
}
GQL;
                $r2 = Http::timeout(20)->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Shopify-Access-Token' => config('services.shopify.access_token') ?: $this->shopifyPassword,
                ])->post($graphqlUrl, [
                    'query' => $q2,
                    'variables' => ['id' => $itemGid],
                ]);
                if ($r2->successful()) {
                    $j2 = $r2->json();
                    $historyUrl = data_get($j2, 'data.inventoryItem.inventoryHistoryUrl');
                }
            }
        }

        if (empty($historyUrl)) {
            return response()->json([
                'success' => false,
                'message' => 'Could not load Shopify adjustment history link. Check API token (read_inventory) and variant.',
            ], 404);
        }

        return response()->json(['success' => true, 'url' => $historyUrl]);
    }

    public function toggleHide(Request $request)
    {
        $latestRecord = Inventory::where('sku', $request->sku)->latest()->first();

        if ($latestRecord) {
            $latestRecord->update(['is_hide' => 1]);
            return response()->json(['success' => true]);
        }

        return response()->json(['success' => false, 'message' => 'Record not found.']);
    }


    public function getHiddenRows()
    {
        $latestHiddenIds = Inventory::select(DB::raw('MAX(id) as latest_id'))
            ->where('is_hide', 1)
            ->groupBy('sku')
            ->pluck('latest_id');

            Inventory::where('is_hide', 1)
            ->whereNotIn('id', $latestHiddenIds)
            ->update(['is_hide' => 0]);

        $hiddenRecords = Inventory::whereIn('id', $latestHiddenIds)->get();

        $data = $hiddenRecords->map(function ($item) {
            return [
                'sku' => $item->sku,
                'verified_stock' => $item->verified_stock,
                'to_adjust' => $item->to_adjust,
                'loss_gain' => $item->loss_gain, // already stored in DB
                'reason' => $item->reason,
                'approved_by' => $item->approved_by,
                'approved_at' => $item->approved_at 
                    ? Carbon::parse($item->approved_at)->timezone('America/New_York')->format('Y-m-d H:i:s') 
                    : null,
                'remarks' => $item->remarks ?? '-',
            ];
        });

        return response()->json(['data' => $data]);
    }


    public function unhideMultipleRows(Request $request)
    {
        $skus = $request->skus ?? [];

        foreach ($skus as $sku) {
            $latest = Inventory::where('sku', $sku)->where('is_hide', 1)->latest()->first();
            if ($latest) {
                $latest->update(['is_hide' => 0]);
            }
        }

        return response()->json(['success' => true]);
    }

    /**
     * Push a saved verification row to Shopify. Called after Accept so the page does not wait.
     */
    public function pushVerificationShopifyAdjustment(Request $request)
    {
        $request->validate([
            'inventory_id' => 'required|integer|exists:inventories,id',
        ]);

        $record = Inventory::find($request->inventory_id);
        if (! $record) {
            return response()->json([
                'success' => false,
                'message' => 'Adjustment record not found.',
            ], 404);
        }

        if (in_array($record->shopify_adjustment_status, ['success', 'na'], true)) {
            return response()->json($this->shopifyAdjustmentStatusPayload($record, true));
        }

        if ($request->boolean('status_only')) {
            return response()->json($this->shopifyAdjustmentStatusPayload(
                $record,
                in_array($record->shopify_adjustment_status, ['success', 'na'], true)
            ));
        }

        return response()->json($this->finishShopifyAdjustment($record));
    }

    /**
     * @return array<string, mixed>
     */
    public function finishShopifyAdjustment(Inventory $record): array
    {
        $lock = Cache::lock('va:shopify_adjust:'.$record->id, 90);
        try {
            if (! $lock->get()) {
                return [
                    'success' => false,
                    'queued' => true,
                    'inventory_id' => $record->id,
                    'message' => 'Shopify update already in progress.',
                    'shopify_adjustment_status' => 'pending',
                ];
            }
        } catch (\Throwable $e) {
            $lock = null;
        }

        try {
            $record->refresh();
            if (in_array($record->shopify_adjustment_status, ['success', 'na'], true)) {
                return $this->shopifyAdjustmentStatusPayload($record, true);
            }

            $sku = trim((string) $record->sku);
            $toAdjust = (int) $record->to_adjust;

            if ($toAdjust === 0) {
                $record->shopify_adjustment_status = 'na';
                $record->shopify_adjustment_error = null;
                $record->save();

                return [
                    'success' => true,
                    'inventory_id' => $record->id,
                    'message' => 'No Shopify change (0 adjustment).',
                    'shopify_adjustment_status' => 'na',
                ];
            }

            try {
                $result = $this->adjustShopifyInventoryFast($sku, $toAdjust);
            } catch (\Exception $e) {
                $result = ['success' => false, 'error' => $e->getMessage()];
            }

            if ($result['success'] ?? false) {
                $record->shopify_adjustment_status = 'success';
                $record->shopify_adjustment_error = null;
                $record->shopify_adjustment_succeeded_at = Carbon::now('America/New_York');
                $record->save();

                $localQty = $this->applyAdjustmentToLocalShopifySku(
                    $sku,
                    $toAdjust,
                    isset($result['available']) ? (int) $result['available'] : null
                );

                return [
                    'success' => true,
                    'inventory_id' => $record->id,
                    'message' => 'Shopify inventory updated.',
                    'shopify_adjustment_status' => 'success',
                    'shopify_adjustment_error' => null,
                    'shopify_adjustment_succeeded_at' => $record->shopify_adjustment_succeeded_at?->toIso8601String(),
                    'shopify_pull' => $localQty !== null
                        ? ['success' => true, 'message' => 'Inventory updated for this SKU.', 'data' => $localQty]
                        : ['success' => false, 'message' => 'Shopify updated, but this SKU was not found locally.'],
                ];
            }

            $error = (string) ($result['error'] ?? 'Shopify update failed.');

            return $this->persistShopifyAdjustmentOutcome($record, $error);
        } finally {
            try {
                $lock?->release();
            } catch (\Throwable $e) {
                // lock already released or file cache
            }
        }
    }

    /**
     * Rate limits stay pending for the scheduled retry. Other errors fail the row.
     *
     * @return array<string, mixed>
     */
    protected function persistShopifyAdjustmentOutcome(Inventory $record, string $error): array
    {
        $record->shopify_retry_count = (int) $record->shopify_retry_count + 1;

        if (self::isShopifyRateLimitError($error) && (int) $record->shopify_retry_count < 10) {
            $record->shopify_adjustment_status = 'pending';
            $record->shopify_adjustment_error = Str::limit(
                'Shopify is busy (rate limited). Automatic retry scheduled.',
                65000,
                ''
            );
            $record->save();

            return [
                'success' => false,
                'queued' => true,
                'inventory_id' => $record->id,
                'message' => 'Shopify is busy. This row will retry automatically.',
                'shopify_adjustment_status' => 'pending',
                'shopify_adjustment_error' => $record->shopify_adjustment_error,
            ];
        }

        $record->shopify_adjustment_status = 'failed';
        $record->shopify_adjustment_error = Str::limit($error, 65000, '');
        $record->save();

        return [
            'success' => false,
            'inventory_id' => $record->id,
            'message' => $error,
            'shopify_adjustment_status' => 'failed',
            'shopify_adjustment_error' => $record->shopify_adjustment_error,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function shopifyAdjustmentStatusPayload(Inventory $record, bool $success): array
    {
        $pull = null;
        if ($record->shopify_adjustment_status === 'success') {
            $localQty = $this->localShopifyQtyPayload((string) $record->sku);
            $pull = $localQty !== null
                ? ['success' => true, 'message' => 'Inventory updated for this SKU.', 'data' => $localQty]
                : null;
        }

        return [
            'success' => $success,
            'queued' => $record->shopify_adjustment_status === 'pending',
            'inventory_id' => $record->id,
            'message' => $success
                ? 'Shopify inventory already updated.'
                : (string) ($record->shopify_adjustment_error ?: 'Shopify update is still running.'),
            'shopify_adjustment_status' => $record->shopify_adjustment_status,
            'shopify_adjustment_error' => $record->shopify_adjustment_error,
            'shopify_adjustment_succeeded_at' => $record->shopify_adjustment_succeeded_at?->toIso8601String(),
            'shopify_pull' => $pull,
        ];
    }

    /**
     * @return array<string, int|float>|null
     */
    protected function localShopifyQtyPayload(string $sku): ?array
    {
        $normalized = strtoupper(preg_replace('/\s+/u', ' ', trim($sku)));
        $row = ShopifySku::firstForProductSku($sku)
            ?: ShopifySku::whereRaw('UPPER(TRIM(sku)) = ?', [$normalized])->first();
        if (! $row) {
            return null;
        }

        $available = (int) ($row->available_to_sell ?? $row->inv ?? 0);
        $onHand = (int) ($row->on_hand ?? $available);
        $l30 = (float) ($row->quantity ?? 0);
        $dil = $available !== 0 ? round($l30 / $available, 2) : 0;

        return [
            'INV' => $available,
            'L30' => $l30,
            'DIL' => $dil,
            'ON_HAND' => $onHand,
            'COMMITTED' => (int) ($row->committed ?? 0),
            'AVAILABLE_TO_SELL' => $available,
            'UNAVAILABLE' => (int) ($row->unavailable ?? 0),
            'INCOMING' => (int) ($row->incoming ?? 0),
        ];
    }

    /**
     * Retry Shopify inventory adjustment for a verification row (manual or scheduled auto-retry).
     */
    public function retryVerificationShopifyAdjustment(Request $request)
    {
        $request->validate([
            'inventory_id' => 'required|integer|exists:inventories,id',
        ]);

        $record = Inventory::find($request->inventory_id);
        if (! $record || ! in_array($record->shopify_adjustment_status, ['failed', 'pending'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'This row is not waiting for a Shopify retry.',
            ], 400);
        }

        if ((int) $record->shopify_retry_count >= 10) {
            return response()->json([
                'success' => false,
                'message' => 'Maximum retry attempts (10) reached. Update inventory in Shopify manually if needed.',
            ], 400);
        }

        if ((float) $record->to_adjust == 0) {
            return response()->json([
                'success' => false,
                'message' => 'No adjustment quantity to push.',
            ], 400);
        }

        $payload = $this->finishShopifyAdjustment($record);
        $status = $payload['shopify_adjustment_status'] ?? 'failed';

        return response()->json($payload, ($payload['success'] ?? false) || $status === 'pending' ? 200 : 422);
    }

    /**
     * Retry failed Shopify inventory update
     */
    public function retryShopifyUpdate(Request $request)
    {
        $request->validate([
            'log_id' => 'required|integer'
        ]);

        $log = ShopifyInventoryLog::find($request->log_id);

        if (!$log) {
            return response()->json([
                'success' => false,
                'message' => 'Log entry not found'
            ], 404);
        }

        if ($log->status === 'success') {
            return response()->json([
                'success' => true,
                'message' => 'Inventory already updated successfully'
            ]);
        }

        if (!$log->shouldRetry()) {
            return response()->json([
                'success' => false,
                'message' => 'Maximum retry attempts reached'
            ], 400);
        }

        // Reset status and dispatch new job
        $log->update([
            'status' => 'pending',
            'error_message' => null
        ]);

        UpdateShopifyInventoryJob::dispatch($log->id, $log->sku, $log->quantity_adjustment);

        return response()->json([
            'success' => true,
            'message' => 'Retry queued successfully'
        ]);
    }

    /**
     * Get Shopify update status
     */
    public function getShopifyUpdateStatus(Request $request)
    {
        $request->validate([
            'log_id' => 'required|integer'
        ]);

        $log = ShopifyInventoryLog::find($request->log_id);

        if (!$log) {
            return response()->json([
                'success' => false,
                'message' => 'Log entry not found'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'sku' => $log->sku,
                'status' => $log->status,
                'attempt' => $log->attempt,
                'max_attempts' => $log->max_attempts,
                'error_message' => $log->error_message,
                'can_retry' => $log->shouldRetry(),
                'succeeded_at' => $log->succeeded_at?->toISOString(),
                'last_attempt_at' => $log->last_attempt_at?->toISOString(),
            ]
        ]);
    }

    /**
     * Get pending/failed Shopify updates
     */
    public function getPendingShopifyUpdates()
    {
        $pending = ShopifyInventoryLog::whereIn('status', ['pending', 'processing', 'failed'])
            ->where('attempt', '<', DB::raw('max_attempts'))
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get()
            ->map(function ($log) {
                return [
                    'id' => $log->id,
                    'sku' => $log->sku,
                    'adjustment' => $log->quantity_adjustment,
                    'status' => $log->status,
                    'attempt' => $log->attempt,
                    'error' => $log->error_message,
                    'created_at' => $log->created_at->toISOString(),
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $pending
        ]);
    }

    /**
     * Fallback editors if Apps Script cannot grant domain-wide access.
     * Keep this list tiny — posting every teammate times the export out.
     *
     * @return array<int, string>
     */
    public static function shareEmailsForExport(?string $currentEmail, string $shareDomain = '5core.com'): array
    {
        $shareDomain = strtolower(trim($shareDomain)) ?: '5core.com';
        $shareEmails = [];
        $normalized = strtolower(trim((string) $currentEmail));
        if ($normalized !== '' && str_ends_with($normalized, '@'.$shareDomain)) {
            $shareEmails[] = $normalized;
        }
        foreach (['inventory@'.$shareDomain, 'president@'.$shareDomain] as $fallbackEmail) {
            if (! in_array($fallbackEmail, $shareEmails, true)) {
                $shareEmails[] = $fallbackEmail;
            }
        }

        return $shareEmails;
    }

    /**
     * Build an .xlsx anyone can open — Workspace cannot block this like a public Google link.
     *
     * @param  array<int, array<string, mixed>>  $data
     * @return array{filename: string, base64: string}
     */
    public static function excelPayloadFromRows(array $data): array
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Verification Adjustment');

        $headers = array_keys($data[0]);
        $sheet->fromArray($headers, null, 'A1');

        $rowNum = 2;
        foreach ($data as $item) {
            $line = [];
            foreach ($headers as $header) {
                $line[] = $item[$header] ?? '';
            }
            $sheet->fromArray($line, null, 'A'.$rowNum, true);
            $rowNum++;
        }

        $lastCol = $sheet->getHighestColumn();
        $sheet->getStyle('A1:'.$lastCol.'1')->applyFromArray([
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'F3F3F3'],
            ],
        ]);
        $sheet->freezePane('A2');
        foreach (range('A', $lastCol) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $tmp = tmpfile();
        if ($tmp === false) {
            throw new \RuntimeException('Could not create a temporary export file');
        }
        $path = stream_get_meta_data($tmp)['uri'];
        (new Xlsx($spreadsheet))->save($path);
        $binary = file_get_contents($path);
        fclose($tmp);
        $spreadsheet->disconnectWorksheets();

        if ($binary === false) {
            throw new \RuntimeException('Could not read the export file');
        }

        return [
            'filename' => 'verification-adjustment-'.now()->format('Y-m-d-His').'.xlsx',
            'base64' => base64_encode($binary),
        ];
    }

    /**
     * Export creates a brand-new Google Spreadsheet via Apps Script.
     * Does not write into the existing 4-sheet workbook.
     */
    public function exportToGoogleSheets(Request $request)
    {
        try {
            $data = $request->input('data', []);

            if (is_string($data)) {
                $decoded = json_decode($data, true);
                $data = is_array($decoded) ? $decoded : [];
            }

            if (!is_array($data) || $data === []) {
                return response()->json([
                    'success' => false,
                    'message' => 'No data to export'
                ], 400);
            }

            $appsScriptUrl = config('services.google_apps_script.export_url');
            if (empty($appsScriptUrl)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Google Apps Script URL not configured. Please add GOOGLE_APPS_SCRIPT_EXPORT_URL to your .env file.'
                ], 500);
            }

            $shareDomain = (string) config('services.google_apps_script.share_domain', '5core.com');
            $shareAnyoneRole = strtolower((string) config('services.google_apps_script.share_anyone_role', 'writer')) ?: 'writer';
            if (! in_array($shareAnyoneRole, ['reader', 'commenter', 'writer'], true)) {
                $shareAnyoneRole = 'writer';
            }

            $payload = [
                'data' => $data,
                'sheetTitle' => 'Verification Adjustment',
                'spreadsheetId' => '',
                'shareAnyone' => true,
                'shareAnyoneRole' => $shareAnyoneRole,
                'shareDomain' => $shareDomain,
                'shareRole' => 'writer',
                'shareEmails' => self::shareEmailsForExport(Auth::user()?->email, $shareDomain),
            ];

            Log::info('Creating new Google Sheet via Apps Script', [
                'url' => $appsScriptUrl,
                'rows' => count($data),
                'shareAnyoneRole' => $shareAnyoneRole,
            ]);

            $response = Http::timeout(90)
                ->connectTimeout(15)
                ->acceptJson()
                ->withHeaders([
                    'Content-Type' => 'application/json',
                ])
                ->post($appsScriptUrl, $payload);

            if (! $response->successful()) {
                Log::error('Google Apps Script request failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Failed to create Google Sheet. Check the Apps Script deployment URL and permissions.'
                ], 500);
            }

            $result = $response->json();
            if (! is_array($result) || empty($result['success'])) {
                Log::error('Google Apps Script returned error', ['result' => $result]);

                return response()->json([
                    'success' => false,
                    'message' => $result['message'] ?? 'Export failed'
                ], 500);
            }

            return response()->json([
                'success' => true,
                'message' => 'New Google Sheet created',
                'spreadsheetId' => $result['spreadsheetId'] ?? null,
                'spreadsheetUrl' => $result['spreadsheetUrl'] ?? null,
                'sheetName' => $result['sheetName'] ?? null,
                'rowsWritten' => $result['rowsWritten'] ?? count($data),
                'sharing' => $result['sharing'] ?? null,
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to export to Google Sheets', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to export to Google Sheets: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Apply Adjust Quantity (AQ) updates from the Lost/Gain screen: net positive to_adjust against negatives up to total positive.
     */
    public function adjustLostGainQuantities(Request $request)
    {
        $validated = $request->validate([
            'updates' => 'required|array|min:1',
            'updates.*.inventory_id' => 'required|integer|exists:inventories,id',
            'updates.*.to_adjust' => 'required|numeric',
            'updates.*.loss_gain' => 'nullable|numeric',
            'kind' => 'nullable|in:aq,av',
        ]);

        $kind = $validated['kind'] ?? 'aq';

        $batchUuid = (string) Str::uuid();
        $userId = Auth::id();
        $updated = 0;

        try {
            DB::beginTransaction();

            foreach ($validated['updates'] as $u) {
                $inv = Inventory::where('id', $u['inventory_id'])
                    ->whereNull('type')
                    ->where('is_approved', true)
                    ->lockForUpdate()
                    ->first();

                if (!$inv) {
                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' => 'Inventory not found or not eligible for adjustment (ID '.$u['inventory_id'].'). Reload and try again.',
                    ], 422);
                }

                $oldTo = (int) $inv->to_adjust;
                $oldLoss = $inv->loss_gain;
                $newTo = (int) round((float) $u['to_adjust']);
                $newLoss = array_key_exists('loss_gain', $u) && $u['loss_gain'] !== null
                    ? round((float) $u['loss_gain'], 2)
                    : $inv->loss_gain;

                if ($oldTo === $newTo && (string) $oldLoss === (string) $newLoss) {
                    continue;
                }

                LostGainAqHistory::create([
                    'batch_uuid' => $batchUuid,
                    'kind' => $kind,
                    'user_id' => $userId,
                    'inventory_id' => $inv->id,
                    'sku' => $inv->sku,
                    'old_to_adjust' => $oldTo,
                    'new_to_adjust' => $newTo,
                    'old_loss_gain' => $oldLoss,
                    'new_loss_gain' => $newLoss,
                ]);

                $inv->to_adjust = $newTo;
                $inv->loss_gain = $newLoss;
                $inv->save();
                $updated++;
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Updated {$updated} record(s).",
                'batch_uuid' => $batchUuid,
                'updated' => $updated,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('adjustLostGainQuantities failed', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function getLostGainAqHistory(Request $request)
    {
        // Allow large lists for the History panel (newest first). Hard-capped for safety.
        $limit = min(10000, max(1, (int) $request->input('limit', 500)));

        $rows = LostGainAqHistory::query()
            ->with(['user' => function ($q) {
                $q->select('id', 'email');
            }])
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->map(function ($h) {
                return [
                    'batch_uuid' => $h->batch_uuid,
                    'kind' => $h->kind ?? 'aq',
                    'sku' => $h->sku,
                    'inventory_id' => $h->inventory_id,
                    'old_to_adjust' => $h->old_to_adjust,
                    'new_to_adjust' => $h->new_to_adjust,
                    'old_loss_gain' => $h->old_loss_gain,
                    'new_loss_gain' => $h->new_loss_gain,
                    'user_email' => $h->user ? $h->user->email : null,
                    'created_at' => $h->created_at
                        ? Carbon::parse($h->created_at)->timezone('America/New_York')->format('j M, g:i A')
                        : '-',
                ];
            });

        return response()->json(['data' => $rows]);
    }

    private function forgetSkuHistoryCache(?string $sku): void
    {
        $sku = trim((string) $sku);
        if ($sku === '') {
            return;
        }

        $normalizedSku = strtoupper(preg_replace('/\s+/u', ' ', $sku));
        Cache::forget('sku-hist:v3:'.$normalizedSku);
    }

}
