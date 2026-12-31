<?php

namespace App\Services;

use App\Models\ProductStockMapping;
use App\Services\Concerns\ResolvesBulletPointIdentifier;
use App\Services\Support\Concerns\ResolvesEbayListingItemId;
use App\Services\Support\DescriptionWithImagesFormatter;
use App\Services\Support\EbayDescriptionToDm2Parser;
use App\Services\Support\EbaySellInventoryListingResolver;
use App\Services\Support\EbayTradingReviseItem;
use App\Services\Support\SavesMarketplaceVideoMetrics;
use App\Services\Support\VideoMasterMarketplaceMethods;
use App\Support\Marketplace\EbaySellAccountPolicies;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use SimpleXMLElement;
use ZipArchive;

class EbayApiService
{
    use ResolvesBulletPointIdentifier;
    use ResolvesEbayListingItemId;
    use SavesMarketplaceVideoMetrics;
    use VideoMasterMarketplaceMethods;

    protected $appId;
    protected $certId;
    protected $devId;
    protected $userToken;
    protected $endpoint;
    protected $siteId;
    protected $compatLevel;

    /** @var array<string, array{token: string, expires_at: int}|null> */
    private static array $bearerMemo = [];

    public function __construct()
    {
        $this->appId       = config('services.ebay.app_id');
        $this->certId      = config('services.ebay.cert_id');
        $this->devId       = config('services.ebay.dev_id');
        $this->endpoint    = config('services.ebay.trading_api_endpoint', 'https://api.ebay.com/ws/api.dll');
        $this->siteId      = config('services.ebay.site_id', 0);
        $this->compatLevel = config('services.ebay.compat_level', '1189');
    }
    // public function generateBearerToken()
    // {
    //     // 1. If cached token exists, return it immediately
    //     if (Cache::has('ebay_bearer')) {
    //         echo "\nBearer Token in Cache";

    //         return Cache::get('ebay_bearer');
    //     }
       
    //     echo "Generating New Ebay Token";


    //     // 2. Otherwise, request new token from eBay
    //     $clientId     = env('EBAY_APP_ID');
    //     $clientSecret = env('EBAY_CERT_ID');
    //     $refreshToken = env('EBAY_REFRESH_TOKEN');

    //     $response = Http::asForm()
    //         ->withBasicAuth($clientId, $clientSecret)
    //         ->post('https://api.ebay.com/identity/v1/oauth2/token', [
    //             'grant_type'    => 'refresh_token',
    //             'refresh_token' => $refreshToken,
    //             'scope'         => 'https://api.ebay.com/oauth/api_scope/sell.analytics.readonly https://api.ebay.com/oauth/api_scope/sell.inventory',
    //         ]);

    //     if ($response->failed()) {
    //         throw new \Exception('Failed to get eBay token: ' . $response->body());
    //     }

    //     $data        = $response->json();
    //     $accessToken = $data['access_token'];
    //     $expiresIn   = $data['expires_in'] ?? 3600; // seconds, defaults to 1h

    //     // 3. Store token in cache for slightly less than expiry time
    //     Cache::put('ebay_bearer', $accessToken, now()->addSeconds($expiresIn - 60));

    //     return $accessToken;
    // }
    public function generateBearerToken()
    {
        $clientId = config('services.ebay.app_id');
        $clientSecret = config('services.ebay.cert_id');
        $refreshToken = config('services.ebay.refresh_token');

        if (empty($clientId) || empty($clientSecret) || empty($refreshToken)) {
            Log::error('eBay1 token: missing required credentials', [
                'has_client_id' => !empty($clientId),
                'has_cert_id' => !empty($clientSecret),
                'has_refresh_token' => !empty($refreshToken),
            ]);
            throw new \Exception('eBay 1 credentials not configured (app_id/cert_id/refresh_token).');
        }

        // IMPORTANT: When using refresh_token, eBay expects the original scopes to be inherited.
        // Do NOT send a `scope` parameter in the refresh-token request.

        $cacheKey = 'ebay1_bearer_token_' . md5((string) $clientId);
        $memo = self::$bearerMemo[$cacheKey] ?? null;
        if (is_array($memo) && ! empty($memo['token']) && (int) ($memo['expires_at'] ?? 0) > time() + 30) {
            return $memo['token'];
        }
        if (Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (! empty($cached)) {
                self::$bearerMemo[$cacheKey] = ['token' => $cached, 'expires_at' => time() + 300];

                return $cached;
            }
        }
        $durable = $this->readDurableBearerToken($cacheKey);
        if ($durable !== null) {
            Cache::put($cacheKey, $durable['token'], now()->addSeconds(max(60, $durable['expires_at'] - time() - 10)));
            self::$bearerMemo[$cacheKey] = $durable;

            return $durable['token'];
        }

        $response = Http::withoutVerifying()->asForm()
            ->withBasicAuth($clientId, $clientSecret)
            ->timeout(30)
            ->post('https://api.ebay.com/identity/v1/oauth2/token', [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
            ]);

        $body = (string) $response->body();
        $status = $response->status();

        if ($response->failed()) {
            $json = json_decode($body, true) ?? [];
            $error = $json['error'] ?? null;
            $errorDescription = $json['error_description'] ?? null;

            Log::error('eBay1 token generation failed', [
                'http_status' => $status,
                'error' => $error,
                'error_description' => $errorDescription,
                'scope_parameter_sent' => false,
                'full_response_body' => substr($body, 0, 2000),
            ]);

            if ($error === 'invalid_grant') {
                throw new \Exception('Refresh token expired. Please generate a new one in eBay Developer Portal.');
            }

            if ($error === 'invalid_scope') {
                throw new \Exception('eBay returned invalid_scope even though `scope` parameter was omitted. Your refresh token likely does not include required Trading API scopes; regenerate the refresh token with Trading API access.');
            }

            throw new \Exception('Failed to get eBay token: ' . ($errorDescription ?: $body));
        }

        $data = $response->json() ?? [];
        $accessToken = $data['access_token'] ?? null;
        $expiresIn = (int) ($data['expires_in'] ?? 3600);

        if (empty($accessToken)) {
            Log::error('eBay1 token generation succeeded but no access_token returned', [
                'scope_parameter_sent' => false,
                'full_response_body' => substr($body, 0, 2000),
            ]);
            throw new \Exception('No access token returned from eBay.');
        }

        $ttlSeconds = max(60, $expiresIn - 60);
        Cache::put($cacheKey, $accessToken, now()->addSeconds($ttlSeconds));
        $this->writeDurableBearerToken($cacheKey, $accessToken, time() + $ttlSeconds);
        self::$bearerMemo[$cacheKey] = ['token' => $accessToken, 'expires_at' => time() + $ttlSeconds];

        return $accessToken;
    }

