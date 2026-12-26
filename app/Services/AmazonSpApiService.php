<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request;
use Aws\Signature\SignatureV4;
use Aws\Credentials\Credentials;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use App\Models\AmazonDatasheet;
use App\Models\AmazonListingRaw;
use App\Models\ProductStockMapping;
use App\Support\AmazonMultiBuyRule;
use App\Services\MarketplaceManager\AmazonListingStatusHelper;
use App\Services\Support\AplusContentDocumentParser;
use App\Services\Support\DescriptionWithImagesFormatter;
use App\Services\Support\VideoMasterMarketplaceMethods;

class AmazonSpApiService
{
    use VideoMasterMarketplaceMethods;
    protected $clientId;
    protected $clientSecret;
    protected $refreshToken;
    protected $region;
    protected $marketplaceId;
    protected $awsAccessKey;
    protected $awsSecretKey;
    protected $endpoint;

    public function __construct()
    {
        $this->clientId = config('services.amazon_sp.client_id');
        $this->clientSecret = config('services.amazon_sp.client_secret');
        $this->refreshToken = config('services.amazon_sp.refresh_token');
        $this->region = config('services.amazon_sp.region');
        $this->marketplaceId = config('services.amazon_sp.marketplace_id');
        $this->awsAccessKey = config('services.amazon_sp.aws_access_key');
        $this->awsSecretKey = config('services.amazon_sp.aws_secret_key');
        $this->endpoint = 'https://sellingpartnerapi-na.amazon.com';
    }

    /**
     * Last successful Listings Item GET, keyed by normalized seller SKU.
     *
     * @var array<string, array{amazon_sku: string, product_type: ?string, asin: ?string}>
     */
    private array $listingTargetCache = [];
    
    /**
     * Force refresh access token by clearing cache and getting new one
     */
    public function forceRefreshAccessToken()
    {
        Cache::forget('amazon_spapi_access_token');
        Cache::forget('amazon_spapi_access_token_data');
        return $this->getAccessToken(true);
    }
    public function getAccessToken($forceRefresh = false)
    {
        // Use cache to prevent multiple simultaneous token requests
        $cacheKey = 'amazon_spapi_access_token';
        
        // **IMPROVED: Check if token is about to expire (add metadata to cache)**
        if (!$forceRefresh) {
            try {
                $cachedData = Cache::get($cacheKey . '_data');
                
                // Check if we have cached token with timestamp
                if ($cachedData && is_array($cachedData)) {
                    $token = $cachedData['token'] ?? null;
                    $timestamp = $cachedData['timestamp'] ?? null;
                    
                    if ($token && $timestamp) {
                        $age = now()->diffInMinutes($timestamp);
                        
                        // Only use cached token if less than 40 minutes old (20-min safety buffer before 60-min expiration)
                        if ($age < 40) {
                            Log::debug('Amazon SPAPI: Using cached token', ['age_minutes' => $age]);
                            return $token;
                        } else {
                            Log::info('Amazon SPAPI: Cached token too old, refreshing', ['age_minutes' => $age]);
                        }
                    }
                }
            } catch (\Exception $e) {
                // If cache fails, log and continue without cache
                Log::warning('Amazon SPAPI: Cache read failed, continuing without cache', [
                    'error' => $e->getMessage()
                ]);
            }
        } else {
            Log::info('Amazon SPAPI: Force refresh requested, clearing cache');
        }
        
        // Use a lock to prevent multiple simultaneous token refresh requests
        $lockKey = 'amazon_spapi_token_refresh_lock';
        $lock = null;
        
        try {
            $lock = Cache::lock($lockKey, 10); // 10 second lock
            
            // Try to acquire lock, but don't wait if it fails
            if (!$lock->get()) {
                Log::warning('Amazon SPAPI: Could not acquire lock, proceeding without lock');
            }
        } catch (\Exception $e) {
            // Lock might not be supported on all cache drivers (e.g., file cache)
            Log::warning('Amazon SPAPI: Lock not available, proceeding without lock', [
                'error' => $e->getMessage()
            ]);
        }
        
        try {
            // Double-check cache after acquiring lock (another process might have refreshed it)
            if (!$forceRefresh) {
                try {
                    $cachedData = Cache::get($cacheKey . '_data');
                    if ($cachedData && is_array($cachedData)) {
                        $token = $cachedData['token'] ?? null;
                        $timestamp = $cachedData['timestamp'] ?? null;
                        
                        if ($token && $timestamp && now()->diffInMinutes($timestamp) < 40) {
                            if ($lock) {
                                $lock->release();
                            }
                            Log::debug('Amazon SPAPI: Another process refreshed token, using it');
                            return $token;
                        }
                    }
                } catch (\Exception $e) {
                    // Cache read failed, continue
                }
            }
            
            Log::info('Amazon SPAPI: Requesting new access token from Amazon');
            $client = new Client();
            $response = $client->post('https://api.amazon.com/auth/o2/token', [
                'form_params' => [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $this->refreshToken,
                    'client_id' => $this->clientId,
                    'client_secret' => $this->clientSecret,
                ],
                'timeout' => 15, // Increased timeout
                'http_errors' => false // Don't throw exceptions on HTTP errors
            ]);

            $statusCode = $response->getStatusCode();
            $data = json_decode($response->getBody(), true);
            
            if ($statusCode !== 200 || !isset($data['access_token'])) {
                $errorMsg = $data['error_description'] ?? $data['error'] ?? 'Unknown error';
                Log::error('Amazon SPAPI: Failed to get access token', [
                    'status_code' => $statusCode,
                    'response' => $data,
                    'error' => $errorMsg
                ]);
                throw new \Exception('Failed to get access token from Amazon API: ' . $errorMsg);
            }
            
            $accessToken = $data['access_token'];
            
            // **IMPROVED: Cache token with timestamp for better expiry tracking**
            try {
                $tokenData = [
                    'token' => $accessToken,
                    'timestamp' => now()
                ];
                Cache::put($cacheKey . '_data', $tokenData, now()->addMinutes(55));
                // Also keep simple token cache for backward compatibility
                Cache::put($cacheKey, $accessToken, now()->addMinutes(55));
                Log::info('Amazon SPAPI: New access token obtained and cached with timestamp');
            } catch (\Exception $e) {
                Log::warning('Amazon SPAPI: Failed to cache token, but token obtained', [
                    'error' => $e->getMessage()
                ]);
            }
            
            return $accessToken;
        } catch (\Exception $e) {
            Log::error('Amazon SPAPI: Exception getting access token', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        } finally {
            if ($lock) {
                try {
                    $lock->release();
                } catch (\Exception $e) {
                    // Ignore lock release errors
                }
            }
        }
    }

    private function getAccessTokenV1()
    {
        $res = Http::withoutVerifying()->asForm()->post('https://api.amazon.com/auth/o2/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => config('services.amazon_sp.refresh_token'),
            'client_id' => config('services.amazon_sp.client_id'),
            'client_secret' => config('services.amazon_sp.client_secret'),
        ]);
        return $res['access_token'] ?? null;
    }

    /**
     * Normalize seller SKU for Listings Items API (NBSP / unicode spaces → ASCII space, collapse runs).
     */
    private function normalizeListingsSellerSku(string $sku): string
    {
        $s = trim(str_replace("\xc2\xa0", ' ', $sku));
        if ($s === '') {
            return '';
        }
        $s = preg_replace('/\p{Z}+/u', ' ', $s) ?? $s;

        return trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
    }

    /**
     * Amazon minimum_seller_allowed_price floor from listing our_price (5% less).
     */
    public function minSellerAllowedPriceFromOurPrice(float $ourPrice): float
    {
        $ourPrice = round($ourPrice, 2);
        if ($ourPrice <= 0) {
            return 0.0;
        }

        return max(0.01, round($ourPrice * 0.95, 2));
    }

    /**
     * Money equality in cents (avoids float noise).
     */
    public static function moneyEquals(?float $a, ?float $b): bool
    {
        if ($a === null || $b === null) {
            return false;
        }

        return (int) round($a * 100) === (int) round($b * 100);
    }

    /**
     * Live Amazon listing Price already equals S PRC — auto-push should leave the SKU alone.
     */
    public static function listingPriceMatchesSprice(mixed $price, mixed $sprice): bool
    {
        $p = is_numeric($price) ? round((float) $price, 2) : 0.0;
        $s = is_numeric($sprice) ? round((float) $sprice, 2) : 0.0;

        return $p > 0 && $s > 0 && self::moneyEquals($p, $s);
    }

    /**
     * Sale / Business / Min from the calculated S PRC (Sale).
     * Sale stays at S PRC. Business and Min are 5% below S PRC.
     *
     * @return array{sale_price: float, business_price: float, min_price: float}
     */
    public static function computeSaleBusinessMin(float $salePrice): array
    {
        $sale = round($salePrice, 2);
        $below = round($sale * 0.95, 2);
        if ($below < 0.01) {
            $below = 0.01;
        }
        if ($below > $sale) {
            $below = $sale;
        }

        return [
            'sale_price' => $sale,
            'business_price' => $below,
            'min_price' => $below,
        ];
    }

    /**
     * Maximum seller price is the sale price plus 10%.
     * Amazon rejects a ceiling under Your Price, so a higher Std stays the floor.
     */
    public static function maximumFromSale(float $salePrice, float $yourPrice = 0): float
    {
        $sale = round($salePrice, 2);
        $your = round($yourPrice, 2);
        $max = $sale > 0 ? round($sale * 1.10, 2) : 0.0;
        if ($max < 0.01) {
            $max = $your > 0 ? round($your * 1.10, 2) : 0.01;
        }
        if ($your > 0 && $max < $your) {
            $max = $your;
        }

        return $max;
    }

    /**
     * Price Amazon shows on the listing when there is no separate Sales Price.
     * S PRC wins over the old Your Price.
     */
    public static function listingPriceForSite(float $yourPrice, float $sprc): float
    {
        $sale = round($sprc, 2);
        if ($sale < 0.01) {
            return round($yourPrice, 2);
        }

        return $sale;
    }

    /**
     * High Std stays Your Price. A suggested S PRC above Std is capped to Std.
     * S PRC goes in Sales Price only when it is strictly below that Your Price.
     *
     * @return array{your_price: float, sale_price: float, send_sale: bool}
     */
    public static function resolveYourAndSale(float $yourPrice, float $salePrice): array
    {
        $your = round($yourPrice, 2);
        $sale = round($salePrice, 2);
        if ($sale < 0.01) {
            $sale = $your;
        }
        if ($your > 0 && $sale > $your) {
            $sale = $your;
        }
        $sendSale = $your > 0 && $sale > 0
            && (int) round($sale * 100) < (int) round($your * 100);
        if (! $sendSale) {
            $your = self::listingPriceForSite($your, $sale);
        }

        return [
            'your_price' => $your,
            'sale_price' => $sale,
            'send_sale' => $sendSale,
        ];
    }

    /**
     * Simple Amazon Business discount (no quantity tiers): the B2B offer shows the website / List Price
     * crossed out and the discounted Business price as the offer price.
     *
     *   Business price = ROUND(List Price × (1 − Discount / 100), 2)
     *
     * Opt-in: services.amazon_sp.b2b_discount_enabled (AMAZON_B2B_DISCOUNT_ENABLED, default false).
     * Discount %: services.amazon_sp.b2b_discount_pct (AMAZON_B2B_DISCOUNT_PCT, default 5).
     * Returns null when the feature is off or the % is not between 0 and 100 (existing behaviour is kept).
     */
    public static function b2bDiscountPercent(): ?float
    {
        if (! filter_var(config('services.amazon_sp.b2b_discount_enabled', false), FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }
        $pct = config('services.amazon_sp.b2b_discount_pct', 5);
        if (! is_numeric($pct) || (float) $pct <= 0 || (float) $pct >= 100) {
            return null;
        }

        return (float) $pct;
    }

    /** Final Business price = ROUND(List Price × (1 − Discount / 100), 2). */
    public static function businessPriceFromList(float $listPrice, float $discountPct): float
    {
        return round($listPrice * (1 - $discountPct / 100), 2);
    }

    /**
     * B2B purchasable_offer entry. With a discount % the List Price is our_price (shown crossed out) and the
     * discounted Business price goes in discounted_price; without one it is the existing single B2B price.
     * No quantity_discount_plan is ever sent.
     *
     * @return array<string, mixed>
     */
    public static function buildB2bOffer(float $listPrice, float $legacyBusinessPrice, ?float $discountPct): array
    {
        $offer = [
            'marketplaceId' => 'ATVPDKIKX0DER',
            'marketplace_id' => 'ATVPDKIKX0DER',
            'currency' => 'USD',
            'audience' => 'B2B',
        ];
        if ($discountPct === null || $listPrice < 0.01) {
            $offer['our_price'] = [['schedule' => [['value_with_tax' => $legacyBusinessPrice]]]];

            return $offer;
        }

        $business = self::businessPriceFromList($listPrice, $discountPct);
        $offer['our_price'] = [['schedule' => [['value_with_tax' => round($listPrice, 2)]]]];
        $offer['discounted_price'] = self::discountedPriceAttribute($listPrice, $business);

        return $offer;
    }

    /**
     * Amazon keeps an old Sale if discounted_price is omitted.
     * Send the Sale when it is below Your Price; otherwise send an empty
     * schedule so the leftover Sale is removed.
     *
     * @return list<array{schedule: list<array<string, mixed>>}>
     */
    public static function discountedPriceAttribute(float $yourPrice, float $salePrice): array
    {
        $your = round($yourPrice, 2);
        $sale = round($salePrice, 2);
        if ($sale >= 0.01 && (int) round($sale * 100) < (int) round($your * 100)) {
            $startAt = now('UTC')->subDay()->startOfDay()->format('Y-m-d\TH:i:s\Z');
            $endAt = now('UTC')->addYear()->startOfDay()->format('Y-m-d\TH:i:s\Z');

            return [[
                'schedule' => [[
                    'value_with_tax' => $sale,
                    'start_at' => $startAt,
                    'end_at' => $endAt,
                ]],
            ]];
        }

        // Amazon rejects an empty schedule (min 1 element). An ended Sale
        // drops the leftover price without leaving a live discount.
        $startAt = now('UTC')->subDays(3)->startOfDay()->format('Y-m-d\TH:i:s\Z');
        $endAt = now('UTC')->subDay()->startOfDay()->format('Y-m-d\TH:i:s\Z');

        return [[
            'schedule' => [[
                'value_with_tax' => $your,
                'start_at' => $startAt,
                'end_at' => $endAt,
            ]],
        ]];
    }

    /**
     * Business Price = S PRC × 0.95.
     */
    public function businessPriceFromSalePrice(float $salePrice): float
    {
        return self::computeSaleBusinessMin($salePrice)['business_price'];
    }

    /**
     * Min Price = S PRC × 0.95.
     */
    public function minPriceFromSalePrice(float $salePrice): float
    {
        return self::computeSaleBusinessMin($salePrice)['min_price'];
    }

    /**
     * @return array{sale_price: float, business_price: float, min_price: float}
     */
    public function saleBusinessMinFromSalePrice(float $salePrice): array
    {
        return self::computeSaleBusinessMin($salePrice);
    }

    /**
     * @return array{sale_price: float, business_price: float, min_price: float}
     */
    public function matchingSaleAndMinFromSprice(float $sprice): array
    {
        return self::computeSaleBusinessMin($sprice);
    }

    /**
     * Last successfully pushed Sale / Business / Min from amazon_data_view.value.
     * Missing Business or Min means a legacy push — treat as changed.
     *
     * @param  array<string, mixed>  $dv
     * @return array{sale: ?float, business: ?float, min: ?float}
     */
    public static function lastPushedSaleBusinessMin(array $dv): array
    {
        $sale = isset($dv['AMAZON_PUSHED_SALE']) && is_numeric($dv['AMAZON_PUSHED_SALE'])
            ? round((float) $dv['AMAZON_PUSHED_SALE'], 2)
            : (isset($dv['SPRICE_PUSHED_VALUE']) && is_numeric($dv['SPRICE_PUSHED_VALUE'])
                ? round((float) $dv['SPRICE_PUSHED_VALUE'], 2)
                : null);
        $business = isset($dv['AMAZON_PUSHED_BUSINESS']) && is_numeric($dv['AMAZON_PUSHED_BUSINESS'])
            ? round((float) $dv['AMAZON_PUSHED_BUSINESS'], 2)
            : null;
        $min = isset($dv['AMAZON_PUSHED_MIN']) && is_numeric($dv['AMAZON_PUSHED_MIN'])
            ? round((float) $dv['AMAZON_PUSHED_MIN'], 2)
            : null;

        return ['sale' => $sale, 'business' => $business, 'min' => $min];
    }

    /**
     * True when last successfully pushed Sale/Business/Min equal the new calculated trio.
     */
    public static function offerMatchesLastPushed(
        ?float $oldSale,
        ?float $oldBusiness,
        ?float $oldMin,
        float $newSale,
        float $newBusiness,
        float $newMin
    ): bool {
        if ($oldSale === null || $oldBusiness === null || $oldMin === null) {
            return false;
        }

        return self::moneyEquals($oldSale, $newSale)
            && self::moneyEquals($oldBusiness, $newBusiness)
            && self::moneyEquals($oldMin, $newMin);
    }

    /**
     * @deprecated use offerMatchesLastPushed with the computed trio
     */
    public static function offerMatchesCanonicalTarget(?float $oldSale, ?float $oldBusiness, ?float $oldMin, float $target): bool
    {
        $plan = self::computeSaleBusinessMin($target);

        return self::offerMatchesLastPushed(
            $oldSale,
            $oldBusiness,
            $oldMin,
            $plan['sale_price'],
            $plan['business_price'],
            $plan['min_price']
        );
    }

    public static function offerMismatchReason(
        ?float $oldSale,
        ?float $oldBusiness,
        ?float $oldMin,
        float $newSale,
        ?float $newBusiness = null,
        ?float $newMin = null
    ): string {
        $plan = self::computeSaleBusinessMin($newSale);
        $newBusiness = $newBusiness ?? $plan['business_price'];
        $newMin = $newMin ?? $plan['min_price'];
        $saleOff = ! self::moneyEquals($oldSale, $newSale);
        $bizOff = ! self::moneyEquals($oldBusiness, $newBusiness);
        $minOff = ! self::moneyEquals($oldMin, $newMin);
        if (! $saleOff && ! $bizOff && ! $minOff) {
            return 'price push';
        }
        if ($saleOff && ($bizOff || $minOff)) {
            return 'Sale/Business/Min changed';
        }
        if ($saleOff) {
            return 'Sale price changed';
        }

        return 'Business/Min changed';
    }

    /**
     * Persist last_pushed Sale / Business / Min only after Amazon success.
     *
     * @param  array<string, mixed>  $existing
     * @return array<string, mixed>
     */
    public static function stampPushedSaleBusinessMin(array $existing, float $salePrice, ?float $businessPrice = null, ?float $minPrice = null): array
    {
        $plan = self::computeSaleBusinessMin($salePrice);
        $sale = $plan['sale_price'];
        $business = $businessPrice !== null ? round($businessPrice, 2) : $plan['business_price'];
        $min = $minPrice !== null ? round($minPrice, 2) : $plan['min_price'];
        $existing['SPRICE_PUSHED_VALUE'] = $sale;
        $existing['AMAZON_PUSHED_SALE'] = $sale;
        $existing['AMAZON_PUSHED_BUSINESS'] = $business;
        $existing['AMAZON_PUSHED_MIN'] = $min;
        $existing['SPRICE_PUSHED_AT'] = now()->toDateTimeString();
        $existing['SPRICE_STATUS'] = 'pushed';
        unset($existing['AMAZON_PUSH_ERROR']);

        return $existing;
    }

    /**
     * Record a failed push without touching last_pushed_* values.
     *
     * @param  array<string, mixed>  $existing
     * @return array<string, mixed>
     */
    public static function stampPushError(array $existing, string $error): array
    {
        $existing['SPRICE_STATUS'] = 'error';
        $existing['SPRICE_STATUS_UPDATED_AT'] = now()->toDateTimeString();
        $existing['PUSH_PRC_STATUS'] = 'error';
        $existing['AMAZON_PUSH_ERROR'] = mb_substr($error, 0, 500);

        return $existing;
    }

    public static function logPushDelta(
        string $sku,
        ?float $oldSale,
        ?float $oldBusiness,
        ?float $oldMin,
        float $newSale,
        float $newBusiness,
        float $newMin
    ): void {
        $fmt = static fn (?float $v): string => $v === null ? '—' : number_format($v, 2, '.', '');
        Log::info(sprintf(
            "Amazon price change\nSKU: %s\nold Sale: %s\nnew Sale: %s\nold Business: %s\nnew Business: %s\nold Min: %s\nnew Min: %s",
            $sku,
            $fmt($oldSale),
            $fmt($newSale),
            $fmt($oldBusiness),
            $fmt($newBusiness),
            $fmt($oldMin),
            $fmt($newMin)
        ));
    }

    /**
     * Update Amazon US listing prices via Listings Items PATCH.
     *
     * @param  string  $sku
     * @param  float|int|string  $price  Your Price (our_price)
     * @param  int  $maxRetries
     * @param  array|null  $extras  Optional:
     *   - sale_price (float): calculated S PRC. When Std / Your Price is higher, it stays
     *     Your Price and S PRC is the Sales Price. A suggestion above Std is capped to Std.
     *     Business and Min = S PRC × 0.95. A sale schedule is sent only when it is strictly below Your Price.
     *   - min_price / business_price: ignored — always derived from Sale.
     *   - max_price (float): ignored. Maximum is always the sale price plus 10%, and at least Your Price.
     *   - push_reason (string): optional log reason
     */
    public function updateAmazonPriceUS($sku, $price, $maxRetries = 3, ?array $extras = null)
    {
        // Validate inputs
        $sku = $this->normalizeListingsSellerSku(trim((string) $sku));
        if (empty($sku)) {
            Log::error("Amazon Price Update: Empty SKU provided");
            return [
                'errors' => [[
                    'code' => 'InvalidInput',
                    'message' => 'SKU is required and cannot be empty.'
                ]]
            ];
        }

        // Validate and format price
        $price = is_numeric($price) ? (float) $price : null;
        if ($price === null || $price <= 0) {
            Log::error("Amazon Price Update: Invalid price", ['sku' => $sku, 'price' => $price]);
            return [
                'errors' => [[
                    'code' => 'InvalidInput',
                    'message' => 'Price must be a valid number greater than 0.'
                ]]
            ];
        }

        // Round price to 2 decimal places (Amazon requirement)
        $price = round($price, 2);
        $extras = is_array($extras) ? $extras : [];
        $salePrice = isset($extras['sale_price']) && is_numeric($extras['sale_price']) && (float) $extras['sale_price'] > 0
            ? round((float) $extras['sale_price'], 2)
            : null;
        if ($salePrice === null) {
            $salePrice = $this->matchingSaleAndMinFromSprice($price)['sale_price'];
        }
        $resolved = self::resolveYourAndSale($price, $salePrice);
        $price = $resolved['your_price'];
        $salePrice = $resolved['sale_price'];
        // Amazon deactivates the offer when Sale price is below Minimum price.
        // Min and Business are 5% under the Sale price the buyer pays, not under
        // a higher Your Price. Your $36.99 → min $35.14 sits above Sale $34.03.
        $floorBasis = $resolved['send_sale'] ? $salePrice : $price;
        $fromSale = self::computeSaleBusinessMin($floorBasis);
        $businessPrice = $fromSale['business_price'];
        $minPrice = $fromSale['min_price'];
        $pushReason = trim((string) ($extras['push_reason'] ?? 'price push'));
        if ($pushReason === '') {
            $pushReason = 'price push';
        }

        $maxPrice = self::maximumFromSale($floorBasis, $price);

        if ($salePrice < 0.01 || (int) round($minPrice * 100) > (int) round($salePrice * 100)) {
            Log::error('Amazon push failed', [
                'sku' => $sku,
                'error' => 'Min Price cannot be higher than Sale Price',
                'sale_price' => $salePrice,
                'business_price' => $businessPrice,
                'min_price' => $minPrice,
                'reason' => $pushReason,
            ]);

            return [
                'errors' => [[
                    'code' => 'InvalidInput',
                    'message' => 'Min Price cannot be higher than Sale Price.',
                ]],
            ];
        }

        $sellerId = config('services.amazon_sp.seller_id');
        if (empty($sellerId)) {
            Log::error("Amazon Price Update: Seller ID not configured");
            return [
                'errors' => [[
                    'code' => 'ConfigurationError',
                    'message' => 'Amazon Seller ID is not configured.'
                ]]
            ];
        }

        $amazonSku = null;
        $productType = null;
        $lastError = null;
        
        // **CRITICAL FIX: Retry loop with fresh token strategy**
        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            try {
                // **IMPORTANT: Check token age and force refresh if old**
                $tokenData = Cache::get('amazon_spapi_access_token_data');
                $forceRefresh = false;
                
                if ($attempt > 1) {
                    // Always force refresh on retry attempts
                    $forceRefresh = true;
                    Log::info("Amazon Price Update: Forcing fresh token on retry (Attempt {$attempt})", ['sku' => $sku]);
                } else if ($tokenData && is_array($tokenData) && isset($tokenData['timestamp'])) {
                    // On first attempt, check if token is older than 40 minutes
                    $tokenAge = now()->diffInMinutes($tokenData['timestamp']);
                    if ($tokenAge > 40) {
                        $forceRefresh = true;
                        Log::info("Amazon Price Update: Token is old ({$tokenAge} min), forcing refresh", ['sku' => $sku]);
                    }
                } else {
                    // No token metadata, force refresh to be safe
                    $forceRefresh = true;
                    Log::info("Amazon Price Update: No token metadata, forcing refresh", ['sku' => $sku]);
                }
                
                $accessToken = $this->getAccessToken($forceRefresh);
                
                if (empty($accessToken)) {
                    Log::error("Amazon Price Update: Failed to get access token", ['sku' => $sku, 'attempt' => $attempt]);
                    $lastError = [
                        'errors' => [[
                            'code' => 'AuthenticationError',
                            'message' => 'Failed to authenticate with Amazon API.'
                        ]]
                    ];
                    
                    if ($attempt < $maxRetries) {
                        sleep(0.5); // Wait before retry
                        continue;
                    }
                    return $lastError;
                }

                // Find the correct SKU format in Amazon (only on first attempt)
                if ($amazonSku === null) {
                    // Must match US marketplace: PATCH below uses ATVPDKIKX0DER; if .env
                    // SPAPI_MARKETPLACE_ID is a different region, a bare find would 404
                    // while Seller Central (amazon.com) shows the SKU.
                    $amazonSku = $this->findAmazonSkuFormat($sku, $accessToken, 'ATVPDKIKX0DER');
                    if (empty($amazonSku)) {
                        if ($this->listingLookupFailure === 'throttled') {
                            // Not "offer not found": Amazon rate-limited the lookup, the SKU was never checked → retried later
                            Log::warning("Amazon Price Update: Listings lookup throttled (429)", ['sku' => $sku]);
                            return [
                                'errors' => [[
                                    'code' => 'QuotaExceeded',
                                    'message' => 'Amazon Listings API is rate limited (429 QuotaExceeded), the SKU could not be checked right now. It is retried automatically.',
                                ]]
                            ];
                        }
                        if ($this->listingLookupFailure === 'denied') {
                            Log::error("Amazon Price Update: Listings lookup denied (401/403)", ['sku' => $sku]);
                            return [
                                'errors' => [[
                                    'code' => 'Unauthorized',
                                    'message' => 'Amazon Listings API denied access (401/403): check the LWA refresh token, AMAZON_SELLER_ID and that the SP-API app has the Listings role.',
                                ]]
                            ];
                        }
                        Log::error("Amazon Price Update: SKU not found in Amazon", ['sku' => $sku]);
                        return [
                            'errors' => [[
                                'code' => 'InvalidInput',
                                'message' => 'Listings API could not find this offer (US): the SKU is not in this Seller Central account\'s US listings ' .
                                    '(the token and seller ID were accepted; Amazon answered 404 for every spelling of the SKU).',
                            ]]
                        ];
                    }
                }
                
                // Get product type (only on first attempt)
                if ($productType === null) {
                    $productType = $this->getAmazonProductType($sku, $amazonSku, $accessToken);
                    if (empty($productType)) {
                        $productType = $this->fallbackProductTypeForPricePatch($sku, $amazonSku, $accessToken);
                    }
                    if (empty($productType)) {
                        Log::error("Amazon Price Update: Product type not found", [
                            'sku' => $sku,
                            'amazon_sku' => $amazonSku,
                            'attempt' => $attempt
                        ]);
                        return [
                            'errors' => [[
                                'code' => 'InvalidInput',
                                'message' => 'Product type not found for SKU. Please ensure the SKU exists in Amazon.'
                            ]]
                        ];
                    }
                }

                // Use the correct Amazon SKU format for the API call
                $encodedSku = rawurlencode($amazonSku);
                $endpoint = "https://sellingpartnerapi-na.amazon.com/listings/2021-08-01/items/{$sellerId}/{$encodedSku}?marketplaceIds=ATVPDKIKX0DER";

                // Listing price on the site is S PRC. Min is 5% below. Business is a separate B2B offer.
                // Sale schedule only when it is strictly below Your Price — an equal sale is rejected
                // and that rejection keeps S PRC off the listing.
                $priceSchedule = [
                    [
                        "schedule" => [
                            [
                                "value_with_tax" => $price
                            ]
                        ]
                    ]
                ];
                $minPriceSchedule = [
                    [
                        "schedule" => [
                            [
                                "value_with_tax" => $minPrice
                            ]
                        ]
                    ]
                ];
                $maxPriceSchedule = [
                    [
                        "schedule" => [
                            [
                                "value_with_tax" => $maxPrice
                            ]
                        ]
                    ]
                ];
                $businessPriceSchedule = [
                    [
                        "schedule" => [
                            [
                                "value_with_tax" => $businessPrice
                            ]
                        ]
                    ]
                ];
                $offerValue = [
                    "marketplaceId" => "ATVPDKIKX0DER",
                    "marketplace_id" => "ATVPDKIKX0DER",
                    "currency" => "USD",
                    "audience" => "ALL",
                    "our_price" => $priceSchedule,
                    "minimum_seller_allowed_price" => $minPriceSchedule,
                    "maximum_seller_allowed_price" => $maxPriceSchedule,
                ];
                // High Std stays Your Price. S PRC is Sales Price only when strictly below it.
                // Always send Sale: a live Sale when it is below Your Price, otherwise
                // an ended Sale so Amazon drops the leftover (empty list = 90226, delete path = InvalidInput).
                $offerValue['discounted_price'] = self::discountedPriceAttribute($price, $salePrice);
                // Business Price → separate B2B audience offer (Listings API has no "business_price" field)
                // Business offer: existing single B2B price, or (opt-in) List Price crossed out + simple % Business discount.
                $b2bOfferValue = self::buildB2bOffer((float) $price, (float) $businessPrice, self::b2bDiscountPercent());
                // Live US listings accept Multi Buy on the B2B offer; a price replace must put it back there.
                $b2bOfferValue = AmazonMultiBuyRule::attachToOffer($b2bOfferValue);
                $offerValues = [$offerValue, $b2bOfferValue];
                $includedB2b = true;
                $body = [
                    "productType" => $productType,
                    "patches" => [[
                        "op" => "replace",
                        "path" => "/attributes/purchasable_offer",
                        "value" => $offerValues
                    ]]
                ];

                Log::info(sprintf(
                    "Amazon Price Update\nSKU: %s\nTarget: %.2f\nSale: %.2f\nBusiness: %.2f\nMin: %.2f\nReason: %s",
                    $sku,
                    $salePrice,
                    $salePrice,
                    $businessPrice,
                    $minPrice,
                    $pushReason
                ), [
                    'sku' => $sku,
                    'original_sku' => $sku,
                    'amazon_sku' => $amazonSku,
                    'target' => $salePrice,
                    'sale_price' => $salePrice,
                    'business_price' => $businessPrice,
                    'min_price' => $minPrice,
                    'max_price' => $maxPrice,
                    'reason' => $pushReason,
                    'productType' => $productType,
                    'attempt' => $attempt,
                ]);

                
                $response = Http::withToken($accessToken)
                    ->withHeaders([
                        'x-amz-access-token' => $accessToken,
                        'content-type' => 'application/json',
                        'accept' => 'application/json',
                    ])
                    ->timeout(30)
                    ->patch($endpoint, $body);

                $responseData = $response->json();
                if (!is_array($responseData)) {
                    $responseData = [];
                }

                // If B2B audience is rejected, retry once without business price (keep Your/Sale/Min/Max)
                $patchFailurePreview = (! $response->failed())
                    ? $this->listingsPatchFailureFromResponseBody($responseData)
                    : null;
                $b2bRejected = $includedB2b && (
                    $response->failed()
                    || (isset($responseData['errors']) && ! empty($responseData['errors']))
                    || $patchFailurePreview !== null
                );
                if ($b2bRejected) {
                    $errBlob = strtolower(json_encode($responseData) ?: '');
                    $looksLikeB2bIssue = str_contains($errBlob, 'b2b')
                        || str_contains($errBlob, 'audience')
                        || str_contains($errBlob, 'business');
                    // Also retry without B2B on generic 400 validation — business offer often blocks the whole replace
                    if ($looksLikeB2bIssue || $response->status() === 400 || $patchFailurePreview !== null) {
                        Log::warning('Amazon Price Update: retrying without B2B business price (keeping Sale/Min/Max)', [
                            'sku' => $sku,
                            'amazon_sku' => $amazonSku,
                            'status' => $response->status(),
                            'sale_price' => $salePrice,
                            'min_price' => $minPrice,
                            'business_price_omitted' => $businessPrice,
                        ]);
                        $includedB2b = false;
                        // Same ALL-audience offer (Sale + Min + Max). Do not change Min.
                        $body['patches'][0]['value'] = [$offerValue];
                        $response = Http::withToken($accessToken)
                            ->withHeaders([
                                'x-amz-access-token' => $accessToken,
                                'content-type' => 'application/json',
                                'accept' => 'application/json',
                            ])
                            ->timeout(30)
                            ->patch($endpoint, $body);
                        $responseData = $response->json();
                        if (! is_array($responseData)) {
                            $responseData = [];
                        }
                    }
                }

                // Check for errors in response
                if ($response->failed()) {
                    Log::error("Amazon Price Update Failed (Attempt {$attempt}/{$maxRetries})", [
                        "original_sku" => $sku,
                        "amazon_sku" => $amazonSku,
                        "price" => $price,
                        "status" => $response->status(),
                        "response" => $responseData
                    ]);

                    $lastError = $responseData ?: [
                        'errors' => [[
                            'code' => 'RequestFailed',
                            'message' => 'Failed to update price on Amazon. HTTP Status: ' . $response->status()
                        ]]
                    ];
                    
                    // Retry on auth errors (401, 403) or server errors (5xx)
                    if ($response->status() === 401 || $response->status() === 403 || $response->status() >= 500) {
                        if ($attempt < $maxRetries) {
                            Log::info("Retrying due to status {$response->status()}...");
                            sleep(1);
                            continue;
                        }
                    }
                    
                    // For other errors (4xx), return immediately
                    return $lastError;
                }

                // Response successful - check if it contains errors in data
                if (isset($responseData['errors']) && !empty($responseData['errors'])) {
                    Log::error("Amazon Price Update: API returned errors (Attempt {$attempt}/{$maxRetries})", [
                        "sku" => $sku,
                        "errors" => $responseData['errors']
                    ]);
                    
                    $lastError = $responseData;
                    
                    // Check if it's an auth-related error
                    $hasAuthError = false;
                    foreach ($responseData['errors'] as $error) {
                        $errorMsg = $error['message'] ?? '';
                        if (stripos($errorMsg, 'authentication') !== false || 
                            stripos($errorMsg, 'unauthorized') !== false ||
                            stripos($errorMsg, 'invalid_client') !== false) {
                            $hasAuthError = true;
                            break;
                        }
                    }
                    
                    if ($hasAuthError && $attempt < $maxRetries) {
                        Log::info("Auth error detected in response, retrying...");
                        sleep(1);
                        continue;
                    }
                    
                    // Return error
                    return $responseData;
                }

                $patchFailure = $this->listingsPatchFailureFromResponseBody($responseData);
                if ($patchFailure !== null) {
                    Log::error("Amazon Price Update: listing patch not accepted (Attempt {$attempt}/{$maxRetries})", [
                        'original_sku' => $sku,
                        'amazon_sku' => $amazonSku,
                        'price' => $price,
                        'response' => $responseData,
                    ]);
                    return $patchFailure;
                }

                $confirmFailure = $this->confirmPriceAfterListingsPatch(
                    $amazonSku,
                    $price,
                    $accessToken,
                    $salePrice
                );
                if ($confirmFailure !== null) {
                    $lastError = $confirmFailure;
                    Log::warning("Amazon Price Update: post-patch verification did not succeed (Attempt {$attempt}/{$maxRetries})", [
                        'original_sku' => $sku,
                        'amazon_sku' => $amazonSku,
                        'price' => $price,
                        'patch_response' => $responseData,
                        'errors' => $confirmFailure['errors'] ?? $confirmFailure,
                    ]);
                    if ($attempt < $maxRetries) {
                        sleep(2);
                        continue;
                    }
                    Log::error('Amazon Price Update: post-patch verification failed after all attempts', [
                        'original_sku' => $sku,
                        'amazon_sku' => $amazonSku,
                        'price' => $price,
                    ]);
                    return $confirmFailure;
                }

                Log::info('Amazon push successful', [
                    'sku' => $sku,
                    'amazon_sku' => $amazonSku,
                    'sale_price' => $salePrice,
                    'business_price' => $businessPrice,
                    'min_price' => $minPrice,
                ]);

                // MSRP (maximum retail price) → list_price. Separate call after the price is confirmed, so it can
                // never fail or delay the price push itself.
                $this->pushAmazonListPrice((string) $sku, $endpoint, (string) $productType, (string) $accessToken, (float) $price);

                $resolved = [
                    'our_price' => $price,
                    'sale_price' => $salePrice,
                    'business_price' => $businessPrice,
                    'min_price' => $minPrice,
                    'max_price' => $maxPrice,
                ];

                return !empty($responseData)
                    ? array_merge($responseData, $resolved)
                    : array_merge(['success' => true, 'status' => 'ACCEPTED'], $resolved);
                
            } catch (\Exception $e) {
                Log::error("Amazon Price Update Exception (Attempt {$attempt}/{$maxRetries})", [
                    "original_sku" => $sku,
                    "amazon_sku" => $amazonSku ?: 'not_found',
                    "price" => $price,
                    "error" => $e->getMessage(),
                    "trace" => $e->getTraceAsString()
                ]);

                $lastError = [
                    'errors' => [[
                        'code' => 'Exception',
                        'message' => 'An error occurred while updating price: ' . $e->getMessage()
                    ]]
                ];
                
                // Retry on exceptions
                if ($attempt < $maxRetries) {
                    sleep(1);
                    continue;
                }
            }
        }
        
        // All retries failed - return last error
        return $lastError ?: [
            'errors' => [[
                'code' => 'UpdateFailed',
                'message' => 'Failed to update price after ' . $maxRetries . ' attempts.'
            ]]
        ];
    }

