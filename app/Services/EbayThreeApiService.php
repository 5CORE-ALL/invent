<?php

namespace App\Services;

use App\Models\Ebay3Metric;
use App\Services\Concerns\ResolvesBulletPointIdentifier;
use App\Services\Support\DescriptionWithImagesFormatter;
use App\Services\Support\Concerns\ResolvesEbayListingItemId;
use App\Services\Support\EbaySellInventoryListingResolver;
use App\Services\MarketplaceManager\Ebay2InventorySyncService;
use App\Services\MarketplaceManager\EbayLiveListingMapper;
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

class EbayThreeApiService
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

    public function __construct()
    {
        $this->appId       = env('EBAY_3_APP_ID');
        $this->certId      = env('EBAY_3_CERT_ID');
        $this->devId       = env('EBAY_3_DEV_ID');
        $this->endpoint    = env('EBAY_TRADING_API_ENDPOINT', 'https://api.ebay.com/ws/api.dll');
        $this->siteId      = env('EBAY_SITE_ID', 0); // US = 0
        $this->compatLevel = env('EBAY_COMPAT_LEVEL', '1189');
    }
    /**
     * Generate OAuth bearer token for Trading API (GetItem, ReviseItem).
     * Uses only the base Trading API scope - required for ReviseItem; other scopes
     * can cause "The requested scope is invalid" if not granted to the app keyset.
     */
    public function generateBearerToken()
    {
        // Use config() with env() fallback so this works whether or not config is cached.
        $clientId     = config('services.ebay3.app_id', env('EBAY_3_APP_ID'));
        $clientSecret = config('services.ebay3.cert_id', env('EBAY_3_CERT_ID'));
        $refreshToken = config('services.ebay3.refresh_token', env('EBAY_3_REFRESH_TOKEN'));

        if (empty($refreshToken)) {
            Log::error('eBay3 token: EBAY_3_REFRESH_TOKEN is not configured');
            throw new \Exception('eBay 3 refresh token is not configured. Check EBAY_3_REFRESH_TOKEN.');
        }

        if (empty($clientId) || empty($clientSecret)) {
            Log::error('eBay3 token: missing required credentials', [
                'has_client_id' => !empty($clientId),
                'has_cert_id' => !empty($clientSecret),
                'has_refresh_token' => !empty($refreshToken),
            ]);
            throw new \Exception('eBay 3 credentials not configured (app_id/cert_id/refresh_token).');
        }

        $cacheKey = 'ebay3_bearer_token_' . md5((string) $clientId);
        if (Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (!empty($cached)) {
                return $cached;
            }
        }

        try {
            $response = Http::withoutVerifying()->asForm()
                ->withBasicAuth($clientId, $clientSecret)
                ->timeout(30)
                ->post('https://api.ebay.com/identity/v1/oauth2/token', [
                    'grant_type'    => 'refresh_token',
                    'refresh_token' => $refreshToken,
                    // IMPORTANT: When using refresh_token, omit `scope` so eBay inherits
                    // the scopes originally granted with the refresh token.
                ]);

            $body   = $response->body();
            $status = $response->status();

            if ($response->failed()) {
                $json = is_string($body) ? json_decode($body, true) : [];
                $errorCode        = $json['error'] ?? null;
                $errorDescription = $json['error_description'] ?? null;
                Log::error('eBay3 token generation failed', [
                    'http_status'     => $status,
                    'ebay_error'      => $errorCode,
                    'ebay_description' => $errorDescription,
                    'full_response'   => $body,
                    'client_id_prefix' => substr($clientId ?? '', 0, 8) . '...',
                    'scope_parameter_sent' => false,
                ]);
                $msg = 'Failed to get eBay 3 token. ';
                if ($status === 400 && ($errorCode || $errorDescription)) {
                    $err = $errorDescription ?: $errorCode;
                    if (stripos((string) $err, 'scope') !== false) {
                        $msg .= 'Scope error: ' . $err . ' (scope parameter was omitted). Your refresh token likely does not include required Trading API scopes; regenerate the refresh token with Trading API access.';
                    } elseif (
                        $errorCode === 'invalid_grant'
                        || stripos((string) $err, 'invalid_grant') !== false
                        || stripos((string) $err, 'refresh_token') !== false
                        || stripos((string) $err, 'expired') !== false
                    ) {
                        $msg .= 'Refresh token may be expired. Please re-authorize the application in eBay Developer Portal.';
                    } else {
                        $msg .= $err;
                    }
                } else {
                    $msg .= 'HTTP ' . $status . '. ' . ($errorDescription ?: substr($body, 0, 500));
                }
                throw new \Exception($msg);
            }

            $data        = json_decode($body, true) ?? [];
            $accessToken = $data['access_token'] ?? null;
            $expiresIn   = (int) ($data['expires_in'] ?? 3600);

            if (empty($accessToken)) {
                Log::error('eBay3 token: no access_token in response', ['body' => substr($body, 0, 500)]);
                throw new \Exception('No access token returned from eBay. Full response: ' . substr($body, 0, 300));
            }

            $ttlSeconds = max(0, $expiresIn - 60);
            Cache::put($cacheKey, $accessToken, now()->addSeconds($ttlSeconds));
            Log::debug('eBay3 token generated successfully', ['expires_in' => $expiresIn]);
            return $accessToken;
        } catch (\Exception $e) {
            if ($e instanceof \Illuminate\Http\Client\RequestException) {
                Log::error('eBay3 token request exception', [
                    'message' => $e->getMessage(),
                    'response' => $e->response?->body(),
                ]);
            }
            throw $e;
        }
    }

    /**
     * Drop a rejected access token so the next call mints a new one from the refresh token.
     */
    public function forgetBearerToken(): void
    {
        $clientId = (string) config('services.ebay3.app_id', env('EBAY_3_APP_ID'));
        Cache::forget('ebay3_bearer_token_'.md5($clientId));
    }

    public string $lastGetItemError = '';

    private function ebayXmlText(mixed $value): string
    {
        if (is_array($value)) {
            $value = $value[0] ?? '';
            if (is_array($value)) {
                $value = '';
            }
        }

        return Ebay2ApiService::xmlText($value);
    }

    /**
     * Match the seller SKU to one variation and return the specifics eBay requires
     * to apply StartPrice. Null when the listing is not a variation or the SKU is absent.
     *
     * @return array{sku: string, specifics: array<string, string>}|null
     */
    private function resolveVariationSpecificsForPrice(string $itemId, string $sku): ?array
    {
        $sku = trim($sku);
        if ($itemId === '' || $sku === '') {
            return null;
        }

        $raw = $this->getItem($itemId);
        $item = is_array($raw) && is_array($raw['Item'] ?? null) ? $raw['Item'] : [];
        if ($item === [] || ! EbayLiveListingMapper::listingHasVariations($item)) {
            return null;
        }

        $vars = $item['Variations']['Variation'] ?? [];
        if (isset($vars['SKU']) || isset($vars['VariationSpecifics']) || isset($vars['StartPrice'])) {
            $vars = [$vars];
        }

        $aliases = Ebay2InventorySyncService::skuAliasesForPush($sku);
        if ($aliases === []) {
            $aliases = [$sku];
        }
        foreach ($aliases as $alias) {
            foreach ($vars as $variation) {
                if (! is_array($variation)) {
                    continue;
                }
                $vSku = trim((string) ($variation['SKU'] ?? ''));
                if ($vSku === '' || ! EbayLiveListingMapper::skuEquals($vSku, $alias)) {
                    continue;
                }
                $specifics = EbayLiveListingMapper::nameValueMap($variation['VariationSpecifics']['NameValueList'] ?? null);
                if ($specifics === []) {
                    continue;
                }

                return [
                    'sku' => $vSku,
                    'specifics' => $specifics,
                ];
            }
        }

        return null;
    }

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
            
            $response = Http::withHeaders($headers)
                ->withBody($xmlBody, 'text/xml')
                ->post($this->endpoint);
            
            $body = $response->body();
            libxml_use_internal_errors(true);
            $xmlResp = simplexml_load_string($body);
            
            if ($xmlResp === false) {
                Log::warning('eBay3 GetItem: failed to parse XML response', ['itemId' => $itemId, 'body' => substr($body, 0, 1000)]);
                return null;
            }

            $responseArray = json_decode(json_encode($xmlResp), true);
            $ack           = $responseArray['Ack'] ?? 'Failure';

            if ($ack === 'Success' || $ack === 'Warning') {
                Log::debug('eBay3 GetItem success', ['itemId' => $itemId]);
                return $responseArray;
            }

            $errors = $responseArray['Errors'] ?? [];
            $errors = is_array($errors) ? $errors : [$errors];
            $errMsg = '';
            foreach ($errors as $err) {
                $errMsg .= ($errMsg ? '; ' : '') . ($this->parseEbayError(is_array($err) ? $err : ['ShortMessage' => (string) $err]));
            }
            Log::warning('eBay3 GetItem failed', ['itemId' => $itemId, 'ack' => $ack, 'errors' => $errors, 'parsed' => $errMsg]);
            $this->lastGetItemError = $errMsg;
            return null;
        } catch (\Exception $e) {
            Log::warning('eBay3 GetItem exception', ['itemId' => $itemId, 'error' => $e->getMessage()]);
            $this->lastGetItemError = $e->getMessage();
            return null;
        }
    }

    /**
     * Parse eBay API errors into a clear message (LongMessage, ShortMessage, ErrorCode, ErrorParameters).
     */
    private function parseEbayError(array $error): string
    {
        $long   = $error['LongMessage'] ?? null;
        $short  = $error['ShortMessage'] ?? null;
        $code   = $error['ErrorCode'] ?? null;
        $params = $error['ErrorParameters'] ?? [];
        $parts  = [];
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
        return implode(' ', $parts) ?: 'Unknown error';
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
            Log::error('eBay3 updateCategory exception', ['itemId' => $itemId, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Update listing title via ReviseItem (eBay title max 80 chars).
     * Fetches item details first and includes required fields (SKU, ListingType, Country, Currency, ConditionID).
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
            Log::error('eBay3 updateShippingPackage exception', ['itemId' => $itemId, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function updateTitle($itemId, $title, $sku = null)
    {
        $itemId = trim((string) $itemId);
        $title = mb_substr(trim((string) $title), 0, 80);
        $sku = trim((string) ($sku ?? ''));

        if ($itemId === '') {
            Log::warning('eBay3 updateTitle: empty item ID');

            return ['success' => false, 'message' => 'Item ID is required.'];
        }
        if ($title === '') {
            Log::warning('eBay3 updateTitle: empty title', ['itemId' => $itemId]);

            return ['success' => false, 'message' => 'Title cannot be empty.'];
        }

        if ($sku === '') {
            try {
                $sku = trim((string) (Ebay3Metric::query()->where('item_id', $itemId)->value('sku') ?? ''));
            } catch (\Throwable) {
                $sku = '';
            }
        }

        try {
            $authToken = $this->generateBearerToken();
            Log::info('eBay3 updateTitle: ReviseFixedPriceItem + Inventory', [
                'itemId' => $itemId,
                'sku' => $sku,
                'title' => $title,
            ]);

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
            Log::error('eBay3 updateTitle exception', [
                'itemId' => $itemId,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * S PRC push. Variation listings are updated by SKU (ReviseInventoryStatus) so the
     * seller-hub current price changes without resending variation names. ReviseFixedPriceItem
     * remains the fallback, including single-SKU listings.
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
            $status->addChild('SKU', $this->ebayXmlText($sku));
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
            $msg = $ignored ?? (implode('; ', array_filter($messages)) ?: 'ReviseInventoryStatus failed.');

            return [
                'success' => false,
                'message' => $msg,
                'errors' => $data['Errors'] ?? [],
                'data' => $data,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function reviseFixedPriceItem($itemId, $price, $quantity = null, $sku = null, $variationSpecifics = null, $variationSpecificsSet = null, bool $allowItemLevelFallback = true)
    {
        // Most eBay3 listings are multi-variation. eBay IGNORES item-level StartPrice on
        // those (ErrorCode 21916618) — price MUST be set on the matching <Variation> SKU.
        // When SKU is provided, revise via variation path FIRST and skip GetItem to avoid
        // Trading API call-limit (518) failures that previously caused silent no-ops.
        $skuTrim = trim((string) $sku);
        $itemDetails = null;
        $existingItem = [];
        $variationSku = null;
        $isVariationListing = false;

        if ($skuTrim !== '') {
            $isVariationListing = true;
            $variationSku = $skuTrim;
        } else {
            $itemDetails = $this->getItem($itemId);
            $existingItem = ($itemDetails && isset($itemDetails['Item'])) ? $itemDetails['Item'] : [];

            $variationRows = [];
            if (isset($existingItem['Variations']['Variation'])) {
                $rawVars = $existingItem['Variations']['Variation'];
                $variationRows = isset($rawVars['SKU']) || isset($rawVars['StartPrice'])
                    ? [$rawVars]
                    : (is_array($rawVars) ? $rawVars : []);
            }
            $isVariationListing = $variationRows !== [];

            if ($isVariationListing) {
                return [
                    'success' => false,
                    'message' => 'eBay3 variation SKU is required to push price on this multi-variation listing.',
                    'errors' => [[
                        'code' => 'VariationSkuRequired',
                        'message' => 'This eBay3 listing has variations; pass the variation SKU to update its price.',
                    ]],
                ];
            }

            if ($existingItem === []) {
                return [
                    'success' => false,
                    'message' => 'Could not fetch eBay3 item details (GetItem failed). Price was not pushed.',
                    'errors' => [[
                        'code' => 'GetItemFailed',
                        'message' => 'GetItem failed for item ' . $itemId . '. Price was not pushed.',
                    ]],
                ];
            }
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

        if ($isVariationListing && $variationSku) {
            // Update ONLY the target variation's price (do NOT set item-level StartPrice).
            $variations = $item->addChild('Variations');
            $variation  = $variations->addChild('Variation');
            $variation->addChild('SKU', $this->ebayXmlText($variationSku));
            $variation->addChild('StartPrice', number_format((float) $price, 2, '.', ''));
            if ($quantity !== null) {
                $variation->addChild('Quantity', $quantity);
            }

            // If explicit VariationSpecifics were supplied, include them (helps eBay match
            // listings that key variations by specifics rather than SKU).
            if ($variationSpecifics) {
                $vs = $variation->addChild('VariationSpecifics');
                foreach ($variationSpecifics as $name => $value) {
                    $nvl = $vs->addChild('NameValueList');
                    $nvl->addChild('Name', $this->ebayXmlText($name));
                    $nvl->addChild('Value', $this->ebayXmlText($value));
                }
            }
            if ($variationSpecificsSet) {
                $vss = $item->addChild('VariationSpecificsSet');
                foreach ($variationSpecificsSet as $name => $values) {
                    $nvl = $vss->addChild('NameValueList');
                    $nvl->addChild('Name', $this->ebayXmlText($name));
                    foreach ($values as $val) {
                        $nvl->addChild('Value', $this->ebayXmlText($val));
                    }
                }
            }
        } else {
            // Single (non-variation) listing — set the item-level price.
            $item->addChild('StartPrice', $price);
            if ($quantity !== null) {
                $item->addChild('Quantity', $quantity);
            }

            // Include SKU / ListingType to help pass validation.
            if (isset($existingItem['SKU']) && $this->ebayXmlText($existingItem['SKU']) !== '') {
                $item->addChild('SKU', $this->ebayXmlText($existingItem['SKU']));
            }
            if (isset($existingItem['ListingType'])) {
                $item->addChild('ListingType', $this->ebayXmlText($existingItem['ListingType']));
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

        // Log request details
        \Illuminate\Support\Facades\Log::info('eBay3 API Request - ReviseFixedPriceItem', [
            'itemId' => $itemId,
            'price' => $price,
            'endpoint' => $this->endpoint,
            'xmlRequest' => $xmlBody
        ]);

        // Send API request
        $response = Http::withHeaders($headers)
            ->withBody($xmlBody, 'text/xml')
            ->post($this->endpoint);

        $body = $response->body();
        
        // Try multiple header names for RlogID (eBay uses lowercase 'rlogid')
        $rlogId = $response->header('rlogid')
               ?? $response->header('X-EBAY-API-SERVER-LOG-ID') 
               ?? $response->header('X-EBAY-API-RLOG-ID')
               ?? $response->header('X-Ebay-Api-Server-Log-Id')
               ?? 'Not provided by eBay';
        
        // Decode RlogID if it's URL encoded
        if ($rlogId && $rlogId !== 'Not provided by eBay') {
            $rlogId = urldecode($rlogId);
        }
        
        // Log ALL response headers to see what eBay is sending
        $allHeaders = $response->headers();
        
        // Parse XML response first to get all details
        libxml_use_internal_errors(true);
        $xmlResp = simplexml_load_string($body);
        
        if ($xmlResp === false) {
            \Illuminate\Support\Facades\Log::error('❌ eBay3 Invalid XML Response', [
                'itemId' => $itemId,
                'price' => $price,
                'statusCode' => $response->status(),
                'rawBody' => $body
            ]);
            return [
                'success' => false,
                'message' => 'Invalid XML response',
                'raw' => $body,
            ];
        }

        $responseArray = json_decode(json_encode($xmlResp), true);
        $ack = $responseArray['Ack'] ?? 'Failure';
        
        // Extract CorrelationID and Build from XML response (eBay's tracking IDs)
        $correlationId = $responseArray['CorrelationID'] ?? null;
        $build = $responseArray['Build'] ?? null;
        $timestamp = $responseArray['Timestamp'] ?? null;
        
        // Log complete response details with all tracking IDs
        \Illuminate\Support\Facades\Log::info('eBay3 API Response - ReviseFixedPriceItem', [
            'itemId' => $itemId,
            'price' => $price,
            'statusCode' => $response->status(),
            'ack' => $ack,
            'rlogId_header' => $rlogId,
            'correlationId' => $correlationId,
            'build' => $build,
            'timestamp' => $timestamp,
            'allHeaders' => $allHeaders,
            'fullResponse' => $responseArray,
            'responseBody' => $body
        ]);

        if ($ack === 'Success' || $ack === 'Warning') {
            // ErrorCode 21916618 = item-level StartPrice ignored on variation listings.
            // Historically this was treated as success while the live price never changed.
            $warnErrors = $responseArray['Errors'] ?? [];
            if ($warnErrors !== [] && !isset($warnErrors[0]) && is_array($warnErrors)) {
                $warnErrors = [$warnErrors];
            }
            if (!is_array($warnErrors)) {
                $warnErrors = [$warnErrors];
            }
            foreach ($warnErrors as $warnErr) {
                if (!is_array($warnErr)) {
                    continue;
                }
                $warnCode = (string) ($warnErr['ErrorCode'] ?? '');
                $warnMsg = (string) ($warnErr['LongMessage'] ?? $warnErr['ShortMessage'] ?? '');
                if (
                    $warnCode === '21916618'
                    || stripos($warnMsg, 'Item level start price will be ignored') !== false
                ) {
                    Log::error('❌ eBay3 price push ignored (variation listing item-level price)', [
                        'itemId' => $itemId,
                        'price' => $price,
                        'sku' => $sku,
                        'variationSku' => $variationSku,
                        'ack' => $ack,
                        'error' => $warnErr,
                    ]);

                    // SKU alone is not enough on some variation listings. Retry once
                    // with the live VariationSpecifics so the price is not a no-op.
                    if (empty($variationSpecifics)) {
                        $resolved = $this->resolveVariationSpecificsForPrice((string) $itemId, (string) ($variationSku ?: $sku));
                        if ($resolved !== null) {
                            return $this->reviseFixedPriceItem(
                                $itemId,
                                $price,
                                $quantity,
                                $resolved['sku'],
                                $resolved['specifics'],
                                $variationSpecificsSet,
                                false
                            );
                        }
                    }

                    return [
                        'success' => false,
                        'message' => 'eBay ignored the price update because this is a multi-variation listing. Retry with the variation SKU.',
                        'errors' => [[
                            'code' => $warnCode ?: '21916618',
                            'message' => $warnMsg ?: 'Item level start price will be ignored on variation listings.',
                        ]],
                        'data' => $responseArray,
                        'rlogId' => $rlogId,
                    ];
                }
            }

            \Illuminate\Support\Facades\Log::info('✅ eBay3 Price Updated Successfully', [
                'itemId' => $itemId,
                'price' => $price,
                'ack' => $ack,
                'rlogId_header' => $rlogId,
                'correlationId' => $correlationId,
                'build' => $build,
                'timestamp' => $timestamp,
                'response' => $responseArray
            ]);
            
            return [
                'success' => true,
                'message' => 'Item updated successfully.',
                'data' => $responseArray,
                'rlogId' => $rlogId,
                'correlationId' => $correlationId,
                'build' => $build,
                'timestamp' => $timestamp
            ];
        } else {
            // Check for Lvis error (ErrorCode 21916293)
            $errors = $responseArray['Errors'] ?? [];
            $hasLvisError = false;
            
            // Handle both single error and array of errors
            if (!is_array($errors)) {
                $errors = [$errors];
            }
            
            $isAccountRestricted = false;
            $errorBlob = '';
            
            // Log all errors with details
            \Illuminate\Support\Facades\Log::error('❌ eBay3 API Error - ReviseFixedPriceItem Failed', [
                'itemId' => $itemId,
                'price' => $price,
                'ack' => $ack,
                'rlogId_header' => $rlogId,
                'correlationId' => $correlationId,
                'build' => $build,
                'timestamp' => $timestamp,
                'errors' => $errors,
                'fullResponse' => $responseArray
            ]);
            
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
                $errorBlob .= ' '.$errorCode.' '.$fullErrorText;
                
                // Log individual error details
                \Illuminate\Support\Facades\Log::error('eBay3 Error Details', [
                    'errorCode' => $errorCode,
                    'errorMessage' => $errorMsg,
                    'errorParameters' => $paramMessages,
                    'fullErrorText' => $fullErrorText,
                    'rlogId' => $rlogId
                ]);
                
                // Check for account restriction (cannot be bypassed)
                if (stripos($fullErrorText, 'account is restricted') !== false || 
                    stripos($fullErrorText, 'restrictions on your account') !== false ||
                    stripos($fullErrorText, 'embargoed country') !== false) {
                    $isAccountRestricted = true;
                    \Illuminate\Support\Facades\Log::warning('🚫 Account restriction detected - skipping alternative methods', [
                        'itemId' => $itemId,
                        'errorText' => substr($fullErrorText, 0, 200),
                        'rlogId' => $rlogId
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
                    'accountRestricted' => true,
                    'rlogId' => $rlogId
                ];
            }
            
            // If Lvis error and we have item details, try alternative approach with ReviseItem
            if ($hasLvisError && $itemDetails && isset($itemDetails['Item'])) {
                \Illuminate\Support\Facades\Log::info('🔄 Lvis error detected, trying alternative revision method', [
                    'itemId' => $itemId,
                    'rlogId' => $rlogId
                ]);
                return $this->reviseItemWithFullDetails($itemId, $price, $quantity, $itemDetails['Item']);
            }

            // ReviseFixedPriceItem re-checks variation names. Categories that no longer
            // allow "Model" reject the price even when the request does not send it
            // (21920061). ReviseInventoryStatus updates StartPrice by SKU and keeps
            // the live quantity.
            if (
                str_contains($errorBlob, '21920061')
                || stripos($errorBlob, 'not allowed as a variation specific') !== false
            ) {
                $viaInventory = $this->revisePriceKeepingQuantity((string) $itemId, (float) $price, $skuTrim !== '' ? $skuTrim : null);
                if ($viaInventory !== null) {
                    return $viaInventory;
                }
            }

            // A variation revise that did not match must not fall back to item-level
            // StartPrice. eBay ignores that on multi-variation listings. Retry once
            // with the live VariationSpecifics. Item-level is only for single-SKU items.
            if ($allowItemLevelFallback && $isVariationListing && $skuTrim !== '' && empty($variationSpecifics)) {
                $resolved = $this->resolveVariationSpecificsForPrice((string) $itemId, $skuTrim);
                if ($resolved !== null) {
                    Log::info('eBay3 variation revise failed — retrying with VariationSpecifics', [
                        'itemId' => $itemId,
                        'sku' => $resolved['sku'],
                        'rlogId' => $rlogId,
                    ]);

                    return $this->reviseFixedPriceItem(
                        $itemId,
                        $price,
                        $quantity,
                        $resolved['sku'],
                        $resolved['specifics'],
                        $variationSpecificsSet,
                        false
                    );
                }

                $probe = $this->getItem($itemId);
                $probeItem = is_array($probe) && is_array($probe['Item'] ?? null) ? $probe['Item'] : [];
                if ($probeItem !== [] && ! EbayLiveListingMapper::listingHasVariations($probeItem)) {
                    Log::info('eBay3 variation revise failed — retrying item-level StartPrice', [
                        'itemId' => $itemId,
                        'sku' => $skuTrim,
                        'rlogId' => $rlogId,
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
                'rlogId' => $rlogId
            ];
        }
    }
    
    /**
     * Alternative revision method with full item details to bypass Lvis validation
     */
    private function reviseItemWithFullDetails($itemId, $price, $quantity, $existingItem)
    {
        try {
            \Illuminate\Support\Facades\Log::info('🔄 Attempting alternative revision with ReviseItem', [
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
                \Illuminate\Support\Facades\Log::debug('Including SKU in revision', ['sku' => $existingItem['SKU']]);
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
            
            // Log alternative method request
            \Illuminate\Support\Facades\Log::info('eBay3 API Request - ReviseItem (Alternative)', [
                'itemId' => $itemId,
                'price' => $price,
                'xmlRequest' => $xmlBody
            ]);
            
            $response = Http::withHeaders($headers)
                ->withBody($xmlBody, 'text/xml')
                ->post($this->endpoint);
            
            $body = $response->body();
            
            // Try multiple header names for RlogID (eBay uses lowercase 'rlogid')
            $rlogId = $response->header('rlogid')
                   ?? $response->header('X-EBAY-API-SERVER-LOG-ID') 
                   ?? $response->header('X-EBAY-API-RLOG-ID')
                   ?? $response->header('X-Ebay-Api-Server-Log-Id')
                   ?? 'Not provided by eBay';
            
            // Decode RlogID if it's URL encoded
            if ($rlogId && $rlogId !== 'Not provided by eBay') {
                $rlogId = urldecode($rlogId);
            }
            
            // Log alternative method response
            \Illuminate\Support\Facades\Log::info('eBay3 API Response - ReviseItem (Alternative)', [
                'itemId' => $itemId,
                'statusCode' => $response->status(),
                'rlogId' => $rlogId,
                'allHeaders' => $response->headers(),
                'responseBody' => substr($body, 0, 2000)
            ]);
            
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
                \Illuminate\Support\Facades\Log::info('✅ Alternative revision method succeeded', [
                    'itemId' => $itemId,
                    'price' => $price,
                    'ack' => $ack,
                    'rlogId' => $rlogId,
                    'response' => $responseArray
                ]);
                return [
                    'success' => true,
                    'message' => 'Item updated successfully (alternative method).',
                    'data' => $responseArray,
                    'rlogId' => $rlogId
                ];
            } else {
                $errors = $responseArray['Errors'] ?? [];
                if (!is_array($errors)) {
                    $errors = [$errors];
                }
                
                \Illuminate\Support\Facades\Log::warning('⚠️ Alternative revision method also failed', [
                    'itemId' => $itemId,
                    'price' => $price,
                    'ack' => $ack,
                    'rlogId' => $rlogId,
                    'errors' => $errors,
                    'responseBody' => substr($body, 0, 500)
                ]);
                
                // Try one more time with minimal ReviseItem (just ItemID and StartPrice)
                \Illuminate\Support\Facades\Log::info('🔄 Attempting minimal ReviseItem as final fallback', [
                    'itemId' => $itemId,
                    'rlogId' => $rlogId
                ]);
                return $this->reviseItemMinimal($itemId, $price);
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Exception in reviseItemWithFullDetails', [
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
            \Illuminate\Support\Facades\Log::info('🔄 Attempting minimal ReviseItem (final fallback)', [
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
            
            // Log minimal method request
            \Illuminate\Support\Facades\Log::info('eBay3 API Request - ReviseItem (Minimal)', [
                'itemId' => $itemId,
                'price' => $price,
                'xmlRequest' => $xmlBody
            ]);
            
            $response = Http::withHeaders($headers)
                ->withBody($xmlBody, 'text/xml')
                ->post($this->endpoint);
            
            $body = $response->body();
            
            // Try multiple header names for RlogID (eBay uses lowercase 'rlogid')
            $rlogId = $response->header('rlogid')
                   ?? $response->header('X-EBAY-API-SERVER-LOG-ID') 
                   ?? $response->header('X-EBAY-API-RLOG-ID')
                   ?? $response->header('X-Ebay-Api-Server-Log-Id')
                   ?? 'Not provided by eBay';
            
            // Decode RlogID if it's URL encoded
            if ($rlogId && $rlogId !== 'Not provided by eBay') {
                $rlogId = urldecode($rlogId);
            }
            
            // Log minimal method response
            \Illuminate\Support\Facades\Log::info('eBay3 API Response - ReviseItem (Minimal)', [
                'itemId' => $itemId,
                'statusCode' => $response->status(),
                'rlogId' => $rlogId,
                'allHeaders' => $response->headers(),
                'responseBody' => substr($body, 0, 2000)
            ]);
            
            libxml_use_internal_errors(true);
            $xmlResp = simplexml_load_string($body);
            
            if ($xmlResp === false) {
                \Illuminate\Support\Facades\Log::error('❌ Minimal ReviseItem: Invalid XML response', [
                    'body' => substr($body, 0, 500),
                    'rlogId' => $rlogId
                ]);
                return [
                    'success' => false,
                    'message' => 'Invalid XML response',
                    'raw' => $body,
                    'rlogId' => $rlogId
                ];
            }
            
            $responseArray = json_decode(json_encode($xmlResp), true);
            $ack = $responseArray['Ack'] ?? 'Failure';
            
            if ($ack === 'Success' || $ack === 'Warning') {
                \Illuminate\Support\Facades\Log::info('✅ Minimal ReviseItem succeeded', [
                    'itemId' => $itemId,
                    'price' => $price,
                    'rlogId' => $rlogId,
                    'response' => $responseArray
                ]);
                return [
                    'success' => true,
                    'message' => 'Item updated successfully (minimal method).',
                    'data' => $responseArray,
                    'rlogId' => $rlogId
                ];
            } else {
                $errors = $responseArray['Errors'] ?? [];
                if (!is_array($errors)) {
                    $errors = [$errors];
                }
                
                \Illuminate\Support\Facades\Log::error('❌ Minimal ReviseItem also failed - all methods exhausted', [
                    'itemId' => $itemId,
                    'price' => $price,
                    'ack' => $ack,
                    'rlogId' => $rlogId,
                    'errors' => $errors,
                    'fullResponse' => $responseArray
                ]);
                
                return [
                    'success' => false,
                    'errors' => $errors,
                    'data' => $responseArray,
                    'rlogId' => $rlogId
                ];
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('❌ Exception in reviseItemMinimal', [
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

    /**
     * Get competitor prices using eBay Browse API with Category/EPID filter
     * This provides more accurate results than plain SKU search
     * 
     * @param string $title - Product title to search for
     * @param string|null $categoryId - eBay category ID for filtering
     * @param string|null $epid - eBay Product ID for exact product match
     * @param string|null $ourItemId - Our item ID to exclude from results
     * @return array - Array of competitor listings with price, shipping, link
     */
    public function doRepricingWithCategory($title, $categoryId = null, $epid = null, $ourItemId = null)
    {
        $token = $this->generateBrowseToken();
        if (!$token) {
            return [];
        }

        $constructedData = [];
        
        // Build search query - use first 80 chars of title for better matching
        $searchQuery = substr($title, 0, 80);
        
        // Build URL with category filter if available
        $url = 'https://api.ebay.com/buy/browse/v1/item_summary/search?q=' . urlencode($searchQuery) . '&limit=50';
        
        // Add category filter for more accurate results
        if ($categoryId) {
            $url .= '&category_ids=' . $categoryId;
        }
        
        // If EPID is available, use it for exact product matching
        if ($epid) {
            $url = 'https://api.ebay.com/buy/browse/v1/item_summary/search?epid=' . $epid . '&limit=50';
        }

        $maxPages = 2; // Limit pages since we have category filter
        $pageCount = 0;

        do {
            $pageCount++;
            
            try {
                $response = Http::withToken($token)
                    ->timeout(30)
                    ->connectTimeout(15)
                    ->get($url);

                if (!$response->successful()) {
                    break;
                }

                $responseJSON = $response->json();
                $items = $responseJSON['itemSummaries'] ?? [];

                foreach ($items as $data) {
                    // Skip our own item
                    $itemId = $data['itemId'] ?? '';
                    $legacyItemId = str_replace(['v1|', '|0'], '', $itemId);
                    if ($ourItemId && $legacyItemId == $ourItemId) {
                        continue;
                    }
                    
                    $price = floatval($data['price']['value'] ?? 0);
                    $shippingCost = 0;
                    
                    // Extract shipping cost if available
                    if (isset($data['shippingOptions'][0]['shippingCost']['value'])) {
                        $shippingCost = floatval($data['shippingOptions'][0]['shippingCost']['value']);
                    }

                    $constructedData[] = [
                        'title' => $data['title'] ?? '',
                        'item_id' => $itemId,
                        'link' => $data['itemWebUrl'] ?? '',
                        'condition' => $data['condition'] ?? '',
                        'price' => $price,
                        'shipping_cost' => $shippingCost,
                        'total_price' => $price + $shippingCost,
                        'seller' => $data['seller']['username'] ?? '',
                        'image' => $data['image']['imageUrl'] ?? '',
                    ];
                }

                $url = $responseJSON['next'] ?? null;

            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::warning('eBay Browse API error: ' . $e->getMessage());
                break;
            }

        } while (!empty($url) && $pageCount < $maxPages);

        // Sort by total price (lowest first)
        usort($constructedData, function($a, $b) {
            return $a['total_price'] <=> $b['total_price'];
        });

        return $constructedData;
    }

    /**
     * Get competitor prices using eBay Browse API
     * 
     * @param string $query - SKU, title or EPID to search for
     * @return array - Array of competitor listings with price, shipping, link
     */
    public function doRepricing($query)
    {
        $token = $this->generateBrowseToken();
        if (!$token) {
            return [];
        }

        $constructedData = [];
        $url = 'https://api.ebay.com/buy/browse/v1/item_summary/search?q=' . urlencode($query) . '&limit=50';

        $maxPages = 3; // Limit to 3 pages to avoid too many API calls
        $pageCount = 0;

        do {
            $pageCount++;
            
            try {
                $response = Http::withToken($token)
                    ->timeout(30)
                    ->connectTimeout(15)
                    ->get($url);

                if (!$response->successful()) {
                    break;
                }

                $responseJSON = $response->json();
                $items = $responseJSON['itemSummaries'] ?? [];

                foreach ($items as $data) {
                    $price = floatval($data['price']['value'] ?? 0);
                    $shippingCost = 0;
                    
                    // Extract shipping cost if available
                    if (isset($data['shippingOptions'][0]['shippingCost']['value'])) {
                        $shippingCost = floatval($data['shippingOptions'][0]['shippingCost']['value']);
                    }

                    $constructedData[] = [
                        'title' => $data['title'] ?? '',
                        'item_id' => $data['itemId'] ?? '',
                        'link' => $data['itemWebUrl'] ?? '',
                        'condition' => $data['condition'] ?? '',
                        'price' => $price,
                        'shipping_cost' => $shippingCost,
                        'total_price' => $price + $shippingCost,
                        'seller' => $data['seller']['username'] ?? '',
                        'image' => $data['image']['imageUrl'] ?? '',
                    ];
                }

                $url = $responseJSON['next'] ?? null;

            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::warning('eBay Browse API error: ' . $e->getMessage());
                break;
            }

        } while (!empty($url) && $pageCount < $maxPages);

        // Sort by total price (lowest first)
        usort($constructedData, function($a, $b) {
            return $a['total_price'] <=> $b['total_price'];
        });

        return $constructedData;
    }

    /**
     * Generate Bearer Token for Browse API (uses client credentials grant)
     */
    public function generateBrowseToken()
    {
        $cacheKey = 'ebay3_browse_bearer';
        
        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        $clientId = env('EBAY_3_APP_ID');
        $clientSecret = env('EBAY_3_CERT_ID');

        try {
            $response = Http::asForm()
                ->withBasicAuth($clientId, $clientSecret)
                ->post('https://api.ebay.com/identity/v1/oauth2/token', [
                    'grant_type' => 'client_credentials',
                    'scope' => 'https://api.ebay.com/oauth/api_scope',
                ]);

            if ($response->failed()) {
                \Illuminate\Support\Facades\Log::error('Failed to get eBay Browse token: ' . $response->body());
                return null;
            }

            $data = $response->json();
            $accessToken = $data['access_token'] ?? null;
            $expiresIn = $data['expires_in'] ?? 3600;

            if ($accessToken) {
                Cache::put($cacheKey, $accessToken, now()->addSeconds($expiresIn - 60));
            }

            return $accessToken;

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('eBay Browse token exception: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Push bullet points to eBay Item Specifics (`Bullet Point 1`-`Bullet Point 5`) without changing Description HTML.
     *
     * @return array{success: bool, message: string}
     */
    public function updateBulletPoints(string $identifier, string $bulletPoints): array
    {
        if (trim($identifier) === '') {
            return ['success' => false, 'message' => 'SKU (or item_id) is required.'];
        }

        $row = $this->findMetricRowBySkuOrAlternateIds('ebay_3_metrics', $identifier, ['item_id']);
        try {
            $token = $this->generateBearerToken();
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        $resolved = $this->resolveEbayItemIdForPush(
            'ebay_3_metrics',
            $identifier,
            $token,
            $this->endpoint,
            $this->tradingApiHeadersBase()
        );
        $itemId = $resolved['item_id'];
        $row = $resolved['row'] ?? $row;
        if (! $itemId) {
            return ['success' => false, 'message' => 'No eBay3 listing found for this SKU or item_id (check ebay_3_metrics or Inventory / GetSellerList).'];
        }

        $getItemResponse = $this->getItem((string) $itemId);
        if (! is_array($getItemResponse)) {
            return ['success' => false, 'message' => 'Could not fetch current eBay 3 item before bullet update.'];
        }

        return EbayTradingReviseItem::reviseBulletPointsViaItemSpecifics(
            $this->endpoint,
            $this->compatLevel,
            $this->devId,
            $this->appId,
            $this->certId,
            $this->siteId,
            $token,
            $getItemResponse,
            $bulletPoints
        );
    }

    /**
     * @param  list<string>  $imageUrls
     * @return array{success: bool, message: string}
     */
    public function updateListingImages(string $identifier, array $imageUrls, string $mode = 'replace'): array
    {
        return $this->updateImages($identifier, $imageUrls, $mode);
    }

    /**
     * Image Master: push up to 24 image URLs and persist image_urls in ebay_3_metrics on success.
     *
     * @param  list<string>  $images
     * @return array{success: bool, message: string}
     */
    public function updateImages(string $identifier, array $images, string $mode = 'replace'): array
    {
        if (trim($identifier) === '') {
            return ['success' => false, 'message' => 'SKU (or item_id) is required.'];
        }

        $images = array_slice(array_values(array_unique(array_filter(array_map('trim', $images), fn ($v) => $v !== ''))), 0, \App\Services\Support\EbayTradingReviseItem::GALLERY_MAX);
        if ($images === []) {
            return ['success' => false, 'message' => 'At least one image URL is required.'];
        }

        $row = $this->findMetricRowBySkuOrAlternateIds('ebay_3_metrics', $identifier, ['item_id']);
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
            return ['success' => false, 'message' => 'No eBay3 listing found for this SKU or item_id (check ebay_3_metrics or Inventory / GetSellerList).'];
        }

        $variationRes = $this->reviseVariationImagesIfChild((string) $itemId, $token, trim((string) ($row->sku ?? $identifier)), $images, $mode);
        if ($variationRes !== null) {
            if ($variationRes['success'] ?? false) {
                $urls = array_values($variationRes['normalized_urls'] ?? $images);
                if (! $this->saveImageUrlsToMetrics('ebay_3_metrics', $identifier, $row, $urls)) {
                    $variationRes['message'] = ($variationRes['message'] ?? 'eBay3 variation images updated.').' Metrics save failed.';
                }
                $variationRes['normalized_urls'] = $urls;
            }

            return $variationRes;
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

        $saved = $this->saveImageUrlsToMetrics('ebay_3_metrics', $identifier, $row, $urlsForMetrics);
        if (! $saved) {
            $res['message'] = ($res['message'] ?? 'eBay3 images updated.').' Metrics save failed.';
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

        $row = $this->findMetricRowBySkuOrAlternateIds('ebay_3_metrics', $identifier, ['item_id']);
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
            return ['success' => false, 'message' => 'No eBay3 listing found for this SKU or item_id (check ebay_3_metrics or Inventory / GetSellerList).'];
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
        $saved = $this->saveVideoUrlsToMetricsRow('ebay_3_metrics', $sku, $urlsForMetrics);
        if (! $saved) {
            $res['message'] = ($res['message'] ?? 'eBay3 video updated.').' Metrics save failed.';
        }

        $res['normalized_urls'] = $urlsForMetrics;

        return $res;
    }

    /**
     * Multi-variation listing + SKU is a child variation: update only that variation's
     * VariationSpecificPictureSet (sibling sets re-sent unchanged). Null = use item-level PictureDetails.
     *
     * @param  list<string>  $images
     * @return array<string, mixed>|null
     */
    private function reviseVariationImagesIfChild(string $itemId, string $token, string $sku, array $images, string $mode): ?array
    {
        if ($sku === '') {
            return null;
        }

        $getItem = $this->getItem($itemId);
        if (! is_array($getItem) || ! EbayTradingReviseItem::listingHasVariations($getItem)) {
            return null;
        }
        if (EbayTradingReviseItem::findVariationForSku($getItem, $sku) === null) {
            return null;
        }

        $res = EbayTradingReviseItem::reviseVariationSpecificPictures(
            $this->endpoint,
            $this->compatLevel,
            $this->devId,
            $this->appId,
            $this->certId,
            $this->siteId,
            $token,
            $getItem,
            $sku,
            $images,
            strtolower($mode) !== 'append'
        );

        Log::info('eBay3 variation image push', [
            'sku' => $sku,
            'item_id' => $itemId,
            'variation_value' => $res['variation_value'] ?? null,
            'success' => (bool) ($res['success'] ?? false),
            'message' => $res['message'] ?? null,
        ]);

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
            Log::warning('eBay3 metrics image_urls save failed', ['table' => $table, 'identifier' => $identifier, 'error' => $e->getMessage()]);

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
     * Description Master: return the eBay3 listing's raw Description HTML for one SKU (no parsing). Read-only.
     *
     * @return array{success: bool, message: string, html?: string}
     */
    public function fetchRawDescriptionHtml(string $identifier): array
    {
        if (trim($identifier) === '') {
            return ['success' => false, 'message' => 'SKU is required.'];
        }

        try {
            $token = $this->generateBearerToken();
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        $resolved = $this->resolveEbayItemIdForPush(
            'ebay_3_metrics',
            $identifier,
            $token,
            $this->endpoint,
            $this->tradingApiHeadersBase()
        );
        $itemId = $resolved['item_id'] ?? null;
        if (! $itemId) {
            return ['success' => false, 'message' => 'No eBay3 listing found for this SKU (check ebay_3_metrics or seller inventory).'];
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

        return ['success' => true, 'message' => 'eBay3 listing description loaded.', 'html' => $desc];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function updateDescription(string $identifier, string $description): array
    {
        return $this->updateProductDescription($identifier, $description);
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function updateProductDescription(string $identifier, string $description): array
    {
        $description = trim($description);
        if (trim($identifier) === '' || $description === '') {
            return ['success' => false, 'message' => 'SKU (or item_id) and description are required.'];
        }

        $row = $this->findMetricRowBySkuOrAlternateIds('ebay_3_metrics', $identifier, ['item_id']);

        try {
            $token = $this->generateBearerToken();
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        $resolved = $this->resolveEbayItemIdForPush(
            'ebay_3_metrics',
            $identifier,
            $token,
            $this->endpoint,
            $this->tradingApiHeadersBase()
        );
        $itemId = $resolved['item_id'];
        $row = $resolved['row'] ?? $row;
        if (! $itemId) {
            return ['success' => false, 'message' => 'No eBay3 listing found for this SKU or item_id.'];
        }

        // Pictures inside the description must sit on eBay's own picture host, or they show as broken images.
        $hosted = EbayTradingReviseItem::hostDescriptionImages($description, $this->endpoint, $this->devId, $this->appId, $this->certId, $token);
        $description = $hosted['html'];

        $html = EbayTradingReviseItem::buildListingDescriptionHtml(
            $description,
            (string) $identifier,
            isset($row->sku) ? (string) $row->sku : (string) $identifier
        );

        $res = EbayTradingReviseItem::reviseItemDescription(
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

        $verified = EbayTradingReviseItem::verifyDescriptionApplied(
            $res,
            ($res['success'] ?? false) ? $this->getItem((string) $itemId) : null,
            $html,
            (string) $itemId,
            'eBay3'
        );
        if ($hosted['failed'] !== []) {
            $verified['message'] = trim((string) ($verified['message'] ?? '')).' These picture(s) could not be copied to eBay and may not show: '.implode('; ', array_slice($hosted['failed'], 0, 3)).'.';
        }

        return $verified;
    }

    public function isConfigured(): bool
    {
        $appId = config('services.ebay3.app_id', env('EBAY_3_APP_ID'));
        $certId = config('services.ebay3.cert_id', env('EBAY_3_CERT_ID'));
        $refresh = config('services.ebay3.refresh_token', env('EBAY_3_REFRESH_TOKEN'));

        return trim((string) $appId) !== ''
            && trim((string) $certId) !== ''
            && trim((string) $refresh) !== '';
    }

    /**
     * Price-only update that does not resend variation names. Quantity is copied
     * from the live listing so stock does not change.
     *
     * @return array<string, mixed>|null
     */
    private function revisePriceKeepingQuantity(string $itemId, float $price, ?string $sku): ?array
    {
        $raw = $this->getItem($itemId);
        $item = is_array($raw) && is_array($raw['Item'] ?? null) ? $raw['Item'] : [];
        if ($item === []) {
            return null;
        }

        $qty = null;
        $matchedSku = $sku;
        $vars = $item['Variations']['Variation'] ?? null;
        if (is_array($vars) && $vars !== []) {
            if (isset($vars['SKU']) || isset($vars['StartPrice']) || isset($vars['Quantity'])) {
                $vars = [$vars];
            }
            foreach ($vars as $variation) {
                if (! is_array($variation)) {
                    continue;
                }
                $vSku = trim((string) ($variation['SKU'] ?? ''));
                if ($sku !== null && $sku !== '' && ! EbayLiveListingMapper::skuEquals($vSku, $sku)) {
                    continue;
                }
                if (isset($variation['Quantity']) && is_numeric($variation['Quantity'])) {
                    $qty = (int) $variation['Quantity'];
                    $matchedSku = $vSku !== '' ? $vSku : $sku;
                    break;
                }
            }
        } elseif (isset($item['Quantity']) && is_numeric($item['Quantity'])) {
            $qty = (int) $item['Quantity'];
        }

        if ($qty === null) {
            return null;
        }

        $result = $this->reviseInventoryStatus($itemId, $qty, $matchedSku, $price);
        if (! ($result['success'] ?? false)) {
            return [
                'success' => false,
                'message' => (string) ($result['message'] ?? 'ReviseInventoryStatus failed.'),
                'errors' => [[
                    'code' => 'InventoryStatus',
                    'message' => (string) ($result['message'] ?? 'ReviseInventoryStatus failed.'),
                ]],
                'data' => $result['data'] ?? [],
            ];
        }

        Log::info('eBay3 price updated via ReviseInventoryStatus after variation-specific rejection', [
            'itemId' => $itemId,
            'sku' => $matchedSku,
            'price' => $price,
            'qty' => $qty,
        ]);

        return [
            'success' => true,
            'message' => 'Item updated successfully.',
            'data' => $result['data'] ?? [],
        ];
    }

    /**
     * Fast quantity (and optional price) update without GetItem.
     * Prefer this for inventory mismatch sync — ReviseFixedPriceItem is much slower.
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
                Log::warning('eBay3 ReviseInventoryStatus: invalid XML', [
                    'itemId' => $itemId,
                    'sku' => $sku,
                    'status' => $response->status(),
                    'body' => substr($body, 0, 1000),
                ]);

                return ['success' => false, 'message' => 'Invalid XML response from eBay.', 'raw' => $body];
            }

            $data = json_decode(json_encode($xmlResp), true) ?: [];
            $ack = $data['Ack'] ?? 'Failure';
            if ($ack === 'Success' || $ack === 'Warning') {
                return [
                    'success' => true,
                    'message' => 'Inventory updated.',
                    'data' => $data,
                ];
            }

            $errors = $data['Errors'] ?? [];
            $errors = is_array($errors) ? $errors : [$errors];
            $messages = [];
            foreach ($errors as $err) {
                $messages[] = $this->parseEbayError(is_array($err) ? $err : ['ShortMessage' => (string) $err]);
            }
            $msg = implode('; ', array_filter($messages)) ?: 'ReviseInventoryStatus failed.';

            Log::warning('eBay3 ReviseInventoryStatus failed', [
                'itemId' => $itemId,
                'sku' => $sku,
                'qty' => $quantity,
                'ack' => $ack,
                'message' => $msg,
            ]);

            return ['success' => false, 'message' => $msg, 'data' => $data];
        } catch (\Throwable $e) {
            Log::warning('eBay3 ReviseInventoryStatus exception', [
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
     * @return array{success: bool, message: string, data?: array, raw?: string}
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
            if ($ack === 'Success' || $ack === 'Warning') {
                return [
                    'success' => true,
                    'message' => 'Inventory updated.',
                    'data' => $data,
                ];
            }

            $errors = $data['Errors'] ?? [];
            $errors = is_array($errors) ? $errors : [$errors];
            $messages = [];
            foreach ($errors as $err) {
                $messages[] = $this->parseEbayError(is_array($err) ? $err : ['ShortMessage' => (string) $err]);
            }
            $msg = implode('; ', array_filter($messages)) ?: 'ReviseInventoryStatus failed.';

            return ['success' => false, 'message' => $msg, 'data' => $data];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @return array{success: bool, message: string, sample_item_id?: string|null}
     */
    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Configure EBAY_3_APP_ID, EBAY_3_CERT_ID, and EBAY_3_REFRESH_TOKEN in .env.',
            ];
        }

        try {
            $token = $this->generateBearerToken();
            if (empty($token)) {
                return ['success' => false, 'message' => 'Failed to generate eBay 3 bearer token.'];
            }

            $itemId = null;
            if (Schema::hasTable('ebay_3_metrics')) {
                $itemId = Ebay3Metric::query()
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
                'message' => 'Connected. Bearer token generated (no sample item_id in ebay_3_metrics yet).',
                'sample_item_id' => null,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Connection test failed: '.$e->getMessage()];
        }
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
            EbaySellAccountPolicies::defaultsForChannel('ebaythree')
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
            EbaySellAccountPolicies::defaultsForChannel('ebaythree'),
            [
                'shipping' => $payload['shipping_policy_id'] ?? '',
                'payment' => $payload['payment_policy_id'] ?? '',
                'return' => $payload['return_policy_id'] ?? '',
            ]
        );
    }
}