    /**
     * Drop a rejected access token so the next call mints a new one from the refresh token.
     */
    public function forgetBearerToken(): void
    {
        $clientId = (string) config('services.ebay.app_id');
        $cacheKey = 'ebay1_bearer_token_'.md5($clientId);
        Cache::forget($cacheKey);
        self::$bearerMemo[$cacheKey] = null;
        $path = storage_path('app/ebay1-oauth-token.json');
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @return array{token: string, expires_at: int}|null
     */
    private function readDurableBearerToken(string $cacheKey): ?array
    {
        $path = storage_path('app/ebay1-oauth-token.json');
        if (! is_file($path)) {
            return null;
        }
        try {
            $raw = json_decode((string) file_get_contents($path), true);
        } catch (\Throwable) {
            return null;
        }
        if (! is_array($raw) || ($raw['key'] ?? '') !== $cacheKey) {
            return null;
        }
        $token = trim((string) ($raw['token'] ?? ''));
        $expiresAt = (int) ($raw['expires_at'] ?? 0);
        if ($token === '' || $expiresAt <= time() + 30) {
            return null;
        }

        return ['token' => $token, 'expires_at' => $expiresAt];
    }

    private function writeDurableBearerToken(string $cacheKey, string $token, int $expiresAt): void
    {
        try {
            $path = storage_path('app/ebay1-oauth-token.json');
            $dir = dirname($path);
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            @file_put_contents($path, json_encode([
                'key' => $cacheKey,
                'token' => $token,
                'expires_at' => $expiresAt,
            ], JSON_UNESCAPED_SLASHES));
        } catch (\Throwable) {
            // Cache still holds the token for this process.
        }
    }

    /**
     * @param  list<mixed>  $errors
     */
    private function responseIsExpiredAuthToken(array $errors, string $raw = ''): bool
    {
        $blob = strtolower($raw);
        foreach ($errors as $error) {
            if (! is_array($error)) {
                continue;
            }
            $code = (string) ($error['ErrorCode'] ?? $error['code'] ?? '');
            $blob .= ' '.strtolower((string) ($error['LongMessage'] ?? ''));
            $blob .= ' '.strtolower((string) ($error['ShortMessage'] ?? ''));
            $blob .= ' '.strtolower((string) ($error['message'] ?? ''));
            $blob .= ' '.$code;
            if (in_array($code, ['931', '932', '17470', '21917053'], true)) {
                return true;
            }
        }

        return str_contains($blob, 'auth token is hard expired')
            || str_contains($blob, 'auth token is invalid')
            || str_contains($blob, 'iaf token')
            || str_contains($blob, 'token has expired')
            || str_contains($blob, 'token expired')
            || str_contains($blob, 'invalid token')
            || str_contains($blob, 'authentication token');
    }

    private function postTradingXml(array $headers, string $xmlBody)
    {
        $request = Http::withHeaders($headers)->withBody($xmlBody, 'text/xml');
        if (config('filesystems.default') === 'local') {
            $request = $request->withoutVerifying();
        }

        return $request->post($this->endpoint);
    }

    /**
     * Get item details from eBay
     */
    public string $lastGetItemError = '';

    public function getItem($itemId)
    {
        $this->lastGetItemError = '';
        try {
            $xml = new SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><GetItemRequest xmlns="urn:ebay:apis:eBLBaseComponents"/>');
            $credentials = $xml->addChild('RequesterCredentials');
            
            $authToken = $this->generateBearerToken();
            $credentials->addChild('eBayAuthToken', $authToken ?? '');
            
            $xml->addChild('ItemID', $itemId);
            $xml->addChild('DetailLevel', 'ReturnAll');
            $xml->addChild('IncludeItemSpecifics', 'true');
            
            $xmlBody = $xml->asXML();
            
            $headers = [
                'X-EBAY-API-COMPATIBILITY-LEVEL' => $this->compatLevel,
                'X-EBAY-API-DEV-NAME'            => $this->devId,
                'X-EBAY-API-APP-NAME'            => $this->appId,
                'X-EBAY-API-CERT-NAME'           => $this->certId,
                'X-EBAY-API-CALL-NAME'           => 'GetItem',
                'X-EBAY-API-SITEID'              => $this->siteId,
                'Content-Type'                   => 'text/xml',
            ];
            
            $response = $this->postTradingXml($headers, $xmlBody);
            
            $body = $response->body();
            libxml_use_internal_errors(true);
            $xmlResp = simplexml_load_string($body);
            
            if ($xmlResp === false) {
                Log::warning('Failed to parse GetItem response', ['body' => $body]);
                $this->lastGetItemError = 'eBay returned an unreadable response (HTTP '.$response->status().').';
                return null;
            }

            $responseArray = json_decode(json_encode($xmlResp), true);
            $ack = $responseArray['Ack'] ?? 'Failure';

            if ($ack === 'Success' || $ack === 'Warning') {
                return $responseArray;
            }

            $errors = $responseArray['Errors'] ?? [];
            $errors = isset($errors['ShortMessage']) || isset($errors['LongMessage']) ? [$errors] : (array) $errors;
            $parts = [];
            foreach ($errors as $err) {
                if (is_array($err)) {
                    $msg = trim((string) ($err['LongMessage'] ?? $err['ShortMessage'] ?? ''));
                    $code = trim((string) ($err['ErrorCode'] ?? ''));
                    if ($msg !== '') {
                        $parts[] = $msg.($code !== '' ? ' (code '.$code.')' : '');
                    }
                }
            }
            $this->lastGetItemError = implode('; ', $parts);
            Log::warning('eBay GetItem failed', ['itemId' => $itemId, 'ack' => $ack, 'errors' => $errors]);

            return null;
        } catch (\Exception $e) {
            Log::warning('Error fetching item details', ['itemId' => $itemId, 'error' => $e->getMessage()]);
            $this->lastGetItemError = $e->getMessage();
            return null;
        }
    }

    /**
     * Move a live listing to another eBay leaf category (ReviseFixedPriceItem).
     *
     * @return array{success: bool, message: string}
     */
    public function updateCategory($itemId, $categoryId)
    {
        try {
            return EbayTradingReviseItem::reviseListingCategory(
                (string) $this->endpoint,
                (string) $this->compatLevel,
                (string) $this->devId,
                (string) $this->appId,
                (string) $this->certId,
                (string) $this->siteId,
                (string) ($this->generateBearerToken() ?? ''),
                trim((string) $itemId),
                trim((string) $categoryId),
            );
        } catch (\Throwable $e) {
            Log::error('eBay updateCategory exception', ['itemId' => $itemId, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Update listing title via ReviseItem (eBay title max 80 chars).
     *
     * @param string $itemId eBay ItemID
     * @param string $title New title (will be truncated to 80 chars)
     * @return array{success: bool, message?: string}
     */
    /**
     * Package size (inches) and weight (lb) from Dim/Wt Master.
     *
     * @return array{success: bool, message: string}
     */
    public function updateShippingPackage($itemId, float $length, float $width, float $height, float $weightLb): array
    {
        try {
            $authToken = $this->generateBearerToken();

            return EbayTradingReviseItem::reviseShippingPackage(
                (string) $this->endpoint,
                (string) $this->compatLevel,
                (string) $this->devId,
                (string) $this->appId,
                (string) $this->certId,
                (string) $this->siteId,
                (string) ($authToken ?? ''),
                trim((string) $itemId),
                $length,
                $width,
                $height,
                $weightLb,
            );
        } catch (\Throwable $e) {
            Log::error('eBay updateShippingPackage exception', ['itemId' => $itemId, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function updateTitle($itemId, $title, $sku = null)
    {
        $itemId = trim((string) $itemId);
        $title = mb_substr(trim((string) $title), 0, 80);
        $sku = trim((string) ($sku ?? ''));

        if ($itemId === '') {
            return ['success' => false, 'message' => 'Item ID is required.'];
        }
        if ($title === '') {
            Log::warning('eBay updateTitle: empty title', ['itemId' => $itemId]);

            return ['success' => false, 'message' => 'Title cannot be empty.'];
        }

        if ($sku === '' && Schema::hasTable('ebay_metrics')) {
            try {
                $sku = trim((string) (DB::table('ebay_metrics')->where('item_id', $itemId)->value('sku') ?? ''));
            } catch (\Throwable) {
                $sku = '';
            }
        }

        try {
            $authToken = $this->generateBearerToken();

            return EbayTradingReviseItem::reviseListingTitle(
                (string) $this->endpoint,
                (string) $this->compatLevel,
                (string) $this->devId,
                (string) $this->appId,
                (string) $this->certId,
                (string) $this->siteId,
                (string) ($authToken ?? ''),
                $itemId,
                $title,
                $sku,
            );
        } catch (\Throwable $e) {
            Log::error('eBay updateTitle exception', ['itemId' => $itemId, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * S PRC push. Variation listings are updated by SKU (ReviseInventoryStatus) so the
     * seller-hub current price changes without resending variation names.
     *
     * @return array{success: bool, message: string, errors?: mixed, data?: array}
     */
    public function reviseVariationPrice($itemId, $price, $sku = null): array
    {
        $skuTrim = trim((string) $sku);
        if ($skuTrim !== '') {
            $quick = $this->revisePriceBySku((string) $itemId, $skuTrim, round((float) $price, 2));
            if (! empty($quick['success'])) {
                return $quick;
            }
        }

        return $this->reviseFixedPriceItem($itemId, $price, null, $skuTrim !== '' ? $skuTrim : null);
    }

    /**
     * Price only — Quantity is omitted so available stock is left unchanged.
     *
     * @return array{success: bool, message: string, errors?: mixed, data?: array}
     */
    public function revisePriceBySku(string $itemId, string $sku, float $price): array
    {
        $itemId = trim($itemId);
        $sku = trim($sku);
        $price = round($price, 2);
        if ($itemId === '' || $sku === '' || $price <= 0) {
            return ['success' => false, 'message' => 'ItemID, SKU and a price are required.'];
        }

        try {
            $xml = new SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><ReviseInventoryStatusRequest xmlns="urn:ebay:apis:eBLBaseComponents"/>');
            $credentials = $xml->addChild('RequesterCredentials');
            $credentials->addChild('eBayAuthToken', $this->generateBearerToken() ?? '');
            $xml->addChild('ErrorLanguage', 'en_US');
            $xml->addChild('WarningLevel', 'High');

            $status = $xml->addChild('InventoryStatus');
            $status->addChild('ItemID', $itemId);
            $status->addChild('SKU', htmlspecialchars($sku, ENT_XML1 | ENT_NOQUOTES, 'UTF-8'));
            $status->addChild('StartPrice', number_format($price, 2, '.', ''));

            $headers = [
                'X-EBAY-API-COMPATIBILITY-LEVEL' => $this->compatLevel,
                'X-EBAY-API-DEV-NAME' => $this->devId,
                'X-EBAY-API-APP-NAME' => $this->appId,
                'X-EBAY-API-CERT-NAME' => $this->certId,
                'X-EBAY-API-CALL-NAME' => 'ReviseInventoryStatus',
                'X-EBAY-API-SITEID' => $this->siteId,
                'Content-Type' => 'text/xml',
            ];

            $response = Http::timeout(60)
                ->withHeaders($headers)
                ->withBody($xml->asXML(), 'text/xml')
                ->post($this->endpoint);

            $body = $response->body();
            libxml_use_internal_errors(true);
            $xmlResp = simplexml_load_string($body);
            if ($xmlResp === false) {
                return ['success' => false, 'message' => 'Invalid XML response from eBay.', 'raw' => $body];
            }

            $data = json_decode(json_encode($xmlResp), true) ?: [];
            $ack = $data['Ack'] ?? 'Failure';
            $errors = $data['Errors'] ?? [];
            if ($errors !== [] && ! isset($errors[0]) && is_array($errors)) {
                $errors = [$errors];
            }
            $ignored = null;
            if (is_array($errors)) {
                foreach ($errors as $err) {
                    if (! is_array($err)) {
                        continue;
                    }
                    $code = (string) ($err['ErrorCode'] ?? '');
                    $msg = (string) ($err['LongMessage'] ?? $err['ShortMessage'] ?? '');
                    if ($code === '21916618' || stripos($msg, 'will be ignored') !== false) {
                        $ignored = $msg !== '' ? $msg : 'eBay ignored the price update on this variation listing.';
                        break;
                    }
                }
            }
            if (($ack === 'Success' || $ack === 'Warning') && $ignored === null) {
                return [
                    'success' => true,
                    'message' => 'Item updated successfully.',
                    'data' => $data,
                ];
            }

            $messages = [];
            if (is_array($errors)) {
                foreach ($errors as $err) {
                    if (! is_array($err)) {
                        continue;
                    }
                    $messages[] = (string) ($err['LongMessage'] ?? $err['ShortMessage'] ?? '');
                }
            }

            return [
                'success' => false,
                'message' => $ignored ?? (implode('; ', array_filter($messages)) ?: 'ReviseInventoryStatus failed.'),
                'errors' => $data['Errors'] ?? [],
                'data' => $data,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function reviseFixedPriceItem($itemId, $price, $quantity = null, $sku = null, $variationSpecifics = null, $variationSpecificsSet = null, bool $allowVariationFallback = true, bool $tokenRetried = false)
    {
        // Multi-variation listings ignore item-level StartPrice (ErrorCode 21916618).
        // When a SKU is provided, revise that variation only — same as EbayThreeApiService.
        // Note: many single-SKU listings still have a SKU field; variation revise then fails with
        // ErrorCode 21916635 ("Invalid Multi-SKU item id supplied with variations") → fallback below.
        $skuTrim = trim((string) $sku);
        $isVariationListing = $skuTrim !== '';
        $itemDetails = null;

        // Only fetch GetItem for single-SKU / legacy paths (avoids rate-limit + wrong price path).
        if (! $isVariationListing) {
            $itemDetails = $this->getItem($itemId);
        }

        // Build XML body
        $xml = new SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><ReviseFixedPriceItemRequest xmlns="urn:ebay:apis:eBLBaseComponents"/>');
        $credentials = $xml->addChild('RequesterCredentials');
        
        $authToken = $this->generateBearerToken();

        $credentials->addChild('eBayAuthToken', $authToken ?? '');

        // Add ErrorLanguage and WarningLevel to help with validation
        $xml->addChild('ErrorLanguage', 'en_US');
        $xml->addChild('WarningLevel', 'High');
        $xml->addChild('DetailLevel', 'ReturnAll');

        $item = $xml->addChild('Item');
        $item->addChild('ItemID', $itemId);

        if ($isVariationListing) {
            $variations = $item->addChild('Variations');
            $variation = $variations->addChild('Variation');
            $variation->addChild('SKU', $skuTrim);
            $variation->addChild('StartPrice', $price);
            if ($quantity !== null) {
                $variation->addChild('Quantity', $quantity);
            }

            if ($variationSpecifics) {
                $vs = $variation->addChild('VariationSpecifics');
                foreach ($variationSpecifics as $name => $value) {
                    $nvl = $vs->addChild('NameValueList');
                    $nvl->addChild('Name', $name);
                    $nvl->addChild('Value', $value);
                }
            }
            if ($variationSpecificsSet) {
                $vss = $item->addChild('VariationSpecificsSet');
                foreach ($variationSpecificsSet as $name => $values) {
                    $nvl = $vss->addChild('NameValueList');
                    $nvl->addChild('Name', $name);
                    foreach ($values as $val) {
                        $nvl->addChild('Value', $val);
                    }
                }
            }
        } else {
            // Single listing — item-level price
            $item->addChild('StartPrice', $price);

            if ($quantity !== null) {
                $item->addChild('Quantity', $quantity);
            }

            // If we have item details, include required fields to pass validation
            if ($itemDetails && isset($itemDetails['Item'])) {
                $existingItem = $itemDetails['Item'];

                if (isset($existingItem['SKU']) && !empty($existingItem['SKU'])) {
                    $item->addChild('SKU', $existingItem['SKU']);
                }

                if (isset($existingItem['ListingType'])) {
                    $item->addChild('ListingType', $existingItem['ListingType']);
                }
            }

            // Legacy path: only when caller supplies both specifics sets
            if ($variationSpecifics && $variationSpecificsSet) {
                $variations = $item->addChild('Variations');
                $variation = $variations->addChild('Variation');

                if ($sku) {
                    $variation->addChild('SKU', $sku);
                }

                $variation->addChild('StartPrice', $price);
                if ($quantity !== null) {
                    $variation->addChild('Quantity', $quantity);
                }

                $vs = $variation->addChild('VariationSpecifics');
                foreach ($variationSpecifics as $name => $value) {
                    $nvl = $vs->addChild('NameValueList');
                    $nvl->addChild('Name', $name);
                    $nvl->addChild('Value', $value);
                }

                $vss = $item->addChild('VariationSpecificsSet');
                foreach ($variationSpecificsSet as $name => $values) {
                    $nvl = $vss->addChild('NameValueList');
                    $nvl->addChild('Name', $name);
                    foreach ($values as $val) {
                        $nvl->addChild('Value', $val);
                    }
                }
            }
        }

        $xmlBody = $xml->asXML();

        // Prepare headers
        $headers = [
            'X-EBAY-API-COMPATIBILITY-LEVEL' => $this->compatLevel,
            'X-EBAY-API-DEV-NAME'            => $this->devId,
            'X-EBAY-API-APP-NAME'            => $this->appId,
            'X-EBAY-API-CERT-NAME'           => $this->certId,
            'X-EBAY-API-CALL-NAME'           => 'ReviseFixedPriceItem',
            'X-EBAY-API-SITEID'              => $this->siteId,
            'Content-Type'                   => 'text/xml',
        ];

        // Send API request
        $response = $this->postTradingXml($headers, $xmlBody);

        $body = $response->body();

        // Parse XML response
        libxml_use_internal_errors(true);
        $xmlResp = simplexml_load_string($body);
        
        if ($xmlResp === false) {
            return [
                'success' => false,
                'message' => 'Invalid XML response',
                'raw' => $body,
            ];
        }

        $responseArray = json_decode(json_encode($xmlResp), true);
        $ack = $responseArray['Ack'] ?? 'Failure';

        if ($ack === 'Success' || $ack === 'Warning') {
            // Treat "item-level price ignored on variation listing" as failure (silent no-op).
            $warnErrors = $responseArray['Errors'] ?? [];
            if ($warnErrors !== [] && ! isset($warnErrors[0]) && is_array($warnErrors)) {
                $warnErrors = [$warnErrors];
            }
            if (! is_array($warnErrors)) {
                $warnErrors = [$warnErrors];
            }
            foreach ($warnErrors as $warnErr) {
                if (! is_array($warnErr)) {
                    continue;
                }
                $warnCode = (string) ($warnErr['ErrorCode'] ?? '');
                $warnMsg = (string) ($warnErr['LongMessage'] ?? $warnErr['ShortMessage'] ?? '');
                if (
                    $warnCode === '21916618'
                    || stripos($warnMsg, 'Item level start price will be ignored') !== false
                ) {
                    return [
                        'success' => false,
                        'message' => 'eBay ignored the price update because this is a multi-variation listing. Retry with the variation SKU.',
                        'errors' => [[
                            'code' => $warnCode ?: '21916618',
                            'message' => $warnMsg ?: 'Item level start price will be ignored on variation listings.',
                        ]],
                        'data' => $responseArray,
                    ];
                }
            }

            return [
                'success' => true,
                'message' => 'Item updated successfully.',
                'data' => $responseArray,
            ];
        } else {
            // Check for Lvis error (ErrorCode 21916293)
            $errors = $responseArray['Errors'] ?? [];
            $hasLvisError = false;
            
            // Handle both single error object and array of errors
            if (! is_array($errors)) {
                $errors = [$errors];
            } elseif ($errors !== [] && ! isset($errors[0])) {
                $errors = [$errors];
            }
            
            $isAccountRestricted = false;

            if (! $tokenRetried && $this->responseIsExpiredAuthToken($errors, (string) $body)) {
                Log::warning('eBay1 access token rejected — refreshing and retrying price revise', [
                    'itemId' => $itemId,
                    'sku' => $sku,
                ]);
                $this->forgetBearerToken();

                return $this->reviseFixedPriceItem(
                    $itemId,
                    $price,
                    $quantity,
                    $sku,
                    $variationSpecifics,
                    $variationSpecificsSet,
                    $allowVariationFallback,
                    true
                );
            }
            
            foreach ($errors as $error) {
                $errorCode = is_array($error) ? ($error['ErrorCode'] ?? '') : '';
                $errorMsg = is_array($error) ? ($error['LongMessage'] ?? $error['ShortMessage'] ?? '') : '';
                $errorParams = is_array($error) ? ($error['ErrorParameters'] ?? []) : [];
                
                // Extract error parameter messages
                $paramMessages = [];
                if (is_array($errorParams)) {
                    foreach ($errorParams as $param) {
                        if (is_array($param) && isset($param['Value'])) {
                            $paramValue = $param['Value'];
                            if (is_array($paramValue)) {
                                $paramValue = json_encode($paramValue);
                            }
                            $paramMessages[] = strip_tags((string) $paramValue);
                        }
                    }
                }
                $fullErrorText = $errorMsg . ' ' . implode(' ', $paramMessages);
                
                // Check for account restriction (cannot be bypassed)
                if (stripos($fullErrorText, 'account is restricted') !== false || 
                    stripos($fullErrorText, 'restrictions on your account') !== false ||
                    stripos($fullErrorText, 'embargoed country') !== false) {
                    $isAccountRestricted = true;
                    Log::warning('Account restriction detected - skipping alternative methods', [
                        'itemId' => $itemId,
                        'errorText' => substr($fullErrorText, 0, 200)
                    ]);
                    break; // Don't try alternative methods for account restrictions
                }
                
                if ($errorCode == '21916293' || strpos($errorMsg, 'Lvis') !== false) {
                    $hasLvisError = true;
                }
            }
            
            // If account is restricted, return error immediately (no point trying alternatives)
            if ($isAccountRestricted) {
                return [
                    'success' => false,
                    'errors' => $errors,
                    'data' => $responseArray,
                    'accountRestricted' => true, // Flag for controller to provide specific message
                ];
            }
            
            // If Lvis error and we have item details, try alternative approach with ReviseItem
            if ($hasLvisError && $itemDetails && isset($itemDetails['Item'])) {
                Log::info('Lvis error detected, trying alternative revision method', ['itemId' => $itemId]);
                return $this->reviseItemWithFullDetails($itemId, $price, $quantity, $itemDetails['Item']);
            }

            // Variation SKU path used on a non-variation listing (or bad variation SKU) — recover once.
            if ($allowVariationFallback && $isVariationListing) {
                $errBlob = '';
                foreach ($errors as $error) {
                    if (! is_array($error)) {
                        continue;
                    }
                    $errBlob .= ' '.strtolower((string) ($error['LongMessage'] ?? ''));
                    $errBlob .= ' '.strtolower((string) ($error['ShortMessage'] ?? ''));
                    $errBlob .= ' '.(string) ($error['ErrorCode'] ?? '');
                }
                $looksLikeBadVariationPath = str_contains($errBlob, 'not a multi-variation')
                    || str_contains($errBlob, 'not a multi-sku')
                    || str_contains($errBlob, 'invalid multi-sku')
                    || str_contains($errBlob, 'supplied with variations')
                    || str_contains($errBlob, 'variations node')
                    || str_contains($errBlob, 'does not have variations')
                    || str_contains($errBlob, '21916587')
                    || str_contains($errBlob, '21916613')
                    || str_contains($errBlob, '21916317')
                    || str_contains($errBlob, '21916635');

                if ($looksLikeBadVariationPath) {
                    $resolved = $this->resolveVariationReviseTarget($itemId, $skuTrim);
                    if ($resolved['mode'] === 'variation' && $resolved['sku'] !== '' && strcasecmp($resolved['sku'], $skuTrim) !== 0) {
                        Log::info('eBay1 variation revise failed — retrying with GetItem SKU casing', [
                            'itemId' => $itemId,
                            'requested_sku' => $skuTrim,
                            'resolved_sku' => $resolved['sku'],
                        ]);

                        return $this->reviseFixedPriceItem(
                            $itemId,
                            $price,
                            $quantity,
                            $resolved['sku'],
                            $variationSpecifics,
                            $variationSpecificsSet,
                            false
                        );
                    }

                    Log::info('eBay1 variation revise failed — retrying item-level StartPrice', [
                        'itemId' => $itemId,
                        'sku' => $skuTrim,
                        'error' => substr($errBlob, 0, 220),
                    ]);

                    return $this->reviseFixedPriceItem(
                        $itemId,
                        $price,
                        $quantity,
                        null,
                        $variationSpecifics,
                        $variationSpecificsSet,
                        false
                    );
                }
            }

            return [
                'success' => false,
                'errors' => $errors,
                'data' => $responseArray,
            ];
        }
    }

    /**
     * After 21916635 / bad variation revise: inspect listing and decide variation vs item-level.
     *
     * @return array{mode:'variation'|'item',sku:string}
     */
    private function resolveVariationReviseTarget(string $itemId, string $requestedSku): array
    {
        $details = $this->getItem($itemId);
        $item = is_array($details) ? ($details['Item'] ?? null) : null;
        if (! is_array($item)) {
            return ['mode' => 'item', 'sku' => ''];
        }

        $rawVars = $item['Variations']['Variation'] ?? null;
        if ($rawVars === null) {
            return ['mode' => 'item', 'sku' => ''];
        }
        $rows = (is_array($rawVars) && (isset($rawVars['SKU']) || isset($rawVars['StartPrice'])))
            ? [$rawVars]
            : (is_array($rawVars) ? $rawVars : []);
        if ($rows === []) {
            return ['mode' => 'item', 'sku' => ''];
        }

        $want = strtoupper(trim($requestedSku));
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sku = trim((string) ($row['SKU'] ?? ''));
            if ($sku !== '' && strtoupper($sku) === $want) {
                return ['mode' => 'variation', 'sku' => $sku];
            }
        }

        // Listing has variations but requested SKU is not among them — do not invent a match.
        return ['mode' => 'item', 'sku' => ''];
    }
    
    /**
     * Alternative revision method with full item details to bypass Lvis validation
     */
    private function reviseItemWithFullDetails($itemId, $price, $quantity, $existingItem)
    {
        try {
            Log::info('Attempting alternative revision with ReviseItem', [
                'itemId' => $itemId,
                'price' => $price,
                'hasExistingItem' => !empty($existingItem)
            ]);
            
            $xml = new SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><ReviseItemRequest xmlns="urn:ebay:apis:eBLBaseComponents"/>');
            $credentials = $xml->addChild('RequesterCredentials');
            
            $authToken = $this->generateBearerToken();
            $credentials->addChild('eBayAuthToken', $authToken ?? '');
            
            $xml->addChild('ErrorLanguage', 'en_US');
            $xml->addChild('WarningLevel', 'High');
            $xml->addChild('DetailLevel', 'ReturnAll');
            
            $item = $xml->addChild('Item');
            $item->addChild('ItemID', $itemId);
            $item->addChild('StartPrice', $price);
            
            // Include SKU if available (critical for validation)
            if (isset($existingItem['SKU']) && !empty($existingItem['SKU'])) {
                $item->addChild('SKU', $existingItem['SKU']);
                Log::debug('Including SKU in revision', ['sku' => $existingItem['SKU']]);
            }
            
            // Include ListingType
            if (isset($existingItem['ListingType'])) {
                $item->addChild('ListingType', $existingItem['ListingType']);
            }
            
            // Include Condition if available (sometimes required)
            if (isset($existingItem['ConditionID'])) {
                $condition = $item->addChild('ConditionID', $existingItem['ConditionID']);
                if (isset($existingItem['ConditionDescription'])) {
                    $item->addChild('ConditionDescription', $existingItem['ConditionDescription']);
                }
            }
            
            // Include Country if available
            if (isset($existingItem['Country'])) {
                $item->addChild('Country', $existingItem['Country']);
            }
            
            // Include Currency if available
            if (isset($existingItem['Currency'])) {
                $item->addChild('Currency', $existingItem['Currency']);
            }
            
            if ($quantity !== null) {
                $item->addChild('Quantity', $quantity);
            }
            
            $xmlBody = $xml->asXML();
            
            $headers = [
                'X-EBAY-API-COMPATIBILITY-LEVEL' => $this->compatLevel,
                'X-EBAY-API-DEV-NAME'            => $this->devId,
                'X-EBAY-API-APP-NAME'            => $this->appId,
                'X-EBAY-API-CERT-NAME'           => $this->certId,
                'X-EBAY-API-CALL-NAME'           => 'ReviseItem',
                'X-EBAY-API-SITEID'              => $this->siteId,
                'Content-Type'                   => 'text/xml',
            ];
            
            $response = $this->postTradingXml($headers, $xmlBody);
            
            $body = $response->body();
            libxml_use_internal_errors(true);
            $xmlResp = simplexml_load_string($body);
            
            if ($xmlResp === false) {
                return [
                    'success' => false,
                    'message' => 'Invalid XML response',
                    'raw' => $body,
                ];
            }
            
            $responseArray = json_decode(json_encode($xmlResp), true);
            $ack = $responseArray['Ack'] ?? 'Failure';
            
            if ($ack === 'Success' || $ack === 'Warning') {
                Log::info('Alternative revision method succeeded', [
                    'itemId' => $itemId,
                    'price' => $price,
                    'ack' => $ack
                ]);
                return [
                    'success' => true,
                    'message' => 'Item updated successfully (alternative method).',
                    'data' => $responseArray,
                ];
            } else {
                $errors = $responseArray['Errors'] ?? [];
                if (!is_array($errors)) {
                    $errors = [$errors];
                }
                
                Log::warning('Alternative revision method also failed', [
                    'itemId' => $itemId,
                    'price' => $price,
                    'ack' => $ack,
                    'errors' => $errors,
                    'responseBody' => substr($body, 0, 500) // Log first 500 chars for debugging
                ]);
                
                // Try one more time with minimal ReviseItem (just ItemID and StartPrice)
                Log::info('Attempting minimal ReviseItem as final fallback', ['itemId' => $itemId]);
                return $this->reviseItemMinimal($itemId, $price);
            }
        } catch (\Exception $e) {
            Log::error('Exception in reviseItemWithFullDetails', [
                'itemId' => $itemId,
                'error' => $e->getMessage()
            ]);
            // Try minimal approach as last resort
            return $this->reviseItemMinimal($itemId, $price);
        }
    }
    
    /**
     * Minimal ReviseItem - absolute last resort with only ItemID and StartPrice
     */
    private function reviseItemMinimal($itemId, $price)
    {
        try {
            Log::info('Attempting minimal ReviseItem (final fallback)', [
                'itemId' => $itemId,
                'price' => $price
            ]);
            
            $xml = new SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><ReviseItemRequest xmlns="urn:ebay:apis:eBLBaseComponents"/>');
            $credentials = $xml->addChild('RequesterCredentials');
            
            $authToken = $this->generateBearerToken();
            $credentials->addChild('eBayAuthToken', $authToken ?? '');
            
            $xml->addChild('ErrorLanguage', 'en_US');
            $xml->addChild('WarningLevel', 'High');
            
            $item = $xml->addChild('Item');
            $item->addChild('ItemID', $itemId);
            $item->addChild('StartPrice', $price);
            
            $xmlBody = $xml->asXML();
            
            $headers = [
                'X-EBAY-API-COMPATIBILITY-LEVEL' => $this->compatLevel,
                'X-EBAY-API-DEV-NAME'            => $this->devId,
                'X-EBAY-API-APP-NAME'            => $this->appId,
                'X-EBAY-API-CERT-NAME'           => $this->certId,
                'X-EBAY-API-CALL-NAME'           => 'ReviseItem',
                'X-EBAY-API-SITEID'              => $this->siteId,
                'Content-Type'                   => 'text/xml',
            ];
            
            $response = $this->postTradingXml($headers, $xmlBody);
            
            $body = $response->body();
            libxml_use_internal_errors(true);
            $xmlResp = simplexml_load_string($body);
            
            if ($xmlResp === false) {
                Log::error('Minimal ReviseItem: Invalid XML response', ['body' => substr($body, 0, 500)]);
                return [
                    'success' => false,
                    'message' => 'Invalid XML response',
                    'raw' => $body,
                ];
            }
            
            $responseArray = json_decode(json_encode($xmlResp), true);
            $ack = $responseArray['Ack'] ?? 'Failure';
            
            if ($ack === 'Success' || $ack === 'Warning') {
                Log::info('Minimal ReviseItem succeeded', ['itemId' => $itemId, 'price' => $price]);
                return [
                    'success' => true,
                    'message' => 'Item updated successfully (minimal method).',
                    'data' => $responseArray,
                ];
            } else {
                $errors = $responseArray['Errors'] ?? [];
                if (!is_array($errors)) {
                    $errors = [$errors];
                }
                
                Log::error('Minimal ReviseItem also failed - all methods exhausted', [
                    'itemId' => $itemId,
                    'price' => $price,
                    'ack' => $ack,
                    'errors' => $errors
                ]);
                
                return [
                    'success' => false,
                    'errors' => $errors,
                    'data' => $responseArray,
                ];
            }
        } catch (\Exception $e) {
            Log::error('Exception in reviseItemMinimal', [
                'itemId' => $itemId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return [
                'success' => false,
                'errors' => [['code' => 'Exception', 'message' => $e->getMessage()]],
            ];
        }
    }

    private function generateEbayToken(): ?string
    {
        // Backwards-compatible wrapper: keep a single token method + scope.
        return $this->generateBearerToken();
    }
    
// ==========================================================================
 /**
     * Check API rate limits
     */
    public function getRateLimitForAPI(String $name, String $context)
    {
        $bearerToken = $this->generateBearerToken();

        $response = Http::withHeaders([
            'Authorization' => "Bearer {$bearerToken}"
        ])
            ->get('https://api.ebay.com/developer/analytics/v1_beta/rate_limit', [
                'api_name' => $name,
                'api_context' => $context,
            ]);

        return $response->json();
    }
    public function getEbayInventory(){
        $token = $this->generateBearerToken();
         if (!$token) {
            Log::error('Failed to generate token.');
            return;
        }
        $listingData = $this->fetchAndParseReport('LMS_ACTIVE_INVENTORY_REPORT', null, $token);
        foreach ($listingData as $sku => $data) {
        $sku = $data['sku'] ?? null;
        $quantity = $data['quantity'];
        
            ProductStockMapping::updateOrCreate(
                ['sku' => $sku],
                ['inventory_ebay1'=>$quantity,]
            );
        }
        return $listingData;

        $itemIdToSku = [];
        // foreach ($listingData as $row) {
        //     if (!empty($row['item_id']) && !empty($row['sku'])) {
        //         $itemIdToSku[$row['item_id']] = $row['sku'];
        //     }
        // }
    }

    public function fetchAndParseReport($reportType, $range, $token): array
{
    Log::info("Start Processing: $reportType");
    
    $apiUrl = 'https://api.ebay.com/sell/feed/v1/inventory_task';
    $payload = [
        'feedType' => $reportType,
        'format' => 'TSV_GZIP',
        'schemaVersion' => '1.0',
    ];

    try {
        // Create HTTP client with common settings
        $request = Http::withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Content-Type' => 'application/json',
        ])->timeout(60); // Add timeout

        // Disable SSL verification if needed (consider security implications)
        if (env('APP_ENV') === 'local' || env('APP_DEBUG') === true) {
            $request = $request->withoutVerifying();
        }

        Log::info('Sending request to eBay API');
        $response = $request->post($apiUrl, $payload);
        
        // Check if request was successful
        if (!$response->successful()) {
            Log::error("API request failed", [
                'status' => $response->status(),
                'body' => $response->body(),
                'headers' => $response->headers()
            ]);
            return [];
        }

        $location = $response->header('Location');
        Log::info('Location header', ['location' => $location]);

        if (!$location) {
            Log::error("No 'Location' header returned");
            Log::error("Response headers", ['headers' => $response->headers()]);
            return [];
        }

        // Extract task ID from URL
        $taskId = basename($location); 
        Log::info("Task ID: $taskId");

        $status = null;
        $maxAttempts = 30; // 5 minutes max waiting (30 * 10 seconds)
        $attempts = 0;

        do {
            sleep(10);
            $attempts++;
            
            Log::info("Checking task status (attempt $attempts)");
            
            $statusRequest = Http::withHeaders([
                'Authorization' => 'Bearer ' . $token,
            ])->timeout(30);

            if (env('APP_ENV') === 'local' || env('APP_DEBUG') === true) {
                $statusRequest = $statusRequest->withoutVerifying();
            }

            $statusResponse = $statusRequest->get("https://api.ebay.com/sell/feed/v1/inventory_task/{$taskId}");
            
            if (!$statusResponse->successful()) {
                Log::error("Status check failed", [
                    'status' => $statusResponse->status(),
                    'body' => $statusResponse->body()
                ]);
                continue; // Continue waiting despite temporary failures
            }

            $responseData = $statusResponse->json();
            $status = $responseData['status'] ?? 'PENDING';
            Log::info("Task Status: $status");

            // Break if max attempts reached to prevent infinite loop
            if ($attempts >= $maxAttempts) {
                Log::error("Max attempts reached. Task did not complete in time.");
                return [];
            }
        
        } while (!in_array($status, ['COMPLETED', 'COMPLETED_WITH_ERROR', 'FAILED']));

        if ($status === 'FAILED') {
            Log::error("Inventory report task failed for task ID: $taskId");
            return [];
        }

        Log::info("Task completed with status: $status");
        $data = $this->downloadAndParseEbayReport($taskId, $token);
        
        return $data;

    } catch (\Exception $e) {
        Log::error("Exception in fetchAndParseReport: " . $e->getMessage());
        return [];
    }
}

public function downloadAndParseEbayReport(string $taskId, string $token): array
{  $data = [];
    Log::info("Downloading report for task: $taskId");
    
    $baseTaskUrl = "https://api.ebay.com/sell/feed/v1/task/{$taskId}/download_result_file";
    $filePath = storage_path("app/inventory_{$taskId}");
    $zipPath = $filePath . ".zip";
    $xmlPath = $filePath . ".xml";

    try {
        $request = Http::withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->timeout(120); // Longer timeout for file download

        if (env('APP_ENV') === 'local' || env('APP_DEBUG') === true) {
            $request = $request->withoutVerifying();
        }

        Log::info("Downloading report from: $baseTaskUrl");
        $response = $request->get($baseTaskUrl);
        
        if (!$response->successful()) {
            Log::error("Download failed", [
                'status' => $response->status(),
                'body' => $response->body()
            ]);
            return [];
        }

        $content = $response->body();
        
        if (empty($content)) {
            Log::error("Empty response content");
            return [];
        }

        $magic = substr($content, 0, 2);
        Log::info("File type detection - Magic bytes: " . bin2hex($magic));

        // ZIP file: starts with "PK"
        if ($magic === "PK") {
            Log::info("Processing ZIP file");
            file_put_contents($zipPath, $content);

            $zip = new ZipArchive;
            if ($zip->open($zipPath) === TRUE) {
                $zip->extractTo(storage_path('app/'));
                $zip->close();

                // Find extracted XML file
                $extractedFiles = glob(storage_path('app/*.xml'));
                if (empty($extractedFiles)) {
                    Log::error("No XML file found in zip.");
                    @unlink($zipPath);
                    return [];
                }

                $xmlPath = $extractedFiles[0];
                $xml = simplexml_load_file($xmlPath);
                
                if (!$xml) {
                    Log::error("Failed to parse XML.");
                    @unlink($zipPath);
                    @unlink($xmlPath);
                    return [];
                }

                Log::info("Root Element: " . $xml->getName());
                Log::info("XML structure preview", json_decode(json_encode($xml), true));

              
                // Handle different XML structures
                if (isset($xml->ActiveInventoryReport->SKUDetails)) {
                    foreach ($xml->ActiveInventoryReport->SKUDetails as $item) {
                        $itemId = (string) ($item->ItemID ?? null);
                        if (!$itemId) continue;
                        
                        $data[] = [                            
                            'sku' => (string) ($item->SKU ?? ''),
                            'quantity' => (string) ($item->Quantity ?? ''),                            
                        ];

                        // Handle variations if any
                        if (!empty($item->Variations->Variation)) {
                            foreach ($item->Variations->Variation as $variation) {
                                $variationItemId = (string) ($variation->ItemID ?? $itemId);
                                if (!$variationItemId) continue;
                                
                                $data[] = [                                    
                                    'sku' => (string) ($variation->SKU ?? ''),
                                    'quantity' => (float) ($variation->Quantity ?? 0),
                                ];
                            }
                        }
                    }
                } else {
                    Log::warning("Unexpected XML structure. Trying alternative parsing.");
                    // Alternative parsing for different XML structures
                    foreach ($xml->children() as $child) {
                        if ($child->getName() === 'item' || isset($child->ItemID)) {
                            $itemId = (string) ($child->ItemID ?? null);
                            if (!$itemId) continue;
                            
                            $data[] = [
                                'item_id' => $itemId,
                                'sku' => (string) ($child->SKU ?? ''),
                                'price' => (float) ($child->Price ?? 0),
                            ];
                        }
                    }
                }

                @unlink($zipPath);
                @unlink($xmlPath);
                
                Log::info("Successfully parsed " . count($data) . " items from XML");
                Log::info('Sample parsed items:', array_slice($data, 0, 3));
                return $data;
            } else {
                Log::error("Failed to open ZIP file.");
                @unlink($zipPath);
                return [];
            }
        }

        // If not ZIP, check for GZ (GZIP compressed TSV)
        if (substr($content, 0, 2) === "\x1f\x8b") {
            Log::info("Processing GZIP compressed TSV file");
            $gzPath = $filePath . ".tsv.gz";
            $tsvPath = $filePath . ".tsv";
            
            file_put_contents($gzPath, $content);

            $gz = gzopen($gzPath, 'rb');
            if (!$gz) {
                Log::error("Failed to open GZ file");
                @unlink($gzPath);
                return [];
            }

            $tsv = fopen($tsvPath, 'wb');
            if (!$tsv) {
                Log::error("Failed to create TSV file");
                gzclose($gz);
                @unlink($gzPath);
                return [];
            }

            while (!gzeof($gz)) {
                fwrite($tsv, gzread($gz, 4096));
            }
            fclose($tsv);
            gzclose($gz);

            $lines = file($tsvPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (!$lines || count($lines) < 2) {
                Log::error("No data found in TSV file");
                @unlink($gzPath);
                @unlink($tsvPath);
                return [];
            }

            $rows = array_map(function($line) {
                return str_getcsv($line, "\t");
            }, $lines);
            
            $headers = array_shift($rows);
            $data = [];

            Log::info("TSV Headers: " . implode(', ', $headers));

            foreach ($rows as $index => $row) {
                if (count($headers) !== count($row)) {
                    Log::warning("Skipping row $index - column count mismatch");
                    continue;
                }
                
                try {
                    $item = array_combine($headers, $row);
                    $itemId = $item['itemId'] ?? $item['item_id'] ?? null;
                    
                    if (!$itemId) {
                        Log::warning("Skipping row $index - no item ID found");
                        continue;
                    }

                    $data[] = [
                        'sku' => $item['sku'] ?? $item['SKU'] ?? null,
                        'quantity' => isset($item['Quantity']) ? (float) $item['Quantity'] : null,
                    ];
                } catch (\Exception $e) {
                    Log::warning("Error processing row $index: " . $e->getMessage());
                    continue;
                }
            }

            @unlink($gzPath);
            @unlink($tsvPath);
            
            Log::info("Successfully parsed " . count($data) . " items from TSV");
            Log::info('Sample parsed items:', array_slice($data, 0, 3));
            return $data;
        }

        // Unknown content type
        Log::error("Unknown file type", [
            'first_bytes' => bin2hex(substr($content, 0, 4)),
            'taskId' => $taskId,
            'content_length' => strlen($content)
        ]);
        
        // Log first 200 chars for debugging
        Log::debug("Content preview: " . substr($content, 0, 200));
        return [];

    } catch (\Throwable $e) {
        Log::error("Exception in downloadAndParseEbayReport: " . $e->getMessage());
        Log::error("Stack trace: " . $e->getTraceAsString());
        
        // Clean up any temporary files
        $tempFiles = [
            $zipPath ?? null,
            $xmlPath ?? null,
            $gzPath ?? null,
            $tsvPath ?? null
        ];
        
        foreach ($tempFiles as $tempFile) {
            if ($tempFile && file_exists($tempFile)) {
                @unlink($tempFile);
            }
        }
        
        return [];
    }
}
    

    // =====================================================


    public function getEbayInventory3()
{
    $token = $this->generateBearerToken();
    if (!$token) {
        Log::error('Failed to generate eBay token.');
        return [];
    }

    // ✅ Correct feed type (NO "LMS_" prefix)
    $reportType = 'LMS_ACTIVE_INVENTORY_REPORT';

    Log::info("Start Processing: $reportType");

    // ✅ Fixed URL: no trailing spaces
    $apiUrl = 'https://api.ebay.com/sell/feed/v1/inventory_task';

    // ✅ Correct schema version (v3.0 as of 2024)
    $payload = [
        'feedType' => $reportType,
        'format' => 'TSV_GZIP', // You can also use 'XML' if preferred
        'schemaVersion' => '1.0'
    ];

    // Log::info('Request Payload:', [$payload]);

    $request = Http::withHeaders([
        'Authorization' => 'Bearer ' . $token,
        'Content-Type' => 'application/json',
    ]);

    if (env('FILESYSTEM_DRIVER') === 'local') {
        $request = $request->withoutVerifying();
    }

    $response = $request->post($apiUrl, $payload);
     if (!$response->successful()) {
        Log::error('Failed to create inventory task', [
            'status' => $response->status(),
            'body' => $response->body()
        ]);
        return [];
    }
    dd($response);

    if (!$response->successful()) {
        Log::error('Failed to create inventory task', [
            'status' => $response->status(),
            'body' => $response->body()
        ]);
        return [];
    }

    $location = $response->header('Location');
    Log::info('Location header:', [$location]);

    if (!$location) {
        Log::error("No 'Location' header returned. Can't extract task ID.");
        logger()->error("Missing Location header", ['headers' => $response->headers()]);
        return [];
    }

    // ✅ Extract task ID correctly
    $taskId = basename($location);
    Log::info("Task ID: $taskId");

    // Poll until task is complete
    $status = 'PENDING';
    $maxAttempts = 30; // ~5 minutes max
    $attempts = 0;

    do {
        sleep(10);
        $attempts++;

        $statusRequest = Http::withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ]);

        if (env('FILESYSTEM_DRIVER') === 'local') {
            $statusRequest = $statusRequest->withoutVerifying();
        }

        // ✅ Fixed URL: no extra spaces
        $statusResponse = $statusRequest->get("https://api.ebay.com/sell/feed/v1/inventory_task/{$taskId}");

        if (!$statusResponse->successful()) {
            Log::warning('Failed to get task status', [
                'status' => $statusResponse->status(),
                'body' => $statusResponse->body()
            ]);
            continue;
        }

        $status = $statusResponse->json('status', 'PENDING');
        Log::info("Task status: $status (attempt $attempts)");

        if ($attempts >= $maxAttempts) {
            Log::error("Max polling attempts reached for task $taskId");
            return [];
        }

    } while (!in_array($status, ['COMPLETED', 'COMPLETED_WITH_ERROR', 'FAILED']));

    if ($status === 'FAILED') {
        Log::error("Inventory report task failed.", ['taskId' => $taskId]);
        return [];
    }

    Log::info('Downloading and parsing eBay report');

    // ✅ CORRECT download URL: must use /inventory_task/, not /task/
    $downloadUrl = "https://api.ebay.com/sell/feed/v1/inventory_task/{$taskId}/download_result_file";
    $filePath = storage_path("app/inventory_{$taskId}");

    try {
        $downloadRequest = Http::withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ]);

        if (env('FILESYSTEM_DRIVER') === 'local') {
            $downloadRequest = $downloadRequest->withoutVerifying();
        }

        $downloadResponse = $downloadRequest->get($downloadUrl);

        if (!$downloadResponse->successful()) {
            Log::error('Failed to download report', [
                'status' => $downloadResponse->status(),
                'body' => $downloadResponse->body()
            ]);
            return [];
        }

        $content = $downloadResponse->body();
        $magic = substr($content, 0, 2);

        // Handle ZIP (XML) format
        if ($magic === "PK") {
            $zipPath = $filePath . ".zip";
            file_put_contents($zipPath, $content);

            $zip = new \ZipArchive;
            if ($zip->open($zipPath) === true) {
                $zip->extractTo(storage_path('app/'));
                $zip->close();

                $extractedFiles = glob(storage_path('app/*.xml'));
                if (empty($extractedFiles)) {
                    Log::error("No XML file found in ZIP.");
                    @unlink($zipPath);
                    return [];
                }

                $xmlPath = $extractedFiles[0];
                $xml = simplexml_load_file($xmlPath);
                if (!$xml) {
                    Log::error("Failed to parse XML.");
                    @unlink($zipPath);
                    @unlink($xmlPath);
                    return [];
                }

                // ✅ Handle XML namespace (critical for v3.0)
                $xml->registerXPathNamespace('ns', 'http://www.ebay.com/marketplace/sell/v1/services');
                $inventoryItems = $xml->xpath('//ns:ActiveInventory');

                $data = [];
                foreach ($inventoryItems as $item) {
                    $itemId = (string)($item->ItemID ?? '');
                    if (empty($itemId)) continue;

                    $data[] = [
                        'item_id' => $itemId,
                        'sku' => (string)($item->SKU ?? ''),
                        'price' => (float)($item->Price ?? 0),
                    ];
                }

                @unlink($zipPath);
                @unlink($xmlPath);
                Log::info("Parsed " . count($data) . " XML items.");
                return $data;
            } else {
                Log::error("Failed to open ZIP file.");
                @unlink($zipPath);
                return [];
            }
        }

        // Handle GZIP (TSV) format
        if (substr($content, 0, 12) === "\x1f\x8b") {
            $gzPath = $filePath . ".tsv.gz";
            $tsvPath = $filePath . ".tsv";
            file_put_contents($gzPath, $content);

            $gz = gzopen($gzPath, 'rb');
            $tsv = fopen($tsvPath, 'wb');
            while (!gzeof($gz)) {
                fwrite($tsv, gzread($gz, 4096));
            }
            fclose($tsv);
            gzclose($gz);

            $lines = @file($tsvPath, FILE_SKIP_EMPTY_LINES | FILE_IGNORE_NEW_LINES);
            if (!$lines || count($lines) < 2) {
                Log::error("TSV file is empty or invalid.");
                @unlink($gzPath);
                @unlink($tsvPath);
                return [];
            }

            $rows = array_map('str_getcsv', $lines, array_fill(0, count($lines), "\t"));
            $headers = array_shift($rows);
            $data = [];

            foreach ($rows as $row) {
                if (count($row) !== count($headers)) continue;
                $item = array_combine($headers, $row);
                $itemId = $item['item_id'] ?? null; // ✅ correct column name
                if (!$itemId) continue;

                $data[] = [
                    'item_id' => $itemId,
                    'sku' => $item['sku'] ?? '',
                    'price' => isset($item['price']) ? (float)$item['price'] : 0,
                ];
            }

            @unlink($gzPath);
            @unlink($tsvPath);
            Log::info("Parsed " . count($data) . " TSV items.");
            return $data;
        }

        // Unknown format
        Log::error("Unknown report file format", [
            'first_bytes_hex' => bin2hex(substr($content, 0, 8)),
            'taskId' => $taskId,
        ]);
        return [];

    } catch (\Throwable $e) {
        Log::error("Exception during report download/parsing: " . $e->getMessage(), [
            'trace' => $e->getTraceAsString()
        ]);
        return [];
    }
}

    public function getEbayInventory1(){
         $token = $this->generateBearerToken();
        if (!$token) { Log::error('Failed to generate token.'); return; }
        $reportType='LMS_ACTIVE_INVENTORY_REPORT';

        // $listingData = $this->fetchAndParseReport('LMS_ACTIVE_INVENTORY_REPORT', null, $token);
        Log::info("Start Processing: $reportType");

        $apiUrl = 'https://api.ebay.com/sell/feed/v1/inventory_task';

        $payload = ['feedType' => $reportType,'format' => 'TSV_GZIP','schemaVersion' => '1.0'];
         Log::info('Request Payload:', [$payload]);

        $request=Http::withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Content-Type' => 'application/json',
        ]);
         if (env('FILESYSTEM_DRIVER') === 'local') {$request = $request->withoutVerifying();}
        $response = $request->post($apiUrl, $payload);

        $location = $response->header('Location');
         Log::info('location', [$location]);

        if (!$location) {
            Log::error("No 'Location' header returned. Can't extract task ID.");
            logger()->error("Missing Location header", ['headers' => $response->headers()]);
            return [];
        }

        // Step 2: Extract the task ID from URL
        $taskId = basename($location); 
         Log::info("Task ID: $taskId");

         Log::info("Task/Report ID: $taskId");

        $status = null;
        $downloadUrl = null;


          do {
            sleep(10);
            $request2=Http::withHeaders([
                'Authorization' => 'Bearer ' . $token,
            ]);
            if (env('FILESYSTEM_DRIVER') === 'local') {$request2 = $request2->withoutVerifying();}
            $statusResponse = $request2->get("https://api.ebay.com/sell/feed/v1/inventory_task/{$taskId}");
        
            $status = $statusResponse['status'] ?? 'PENDING';
             Log::info("Status: $status");
        
        } while (!in_array($status, ['COMPLETED', 'COMPLETED_WITH_ERROR', 'FAILED']));
        
        if ($status === 'FAILED') {
             Log::error("Inventory report task failed.");
            return [];
        }


        info('downloadAndParseEbayReport');
        $baseTaskUrl = "https://api.ebay.com/sell/feed/v1/task/{$taskId}/download_result_file";
        $filePath = storage_path("app/inventory_{$taskId}");
        $zipPath = $filePath . ".zip";
        $xmlPath = $filePath . ".xml";

         Log::info("Downloading report from: $baseTaskUrl");

        try {
            $request3=Http::withHeaders(['Authorization' => 'Bearer ' . $token,]);

            if (env('FILESYSTEM_DRIVER') === 'local') {$request3 = $request3->withoutVerifying();}

            $response = $request3->get($baseTaskUrl);

            $content = $response->body();
            $magic = substr($content, 0, 2);

            // ZIP file: starts with "PK"
            if ($magic === "PK") {
                file_put_contents($zipPath, $content);

                $zip = new ZipArchive;
                if ($zip->open($zipPath) === TRUE) {
                    $zip->extractTo(storage_path('app/'));
                    $zip->close();

                    // Find extracted XML file
                    $extractedFiles = glob(storage_path('app/*.xml'));
                    if (empty($extractedFiles)) {
                        logger()->error("No XML file found in zip.");
                        return [];
                    }

                    $xmlPath = $extractedFiles[0];
                    $xml = simplexml_load_file($xmlPath);
                    if (!$xml) {
                        logger()->error("Failed to parse XML.");
                        return [];
                    }

                    logger()->info("Root Element: " . $xml->getName());
                    logger()->info("XML Preview", json_decode(json_encode($xml), true));

                    // Example conversion (customize based on XML structure)
                    $data = [];
                    foreach ($xml->ActiveInventoryReport->SKUDetails as $item) {
                        $itemId = (string) $item->ItemID ?? null;
                        if (!$itemId) continue;
                    
                        $data[] = [
                            'item_id' => $itemId,
                            'sku' => $item->SKU ?? '',
                            'price' => (float) ($item->Price ?? 0),
                        ];
                    
                        // Handle variations if any
                        if (!empty($item->Variations->Variation)) {
                            foreach ($item->Variations->Variation as $variation) {
                                $itemId = (string) $item->ItemID ?? null;
                                $data[] = [
                                    'item_id' => $itemId,
                                    'sku' => $variation->SKU ?? '',
                                    'price' => (float) ($variation->Price ?? 0),
                                ];
                            }
                        }
                    }

                    @unlink($zipPath);
                    @unlink($xmlPath);
                    
                     Log::info("Parsed " . count($data) . " XML items.");
                    logger()->info('Sample parsed items:', array_slice($data, 0, 5));
                    
                    return $data;
                } else {
                     Log::error("Failed to open ZIP file.");
                    return [];
                }
            }

            // If not ZIP, check for GZ
            if (substr($content, 0, 2) === "\x1f\x8b") {
                $gzPath = $filePath . ".tsv.gz";
                $tsvPath = $filePath . ".tsv";
                file_put_contents($gzPath, $content);

                $gz = gzopen($gzPath, 'rb');
                $tsv = fopen($tsvPath, 'wb');
                while (!gzeof($gz)) {
                    fwrite($tsv, gzread($gz, 4096));
                }
                fclose($tsv);
                gzclose($gz);

                $lines = file($tsvPath, FILE_SKIP_EMPTY_LINES);
                if (!$lines || count($lines) < 2) return [];

                $rows = array_map('str_getcsv', $lines, array_fill(0, count($lines), "\t"));
                $headers = array_shift($rows);
                $data = [];

                foreach ($rows as $row) {
                    if (count($headers) !== count($row)) continue;
                    $item = array_combine($headers, $row);
                    $itemId = $item['itemId'] ?? null;
                    if (!$itemId) continue;

                    $data[$itemId] = [
                        'price' => $item['price'] ?? null,
                        'sku' => $item['sku'] ?? null,
                    ];
                }

                @unlink($gzPath);
                @unlink($tsvPath);
                 Log::info("Parsed " . count($data) . " TSV items.");
                return $data;
            }

            // Unknown content
             Log::error("Unknown file type", [
                'first_bytes' => bin2hex(substr($content, 0, 4)),
                'taskId' => $taskId,
            ]);
            return [];

        } catch (\Throwable $e) {
             Log::error("Exception: " . $e->getMessage());
            return [];
        }

    }
    public function getValidTrackingRate()
{
    $accessToken = $this->generateBearerToken();
    $url = "https://api.ebay.com/sell/analytics/v1/seller_standards_profile";

    $response = Http::withToken($accessToken)
        ->withHeaders([
            'Content-Type' => 'application/json',
        ])
        ->get($url);

    if ($response->failed()) {
        return [
            'success' => false,
            'message' => 'Failed to fetch seller standards: ' . $response->body(),
        ];
    }

    $data = $response->json();

    // Get the first profile
    $profile = $data['standardsProfiles'][1] ?? null;

    if (!$profile || empty($profile['metrics'])) {
        return [
            'success' => false,
            'message' => 'Standards profile or metrics not found',
            'data' => $data,
        ];
    }
    $vtrMetric = null;
    foreach ($profile['metrics'] as $metric) {
        if (($metric['metricKey'] ?? null) === 'VALID_TRACKING_UPLOADED_WITHIN_HANDLING_RATE') {
            $vtrMetric = $metric;
            break;
        }
    }

    if (!$vtrMetric) {
        return [
            'success' => false,
            'message' => 'Valid Tracking Rate metric not found',
            'data' => $data,
        ];
    }

    return [
        'success' => true,
        'Channels' => 'Ebay1',
        'vtr' => $vtrMetric['value']['value'] ?? null,
        'numerator' => $vtrMetric['value']['numerator'] ?? null,
        'denominator' => $vtrMetric['value']['denominator'] ?? null,
        'thresholdLower' => $vtrMetric['thresholdLowerBound']['value'] ?? null,
    ];
 }

    /**
     * eBay Analytics API: the seller standards profiles (current and projected evaluation) with every metric,
     * which includes the late shipment rate. The API has the rate only; the late transactions come from the
     * Seller Hub report that is uploaded on /late-shipment-report-ebay1.
     *
     * @return array{success: bool, message?: string, profiles?: list<array<string, mixed>>}
     */
    public function getSellerStandardsProfiles(): array
    {
        try {
            $response = Http::withToken($this->generateBearerToken())
                ->acceptJson()
                ->timeout(30)
                ->get('https://api.ebay.com/sell/analytics/v1/seller_standards_profile');
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        if ($response->failed()) {
            return ['success' => false, 'message' => 'eBay said HTTP '.$response->status().': '.mb_substr($response->body(), 0, 300)];
        }

        $profiles = [];
        foreach ((array) $response->json('standardsProfiles', []) as $profile) {
            $metrics = [];
            foreach ((array) ($profile['metrics'] ?? []) as $metric) {
                $metrics[] = [
                    'key' => (string) ($metric['metricKey'] ?? ''),
                    'level' => $metric['level'] ?? null,
                    'value' => $metric['value']['value'] ?? null,
                    'numerator' => $metric['value']['numerator'] ?? null,
                    'denominator' => $metric['value']['denominator'] ?? null,
                    'lookback_start' => $metric['lookbackStartDate'] ?? null,
                    'lookback_end' => $metric['lookbackEndDate'] ?? null,
                    'threshold_lower' => $metric['thresholdLowerBound']['value'] ?? null,
                    'threshold_upper' => $metric['thresholdUpperBound']['value'] ?? null,
                ];
            }
            $profiles[] = [
                'program' => $profile['program'] ?? null,
                'cycle' => $profile['cycle']['cycleType'] ?? null,
                'evaluation_date' => $profile['cycle']['evaluationDate'] ?? null,
                'evaluation_month' => $profile['evaluationReason'] ?? null,
                'standards_level' => $profile['standardsLevel'] ?? null,
                'default' => (bool) ($profile['defaultProgram'] ?? false),
                'metrics' => $metrics,
            ];
        }

        return ['success' => true, 'profiles' => $profiles];
    }
    /**
     * Push bullet points to the visible eBay seller Description while preserving the rest of the description HTML.
     *
     * @return array{success: bool, message: string}
     */
    public function updateBulletPoints(string $identifier, string $bulletPoints): array
    {
        if (trim($identifier) === '') {
            return ['success' => false, 'message' => 'SKU (or item_id) is required.'];
        }

        $row = $this->findMetricRowBySkuOrAlternateIds('ebay_metrics', $identifier, ['item_id']);
        try {
            $token = $this->generateBearerToken();
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        $resolved = $this->resolveEbayItemIdForPush(
            'ebay_metrics',
            $identifier,
            $token,
            $this->endpoint,
            $this->tradingApiHeadersBase()
        );
        $itemId = $resolved['item_id'];
        $row = $resolved['row'] ?? $row;
        if (! $itemId) {
            return ['success' => false, 'message' => 'No eBay listing found for this SKU or item_id (check ebay_metrics or Inventory / GetSellerList).'];
        }

        $getItemResponse = $this->getItem((string) $itemId);
        if (! is_array($getItemResponse)) {
            return ['success' => false, 'message' => 'Could not fetch current eBay item before bullet update.'];
        }

        $currentDescription = $getItemResponse['Item']['Description'] ?? '';
        if (is_array($currentDescription)) {
            $currentDescription = '';
        }
        $replacementMeta = [];
        $updatedDescription = EbayTradingReviseItem::replaceFirstDescriptionBulletList((string) $currentDescription, $bulletPoints, $replacementMeta);
        $bulletCount = count(array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', trim($bulletPoints)) ?: []), fn ($line) => $line !== '')));

        Log::info('eBay1 bullet description prepared', [
            'sku_or_identifier' => $identifier,
            'item_id' => (string) $itemId,
            'strategy' => $replacementMeta['strategy'] ?? null,
            'offset' => $replacementMeta['offset'] ?? null,
            'replaced_length' => $replacementMeta['replaced_length'] ?? null,
            'removed_extra_top_list_count' => $replacementMeta['removed_extra_top_list_count'] ?? 0,
            'removed_extra_top_list_length' => $replacementMeta['removed_extra_top_list_length'] ?? 0,
            'description_offset' => $replacementMeta['description_offset'] ?? null,
            'bullet_count' => $bulletCount,
            'target_api_field' => 'Item.Description',
            'target_section' => 'top bullet block before product description',
            'seller_html_changed_for_bullet_section' => sha1((string) $currentDescription) !== sha1($updatedDescription),
            'current_seller_html_length' => strlen((string) $currentDescription),
            'updated_seller_html_length' => strlen($updatedDescription),
            'current_seller_html_sha1' => sha1((string) $currentDescription),
            'updated_seller_html_sha1' => sha1($updatedDescription),
        ]);

        $result = EbayTradingReviseItem::reviseItemDescription(
            $this->endpoint,
            $this->compatLevel,
            $this->devId,
            $this->appId,
            $this->certId,
            $this->siteId,
            $token,
            (string) $itemId,
            $updatedDescription,
            'seller description bullet section'
        );

        Log::info('eBay1 bullet description push result', [
            'sku_or_identifier' => $identifier,
            'item_id' => (string) $itemId,
            'success' => (bool) ($result['success'] ?? false),
            'message' => $result['message'] ?? null,
            'strategy' => $replacementMeta['strategy'] ?? null,
        ]);

        return $result;
    }

    /**
     * Description Master 2.0: replace listing Description HTML (full body, including rich markup).
     *
     * @return array{success: bool, message: string}
     */
    public function updateListingDescriptionRawHtml(string $identifier, string $descriptionHtml): array
    {
        $descriptionHtml = trim((string) $descriptionHtml);
        if ($descriptionHtml === '') {
            return ['success' => false, 'message' => 'Description HTML is empty.'];
        }

        if (trim($identifier) === '') {
            return ['success' => false, 'message' => 'SKU (or item_id) is required.'];
        }

        $row = $this->findMetricRowBySkuOrAlternateIds('ebay_metrics', $identifier, ['item_id']);
        $itemId = $row ? ($row->item_id ?? null) : null;
        if (! $itemId) {
            return ['success' => false, 'message' => 'Product not found in ebay_metrics (try SKU or eBay item_id).'];
        }

        try {
            $token = $this->generateBearerToken();
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        Log::info('eBay updateListingDescriptionRawHtml', [
            'sku_or_id' => $identifier,
            'item_id' => $itemId,
            'html_len' => strlen($descriptionHtml),
        ]);

        return EbayTradingReviseItem::reviseItemDescription(
            $this->endpoint,
            $this->compatLevel,
            $this->devId,
            $this->appId,
            $this->certId,
            $this->siteId,
            $token,
            (string) $itemId,
            $descriptionHtml
        );
    }

    /**
     * Update listing gallery images (PictureDetails, up to 24 URLs; must be publicly reachable by eBay).
     *
     * @param  list<string>  $imageUrls
     * @return array{success: bool, message: string}
     */
    public function updateListingImages(string $identifier, array $imageUrls): array
    {
        return $this->updateImages($identifier, $imageUrls);
    }

    /**
     * Image Master: push up to 24 image URLs and persist image_urls in ebay_metrics on success.
     *
     * @param  list<string>  $images
     * @return array{success: bool, message: string}
     */
    public function updateImages(string $identifier, array $images): array
    {
        if (trim($identifier) === '') {
            return ['success' => false, 'message' => 'SKU (or item_id) is required.'];
        }

        $images = array_slice(array_values(array_unique(array_filter(array_map('trim', $images), fn ($v) => $v !== ''))), 0, \App\Services\Support\EbayTradingReviseItem::GALLERY_MAX);
        if ($images === []) {
            return ['success' => false, 'message' => 'At least one image URL is required.'];
        }

        $row = $this->findMetricRowBySkuOrAlternateIds('ebay_metrics', $identifier, ['item_id']);
        $itemId = isset($row->item_id) && $row->item_id !== '' ? trim((string) $row->item_id) : null;

        try {
            $token = $this->generateBearerToken();
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        if (! $itemId) {
            $itemId = EbaySellInventoryListingResolver::resolveWithTradingFallback(
                $token,
                $this->endpoint,
                $this->tradingApiHeadersBase(),
                trim($identifier)
            );
        }

        if (! $itemId) {
            return ['success' => false, 'message' => 'No eBay listing found for this SKU or item_id (check ebay_metrics or Inventory / GetSellerList).'];
        }

        $res = EbayTradingReviseItem::reviseItemImages(
            $this->endpoint,
            $this->compatLevel,
            $this->devId,
            $this->appId,
            $this->certId,
            $this->siteId,
            $token,
            (string) $itemId,
            $images
        );

        if (! ($res['success'] ?? false)) {
            return $res;
        }

        $urlsForMetrics = isset($res['normalized_urls']) && is_array($res['normalized_urls'])
            ? array_values($res['normalized_urls'])
            : $images;

        $saved = $this->saveImageUrlsToMetrics('ebay_metrics', $identifier, $row, $urlsForMetrics);
        if (! $saved) {
            $res['message'] = ($res['message'] ?? 'eBay images updated.').' Metrics save failed.';
        }

        $res['normalized_urls'] = $urlsForMetrics;

        return $res;
    }

    /**
     * @param  list<string>  $videoUrls
     * @return array{success: bool, message: string}
     */
    public function updateListingVideos(string $identifier, array $videoUrls): array
    {
        return $this->updateVideos($identifier, $videoUrls);
    }

    /**
     * Video Master: push product video URL(s) via Trading API VideoDetails.
     *
     * @param  list<string>  $videos
     * @return array{success: bool, message: string, normalized_urls?: list<string>}
     */
    public function updateVideos(string $identifier, array $videos, string $mode = 'replace'): array
    {
        if (trim($identifier) === '') {
            return ['success' => false, 'message' => 'SKU (or item_id) is required.'];
        }

        $videos = array_slice(array_values(array_unique(array_filter(array_map('trim', $videos), fn ($v) => $v !== ''))), 0, 3);
        if ($videos === []) {
            return ['success' => false, 'message' => 'At least one video URL is required.'];
        }

        $row = $this->findMetricRowBySkuOrAlternateIds('ebay_metrics', $identifier, ['item_id']);
        $itemId = isset($row->item_id) && $row->item_id !== '' ? trim((string) $row->item_id) : null;

        try {
            $token = $this->generateBearerToken();
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        if (! $itemId) {
            $itemId = EbaySellInventoryListingResolver::resolveWithTradingFallback(
                $token,
                $this->endpoint,
                $this->tradingApiHeadersBase(),
                trim($identifier)
            );
        }

        if (! $itemId) {
            return ['success' => false, 'message' => 'No eBay listing found for this SKU or item_id (check ebay_metrics or Inventory / GetSellerList).'];
        }

        $res = EbayTradingReviseItem::reviseItemVideos(
            $this->endpoint,
            $this->compatLevel,
            $this->devId,
            $this->appId,
            $this->certId,
            $this->siteId,
            $token,
            (string) $itemId,
            $videos
        );

        if (! ($res['success'] ?? false)) {
            return $res;
        }

        $urlsForMetrics = isset($res['normalized_urls']) && is_array($res['normalized_urls'])
            ? array_values($res['normalized_urls'])
            : $videos;

        $sku = trim((string) ($row->sku ?? $identifier));
        $saved = $this->saveVideoUrlsToMetricsRow('ebay_metrics', $sku, $urlsForMetrics);
        if (! $saved) {
            $res['message'] = ($res['message'] ?? 'eBay video updated.').' Metrics save failed.';
        }

        $res['normalized_urls'] = $urlsForMetrics;

        return $res;
    }

    /**
     * @param  list<string>  $images
     */
    private function saveImageUrlsToMetrics(string $table, string $identifier, ?object $row, array $images): bool
    {
        try {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'sku')) {
                return false;
            }
            $payload = json_encode(array_values($images), JSON_UNESCAPED_SLASHES);
            if ($payload === false) {
                return false;
            }

            $sku = trim((string) ($row->sku ?? $identifier));
            if ($sku === '') {
                return false;
            }

            $update = [];
            if (Schema::hasColumn($table, 'image_urls')) {
                $update['image_urls'] = $payload;
            }
            if (Schema::hasColumn($table, 'image_master_json')) {
                $update['image_master_json'] = $payload;
            }
            if ($update === []) {
                return false;
            }
            if (Schema::hasColumn($table, 'updated_at')) {
                $update['updated_at'] = now();
            }

            DB::table($table)->updateOrInsert(['sku' => $sku], $update);
            if (Schema::hasColumn($table, 'created_at')) {
                DB::table($table)->where('sku', $sku)->whereNull('created_at')->update(['created_at' => now()]);
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('eBay metrics image_urls save failed', ['table' => $table, 'identifier' => $identifier, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * @return array<string, string>
     */
    private function tradingApiHeadersBase(): array
    {
        return [
            'X-EBAY-API-COMPATIBILITY-LEVEL' => $this->compatLevel,
            'X-EBAY-API-DEV-NAME' => $this->devId,
            'X-EBAY-API-APP-NAME' => $this->appId,
            'X-EBAY-API-CERT-NAME' => $this->certId,
            'X-EBAY-API-SITEID' => (string) $this->siteId,
        ];
    }

    public function getTradingEndpoint(): string
    {
        return (string) $this->endpoint;
    }

    /**
     * @return array<string, string>
     */
    public function getTradingHeadersForResolver(): array
    {
        return $this->tradingApiHeadersBase();
    }

    /**
     * @return array{endpoint: string, compatLevel: string, devId: string, appId: string, certId: string, siteId: string, authToken: string}
     */
    public function tradingReviseContext(): array
    {
        return [
            'endpoint' => (string) $this->endpoint,
            'compatLevel' => (string) $this->compatLevel,
            'devId' => (string) $this->devId,
            'appId' => (string) $this->appId,
            'certId' => (string) $this->certId,
            'siteId' => (string) $this->siteId,
            'authToken' => (string) $this->generateBearerToken(),
        ];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function updateDescription(string $identifier, string $description): array
    {
        return $this->updateProductDescription($identifier, $description);
    }

    /**
     * Long-form listing description (HTML body).
     *
     * @return array{success: bool, message: string}
     */
    public function updateProductDescription(string $identifier, string $description): array
    {
        $description = trim($description);
        if (trim($identifier) === '' || $description === '') {
            return ['success' => false, 'message' => 'SKU (or item_id) and description are required.'];
        }

        $row = $this->findMetricRowBySkuOrAlternateIds('ebay_metrics', $identifier, ['item_id']);
        $itemId = $row->item_id ?? null;
        if (! $itemId) {
            return ['success' => false, 'message' => 'Product not found in ebay_metrics (try SKU or eBay item_id).'];
        }

        try {
            $token = $this->generateBearerToken();
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        // Pictures inside the description must sit on eBay's own picture host, or they show as broken images.
        $hosted = EbayTradingReviseItem::hostDescriptionImages($description, $this->endpoint, $this->devId, $this->appId, $this->certId, $token);
        $description = $hosted['html'];

        $html = EbayTradingReviseItem::buildListingDescriptionHtml(
            $description,
            (string) $identifier,
            isset($row->sku) ? (string) $row->sku : (string) $identifier
        );

        $result = EbayTradingReviseItem::reviseItemDescription(
            $this->endpoint,
            $this->compatLevel,
            $this->devId,
            $this->appId,
            $this->certId,
            $this->siteId,
            $token,
            (string) $itemId,
            $html
        );
        if ($hosted['failed'] !== [] && is_array($result)) {
            $result['message'] = trim((string) ($result['message'] ?? '')).' These picture(s) could not be copied to eBay and may not show: '.implode('; ', array_slice($hosted['failed'], 0, 3)).'.';
        }

        return $result;
    }

    /**
     * Description Master 2.0: fetch live listing Description via Trading API GetItem, parse HTML into DM2 fields.
     *
     * @return array{
     *   success: bool,
     *   message?: string,
     *   partial?: bool,
     *   data?: array<string, mixed>
     * }
     */
    public function fetchDescriptionForSku(string $identifier): array
    {
        if (trim($identifier) === '') {
            return ['success' => false, 'message' => 'SKU is required.'];
        }

        $row = $this->findMetricRowBySkuOrAlternateIds('ebay_metrics', $identifier, ['item_id']);
        $itemId = $row && isset($row->item_id) ? trim((string) $row->item_id) : '';
        if ($itemId === '') {
            return ['success' => false, 'message' => 'Product not found in ebay_metrics (eBay item_id required).'];
        }

        $resp = null;
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $resp = $this->getItem($itemId);
            if ($resp !== null) {
                break;
            }
            if ($attempt < 3) {
                sleep([1, 2][$attempt - 1] ?? 2);
            }
        }

        if ($resp === null) {
            return ['success' => false, 'message' => 'GetItem failed for item '.$itemId.'.'];
        }

        $item = $resp['Item'] ?? null;
        if (! is_array($item)) {
            return ['success' => false, 'message' => 'Unexpected GetItem response (no Item).'];
        }

        $desc = $item['Description'] ?? '';
        if (is_array($desc)) {
            $desc = '';
        }
        $desc = html_entity_decode((string) $desc, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (trim(strip_tags($desc)) === '' && trim($desc) === '') {
            return [
                'success' => false,
                'message' => 'This listing has no description body.',
                'partial' => false,
                'data' => $this->normalizeDm2PayloadForFetch(EbayDescriptionToDm2Parser::parse('')),
            ];
        }

        $dm2 = EbayDescriptionToDm2Parser::parse($desc);
        $norm = $this->normalizeDm2PayloadForFetch($dm2);
        $empty = $this->ebayDm2PayloadMostlyEmpty($norm);

        if ($empty) {
            return [
                'success' => false,
                'message' => 'Could not extract structured content from the listing description (HTML may be non-standard).',
                'partial' => true,
                'data' => $norm,
            ];
        }

        return [
            'success' => true,
            'message' => 'eBay listing description loaded.',
            'partial' => false,
            'data' => $norm,
        ];
    }

    /**
     * Description Master: return the eBay listing's raw Description HTML (seller-facing description body)
     * for one SKU, without DM2 parsing. Read-only.
     *
     * @return array{success: bool, message: string, html?: string}
     */
    public function fetchRawDescriptionHtml(string $identifier): array
    {
        if (trim($identifier) === '') {
            return ['success' => false, 'message' => 'SKU is required.'];
        }

        $row = $this->findMetricRowBySkuOrAlternateIds('ebay_metrics', $identifier, ['item_id']);
        $itemId = $row && isset($row->item_id) ? trim((string) $row->item_id) : '';
        if ($itemId === '') {
            return ['success' => false, 'message' => 'Product not found in ebay_metrics (eBay item_id required).'];
        }

        $resp = null;
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $resp = $this->getItem($itemId);
            if ($resp !== null) {
                break;
            }
            if ($attempt < 3) {
                sleep([1, 2][$attempt - 1] ?? 2);
            }
        }

        if ($resp === null) {
            return ['success' => false, 'message' => 'GetItem failed for item '.$itemId.'.'];
        }

        $item = $resp['Item'] ?? null;
        if (! is_array($item)) {
            return ['success' => false, 'message' => 'Unexpected GetItem response (no Item).'];
        }

        $desc = $item['Description'] ?? '';
        if (is_array($desc)) {
            $desc = '';
        }
        $desc = html_entity_decode((string) $desc, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (trim($desc) === '') {
            return ['success' => false, 'message' => 'This listing has no description body.'];
        }

        return ['success' => true, 'message' => 'eBay listing description loaded.', 'html' => $desc];
    }

    /**
     * @param  array<string, mixed>  $dm2
     * @return array<string, mixed>
     */
    private function normalizeDm2PayloadForFetch(array $dm2): array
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
        ];
    }

    /**
     * @param  array<string, mixed>  $dm2
     */
    private function ebayDm2PayloadMostlyEmpty(array $dm2): bool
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

    public function isConfigured(): bool
    {
        $appId = config('services.ebay.app_id', env('EBAY_APP_ID'));
        $certId = config('services.ebay.cert_id', env('EBAY_CERT_ID'));
        $refresh = config('services.ebay.refresh_token', env('EBAY_REFRESH_TOKEN'));

        return trim((string) $appId) !== ''
            && trim((string) $certId) !== ''
            && trim((string) $refresh) !== '';
    }

    /**
     * Fast quantity (and optional price) update without GetItem.
     *
     * @return array{success: bool, message: string, data?: array, raw?: string}
     */
    public function reviseInventoryStatus(string $itemId, int $quantity, ?string $sku = null, ?float $price = null): array
    {
        $itemId = trim($itemId);
        $sku = $sku !== null ? trim($sku) : null;
        if ($itemId === '') {
            return ['success' => false, 'message' => 'ItemID is required.'];
        }

        try {
            $xml = new SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><ReviseInventoryStatusRequest xmlns="urn:ebay:apis:eBLBaseComponents"/>');
            $credentials = $xml->addChild('RequesterCredentials');
            $credentials->addChild('eBayAuthToken', $this->generateBearerToken() ?? '');
            $xml->addChild('ErrorLanguage', 'en_US');
            $xml->addChild('WarningLevel', 'High');

            $status = $xml->addChild('InventoryStatus');
            $status->addChild('ItemID', $itemId);
            if ($sku !== null && $sku !== '') {
                $status->addChild('SKU', $sku);
            }
            $status->addChild('Quantity', (string) max(0, $quantity));
            if ($price !== null && $price > 0) {
                $status->addChild('StartPrice', number_format($price, 2, '.', ''));
            }

            $headers = [
                'X-EBAY-API-COMPATIBILITY-LEVEL' => $this->compatLevel,
                'X-EBAY-API-DEV-NAME' => $this->devId,
                'X-EBAY-API-APP-NAME' => $this->appId,
                'X-EBAY-API-CERT-NAME' => $this->certId,
                'X-EBAY-API-CALL-NAME' => 'ReviseInventoryStatus',
                'X-EBAY-API-SITEID' => $this->siteId,
                'Content-Type' => 'text/xml',
            ];

            $response = Http::timeout(60)
                ->withHeaders($headers)
                ->withBody($xml->asXML(), 'text/xml')
                ->post($this->endpoint);

            $body = $response->body();
            libxml_use_internal_errors(true);
            $xmlResp = simplexml_load_string($body);
            if ($xmlResp === false) {
                Log::warning('eBay1 ReviseInventoryStatus: invalid XML', [
                    'itemId' => $itemId,
                    'sku' => $sku,
                    'status' => $response->status(),
                    'body' => substr($body, 0, 1000),
                ]);

                return ['success' => false, 'message' => 'Invalid XML response from eBay.', 'raw' => $body];
            }

            $data = json_decode(json_encode($xmlResp), true) ?: [];
            $ack = $data['Ack'] ?? 'Failure';
            $errBlob = json_encode($data['Errors'] ?? []);
            if ($this->listingLooksEnded($errBlob) || $this->listingLooksEnded((string) ($data['Errors']['LongMessage'] ?? ''))) {
                $msg = $this->flattenEbayErrors($data);

                return ['success' => false, 'ended' => true, 'message' => $msg ?: 'Listing ended.', 'data' => $data];
            }

            if ($ack === 'Success' || $ack === 'Warning') {
                $returnedQty = $this->extractReturnedInventoryQuantity($data);

                return [
                    'success' => true,
                    'quantity_confirmed' => $returnedQty === null || $returnedQty === $quantity,
                    'returned_qty' => $returnedQty,
                    'message' => 'Inventory updated.',
                    'data' => $data,
                ];
            }

            $msg = $this->flattenEbayErrors($data) ?: 'ReviseInventoryStatus failed.';

            Log::warning('eBay1 ReviseInventoryStatus failed', [
                'itemId' => $itemId,
                'sku' => $sku,
                'qty' => $quantity,
                'ack' => $ack,
                'message' => $msg,
            ]);

            return [
                'success' => false,
                'ended' => $this->listingLooksEnded($msg),
                'message' => $msg,
                'data' => $data,
            ];
        } catch (\Throwable $e) {
            Log::warning('eBay1 ReviseInventoryStatus exception', [
                'itemId' => $itemId,
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Up to 4 inventory rows per Trading API call (eBay ReviseInventoryStatus max).
     *
     * @param  list<array{item_id: string, sku?: string|null, quantity: int, price?: float|null}>  $items
     * @return array{success: bool, message: string, data?: array, ended?: bool, raw?: string}
     */
    public function reviseInventoryStatusMany(array $items): array
    {
        $rows = [];
        foreach (array_slice(array_values($items), 0, 4) as $item) {
            $itemId = trim((string) ($item['item_id'] ?? ''));
            if ($itemId === '') {
                continue;
            }
            $rows[] = [
                'item_id' => $itemId,
                'sku' => trim((string) ($item['sku'] ?? '')),
                'quantity' => max(0, (int) ($item['quantity'] ?? 0)),
                'price' => isset($item['price']) && is_numeric($item['price']) && (float) $item['price'] > 0
                    ? (float) $item['price']
                    : null,
            ];
        }
        if ($rows === []) {
            return ['success' => false, 'message' => 'No inventory rows to revise.'];
        }
        if (count($rows) === 1) {
            $one = $rows[0];

            return $this->reviseInventoryStatus(
                $one['item_id'],
                $one['quantity'],
                $one['sku'] !== '' ? $one['sku'] : null,
                $one['price']
            );
        }

        try {
            $xml = new SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><ReviseInventoryStatusRequest xmlns="urn:ebay:apis:eBLBaseComponents"/>');
            $credentials = $xml->addChild('RequesterCredentials');
            $credentials->addChild('eBayAuthToken', $this->generateBearerToken() ?? '');
            $xml->addChild('ErrorLanguage', 'en_US');
            $xml->addChild('WarningLevel', 'High');
            foreach ($rows as $row) {
                $status = $xml->addChild('InventoryStatus');
                $status->addChild('ItemID', $row['item_id']);
                if ($row['sku'] !== '') {
                    $status->addChild('SKU', $row['sku']);
                }
                $status->addChild('Quantity', (string) $row['quantity']);
                if ($row['price'] !== null) {
                    $status->addChild('StartPrice', number_format($row['price'], 2, '.', ''));
                }
            }

            $headers = [
                'X-EBAY-API-COMPATIBILITY-LEVEL' => $this->compatLevel,
                'X-EBAY-API-DEV-NAME' => $this->devId,
                'X-EBAY-API-APP-NAME' => $this->appId,
                'X-EBAY-API-CERT-NAME' => $this->certId,
                'X-EBAY-API-CALL-NAME' => 'ReviseInventoryStatus',
                'X-EBAY-API-SITEID' => $this->siteId,
                'Content-Type' => 'text/xml',
            ];

            $response = Http::timeout(60)
                ->withHeaders($headers)
                ->withBody($xml->asXML(), 'text/xml')
                ->post($this->endpoint);

            $body = $response->body();
            libxml_use_internal_errors(true);
            $xmlResp = simplexml_load_string($body);
            if ($xmlResp === false) {
                return ['success' => false, 'message' => 'Invalid XML response from eBay.', 'raw' => $body];
            }

            $data = json_decode(json_encode($xmlResp), true) ?: [];
            $ack = $data['Ack'] ?? 'Failure';
            $msg = $this->flattenEbayErrors($data);
            if ($ack === 'Success' || $ack === 'Warning') {
                return [
                    'success' => true,
                    'quantity_confirmed' => true,
                    'message' => 'Inventory updated.',
                    'data' => $data,
                ];
            }

            return [
                'success' => false,
                'ended' => $this->listingLooksEnded($msg),
                'message' => $msg !== '' ? $msg : 'ReviseInventoryStatus failed.',
                'data' => $data,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Qty-only variation revise (no StartPrice) when ReviseInventoryStatus is a no-op.
     *
     * @return array{success: bool, message: string, data?: array, ended?: bool}
     */
    public function reviseVariationQuantity(string $itemId, string $sku, int $quantity): array
    {
        $itemId = trim($itemId);
        $sku = trim($sku);
        if ($itemId === '' || $sku === '') {
            return ['success' => false, 'message' => 'ItemID and SKU are required.'];
        }

        try {
            $xml = new SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><ReviseFixedPriceItemRequest xmlns="urn:ebay:apis:eBLBaseComponents"/>');
            $credentials = $xml->addChild('RequesterCredentials');
            $credentials->addChild('eBayAuthToken', $this->generateBearerToken() ?? '');
            $xml->addChild('ErrorLanguage', 'en_US');
            $xml->addChild('WarningLevel', 'High');

            $item = $xml->addChild('Item');
            $item->addChild('ItemID', $itemId);
            $variations = $item->addChild('Variations');
            $variation = $variations->addChild('Variation');
            $variation->addChild('SKU', $sku);
            $variation->addChild('Quantity', (string) max(0, $quantity));

            $headers = [
                'X-EBAY-API-COMPATIBILITY-LEVEL' => $this->compatLevel,
                'X-EBAY-API-DEV-NAME' => $this->devId,
                'X-EBAY-API-APP-NAME' => $this->appId,
                'X-EBAY-API-CERT-NAME' => $this->certId,
                'X-EBAY-API-CALL-NAME' => 'ReviseFixedPriceItem',
                'X-EBAY-API-SITEID' => $this->siteId,
                'Content-Type' => 'text/xml',
            ];

            $response = Http::timeout(60)
                ->withHeaders($headers)
                ->withBody($xml->asXML(), 'text/xml')
                ->post($this->endpoint);

            $body = $response->body();
            libxml_use_internal_errors(true);
            $xmlResp = simplexml_load_string($body);
            if ($xmlResp === false) {
                return ['success' => false, 'message' => 'Invalid XML response from eBay.', 'raw' => $body];
            }

            $data = json_decode(json_encode($xmlResp), true) ?: [];
            $ack = $data['Ack'] ?? 'Failure';
            $msg = $this->flattenEbayErrors($data);
            $errors = isset($data['Errors'][0]) ? $data['Errors'] : (isset($data['Errors']) && is_array($data['Errors']) ? [$data['Errors']] : []);
            if ($ack === 'Success' || $ack === 'Warning') {
                if ($this->ebayErrorLooksLikeNonVariationListing($errors, $msg)) {
                    return $this->reviseItemQuantity($itemId, $quantity);
                }

                return ['success' => true, 'message' => 'Variation quantity updated.', 'data' => $data];
            }

            if ($this->ebayErrorLooksLikeNonVariationListing($errors, $msg)
                || str_contains(strtolower($msg), '21916587')) {
                return $this->reviseItemQuantity($itemId, $quantity);
            }

            return [
                'success' => false,
                'ended' => $this->listingLooksEnded($msg),
                'message' => $msg ?: 'ReviseFixedPriceItem quantity failed.',
                'data' => $data,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Qty-only item revise when ReviseInventoryStatus is capped (error 518)
     * or the listing is single-SKU (no VariationSpecifics).
     *
     * @return array{success: bool, message: string, data?: array, ended?: bool, raw?: string}
     */
    public function reviseItemQuantity(string $itemId, int $quantity): array
    {
        $itemId = trim($itemId);
        if ($itemId === '') {
            return ['success' => false, 'message' => 'ItemID is required.'];
        }

        try {
            $xml = new SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><ReviseFixedPriceItemRequest xmlns="urn:ebay:apis:eBLBaseComponents"/>');
            $credentials = $xml->addChild('RequesterCredentials');
            $credentials->addChild('eBayAuthToken', $this->generateBearerToken() ?? '');
            $xml->addChild('ErrorLanguage', 'en_US');
            $xml->addChild('WarningLevel', 'High');

            $item = $xml->addChild('Item');
            $item->addChild('ItemID', $itemId);
            $item->addChild('Quantity', (string) max(0, $quantity));

            $headers = [
                'X-EBAY-API-COMPATIBILITY-LEVEL' => $this->compatLevel,
                'X-EBAY-API-DEV-NAME' => $this->devId,
                'X-EBAY-API-APP-NAME' => $this->appId,
                'X-EBAY-API-CERT-NAME' => $this->certId,
                'X-EBAY-API-CALL-NAME' => 'ReviseFixedPriceItem',
                'X-EBAY-API-SITEID' => $this->siteId,
                'Content-Type' => 'text/xml',
            ];

            $response = Http::timeout(60)
                ->withHeaders($headers)
                ->withBody($xml->asXML(), 'text/xml')
                ->post($this->endpoint);

            $body = $response->body();
            libxml_use_internal_errors(true);
            $xmlResp = simplexml_load_string($body);
            if ($xmlResp === false) {
                return ['success' => false, 'message' => 'Invalid XML response from eBay.', 'raw' => $body];
            }

            $data = json_decode(json_encode($xmlResp), true) ?: [];
            $ack = $data['Ack'] ?? 'Failure';
            $msg = $this->flattenEbayErrors($data);
            if ($ack === 'Success' || $ack === 'Warning') {
                return ['success' => true, 'message' => 'Item quantity updated.', 'data' => $data];
            }

            return [
                'success' => false,
                'ended' => $this->listingLooksEnded($msg),
                'message' => $msg !== '' ? $msg : 'ReviseFixedPriceItem quantity failed.',
                'data' => $data,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function listingLooksEnded(?string $message): bool
    {
        $blob = strtolower((string) $message);
        if ($blob === '') {
            return false;
        }

        return str_contains($blob, 'this item cannot be accessed')
            || str_contains($blob, 'listing has been ended')
            || str_contains($blob, 'auction has been closed')
            || str_contains($blob, 'ended')
            || str_contains($blob, 'completed')
            || str_contains($blob, 'errorcode>17')
            || str_contains($blob, '"17"')
            || str_contains($blob, '21916250')
            || str_contains($blob, 'error 291')
            || str_contains($blob, '#291');
    }

    /**
     * @return array{success: bool, message: string, sample_item_id?: string|null}
     */
    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Configure EBAY_APP_ID, EBAY_CERT_ID, and EBAY_REFRESH_TOKEN in .env.',
            ];
        }

        try {
            $token = $this->generateBearerToken();
            if (empty($token)) {
                return ['success' => false, 'message' => 'Failed to generate eBay 1 bearer token.'];
            }

            $itemId = null;
            if (Schema::hasTable('ebay_metrics')) {
                $itemId = DB::table('ebay_metrics')
                    ->whereNotNull('item_id')
                    ->where('item_id', '!=', '')
                    ->whereColumn('item_id', '!=', 'sku')
                    ->value('item_id');
            }

            if ($itemId) {
                $item = $this->getItem((string) $itemId);
                $ok = is_array($item) && (isset($item['Item']) || (($item['Ack'] ?? '') === 'Success'));

                return [
                    'success' => (bool) $ok,
                    'message' => $ok
                        ? 'Connected. Trading API GetItem succeeded for item '.$itemId.'.'
                        : 'Token OK but GetItem failed for sample item '.$itemId.'.',
                    'sample_item_id' => (string) $itemId,
                ];
            }

            return [
                'success' => true,
                'message' => 'Connected. Bearer token generated (no sample item_id in ebay_metrics yet).',
                'sample_item_id' => null,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Connection test failed: '.$e->getMessage()];
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function flattenEbayErrors(array $data): string
    {
        $errors = $data['Errors'] ?? [];
        $errors = is_array($errors) ? $errors : [$errors];
        if ($errors !== [] && ! isset($errors[0]) && isset($errors['ShortMessage'])) {
            $errors = [$errors];
        }
        $messages = [];
        foreach ($errors as $err) {
            $messages[] = $this->parseEbayError(is_array($err) ? $err : ['ShortMessage' => (string) $err]);
        }

        return implode('; ', array_filter($messages));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function extractReturnedInventoryQuantity(array $data): ?int
    {
        $status = $data['InventoryStatus'] ?? null;
        if (! is_array($status)) {
            return null;
        }
        if (isset($status['Quantity'])) {
            return (int) $status['Quantity'];
        }
        if (isset($status[0]['Quantity'])) {
            return (int) $status[0]['Quantity'];
        }

        return null;
    }

    /**
     * @param  list<mixed>  $errors
     */
    private function ebayErrorLooksLikeNonVariationListing(array $errors, string $message): bool
    {
        $blob = strtolower($message);
        foreach ($errors as $err) {
            if (! is_array($err)) {
                continue;
            }
            $blob .= ' '.strtolower((string) ($err['LongMessage'] ?? ''));
            $blob .= ' '.strtolower((string) ($err['ShortMessage'] ?? ''));
            $blob .= ' '.(string) ($err['ErrorCode'] ?? '');
        }

        return str_contains($blob, 'not a multi-variation')
            || str_contains($blob, 'not a multi-sku')
            || str_contains($blob, 'invalid multi-sku')
            || str_contains($blob, 'supplied with variations')
            || str_contains($blob, 'variations node')
            || str_contains($blob, 'does not have variations')
            || str_contains($blob, '21916587')
            || str_contains($blob, '21916613')
            || str_contains($blob, '21916317')
            || str_contains($blob, '21916635');
    }

    /**
     * Parse eBay API errors into a clear message (LongMessage, ShortMessage, ErrorCode, ErrorParameters).
     */
    private function parseEbayError(array $error): string
    {
        $long = $error['LongMessage'] ?? null;
        $short = $error['ShortMessage'] ?? null;
        $code = $error['ErrorCode'] ?? null;
        $params = $error['ErrorParameters'] ?? [];
        $parts = [];
        if ($long && $long !== $short) {
            $parts[] = $long;
        } elseif ($short) {
            $parts[] = $short;
        }
        if ($code) {
            $parts[] = "(eBay code: {$code})";
        }
        if (is_array($params)) {
            foreach ($params as $p) {
                if (is_array($p) && isset($p['Value'])) {
                    $val = is_string($p['Value']) ? strip_tags($p['Value']) : json_encode($p['Value']);
                    if (trim($val) !== '') {
                        $parts[] = $val;
                    }
                }
            }
        }

        return implode(' ', array_filter($parts)) ?: 'Unknown eBay API error';
    }

    /**
     * @return array{
     *   success: bool,
     *   shipping: list<array{id: string, name: string}>,
     *   payment: list<array{id: string, name: string}>,
     *   return: list<array{id: string, name: string}>,
     *   message?: string
     * }
     */
    public function getBusinessPolicies(string $marketplaceId = 'EBAY_US'): array
    {
        return EbaySellAccountPolicies::list($this->generateBearerToken(), $marketplaceId);
    }

    /**
     * @return array{shipping: string, payment: string, return: string}
     */
    public function policyIds(): array
    {
        return EbaySellAccountPolicies::resolveValid(
            $this->generateBearerToken(),
            EbaySellAccountPolicies::defaultsForChannel('ebay')
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{shipping: string, payment: string, return: string}
     */
    public function policyIdsForPayload(array $payload): array
    {
        return EbaySellAccountPolicies::resolveValid(
            $this->generateBearerToken(),
            EbaySellAccountPolicies::defaultsForChannel('ebay'),
            [
                'shipping' => $payload['shipping_policy_id'] ?? '',
                'payment' => $payload['payment_policy_id'] ?? '',
                'return' => $payload['return_policy_id'] ?? '',
            ]
        );
    }
}