    /**
     * Product Master MSRP as the Amazon list_price (only when it is above Your Price). Best effort: failures are
     * logged and never change the result of the price push.
     */
    private function pushAmazonListPrice(string $sku, string $endpoint, string $productType, string $accessToken, float $yourPrice): void
    {
        try {
            $msrp = \App\Support\Marketplace\MsrpCatalog::above($sku, $yourPrice);
            if ($msrp === null || $productType === '') {
                return;
            }
            foreach (['value_with_tax', 'value'] as $field) {
                $response = Http::withToken($accessToken)
                    ->withHeaders([
                        'x-amz-access-token' => $accessToken,
                        'content-type' => 'application/json',
                        'accept' => 'application/json',
                    ])
                    ->timeout(30)
                    ->patch($endpoint, [
                        'productType' => $productType,
                        'patches' => [[
                            'op' => 'replace',
                            'path' => '/attributes/list_price',
                            'value' => [[
                                'currency' => 'USD',
                                $field => $msrp,
                                'marketplace_id' => 'ATVPDKIKX0DER',
                            ]],
                        ]],
                    ]);
                $data = $response->json();
                $data = is_array($data) ? $data : [];
                $rejected = $response->failed()
                    || ! empty($data['errors'])
                    || $this->listingsPatchFailureFromResponseBody($data) !== null;
                if (! $rejected) {
                    Log::info('Amazon list_price (MSRP) set', ['sku' => $sku, 'msrp' => $msrp, 'field' => $field]);

                    return;
                }
                Log::warning('Amazon list_price (MSRP) not accepted', [
                    'sku' => $sku,
                    'msrp' => $msrp,
                    'field' => $field,
                    'status' => $response->status(),
                    'response' => mb_substr(json_encode($data) ?: '', 0, 600),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Amazon list_price (MSRP) push failed', ['sku' => $sku, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Update product title (item_name) on Amazon via Listings Items API PATCH.
     * Returns ['success' => true] or ['errors' => [['code' => ..., 'message' => ...]]].
     */
    public function updateAmazonTitle($sku, $title, $maxRetries = 2)
    {
        $sku = trim($sku);
        $title = trim($title);
        if (empty($sku)) {
            Log::error('Amazon Title Update: Empty SKU provided');
            return ['errors' => [['code' => 'InvalidInput', 'message' => 'SKU is required.']]];
        }
        if (strlen($title) === 0) {
            Log::error('Amazon Title Update: Empty title provided', ['sku' => $sku]);
            return ['errors' => [['code' => 'InvalidInput', 'message' => 'Title cannot be empty.']]];
        }

        $sellerId = config('services.amazon_sp.seller_id');
        if (empty($sellerId)) {
            Log::error('Amazon Title Update: Seller ID not configured');
            return ['errors' => [['code' => 'ConfigurationError', 'message' => 'Amazon Seller ID is not configured.']]];
        }

        $amazonSku = null;
        $productType = null;
        $lastError = null;

        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            try {
                $forceRefresh = $attempt > 1;
                $accessToken = $this->getAccessToken($forceRefresh);
                if (empty($accessToken)) {
                    $lastError = ['errors' => [['code' => 'AuthenticationError', 'message' => 'Failed to get Amazon access token.']]];
                    if ($attempt < $maxRetries) {
                        sleep(1);
                        continue;
                    }
                    return $lastError;
                }

                if ($amazonSku === null) {
                    $amazonSku = $this->findAmazonSkuFormat($sku, $accessToken);
                    if (empty($amazonSku)) {
                        Log::error('Amazon Title Update: SKU not found in Amazon', ['sku' => $sku]);
                        return ['errors' => [['code' => 'InvalidInput', 'message' => 'SKU not found in Amazon.']]];
                    }
                }

                if ($productType === null) {
                    $productType = $this->getAmazonProductType($sku, $amazonSku, $accessToken);
                    if (empty($productType)) {
                        Log::error('Amazon Title Update: Product type not found', ['sku' => $sku]);
                        return ['errors' => [['code' => 'InvalidInput', 'message' => 'Product type not found for SKU.']]];
                    }
                }

                $encodedSku = rawurlencode($amazonSku);
                $endpoint = "https://sellingpartnerapi-na.amazon.com/listings/2021-08-01/items/{$sellerId}/{$encodedSku}?marketplaceIds=ATVPDKIKX0DER";

                $body = [
                    'productType' => $productType,
                    'patches' => [
                        [
                            'op' => 'replace',
                            'path' => '/attributes/item_name',
                            'value' => [
                                [
                                    'value' => $title,
                                    'language_tag' => 'en_US',
                                ],
                            ],
                        ],
                    ],
                ];

                Log::info('Amazon Title Update Request', [
                    'original_sku' => $sku,
                    'amazon_sku' => $amazonSku,
                    'productType' => $productType,
                    'title_length' => strlen($title),
                ]);

                $request = Http::withHeaders([
                    'x-amz-access-token' => $accessToken,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])->timeout(30);
                if (config('filesystems.default') === 'local') {
                    $request = $request->withoutVerifying();
                }
                $response = $request->patch($endpoint, $body);

                $responseData = $response->json();

                if ($response->failed()) {
                    Log::error('Amazon Title Update Failed', [
                        'sku' => $sku,
                        'status' => $response->status(),
                        'response' => $responseData,
                    ]);
                    $lastError = $responseData ?: [
                        'errors' => [['code' => 'RequestFailed', 'message' => 'HTTP ' . $response->status()]],
                    ];
                    if (in_array($response->status(), [401, 403, 500, 502, 503]) && $attempt < $maxRetries) {
                        sleep(1);
                        continue;
                    }
                    return $lastError;
                }

                if (isset($responseData['errors']) && ! empty($responseData['errors'])) {
                    Log::error('Amazon Title Update: API returned errors', ['sku' => $sku, 'errors' => $responseData['errors']]);
                    return $responseData;
                }

                Log::info('Amazon Title Update: SUCCESS', ['sku' => $sku, 'amazon_sku' => $amazonSku]);
                return ['success' => true];
            } catch (\Exception $e) {
                Log::error('Amazon Title Update Exception', [
                    'sku' => $sku,
                    'attempt' => $attempt,
                    'error' => $e->getMessage(),
                ]);
                $lastError = [
                    'errors' => [['code' => 'Exception', 'message' => $e->getMessage()]],
                ];
                if ($attempt < $maxRetries) {
                    sleep(1);
                    continue;
                }
                return $lastError;
            }
        }

        return $lastError ?: ['errors' => [['code' => 'UpdateFailed', 'message' => 'Failed to update title.']]];
    }

    public function updateTitle(string $sku, string $title): array
    {
        $result = $this->updateAmazonTitle($sku, $title);
        if (is_array($result) && ! empty($result['success'])) {
            return ['success' => true, 'message' => 'Amazon title updated.'];
        }
        $msg = 'Amazon title update failed.';
        if (is_array($result) && ! empty($result['errors'][0]['message'])) {
            $msg = (string) $result['errors'][0]['message'];
        } elseif (is_array($result) && ! empty($result['message'])) {
            $msg = (string) $result['message'];
        }

        return ['success' => false, 'message' => $msg];
    }

    /**
     * Update the package AND item size (inches) and weight (pounds) of a live listing from Dim/Wt Master.
     * Listings Items PATCH on the seller SKU; the whole dimensions object is replaced so the three sides always
     * travel together. A refusal of the item fields (or the package fields) is reported without stopping the other.
     *
     * @return array{success: bool, message: string}
     */
    public function updateDimWt(string $sku, float $length, float $width, float $height, float $weightLb): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return ['success' => false, 'message' => 'SKU is required.'];
        }
        $hasDims = $length > 0 && $width > 0 && $height > 0;
        if (! $hasDims && $weightLb <= 0) {
            return ['success' => false, 'message' => 'No dimensions or weight to send.'];
        }

        $sellerId = config('services.amazon_sp.seller_id');
        if (empty($sellerId)) {
            return ['success' => false, 'message' => 'Amazon Seller ID is not configured.'];
        }

        try {
            $accessToken = $this->getAccessToken();
            if (empty($accessToken)) {
                return ['success' => false, 'message' => 'Failed to get Amazon access token.'];
            }
            $amazonSku = $this->findAmazonSkuFormat($sku, $accessToken);
            if (empty($amazonSku)) {
                return ['success' => false, 'message' => 'SKU not found in Amazon.'];
            }
            $productType = $this->getAmazonProductType($sku, $amazonSku, $accessToken);
            if (empty($productType)) {
                return ['success' => false, 'message' => 'Product type not found for SKU.'];
            }

            $marketplaceId = 'ATVPDKIKX0DER';
            $dims = $hasDims ? [
                'length' => ['value' => round($length, 2), 'unit' => 'inches'],
                'width' => ['value' => round($width, 2), 'unit' => 'inches'],
                'height' => ['value' => round($height, 2), 'unit' => 'inches'],
                'marketplace_id' => $marketplaceId,
            ] : null;
            $weight = $weightLb > 0 ? ['value' => round($weightLb, 3), 'unit' => 'pounds', 'marketplace_id' => $marketplaceId] : null;

            // Package size / weight (what Amazon ships and bills by) and the item's own size / weight.
            $groups = ['package' => [], 'item' => []];
            if ($dims !== null) {
                $groups['package'][] = ['op' => 'replace', 'path' => '/attributes/item_package_dimensions', 'value' => [$dims]];
                $groups['item'][] = ['op' => 'replace', 'path' => '/attributes/item_dimensions', 'value' => [$dims]];
            }
            if ($weight !== null) {
                $groups['package'][] = ['op' => 'replace', 'path' => '/attributes/item_package_weight', 'value' => [$weight]];
                $groups['item'][] = ['op' => 'replace', 'path' => '/attributes/item_weight', 'value' => [$weight]];
            }

            $endpoint = 'https://sellingpartnerapi-na.amazon.com/listings/2021-08-01/items/'.$sellerId.'/'.rawurlencode($amazonSku).'?marketplaceIds='.$marketplaceId;
            $send = function (array $patches) use ($endpoint, $accessToken, $productType, $sku): array {
                $request = Http::withHeaders([
                    'x-amz-access-token' => $accessToken,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])->timeout(30);
                if (config('filesystems.default') === 'local') {
                    $request = $request->withoutVerifying();
                }
                $response = $request->patch($endpoint, ['productType' => $productType, 'patches' => $patches]);
                $body = $response->json();
                $body = is_array($body) ? $body : [];
                if ($response->failed()) {
                    $msg = trim((string) ($body['errors'][0]['message'] ?? '')) ?: 'HTTP '.$response->status();
                    Log::warning('Amazon dim/wt update failed', ['sku' => $sku, 'status' => $response->status(), 'response' => $body]);

                    return ['ok' => false, 'message' => $msg];
                }
                $issues = [];
                foreach ((array) ($body['issues'] ?? []) as $issue) {
                    if (is_array($issue) && strtoupper((string) ($issue['severity'] ?? '')) === 'ERROR') {
                        $issues[] = trim((string) ($issue['message'] ?? 'Amazon reported an error for this update.'));
                    }
                }
                $status = strtoupper((string) ($body['status'] ?? 'ACCEPTED'));
                if ($status !== 'ACCEPTED' || $issues !== []) {
                    Log::warning('Amazon dim/wt update not accepted', ['sku' => $sku, 'response' => $body]);

                    return ['ok' => false, 'message' => $issues !== [] ? implode(' ', array_slice($issues, 0, 2)) : 'Amazon did not accept the update (status: '.$status.').'];
                }

                return ['ok' => true, 'message' => ''];
            };

            // Everything in one request; when Amazon refuses it (a product type without the item fields, for example),
            // the package group and the item group are tried alone so one refusal does not stop the other.
            $all = $send(array_merge($groups['package'], $groups['item']));
            if ($all['ok']) {
                return ['success' => true, 'message' => 'Package and item dimensions and weight updated.'];
            }
            $done = [];
            $failed = [];
            foreach ($groups as $name => $patches) {
                $one = $send($patches);
                if ($one['ok']) {
                    $done[] = $name;
                } else {
                    $failed[] = $name.': '.$one['message'];
                }
            }
            if ($done === []) {
                return ['success' => false, 'message' => implode(' | ', $failed)];
            }

            return ['success' => true, 'message' => 'Partly: '.implode(' and ', $done).' dimensions and weight updated; '.implode(' | ', $failed)];
        } catch (\Throwable $e) {
            Log::warning('Amazon dim/wt update exception', ['sku' => $sku, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Listings Items PATCH returns HTTP 200 with status/issues; treat non-ACCEPTED and ERROR issues as failure.
     *
     * @param  array<string,mixed>  $body
     * @return array{errors: array<int, array{code?: string, message?: string}>}|null  Error payload or null if OK
     */
    private function listingsPatchFailureFromResponseBody(array $body): ?array
    {
        $errors = [];

        if (isset($body['status']) && is_string($body['status']) && strtoupper($body['status']) !== 'ACCEPTED') {
            $errors[] = [
                'code' => 'ListingsPatchNotAccepted',
                'message' => 'Amazon did not accept the price update (status: ' . $body['status'] . ').',
            ];
        }

        $issues = $body['issues'] ?? [];
        if (is_array($issues)) {
            foreach ($issues as $issue) {
                if (!is_array($issue)) {
                    continue;
                }
                $sev = strtoupper((string) ($issue['severity'] ?? ''));
                if ($sev !== 'ERROR') {
                    continue;
                }
                $errors[] = [
                    'code' => (string) ($issue['code'] ?? 'ListingIssue'),
                    'message' => trim((string) ($issue['message'] ?? 'Amazon reported an error for the listing update.')),
                ];
            }
        }

        if (empty($errors)) {
            return null;
        }

        return ['errors' => $errors];
    }

    /**
     * Read back listing price after PATCH (eventual consistency).
     *
     * @return array{errors: array<int, array{code?: string, message?: string}>}|null  Null when price matches
     */
    private function confirmPriceAfterListingsPatch(string $amazonSku, float $price, string $accessToken, ?float $salePrice = null): ?array
    {
        $anyFalse = false;
        $attempts = 6;

        for ($i = 0; $i < $attempts; $i++) {
            if ($i > 0) {
                usleep(1500000);
            } else {
                usleep(1000000);
            }

            $v = $this->verifyPriceUpdate($amazonSku, $price, $accessToken, $salePrice);
            if ($v === true) {
                return null;
            }
            if ($v === false) {
                $anyFalse = true;
            }
        }

        if ($anyFalse) {
            return [
                'errors' => [[
                    'code' => 'PriceVerificationFailed',
                    'message' => 'Amazon did not show the new price after the update. Check Seller Central or retry.',
                ]],
            ];
        }

        return [
            'errors' => [[
                'code' => 'PriceVerificationInconclusive',
                'message' => 'Could not read the listing price back from Amazon to confirm the update. Check Seller Central or retry in a minute.',
            ]],
        ];
    }

    /**
     * Extract "your" price from getListingsItem JSON (multiple shapes / includedData sets).
     *
     * @param  array<string,mixed>  $data
     */
    private function extractListingsItemYourPrice(array $data): ?float
    {
        $fromSchedule = function ($v): ?float {
            if ($v === null) {
                return null;
            }
            if (is_array($v) && isset($v[0]['schedule'][0]['value_with_tax'])) {
                return (float) $v[0]['schedule'][0]['value_with_tax'];
            }
            if (is_array($v) && isset($v[0]['value_with_tax'])) {
                return (float) $v[0]['value_with_tax'];
            }

            return null;
        };

        $fromOffer = function (array $o) use ($fromSchedule): ?float {
            foreach (['ourPrice', 'our_price'] as $k) {
                if (!isset($o[$k])) {
                    continue;
                }
                $p = $fromSchedule($o[$k]);
                if ($p !== null) {
                    return $p;
                }
            }

            return null;
        };

        $groups = [];
        $purchasable = $data['attributes']['purchasable_offer'] ?? null;
        if (is_array($purchasable)) {
            $groups[] = $purchasable;
        }
        if (is_array($data['offers'] ?? null)) {
            $groups[] = $data['offers'];
        }
        if (isset($data['summaries'][0]['offers']) && is_array($data['summaries'][0]['offers'])) {
            $groups[] = $data['summaries'][0]['offers'];
        }

        foreach ($groups as $rows) {
            $customer = $this->customerListingOffer($rows);
            if ($customer !== null && ($p = $fromOffer($customer)) !== null) {
                return $p;
            }
        }

        return null;
    }

    /**
     * Sales Price (discounted_price) on the customer offer.
     *
     * @param  array<string,mixed>  $data
     */
    private function extractListingsItemDiscountedPrice(array $data): ?float
    {
        $fromSchedule = function ($v): ?float {
            if ($v === null) {
                return null;
            }
            if (is_array($v) && isset($v[0]['schedule'][0]['value_with_tax'])) {
                return (float) $v[0]['schedule'][0]['value_with_tax'];
            }
            if (is_array($v) && isset($v[0]['value_with_tax'])) {
                return (float) $v[0]['value_with_tax'];
            }

            return null;
        };

        $groups = [];
        $purchasable = $data['attributes']['purchasable_offer'] ?? null;
        if (is_array($purchasable)) {
            $groups[] = $purchasable;
        }
        if (is_array($data['offers'] ?? null)) {
            $groups[] = $data['offers'];
        }

        foreach ($groups as $rows) {
            $customer = $this->customerListingOffer($rows);
            if ($customer === null) {
                continue;
            }
            foreach (['discountedPrice', 'discounted_price'] as $k) {
                if (! isset($customer[$k])) {
                    continue;
                }
                $p = $fromSchedule($customer[$k]);
                if ($p !== null) {
                    return $p;
                }
            }
        }

        return null;
    }

    private static function amazonAudienceIsBusiness(mixed $audience): bool
    {
        if (is_array($audience)) {
            $audience = $audience['value'] ?? $audience['displayName'] ?? '';
        }
        $audience = strtoupper(trim((string) $audience));

        return $audience === 'B2B' || str_contains($audience, 'BUSINESS');
    }

    /**
     * Sales Price that is running right now. A `discounted_price` schedule only applies between its
     * start_at and end_at; before/after that the customer sees Your Price.
     *
     * @param  mixed  $discounted  purchasable_offer[].discounted_price (list of {schedule: [...]})
     */
    public static function activeDiscountedPrice(mixed $discounted, ?int $now = null): ?float
    {
        if (! is_array($discounted)) {
            return null;
        }
        $now ??= time();
        $entries = array_is_list($discounted) ? $discounted : [$discounted];
        foreach ($entries as $entry) {
            $schedules = is_array($entry) && isset($entry['schedule']) && is_array($entry['schedule'])
                ? $entry['schedule']
                : (is_array($entry) && isset($entry['value_with_tax']) ? [$entry] : []);
            foreach ($schedules as $s) {
                if (! is_array($s) || ! isset($s['value_with_tax']) || ! is_numeric($s['value_with_tax'])
                    || (float) $s['value_with_tax'] < 0.01) {
                    continue;
                }
                $start = isset($s['start_at']) && is_string($s['start_at']) ? strtotime($s['start_at']) : false;
                $end = isset($s['end_at']) && is_string($s['end_at']) ? strtotime($s['end_at']) : false;
                if ($start !== false && $start > $now) {
                    continue;
                }
                if ($end !== false && $end <= $now) {
                    continue;
                }

                return round((float) $s['value_with_tax'], 2);
            }
        }

        return null;
    }

    /** Listings Items `offers` is the live offer; `attributes` is the submitted configuration. */
    public static function customerOfferPrice(array $offers, string $marketplaceId): ?float
    {
        foreach ($offers as $offer) {
            if (! is_array($offer) || ($offer['marketplaceId'] ?? $marketplaceId) !== $marketplaceId
                || strtoupper((string) ($offer['offerType'] ?? '')) !== 'B2C'
                || self::amazonAudienceIsBusiness($offer['audience'] ?? null)) {
                continue;
            }
            $amount = $offer['price']['amount'] ?? null;
            if (is_numeric($amount) && (float) $amount >= 0.01) {
                return round((float) $amount, 2);
            }
        }

        return null;
    }

    /**
     * Customer offer (Sell on Amazon). Business is listed first and is 5% under Your Price.
     *
     * @param  list<mixed>  $offers
     * @return array<string, mixed>|null
     */
    private function customerListingOffer(array $offers): ?array
    {
        foreach ($offers as $offer) {
            if (! is_array($offer)) {
                continue;
            }
            if (self::amazonAudienceIsBusiness($offer['audience'] ?? null)) {
                continue;
            }

            return $offer;
        }

        return null;
    }

    /**
     * Verify that the price was actually updated on Amazon
     * Returns: true if verified, false if price doesn't match, null if unable to verify
     */
    private function verifyPriceUpdate($amazonSku, $expectedPrice, $accessToken = null, $expectedSale = null)
    {
        try {
            $sellerId = config('services.amazon_sp.seller_id');
            if (empty($sellerId)) {
                Log::warning("Price verification: Seller ID not configured");
                return null;
            }

            $marketplaceId = $this->marketplaceId ?? config('services.amazon_sp.marketplace_id') ?: 'ATVPDKIKX0DER';
            
            // Get fresh token if not provided
            if (empty($accessToken)) {
                $accessToken = $this->getAccessToken();
                if (empty($accessToken)) {
                    Log::warning("Price verification: Could not get access token");
                    return null;
                }
            }
            
            $encodedSku = rawurlencode($amazonSku);
            $url = $this->endpoint . '/listings/2021-08-01/items/' . $sellerId . '/' . $encodedSku
                . '?marketplaceIds=' . rawurlencode((string) $marketplaceId)
                . '&includedData=' . rawurlencode('summaries,attributes,offers');
            
            $response = Http::withToken($accessToken)
                ->withHeaders([
                    'x-amz-access-token' => $accessToken,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])
                ->timeout(30)
                ->get($url);
            
            if ($response->failed()) {
                Log::warning("Price verification: Failed to fetch data", [
                    'sku' => $amazonSku,
                    'status' => $response->status(),
                    'response' => $response->json()
                ]);
                return null;
            }
            
            $data = $response->json();
            if (!is_array($data)) {
                return null;
            }

            $currentPrice = $this->extractListingsItemYourPrice($data);
            $currentSale = $this->extractListingsItemDiscountedPrice($data);
            
            if ($currentPrice === null) {
                Log::warning("Could not extract price from verification response", [
                    'sku' => $amazonSku,
                    'has_summaries' => isset($data['summaries']),
                    'has_attributes' => isset($data['attributes']),
                    'has_offers' => isset($data['offers']),
                    'response_keys' => array_keys($data)
                ]);
                return null;
            }
            
            // Customer price must be the S PRC we sent. A leftover Sale (CS 04 2W
            // $17.99 under Min $18.99) used to pass because Your Price matched.
            $customerHave = AmazonPushedPricePullService::customerPrice(
                $currentPrice,
                $currentSale
            );
            $customerWant = ($expectedSale !== null && (float) $expectedSale > 0)
                ? (float) $expectedSale
                : (float) $expectedPrice;
            $priceDiff = abs($currentPrice - $expectedPrice);
            $saleDiff = ($customerHave !== null) ? abs($customerHave - $customerWant) : null;
            $verified = $priceDiff < 0.02 && $saleDiff !== null && $saleDiff < 0.02;
            $intendedSale = $expectedSale !== null && (float) $expectedSale > 0
                && (int) round((float) $expectedSale * 100) < (int) round((float) $expectedPrice * 100);
            if (! $intendedSale && $currentSale !== null && $currentSale > 0
                && (int) round($currentSale * 100) !== (int) round($expectedPrice * 100)) {
                $verified = false;
            }
            
            Log::info("Price verification result", [
                'sku' => $amazonSku,
                'expected_price' => $expectedPrice,
                'current_price' => $currentPrice,
                'expected_sale' => $expectedSale,
                'current_sale' => $currentSale,
                'difference' => $priceDiff,
                'sale_difference' => $saleDiff,
                'verified' => $verified ? 'YES' : 'NO'
            ]);
            
            return $verified;
            
        } catch (\Exception $e) {
            Log::warning("Price verification exception", [
                'sku' => $amazonSku,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }
    
    /**
     * Get current price from Amazon for a SKU
     * Returns: price as float, or null if not found
     */
    public function getCurrentAmazonPrice($sku)
    {
        try {
            $sellerId = config('services.amazon_sp.seller_id');
            if (empty($sellerId)) {
                return null;
            }
            
            $accessToken = $this->getAccessToken();
            if (empty($accessToken)) {
                return null;
            }
            
            $amazonSku = $this->findAmazonSkuFormat($sku, $accessToken);
            if (empty($amazonSku)) {
                return null;
            }
            
            $encodedSku = rawurlencode($amazonSku);
            $marketplaceId = $this->marketplaceId ?? config('services.amazon_sp.marketplace_id') ?: 'ATVPDKIKX0DER';
            $url = $this->endpoint . '/listings/2021-08-01/items/' . $sellerId . '/' . $encodedSku
                . '?marketplaceIds=' . rawurlencode((string) $marketplaceId)
                . '&includedData=' . rawurlencode('summaries,attributes,offers');
            
            $response = Http::withToken($accessToken)
                ->withHeaders([
                    'x-amz-access-token' => $accessToken,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])
                ->timeout(30)
                ->get($url);
            
            if ($response->failed()) {
                return null;
            }
            
            $data = $response->json();
            if (!is_array($data)) {
                return null;
            }

            return $this->extractListingsItemYourPrice($data);
        } catch (\Exception $e) {
            Log::error("Error getting current Amazon price", [
                'sku' => $sku,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Find the correct SKU format in Amazon by trying different case variations
     * Returns the SKU format that works with Amazon API, or null if not found
     */
    /**
     * @param  string|null  $listingsMarketplaceId  e.g. ATVPDKIKX0DER. When null, uses
     *                                              config; pass explicitly when a caller
     *                                              (e.g. updateAmazonPriceUS) must align with a fixed region.
     */
    /**
     * Why the last findAmazonSkuFormat() returned null: 'throttled' (429 QuotaExceeded), 'denied' (401/403) or null (Amazon answered
     * 404 for every spelling = the SKU is not in this seller account). Lets a price push say what really happened.
     */
    private ?string $listingLookupFailure = null;

    private function findAmazonSkuFormat($sku, $accessToken = null, ?string $listingsMarketplaceId = null)
    {
        $this->listingLookupFailure = null;
        $sku = $this->normalizeListingsSellerSku(trim((string) $sku));
        if (empty($sku)) {
            return null;
        }

        $sellerId = config('services.amazon_sp.seller_id');
        if (empty($sellerId)) {
            return null;
        }

        // Use provided token or get new one
        if (empty($accessToken)) {
            $accessToken = $this->getAccessToken();
            if (empty($accessToken)) {
                return null;
            }
        }

        $collapsed = preg_replace('/\s+/u', ' ', $sku);
        $noSpaces = str_replace([' ', "\xc2\xa0"], '', $sku);
        $hyphenAsSpace = preg_replace('/\s+/u', ' ', str_replace(['-', '_'], ' ', $sku));
        $noSep = str_replace([' ', '-', '_', "\xc2\xa0"], '', $sku);

        // Generate case + spacing variations (Seller Central MSKU may omit spaces, e.g. "CS042W" vs "CS 04 2W")
        $variations = [
            $sku,
            $collapsed,
            $noSpaces,
            $hyphenAsSpace,
            str_replace([' ', "\xc2\xa0"], '', $hyphenAsSpace),
            $noSep,
            strtoupper($sku),
            strtoupper($collapsed),
            strtoupper($noSpaces),
            strtoupper($hyphenAsSpace),
            strtoupper(str_replace([' ', "\xc2\xa0"], '', $hyphenAsSpace)),
            strtoupper($noSep),
            strtolower($sku),
            strtolower($noSpaces),
            ucfirst(strtolower($sku)),
            ucwords(strtolower($sku)),
        ];

        $variations = array_values(array_unique(array_filter($variations, function ($v) {
            return $v !== null && $v !== '';
        })));

        $mp = $listingsMarketplaceId
            ?? ($this->marketplaceId ?: config('services.amazon_sp.marketplace_id') ?: 'ATVPDKIKX0DER');
        $marketplaceId = rawurlencode((string) $mp);
        $included = rawurlencode('summaries,attributes,productTypes,offers,fulfillmentAvailability');

        foreach ($variations as $skuVariation) {
            try {
                $encodedSku = rawurlencode($skuVariation);
                $url = $this->endpoint . '/listings/2021-08-01/items/' . $sellerId . '/' . $encodedSku
                    . '?marketplaceIds=' . $marketplaceId . '&includedData=' . $included;

                $response = Http::withHeaders([
                    'x-amz-access-token' => $accessToken,
                    'Content-Type' => 'application/json',
                ])->timeout(30)->get($url);

                if ($response->status() === 429) {
                    usleep(400000);
                    $response = Http::withHeaders([
                        'x-amz-access-token' => $accessToken,
                        'Content-Type' => 'application/json',
                    ])->timeout(30)->get($url);
                }

                if (in_array($response->status(), [401, 403], true)) {
                    Log::error('Listings Items API: access denied (fix LWA token refresh or add Listings role)', [
                        'status' => $response->status(),
                        'body' => $response->json(),
                    ]);
                    $this->listingLookupFailure = 'denied';

                    return null;
                }

                // Still throttled after the retry: the SKU was NOT checked. Stop here — the other spellings would only
                // burn more of the Listings quota — and let the caller report a throttle, not "offer not found".
                if ($response->status() === 429) {
                    Log::warning('Listings Items API: throttled (429) while looking for the SKU, stopping the spelling search', [
                        'sku' => $sku,
                    ]);
                    $this->listingLookupFailure = 'throttled';

                    return null;
                }

                // If successful (200), return this SKU format
                if ($response->successful()) {
                    $data = $response->json();
                    if (! is_array($data)) {
                        $data = [];
                    }
                    if (! empty($data['errors'])) {
                        continue;
                    }
                    $hasSummaries = ! empty($data['summaries']);
                    $hasAttributes = ! empty($data['attributes']);
                    $hasProductTypes = ! empty($data['productTypes']);
                    $hasSkuField = isset($data['sku']) && (string) $data['sku'] !== '';
                    $hasOffers = ! empty($data['offers']);
                    $hasFulfillment = ! empty($data['fulfillmentAvailability']);
                    if ($hasSummaries || $hasAttributes || $hasProductTypes || $hasSkuField
                        || $hasOffers || $hasFulfillment) {
                        $foundType = $this->extractProductTypeFromListingJson($data);
                        $foundAsin = $this->extractAsinFromListingJson($data);
                        $this->rememberListingTarget($sku, $skuVariation, $foundType, $foundAsin);
                        $this->rememberListingTarget($skuVariation, $skuVariation, $foundType, $foundAsin);
                        Log::info('Found matching SKU format in Amazon', [
                            'original_sku' => $sku,
                            'amazon_sku' => $skuVariation,
                            'has_summaries' => $hasSummaries,
                            'has_attributes' => $hasAttributes,
                            'product_type' => $foundType,
                            'asin' => $foundAsin,
                        ]);
                        return $skuVariation;
                    }
                }

                // If 404, try next variation
                // If other error (like 400 InvalidInput), also try next variation
                if ($response->status() === 404 || $response->status() === 400) {
                    continue;
                }

                // For other errors, log and continue
                if ($response->failed()) {
                    Log::debug("SKU variation failed", [
                        'sku_variation' => $skuVariation,
                        'status' => $response->status()
                    ]);
                    continue;
                }
            } catch (\Exception $e) {
                // Continue to next variation on exception
                Log::debug("Exception trying SKU variation", [
                    'sku_variation' => $skuVariation,
                    'error' => $e->getMessage()
                ]);
                continue;
            }
        }

        // None of the variations worked
        Log::warning("Could not find matching SKU format in Amazon", [
            'original_sku' => $sku,
            'tried_variations' => $variations
        ]);
        return null;
    }

    /**
     * Resolve the Amazon seller SKU + product type to use for Listings PATCH (bullets, description).
     * Prefers FBA/FBM MSKUs when the base SKU exists but has no product type (common for dual listings).
     *
     * @return array{amazon_sku: ?string, product_type: ?string}
     */
    private function resolveAmazonListingTarget(string $internalSku, ?string $accessToken = null): array
    {
        $internalSku = trim($internalSku);
        if ($internalSku === '') {
            return ['amazon_sku' => null, 'product_type' => null];
        }

        if (empty($accessToken)) {
            $accessToken = $this->getAccessToken();
        }
        if (empty($accessToken)) {
            return ['amazon_sku' => null, 'product_type' => null];
        }

        $bases = array_values(array_unique(array_filter([
            $internalSku,
            preg_replace('/\s+/u', ' ', $internalSku),
            str_replace([' ', "\xc2\xa0"], '', $internalSku),
        ])));

        $candidates = [];
        foreach ($bases as $base) {
            $candidates[] = $base;
            $candidates[] = $base.' FBA';
            $candidates[] = $base.' FBM';
        }
        $candidates = array_values(array_unique(array_filter($candidates)));

        $bestSku = null;
        $bestType = null;
        $bestScore = -1;

        foreach ($candidates as $candidate) {
            $amazonSku = $this->findAmazonSkuFormat($candidate, $accessToken, 'ATVPDKIKX0DER');
            if (empty($amazonSku)) {
                continue;
            }

            $productType = $this->fetchListingProductType($amazonSku, $accessToken);
            $score = $productType ? 10 : 1;
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestSku = $amazonSku;
                $bestType = $productType;
            }
            if ($productType) {
                break;
            }
        }

        if ($bestSku && empty($bestType)) {
            $bestType = $this->resolveProductTypeFromCaches($internalSku, $bestSku);
        }

        if ($bestSku && empty($bestType)) {
            $asin = ($this->cachedListingTarget($bestSku) ?? [])['asin']
                ?? ($this->cachedListingTarget($internalSku) ?? [])['asin']
                ?? $this->lookupAsinFromListingsReport($internalSku);
            if ($asin) {
                $catalog = $this->getCatalogItemByAsin($asin);
                $bestType = $this->extractProductTypeFromListingJson(is_array($catalog) ? $catalog : []);
            }
        }

        if ($bestSku && empty($bestType)) {
            Log::warning('resolveAmazonListingTarget: product type unresolved', [
                'internal_sku' => $internalSku,
                'amazon_sku' => $bestSku,
            ]);
        } elseif ($bestSku && $bestType && $bestSku !== $internalSku) {
            Log::info('resolveAmazonListingTarget: using alternate Amazon MSKU', [
                'internal_sku' => $internalSku,
                'amazon_sku' => $bestSku,
                'product_type' => $bestType,
            ]);
        }

        return ['amazon_sku' => $bestSku, 'product_type' => $bestType];
    }

    private function fetchListingProductType(string $amazonSku, string $accessToken): ?string
    {
        $sellerId = config('services.amazon_sp.seller_id');
        if (empty($sellerId)) {
            return null;
        }

        // Price PATCH always uses ATVPDKIKX0DER. A different .env marketplace here
        // 404s the listing even when findAmazonSkuFormat already found it on US.
        $marketplaceId = rawurlencode('ATVPDKIKX0DER');
        $included = rawurlencode('summaries,productTypes,attributes');
        $url = $this->endpoint.'/listings/2021-08-01/items/'.$sellerId.'/'.rawurlencode($amazonSku)
            .'?marketplaceIds='.$marketplaceId.'&includedData='.$included;

        try {
            $response = Http::withHeaders([
                'x-amz-access-token' => $accessToken,
                'Content-Type' => 'application/json',
            ])->timeout(30)->get($url);

            if ($response->status() === 429) {
                usleep(400000);
                $response = Http::withHeaders([
                    'x-amz-access-token' => $accessToken,
                    'Content-Type' => 'application/json',
                ])->timeout(30)->get($url);
            }

            if (! $response->successful()) {
                Log::warning('fetchListingProductType: listings GET failed', [
                    'amazon_sku' => $amazonSku,
                    'status' => $response->status(),
                    'body' => $response->json(),
                ]);

                return null;
            }

            $data = $response->json() ?? [];
            $type = $this->extractProductTypeFromListingJson(is_array($data) ? $data : []);
            $asin = $this->extractAsinFromListingJson(is_array($data) ? $data : []);
            $this->rememberListingTarget($amazonSku, $amazonSku, $type, $asin);
            if (! $type) {
                Log::warning('fetchListingProductType: listing has no productType', [
                    'amazon_sku' => $amazonSku,
                    'asin' => $asin,
                    'summary_keys' => array_keys($data['summaries'][0] ?? []),
                    'has_productTypes' => ! empty($data['productTypes']),
                ]);
            }

            return $type;
        } catch (\Throwable $e) {
            Log::warning('fetchListingProductType failed', ['amazon_sku' => $amazonSku, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function extractProductTypeFromListingJson(array $data): ?string
    {
        foreach ($data['summaries'] ?? [] as $summary) {
            if (! is_array($summary)) {
                continue;
            }
            foreach (['productType', 'product_type'] as $key) {
                $fromSummary = trim((string) ($summary[$key] ?? ''));
                if ($fromSummary !== '') {
                    return $fromSummary;
                }
            }
        }

        foreach ($data['productTypes'] ?? [] as $pt) {
            if (is_string($pt) && trim($pt) !== '') {
                return trim($pt);
            }
            if (! is_array($pt)) {
                continue;
            }
            $fromTypes = trim((string) ($pt['productType'] ?? $pt['product_type'] ?? ''));
            if ($fromTypes !== '') {
                return $fromTypes;
            }
        }

        $attrs = $data['attributes'] ?? [];
        if (is_array($attrs)) {
            $fromAttr = $this->scalarFromAmazonAttribute(
                $attrs['product_type'] ?? $attrs['productType'] ?? null
            );
            if ($fromAttr !== null && $fromAttr !== '') {
                return $fromAttr;
            }
        }

        return null;
    }

    private function extractAsinFromListingJson(array $data): ?string
    {
        foreach ($data['summaries'] ?? [] as $summary) {
            if (! is_array($summary)) {
                continue;
            }
            $asin = trim((string) ($summary['asin'] ?? $summary['asin1'] ?? ''));
            if ($asin !== '') {
                return $asin;
            }
        }

        foreach ($data['identifiers'] ?? [] as $block) {
            if (! is_array($block)) {
                continue;
            }
            foreach ($block['identifiers'] ?? [] as $id) {
                if (! is_array($id)) {
                    continue;
                }
                $type = strtoupper((string) ($id['identifierType'] ?? $id['type'] ?? ''));
                $value = trim((string) ($id['identifier'] ?? $id['value'] ?? ''));
                if ($type === 'ASIN' && $value !== '') {
                    return $value;
                }
            }
        }

        return null;
    }

    private function scalarFromAmazonAttribute(mixed $raw): ?string
    {
        if (is_string($raw)) {
            $trim = trim($raw);

            return $trim !== '' ? $trim : null;
        }
        if (! is_array($raw) || $raw === []) {
            return null;
        }
        if (isset($raw['value']) && is_scalar($raw['value'])) {
            $trim = trim((string) $raw['value']);

            return $trim !== '' ? $trim : null;
        }
        $first = $raw[0] ?? null;
        if (is_string($first)) {
            $trim = trim($first);

            return $trim !== '' ? $trim : null;
        }
        if (is_array($first) && isset($first['value']) && is_scalar($first['value'])) {
            $trim = trim((string) $first['value']);

            return $trim !== '' ? $trim : null;
        }

        return null;
    }

    /**
     * @return array{amazon_sku: string, product_type: ?string, asin: ?string}|null
     */
    private function cachedListingTarget(string $sku): ?array
    {
        $key = strtoupper($this->normalizeListingsSellerSku($sku));

        return $key !== '' ? ($this->listingTargetCache[$key] ?? null) : null;
    }

    private function rememberListingTarget(string $key, string $amazonSku, ?string $productType, ?string $asin): void
    {
        $norm = strtoupper($this->normalizeListingsSellerSku($key));
        if ($norm === '') {
            return;
        }
        $prev = $this->listingTargetCache[$norm] ?? [];
        $this->listingTargetCache[$norm] = [
            'amazon_sku' => $amazonSku,
            'product_type' => $productType ?: ($prev['product_type'] ?? null),
            'asin' => $asin ?: ($prev['asin'] ?? null),
        ];
    }

    private function resolveProductTypeFromCaches(string $internalSku, ?string $amazonSku = null): ?string
    {
        foreach (array_filter([$amazonSku, $internalSku]) as $key) {
            $cached = $this->cachedListingTarget((string) $key);
            if (! empty($cached['product_type'])) {
                return $cached['product_type'];
            }
        }

        return null;
    }

    /**
     * Last-resort product type for a price-only Listings PATCH.
     */
    private function fallbackProductTypeForPricePatch(string $sku, string $amazonSku, string $accessToken): ?string
    {
        $fromCache = $this->resolveProductTypeFromCaches($sku, $amazonSku);
        if ($fromCache) {
            return $fromCache;
        }

        foreach (array_filter([$amazonSku, $sku]) as $key) {
            $fromReport = $this->lookupListingMetaFromReport((string) $key)['product_type'] ?? null;
            if ($fromReport && preg_match('/^[A-Z][A-Z0-9_]+$/', $fromReport)) {
                return $fromReport;
            }
        }

        $asin = ($this->cachedListingTarget($amazonSku) ?? [])['asin']
            ?? ($this->cachedListingTarget($sku) ?? [])['asin']
            ?? $this->lookupAsinFromListingsReport($amazonSku)
            ?? $this->lookupAsinFromListingsReport($sku);
        if ($asin) {
            $catalog = $this->getCatalogItemByAsin($asin);
            $fromCatalog = $this->extractProductTypeFromListingJson(is_array($catalog) ? $catalog : []);
            if ($fromCatalog) {
                $this->rememberListingTarget($sku, $amazonSku, $fromCatalog, $asin);
                $this->rememberListingTarget($amazonSku, $amazonSku, $fromCatalog, $asin);

                return $fromCatalog;
            }
        }

        Log::warning('Amazon Price Update: using PRODUCT fallback for price PATCH', [
            'sku' => $sku,
            'amazon_sku' => $amazonSku,
            'asin' => $asin,
        ]);

        return 'PRODUCT';
    }

    /**
     * @return array{asin: ?string, product_type: ?string}
     */
    private function lookupListingMetaFromReport(string $sku): array
    {
        $empty = ['asin' => null, 'product_type' => null];
        if (! Schema::hasTable('amazon_listings_raw') || ! Schema::hasColumn('amazon_listings_raw', 'seller_sku')) {
            return $empty;
        }

        $sku = $this->normalizeListingsSellerSku($sku);
        if ($sku === '') {
            return $empty;
        }

        $noSpace = str_replace([' ', "\xc2\xa0", '-', '_'], '', $sku);
        $query = DB::table('amazon_listings_raw')
            ->where(function ($q) use ($sku, $noSpace) {
                $q->where('seller_sku', $sku)
                    ->orWhere('seller_sku', $sku.' FBA')
                    ->orWhere('seller_sku', $sku.' FBM')
                    ->orWhere('seller_sku', 'like', $sku.' %')
                    ->orWhereRaw('REPLACE(REPLACE(REPLACE(seller_sku, " ", ""), "-", ""), "_", "") = ?', [$noSpace]);
            })
            ->orderByRaw('CASE WHEN seller_sku = ? THEN 0 WHEN seller_sku = ? THEN 1 ELSE 2 END', [$sku, $sku.' FBA']);

        $select = ['asin1'];
        if (Schema::hasColumn('amazon_listings_raw', 'product_type')) {
            $select[] = 'product_type';
        }
        $row = $query->first($select);
        if (! $row) {
            return $empty;
        }

        $asin = trim((string) ($row->asin1 ?? ''));
        $type = trim((string) ($row->product_type ?? ''));

        return [
            'asin' => $asin !== '' ? $asin : null,
            'product_type' => $type !== '' ? $type : null,
        ];
    }

    private function lookupAsinFromListingsReport(string $sku): ?string
    {
        return $this->lookupListingMetaFromReport($sku)['asin'];
    }

    public function getAmazonProductType($sku, $amazonSku = null, $accessToken = null)
    {
        try {
            $sku = trim($sku);
            if ($sku === '') {
                Log::warning('getAmazonProductType: Empty SKU provided');

                return null;
            }

            $fromCache = $this->resolveProductTypeFromCaches($sku, $amazonSku);
            if ($fromCache) {
                return $fromCache;
            }

            if (empty($accessToken)) {
                $accessToken = $this->getAccessToken();
                if (empty($accessToken)) {
                    Log::warning('getAmazonProductType: Failed to get access token', ['sku' => $sku]);

                    return null;
                }
            }

            if (! empty($amazonSku)) {
                $direct = $this->fetchListingProductType($amazonSku, $accessToken);
                if ($direct) {
                    return $direct;
                }
            }

            $resolved = $this->resolveAmazonListingTarget($sku, $accessToken);
            if (! empty($resolved['product_type'])) {
                return $resolved['product_type'];
            }

            return $this->resolveProductTypeFromCaches($sku, $amazonSku ?: ($resolved['amazon_sku'] ?? null));
        } catch (\Exception $e) {
            Log::error('getAmazonProductType: Exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

 public function getinventory()
{
   $accessToken = $this->getAccessTokenV1();
        info('Access Token', [$accessToken]);

        $marketplaceId = config('services.amazon_sp.marketplace_id');

        // Step 1: Request the report
        $response = Http::withoutVerifying()->withHeaders([
            'x-amz-access-token' => $accessToken,
        ])->post('https://sellingpartnerapi-na.amazon.com/reports/2021-06-30/reports', [
            'reportType' => 'GET_MERCHANT_LISTINGS_ALL_DATA',
            'marketplaceIds' => [$marketplaceId],
        ]);

        Log::error('Report Request Response: ' . $response->body());
        $reportId = $response['reportId'] ?? null;
        if (!$reportId) {
            Log::error('Failed to request report.');
            return;
        }

        // Step 2: Wait for report generation
        do {
            sleep(15);
            $status = Http::withoutVerifying()->withHeaders([
                'x-amz-access-token' => $accessToken,
            ])->get("https://sellingpartnerapi-na.amazon.com/reports/2021-06-30/reports/{$reportId}");
            $processingStatus = $status['processingStatus'] ?? 'UNKNOWN';
            Log::info("Waiting... Status: $processingStatus");
        } while ($processingStatus !== 'DONE');

        $documentId = $status['reportDocumentId'];
        $doc = Http::withoutVerifying()->withHeaders([
            'x-amz-access-token' => $accessToken,
        ])->get("https://sellingpartnerapi-na.amazon.com/reports/2021-06-30/documents/{$documentId}");

        $url = $doc['url'] ?? null;
        $compression = $doc['compressionAlgorithm'] ?? 'GZIP';


        if (!$url) {
            Log::error('Document URL not found.');
            return;
        }

        // Step 3: Download and parse the data
            $csv = file_get_contents($url);
            $csv = strtoupper($compression) === 'GZIP' ? gzdecode($csv) : $csv;
        if (!$csv) {
            Log::error('Failed to decode report content.');
            return;
        }


        $lines = explode("\n", $csv);
        $headers = explode("\t", array_shift($lines));

        foreach ($lines as $line) {
            $row = str_getcsv($line, "\t");
            if (count($row) < count($headers)) continue;

            $data = array_combine($headers, $row);

            // Fulfillment channel filter
            // if (($data['fulfillment-channel'] ?? '') !== 'DEFAULT') continue;

            $asin = $data['asin1'] ?? null;
            $sku = isset($data['seller-sku']) ? preg_replace('/[^\x20-\x7E]/', '', trim($data['seller-sku'])) : null;
            $price = isset($data['price']) && is_numeric($data['price']) ? $data['price'] : null;
            $quantity = isset($data['quantity']) && is_numeric($data['quantity']) ? $data['quantity'] : null;
            ProductStockMapping::where('sku', $sku)->update([
                    'inventory_amazon' => $quantity,
                ]);
        }
    }

    /**
     * Insert a batch with up to 3 retries on failure.
     */
    private function insertBatchWithRetry(array $batch): int
    {
        $count = count($batch);
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                AmazonListingRaw::insert($batch);
                return $count;
            } catch (\Throwable $e) {
                Log::warning('Amazon Listings Report: Batch insert failed', [
                    'attempt' => $attempt,
                    'count' => $count,
                    'error' => $e->getMessage(),
                ]);
                if ($attempt < 3) {
                    sleep(2);
                } else {
                    throw $e;
                }
            }
        }
        return 0;
    }

    /**
     * Request GET_MERCHANT_LISTINGS_ALL_DATA report, download, parse and store all rows in amazon_listings_raw.
     * Uses SP-API credentials from config (services.amazon_sp).
     * Reports API returns a single document. Includes retry logic, download verification, and comprehensive logging.
     * Returns ['success' => true, 'count' => N] or ['success' => false, 'message' => '...'].
     */
    public function fetchAndStoreListingsReport(): array
    {
        try {
            set_time_limit(3600); // Allow up to 1 hour for polling + download + parse
            Log::info('Amazon Listings Report: Starting import', [
                'memory_limit' => ini_get('memory_limit'),
                'max_execution_time' => ini_get('max_execution_time'),
                'marketplace_id' => config('services.amazon_sp.marketplace_id'),
            ]);

            $accessToken = $this->getAccessToken();
            if (!$accessToken) {
                return ['success' => false, 'message' => 'Could not obtain Amazon API access token. Check SPAPI credentials in .env.'];
            }

            $marketplaceId = config('services.amazon_sp.marketplace_id');
            if (empty($marketplaceId)) {
                return ['success' => false, 'message' => 'SPAPI_MARKETPLACE_ID is not set in .env.'];
            }

            // Step 1: Request the report
            $reportRequestUrl = 'https://sellingpartnerapi-na.amazon.com/reports/2021-06-30/reports';
            $reportPayload = [
                'reportType' => 'GET_MERCHANT_LISTINGS_ALL_DATA',
                'marketplaceIds' => [$marketplaceId],
            ];
            Log::info('Amazon Listings Report: Requesting report', [
                'url' => $reportRequestUrl,
                'payload' => $reportPayload,
            ]);

            $response = Http::withoutVerifying()->timeout(30)->withHeaders([
                'x-amz-access-token' => $accessToken,
                'Content-Type' => 'application/json',
            ])->post($reportRequestUrl, $reportPayload);

            $body = $response->json();
            $reportId = $body['reportId'] ?? null;
            if (!$reportId) {
                Log::error('Amazon Listings Report: Failed to request report', [
                    'status' => $response->status(),
                    'response' => $body,
                ]);
                return ['success' => false, 'message' => 'Failed to request report: ' . ($body['errors'][0]['message'] ?? $response->body())];
            }

            Log::info('Amazon Listings Report: Report requested', ['report_id' => $reportId]);

            // Step 2: Poll until report is DONE (max 60 minutes)
            $maxWait = 60;
            $waited = 0;
            $pollCount = 0;
            $statusUrl = "https://sellingpartnerapi-na.amazon.com/reports/2021-06-30/reports/{$reportId}";
            do {
                sleep(15);
                $waited += 15;
                $pollCount++;
                Log::info('Amazon Listings Report: Polling status', [
                    'poll_count' => $pollCount,
                    'waited_seconds' => $waited,
                    'url' => $statusUrl,
                ]);

                $statusResponse = Http::withoutVerifying()->timeout(30)->withHeaders([
                    'x-amz-access-token' => $accessToken,
                ])->get($statusUrl);

                $status = $statusResponse->json();
                $processingStatus = $status['processingStatus'] ?? 'UNKNOWN';

                Log::info('Amazon Listings Report: Poll response', [
                    'processing_status' => $processingStatus,
                    'response_keys' => array_keys($status),
                ]);

                if ($processingStatus === 'CANCELLED' || $processingStatus === 'FATAL') {
                    Log::error('Amazon Listings Report: Report failed', ['status' => $processingStatus, 'response' => $status]);
                    return ['success' => false, 'message' => 'Report processing status: ' . $processingStatus];
                }
                if ($waited >= $maxWait * 60) {
                    Log::error('Amazon Listings Report: Poll timeout', ['waited_seconds' => $waited]);
                    return ['success' => false, 'message' => 'Report timed out waiting for DONE.'];
                }
            } while ($processingStatus !== 'DONE');

            $documentId = $status['reportDocumentId'] ?? null;
            if (!$documentId) {
                Log::error('Amazon Listings Report: Document ID missing', ['status_response' => $status]);
                return ['success' => false, 'message' => 'Report document ID missing.'];
            }

            Log::info('Amazon Listings Report: Report DONE', ['document_id' => $documentId]);

            // Step 3: Get document URL
            $docUrl = "https://sellingpartnerapi-na.amazon.com/reports/2021-06-30/documents/{$documentId}";
            $docResponse = Http::withoutVerifying()->timeout(30)->withHeaders([
                'x-amz-access-token' => $accessToken,
            ])->get($docUrl);

            $doc = $docResponse->json();
            $url = $doc['url'] ?? null;
            $compression = $doc['compressionAlgorithm'] ?? 'GZIP';

            Log::info('Amazon Listings Report: Document metadata', [
                'compression' => $compression,
                'url_present' => !empty($url),
            ]);

            if (!$url) {
                Log::error('Amazon Listings Report: Document URL missing', ['doc' => $doc]);
                return ['success' => false, 'message' => 'Report document URL not found.'];
            }

            // Step 4: Download document with retry (critical - partial download causes missing rows)
            $maxRetries = 3;
            $rawContent = null;
            $expectedBytes = null;
            for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
                Log::info('Amazon Listings Report: Downloading document', [
                    'attempt' => $attempt,
                    'max_retries' => $maxRetries,
                    'url_length' => strlen($url),
                ]);

                $downloadResponse = Http::timeout(180)->withHeaders(['Accept' => '*/*'])->get($url);
                $rawContent = $downloadResponse->body();
                $bytesReceived = strlen($rawContent);
                $contentLength = $downloadResponse->header('Content-Length');
                if ($contentLength !== null && is_numeric($contentLength)) {
                    $expectedBytes = (int) $contentLength;
                }

                Log::info('Amazon Listings Report: Download result', [
                    'attempt' => $attempt,
                    'bytes_received' => $bytesReceived,
                    'expected_bytes' => $expectedBytes,
                    'status' => $downloadResponse->status(),
                    'complete' => $expectedBytes === null ? 'unknown' : ($bytesReceived >= $expectedBytes ? 'yes' : 'no'),
                ]);

                // Verify download completeness when Content-Length is available
                if ($expectedBytes !== null && $bytesReceived < $expectedBytes) {
                    Log::warning('Amazon Listings Report: Possible truncated download', [
                        'bytes_received' => $bytesReceived,
                        'expected' => $expectedBytes,
                        'short_by' => $expectedBytes - $bytesReceived,
                    ]);
                    if ($attempt < $maxRetries) {
                        sleep(5);
                        continue;
                    }
                    return ['success' => false, 'message' => 'Report download truncated: received ' . $bytesReceived . ' bytes, expected ' . $expectedBytes];
                }

                if ($downloadResponse->successful() && $bytesReceived > 0) {
                    break;
                }
                if ($attempt < $maxRetries) {
                    sleep(5);
                } else {
                    return ['success' => false, 'message' => 'Failed to download report after ' . $maxRetries . ' attempts. Bytes: ' . $bytesReceived];
                }
            }

            $csv = strtoupper($compression) === 'GZIP' ? gzdecode($rawContent) : $rawContent;
            if ($csv === false || $csv === '') {
                Log::error('Amazon Listings Report: GZIP decode failed', [
                    'compression' => $compression,
                    'raw_size' => strlen($rawContent ?? ''),
                ]);
                return ['success' => false, 'message' => 'Failed to decode report content (GZIP).'];
            }

            $csvLength = strlen($csv);
            Log::info('Amazon Listings Report: Content decoded', ['csv_bytes' => $csvLength]);

            $lines = explode("\n", trim($csv));
            $lineCount = count($lines);
            Log::info('Amazon Listings Report: Lines parsed', [
                'total_lines' => $lineCount,
                'memory_usage_mb' => round(memory_get_usage(true) / 1024 / 1024, 2),
            ]);

            if (empty($lines)) {
                return ['success' => false, 'message' => 'Report has no content.'];
            }
            $headers = array_map('trim', explode("\t", array_shift($lines)));
            $headerCount = count($headers);
            $reportImportedAt = now()->toDateTimeString();

            Log::info('Amazon Listings Report: Headers', [
                'count' => $headerCount,
                'sample' => array_slice($headers, 0, 5),
            ]);

            // Replace existing data with this report snapshot
            AmazonListingRaw::query()->delete();

            $inserted = 0;
            $batch = [];
            $batchSize = 200;
            $skippedInvalid = 0;
            $lineIndex = 0;
            foreach ($lines as $line) {
                $lineIndex++;
                $line = trim($line);
                if ($line === '') continue;
                $row = str_getcsv($line, "\t");
                if (count($row) < count($headers)) {
                    $skippedInvalid++;
                    continue;
                }
                if (count($row) > count($headers)) {
                    $row = array_slice($row, 0, count($headers));
                }
                $data = array_combine($headers, $row);
                if ($data === false) {
                    $skippedInvalid++;
                    continue;
                }
                $sellerSku = isset($data['seller-sku']) ? preg_replace('/[^\x20-\x7E]/', '', trim($data['seller-sku'])) : null;
                $asin1 = isset($data['asin1']) ? trim($data['asin1']) : null;

                // Map report columns to our system fields (report uses hyphenated names)
                $listPrice = isset($data['list-price']) && is_numeric($data['list-price'])
                    ? (float) $data['list-price']
                    : (isset($data['list_price']) && is_numeric($data['list_price']) ? (float) $data['list_price'] : null);
                $minAdvertisedPrice = isset($data['minimum-advertised-price']) && is_numeric($data['minimum-advertised-price'])
                    ? (float) $data['minimum-advertised-price']
                    : (isset($data['minimum_advertised_price']) && is_numeric($data['minimum_advertised_price']) ? (float) $data['minimum_advertised_price'] : null);

                // Preserve all image columns in raw_data (report may have image-url, image-url-1..9)
                $imageKeys = ['image-url'];
                for ($i = 1; $i <= 9; $i++) {
                    $imageKeys[] = 'image-url-' . $i;
                }
                foreach ($imageKeys as $imgKey) {
                    if (isset($data[$imgKey]) && is_string($data[$imgKey]) && trim($data[$imgKey]) !== '') {
                        $data[$imgKey] = trim($data[$imgKey]);
                    }
                }

                $rawJson = json_encode($data, JSON_UNESCAPED_UNICODE);
                if ($rawJson === false || json_last_error() !== JSON_ERROR_NONE) {
                    Log::warning('Amazon Listings Report: json_encode failed for row', [
                        'json_error' => json_last_error_msg(),
                        'seller_sku' => $sellerSku,
                        'line_index' => $lineIndex,
                    ]);
                    $skippedInvalid++;
                    continue;
                }

                $rowData = [
                    'report_imported_at' => $reportImportedAt,
                    'seller_sku' => $sellerSku,
                    'asin1' => $asin1,
                    'raw_data' => $rawJson,
                    'created_at' => now()->toDateTimeString(),
                    'updated_at' => now()->toDateTimeString(),
                ];
                $tableName = (new AmazonListingRaw)->getTable();

                // Thumbnail from report: image-url or first of image-url-1..9
                $thumbnailUrl = null;
                if (! empty(trim((string) ($data['image-url'] ?? '')))) {
                    $thumbnailUrl = trim($data['image-url']);
                } else {
                    for ($i = 1; $i <= 9; $i++) {
                        $v = $data['image-url-' . $i] ?? '';
                        if (is_string($v) && trim($v) !== '') {
                            $thumbnailUrl = trim($v);
                            break;
                        }
                    }
                }
                if (Schema::hasColumn($tableName, 'thumbnail_image')) {
                    $rowData['thumbnail_image'] = $thumbnailUrl;
                }

                if (Schema::hasColumn($tableName, 'list_price')) {
                    $rowData['list_price'] = $listPrice;
                }
                if (Schema::hasColumn($tableName, 'minimum_advertised_price')) {
                    $rowData['minimum_advertised_price'] = $minAdvertisedPrice;
                }
                $condType = $data['condition-type'] ?? $data['condition_type'] ?? null;
                if (Schema::hasColumn($tableName, 'condition_type')) {
                    $condType = ($condType !== null && $condType !== '') ? trim((string) $condType) : null;
                    $rowData['condition_type'] = $condType;
                    $rowData['condition_type_display'] = $condType !== null ? self::mapConditionType($condType) : null;
                }
                $reportQty = $data['quantity'] ?? $data['Quantity'] ?? null;
                if (Schema::hasColumn($tableName, 'quantity')) {
                    $rowData['quantity'] = ($reportQty !== null && $reportQty !== '' && is_numeric($reportQty))
                        ? (int) $reportQty
                        : null;
                }
                $batch[] = $rowData;
                if (count($batch) >= $batchSize) {
                    $inserted += $this->insertBatchWithRetry($batch);
                    $batch = [];
                    if ($inserted % 1000 === 0 && $inserted > 0) {
                        Log::info('Amazon Listings Report: Progress', [
                            'inserted' => $inserted,
                            'memory_mb' => round(memory_get_usage(true) / 1024 / 1024, 2),
                        ]);
                    }
                }
            }
            if (!empty($batch)) {
                $inserted += $this->insertBatchWithRetry($batch);
            }

            if ($skippedInvalid > 0) {
                Log::info('Amazon Listings Report: Skipped invalid rows', ['count' => $skippedInvalid]);
            }
            Log::info('Amazon Listings Report: Import complete', [
                'total_inserted' => $inserted,
                'skipped_invalid' => $skippedInvalid,
                'memory_mb' => round(memory_get_usage(true) / 1024 / 1024, 2),
            ]);
            return ['success' => true, 'count' => $inserted];
        } catch (\Throwable $e) {
            Log::error('Amazon Listings Report: Exception', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Field mapping: Amazon API/UI field names → our amazon_listings_raw columns.
     */
    private static function amazonFieldMapping(): array
    {
        return [
            'item_name' => 'item_name',
            'product_title' => 'item_name',
            'brand' => 'brand',
            'bullet_point' => 'bullet_point',
            'product_description' => 'product_description',
            'model_number' => 'model_number',
            'manufacturer' => 'manufacturer',
            'part_number' => 'part_number',
            'product_id' => 'product_id',
            'color' => 'color',
            'material' => 'material',
            'style' => 'style',
            'item_dimensions' => 'item_dimensions',
            'exterior_finish' => 'exterior_finish',
            'voltage' => 'voltage',
            'noise_level' => 'noise_level',
            'country_of_origin' => 'country_of_origin',
            'warranty_description' => 'warranty_description',
            'included_components' => 'included_components',
            'number_of_items' => 'number_of_items',
            'assembly_required' => 'assembly_required',
            'handling_time' => 'handling_time',
            'minimum_advertised_price' => 'minimum_advertised_price',
            'list_price' => 'list_price',
            'merchant_shipping_group' => 'merchant_shipping_group',
            'item_type_keyword' => 'item_type_keyword',
            'generic_keyword' => 'generic_keyword',
        ];
    }

    /**
     * Get Catalog Item details by ASIN for product attributes enrichment.
     * Uses Catalog Items API v2022-04-01.
     * @param array{catalog_raw?: array} $context Optional - stores raw response for debug
     */
    public function getCatalogItemByAsin(string $asin, array &$context = [], ?string $includedData = null): ?array
    {
        try {
            $accessToken = $this->getAccessToken();
            if (! $accessToken) {
                Log::warning('Catalog API: No access token');
                return null;
            }
            $marketplaceId = config('services.amazon_sp.marketplace_id') ?: $this->marketplaceId;
            if (empty($marketplaceId)) {
                Log::warning('Catalog API: No marketplace_id configured');
                return null;
            }
            $includedData = $includedData
                ?: 'attributes,dimensions,identifiers,productTypes,summaries';
            $asinEncoded = rawurlencode($asin);
            $url = 'https://sellingpartnerapi-na.amazon.com/catalog/2022-04-01/items/' . $asinEncoded
                . '?marketplaceIds=' . $marketplaceId
                . '&includedData=' . rawurlencode($includedData);

            Log::info('Catalog API: Calling getCatalogItem', ['asin' => $asin, 'url' => $url]);

            $response = Http::withoutVerifying()->timeout(30)->withHeaders([
                'x-amz-access-token' => $accessToken,
                'Content-Type' => 'application/json',
            ])->get($url);

            $body = $response->json();
            $status = $response->status();

            if ($response->failed()) {
                Log::warning('Catalog API: Request failed', [
                    'asin' => $asin,
                    'status' => $status,
                    'body' => $body,
                ]);
                return null;
            }

            $context['catalog_raw'] = $body;
            Log::info('Catalog API: Success', [
                'asin' => $asin,
                'has_summaries' => ! empty($body['summaries']),
                'has_attributes' => ! empty($body['attributes']),
                'has_dimensions' => ! empty($body['dimensions']),
                'has_identifiers' => ! empty($body['identifiers']),
                'has_customer_reviews' => ! empty($body['customerReviews']),
            ]);

            return $body;
        } catch (\Throwable $e) {
            Log::warning('Catalog API: Exception', ['asin' => $asin, 'error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Title + main image for many ASINs (any ASIN on the marketplace, not only ours).
     * Catalog Items API v2022-04-01 searchCatalogItems: up to 20 ASINs per call.
     *
     * @param  list<string>  $asins
     * @return array<string, array{title: string|null, image: string|null}>  keyed by upper-case ASIN
     */
    public function getCatalogTitlesAndImages(array $asins): array
    {
        $asins = array_values(array_unique(array_filter(array_map(
            static fn ($a) => strtoupper(trim((string) $a)),
            $asins
        ))));
        $out = [];
        if ($asins === []) {
            return $out;
        }
        try {
            $accessToken = $this->getAccessToken();
            $marketplaceId = config('services.amazon_sp.marketplace_id') ?: $this->marketplaceId;
            if (! $accessToken || empty($marketplaceId)) {
                return $out;
            }
            foreach (array_chunk($asins, 20) as $i => $chunk) {
                if ($i > 0) {
                    usleep(600000); // searchCatalogItems is limited to ~2 requests / second
                }
                $url = 'https://sellingpartnerapi-na.amazon.com/catalog/2022-04-01/items'
                    .'?marketplaceIds='.rawurlencode((string) $marketplaceId)
                    .'&identifiersType=ASIN&identifiers='.rawurlencode(implode(',', $chunk))
                    .'&includedData='.rawurlencode('summaries,images')
                    .'&pageSize=20';
                $response = Http::withoutVerifying()->timeout(30)->withHeaders([
                    'x-amz-access-token' => $accessToken,
                    'Content-Type' => 'application/json',
                ])->get($url);
                if ($response->status() === 429) {
                    usleep(1500000);
                    $response = Http::withoutVerifying()->timeout(30)->withHeaders([
                        'x-amz-access-token' => $accessToken,
                        'Content-Type' => 'application/json',
                    ])->get($url);
                }
                if ($response->failed()) {
                    Log::warning('Catalog search failed', ['status' => $response->status(), 'body' => substr((string) $response->body(), 0, 300)]);

                    continue;
                }
                foreach ((array) ($response->json('items') ?? []) as $item) {
                    if (! is_array($item) || empty($item['asin'])) {
                        continue;
                    }
                    $title = trim((string) data_get($item, 'summaries.0.itemName', ''));
                    $image = null;
                    $imgs = (array) data_get($item, 'images.0.images', []);
                    foreach ($imgs as $im) {
                        if (is_array($im) && ($im['variant'] ?? '') === 'MAIN' && ! empty($im['link'])) {
                            $image = (string) $im['link'];
                            break;
                        }
                    }
                    if ($image === null && isset($imgs[0]['link'])) {
                        $image = (string) $imgs[0]['link'];
                    }
                    $out[strtoupper((string) $item['asin'])] = [
                        'title' => $title !== '' ? $title : null,
                        'image' => $image,
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Catalog search exception', ['error' => $e->getMessage()]);
        }

        return $out;
    }

    /**
     * Avg star rating + review count from Catalog Items customerReviews (when role allows).
     *
     * @return array{rating: float|null, review_count: int|null}
     */
    public function getCatalogReviewSummaryByAsin(string $asin): array
    {
        $ctx = [];
        $body = $this->getCatalogItemByAsin($asin, $ctx, 'summaries,customerReviews');
        if (! is_array($body)) {
            return ['rating' => null, 'review_count' => null];
        }

        $reviews = $body['customerReviews'] ?? [];
        if (! is_array($reviews)) {
            $reviews = [];
        }

        $rating = $reviews['starRating']
            ?? $reviews['star_rating']
            ?? $reviews['averageRating']
            ?? $reviews['rating']
            ?? null;
        $count = $reviews['count']
            ?? $reviews['reviewCount']
            ?? $reviews['totalReviewCount']
            ?? null;

        // Some marketplaces nest under summaries
        if (($rating === null || $count === null) && ! empty($body['summaries'][0])) {
            $summary = $body['summaries'][0];
            $rating = $rating ?? ($summary['starRating'] ?? $summary['websiteDisplayGroup'] ?? null);
            if (isset($summary['customerReviews']) && is_array($summary['customerReviews'])) {
                $cr = $summary['customerReviews'];
                $rating = $rating ?? ($cr['starRating'] ?? $cr['averageRating'] ?? null);
                $count = $count ?? ($cr['count'] ?? $cr['reviewCount'] ?? null);
            }
        }

        return [
            'rating' => is_numeric($rating) ? round((float) $rating, 2) : null,
            'review_count' => is_numeric($count) ? (int) $count : null,
        ];
    }

    /**
     * Extract product attributes from Catalog API v2022-04-01 response.
     * Maps: summaries[0], dimensions[0], identifiers[0], attributes.
     */
    public function extractCatalogAttributes(array $catalogData): array
    {
        $out = [];
        $attributes = $catalogData['attributes'] ?? [];
        $summaries = $catalogData['summaries'] ?? [];
        $dimensions = $catalogData['dimensions'] ?? [];
        $identifiers = $catalogData['identifiers'] ?? [];
        $productTypes = $catalogData['productTypes'] ?? [];
        $summary = $summaries[0] ?? [];
        $dim = $dimensions[0] ?? [];
        // Handle dimensions as object (length/width/height/weight)
        if (is_array($dim) && isset($dim['item'])) {
            $dim = $dim['item'] ?? $dim;
        }

        $extractAttrValue = function ($val) {
            if (is_string($val)) {
                return trim($val) === '' ? null : trim($val);
            }
            if (is_array($val) && isset($val[0]['value'])) {
                $v = $val[0]['value'] ?? null;
                return is_string($v) ? trim($v) : (is_array($v) ? json_encode($v) : null);
            }
            if (is_array($val) && isset($val[0]['marketplace_id'])) {
                return $val[0]['value'] ?? null;
            }
            return null;
        };

        // summaries[0] mapping - API may use brandName or brand, itemName, etc.
        $summaryMap = [
            'brand' => 'brand',
            'brandName' => 'brand',
            'color' => 'color',
            'size' => 'size',
            'style' => 'style',
            'modelNumber' => 'model_number',
            'modelName' => 'model_name',
            'partNumber' => 'part_number',
            'manufacturer' => 'manufacturer',
            'packageQuantity' => 'number_of_items',
            'itemName' => 'item_name',
        ];
        foreach ($summaryMap as $apiKey => $ourKey) {
            $v = $summary[$apiKey] ?? null;
            if ($v !== null && $v !== '') {
                if ($ourKey === 'number_of_items' && is_numeric($v)) {
                    $out[$ourKey] = (int) $v;
                } elseif ($ourKey === 'model_name' || $ourKey === 'item_name' || $ourKey === 'brand') {
                    $out[$ourKey] = is_string($v) ? trim($v) : (string) $v;
                } else {
                    $out[$ourKey] = is_string($v) ? trim($v) : (string) $v;
                }
            }
        }
        if (empty($out['item_name']) && ! empty($summary['itemName'])) {
            $out['item_name'] = is_string($summary['itemName']) ? trim($summary['itemName']) : (string) $summary['itemName'];
        }

        // dimensions[0] → item_dimensions - may be object with length/width/height/weight
        if (! empty($dim)) {
            if (is_string($dim)) {
                $out['item_dimensions'] = trim($dim);
            } elseif (is_array($dim)) {
                $out['item_dimensions'] = json_encode($dim, JSON_UNESCAPED_UNICODE);
            }
        }
        if (empty($out['item_dimensions']) && ! empty($dimensions)) {
            $first = $dimensions[0] ?? null;
            if (is_array($first)) {
                $out['item_dimensions'] = json_encode($first, JSON_UNESCAPED_UNICODE);
            }
        }

        // identifiers[0].identifiers → external_product_id (UPC/EAN)
        $idRow = $identifiers[0] ?? null;
        if (is_array($idRow)) {
            $idents = $idRow['identifiers'] ?? $idRow;
            if (! is_array($idents)) {
                $idents = [$idRow];
            }
            foreach ($idents as $id) {
                if (! is_array($id)) {
                    continue;
                }
                $type = strtoupper((string) ($id['identifierType'] ?? $id['type'] ?? ''));
                $val = $id['identifier'] ?? $id['value'] ?? null;
                if ($val && in_array($type, ['UPC', 'EAN'], true)) {
                    $out['external_product_id'] = is_string($val) ? trim($val) : (string) $val;
                    break;
                }
            }
        }

        // product_description: attributes.product_description[0].value or summaries[0].description
        $prodDesc = $attributes['product_description'] ?? null;
        if ($prodDesc !== null) {
            $extracted = $extractAttrValue($prodDesc);
            if (is_string($extracted) && trim($extracted) !== '') {
                $out['product_description'] = trim($extracted);
            }
        }
        if (empty($out['product_description']) && ! empty($summary['description'])) {
            $d = $summary['description'];
            $out['product_description'] = is_string($d) ? trim($d) : (string) $d;
        }

        // attributes mapping
        $attrKeys = [
            'country_of_origin' => 'country_of_origin',
            'finish_type' => 'exterior_finish',
            'assembly_required' => 'assembly_required',
            'voltage' => 'voltage',
            'generic_keyword' => 'generic_keyword',
            'material' => 'material',
            'model_number' => 'model_number',
            'manufacturer' => 'manufacturer',
            'part_number' => 'part_number',
            'included_components' => 'included_components',
            'item_type_keyword' => 'item_type_keyword',
        ];
        foreach ($attrKeys as $apiKey => $ourKey) {
            $val = $attributes[$apiKey] ?? null;
            if ($val !== null) {
                $extracted = $extractAttrValue($val);
                if ($extracted !== null) {
                    if ($ourKey === 'assembly_required') {
                        $out[$ourKey] = in_array(strtolower((string) $extracted), ['yes', 'true', '1'], true);
                    } elseif ($ourKey === 'number_of_items' && is_numeric($extracted)) {
                        $out[$ourKey] = (int) $extracted;
                    } else {
                        $out[$ourKey] = $extracted;
                    }
                }
            }
        }

        // productTypes for item_type_keyword and product_type
        if (! empty($productTypes[0]['productType'])) {
            $pt = trim((string) $productTypes[0]['productType']);
            $out['item_type_keyword'] = $out['item_type_keyword'] ?? $pt;
            $out['product_type'] = $out['product_type'] ?? $pt;
        }

        // model_name (from summary or attributes)
        if (! empty($summary['modelName'])) {
            $out['model_name'] = is_string($summary['modelName']) ? trim($summary['modelName']) : (string) $summary['modelName'];
        }

        return $out;
    }

    /**
     * Resolve a seller SKU against Listings Items API and return ASIN + summaries.
     *
     * @return array{seller_sku: string, asin: string, title: ?string, quantity: ?int, status: ?string}|null
     */
    public function lookupListingBySellerSku(string $sellerSku): ?array
    {
        $sellerSku = trim($sellerSku);
        if ($sellerSku === '' || ! $this->isConfigured()) {
            return null;
        }

        $accessToken = $this->getAccessToken();
        if (empty($accessToken)) {
            return null;
        }

        $matchedSku = $this->findAmazonSkuFormat($sellerSku, $accessToken);
        if (empty($matchedSku)) {
            $matchedSku = $sellerSku;
        }

        $hit = $this->fetchListingsItemSummaries((string) $matchedSku, $accessToken);
        if ($hit !== null) {
            return $hit;
        }

        if (strcasecmp((string) $matchedSku, $sellerSku) !== 0) {
            return $this->fetchListingsItemSummaries($sellerSku, $accessToken);
        }

        return null;
    }

    /**
     * @return array{seller_sku: string, asin: string, title: ?string, quantity: ?int, status: ?string}|null
     */
    protected function fetchListingsItemSummaries(string $sellerSku, string $accessToken): ?array
    {
        $sellerId = config('services.amazon_sp.seller_id');
        $marketplaceId = 'ATVPDKIKX0DER';
        if (empty($sellerId)) {
            return null;
        }

        try {
            $url = $this->endpoint.'/listings/2021-08-01/items/'.$sellerId.'/'.rawurlencode($sellerSku)
                .'?marketplaceIds='.rawurlencode($marketplaceId)
                .'&includedData='.rawurlencode('summaries,identifiers,attributes,fulfillmentAvailability');

            $response = Http::withoutVerifying()->timeout(30)->withHeaders([
                'x-amz-access-token' => $accessToken,
                'Content-Type' => 'application/json',
            ])->get($url);

            if (! $response->successful()) {
                return null;
            }

            $body = $response->json();
            if (! is_array($body) || ! empty($body['errors'])) {
                return null;
            }

            $asin = self::extractAsinFromListingsItem($body);
            $summary = is_array($body['summaries'][0] ?? null) ? $body['summaries'][0] : [];
            $title = trim((string) ($summary['itemName'] ?? $summary['item_name'] ?? ''));
            $statusList = $summary['status'] ?? [];
            $status = is_array($statusList) ? strtolower(trim((string) ($statusList[0] ?? ''))) : strtolower(trim((string) $statusList));
            $statuses = array_values(array_filter(array_map(
                static fn ($s) => strtoupper(trim((string) $s)),
                is_array($statusList) ? $statusList : [$statusList]
            ), static fn ($s) => $s !== ''));
            $qty = null;
            $fa = $body['fulfillmentAvailability'][0] ?? [];
            if (isset($fa['quantity']) && is_numeric($fa['quantity'])) {
                $qty = (int) $fa['quantity'];
            }

            return [
                'seller_sku' => trim((string) ($body['sku'] ?? $sellerSku)),
                'asin' => $asin,
                'title' => $title !== '' ? $title : null,
                'quantity' => $qty,
                'status' => $status !== '' ? $status : null,
                'statuses' => $statuses,
            ];
        } catch (\Throwable $e) {
            Log::warning('Amazon SP-API listing lookup failed', [
                'sku' => $sellerSku,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function asinFromListingsItemBody(array $body): string
    {
        return self::extractAsinFromListingsItem($body);
    }

    public static function normalizeAsin(mixed $value): string
    {
        $asin = strtoupper(trim((string) $value));

        return preg_match('/^[A-Z0-9]{10}$/', $asin) ? $asin : '';
    }

    /**
     * Incomplete drafts often omit summaries.asin even when Seller Central shows an ASIN.
     *
     * @param  array<string, mixed>  $body
     */
    public static function extractAsinFromListingsItem(array $body): string
    {
        foreach ($body['summaries'] ?? [] as $summary) {
            if (! is_array($summary)) {
                continue;
            }
            $asin = self::normalizeAsin($summary['asin'] ?? $summary['ASIN'] ?? '');
            if ($asin !== '') {
                return $asin;
            }
        }

        $identifiers = $body['identifiers'] ?? [];
        if (is_array($identifiers)) {
            $direct = self::normalizeAsin($identifiers['asin'] ?? $identifiers['ASIN'] ?? '');
            if ($direct !== '') {
                return $direct;
            }
            foreach ($identifiers as $row) {
                if (! is_array($row)) {
                    continue;
                }
                foreach (['asin', 'ASIN', 'identifier', 'value'] as $key) {
                    $type = strtoupper((string) ($row['identifierType'] ?? $row['type'] ?? ''));
                    if ($type !== '' && $type !== 'ASIN' && $key !== 'asin' && $key !== 'ASIN') {
                        continue;
                    }
                    $asin = self::normalizeAsin($row[$key] ?? '');
                    if ($asin !== '') {
                        return $asin;
                    }
                }
            }
        }

        $attrs = is_array($body['attributes'] ?? null) ? $body['attributes'] : [];
        foreach (['merchant_suggested_asin', 'asin'] as $key) {
            $asin = self::firstAsinValue($attrs[$key] ?? null);
            if ($asin !== '') {
                return $asin;
            }
        }

        return '';
    }

    private static function firstAsinValue(mixed $value): string
    {
        if (is_string($value) || is_numeric($value)) {
            return self::normalizeAsin($value);
        }
        if (! is_array($value)) {
            return '';
        }
        $direct = self::normalizeAsin($value['value'] ?? $value['asin'] ?? $value['ASIN'] ?? '');
        if ($direct !== '') {
            return $direct;
        }
        foreach ($value as $row) {
            $asin = self::firstAsinValue($row);
            if ($asin !== '') {
                return $asin;
            }
        }

        return '';
    }

    /**
     * Get full Listings Item details from Listings Items API v2021-08-01.
     * Include: attributes, offers, fulfillmentAvailability, productTypes.
     * Maps: quantity, handling_time, your_price, minimum_advertised_price, list_price,
     * merchant_shipping_group, warranty_description, product_description, bullet_point, item_name.
     */
    public function getListingsItemFullDetails(string $sellerSku): array
    {
        $empty = [
            'item_name' => null,
            'product_description' => null,
            'bullet_point' => [],
            'quantity' => null,
            'handling_time' => null,
            'your_price' => null,
            'sale_price' => null,
            'customer_offer_price' => null,
            'active_sale_price' => null,
            'customer_price' => null,
            'minimum_advertised_price' => null,
            'list_price' => null,
            'merchant_shipping_group' => null,
            'warranty_description' => null,
            'product_type' => null,
            'condition_type' => null,
            'images' => [],
        ];

        try {
            $accessToken = $this->getAccessToken();
            $sellerId = config('services.amazon_sp.seller_id');
            $marketplaceId = $this->marketplaceId ?? config('services.amazon_sp.marketplace_id');
            if (empty($sellerId) || empty($marketplaceId)) {
                return $empty;
            }

            $skuEncoded = rawurlencode($sellerSku);
            $url = $this->endpoint . '/listings/2021-08-01/items/' . $sellerId . '/' . $skuEncoded
                . '?marketplaceIds=' . $marketplaceId
                . '&includedData=attributes,offers,fulfillmentAvailability,productTypes';

            $response = Http::withoutVerifying()->timeout(30)->withHeaders([
                'x-amz-access-token' => $accessToken,
                'Content-Type' => 'application/json',
            ])->get($url);

            $body = $response->json();
            if ($response->status() !== 200) {
                return $empty;
            }

            $attrs = $body['attributes'] ?? [];
            $offers = $body['offers'] ?? [];
            $fulfillmentAvail = $body['fulfillmentAvailability'] ?? [];
            $productTypes = $body['productTypes'] ?? [];
            $summaries = $body['summaries'] ?? [];

            $extractAttr = function ($v) {
                if (is_array($v) && isset($v[0]['value'])) {
                    return is_string($v[0]['value']) ? trim($v[0]['value']) : (is_numeric($v[0]['value']) ? $v[0]['value'] : null);
                }
                return is_string($v) && trim($v) !== '' ? trim($v) : (is_numeric($v) ? $v : null);
            };

            $out = $empty;
            $out['customer_offer_price'] = self::customerOfferPrice((array) $offers, $marketplaceId);

            // fulfillmentAvailability[0]
            $fa = $fulfillmentAvail[0] ?? [];
            if (isset($fa['quantity']) && is_numeric($fa['quantity'])) {
                $out['quantity'] = (int) $fa['quantity'];
            }
            if (isset($fa['handlingTime']['value']) && is_numeric($fa['handlingTime']['value'])) {
                $out['handling_time'] = (int) $fa['handlingTime']['value'];
            } elseif (isset($fa['handlingTime']) && is_numeric($fa['handlingTime'])) {
                $out['handling_time'] = (int) $fa['handlingTime'];
            }

            // Price extraction from multiple possible paths
            $getPriceFromSchedule = function ($v): ?float {
                if ($v === null) {
                    return null;
                }
                if (is_array($v) && isset($v[0]['schedule'][0]['value_with_tax'])) {
                    return (float) $v[0]['schedule'][0]['value_with_tax'];
                }
                if (is_array($v) && isset($v[0]['value_with_tax'])) {
                    return (float) $v[0]['value_with_tax'];
                }
                if (is_numeric($v)) {
                    return (float) $v;
                }
                return null;
            };
            $getPriceFromOffer = function (array $o, string $key) use ($getPriceFromSchedule): ?float {
                $v = $o[$key] ?? null;
                return $getPriceFromSchedule($v);
            };

            // Customer offer only. purchasable_offer[0] is often the B2B price, 5% under Your Price.
            $purchasable = is_array($attrs['purchasable_offer'] ?? null) ? $attrs['purchasable_offer'] : [];
            $offer = $this->customerListingOffer($purchasable)
                ?? $this->customerListingOffer(is_array($offers) ? $offers : [])
                ?? $this->customerListingOffer($summaries[0]['offers'] ?? []);
            $offer = is_array($offer) ? $offer : [];
            if (($p = $getPriceFromOffer($offer, 'ourPrice')) !== null
                || ($p = $getPriceFromOffer($offer, 'our_price')) !== null) {
                $out['your_price'] = $p;
            }
            if (($p = $getPriceFromOffer($offer, 'discountedPrice')) !== null
                || ($p = $getPriceFromOffer($offer, 'discounted_price')) !== null) {
                $out['sale_price'] = $p;
            }
            // What Amazon.com shows: the running Sales Price wins; `offers[]` only reports Your Price.
            $out['active_sale_price'] = self::activeDiscountedPrice($offer['discounted_price'] ?? $offer['discountedPrice'] ?? null);
            $out['customer_price'] = $out['active_sale_price']
                ?? $out['customer_offer_price']
                ?? (isset($out['your_price']) ? round((float) $out['your_price'], 2) : null);
            if (($p = $getPriceFromOffer($offer, 'minimumSellerAllowedPrice')) !== null
                || ($p = $getPriceFromOffer($offer, 'minimum_seller_allowed_price')) !== null) {
                $out['minimum_advertised_price'] = $p;
            }
            if (($p = $getPriceFromOffer($offer, 'listPrice')) !== null
                || ($p = $getPriceFromOffer($offer, 'list_price')) !== null) {
                $out['list_price'] = $p;
            }

            if ($out['your_price'] === null) {
                $summaryOffer = $this->customerListingOffer($summaries[0]['offers'] ?? []);
                if (is_array($summaryOffer) && ($p = $getPriceFromSchedule($summaryOffer['ourPrice'] ?? $summaryOffer['our_price'] ?? null)) !== null) {
                    $out['your_price'] = $p;
                }
            }

            // attributes including condition_type (API may return numeric code e.g. 11 = New)
            $condAttr = $attrs['condition_type'] ?? $attrs['condition_note_condition'] ?? null;
            if ($condAttr !== null) {
                $ex = $extractAttr($condAttr);
                if ($ex !== null) {
                    $out['condition_type'] = is_string($ex) ? trim($ex) : (string) $ex;
                }
            }
            foreach (['item_name', 'product_description', 'merchant_shipping_group', 'warranty_description'] as $k) {
                $v = $attrs[$k] ?? null;
                if ($v !== null) {
                    $ex = $extractAttr($v);
                    if ($ex !== null) {
                        $out[$k] = $ex;
                    }
                }
            }

            // bullet_point (features tab → bullet points)
            $bp = $attrs['bullet_point'] ?? $attrs['bullet_points'] ?? $attrs['feature_bullets'] ?? null;
            if (is_array($bp)) {
                $bullets = [];
                foreach ($bp as $item) {
                    if (is_string($item) && trim($item) !== '') {
                        $bullets[] = trim($item);
                    } elseif (is_array($item) && isset($item['value']) && is_string($item['value']) && trim($item['value']) !== '') {
                        $bullets[] = trim($item['value']);
                    }
                }
                if (! empty($bullets)) {
                    $out['bullet_point'] = $bullets;
                }
            }

            // productTypes
            if (! empty($productTypes[0]['productType'])) {
                $out['product_type'] = trim((string) $productTypes[0]['productType']);
            }

            // summaries fallback for item_name
            if (empty($out['item_name']) && ! empty($summaries[0]['itemName'])) {
                $out['item_name'] = trim((string) $summaries[0]['itemName']);
            }

            $filled = array_filter($out, fn ($v) => $v !== null && $v !== '' && (! is_array($v) || ! empty($v)));
            Log::debug('Listings Item full details: extracted', [
                'sku' => $sellerSku,
                'field_count' => count($filled),
                'your_price' => $out['your_price'] ?? null,
                'list_price' => $out['list_price'] ?? null,
                'minimum_advertised_price' => $out['minimum_advertised_price'] ?? null,
                'handling_time' => $out['handling_time'] ?? null,
            ]);

            return $out;
        } catch (\Throwable $e) {
            Log::debug('Listings Item full details: Exception', ['sku' => $sellerSku, 'error' => $e->getMessage()]);
            return $empty;
        }
    }

    /**
     * One Listings Items call that returns everything the LQS Amazon scorer needs: title, bullets, description,
     * images, search terms, attribute count, package dimensions/weight, buyable state, stock and Amazon's own
     * listing issues (ERROR / WARNING). Retries on throttling (429) and 5xx.
     *
     * @return array{success: bool, status: ?int, message: ?string, listing: array<string, mixed>}
     */
    public function getListingForQuality(string $sellerSku): array
    {
        $fail = static fn (?int $status, string $message): array => [
            'success' => false, 'status' => $status, 'message' => $message, 'listing' => [],
        ];

        try {
            $sellerSku = $this->normalizeListingsSellerSku($sellerSku);
            $sellerId = config('services.amazon_sp.seller_id');
            $marketplaceId = $this->marketplaceId ?? config('services.amazon_sp.marketplace_id');
            if ($sellerSku === '' || empty($sellerId) || empty($marketplaceId)) {
                return $fail(null, 'Missing seller SKU, AMAZON_SELLER_ID or marketplace id.');
            }

            $url = $this->endpoint.'/listings/2021-08-01/items/'.$sellerId.'/'.rawurlencode($sellerSku)
                .'?marketplaceIds='.$marketplaceId
                .'&includedData=attributes,summaries,issues,fulfillmentAvailability';

            $response = null;
            for ($attempt = 1; $attempt <= 4; $attempt++) {
                $accessToken = $this->getAccessToken($attempt > 1 && ($response?->status() === 401));
                if (! $accessToken) {
                    return $fail(null, 'Could not obtain an Amazon access token.');
                }
                $response = Http::withoutVerifying()->timeout(30)->withHeaders([
                    'x-amz-access-token' => $accessToken,
                    'Content-Type' => 'application/json',
                ])->get($url);

                $status = $response->status();
                if ($status === 429 || $status >= 500 || $status === 401) {
                    sleep($attempt * 2);

                    continue;
                }
                break;
            }

            if ($response === null || $response->status() !== 200) {
                $body = $response?->json();

                return $fail($response?->status(), (string) ($body['errors'][0]['message'] ?? 'Listings Items API error.'));
            }

            $body = (array) $response->json();
            $attrs = is_array($body['attributes'] ?? null) ? $body['attributes'] : [];
            $summary = is_array($body['summaries'][0] ?? null) ? $body['summaries'][0] : [];

            $first = static function ($key) use ($attrs) {
                $v = $attrs[$key][0]['value'] ?? null;

                return is_scalar($v) ? trim((string) $v) : '';
            };

            $bullets = [];
            foreach ((array) ($attrs['bullet_point'] ?? []) as $item) {
                $v = is_array($item) ? ($item['value'] ?? '') : $item;
                if (is_string($v) && trim($v) !== '') {
                    $bullets[] = trim($v);
                }
            }

            $images = [];
            foreach (array_merge(['main_product_image_locator'], array_map(fn ($i) => 'other_product_image_locator_'.$i, range(1, 8))) as $key) {
                $url1 = $attrs[$key][0]['media_location'] ?? null;
                if (is_string($url1) && trim($url1) !== '') {
                    $images[] = trim($url1);
                }
            }
            if ($images === [] && ! empty($summary['mainImage']['link'])) {
                $images[] = (string) $summary['mainImage']['link'];
            }

            $dim = static function ($key) use ($attrs): bool {
                $d = $attrs[$key][0] ?? null;

                return is_array($d)
                    && (float) ($d['length']['value'] ?? 0) > 0
                    && (float) ($d['width']['value'] ?? 0) > 0
                    && (float) ($d['height']['value'] ?? 0) > 0;
            };
            $weight = static function ($key) use ($attrs): bool {
                return (float) ($attrs[$key][0]['value'] ?? 0) > 0;
            };

            $filledAttrs = 0;
            foreach ($attrs as $value) {
                if (is_array($value) && $value !== []) {
                    $filledAttrs++;
                }
            }

            $issues = [];
            foreach ((array) ($body['issues'] ?? []) as $issue) {
                if (! is_array($issue)) {
                    continue;
                }
                $issues[] = [
                    'severity' => strtoupper((string) ($issue['severity'] ?? '')),
                    'message' => trim((string) ($issue['message'] ?? '')),
                    'code' => (string) ($issue['code'] ?? ''),
                ];
            }

            $statuses = array_map('strtoupper', array_map('strval', (array) ($summary['status'] ?? [])));
            $quantity = $body['fulfillmentAvailability'][0]['quantity'] ?? null;

            return [
                'success' => true,
                'status' => 200,
                'message' => null,
                'listing' => [
                    'title' => $first('item_name') !== '' ? $first('item_name') : trim((string) ($summary['itemName'] ?? '')),
                    'description' => $first('product_description'),
                    'bullets' => $bullets,
                    'images' => array_values(array_unique($images)),
                    'search_terms' => $first('generic_keyword'),
                    'brand' => $first('brand'),
                    'attribute_count' => $filledAttrs,
                    'has_dimensions' => $dim('item_package_dimensions') || $dim('item_dimensions'),
                    'has_weight' => $weight('item_package_weight') || $weight('item_weight'),
                    'buyable' => in_array('BUYABLE', $statuses, true),
                    'discoverable' => in_array('DISCOVERABLE', $statuses, true),
                    'statuses' => $statuses,
                    'stock' => is_numeric($quantity) ? (int) $quantity : null,
                    'issues' => $issues,
                    'asin' => (string) ($summary['asin'] ?? ''),
                    'product_type' => (string) ($summary['productType'] ?? ''),
                ],
            ];
        } catch (\Throwable $e) {
            Log::warning('Amazon Listings Item (quality): exception', ['sku' => $sellerSku, 'error' => $e->getMessage()]);

            return $fail(null, $e->getMessage());
        }
    }

    /**
     * Map Amazon condition type code to display value.
     */
    public static function mapConditionType(?string $code): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }
        $map = [
            '11' => 'New',
            '10' => 'Refurbished',
            '9' => 'Not Used',
            '1' => 'Used - Like New',
            '2' => 'Used - Very Good',
            '3' => 'Used - Good',
            '4' => 'Used - Acceptable',
        ];

        return $map[trim((string) $code)] ?? $code;
    }

    /**
     * Enrich an AmazonListingRaw record with Catalog API and Listings Items API data.
     * Merges all 26 required fields. Catalog API: 1/sec rate limit. Listings API: 5/sec.
     * @param array{warnings?: array, api_response?: array} $context Optional context for logging
     */
    public function enrichListingData(string $asin, string $sellerSku, array &$context = []): array
    {
        $updates = [];
        $maxRetries = 3;

        // 1. Catalog API (rate limit 1/sec) - MUST be called first for brand, color, material, dimensions, etc.
        sleep(1); // Rate limit: 1 req/sec before first Catalog call
        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            $catalogData = $this->getCatalogItemByAsin($asin, $context);
            if ($catalogData !== null) {
                $catalogAttrs = $this->extractCatalogAttributes($catalogData);
                foreach ($catalogAttrs as $k => $v) {
                    if ($v !== null && $v !== '' && (! is_array($v) || ! empty($v))) {
                        $updates[$k] = $v;
                    }
                }
                break;
            }
            if ($attempt < $maxRetries) {
                sleep(1);
            } else {
                $context['warnings'] = ($context['warnings'] ?? []);
                $context['warnings'][] = "Catalog API failed for ASIN {$asin} after {$maxRetries} attempts";
            }
        }

        sleep(1); // Catalog API rate limit: 1 req/sec

        // 2. Listings Items API (rate limit 5/sec, use 200ms delay)
        usleep(200000);
        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            $listingsData = $this->getListingsItemFullDetails($sellerSku);
            $listingsFields = [
                'item_name', 'product_description', 'bullet_point', 'quantity', 'handling_time',
                'your_price', 'minimum_advertised_price', 'list_price', 'merchant_shipping_group',
                'warranty_description', 'product_type', 'condition_type',
            ];
            $merged = false;
            foreach ($listingsFields as $k) {
                $v = $listingsData[$k] ?? null;
                if ($v !== null && $v !== '' && (! is_array($v) || ! empty($v))) {
                    $updates[$k] = $v;
                    if ($k === 'condition_type') {
                        $updates['condition_type_display'] = self::mapConditionType(is_string($v) ? $v : (string) $v);
                    }
                    $merged = true;
                }
            }
            if ($merged || $attempt === $maxRetries) {
                break;
            }
            usleep(500000); // 500ms before retry
        }

        // Ensure bullet_point is array for JSON casting
        if (isset($updates['bullet_point']) && ! is_array($updates['bullet_point'])) {
            $bp = $updates['bullet_point'];
            $updates['bullet_point'] = is_string($bp) ? (json_decode($bp, true) ?? [$bp]) : (array) $bp;
        }

        // 3. Fetch images via Listings Item Media and add thumbnail + image-url-1..9 for raw_data
        usleep(200000);
        $media = $this->getListingsItemMedia($sellerSku);
        if (! empty($media['images']) && is_array($media['images'])) {
            $images = array_values($media['images']);
            $first = $images[0] ?? null;
            if (is_string($first) && $first !== '') {
                $updates['thumbnail_image'] = $first;
            } elseif (is_array($first) && ! empty($first['url'])) {
                $updates['thumbnail_image'] = $first['url'];
            }
            $imageUrlsForRaw = [];
            foreach ($images as $idx => $url) {
                $u = is_string($url) ? $url : (is_array($url) ? ($url['url'] ?? $url['locator'] ?? null) : null);
                if (is_string($u) && $u !== '') {
                    if ($idx === 0) {
                        $imageUrlsForRaw['image-url'] = $u;
                    } elseif ($idx >= 1 && $idx <= 9) {
                        $imageUrlsForRaw['image-url-' . $idx] = $u;
                    }
                }
            }
            if (empty($imageUrlsForRaw['image-url']) && ! empty($images[0])) {
                $first = $images[0];
                $imageUrlsForRaw['image-url'] = is_string($first) ? $first : ($first['url'] ?? $first['locator'] ?? '');
            }
            $updates['_image_urls_for_raw_data'] = $imageUrlsForRaw;
            $context['image_count'] = count($images);
            Log::debug('Amazon enrichment: images for raw_data', [
                'sku' => $sellerSku,
                'count' => count($imageUrlsForRaw),
                'thumbnail_set' => isset($updates['thumbnail_image']),
            ]);
        }

        $context['updates_count'] = count($updates);
        Log::debug('Amazon enrichment: merged updates', [
            'sku' => $sellerSku,
            'field_count' => count($updates),
            'has_your_price' => isset($updates['your_price']),
            'has_product_description' => isset($updates['product_description']),
            'has_thumbnail' => isset($updates['thumbnail_image']),
        ]);

        return $updates;
    }

    /**
     * Product SKUs such as "CAPO BLUE 1Pc" are not always the seller SKU in the listings report.
     */
    private function findListingRawForEnrich(string $input): ?AmazonListingRaw
    {
        $input = trim(str_replace("\xc2\xa0", ' ', $input));
        if ($input === '' || ! Schema::hasTable('amazon_listings_raw')) {
            return null;
        }

        $exact = AmazonListingRaw::query()->where('seller_sku', $input)->first();
        if ($exact) {
            return $exact;
        }

        $compact = $this->compactSkuKey($input);
        if ($compact !== '') {
            $bySku = AmazonListingRaw::query()
                ->whereRaw($this->compactSkuSql('seller_sku').' = ?', [$compact])
                ->orderByRaw('CASE WHEN seller_sku = ? THEN 0 ELSE 1 END', [$input])
                ->first();
            if ($bySku) {
                return $bySku;
            }
        }

        if (preg_match('/^B0[A-Z0-9]{8}$/i', $input)) {
            return AmazonListingRaw::query()->where('asin1', strtoupper($input))->first();
        }

        $asin = '';
        if (Schema::hasTable('amazon_datsheets')) {
            $sheet = DB::table('amazon_datsheets')
                ->where(function ($query) use ($input, $compact) {
                    $query->where('sku', $input)
                        ->orWhereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($input)]);
                    if ($compact !== '') {
                        $query->orWhereRaw($this->compactSkuSql('sku').' = ?', [$compact]);
                    }
                })
                ->whereNotNull('asin')
                ->where('asin', '!=', '')
                ->first(['asin']);
            $asin = strtoupper(trim((string) ($sheet->asin ?? '')));
        }

        if ($asin === '') {
            return null;
        }

        return AmazonListingRaw::query()->where('asin1', $asin)->first();
    }

    private function compactSkuKey(string $sku): string
    {
        $compact = strtoupper(str_replace([' ', "\xc2\xa0", '-', '_'], '', trim($sku)));

        return preg_replace('/(\d+)(PCS?|PIECES?)$/', '$1PC', $compact) ?? $compact;
    }

    private function compactSkuSql(string $column): string
    {
        return 'REGEXP_REPLACE(UPPER(REPLACE(REPLACE(REPLACE(REPLACE('.$column.', CHAR(160), ""), " ", ""), "-", ""), "_", "")), "([0-9]+)(PCS?|PIECES?)$", "$1PC")';
    }

    /**
     * Enrich a single SKU and return updates. For testing (e.g. 3501 USB).
     */
    public function enrichSingleSku(string $sellerSku, bool $debug = true): array
    {
        $listing = $this->findListingRawForEnrich($sellerSku);
        if (! $listing) {
            return ['error' => "SKU '{$sellerSku}' not found in amazon_listings_raw. The product SKU often differs from Amazon's seller SKU. Import the listings report, or pass the ASIN."];
        }
        $asin = $listing->asin1;
        if (empty($asin)) {
            return ['error' => "ASIN empty for SKU '{$sellerSku}'."];
        }

        $context = [];
        $updates = $this->enrichListingData($asin, $listing->seller_sku, $context);

        if ($debug) {
            Log::info('AmazonSpApiService: enrichSingleSku before save', [
                'sku' => $listing->seller_sku,
                'asin' => $asin,
                'updates_keys' => array_keys($updates),
                'updates_count' => count($updates),
                'bullet_point_type' => isset($updates['bullet_point']) ? gettype($updates['bullet_point']) : null,
            ]);
        }

        // Merge image URLs into raw_data (image-url, image-url-1..9)
        $imageUrlsForRaw = $updates['_image_urls_for_raw_data'] ?? null;
        unset($updates['_image_urls_for_raw_data']);
        if ($imageUrlsForRaw !== null && is_array($imageUrlsForRaw)) {
            $rawData = $listing->raw_data;
            if (! is_array($rawData)) {
                $rawData = is_string($rawData) ? (json_decode($rawData, true) ?? []) : [];
            }
            foreach ($imageUrlsForRaw as $k => $v) {
                if (is_string($v) && $v !== '') {
                    $rawData[$k] = $v;
                }
            }
            $updates['raw_data'] = $rawData;
        }

        // Filter to fillable columns only for correct persistence
        $fillable = (new AmazonListingRaw)->getFillable();
        $filtered = [];
        foreach ($updates as $k => $v) {
            if (in_array($k, $fillable, true)) {
                $filtered[$k] = $v;
            }
        }
        $filteredCount = count($filtered);

        if (! empty($updates)) {
            if ($filteredCount < count($updates)) {
                $dropped = array_diff_key($updates, $filtered);
                Log::warning('AmazonSpApiService: enrichSingleSku - dropped non-fillable keys', [
                    'dropped' => array_keys($dropped),
                ]);
            }
            $listing->update($filtered);
            if ($debug) {
                $listing->refresh();
                Log::info('AmazonSpApiService: enrichSingleSku after save', [
                    'sku' => $listing->seller_sku,
                    'fields_saved' => $filteredCount,
                    'bullet_point_saved' => $listing->bullet_point,
                    'condition_type' => $listing->condition_type ?? 'N/A',
                    'condition_type_display' => $listing->condition_type_display ?? 'N/A',
                ]);
            }
        }

        return [
            'success' => true,
            'sku' => $listing->seller_sku,
            'asin' => $asin,
            'updates_count' => $filteredCount,
            'warnings' => $context['warnings'] ?? [],
        ];
    }

    /**
     * GET_MERCHANT_LISTINGS_ALL_DATA is known to return empty image-url. This method fetches
     * listing item details (images, videos, bullet points) via the Listings Items API when available.
     * Video extraction only uses explicit video attribute names (product_video, video, etc.);
     * media_location is not treated as a video key (it is used for images). If Listings Items API
     * does not return videos for your SKUs, consider: Catalog Items API (/catalog/2022-04-01/items/{asin}),
     * A+ Content API, or storing video URLs in a separate table for manual maintenance.
     * Returns:
     * [
     *     'success' => true,
     *     'images' => [...],
     *     'videos' => [
     *         ['url' => '...', 'thumbnail' => '...', 'duration' => ''],
     *     ],
     *     'bullet_points' => [...],
     * ].
     */
    public function getListingsItemMedia(string $sellerSku): array
    {
        $empty = ['images' => [], 'videos' => [], 'bullet_points' => []];

        try {
            $accessToken = $this->getAccessToken();
            if (! $accessToken) {
                return ['success' => false, 'message' => 'Could not obtain access token.'] + $empty;
            }

            $sellerId = config('services.amazon_sp.seller_id');
            if (empty($sellerId)) {
                return ['success' => false, 'message' => 'AMAZON_SELLER_ID is not set in .env.'] + $empty;
            }

            $marketplaceId = $this->marketplaceId ?? config('services.amazon_sp.marketplace_id');
            if (empty($marketplaceId)) {
                return ['success' => false, 'message' => 'SPAPI_MARKETPLACE_ID is not set.'] + $empty;
            }

            $skuEncoded = rawurlencode($sellerSku);
            // IMPORTANT: use includedData=attributes so that we always get the rich
            // attributes block (images, videos, bullet points) rather than summaries only.
            $url = $this->endpoint . '/listings/2021-08-01/items/' . $sellerId . '/' . $skuEncoded
                . '?marketplaceIds=' . $marketplaceId . '&includedData=attributes';

            $response = Http::withoutVerifying()->withHeaders([
                'x-amz-access-token' => $accessToken,
                'Content-Type' => 'application/json',
            ])->get($url);

            $body = $response->json();

            if ($response->status() !== 200) {
                Log::warning('Amazon Listings Item: API error', ['status' => $response->status(), 'body' => $body]);

                return ['success' => false, 'message' => $body['errors'][0]['message'] ?? 'Listings Item API error.'] + $empty;
            }

            $attributes = isset($body['attributes']) && is_array($body['attributes']) ? $body['attributes'] : [];

            Log::info('Amazon Listings Item: attributes keys', [
                'sku' => $sellerSku,
                'attribute_keys' => array_keys($attributes),
            ]);

            $this->logAplusContentIfPresent($body, $attributes, $sellerSku);

            // Prefer explicit extraction from the attributes block, then fall back to the
            // more generic scanners as a safety net.
            $imagesFromAttributes = $this->extractImagesFromAttributes($attributes);
            $genericImages = $this->extractImageUrlsFromListingsItemResponse($body);
            $images = array_values(array_unique(array_merge($imagesFromAttributes, $genericImages)));

            Log::info('Amazon Listings Item: image sequence', [
                'sku' => $sellerSku,
                'count' => count($images),
                'order' => array_map(fn ($u) => substr($u, -40), $images),
            ]);

            $videosFromAttributes = $this->extractVideosFromAttributes($attributes, $images);
            $genericVideos = $this->extractVideoUrlsFromListingsItemResponse($body, $images);
            $videos = $this->mergeVideoLists($videosFromAttributes, $genericVideos);

            $bulletPoints = $this->extractBulletPointsFromListingsItemResponse($body);

            return ['success' => true, 'images' => $images, 'videos' => $videos, 'bullet_points' => $bulletPoints];
        } catch (\Throwable $e) {
            Log::warning('Amazon Listings Item: Exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()] + $empty;
        }
    }

    /**
     * Fetch and return the first image URL for a given seller SKU using the Listings Items API.
     * Returns the URL string or null when not available.
     */
    public function syncThumbnailForSku(string $sellerSku): ?string
    {
        $media = $this->getListingsItemMedia($sellerSku);

        if (! is_array($media) || empty($media['success'])) {
            return null;
        }

        $images = $media['images'] ?? [];
        if (! is_array($images) || empty($images)) {
            return null;
        }

        $first = $images[0] ?? null;
        if (is_string($first) && $first !== '') {
            return $first;
        }
        if (is_array($first)) {
            $url = $first['url'] ?? $first['locator'] ?? $first['media_location'] ?? null;
            return is_string($url) && $url !== '' ? $url : null;
        }

        return null;
    }

    /**
     * Check and log if A+ Content (Enhanced Brand Content) is present in the API response.
     * A+ content keys may include: a_plus_content, aplus_content, aplus, brand_content,
     * enhanced_content, rich_content, etc.
     */
    private function logAplusContentIfPresent(array $body, array $attributes, string $sku): void
    {
        $aplusPattern = '#a_?plus|aplus|brand_content|enhanced_content|rich_content|brand_story#i';
        $found = [];
        foreach (array_keys($attributes) as $k) {
            if (preg_match($aplusPattern, (string) $k)) {
                $found[$k] = is_array($attributes[$k]) ? 'array(' . count($attributes[$k]) . ')' : gettype($attributes[$k]);
            }
        }
        array_walk_recursive($body, function ($v, $k) use (&$found, $aplusPattern) {
            if (is_string($k) && preg_match($aplusPattern, $k)) {
                $found[$k] = is_string($v) ? substr($v, 0, 100) : gettype($v);
            }
        });
        if (count($found) > 0) {
            Log::info('Amazon Listings Item: A+ Content keys found', [
                'sku' => $sku,
                'aplus_keys' => $found,
            ]);
        } else {
            Log::debug('Amazon Listings Item: no A+ Content keys in response', ['sku' => $sku]);
        }
    }

    /**
     * Log only keys that explicitly indicate video (not generic "media" which is used for images).
     * Avoids treating media_location / media as video and causing false positives.
     */
    private function logVideoRelatedKeys(array $data, string $sku): void
    {
        $explicitVideoKeyPattern = '#\bvideo\b|video_|_video|product_video|video_url|video_locator|video_content|video_metadata|main_product_video#i';
        $videoKeys = [];
        array_walk_recursive($data, function ($v, $k) use (&$videoKeys, $explicitVideoKeyPattern) {
            if (is_string($k) && preg_match($explicitVideoKeyPattern, $k)) {
                $videoKeys[$k] = is_string($v) ? substr($v, 0, 80) : gettype($v);
            }
        });
        if (count($videoKeys) > 0) {
            Log::debug('Amazon Listings Item: explicit video-related keys in response', ['sku' => $sku, 'video_keys' => $videoKeys]);
        }
    }

    /**
     * Recursively find attribute keys that indicate video data (for debugging).
     * Only keys that explicitly contain "video", not generic "media".
     */
    private function logNestedVideoKeysRecursive(array $data, string $sku, array $path = []): void
    {
        $explicitVideoKeys = [
            'product_video', 'videos', 'video', 'external_product_video', 'video_locator',
            'video_url', 'video_metadata', 'video_content', 'main_product_video_locator',
        ];
        foreach ($data as $k => $v) {
            $keyLower = is_string($k) ? strtolower($k) : '';
            $currentPath = array_merge($path, [$k]);
            if (in_array($keyLower, $explicitVideoKeys, true)) {
                Log::debug('Amazon Listings Item: nested video attribute path', [
                    'sku' => $sku,
                    'path' => implode('.', $currentPath),
                    'type' => is_array($v) ? 'array' : gettype($v),
                    'sample' => is_string($v) ? substr($v, 0, 100) : (is_array($v) ? 'count=' . count($v) : null),
                ]);
            }
            if (is_array($v) && count($currentPath) < 5) {
                $this->logNestedVideoKeysRecursive($v, $sku, $currentPath);
            }
        }
    }

    /** Return true if URL looks like an image (by extension). */
    private function urlLooksLikeImage(string $url): bool
    {
        return (bool) preg_match('#\.(jpe?g|png|gif|webp)(\?|$)#i', $url);
    }

    private function extractBulletPointsFromListingsItemResponse(array $data): array
    {
        $bullets = [];
        $keysToTry = ['bullet_points', 'feature_bullets', 'bullet_point', 'features', 'product_description', 'item_description', 'key_product_features', 'item_notes', 'generic_keyword'];
        foreach ($keysToTry as $key) {
            $val = $this->getNestedValue($data, $key);
            if ($val === null) {
                continue;
            }
            if (is_array($val)) {
                foreach ($val as $item) {
                    if (is_string($item) && trim($item) !== '') {
                        $bullets[] = trim($item);
                    }
                    if (is_array($item) && isset($item['value'])) {
                        $v = $item['value'];
                        if (is_string($v) && trim($v) !== '') {
                            $bullets[] = trim($v);
                        }
                    }
                }
                if (count($bullets) > 0) {
                    break;
                }
            }
            if (is_string($val) && trim($val) !== '') {
                $split = preg_split('/\n|\r\n|•|\*|(?<=[.!?])\s+/', $val);
                foreach ($split as $line) {
                    $line = trim($line, " \t\n\r\0\x0B•*-\t");
                    if ($line !== '') {
                        $bullets[] = $line;
                    }
                }
                if (count($bullets) > 0) {
                    break;
                }
            }
        }
        if (count($bullets) === 0) {
            array_walk_recursive($data, function ($v) use (&$bullets) {
                if (is_string($v) && strlen($v) > 20 && strlen($v) < 500 && preg_match('/\b(feature|includes|comes with)\b/i', $v)) {
                    $bullets[] = trim($v);
                }
            });
            $bullets = array_unique(array_slice($bullets, 0, 20));
        }

        return array_values(array_unique($bullets));
    }

    private function getNestedValue(array $data, string $key): mixed
    {
        $keyLower = strtolower($key);
        foreach ($data as $k => $v) {
            if (strtolower((string) $k) === $keyLower) {
                return $v;
            }
            if (is_array($v)) {
                $found = $this->getNestedValue($v, $key);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * Extract image URLs from the Listings Items API attributes block.
     * Focuses on:
     *  - attributes.main_product_image
     *  - attributes.other_product_image
     *  - attributes.product_image
     */
    private function extractImagesFromAttributes(array $attributes): array
    {
        if (empty($attributes)) {
            return [];
        }

        $normalized = [];
        foreach ($attributes as $k => $v) {
            $normalized[strtolower((string) $k)] = $v;
        }

        $imageAttrKeys = [
            'main_product_image_locator',
            'other_product_image_locator_1',
            'other_product_image_locator_2',
            'other_product_image_locator_3',
            'other_product_image_locator_4',
            'other_product_image_locator_5',
            'other_product_image_locator_6',
            'other_product_image_locator_7',
            'other_product_image_locator_8',
            'main_product_image',
            'other_product_image',
            'product_image',
            'images',
            'product_images',
            'other_product_images',
            'main_image',
            'variant_images',
            'fulfillment_images',
        ];

        $urls = [];
        $seen = [];

        foreach ($imageAttrKeys as $attrKey) {
            if (! isset($normalized[$attrKey]) || ! is_array($normalized[$attrKey])) {
                continue;
            }

            foreach ($normalized[$attrKey] as $entry) {
                $value = is_array($entry) && array_key_exists('value', $entry) ? $entry['value'] : $entry;

                // Sometimes value itself is another wrapper with "value" inside.
                if (is_array($value) && array_key_exists('value', $value) && (is_string($value['value']) || is_array($value['value']))) {
                    $value = $value['value'];
                }

                $candidates = [];

                if (is_string($value)) {
                    $candidates[] = $value;
                } elseif (is_array($value)) {
                    foreach (['media_location', 'locator', 'url', 'image_url'] as $key) {
                        if (! empty($value[$key]) && is_string($value[$key])) {
                            $candidates[] = $value[$key];
                        }
                    }
                }

                foreach ($candidates as $rawUrl) {
                    $url = trim($rawUrl);
                    if ($url === '' || isset($seen[$url])) {
                        continue;
                    }
                    if (! preg_match('#^https?://#i', $url)) {
                        continue;
                    }
                    $seen[$url] = true;
                    $urls[] = $url;
                }
            }
        }

        return array_values($urls);
    }

    /**
     * Extract video metadata (url, thumbnail, duration) from the Listings Items API
     * attributes block. Only considers explicit video attribute names (not media_location).
     * Filters out URLs that are clearly images or already in image list to avoid false positives.
     */
    private function extractVideosFromAttributes(array $attributes, array $imageUrls): array
    {
        if (empty($attributes)) {
            return [];
        }

        $normalized = [];
        foreach ($attributes as $k => $v) {
            $normalized[strtolower((string) $k)] = $v;
        }

        $videoAttrKeys = [
            'product_video',
            'videos',
            'video',
            'external_product_video',
            'video_locator',
            'video_url',
            'video_metadata',
            'video_content',
            'main_product_video_locator',
        ];

        $videos = [];
        $seen = [];
        $firstImage = $imageUrls[0] ?? '';
        $imageSet = array_flip(array_map('strval', $imageUrls));

        $collectEntries = function ($val) use (&$collectEntries): array {
            if (! is_array($val)) {
                return [];
            }
            $entries = [];
            foreach ($val as $item) {
                if (is_array($item) && (isset($item['value']) || isset($item['url']) || isset($item['locator']) || isset($item['media_location']))) {
                    $entries[] = $item;
                } elseif (is_string($item) && preg_match('#^https?://#', $item)) {
                    $entries[] = ['value' => $item];
                } elseif (is_array($item)) {
                    $nested = $collectEntries($item);
                    $entries = array_merge($entries, $nested);
                }
            }
            return $entries;
        };

        $hasVideoAttributes = false;

        foreach ($videoAttrKeys as $attrKey) {
            if (! isset($normalized[$attrKey])) {
                continue;
            }
            $val = $normalized[$attrKey];
            $hasVideoAttributes = true;

            $entries = is_array($val) ? $collectEntries($val) : [];
            if (empty($entries) && is_array($val) && ! isset($val[0])) {
                $entries = [$val];
            }

            foreach ($entries as $entry) {
                $parsed = $this->parseVideoAttributeEntry($entry);
                $url = $parsed['url'] ?? null;

                if (! is_string($url)) {
                    continue;
                }

                $url = trim($url);
                if ($url === '' || isset($seen[$url])) {
                    continue;
                }
                if (! preg_match('#^https?://#i', $url)) {
                    continue;
                }
                if ($this->urlLooksLikeImage($url) || isset($imageSet[$url])) {
                    continue;
                }

                $seen[$url] = true;

                $thumbnail = $parsed['thumbnail'] ?? '';
                if (! is_string($thumbnail) || trim($thumbnail) === '') {
                    $thumbnail = $firstImage;
                }

                $duration = (string) ($parsed['duration'] ?? '');

                $videos[] = [
                    'url' => $url,
                    'thumbnail' => $thumbnail,
                    'duration' => $duration,
                ];
            }
        }

        return $videos;
    }

    /**
     * Parse a single product_video-style attribute entry into a normalized
     * ['url' => ..., 'thumbnail' => ..., 'duration' => ...] array.
     *
     * Handles shapes like:
     *  - ['value' => 'https://...mp4']
     *  - ['value' => ['locator' => 'https://...mp4', 'thumbnail' => 'https://...jpg']]
     *  - ['locator' => 'https://...mp4']
     */
    private function parseVideoAttributeEntry(mixed $entry): array
    {
        $url = null;
        $thumbnail = '';
        $duration = '';

        $value = is_array($entry) && array_key_exists('value', $entry) ? $entry['value'] : $entry;

        // Sometimes there's a nested "value" wrapper as well.
        if (is_array($value) && array_key_exists('value', $value) && (is_string($value['value']) || is_array($value['value']))) {
            $inner = $value['value'];
            if (is_string($inner)) {
                $value = $inner;
            } elseif (is_array($inner)) {
                $value = array_merge($value, $inner);
            }
        }

        if (is_string($value)) {
            $url = $value;
        } elseif (is_array($value)) {
            foreach (['locator', 'url', 'media_location', 'asset_url'] as $key) {
                if (! empty($value[$key]) && is_string($value[$key])) {
                    $url = $value[$key];
                    break;
                }
            }

            foreach (['thumbnail', 'thumbnail_url', 'thumbnailUrl', 'preview_image', 'preview_image_location', 'previewImageLocation'] as $tKey) {
                if (! empty($value[$tKey]) && is_string($value[$tKey])) {
                    $thumbnail = $value[$tKey];
                    break;
                }
            }

            foreach (['duration', 'durationSeconds', 'duration_seconds'] as $dKey) {
                if (isset($value[$dKey]) && $value[$dKey] !== '' && $value[$dKey] !== null) {
                    $duration = (string) $value[$dKey];
                    break;
                }
            }
        }

        if ($url === null && is_array($entry)) {
            foreach (['url', 'locator', 'media_location'] as $key) {
                if (! empty($entry[$key]) && is_string($entry[$key])) {
                    $url = $entry[$key];
                    break;
                }
            }
        }

        return [
            'url' => $url,
            'thumbnail' => $thumbnail,
            'duration' => $duration,
        ];
    }

    /**
     * Merge two video lists while de-duplicating by URL and ensuring the
     * structure ['url' => ..., 'thumbnail' => ..., 'duration' => ''].
     */
    private function mergeVideoLists(array $primary, array $fallback): array
    {
        $merged = [];
        $seen = [];

        $add = function (array $video) use (&$merged, &$seen) {
            $url = isset($video['url']) ? trim((string) $video['url']) : '';
            if ($url === '' || isset($seen[$url])) {
                return;
            }
            $seen[$url] = true;

            $merged[] = [
                'url' => $url,
                'thumbnail' => isset($video['thumbnail']) ? (string) $video['thumbnail'] : '',
                'duration' => isset($video['duration']) ? (string) $video['duration'] : '',
            ];
        };

        foreach ($primary as $v) {
            $add($v);
        }
        foreach ($fallback as $v) {
            $add($v);
        }

        return $merged;
    }

    private function extractImageUrlsFromListingsItemResponse(array $data): array
    {
        $urls = [];
        $seen = [];
        $re = '/^https?:\/\/[^\s"\']+\.(jpe?g|png|gif|webp)(\?[^\s"\']*)?$/i';
        array_walk_recursive($data, function ($v) use (&$urls, &$seen, $re) {
            if (!is_string($v) || isset($seen[$v])) {
                return;
            }
            $v = trim($v);
            if ($v === '' || strlen($v) < 20) {
                return;
            }
            if (preg_match($re, $v) || (preg_match('#^https?://#', $v) && preg_match('#(image|img|photo|media)#i', $v))) {
                $seen[$v] = true;
                $urls[] = $v;
            }
        });
        return array_values(array_unique($urls));
    }

    /**
     * Extract video URLs from full response only from explicit video keys.
     * Excludes image URLs (by extension and by membership in imageUrls) to avoid
     * treating media_location image URLs as videos.
     */
    private function extractVideoUrlsFromListingsItemResponse(array $data, array $imageUrls): array
    {
        $videos = [];
        $seen = [];
        $firstImage = $imageUrls[0] ?? '';
        $imageSet = array_flip(array_map('strval', $imageUrls));
        $videoUrlPattern = '#(youtube\.com|youtu\.be|vimeo\.com|\.mp4|product-video)#i';
        $addVideo = function (string $url, string $thumb = '', string $duration = '') use (&$videos, &$seen, $firstImage, $imageSet) {
            $url = trim($url);
            if ($url === '' || strlen($url) < 15 || isset($seen[$url])) {
                return;
            }
            if (! preg_match('#^https?://#', $url)) {
                return;
            }
            if (preg_match('#\.(jpe?g|png|gif|webp)(\?|$)#i', $url)) {
                return;
            }
            if (isset($imageSet[$url])) {
                return;
            }
            $seen[$url] = true;
            $videos[] = [
                'url' => $url,
                'thumbnail' => $thumb ?: $firstImage,
                'duration' => $duration,
            ];
        };
        $explicitVideoKeys = ['video_urls', 'product_videos', 'videos', 'video', 'main_video', 'video_url', 'product_video'];
        foreach ($explicitVideoKeys as $key) {
            $val = $this->getNestedValue($data, $key);
            if ($val === null) {
                continue;
            }
            if (is_string($val)) {
                $addVideo($val);
                continue;
            }
            if (is_array($val)) {
                foreach ($val as $item) {
                    if (is_string($item)) {
                        $addVideo($item);
                    }
                    if (is_array($item)) {
                        $url = $item['url'] ?? $item['video_url'] ?? $item['src'] ?? null;
                        if (is_string($url)) {
                            $addVideo(
                                $url,
                                $item['thumbnail'] ?? $item['thumb'] ?? '',
                                (string) ($item['duration'] ?? '')
                            );
                        }
                    }
                }
            }
        }
        array_walk_recursive($data, function ($v, $k) use (&$videos, &$seen, $firstImage, $videoUrlPattern, $addVideo) {
            if (! is_string($v)) {
                return;
            }
            $v = trim($v);
            if ($v === '' || strlen($v) < 15 || isset($seen[$v])) {
                return;
            }
            if (! preg_match('#^https?://#', $v)) {
                return;
            }
            $key = is_string($k) ? strtolower($k) : '';
            $isVideoKey = str_contains($key, 'video') && ! str_contains($key, 'media_location');
            $looksLikeVideoUrl = (bool) preg_match($videoUrlPattern, $v);
            if ($isVideoKey || $looksLikeVideoUrl) {
                $addVideo($v);
            }
        });
        return $videos;
    }

    public function getFbaShipments($status = null, $marketplaceId = null, $lastUpdatedAfter = null, $lastUpdatedBefore = null)
    {
        try {
            $accessToken = $this->getAccessToken();
            if (!$accessToken) {
                throw new \Exception('Could not obtain access token');
            }

            $url = $this->endpoint . '/fba/inbound/v0/shipments';

            // Build query parameters
            $queryParams = ['QueryType' => 'SHIPMENT'];
            
            // Add marketplace if specified
            if ($marketplaceId) {
                $queryParams['MarketplaceId'] = $marketplaceId;
            }
            
            // Add date filters if specified
            if ($lastUpdatedAfter) {
                $queryParams['LastUpdatedAfter'] = $lastUpdatedAfter;
            }
            if ($lastUpdatedBefore) {
                $queryParams['LastUpdatedBefore'] = $lastUpdatedBefore;
            }
            
            // Add shipment status list - Amazon API expects comma-separated values
            if ($status) {
                $statuses = is_array($status) ? $status : [$status];
                $queryParams['ShipmentStatusList'] = implode(',', $statuses);
            } else {
                // Default statuses to get all shipments
                $queryParams['ShipmentStatusList'] = 'WORKING,SHIPPED,IN_TRANSIT,DELIVERED,CHECKED_IN,RECEIVING,CLOSED,CANCELLED,DELETED,ERROR';
            }

            $allShipments = [];
            $nextToken = null;
            $pageCount = 0;
            
            // Paginate through all results
            do {
                $pageCount++;
                if ($nextToken) {
                    $queryParams['NextToken'] = $nextToken;
                }
                
                $response = Http::withHeaders([
                    'x-amz-access-token' => $accessToken,
                    'Content-Type' => 'application/json',
                ])
                ->timeout(120) // 120 second timeout (Amazon API is slow)
                ->retry(2, 1000) // Retry twice with 1 second delay
                ->get($url, $queryParams);

                if ($response->failed()) {
                    Log::error('FBA Shipments API failed', [
                        'status' => $response->status(),
                        'body' => $response->body(),
                        'url' => $url,
                        'params' => $queryParams
                    ]);
                    throw new \Exception('API request failed: ' . $response->status() . ' - ' . $response->body());
                }
                
                $data = $response->json();
                
                // Add shipments from this page
                if (isset($data['payload']['ShipmentData'])) {
                    $shipmentsInPage = count($data['payload']['ShipmentData']);
                    $allShipments = array_merge($allShipments, $data['payload']['ShipmentData']);
                    Log::info("FBA Shipments API - Page {$pageCount}: fetched {$shipmentsInPage} shipments, total so far: " . count($allShipments));
                }
                
                // Get next token for pagination
                $nextToken = $data['payload']['NextToken'] ?? null;
                
                if ($nextToken) {
                    Log::info("FBA Shipments API - NextToken received, fetching next page...");
                }
                
                // Rate limiting - small delay between requests
                if ($nextToken) {
                    usleep(500000); // 0.5 second delay
                }
                
            } while ($nextToken);
            
            Log::info("FBA Shipments API - Completed. Total pages: {$pageCount}, Total shipments: " . count($allShipments));
            
            // Return all shipments in standard format
            return [
                'payload' => [
                    'ShipmentData' => $allShipments
                ]
            ];
        } catch (\Exception $e) {
            Log::error('Error fetching FBA shipments', [
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Fetch FBA shipments with streaming/callback approach
     * Calls the callback function after each page is fetched
     * This allows processing data incrementally instead of waiting for all pages
     * 
     * CRITICAL FIX: Added QueryType parameter based on Amazon SP-API documentation
     * - QueryType=SHIPMENT: Use when filtering by ShipmentStatusList/ShipmentIdList WITHOUT dates
     * - QueryType=DATE_RANGE: Use when filtering by LastUpdatedAfter/LastUpdatedBefore WITH dates
     * - QueryType=NEXT_TOKEN: Automatically used when NextToken is present
     */
    public function getFbaShipmentsStreaming($status = null, $marketplaceId = null, $lastUpdatedAfter = null, $lastUpdatedBefore = null, $callback = null)
    {
        try {
            $url = $this->endpoint . '/fba/inbound/v0/shipments';

            // Build query parameters based on documentation requirements
            $queryParams = [];
            
            // Default marketplace to US if not specified
            if (!$marketplaceId) {
                $marketplaceId = 'ATVPDKIKX0DER'; // Amazon US marketplace
            }
            $queryParams['MarketplaceId'] = $marketplaceId;
            
            // CRITICAL FIX: Use proper QueryType based on filter type
            // According to Amazon SP-API docs, QueryType determines which parameters are valid
            if ($lastUpdatedAfter || $lastUpdatedBefore) {
                // Use DATE_RANGE query type when filtering by dates
                $queryParams['QueryType'] = 'DATE_RANGE';
                
                if ($lastUpdatedAfter) {
                    $queryParams['LastUpdatedAfter'] = $lastUpdatedAfter;
                }
                
                if ($lastUpdatedBefore) {
                    $queryParams['LastUpdatedBefore'] = $lastUpdatedBefore;
                }
                
                // When using DATE_RANGE, we can optionally filter by status
                if ($status) {
                    $statuses = is_array($status) ? $status : [$status];
                    $queryParams['ShipmentStatusList'] = implode(',', $statuses);
                }
            } else {
                // Use SHIPMENT query type when filtering by status without dates
                $queryParams['QueryType'] = 'SHIPMENT';
                
                if ($status) {
                    $statuses = is_array($status) ? $status : [$status];
                    $queryParams['ShipmentStatusList'] = implode(',', $statuses);
                } else {
                    // Default to all statuses if none specified
                    $queryParams['ShipmentStatusList'] = 'WORKING,SHIPPED,IN_TRANSIT,DELIVERED,CHECKED_IN,RECEIVING,CLOSED,CANCELLED,DELETED,ERROR';
                }
            }

            $nextToken = null;
            $pageCount = 0;
            $totalShipments = 0;
            
            // Paginate and process each page immediately
            do {
                $pageCount++;
                
                // Get fresh access token for each page to avoid expiration
                $accessToken = $this->getAccessToken();
                if (!$accessToken) {
                    throw new \Exception('Could not obtain access token for page ' . $pageCount);
                }
                
                if ($nextToken) {
                    $queryParams['NextToken'] = $nextToken;
                    // When using NextToken, QueryType must be NEXT_TOKEN
                    $queryParams['QueryType'] = 'NEXT_TOKEN';
                }
                
                // DEBUG: Log exact API call details
                Log::info("FBA API Call - Page {$pageCount}", [
                    'url' => $url,
                    'query_params' => $queryParams,
                    'has_next_token' => !empty($nextToken)
                ]);
                
                try {
                    $response = Http::withHeaders([
                        'x-amz-access-token' => $accessToken,
                        'Content-Type' => 'application/json',
                    ])
                    ->timeout(120)
                    ->retry(2, 1000)
                    ->get($url, $queryParams);

                    if ($response->failed()) {
                        $errorBody = $response->body();
                        Log::error('FBA Shipments API failed', [
                            'page' => $pageCount,
                            'status' => $response->status(),
                            'body' => $errorBody,
                        ]);
                        
                        // If 403 Unauthorized, try to get fresh token and retry once
                        if ($response->status() === 403) {
                            Log::warning("Got 403 on page {$pageCount}, clearing token cache and retrying...");
                            Cache::forget('amazon_spapi_access_token');
                            $accessToken = $this->getAccessToken();
                            
                            $response = Http::withHeaders([
                                'x-amz-access-token' => $accessToken,
                                'Content-Type' => 'application/json',
                            ])
                            ->timeout(120)
                            ->get($url, $queryParams);
                            
                            if ($response->failed()) {
                                throw new \Exception('API request failed after token refresh: ' . $response->status() . ' - ' . $errorBody);
                            }
                        } else {
                            throw new \Exception('API request failed: ' . $response->status() . ' - ' . $errorBody);
                        }
                    }
                    
                    $data = $response->json();
                    
                    // Process this page immediately via callback
                    if (isset($data['payload']['ShipmentData']) && is_callable($callback)) {
                        $shipments = $data['payload']['ShipmentData'];
                        $shipmentsInPage = count($shipments);
                        $totalShipments += $shipmentsInPage;
                        
                        // Log first 3 shipment IDs from this page for debugging
                        $shipmentIds = array_slice(array_map(function($s) {
                            return $s['ShipmentId'] ?? 'unknown';
                        }, $shipments), 0, 3);
                        
                        Log::info("FBA Streaming - Page {$pageCount}: fetched {$shipmentsInPage} shipments, calling callback...", [
                            'sample_ids' => implode(', ', $shipmentIds)
                        ]);
                        
                        // Call the callback to process this page
                        try {
                            $callback($shipments);
                            Log::info("FBA Streaming - Page {$pageCount}: callback completed successfully");
                        } catch (\Exception $callbackError) {
                            Log::error("FBA Streaming - Page {$pageCount}: callback error", [
                                'error' => $callbackError->getMessage()
                            ]);
                            // Continue to next page even if callback fails
                        }
                    }
                    
                    $nextToken = $data['payload']['NextToken'] ?? null;
                    
                    if ($nextToken) {
                        usleep(500000); // 0.5 second delay between requests
                    }
                    
                } catch (\Exception $pageError) {
                    Log::error("FBA Streaming - Page {$pageCount}: error", [
                        'error' => $pageError->getMessage(),
                        'total_shipments_processed' => $totalShipments
                    ]);
                    
                    // Don't throw - just break the loop and return what we've processed so far
                    Log::warning("Stopping pagination due to error. Processed {$pageCount} pages with {$totalShipments} total shipments.");
                    break;
                }
                
            } while ($nextToken);
            
            Log::info("FBA Streaming - Completed. Total pages: {$pageCount}, Total shipments: {$totalShipments}");
            
        } catch (\Exception $e) {
            Log::error('Error in FBA shipments streaming', [
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    public function getFbaShipmentItems($shipmentId)
    {
        try {
            $accessToken = $this->getAccessToken();
            if (!$accessToken) {
                throw new \Exception('Could not obtain access token');
            }

            $url = $this->endpoint . "/fba/inbound/v0/shipments/{$shipmentId}/items";

            $response = Http::withHeaders([
                'x-amz-access-token' => $accessToken,
                'Content-Type' => 'application/json',
            ])->get($url);

            if ($response->failed()) {
                Log::error('FBA Shipment Items API failed', [
                    'shipment_id' => $shipmentId,
                    'status' => $response->status(),
                    'body' => $response->body()
                ]);
                throw new \Exception('API request failed: ' . $response->status());
            }

            return $response->json();
        } catch (\Exception $e) {
            Log::error('Error fetching FBA shipment items', [
                'shipment_id' => $shipmentId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Prefer seller SKU from amazon_metrics when identifier is ASIN/FNSKU or alternate column.
     */
    private function resolveAmazonSellerSkuForBullets(string $identifier): string
    {
        $id = trim($identifier);
        if ($id === '' || ! Schema::hasTable('amazon_metrics')) {
            return $id;
        }

        $row = DB::table('amazon_metrics')
            ->where(function ($q) use ($id) {
                $q->where('sku', $id)
                    ->orWhere('sku', strtoupper($id))
                    ->orWhere('sku', strtolower($id));
            })
            ->first();

        if (! $row) {
            $cols = Schema::getColumnListing('amazon_metrics');
            foreach (['asin', 'fnsku', 'seller_sku', 'amazon_sku'] as $col) {
                if (! in_array($col, $cols, true)) {
                    continue;
                }
                $row = DB::table('amazon_metrics')->where($col, $id)->first();
                if ($row) {
                    break;
                }
            }
        }

        if ($row && ! empty($row->sku)) {
            return trim((string) $row->sku);
        }

        return $id;
    }

    /**
     * GET current listing attributes (for image patch path discovery).
     *
     * @return array<string, mixed>
     */
    private function getListingItemAttributes(string $sellerSku, string $accessToken): array
    {
        $sellerId = config('services.amazon_sp.seller_id');
        $marketplaceId = (string) config('services.amazon_sp.marketplace_id', 'ATVPDKIKX0DER');
        if (empty($sellerId)) {
            return [];
        }

        $encoded = rawurlencode($sellerSku);
        $url = $this->endpoint.'/listings/2021-08-01/items/'.$sellerId.'/'.$encoded
            .'?marketplaceIds='.$marketplaceId.'&includedData=attributes';

        try {
            $response = Http::withoutVerifying()->withHeaders([
                'x-amz-access-token' => $accessToken,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->timeout(45)->get($url);

            if (! $response->successful()) {
                return [];
            }

            $body = $response->json();

            return isset($body['attributes']) && is_array($body['attributes']) ? $body['attributes'] : [];
        } catch (\Throwable $e) {
            Log::warning('Amazon getListingItemAttributes failed', ['sku' => $sellerSku, 'error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Case-insensitive check for an attribute key on the listing.
     */
    private function listingHasAttributeKey(array $attributes, string $key): bool
    {
        $k = strtolower($key);
        foreach (array_keys($attributes) as $name) {
            if (strtolower((string) $name) === $k) {
                return true;
            }
        }

        return false;
    }

    /**
     * Build ordered patch strategies for image updates. Paths must match Product Type Definitions
     * (see Listings Items API + Product Type Definitions API). Common US: main_product_image_locator + other_product_image_locator_1..8.
     *
     * @param  list<string>  $urls
     * @return list<array{label: string, patches: list<array<string, mixed>>}>
     */
    private function buildAmazonListingImagePatchStrategies(array $urls, string $marketplaceId, array $attributes): array
    {
        $urls = array_values(array_slice($urls, 0, 9));
        $strategies = [];

        $locatorValueSnake = function (string $url) use ($marketplaceId): array {
            return [
                [
                    'marketplace_id' => $marketplaceId,
                    'media_location' => $url,
                ],
            ];
        };

        $locatorValueCamel = function (string $url) use ($marketplaceId): array {
            return [
                [
                    'marketplaceId' => $marketplaceId,
                    'mediaLocation' => $url,
                ],
            ];
        };

        // 1) Standard locator model (fixes "invalid path" when main_product_image is not in schema)
        $patchesLocatorSnake = [
            [
                'op' => 'replace',
                'path' => '/attributes/main_product_image_locator',
                'value' => $locatorValueSnake($urls[0]),
            ],
        ];
        foreach (array_slice($urls, 1) as $i => $url) {
            $n = $i + 1;
            if ($n > 8) {
                break;
            }
            $patchesLocatorSnake[] = [
                'op' => 'replace',
                'path' => '/attributes/other_product_image_locator_'.$n,
                'value' => $locatorValueSnake($url),
            ];
        }
        $strategies[] = ['label' => 'main_product_image_locator + other_product_image_locator_1..N (marketplace_id + media_location)', 'patches' => $patchesLocatorSnake];

        // 2) Same paths, camelCase keys (some schemas / SDK examples)
        $patchesLocatorCamel = [
            [
                'op' => 'replace',
                'path' => '/attributes/main_product_image_locator',
                'value' => $locatorValueCamel($urls[0]),
            ],
        ];
        foreach (array_slice($urls, 1) as $i => $url) {
            $n = $i + 1;
            if ($n > 8) {
                break;
            }
            $patchesLocatorCamel[] = [
                'op' => 'replace',
                'path' => '/attributes/other_product_image_locator_'.$n,
                'value' => $locatorValueCamel($url),
            ];
        }
        $strategies[] = ['label' => 'main_product_image_locator + other_product_image_locator_1..N (marketplaceId + mediaLocation)', 'patches' => $patchesLocatorCamel];

        // 3) Legacy / alternate: main_product_image + other_product_image (array of locator rows)
        $rowSnake = function (string $url) use ($marketplaceId): array {
            return [
                'marketplace_id' => $marketplaceId,
                'media_location' => $url,
            ];
        };
        $mainOther = [
            [
                'op' => 'replace',
                'path' => '/attributes/main_product_image',
                'value' => [$rowSnake($urls[0])],
            ],
        ];
        $rest = array_slice($urls, 1);
        if ($rest !== []) {
            $mainOther[] = [
                'op' => 'replace',
                'path' => '/attributes/other_product_image',
                'value' => array_map($rowSnake, $rest),
            ];
        }
        $strategies[] = ['label' => 'main_product_image + other_product_image', 'patches' => $mainOther];

        // 4) Some product types expose /attributes/images (nested main.link + order)
        $imagesNested = [];
        foreach ($urls as $i => $url) {
            $imagesNested[] = [
                'main' => [
                    'link' => $url,
                    'order' => $i + 1,
                ],
            ];
        }
        $strategies[] = ['label' => '/attributes/images (main.link + order)', 'patches' => [
            [
                'op' => 'replace',
                'path' => '/attributes/images',
                'value' => $imagesNested,
            ],
        ]];

        // 5) fulfillment_images (reported in some seller docs)
        $strategies[] = ['label' => '/attributes/fulfillment_images (marketplace_id + media_location)', 'patches' => [
            [
                'op' => 'replace',
                'path' => '/attributes/fulfillment_images',
                'value' => array_map($rowSnake, $urls),
            ],
        ]];

        // If we know which keys exist on the listing, try those first
        $preferred = [];
        $restStrategies = [];
        if ($this->listingHasAttributeKey($attributes, 'main_product_image_locator')) {
            $preferred[] = $strategies[0];
            $preferred[] = $strategies[1];
        }
        if ($this->listingHasAttributeKey($attributes, 'main_product_image') && ! $this->listingHasAttributeKey($attributes, 'main_product_image_locator')) {
            $preferred[] = $strategies[2];
        }
        if ($this->listingHasAttributeKey($attributes, 'images')) {
            $preferred[] = $strategies[3];
        }
        if ($this->listingHasAttributeKey($attributes, 'fulfillment_images')) {
            $preferred[] = $strategies[4];
        }

        $seen = [];
        $ordered = [];
        foreach (array_merge($preferred, $strategies) as $s) {
            $h = md5(json_encode($s['patches']));
            if (isset($seen[$h])) {
                continue;
            }
            $seen[$h] = true;
            $ordered[] = $s;
        }

        return $ordered;
    }

    /**
     * PATCH listing image attributes (main + other product images) via Listings Items API.
     *
     * @param  list<string>  $imageUrls  Public HTTPS URLs (JPEG/PNG per Amazon rules).
     * @return array{success: bool, message: string}
     */
    public function updateListingImages(string $identifier, array $imageUrls): array
    {
        $sku = $this->resolveAmazonSellerSkuForBullets($identifier);
        $urls = array_values(array_filter(array_map('trim', $imageUrls), fn ($s) => $s !== ''));
        $urls = array_slice($urls, 0, 9);
        if ($sku === '' || $urls === []) {
            return ['success' => false, 'message' => 'SKU (or ASIN from amazon_metrics) and at least one image URL are required.'];
        }

        foreach ($urls as $u) {
            if (! preg_match('#^https://#i', $u)) {
                return ['success' => false, 'message' => 'Amazon requires publicly reachable HTTPS image URLs.'];
            }
        }

        $sellerId = config('services.amazon_sp.seller_id');
        $marketplaceId = (string) config('services.amazon_sp.marketplace_id', 'ATVPDKIKX0DER');
        if (empty($sellerId)) {
            return ['success' => false, 'message' => 'Amazon Seller ID is not configured.'];
        }

        $amazonSku = null;
        $productType = null;
        $lastError = null;
        $triedLabels = [];

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $accessToken = $this->getAccessToken($attempt > 1);
                if (empty($accessToken)) {
                    return ['success' => false, 'message' => 'Failed to get Amazon access token.'];
                }

                if ($amazonSku === null) {
                    $listingTarget = $this->resolveAmazonListingTarget($sku, $accessToken);
                    $amazonSku = $listingTarget['amazon_sku'];
                    $productType = $listingTarget['product_type'];
                    if (empty($amazonSku)) {
                        return ['success' => false, 'message' => 'SKU not found in Amazon.'];
                    }
                }

                if ($productType === null) {
                    $productType = $this->getAmazonProductType($sku, $amazonSku, $accessToken);
                    if (empty($productType)) {
                        return ['success' => false, 'message' => 'Product type not found for SKU.'];
                    }
                }

                $attributes = $this->getListingItemAttributes($amazonSku, $accessToken);
                $strategies = $this->buildAmazonListingImagePatchStrategies($urls, $marketplaceId, $attributes);

                $encodedSku = rawurlencode($amazonSku);
                $endpoint = $this->endpoint.'/listings/2021-08-01/items/'.$sellerId.'/'.$encodedSku.'?marketplaceIds='.$marketplaceId;

                $response = null;
                foreach ($strategies as $strategy) {
                    $triedLabels[] = $strategy['label'];
                    $body = [
                        'productType' => $productType,
                        'patches' => $strategy['patches'],
                    ];

                    $response = Http::withHeaders([
                        'x-amz-access-token' => $accessToken,
                        'Content-Type' => 'application/json',
                        'Accept' => 'application/json',
                    ])->timeout(60)->patch($endpoint, $body);

                    $responseData = $response->json() ?? [];

                    $rejected = self::listingsResponseErrors(is_array($responseData) ? $responseData : []);
                    if ($response->successful() && empty($responseData['errors']) && $rejected !== []) {
                        // HTTP 200 but Amazon refused the images (status INVALID): count it as a failed strategy.
                        $responseData['errors'] = [['message' => implode(' ', $rejected)]];
                    }

                    if ($response->successful() && empty($responseData['errors'])) {
                        Log::info('Amazon listing images updated', [
                            'sku' => $sku,
                            'amazon_sku' => $amazonSku,
                            'count' => count($urls),
                            'strategy' => $strategy['label'],
                            'attribute_keys_sample' => array_slice(array_keys($attributes), 0, 25),
                        ]);

                        return ['success' => true, 'message' => 'Amazon listing images updated ('.$strategy['label'].').'];
                    }

                    $lastError = $responseData['errors'][0]['message'] ?? $response->body();
                    if (is_array($lastError)) {
                        $lastError = json_encode($lastError);
                    }
                    $lastError = (string) $lastError;

                    Log::warning('Amazon image patch strategy failed', [
                        'sku' => $sku,
                        'strategy' => $strategy['label'],
                        'status' => $response->status(),
                        'message' => substr($lastError, 0, 500),
                    ]);
                }

                if (isset($response) && in_array($response->status(), [401, 403, 500, 502, 503], true) && $attempt < 2) {
                    sleep(1);
                    continue;
                }

                $summary = 'None of the image patch strategies succeeded. Tried: '.implode('; ', array_unique($triedLabels)).'. ';
                $summary .= 'Last error: '.$lastError.'. ';
                $summary .= 'Use Product Type Definitions API for product type "'.$productType.'" to confirm image attribute names for your marketplace.';

                return ['success' => false, 'message' => $summary];
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                if ($attempt >= 2) {
                    return ['success' => false, 'message' => $lastError];
                }
            }
        }

        return ['success' => false, 'message' => (string) $lastError];
    }

    /**
     * Dry run: validate SKU, URLs, listing, and patch strategies without PATCH or metrics write.
     *
     * @param  list<string>  $imageUrls
     * @return array{success: bool, message: string, dry_run?: bool, amazon_sku?: string, product_type?: string, strategies?: list<string>, image_count?: int}
     */
    public function dryRunUpdateImages(string $identifier, array $imageUrls): array
    {
        $sku = $this->resolveAmazonSellerSkuForBullets($identifier);
        $urls = array_values(array_filter(array_map('trim', $imageUrls), fn ($s) => $s !== ''));
        $urls = array_slice($urls, 0, 9);
        if ($sku === '' || $urls === []) {
            return ['success' => false, 'message' => 'SKU (or ASIN from amazon_metrics) and at least one image URL are required.', 'dry_run' => true];
        }

        foreach ($urls as $u) {
            if (! preg_match('#^https://#i', $u)) {
                return ['success' => false, 'message' => 'Amazon requires publicly reachable HTTPS image URLs.', 'dry_run' => true];
            }
        }

        $sellerId = config('services.amazon_sp.seller_id');
        $marketplaceId = (string) config('services.amazon_sp.marketplace_id', 'ATVPDKIKX0DER');
        if (empty($sellerId)) {
            return ['success' => false, 'message' => 'Amazon Seller ID is not configured.', 'dry_run' => true];
        }

        try {
            $accessToken = $this->getAccessToken();
            if (empty($accessToken)) {
                return ['success' => false, 'message' => 'Failed to get Amazon access token.', 'dry_run' => true];
            }

            $amazonSku = $this->findAmazonSkuFormat($sku, $accessToken);
            if (empty($amazonSku)) {
                return ['success' => false, 'message' => 'SKU not found in Amazon.', 'dry_run' => true];
            }

            $productType = $this->getAmazonProductType($sku, $amazonSku, $accessToken);
            if (empty($productType)) {
                return ['success' => false, 'message' => 'Product type not found for SKU.', 'dry_run' => true];
            }

            $attributes = $this->getListingItemAttributes($amazonSku, $accessToken);
            $strategies = $this->buildAmazonListingImagePatchStrategies($urls, $marketplaceId, $attributes);
            if ($strategies === []) {
                return [
                    'success' => false,
                    'message' => 'No image patch strategies could be built for product type '.$productType.'.',
                    'dry_run' => true,
                    'amazon_sku' => $amazonSku,
                    'product_type' => $productType,
                ];
            }

            $labels = array_map(fn ($s) => $s['label'] ?? 'unknown', $strategies);

            return [
                'success' => true,
                'dry_run' => true,
                'message' => 'Dry run OK: would push '.count($urls).' image(s) to Amazon listing '.$amazonSku.' ('.count($strategies).' patch strateg'.(count($strategies) === 1 ? 'y' : 'ies').': '.implode(', ', $labels).').',
                'amazon_sku' => $amazonSku,
                'product_type' => $productType,
                'strategies' => $labels,
                'image_count' => count($urls),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage(), 'dry_run' => true];
        }
    }

    /**
     * Image Master compatibility method: push images then persist image_urls in amazon_metrics.
     *
     * @param  list<string>  $images
     * @return array{success: bool, message: string}
     */
    public function updateImages(string $identifier, array $images): array
    {
        $images = array_slice(array_values(array_unique(array_filter(array_map('trim', $images), fn ($v) => $v !== ''))), 0, 9);
        if ($images === []) {
            return ['success' => false, 'message' => 'At least one image URL is required.'];
        }

        $res = $this->updateListingImages($identifier, $images);
        if (! ($res['success'] ?? false)) {
            return $res;
        }

        $sku = $this->resolveAmazonSellerSkuForBullets($identifier);
        $saved = $this->saveImageUrlsToAmazonMetrics($sku, $images);
        if (! $saved) {
            $res['message'] = ($res['message'] ?? 'Amazon listing images updated.').' Metrics save failed.';
        }

        return $res;
    }

    /**
     * @param  list<string>  $videoUrls
     * @return array{success: bool, message: string, normalized_urls?: list<string>}
     */
    public function updateListingVideos(string $identifier, array $videoUrls): array
    {
        $sku = $this->resolveAmazonSellerSkuForBullets($identifier);
        $urls = array_values(array_filter(array_map('trim', $videoUrls), fn ($s) => $s !== ''));
        $urls = array_slice($urls, 0, 3);
        if ($sku === '' || $urls === []) {
            return ['success' => false, 'message' => 'SKU (or ASIN from amazon_metrics) and at least one video URL are required.'];
        }

        foreach ($urls as $u) {
            if (! preg_match('#^https://#i', $u)) {
                return ['success' => false, 'message' => 'Amazon requires publicly reachable HTTPS video URLs.'];
            }
        }

        $sellerId = config('services.amazon_sp.seller_id');
        $marketplaceId = (string) config('services.amazon_sp.marketplace_id', 'ATVPDKIKX0DER');
        if (empty($sellerId)) {
            return ['success' => false, 'message' => 'Amazon Seller ID is not configured.'];
        }

        $amazonSku = null;
        $productType = null;
        $lastError = null;
        $triedLabels = [];

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $accessToken = $this->getAccessToken($attempt > 1);
                if (empty($accessToken)) {
                    return ['success' => false, 'message' => 'Failed to get Amazon access token.'];
                }

                if ($amazonSku === null) {
                    $listingTarget = $this->resolveAmazonListingTarget($sku, $accessToken);
                    $amazonSku = $listingTarget['amazon_sku'];
                    $productType = $listingTarget['product_type'];
                    if (empty($amazonSku)) {
                        return ['success' => false, 'message' => 'SKU not found in Amazon.'];
                    }
                }

                if ($productType === null) {
                    $productType = $this->getAmazonProductType($sku, $amazonSku, $accessToken);
                    if (empty($productType)) {
                        return ['success' => false, 'message' => 'Product type not found for SKU.'];
                    }
                }

                $attributes = $this->getListingItemAttributes($amazonSku, $accessToken);
                $strategies = $this->buildAmazonListingVideoPatchStrategies($urls, $marketplaceId);

                $encodedSku = rawurlencode($amazonSku);
                $endpoint = $this->endpoint.'/listings/2021-08-01/items/'.$sellerId.'/'.$encodedSku.'?marketplaceIds='.$marketplaceId;

                $response = null;
                foreach ($strategies as $strategy) {
                    $triedLabels[] = $strategy['label'];
                    $body = [
                        'productType' => $productType,
                        'patches' => $strategy['patches'],
                    ];

                    $response = Http::withHeaders([
                        'x-amz-access-token' => $accessToken,
                        'Content-Type' => 'application/json',
                        'Accept' => 'application/json',
                    ])->timeout(90)->patch($endpoint, $body);

                    $responseData = $response->json() ?? [];

                    // Amazon answers HTTP 200 with status INVALID (and the reasons in "issues") when it refuses the attribute,
                    // so a 200 alone does not mean the video was accepted.
                    $issueErrors = [];
                    foreach ((array) ($responseData['issues'] ?? []) as $issue) {
                        if (is_array($issue) && strtoupper((string) ($issue['severity'] ?? '')) === 'ERROR') {
                            $issueErrors[] = trim((string) ($issue['code'] ?? '').' '.(string) ($issue['message'] ?? ''));
                        }
                    }
                    $amazonStatus = strtoupper((string) ($responseData['status'] ?? 'ACCEPTED'));
                    if ($response->successful() && empty($responseData['errors']) && $amazonStatus !== 'INVALID' && $issueErrors === []) {
                        Log::info('Amazon listing videos updated', [
                            'sku' => $sku,
                            'amazon_sku' => $amazonSku,
                            'count' => count($urls),
                            'strategy' => $strategy['label'],
                        ]);

                        return [
                            'success' => true,
                            'message' => 'Amazon listing video(s) updated ('.$strategy['label'].').',
                            'normalized_urls' => $urls,
                        ];
                    }

                    $lastError = $responseData['errors'][0]['message'] ?? ($issueErrors !== [] ? implode(' | ', array_slice($issueErrors, 0, 3)) : $response->body());
                    if (is_array($lastError)) {
                        $lastError = json_encode($lastError);
                    }
                    $lastError = (string) $lastError;

                    Log::warning('Amazon video patch strategy failed', [
                        'sku' => $sku,
                        'strategy' => $strategy['label'],
                        'status' => $response->status(),
                        'message' => substr($lastError, 0, 500),
                    ]);
                }

                if (isset($response) && in_array($response->status(), [401, 403, 500, 502, 503], true) && $attempt < 2) {
                    sleep(1);
                    continue;
                }

                $summary = 'None of the video patch strategies succeeded. Tried: '.implode('; ', array_unique($triedLabels)).'. ';
                $summary .= 'Last error: '.$lastError.'. ';
                $summary .= 'Your product type may not support product_video — check Product Type Definitions for "'.$productType.'".';

                return ['success' => false, 'message' => $summary];
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                if ($attempt >= 2) {
                    return ['success' => false, 'message' => $lastError];
                }
            }
        }

        return ['success' => false, 'message' => (string) $lastError];
    }

    /**
     * @param  list<string>  $videos
     * @return array{success: bool, message: string}
     */
    public function updateVideos(string $identifier, array $videos): array
    {
        $videos = array_slice(array_values(array_unique(array_filter(array_map('trim', $videos), fn ($v) => $v !== ''))), 0, 3);
        if ($videos === []) {
            return ['success' => false, 'message' => 'At least one video URL is required.'];
        }

        $res = $this->updateListingVideos($identifier, $videos);
        if (! ($res['success'] ?? false)) {
            return $res;
        }

        $sku = $this->resolveAmazonSellerSkuForBullets($identifier);
        $saved = $this->saveVideoUrlsToAmazonMetrics($sku, $videos);
        if (! $saved) {
            $res['message'] = ($res['message'] ?? 'Amazon listing videos updated.').' Metrics save failed.';
        }

        return $res;
    }

    /**
     * @param  list<string>  $urls
     * @return list<array{label: string, patches: list<array<string, mixed>>}>
     */
    private function buildAmazonListingVideoPatchStrategies(array $urls, string $marketplaceId): array
    {
        $primary = (string) ($urls[0] ?? '');
        $strategies = [];

        $isExternal = (bool) preg_match('#(?:youtube\.com|youtu\.be|vimeo\.com)#i', $primary);

        if ($isExternal) {
            $strategies[] = [
                'label' => 'external_product_video (string URL)',
                'patches' => [[
                    'op' => 'replace',
                    'path' => '/attributes/external_product_video',
                    'value' => [[
                        'marketplace_id' => $marketplaceId,
                        'value' => $primary,
                    ]],
                ]],
            ];
        }

        $strategies[] = [
            'label' => 'product_video (string URL)',
            'patches' => [[
                'op' => 'replace',
                'path' => '/attributes/product_video',
                'value' => [[
                    'marketplace_id' => $marketplaceId,
                    'value' => $primary,
                ]],
            ]],
        ];

        $strategies[] = [
            'label' => 'product_video (media_location)',
            'patches' => [[
                'op' => 'replace',
                'path' => '/attributes/product_video',
                'value' => [[
                    'marketplace_id' => $marketplaceId,
                    'value' => [
                        'media_location' => $primary,
                    ],
                ]],
            ]],
        ];

        $strategies[] = [
            'label' => 'product_video (locator)',
            'patches' => [[
                'op' => 'replace',
                'path' => '/attributes/product_video',
                'value' => [[
                    'marketplace_id' => $marketplaceId,
                    'value' => [
                        'locator' => $primary,
                    ],
                ]],
            ]],
        ];

        return $strategies;
    }

    /**
     * @param  list<string>  $videos
     */
    private function saveVideoUrlsToAmazonMetrics(string $sku, array $videos): bool
    {
        try {
            if (! Schema::hasTable('amazon_metrics') || ! Schema::hasColumn('amazon_metrics', 'sku')) {
                return false;
            }
            $payload = json_encode(array_values($videos), JSON_UNESCAPED_SLASHES);
            if ($payload === false) {
                return false;
            }

            $update = [];
            if (Schema::hasColumn('amazon_metrics', 'video_master_json')) {
                $update['video_master_json'] = $payload;
            }
            if (Schema::hasColumn('amazon_metrics', 'video_urls')) {
                $update['video_urls'] = $payload;
            }
            if ($update === []) {
                return false;
            }
            if (Schema::hasColumn('amazon_metrics', 'updated_at')) {
                $update['updated_at'] = now();
            }

            DB::table('amazon_metrics')->updateOrInsert(['sku' => $sku], $update);
            if (Schema::hasColumn('amazon_metrics', 'created_at')) {
                DB::table('amazon_metrics')->where('sku', $sku)->whereNull('created_at')->update(['created_at' => now()]);
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Amazon video metrics save failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Fetch A+ style description/images from Amazon listing attributes.
     *
     * @return array{
     *   success: bool,
     *   message?: string,
     *   description?: string,
     *   images?: array<int, string>,
     *   aplus_content?: string,
     *   data?: array<string, mixed>
     * }
     */
    public function fetchAplusContent(string $identifier): array
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return ['success' => false, 'message' => 'SKU is required.'];
        }

        $sku = $this->resolveAmazonSellerSkuForBullets($identifier);
        if ($sku === '') {
            return ['success' => false, 'message' => 'Could not resolve SKU.'];
        }

        Log::info('Amazon fetchAplusContent start', ['identifier' => $identifier, 'sku' => $sku]);

        $amazonSku = null;
        $lastError = null;
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $accessToken = $this->getAccessToken($attempt > 1);
                if (empty($accessToken)) {
                    return ['success' => false, 'message' => 'Failed to get Amazon access token.'];
                }

                if ($amazonSku === null) {
                    $amazonSku = $this->findAmazonSkuFormat($sku, $accessToken);
                    if (empty($amazonSku)) {
                        return $this->fetchAplusFallbackFromDb($sku, 'SKU not found in Amazon.');
                    }
                }

                $attributes = $this->getListingItemAttributes($amazonSku, $accessToken);
                $aplusHtml = $this->extractDescriptionHtmlFromAttributes($attributes);
                $images = array_slice($this->extractImagesFromAttributes($attributes), 0, 12);
                $description = trim(strip_tags($aplusHtml));

                if ($aplusHtml === '' && $images === []) {
                    Log::warning('Amazon fetchAplusContent empty listing attributes', [
                        'sku' => $sku,
                        'amazon_sku' => $amazonSku,
                    ]);

                    return $this->fetchAplusFallbackFromDb($sku, 'No A+ content found for this SKU');
                }

                $this->saveAplusToProductMaster($sku, $aplusHtml, $images);

                Log::info('Amazon fetchAplusContent success', [
                    'sku' => $sku,
                    'amazon_sku' => $amazonSku,
                    'images_count' => count($images),
                    'html_len' => mb_strlen($aplusHtml),
                ]);

                return [
                    'success' => true,
                    'description' => $description,
                    'images' => $images,
                    'aplus_content' => $aplusHtml,
                    'data' => [
                        'sku' => $sku,
                        'amazon_sku' => $amazonSku,
                        'description_plain' => $description,
                        'description_html' => $aplusHtml,
                        'images' => $images,
                    ],
                ];
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                Log::warning('Amazon fetchAplusContent attempt failed', [
                    'sku' => $sku,
                    'attempt' => $attempt,
                    'error' => $lastError,
                ]);
                if ($attempt < 2) {
                    sleep(1);
                }
            }
        }

        Log::error('Amazon fetchAplusContent failed', ['sku' => $sku, 'error' => $lastError]);

        return $this->fetchAplusFallbackFromDb($sku, (string) ($lastError ?: 'No A+ content found for this SKU'));
    }

    /**
     * @return array{success: bool, message: string, description: string, images: array<int, string>, aplus_content: string, data: array<string, mixed>}
     */
    private function fetchAplusFallbackFromDb(string $sku, string $message): array
    {
        $pm = null;
        if (Schema::hasTable('product_master') && Schema::hasColumn('product_master', 'sku')) {
            $pm = DB::table('product_master')
                ->where('sku', $sku)
                ->orWhere('sku', strtoupper($sku))
                ->orWhere('sku', strtolower($sku))
                ->first();
        }

        $fallbackDescription = trim((string) ($pm->description_1500 ?? $pm->product_description ?? ''));
        $fallbackHtml = trim((string) ($pm->amazon_aplus_content ?? ''));
        $fallbackImages = [];

        if (isset($pm->amazon_aplus_images) && is_string($pm->amazon_aplus_images) && trim($pm->amazon_aplus_images) !== '') {
            $decoded = json_decode($pm->amazon_aplus_images, true);
            if (is_array($decoded)) {
                $fallbackImages = array_values(array_filter($decoded, fn ($v) => is_string($v) && trim($v) !== ''));
            }
        }
        if ($fallbackImages === []) {
            $fallbackImages = array_slice($this->extractProductMasterImageUrls($pm), 0, 12);
        }

        return [
            'success' => false,
            'message' => $message,
            'description' => $fallbackDescription,
            'images' => $fallbackImages,
            'aplus_content' => $fallbackHtml,
            'data' => [
                'sku' => $sku,
                'description_plain' => $fallbackDescription,
                'description_html' => $fallbackHtml,
                'images' => $fallbackImages,
            ],
        ];
    }

    private function saveAplusToProductMaster(string $sku, string $html, array $images): void
    {
        if (! Schema::hasTable('product_master') || ! Schema::hasColumn('product_master', 'sku')) {
            return;
        }

        $update = [];
        if (Schema::hasColumn('product_master', 'amazon_aplus_content')) {
            $update['amazon_aplus_content'] = $html;
        }
        if (Schema::hasColumn('product_master', 'amazon_aplus_images')) {
            $encoded = json_encode(array_values($images), JSON_UNESCAPED_SLASHES);
            if ($encoded !== false) {
                $update['amazon_aplus_images'] = $encoded;
            }
        }
        if ($update === []) {
            return;
        }

        DB::table('product_master')
            ->where('sku', $sku)
            ->orWhere('sku', strtoupper($sku))
            ->orWhere('sku', strtolower($sku))
            ->update($update);
    }

    /**
     * @param  object|null  $pm
     * @return array<int, string>
     */
    private function extractProductMasterImageUrls(?object $pm): array
    {
        if (! $pm) {
            return [];
        }
        $fields = ['image_path', 'main_image', 'image1', 'image2', 'image3', 'image4', 'image5', 'image6', 'image7', 'image8', 'image9', 'image10', 'image11', 'image12'];
        $urls = [];
        $seen = [];
        foreach ($fields as $f) {
            $raw = trim((string) ($pm->{$f} ?? ''));
            if ($raw === '') {
                continue;
            }
            if (str_starts_with($raw, '//')) {
                $raw = 'https:'.$raw;
            } elseif (! preg_match('#^https?://#i', $raw)) {
                $base = rtrim((string) config('app.url', ''), '/');
                if ($base !== '') {
                    $raw = $base.'/'.ltrim($raw, '/');
                }
            }
            if ($raw !== '' && ! isset($seen[$raw])) {
                $seen[$raw] = true;
                $urls[] = $raw;
            }
        }

        return $urls;
    }

    private function extractDescriptionHtmlFromAttributes(array $attributes): string
    {
        if ($attributes === []) {
            return '';
        }

        $normalized = [];
        foreach ($attributes as $k => $v) {
            $normalized[strtolower((string) $k)] = $v;
        }

        $keys = ['product_description', 'description', 'long_description', 'item_description'];
        foreach ($keys as $key) {
            $val = $normalized[$key] ?? null;
            if ($val === null) {
                continue;
            }
            if (is_string($val) && trim($val) !== '') {
                return trim($val);
            }
            if (is_array($val)) {
                foreach ($val as $entry) {
                    $candidate = is_array($entry) ? ($entry['value'] ?? '') : $entry;
                    if (is_string($candidate) && trim($candidate) !== '') {
                        return trim($candidate);
                    }
                }
            }
        }

        return '';
    }

    /**
     * @param  list<string>  $images
     */
    private function saveImageUrlsToAmazonMetrics(string $sku, array $images): bool
    {
        try {
            if (! Schema::hasTable('amazon_metrics') || ! Schema::hasColumn('amazon_metrics', 'sku')) {
                return false;
            }
            $payload = json_encode(array_values($images), JSON_UNESCAPED_SLASHES);
            if ($payload === false) {
                return false;
            }

            $update = [];
            if (Schema::hasColumn('amazon_metrics', 'image_urls')) {
                $update['image_urls'] = $payload;
            }
            if (Schema::hasColumn('amazon_metrics', 'image_master_json')) {
                $update['image_master_json'] = $payload;
            }
            if ($update === []) {
                return false;
            }
            if (Schema::hasColumn('amazon_metrics', 'updated_at')) {
                $update['updated_at'] = now();
            }

            DB::table('amazon_metrics')->updateOrInsert(['sku' => $sku], $update);
            if (Schema::hasColumn('amazon_metrics', 'created_at')) {
                DB::table('amazon_metrics')->where('sku', $sku)->whereNull('created_at')->update(['created_at' => now()]);
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Amazon image_urls save failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * PATCH listing bullet_point attributes (SP-API Listings Items). Full text per line; no truncation.
     *
     * @return array{success: bool, message: string}
     */
    public function updateBulletPoints(string $identifier, string $bulletPoints): array
    {
        $sku = $this->resolveAmazonSellerSkuForBullets($identifier);
        $bulletPoints = trim($bulletPoints);
        if ($sku === '' || $bulletPoints === '') {
            return ['success' => false, 'message' => 'SKU (or ASIN from amazon_metrics) and bullet points are required.'];
        }

        $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $bulletPoints))));
        if ($lines === []) {
            return ['success' => false, 'message' => 'No bullet lines found.'];
        }

        $value = [];
        foreach ($lines as $line) {
            $value[] = [
                'value' => $line,
                'language_tag' => 'en_US',
            ];
        }

        $sellerId = config('services.amazon_sp.seller_id');
        if (empty($sellerId)) {
            return ['success' => false, 'message' => 'Amazon Seller ID is not configured.'];
        }

        $amazonSku = null;
        $productType = null;
        $lastError = null;

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $accessToken = $this->getAccessToken($attempt > 1);
                if (empty($accessToken)) {
                    return ['success' => false, 'message' => 'Failed to get Amazon access token.'];
                }

                if ($amazonSku === null) {
                    $listingTarget = $this->resolveAmazonListingTarget($sku, $accessToken);
                    $amazonSku = $listingTarget['amazon_sku'];
                    $productType = $listingTarget['product_type'];
                    if (empty($amazonSku)) {
                        return ['success' => false, 'message' => 'SKU not found in Amazon.'];
                    }
                }

                if ($productType === null) {
                    $productType = $this->getAmazonProductType($sku, $amazonSku, $accessToken);
                    if (empty($productType)) {
                        return ['success' => false, 'message' => 'Product type not found for SKU.'];
                    }
                }

                $encodedSku = rawurlencode($amazonSku);
                $endpoint = "https://sellingpartnerapi-na.amazon.com/listings/2021-08-01/items/{$sellerId}/{$encodedSku}?marketplaceIds=ATVPDKIKX0DER";

                $body = [
                    'productType' => $productType,
                    'patches' => [
                        [
                            'op' => 'replace',
                            'path' => '/attributes/bullet_point',
                            'value' => $value,
                        ],
                    ],
                ];

                $response = Http::withHeaders([
                    'x-amz-access-token' => $accessToken,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])->timeout(45)->patch($endpoint, $body);

                $responseData = $response->json();

                if ($response->failed()) {
                    $lastError = $responseData['errors'][0]['message'] ?? $response->body();
                    if (in_array($response->status(), [401, 403, 500, 502, 503], true) && $attempt < 2) {
                        sleep(1);
                        continue;
                    }

                    return ['success' => false, 'message' => is_string($lastError) ? $lastError : json_encode($responseData)];
                }

                if (isset($responseData['errors']) && ! empty($responseData['errors'])) {
                    return ['success' => false, 'message' => json_encode($responseData['errors'])];
                }

                Log::info('Amazon bullet points updated', ['sku' => $sku, 'amazon_sku' => $amazonSku]);

                return ['success' => true, 'message' => 'Amazon bullet points updated.'];
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                if ($attempt >= 2) {
                    return ['success' => false, 'message' => $lastError];
                }
            }
        }

        return ['success' => false, 'message' => (string) $lastError];
    }

    /**
     * Live browse-node category of a listing: leaf node ID and its full path.
     * The path comes from the Catalog API classifications for the listing's ASIN; the ID falls back to the
     * seller's recommended_browse_nodes attribute when the catalog has no classification.
     *
     * @return array{success: bool, message: string, id?: string, path?: string, asin?: string}
     */
    public function fetchListingCategory(string $identifier): array
    {
        $sku = $this->resolveAmazonSellerSkuForBullets($identifier);
        $sellerId = config('services.amazon_sp.seller_id');
        if ($sku === '') {
            return ['success' => false, 'message' => 'SKU is required.'];
        }
        if (empty($sellerId)) {
            return ['success' => false, 'message' => 'Amazon Seller ID is not configured.'];
        }

        try {
            $accessToken = $this->getAccessToken();
            if (empty($accessToken)) {
                return ['success' => false, 'message' => 'Failed to get Amazon access token.'];
            }

            $target = $this->resolveAmazonListingTarget($sku, $accessToken);
            $amazonSku = $target['amazon_sku'] ?? null;
            if (empty($amazonSku)) {
                return ['success' => false, 'message' => 'SKU not found in Amazon.'];
            }

            $marketplaceId = config('services.amazon_sp.marketplace_id') ?: 'ATVPDKIKX0DER';
            $url = "https://sellingpartnerapi-na.amazon.com/listings/2021-08-01/items/{$sellerId}/".rawurlencode($amazonSku)
                .'?marketplaceIds='.rawurlencode((string) $marketplaceId).'&includedData=summaries,attributes';
            $response = Http::withHeaders([
                'x-amz-access-token' => $accessToken,
                'Accept' => 'application/json',
            ])->timeout(45)->get($url);

            if ($response->failed()) {
                $msg = $response->json('errors.0.message') ?: $response->body();

                return ['success' => false, 'message' => 'Amazon listing lookup failed: '.(is_string($msg) ? $msg : json_encode($msg))];
            }

            $listing = $response->json() ?? [];
            $asin = trim((string) ($listing['summaries'][0]['asin'] ?? ''));
            $nodeFromAttributes = trim((string) ($listing['attributes']['recommended_browse_nodes'][0]['value'] ?? ''));

            $classification = ['id' => '', 'path' => ''];
            if ($asin !== '') {
                $ctx = [];
                $catalog = $this->getCatalogItemByAsin($asin, $ctx, 'classifications');
                if (is_array($catalog)) {
                    $classification = self::classificationFromCatalog($catalog, (string) $marketplaceId);
                }
            }

            $id = $classification['id'] !== '' ? $classification['id'] : $nodeFromAttributes;
            $path = $classification['path'];
            if ($id === '') {
                return ['success' => false, 'message' => 'Amazon returned no browse-node category for this listing.', 'asin' => $asin];
            }
            if ($path === '') {
                $path = 'Browse node '.$id;
            }

            return ['success' => true, 'message' => 'OK', 'id' => $id, 'path' => $path, 'asin' => $asin];
        } catch (\Throwable $e) {
            Log::warning('Amazon fetchListingCategory failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Catalog Items classifications → leaf node ID and "Root > ... > Leaf" path.
     *
     * @param  array<string, mixed>  $catalog
     * @return array{id: string, path: string}
     */
    public static function classificationFromCatalog(array $catalog, string $marketplaceId = ''): array
    {
        $blocks = $catalog['classifications'] ?? [];
        if (! is_array($blocks) || $blocks === []) {
            return ['id' => '', 'path' => ''];
        }

        $block = null;
        foreach ($blocks as $candidate) {
            if (is_array($candidate) && ($candidate['marketplaceId'] ?? '') === $marketplaceId) {
                $block = $candidate;
                break;
            }
        }
        $block = $block ?? (is_array($blocks[0] ?? null) ? $blocks[0] : []);

        $leaf = $block['classifications'][0] ?? null;
        if (! is_array($leaf)) {
            return ['id' => '', 'path' => ''];
        }

        $names = [];
        $node = $leaf;
        for ($depth = 0; is_array($node) && $depth < 20; $depth++) {
            $name = trim((string) ($node['displayName'] ?? ''));
            if ($name !== '') {
                array_unshift($names, $name);
            }
            $node = $node['parent'] ?? null;
        }

        return [
            'id' => trim((string) ($leaf['classificationId'] ?? '')),
            'path' => implode(' > ', $names),
        ];
    }

    /**
     * Point a listing at another browse node (recommended_browse_nodes).
     * With $preview Amazon only validates the change (mode=VALIDATION_PREVIEW) and applies nothing.
     *
     * @return array{success: bool, message: string}
     */
    public function updateBrowseNode(string $identifier, string $nodeId, bool $preview = false): array
    {
        $sku = $this->resolveAmazonSellerSkuForBullets($identifier);
        $nodeId = trim($nodeId);
        $sellerId = config('services.amazon_sp.seller_id');
        if ($sku === '' || ! preg_match('/^\d+$/', $nodeId)) {
            return ['success' => false, 'message' => 'SKU and a numeric Amazon browse node ID are required.'];
        }
        if (empty($sellerId)) {
            return ['success' => false, 'message' => 'Amazon Seller ID is not configured.'];
        }

        try {
            $accessToken = $this->getAccessToken();
            if (empty($accessToken)) {
                return ['success' => false, 'message' => 'Failed to get Amazon access token.'];
            }

            $target = $this->resolveAmazonListingTarget($sku, $accessToken);
            $amazonSku = $target['amazon_sku'] ?? null;
            $productType = $target['product_type'] ?? null;
            if (empty($amazonSku)) {
                return ['success' => false, 'message' => 'SKU not found in Amazon.'];
            }
            if (empty($productType)) {
                $productType = $this->getAmazonProductType($sku, $amazonSku, $accessToken);
            }
            if (empty($productType)) {
                return ['success' => false, 'message' => 'Product type not found for SKU.'];
            }

            $marketplaceId = (string) (config('services.amazon_sp.marketplace_id') ?: 'ATVPDKIKX0DER');
            $endpoint = "https://sellingpartnerapi-na.amazon.com/listings/2021-08-01/items/{$sellerId}/".rawurlencode($amazonSku)
                .'?marketplaceIds='.rawurlencode($marketplaceId).($preview ? '&mode=VALIDATION_PREVIEW' : '');

            $response = Http::withHeaders([
                'x-amz-access-token' => $accessToken,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->timeout(45)->patch($endpoint, [
                'productType' => $productType,
                'patches' => [[
                    'op' => 'replace',
                    'path' => '/attributes/recommended_browse_nodes',
                    'value' => [['value' => $nodeId, 'marketplace_id' => $marketplaceId]],
                ]],
            ]);

            $data = $response->json() ?? [];
            if ($response->failed()) {
                $msg = $data['errors'][0]['message'] ?? $response->body();

                return ['success' => false, 'message' => is_string($msg) ? $msg : json_encode($msg)];
            }

            $status = strtoupper((string) ($data['status'] ?? ''));
            $issues = is_array($data['issues'] ?? null) ? $data['issues'] : [];
            $errors = array_values(array_filter($issues, static fn ($i) => strtoupper((string) ($i['severity'] ?? '')) === 'ERROR'));
            if ($status !== 'ACCEPTED' || $errors !== []) {
                $texts = array_map(static fn ($i) => (string) ($i['message'] ?? ''), $errors ?: $issues);

                return ['success' => false, 'message' => trim('Amazon did not accept the browse node. '.implode(' ', array_filter($texts)))];
            }

            Log::info('Amazon browse node '.($preview ? 'validated' : 'updated'), ['sku' => $sku, 'amazon_sku' => $amazonSku, 'node' => $nodeId]);

            return ['success' => true, 'message' => $preview ? 'Amazon accepts this browse node.' : 'Amazon browse node updated.'];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Rich listing update: HTML description (Listings Items API) plus gallery images when URLs are provided.
     * True Brand A+ Content Documents use the separate A+ Content API (see updateAplusContent); many sellers
     * still surface copy and images via product_description + main/other image locators.
     *
     * @param  list<string>  $imageUrls
     * @return array{success: bool, message: string, image_warning?: string}
     */
    public function updateAplusContent(string $identifier, string $description, array $imageUrls = []): array
    {
        $descResult = $this->updateDescription($identifier, $description, $imageUrls);
        if (! ($descResult['success'] ?? false)) {
            return $descResult;
        }

        $urls = array_values(array_filter(array_map('trim', $imageUrls), fn ($s) => $s !== ''));
        $urls = array_slice($urls, 0, 9);
        if ($urls === []) {
            return $descResult;
        }

        $imgResult = $this->updateListingImages($identifier, $urls);
        if (! ($imgResult['success'] ?? false)) {
            return [
                'success' => true,
                'message' => ($descResult['message'] ?? 'Amazon product description updated.').' Listing images: '.($imgResult['message'] ?? 'failed'),
                'image_warning' => (string) ($imgResult['message'] ?? ''),
            ];
        }

        return [
            'success' => true,
            'message' => 'Amazon product description and listing images updated (listing attributes; use Brand A+ Content API for published A+ modules).',
        ];
    }

    /**
     * PATCH listing `product_description` (SP-API Listings Items API). Retries token / transient errors like other listing patches.
     *
     * @param  list<string>  $imageUrls
     * @return array{success: bool, message: string}
     */
    public function updateDescription(string $identifier, string $description, array $imageUrls = []): array
    {
        if (trim($identifier) === '' || trim($description) === '') {
            return ['success' => false, 'message' => 'SKU (or ASIN from amazon_metrics) and description are required.'];
        }

        $sku = $this->resolveAmazonSellerSkuForBullets($identifier);
        $description = trim($description);
        if ($sku === '' || $description === '') {
            return ['success' => false, 'message' => 'SKU (or ASIN from amazon_metrics) and description are required.'];
        }

        $descriptionWithImages = DescriptionWithImagesFormatter::buildHtmlWithImages(
            $description,
            $identifier,
            $sku,
            'Product Image',
            9,
            $imageUrls
        )['html'];

        $value = [[
            'value' => $descriptionWithImages,
            'language_tag' => 'en_US',
        ]];

        $sellerId = config('services.amazon_sp.seller_id');
        if (empty($sellerId)) {
            return ['success' => false, 'message' => 'Amazon Seller ID is not configured.'];
        }

        $amazonSku = null;
        $productType = null;
        $lastError = null;

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $accessToken = $this->getAccessToken($attempt > 1);
                if (empty($accessToken)) {
                    return ['success' => false, 'message' => 'Failed to get Amazon access token.'];
                }

                if ($amazonSku === null) {
                    $listingTarget = $this->resolveAmazonListingTarget($sku, $accessToken);
                    $amazonSku = $listingTarget['amazon_sku'];
                    $productType = $listingTarget['product_type'];
                    if (empty($amazonSku)) {
                        return ['success' => false, 'message' => 'SKU not found in Amazon.'];
                    }
                }

                if ($productType === null) {
                    $productType = $this->getAmazonProductType($sku, $amazonSku, $accessToken);
                    if (empty($productType)) {
                        return ['success' => false, 'message' => 'Product type not found for SKU.'];
                    }
                }

                $encodedSku = rawurlencode($amazonSku);
                $endpoint = "https://sellingpartnerapi-na.amazon.com/listings/2021-08-01/items/{$sellerId}/{$encodedSku}?marketplaceIds=ATVPDKIKX0DER";

                $body = [
                    'productType' => $productType,
                    'patches' => [
                        [
                            'op' => 'replace',
                            'path' => '/attributes/product_description',
                            'value' => $value,
                        ],
                    ],
                ];

                $response = Http::withHeaders([
                    'x-amz-access-token' => $accessToken,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])->timeout(45)->patch($endpoint, $body);

                $responseData = $response->json();

                if ($response->failed()) {
                    $lastError = $responseData['errors'][0]['message'] ?? $response->body();
                    if (in_array($response->status(), [401, 403, 500, 502, 503], true) && $attempt < 2) {
                        sleep(1);
                        continue;
                    }

                    return ['success' => false, 'message' => is_string($lastError) ? $lastError : json_encode($responseData)];
                }

                if (isset($responseData['errors']) && ! empty($responseData['errors'])) {
                    return ['success' => false, 'message' => json_encode($responseData['errors'])];
                }

                Log::info('Amazon product description updated', ['sku' => $sku, 'amazon_sku' => $amazonSku]);

                return ['success' => true, 'message' => 'Amazon product description updated.'];
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                if ($attempt >= 2) {
                    return ['success' => false, 'message' => $lastError];
                }
            }
        }

        return ['success' => false, 'message' => (string) $lastError];
    }

    /**
     * @param  list<string>  $imageUrls
     * @return array{success: bool, message: string}
     */
    public function updateProductDescription(string $identifier, string $description, array $imageUrls = []): array
    {
        return $this->updateDescription($identifier, $description, $imageUrls);
    }

    /**
     * Description Master 2.0: fetch Brand A+ Content via A+ Content API (searchContentPublishRecords + getContentDocument),
     * map modules to DM2 fields, then optionally enrich from Listings Item / legacy fetchAplusContent for gaps.
     *
     * @return array{
     *   success: bool,
     *   message?: string,
     *   partial?: bool,
     *   source?: string,
     *   data?: array<string, mixed>
     * }
     */
    public function fetchAplusContentForSku(string $identifier): array
    {
        $sku = $this->resolveAmazonSellerSkuForBullets(trim($identifier));
        if ($sku === '') {
            return ['success' => false, 'message' => 'SKU is required.'];
        }

        $marketplaceId = (string) config('services.amazon_sp.marketplace_id', 'ATVPDKIKX0DER');
        $dm2 = AplusContentDocumentParser::parseToDm2([]);
        $source = [];

        $accessToken = $this->getAccessToken();
        if (empty($accessToken)) {
            return ['success' => false, 'message' => 'Failed to get Amazon access token.'];
        }

        $asin = $this->resolveAsinForSku($sku);
        if ($asin !== null) {
            $refKey = $this->searchContentPublishRecords($asin, $marketplaceId, $accessToken);
            if ($refKey !== null && $refKey !== '') {
                $docJson = $this->getContentDocument($refKey, $marketplaceId, $accessToken);
                if (is_array($docJson) && $docJson !== []) {
                    $dm2 = AplusContentDocumentParser::parseToDm2($docJson);
                    $source[] = 'aplus_content_api';
                }
            }
        }

        $partialBeforeMerge = $this->dm2PayloadMostlyEmpty($dm2);
        $legacy = $this->fetchAplusContent($sku);
        $dm2 = $this->mergeDm2WithLegacyFetch($dm2, $legacy);

        if ($this->dm2PayloadMostlyEmpty($dm2)) {
            return [
                'success' => false,
                'message' => 'No A+ content could be loaded for this SKU. Ensure ASIN is in amazon_metrics and Brand Registry A+ is published.',
                'partial' => true,
                'source' => $source,
                'data' => $this->normalizeDm2Payload($dm2),
            ];
        }

        return [
            'success' => true,
            'message' => 'Amazon content loaded.',
            'partial' => $partialBeforeMerge,
            'source' => array_values(array_unique(array_merge($source, ['listings_attributes_fallback']))),
            'data' => $this->normalizeDm2Payload($dm2),
        ];
    }

    /**
     * @param  array<string, mixed>  $dm2
     */
    private function dm2PayloadMostlyEmpty(array $dm2): bool
    {
        $hasText = trim((string) ($dm2['description_v2_bullets'] ?? '')) !== ''
            || trim((string) ($dm2['description_v2_description'] ?? '')) !== ''
            || trim((string) ($dm2['description_v2_package'] ?? '')) !== ''
            || trim((string) ($dm2['description_v2_brand'] ?? '')) !== '';
        $imgs = $dm2['description_v2_images'] ?? [];
        $hasImg = is_array($imgs) && array_filter($imgs, fn ($u) => is_string($u) && trim($u) !== '') !== [];
        $feats = $dm2['description_v2_features'] ?? [];
        $hasFeat = false;
        if (is_array($feats)) {
            foreach ($feats as $f) {
                if (is_array($f) && (trim((string) ($f['title'] ?? '')) !== '' || trim((string) ($f['body'] ?? '')) !== '')) {
                    $hasFeat = true;
                    break;
                }
            }
        }
        $specs = $dm2['description_v2_specifications'] ?? [];

        return ! $hasText && ! $hasImg && ! $hasFeat && (! is_array($specs) || $specs === []);
    }

    /**
     * @param  array<string, mixed>  $dm2
     * @param  array<string, mixed>  $legacy  Output shape from fetchAplusContent
     * @return array<string, mixed>
     */
    private function mergeDm2WithLegacyFetch(array $dm2, array $legacy): array
    {
        $data = (array) ($legacy['data'] ?? []);
        $plain = trim((string) ($data['description_plain'] ?? ''));
        $html = trim((string) ($data['description_html'] ?? ''));
        $images = isset($data['images']) && is_array($data['images']) ? array_values(array_filter($data['images'], fn ($u) => is_string($u) && trim($u) !== '')) : [];

        if (trim((string) ($dm2['description_v2_description'] ?? '')) === '' && $plain !== '') {
            $dm2['description_v2_description'] = $plain;
        } elseif (trim((string) ($dm2['description_v2_description'] ?? '')) === '' && $html !== '') {
            $dm2['description_v2_description'] = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        if ((! isset($dm2['description_v2_images']) || ! is_array($dm2['description_v2_images']) || $dm2['description_v2_images'] === []) && $images !== []) {
            $dm2['description_v2_images'] = array_slice($images, 0, 12);
        }

        if (trim((string) ($dm2['description_v2_bullets'] ?? '')) === '' && $html !== '') {
            $dm2['description_v2_bullets'] = $this->extractBulletLinesFromHtml($html);
        }

        return $dm2;
    }

    private function extractBulletLinesFromHtml(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        $lis = $dom->getElementsByTagName('li');
        $lines = [];
        foreach ($lis as $li) {
            $t = trim(preg_replace('/\s+/u', ' ', $li->textContent ?? '') ?? '');
            if ($t !== '' && count($lines) < 5) {
                $lines[] = $t;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $dm2
     * @return array<string, mixed>
     */
    private function normalizeDm2Payload(array $dm2): array
    {
        $images = $dm2['description_v2_images'] ?? [];
        if (! is_array($images)) {
            $images = [];
        }
        $images = array_values(array_pad(array_slice(array_values(array_filter(array_map('trim', $images), fn ($u) => $u !== '')), 0, 12), 12, ''));

        $features = $dm2['description_v2_features'] ?? [];
        if (! is_array($features)) {
            $features = [];
        }
        while (count($features) < 4) {
            $features[] = ['title' => '', 'body' => ''];
        }
        $features = array_slice($features, 0, 4);

        $specs = $dm2['description_v2_specifications'] ?? [];
        if (! is_array($specs)) {
            $specs = [];
        }

        return [
            'description_v2_bullets' => (string) ($dm2['description_v2_bullets'] ?? ''),
            'description_v2_description' => (string) ($dm2['description_v2_description'] ?? ''),
            'description_v2_images' => $images,
            'description_v2_features' => $features,
            'description_v2_specifications' => $specs,
            'description_v2_package' => (string) ($dm2['description_v2_package'] ?? ''),
            'description_v2_brand' => (string) ($dm2['description_v2_brand'] ?? ''),
            'modules_seen' => isset($dm2['modules_seen']) && is_array($dm2['modules_seen']) ? $dm2['modules_seen'] : [],
        ];
    }

    private function resolveAsinForSku(string $sku): ?string
    {
        if ($sku === '' || ! Schema::hasTable('amazon_metrics')) {
            return null;
        }

        $row = DB::table('amazon_metrics')
            ->where(function ($q) use ($sku) {
                $q->where('sku', $sku)->orWhere('sku', strtoupper($sku))->orWhere('sku', strtolower($sku));
            })
            ->first();

        if (! $row) {
            return null;
        }

        $cols = Schema::hasColumn('amazon_metrics', 'asin') ? ['asin'] : [];
        if (Schema::hasColumn('amazon_metrics', 'asin1')) {
            $cols[] = 'asin1';
        }
        foreach ($cols as $c) {
            $a = trim((string) ($row->{$c} ?? ''));
            if ($a !== '' && preg_match('/^B[0-9A-Z]{9}$/i', $a)) {
                return strtoupper($a);
            }
        }

        return null;
    }

    private function searchContentPublishRecords(string $asin, string $marketplaceId, string $accessToken): ?string
    {
        $url = $this->endpoint.'/aplus/2020-11-01/contentPublishRecords'
            .'?marketplaceId='.rawurlencode($marketplaceId)
            .'&asin='.rawurlencode($asin);

        $response = Http::withoutVerifying()->withHeaders([
            'x-amz-access-token' => $accessToken,
            'Accept' => 'application/json',
        ])->timeout(60)->connectTimeout(25)->get($url);

        if ($response->status() === 429) {
            sleep(2);
            $response = Http::withoutVerifying()->withHeaders([
                'x-amz-access-token' => $accessToken,
                'Accept' => 'application/json',
            ])->timeout(60)->connectTimeout(25)->get($url);
        }

        if (! $response->successful()) {
            Log::info('Amazon searchContentPublishRecords non-success', [
                'asin' => $asin,
                'status' => $response->status(),
                'body_preview' => mb_substr($response->body(), 0, 400),
            ]);

            return null;
        }

        $json = $response->json();
        if (! is_array($json)) {
            return null;
        }

        $records = $json['publishRecordList'] ?? $json['publishRecords'] ?? $json['records'] ?? [];
        if (! is_array($records) || $records === []) {
            return null;
        }

        foreach ($records as $rec) {
            if (! is_array($rec)) {
                continue;
            }
            $key = $rec['contentReferenceKey'] ?? null;
            if (is_string($key) && trim($key) !== '') {
                return trim($key);
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getContentDocument(string $contentReferenceKey, string $marketplaceId, string $accessToken): ?array
    {
        $path = rawurlencode($contentReferenceKey);
        $url = $this->endpoint.'/aplus/2020-11-01/contentDocuments/'.$path
            .'?marketplaceId='.rawurlencode($marketplaceId)
            .'&includedDataSet=CONTENTS';

        $response = Http::withoutVerifying()->withHeaders([
            'x-amz-access-token' => $accessToken,
            'Accept' => 'application/json',
        ])->timeout(60)->connectTimeout(25)->get($url);

        if ($response->status() === 429) {
            sleep(4);
            $response = Http::withoutVerifying()->withHeaders([
                'x-amz-access-token' => $accessToken,
                'Accept' => 'application/json',
            ])->timeout(60)->connectTimeout(25)->get($url);
        }

        if (! $response->successful()) {
            Log::warning('Amazon getContentDocument failed', [
                'status' => $response->status(),
                'body_preview' => mb_substr($response->body(), 0, 500),
            ]);

            return null;
        }

        $json = $response->json();

        return is_array($json) ? $json : null;
    }

    /**
     * Update Amazon listing's minimum seller allowed price (price floor).
     * Uses Listings Items PATCH merge on purchasable_offer per Amazon SP-API docs.
     *
     * @param string $sku The seller SKU
     * @param float $minPrice Minimum price to set
     * @return array Response data
     */
    public function updateCompetitivePriceConstraints($sku, $minPrice)
    {
        // Validate SKU
        $sku = $this->normalizeListingsSellerSku(trim((string) $sku));
        if (empty($sku)) {
            Log::error("Amazon Min Price Update: Empty SKU provided");
            return [
                'errors' => [[
                    'code' => 'InvalidInput',
                    'message' => 'SKU is required and cannot be empty.'
                ]]
            ];
        }

        // Validate price
        $minPrice = is_numeric($minPrice) ? round((float) $minPrice, 2) : null;
        if ($minPrice === null || $minPrice < 0) {
            Log::error("Amazon Min Price Update: Invalid min price", ['sku' => $sku, 'min_price' => $minPrice]);
            return [
                'errors' => [[
                    'code' => 'InvalidInput',
                    'message' => 'Minimum price must be a valid number.'
                ]]
            ];
        }

        $sellerId = config('services.amazon_sp.seller_id');
        if (empty($sellerId)) {
            Log::error("Amazon Min Price Update: Seller ID not configured");
            return [
                'errors' => [[
                    'code' => 'ConfigurationError',
                    'message' => 'Amazon Seller ID is not configured.'
                ]]
            ];
        }

        // Align with updateAmazonPriceUS — US marketplace listings
        $marketplaceId = 'ATVPDKIKX0DER';

        try {
            $accessToken = $this->getAccessToken();
            if (!$accessToken) {
                return [
                    'errors' => [[
                        'code' => 'AuthenticationError',
                        'message' => 'Failed to obtain Amazon access token.'
                    ]]
                ];
            }

            // Resolve Seller Central MSKU (same as regular price push)
            $amazonSku = $this->findAmazonSkuFormat($sku, $accessToken, $marketplaceId);
            if (empty($amazonSku)) {
                Log::error("Amazon Min Price Update: SKU not found in Amazon", ['sku' => $sku]);
                return [
                    'errors' => [[
                        'code' => 'InvalidInput',
                        'message' => 'Listings API could not find this offer (US) for minimum price update.',
                    ]]
                ];
            }

            // Amazon docs: merge + selectors (marketplace_id, currency, audience)
            // https://developer-docs.amazon.com/sp-api/docs/manage-purchasable-offer
            $url = $this->endpoint . '/listings/2021-08-01/items/'
                . rawurlencode($sellerId) . '/' . rawurlencode($amazonSku)
                . '?marketplaceIds=' . rawurlencode($marketplaceId);

            $payload = [
                'productType' => 'PRODUCT',
                'patches' => [
                    [
                        'op' => 'merge',
                        'path' => '/attributes/purchasable_offer',
                        'value' => [
                            [
                                'marketplace_id' => $marketplaceId,
                                'currency' => 'USD',
                                'audience' => 'ALL',
                                'minimum_seller_allowed_price' => [
                                    [
                                        'schedule' => [
                                            [
                                                'value_with_tax' => $minPrice,
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            Log::info('Amazon Min Price Update Request', [
                'original_sku' => $sku,
                'amazon_sku' => $amazonSku,
                'min_price' => $minPrice,
                'url' => $url,
                'payload' => $payload,
            ]);

            $response = Http::withToken($accessToken)
                ->withHeaders([
                    'x-amz-access-token' => $accessToken,
                    'content-type' => 'application/json',
                    'accept' => 'application/json',
                ])
                ->timeout(60)
                ->connectTimeout(25)
                ->patch($url, $payload);

            $responseData = $response->json();
            if (!is_array($responseData)) {
                $responseData = [];
            }

            if ($response->failed()) {
                Log::error('Amazon Min Price Update Failed', [
                    'original_sku' => $sku,
                    'amazon_sku' => $amazonSku,
                    'status' => $response->status(),
                    'response' => $responseData,
                ]);

                return [
                    'errors' => $responseData['errors'] ?? [[
                        'code' => 'APIError',
                        'message' => 'Failed to update minimum price: ' . ($response->body() ?: 'Unknown error'),
                    ]],
                ];
            }

            if (isset($responseData['errors']) && !empty($responseData['errors'])) {
                Log::error('Amazon Min Price Update: API returned errors', [
                    'original_sku' => $sku,
                    'amazon_sku' => $amazonSku,
                    'errors' => $responseData['errors'],
                ]);
                return $responseData;
            }

            $patchFailure = $this->listingsPatchFailureFromResponseBody($responseData);
            if ($patchFailure !== null) {
                Log::error('Amazon Min Price Update: listing patch not accepted', [
                    'original_sku' => $sku,
                    'amazon_sku' => $amazonSku,
                    'min_price' => $minPrice,
                    'response' => $responseData,
                ]);
                return $patchFailure;
            }

            Log::info('Amazon Min Price Update Success', [
                'original_sku' => $sku,
                'amazon_sku' => $amazonSku,
                'min_price' => $minPrice,
                'response' => $responseData,
            ]);

            return [
                'success' => true,
                'message' => 'Minimum price updated successfully',
                'sku' => $amazonSku,
                'min_price' => $minPrice,
            ];
        } catch (\Exception $e) {
            Log::error('Amazon Min Price Update Exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'errors' => [[
                    'code' => 'Exception',
                    'message' => $e->getMessage(),
                ]],
            ];
        }
    }

    /**
     * Set or clear the US B2B-offer quantity discount (Multi Buy: Buy 2 / 3 / 4 % off).
     * Merge keeps Your Price / Sale. Live US listings reject this plan on the ALL offer;
     * Amazon applies a B2B quantity discount to both B2B and B2C orders after the update.
     *
     * @param  list<array<string, mixed>>|null  $plan  quantity_discount_plan payload, or null to remove it
     * @param  bool  $preview  When true, Amazon only validates (mode=VALIDATION_PREVIEW) and applies nothing.
     * @return array{success?: bool, skipped?: bool, sku?: string, errors?: list<array{code?: string, message?: string}>}
     */
    public function patchQuantityDiscountPlan(string $sku, ?array $plan, bool $preview = false): array
    {
        $sku = $this->normalizeListingsSellerSku(trim($sku));
        if ($sku === '') {
            return ['errors' => [['code' => 'InvalidInput', 'message' => 'SKU is required.']]];
        }

        $sellerId = config('services.amazon_sp.seller_id');
        if (empty($sellerId)) {
            return ['errors' => [['code' => 'ConfigurationError', 'message' => 'Amazon Seller ID is not configured.']]];
        }

        $marketplaceId = 'ATVPDKIKX0DER';

        try {
            $accessToken = $this->getAccessToken();
            if (! $accessToken) {
                return ['errors' => [['code' => 'AuthenticationError', 'message' => 'Failed to obtain Amazon access token.']]];
            }

            $amazonSku = $this->findAmazonSkuFormat($sku, $accessToken, $marketplaceId);
            if (empty($amazonSku)) {
                if ($this->listingLookupFailure === 'throttled') {
                    return ['errors' => [['code' => 'QuotaExceeded', 'message' => 'Amazon Listings API is rate limited. Retry this SKU.']]];
                }

                return [
                    'skipped' => true,
                    'errors' => [['code' => 'NotFound', 'message' => 'Listings API could not find this US offer.']],
                ];
            }

            $productType = $this->getAmazonProductType($sku, $amazonSku, $accessToken) ?: 'PRODUCT';
            $url = $this->endpoint.'/listings/2021-08-01/items/'
                .rawurlencode($sellerId).'/'.rawurlencode($amazonSku)
                .'?marketplaceIds='.rawurlencode($marketplaceId)
                .($preview ? '&mode=VALIDATION_PREVIEW' : '');

            if ($preview) {
                $payload = $this->quantityDiscountPreviewPayload($sellerId, $amazonSku, $accessToken, $marketplaceId, $productType, $plan);
                if (isset($payload['errors'])) {
                    return $payload;
                }
            } else {
                $payload = [
                    'productType' => $productType,
                    'patches' => [[
                        'op' => 'merge',
                        'path' => '/attributes/purchasable_offer',
                        'value' => [[
                            'marketplace_id' => $marketplaceId,
                            'currency' => 'USD',
                            'audience' => 'B2B',
                            'quantity_discount_plan' => $plan,
                        ]],
                    ]],
                ];
            }

            $response = Http::withToken($accessToken)
                ->withHeaders([
                    'x-amz-access-token' => $accessToken,
                    'content-type' => 'application/json',
                    'accept' => 'application/json',
                ])
                ->timeout(60)
                ->connectTimeout(25)
                ->patch($url, $payload);

            if ($response->status() === 429) {
                sleep(4);
                $response = Http::withToken($accessToken)
                    ->withHeaders([
                        'x-amz-access-token' => $accessToken,
                        'content-type' => 'application/json',
                        'accept' => 'application/json',
                    ])
                    ->timeout(60)
                    ->connectTimeout(25)
                    ->patch($url, $payload);
            }

            $responseData = $response->json();
            if (! is_array($responseData)) {
                $responseData = [];
            }

            if ($response->failed()) {
                return [
                    'errors' => $responseData['errors'] ?? [[
                        'code' => 'APIError',
                        'message' => 'Failed to update quantity discount: '.($response->body() ?: 'Unknown error'),
                    ]],
                ];
            }

            if (isset($responseData['errors']) && ! empty($responseData['errors'])) {
                return $responseData;
            }

            if ($preview) {
                $status = strtoupper((string) ($responseData['status'] ?? ''));
                $issues = is_array($responseData['issues'] ?? null) ? $responseData['issues'] : [];
                $errors = [];
                foreach ($issues as $issue) {
                    if (! is_array($issue)) {
                        continue;
                    }
                    if (strtoupper((string) ($issue['severity'] ?? '')) === 'ERROR') {
                        $errors[] = [
                            'code' => (string) ($issue['code'] ?? 'ListingIssue'),
                            'message' => trim((string) ($issue['message'] ?? 'Amazon rejected the Multi Buy preview.')),
                        ];
                    }
                }
                if ($status !== 'VALID' || $errors !== []) {
                    return ['errors' => $errors !== [] ? $errors : [[
                        'code' => 'ListingsPatchNotAccepted',
                        'message' => 'Amazon did not accept the Multi Buy preview (status: '.($status !== '' ? $status : 'unknown').').',
                    ]]];
                }

                return [
                    'success' => true,
                    'sku' => $amazonSku,
                ];
            }

            $patchFailure = $this->listingsPatchFailureFromResponseBody($responseData);
            if ($patchFailure !== null) {
                return $patchFailure;
            }

            return [
                'success' => true,
                'sku' => $amazonSku,
            ];
        } catch (\Exception $e) {
            Log::error('Amazon Multi Buy patch exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);

            return ['errors' => [['code' => 'Exception', 'message' => $e->getMessage()]]];
        }
    }

    /**
     * VALIDATION_PREVIEW rejects merge, so the dry run sends the current offers back with Multi Buy on B2B.
     *
     * @param  list<array<string, mixed>>|null  $plan
     * @return array<string, mixed>
     */
    private function quantityDiscountPreviewPayload(string $sellerId, string $amazonSku, string $accessToken, string $marketplaceId, string $productType, ?array $plan): array
    {
        $url = $this->endpoint.'/listings/2021-08-01/items/'
            .rawurlencode($sellerId).'/'.rawurlencode($amazonSku)
            .'?marketplaceIds='.rawurlencode($marketplaceId).'&includedData=attributes';
        $response = Http::withHeaders([
            'x-amz-access-token' => $accessToken,
            'accept' => 'application/json',
        ])->timeout(45)->get($url);
        if ($response->status() === 429) {
            sleep(4);
            $response = Http::withHeaders([
                'x-amz-access-token' => $accessToken,
                'accept' => 'application/json',
            ])->timeout(45)->get($url);
        }
        if (! $response->successful()) {
            return ['errors' => [['code' => 'APIError', 'message' => 'Could not read the listing for Multi Buy preview.']]];
        }
        $offers = $response->json()['attributes']['purchasable_offer'] ?? [];
        if (! is_array($offers) || $offers === []) {
            return ['errors' => [['code' => 'InvalidInput', 'message' => 'Listing has no purchasable offer to preview.']]];
        }

        $writeOffers = [];
        $allOffer = null;
        $sawB2b = false;
        foreach ($offers as $offer) {
            if (! is_array($offer)) {
                continue;
            }
            $clean = $this->writablePurchasableOffer($offer, $marketplaceId);
            if (strtoupper((string) ($clean['audience'] ?? 'ALL')) === 'B2B') {
                $sawB2b = true;
                if ($plan !== null) {
                    $clean['quantity_discount_plan'] = $plan;
                } else {
                    unset($clean['quantity_discount_plan']);
                }
            } else {
                $allOffer = $clean;
            }
            $writeOffers[] = $clean;
        }
        if (! $sawB2b) {
            $b2b = [
                'marketplace_id' => $marketplaceId,
                'currency' => 'USD',
                'audience' => 'B2B',
            ];
            if (is_array($allOffer) && isset($allOffer['our_price'])) {
                $b2b['our_price'] = $allOffer['our_price'];
            }
            if ($plan !== null) {
                $b2b['quantity_discount_plan'] = $plan;
            }
            $writeOffers[] = $b2b;
        }

        return [
            'productType' => $productType,
            'patches' => [[
                'op' => 'replace',
                'path' => '/attributes/purchasable_offer',
                'value' => $writeOffers,
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $offer
     * @return array<string, mixed>
     */
    private function writablePurchasableOffer(array $offer, string $marketplaceId): array
    {
        $keep = [
            'marketplace_id',
            'currency',
            'audience',
            'our_price',
            'discounted_price',
            'minimum_seller_allowed_price',
            'maximum_seller_allowed_price',
            'quantity_discount_plan',
        ];
        $clean = [];
        foreach ($keep as $key) {
            if (array_key_exists($key, $offer)) {
                $clean[$key] = $offer[$key];
            }
        }
        $clean['marketplace_id'] = $clean['marketplace_id'] ?? $marketplaceId;
        $clean['currency'] = $clean['currency'] ?? 'USD';
        $clean['audience'] = $clean['audience'] ?? 'ALL';

        return $clean;
    }

    /**
     * Product Pricing API — getListingOffers for a Seller SKU.
     * GET /products/pricing/v0/listings/{SellerSKU}/offers
     *
     * @return array{success: bool, payload?: array, status?: int, error?: string, raw?: mixed}
     */
    public function getListingOffers(string $sku, string $itemCondition = 'New'): array
    {
        $sku = $this->normalizeListingsSellerSku(trim($sku));
        if ($sku === '') {
            return ['success' => false, 'error' => 'SKU is required'];
        }

        try {
            $accessToken = $this->getAccessToken();
            if (! $accessToken) {
                return ['success' => false, 'error' => 'Unable to obtain SP-API access token'];
            }

            $marketplaceId = config('services.amazon_sp.marketplace_id') ?: ($this->marketplaceId ?: 'ATVPDKIKX0DER');
            $encodedSku = rawurlencode($sku);
            $url = $this->endpoint.'/products/pricing/v0/listings/'.$encodedSku.'/offers'
                .'?MarketplaceId='.rawurlencode($marketplaceId)
                .'&ItemCondition='.rawurlencode($itemCondition);

            $response = Http::withoutVerifying()
                ->timeout(45)
                ->connectTimeout(20)
                ->withHeaders([
                    'x-amz-access-token' => $accessToken,
                    'Accept' => 'application/json',
                ])
                ->get($url);

            $body = $response->json();
            $status = $response->status();

            if ($response->failed()) {
                $msg = is_array($body) && ! empty($body['errors'][0]['message'])
                    ? (string) $body['errors'][0]['message']
                    : ('HTTP '.$status);

                Log::warning('Amazon getListingOffers failed', [
                    'sku' => $sku,
                    'status' => $status,
                    'body' => $body,
                ]);

                return [
                    'success' => false,
                    'status' => $status,
                    'error' => $msg,
                    'raw' => $body,
                ];
            }

            $payload = is_array($body) ? ($body['payload'] ?? $body) : null;
            if (! is_array($payload)) {
                return [
                    'success' => false,
                    'status' => $status,
                    'error' => 'Empty listing offers payload',
                    'raw' => $body,
                ];
            }

            return [
                'success' => true,
                'status' => $status,
                'payload' => $payload,
                'raw' => $body,
            ];
        } catch (\Throwable $e) {
            Log::error('Amazon getListingOffers exception', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Product Pricing API — getItemOffers by ASIN.
     * GET /products/pricing/v0/items/{Asin}/offers
     *
     * @return array{success: bool, payload?: array, status?: int, error?: string, raw?: mixed}
     */
    public function getItemOffers(string $asin, string $itemCondition = 'New'): array
    {
        $asin = strtoupper(trim($asin));
        if ($asin === '') {
            return ['success' => false, 'error' => 'ASIN is required'];
        }

        try {
            $accessToken = $this->getAccessToken();
            if (! $accessToken) {
                return ['success' => false, 'error' => 'Unable to obtain SP-API access token'];
            }

            $marketplaceId = config('services.amazon_sp.marketplace_id') ?: ($this->marketplaceId ?: 'ATVPDKIKX0DER');
            $url = $this->endpoint.'/products/pricing/v0/items/'.rawurlencode($asin).'/offers'
                .'?MarketplaceId='.rawurlencode($marketplaceId)
                .'&ItemCondition='.rawurlencode($itemCondition);

            $response = Http::withoutVerifying()
                ->timeout(45)
                ->connectTimeout(20)
                ->withHeaders([
                    'x-amz-access-token' => $accessToken,
                    'Accept' => 'application/json',
                ])
                ->get($url);

            $body = $response->json();
            $status = $response->status();

            if ($response->failed()) {
                $msg = is_array($body) && ! empty($body['errors'][0]['message'])
                    ? (string) $body['errors'][0]['message']
                    : ('HTTP '.$status);

                return [
                    'success' => false,
                    'status' => $status,
                    'error' => $msg,
                    'raw' => $body,
                ];
            }

            $payload = is_array($body) ? ($body['payload'] ?? $body) : null;
            if (! is_array($payload)) {
                return [
                    'success' => false,
                    'status' => $status,
                    'error' => 'Empty item offers payload',
                    'raw' => $body,
                ];
            }

            return [
                'success' => true,
                'status' => $status,
                'payload' => $payload,
                'raw' => $body,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Flatten SP-API Listing/Item Offers payload into amazon_buybox_data columns.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function flattenBuyboxOffersPayload(array $payload, string $sku): array
    {
        $summary = is_array($payload['Summary'] ?? null) ? $payload['Summary'] : [];
        $offers = is_array($payload['Offers'] ?? null) ? $payload['Offers'] : [];

        $statusArr = $payload['status'] ?? ($payload['Status'] ?? null);
        $status = is_array($statusArr) ? implode(',', $statusArr) : (string) ($statusArr ?? '');

        $money = static function ($node): ?float {
            if (! is_array($node)) {
                return null;
            }
            if (isset($node['Amount']) && is_numeric($node['Amount'])) {
                return round((float) $node['Amount'], 2);
            }

            return null;
        };

        $pickPriceRow = static function (array $rows, ?string $preferChannel = null) use ($money): array {
            if ($rows === []) {
                return [];
            }
            $chosen = $rows[0];
            if ($preferChannel) {
                foreach ($rows as $row) {
                    if (strcasecmp((string) ($row['fulfillmentChannel'] ?? ''), $preferChannel) === 0) {
                        $chosen = $row;
                        break;
                    }
                }
            }

            return [
                'listing' => $money($chosen['ListingPrice'] ?? null),
                'landed' => $money($chosen['LandedPrice'] ?? null),
                'shipping' => $money($chosen['Shipping'] ?? null),
                'currency' => $chosen['ListingPrice']['CurrencyCode']
                    ?? $chosen['LandedPrice']['CurrencyCode']
                    ?? null,
                'channel' => $chosen['fulfillmentChannel'] ?? null,
            ];
        };

        $bbPrices = is_array($summary['BuyBoxPrices'] ?? null) ? $summary['BuyBoxPrices'] : [];
        $lowestPrices = is_array($summary['LowestPrices'] ?? null) ? $summary['LowestPrices'] : [];
        $bb = $pickPriceRow($bbPrices);
        $lowest = $pickPriceRow($lowestPrices, 'Amazon');
        if (($lowest['listing'] ?? null) === null && ($lowest['landed'] ?? null) === null) {
            $lowest = $pickPriceRow($lowestPrices);
        }

        $offerCountAmazon = null;
        $offerCountMerchant = null;
        foreach (is_array($summary['NumberOfOffers'] ?? null) ? $summary['NumberOfOffers'] : [] as $noc) {
            if (! is_array($noc)) {
                continue;
            }
            $ch = strtolower((string) ($noc['fulfillmentChannel'] ?? ''));
            $cnt = isset($noc['OfferCount']) ? (int) $noc['OfferCount'] : null;
            if ($ch === 'amazon') {
                $offerCountAmazon = $cnt;
            } elseif ($ch === 'merchant') {
                $offerCountMerchant = $cnt;
            }
        }

        $myOffer = null;
        foreach ($offers as $offer) {
            if (is_array($offer) && ! empty($offer['MyOffer'])) {
                $myOffer = $offer;
                break;
            }
        }

        $bbWinner = null;
        foreach ($offers as $offer) {
            if (is_array($offer) && ! empty($offer['IsBuyBoxWinner'])) {
                $bbWinner = $offer;
                break;
            }
        }

        $salesRank = null;
        $salesRankCategory = null;
        foreach (is_array($summary['SalesRankings'] ?? null) ? $summary['SalesRankings'] : [] as $rank) {
            if (! is_array($rank)) {
                continue;
            }
            $salesRank = isset($rank['Rank']) ? (int) $rank['Rank'] : null;
            $salesRankCategory = $rank['ProductCategoryId'] ?? null;
            break;
        }

        $ourListing = $myOffer ? $money($myOffer['ListingPrice'] ?? null) : null;
        $ourShip = $myOffer ? $money($myOffer['Shipping'] ?? null) : null;

        $bbListing = $bbWinner ? $money($bbWinner['ListingPrice'] ?? null) : ($bb['listing'] ?? null);
        $bbShip = $bbWinner ? $money($bbWinner['Shipping'] ?? null) : ($bb['shipping'] ?? null);
        $bbLanded = $bbWinner
            ? (($bbListing !== null || $bbShip !== null) ? round(($bbListing ?? 0) + ($bbShip ?? 0), 2) : null)
            : ($bb['landed'] ?? null);

        return [
            'sku' => strtoupper(trim($sku)),
            'asin' => $payload['ASIN'] ?? ($payload['Identifier']['ASIN'] ?? null),
            'item_condition' => $payload['ItemCondition']
                ?? ($payload['Identifier']['ItemCondition'] ?? null),
            'status' => $status !== '' ? $status : null,
            'total_offer_count' => isset($summary['TotalOfferCount']) ? (int) $summary['TotalOfferCount'] : null,
            'offer_count_amazon' => $offerCountAmazon,
            'offer_count_merchant' => $offerCountMerchant,
            'list_price' => $money($summary['ListPrice'] ?? null),
            'competitive_price_threshold' => $money($summary['CompetitivePriceThreshold'] ?? null),
            'suggested_lower_price_plus_shipping' => $money($summary['SuggestedLowerPricePlusShipping'] ?? null),
            'buybox_listing_price' => $bb['listing'] ?? null,
            'buybox_landed_price' => $bb['landed'] ?? null,
            'buybox_shipping' => $bb['shipping'] ?? null,
            'buybox_currency' => $bb['currency'] ?? null,
            'lowest_listing_price' => $lowest['listing'] ?? null,
            'lowest_landed_price' => $lowest['landed'] ?? null,
            'lowest_shipping' => $lowest['shipping'] ?? null,
            'lowest_fulfillment_channel' => $lowest['channel'] ?? null,
            'is_buy_box_winner' => $myOffer ? (bool) ($myOffer['IsBuyBoxWinner'] ?? false) : null,
            'my_offer' => $myOffer ? true : null,
            'is_fulfilled_by_amazon' => $myOffer ? (bool) ($myOffer['IsFulfilledByAmazon'] ?? false) : null,
            'is_featured_merchant' => $myOffer ? (bool) ($myOffer['IsFeaturedMerchant'] ?? false) : null,
            'is_prime' => $myOffer ? (bool) (($myOffer['PrimeInformation']['IsPrime'] ?? false)) : null,
            'is_national_prime' => $myOffer ? (bool) (($myOffer['PrimeInformation']['IsNationalPrime'] ?? false)) : null,
            'our_listing_price' => $ourListing,
            'our_shipping' => $ourShip,
            'our_landed_price' => ($ourListing !== null || $ourShip !== null)
                ? round(($ourListing ?? 0) + ($ourShip ?? 0), 2)
                : null,
            'our_subcondition' => $myOffer['SubCondition'] ?? null,
            'our_feedback_rating' => isset($myOffer['SellerFeedbackRating']['SellerPositiveFeedbackRating'])
                ? (float) $myOffer['SellerFeedbackRating']['SellerPositiveFeedbackRating']
                : null,
            'our_feedback_count' => isset($myOffer['SellerFeedbackRating']['FeedbackCount'])
                ? (int) $myOffer['SellerFeedbackRating']['FeedbackCount']
                : null,
            'our_ship_min_hours' => isset($myOffer['ShippingTime']['minimumHours'])
                ? (int) $myOffer['ShippingTime']['minimumHours']
                : null,
            'our_ship_max_hours' => isset($myOffer['ShippingTime']['maximumHours'])
                ? (int) $myOffer['ShippingTime']['maximumHours']
                : null,
            'our_ships_from_country' => $myOffer['ShipsFrom']['Country'] ?? null,
            'bb_seller_id' => $bbWinner['SellerId'] ?? null,
            'bb_is_fulfilled_by_amazon' => $bbWinner ? (bool) ($bbWinner['IsFulfilledByAmazon'] ?? false) : null,
            'bb_is_featured_merchant' => $bbWinner ? (bool) ($bbWinner['IsFeaturedMerchant'] ?? false) : null,
            'bb_is_prime' => $bbWinner ? (bool) (($bbWinner['PrimeInformation']['IsPrime'] ?? false)) : null,
            'bb_listing_price' => $bbListing,
            'bb_shipping' => $bbShip,
            'bb_landed_price' => $bbLanded,
            'bb_feedback_rating' => isset($bbWinner['SellerFeedbackRating']['SellerPositiveFeedbackRating'])
                ? (float) $bbWinner['SellerFeedbackRating']['SellerPositiveFeedbackRating']
                : null,
            'bb_feedback_count' => isset($bbWinner['SellerFeedbackRating']['FeedbackCount'])
                ? (int) $bbWinner['SellerFeedbackRating']['FeedbackCount']
                : null,
            'bb_subcondition' => $bbWinner['SubCondition'] ?? null,
            'bb_ships_from_country' => $bbWinner['ShipsFrom']['Country'] ?? null,
            'sales_rank' => $salesRank,
            'sales_rank_category' => $salesRankCategory,
            'raw_payload' => $payload,
            'error_message' => null,
            'fetched_at' => now(),
        ];
    }

    public function isConfigured(): bool
    {
        return filled($this->clientId)
            && filled($this->clientSecret)
            && filled($this->refreshToken)
            && filled($this->marketplaceId)
            && filled(config('services.amazon_sp.seller_id'));
    }

    /**
     * Live Seller Central check: listed only when Listings Items returns a real ASIN.
     * Incomplete / Activate-listings drafts have a SKU but no ASIN and do not show in Manage Inventory.
     *
     * @return array{checked: bool, found: bool, seller_sku?: string, asin?: string, status?: string|null, title?: string|null, quantity?: int|null, message?: string}
     */
    public function inspectSellerCentralListing(string $sku): array
    {
        $sku = trim($sku);
        if ($sku === '' || ! $this->isConfigured()) {
            return ['checked' => false, 'found' => false, 'message' => 'Amazon SP-API is not connected.'];
        }
        $token = $this->getAccessToken();
        if (! $token) {
            return ['checked' => false, 'found' => false, 'message' => 'Could not obtain Amazon access token.'];
        }

        $matched = $this->findAmazonSkuFormat($sku, $token, 'ATVPDKIKX0DER');
        if ($matched === null || trim((string) $matched) === '') {
            return [
                'checked' => true,
                'found' => false,
                'message' => 'Seller Central has no SKU '.$sku.'.',
            ];
        }

        $hit = $this->fetchListingsItemSummaries((string) $matched, $token);
        $asin = trim((string) ($hit['asin'] ?? ''));

        return [
            'checked' => true,
            'found' => true,
            'seller_sku' => (string) ($hit['seller_sku'] ?? $matched),
            'asin' => $asin,
            'status' => $hit['status'] ?? null,
            'statuses' => $hit['statuses'] ?? [],
            // null = the lookup itself failed (unknown); false = the SKU exists but a buyer cannot buy it (no BUYABLE,
            // which includes an incomplete SKU whose status list is empty).
            'buyable' => $hit === null ? null : in_array('BUYABLE', (array) ($hit['statuses'] ?? []), true),
            'title' => $hit['title'] ?? null,
            'quantity' => $hit['quantity'] ?? null,
        ];
    }

    /**
     * One exact seller SKU on Amazon (a single Listings Items call): used to find a variation parent such as "WALL SPK PARENT"
     * and read its product type and variation theme, so a new child can be attached to it.
     *
     * @return array{found: bool, seller_sku?: string, asin?: string, title?: string, product_type?: string, variation_theme?: string, is_parent?: bool}
     */
    public function parentListingInfo(string $sellerSku): array
    {
        $sellerSku = trim($sellerSku);
        $sellerId = (string) config('services.amazon_sp.seller_id');
        if ($sellerSku === '' || $sellerId === '' || ! $this->isConfigured()) {
            return ['found' => false];
        }
        try {
            $token = $this->getAccessToken();
            if (! $token) {
                return ['found' => false, 'reason' => 'Could not get an Amazon access token.'];
            }
            $fetch = function (string $sku) use ($token, $sellerId): array {
                $last = null;
                for ($try = 0; $try < 3; $try++) {
                    if ($try > 0) {
                        sleep(2 * $try);
                    }
                    try {
                        $response = Http::withoutVerifying()->timeout(30)
                            ->withHeaders(['x-amz-access-token' => $token, 'Accept' => 'application/json'])
                            ->get($this->endpoint.'/listings/2021-08-01/items/'.rawurlencode($sellerId).'/'.rawurlencode($sku), [
                                'marketplaceIds' => 'ATVPDKIKX0DER',
                                'includedData' => 'summaries,attributes,identifiers',
                            ]);
                    } catch (\Throwable $e) {
                        $last = ['body' => null, 'status' => 0, 'error' => $e->getMessage()];
                        continue;
                    }
                    $status = $response->status();
                    $body = $response->json();
                    $last = ['body' => is_array($body) ? $body : null, 'status' => $status, 'error' => mb_substr((string) $response->body(), 0, 200)];
                    if ($status === 429 || $status >= 500) {
                        continue; // throttled / Amazon hiccup: try again
                    }
                    break;
                }

                return $last ?? ['body' => null, 'status' => 0, 'error' => 'no answer'];
            };
            $got = $fetch($sellerSku);
            // A parent saved with another spacing / case on Amazon ("WALL SPK  PARENT", "Wall Spk Parent" ...).
            if ((int) $got['status'] === 404 || ($got['status'] === 400 && ! is_array($got['body']['summaries'] ?? null))) {
                $alt = $this->findAmazonSkuFormat($sellerSku, $token, 'ATVPDKIKX0DER');
                if (is_string($alt) && trim($alt) !== '' && trim($alt) !== $sellerSku) {
                    $got = $fetch(trim($alt));
                }
            }
            $body = $got['body'];
            if ($got['status'] < 200 || $got['status'] >= 300 || ! is_array($body) || ! empty($body['errors'])) {
                return ['found' => false, 'reason' => 'Amazon answered HTTP '.$got['status'].': '.($got['error'] ?: 'no details')];
            }
            $summary = is_array($body['summaries'][0] ?? null) ? $body['summaries'][0] : [];
            $attrs = is_array($body['attributes'] ?? null) ? $body['attributes'] : [];

            return [
                'found' => true,
                'seller_sku' => trim((string) ($body['sku'] ?? $sellerSku)),
                'asin' => trim((string) ($summary['asin'] ?? self::extractAsinFromListingsItem($body))),
                'title' => trim((string) ($summary['itemName'] ?? '')),
                'product_type' => trim((string) ($summary['productType'] ?? '')),
                'variation_theme' => trim((string) ($attrs['variation_theme'][0]['name'] ?? '')),
                'is_parent' => strtolower(trim((string) ($attrs['parentage_level'][0]['value'] ?? ''))) === 'parent',
            ];
        } catch (\Throwable $e) {
            Log::warning('Amazon parent listing lookup failed', ['sku' => $sellerSku, 'error' => $e->getMessage()]);

            return ['found' => false, 'reason' => $e->getMessage()];
        }
    }

    /**
     * What Amazon currently says is wrong with one listing (ERROR issues: missing image, missing required
     * attribute, image that could not be downloaded ...). Read right after a publish so an incomplete listing is
     * reported instead of shown as a clean success.
     *
     * @return list<string>
     */
    public function listingErrorIssues(string $sku, int $max = 6): array
    {
        $sku = trim($sku);
        $sellerId = (string) config('services.amazon_sp.seller_id');
        if ($sku === '' || $sellerId === '' || ! $this->isConfigured()) {
            return [];
        }
        try {
            $token = $this->getAccessToken();
            if (! $token) {
                return [];
            }
            $response = Http::timeout(30)
                ->withHeaders(['x-amz-access-token' => $token, 'Accept' => 'application/json'])
                ->get($this->endpoint.'/listings/2021-08-01/items/'.rawurlencode($sellerId).'/'.rawurlencode($sku), [
                    'marketplaceIds' => (string) ($this->marketplaceId ?: 'ATVPDKIKX0DER'),
                    'includedData' => 'issues',
                    'issueLocale' => 'en_US',
                ]);
            if (! $response->successful()) {
                return [];
            }
            $out = [];
            foreach ((array) ($response->json('issues') ?? []) as $issue) {
                if (! is_array($issue) || strtoupper((string) ($issue['severity'] ?? '')) !== 'ERROR') {
                    continue;
                }
                $msg = trim((string) ($issue['message'] ?? $issue['code'] ?? ''));
                if ($msg !== '' && ! in_array($msg, $out, true)) {
                    $names = array_values(array_filter(array_map('strval', (array) ($issue['attributeNames'] ?? []))));
                    $out[] = mb_substr($msg, 0, 700).($names !== [] ? ' ['.implode(', ', $names).']' : '');
                }
                if (count($out) >= $max) {
                    break;
                }
            }

            return $out;
        } catch (\Throwable $e) {
            Log::warning('AmazonSpApiService: listingErrorIssues failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Listings Items answers HTTP 200 even when it rejects a change: the body then has status INVALID and the
     * reasons in "issues". Returns those ERROR messages (empty list = Amazon accepted the change).
     *
     * @param  array<string, mixed>  $body
     * @return list<string>
     */
    public static function listingsResponseErrors(array $body): array
    {
        $out = [];
        foreach ((array) ($body['issues'] ?? []) as $issue) {
            if (! is_array($issue)) {
                continue;
            }
            $sev = strtoupper((string) ($issue['severity'] ?? ''));
            $msg = trim((string) ($issue['message'] ?? $issue['code'] ?? ''));
            if ($msg !== '' && ($sev === 'ERROR' || $sev === '')) {
                $out[] = mb_substr($msg, 0, 300);
            }
        }
        if ($out === [] && strtoupper((string) ($body['status'] ?? '')) === 'INVALID') {
            $out[] = 'Amazon marked the update INVALID.';
        }

        return $out;
    }

    /**
     * Every listing that has an ERROR severity issue (policy / compliance / safety, suppressed...), read from
     * Listings Items search. These are the listings Seller Central flags in Account Health.
     *
     * @return array{ok: bool, items?: array<string, string>, error?: string} items: seller sku => first error text
     */
    public function listingsWithErrors(int $maxPages = 400): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'Amazon SP-API is not connected.'];
        }
        try {
            $token = $this->getAccessToken();
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'Could not obtain Amazon access token.'];
        }
        $sellerId = (string) config('services.amazon_sp.seller_id');
        if (! $token || $sellerId === '') {
            return ['ok' => false, 'error' => 'Amazon seller id / access token missing.'];
        }

        $marketplaceId = (string) ($this->marketplaceId ?: 'ATVPDKIKX0DER');
        $items = [];
        $pageToken = null;
        $pages = 0;
        $throttled = 0;
        do {
            $query = [
                'marketplaceIds' => $marketplaceId,
                'includedData' => 'summaries,issues',
                'withIssueSeverity' => 'ERROR',
                'pageSize' => 20,
            ];
            if ($pageToken) {
                $query['pageToken'] = $pageToken;
            }
            try {
                $response = Http::withoutVerifying()
                    ->timeout(40)
                    ->withHeaders(['x-amz-access-token' => $token, 'Content-Type' => 'application/json'])
                    ->get($this->endpoint.'/listings/2021-08-01/items/'.rawurlencode($sellerId), $query);
            } catch (\Throwable $e) {
                return ['ok' => false, 'error' => 'Amazon listing issues request failed: '.$e->getMessage()];
            }
            if ($response->status() === 429 && $throttled < 20) {
                $throttled++;
                sleep(2);

                continue;
            }
            if (! $response->successful()) {
                return ['ok' => false, 'error' => 'Amazon listing issues HTTP '.$response->status().': '.substr((string) $response->body(), 0, 200)];
            }
            $body = $response->json();
            foreach ((array) ($body['items'] ?? []) as $item) {
                $sku = trim((string) ($item['sku'] ?? ''));
                if ($sku === '') {
                    continue;
                }
                $reason = '';
                foreach ((array) ($item['issues'] ?? []) as $issue) {
                    if (strtoupper((string) ($issue['severity'] ?? '')) !== 'ERROR') {
                        continue;
                    }
                    $reason = trim((string) ($issue['message'] ?? $issue['code'] ?? ''));
                    if ($reason !== '') {
                        break;
                    }
                }
                $items[$sku] = $reason !== '' ? $reason : 'Listing has an error';
            }
            $pageToken = $body['pagination']['nextToken'] ?? null;
            $pages++;
            usleep(250000);
        } while ($pageToken && $pages < $maxPages);

        if ($pageToken) {
            return ['ok' => false, 'error' => 'Amazon listing issues list was cut off after '.$pages.' pages.'];
        }

        return ['ok' => true, 'items' => $items];
    }

    protected static function sellerCentralStateCacheKey(string $sku): string
    {
        return 'mm.amazon.sc_listing_state.v1.'.strtoupper($sku);
    }

    /**
     * @param  list<string>  $skus
     */
    public function forgetSellerCentralListingStates(array $skus): void
    {
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            Cache::forget(self::sellerCentralStateCacheKey($sku));
        }
    }

    /**
     * @return 'live'|'inactive'|'missing'|'unknown'|null
     */
    public static function cachedSellerCentralState(string $sku): ?string
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }
        $cached = Cache::get(self::sellerCentralStateCacheKey($sku));
        if (is_string($cached) && in_array($cached, ['live', 'inactive', 'missing', 'unknown'], true)) {
            return $cached;
        }

        return null;
    }

    /**
     * Current Seller Central listing state for Inactive Listing candidates.
     * Cached 12h so the channel page does not re-hit Listings Items on every refresh.
     *
     * @param  list<string>  $skus
     * @return array<string, 'live'|'inactive'|'missing'|'unknown'>
     */
    public function sellerCentralListingStates(array $skus): array
    {
        $out = [];
        $need = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $cached = Cache::get(self::sellerCentralStateCacheKey($sku));
            if (is_string($cached) && in_array($cached, ['live', 'inactive', 'missing', 'unknown'], true)) {
                $out[$sku] = $cached;

                continue;
            }
            $need[] = $sku;
        }
        if ($need === []) {
            return $out;
        }

        $need = array_values(array_unique($need));
        if (! $this->isConfigured()) {
            foreach ($need as $sku) {
                $out[$sku] = 'unknown';
            }

            return $out;
        }

        $token = $this->getAccessToken();
        $sellerId = (string) config('services.amazon_sp.seller_id');
        if (! $token || $sellerId === '') {
            foreach ($need as $sku) {
                $out[$sku] = 'unknown';
            }

            return $out;
        }

        $marketplaceId = (string) ($this->marketplaceId ?: 'ATVPDKIKX0DER');
        foreach (array_chunk($need, 5) as $chunk) {
            try {
                $responses = Http::pool(function (Pool $pool) use ($chunk, $token, $sellerId, $marketplaceId) {
                    foreach ($chunk as $i => $sku) {
                        $url = $this->endpoint.'/listings/2021-08-01/items/'.$sellerId.'/'.rawurlencode($sku)
                            .'?marketplaceIds='.rawurlencode($marketplaceId)
                            .'&includedData='.rawurlencode('summaries,fulfillmentAvailability');
                        $pool->as((string) $i)
                            ->withoutVerifying()
                            ->timeout(12)
                            ->withHeaders([
                                'x-amz-access-token' => $token,
                                'Content-Type' => 'application/json',
                            ])
                            ->get($url);
                    }
                });
            } catch (\Throwable $e) {
                Log::warning('Amazon SP-API listing state pool failed', [
                    'error' => $e->getMessage(),
                ]);
                foreach ($chunk as $sku) {
                    $out[$sku] = 'unknown';
                }

                continue;
            }

            foreach ($chunk as $i => $sku) {
                $response = $responses[(string) $i] ?? null;
                $state = 'unknown';
                if ($response instanceof Response) {
                    $body = $response->json();
                    $state = AmazonListingStatusHelper::sellerCentralListingState(
                        is_array($body) ? $body : null,
                        $response->status()
                    );
                }
                Cache::put(self::sellerCentralStateCacheKey($sku), $state, now()->addHours(12));
                $out[$sku] = $state;
            }
        }

        return $out;
    }

    /**
     * Uncached Listings Items check for seller SKUs (5 requests at a time, about 1 second apart).
     * 'missing' is only an HTTP 404 answer. Throttling, auth errors, timeouts and unreadable
     * bodies are 'unknown'. 'inactive' is a listing that exists but is closed with no stock.
     *
     * @param  list<string>  $skus
     * @return array<string, 'live'|'inactive'|'missing'|'unknown'>
     */
    public function listingsItemStatesLive(array $skus): array
    {
        $list = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku !== '') {
                $list[$sku] = true;
            }
        }
        $list = array_map('strval', array_keys($list));
        $out = array_fill_keys($list, 'unknown');
        if ($list === [] || ! $this->isConfigured()) {
            return $out;
        }

        try {
            $token = $this->getAccessToken();
        } catch (\Throwable $e) {
            return $out;
        }
        $sellerId = (string) config('services.amazon_sp.seller_id');
        if (! $token || $sellerId === '') {
            return $out;
        }

        $marketplaceId = (string) ($this->marketplaceId ?: 'ATVPDKIKX0DER');
        foreach (array_chunk($list, 5) as $chunk) {
            try {
                $responses = Http::pool(function (Pool $pool) use ($chunk, $token, $sellerId, $marketplaceId) {
                    foreach ($chunk as $i => $sku) {
                        $url = $this->endpoint.'/listings/2021-08-01/items/'.$sellerId.'/'.rawurlencode($sku)
                            .'?marketplaceIds='.rawurlencode($marketplaceId)
                            .'&includedData='.rawurlencode('summaries,fulfillmentAvailability');
                        $pool->as((string) $i)
                            ->withoutVerifying()
                            ->timeout(20)
                            ->withHeaders([
                                'x-amz-access-token' => $token,
                                'Content-Type' => 'application/json',
                            ])
                            ->get($url);
                    }
                });
            } catch (\Throwable $e) {
                Log::warning('Amazon SP-API live listing state pool failed', ['error' => $e->getMessage()]);
                usleep(1100000);

                continue;
            }

            foreach ($chunk as $i => $sku) {
                $response = $responses[(string) $i] ?? null;
                if (! $response instanceof Response) {
                    continue;
                }
                $body = $response->json();
                $out[$sku] = AmazonListingStatusHelper::sellerCentralListingState(
                    is_array($body) ? $body : null,
                    $response->status()
                );
            }
            usleep(1100000);
        }

        return $out;
    }

    /**
     * Seller SKU as it exists on the US listings API, or null when Amazon has no offer.
     */
    public function resolveExistingSellerSku(string $sku): ?string
    {
        $sku = trim($sku);
        if ($sku === '' || ! $this->isConfigured()) {
            return null;
        }
        $token = $this->getAccessToken();
        if (! $token) {
            return null;
        }
        $found = $this->findAmazonSkuFormat($sku, $token, 'ATVPDKIKX0DER');

        return $found !== null && trim((string) $found) !== '' ? trim((string) $found) : null;
    }

    /**
     * Search Amazon Product Type Definitions for listing-manager suggestions.
     *
     * @return array{success: bool, categories: list<array{id: string, path: string, name: string, suggested?: bool}>, message?: string}
     */
    public function searchProductTypes(string $keywords, string $itemName = ''): array
    {
        $keywords = trim($keywords);
        $itemName = trim($itemName);
        if ($keywords === '' && $itemName === '') {
            return ['success' => true, 'categories' => []];
        }
        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'categories' => [],
                'message' => 'Amazon SP-API is not connected. Set Amazon client id, secret, refresh token, and seller id.',
            ];
        }

        $token = $this->getAccessToken();
        if (! $token) {
            return ['success' => false, 'categories' => [], 'message' => 'Could not obtain Amazon access token.'];
        }

        $marketplaceId = (string) ($this->marketplaceId ?: 'ATVPDKIKX0DER');
        $query = [
            'marketplaceIds' => $marketplaceId,
            'locale' => 'en_US',
            'searchLocale' => 'en_US',
        ];
        // Amazon rejects keywords and itemName on the same request.
        if ($keywords !== '') {
            $parts = preg_split('/[\s,]+/', $keywords, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $query['keywords'] = implode(',', array_slice($parts, 0, 8));
        } elseif ($itemName !== '') {
            $query['itemName'] = mb_substr($itemName, 0, 200);
        }

        try {
            $response = Http::withoutVerifying()->timeout(30)->withHeaders([
                'x-amz-access-token' => $token,
                'Accept' => 'application/json',
            ])->get($this->endpoint.'/definitions/2020-09-01/productTypes', $query);

            $json = $response->json();
            $json = is_array($json) ? $json : [];
            if (! $response->successful()) {
                $local = $this->localProductTypeSuggestions($keywords !== '' ? $keywords : $itemName);
                if ($local !== []) {
                    return ['success' => true, 'categories' => $local];
                }
                $msg = trim((string) ($json['errors'][0]['message'] ?? $json['message'] ?? ''));

                return [
                    'success' => false,
                    'categories' => [],
                    'message' => $msg !== ''
                        ? $msg
                        : ('Amazon product type search failed (HTTP '.$response->status().').'),
                ];
            }

            $categories = [];
            $seen = [];
            foreach ($json['productTypes'] ?? [] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $name = trim((string) ($row['name'] ?? ''));
                $display = trim((string) ($row['displayName'] ?? $name));
                if ($name === '' || isset($seen[strtoupper($name)])) {
                    continue;
                }
                $seen[strtoupper($name)] = true;
                $categories[] = [
                    'id' => $name,
                    'path' => $display !== '' && strcasecmp($display, $name) !== 0
                        ? $display.' ('.$name.')'
                        : $name,
                    'name' => $display !== '' ? $display : $name,
                    'suggested' => true,
                ];
            }

            foreach ($this->localProductTypeSuggestions($keywords !== '' ? $keywords : $itemName) as $row) {
                $name = strtoupper((string) ($row['id'] ?? ''));
                if ($name === '' || isset($seen[$name])) {
                    continue;
                }
                $seen[$name] = true;
                $categories[] = $row;
            }

            return [
                'success' => true,
                'categories' => $categories,
                'message' => $categories === [] ? 'No Amazon product types matched. Try a shorter keyword (e.g. light, stand, tripod).' : null,
            ];
        } catch (\Throwable $e) {
            Log::warning('AmazonSpApiService: searchProductTypes failed', [
                'keywords' => $keywords,
                'error' => $e->getMessage(),
            ]);
            $local = $this->localProductTypeSuggestions($keywords !== '' ? $keywords : $itemName);
            if ($local !== []) {
                return ['success' => true, 'categories' => $local];
            }

            return ['success' => false, 'categories' => [], 'message' => $e->getMessage()];
        }
    }

    /**
     * The field list (JSON schema) Amazon defines for a product type, for a LISTING. Read only.
     *
     * @return array{success: bool, message: string, schema?: array<string, mixed>}
     */
    public function productTypeSchema(string $productType): array
    {
        $type = strtoupper(trim($productType));
        if (preg_match('/^[A-Z][A-Z0-9_]{1,119}$/', $type) !== 1) {
            return ['success' => false, 'message' => '"'.$productType.'" is not an Amazon product type.'];
        }
        if (! $this->isConfigured()) {
            return ['success' => false, 'message' => 'Amazon SP-API is not connected.'];
        }
        $token = $this->getAccessToken();
        if (! $token) {
            return ['success' => false, 'message' => 'Could not obtain Amazon access token.'];
        }
        $marketplaceId = (string) ($this->marketplaceId ?: 'ATVPDKIKX0DER');

        try {
            $response = Http::withoutVerifying()->timeout(40)->withHeaders([
                'x-amz-access-token' => $token,
                'Accept' => 'application/json',
            ])->get($this->endpoint.'/definitions/2020-09-01/productTypes/'.rawurlencode($type), [
                'marketplaceIds' => $marketplaceId,
                'requirements' => 'LISTING',
                'requirementsEnforced' => 'ENFORCED',
                'locale' => 'en_US',
            ]);
            $json = $response->json();
            $json = is_array($json) ? $json : [];
            if (! $response->successful()) {
                $msg = trim((string) ($json['errors'][0]['message'] ?? ''));

                return ['success' => false, 'message' => $msg !== '' ? $msg : 'Amazon refused the product type definition (HTTP '.$response->status().').'];
            }
            $link = trim((string) ($json['schema']['link']['resource'] ?? ''));
            if ($link === '') {
                return ['success' => false, 'message' => 'Amazon returned no field list for '.$type.'.'];
            }
            // The schema is a pre-signed file: it is read without the access token.
            $schemaResponse = Http::withoutVerifying()->timeout(60)->acceptJson()->get($link);
            $schema = $schemaResponse->successful() ? $schemaResponse->json() : null;
            if (! is_array($schema)) {
                return ['success' => false, 'message' => 'The field list of '.$type.' could not be read (HTTP '.$schemaResponse->status().').'];
            }

            return ['success' => true, 'message' => '', 'schema' => $schema];
        } catch (\Throwable $e) {
            Log::warning('AmazonSpApiService: productTypeSchema failed', ['type' => $type, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Every product type Amazon defines for the marketplace (name + display name), kept for a day.
     * Amazon returns the whole list when no keyword is sent.
     *
     * @return list<array{name: string, display: string}>
     */
    public function allProductTypes(): array
    {
        $marketplaceId = (string) ($this->marketplaceId ?: 'ATVPDKIKX0DER');
        $cacheKey = 'amazon:all_product_types:'.$marketplaceId;
        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && $cached !== []) {
                return $cached;
            }
        } catch (\Throwable) {
        }
        if (! $this->isConfigured()) {
            return [];
        }
        $token = $this->getAccessToken();
        if (! $token) {
            return [];
        }
        try {
            $response = Http::withoutVerifying()->timeout(60)->withHeaders([
                'x-amz-access-token' => $token,
                'Accept' => 'application/json',
            ])->get($this->endpoint.'/definitions/2020-09-01/productTypes', [
                'marketplaceIds' => $marketplaceId,
                'locale' => 'en_US',
            ]);
            if (! $response->successful()) {
                return [];
            }
            $out = [];
            foreach ((array) ($response->json('productTypes') ?? []) as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $name = strtoupper(trim((string) ($row['name'] ?? '')));
                if ($name === '') {
                    continue;
                }
                $out[$name] = ['name' => $name, 'display' => trim((string) ($row['displayName'] ?? ''))];
            }
            $out = array_values($out);
            if ($out !== []) {
                try {
                    Cache::put($cacheKey, $out, now()->addDay());
                } catch (\Throwable) {
                }
            }

            return $out;
        } catch (\Throwable $e) {
            Log::warning('AmazonSpApiService: allProductTypes failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Product types already used on existing Amazon catalog rows (siblings / similar titles).
     *
     * @return list<array{id: string, path: string, name: string, suggested: bool}>
     */
    protected function localProductTypeSuggestions(string $keywords): array
    {
        $keywords = trim($keywords);
        if ($keywords === '' || ! Schema::hasTable('amazon_listings_raw') || ! Schema::hasColumn('amazon_listings_raw', 'product_type')) {
            return [];
        }

        try {
            $query = AmazonListingRaw::query()
                ->whereNotNull('product_type')
                ->where('product_type', '!=', '')
                ->select('product_type')
                ->distinct()
                ->limit(40);

            $parts = preg_split('/[\s,]+/', $keywords, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $parts = array_slice(array_values(array_unique($parts)), 0, 6);
            if ($parts !== []) {
                $query->where(function ($outer) use ($parts, $keywords) {
                    $outer->where('product_type', 'like', '%'.$keywords.'%')
                        ->orWhere('item_name', 'like', '%'.$keywords.'%');
                    foreach ($parts as $part) {
                        if (mb_strlen($part) < 3) {
                            continue;
                        }
                        $outer->orWhere('product_type', 'like', '%'.$part.'%')
                            ->orWhere('item_name', 'like', '%'.$part.'%');
                    }
                });
            }

            $out = [];
            $seen = [];
            foreach ($query->pluck('product_type') as $type) {
                $name = trim((string) $type);
                $key = strtoupper($name);
                if ($name === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $out[] = [
                    'id' => $name,
                    'path' => $name.' (from existing Amazon listings)',
                    'name' => $name,
                    'suggested' => true,
                ];
            }

            return $out;
        } catch (\Throwable $e) {
            Log::debug('AmazonSpApiService: localProductTypeSuggestions skipped', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Keep the US offer only. Unified accounts otherwise open EU/JP Offer tabs as ON with empty prices.
     */
    public function disableNonUsMarketplaceOffers(string $sku, string $productType = ''): void
    {
        $sku = trim($sku);
        if ($sku === '' || ! $this->isConfigured()) {
            return;
        }
        $token = $this->getAccessToken();
        $sellerId = (string) config('services.amazon_sp.seller_id');
        if (! $token || $sellerId === '') {
            return;
        }
        $productType = trim($productType);
        if ($productType === '' || preg_match('/^\d+$/', $productType)) {
            $productType = 'PRODUCT';
        }
        $foreign = [
            'A1F83G8C2ARO7P', // UK
            'A1PA6795UKMFR9', // DE
            'A13V1IB3VIYZZH', // FR
            'APJ6JRA9NG5V4', // IT
            'A1RKKUPIHCS9HS', // ES
            'A1805IZSGTT6HS', // NL
            'A1VC38T7YXB528', // JP
            'A2EUQ1WTGCTBG2', // CA
            'A1AM78C64UM0Y8', // MX
        ];
        try {
            Http::pool(function (Pool $pool) use ($foreign, $token, $sellerId, $sku) {
                foreach ($foreign as $marketplaceId) {
                    $itemUrl = $this->endpoint.'/listings/2021-08-01/items/'
                        .rawurlencode($sellerId).'/'.rawurlencode($sku)
                        .'?marketplaceIds='.rawurlencode($marketplaceId);
                    $pool->as($marketplaceId)
                        ->withHeaders([
                            'x-amz-access-token' => $token,
                            'Accept' => 'application/json',
                        ])
                        ->timeout(8)
                        ->delete($itemUrl);
                }
            });
        } catch (\Throwable $e) {
            Log::debug('AmazonSpApiService: skip non-US offer disable', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Create a new listings item (PUT). Used when the SKU is not yet in Seller Central.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{success: bool, message: string, issues?: list<string>}
     */
    public function putListingsItem(string $sku, string $productType, array $attributes, string $requirements = 'LISTING'): array
    {
        $sku = trim($sku);
        $productType = trim($productType);
        if ($sku === '' || $productType === '') {
            return ['success' => false, 'message' => 'SKU and Amazon product type are required to create a listing.'];
        }
        if (! $this->isConfigured()) {
            return ['success' => false, 'message' => 'Amazon SP-API is not connected.'];
        }

        $sellerId = (string) config('services.amazon_sp.seller_id');
        $marketplaceId = (string) ($this->marketplaceId ?: 'ATVPDKIKX0DER');
        $token = $this->getAccessToken();
        if (! $token) {
            return ['success' => false, 'message' => 'Could not obtain Amazon access token.'];
        }

        $requirements = strtoupper(trim($requirements));
        if (! in_array($requirements, ['LISTING', 'LISTING_PRODUCT_ONLY', 'LISTING_OFFER_ONLY'], true)) {
            $requirements = 'LISTING';
        }

        $url = $this->endpoint.'/listings/2021-08-01/items/'
            .rawurlencode($sellerId).'/'.rawurlencode($sku)
            .'?marketplaceIds='.rawurlencode($marketplaceId)
            .'&issueLocale=en_US';

        try {
            $response = Http::withHeaders([
                'x-amz-access-token' => $token,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->timeout(60)->put($url, [
                'productType' => $productType,
                'requirements' => $requirements,
                'attributes' => $attributes,
            ]);

            $json = $response->json();
            $json = is_array($json) ? $json : [];
            $issues = [];
            $issueAttributes = [];
            foreach ($json['issues'] ?? [] as $issue) {
                if (! is_array($issue)) {
                    continue;
                }
                $sev = strtoupper((string) ($issue['severity'] ?? ''));
                $msg = trim((string) ($issue['message'] ?? $issue['code'] ?? ''));
                if ($msg === '') {
                    continue;
                }
                if ($sev === 'ERROR' || $sev === '') {
                    $issues[] = $msg;
                    // Amazon names the attribute behind the message ("'Special Features' is required" => special_feature).
                    $names = array_values(array_filter(array_map('strval', (array) ($issue['attributeNames'] ?? []))));
                    if ($names !== []) {
                        $issueAttributes[] = ['message' => $msg, 'attributes' => $names];
                    }
                }
            }
            if ($issueAttributes !== []) {
                try {
                    \App\Services\MarketplaceManager\AmazonRequiredAttributes::rememberIssueKeys($productType, $issueAttributes);
                } catch (\Throwable $e) {
                    // the hint is optional
                }
            }

            $status = strtoupper((string) ($json['status'] ?? ''));
            $accepted = $response->successful() && ! in_array($status, ['INVALID', 'FAILED'], true) && $issues === [];
            $asin = self::extractAsinFromListingsItem($json);
            if ($accepted) {
                return [
                    'success' => true,
                    'message' => 'Amazon accepted the new listing for '.$sku.'.',
                    'asin' => $asin !== '' ? $asin : null,
                ];
            }

            return [
                'success' => false,
                'message' => $issues !== []
                    ? implode(' ', $issues)
                    : ('Amazon did not create '.$sku.' (HTTP '.$response->status().($status !== '' ? ' '.$status : '').').'),
                'issues' => $issues,
            ];
        } catch (\Throwable $e) {
            Log::warning('AmazonSpApiService: putListingsItem failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Delete the seller's listing for a SKU (Listings Items API DELETE) on the US marketplace.
     *
     * @return array{success: bool, not_found?: bool, message: string}
     */
    public function deleteListingsItem(string $sku): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return ['success' => false, 'message' => 'SKU is required.'];
        }
        if (! $this->isConfigured()) {
            return ['success' => false, 'message' => 'Amazon SP-API is not connected.'];
        }

        $sellerId = (string) config('services.amazon_sp.seller_id');
        $marketplaceId = (string) ($this->marketplaceId ?: 'ATVPDKIKX0DER');
        $token = $this->getAccessToken();
        if (! $token || $sellerId === '') {
            return ['success' => false, 'message' => 'Could not obtain Amazon access token.'];
        }

        $url = $this->endpoint.'/listings/2021-08-01/items/'
            .rawurlencode($sellerId).'/'.rawurlencode($sku)
            .'?marketplaceIds='.rawurlencode($marketplaceId)
            .'&issueLocale=en_US';

        try {
            $response = Http::withHeaders([
                'x-amz-access-token' => $token,
                'Accept' => 'application/json',
            ])->timeout(60)->delete($url);

            $json = $response->json();
            $json = is_array($json) ? $json : [];
            $status = strtoupper((string) ($json['status'] ?? ''));

            if ($response->status() === 404) {
                return ['success' => true, 'not_found' => true, 'message' => 'SKU is not an Amazon listing.'];
            }
            if ($response->successful() && ! in_array($status, ['INVALID', 'FAILED'], true)) {
                return ['success' => true, 'message' => 'Amazon accepted the delete for '.$sku.'.'];
            }

            $issues = [];
            foreach ($json['issues'] ?? [] as $issue) {
                $msg = is_array($issue) ? trim((string) ($issue['message'] ?? $issue['code'] ?? '')) : '';
                if ($msg !== '') {
                    $issues[] = $msg;
                }
            }
            if ($issues === [] && isset($json['errors'][0]) && is_array($json['errors'][0])) {
                $issues[] = trim((string) ($json['errors'][0]['message'] ?? $json['errors'][0]['code'] ?? ''));
            }

            return [
                'success' => false,
                'message' => $issues !== []
                    ? implode(' ', $issues)
                    : ('Amazon did not delete '.$sku.' (HTTP '.$response->status().($status !== '' ? ' '.$status : '').').'),
            ];
        } catch (\Throwable $e) {
            Log::warning('AmazonSpApiService: deleteListingsItem failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @return array{success: bool, message: string, sample_count?: int|null}
     */
    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Amazon SP-API credentials missing. Set AMAZON_SP_* keys in .env.',
            ];
        }

        try {
            $token = $this->getAccessToken(true);
            if (empty($token)) {
                return [
                    'success' => false,
                    'message' => 'Failed to generate Amazon SP-API access token.',
                ];
            }

            $orders = Schema::hasTable('amazon_orders')
                ? (int) \App\Models\AmazonOrder::query()->count()
                : 0;

            return [
                'success' => true,
                'message' => 'Connected. SP-API access token generated successfully.'
                    .($orders > 0 ? " Local orders: {$orders}." : ''),
                'sample_count' => $orders,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Connection test failed: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Best-effort merchant-fulfilled quantity update via Listings Items PATCH.
     *
     * @return array{success: bool, message?: string}
     */
    public function updateInventoryBySku(string $sku, int $quantity): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return ['success' => false, 'message' => 'SKU missing.'];
        }

        if (! $this->isConfigured()) {
            return ['success' => false, 'message' => 'Amazon SP-API not configured.'];
        }

        $quantity = max(0, $quantity);
        $sellerId = (string) config('services.amazon_sp.seller_id');
        $marketplaceId = (string) ($this->marketplaceId ?: 'ATVPDKIKX0DER');

        try {
            $accessToken = $this->getAccessToken();
            if (! $accessToken) {
                return ['success' => false, 'message' => 'Could not obtain access token.'];
            }

            $amazonSku = $this->findAmazonSkuFormat($sku, $accessToken, $marketplaceId) ?: $sku;
            $productType = $this->fetchListingProductType($amazonSku, $accessToken) ?: 'PRODUCT';

            $url = $this->endpoint.'/listings/2021-08-01/items/'
                .rawurlencode($sellerId).'/'.rawurlencode($amazonSku)
                .'?marketplaceIds='.rawurlencode($marketplaceId);

            $payload = [
                'productType' => $productType,
                'patches' => [
                    [
                        'op' => 'replace',
                        'path' => '/attributes/fulfillment_availability',
                        'value' => [
                            [
                                'fulfillment_channel_code' => 'DEFAULT',
                                'quantity' => $quantity,
                            ],
                        ],
                    ],
                ],
            ];

            $response = Http::withHeaders([
                'x-amz-access-token' => $accessToken,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->timeout(45)->patch($url, $payload);

            $json = $response->json();
            $apiStatus = strtoupper((string) (is_array($json) ? ($json['status'] ?? '') : ''));
            if ($response->successful() && ! in_array($apiStatus, ['INVALID', 'FAILED'], true)) {
                return ['success' => true];
            }

            $issueMsg = '';
            if (is_array($json) && isset($json['issues']) && is_array($json['issues']) && $json['issues'] !== []) {
                $first = $json['issues'][0];
                if (is_array($first)) {
                    $issueMsg = trim((string) ($first['message'] ?? $first['code'] ?? ''));
                }
            }
            $body = $issueMsg !== '' ? $issueMsg : mb_substr($response->body(), 0, 300);

            return [
                'success' => false,
                'message' => 'HTTP '.$response->status().($apiStatus !== '' ? ' '.$apiStatus : '').': '.$body,
            ];
        } catch (\Throwable $e) {
            Log::warning('AmazonSpApiService: updateInventoryBySku failed', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * L30 Featured Offer % from GET_SALES_AND_TRAFFIC_REPORT (trafficByAsin.buyBoxPercentage).
     *
     * @return array{success: bool, by_asin: array<string, float>, error?: string, count?: int}
     */
    public function fetchL30BuyBoxPercentagesByAsin(): array
    {
        $accessToken = $this->getAccessToken();
        if (! $accessToken) {
            return ['success' => false, 'by_asin' => [], 'error' => 'Unable to obtain SP-API access token'];
        }

        $marketplaceId = $this->marketplaceId ?: 'ATVPDKIKX0DER';
        $end = \Illuminate\Support\Carbon::today()->copy()->subDay()->endOfDay();
        $start = $end->copy()->subDays(30)->startOfDay();

        try {
            $create = Http::withoutVerifying()
                ->timeout(45)
                ->withHeaders(['x-amz-access-token' => $accessToken])
                ->post($this->endpoint.'/reports/2021-06-30/reports', [
                    'reportType' => 'GET_SALES_AND_TRAFFIC_REPORT',
                    'marketplaceIds' => [$marketplaceId],
                    'dataStartTime' => $start->toIso8601ZuluString(),
                    'dataEndTime' => $end->toIso8601ZuluString(),
                    'reportOptions' => ['asinGranularity' => 'CHILD'],
                ]);

            $reportId = $create['reportId'] ?? null;
            if (! $reportId) {
                return [
                    'success' => false,
                    'by_asin' => [],
                    'error' => 'Failed to create GET_SALES_AND_TRAFFIC_REPORT',
                ];
            }

            $status = [];
            $processing = 'UNKNOWN';
            for ($i = 0; $i < 24; $i++) {
                sleep(15);
                $status = Http::withoutVerifying()
                    ->timeout(45)
                    ->withHeaders(['x-amz-access-token' => $accessToken])
                    ->get($this->endpoint.'/reports/2021-06-30/reports/'.$reportId)
                    ->json() ?? [];
                $processing = (string) ($status['processingStatus'] ?? 'UNKNOWN');
                if (in_array($processing, ['DONE', 'CANCELLED', 'FATAL'], true)) {
                    break;
                }
            }

            if ($processing !== 'DONE') {
                return [
                    'success' => false,
                    'by_asin' => [],
                    'error' => 'Sales & Traffic report not ready ('.$processing.')',
                ];
            }

            $documentId = $status['reportDocumentId'] ?? null;
            if (! $documentId) {
                return ['success' => false, 'by_asin' => [], 'error' => 'No report document id'];
            }

            $doc = Http::withoutVerifying()
                ->timeout(45)
                ->withHeaders(['x-amz-access-token' => $accessToken])
                ->get($this->endpoint.'/reports/2021-06-30/documents/'.$documentId)
                ->json() ?? [];

            $url = $doc['url'] ?? null;
            if (! $url) {
                return ['success' => false, 'by_asin' => [], 'error' => 'No report document URL'];
            }

            $bin = Http::withoutVerifying()->timeout(120)->get($url)->body();
            $compression = strtoupper((string) ($doc['compressionAlgorithm'] ?? 'GZIP'));
            if ($compression === 'GZIP' && $bin !== '') {
                $decoded = @gzdecode($bin);
                $bin = $decoded !== false ? $decoded : $bin;
            }

            $payload = json_decode($bin, true);
            if (! is_array($payload)) {
                $firstLine = explode("\n", trim((string) $bin), 2)[0] ?? '';
                $payload = json_decode($firstLine, true);
            }
            $rows = is_array($payload) ? ($payload['salesAndTrafficByAsin'] ?? []) : [];
            if (! is_array($rows)) {
                return ['success' => false, 'by_asin' => [], 'error' => 'Empty salesAndTrafficByAsin'];
            }

            $byAsin = [];
            foreach ($rows as $asinData) {
                if (! is_array($asinData)) {
                    continue;
                }
                $asin = strtoupper(trim((string) ($asinData['childAsin'] ?? '')));
                $pct = AmazonDatasheet::normalizeBuyBoxPercentage(
                    $asinData['trafficByAsin']['buyBoxPercentage'] ?? null
                );
                if ($asin === '' || $pct === null) {
                    continue;
                }
                $byAsin[$asin] = $pct;
            }

            return ['success' => true, 'by_asin' => $byAsin, 'count' => count($byAsin)];
        } catch (\Throwable $e) {
            Log::error('Amazon fetchL30BuyBoxPercentagesByAsin failed', [
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'by_asin' => [], 'error' => $e->getMessage()];
        }
    }
}
