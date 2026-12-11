<?php

namespace App\Http\Controllers\ProductMaster;

use App\Http\Controllers\ProductMaster\Concerns\GuardsMarketplaceApiConfiguration;
use App\Http\Controllers\ProductMaster\Concerns\RetriesMarketplacePush;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\Controller;
use App\Models\AmazonDatasheet;
use App\Models\AmazonListingRaw;
use App\Models\Ebay2Metric;
use App\Models\Ebay3Metric;
use App\Models\EbayMetric;
use App\Models\MarketplacePushLog;
use App\Models\Permission;
use App\Models\ProductMaster;
use App\Models\ShortTitle;
use App\Models\ShopifySku;
use App\Models\StoreListingPrice;
use App\Models\User;
use App\Services\AmazonSpApiService;
use App\Services\Ebay2ApiService;
use App\Services\EbayApiService;
use App\Services\EbayThreeApiService;
use App\Services\FaireService;
use App\Services\MacysApiService;
use App\Services\ReverbApiService;
use App\Services\SheinApiService;
use App\Services\ShopifyApiService;
use App\Services\StorePriceSyncService;
use App\Services\MarketplaceTitlePushService;
use App\Services\Support\AllMarketplaceChannelRegistry;
use App\Services\Support\MarketplaceCharacterLimits;
use Illuminate\Validation\Rule;
use App\Services\Support\ShopifyBulletPointsFormatter;
use App\Services\TemuApiService;
use App\Services\TikTokShopService;
use App\Services\TitleMasterDataService;
use App\Services\WalmartService;
use App\Services\WayfairApiService;
use App\Support\OpenAiRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ProductMasterController extends Controller
{
    use GuardsMarketplaceApiConfiguration;
    use RetriesMarketplacePush;

    protected $apiController;

    public function __construct(ApiController $apiController)
    {
        $this->apiController = $apiController;
    }

    /**
     * Handle dynamic route parameters and return a view.
     */
    public function product_master_index(Request $request)
    {
        // Fetch all products sorted by ID first
        $allProducts = DB::table('product_master')->orderBy('id', 'asc')->get();

        // Group products by parent while maintaining original order for non-parent items
        $sortedProducts = [];
        $processedParents = [];

        foreach ($allProducts as $product) {
            // If this product has a parent and we haven't processed this parent group yet
            if ($product->parent && ! in_array($product->parent, $processedParents)) {
                // Get all products with this parent
                $grouped = $allProducts->where('parent', $product->parent);
                foreach ($grouped as $item) {
                    $sortedProducts[] = (array) $item; // Convert to array
                }
                $processedParents[] = $product->parent;
            }
            // If this product doesn't have a parent and hasn't been added yet
            elseif (! $product->parent && ! in_array($product->id, array_column($sortedProducts, 'id'))) {
                $sortedProducts[] = (array) $product; // Convert to array
            }
        }

        // Calculate statistics
        $totalSKUs = count($sortedProducts);
        $parentCount = collect($sortedProducts)->filter(function ($product) {
            return strpos($product['sku'], 'PARENT') !== false;
        })->count();
        // Calculate total LP and CP
        $totalLP = collect($sortedProducts)->sum('lp');
        $totalCP = collect($sortedProducts)->sum('cp');

        $emails = User::pluck('email')->toArray();

        // Fetch all role-based permissions
        $rolePermissions = Permission::all()->keyBy('role');

        // Build a map: email => columns based on user role
        $emailColumnMap = [];
        foreach ($emails as $email) {
            $user = User::where('email', $email)->first();
            $columns = [];
            if ($user && isset($rolePermissions[$user->role])) {
                $columns = $rolePermissions[$user->role]->permissions['product_lists'] ?? [];
            }
            $emailColumnMap[$email] = $columns;
        }

        // Hardcoded full-access overrides for Product Master (treated like president).
        // These emails always see every column regardless of their role.
        $productMasterFullAccessEmails = [
            'president@5core.com',
            'mgr-content@5core.com',
            'ecomm6@5core.com',
        ];
        foreach ($productMasterFullAccessEmails as $fullAccessEmail) {
            $emailColumnMap[$fullAccessEmail] = [];
        }

        // Get current user permissions based on role
        $userPermissions = [];
        if (auth()->check()) {
            $userRole = auth()->user()->role;
            $rolePermission = Permission::where('role', $userRole)->first();
            $userPermissions = $rolePermission ? $rolePermission->permissions : [];
            // Add whatever was granted to this person by name (Permissions overview → Grant access).
            $userPermissions = \App\Helpers\PermissionHelper::mergeWithGrants(auth()->id(), is_array($userPermissions) ? $userPermissions : []);

            // Hardcoded full-access overrides for Product Master (same as president).
            // Grant every CRUD capability on cp_masters so edit/delete buttons render
            // and the user is never gated by their role's product permissions here.
            $currentEmail = strtolower((string) (auth()->user()->email ?? ''));
            if (in_array($currentEmail, $productMasterFullAccessEmails, true)) {
                $userPermissions = is_array($userPermissions) ? $userPermissions : [];
                $userPermissions['cp_masters'] = ['create', 'edit', 'delete', 'view'];
            }
        }

        return view('productmaster', [
            'products' => $sortedProducts,
            'totalSKUs' => $totalSKUs,
            'parentCount' => $parentCount,
            'totalLP' => number_format($totalLP, 2),
            'totalCP' => number_format($totalCP, 2),
            'emails' => $emails,
            'emailColumnMap' => $emailColumnMap, // Pass this to Blade
            'permissions' => $userPermissions, // Pass user permissions to view
        ]);
    }

    /**
     * Flatten a ProductMaster model to the JSON shape used by the CP Master table and store() responses.
     */
    protected function buildProductMasterJsonRow(ProductMaster $product): array
    {
        $row = [
            'id' => $product->id,
            'Parent' => $product->parent,
            'SKU' => $product->sku,
        ];

        $values = $product->Values;
        if (is_array($values)) {
            $row = array_merge($row, $values);
        } elseif (is_string($values)) {
            $decoded = json_decode($values, true);
            if (is_array($decoded)) {
                $row = array_merge($row, $decoded);
            }
        }

        $normalizedSku = str_replace("\u{00a0}", ' ', $product->sku);
        $shopifySku = ShopifySku::where('sku', $normalizedSku)
            ->orWhere('sku', str_replace(' ', "\u{00a0}", $product->sku))
            ->first();

        $shopifyImage = $shopifySku?->image_src ?? null;
        $localImage = $row['image_path'] ?? null;

        if ($localImage && (strpos($localImage, 'storage/') !== false || strpos($localImage, '/storage/') !== false)) {
            $row['image_path'] = '/'.ltrim($localImage, '/');
        } elseif ($shopifyImage) {
            $row['image_path'] = $shopifyImage;
        } elseif ($localImage) {
            $row['image_path'] = '/'.ltrim($localImage, '/');
        } else {
            $row['image_path'] = null;
        }

        $row['shopify_inv'] = $shopifySku?->inv ?? null;
        $row['shopify_quantity'] = $shopifySku?->quantity ?? null;
        $row['Values'] = $product->Values;
        $row = $this->applyFreightAlias($row);

        return ProductMaster::applyComboFreightToRow($row, static function (string $componentSku) {
            $component = ProductMaster::findByCompactSku($componentSku);
            if (! $component) {
                return null;
            }
            $values = is_array($component->Values) ? $component->Values : [];

            return array_merge(['SKU' => $component->sku], $values);
        });
    }

    /**
     * Merge incoming modal Values into the existing JSON.
     * The add/edit form omits L/W/H and other extra keys, so a full replace
     * would wipe FRGHT, dimensions, shipping, verified_data, etc.
     */
    protected function mergeProductMasterValues(array $existing, array $incoming): array
    {
        $hasDimensions = $this->hasPositiveNumber($incoming['l'] ?? null)
            && $this->hasPositiveNumber($incoming['w'] ?? null)
            && $this->hasPositiveNumber($incoming['h'] ?? null);

        if (! $hasDimensions) {
            unset($incoming['frght'], $incoming['cbm'], $incoming['lp']);
        }

        foreach ($incoming as $key => $val) {
            if ($val === null || $val === '') {
                continue;
            }
            $existing[$key] = $val;
        }

        $existing = $this->applyFreightAlias($existing);

        foreach (['frght', 'cbm', 'lp', 'l', 'w', 'h'] as $key) {
            if (array_key_exists($key, $existing) && ($existing[$key] === null || $existing[$key] === '')) {
                unset($existing[$key]);
            }
        }

        return $existing;
    }

    /**
     * Missing MSRP (the M cell) = Amazon listing price for the same SKU × 2, minus one cent.
     * $10 × 2 = $20, shown as $19.99. Parent rows stay blank. A stored number is left alone.
     *
     * @param  \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, AmazonDatasheet>>|null  $amazonSheets
     */
    protected function msrpFromAmazonPrice(string $sku, mixed $current, $amazonSheets): ?float
    {
        if ($amazonSheets === null || stripos($sku, 'PARENT') !== false || ! $this->msrpIsMissing($current)) {
            return null;
        }

        $key = AmazonDatasheet::normalizeSkuForLookup($sku);
        if ($key === '') {
            return null;
        }

        $sheet = AmazonDatasheet::pickBestForProductSku($sku, $amazonSheets->get($key));
        if (! $sheet || ! is_numeric($sheet->price) || (float) $sheet->price <= 0) {
            return null;
        }

        return round(((float) $sheet->price * 2) - 0.01, 2);
    }

    protected function msrpIsMissing(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        $text = trim((string) $value);
        if ($text === '' || $text === '-' || strcasecmp($text, 'null') === 0 || strcasecmp($text, 'undefined') === 0) {
            return true;
        }

        return ! is_numeric($text);
    }

    /**
     * Write filled MSRP into product_master.Values without a model save
     * (a model save recalculates LP / freight).
     *
     * @param  array<int, float>  $saves  product id => msrp
     */
    protected function persistAutoMsrp(array $saves): void
    {
        if ($saves === []) {
            return;
        }

        $now = now();
        foreach (array_chunk($saves, 200, true) as $chunk) {
            DB::transaction(function () use ($chunk, $now) {
                foreach ($chunk as $id => $msrp) {
                    DB::update(
                        'UPDATE product_master SET `Values` = JSON_SET(IF(`Values` IS NULL, JSON_OBJECT(), `Values`), ?, CAST(? AS DECIMAL(12,2))), updated_at = ? WHERE id = ? AND deleted_at IS NULL AND (`Values` IS NULL OR JSON_VALID(`Values`))',
                        ['$.msrp', $msrp, $now, $id]
                    );
                }
            });
        }
    }

    protected function hasPositiveNumber(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }
        if (is_string($value)) {
            $value = trim(str_replace(',', '', $value));
        }

        return is_numeric($value) && (float) $value > 0;
    }

    /**
     * Header label is "FRG"; missing-data saves sometimes wrote Values.frg instead of frght.
     */
    protected function applyFreightAlias(array $row): array
    {
        if ((empty($row['frght']) || $row['frght'] === null || $row['frght'] === '')
            && ! empty($row['frg'])) {
            $row['frght'] = $row['frg'];
        }

        return $row;
    }

    public function getViewProductData(Request $request)
    {
        // `lite` (used by Image Master): only identity + image columns, no website prices / freight work.
        $lite = $request->boolean('lite');

        // Fetch all products from the database ordered by parent and SKU
        $productQuery = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc');
        if ($lite) {
            $productQuery->select(array_merge(
                ['id', 'parent', 'sku', 'main_image', 'Values'],
                array_map(fn ($i) => 'image'.$i, range(1, 20))
            ));
        }
        $products = $productQuery->get();

        // Same row match as before (NBSP → space, last id wins). Only the columns this table reads.
        $shopifySkus = ShopifySku::query()
            ->orderBy('id')
            ->get(['id', 'sku', 'inv', 'quantity', 'image_src'])
            ->keyBy(function ($item) {
                return str_replace("\u{00a0}", ' ', (string) $item->sku);
            });

        $amazonSheets = null;
        if (! $lite) {
            $amazonSheets = AmazonDatasheet::query()
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->get(['id', 'sku', 'price', 'updated_at'])
                ->groupBy(fn ($row) => AmazonDatasheet::normalizeSkuForLookup((string) $row->sku));
        }

        $storePricesByNorm = [];
        if (! $lite && Schema::hasTable('store_listing_prices')) {
            foreach (StoreListingPrice::query()->get() as $storeRow) {
                $storeKey = ShopifySku::normalizeSkuForShopifyLookup((string) $storeRow->sku);
                if ($storeKey === '') {
                    continue;
                }
                $existing = $storePricesByNorm[$storeKey] ?? null;
                if ($existing === null || ($storeRow->is_variant && ! $existing->is_variant)) {
                    $storePricesByNorm[$storeKey] = $storeRow;
                }
            }
        }

        // Prepare data in the same format as your sheet (flatten Values)
        $result = [];
        $msrpSaves = [];
        foreach ($products as $product) {
            if ($lite) {
                $row = [
                    'id' => $product->id,
                    'Parent' => $product->parent,
                    'SKU' => $product->sku,
                    'main_image' => $product->main_image,
                ];
                for ($i = 1; $i <= 20; $i++) {
                    $row['image'.$i] = $product->{'image'.$i};
                }
            } else {
            $row = [
                'id' => $product->id,
                'Parent' => $product->parent,
                'SKU' => $product->sku,
                'title150' => $product->title150,
                'title100' => $product->title100,
                'title80' => $product->title80,
                'title75' => $product->title75,
                'title60' => $product->title60,
                'bullet1' => $product->bullet1,
                'bullet2' => $product->bullet2,
                'bullet3' => $product->bullet3,
                'bullet4' => $product->bullet4,
                'bullet5' => $product->bullet5,
                'product_description' => $product->product_description,
                'feature1' => $product->feature1,
                'feature2' => $product->feature2,
                'feature3' => $product->feature3,
                'feature4' => $product->feature4,
                'main_image' => $product->main_image,
                'main_image_brand' => $product->main_image_brand,
                'image1' => $product->image1,
                'image2' => $product->image2,
                'image3' => $product->image3,
                'image4' => $product->image4,
                'image5' => $product->image5,
                'image6' => $product->image6,
                'image7' => $product->image7,
                'image8' => $product->image8,
                'image9' => $product->image9,
                'image10' => $product->image10,
                'image11' => $product->image11,
                'image12' => $product->image12,
                'image13' => $product->image13,
                'image14' => $product->image14,
                'image15' => $product->image15,
                'image16' => $product->image16,
                'image17' => $product->image17,
                'image18' => $product->image18,
                'image19' => $product->image19,
                'image20' => $product->image20,
                'video_product_overview' => $product->video_product_overview,
                'video_product_overview_status' => $product->video_product_overview_status,
                'video_unboxing' => $product->video_unboxing,
                'video_unboxing_status' => $product->video_unboxing_status,
                'video_how_to' => $product->video_how_to,
                'video_how_to_status' => $product->video_how_to_status,
                'video_setup' => $product->video_setup,
                'video_setup_status' => $product->video_setup_status,
                'video_troubleshooting' => $product->video_troubleshooting,
                'video_troubleshooting_status' => $product->video_troubleshooting_status,
                'video_brand_story' => $product->video_brand_story,
                'video_brand_story_status' => $product->video_brand_story_status,
                'video_product_benefits' => $product->video_product_benefits,
                'video_product_benefits_status' => $product->video_product_benefits_status,
            ];
            }

            // Merge the Values array (if not null)
            $valuesArr = null;
            if (is_array($product->Values)) {
                $valuesArr = $product->Values;
            } elseif (is_string($product->Values)) {
                $decodedValues = json_decode($product->Values, true);
                if (is_array($decodedValues)) {
                    $valuesArr = $decodedValues;
                }
            }
            if ($valuesArr !== null) {
                // Lite rows only need the status / image_path keys, not the whole Values blob.
                $row = array_merge($row, $lite ? array_intersect_key($valuesArr, ['status' => 1, 'image_path' => 1]) : $valuesArr);
            }
            if (! $lite) {
                $row = $this->applyFreightAlias($row);
                $filledMsrp = $this->msrpFromAmazonPrice($product->sku, $row['msrp'] ?? null, $amazonSheets);
                if ($filledMsrp !== null) {
                    $row['msrp'] = $filledMsrp;
                    $msrpSaves[(int) $product->id] = $filledMsrp;
                }
            }

            // Add Shopify inv and quantity if available
            // Normalize the product SKU for lookup
            $normalizedSku = str_replace("\u{00a0}", ' ', $product->sku);

            if (isset($shopifySkus[$normalizedSku])) {
                $shopifyData = $shopifySkus[$normalizedSku];
                $row['shopify_inv'] = $shopifyData->inv !== null ? (float) $shopifyData->inv : 0;
                $row['shopify_quantity'] = $shopifyData->quantity !== null ? (float) $shopifyData->quantity : 0;
                $shopifyImage = $shopifyData->image_src ?? null;
            } else {
                $row['shopify_inv'] = 0;
                $row['shopify_quantity'] = 0;
                $shopifyImage = null;
            }

            if (! $lite) {
                $storePrice = $storePricesByNorm[ShopifySku::normalizeSkuForShopifyLookup((string) $product->sku)] ?? null;
                $row['website_price'] = $storePrice?->price;
                $row['website_special_price'] = $storePrice?->special_price;
                $row['website_selling_price'] = $storePrice?->selling_price;
                $row['website_views'] = $storePrice?->views;
                $row['website_sold'] = $storePrice?->sold;
                $row['website_qty'] = $storePrice?->qty;
                $row['website_slug'] = $storePrice?->slug;
            }

            $shopifyImage = $shopifySkus[$normalizedSku]->image_src ?? null;
            // image_path is inside $row (from Values JSON)
            $localImage = isset($row['image_path']) && $row['image_path'] ? $row['image_path'] : null;

            // Priority: Manually uploaded local image > Shopify image
            // If local image exists and is a storage path (manually uploaded), use it
            // Otherwise, fall back to Shopify image
            if ($localImage && (strpos($localImage, 'storage/') !== false || strpos($localImage, '/storage/') !== false)) {
                // Manually uploaded image takes priority
                $row['image_path'] = '/'.ltrim($localImage, '/'); // Use local path, ensure leading slash
            } elseif ($shopifyImage) {
                // Fall back to Shopify image if no manual upload
                $row['image_path'] = $shopifyImage; // Use Shopify URL
            } elseif ($localImage) {
                // Other local images (if any)
                $row['image_path'] = '/'.ltrim($localImage, '/'); // Use local path, ensure leading slash
            } else {
                $row['image_path'] = null;
            }

            $result[] = $row;
        }

        if (! $lite) {
            $result = ProductMaster::applyComboFreightToRows($result);
            $this->persistAutoMsrp($msrpSaves);
        }

        return response()->json([
            'message' => 'Data loaded from database',
            'data' => $result,
            'status' => 200,
        ])->withHeaders([
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    /**
     * Title Master: paginated list + server-side filters (see TitleMasterDataService).
     */
    public function getTitleMasterData(Request $request)
    {
        try {
            return app(TitleMasterDataService::class)->getList($request);
        } catch (\Throwable $e) {
            Log::error('getTitleMasterData failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Failed to load title master data.',
                'error' => $e->getMessage(),
                'status' => 500,
            ], 500);
        }
    }

    /**
     * Lightweight SKU list for Add Title modal (searchable).
     */
    public function getTitleMasterSkuOptions(Request $request)
    {
        try {
            return app(TitleMasterDataService::class)->skuOptions($request);
        } catch (\Throwable $e) {
            Log::error('getTitleMasterSkuOptions failed', ['error' => $e->getMessage()]);

            return response()->json(['data' => [], 'message' => $e->getMessage()], 500);
        }
    }

    public function getProductBySku(Request $request)
    {
        // Get SKU from query param (with spaces)
        $sku = $request->query('sku');

        if (! $sku) {
            return response()->json([
                'message' => 'SKU is required',
                'status' => 400,
            ], 400);
        }

        // Normalize spaces (remove extra, keep inside)
        $sku = preg_replace('/\s+/', ' ', trim($sku));

        // Fetch product
        $product = ProductMaster::where('sku', $sku)->first();

        if (! $product) {
            return response()->json([
                'message' => "Product not found for SKU: {$sku}",
                'status' => 404,
            ], 404);
        }

        // Shopify data - normalize SKU for lookup
        $normalizedSku = str_replace("\u{00a0}", ' ', $sku);
        $shopifySku = ShopifySku::where('sku', $normalizedSku)
            ->orWhere('sku', str_replace(' ', "\u{00a0}", $sku))
            ->first();

        // Build response
        $row = [
            'id' => $product->id,
            'Parent' => $product->parent,
            'SKU' => $product->sku,
        ];

        // Merge values JSON
        $values = $product->Values;
        if (is_array($values)) {
            $row = array_merge($row, $values);
        } elseif (is_string($values)) {
            $decoded = json_decode($values, true);
            if (is_array($decoded)) {
                $row = array_merge($row, $decoded);
            }
        }

        // Shopify fields
        $row['shopify_inv'] = $shopifySku->inv ?? null;
        $row['shopify_quantity'] = $shopifySku->quantity ?? null;

        // Image - Priority: Manually uploaded local image > Shopify image
        $shopifyImage = $shopifySku->image_src ?? null;
        $localImage = $row['image_path'] ?? null;

        // If local image exists and is a storage path (manually uploaded), use it
        // Otherwise, fall back to Shopify image
        if ($localImage && (strpos($localImage, 'storage/') !== false || strpos($localImage, '/storage/') !== false)) {
            // Manually uploaded image takes priority
            $row['image_path'] = '/'.ltrim($localImage, '/');
        } elseif ($shopifyImage) {
            // Fall back to Shopify image if no manual upload
            $row['image_path'] = $shopifyImage;
        } elseif ($localImage) {
            // Other local images (if any)
            $row['image_path'] = '/'.ltrim($localImage, '/');
        } else {
            $row['image_path'] = null;
        }

        return response()->json([
            'message' => 'Product loaded successfully',
            'data' => $row,
            'status' => 200,
        ]);
    }

    /**
     * Store a newly created product in storage.
     */
    public function store(Request $request)
    {
        $request->headers->set('Accept', 'application/json');

        $validated = $request->validate([
            'parent' => 'nullable|string',
            'sku' => 'required|string',
            'Values' => 'nullable',
            'unit' => 'required|string',
            'image' => 'nullable|file|image|max:5120', // 5MB max
        ]);

        // Skip validation for PARENT SKUs
        $sku = $validated['sku'];
        $isParentSku = stripos($sku, 'PARENT') !== false;

        // Validate Values JSON (optional field)
        $values = [];
        if (isset($validated['Values']) && $validated['Values'] !== null) {
            $values = is_array($validated['Values']) ? $validated['Values'] : json_decode($validated['Values'], true);

            if (! is_array($values)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid Values data format',
                ], 422);
            }
        }

        // Skip required field validation for PARENT SKUs
        // Only unit and sku are required, all other fields are optional
        if (! $isParentSku) {
            // Validate numeric fields only if they are provided (optional validation)
            $numericFields = ['label_qty', 'cp', 'wt_act', 'wt_decl', 'w', 'l', 'h'];
            $invalidNumeric = [];

            foreach ($numericFields as $field) {
                if (isset($values[$field]) && $values[$field] !== '' && $values[$field] !== null) {
                    // Normalize value for validation: trim whitespace and remove commas if it's a string
                    $valueToCheck = $values[$field];
                    if (is_string($valueToCheck)) {
                        $valueToCheck = trim(str_replace(',', '', $valueToCheck));
                    }

                    // Check if value is numeric and non-negative (>= 0)
                    if (! is_numeric($valueToCheck) || floatval($valueToCheck) < 0) {
                        $invalidNumeric[] = $field;
                    }
                }
            }

            if (! empty($invalidNumeric)) {
                return response()->json([
                    'success' => false,
                    'message' => 'The following fields must be valid positive numbers: '.implode(', ', $invalidNumeric),
                    'errors' => $invalidNumeric,
                ], 422);
            }

            // Normalize numeric fields for storage (remove commas, trim whitespace)
            foreach ($numericFields as $field) {
                if (isset($values[$field]) && $values[$field] !== '' && $values[$field] !== null && is_string($values[$field])) {
                    $values[$field] = trim(str_replace(',', '', $values[$field]));
                }
            }
        }

        $operation = $request->input('operation', 'create');
        $originalSku = $request->input('original_sku');
        $originalParent = $request->input('original_parent');
        $originalId = $request->input('original_id');

        try {
            // Values array is already prepared above during validation

            // Handle image upload if present
            if ($request->hasFile('image')) {
                $image = $request->file('image');
                $imagePath = $image->store('product_images', 'public');
                $values['image_path'] = 'storage/'.$imagePath;
            }

            if ($operation === 'update') {
                if (! $originalId && ! $originalSku) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Update requires the existing product id or SKU.',
                    ], 422);
                }

                // Prefer id (stable). Fall back to SKU; parent filter only when needed.
                $product = null;
                if ($originalId) {
                    $product = ProductMaster::find($originalId);
                }
                if (! $product && $originalSku) {
                    $bySku = ProductMaster::where('sku', $originalSku)->get();
                    if ($bySku->count() === 1) {
                        $product = $bySku->first();
                    } elseif ($bySku->count() > 1) {
                        if ($originalParent !== null && $originalParent !== '') {
                            $product = $bySku->firstWhere('parent', $originalParent);
                        } else {
                            $product = $bySku->first(function ($row) {
                                return $row->parent === null || $row->parent === '';
                            });
                        }
                    }
                }

                if (! $product) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Product not found for update.',
                    ], 404);
                }

                // Prepare for possible image deletion
                $oldValues = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
                if (! is_array($oldValues)) {
                    $oldValues = [];
                }
                $oldImagePath = ! empty($oldValues['image_path']) ? public_path($oldValues['image_path']) : null;
                $newImageUploaded = false;

                // Handle image upload if present
                if ($request->hasFile('image')) {
                    $image = $request->file('image');
                    $imagePath = $image->store('product_images', 'public');
                    $values['image_path'] = 'storage/'.$imagePath;
                    $newImageUploaded = true;
                } else {
                    // Keep old image_path if not uploading a new image
                    if (! empty($oldValues['image_path'])) {
                        $values['image_path'] = $oldValues['image_path'];
                    }
                }

                $newParent = ($validated['parent'] === null || $validated['parent'] === '')
                    ? null
                    : $validated['parent'];

                // Check if changing SKU/parent would create a duplicate
                if ($validated['sku'] !== $originalSku || $newParent !== $product->parent) {
                    $duplicateQuery = ProductMaster::where('sku', $validated['sku'])
                        ->where('id', '!=', $product->id);
                    if ($newParent === null) {
                        $duplicateQuery->where(function ($q) {
                            $q->whereNull('parent')->orWhere('parent', '');
                        });
                    } else {
                        $duplicateQuery->where('parent', $newParent);
                    }
                    $duplicate = $duplicateQuery->first();

                    if ($duplicate) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Another product with this SKU already exists.',
                            'data' => $duplicate,
                        ], 409); // 409 Conflict status code
                    }
                }

                $product->sku = $validated['sku'];
                $product->parent = $newParent;
                $product->Values = $this->mergeProductMasterValues($oldValues, $values);
                $product->save();
                $product->refresh();

                // Only delete old image after successful update and if a new image was uploaded
                if ($newImageUploaded && $oldImagePath && file_exists($oldImagePath)) {
                    @unlink($oldImagePath);
                }

                return response()->json([
                    'success' => true,
                    'message' => $product->trashed()
                        ? 'Product marked DC: archived in the app and being archived on Shopify.'
                        : 'Product updated successfully',
                    'archived' => $product->trashed(),
                    'data' => $this->buildProductMasterJsonRow($product),
                ]);
            } else {
                // Check for soft-deleted product with same SKU and Parent
                $existing = ProductMaster::withTrashed()
                    ->where('sku', $validated['sku'])
                    ->where('parent', $validated['parent'])
                    ->first();

                if ($existing && ! $existing->trashed()) {
                    // Product already exists and is not deleted
                    return response()->json([
                        'success' => false,
                        'message' => 'A product with this SKU already exists in the database.',
                        'data' => $existing,
                    ], 409); // 409 Conflict status code
                } elseif ($existing && $existing->trashed()) {
                    // Restore and update
                    $existing->restore();
                    $existing->Values = $values;
                    $existing->save();
                    $product = $existing;
                } else {
                    // Create new product
                    $product = ProductMaster::create([
                        'sku' => $validated['sku'],
                        'parent' => $validated['parent'],
                        'Values' => $values,
                    ]);
                }

                // 2. Also create a row with parent = original parent, sku = 'PARENT {parent}', Values = null
                $parentRowForClient = null;
                if (! empty($validated['parent'])) {
                    $parentSku = 'PARENT '.$validated['parent'];
                    // Check for both existing and soft-deleted rows
                    $parentRow = ProductMaster::withTrashed()
                        ->where('sku', $parentSku)
                        ->where('parent', $validated['parent'])
                        ->first();

                    if ($parentRow) {
                        if ($parentRow->trashed()) {
                            $parentRow->restore();
                            $parentRowForClient = $parentRow->fresh();
                        }
                    } else {
                        // Only create if it doesn't exist at all
                        $parentRowForClient = ProductMaster::create([
                            'sku' => $parentSku,
                            'parent' => $validated['parent'],
                            'Values' => null,
                        ]);
                    }
                }

                return response()->json([
                    'success' => true,
                    'message' => 'Product saved successfully',
                    'data' => $this->buildProductMasterJsonRow($product),
                    'parent_row' => $parentRowForClient ? $this->buildProductMasterJsonRow($parentRowForClient) : null,
                ]);
            }
        } catch (\Exception $e) {
            Log::error('Error saving product: '.$e->getMessage());

            // Check for duplicate entry error (integrity constraint violation)
            if (strpos($e->getMessage(), 'Integrity constraint violation') !== false &&
                strpos($e->getMessage(), 'Duplicate entry') !== false) {

                // Extract the duplicate SKU from the error message
                preg_match("/Duplicate entry '(.+)' for/", $e->getMessage(), $matches);
                $duplicateSku = isset($matches[1]) ? $matches[1] : 'this SKU';

                return response()->json([
                    'success' => false,
                    'message' => "Product with SKU '{$duplicateSku}' already exists in the database.",
                    'error_type' => 'duplicate_entry',
                ], 409); // Conflict status code
            }

            return response()->json([
                'success' => false,
                'message' => 'Error saving product: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Duplicate an existing product row under a new SKU (and optional parent).
     * Copies Values JSON from the source row; does not copy archived Shopify linkage metadata beyond Values.
     */
    public function duplicateSku(Request $request)
    {
        $request->headers->set('Accept', 'application/json');

        $validated = $request->validate([
            'source_sku' => 'required|string',
            'source_parent' => 'nullable|string',
            'new_sku' => 'required|string',
            'new_parent' => 'nullable|string',
        ]);

        $normalizeParent = static function ($v): ?string {
            if ($v === null || $v === '') {
                return null;
            }

            return trim((string) $v) ?: null;
        };

        $sourceSku = trim($validated['source_sku']);
        $newSku = trim($validated['new_sku']);

        if ($newSku === '') {
            return response()->json([
                'success' => false,
                'message' => 'New SKU is required.',
            ], 422);
        }

        if (stripos($sourceSku, 'PARENT') !== false) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot duplicate this row.',
            ], 422);
        }

        $newParent = array_key_exists('new_parent', $validated)
            ? $normalizeParent($validated['new_parent'])
            : null;

        $source = ProductMaster::where('sku', $sourceSku)->first();

        if (! $source || stripos((string) $source->sku, 'PARENT') !== false) {
            return response()->json([
                'success' => false,
                'message' => 'Source product not found.',
            ], 404);
        }

        $values = $source->Values;
        if (is_string($values)) {
            $values = json_decode($values, true);
        }
        if (! is_array($values)) {
            $values = [];
        }

        // Independent copy of Values (avoid shared refs)
        $valuesCopy = json_decode(json_encode($values), true);

        // Same uniqueness rule as store(): SKU + parent combination must not exist (non-archived blocks immediately)
        $existing = ProductMaster::withTrashed()
            ->where('sku', $newSku)
            ->where('parent', $newParent)
            ->first();

        if ($existing && ! $existing->trashed()) {
            return response()->json([
                'success' => false,
                'message' => 'A product with this SKU already exists in the database.',
            ], 409);
        }

        if ($existing && $existing->trashed()) {
            return response()->json([
                'success' => false,
                'message' => 'A product with this SKU already exists in the database.',
            ], 409);
        }

        try {
            $product = ProductMaster::create([
                'sku' => $newSku,
                'parent' => $newParent,
                'Values' => $valuesCopy,
            ]);

            $parentRowForClient = null;
            if (! empty($newParent)) {
                $parentSku = 'PARENT '.$newParent;
                $parentRow = ProductMaster::withTrashed()
                    ->where('sku', $parentSku)
                    ->where('parent', $newParent)
                    ->first();

                if ($parentRow) {
                    if ($parentRow->trashed()) {
                        $parentRow->restore();
                        $parentRowForClient = $parentRow->fresh();
                    }
                } else {
                    $parentRowForClient = ProductMaster::create([
                        'sku' => $parentSku,
                        'parent' => $newParent,
                        'Values' => null,
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Product duplicated successfully.',
                'data' => $this->buildProductMasterJsonRow($product),
                'parent_row' => $parentRowForClient ? $this->buildProductMasterJsonRow($parentRowForClient) : null,
            ]);
        } catch (\Exception $e) {
            Log::error('Error duplicating product: '.$e->getMessage());

            if (strpos($e->getMessage(), 'Integrity constraint violation') !== false &&
                strpos($e->getMessage(), 'Duplicate entry') !== false) {
                preg_match("/Duplicate entry '(.+)' for/", $e->getMessage(), $matches);
                $duplicateSku = isset($matches[1]) ? $matches[1] : 'this SKU';

                return response()->json([
                    'success' => false,
                    'message' => "Product with SKU '{$duplicateSku}' already exists in the database.",
                    'error_type' => 'duplicate_entry',
                ], 409);
            }

            return response()->json([
                'success' => false,
                'message' => 'Error duplicating product: '.$e->getMessage(),
            ], 500);
        }
    }

    public function updateField(Request $request)
    {
        $request->headers->set('Accept', 'application/json');

        // Validate based on whether it's an image upload or regular field
        $isImageField = $request->hasFile('image');

        if ($isImageField) {
            $validated = $request->validate([
                'sku' => 'required|string',
                'field' => 'required|string',
                'image' => 'required|file|image|max:5120', // 5MB max
            ]);
        } else {
            $validated = $request->validate([
                'sku' => 'required|string',
                'field' => 'required|string',
                // barcode may be cleared; other fields still expect a value
                'value' => $request->input('field') === 'barcode' ? 'nullable|string|max:255' : 'required',
            ]);
        }

        try {
            $skuKey = strtoupper(trim((string) $validated['sku']));
            $product = ProductMaster::where('sku', $validated['sku'])->first()
                ?: ProductMaster::whereRaw('TRIM(UPPER(sku)) = ?', [$skuKey])->first();

            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found',
                ], 404);
            }

            $field = $validated['field'];
            if (in_array(strtolower((string) $field), ['frg', 'freight'], true)) {
                $field = 'frght';
            }

            // Barcode lives on product_master.barcode (not Values JSON).
            if (! $isImageField && $field === 'barcode') {
                $barcodeVal = trim((string) ($validated['value'] ?? ''));
                $product->barcode = $barcodeVal !== '' ? $barcodeVal : null;
                $product->save();

                return response()->json([
                    'success' => true,
                    'message' => 'Field updated successfully',
                    'data' => [
                        'sku' => $product->sku,
                        'field' => 'barcode',
                        'value' => $product->barcode,
                    ],
                ]);
            }

            // Get current Values
            $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
            if (! is_array($values)) {
                $values = [];
            }

            $value = null;

            // Handle image upload
            if ($isImageField && $field === 'image_path') {
                // Delete old image if exists
                $oldImagePath = ! empty($values['image_path']) ? public_path($values['image_path']) : null;

                // Store new image
                $image = $request->file('image');
                $imagePath = $image->store('product_images', 'public');
                $value = 'storage/'.$imagePath;

                // Delete old image after successful upload
                if ($oldImagePath && file_exists($oldImagePath)) {
                    @unlink($oldImagePath);
                }
            } else {
                // Handle regular field updates
                $value = $validated['value'];

                // Handle numeric fields
                $numericFields = ['lp', 'cp', 'frght', 'wt_act', 'wt_decl', 'l', 'w', 'h', 'cbm', 'upc', 'label_qty', 'moq'];
                if (in_array($field, $numericFields)) {
                    $value = is_numeric($value) ? (float) $value : null;
                }
            }

            // Update the field in Values array
            $values[$field] = $value;

            // Save updated Values
            $product->Values = $values;
            $product->save();

            return response()->json([
                'success' => true,
                'message' => 'Field updated successfully',
                'data' => [
                    'sku' => $product->sku,
                    'field' => $field,
                    'value' => $value,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Error updating field: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error updating field: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update verified data status for a product
     */
    public function updateVerified(Request $request)
    {
        $request->headers->set('Accept', 'application/json');

        $validated = $request->validate([
            'sku' => 'required|string',
            'verified_data' => 'required|integer|in:0,1',
        ]);

        try {
            $product = ProductMaster::where('sku', $validated['sku'])->first();

            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found',
                ], 404);
            }

            // Get current Values
            $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
            if (! is_array($values)) {
                $values = [];
            }

            $oldVerified = $this->verifiedFlagFromValues($values);

            // Update verified_data in Values array
            $values['verified_data'] = $validated['verified_data'];

            // Save updated Values. Verified is per SKU — LS 100 must not turn LS 100-6 green.
            $product->Values = $values;
            $product->save();

            $this->logVerifiedChange([[$product, $oldVerified]], (int) $validated['verified_data']);

            \App\Http\Controllers\PurchaseMaster\CategoryController::forgetNotVerifiedSidebarCountCache();
            app(\App\Services\DimWtVerifiedHistoryService::class)->record();

            return response()->json([
                'success' => true,
                'message' => 'Verified status updated successfully',
                'data' => [
                    'sku' => $product->sku,
                    'verified_data' => $validated['verified_data'],
                    'linked_skus' => [],
                    'updated_skus' => [],
                    'group_key' => null,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Error updating verified data: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error updating verified status: '.$e->getMessage(),
            ], 500);
        }
    }

    /** 1 when Values.verified_data marks the SKU as verified, otherwise 0. */
    private function verifiedFlagFromValues(array $values): int
    {
        $v = $values['verified_data'] ?? 0;

        return ($v === true || $v === 1 || $v === '1') ? 1 : 0;
    }

    /**
     * Record "Verified" flips in the Dim & Wt Master change history (who + when).
     *
     * @param  array<int, array{0: ProductMaster, 1: int}>  $entries  [product, previous flag]
     */
    private function logVerifiedChange(array $entries, int $newValue): void
    {
        $rows = [];
        $user = Auth::user()?->name ?? 'N/A';
        $now = now();
        $label = static fn (int $v): string => $v === 1 ? 'Verified' : 'Not verified';

        foreach ($entries as [$product, $old]) {
            if ((int) $old === $newValue) {
                continue;
            }
            $rows[] = [
                'product_id' => $product->id,
                'sku' => $product->sku,
                'field' => 'verified_data',
                'old_value' => $label((int) $old),
                'new_value' => $label($newValue),
                'updated_by' => $user,
                'updated_at' => $now,
            ];
        }

        if (! $rows) {
            return;
        }

        try {
            foreach (array_chunk($rows, 500) as $chunk) {
                \App\Models\ShippingMasterHistory::insert($chunk);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to record verified history: '.$e->getMessage());
        }
    }

    /**
     * Update verified data status for multiple products at once (bulk).
     */
    public function updateVerifiedBulk(Request $request)
    {
        $request->headers->set('Accept', 'application/json');

        $validated = $request->validate([
            'skus' => 'required|array|min:1',
            'skus.*' => 'required|string',
            'verified_data' => 'required|integer|in:0,1',
        ]);

        $verifiedValue = (int) $validated['verified_data'];
        $skus = array_values(array_unique(array_map('strval', $validated['skus'])));

        $updated = 0;
        $notFound = [];
        $historyEntries = [];

        try {
            foreach ($skus as $sku) {
                $product = ProductMaster::where('sku', $sku)->first();

                if (! $product) {
                    $notFound[] = $sku;

                    continue;
                }

                $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
                if (! is_array($values)) {
                    $values = [];
                }

                $historyEntries[] = [$product, $this->verifiedFlagFromValues($values)];

                $values['verified_data'] = $verifiedValue;
                $product->Values = $values;
                $product->save();
                $updated++;
            }

            $this->logVerifiedChange($historyEntries, $verifiedValue);

            $message = "Verified status updated for {$updated} SKU(s).";
            if (! empty($notFound)) {
                $message .= ' '.count($notFound).' SKU(s) not found.';
            }

            \App\Http\Controllers\PurchaseMaster\CategoryController::forgetNotVerifiedSidebarCountCache();
            app(\App\Services\DimWtVerifiedHistoryService::class)->record();

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'updated' => $updated,
                    'verified_data' => $verifiedValue,
                    'not_found' => $notFound,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error bulk updating verified data: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error updating verified status: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Check if a value is considered missing
     */
    private function isDataMissing($value, $isNumeric = false, $field = null)
    {
        if ($value === null || $value === '') {
            return true;
        }

        $strValue = trim((string) $value);

        // Empty string or dash means missing
        if ($strValue === '' || $strValue === '-' || $strValue === 'null' || $strValue === 'undefined') {
            return true;
        }

        // For numeric fields
        if ($isNumeric) {
            $numValue = is_numeric($strValue) ? (float) $strValue : null;
            if ($numValue === null || is_nan($numValue)) {
                return true;
            }
            // For dimensions and weights, treat 0 as missing
            if (in_array($field, ['l', 'w', 'h', 'wt_act', 'wt_decl', 'label_qty', 'moq']) && ($numValue == 0 || $numValue == '0')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Download Excel template for bulk update
     */
    public function downloadTemplate(Request $request)
    {
        try {
            // Create a sample template with headers and example data
            $headers = [
                'Parent',
                'SKU',
                'UPC',
                'STATUS',
                'Unit',
                'LP',
                'CP',
                'FRGHT',
                'SHIP',
                'TEMU SHIP',
                'MOQ',
                'EBAY2 SHIP',
                'Label QTY',
                'WT ACT',
                'WT DECL',
                'Length',
                'Width',
                'Height',
                'CBM',
                'Image',
                'DC',
                'Pcs/Box',
                'B',
                'H1',
                'Weight',
                'MSRP',
                'MAP',
                'Url',
            ];

            // Create example row
            $exampleRow = [
                'PARENT-001',           // Parent
                'SKU-001',             // SKU
                '810099499629',        // UPC
                'active',              // STATUS
                'Pair',                // Unit
                '9.94',                // LP
                '7.10',                // CP
                '2.84',                // FRGHT
                '7.17',                // SHIP
                '5.00',                // TEMU SHIP
                '100',                 // MOQ
                '6.50',                // EBAY2 SHIP
                '1',                   // Label QTY
                '2.50',                // WT ACT
                '2.00',                // WT DECL
                '10.00',               // Length
                '8.00',                // Width
                '6.00',                // Height
                '0.0118',              // CBM
                '',                    // Image (URL or path)
                '',                    // DC
                '',                    // Pcs/Box
                '',                    // B
                '',                    // H1
                '',                    // Weight
                '',                    // MSRP
                '',                    // MAP
                '',                    // Url
            ];

            $data = [$headers, $exampleRow];

            // Create Excel file in memory
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->fromArray($data, null, 'A1');

            // Style the header row
            $headerStyle = [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '2C6ED5']],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
            ];
            $sheet->getStyle('A1:AB1')->applyFromArray($headerStyle);

            // Auto-size columns
            foreach (range('A', 'AB') as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }

            // Create writer and save to output
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $fileName = 'product_master_bulk_update_template_'.date('Y-m-d').'.xlsx';

            // Set headers for download
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="'.$fileName.'"');
            header('Cache-Control: max-age=0');

            $writer->save('php://output');
            exit;

        } catch (\Exception $e) {
            Log::error('Template Download Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to generate template: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Bulk update ALL product data (not just missing data)
     * Creates backup before updating for restore functionality
     */
    public function bulkUpdateAll(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $file = $request->file('excel_file');

            // Load spreadsheet
            $spreadsheet = IOFactory::load($file->getPathName());
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            if (count($rows) < 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Excel file is empty or has no data rows',
                ], 422);
            }

            // Clean headers
            $headers = array_map(function ($header) {
                return strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '_', $header)));
            }, $rows[0]);

            // Remove header row
            unset($rows[0]);

            // Column mapping (Excel headers to JSON keys in Values column)
            $columnMap = [
                'sku' => 'sku',
                'parent' => 'parent',
                'lp' => 'lp',
                'cp' => 'cp',
                'cp_' => 'cp',  // Handle "CP$" header
                'frght' => 'frght',
                'ship' => 'ship',
                'temu_ship' => 'temu_ship',
                'moq' => 'moq',
                'ebay2_ship' => 'ebay2_ship',
                'label_qty' => 'label_qty',
                'wt_act' => 'wt_act',
                'wt_decl' => 'wt_decl',
                'l' => 'l',
                'l_2_' => 'l2_url',  // Handle "L(2)" header
                'w' => 'w',
                'h' => 'h',
                'cbm' => 'cbm',
                'image' => 'image_path',
                'image_path' => 'image_path',
                'status' => 'status',
                'unit' => 'unit',
                'upc' => 'upc',
                'dc' => 'dc',
                'pcs_box' => 'pcs_per_box',
                'pcs_per_box' => 'pcs_per_box',
                'b' => 'b',
                'h1' => 'h1',
                'weight' => 'weight',
                'msrp' => 'msrp',
                'map' => 'map',
                'verified_data' => 'verified_data',
                'ov_l30' => 'shopify_quantity',  // OV L30 - but we skip this
                'inv' => 'shopify_inv',  // INV - but we skip this
            ];

            // Find column indices
            $columnIndices = [];
            foreach ($columnMap as $key => $value) {
                $index = array_search($key, $headers);
                if ($index !== false) {
                    $columnIndices[$value] = $index;
                }
            }

            // Log what columns were found for debugging
            Log::info('Excel Headers Found: '.implode(', ', $headers));
            Log::info('Columns Mapped: '.implode(', ', array_keys($columnIndices)));

            if (! isset($columnIndices['sku'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'SKU column not found in the Excel file. Found headers: '.implode(', ', $headers),
                ], 422);
            }

            $updated = 0;
            $skipped = 0;
            $errors = [];
            $backups = []; // Store backups for potential restore
            $updateDetails = []; // Track what was updated

            DB::beginTransaction();

            try {
                foreach ($rows as $index => $row) {
                    $rowNumber = $index + 2;

                    // Skip empty rows
                    if (empty($row[$columnIndices['sku']])) {
                        $skipped++;

                        continue;
                    }

                    $sku = trim($row[$columnIndices['sku']]);

                    // Normalize SKU spaces (replace multiple spaces with single space)
                    $sku = preg_replace('/\s+/', ' ', $sku);

                    // Find product by SKU - try exact match first, then case-insensitive
                    $product = ProductMaster::where('sku', $sku)->first();

                    if (! $product) {
                        // Try case-insensitive match
                        $product = ProductMaster::whereRaw('LOWER(sku) = ?', [strtolower($sku)])->first();
                    }

                    if (! $product) {
                        $errors[] = "Row {$rowNumber}: SKU '{$sku}' not found in database";
                        Log::warning("Bulk Update: SKU not found - '{$sku}'");

                        continue;
                    }

                    Log::info("Bulk Update: Processing SKU '{$sku}' (Row {$rowNumber})");

                    // BACKUP existing data before updating
                    $backups[] = [
                        'sku' => $product->sku,
                        'parent' => $product->parent,
                        'values' => $product->Values, // Store original Values JSON
                        'updated_at' => now(),
                    ];

                    // Get existing Values
                    $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
                    if (! is_array($values)) {
                        $values = [];
                    }

                    // Log existing keys for debugging
                    $existingKeys = array_keys($values);
                    Log::info("Before Update - SKU '{$sku}' has ".count($existingKeys).' fields: '.implode(', ', $existingKeys));

                    // Update parent if provided (not in Values JSON)
                    if (isset($columnIndices['parent']) && isset($row[$columnIndices['parent']])) {
                        $parentValue = trim($row[$columnIndices['parent']]);
                        if ($parentValue !== '') {
                            $product->parent = $parentValue;
                        }
                    }

                    // Track fields updated for this product
                    $fieldsUpdated = [];

                    // Update ALL fields from Excel (except INV and SKU)
                    foreach ($columnIndices as $field => $colIndex) {
                        // Skip SKU (used for matching), parent (handled above), and inventory fields
                        if ($field === 'sku' || $field === 'parent' ||
                            $field === 'shopify_inv' || $field === 'shopify_quantity' ||
                            $field === 'inv' || $field === 'ov_l30') {
                            continue; // Skip inventory columns - NEVER update these
                        }

                        // Get cell value
                        $cellValue = isset($row[$colIndex]) ? $row[$colIndex] : null;

                        // Skip if cell is empty/null - keep existing value
                        if ($cellValue === null || $cellValue === '' || trim($cellValue) === '') {
                            continue;
                        }

                        $value = trim($cellValue);

                        // Convert numeric fields
                        $isNumeric = in_array($field, ['lp', 'cp', 'frght', 'ship', 'temu_ship', 'moq', 'ebay2_ship', 'label_qty', 'wt_act', 'wt_decl', 'l', 'w', 'h', 'cbm', 'upc', 'initial_quantity']);

                        if ($isNumeric && is_numeric($value)) {
                            $value = (float) $value;
                        }

                        // Track what's being updated
                        $oldValue = $values[$field] ?? 'null';
                        if ($oldValue != $value) {
                            $fieldsUpdated[] = "{$field}: {$oldValue} → {$value}";
                        }

                        // Update value in Values JSON
                        $values[$field] = $value;
                    }

                    // Log what fields remain after update
                    $finalKeys = array_keys($values);
                    Log::info("After Update - SKU '{$sku}' now has ".count($finalKeys).' fields: '.implode(', ', $finalKeys));

                    // Save updated Values
                    $product->Values = $values;
                    $product->save();
                    $updated++;

                    // Log what was updated
                    if (! empty($fieldsUpdated)) {
                        Log::info("Bulk Update: SKU '{$sku}' updated - ".implode(', ', $fieldsUpdated));
                        $updateDetails[] = [
                            'sku' => $sku,
                            'fields' => $fieldsUpdated,
                        ];
                    } else {
                        Log::info("Bulk Update: SKU '{$sku}' - no changes (all values same or empty cells)");
                    }
                }

                // Store backup in session for restore functionality
                if (! empty($backups)) {
                    session(['product_update_backup' => [
                        'timestamp' => now()->toDateTimeString(),
                        'data' => $backups,
                        'updated_count' => $updated,
                    ]]);
                }

                DB::commit();

                $message = "Successfully processed {$updated} product(s).";
                if ($skipped > 0) {
                    $message .= " Skipped {$skipped} empty row(s).";
                }
                if (count($errors) > 0) {
                    $message .= " {$errors[0]}"; // Show first error
                }

                Log::info("Bulk Update Complete: Updated={$updated}, Skipped={$skipped}, Errors=".count($errors));

                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'updated' => $updated,
                    'skipped' => $skipped,
                    'errors' => $errors,
                    'details' => $updateDetails, // Show what was updated
                    'backup_available' => ! empty($backups),
                ]);

            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

        } catch (\Exception $e) {
            Log::error('Bulk Update All Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Update failed: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Restore previous values from last bulk update
     */
    public function restoreBulkUpdate(Request $request)
    {
        try {
            $backup = session('product_update_backup');

            if (! $backup) {
                return response()->json([
                    'success' => false,
                    'message' => 'No backup data found. Restore is only available immediately after an update.',
                ], 404);
            }

            $restored = 0;
            $errors = [];

            DB::beginTransaction();

            try {
                foreach ($backup['data'] as $backupItem) {
                    $product = ProductMaster::where('sku', $backupItem['sku'])->first();

                    if (! $product) {
                        $errors[] = "SKU '{$backupItem['sku']}' not found for restore";

                        continue;
                    }

                    // Restore original values
                    $product->parent = $backupItem['parent'];
                    $product->Values = $backupItem['values'];
                    $product->save();
                    $restored++;
                }

                DB::commit();

                // Clear backup after successful restore
                session()->forget('product_update_backup');

                return response()->json([
                    'success' => true,
                    'message' => "Successfully restored {$restored} products to their previous values.",
                    'restored' => $restored,
                    'errors' => $errors,
                ]);

            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }

        } catch (\Exception $e) {
            Log::error('Restore Bulk Update Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Restore failed: '.$e->getMessage(),
            ], 500);
        }
    }

    public function import(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $file = $request->file('excel_file');

            // Load spreadsheet - PhpSpreadsheet handles both Excel and CSV
            $spreadsheet = IOFactory::load($file->getPathName());

            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            if (count($rows) < 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Excel file is empty or has no data rows',
                ], 422);
            }

            // Clean headers - normalize to lowercase and replace spaces/special chars
            $headers = array_map(function ($header) {
                return strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '_', $header)));
            }, $rows[0]);

            // Remove header row
            unset($rows[0]);

            // Expected column mappings (Excel column names to database field names)
            $columnMap = [
                'sku' => 'sku',
                'parent' => 'parent',
                'cp' => 'cp',
                'lp' => 'lp',
                'frght' => 'frght',
                'ship' => 'ship',
                'temu_ship' => 'temu_ship',
                'moq' => 'moq',
                'ebay2_ship' => 'ebay2_ship',
                'label_qty' => 'label_qty',
                'wt_act' => 'wt_act',
                'wt_decl' => 'wt_decl',
                'l' => 'l',
                'w' => 'w',
                'h' => 'h',
                'cbm' => 'cbm',
                'image' => 'image_path',
                'image_path' => 'image_path',
                'unit' => 'unit',
                'status' => 'status',
                'upc' => 'upc',
                'shopify_inv' => 'shopify_inv',
                'shopify_quantity' => 'shopify_quantity',
            ];

            // Find column indices
            $columnIndices = [];
            foreach ($columnMap as $key => $value) {
                $index = array_search($key, $headers);
                if ($index !== false) {
                    $columnIndices[$value] = $index;
                }
            }

            if (! isset($columnIndices['sku'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'SKU column not found in the Excel file',
                ], 422);
            }

            $imported = 0;
            $updated = 0;
            $errors = [];

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2; // +2 because we removed header and arrays are 0-indexed

                // Skip empty rows
                if (empty($row[$columnIndices['sku']])) {
                    continue;
                }

                $sku = trim($row[$columnIndices['sku']]);

                // Find or create product by SKU
                $product = ProductMaster::where('sku', $sku)->first();

                if (! $product) {
                    $errors[] = "Row {$rowNumber}: SKU '{$sku}' not found in database";

                    continue;
                }

                // Get existing Values - preserve all existing data
                $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
                if (! is_array($values)) {
                    $values = [];
                }

                // Update parent only if provided, not empty, AND currently missing
                if (isset($columnIndices['parent']) && isset($row[$columnIndices['parent']])) {
                    $parentValue = trim($row[$columnIndices['parent']]);
                    if ($parentValue !== '') {
                        // Only update if parent is currently missing
                        $currentParent = $product->parent ?? null;
                        if ($this->isDataMissing($currentParent, false)) {
                            $product->parent = $parentValue;
                        }
                        // If parent already has a value, don't update it
                    }
                    // If empty, keep original value (don't update)
                }

                // Process each column - only update fields that are currently MISSING in database
                foreach ($columnIndices as $field => $colIndex) {
                    if ($field === 'sku' || $field === 'parent') {
                        continue;
                    } // Skip SKU and parent (handled separately)

                    // Check if the cell has a value (not empty, not null, not just whitespace)
                    $cellValue = isset($row[$colIndex]) ? $row[$colIndex] : null;

                    // Skip if cell is empty, null, or only whitespace
                    if ($cellValue === null || $cellValue === '' || trim($cellValue) === '') {
                        continue; // Don't update this field - keep existing value
                    }

                    $value = trim($cellValue);

                    // Skip if value is still empty after trim
                    if ($value === '') {
                        continue; // Don't update this field - keep existing value
                    }

                    // Check if this field is currently MISSING in the database
                    $isCurrentlyMissing = false;
                    $currentValue = null;
                    $isNumeric = in_array($field, ['cp', 'lp', 'frght', 'ship', 'temu_ship', 'moq', 'ebay2_ship', 'label_qty', 'wt_act', 'wt_decl', 'l', 'w', 'h', 'cbm', 'upc', 'initial_quantity', 'shopify_inv', 'shopify_quantity']);

                    // Get current value from database
                    if (in_array($field, ['cp', 'lp', 'frght', 'ship', 'temu_ship', 'moq', 'ebay2_ship', 'label_qty', 'wt_act', 'wt_decl', 'l', 'w', 'h', 'cbm', 'upc', 'initial_quantity', 'image_path', 'status', 'unit'])) {
                        // All these fields are stored in Values JSON
                        $currentValue = $values[$field] ?? null;
                    } elseif ($field === 'shopify_inv') {
                        $currentValue = $product->shopify_inv;
                    } elseif ($field === 'shopify_quantity') {
                        $currentValue = $product->shopify_quantity;
                    }

                    // Check if current value is missing
                    $isCurrentlyMissing = $this->isDataMissing($currentValue, $isNumeric, $field);

                    // Only update if the field is currently MISSING in the database
                    if (! $isCurrentlyMissing) {
                        continue; // Field already has a value - don't update it
                    }

                    // Convert to float for numeric fields
                    if ($isNumeric) {
                        // Only update if it's a valid number
                        if (is_numeric($value)) {
                            $value = (float) $value;
                        } else {
                            // Invalid numeric value - skip this field
                            continue;
                        }
                    }

                    // Only update fields that are currently missing and have values in Excel
                    // Store in Values array for most fields (including status and unit)
                    if (in_array($field, ['cp', 'lp', 'frght', 'ship', 'temu_ship', 'moq', 'ebay2_ship', 'label_qty', 'wt_act', 'wt_decl', 'l', 'w', 'h', 'cbm', 'upc', 'initial_quantity', 'image_path', 'status', 'unit'])) {
                        $values[$field] = $value;
                    }
                    // Store directly on product for shopify fields
                    elseif ($field === 'shopify_inv') {
                        $product->shopify_inv = $value;
                    } elseif ($field === 'shopify_quantity') {
                        $product->shopify_quantity = $value;
                    }
                }

                // Save the updated Values
                $product->Values = $values;
                $product->save();
                $updated++;
                $imported++;
            }

            $message = "Successfully imported {$imported} records. Only missing data fields were updated - existing values were preserved.";
            if (count($errors) > 0) {
                $message .= ' '.count($errors).' error(s) occurred.';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'imported' => $imported,
                'updated' => $updated,
                'errors' => $errors,
            ]);
        } catch (\Exception $e) {
            Log::error('Product Master Import Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Import failed: '.$e->getMessage(),
            ], 500);
        }
    }

    public function destroy(Request $request)
    {
        try {
            // Get product IDs (single or multiple)
            $productIds = $request->input('ids');

            if (empty($productIds)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No products selected for deletion.',
                ], 400);
            }

            // Convert to array if single ID is provided
            if (! is_array($productIds)) {
                $productIds = [$productIds];
            }

            // Fetch products to delete
            $products = ProductMaster::whereIn('id', $productIds)->get();

            if ($products->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No matching products found.',
                ], 404);
            }

            foreach ($products as $product) {

                // Delete image if exists
                if ($product->image && File::exists(public_path($product->image))) {
                    File::delete(public_path($product->image));
                }

                // Log the user who is deleting
                $product->deleted_by = auth()->id();
                $product->save();

                // Hard delete the product
                $product->delete();
            }

            return response()->json([
                'success' => true,
                'message' => count($productIds).' product(s) archived successfully.',
            ]);
        } catch (\Exception $e) {
            Log::error('Error deleting product(s): '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete product(s). Please try again.',
            ], 500);
        }
    }

    public function syncWebsitePrices(Request $request, StorePriceSyncService $sync)
    {
        $sku = trim((string) $request->input('sku', ''));
        @set_time_limit(600);

        try {
            $result = $sync->sync($sku !== '' ? $sku : null);

            return response()->json([
                'success' => true,
                'message' => $sku !== ''
                    ? 'Website listing data synced for SKU '.$sku
                    : 'Website listing data synced',
                'fetched' => $result['fetched'],
                'stored' => $result['stored'],
                'matched' => $result['matched'],
                'with_views' => $result['with_views'] ?? 0,
                'with_sold' => $result['with_sold'] ?? 0,
                'with_qty' => $result['with_qty'] ?? 0,
                'unmatched_count' => count($result['unmatched']),
                'unmatched' => $result['unmatched'],
                'failed_count' => count($result['failed']),
                'failed' => $result['failed'],
            ]);
        } catch (\Throwable $e) {
            Log::error('Website price sync failed', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function importFromSheet(Request $request)
    {
        $sheetData = $request->input('data');
        $imported = 0;
        $errors = [];

        // Define your mapping here (sheet column => db key)
        $keyMap = [
            'LP' => 'lp',
            'CP' => 'cp',
            'MOQ' => 'moq',
            'FRGHT' => 'frght',
            'SHIP' => 'ship',
            'SHIP FBA' => 'ship_fba',
            'SHIP Temu' => 'ship_temu',
            'MOQ' => 'moq',
            'SHIP eBay2' => 'ship_ebay2',
            'Label QTY' => 'label_qty',
            'WT ACT' => 'wt_act',
            'WT DECL' => 'wt_decl',
            'Length' => 'l',
            'Width' => 'w',
            'Height' => 'h',
            'L' => 'l',
            'W' => 'w',
            'H' => 'h',
            'CBM' => 'cbm',
            'DC' => 'dc',
            'Url' => 'l2_url',
            '5C' => 'l2_url',
            'Pcs/Box' => 'pcs_per_box',
            'B' => 'b',
            'H1' => 'h1',
            'Weight' => 'weight',
            'MSRP' => 'msrp',
            'MAP' => 'map',
            'STATUS' => 'status',
            'UPC' => 'upc',
        ];

        foreach ($sheetData as $row) {
            try {
                $parent = $row['Parent'] ?? null;
                $sku = $row['SKU'] ?? null;

                if (! $sku) {
                    $errors[] = 'SKU missing in row: '.json_encode($row);

                    continue;
                }

                // Build the transformed array with all keys, set to null if missing
                $transformed = [];
                foreach ($keyMap as $sheetKey => $dbKey) {
                    $transformed[$dbKey] = array_key_exists($sheetKey, $row) && $row[$sheetKey] !== '' ? $row[$sheetKey] : null;
                }

                ProductMaster::updateOrCreate(
                    ['sku' => $sku],
                    [
                        'parent' => $parent,
                        'Values' => $transformed,
                    ]
                );
                $imported++;
            } catch (\Exception $e) {
                $errors[] = 'Error for SKU '.($row['SKU'] ?? 'N/A').': '.$e->getMessage();
            }
        }

        return response()->json([
            'success' => true,
            'imported' => $imported,
            'errors' => $errors,
        ]);
    }

    public function batchUpdate(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array',
            'items.*.id' => 'required|integer|exists:product_master,id',
            'operations' => 'required|array',
            'operations.*.field' => 'required|string',
            'operations.*.operation' => 'required|string|in:set,add,subtract,multiply,divide',
            'operations.*.value' => 'required',
        ]);

        $allowedBulkStatuses = ['active', 'inactive', 'DC', 'upcoming', '2BDC'];
        foreach ($data['operations'] as $operation) {
            if (($operation['field'] ?? '') === 'status') {
                if (($operation['operation'] ?? '') !== 'set') {
                    return response()->json([
                        'success' => false,
                        'message' => 'Status bulk update only supports the "set" operation.',
                    ], 422);
                }
                $sv = is_string($operation['value']) ? trim($operation['value']) : '';
                if (! in_array($sv, $allowedBulkStatuses, true)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Invalid status. Allowed: '.implode(', ', $allowedBulkStatuses).'.',
                    ], 422);
                }
            }
        }

        DB::beginTransaction();

        try {
            foreach ($data['items'] as $item) {
                $product = ProductMaster::find($item['id']);

                if (! $product) {
                    continue;
                }

                // Decode the existing Values JSON into an associative array
                $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
                $values = is_array($values) ? $values : [];

                foreach ($data['operations'] as $operation) {
                    $field = $operation['field'];
                    $value = $operation['value'];
                    if ($field === 'status' && ($operation['operation'] ?? '') === 'set' && is_string($value)) {
                        $value = trim($value);
                    }

                    // Parent is a direct column on the model, not stored in Values
                    if ($field === 'parent') {
                        if ($operation['operation'] === 'set') {
                            $product->parent = $value;
                        }

                        continue;
                    }

                    if (! isset($values[$field])) {
                        $values[$field] = 0; // Initialize if not present for arithmetic operations
                    }

                    switch ($operation['operation']) {
                        case 'set':
                            $values[$field] = $value;
                            break;
                        case 'add':
                            $values[$field] += $value;
                            break;
                        case 'subtract':
                            $values[$field] -= $value;
                            break;
                        case 'multiply':
                            $values[$field] *= $value;
                            break;
                        case 'divide':
                            if ($value != 0) {
                                $values[$field] /= $value;
                            }
                            break;
                    }
                }

                $product->Values = $values;
                $product->save();
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Products updated successfully.',
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Batch update failed: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to update products. Please try again.',
            ], 500);
        }
    }

    public function getArchived()
    {
        try {
            $archived = ProductMaster::onlyTrashed()
                ->leftJoin('users', 'product_master.deleted_by', '=', 'users.id')
                ->select('product_master.*', 'users.name as deleted_by_name')
                ->orderBy('product_master.deleted_at', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $archived,
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching archived products: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch archived products.',
            ], 500);
        }
    }

    public function restore(Request $request)
    {
        try {
            $ids = $request->input('ids');

            if (empty($ids)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No products selected for restoration.',
                ], 400);
            }

            if (! is_array($ids)) {
                $ids = [$ids];
            }

            // Per model so DC rows go back to Active here and on Shopify.
            $restored = 0;
            $reactivated = 0;
            foreach (ProductMaster::onlyTrashed()->whereIn('id', $ids)->get() as $product) {
                $wasDc = strtoupper(ProductMaster::statusValueFromValues($product->Values ?? [])) === 'DC';
                $product->restoreFromArchive();
                $restored++;
                if ($wasDc) {
                    $reactivated++;
                }
            }

            return response()->json([
                'success' => true,
                'message' => $restored.' product(s) restored successfully.'
                    .($reactivated > 0 ? " {$reactivated} DC product(s) set back to Active and being re-activated on Shopify." : ''),
            ]);
        } catch (\Exception $e) {
            Log::error('Error restoring products: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to restore products.',
            ], 500);
        }
    }

    public function saveTitleData(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'title150' => 'nullable|string',
                'title100' => 'nullable|string',
                'title80' => 'nullable|string',
                'title75' => 'nullable|string',
                'title60' => 'nullable|string',
                'short_name' => 'nullable|string|max:5000',
            ]);

            $sku = $this->normalizeTitleMasterSku($validated['sku']);
            if ($sku === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'SKU is required.',
                ], 422);
            }

            // Only update title fields present in the request (import may send a subset).
            $payload = ['updated_at' => now()];
            foreach (['title150', 'title100', 'title80', 'title75', 'title60'] as $field) {
                if ($field === 'title75' && ! Schema::hasColumn('product_master', 'title75')) {
                    continue;
                }
                if ($request->exists($field)) {
                    $value = $validated[$field] ?? null;
                    if (is_string($value)) {
                        $value = str_replace("\u{00a0}", ' ', trim($value));
                        if ($field === 'title150') {
                            $value = mb_substr($value, 0, 170);
                        } elseif ($field === 'title100') {
                            $value = mb_substr($value, 0, 105);
                        } elseif ($field === 'title80') {
                            $value = mb_substr($value, 0, 80);
                        } elseif ($field === 'title75') {
                            $value = mb_substr($value, 0, 75);
                        } elseif ($field === 'title60') {
                            $value = mb_substr($value, 0, 60);
                        }
                    }
                    $payload[$field] = $value === '' ? null : $value;
                }
            }

            $hasShortName = $request->exists('short_name');
            if (count($payload) === 1 && ! $hasShortName) {
                return response()->json([
                    'success' => false,
                    'message' => 'No title fields provided to update.',
                ], 422);
            }

            $updated = 0;
            if (count($payload) > 1) {
                // Single indexed UPDATE — no Eloquent hydration of large JSON/text columns, no external APIs.
                $updated = DB::table('product_master')
                    ->whereNull('deleted_at')
                    ->where('sku', $sku)
                    ->update($payload);

                if ($updated === 0) {
                    // Fallback: case-insensitive + NBSP-normalized match (Excel often has regular spaces).
                    $updated = DB::table('product_master')
                        ->whereNull('deleted_at')
                        ->whereRaw(
                            "LOWER(TRIM(REPLACE(REPLACE(sku, UNHEX('C2A0'), ' '), CHAR(160), ' '))) = ?",
                            [mb_strtolower($sku)]
                        )
                        ->update($payload);
                }

                if ($updated === 0) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Product with SKU "'.$sku.'" not found in database.',
                    ], 404);
                }
            } else {
                // short_name-only save: still require the SKU to exist on product_master.
                $exists = DB::table('product_master')
                    ->whereNull('deleted_at')
                    ->where('sku', $sku)
                    ->exists();
                if (! $exists) {
                    $exists = DB::table('product_master')
                        ->whereNull('deleted_at')
                        ->whereRaw(
                            "LOWER(TRIM(REPLACE(REPLACE(sku, UNHEX('C2A0'), ' '), CHAR(160), ' '))) = ?",
                            [mb_strtolower($sku)]
                        )
                        ->exists();
                }
                if (! $exists) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Product with SKU "'.$sku.'" not found in database.',
                    ], 404);
                }
            }

            if ($hasShortName) {
                $shortName = trim(preg_replace('/\s{2,}/u', ' ', (string) ($validated['short_name'] ?? '')) ?? '');
                ShortTitle::updateOrCreate(
                    ['sku' => $sku],
                    ['short_title' => $shortName]
                );
            }

            return response()->json([
                'success' => true,
                'message' => 'Title data saved successfully.',
                'sku' => $sku,
            ]);
        } catch (\Exception $e) {
            Log::error('Error saving title data: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to save title data: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Normalize SKU for Title Master (nbsp → space, trim).
     */
    private function normalizeTitleMasterSku(?string $sku): string
    {
        if ($sku === null) {
            return '';
        }

        return str_replace("\u{00a0}", ' ', trim($sku));
    }

    /**
     * Generate improved titles (Amazon up to 170, 100, 80, 60 chars) using Claude/Anthropic API for the Edit modal "Improve with AI".
     */
    public function generateTitlesWithAI(Request $request)
    {
        $request->validate([
            'sku' => 'nullable|string',
            'current_title' => 'required|string',
            'existing_titles' => 'nullable|array',
            'parent_category' => 'nullable|string',
            'additional_details' => 'nullable|string',
        ]);

        $apiKey = config('services.anthropic.key');
        if (! $apiKey) {
            Log::warning('AI generate titles: ANTHROPIC_API_KEY not configured');

            return response()->json([
                'success' => false,
                'message' => 'ANTHROPIC_API_KEY is not configured.',
            ], 503);
        }

        $currentTitle = trim($request->input('current_title', ''));
        $sku = $request->input('sku', '');
        $parentCategory = $request->input('parent_category', '');
        $existing = $request->input('existing_titles', []);
        $additionalDetails = trim((string) $request->input('additional_details', ''));
        $detailsLine = $additionalDetails !== '' ? "\nAdditional details / keywords the user wants included: {$additionalDetails}" : '';

        $model = 'claude-sonnet-4-20250514';
        Log::info('AI generate titles: start', ['sku' => $sku, 'model' => $model, 'title_len' => strlen($currentTitle)]);

        $prompt = <<<PROMPT
You are a professional e-commerce copywriter. Create 4 optimized product titles for Amazon, Shopify, eBay, and other platforms.

Original product title: "{$currentTitle}"
SKU: {$sku}
Product category: {$parentCategory}{$detailsLine}

Requirements:

Amazon title (title150 field): Max 170 chars - SEO optimized, include key features, brand name
Title 100 (Shopify): Max 100 chars - Catchy, concise, focus on main selling points
Title 80 (eBay/Walmart): Max 80 chars - Short, keyword-rich, attention-grabbing
Title 75 (Amazon 75-char listing title): Max 75 chars - Amazon-ready, brand + core keywords, no truncation leftovers
Title 60 (Other platforms): Max 60 chars - Ultra concise, core product name + key feature

Return ONLY a JSON object with this exact structure (no markdown, no code block wrapper):
{"title150":"generated title here","title100":"generated title here","title80":"generated title here","title75":"generated title here","title60":"generated title here"}

Make titles compelling, accurate to the product, and within character limits. Output valid JSON only.
PROMPT;

        try {
            $response = Http::timeout(90)
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => '2023-06-01',
                    'content-type' => 'application/json',
                ])
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => $model,
                    'max_tokens' => 1024,
                    'messages' => [
                        [
                            'role' => 'user',
                            'content' => $prompt,
                        ],
                    ],
                ]);

            $status = $response->status();
            $bodyRaw = $response->body();

            if (! $response->successful()) {
                $bodyJson = $response->json();
                $requestId = $bodyJson['request_id'] ?? null;
                $errorMsg = isset($bodyJson['error']['message']) ? $bodyJson['error']['message'] : $bodyRaw;
                Log::warning('AI generate titles: Anthropic API error', [
                    'status' => $status,
                    'request_id' => $requestId,
                    'error' => $bodyJson['error'] ?? $bodyRaw,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'AI service error: '.$errorMsg,
                ], 502);
            }

            $body = $response->json();
            $text = trim($body['content'][0]['text'] ?? '');
            $text = preg_replace('/^```\w*\s*|\s*```$/m', '', $text);
            $data = json_decode($text, true);

            if (! is_array($data) || ! isset($data['title150'], $data['title100'], $data['title80'], $data['title60'])) {
                Log::warning('AI generate titles: invalid response format', ['text_preview' => mb_substr($text, 0, 500)]);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid AI response format. Please try again.',
                ], 422);
            }

            $data['title150'] = mb_substr(trim($data['title150'] ?? ''), 0, 170);
            $data['title100'] = mb_substr(trim($data['title100'] ?? ''), 0, 100);
            $data['title80'] = mb_substr(trim($data['title80'] ?? ''), 0, 80);
            $data['title75'] = mb_substr(trim($data['title75'] ?? ''), 0, 75);
            $data['title60'] = mb_substr(trim($data['title60'] ?? ''), 0, 60);
            if ($data['title75'] === '' && $data['title150'] !== '') {
                $data['title75'] = mb_substr($data['title150'], 0, 75);
            }

            Log::info('AI generate titles: success', ['sku' => $sku, 'lengths' => [
                'title150' => strlen($data['title150']),
                'title100' => strlen($data['title100']),
                'title80' => strlen($data['title80']),
                'title75' => strlen($data['title75']),
                'title60' => strlen($data['title60']),
            ]]);

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (\Exception $e) {
            Log::error('AI generate titles: exception', ['message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return response()->json([
                'success' => false,
                'message' => 'Error: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Generate four Amazon-title options (length band from request, default ~140–170 chars) using Claude for the "Improve with AI" preview popup.
     */
    public function generateTitle150WithAI(Request $request)
    {
        $request->validate([
            'sku' => 'nullable|string',
            'current_title' => 'required|string',
            'parent_category' => 'nullable|string',
            'additional_details' => 'nullable|string',
            'min_length' => 'nullable|integer|min:80|max:170',
            'max_length' => 'nullable|integer|min:80|max:170',
        ]);

        $apiKey = config('services.anthropic.key');
        if (! $apiKey) {
            Log::warning('AI generate title 150: ANTHROPIC_API_KEY not configured');

            return response()->json([
                'success' => false,
                'message' => 'ANTHROPIC_API_KEY is not configured.',
            ], 503);
        }

        $currentTitle = trim($request->input('current_title', ''));
        $sku = $request->input('sku', '');
        $parentCategory = $request->input('parent_category', '');
        $additionalDetails = trim((string) $request->input('additional_details', ''));
        $detailsLine = $additionalDetails !== '' ? "\nAdditional details / keywords the user wants included: {$additionalDetails}" : '';
        $minLen = (int) $request->input('min_length', 140);
        $maxLen = (int) $request->input('max_length', 170);
        $minLen = max(80, min(170, $minLen));
        $maxLen = max($minLen, min(170, $maxLen));

        $model = 'claude-sonnet-4-20250514';
        Log::info('AI generate title 150 (4 options): start', ['sku' => $sku, 'model' => $model]);

        $prompt = <<<PROMPT
You are an expert e-commerce copywriter specializing in high-converting product listings. Generate 4 fully optimized product titles suitable for Amazon, Shopify, eBay, and other e-commerce platforms.

Original product title: "{$currentTitle}"
SKU: {$sku}
Product category: {$parentCategory}{$detailsLine}

Follow these guidelines:
- Include high-search-volume keywords relevant to the product.
- Highlight key purchasing decision features such as size, power, material, compatibility, or primary benefit.
- Structure titles for maximum SEO visibility and discoverability.
- Ensure titles are clear, natural, and persuasive, not keyword-stuffed.
- Prioritize the most important keywords toward the beginning of the title.
- Keep titles scannable and compelling for shoppers while maintaining strong keyword coverage.
- Avoid unnecessary filler words.
- Each title should be unique, SEO-optimized, and conversion-focused.

For each generated title, show below it a possible success score out of 10 (how likely the title is to convert and rank well: 1=weak, 10=excellent).

Technical requirement: Each title must be {$minLen}-{$maxLen} characters. Return ONLY a JSON array of exactly 4 objects. No markdown, no code block wrapper, no explanations. Each object must have "title" (string) and "score" (integer 1-10).
Example format: [{"title": "First title here...", "score": 8}, {"title": "Second title here...", "score": 7}, {"title": "Third title here...", "score": 9}, {"title": "Fourth title here...", "score": 8}]
PROMPT;

        try {
            $response = Http::timeout(90)
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => '2023-06-01',
                    'content-type' => 'application/json',
                ])
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => $model,
                    'max_tokens' => 1024,
                    'messages' => [
                        [
                            'role' => 'user',
                            'content' => $prompt,
                        ],
                    ],
                ]);

            if (! $response->successful()) {
                $bodyJson = $response->json();
                $errorMsg = isset($bodyJson['error']['message']) ? $bodyJson['error']['message'] : $response->body();
                Log::warning('AI generate title 150 (4 options): API error', [
                    'status' => $response->status(),
                    'error' => $bodyJson['error'] ?? $response->body(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'AI service error: '.$errorMsg,
                ], 502);
            }

            $body = $response->json();
            $text = trim($body['content'][0]['text'] ?? '');
            $text = preg_replace('/^```\w*\s*|\s*```$/m', '', $text);
            $arr = json_decode($text, true);
            if (! is_array($arr) || count($arr) < 4) {
                Log::warning('AI generate title 150: invalid response', ['preview' => mb_substr($text, 0, 300)]);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid AI response: expected 4 titles with scores.',
                ], 422);
            }

            $items = [];
            for ($i = 0; $i < 4; $i++) {
                $row = $arr[$i] ?? null;
                if (is_array($row) && ! empty($row['title'])) {
                    $t = trim((string) $row['title']);
                    $score = isset($row['score']) ? max(1, min(10, (int) $row['score'])) : null;
                } else {
                    $t = trim(is_string($row) ? $row : (string) ($row ?? ''));
                    $score = null;
                }
                if (mb_strlen($t) > $maxLen) {
                    $t = mb_substr($t, 0, $maxLen);
                }
                $items[] = ['title' => $t, 'score' => $score];
            }

            Log::info('AI generate title 150: success', ['sku' => $sku, 'count' => 4]);

            return response()->json([
                'success' => true,
                'items' => $items,
            ]);
        } catch (\Exception $e) {
            Log::error('AI generate title 150: exception', ['message' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Error: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Title Master AI workspace: three draft titles (150–175 characters each).
     * Uses Claude / Anthropic (CLAUDE_API_KEY or ANTHROPIC_API_KEY) first, then OpenAI (OPENAI_API_KEY) if that fails or is unset.
     */
    public function generateTitleMasterAiStackDrafts(Request $request)
    {
        $request->validate([
            'sku' => 'nullable|string|max:255',
            'buyer_link' => 'nullable|string|max:2048',
            'title_reference' => 'required|string|max:4000',
            'user_prompt' => 'nullable|string|max:15000',
        ]);

        $hasClaude = (bool) $this->anthropicApiKeyForTitleMaster();
        $hasOpenai = (bool) config('services.openai.key');
        if (! $hasClaude && ! $hasOpenai) {
            return response()->json([
                'success' => false,
                'message' => 'AI is not configured. Set CLAUDE_API_KEY or ANTHROPIC_API_KEY in .env (recommended), or OPENAI_API_KEY as fallback.',
            ], 503);
        }

        $titleRef = trim($request->input('title_reference', ''));
        if ($titleRef === '') {
            return response()->json([
                'success' => false,
                'message' => 'Title reference is empty.',
            ], 422);
        }

        $userPrompt = trim((string) $request->input('user_prompt', ''));
        $sku = trim((string) $request->input('sku', ''));
        $buyerLink = trim((string) $request->input('buyer_link', ''));
        $openaiModel = (string) config('services.openai.title_master_stack_model', 'gpt-4o-mini');

        $refQuoted = json_encode($titleRef, JSON_UNESCAPED_UNICODE);
        $userQuoted = json_encode($userPrompt, JSON_UNESCAPED_UNICODE);
        $buyerQuoted = json_encode($buyerLink, JSON_UNESCAPED_UNICODE);
        $skuLine = $sku !== '' ? "SKU: {$sku}\n" : '';
        $skuSuffixRule = $sku !== ''
            ? "Each title must end with this exact SKU at the very end (after a space if needed for readability): {$sku}"
            : 'No SKU was provided; do not invent a trailing SKU code.';

        $prompt = <<<PROMPT
You are an expert Amazon listing copywriter. You cannot browse the web or fetch URLs—use only the text below (buyer link string, reference title, user instructions, SKU).

{$skuLine}Buyer link from B/S column (may be empty):
{$buyerQuoted}

Reference product title (preserve factual accuracy; improve SEO and readability):
{$refQuoted}

User instructions (follow closely):
{$userQuoted}

Technical requirements for EACH of the 3 strings in the JSON "drafts" array:
- Length between 150 and 175 characters inclusive (adjust wording to stay in this band).
- ALWAYS include the brand name: 5 Core (natural placement, beginning or middle is fine).
- {$skuSuffixRule}
- Amazon-style: keyword-rich, readable, conversion-focused. Do NOT use | or / in titles; minimize excessive commas; avoid duplicate words; no ALL CAPS sentences; Amazon-compliant (no spammy promos).

Return ONLY valid JSON with this exact shape (no markdown, no commentary):
{"drafts":["first title","second title","third title"]}
The "drafts" array must contain exactly 3 non-empty strings meeting all rules.
PROMPT;

        try {
            $out = null;
            $lastError = '';

            if ($hasClaude) {
                Log::info('Title Master AI stack drafts: trying Claude', ['sku' => $sku]);
                [$out, $claudeErr] = $this->requestTitleMasterAiStackDraftsFromClaude($prompt, $sku);
                if ($out === null && $claudeErr !== '') {
                    $lastError = $claudeErr;
                }
            }

            if ($out === null && $hasOpenai) {
                Log::info('Title Master AI stack drafts: trying OpenAI', ['sku' => $sku, 'model' => $openaiModel]);
                [$out, $openaiErr] = $this->requestTitleMasterAiStackDraftsFromOpenAi($prompt, $openaiModel, $sku);
                if ($out === null && $openaiErr !== '') {
                    $lastError = $openaiErr;
                }
            }

            if ($out === null) {
                return response()->json([
                    'success' => false,
                    'message' => $lastError !== '' ? $lastError : 'Could not generate drafts. Check logs and API keys.',
                ], 502);
            }

            Log::info('Title Master AI stack drafts: success', ['sku' => $sku]);

            return response()->json([
                'success' => true,
                'drafts' => $out,
            ]);
        } catch (\Exception $e) {
            Log::error('Title Master AI stack drafts: exception', ['message' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Error: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Same as other Title Master AI flows: prefer CLAUDE_API_KEY, else ANTHROPIC_API_KEY.
     */
    private function anthropicApiKeyForTitleMaster(): ?string
    {
        $k = config('services.claude.key') ?: config('services.anthropic.key');

        return is_string($k) && $k !== '' ? $k : null;
    }

    private function normalizeTitleMasterAiStackDraftsList(?array $drafts): ?array
    {
        if (! is_array($drafts) || count($drafts) < 3) {
            return null;
        }
        $out = [];
        for ($i = 0; $i < 3; $i++) {
            $s = isset($drafts[$i]) ? trim((string) $drafts[$i]) : '';
            if (mb_strlen($s) > 175) {
                $s = mb_substr($s, 0, 175);
            }
            $out[] = $s;
        }
        if ($out[0] === '' && $out[1] === '' && $out[2] === '') {
            return null;
        }

        return $out;
    }

    /**
     * @return array<int, string>|null
     */
    private function decodeTitleMasterAiStackDraftsFromModelText(string $text): ?array
    {
        $text = trim($text);
        $text = preg_replace('/^```\w*\s*|\s*```$/m', '', $text) ?? '';
        $data = json_decode($text, true);
        if (! is_array($data) || ! isset($data['drafts']) || ! is_array($data['drafts'])) {
            Log::warning('Title Master AI stack drafts: invalid JSON', ['preview' => mb_substr($text, 0, 400)]);

            return null;
        }

        return $this->normalizeTitleMasterAiStackDraftsList($data['drafts']);
    }

    /**
     * @return array{0: array<int, string>|null, 1: string}
     */
    private function requestTitleMasterAiStackDraftsFromClaude(string $prompt, string $sku): array
    {
        $apiKey = $this->anthropicApiKeyForTitleMaster();
        if (! $apiKey) {
            return [null, ''];
        }

        $response = Http::timeout(90)
            ->withHeaders([
                'x-api-key' => $apiKey,
                'anthropic-version' => '2023-06-01',
                'content-type' => 'application/json',
            ])
            ->post('https://api.anthropic.com/v1/messages', [
                'model' => 'claude-sonnet-4-20250514',
                'max_tokens' => 1024,
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => $prompt,
                    ],
                ],
            ]);

        if (! $response->successful()) {
            $bodyJson = $response->json();
            $errorMsg = $bodyJson['error']['message'] ?? $response->body();
            Log::warning('Title Master AI stack drafts: Claude error', [
                'sku' => $sku,
                'status' => $response->status(),
                'error' => $bodyJson['error'] ?? $response->body(),
            ]);

            return [null, 'Claude error: '.(is_string($errorMsg) ? $errorMsg : 'Request failed')];
        }

        $body = $response->json();
        $text = trim($body['content'][0]['text'] ?? '');
        $out = $this->decodeTitleMasterAiStackDraftsFromModelText($text);
        if ($out === null) {
            return [null, 'Could not parse 3 drafts from Claude. Please try again.'];
        }

        return [$out, ''];
    }

    /**
     * @return array{0: array<int, string>|null, 1: string} [drafts or null, user-facing error or '']
     */
    private function requestTitleMasterAiStackDraftsFromOpenAi(string $prompt, string $model, string $sku): array
    {
        $response = Http::timeout(90)
            ->withHeaders(OpenAiRequest::authHeaders())
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => $model,
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'You output only valid JSON objects with a "drafts" array of exactly 3 strings (each 150–175 characters per the user message). No markdown, no commentary.',
                    ],
                    [
                        'role' => 'user',
                        'content' => $prompt,
                    ],
                ],
                'max_tokens' => 800,
                'temperature' => 0.75,
                'response_format' => ['type' => 'json_object'],
            ]);

        if (! $response->successful()) {
            $bodyJson = $response->json();
            $errorMsg = $bodyJson['error']['message'] ?? $response->body();
            Log::warning('Title Master AI stack drafts: OpenAI error', [
                'sku' => $sku,
                'status' => $response->status(),
                'error' => $bodyJson['error'] ?? $response->body(),
            ]);
            $hint = '';
            if (is_string($errorMsg) && str_contains($errorMsg, 'Incorrect API key')) {
                $hint = ' Confirm the key at platform.openai.com, run `php artisan config:clear`, restart `php artisan serve`, and check for duplicate OPENAI_API_KEY lines in .env. For org/project keys, set OPENAI_ORGANIZATION (org_…) and OPENAI_PROJECT (proj_…) from the OpenAI dashboard.';
            }

            return [null, 'OpenAI error: '.$errorMsg.$hint];
        }

        $body = $response->json();
        $text = trim($body['choices'][0]['message']['content'] ?? '');

        $out = $this->decodeTitleMasterAiStackDraftsFromModelText($text);
        if ($out === null) {
            return [null, 'Could not parse 3 drafts from the model. Please try again.'];
        }

        return [$out, ''];
    }

    /**
     * Generate 4 Title 100 options (90-105 chars) using Claude for the "Improve with AI" popup.
     * Target: 95-100 (ideal). Absolute range: 90-105. Reject if any title <90 or >105.
     */
    public function generateTitle100WithAI(Request $request)
    {
        $request->validate([
            'sku' => 'nullable|string',
            'title_150' => 'required|string',
            'current_title_100' => 'nullable|string',
            'category' => 'nullable|string',
            'additional_details' => 'nullable|string',
        ]);

        $apiKey = config('services.anthropic.key');
        if (! $apiKey) {
            Log::warning('AI generate title 100: ANTHROPIC_API_KEY not configured');

            return response()->json([
                'success' => false,
                'message' => 'ANTHROPIC_API_KEY is not configured.',
            ], 503);
        }

        $title150 = trim($request->input('title_150', ''));
        $currentTitle100 = trim($request->input('current_title_100', ''));
        $sku = $request->input('sku', '');
        $category = $request->input('category', '');
        $additionalDetails = trim((string) $request->input('additional_details', ''));
        $detailsLine = $additionalDetails !== '' ? "\nAdditional details / keywords the user wants included: {$additionalDetails}" : '';

        $model = 'claude-sonnet-4-20250514';
        $minLen = 90;
        $maxLen = 105;

        $prompt = <<<PROMPT
You are an expert e-commerce copywriter. Generate 4 titles for the Title 100 field.

Original title: "{$title150}"
SKU: {$sku}
Category: {$category}{$detailsLine}
Existing Title 100 (if any): "{$currentTitle100}"

STRICT REQUIREMENTS:
- Absolute limits: MINIMUM 90 characters, MAXIMUM 105 characters
- TARGET: Try to make titles between 95-100 characters
- Ideal length: 100 characters
- Acceptable range: 95-100 (best), 90-94 (acceptable), 101-105 (slightly long but OK)
- NEVER exceed 105 characters
- NEVER go below 90 characters
- Include brand "5 Core" at beginning
- SEO optimized
- Return 4 distinct variations (feature, benefit, technical, usage-focused)

For each title, provide a success score out of 10 (how likely the title is to convert and rank well for 100-char platforms: 1=weak, 10=excellent).

Technical requirement: Return ONLY a JSON array of exactly 4 objects. No markdown, no code block, no explanations. Each object must have "title" (string) and "score" (integer 1-10).
Example format: [{"title": "5 Core First title here 90-105 chars...", "score": 8}, {"title": "5 Core Second title...", "score": 7}, {"title": "5 Core Third title...", "score": 9}, {"title": "5 Core Fourth title...", "score": 8}]
PROMPT;

        try {
            Log::info('AI generate title 100: start', ['sku' => $sku]);

            $response = Http::timeout(90)
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => '2023-06-01',
                    'content-type' => 'application/json',
                ])
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => $model,
                    'max_tokens' => 1024,
                    'messages' => [['role' => 'user', 'content' => $prompt]],
                ]);

            if (! $response->successful()) {
                $bodyJson = $response->json();
                $errorMsg = $bodyJson['error']['message'] ?? $response->body();
                Log::warning('AI generate title 100: API error', ['status' => $response->status()]);

                return response()->json([
                    'success' => false,
                    'message' => 'AI service error: '.$errorMsg,
                ], 502);
            }

            $body = $response->json();
            $text = trim($body['content'][0]['text'] ?? '');
            $text = preg_replace('/^```\w*\s*|\s*```$/m', '', $text);
            $arr = json_decode($text, true);

            if (! is_array($arr) || count($arr) < 4) {
                Log::warning('AI generate title 100: invalid response format', ['preview' => mb_substr($text, 0, 300)]);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid AI response: expected 4 titles with scores.',
                ], 422);
            }

            $validItems = [];
            $invalidCount = 0;
            for ($i = 0; $i < 4; $i++) {
                $raw = $arr[$i] ?? null;
                $t = is_array($raw) && ! empty($raw['title'])
                    ? trim((string) $raw['title'])
                    : trim(is_string($raw) ? $raw : (string) ($raw ?? ''));
                $len = mb_strlen($t);
                $valid = $len >= $minLen && $len <= $maxLen;
                if (! $valid) {
                    $invalidCount++;
                    Log::info('AI generate title 100: title '.($i + 1).' out of range (discarded)', ['len' => $len, 'min' => $minLen, 'max' => $maxLen]);

                    continue;
                }
                $scoreFromAi = (is_array($raw) && isset($raw['score'])) ? max(1, min(10, (int) $raw['score'])) : null;
                if ($scoreFromAi === null) {
                    $scoreFromAi = ($len >= 95 && $len <= 100) ? 10 : ((($len >= 101 && $len <= 105) || ($len >= 90 && $len <= 94)) ? 7 : 1);
                }
                $validItems[] = ['title' => $t, 'score' => $scoreFromAi];
            }

            if (count($validItems) === 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'All 4 titles were out of range (90-105 characters). Please click Regenerate to try again.',
                ], 422);
            }

            Log::info('AI generate title 100: success', ['sku' => $sku, 'valid' => count($validItems), 'invalid' => $invalidCount]);

            return response()->json([
                'success' => true,
                'titles' => $validItems,
                'invalid_count' => $invalidCount,
            ]);
        } catch (\Exception $e) {
            Log::error('AI generate title 100: exception', ['message' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Error: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Generate 4 Title 80 options (75-85 chars) using Claude for the "Improve with AI" popup (eBay).
     */
    public function generateTitle80WithAI(Request $request)
    {
        $request->validate([
            'sku' => 'nullable|string',
            'title_150' => 'required|string',
            'current_title_80' => 'nullable|string',
            'current_title_75' => 'nullable|string',
            'category' => 'nullable|string',
            'additional_details' => 'nullable|string',
            'min_length' => 'nullable|integer|min:50|max:170',
            'max_length' => 'nullable|integer|min:50|max:170',
        ]);

        $apiKey = config('services.anthropic.key');
        if (! $apiKey) {
            Log::warning('AI generate title 80: ANTHROPIC_API_KEY not configured');

            return response()->json([
                'success' => false,
                'message' => 'ANTHROPIC_API_KEY is not configured.',
            ], 503);
        }

        $title150 = trim($request->input('title_150', ''));
        $currentTitle80 = trim((string) ($request->input('current_title_80') ?: $request->input('current_title_75', '')));
        $sku = $request->input('sku', '');
        $category = $request->input('category', '');
        $additionalDetails = trim((string) $request->input('additional_details', ''));
        $detailsLine = $additionalDetails !== '' ? "\nAdditional details / keywords the user wants included: {$additionalDetails}" : '';

        $model = 'claude-sonnet-4-20250514';
        $minLen = (int) $request->input('min_length', 75);
        $maxLen = (int) $request->input('max_length', 85);
        if ($minLen < 50 || $minLen > 170) {
            $minLen = 75;
        }
        if ($maxLen < $minLen || $maxLen > 170) {
            $maxLen = 85;
        }
        $isAmazon75 = $maxLen <= 75;
        $marketplaceLine = $isAmazon75
            ? 'Marketplace: Amazon (75-character title limit)'
            : 'Marketplace: eBay';

        $prompt = <<<PROMPT
Generate 4 product titles that are between {$minLen}-{$maxLen} characters.

Original title: "{$title150}"
SKU: {$sku}
{$marketplaceLine}
Category: {$category}{$detailsLine}
Existing title (if any): "{$currentTitle80}"

REQUIREMENTS:
- Length: MUST be between {$minLen}-{$maxLen} characters
- Include brand "5 Core" at beginning
- Focus on key features
- Include important keywords
- No promotional text
- Return 4 variations with character counts

For each title, provide a success score out of 100 (based on: character count {$minLen}-{$maxLen} = high, brand inclusion, keyword density).

Technical requirement: Return ONLY a JSON array of exactly 4 objects. No markdown, no code block, no explanations. Each object must have "title" (string) and "score" (integer 1-100).
Example format: [{"title": "5 Core First title here 75-85 chars...", "score": 94}, {"title": "5 Core Second title...", "score": 87}, ...]
PROMPT;

        try {
            Log::info('🤖 AI Title 80 generation started', ['sku' => $sku]);

            $response = Http::timeout(90)
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => '2023-06-01',
                    'content-type' => 'application/json',
                ])
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => $model,
                    'max_tokens' => 1024,
                    'messages' => [['role' => 'user', 'content' => $prompt]],
                ]);

            if (! $response->successful()) {
                $bodyJson = $response->json();
                $errorMsg = $bodyJson['error']['message'] ?? $response->body();
                Log::warning('AI generate title 80: API error', ['status' => $response->status()]);

                return response()->json([
                    'success' => false,
                    'message' => 'AI service error: '.$errorMsg,
                ], 502);
            }

            $body = $response->json();
            $text = trim($body['content'][0]['text'] ?? '');
            $text = preg_replace('/^```\w*\s*|\s*```$/m', '', $text);
            $arr = json_decode($text, true);

            if (! is_array($arr) || count($arr) < 4) {
                Log::warning('AI generate title 80: invalid response format', ['preview' => mb_substr($text, 0, 300)]);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid AI response: expected 4 titles with scores.',
                ], 422);
            }

            $validItems = [];
            $invalidCount = 0;
            for ($i = 0; $i < 4; $i++) {
                $raw = $arr[$i] ?? null;
                $t = is_array($raw) && ! empty($raw['title'])
                    ? trim((string) $raw['title'])
                    : trim(is_string($raw) ? $raw : (string) ($raw ?? ''));
                $len = mb_strlen($t);
                $valid = $len >= $minLen && $len <= $maxLen;
                if (! $valid) {
                    $invalidCount++;
                    Log::info('AI generate title 80: title '.($i + 1).' out of range (discarded)', ['len' => $len, 'min' => $minLen, 'max' => $maxLen]);

                    continue;
                }
                $scoreFromAi = (is_array($raw) && isset($raw['score'])) ? max(1, min(100, (int) $raw['score'])) : null;
                if ($scoreFromAi === null) {
                    $scoreFromAi = ($len >= $minLen && $len <= $maxLen) ? 94 : 70;
                }
                $validItems[] = ['title' => $t, 'score' => $scoreFromAi];
            }

            if (count($validItems) === 0) {
                return response()->json([
                    'success' => false,
                    'message' => "All 4 titles were out of range ({$minLen}-{$maxLen} characters). Please click Regenerate to try again.",
                ], 422);
            }

            Log::info('✅ AI Title 80 generation success', ['sku' => $sku, 'titles' => count($validItems), 'invalid_count' => $invalidCount]);

            return response()->json([
                'success' => true,
                'titles' => $validItems,
                'invalid_count' => $invalidCount,
            ]);
        } catch (\Exception $e) {
            Log::error('AI generate title 80: exception', ['message' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Error: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Generate 4 Title 75 options (70-75 chars) for Amazon.
     * Delegates to the Title 80 generator with a 70-75 band so production
     * still works if only the older generate-title-80 route is cached.
     */
    public function generateTitle75WithAI(Request $request)
    {
        $request->merge([
            'min_length' => 70,
            'max_length' => 75,
            'current_title_80' => $request->input('current_title_75', $request->input('current_title_80')),
        ]);

        return $this->generateTitle80WithAI($request);
    }

    /**
     * Generate 4 Title 60 options (55-60 chars) for Macy's/Faire.
     */
    public function generateTitle60WithAI(Request $request)
    {
        $request->validate([
            'sku' => 'nullable|string',
            'title_150' => 'required|string',
            'current_title_60' => 'nullable|string',
            'marketplace' => 'nullable|string|in:macy,faire',
            'category' => 'nullable|string',
            'additional_details' => 'nullable|string',
        ]);

        $apiKey = config('services.anthropic.key');
        if (! $apiKey) {
            Log::warning('AI generate title 60: ANTHROPIC_API_KEY not configured');

            return response()->json([
                'success' => false,
                'message' => 'ANTHROPIC_API_KEY is not configured.',
            ], 503);
        }

        $title150 = trim($request->input('title_150', ''));
        $currentTitle60 = trim($request->input('current_title_60', ''));
        $sku = $request->input('sku', '');
        $marketplace = $request->input('marketplace', 'macy');
        $category = $request->input('category', '');
        $additionalDetails = trim((string) $request->input('additional_details', ''));
        $detailsLine = $additionalDetails !== '' ? "\nAdditional details / keywords the user wants included: {$additionalDetails}" : '';

        $model = 'claude-sonnet-4-20250514';
        $minLen = 55;
        $maxLen = 60;

        $prompt = <<<PROMPT
Generate 4 marketplace product titles that are between 55-60 characters.

Original title: "{$title150}"
SKU: {$sku}
Marketplace: {$marketplace} (Macy's or Faire)
Category: {$category}{$detailsLine}
Existing Title 60 (if any): "{$currentTitle60}"

REQUIREMENTS:
- Length: MUST be between 55-60 characters
- Include brand "5 Core" at beginning or naturally near beginning
- Focus on key features for {$marketplace}
- Include important keywords
- No promotional text
- Return 4 distinct variations

For each title, provide a success score out of 100 (based on: character count 55-60, brand inclusion, keyword density, marketplace best practices).

Technical requirement: Return ONLY a JSON array of exactly 4 objects. No markdown, no code block, no explanations. Each object must have "title" (string) and "score" (integer 1-100).
Example format: [{"title":"5 Core ...","score":95}, {"title":"5 Core ...","score":91}, {"title":"5 Core ...","score":89}, {"title":"5 Core ...","score":93}]
PROMPT;

        try {
            Log::info('🤖 AI Title 60 generation started', ['sku' => $sku, 'marketplace' => $marketplace]);

            $response = Http::timeout(90)
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => '2023-06-01',
                    'content-type' => 'application/json',
                ])
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => $model,
                    'max_tokens' => 1024,
                    'messages' => [['role' => 'user', 'content' => $prompt]],
                ]);

            if (! $response->successful()) {
                $bodyJson = $response->json();
                $errorMsg = $bodyJson['error']['message'] ?? $response->body();

                return response()->json([
                    'success' => false,
                    'message' => 'AI service error: '.$errorMsg,
                ], 502);
            }

            $body = $response->json();
            $text = trim($body['content'][0]['text'] ?? '');
            $text = preg_replace('/^```\w*\s*|\s*```$/m', '', $text);
            $arr = json_decode($text, true);

            if (! is_array($arr) || count($arr) < 4) {
                Log::warning('AI generate title 60: invalid response format', ['preview' => mb_substr($text, 0, 300)]);

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid AI response: expected 4 titles with scores.',
                ], 422);
            }

            $validItems = [];
            $invalidCount = 0;
            for ($i = 0; $i < 4; $i++) {
                $raw = $arr[$i] ?? null;
                $t = is_array($raw) && ! empty($raw['title'])
                    ? trim((string) $raw['title'])
                    : trim(is_string($raw) ? $raw : (string) ($raw ?? ''));
                $len = mb_strlen($t);
                if ($len < $minLen || $len > $maxLen) {
                    $invalidCount++;

                    continue;
                }
                $scoreFromAi = (is_array($raw) && isset($raw['score'])) ? max(1, min(100, (int) $raw['score'])) : 90;
                $validItems[] = ['title' => $t, 'score' => $scoreFromAi];
            }

            if (count($validItems) === 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'All 4 titles were out of range (55-60 characters). Please click Regenerate to try again.',
                ], 422);
            }

            Log::info('✅ AI Title 60 generation success', ['sku' => $sku, 'titles' => count($validItems)]);

            return response()->json([
                'success' => true,
                'titles' => $validItems,
                'invalid_count' => $invalidCount,
            ]);
        } catch (\Exception $e) {
            Log::error('AI generate title 60: exception', ['message' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Error: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Push Amazon title (title150, up to 170 chars) to Amazon for a single SKU via SP-API Listings Items API.
     */
    public function pushTitleToAmazon(Request $request)
    {
        $request->validate([
            'sku' => 'required|string|max:255',
            'title' => 'required|string|max:2000',
            'asin' => 'nullable|string|max:20',
        ]);

        $sku = trim($request->input('sku'));
        $title = trim($request->input('title'));
        $asin = $request->input('asin');

        Log::info('Push to Amazon - Started', [
            'sku' => $sku,
            'title_length' => strlen($title),
            'title_preview' => mb_substr($title, 0, 50),
            'user_id' => auth()->id(),
            'timestamp' => now()->toDateTimeString(),
        ]);

        $listing = AmazonListingRaw::where('seller_sku', $sku)->first();
        if ($asin === null && $listing) {
            $asin = $listing->asin1 ?? null;
        }
        if (! $listing) {
            Log::warning('Push to Amazon - SKU not found in listings', ['sku' => $sku]);
        }

        $startTime = microtime(true);

        Log::debug('Push to Amazon - Request', [
            'sku' => $sku,
            'asin' => $asin,
            'full_title' => $title,
        ]);

        try {
            $service = new AmazonSpApiService;
            $result = $service->updateAmazonTitle($sku, $title);

            $responseTime = (int) round((microtime(true) - $startTime) * 1000);

            if (isset($result['success']) && $result['success'] === true) {
                Log::info('Push to Amazon - Success', [
                    'sku' => $sku,
                    'asin' => $asin,
                    'response_time_ms' => $responseTime,
                    'request_id' => $result['request_id'] ?? null,
                ]);

                return response()->json([
                    'success' => true,
                    'message' => "Title pushed to Amazon for SKU: {$sku}",
                ]);
            }

            $errors = $result['errors'] ?? [];
            $firstError = $errors[0] ?? [];
            $errorCode = $firstError['code'] ?? 'Unknown';
            $errorMessage = $firstError['message'] ?? json_encode($result);

            Log::error('Push to Amazon - Failed', [
                'sku' => $sku,
                'asin' => $asin,
                'error_code' => $errorCode,
                'error_message' => $errorMessage,
                'full_response' => $result,
            ]);

            return response()->json([
                'success' => false,
                'message' => $errorMessage,
            ], 422);
        } catch (\Exception $e) {
            $httpStatus = 500;
            Log::error('Push to Amazon - Exception', [
                'sku' => $sku,
                'asin' => $asin,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error: '.$e->getMessage(),
            ], $httpStatus);
        }
    }

    /**
     * Push multiple titles to Amazon in bulk. Accepts skus + titles, processes in batches.
     */
    public function pushBulkToAmazon(Request $request)
    {
        $request->validate([
            'skus' => 'required|array',
            'skus.*' => 'string|max:255',
            'titles' => 'required|array',
        ]);

        $skus = array_values(array_unique(array_map('trim', $request->input('skus', []))));
        $titlesRaw = $request->input('titles', []);
        $titles = [];
        foreach ($skus as $sku) {
            $titles[$sku] = isset($titlesRaw[$sku]) ? trim((string) $titlesRaw[$sku]) : '';
        }

        $skusWithTitles = array_filter($skus, fn ($s) => ! empty($titles[$s]));
        $total = count($skusWithTitles);

        if ($total === 0) {
            return response()->json([
                'success' => false,
                'message' => 'No SKUs with titles to push.',
            ], 422);
        }

        Log::info('Push Bulk to Amazon - Started', [
            'total_skus' => $total,
            'user_id' => auth()->id(),
        ]);

        $service = new AmazonSpApiService;
        $successCount = 0;
        $failedCount = 0;
        $failedSkus = [];
        $batchSize = 10;

        for ($i = 0; $i < count($skusWithTitles); $i += $batchSize) {
            $batch = array_slice($skusWithTitles, $i, $batchSize);
            $batchNum = (int) floor($i / $batchSize) + 1;

            foreach ($batch as $sku) {
                $title = $titles[$sku] ?? '';
                if (empty($title)) {
                    continue;
                }
                try {
                    $result = $service->updateAmazonTitle($sku, $title);
                    if (isset($result['success']) && $result['success'] === true) {
                        $successCount++;
                    } else {
                        $failedCount++;
                        $failedSkus[] = $sku;
                        Log::warning('Push Bulk - SKU failed', ['sku' => $sku, 'result' => $result]);
                    }
                } catch (\Exception $e) {
                    $failedCount++;
                    $failedSkus[] = $sku;
                    Log::error('Push Bulk - Exception', ['sku' => $sku, 'error' => $e->getMessage()]);
                }
                usleep(200000);
            }

            Log::info('Push Bulk - Batch completed', [
                'batch' => $batchNum,
                'success' => $successCount,
                'failed' => $failedCount,
            ]);
        }

        Log::info('Push Bulk to Amazon - Completed', [
            'total_success' => $successCount,
            'total_failed' => $failedCount,
            'failed_skus' => array_slice($failedSkus, 0, 20),
        ]);

        return response()->json([
            'success' => true,
            'total' => $total,
            'success_count' => $successCount,
            'failed_count' => $failedCount,
            'failed_skus' => array_slice($failedSkus, 0, 50),
            'message' => "{$successCount} successful, {$failedCount} failed",
        ]);
    }

    /**
     * Push each Title Master channel that has an API, using the title tier for that marketplace.
     * Logs each attempt to marketplace_push_logs and returns per-marketplace results.
     */
    public function pushTitleToAllMarketplaces(Request $request)
    {
        $request->validate([
            'sku' => 'required|string|max:255',
            'title' => 'required|string|max:2000',
        ]);

        $sku = trim($request->input('sku'));
        $title170 = trim($request->input('title'));
        $userId = auth()->id();
        $registry = app(AllMarketplaceChannelRegistry::class);
        $product = ProductMaster::query()
            ->where('SKU', $sku)
            ->orWhere('sku', $sku)
            ->first();

        $pushKeys = [];
        foreach ($registry->titleMeta() as $meta) {
            $pushKey = $registry->normalizeTitlePushKey($meta['push']);
            if (! in_array($pushKey, $pushKeys, true)) {
                $pushKeys[] = $pushKey;
            }
        }

        Log::info('Multi-Marketplace Push - Started', [
            'sku' => $sku,
            'title_preview' => mb_substr($title170, 0, 50),
            'marketplaces' => $pushKeys,
            'user_id' => $userId,
            'timestamp' => now()->toDateTimeString(),
        ]);

        $results = [];
        foreach ($registry->titleMeta() as $meta) {
            $pushKey = $registry->normalizeTitlePushKey($meta['push']);
            if (isset($results[$pushKey])) {
                continue;
            }

            $titleType = (string) $meta['type'];
            $title = $this->resolveTitleMasterTitleForType($product, $titleType, $title170);
            if ($title === '') {
                $results[$pushKey] = [
                    'status' => 'skipped',
                    'message' => "No Title {$titleType} available for SKU {$sku}.",
                ];

                continue;
            }

            $truncated = MarketplaceCharacterLimits::truncateTitle($title, $pushKey, $titleType);

            if ($blocked = $this->marketplaceApiNotConfiguredResult($pushKey)) {
                $results[$pushKey] = ['status' => 'failed', 'message' => $blocked['message']];
                $this->logMarketplacePush($sku, $pushKey, $results[$pushKey]['status'], $results[$pushKey]['message'], $userId);

                continue;
            }

            try {
                $pushResult = $this->invokeMarketplacePushWithRetries(
                    fn () => $this->titlePushService()->push($pushKey, $sku, $truncated, $titleType),
                    'Title push',
                    $pushKey,
                    $sku
                );
                $results[$pushKey] = [
                    'status' => $pushResult['success'] ? 'success' : 'failed',
                    'message' => $pushResult['message'],
                ];
            } catch (\Throwable $e) {
                $results[$pushKey] = ['status' => 'failed', 'message' => $e->getMessage()];
            }

            $this->logMarketplacePush(
                $sku,
                $pushKey,
                $results[$pushKey]['status'],
                $results[$pushKey]['message'] ?? null,
                $userId
            );
        }

        Log::info('Multi-Marketplace Push - Summary', ['sku' => $sku, 'results' => $results]);

        return response()->json([
            'success' => true,
            'sku' => $sku,
            'results' => $results,
            'message' => 'Push completed for all Title Master marketplaces with a configured API.',
        ]);
    }

    /**
     * Push a single title (75, 150, 100, 80, or 60) to a single marketplace.
     * Used by per-row buttons on Title Master screen.
     */
    public function pushSingleMarketplace(Request $request)
    {
        $registry = app(AllMarketplaceChannelRegistry::class);

        $request->validate([
            'sku' => 'required|string|max:255',
            'marketplace' => ['required', 'string', Rule::in($registry->titlePushKeys())],
            'title_type' => 'required|string|in:75,150,100,80,60',
            'title' => 'nullable|string|max:2000',
        ]);

        $sku = trim($request->input('sku'));
        $marketplace = $registry->normalizeTitlePushKey($request->input('marketplace'));
        $titleType = $request->input('title_type');
        $title = trim((string) $request->input('title', ''));
        $userId = auth()->id();

        $expectedType = $registry->titleTypeForMarketplace($marketplace);
        if ($expectedType === null || $titleType !== $expectedType) {
            return response()->json([
                'success' => false,
                'message' => "Title type {$titleType} is not valid for marketplace {$marketplace}."
                    .($expectedType ? " Expected {$expectedType}." : ''),
            ], 422);
        }

        // If title not provided, attempt to resolve from DB for safety
        if ($title === '') {
            $product = ProductMaster::where('SKU', $sku)
                ->orWhere('sku', $sku)
                ->first();

            if ($product) {
                if ($titleType === '75') {
                    $title = $product->title75 ?? $product->title150 ?? $product->amazon_title ?? '';
                } elseif ($titleType === '150') {
                    $title = $product->title150 ?? $product->amazon_title ?? '';
                } elseif ($titleType === '80') {
                    $title = $product->title80 ?? '';
                } elseif ($titleType === '60') {
                    $title = $product->title60 ?? '';
                } else {
                    $title = $product->title100 ?? '';
                }
            }
        }

        if ($title === '') {
            return response()->json([
                'success' => false,
                'message' => "No Title {$titleType} available for SKU {$sku}.",
            ], 422);
        }

        $title = MarketplaceCharacterLimits::truncateTitle($title, $marketplace, $titleType);

        if ($blocked = $this->marketplaceApiNotConfiguredResult($marketplace)) {
            return response()->json(array_merge($blocked, ['success' => false]), 422);
        }

        Log::info('🖱️ Individual push button clicked', [
            'sku' => $sku,
            'marketplace' => $marketplace,
            'title_type' => $titleType,
            'title_preview' => mb_substr($title, 0, 50),
            'user_id' => $userId,
            'timestamp' => now()->toIso8601String(),
        ]);

        $success = false;
        $message = '';
        $endpoint = null;
        $start = microtime(true);

        try {
            Log::info("🚀 Pushing to {$marketplace} ({$titleType})", [
                'sku' => $sku,
                'title' => mb_substr($title, 0, 100),
            ]);

            $pushResult = $this->invokeMarketplacePushWithRetries(
                fn () => $this->titlePushService()->push($marketplace, $sku, $title, $titleType),
                'Title push',
                $marketplace,
                $sku
            );
            $success = $pushResult['success'];
            $message = $pushResult['message'];
            $endpoint = 'MarketplaceTitlePushService::push';
        } catch (\Throwable $e) {
            $success = false;
            $message = $e->getMessage();
        }

        $elapsedMs = (int) round((microtime(true) - $start) * 1000);

        if ($success) {
            Log::info("✅ {$marketplace} ({$titleType}) push success", [
                'sku' => $sku,
                'response_time_ms' => $elapsedMs,
                'endpoint' => $endpoint,
                'message' => $message,
            ]);
        } else {
            Log::error("❌ {$marketplace} ({$titleType}) push failed", [
                'sku' => $sku,
                'response_time_ms' => $elapsedMs,
                'endpoint' => $endpoint,
                'error' => $message,
            ]);
        }

        // Log to marketplace_push_logs with explicit store naming for Shopify accounts.
        $mpForLog = match ($marketplace) {
            'shopify', 'shopify_main' => 'shopify_main',
            'shopify_pls' => 'shopify_pls',
            'shopify_b5c' => 'shopify_b5c',
            default => $marketplace,
        };
        $this->logMarketplacePush(
            $sku,
            $mpForLog,
            $success ? MarketplacePushLog::STATUS_SUCCESS : MarketplacePushLog::STATUS_FAILED,
            $success ? null : $message,
            $userId
        );

        // Build latest status map (same shape as getMarketplacePushStatus)
        $logs = MarketplacePushLog::where('sku', $sku)
            ->whereIn('marketplace', MarketplacePushLog::MARKETPLACES)
            ->orderBy('created_at', 'desc')
            ->get()
            ->unique('marketplace')
            ->keyBy('marketplace');

        $status = [];
        foreach (MarketplacePushLog::MARKETPLACES as $mp) {
            $log = $logs->get($mp);
            $status[$mp] = [
                'status' => $log ? $log->status : null,
                'message' => $log ? $log->error_message : null,
                'updated_at' => $log ? $log->updated_at?->toIso8601String() : null,
            ];
        }

        Log::info('📊 Individual push complete', [
            'sku' => $sku,
            'marketplace' => $marketplace,
            'title_type' => $titleType,
            'success' => $success,
        ]);

        return response()->json([
            'success' => $success,
            'message' => $message,
            'sku' => $sku,
            'marketplace' => $marketplace,
            'title_type' => $titleType,
            'statuses' => $status,
        ], $success ? 200 : 500);
    }

    /**
     * Bulk push Amazon title (title150) to all 4 marketplaces for multiple SKUs.
     */
    public function pushBulkToAllMarketplaces(Request $request)
    {
        $request->validate([
            'skus' => 'required|array',
            'skus.*' => 'string|max:255',
            'titles' => 'required|array',
        ]);

        $skus = array_values(array_unique(array_map('trim', $request->input('skus', []))));
        $titlesRaw = $request->input('titles', []);
        $titles = [];
        foreach ($skus as $s) {
            $titles[$s] = isset($titlesRaw[$s]) ? trim((string) $titlesRaw[$s]) : '';
        }
        $items = array_filter(array_map(function ($sku) use ($titles) {
            $title = $titles[$sku] ?? '';

            return empty($title) ? null : ['sku' => $sku, 'title' => $title];
        }, $skus));

        $total = count($items);
        if ($total === 0) {
            return response()->json([
                'success' => false,
                'message' => 'No SKUs with titles to push.',
            ], 422);
        }

        Log::info('Multi-Marketplace Bulk Push - Started', [
            'total_skus' => $total,
            'user_id' => auth()->id(),
        ]);

        $successCount = 0;
        $failedCount = 0;
        $perSkuResults = [];

        foreach ($items as $item) {
            $sku = $item['sku'];
            $title = $item['title'];
            $req = new Request(['sku' => $sku, 'title' => $title]);
            $req->setUserResolver(fn () => auth()->user());
            try {
                $res = $this->pushTitleToAllMarketplaces($req);
                $data = $res->getData(true);
                $results = $data['results'] ?? [];
                $allOk = true;
                $anySuccess = false;
                foreach ($results as $mpResult) {
                    $st = $mpResult['status'] ?? '';
                    if ($st === 'success') {
                        $anySuccess = true;
                    }
                    if ($st === 'failed') {
                        $allOk = false;
                    }
                }
                if (! $anySuccess) {
                    $allOk = false;
                }
                if ($allOk) {
                    $successCount++;
                } else {
                    $failedCount++;
                }
                $perSkuResults[$sku] = $results;
            } catch (\Throwable $e) {
                $failedCount++;
                $perSkuResults[$sku] = ['error' => $e->getMessage()];
            }
            // 500ms between SKUs (was 200ms) — keeps us inside Reverb's 429 window when distributing
            // batches of 5 from runPushBulk; lower values produced sporadic 429s on Title 170 pushes.
            usleep(500000);
        }

        Log::info('Multi-Marketplace Bulk Push - Completed', [
            'total_success' => $successCount,
            'total_failed' => $failedCount,
        ]);

        return response()->json([
            'success' => true,
            'total' => $total,
            'success_count' => $successCount,
            'failed_count' => $failedCount,
            'per_sku_results' => $perSkuResults,
            'message' => "{$successCount} successful, {$failedCount} failed",
        ]);
    }

    /**
     * Get last push status per marketplace for a SKU (for UI indicators).
     */
    public function getMarketplacePushStatus(Request $request)
    {
        $sku = trim((string) $request->input('sku', ''));
        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU required'], 422);
        }

        $logs = MarketplacePushLog::where('sku', $sku)
            ->whereIn('marketplace', MarketplacePushLog::MARKETPLACES)
            ->orderBy('created_at', 'desc')
            ->get()
            ->unique('marketplace')
            ->keyBy('marketplace');

        $status = [];
        foreach (MarketplacePushLog::MARKETPLACES as $mp) {
            $log = $logs->get($mp);
            $status[$mp] = [
                'status' => $log ? $log->status : null,
                'message' => $log ? $log->error_message : null,
                'updated_at' => $log ? $log->updated_at?->toIso8601String() : null,
            ];
        }

        return response()->json(['success' => true, 'sku' => $sku, 'status' => $status]);
    }

    private function logMarketplacePush(string $sku, string $marketplace, string $status, ?string $errorMessage, ?int $userId): void
    {
        MarketplacePushLog::create([
            'sku' => $sku,
            'marketplace' => $marketplace,
            'status' => $status,
            'error_message' => $status === 'failed' ? $errorMessage : null,
            'response_data' => null,
            'user_id' => $userId,
        ]);
    }

    public function saveVideosData(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'video_product_overview' => 'nullable|string|max:500',
                'video_product_overview_status' => 'nullable|string|in:N/R,Done/Uploaded,Assigned',
                'video_unboxing' => 'nullable|string|max:500',
                'video_unboxing_status' => 'nullable|string|in:N/R,Done/Uploaded,Assigned',
                'video_how_to' => 'nullable|string|max:500',
                'video_how_to_status' => 'nullable|string|in:N/R,Done/Uploaded,Assigned',
                'video_setup' => 'nullable|string|max:500',
                'video_setup_status' => 'nullable|string|in:N/R,Done/Uploaded,Assigned',
                'video_troubleshooting' => 'nullable|string|max:500',
                'video_troubleshooting_status' => 'nullable|string|in:N/R,Done/Uploaded,Assigned',
                'video_brand_story' => 'nullable|string|max:500',
                'video_brand_story_status' => 'nullable|string|in:N/R,Done/Uploaded,Assigned',
                'video_product_benefits' => 'nullable|string|max:500',
                'video_product_benefits_status' => 'nullable|string|in:N/R,Done/Uploaded,Assigned',
                'video_warehouse' => 'nullable|string|max:500',
                'video_warehouse_status' => 'nullable|string|in:N/R,Done/Uploaded,Assigned',
            ]);

            // Try both uppercase SKU and lowercase sku columns
            $product = ProductMaster::where('SKU', $validated['sku'])
                ->orWhere('sku', $validated['sku'])
                ->first();

            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product with SKU "'.$validated['sku'].'" not found in database.',
                ], 404);
            }

            // Update video columns in product_master table
            $product->video_product_overview = $validated['video_product_overview'] ?? null;
            $product->video_product_overview_status = $validated['video_product_overview_status'] ?? null;
            $product->video_unboxing = $validated['video_unboxing'] ?? null;
            $product->video_unboxing_status = $validated['video_unboxing_status'] ?? null;
            $product->video_how_to = $validated['video_how_to'] ?? null;
            $product->video_how_to_status = $validated['video_how_to_status'] ?? null;
            $product->video_setup = $validated['video_setup'] ?? null;
            $product->video_setup_status = $validated['video_setup_status'] ?? null;
            $product->video_troubleshooting = $validated['video_troubleshooting'] ?? null;
            $product->video_troubleshooting_status = $validated['video_troubleshooting_status'] ?? null;
            $product->video_brand_story = $validated['video_brand_story'] ?? null;
            $product->video_brand_story_status = $validated['video_brand_story_status'] ?? null;
            $product->video_product_benefits = $validated['video_product_benefits'] ?? null;
            $product->video_product_benefits_status = $validated['video_product_benefits_status'] ?? null;
            // Warehouse is only changed when the page sends it (an old cached page does not).
            if (array_key_exists('video_warehouse', $validated)) {
                $product->video_warehouse = $validated['video_warehouse'] ?? null;
            }
            if (array_key_exists('video_warehouse_status', $validated)) {
                $product->video_warehouse_status = $validated['video_warehouse_status'] ?? null;
            }
            $product->save();

            return response()->json([
                'success' => true,
                'message' => 'Video data saved successfully for SKU: '.$validated['sku'],
            ]);
        } catch (\Exception $e) {
            Log::error('Error saving video data: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to save video data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function updateTitlesToAmazon(Request $request)
    {
        try {
            $validated = $request->validate([
                'skus' => 'required|array',
                'skus.*' => 'required|string',
            ]);

            $skus = $validated['skus'];

            // Get Amazon API configuration
            $clientId = config('services.amazon_sp.client_id');
            $clientSecret = config('services.amazon_sp.client_secret');
            $refreshToken = config('services.amazon_sp.refresh_token');
            $sellerId = config('services.amazon_sp.seller_id');
            $marketplaceId = config('services.amazon_sp.marketplace_id');

            if (! $clientId || ! $clientSecret || ! $refreshToken || ! $sellerId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Amazon SP-API credentials not configured properly in .env file',
                ], 500);
            }

            // Get LWA access token
            $lwaToken = $this->getAmazonAccessToken($clientId, $clientSecret, $refreshToken);

            if (! $lwaToken) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to obtain Amazon LWA access token',
                ], 500);
            }

            $successCount = 0;
            $errorCount = 0;
            $errors = [];

            foreach ($skus as $sku) {
                // Get product from database
                $product = ProductMaster::where('SKU', $sku)
                    ->orWhere('sku', $sku)
                    ->first();

                if (! $product) {
                    $errorCount++;
                    $errors[] = "SKU {$sku}: Product not found";

                    continue;
                }

                $amazonSuccess = false;
                $shopifySuccess = false;

                // Update Amazon if title150 exists
                if ($product->title150) {
                    try {
                        // Use Listings Items API PATCH method
                        $endpoint = 'https://sellingpartnerapi-na.amazon.com';
                        $path = "/listings/2021-08-01/items/{$sellerId}/{$sku}";
                        $url = $endpoint.$path."?marketplaceIds={$marketplaceId}";

                        $payload = [
                            'productType' => 'PRODUCT',
                            'patches' => [
                                [
                                    'op' => 'replace',
                                    'path' => '/attributes/item_name',
                                    'value' => [
                                        [
                                            'value' => $product->title150,
                                            'language_tag' => 'en_US',
                                        ],
                                    ],
                                ],
                            ],
                        ];

                        $response = \Illuminate\Support\Facades\Http::withHeaders([
                            'x-amz-access-token' => $lwaToken,
                            'Content-Type' => 'application/json',
                            'Accept' => 'application/json',
                        ])
                            ->timeout(30)
                            ->patch($url, $payload);

                        $statusCode = $response->status();

                        if ($statusCode == 200 || $statusCode == 202) {
                            $amazonSuccess = true;

                            // Update sync status
                            $product->amazon_last_sync = now();
                            $product->amazon_sync_status = 'success';
                            $product->amazon_sync_error = null;
                            $product->save();
                        } else {
                            $errorMsg = $response->body();
                            $errors[] = "Amazon - SKU {$sku}: {$statusCode} - ".substr($errorMsg, 0, 100);

                            // Update error status
                            $product->amazon_sync_status = 'failed';
                            $product->amazon_sync_error = substr($errorMsg, 0, 500);
                            $product->save();
                        }
                    } catch (\Exception $e) {
                        $errors[] = "Amazon - SKU {$sku}: ".$e->getMessage();

                        $product->amazon_sync_status = 'failed';
                        $product->amazon_sync_error = $e->getMessage();
                        $product->save();
                    }
                }

                // Update Shopify if title100 exists
                if ($product->title100) {
                    // Add delay before Shopify API call to avoid rate limiting
                    usleep(500000); // 500ms delay

                    try {
                        $shopifySuccess = $this->updateShopifyTitle($sku, $product->title100);
                        if (! $shopifySuccess) {
                            $errors[] = "Shopify - SKU {$sku}: Update failed (check logs)";
                        }
                    } catch (\Exception $e) {
                        $errors[] = "Shopify - SKU {$sku}: ".$e->getMessage();
                        Log::error("Shopify update exception for SKU {$sku}: ".$e->getMessage());
                    }
                }

                // Count success only if at least one platform succeeded
                if ($amazonSuccess || $shopifySuccess) {
                    $successCount++;
                } else {
                    $errorCount++;
                }

                // Rate limiting: 500ms delay between products (2 requests per second)
                usleep(500000);
            }

            $message = count($errors) > 0 ? implode("\n", array_slice($errors, 0, 5)) : '';

            return response()->json([
                'success' => true,
                'success_count' => $successCount,
                'error_count' => $errorCount,
                'message' => $message,
                'total' => count($skus),
            ]);

        } catch (\Exception $e) {
            Log::error('Error updating titles to Amazon: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to update titles: '.$e->getMessage(),
            ], 500);
        }
    }

    private function getAmazonAccessToken($clientId, $clientSecret, $refreshToken)
    {
        try {
            $response = \Illuminate\Support\Facades\Http::asForm()->post('https://api.amazon.com/auth/o2/token', [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
            ]);

            if ($response->successful()) {
                $data = $response->json();

                return $data['access_token'] ?? null;
            }

            Log::error('Failed to get Amazon access token: '.$response->body());

            return null;
        } catch (\Exception $e) {
            Log::error('Error getting Amazon access token: '.$e->getMessage());

            return null;
        }
    }

    private function updateShopifyTitle($sku, $title)
    {
        try {
            Log::info('🖱️ Push to Main Shopify', ['sku' => $sku, 'title_preview' => mb_substr((string) $title, 0, 80)]);

            // Get Shopify credentials from env - try multiple variable names
            $shopifyDomain = config('services.shopify.domain') ?? config('services.shopify.store_url') ?? config('services.shopify_5core.domain');
            $shopifyToken = config('services.shopify.access_token') ?? config('services.shopify.password');

            // Clean up domain (remove https://, trailing slashes)
            if ($shopifyDomain) {
                $shopifyDomain = preg_replace('#^https?://#', '', $shopifyDomain);
                $shopifyDomain = rtrim($shopifyDomain, '/');
            }

            if (! $shopifyDomain || ! $shopifyToken) {
                Log::warning('Shopify credentials not configured. SHOPIFY_DOMAIN: '.($shopifyDomain ? 'set' : 'missing').', SHOPIFY_ACCESS_TOKEN: '.($shopifyToken ? 'set' : 'missing'));

                return false;
            }

            Log::info("Shopify credentials found. Domain: {$shopifyDomain}");

            // Find Shopify product by SKU - try both uppercase and lowercase
            $shopifySku = ShopifySku::where('sku', $sku)
                ->orWhere('sku', strtoupper($sku))
                ->orWhere('sku', strtolower($sku))
                ->first();

            if (! $shopifySku || ! $shopifySku->variant_id) {
                Log::warning("No Shopify variant found for SKU: {$sku}");

                return false;
            }

            $variantId = $shopifySku->variant_id;
            Log::info("Found Shopify variant ID: {$variantId} for SKU: {$sku}");

            // Add delay before API call (3 seconds to safely respect Shopify's 2 calls/second limit)
            sleep(3);

            // First, get the product ID from the variant with retry logic
            $variantUrl = "https://{$shopifyDomain}/admin/api/2024-01/variants/{$variantId}.json";

            Log::info("Fetching variant from: {$variantUrl}");

            $maxRetries = 3;
            $retryDelay = 2; // Start with 2 seconds
            $variantResponse = null;

            for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
                $variantResponse = \Illuminate\Support\Facades\Http::withHeaders([
                    'X-Shopify-Access-Token' => $shopifyToken,
                ])->timeout(30)->get($variantUrl);

                if ($variantResponse->successful()) {
                    break; // Success, exit retry loop
                }

                if ($variantResponse->status() == 429 && $attempt < $maxRetries) {
                    Log::warning("Rate limited on attempt {$attempt} for SKU {$sku}, waiting {$retryDelay} seconds...");
                    sleep($retryDelay);
                    $retryDelay *= 2; // Exponential backoff

                    continue;
                }

                // Not rate limited or final attempt failed
                break;
            }

            if (! $variantResponse->successful()) {
                Log::error("Failed to fetch variant for SKU {$sku} after {$maxRetries} attempts. Status: ".$variantResponse->status().', Body: '.$variantResponse->body());

                return false;
            }

            $variantData = $variantResponse->json();
            $productId = $variantData['variant']['product_id'] ?? null;

            if (! $productId) {
                Log::error("No product ID found in variant response for SKU: {$sku}. Response: ".json_encode($variantData));

                return false;
            }

            Log::info("Found product ID: {$productId} for SKU: {$sku}");

            // Add another delay before product update (3 seconds)
            sleep(3);

            // Now update the product title with retry logic
            $productUrl = "https://{$shopifyDomain}/admin/api/2024-01/products/{$productId}.json";

            Log::info("Updating product at: {$productUrl}");

            $maxRetries = 3;
            $retryDelay = 2;
            $response = null;

            for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
                $response = \Illuminate\Support\Facades\Http::withHeaders([
                    'X-Shopify-Access-Token' => $shopifyToken,
                    'Content-Type' => 'application/json',
                ])
                    ->timeout(30)
                    ->put($productUrl, [
                        'product' => [
                            'id' => $productId,
                            'title' => $title,
                        ],
                    ]);

                if ($response->successful()) {
                    break; // Success, exit retry loop
                }

                if ($response->status() == 429 && $attempt < $maxRetries) {
                    Log::warning("Rate limited on product update attempt {$attempt} for SKU {$sku}, waiting {$retryDelay} seconds...");
                    sleep($retryDelay);
                    $retryDelay *= 2; // Exponential backoff

                    continue;
                }

                // Not rate limited or final attempt failed
                break;
            }

            if ($response->successful()) {
                Log::info("✓ Successfully updated Shopify title for SKU: {$sku} (Product ID: {$productId})");

                return true;
            } else {
                Log::error("✗ Failed to update Shopify title for SKU {$sku} after {$maxRetries} attempts. Status: ".$response->status().', Body: '.$response->body());

                return false;
            }
        } catch (\Exception $e) {
            Log::error("✗ Exception updating Shopify title for SKU {$sku}: ".$e->getMessage()."\nTrace: ".$e->getTraceAsString());

            return false;
        }
    }

    private function updateShopifyPLSTitle($sku, $title)
    {
        try {
            Log::info('🖱️ Push to ProLight Shopify', ['sku' => $sku, 'title_preview' => mb_substr((string) $title, 0, 80)]);
            $service = app(\App\Services\ShopifyPLSApiService::class);

            return $service->updateTitle($sku, $title);
        } catch (\Exception $e) {
            Log::error('❌ Push to ShopifyPLS - Failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return false;
        }
    }

    public function updateTitlesToPlatforms(Request $request)
    {
        try {
            Log::info('=== updateTitlesToPlatforms called ===', $request->all());

            $validated = $request->validate([
                'skus' => 'required|array',
                'skus.*' => 'required|string',
                'platforms' => 'required|array',
            ]);

            $skus = $validated['skus'];
            $platforms = $validated['platforms'];

            // Platform to title field mapping
            $platformTitleMap = [
                'amazon' => 'title75',
                'shopify' => 'title100',
                'shopify_main' => 'title100',
                'shopify_pls' => 'title100',
                'ebay1' => 'title80',
                'ebay2' => 'title80',
                'ebay3' => 'title80',
                'walmart' => 'title150',
                'temu' => 'title150',
                'doba' => 'title100',
                'shein' => 'title150',
                'wayfair' => 'title150',
                'reverb' => 'title150',
                'macy' => 'title60',
                'faire' => 'title60',
                'aliexpress' => 'title150',
                'tiktok' => 'title150',
            ];

            $results = [];
            foreach ($platforms as $platform) {
                $results[$platform] = ['success' => 0, 'failed' => 0];
            }

            $errors = [];

            foreach ($skus as $sku) {
                // Get product from database
                $product = ProductMaster::where('SKU', $sku)
                    ->orWhere('sku', $sku)
                    ->first();

                if (! $product) {
                    $errors[] = "SKU {$sku}: Product not found";
                    foreach ($platforms as $platform) {
                        $results[$platform]['failed']++;
                    }

                    continue;
                }

                // Update each selected platform
                foreach ($platforms as $platform) {
                    $titleField = $platformTitleMap[$platform] ?? null;

                    if (! $titleField) {
                        $errors[] = ucfirst($platform)." - SKU {$sku}: Unknown platform";
                        $results[$platform]['failed']++;

                        continue;
                    }

                    $title = $product->{$titleField};
                    if ($platform === 'amazon' && ! $title) {
                        $title = $product->title150 ?? $product->amazon_title ?? '';
                    }

                    if (! $title) {
                        $errors[] = ucfirst($platform)." - SKU {$sku}: No title available for {$titleField}";
                        $results[$platform]['failed']++;

                        continue;
                    }

                    // Call platform-specific update method
                    $success = $this->updatePlatformTitle($platform, $sku, $title);

                    if ($success) {
                        $results[$platform]['success']++;
                    } else {
                        $results[$platform]['failed']++;
                        $errors[] = ucfirst($platform)." - SKU {$sku}: Update failed";
                    }

                    // Rate limiting delay - Shopify needs more time (2 calls per product)
                    if (in_array($platform, ['shopify', 'shopify_main', 'shopify_pls'])) {
                        sleep(5); // 5 seconds for Shopify to safely clear rate limit
                    } else {
                        sleep(1); // 1 second for other platforms
                    }
                }
            }

            // Calculate totals
            $totalSuccess = array_sum(array_column($results, 'success'));
            $totalFailed = array_sum(array_column($results, 'failed'));

            $message = count($errors) > 0 ? implode("\n", array_slice($errors, 0, 10)) : '';

            return response()->json([
                'success' => true,
                'results' => $results,
                'total_success' => $totalSuccess,
                'total_failed' => $totalFailed,
                'message' => $message,
            ]);

        } catch (\Exception $e) {
            Log::error('Error updating titles to platforms: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to update titles: '.$e->getMessage(),
            ], 500);
        }
    }

    private function updatePlatformTitle($platform, $sku, $title)
    {
        try {
            file_put_contents(storage_path('logs/platform_debug.log'), date('Y-m-d H:i:s')." - Platform: {$platform}, SKU: {$sku}\n", FILE_APPEND);
            Log::info("Updating {$platform} title for SKU: {$sku}");

            switch ($platform) {
                case 'amazon':
                    return $this->updateAmazonTitle($sku, $title);

                case 'shopify':
                case 'shopify_main':
                    return $this->updateShopifyTitle($sku, $title);

                case 'shopify_pls':
                    return $this->updateShopifyPLSTitle($sku, $title);

                case 'ebay1':
                case 'ebay2':
                case 'ebay3':
                    return $this->updateEbayTitle($platform, $sku, $title);

                case 'walmart':
                    Log::info("Updating walmart title for SKU: {$sku}");

                    return $this->updateWalmartTitle($sku, $title);

                case 'temu':
                    return $this->updateTemuTitle($sku, $title);

                case 'doba':
                    return $this->updateDobaTitle($sku, $title);

                case 'shein':
                    return $this->updateSheinTitle($sku, $title);

                case 'wayfair':
                    return $this->updateWayfairTitle($sku, $title);

                case 'reverb':
                    return $this->updateReverbTitle($sku, $title);

                case 'macy':
                    return $this->updateMacyTitle($sku, $title);

                case 'faire':
                    return $this->updateFaireTitle($sku, $title);

                case 'aliexpress':
                    return $this->updateAliexpressTitle($sku, $title);

                case 'tiktok':
                    return $this->updateTiktokTitle($sku, $title);

                default:
                    Log::warning("Unknown platform: {$platform}");

                    return false;
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
            file_put_contents(storage_path('logs/platform_debug.log'), date('Y-m-d H:i:s')." - ERROR in {$platform}: {$error}\n", FILE_APPEND);
            Log::error("Error updating {$platform} title for SKU {$sku}: ".$error);

            return false;
        }
    }

    private function updateAmazonTitle($sku, $title)
    {
        try {
            // Get credentials from environment
            $clientId = config('services.amazon_sp.client_id');
            $clientSecret = config('services.amazon_sp.client_secret');
            $refreshToken = config('services.amazon_sp.refresh_token');
            $sellerId = config('services.amazon_sp.seller_id');
            $marketplaceId = config('services.amazon_sp.marketplace_id');

            if (! $clientId || ! $clientSecret || ! $refreshToken || ! $sellerId) {
                Log::warning('Amazon credentials not configured');

                return false;
            }

            // Get access token
            $accessToken = $this->getAmazonAccessToken($clientId, $clientSecret, $refreshToken);
            if (! $accessToken) {
                Log::error('Failed to get Amazon access token');

                return false;
            }

            // Update listing via SP-API
            $url = "https://sellingpartnerapi-na.amazon.com/listings/2021-08-01/items/{$sellerId}/{$sku}?marketplaceIds={$marketplaceId}";

            $response = \Illuminate\Support\Facades\Http::withHeaders([
                'x-amz-access-token' => $accessToken,
                'Content-Type' => 'application/json',
            ])
                ->timeout(30)
                ->patch($url, [
                    'productType' => 'PRODUCT',
                    'patches' => [
                        [
                            'op' => 'replace',
                            'path' => '/attributes/item_name',
                            'value' => [
                                [
                                    'value' => $title,
                                    'marketplace_id' => $marketplaceId,
                                ],
                            ],
                        ],
                    ],
                ]);

            if ($response->successful()) {
                Log::info("✓ Successfully updated Amazon title for SKU: {$sku}");

                return true;
            } else {
                Log::error("✗ Failed to update Amazon title for SKU {$sku}: ".$response->body());

                return false;
            }
        } catch (\Exception $e) {
            Log::error("✗ Exception updating Amazon title for SKU {$sku}: ".$e->getMessage());

            return false;
        }
    }

    private function updateEbayTitle($account, $sku, $title)
    {
        try {
            Log::info("Starting eBay {$account} title update for SKU: {$sku}, Title: {$title}");

            // Get eBay credentials based on account
            $credentials = $this->getEbayCredentials($account);

            if (! $credentials) {
                Log::warning("{$account} credentials not configured");

                return false;
            }

            // Get OAuth access token from refresh token
            $accessToken = $this->getEbayAccessToken($credentials);

            if (! $accessToken) {
                Log::warning("Failed to get access token for {$account}");

                return false;
            }

            // Find eBay listing by SKU using existing metrics tables
            $ebayMetricModel = null;

            if ($account === 'ebay1') {
                $ebayMetricModel = \App\Models\EbayMetric::class;
            } elseif ($account === 'ebay2') {
                $ebayMetricModel = \App\Models\Ebay2Metric::class;
            } elseif ($account === 'ebay3') {
                $ebayMetricModel = \App\Models\Ebay3Metric::class;
            }

            if (! $ebayMetricModel) {
                Log::warning("Unknown eBay account: {$account}");

                return false;
            }

            // Get item ID from metrics table
            $ebayListing = $ebayMetricModel::where('sku', $sku)
                ->orWhere('sku', strtoupper($sku))
                ->orWhere('sku', strtolower($sku))
                ->first();

            if (! $ebayListing || ! $ebayListing->item_id) {
                Log::info("No eBay listing found for SKU: {$sku} in {$account}");

                return false;
            }

            $itemId = $ebayListing->item_id;
            Log::info("Found eBay item ID: {$itemId} for SKU: {$sku} in {$account}");

            // Add delay to respect eBay rate limits
            sleep(1);

            // eBay Trading API endpoint
            $apiUrl = 'https://api.ebay.com/ws/api.dll';

            // Build XML request for ReviseItem
            $xmlRequest = '<?xml version="1.0" encoding="utf-8"?>
<ReviseItemRequest xmlns="urn:ebay:apis:eBLBaseComponents">
    <RequesterCredentials>
        <eBayAuthToken>'.$accessToken.'</eBayAuthToken>
    </RequesterCredentials>
    <Item>
        <ItemID>'.$itemId.'</ItemID>
        <Title>'.htmlspecialchars($title, ENT_XML1, 'UTF-8').'</Title>
    </Item>
</ReviseItemRequest>';

            $response = \Illuminate\Support\Facades\Http::withHeaders([
                'X-EBAY-API-COMPATIBILITY-LEVEL' => '967',
                'X-EBAY-API-DEV-NAME' => $credentials['dev_id'],
                'X-EBAY-API-APP-NAME' => $credentials['app_id'],
                'X-EBAY-API-CERT-NAME' => $credentials['cert_id'],
                'X-EBAY-API-CALL-NAME' => 'ReviseItem',
                'X-EBAY-API-SITEID' => '0', // 0 = US
                'Content-Type' => 'text/xml',
            ])
                ->timeout(30)
                ->send('POST', $apiUrl, ['body' => $xmlRequest]);

            if ($response->successful()) {
                $responseBody = $response->body();

                // Parse XML response to check for success
                $xml = simplexml_load_string($responseBody);
                $ack = (string) $xml->Ack;

                if ($ack === 'Success' || $ack === 'Warning') {
                    Log::info("✓ Successfully updated {$account} title for SKU: {$sku}, Item ID: {$itemId}");

                    return true;
                } else {
                    $errors = [];
                    $errorCodes = [];
                    if (isset($xml->Errors)) {
                        foreach ($xml->Errors as $error) {
                            $errorCode = (string) $error->ErrorCode;
                            $errorMsg = (string) $error->LongMessage;
                            $errors[] = $errorMsg;
                            $errorCodes[] = $errorCode;

                            // Special handling for common errors
                            if (strpos($errorMsg, 'ended listing') !== false) {
                                Log::warning("✗ {$account} SKU {$sku} (Item {$itemId}): Listing has ended and cannot be revised");
                            } elseif (strpos($errorMsg, 'not found') !== false) {
                                Log::warning("✗ {$account} SKU {$sku} (Item {$itemId}): Listing not found");
                            }
                        }
                    }
                    Log::error("✗ eBay API error for {$account} SKU {$sku}: ".implode(', ', $errors));

                    return false;
                }
            } else {
                Log::error("✗ Failed to update {$account} title for SKU {$sku}: ".$response->body());

                return false;
            }
        } catch (\Exception $e) {
            Log::error("✗ Exception updating {$account} title for SKU {$sku}: ".$e->getMessage());

            return false;
        }
    }

    private function getEbayCredentials($account)
    {
        // Map account names to env variable prefixes
        $envPrefix = match ($account) {
            'ebay1' => 'EBAY',
            'ebay2' => 'EBAY2',
            'ebay3' => 'EBAY_3',
            default => null
        };

        if (! $envPrefix) {
            Log::warning("Invalid eBay account: {$account}");

            return null;
        }

        $ebayConfigMap = ['EBAY' => 'services.ebay', 'EBAY2' => 'services.ebay2', 'EBAY_3' => 'services.ebay3'];
        $configPrefix = $ebayConfigMap[$envPrefix] ?? null;
        $appId = $configPrefix ? config("{$configPrefix}.app_id") : null;
        $certId = $configPrefix ? config("{$configPrefix}.cert_id") : null;
        $devId = $configPrefix ? config("{$configPrefix}.dev_id") : null;
        $refreshToken = $configPrefix ? config("{$configPrefix}.refresh_token") : null;

        Log::info("eBay credentials check for {$account}: APP_ID=".($appId ? 'SET' : 'MISSING').
                  ', CERT_ID='.($certId ? 'SET' : 'MISSING').
                  ', DEV_ID='.($devId ? 'SET' : 'MISSING').
                  ', REFRESH_TOKEN='.($refreshToken ? 'SET' : 'MISSING'));

        if (! $appId || ! $certId || ! $devId || ! $refreshToken) {
            Log::warning("Missing credentials for {$account}. Env prefix: {$envPrefix}");

            return null;
        }

        return [
            'app_id' => $appId,
            'cert_id' => $certId,
            'dev_id' => $devId,
            'refresh_token' => trim($refreshToken, '"'),
        ];
    }

    private function getEbayAccessToken($credentials)
    {
        try {
            $authString = base64_encode($credentials['app_id'].':'.$credentials['cert_id']);

            $response = \Illuminate\Support\Facades\Http::withHeaders([
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Authorization' => 'Basic '.$authString,
            ])
                ->asForm()
                ->post('https://api.ebay.com/identity/v1/oauth2/token', [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $credentials['refresh_token'],
                    'scope' => 'https://api.ebay.com/oauth/api_scope',
                ]);

            if ($response->successful()) {
                $data = $response->json();

                return $data['access_token'] ?? null;
            }

            Log::error('Failed to get eBay access token: '.$response->body());

            return null;
        } catch (\Exception $e) {
            Log::error('Exception getting eBay access token: '.$e->getMessage());

            return null;
        }
    }

    private function updateWalmartTitle($sku, $title)
    {
        try {
            $service = app(WalmartService::class);
            $res = $service->updateTitle((string) $sku, (string) $title);

            return (bool) ($res['success'] ?? false);
        } catch (\Throwable $e) {
            Log::error("❌ Walmart title update failed - SKU: {$sku}, Error: ".$e->getMessage());

            return false;
        }
    }

    private function getWalmartAccessToken($clientId, $clientSecret)
    {
        try {
            Log::info('Attempting to get Walmart access token...');

            $authorization = base64_encode("{$clientId}:{$clientSecret}");

            $response = \Illuminate\Support\Facades\Http::withoutVerifying()
                ->withHeaders([
                    'Authorization' => "Basic {$authorization}",
                    'WM_QOS.CORRELATION_ID' => uniqid(),
                    'WM_SVC.NAME' => 'Walmart Marketplace',
                    'Accept' => 'application/json',
                ])
                ->asForm()
                ->post('https://marketplace.walmartapis.com/v3/token', [
                    'grant_type' => 'client_credentials',
                ]);

            Log::info('Walmart token response status: '.$response->status());

            if ($response->successful()) {
                $tokenData = $response->json();
                $accessToken = $tokenData['access_token'] ?? null;

                if ($accessToken) {
                    Log::info('✓ Successfully obtained Walmart access token');

                    return $accessToken;
                } else {
                    Log::error('✗ Token response successful but no access_token found: '.json_encode($tokenData));

                    return null;
                }
            }

            $errorBody = $response->json();
            Log::error("✗ Failed to get Walmart access token. Status: {$response->status()}");
            Log::error('Error response: '.json_encode($errorBody));

            if (isset($errorBody['error'])) {
                $error = $errorBody['error'];
                $errorDesc = $errorBody['error_description'] ?? 'No description';

                if ($error === 'invalid_client') {
                    Log::error('INVALID CREDENTIALS: The WALMART_CLIENT_ID or WALMART_CLIENT_SECRET is incorrect.');
                    Log::error('Please verify credentials at: https://seller.walmart.com > Settings > API Keys');
                } elseif ($error === 'unauthorized_client') {
                    Log::error('UNAUTHORIZED: Client is not authorized for this grant type.');
                } else {
                    Log::error("Error type: {$error}, Description: {$errorDesc}");
                }
            }

            return null;
        } catch (\Exception $e) {
            Log::error('✗ Exception getting Walmart access token: '.$e->getMessage());
            Log::error('Stack trace: '.$e->getTraceAsString());

            return null;
        }
    }

    private function checkWalmartFeedStatus($feedId, $accessToken)
    {
        try {
            $baseUrl = config('services.walmart.api_endpoint');
            $channelType = config('services.walmart.channel_type');

            Log::info("Checking Walmart feed status for feedId: {$feedId}");

            $response = \Illuminate\Support\Facades\Http::withoutVerifying()
                ->withHeaders([
                    'WM_SEC.ACCESS_TOKEN' => $accessToken,
                    'WM_QOS.CORRELATION_ID' => uniqid(),
                    'WM_SVC.NAME' => 'Walmart Marketplace',
                    'WM_CONSUMER.CHANNEL.TYPE' => $channelType,
                    'Accept' => 'application/xml',
                ])
                ->timeout(30)
                ->get($baseUrl."/v3/feeds/{$feedId}");

            Log::info('Feed status response: '.$response->body());

            if ($response->successful()) {
                $body = $response->body();

                // Parse feed status from XML
                preg_match('/<feedStatus>(.*?)<\/feedStatus>/', $body, $matches);
                $status = $matches[1] ?? 'UNKNOWN';

                Log::info("Feed Status: {$status}");

                return [
                    'status' => $status,
                    'response' => $body,
                ];
            } else {
                Log::error("Failed to get feed status. Status: {$response->status()}");

                return null;
            }
        } catch (\Exception $e) {
            Log::error('Exception checking Walmart feed status: '.$e->getMessage());

            return null;
        }
    }

    private function updateTemuTitle($sku, $title)
    {
        try {
            Log::info("Starting Temu title update for SKU: {$sku}, Title: {$title}");

            $appKey = config('services.temu.app_key');
            $appSecret = config('services.temu.secret_key');
            $accessToken = config('services.temu.access_token');

            if (! $appKey || ! $appSecret || ! $accessToken) {
                Log::warning('Temu credentials not configured in .env file');

                return false;
            }

            Log::info('✓ Temu credentials found');

            // Check if product exists in your local DB/view
            $temuProduct = \App\Models\TemuDataView::where('sku', $sku)
                ->orWhere('sku', strtoupper($sku))
                ->orWhere('sku', strtolower($sku))
                ->first();

            if (! $temuProduct) {
                Log::error("SKU {$sku} not found in TemuDataView. Product may not be listed on Temu.");

                return false;
            }

            Log::info("Found Temu product for SKU: {$sku}");

            $timestamp = time();

            // Correct method type and fields for local goods update (US sellers)
            $method = 'bg.local.goods.update';
            $data = [
                'goodsExternalId' => $sku,      // Your external SKU
                'goodsName' => $title,         // Title field (max 200 chars)
                // Add more fields if needed, e.g., "goodsDesc" => "Updated description"
            ];

            $dataJson = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            // Parameters for signature (must include these exact keys)
            $params = [
                'app_key' => $appKey,
                'access_token' => $accessToken,
                'timestamp' => (string) $timestamp,
                'method' => $method,
                'data' => $dataJson,
            ];

            // Sort keys alphabetically
            ksort($params);

            // Concatenate key + value without separators
            $signString = '';
            foreach ($params as $key => $value) {
                $signString .= $key.$value;
            }

            // Full sign: secret + concatenated + secret
            $signStr = $appSecret.$signString.$appSecret;
            $sign = strtoupper(md5($signStr));

            // Add sign to params for sending
            $params['sign'] = $sign;

            Log::info("Temu API call - Method: {$method}, SKU: {$sku}, Sign: {$sign}");

            sleep(2); // Gentle rate limiting

            // Send as form-data (multipart/form-data) - this is crucial for Temu router
            $response = \Illuminate\Support\Facades\Http::asForm()
                ->timeout(30)
                ->post('https://openapi-b-us.temu.com/openapi/router', $params);

            $status = $response->status();
            $body = $response->body();

            Log::info("Temu API response status: {$status}");
            Log::info("Temu API response body: {$body}");

            if ($response->successful()) {
                $responseData = $response->json();

                // Success indicators: errorCode == 0 (or sometimes 1000000) and success == true
                $errorCode = $responseData['errorCode'] ?? null;
                $success = $responseData['success'] ?? false;

                if (($errorCode === 0 || $errorCode === 1000000) && $success) {
                    Log::info("✓ Successfully updated Temu title for SKU: {$sku}");

                    return true;
                } else {
                    $errorMsg = $responseData['errorMsg'] ?? $responseData['message'] ?? 'Unknown error';
                    Log::error("✗ Temu update failed - Code: {$errorCode}, Message: {$errorMsg}");
                    Log::error('Full response: '.json_encode($responseData));

                    return false;
                }
            } else {
                Log::error("✗ HTTP failure updating Temu title for SKU {$sku}. Status: {$status}, Body: {$body}");

                if ($status == 401) {
                    Log::error('Invalid access_token - regenerate in Seller Center > Apps and Services');
                } elseif ($status == 403) {
                    Log::error("Missing permissions - edit app, enable 'Local Product Management', regenerate token");
                } elseif ($status == 429) {
                    Log::error('Rate limited - wait and retry');
                }

                return false;
            }
        } catch (\Exception $e) {
            Log::error("✗ Exception updating Temu title for SKU {$sku}: ".$e->getMessage());
            Log::error('Stack trace: '.$e->getTraceAsString());

            return false;
        }
    }

    private function updateSheinTitle($sku, $title)
    {
        try {
            Log::info("Starting Shein title update for SKU: {$sku}, Title: {$title}");

            // Try to get credentials - check both possible variable names
            // First try OPEN_KEY_ID and SECRET_KEY (for signature generation)
            // If not found, try APP_ID and APP_SECRET/APP_S
            $openKeyId = config('services.shein.open_key_id') ?: config('services.shein.app_id');
            $secretKey = config('services.shein.secret_key') ?: config('services.shein.app_secret') ?: config('services.shein.app_s');

            if (! $openKeyId || ! $secretKey) {
                $missing = [];
                if (! $openKeyId) {
                    $missing[] = 'SHEIN_OPEN_KEY_ID or SHEIN_APP_ID';
                }
                if (! $secretKey) {
                    $missing[] = 'SHEIN_SECRET_KEY or SHEIN_APP_SECRET or SHEIN_APP_S';
                }

                $errorMsg = 'Shein credentials not configured. Missing: '.implode(', ', $missing);
                Log::error($errorMsg);
                Log::error('Please add the following to your .env file:');
                Log::error('SHEIN_APP_ID=your_app_id');
                Log::error('SHEIN_APP_SECRET=your_app_secret');
                Log::error('OR use:');
                Log::error('SHEIN_OPEN_KEY_ID=your_open_key_id');
                Log::error('SHEIN_SECRET_KEY=your_secret_key');

                // Also log to platform_debug.log for easier debugging
                file_put_contents(storage_path('logs/platform_debug.log'),
                    date('Y-m-d H:i:s')." - SHEIN ERROR: {$errorMsg}\n", FILE_APPEND);

                return false;
            }

            Log::info('✓ Shein credentials found - Using: '.(config('services.shein.open_key_id') ? 'SHEIN_OPEN_KEY_ID' : 'SHEIN_APP_ID'));

            // Check if product exists in your local DB/view
            $sheinProduct = \App\Models\SheinDataView::where('sku', $sku)
                ->orWhere('sku', strtoupper($sku))
                ->orWhere('sku', strtolower($sku))
                ->first();

            if (! $sheinProduct) {
                Log::error("SKU {$sku} not found in SheinDataView. Product may not be listed on Shein.");

                return false;
            }

            Log::info("Found Shein product for SKU: {$sku}");

            $sheinProductArray = $sheinProduct->toArray();
            Log::info("SheinDataView fields for SKU {$sku}: ".json_encode($sheinProductArray));

            $valueData = $sheinProduct->value ?? [];
            if (is_string($valueData)) {
                $valueData = json_decode($valueData, true) ?? [];
            }
            Log::info('SheinDataView value data: '.json_encode($valueData));

            $skuCode = $sheinProduct->sku_code
                ?? $sheinProduct->seller_sku
                ?? $sheinProduct->sellerSku
                ?? $valueData['skuCode']
                ?? $valueData['sellerSku']
                ?? $valueData['sku']
                ?? $sku;

            $spuCode = $sheinProduct->spu_code
                ?? $sheinProduct->spu_id
                ?? $sheinProduct->spuCode
                ?? $valueData['spuCode']
                ?? $valueData['spu_id']
                ?? $valueData['spu']
                ?? null;

            Log::info('Using SKU Code: '.$skuCode.', SPU Code: '.($spuCode ?? 'null'));

            sleep(2);

            $result = app(SheinApiService::class)->updateTitle($skuCode, $title, $spuCode);

            if (! empty($result['success'])) {
                Log::info("✓ Successfully updated Shein title for SKU: {$sku}");

                return true;
            }

            Log::error('✗ Shein update failed: '.($result['message'] ?? 'Unknown error'));

            return false;
        } catch (\Exception $e) {
            Log::error("✗ Exception updating Shein title for SKU {$sku}: ".$e->getMessage());
            Log::error('Stack trace: '.$e->getTraceAsString());

            return false;
        }
    }

    private function updateWayfairTitle($sku, $title)
    {
        try {
            Log::info("Starting Wayfair title update for SKU: {$sku}, Title: {$title}");

            // Get Wayfair credentials from env (similar to Amazon approach)
            $clientId = config('services.wayfair.client_id');
            $clientSecret = config('services.wayfair.client_secret');

            if (! $clientId || ! $clientSecret) {
                Log::warning('Wayfair credentials not configured');

                return false;
            }

            // Authenticate and get access token (similar to Amazon)
            $authResponse = \Illuminate\Support\Facades\Http::withoutVerifying()
                ->asForm()
                ->post('https://sso.auth.wayfair.com/oauth/token', [
                    'grant_type' => 'client_credentials',
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                ]);

            if (! $authResponse->successful()) {
                Log::error('Failed to authenticate with Wayfair API. Status: '.$authResponse->status());

                return false;
            }

            $accessToken = $authResponse->json('access_token');
            if (! $accessToken) {
                Log::error('Failed to get Wayfair access token');

                return false;
            }

            // Get supplier ID from env (if available)
            $supplierId = config('services.wayfair.supplier_id');

            // Use GraphQL mutation to update product name (Wayfair's direct API method)
            $graphqlMutation = <<<'GRAPHQL'
mutation UpdateProductName($inventory: [inventoryInput!]!) {
  inventory {
    save(
      inventory: $inventory,
      feed_kind: DIFFERENTIAL
    ) {
      handle
      submittedAt
      errors {
        key
        message
      }
    }
  }
}
GRAPHQL;

            // Build inventory input
            $inventoryInput = [
                [
                    'supplierPartNumber' => $sku,
                    'productNameAndOptions' => $title,
                ],
            ];

            // Add supplierId if available
            if ($supplierId) {
                $inventoryInput[0]['supplierId'] = $supplierId;
            }

            // Make GraphQL request (similar to Amazon's direct PATCH)
            $response = \Illuminate\Support\Facades\Http::withoutVerifying()
                ->withHeaders([
                    'Authorization' => 'Bearer '.$accessToken,
                    'Content-Type' => 'application/json',
                ])
                ->timeout(30)
                ->post('https://api.wayfair.com/v1/graphql', [
                    'query' => $graphqlMutation,
                    'variables' => [
                        'inventory' => $inventoryInput,
                    ],
                ]);

            // Check response (similar to Amazon's success check)
            if ($response->successful()) {
                $responseData = $response->json();

                // Check for GraphQL errors
                if (isset($responseData['errors']) && ! empty($responseData['errors'])) {
                    $errorMsg = $responseData['errors'][0]['message'] ?? 'Unknown error';
                    Log::error("✗ Failed to update Wayfair title for SKU {$sku}: ".$errorMsg);

                    // Provide helpful message for verification errors
                    if (strpos($errorMsg, 'not been verified') !== false || strpos($errorMsg, 'verification') !== false) {
                        Log::error('⚠️ Wayfair API Verification Required. Contact Wayfair support to enable product update permissions.');
                    }

                    return false;
                }

                // Check inventory save result
                $inventoryResult = $responseData['data']['inventory']['save'] ?? null;

                if ($inventoryResult) {
                    // Check for errors in the save result
                    $saveErrors = $inventoryResult['errors'] ?? [];
                    if (! empty($saveErrors)) {
                        $errorMsg = $saveErrors[0]['message'] ?? 'Unknown error';
                        Log::error("✗ Failed to update Wayfair title for SKU {$sku}: ".$errorMsg);

                        return false;
                    }

                    // Success - similar to Amazon's success check
                    if (isset($inventoryResult['handle']) || isset($inventoryResult['submittedAt'])) {
                        Log::info("✓ Successfully updated Wayfair title for SKU: {$sku}");

                        return true;
                    }
                }

                Log::error("✗ Failed to update Wayfair title for SKU {$sku}: Unexpected response structure");

                return false;
            } else {
                Log::error("✗ Failed to update Wayfair title for SKU {$sku}: ".$response->body());

                return false;
            }
        } catch (\Exception $e) {
            Log::error("✗ Exception updating Wayfair title for SKU {$sku}: ".$e->getMessage());

            return false;
        }
    }

    private function updateReverbTitle($sku, $title)
    {
        try {
            Log::info("Starting Reverb title update for SKU: {$sku}, Title: {$title}");

            $reverbToken = \App\Services\ReverbApiService::getReverbBearerToken();

            if (! $reverbToken) {
                Log::warning('Reverb token not configured: set REVERB_CLIENT_ID + REVERB_CLIENT_SECRET or REVERB_TOKEN');

                return false;
            }

            Log::info('✓ Reverb bearer token resolved');

            // Step 1: Get listing by SKU to find the listing ID
            $listingsUrl = 'https://api.reverb.com/api/my/listings';
            $listingsResponse = \Illuminate\Support\Facades\Http::withoutVerifying()
                ->withHeaders([
                    'Authorization' => 'Bearer '.$reverbToken,
                    'Accept' => 'application/hal+json',
                    'Accept-Version' => '3.0',
                    'Content-Type' => 'application/hal+json',
                ])
                ->timeout(30)
                ->get($listingsUrl, [
                    'sku' => $sku,
                    'state' => 'all', // Get all states (active, draft, etc.)
                ]);

            if (! $listingsResponse->successful()) {
                Log::error("Failed to fetch Reverb listings for SKU {$sku}. Status: ".$listingsResponse->status().', Body: '.$listingsResponse->body());

                return false;
            }

            $listingsData = $listingsResponse->json();
            $listings = $listingsData['listings'] ?? [];

            if (empty($listings)) {
                Log::warning("No Reverb listing found for SKU: {$sku}");

                return false;
            }

            // Find the listing with matching SKU (in case there are multiple)
            $listing = null;
            foreach ($listings as $item) {
                if (isset($item['sku']) && strtoupper(trim($item['sku'])) === strtoupper(trim($sku))) {
                    $listing = $item;
                    break;
                }
            }

            if (! $listing) {
                Log::warning("No matching Reverb listing found for SKU: {$sku}");

                return false;
            }

            $listingId = $listing['id'] ?? null;

            if (! $listingId) {
                Log::error("Reverb listing found but no ID available for SKU: {$sku}");

                return false;
            }

            Log::info("Found Reverb listing ID: {$listingId} for SKU: {$sku}");

            // Step 2: Update the listing title using PUT request
            $updateUrl = "https://api.reverb.com/api/listings/{$listingId}";

            // Rate limiting delay
            sleep(1);

            $updateResponse = \Illuminate\Support\Facades\Http::withoutVerifying()
                ->withHeaders([
                    'Authorization' => 'Bearer '.$reverbToken,
                    'Accept' => 'application/hal+json',
                    'Accept-Version' => '3.0',
                    'Content-Type' => 'application/hal+json',
                ])
                ->timeout(30)
                ->put($updateUrl, [
                    'title' => $title,
                ]);

            $status = $updateResponse->status();
            $body = $updateResponse->body();

            Log::info("Reverb API update response status: {$status}");
            Log::info("Reverb API update response body: {$body}");

            if ($updateResponse->successful()) {
                $responseData = $updateResponse->json();

                // Reverb API returns listing data nested under 'listing' key
                $listing = $responseData['listing'] ?? $responseData;

                // Check if title was updated successfully
                if (isset($listing['title'])) {
                    // Verify the title matches (or at least we got a listing back)
                    if ($listing['title'] === $title || isset($listing['id'])) {
                        Log::info("✓ Successfully updated Reverb title for SKU: {$sku}, Listing ID: {$listingId}");
                        Log::info('Updated title: '.$listing['title']);

                        return true;
                    }
                } elseif (isset($responseData['id'])) {
                    // If we got a listing object back directly, assume success
                    Log::info("✓ Successfully updated Reverb title for SKU: {$sku}, Listing ID: {$listingId}");

                    return true;
                } elseif (isset($responseData['message'])) {
                    // Sometimes Reverb returns a message indicating success
                    // Check if it's a success message (not an error)
                    $message = $responseData['message'] ?? '';
                    if (stripos($message, 'sold out') !== false || stripos($message, 'updated') !== false || stripos($message, 'success') !== false) {
                        // Even if message says "sold out", if we got 200 and listing data, it's a success
                        if (isset($responseData['listing']['id'])) {
                            Log::info("✓ Successfully updated Reverb title for SKU: {$sku}, Listing ID: {$listingId} (Message: {$message})");

                            return true;
                        }
                    }
                }

                Log::warning('Reverb update response structure unexpected: '.json_encode($responseData));

                return false;
            } else {
                Log::error("✗ HTTP failure updating Reverb title for SKU {$sku}. Status: {$status}, Body: {$body}");

                if ($status == 401) {
                    Log::error('Authentication failed (401). Check REVERB_TOKEN in .env file');
                } elseif ($status == 403) {
                    Log::error('Permission denied (403). Check API permissions in Reverb account');
                } elseif ($status == 404) {
                    Log::error("Listing not found (404). Listing ID: {$listingId}");
                } elseif ($status == 429) {
                    Log::error('Rate limited (429) - wait and retry');
                }

                return false;
            }
        } catch (\Exception $e) {
            Log::error("✗ Exception updating Reverb title for SKU {$sku}: ".$e->getMessage());
            Log::error('Stack trace: '.$e->getTraceAsString());

            return false;
        }
    }

    private function updateMacyTitle($sku, $newTitle)
    {
        try {
            $service = app(MacysApiService::class);
            $res = $service->updateTitle((string) $sku, (string) $newTitle);

            return (bool) ($res['success'] ?? false);
        } catch (\Throwable $e) {
            Log::error('❌ Macy push failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return false;
        }
    }

    private function updateFaireTitle($sku, $newTitle)
    {
        try {
            $service = app(FaireService::class);
            $res = $service->updateTitle((string) $sku, (string) $newTitle);
            if (($res['success'] ?? false) === true) {
                return true;
            }
            Log::warning('Faire service update failed, trying legacy flow', ['sku' => $sku, 'message' => $res['message'] ?? null]);
            Log::info("Starting Faire title update for SKU: {$sku}, New Title: {$newTitle}");

            // Get Faire credentials from .env
            $appId = config('services.faire.app_id');
            $appSecret = config('services.faire.app_secret');
            $redirectUrl = config('services.faire.redirect_url');

            // Try to get access token - first check for direct token, then try OAuth
            $token = config('services.faire.bearer_token') ?? config('services.faire.access_token') ?? config('services.faire.token');

            // If no direct token and we have OAuth credentials, try to get access token
            if (! $token && $appId && $appSecret) {
                Log::info('No direct token found, attempting to get access token via OAuth...');

                // Check if we have a refresh token or authorization code
                $refreshToken = config('services.faire.refresh_token');
                $authCode = config('services.faire.auth_code');

                if ($refreshToken) {
                    // Use refresh token to get new access token
                    try {
                        $tokenResponse = \Illuminate\Support\Facades\Http::withoutVerifying()
                            ->post('https://www.faire.com/api/external-api-oauth2/token', [
                                'applicationId' => $appId,
                                'applicationSecret' => $appSecret,
                                'grantType' => 'REFRESH_TOKEN',
                                'refreshToken' => $refreshToken,
                            ]);

                        if ($tokenResponse->successful()) {
                            $token = $tokenResponse->json('access_token');
                            if ($token) {
                                Log::info('✓ Successfully obtained Faire access token via OAuth refresh');
                            }
                        } else {
                            Log::warning('OAuth token refresh failed. Status: '.$tokenResponse->status().', Body: '.$tokenResponse->body());
                        }
                    } catch (\Exception $e) {
                        Log::warning('OAuth token refresh exception: '.$e->getMessage());
                    }
                } elseif ($authCode) {
                    // Use authorization code to get access token
                    try {
                        // Ensure redirectUrl has proper format
                        if ($redirectUrl && ! preg_match('/^https?:\/\//', $redirectUrl)) {
                            $redirectUrl = 'http://'.$redirectUrl;
                        }

                        $oauthPayload = [
                            'applicationId' => $appId,
                            'applicationSecret' => $appSecret,
                            'redirectUrl' => $redirectUrl,
                            'scope' => ['READ_PRODUCTS', 'WRITE_PRODUCTS'], // Required scope for product updates
                            'grantType' => 'AUTHORIZATION_CODE',
                            'authorizationCode' => $authCode,
                        ];

                        Log::info('Attempting OAuth token exchange with authorization code (code length: '.strlen($authCode).')');

                        $tokenResponse = \Illuminate\Support\Facades\Http::withoutVerifying()
                            ->post('https://www.faire.com/api/external-api-oauth2/token', $oauthPayload);

                        if ($tokenResponse->successful()) {
                            $token = $tokenResponse->json('access_token');
                            if ($token) {
                                Log::info('✓ Successfully obtained Faire access token via OAuth authorization code');
                            } else {
                                Log::warning('OAuth response successful but no access_token in response: '.$tokenResponse->body());
                            }
                        } else {
                            Log::warning('OAuth authorization code exchange failed. Status: '.$tokenResponse->status().', Body: '.$tokenResponse->body());
                            Log::warning('OAuth payload sent: '.json_encode(array_merge($oauthPayload, ['applicationSecret' => '***HIDDEN***', 'authorizationCode' => '***HIDDEN***'])));
                        }
                    } catch (\Exception $e) {
                        Log::warning('OAuth authorization code exchange exception: '.$e->getMessage());
                        Log::warning('Exception trace: '.$e->getTraceAsString());
                    }
                }
            }

            if (! $token) {
                Log::warning('Faire access token not available');
                Log::warning('Configured credentials: FAIRE_APP_ID='.($appId ? '✓' : '✗').', FAIRE_APP_SECRET='.($appSecret ? '✓' : '✗'));
                Log::warning('Please ensure you have either:');
                Log::warning('  - FAIRE_BEARER_TOKEN or FAIRE_ACCESS_TOKEN (direct token)');
                Log::warning('  - FAIRE_REFRESH_TOKEN (for OAuth refresh)');
                Log::warning('  - FAIRE_AUTH_CODE (for OAuth authorization code exchange)');

                return false;
            }

            Log::info('✓ Faire token found (length: '.strlen($token).' characters)');

            $baseUrl = 'https://www.faire.com/external-api/v2';

            // Try both header formats - Faire API may accept either
            $headerFormats = [
                [
                    'X-FAIRE-ACCESS-TOKEN' => $token,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ],
                [
                    'Authorization' => 'Bearer '.$token,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ],
            ];

            // Step 1: Try to get product ID from FaireDataView first (faster)
            $productId = null;
            $faireDataView = \App\Models\FaireDataView::where('sku', $sku)
                ->orWhere('sku', strtoupper($sku))
                ->orWhere('sku', strtolower($sku))
                ->first();

            if ($faireDataView && $faireDataView->value) {
                $value = is_array($faireDataView->value) ? $faireDataView->value : json_decode($faireDataView->value, true);
                if (is_array($value)) {
                    // Try common product ID field names
                    $productId = $value['id'] ?? $value['product_id'] ?? $value['productId'] ?? $value['product']['id'] ?? null;
                    if ($productId) {
                        Log::info("Found Faire product ID from FaireDataView: {$productId} for SKU: {$sku}");
                    }
                }
            }

            // Step 2: If no product ID from database, fetch from API with pagination
            if (! $productId) {
                Log::info('Product ID not found in FaireDataView, fetching from Faire API...');

                $limit = 50;
                $cursor = null;
                $found = false;
                $listSuccess = false;

                // Try both header formats for product listing
                foreach ($headerFormats as $headerIndex => $testHeaders) {
                    Log::info('Trying header format '.($headerIndex + 1).' for product list...');

                    do {
                        $query = ['limit' => $limit];
                        if ($cursor) {
                            $query['cursor'] = $cursor;
                        }

                        $listResponse = \Illuminate\Support\Facades\Http::withoutVerifying()
                            ->withHeaders($testHeaders)
                            ->timeout(30)
                            ->get("{$baseUrl}/products", $query);

                        if (! $listResponse->successful()) {
                            $status = $listResponse->status();
                            $body = $listResponse->body();

                            if ($status == 401 && $headerIndex == 0) {
                                // Try next header format if first one fails with 401
                                Log::warning('Product list failed with 401 using header format 1, trying format 2...');
                                break; // Break out of do-while, try next header format
                            }

                            Log::error("Product list failed. Status: {$status}, Body: {$body}");

                            if ($status == 401) {
                                Log::error('Authentication failed (401). Check Faire token in .env file - token may be invalid or expired');
                                Log::error('Verify token is valid in Faire Brand Portal > Settings > API');
                            } elseif ($status == 403) {
                                Log::error('Permission denied (403). Check API permissions in Faire Brand Portal');
                            }

                            if ($headerIndex == count($headerFormats) - 1) {
                                // Last header format failed, return false
                                return false;
                            }

                            continue; // Try next header format
                        }

                        $listSuccess = true;
                        $data = $listResponse->json();

                        foreach ($data['products'] ?? [] as $product) {
                            // Check product SKU
                            if (isset($product['sku']) && strtoupper(trim($product['sku'])) === strtoupper(trim($sku))) {
                                $productId = $product['id'];
                                $found = true;
                                break 3; // Found - break out of do-while, foreach, and header format loop
                            }

                            // Check variants for matching SKU
                            foreach ($product['variants'] ?? [] as $variant) {
                                if (($variant['sku'] ?? '') === $sku || strtoupper(trim($variant['sku'] ?? '')) === strtoupper(trim($sku))) {
                                    $productId = $product['id'];
                                    $found = true;
                                    break 4; // Found - break out of all loops
                                }
                            }
                        }

                        $cursor = $data['pagination']['next_cursor'] ?? null;
                    } while ($cursor && ! $found && $listSuccess);

                    if ($found || $listSuccess) {
                        break; // Found product or got successful response, stop trying header formats
                    }
                }

                if (! $productId) {
                    Log::error("No product found for SKU: {$sku} in Faire API");

                    return false;
                }

                Log::info("Found Faire Product ID from API: {$productId}");
            }

            // Step 3: First, get the full product to see its structure
            Log::info("Fetching Faire product details for ID: {$productId}");
            $currentProduct = null;
            $workingHeaders = null;

            // Try both header formats to get product details
            foreach ($headerFormats as $headerIndex => $testHeaders) {
                $getProductResponse = \Illuminate\Support\Facades\Http::withoutVerifying()
                    ->withHeaders($testHeaders)
                    ->timeout(30)
                    ->get("{$baseUrl}/products/{$productId}");

                if ($getProductResponse->successful()) {
                    $currentProduct = $getProductResponse->json();
                    $workingHeaders = $testHeaders; // Remember which header format worked
                    Log::info('Faire product structure: '.json_encode(array_keys($currentProduct ?? [])));
                    break; // Found working header format
                } else {
                    Log::warning('Could not fetch product details with header format '.($headerIndex + 1).', trying next...');
                }
            }

            if (! $currentProduct) {
                Log::warning('Could not fetch product details with any header format, proceeding with update anyway');
                $workingHeaders = $headerFormats[0]; // Use first header format as default
            }

            // Step 4: Update product name (title) - try multiple payload formats
            // Rate limiting delay
            sleep(1);

            Log::info("Updating Faire product ID: {$productId} with title: {$newTitle}");

            // Try different payload formats and methods
            $updateAttempts = [
                [
                    'method' => 'PATCH',
                    'payload' => ['name' => $newTitle],
                    'description' => 'PATCH with name only',
                ],
                [
                    'method' => 'PATCH',
                    'payload' => [
                        'name' => $newTitle,
                        'short_description' => $newTitle,
                    ],
                    'description' => 'PATCH with name and short_description',
                ],
                [
                    'method' => 'PUT',
                    'payload' => ['name' => $newTitle],
                    'description' => 'PUT with name only',
                ],
            ];

            // If we have the current product and it has variants, try updating variants too
            if ($currentProduct && isset($currentProduct['variants']) && is_array($currentProduct['variants'])) {
                $variantUpdates = [];
                foreach ($currentProduct['variants'] as $variant) {
                    if (isset($variant['id'])) {
                        $variantUpdates[] = [
                            'id' => $variant['id'],
                            'name' => $newTitle,
                        ];
                    }
                }
                if (! empty($variantUpdates)) {
                    $updateAttempts[] = [
                        'method' => 'PATCH',
                        'payload' => [
                            'name' => $newTitle,
                            'variants' => $variantUpdates,
                        ],
                        'description' => 'PATCH with name and variant updates',
                    ];
                }
            }

            // Also try updating variants directly if product has variants
            if ($currentProduct && isset($currentProduct['variants']) && is_array($currentProduct['variants'])) {
                foreach ($currentProduct['variants'] as $variant) {
                    if (isset($variant['id']) && isset($variant['sku']) &&
                        (strtoupper(trim($variant['sku'])) === strtoupper(trim($sku)))) {
                        // Found matching variant, try updating it directly
                        $variantId = $variant['id'];
                        $updateAttempts[] = [
                            'method' => 'PATCH',
                            'payload' => ['name' => $newTitle],
                            'description' => "PATCH variant {$variantId} name directly",
                            'is_variant' => true,
                            'variant_id' => $variantId,
                        ];
                        Log::info("Found matching variant ID: {$variantId} for SKU: {$sku}");
                    }
                }
            }

            $lastError = null;
            foreach ($updateAttempts as $attempt) {
                Log::info("Trying Faire update: {$attempt['description']}");

                // Try both header formats for each update attempt
                $updateSuccess = false;
                foreach ($headerFormats as $headerIndex => $testHeaders) {
                    $httpClient = \Illuminate\Support\Facades\Http::withoutVerifying()
                        ->withHeaders($testHeaders)
                        ->timeout(30);

                    // Determine endpoint - variant or product
                    if (isset($attempt['is_variant']) && $attempt['is_variant']) {
                        $endpoint = "{$baseUrl}/products/{$productId}/variants/{$attempt['variant_id']}";
                    } else {
                        $endpoint = "{$baseUrl}/products/{$productId}";
                    }

                    if ($attempt['method'] === 'PUT') {
                        $updateResponse = $httpClient->put($endpoint, $attempt['payload']);
                    } else {
                        $updateResponse = $httpClient->patch($endpoint, $attempt['payload']);
                    }

                    $status = $updateResponse->status();
                    $body = $updateResponse->body();

                    Log::info("Faire update status: {$status} (method: {$attempt['method']}, header format: ".($headerIndex + 1).", endpoint: {$endpoint})");
                    Log::info("Faire update body: {$body}");

                    if ($updateResponse->successful()) {
                        $responseData = $updateResponse->json();

                        // Check if title was updated successfully
                        if (isset($responseData['name']) && $responseData['name'] === $newTitle) {
                            Log::info("✓ Successfully updated Faire title for SKU: {$sku}, Product ID: {$productId} using {$attempt['description']} with header format ".($headerIndex + 1));

                            return true;
                        } elseif (isset($responseData['id'])) {
                            // If we got a product/variant object back, assume success
                            Log::info("✓ Successfully updated Faire title for SKU: {$sku}, Product ID: {$productId} using {$attempt['description']} with header format ".($headerIndex + 1));

                            return true;
                        } else {
                            // Still consider it successful if status was 200/204
                            if ($status == 200 || $status == 204) {
                                Log::info("✓ Faire update returned {$status} - assuming success with header format ".($headerIndex + 1));

                                return true;
                            }
                        }
                        $updateSuccess = true; // Got successful response, stop trying other header formats
                        break;
                    } else {
                        $lastError = [
                            'status' => $status,
                            'body' => $body,
                            'method' => $attempt['method'],
                            'description' => $attempt['description'],
                            'header_format' => $headerIndex + 1,
                            'endpoint' => $endpoint,
                        ];

                        // If 401 with first header format, try second
                        if ($status == 401 && $headerIndex == 0) {
                            Log::warning('Faire update failed with 401 using header format 1, trying format 2...');

                            continue; // Try next header format
                        }

                        // If it's a 400 error, try next method/header combination
                        if ($status == 400) {
                            Log::warning("Faire update failed with 400 using {$attempt['description']} with header format ".($headerIndex + 1));
                            if ($headerIndex == count($headerFormats) - 1) {
                                // Last header format, try next method
                                break; // Break out of header format loop, continue to next attempt
                            }

                            continue; // Try next header format
                        }

                        // For other errors, log but continue
                        Log::warning("Faire update failed with {$status} using {$attempt['description']} with header format ".($headerIndex + 1));

                        if ($headerIndex == count($headerFormats) - 1) {
                            // Last header format failed, move to next attempt
                            break;
                        }
                    }
                }

                if ($updateSuccess) {
                    break; // Success, stop trying other attempts
                }

                // Small delay between attempts
                sleep(1);
            }

            // If we get here, all attempts failed
            if ($lastError) {
                Log::error("✗ All Faire update attempts failed. Last error - Status: {$lastError['status']}, Method: {$lastError['method']}, Body: {$lastError['body']}");

                if ($lastError['status'] == 401) {
                    Log::error('Authentication failed (401). Check Faire token in .env file - token may be invalid or expired');
                    Log::error('Try regenerating token in Faire Brand Portal > Settings > API');
                } elseif ($lastError['status'] == 403) {
                    Log::error('Permission denied (403). Check API permissions in Faire Brand Portal - ensure product update permissions are enabled');
                } elseif ($lastError['status'] == 404) {
                    Log::error("Product not found (404). Product ID: {$productId} may not exist or be accessible");
                } elseif ($lastError['status'] == 400) {
                    Log::error('Bad request (400). The API may require additional fields or a different payload format');
                    Log::error("Response: {$lastError['body']}");
                } elseif ($lastError['status'] == 429) {
                    Log::error('Rate limited (429) - wait and retry');
                }
            }

            return false;

        } catch (\Exception $e) {
            Log::error("✗ Exception updating Faire title for SKU {$sku}: ".$e->getMessage());
            Log::error('Stack trace: '.$e->getTraceAsString());

            return false;
        }
    }

    private function updateAliexpressTitle($sku, $newTitle, $language = 'en')
    {
        try {
            Log::info("Starting AliExpress title update for SKU: {$sku}, Title: {$newTitle}");

            $appKey = config('services.aliexpress.app_key');
            $appSecret = config('services.aliexpress.app_secret');
            $accessToken = config('services.aliexpress.access_token');

            if (! $appKey || ! $appSecret || ! $accessToken) {
                Log::warning('AliExpress credentials missing in .env');
                Log::warning('Required: ALIEXPRESS_APP_KEY, ALIEXPRESS_APP_SECRET, and ALIEXPRESS_ACCESS_TOKEN');

                return false;
            }

            Log::info('✓ AliExpress credentials found (access token length: '.strlen($accessToken).' characters)');

            // Step 1: Try to get product_id from database first (faster)
            $productId = null;

            $aliexpressDataView = \App\Models\AliexpressDataView::where('sku', $sku)
                ->orWhere('sku', strtoupper($sku))
                ->orWhere('sku', strtolower($sku))
                ->first();

            if ($aliexpressDataView && $aliexpressDataView->value) {
                $value = is_array($aliexpressDataView->value) ? $aliexpressDataView->value : json_decode($aliexpressDataView->value, true);
                if (is_array($value)) {
                    $productId = $value['product_id'] ?? $value['productId'] ?? $value['id'] ?? null;
                    if ($productId) {
                        Log::info("Found AliExpress product ID from AliexpressDataView: {$productId} for SKU: {$sku}");
                    }
                }
            }

            // Step 2: If no product ID from database, we need it to update
            if (! $productId) {
                Log::error("Product ID not found for SKU: {$sku} in AliexpressDataView");
                Log::error('AliExpress API requires product_id to update title. Please ensure product is synced to AliexpressDataView.');

                return false;
            }

            Log::info("Found AliExpress product_id: {$productId}");

            // Step 3: Update product title using Aliexpress Open Platform API
            // Using aliexpress.solution.product.edit method
            $baseUrl = 'https://api-sg.aliexpress.com/sync';
            $timestamp = round(microtime(true) * 1000); // milliseconds

            $updateParams = [
                'app_key' => $appKey,
                'timestamp' => $timestamp,
                'access_token' => $accessToken,
                'sign_method' => 'sha256',
                'method' => 'aliexpress.solution.product.edit',
                'product_id' => $productId,
                'subject' => $newTitle, // Product title field in Aliexpress
            ];

            // Generate signature (Aliexpress requires signature)
            $paramsForSign = $updateParams;
            unset($paramsForSign['sign']); // Remove sign if exists
            ksort($paramsForSign);

            $signStr = $appSecret;
            foreach ($paramsForSign as $key => $val) {
                if ($val !== null && $val !== '') {
                    $signStr .= $key.$val;
                }
            }
            $signStr .= $appSecret;

            $signature = strtoupper(hash_hmac('sha256', $signStr, $appSecret));
            $updateParams['sign'] = $signature;

            // Rate limiting delay
            sleep(1);

            Log::info("Updating AliExpress product ID: {$productId} with title: {$newTitle}");

            $updateResponse = \Illuminate\Support\Facades\Http::withoutVerifying()
                ->asForm()
                ->timeout(30)
                ->post($baseUrl, $updateParams);

            $status = $updateResponse->status();
            $body = $updateResponse->body();

            Log::info("AliExpress update status: {$status}");
            Log::info("AliExpress update body: {$body}");

            if ($updateResponse->successful()) {
                $responseData = $updateResponse->json();

                // Check response structure (Aliexpress API response format)
                if (isset($responseData['aliexpress_solution_product_edit_response'])) {
                    $result = $responseData['aliexpress_solution_product_edit_response'];
                    if (isset($result['result']) && isset($result['result']['success']) && $result['result']['success'] == true) {
                        Log::info("✓ Successfully updated AliExpress title for SKU: {$sku}, Product ID: {$productId}");

                        return true;
                    } else {
                        $errorMsg = $result['result']['error_message'] ?? $result['result']['error_msg'] ?? 'Unknown error';
                        Log::error("✗ AliExpress update failed: {$errorMsg}");

                        return false;
                    }
                } elseif (isset($responseData['error_response'])) {
                    $error = $responseData['error_response'];
                    $errorMsg = $error['msg'] ?? $error['message'] ?? 'Unknown error';
                    $errorCode = $error['code'] ?? 'N/A';
                    Log::error("✗ AliExpress API error [{$errorCode}]: {$errorMsg}");

                    return false;
                } elseif (strpos($body, '"success":true') !== false || strpos($body, '"success": true') !== false) {
                    Log::info("✓ Successfully updated AliExpress title for SKU: {$sku}, Product ID: {$productId}");

                    return true;
                } else {
                    Log::error('✗ Update failed - unexpected response structure. Response: '.json_encode($responseData));

                    return false;
                }
            } else {
                Log::error("✗ AliExpress update failed. Status: {$status}, Body: {$body}");

                if ($status == 401) {
                    Log::error('Authentication failed (401). Check ALIEXPRESS_ACCESS_TOKEN - may be invalid or expired');
                } elseif ($status == 403) {
                    Log::error('Permission denied (403). Check API permissions in AliExpress Open Platform');
                } elseif ($status == 400) {
                    Log::error('Bad request (400). Check request parameters and signature');
                }

                return false;
            }

        } catch (\Exception $e) {
            Log::error("✗ Exception updating AliExpress title for SKU {$sku}: ".$e->getMessage());
            Log::error('Stack trace: '.$e->getTraceAsString());

            return false;
        }
    }

    private function updateTiktokTitle($sku, $newTitle)
    {
        try {
            $service = app(TikTokShopService::class);
            if (! $service->isAuthenticated()) {
                $accessToken = (string) config('services.tiktok.access_token');
                if ($accessToken === '') {
                    Log::warning('TikTok credentials missing in .env');

                    return false;
                }
                $service->setTokens($accessToken, config('services.tiktok.refresh_token'));
            }

            $result = $service->updateTitle((string) $sku, (string) $newTitle);
            if (! empty($result['success'])) {
                return true;
            }

            Log::error('TikTok title update failed for SKU '.$sku.': '.($result['message'] ?? 'unknown'));

            return false;
        } catch (\Exception $e) {
            Log::error("✗ Exception updating TikTok title for SKU {$sku}: ".$e->getMessage());

            return false;
        }
    }

    private function updateDobaTitle($sku, $title)
    {
        try {
            // Try DobaApiService (OpenAPI) first
            $service = app(\App\Services\DobaApiService::class);
            if ($service->updateTitle($sku, $title)) {
                return true;
            }

            // Fallback to legacy api.doba.com implementation (OpenAPI endpoints returned 404)
            Log::info('Doba: trying legacy api.doba.com/v1/products/update', ['sku' => $sku]);
            $publicKey = config('services.doba.public_key');
            $privateKey = config('services.doba.private_key');
            $appKey = config('services.doba.app_key');

            if (! $publicKey || ! $privateKey || ! $appKey) {
                Log::warning('Doba credentials not configured in .env file');

                return false;
            }

            Log::info('✓ Doba credentials found');

            // Try to find Doba product by SKU
            $dobaProduct = \App\Models\DobaDataView::where('sku', $sku)
                ->orWhere('sku', strtoupper($sku))
                ->orWhere('sku', strtolower($sku))
                ->first();

            // Use doba_product_id if found, otherwise use SKU as fallback
            $dobaProductId = $dobaProduct && isset($dobaProduct->doba_product_id)
                ? $dobaProduct->doba_product_id
                : $sku;

            if ($dobaProduct) {
                Log::info("Found Doba Product ID: {$dobaProductId} for SKU: {$sku}");
            } else {
                Log::info("SKU not found in DobaDataView, using SKU as product identifier: {$dobaProductId}");
            }

            // Doba API uses RSA signature authentication
            $timestamp = time();
            $nonce = uniqid();

            // Format private key for OpenSSL (convert from string to PEM format if needed)
            $privateKeyFormatted = $privateKey;
            if (strpos($privateKey, '-----BEGIN') === false) {
                // If key doesn't have PEM headers, add them
                $privateKeyFormatted = "-----BEGIN PRIVATE KEY-----\n".
                    chunk_split($privateKey, 64, "\n").
                    '-----END PRIVATE KEY-----';
            }

            // Get the key resource
            $keyResource = openssl_pkey_get_private($privateKeyFormatted);

            if (! $keyResource) {
                Log::error('Failed to load Doba private key. OpenSSL error: '.openssl_error_string());

                return false;
            }

            // Build request data
            $requestData = [
                'product_id' => $dobaProductId,
                'title' => $title,
                'app_key' => $appKey,
                'timestamp' => $timestamp,
                'nonce' => $nonce,
            ];

            // Sort parameters for signature
            ksort($requestData);
            $signString = http_build_query($requestData);

            // Generate RSA signature
            $signature = '';
            $signResult = openssl_sign($signString, $signature, $keyResource, OPENSSL_ALGO_SHA256);

            if (! $signResult) {
                Log::error('Failed to sign Doba request. OpenSSL error: '.openssl_error_string());
                openssl_free_key($keyResource);

                return false;
            }

            $signBase64 = base64_encode($signature);
            openssl_free_key($keyResource);

            Log::info("Doba API call - Product ID: {$dobaProductId}");

            sleep(2); // Rate limiting

            // Doba API endpoint
            $apiUrl = 'https://api.doba.com/v1/products/update';

            $response = \Illuminate\Support\Facades\Http::withHeaders([
                'Content-Type' => 'application/json',
                'X-Doba-App-Key' => $appKey,
                'X-Doba-Timestamp' => $timestamp,
                'X-Doba-Nonce' => $nonce,
                'X-Doba-Signature' => $signBase64,
            ])
                ->timeout(30)
                ->post($apiUrl, [
                    'product_id' => $dobaProductId,
                    'title' => $title,
                ]);

            $status = $response->status();
            $body = $response->body();

            Log::info('Doba API response status: '.$status);
            Log::info('Doba API response body: '.$body);

            if ($response->successful()) {
                $responseData = $response->json();

                if (isset($responseData['success']) && $responseData['success'] === true) {
                    Log::info('✅ Push to Doba - Success', ['sku' => $sku]);

                    return true;
                } elseif (isset($responseData['status']) && $responseData['status'] === 'success') {
                    Log::info('✅ Push to Doba - Success', ['sku' => $sku]);

                    return true;
                } else {
                    $errorMsg = $responseData['message'] ?? $responseData['error'] ?? 'Unknown error';
                    Log::error('❌ Push to Doba - Failed', ['sku' => $sku, 'error' => $errorMsg]);
                    Log::error('Full response: '.json_encode($responseData));

                    return false;
                }
            } else {
                $errMsg = "Status: {$status}, Error: {$body}";
                Log::error('❌ Push to Doba - Failed', ['sku' => $sku, 'error' => $errMsg]);

                if ($status == 401) {
                    Log::error('Authentication failed. Check Doba credentials in .env');
                } elseif ($status == 403) {
                    Log::error('Permission denied. Verify your Doba account has product update permissions');
                } elseif ($status == 404) {
                    Log::error('Product not found or API endpoint incorrect');
                    Log::error("Current endpoint: {$apiUrl}");
                }

                return false;
            }
        } catch (\Exception $e) {
            Log::error('❌ Push to Doba - Failed', ['sku' => $sku, 'error' => $e->getMessage()]);
            Log::error('Stack trace: '.$e->getTraceAsString());

            return false;
        }
    }

    public function saveBulletData(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'bullet1' => 'nullable|string',
                'bullet2' => 'nullable|string',
                'bullet3' => 'nullable|string',
                'bullet4' => 'nullable|string',
                'bullet5' => 'nullable|string',
            ]);

            $product = ProductMaster::where('sku', $validated['sku'])->first();

            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found.',
                ], 404);
            }

            $product->bullet1 = ShopifyBulletPointsFormatter::cleanBulletLine((string) ($validated['bullet1'] ?? ''));
            $product->bullet2 = ShopifyBulletPointsFormatter::cleanBulletLine((string) ($validated['bullet2'] ?? ''));
            $product->bullet3 = ShopifyBulletPointsFormatter::cleanBulletLine((string) ($validated['bullet3'] ?? ''));
            $product->bullet4 = ShopifyBulletPointsFormatter::cleanBulletLine((string) ($validated['bullet4'] ?? ''));
            $product->bullet5 = ShopifyBulletPointsFormatter::cleanBulletLine((string) ($validated['bullet5'] ?? ''));
            $product->save();

            return response()->json([
                'success' => true,
                'message' => 'Bullet points saved successfully.',
            ]);
        } catch (\Exception $e) {
            Log::error('Error saving bullet data: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to save bullet data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function saveDescriptionData(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'product_description' => 'nullable|string',
                'description_1500' => 'nullable|string',
                'description_1000' => 'nullable|string',
                'description_800' => 'nullable|string',
                'description_600' => 'nullable|string',
                'description_html' => 'nullable|string',
            ]);

            $product = ProductMaster::where('sku', $validated['sku'])->first();

            if (! $product) {
                Log::warning('DescriptionMaster: save skipped, product not found', ['sku' => $validated['sku']]);

                return response()->json([
                    'success' => false,
                    'message' => 'Product not found.',
                ], 404);
            }

            foreach (['description_1500', 'description_1000', 'description_800', 'description_600'] as $col) {
                if (array_key_exists($col, $validated)) {
                    $product->{$col} = $validated[$col];
                }
            }
            if (array_key_exists('description_html', $validated) && \Illuminate\Support\Facades\Schema::hasColumn('product_master', 'description_html')) {
                $product->description_html = $validated['description_html'];
            }
            if (array_key_exists('description_1500', $validated)) {
                $product->product_description = $validated['description_1500'];
            } elseif (array_key_exists('product_description', $validated)) {
                $product->product_description = $validated['product_description'];
            }

            $product->save();

            return response()->json([
                'success' => true,
                'message' => 'Product descriptions saved successfully.',
            ]);
        } catch (\Exception $e) {
            Log::error('saveDescriptionData failed', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to save description data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function saveFeaturesData(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'feature1' => 'nullable|string|max:100',
                'feature2' => 'nullable|string|max:100',
                'feature3' => 'nullable|string|max:100',
                'feature4' => 'nullable|string|max:100',
            ]);

            $product = ProductMaster::where('sku', $validated['sku'])->first();

            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found.',
                ], 404);
            }

            $product->feature1 = $validated['feature1'];
            $product->feature2 = $validated['feature2'];
            $product->feature3 = $validated['feature3'];
            $product->feature4 = $validated['feature4'];
            $product->save();

            return response()->json([
                'success' => true,
                'message' => 'Features saved successfully.',
            ]);
        } catch (\Exception $e) {
            Log::error('Error saving features data: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to save features data: '.$e->getMessage(),
            ], 500);
        }
    }

    // AI Title Generator Methods

    public function aiTitleManager()
    {
        return view('product-master.ai-title-manager');
    }

    public function getAiTitleData(Request $request)
    {
        $products = DB::table('product_master')
            ->select('id', 'parent', 'sku', 'values')
            ->orderBy('id', 'asc')
            ->get();

        $data = [];

        foreach ($products as $product) {
            // Decode JSON values
            $values = json_decode($product->values, true);
            $imagePath = $values['image_path'] ?? null;

            // Get all marketplace data for this SKU
            $marketplaces = $this->getMarketplaceData($product->sku, $product->parent);

            if (! empty($marketplaces)) {
                // Group all marketplaces for single SKU
                $data[] = [
                    'id' => $product->id,
                    'product_id' => $product->id,
                    'parent' => $product->parent,
                    'sku' => $product->sku,
                    'img' => $imagePath,
                    'marketplaces' => $marketplaces, // All marketplace data
                ];
            }
        }

        return response()->json($data);
    }

    private function getMarketplaceData($sku, $parent)
    {
        $marketplaces = [];
        $searchSku = $sku ?: $parent;

        if (! $searchSku) {
            return $marketplaces;
        }

        // Amazon
        $amazon = DB::table('amazon_datsheets')
            ->where('sku', $searchSku)
            ->first(['amazon_title', 'amazon_link', 'asin']);
        if ($amazon) {
            $marketplaces['amazon'] = [
                'title' => $amazon->amazon_title,
                'link' => $amazon->amazon_link,
                'item_id' => $amazon->asin,
            ];
        }

        // eBay
        $ebay = DB::table('ebay_metrics')
            ->where('sku', $searchSku)
            ->first(['ebay_title', 'ebay_link', 'item_id']);
        if ($ebay) {
            $marketplaces['ebay'] = [
                'title' => $ebay->ebay_title,
                'link' => $ebay->ebay_link,
                'item_id' => $ebay->item_id,
            ];
        }

        // eBay2
        $ebay2 = DB::table('ebay_2_metrics')
            ->where('sku', $searchSku)
            ->first(['ebay_title', 'ebay_link', 'item_id']);
        if ($ebay2) {
            $marketplaces['ebay2'] = [
                'title' => $ebay2->ebay_title,
                'link' => $ebay2->ebay_link,
                'item_id' => $ebay2->item_id,
            ];
        }

        // eBay3
        $ebay3 = DB::table('ebay_3_metrics')
            ->where('sku', $searchSku)
            ->first(['ebay_title', 'ebay_link', 'item_id']);
        if ($ebay3) {
            $marketplaces['ebay3'] = [
                'title' => $ebay3->ebay_title,
                'link' => $ebay3->ebay_link,
                'item_id' => $ebay3->item_id,
            ];
        }

        // Shopify
        $shopify = DB::table('shopify_skus')
            ->where('sku', $searchSku)
            ->first(['product_title', 'product_link', 'variant_id']);
        if ($shopify) {
            $marketplaces['shopify'] = [
                'title' => $shopify->product_title,
                'link' => $shopify->product_link,
                'item_id' => $shopify->variant_id,
            ];
        }

        return $marketplaces;
    }

    public function generateAiTitle(Request $request)
    {
        try {
            $validated = $request->validate([
                'marketplace' => 'required|string',
                'description' => 'required|string',
                'keywords' => 'nullable|string',
                'current_title' => 'nullable|string',
                'mode' => 'required|in:generate,improve',
            ]);

            $marketplace = $validated['marketplace'];
            $description = $validated['description'];
            $keywords = $validated['keywords'] ?? '';
            $currentTitle = $validated['current_title'] ?? '';
            $mode = $validated['mode'];

            $maxChars = MarketplaceCharacterLimits::titleLimit($marketplace);

            $title = $mode === 'improve'
                ? $this->improveTitle($marketplace, $description, $keywords, $currentTitle, $maxChars)
                : $this->generateTitle($marketplace, $description, $keywords, $maxChars);

            if ($title === null) {
                Log::error('AI title generation returned null', [
                    'marketplace' => $marketplace,
                    'mode' => $mode,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Temporary issue, please retry. Check logs for details.',
                ], 500);
            }

            $scoreData = $this->calculateTitleScore($title, $keywords, $maxChars);
            $titleLength = strlen($title);

            return response()->json([
                'success' => true,
                'title' => $title,
                'characters' => $titleLength,
                'max_chars' => $maxChars,
                'remaining' => $maxChars - $titleLength,
                'score' => $scoreData['score'],
                'seo_keywords' => $scoreData['seo_keywords'],
                'improvements_needed' => $scoreData['improvements_needed'],
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::error('Validation error in generateAiTitle', ['errors' => $e->errors()]);

            return response()->json([
                'success' => false,
                'message' => 'Validation error: '.json_encode($e->errors()),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Exception in generateAiTitle', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Server error: '.$e->getMessage(),
            ], 500);
        }
    }

    private function generateTitle($marketplace, $description, $keywords, $maxChars)
    {
        $prompt = "Create a HIGHLY SEO-OPTIMIZED product title for {$marketplace}.

CURRENT TITLE: {$description}

STRICT RULES:
1. MAX {$maxChars} characters - DO NOT EXCEED
2. NO duplicate words/brands
3. START with brand name ONCE only
4. USE commas (,) to separate features
5. USE pipe (|) or dash (-) for main sections
6. INCLUDE: Brand, Type, Size, Key Features, Benefits
7. ADD power words: Premium, Professional, Heavy-Duty, High-Quality
8. FRONT-LOAD most searchable keywords
9. NO filler words: the, a, an, with, for, of

PERFECT STRUCTURE:
[Brand] [Product Type], [Size/Spec], [Key Feature 1], [Key Feature 2] | [Use Case/Benefit]

REAL EXAMPLES:

Bad: Core 5 5 Core Microphone Stand w Boom
Good: 5 Core Microphone Stand Set, Dual 63\" Adjustable Tripod, Floor Standing with Boom Arm | Professional Studio Recording Equipment

Bad: Speaker Bluetooth Wireless Portable
Good: Premium Bluetooth Speaker, 20W Portable Wireless, IPX7 Waterproof, 12Hr Battery | Deep Bass Home/Outdoor Audio

Bad: Camera Mount Universal Tripod Adapter
Good: Universal Camera Mount Adapter, 1/4\"-3/8\" Tripod Thread, Heavy-Duty Aluminum | DSLR/GoPro/Smartphone Compatible

CREATE NEW TITLE:
Return ONLY the optimized title (no quotes, no explanation).";

        // Try Claude first (working API key)
        if (config('services.claude.key')) {
            $title = $this->callClaudeAI($prompt, $maxChars);
            if ($title) {
                return $title;
            }
        }

        // Try OpenAI
        if (config('services.openai.key')) {
            $title = $this->callOpenAI($prompt, $maxChars);
            if ($title) {
                return $title;
            }
        }

        // Use fallback if both fail
        return $this->generateFallbackTitle($description, $keywords, $maxChars);
    }

    private function generateFallbackTitle($description, $keywords, $maxChars)
    {
        Log::warning('Using fallback title generation (API not available)');

        // Extract key information from description
        $words = explode(' ', $description);

        // Power words to add variety
        $powerWords = ['Premium', 'Professional', 'Heavy Duty', 'High Quality', 'Universal', 'Adjustable', 'Portable'];
        $randomPowerWord = $powerWords[array_rand($powerWords)];

        // Rearrange and optimize
        $brand = '';
        $productType = '';
        $features = [];

        // Extract brand (usually first 1-2 words or words with "Core" in them)
        foreach ($words as $word) {
            if (stripos($word, 'Core') !== false) {
                $brand = $word.' '.($words[0] ?? '');
                break;
            }
        }

        // Build optimized title with variation
        $variations = [
            "{$brand} {$randomPowerWord} {$description}",
            "{$brand} {$description} | {$randomPowerWord} Quality",
            "{$randomPowerWord} {$description} - {$brand}",
        ];

        $title = $variations[array_rand($variations)];

        // Add keywords if not present
        $keywordList = array_filter(array_map('trim', explode(',', $keywords)));
        foreach ($keywordList as $keyword) {
            if (stripos($title, $keyword) === false && strlen($title) + strlen($keyword) < $maxChars - 3) {
                $title .= ' '.ucwords($keyword);
            }
        }

        // Trim to max length
        if (strlen($title) > $maxChars) {
            $title = substr($title, 0, $maxChars);
            $lastSpace = strrpos($title, ' ');
            if ($lastSpace !== false) {
                $title = substr($title, 0, $lastSpace);
            }
        }

        return trim($title);
    }

    private function improveTitle($marketplace, $description, $keywords, $currentTitle, $maxChars)
    {
        $prompt = "You are an expert {$marketplace} SEO specialist. SIGNIFICANTLY improve this product title.

Current title: {$currentTitle}
Original description: {$description}
Target keywords: {$keywords}

IMPROVEMENT GOALS:
1. Make it MORE SEO-friendly (higher search ranking)
2. Add missing high-value keywords
3. Improve keyword positioning (most important first)
4. Make it more compelling to buyers
5. Add specific details (measurements, materials, features)
6. Use power words and benefits
7. Remove redundant words
8. Better structure with | or - separators
9. Stay within {$maxChars} characters (STRICT)

MAKE SIGNIFICANT CHANGES - don't just trim or rearrange.
Add value, improve clarity, boost searchability.

Return ONLY the dramatically improved title without quotes.";

        // Try Claude first (working API key)
        if (config('services.claude.key')) {
            $title = $this->callClaudeAI($prompt, $maxChars);
            if ($title) {
                return $title;
            }
        }

        // Try OpenAI
        if (config('services.openai.key')) {
            $title = $this->callOpenAI($prompt, $maxChars);
            if ($title) {
                return $title;
            }
        }

        // Use fallback if both fail
        return $this->generateFallbackTitle($description, $keywords, $maxChars);
    }

    private function callClaudeAI($prompt, $maxChars)
    {
        $apiKey = config('services.claude.key');
        if (! $apiKey) {
            return null;
        }

        Log::info('Calling Claude AI', ['model' => 'claude-3-5-sonnet']);

        try {
            $response = Http::timeout(60)
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => '2023-06-01',
                    'content-type' => 'application/json',
                ])
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => 'claude-sonnet-4-20250514',
                    'max_tokens' => 1024,
                    'messages' => [
                        [
                            'role' => 'user',
                            'content' => $prompt,
                        ],
                    ],
                ]);

            if ($response->successful()) {
                $responseData = $response->json();
                $title = trim($responseData['content'][0]['text'] ?? '');
                $title = trim($title, '"\'');

                // Remove any explanatory text
                $lines = explode("\n", $title);
                $title = trim($lines[0]);

                if (strlen($title) > $maxChars) {
                    $title = substr($title, 0, $maxChars);
                    $lastSpace = strrpos($title, ' ');
                    if ($lastSpace !== false && $lastSpace > $maxChars * 0.8) {
                        $title = substr($title, 0, $lastSpace);
                    }
                }

                Log::info('✓ Claude AI title generated', ['length' => strlen($title), 'title' => $title]);

                return $title;
            }

            Log::error('Claude API Error', ['status' => $response->status(), 'body' => $response->body()]);

            return null;

        } catch (\Exception $e) {
            Log::error('Claude API Exception', ['message' => $e->getMessage()]);

            return null;
        }
    }

    private function callOpenAI($prompt, $maxChars)
    {
        $apiKey = config('services.openai.key');
        if (! $apiKey) {
            Log::warning('OpenAI API key not configured - using fallback');

            return null;
        }

        Log::info('Calling OpenAI API', ['model' => 'gpt-4o']);

        $maxRetries = 3;
        $attempt = 0;

        while ($attempt < $maxRetries) {
            $attempt++;

            try {
                $response = Http::timeout(60)
                    ->withHeaders(OpenAiRequest::authHeaders())
                    ->post('https://api.openai.com/v1/chat/completions', [
                        'model' => 'gpt-4o',
                        'messages' => [
                            [
                                'role' => 'system',
                                'content' => 'You are an expert at writing SEO-optimized product titles for e-commerce marketplaces. Create compelling, keyword-rich titles that rank well in search. Always follow character limits strictly and return ONLY the title text without any quotes or extra text.',
                            ],
                            [
                                'role' => 'user',
                                'content' => $prompt,
                            ],
                        ],
                        'max_tokens' => 200,
                        'temperature' => 0.8,
                    ]);

                if ($response->successful()) {
                    $responseData = $response->json();
                    $title = trim($responseData['choices'][0]['message']['content'] ?? '');
                    $title = trim($title, '"\'');

                    // Remove any explanatory text (sometimes AI adds context)
                    $lines = explode("\n", $title);
                    $title = trim($lines[0]);

                    if (strlen($title) > $maxChars) {
                        $title = substr($title, 0, $maxChars);
                        $lastSpace = strrpos($title, ' ');
                        if ($lastSpace !== false && $lastSpace > $maxChars * 0.8) {
                            $title = substr($title, 0, $lastSpace);
                        }
                    }

                    Log::info('✓ OpenAI title generated successfully', [
                        'length' => strlen($title),
                        'model' => 'gpt-4o',
                        'title' => $title,
                    ]);

                    return $title;
                }

                // Log error details
                Log::error('✗ OpenAI API Error', [
                    'status' => $response->status(),
                    'body' => substr($response->body(), 0, 500),
                    'attempt' => $attempt,
                ]);

                if ($response->status() === 429 || $response->status() >= 500) {
                    if ($attempt < $maxRetries) {
                        Log::info("Retrying OpenAI API (attempt {$attempt})...");
                        sleep(2 * $attempt);

                        continue;
                    }
                }

                return null;

            } catch (\Exception $e) {
                Log::error('✗ OpenAI API Exception', [
                    'message' => $e->getMessage(),
                    'attempt' => $attempt,
                    'trace' => substr($e->getTraceAsString(), 0, 500),
                ]);

                if ($attempt < $maxRetries) {
                    sleep(2 * $attempt);

                    continue;
                }

                return null;
            }
        }

        Log::error('OpenAI API failed after all retries');

        return null;
    }

    private function calculateTitleScore($title, $keywords, $maxChars)
    {
        $score = 0;
        $titleLower = strtolower($title);
        $improvements = [];
        $seoKeywords = [];

        // Stop words to ignore (common filler words)
        $stopWords = ['the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for',
            'of', 'with', 'by', 'from', 'is', 'are', 'was', 'were', 'be', 'been'];

        // Extract all words from title
        $words = str_word_count($title, 1);
        $wordFrequency = [];

        foreach ($words as $word) {
            $wordLower = strtolower($word);

            // Skip stop words and very short words
            if (in_array($wordLower, $stopWords) || strlen($wordLower) < 3) {
                continue;
            }

            // Count frequency
            if (! isset($wordFrequency[$wordLower])) {
                $wordFrequency[$wordLower] = 0;
            }
            $wordFrequency[$wordLower]++;
        }

        // Sort by frequency and take top keywords
        arsort($wordFrequency);
        $topKeywords = array_slice($wordFrequency, 0, 8, true);

        foreach ($topKeywords as $keyword => $count) {
            $seoKeywords[ucwords($keyword)] = $count;
        }

        // Extract numbers and specs (sizes, quantities, etc.)
        preg_match_all('/\b\d+[\w]*\b/i', $title, $matches);
        if (! empty($matches[0])) {
            $specs = array_unique($matches[0]);
            $seoKeywords['📏 Specs/Numbers'] = count($specs);
        }

        // Count power words
        $powerWords = ['premium', 'professional', 'heavy duty', 'high quality', 'universal',
            'adjustable', 'portable', 'durable', 'best', 'top', 'pro'];
        $powerWordCount = 0;
        foreach ($powerWords as $pw) {
            if (stripos($title, $pw) !== false) {
                $powerWordCount++;
            }
        }
        if ($powerWordCount > 0) {
            $seoKeywords['💪 Power Words'] = $powerWordCount;
        }

        $keywordList = array_filter(array_map('trim', array_map('strtolower', explode(',', $keywords))));

        // 1. Keyword usage (40 points)
        $keywordsFound = 0;
        foreach ($keywordList as $keyword) {
            if (! empty($keyword) && strpos($titleLower, $keyword) !== false) {
                $keywordsFound++;
            }
        }
        $keywordScore = count($keywordList) > 0 ? ($keywordsFound / count($keywordList)) * 40 : 20;
        $score += $keywordScore;

        if ($keywordScore < 30) {
            $improvements[] = 'Add more target keywords';
        }

        // 2. Length optimization (20 points)
        $titleLength = strlen($title);
        $optimalMin = $maxChars * 0.7;
        $optimalMax = $maxChars * 0.95;

        if ($titleLength >= $optimalMin && $titleLength <= $optimalMax) {
            $score += 20;
        } elseif ($titleLength > $optimalMax && $titleLength <= $maxChars) {
            $score += 15;
            $improvements[] = 'Too close to limit';
        } else {
            $score += ($titleLength / $optimalMin) * 20;
            $improvements[] = 'Title too short';
        }

        // 3. Readability (20 points)
        $wordCount = str_word_count($title);
        if ($wordCount >= 5 && $wordCount <= 15) {
            $score += 20;
        } elseif ($wordCount > 15) {
            $score += 10;
            $improvements[] = 'Too many words';
        } else {
            $score += ($wordCount / 5) * 20;
            $improvements[] = 'Add more details';
        }

        // 4. Power words check
        $powerWords = ['premium', 'professional', 'heavy duty', 'high quality', 'best', 'top'];
        $hasPowerWord = false;
        foreach ($powerWords as $pw) {
            if (stripos($title, $pw) !== false) {
                $hasPowerWord = true;
                break;
            }
        }
        if (! $hasPowerWord) {
            $improvements[] = 'Add power words';
        }

        // 5. Capitalization (10 points)
        $words = explode(' ', $title);
        $properlyCapitalized = 0;
        foreach ($words as $word) {
            if (! empty($word) && (ucfirst(strtolower($word)) === $word || strtoupper($word) === $word)) {
                $properlyCapitalized++;
            }
        }
        $capScore = count($words) > 0 ? ($properlyCapitalized / count($words)) * 10 : 0;
        $score += $capScore;

        if ($capScore < 8) {
            $improvements[] = 'Fix capitalization';
        }

        // 6. Punctuation (10 points)
        $punctuationCount = preg_match_all('/[!?.,;:]/', $title);
        $score += $punctuationCount <= 3 ? 10 : ($punctuationCount <= 5 ? 5 : 0);

        if ($punctuationCount > 5) {
            $improvements[] = 'Too much punctuation';
        }

        // 7. Check for brand name at start
        if (! preg_match('/^[A-Z0-9]/', $title)) {
            $improvements[] = 'Start with brand name';
        }

        return [
            'score' => min(100, round($score)),
            'seo_keywords' => $seoKeywords,
            'improvements_needed' => empty($improvements) ? ['Looks good!'] : $improvements,
        ];
    }

    public function pushTitleToMarketplace(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string',
            'parent' => 'nullable|string',
            'marketplace' => 'required|string',
            'title' => 'required|string',
        ]);

        $sku = $validated['sku'];
        $parent = $validated['parent'];
        $marketplace = strtolower(trim($validated['marketplace']));
        $title = MarketplaceCharacterLimits::truncateTitle(trim($validated['title']), $marketplace);

        $searchSku = $sku ?: $parent;
        $table = config("marketplaces.tables.{$marketplace}");
        $titleColumn = config("marketplaces.title_columns.{$marketplace}");

        if (! $table || ! $titleColumn) {
            return response()->json(['success' => false, 'message' => 'Invalid marketplace'], 400);
        }

        try {
            $updated = DB::table($table)
                ->where('sku', $searchSku)
                ->update([
                    $titleColumn => $title,
                    'updated_at' => now(),
                ]);

            if ($updated === 0) {
                return response()->json(['success' => false, 'message' => 'No matching record found'], 404);
            }

            $apiMarketplace = match ($marketplace) {
                'ebay' => 'ebay1',
                'shopify' => 'shopify_main',
                default => $marketplace,
            };

            $apiPushKeys = config('marketplaces.api_title_push', []);
            $shouldPushApi = in_array($apiMarketplace, $apiPushKeys, true)
                || in_array($marketplace, $apiPushKeys, true);

            if (! $shouldPushApi) {
                return response()->json([
                    'success' => true,
                    'message' => 'Title saved locally (no live API push for this marketplace).',
                    'api_pushed' => false,
                ]);
            }

            if ($blocked = $this->marketplaceApiNotConfiguredResult($apiMarketplace)) {
                return response()->json([
                    'success' => true,
                    'message' => 'Title saved locally; API not configured for live push.',
                    'api_pushed' => false,
                    'api_message' => $blocked['message'],
                ]);
            }

            $apiResult = $this->invokeMarketplacePushWithRetries(
                fn () => $this->titlePushService()->push($apiMarketplace, $searchSku, $title),
                'AI Title push',
                $apiMarketplace,
                $searchSku
            );

            if (! $apiResult['success']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Title saved locally but marketplace API push failed: '.$apiResult['message'],
                    'api_pushed' => false,
                    'api_message' => $apiResult['message'],
                ], 500);
            }

            return response()->json([
                'success' => true,
                'message' => 'Title updated and pushed to marketplace.',
                'api_pushed' => true,
                'api_message' => $apiResult['message'],
            ]);

        } catch (\Exception $e) {
            Log::error('Push title error', ['error' => $e->getMessage(), 'sku' => $searchSku, 'marketplace' => $marketplace]);

            return response()->json(['success' => false, 'message' => 'Failed to update title'], 500);
        }
    }

    /**
     * Title 75 (Amazon) from title75, else Title 170; Title 150 from the UI/title150; other tiers from product_master.
     */
    private function resolveTitleMasterTitleForType(?ProductMaster $product, string $titleType, string $title170): string
    {
        if ($titleType === '75') {
            if ($product) {
                $from75 = trim((string) ($product->title75 ?? ''));
                if ($from75 !== '') {
                    return $from75;
                }
            }
            if (trim($title170) !== '') {
                return trim($title170);
            }
            if ($product) {
                $fromDb = trim((string) ($product->title150 ?? ''));
                if ($fromDb !== '') {
                    return $fromDb;
                }
                $amazon = trim((string) ($product->amazon_title ?? ''));
                if ($amazon !== '') {
                    return $amazon;
                }
            }

            return '';
        }

        if ($titleType === '150') {
            if (trim($title170) !== '') {
                return trim($title170);
            }
            if ($product) {
                $fromDb = trim((string) ($product->title150 ?? ''));
                if ($fromDb !== '') {
                    return $fromDb;
                }
                $amazon = trim((string) ($product->amazon_title ?? ''));
                if ($amazon !== '') {
                    return $amazon;
                }
            }

            return '';
        }

        if (! $product) {
            return '';
        }

        return match ($titleType) {
            '100' => trim((string) ($product->title100 ?? '')),
            '80' => trim((string) ($product->title80 ?? '')),
            '60' => trim((string) ($product->title60 ?? '')),
            default => '',
        };
    }

    private function titlePushService(): MarketplaceTitlePushService
    {
        return new MarketplaceTitlePushService(fn (string $sku, string $title): bool => $this->updateDobaTitle($sku, $title));
    }
}
