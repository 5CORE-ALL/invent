<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use App\Services\Concerns\ResolvesBulletPointIdentifier;
use App\Services\Support\SavesMarketplaceVideoMetrics;
use App\Services\Support\VideoMasterMarketplaceMethods;
use App\Support\Marketplace\WayfairPartnerClassCatalog;

class WayfairApiService
{
    use ResolvesBulletPointIdentifier;
    use SavesMarketplaceVideoMetrics;
    use VideoMasterMarketplaceMethods;

    protected $token;
 protected $authUrl = 'https://sso.auth.wayfair.com/oauth/token';
    protected $graphqlUrl = 'https://api.wayfair.com/v1/graphql';
     protected $clientId;
    protected $clientSecret;
    protected $audience;
    protected $accessToken;
    protected $grantType = 'client_credentials';
    private ?string $unscopedToken = null;
    private string $lastItemGroupLookupError = '';

    public function __construct()
    {
        $this->clientId = config('services.wayfair.client_id');
        $this->clientSecret = config('services.wayfair.client_secret');
        $this->audience = config('services.wayfair.audience');
    }

    /**
     * Authenticate with Wayfair and get access token (no scope). Lazy — not called from constructor.
     */
    protected function authenticate()
    {
        if (! empty($this->accessToken)) {
            return $this->accessToken;
        }

        $this->accessToken = $this->getAccessTokenWithScope(null);

        return $this->accessToken;
    }

    /**
     * Get access token, optionally with a specific scope (e.g. for catalog updates).
     * Use when catalog mutation returns "Access Denied" – set WAYFAIR_CATALOG_SCOPE or run wayfair:test-scopes.
     *
     * @param string|null $scope Optional scope, e.g. write:catalog_items. If null, uses config catalog_scope.
     * @return string JWT access token
     */
    public function getAccessTokenWithScope(?string $scope = null): string
    {
        // Trim defensively – stray whitespace/newlines/quotes pasted into .env are a common
        // cause of Wayfair returning {"error":"invalid_client"}.
        $clientId = trim((string) config('services.wayfair.client_id'), " \t\n\r\0\x0B\"'");
        $clientSecret = trim((string) config('services.wayfair.client_secret'), " \t\n\r\0\x0B\"'");

        if ($clientId === '' || $clientSecret === '') {
            throw new \Exception('Wayfair credentials missing: set WAYFAIR_CLIENT_ID and WAYFAIR_CLIENT_SECRET in .env (and run `php artisan config:clear`).');
        }

        $payload = [
            'grant_type' => 'client_credentials',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
        ];
        $audience = trim((string) config('services.wayfair.audience'));
        if ($audience !== '') {
            $payload['audience'] = $audience;
        }
        $scopeToUse = $scope ?? config('services.wayfair.catalog_scope');
        if ($scopeToUse !== null && $scopeToUse !== '') {
            $payload['scope'] = $scopeToUse;
        }

        $response = $this->oauthHttpClient()
            ->asForm()
            ->post($this->authUrl, $payload);

        if ($response->failed()) {
            $body = $response->body();
            $hint = '';
            if (stripos($body, 'invalid_client') !== false) {
                $hint = ' [Wayfair rejected the credentials. Verify WAYFAIR_CLIENT_ID / WAYFAIR_CLIENT_SECRET / WAYFAIR_AUDIENCE in production .env, '
                    . 'check for stray whitespace or quotes, then run `php artisan config:clear`. '
                    . 'If the secret was rotated in the Wayfair partner portal, update it here.]';
            }
            throw new \Exception('Failed to authenticate with Wayfair API: ' . $body . $hint);
        }

        return (string) $response->json('access_token');
    }

    /**
     * HTTP client for Wayfair OAuth (longer timeout + retries for slow/unstable networks).
     */
    protected function oauthHttpClient(): \Illuminate\Http\Client\PendingRequest
    {
        $retries = max(1, (int) config('services.wayfair.oauth_retries', 3));
        $retryDelayMs = 3000;

        return Http::withoutVerifying()
            ->connectTimeout((int) config('services.wayfair.connect_timeout', 30))
            ->timeout((int) config('services.wayfair.http_timeout', 90))
            ->retry($retries, $retryDelayMs, throw: false);
    }

    /**
     * HTTP client for Wayfair GraphQL / feed API calls.
     */
    public function apiHttpClient(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withoutVerifying()
            ->connectTimeout((int) config('services.wayfair.connect_timeout', 30))
            ->timeout((int) config('services.wayfair.http_timeout', 90))
            ->retry(3, 2000, throw: false);
    }

    /**
     * Short, no-retry client for class/taxonomy lookups so publish cannot sit on a 502.
     */
    private function lookupHttpClient(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withoutVerifying()
            ->connectTimeout(8)
            ->timeout(15);
    }

    /**
     * Token for the Product Catalog API. Wayfair grants catalog permissions to the application
     * itself (audience https://api.wayfair.com/, no scope), so a scope is only sent when
     * WAYFAIR_CATALOG_SCOPE is explicitly configured.
     */
    protected function getTokenForCatalog(): string
    {
        $configured = trim((string) config('services.wayfair.catalog_scope', ''));
        if ($configured === '') {
            return $this->unscopedToken();
        }
        try {
            return $this->getAccessTokenWithScope($configured);
        } catch (\Throwable $e) {
            $msg = strtolower($e->getMessage());
            if (! str_contains($msg, 'invalid_scope') && ! str_contains($msg, 'invalid scope') && ! str_contains($msg, 'access_denied')) {
                throw $e;
            }

            return $this->unscopedToken();
        }
    }

    private function unscopedToken(): string
    {
        if ($this->unscopedToken === null || $this->unscopedToken === '') {
            $this->unscopedToken = $this->getAccessTokenWithScope('');
        }

        return $this->unscopedToken;
    }

    /**
     * Push one SKU price through the Wayfair pricing feed.
     *
     * Always returns ['success' => bool, 'message' => string, ...]. It used to return the raw
     * response JSON, which is null for an empty / non-JSON / error body, so callers treated every
     * rejected push as "pushed" and stamped the new price as live on the pricing page.
     *
     * @return array{success: bool, message: string, status?: int, body?: mixed}
     */
    public function updatePrice(string $sku, float $price)
    {
        $sku = trim($sku);
        if ($sku === '' || ! ($price > 0)) {
            return ['success' => false, 'message' => 'Wayfair price push needs a SKU and a price above 0.'];
        }

        $partNumber = htmlspecialchars($sku, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $amount = number_format($price, 2, '.', '');

        // Build XML for pricing feed
        $xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<PriceFeed xmlns="http://api.wayfair.com/v1/pricefeed.xsd">
    <Price>
        <SupplierPartNumber>{$partNumber}</SupplierPartNumber>
        <PriceAmount>{$amount}</PriceAmount>
        <CurrencyCode>USD</CurrencyCode>
    </Price>
</PriceFeed>
XML;

        $response = $this->apiHttpClient()
            ->withToken($this->authenticate())
            ->attach('file', $xml, 'price_feed.xml')
            ->post('https://api.wayfair.com/v1/feeds/pricing');

        $json = $response->json();
        $status = $response->status();
        $apiErrors = is_array($json) ? ($json['errors'] ?? $json['error'] ?? null) : null;

        if ($response->failed() || ! empty($apiErrors)) {
            $detail = is_array($apiErrors)
                ? $this->formatWayfairGraphqlErrors(array_is_list($apiErrors) ? $apiErrors : [$apiErrors])
                : (is_string($apiErrors) && $apiErrors !== '' ? $apiErrors : mb_substr(trim((string) $response->body()), 0, 300));
            Log::warning('Wayfair price push rejected', [
                'sku' => $sku,
                'price' => $amount,
                'status' => $status,
                'body' => mb_substr((string) $response->body(), 0, 500),
            ]);

            return [
                'success' => false,
                'status' => $status,
                'message' => 'Wayfair rejected the price push (HTTP '.$status.')'.($detail !== '' ? ': '.$detail : '.'),
                'body' => $json,
            ];
        }

        Log::info('Wayfair price push accepted', ['sku' => $sku, 'price' => $amount, 'status' => $status]);

        return [
            'success' => true,
            'status' => $status,
            'message' => 'Price $'.$amount.' submitted to Wayfair for SKU: '.$sku,
            'body' => $json,
        ];
    }



     private function getAccessToken()
    {
        $response = $this->oauthHttpClient()->asForm()->post($this->authUrl, [
            'grant_type' => $this->grantType,
            'audience' => $this->audience,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
        ]);

        return $response->successful() ? ($response->json()['access_token'] ?? null) : null;
    }


    public function getInventory()
    {
        // OLD CODE - Product Catalog API (Not Working)
        // $limit = 100;
        // $offset = 0;
        // $inventoryUrl = 'https://api.wayfair.io/v1/product-catalog-api/graphql';
        // $allInventory = [];
        // do {
        //     $query = <<<'GRAPHQL'
        //     GRAPHQL;
        //     $response = Http::withoutVerifying()->withToken($this->getAccessToken())->post($inventoryUrl, [
        //         'query' => $query,
        //         'variables' => [
        //             'limit' => $limit,
        //             'offset' => $offset,
        //         ]
        //     ]);
        //     if (!$response->successful()) {
        //         throw new \Exception("Wayfair API Error: " . $response->body());
        //     }
        //     $inventoryItems = $response->json()['data']['inventory'] ?? [];
        //     if (empty($inventoryItems)) {
        //         break;
        //     }
        //     $allInventory = array_merge($allInventory, $inventoryItems);
        //     $offset += $limit;
        // } while (count($inventoryItems) === $limit);
        // return array_map(function ($item) {
        //     return [
        //         'sku' => $item['supplierPartNumber'] ?? null,
        //         'quantity' => $item['quantityOnHand'] ?? 0,
        //     ];
        // }, $allInventory);

        // NEW CODE - Purchase Orders API (Working)
        $limit = 100;
        $offset = 0;
        $allOrders = [];
        $allProducts = [];

        do {
            $query = <<<'GRAPHQL'
            query GetPurchaseOrders($limit: Int!, $offset: Int!) {
                purchaseOrders(
                    limit: $limit,
                    offset: $offset
                ) {
                    poNumber
                    poDate
                    estimatedShipDate
                    products {
                        partNumber
                        quantity
                        price
                    }
                }
            }
            GRAPHQL;

            $response = Http::withoutVerifying()
                ->withToken($this->authenticate())
                ->post($this->graphqlUrl, [
                    'query' => $query,
                    'variables' => [
                        'limit' => $limit,
                        'offset' => $offset,
                    ]
                ]);

            if (!$response->successful()) {
                throw new \Exception("Wayfair API Error: " . $response->body());
            }

            $data = $response->json();
            $orders = $data['data']['purchaseOrders'] ?? [];

            if (empty($orders)) {
                break;
            }

            foreach ($orders as $order) {
                $allOrders[] = $order;
                if (!empty($order['products'])) {
                    foreach ($order['products'] as $product) {
                        $allProducts[] = [
                            'sku' => $product['partNumber'] ?? null,
                            'quantity' => $product['quantity'] ?? 0,
                            'price' => $product['price'] ?? 0,
                            'po_number' => $order['poNumber'] ?? null,
                            'po_date' => $order['poDate'] ?? null,
                        ];
                    }
                }
            }

            $offset += $limit;
        } while (count($orders) === $limit);

        return [
            'total_orders' => count($allOrders),
            'total_products' => count($allProducts),
            'products' => $allProducts,
        ];
    }

    /**
     * Update product title (item name) on Wayfair via Product Catalog GraphQL API.
     * Uses updateMarketSpecificCatalogItems mutation then polls statusOfUpdateRequest until COMPLETED.
     *
     * @param string $sku Supplier part number (SKU)
     * @param string $title New item name / title
     * @return array{success: bool, message: string}
     */
    public function updateTitle(string $sku, string $title): array
    {
        $sku = trim($sku);
        $title = trim($title);
        if ($sku === '' || $title === '') {
            return ['success' => false, 'message' => 'SKU and title are required.'];
        }

        try {
            $token = $this->getTokenForCatalog();
            if (! $token) {
                return ['success' => false, 'message' => 'Wayfair authentication failed.'];
            }

            $lastMessage = 'Wayfair: failed to submit title update or get requestId.';
            foreach ($this->wayfairSkuCandidates($sku) as $candidate) {
                $submitted = $this->submitTitleUpdate($token, $candidate, $title);
                if (($submitted['request_id'] ?? null) !== null) {
                    $polled = $this->pollUpdateStatus($token, (string) $submitted['request_id'], $candidate);
                    if (! empty($polled['success'])) {
                        return $polled;
                    }
                    $lastMessage = (string) ($polled['message'] ?? $lastMessage);
                    continue;
                }
                if (trim((string) ($submitted['message'] ?? '')) !== '') {
                    $lastMessage = (string) $submitted['message'];
                }
                if (! empty($submitted['denied'])) {
                    break;
                }
            }

            return ['success' => false, 'message' => $lastMessage];
        } catch (\Throwable $e) {
            Log::error('Wayfair updateTitle exception: ' . $e->getMessage(), [
                'sku' => $sku,
                'trace' => $e->getTraceAsString(),
            ]);
            return ['success' => false, 'message' => 'Exception: ' . $e->getMessage()];
        }
    }

    /**
     * Step 1: Submit updateMarketSpecificCatalogItems mutation; returns requestId or error.
     *
     * @return array{request_id: ?string, message: string, denied?: bool}
     */
    private function submitTitleUpdate(string $token, string $sku, string $title): array
    {
        Log::info('Wayfair - Submitting title update (GraphQL)', ['sku' => $sku]);

        return $this->submitCatalogUpdate(
            $token,
            'updateMarketSpecificCatalogItems',
            'UpdateMarketSpecificCatalogItemsInput',
            [
                'marketContext' => $this->wayfairMarketContext(),
                'supplierId' => (string) $this->liveSupplierId(),
                'catalogItemsToUpdate' => [['supplierPartNumber' => $sku, 'itemName' => $title]],
                'validateOnly' => false,
            ],
            $sku
        );
    }

    /**
     * @param  list<mixed>|array<string, mixed>  $errors
     */
    private function formatWayfairGraphqlErrors(array $errors): string
    {
        $parts = [];
        foreach ($errors as $error) {
            if (is_string($error)) {
                $parts[] = $error;
                continue;
            }
            if (! is_array($error)) {
                continue;
            }
            $msg = trim((string) ($error['message'] ?? ''));
            if ($msg !== '') {
                $parts[] = $msg;
            }
        }

        return $parts !== [] ? implode(' | ', $parts) : 'unknown GraphQL error';
    }

    /**
     * @return list<string>
     */
    private function wayfairSkuCandidates(string $sku): array
    {
        $sku = trim($sku);
        $stripped = ltrim($sku, "- \t");
        $out = [];
        foreach ([
            $sku,
            $stripped,
            str_replace(' ', '', $sku),
            str_replace(' ', '', $stripped),
            preg_replace('/\s+/', '-', $sku) ?: '',
            preg_replace('/\s+/', '-', $stripped) ?: '',
            $this->normalizePartNumber($sku),
            $this->normalizePartNumber($stripped),
            $this->normalizePartNumber(str_replace(['-', '_'], ' ', $stripped)),
            strtoupper(str_replace([' ', '-', '_'], '', $stripped)),
        ] as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate !== '' && ! in_array($candidate, $out, true)) {
                $out[] = $candidate;
            }
        }

        if (Schema::hasTable('wayfair_pricing_prices') && Schema::hasColumn('wayfair_pricing_prices', 'sku')) {
            $pricing = DB::table('wayfair_pricing_prices')
                ->where(function ($q) use ($out) {
                    $q->whereIn('sku', $out);
                    foreach ($out as $candidate) {
                        $q->orWhereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($candidate)]);
                    }
                })
                ->value('sku');
            $fromPricing = trim((string) ($pricing ?? ''));
            if ($fromPricing !== '' && ! in_array($fromPricing, $out, true)) {
                array_unshift($out, $fromPricing);
            }
        }

        if (Schema::hasTable('wayfair_metrics') && Schema::hasColumn('wayfair_metrics', 'sku')) {
            $row = DB::table('wayfair_metrics')
                ->where(function ($q) use ($out) {
                    $q->whereIn('sku', $out);
                    foreach ($out as $candidate) {
                        $q->orWhereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($candidate)]);
                    }
                })
                ->first();
            $fromDb = trim((string) ($row->sku ?? ''));
            if ($fromDb !== '' && ! in_array($fromDb, $out, true)) {
                array_unshift($out, $fromDb);
            }
        }

        return $out;
    }

    /**
     * Step 2: Poll statusOfUpdateRequest until COMPLETED or max attempts; return success/failure with message.
     */
    private function pollUpdateStatus(string $token, string $requestId, string $sku, int $maxAttempts = 10, string $successMessage = ''): array
    {
        $successMessage = $successMessage !== '' ? $successMessage : "Title updated for SKU: {$sku}.";
        $url = config('services.wayfair.product_catalog_graphql_url', 'https://api.wayfair.io/v1/product-catalog-api/graphql');
        $query = <<<'GRAPHQL'
        query StatusOfUpdateRequest($input: StatusOfUpdateRequestInput!) {
          statusOfUpdateRequest(input: $input) {
            requestId
            status
            problems {
              code
              title
              detail
              catalogEntityIdentifier
              catalogEntityProperty
              inputValue
            }
            successfulUpdates {
              entityIdentifier
              catalogEntityProperty
            }
          }
        }
        GRAPHQL;

        for ($i = 0; $i < $maxAttempts; $i++) {
            $data = $this->postCatalogGraphql($token, (string) $url, $query, [
                'input' => ['requestId' => $requestId, 'supplierId' => (string) $this->liveSupplierId()],
            ]);
            $errors = $data['errors'] ?? null;
            if ($errors) {
                Log::warning('Wayfair - GraphQL errors on status poll', ['requestId' => $requestId, 'errors' => $errors]);
                return ['success' => false, 'message' => 'Wayfair accepted the update (request '.$requestId.') but the status check failed: ' . $this->wayfairErrorText(is_array($errors) ? $errors : [], 'statusOfUpdateRequest')];
            }

            $statusPayload = $data['data']['statusOfUpdateRequest'] ?? null;
            if ($statusPayload === null) {
                return ['success' => false, 'message' => 'Wayfair: no status in response.'];
            }

            $status = $statusPayload['status'] ?? '';
            $problems = $statusPayload['problems'] ?? [];

            Log::debug('Wayfair - Poll status', ['requestId' => $requestId, 'status' => $status, 'attempt' => $i + 1]);

            if (strtoupper($status) === 'COMPLETED') {
                if (empty($problems)) {
                    Log::info('Wayfair catalog update completed', ['sku' => $sku, 'requestId' => $requestId]);
                    return ['success' => true, 'message' => $successMessage];
                }
                $msg = $this->formatProblemsMessage($problems);
                Log::warning('Wayfair - Update completed with problems', ['sku' => $sku, 'problems' => $problems]);
                return ['success' => false, 'message' => 'Wayfair: ' . $msg];
            }

            if (in_array(strtoupper($status), ['FAILED', 'BLOCKED'], true)) {
                $msg = $this->formatProblemsMessage($problems);
                Log::warning('Wayfair - Update failed', ['sku' => $sku, 'problems' => $problems]);
                return ['success' => false, 'message' => 'Wayfair: ' . $msg];
            }

            if ($i < $maxAttempts - 1) {
                sleep(2);
            }
        }

        Log::warning('Wayfair - Poll timeout', ['requestId' => $requestId, 'sku' => $sku]);
        return ['success' => false, 'message' => 'Wayfair: timeout waiting for update to complete.'];
    }

    private function formatProblemsMessage(array $problems): string
    {
        $parts = [];
        foreach ($problems as $p) {
            $detail = $p['detail'] ?? $p['title'] ?? $p['code'] ?? json_encode($p);
            if (! empty($p['catalogEntityProperty'])) {
                $detail = $p['catalogEntityProperty'].': '.$detail;
            }
            $parts[] = $detail;
        }
        return implode('; ', $parts) ?: 'Update had errors.';
    }

    /**
     * Push bullet lines as the item group's feature bullets. No truncation.
     *
     * @return array{success: bool, message: string}
     */
    public function updateBulletPoints(string $identifier, string $bulletPoints): array
    {
        $bulletPoints = trim($bulletPoints);
        if (trim($identifier) === '' || $bulletPoints === '') {
            return ['success' => false, 'message' => 'SKU (or supplier part number) and bullet points are required.'];
        }

        $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $bulletPoints))));
        if ($lines === []) {
            return ['success' => false, 'message' => 'No bullet lines found.'];
        }

        return $this->updateItemGroupContent($identifier, ['featureBullets' => $lines], 'Bullet points');
    }

    /**
     * Push the description as the item group's marketing copy.
     *
     * @param  list<string>  $imageUrls
     * @return array{success: bool, message: string}
     */
    public function updateProductDescription(string $identifier, string $description, array $imageUrls = []): array
    {
        $description = trim($description);
        if (trim($identifier) === '' || $description === '') {
            return ['success' => false, 'message' => 'SKU and description are required.'];
        }

        $copy = self::marketingCopyText($description);
        if ($copy === '') {
            return ['success' => false, 'message' => 'No description content found.'];
        }

        return $this->updateItemGroupContent($identifier, ['marketingCopy' => $copy], 'Description');
    }

    /**
     * Feature bullets and marketing copy live on the item group, not the item
     * (UpdateCatalogItemInput only accepts itemName / attributes). Uses
     * updateMarketSpecificCatalogItemGroups when the SKU's listing id is known, else the
     * SKU-keyed product description update.
     *
     * @param  array{featureBullets?: list<string>, marketingCopy?: string}  $content
     * @return array{success: bool, message: string}
     */
    private function updateItemGroupContent(string $identifier, array $content, string $label): array
    {
        $sku = $this->resolveWayfairMetricSku($identifier);

        try {
            $token = $this->getTokenForCatalog();
            if (! $token) {
                return ['success' => false, 'message' => 'Wayfair authentication failed.'];
            }

            $result = $this->sendItemGroupContent($token, $sku, $content, $label);
            if (! $result['success']) {
                $filled = $this->fillRequiredGroupContentFromMaster($result['message'], $content, [$identifier, $sku]);
                if ($filled !== $content) {
                    Log::info('Wayfair content retry with Product Master fields', ['sku' => $sku, 'added' => array_keys(array_diff_key($filled, $content))]);
                    $retry = $this->sendItemGroupContent($token, $sku, $filled, $label);
                    if ($retry['success']) {
                        $retry['message'] .= ' Missing required '.implode(' / ', array_keys(array_diff_key($filled, $content))).' filled from Product Master.';
                    }
                    $result = $retry;
                }
            }

            if ($result['success']) {
                $this->saveGroupContentToWayfairMetrics($sku, $content);
            }

            return $result;
        } catch (\Throwable $e) {
            Log::error('Wayfair '.$label.' update', ['sku' => $sku, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Wayfair: '.$e->getMessage()];
        }
    }

    /**
     * @param  array{featureBullets?: list<string>, marketingCopy?: string}  $content
     * @return array{success: bool, message: string}
     */
    private function sendItemGroupContent(string $token, string $sku, array $content, string $label): array
    {
        $messages = [];
        $done = $label.' updated on Wayfair for SKU '.$sku.'.';

        $groupId = $this->wayfairItemGroupId($sku);
        if ($groupId !== '') {
            $submitted = $this->submitCatalogUpdate(
                $token,
                'updateMarketSpecificCatalogItemGroups',
                'UpdateMarketSpecificCatalogItemGroupsInput',
                [
                    'supplierId' => (string) $this->liveSupplierId(),
                    'marketContext' => $this->wayfairMarketContext(),
                    'catalogItemGroupsToUpdate' => [array_merge(['itemGroupId' => $groupId], $content)],
                    'validateOnly' => false,
                ],
                $sku
            );
            if ($submitted['request_id'] !== null) {
                $polled = $this->pollUpdateStatus($token, $submitted['request_id'], $sku, 10, $done);
                if ($polled['success']) {
                    return $polled;
                }
                $messages[] = $polled['message'];
            } else {
                $messages[] = $submitted['message'];
            }
        } else {
            $reason = $this->lastItemGroupLookupError !== ''
                ? 'catalog lookup failed: '.$this->lastItemGroupLookupError
                : 'part number not found in supplier '.$this->liveSupplierId().'\'s Wayfair catalog (tried '.implode(', ', array_slice($this->wayfairSkuCandidates($sku), 0, 6)).')';
            $messages[] = 'Wayfair item group id for SKU '.$sku.' not resolved ('.$reason.'); used the part-number description API instead.';
        }

        $fallback = $this->submitProductDescriptionUpdate($token, $sku, $content, $done);
        if ($fallback['success']) {
            return $fallback;
        }
        $messages[] = $fallback['message'];

        return ['success' => false, 'message' => implode(' ', array_unique(array_filter($messages)))];
    }

    /**
     * SKU-keyed product description mutation (featureBullets / marketingCopy by supplier part number).
     *
     * @param  array{featureBullets?: list<string>, marketingCopy?: string}  $content
     * @return array{success: bool, message: string}
     */
    private function submitProductDescriptionUpdate(string $token, string $sku, array $content, string $done): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return ['success' => false, 'message' => 'Wayfair description API: no supplier part number to update.'];
        }
        $url = (string) config('services.wayfair.product_catalog_graphql_url', 'https://api.wayfair.io/v1/product-catalog-api/graphql');
        $selection = '(input: $input) { transactionId success errors { index code message } }';

        $result = $this->productDescriptionGraphql(
            $token,
            $url,
            'mutation UpdateProductDescription($input: UpdateProductDescriptionInput!) { productDescription { update'.$selection.' } }',
            'mutation UpdateProductDescription($input: UpdateProductDescriptionInput!) { update'.$selection.' }',
            'update',
            [
                'input' => [
                    'supplierId' => $this->liveSupplierId(),
                    'marketContext' => $this->wayfairMarketContext(),
                    'updates' => [array_merge(['supplierPartNumbers' => [$sku]], $content)],
                ],
            ]
        );
        if ($result['errors'] !== []) {
            Log::warning('Wayfair product description update GraphQL errors', ['sku' => $sku, 'errors' => $result['errors']]);

            return ['success' => false, 'message' => 'Wayfair description API: '.$this->wayfairErrorText($result['errors'], 'productDescription.update')];
        }

        $payload = $result['payload'];
        $errors = is_array($payload['errors'] ?? null) ? $payload['errors'] : [];
        $transactionId = trim((string) ($payload['transactionId'] ?? ''));
        if ($errors !== [] || empty($payload['success']) || $transactionId === '') {
            Log::warning('Wayfair product description update rejected', ['sku' => $sku, 'response' => $payload]);

            return [
                'success' => false,
                'message' => 'Wayfair description API: '.($errors !== [] ? $this->descriptionErrorText($errors) : 'rejected without a transaction id.'),
            ];
        }

        $statusSelection = '(request: $request) { transactionId status errors { code message } updatedGroups { sku supplierPartNumbers result errors { code message } } }';

        for ($i = 0; $i < 8; $i++) {
            if ($i > 0) {
                sleep(2);
            }
            $status = $this->productDescriptionGraphql(
                $token,
                $url,
                'query UpdateStatus($request: UpdateProductDescriptionStatusRequest!) { productDescription { updateStatus'.$statusSelection.' } }',
                'query UpdateStatus($request: UpdateProductDescriptionStatusRequest!) { updateStatus'.$statusSelection.' }',
                'updateStatus',
                ['request' => ['supplierId' => $this->liveSupplierId(), 'transactionId' => $transactionId]]
            );
            if ($status['errors'] !== []) {
                Log::warning('Wayfair product description status errors', ['sku' => $sku, 'transactionId' => $transactionId, 'errors' => $status['errors']]);

                return [
                    'success' => true,
                    'message' => 'Wayfair accepted the update for SKU '.$sku.' (transaction '.$transactionId.') but its status could not be read: '
                        .$this->wayfairErrorText($status['errors'], 'productDescription.updateStatus'),
                ];
            }
            $row = $status['payload'];
            $state = strtoupper((string) ($row['status'] ?? ''));
            $problems = [];
            foreach (array_merge([$row], is_array($row['updatedGroups'] ?? null) ? $row['updatedGroups'] : []) as $part) {
                foreach (is_array($part['errors'] ?? null) ? $part['errors'] : [] as $err) {
                    $problems[] = trim((string) ($err['message'] ?? $err['code'] ?? ''));
                }
                if (strtoupper((string) ($part['result'] ?? '')) === 'FAILED' && empty($part['errors'])) {
                    $problems[] = 'item group '.($part['sku'] ?? '').' failed';
                }
            }
            $problems = array_values(array_filter($problems));

            if ($state === 'PROCESSED') {
                return $problems === []
                    ? ['success' => true, 'message' => $done]
                    : ['success' => false, 'message' => 'Wayfair: '.implode('; ', $problems)];
            }
            if ($state === 'REJECTED') {
                Log::warning('Wayfair product description update rejected', ['sku' => $sku, 'status' => $row]);

                return ['success' => false, 'message' => 'Wayfair rejected the update: '.($problems !== [] ? implode('; ', $problems) : 'no reason given.')];
            }
        }

        return ['success' => true, 'message' => 'Wayfair accepted the update for SKU '.$sku.' (transaction '.$transactionId.'); it is still processing.'];
    }

    /**
     * Runs a product description operation in Wayfair's documented nested form
     * (productDescription { update / updateStatus }); the top-level field is only tried when
     * the gateway reports the nested field as unknown.
     *
     * @param  array<string, mixed>  $variables
     * @return array{payload: array<string, mixed>, errors: list<mixed>}
     */
    private function productDescriptionGraphql(string $token, string $url, string $nested, string $flat, string $field, array $variables): array
    {
        $json = $this->postCatalogGraphql($token, $url, $nested, $variables);
        $errors = is_array($json['errors'] ?? null) ? array_values($json['errors']) : [];
        $payload = $json['data']['productDescription'][$field] ?? null;
        if (! is_array($payload) && $errors !== [] && $this->isUnknownFieldError($errors)) {
            $json = $this->postCatalogGraphql($token, $url, $flat, $variables);
            $errors = is_array($json['errors'] ?? null) ? array_values($json['errors']) : [];
            $payload = $json['data'][$field] ?? null;
        }
        if (is_array($payload)) {
            if ($errors !== []) {
                Log::info('Wayfair productDescription partial errors', ['field' => $field, 'errors' => $errors]);
            }

            return ['payload' => $payload, 'errors' => []];
        }

        return [
            'payload' => [],
            'errors' => $errors !== [] ? $errors : [['message' => 'Wayfair returned no '.$field.' result.']],
        ];
    }

    /**
     * @param  list<mixed>  $errors
     */
    private function isUnknownFieldError(array $errors): bool
    {
        $text = strtolower($this->formatWayfairGraphqlErrors($errors));

        return str_contains($text, 'fieldundefined')
            || str_contains($text, 'cannot query field')
            || (str_contains($text, 'productdescription') && (str_contains($text, 'undefined') || str_contains($text, 'validation')));
    }

    /**
     * Wayfair description API error codes, with what each means for the user.
     *
     * @param  list<mixed>  $errors
     */
    private function descriptionErrorText(array $errors): string
    {
        $meaning = [
            'CAT-UPDPRDDESC-400' => 'validation failed',
            'CAT-UPDPRDDESC-401' => 'update for this part is unauthorized: the part number is not in supplier '.$this->liveSupplierId().'\'s catalog, or the API app lacks write-product-generic-description',
            'CAT-UPDPRDDESC-403' => 'descriptions for this part can only be updated in its primary Wayfair market, not '.$this->wayfairMarketContext()['locale'],
            'CAT-UPDPRDDESC-500' => 'Wayfair server error, retry later',
        ];
        $parts = [];
        foreach ($errors as $error) {
            if (! is_array($error)) {
                $parts[] = (string) $error;
                continue;
            }
            $code = strtoupper(trim((string) ($error['code'] ?? '')));
            $msg = trim((string) ($error['message'] ?? ''));
            $parts[] = trim($msg.(isset($meaning[$code]) ? ' ('.$code.': '.$meaning[$code].')' : ($code !== '' ? ' ('.$code.')' : '')));
        }

        return implode('; ', array_filter($parts)) ?: 'rejected.';
    }

    /**
     * When Wayfair rejects a content update because the other item group field is missing,
     * add it from Product Master and retry once.
     *
     * @param  array{featureBullets?: list<string>, marketingCopy?: string}  $content
     * @param  list<string>  $skus
     * @return array{featureBullets?: list<string>, marketingCopy?: string}
     */
    private function fillRequiredGroupContentFromMaster(string $message, array $content, array $skus): array
    {
        $m = mb_strtolower($message);
        if (! preg_match('/required|missing|must|incomplete|empty|at least/', $m)) {
            return $content;
        }
        $needsCopy = ! isset($content['marketingCopy']) && preg_match('/marketing|description|copy/', $m);
        $needsBullets = ! isset($content['featureBullets']) && preg_match('/bullet|feature/', $m);
        if (! $needsCopy && ! $needsBullets) {
            return $content;
        }

        foreach (array_unique(array_filter(array_map('trim', $skus))) as $sku) {
            try {
                $hydrated = \App\Support\Marketplace\ListingManagerAmazonHydrator::hydrate($sku, false);
            } catch (\Throwable) {
                continue;
            }
            if ($needsCopy) {
                $copy = self::marketingCopyText((string) ($hydrated['description'] ?? ''));
                if ($copy !== '') {
                    $content['marketingCopy'] = $copy;
                    $needsCopy = false;
                }
            }
            if ($needsBullets) {
                $bullets = array_values(array_filter(array_map(
                    static fn ($b) => trim((string) $b),
                    is_array($hydrated['bullets'] ?? null) ? $hydrated['bullets'] : []
                )));
                if ($bullets !== []) {
                    $content['featureBullets'] = $bullets;
                    $needsBullets = false;
                }
            }
            if (! $needsCopy && ! $needsBullets) {
                break;
            }
        }

        return $content;
    }

    /**
     * Wayfair item group id (= listing id, the Wayfair SKU such as "WVT1567") for a supplier
     * part number, via supplierCatalogItems. When the catalog read itself fails, falls back to
     * the Wayfair SKU saved locally in wayfair_listing_statuses (listing id / buyer link).
     */
    private function wayfairItemGroupId(string $sku): string
    {
        $this->lastItemGroupLookupError = '';
        $cacheKey = 'wayfair.item_group_id.'.md5(mb_strtolower($sku));
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $query = <<<'GRAPHQL'
        query ($input: SupplierCatalogItemsInput!) {
          supplierCatalogItems(input: $input) {
            ... on SupplierCatalogItems {
              catalogItems {
                supplierPartNumber
                listings { listingId }
              }
            }
            ... on SupplierCatalogItemsError {
              httpError { code message }
              internalError { code message }
            }
          }
        }
        GRAPHQL;

        $candidates = $this->wayfairSkuCandidates($sku);
        $url = (string) config('services.wayfair.product_catalog_graphql_url', 'https://api.wayfair.io/v1/product-catalog-api/graphql');
        $input = [
            'filter' => ['supplierPartNumbers' => array_slice($candidates, 0, 25)],
            'paginationOptions' => ['page' => 1, 'pageSize' => 25],
        ];
        $json = $this->catalogGraphqlRequest($url, $query, ['input' => $input]);
        if (! empty($json['errors']) && stripos($this->formatGraphqlErrors($json['errors']), 'supplierid') !== false) {
            $json = $this->catalogGraphqlRequest($url, $query, ['input' => $input + ['supplierId' => (string) $this->liveSupplierId()]]);
        }

        $error = '';
        if ($json === []) {
            $error = 'no response from Wayfair';
        } elseif (! empty($json['errors'])) {
            $error = $this->wayfairErrorText($json['errors'], 'supplierCatalogItems');
        } else {
            $node = is_array($json['data']['supplierCatalogItems'] ?? null) ? $json['data']['supplierCatalogItems'] : [];
            foreach (['httpError', 'internalError'] as $key) {
                $msg = trim((string) ($node[$key]['message'] ?? ''));
                if ($msg !== '' && $error === '') {
                    $error = $msg.(isset($node[$key]['code']) ? ' ('.$node[$key]['code'].')' : '');
                }
            }
        }

        if ($error !== '') {
            Log::info('Wayfair item group lookup failed', ['sku' => $sku, 'error' => $error]);
            $local = $this->localWayfairListingId($candidates);
            if ($local !== '') {
                return $local;
            }
            $this->lastItemGroupLookupError = $error;

            return '';
        }

        $want = array_map(fn ($c) => $this->normalizePartNumber((string) $c), $candidates);
        $items = $json['data']['supplierCatalogItems']['catalogItems'] ?? [];
        foreach (is_array($items) ? $items : [] as $item) {
            if (! in_array($this->normalizePartNumber((string) ($item['supplierPartNumber'] ?? '')), $want, true)) {
                continue;
            }
            foreach (is_array($item['listings'] ?? null) ? $item['listings'] : [] as $listing) {
                $id = trim((string) ($listing['listingId'] ?? ''));
                if ($id !== '') {
                    Cache::put($cacheKey, $id, now()->addDay());

                    return $id;
                }
            }
        }

        return '';
    }

    /**
     * Wayfair SKU saved for any of the part-number candidates: an explicit listing id that looks like
     * a Wayfair SKU (request ids are UUIDs and are skipped) or the "-abc1234.html" tail of the buyer link.
     *
     * @param  list<string>  $candidates
     */
    private function localWayfairListingId(array $candidates): string
    {
        try {
            if (! Schema::hasTable('wayfair_listing_statuses')) {
                return '';
            }
            $upper = array_values(array_unique(array_filter(array_map(fn ($c) => $this->normalizePartNumber((string) $c), $candidates))));
            if ($upper === []) {
                return '';
            }
            $rows = DB::table('wayfair_listing_statuses')
                ->whereIn(DB::raw('UPPER(TRIM(sku))'), $upper)
                ->orderByDesc('id')
                ->limit(10)
                ->pluck('value');
        } catch (\Throwable $e) {
            Log::debug('Wayfair local listing id lookup failed', ['error' => $e->getMessage()]);

            return '';
        }

        foreach ($rows as $raw) {
            $value = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
            foreach (['item_group_id', 'wayfair_sku', 'listing_id'] as $key) {
                $id = strtoupper(trim((string) ($value[$key] ?? '')));
                if ($id !== '' && preg_match('/^[A-Z]{1,6}\d{3,}$/', $id)) {
                    return $id;
                }
            }
            $link = (string) ($value['buyer_link'] ?? '');
            if ($link !== '' && preg_match('/-([a-z]{1,6}\d{3,})\.html/i', $link, $m)) {
                return strtoupper($m[1]);
            }
        }

        return '';
    }

    /**
     * Submit an updateCatalogEntitiesMutations mutation; returns requestId or Wayfair's error text.
     *
     * @param  array<string, mixed>  $input
     * @return array{request_id: ?string, message: string, denied?: bool}
     */
    private function submitCatalogUpdate(string $token, string $field, string $inputType, array $input, string $sku): array
    {
        $url = (string) config('services.wayfair.product_catalog_graphql_url', 'https://api.wayfair.io/v1/product-catalog-api/graphql');
        $mutation = 'mutation ($input: '.$inputType.'!) { updateCatalogEntitiesMutations { '.$field.'(input: $input) { requestId } } }';

        $json = $this->postCatalogGraphql($token, $url, $mutation, ['input' => $input]);
        if (! empty($json['errors'])) {
            Log::warning('Wayfair '.$field.' GraphQL errors', ['sku' => $sku, 'errors' => $json['errors']]);

            return [
                'request_id' => null,
                'message' => 'Wayfair ('.$field.'): '.$this->wayfairErrorText($json['errors'], $field),
                'denied' => $this->isPermissionError($json['errors']),
            ];
        }

        $requestId = $json['data']['updateCatalogEntitiesMutations'][$field]['requestId'] ?? null;
        if ($requestId === null || $requestId === '') {
            Log::warning('Wayfair '.$field.' returned no requestId', ['sku' => $sku, 'response' => $json]);

            return ['request_id' => null, 'message' => 'Wayfair ('.$field.'): no requestId returned. '.mb_substr((string) json_encode($json), 0, 300)];
        }

        return ['request_id' => (string) $requestId, 'message' => ''];
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    private function postCatalogGraphql(string $token, string $url, string $query, array $variables): array
    {
        $send = function (string $bearer) use ($url, $query, $variables): array {
            $response = $this->apiHttpClient()
                ->withToken($bearer)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                    'X-SELECTED-SUPPLIER-ID' => (string) $this->liveSupplierId(),
                ])
                ->post($url, ['query' => $query, 'variables' => $variables === [] ? new \stdClass : $variables]);

            $json = $response->json();
            if (! is_array($json)) {
                return ['errors' => [['message' => 'HTTP '.$response->status().': '.mb_substr($response->body(), 0, 300)]]];
            }

            return $json;
        };

        $json = $send($token);
        if (! empty($json['errors']) && $this->isPermissionError($json['errors'])
            && trim((string) config('services.wayfair.catalog_scope', '')) !== '') {
            try {
                $plain = $this->unscopedToken();
            } catch (\Throwable) {
                $plain = '';
            }
            if ($plain !== '' && $plain !== $token) {
                $json = $send($plain);
            }
        }

        return $json;
    }

    /**
     * @param  array<int|string, mixed>  $errors
     */
    private function isPermissionError(array $errors): bool
    {
        foreach ($errors as $error) {
            if (is_array($error) && in_array(strtoupper((string) ($error['extensions']['errorType'] ?? $error['extensions']['code'] ?? '')), ['PERMISSION_DENIED', 'FORBIDDEN', 'UNAUTHORIZED', 'UNAUTHENTICATED'], true)) {
                return true;
            }
        }
        $text = strtolower($this->formatWayfairGraphqlErrors($errors));

        return str_contains($text, 'access denied') || str_contains($text, 'permission') || str_contains($text, 'unauthorized') || str_contains($text, 'forbidden');
    }

    /**
     * Wayfair GraphQL error text with an actionable hint for permission errors.
     *
     * @param  array<int|string, mixed>  $errors
     */
    private function wayfairErrorText(array $errors, string $operation = ''): string
    {
        $text = $this->formatWayfairGraphqlErrors($errors);
        if (preg_match('/non[- ]?null|wrongly returned a null/i', $text)) {
            $supplier = $this->liveSupplierId();

            return 'Wayfair returned no result for '.($operation !== '' ? $operation : 'this request')
                .' (its server returned null without an error reason). This usually means the request was refused internally: most often the Wayfair API app WAYFAIR_CLIENT_ID is not granted '
                .$this->wayfairPermissionName($operation).' for supplier '.$supplier
                .' (grant it under Partner Home > Developer > Supplier Integration Status > Catalog API), or the part number is not in supplier '.$supplier.'\'s Wayfair catalog.';
        }
        if ($this->isPermissionError($errors)) {
            $text .= ' — '.$this->wayfairPermissionHint($operation);
        }

        return $text;
    }

    private function wayfairPermissionHint(string $operation): string
    {
        $supplier = $this->liveSupplierId();

        return 'the token is valid (production audience https://api.wayfair.com/, supplier '.$supplier.'), but the Wayfair API app WAYFAIR_CLIENT_ID is not granted '
            .$this->wayfairPermissionName($operation).' for supplier '.$supplier.'. A Partner Home admin must grant it under Developer > Supplier Integration Status > Catalog API'
            .' (if it is not offered there, ask Wayfair at CatalogAPIOnboarding@wayfair.com to enable it for this app), then retry.';
    }

    private function wayfairPermissionName(string $operation): string
    {
        return match (true) {
            $operation === 'productDescription.updateStatus' => "'read-product-generic-description-update-status'",
            str_starts_with($operation, 'productDescription') => "'write-product-generic-description' (plus 'read-product-generic-description-update-status')",
            $operation === 'supplierCatalogItems' => "'read-product-catalog'",
            $operation === 'updateCatalogItemsMedia' => "media write access (Wayfair's permission list calls it 'write-media-upload-from-url')",
            in_array($operation, ['updateMarketSpecificCatalogItems', 'updateMarketSpecificCatalogItemGroups', 'statusOfUpdateRequest'], true) => 'catalog item/group update access (title, attributes, item-group content)',
            default => 'the Catalog API permission for this operation',
        };
    }

    /**
     * @return array{locale: string, country: string, brand: string}
     */
    private function wayfairMarketContext(): array
    {
        return [
            'locale' => (string) config('services.wayfair.locale', 'en-US'),
            'country' => (string) config('services.wayfair.country', 'UNITED_STATES'),
            'brand' => (string) config('services.wayfair.brand', 'WAYFAIR'),
        ];
    }

    private function resolveWayfairMetricSku(string $identifier): string
    {
        $sku = trim($identifier);
        if (Schema::hasTable('wayfair_metrics')) {
            $row = $this->findMetricRowBySkuOrAlternateIds('wayfair_metrics', $identifier, [
                'supplier_part_number',
                'supplier_sku',
                'catalog_supplier_part_number',
            ]);
            if ($row && ! empty($row->sku)) {
                $sku = trim((string) $row->sku);
            }
        }

        return $sku;
    }

    /** Wayfair marketing copy is plain text; keep paragraph / list breaks from editor HTML. */
    private static function marketingCopyText(string $html): string
    {
        $text = preg_replace('#<br\s*/?>#i', "\n", $html) ?? $html;
        $text = preg_replace('#</(p|div|li|h[1-6]|tr)>#i', "\n", $text) ?? $text;
        $text = preg_replace('#<li[^>]*>#i', '• ', $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s*\n\s*/u', "\n", $text) ?? $text;

        return trim(preg_replace('/\n{3,}/', "\n\n", $text) ?? $text);
    }

    /**
     * @param  array{featureBullets?: list<string>, marketingCopy?: string}  $content
     */
    private function saveGroupContentToWayfairMetrics(string $sku, array $content): void
    {
        try {
            if ($sku === '' || ! Schema::hasTable('wayfair_metrics')) {
                return;
            }
            $update = [];
            if (isset($content['featureBullets']) && Schema::hasColumn('wayfair_metrics', 'bullet_points')) {
                $update['bullet_points'] = implode("\n", $content['featureBullets']);
            }
            if (isset($content['marketingCopy']) && Schema::hasColumn('wayfair_metrics', 'description_master')) {
                $update['description_master'] = $content['marketingCopy'];
            }
            if ($update !== []) {
                DB::table('wayfair_metrics')->where('sku', $sku)->update($update);
            }
        } catch (\Throwable $e) {
            Log::debug('Wayfair metrics content save failed', ['sku' => $sku, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Description Master: load Wayfair description (metrics first, then key-feature bullets as HTML list).
     *
     * @return array{success: bool, message: string, html?: string, source?: string}
     */
    public function fetchDescriptionHtml(string $identifier): array
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return ['success' => false, 'message' => 'SKU is required.'];
        }

        if (Schema::hasTable('wayfair_metrics')) {
            $row = $this->findMetricRowBySkuOrAlternateIds('wayfair_metrics', $identifier, [
                'supplier_part_number',
                'supplier_sku',
                'catalog_supplier_part_number',
            ]);
            if ($row) {
                $master = trim((string) ($row->description_master ?? ''));
                if ($master !== '') {
                    return [
                        'success' => true,
                        'message' => 'Wayfair description loaded from metrics.',
                        'html' => $master,
                        'source' => 'metrics',
                    ];
                }
                $bullets = trim((string) ($row->bullet_points ?? ''));
                if ($bullets !== '') {
                    return [
                        'success' => true,
                        'message' => 'Wayfair key features loaded from metrics.',
                        'html' => \App\Services\Support\DescriptionWithImagesFormatter::linesToEditorHtml($bullets),
                        'source' => 'metrics_bullets',
                    ];
                }
            }
        }

        return ['success' => false, 'message' => 'No Wayfair description found for this SKU.'];
    }

    /**
     * Push catalog image URLs for a Wayfair SKU through the Product Catalog mutation.
     *
     * @param  list<string>  $imageUrls
     * @return array{success: bool, message: string, normalized_urls?: list<string>}
     */
    public function updateListingImages(string $identifier, array $imageUrls): array
    {
        $urls = array_slice(array_values(array_unique(array_filter(array_map('trim', $imageUrls), fn ($url) => $url !== ''))), 0, 12);
        if (trim($identifier) === '' || $urls === []) {
            return ['success' => false, 'message' => 'SKU and at least one image URL are required.'];
        }

        $sku = trim($identifier);
        if (Schema::hasTable('wayfair_metrics')) {
            $row = $this->findMetricRowBySkuOrAlternateIds('wayfair_metrics', $identifier, [
                'supplier_part_number',
                'supplier_sku',
                'catalog_supplier_part_number',
            ]);
            if ($row && ! empty($row->sku)) {
                $sku = trim((string) $row->sku);
            }
        }

        try {
            $token = $this->getTokenForCatalog();
            if (! $token) {
                return ['success' => false, 'message' => 'Wayfair authentication failed.'];
            }

            $submitted = $this->submitMediaUpdate($token, $sku, $urls, 'IMAGE');
            if ($submitted['request_id'] === null) {
                return ['success' => false, 'message' => $submitted['message']];
            }

            $result = $this->pollUpdateStatus($token, $submitted['request_id'], $sku, 10, count($urls).' image(s) sent to Wayfair for SKU '.$sku.' (first image set as lead).');
            if (! ($result['success'] ?? false)) {
                return $result;
            }

            $saved = $this->saveImageUrlsToWayfairMetrics($sku, $urls);
            if (! $saved) {
                $result['message'] = ($result['message'] ?? 'Wayfair images updated.').' Metrics save failed.';
            }
            $result['normalized_urls'] = $urls;

            return $result;
        } catch (\Throwable $e) {
            Log::error('Wayfair updateListingImages', ['sku' => $sku, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @param  list<string>  $images
     * @return array{success: bool, message: string, normalized_urls?: list<string>}
     */
    public function updateImages(string $identifier, array $images): array
    {
        return $this->updateListingImages($identifier, $images);
    }

    /**
     * Push catalog video URLs for a Wayfair SKU through the Product Catalog mutation.
     *
     * @param  list<string>  $videoUrls
     * @return array{success: bool, message: string, normalized_urls?: list<string>}
     */
    public function updateListingVideos(string $identifier, array $videoUrls): array
    {
        $urls = array_slice(array_values(array_unique(array_filter(array_map('trim', $videoUrls), fn ($url) => $url !== ''))), 0, 5);
        if (trim($identifier) === '' || $urls === []) {
            return ['success' => false, 'message' => 'SKU and at least one video URL are required.'];
        }

        $sku = trim($identifier);
        if (Schema::hasTable('wayfair_metrics')) {
            $row = $this->findMetricRowBySkuOrAlternateIds('wayfair_metrics', $identifier, [
                'supplier_part_number',
                'supplier_sku',
                'catalog_supplier_part_number',
            ]);
            if ($row && ! empty($row->sku)) {
                $sku = trim((string) $row->sku);
            }
        }

        try {
            $token = $this->getTokenForCatalog();
            if (! $token) {
                return ['success' => false, 'message' => 'Wayfair authentication failed.'];
            }

            $submitted = $this->submitMediaUpdate($token, $sku, $urls, 'VIDEO');
            if ($submitted['request_id'] === null) {
                return ['success' => false, 'message' => $submitted['message']];
            }

            $result = $this->pollUpdateStatus($token, $submitted['request_id'], $sku, 10, count($urls).' video(s) sent to Wayfair for SKU '.$sku.'.');
            if (! ($result['success'] ?? false)) {
                return $result;
            }

            $saved = $this->saveVideoUrlsToMetricsRow('wayfair_metrics', $sku, $urls);
            if (! $saved) {
                $result['message'] = ($result['message'] ?? 'Wayfair videos updated.').' Metrics save failed.';
            }
            $result['normalized_urls'] = $urls;

            return $result;
        } catch (\Throwable $e) {
            Log::error('Wayfair updateListingVideos', ['sku' => $sku, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @param  list<string>  $videos
     * @return array{success: bool, message: string, normalized_urls?: list<string>}
     */
    public function updateVideos(string $identifier, array $videos, string $mode = 'replace'): array
    {
        return $this->updateListingVideos($identifier, $videos);
    }

    /**
     * Media is not part of UpdateCatalogItemInput; it goes through updateCatalogItemsMedia
     * (one row per URL, applies to every market context). First image becomes the lead.
     *
     * @param  list<string>  $urls
     * @return array{request_id: ?string, message: string}
     */
    private function submitMediaUpdate(string $token, string $sku, array $urls, string $mediaType): array
    {
        $rows = [];
        foreach (array_values($urls) as $i => $mediaUrl) {
            $row = [
                        'supplierPartNumber' => $sku,
                'mediaUrl' => $mediaUrl,
                'mediaType' => $mediaType,
            ];
            if ($mediaType === 'IMAGE') {
                $row['leadImageOverride'] = $i === 0;
            }
            $rows[] = $row;
        }

        return $this->submitCatalogUpdate(
            $token,
            'updateCatalogItemsMedia',
            'UpdateCatalogItemsMediaInput',
            [
                'supplierId' => (string) $this->liveSupplierId(),
                'catalogItemsToUpdate' => $rows,
                'validateOnly' => false,
            ],
            $sku
        );
    }

    /**
     * @param  list<string>  $images
     */
    private function saveImageUrlsToWayfairMetrics(string $sku, array $images): bool
    {
        try {
            if ($sku === '' || ! Schema::hasTable('wayfair_metrics') || ! Schema::hasColumn('wayfair_metrics', 'sku')) {
                return false;
            }
            $payload = json_encode(array_values($images), JSON_UNESCAPED_SLASHES);
            if ($payload === false) {
                return false;
            }

            $update = [];
            if (Schema::hasColumn('wayfair_metrics', 'image_urls')) {
                $update['image_urls'] = $payload;
            }
            if (Schema::hasColumn('wayfair_metrics', 'image_master_json')) {
                $update['image_master_json'] = $payload;
            }
            if ($update === []) {
                return false;
            }
            if (Schema::hasColumn('wayfair_metrics', 'updated_at')) {
                $update['updated_at'] = now();
            }

            \Illuminate\Support\Facades\DB::table('wayfair_metrics')->updateOrInsert(['sku' => $sku], $update);
            if (Schema::hasColumn('wayfair_metrics', 'created_at')) {
                \Illuminate\Support\Facades\DB::table('wayfair_metrics')->where('sku', $sku)->whereNull('created_at')->update(['created_at' => now()]);
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Wayfair image_urls save failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Look up SKUs on Wayfair (catalog inventory, then purchase-order history).
     *
     * @param  list<string>  $skus
     * @return array{
     *     items: array<string, array{sku: string, quantity: int, price: float|null}>,
     *     source: string,
     *     error: string|null
     * }
     */
    public function lookupInventoryBySkus(array $skus): array
    {
        $wanted = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $norm = $this->normalizePartNumber($sku);
            if ($norm !== '' && ! isset($wanted[$norm])) {
                $wanted[$norm] = $sku;
            }
        }

        if ($wanted === []) {
            return ['items' => [], 'source' => 'none', 'error' => null];
        }

        $error = null;

        $listedOnly = [];
        try {
            $fromSupplier = $this->lookupFromSupplierCatalog(array_values($wanted));
            if ($fromSupplier['items'] !== []) {
                $hasRealQty = false;
                foreach ($fromSupplier['items'] as $item) {
                    if ((int) ($item['quantity'] ?? 0) > 0) {
                        $hasRealQty = true;
                        break;
                    }
                }
                // Supplier catalog confirms the SKU is listed but hardcodes qty 0.
                // Do not treat that as live on-hand — fall through to inventory queries.
                if ($hasRealQty) {
                    return $fromSupplier;
                }
                $listedOnly = $fromSupplier['items'];
            }
            if (! empty($fromSupplier['error'])) {
                $error = $fromSupplier['error'];
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage();
            Log::warning('Wayfair lookupInventoryBySkus supplierCatalog failed', ['error' => $error]);
        }

        try {
            $fromCatalog = $this->lookupInventoryFromCatalog(array_keys($wanted));
            if ($fromCatalog['items'] !== []) {
                return $fromCatalog;
            }
            if (! empty($fromCatalog['error'])) {
                $error = $fromCatalog['error'];
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage();
            Log::warning('Wayfair lookupInventoryBySkus catalog failed', ['error' => $error]);
        }

        try {
            $fromPo = $this->lookupInventoryFromPurchaseOrders(array_keys($wanted));
            if ($fromPo['items'] !== []) {
                return $fromPo;
            }
            if ($error === null && ! empty($fromPo['error'])) {
                $error = $fromPo['error'];
            }
        } catch (\Throwable $e) {
            $error = $error ?: $e->getMessage();
            Log::warning('Wayfair lookupInventoryBySkus PO failed', ['error' => $e->getMessage()]);
        }

        if ($listedOnly !== []) {
            return ['items' => $listedOnly, 'source' => 'supplier_catalog', 'error' => $error];
        }

        return ['items' => [], 'source' => 'none', 'error' => $error];
    }

    protected function normalizePartNumber(string $sku): string
    {
        $s = str_replace(["\xC2\xA0", "\xE2\x80\xAF", "\xA0"], ' ', $sku);
        $s = preg_replace('/\s+/u', ' ', trim($s));

        return strtoupper((string) $s);
    }

    /**
     * Live catalog lookup via Supplier Catalog API (part number in catalog = listed).
     *
     * @param  list<string>  $skus
     * @return array{items: array<string, array{sku: string, quantity: int, price: float|null}>, source: string, error: string|null}
     */
    protected function lookupFromSupplierCatalog(array $skus): array
    {
        $token = $this->authenticate();
        $url = 'https://api.wayfair.io/v1/supplier-catalog-api/graphql';
        $supplierId = (int) config('services.wayfair.supplier_id');
        $query = <<<'GRAPHQL'
        query ($supplierId: Int!, $filter: ProductFilter, $paginationOptions: PaginationOptions) {
          supplierCatalog(supplierId: $supplierId, filter: $filter, paginationOptions: $paginationOptions) {
            pageInfo { page pageSize hasNextPage totalPages }
            products {
              productId
              supplierPartNumber
              status
              skus { sku displaySku isLive status }
            }
          }
        }
        GRAPHQL;

        $items = [];
        $lastError = null;

        foreach (array_chunk(array_values($skus), 25) as $chunk) {
            $response = $this->apiHttpClient()
                ->withToken($token)
                ->withHeaders([
                    'X-SELECTED-SUPPLIER-ID' => (string) $supplierId,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])
                ->post($url, [
                    'query' => $query,
                    'variables' => [
                        'supplierId' => $supplierId,
                        'filter' => [
                            'supplierPartNumber' => ['in' => $chunk],
                        ],
                        'paginationOptions' => [
                            'page' => 1,
                            'pageSize' => 25,
                        ],
                    ],
                ]);

            $json = $response->json();
            if (! empty($json['errors'])) {
                $lastError = $this->formatGraphqlErrors($json['errors']);
                if (stripos($lastError, 'permission') !== false || stripos($lastError, 'denied') !== false) {
                    return ['items' => $items, 'source' => 'supplier_catalog', 'error' => $lastError];
                }
                continue;
            }

            $products = $json['data']['supplierCatalog']['products'] ?? [];
            if (! is_array($products)) {
                continue;
            }

            foreach ($products as $product) {
                if (! is_array($product)) {
                    continue;
                }
                $part = trim((string) ($product['supplierPartNumber'] ?? ''));
                $status = strtoupper((string) ($product['status'] ?? ''));
                $liveSku = false;
                foreach (($product['skus'] ?? []) as $skuRow) {
                    if (! is_array($skuRow)) {
                        continue;
                    }
                    if (! empty($skuRow['isLive']) || strtoupper((string) ($skuRow['status'] ?? '')) === 'LIVE') {
                        $liveSku = true;
                    }
                    foreach ([$skuRow['sku'] ?? '', $skuRow['displaySku'] ?? ''] as $alt) {
                        $altNorm = $this->normalizePartNumber((string) $alt);
                        if ($altNorm !== '') {
                            $items[$altNorm] = [
                                'sku' => trim((string) $alt) !== '' ? trim((string) $alt) : $part,
                                'quantity' => 0,
                                'price' => null,
                            ];
                        }
                    }
                }
                if ($part === '') {
                    continue;
                }
                if ($status === 'UNPURCHASABLE' && ! $liveSku) {
                    continue;
                }
                $items[$this->normalizePartNumber($part)] = [
                    'sku' => $part,
                    'quantity' => 0,
                    'price' => null,
                ];
            }
        }

        return ['items' => $items, 'source' => 'supplier_catalog', 'error' => $lastError];
    }

    /**
     * @param  list<string>  $wantedUpper
     * @return array{items: array<string, array{sku: string, quantity: int, price: float|null}>, source: string, error: string|null}
     */
    protected function lookupInventoryFromCatalog(array $wantedUpper): array
    {
        $wantedSet = array_fill_keys($wantedUpper, true);
        $token = $this->getTokenForCatalog();
        $urls = array_values(array_unique(array_filter([
            (string) config('services.wayfair.product_catalog_graphql_url', 'https://api.wayfair.io/v1/product-catalog-api/graphql'),
            $this->graphqlUrl,
        ])));

        $lastError = null;
        foreach ($urls as $url) {
            $batched = $this->queryInventoryByPartNumbers($url, $token, $wantedUpper);
            if (! empty($batched['error']) && empty($batched['items'])) {
                $lastError = $batched['error'];
            }
            if ($batched['items'] !== []) {
                return ['items' => $batched['items'], 'source' => 'catalog', 'error' => null];
            }

            $paged = $this->queryPaginatedInventory($url, $token, $wantedSet);
            if (! empty($paged['error']) && empty($paged['items'])) {
                $lastError = $paged['error'];
            }
            if ($paged['items'] !== []) {
                return ['items' => $paged['items'], 'source' => 'catalog', 'error' => null];
            }
        }

        return ['items' => [], 'source' => 'catalog', 'error' => $lastError];
    }

    /**
     * @param  list<string>  $wantedUpper
     * @return array{items: array<string, array{sku: string, quantity: int, price: float|null}>, error: ?string}
     */
    protected function queryInventoryByPartNumbers(string $url, string $token, array $wantedUpper): array
    {
        $items = [];
        $lastError = null;
        $chunks = array_chunk($wantedUpper, 50);

        $queries = [
            <<<'GRAPHQL'
            query InventoryByParts($parts: [String!]!) {
              inventory(supplierPartNumbers: $parts) {
                supplierPartNumber
                quantityOnHand
              }
            }
            GRAPHQL,
            <<<'GRAPHQL'
            query InventoryByFilter($parts: [String!]!) {
              inventory(filter: { supplierPartNumbers: $parts }) {
                supplierPartNumber
                quantityOnHand
              }
            }
            GRAPHQL,
        ];

        foreach ($chunks as $chunk) {
            $chunkFound = false;
            foreach ($queries as $query) {
                $res = $this->graphqlPost($url, $token, $query, ['parts' => array_values($chunk)]);
                if (! empty($res['json']['errors'])) {
                    $lastError = $this->formatGraphqlErrors($res['json']['errors']);
                    continue;
                }
                if (! $res['ok']) {
                    $lastError = 'HTTP '.$res['status'].': '.$res['body'];
                    continue;
                }
                $rows = $res['json']['data']['inventory'] ?? null;
                if (! is_array($rows)) {
                    continue;
                }
                $chunkFound = true;
                foreach ($rows as $row) {
                    $mapped = $this->mapInventoryRow($row);
                    if ($mapped !== null) {
                        $items[$mapped['key']] = $mapped['item'];
                    }
                }
                break;
            }
            if (! $chunkFound && $items === []) {
                return ['items' => [], 'error' => $lastError];
            }
        }

        return ['items' => $items, 'error' => $lastError];
    }

    /**
     * @param  array<string, true>  $wantedSet
     * @return array{items: array<string, array{sku: string, quantity: int, price: float|null}>, error: ?string}
     */
    protected function queryPaginatedInventory(string $url, string $token, array $wantedSet): array
    {
        $query = <<<'GRAPHQL'
        query GetInventory($limit: Int!, $offset: Int!) {
          inventory(limit: $limit, offset: $offset) {
            supplierPartNumber
            quantityOnHand
          }
        }
        GRAPHQL;

        $items = [];
        $limit = 100;
        $offset = 0;
        $lastError = null;

        for ($page = 0; $page < 250; $page++) {
            $res = $this->graphqlPost($url, $token, $query, [
                'limit' => $limit,
                'offset' => $offset,
            ]);
            if (! empty($res['json']['errors'])) {
                $lastError = $this->formatGraphqlErrors($res['json']['errors']);
                break;
            }
            if (! $res['ok']) {
                $lastError = 'HTTP '.$res['status'].': '.$res['body'];
                break;
            }
            $rows = $res['json']['data']['inventory'] ?? [];
            if (! is_array($rows) || $rows === []) {
                break;
            }
            foreach ($rows as $row) {
                $mapped = $this->mapInventoryRow($row);
                if ($mapped === null) {
                    continue;
                }
                if (isset($wantedSet[$mapped['key']])) {
                    $items[$mapped['key']] = $mapped['item'];
                }
            }
            if (count($rows) < $limit) {
                break;
            }
            $offset += $limit;
        }

        return ['items' => $items, 'error' => $lastError];
    }

    /**
     * @param  list<string>  $wantedUpper
     * @return array{items: array<string, array{sku: string, quantity: int, price: float|null}>, source: string, error: string|null}
     */
    protected function lookupInventoryFromPurchaseOrders(array $wantedUpper): array
    {
        $wantedSet = array_fill_keys($wantedUpper, true);
        $po = $this->getInventory();
        $items = [];
        foreach (($po['products'] ?? []) as $product) {
            $sku = $this->normalizePartNumber((string) ($product['sku'] ?? ''));
            if ($sku === '' || ! isset($wantedSet[$sku])) {
                continue;
            }
            $qty = (int) ($product['quantity'] ?? 0);
            $price = isset($product['price']) && is_numeric($product['price']) ? (float) $product['price'] : null;
            if (! isset($items[$sku])) {
                $items[$sku] = [
                    'sku' => (string) ($product['sku'] ?? $sku),
                    'quantity' => $qty,
                    'price' => $price,
                ];
            } else {
                $items[$sku]['quantity'] += $qty;
                if ($items[$sku]['price'] === null && $price !== null) {
                    $items[$sku]['price'] = $price;
                }
            }
        }

        return ['items' => $items, 'source' => 'purchase_orders', 'error' => null];
    }

    /**
     * @param  mixed  $row
     * @return array{key: string, item: array{sku: string, quantity: int, price: float|null}}|null
     */
    protected function mapInventoryRow($row): ?array
    {
        if (! is_array($row)) {
            return null;
        }
        $sku = trim((string) ($row['supplierPartNumber'] ?? $row['sku'] ?? ''));
        if ($sku === '') {
            return null;
        }

        return [
            'key' => $this->normalizePartNumber($sku),
            'item' => [
                'sku' => $sku,
                'quantity' => (int) ($row['quantityOnHand'] ?? $row['quantity'] ?? 0),
                'price' => isset($row['price']) && is_numeric($row['price']) ? (float) $row['price'] : null,
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $errors
     */
    protected function formatGraphqlErrors(array $errors): string
    {
        $parts = [];
        foreach ($errors as $err) {
            if (is_array($err) && isset($err['message'])) {
                $parts[] = (string) $err['message'];
            }
        }

        return $parts !== [] ? implode('; ', $parts) : 'GraphQL error';
    }

    /**
     * Advanced Shipment Notice. Tells Wayfair this PO has shipped. Does not read or change the order pull.
     *
     * @param  array<string, mixed>  $notice
     * @return array{success: bool, message: string, handle?: string, status?: string}
     */
    public function sendShipNotice(array $notice): array
    {
        $mutation = <<<'GRAPHQL'
        mutation shipment($notice: ShipNoticeInput!) {
          purchaseOrders {
            shipment(notice: $notice) {
              id
              handle
              status
              submittedAt
              completedAt
              errorCount
              errors { key message }
            }
          }
        }
        GRAPHQL;

        try {
            $token = $this->getAccessTokenWithScope(null);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
        if ($token === '') {
            return ['success' => false, 'message' => 'Wayfair token was empty.'];
        }

        $res = $this->graphqlPost($this->graphqlUrl, $token, $mutation, ['notice' => $notice]);
        $json = $res['json'];
        $errors = is_array($json['errors'] ?? null) ? $json['errors'] : [];
        $shipment = $json['data']['purchaseOrders']['shipment'] ?? null;
        $noticeErrors = is_array($shipment) && is_array($shipment['errors'] ?? null) ? $shipment['errors'] : [];
        $parts = [];
        foreach (array_merge($errors, $noticeErrors) as $err) {
            if (! is_array($err)) {
                continue;
            }
            $msg = trim((string) ($err['message'] ?? ''));
            if ($msg !== '') {
                $parts[] = $msg;
            }
        }
        if (! $res['ok'] && $parts === []) {
            $parts[] = 'HTTP '.$res['status'];
        }
        $status = is_array($shipment) ? trim((string) ($shipment['status'] ?? '')) : '';
        $handle = is_array($shipment) ? trim((string) ($shipment['handle'] ?? $shipment['id'] ?? '')) : '';
        if ($parts !== [] || ! is_array($shipment)) {
            return ['success' => false, 'message' => $parts !== [] ? implode('; ', $parts) : 'Wayfair returned no shipment result.', 'status' => $status];
        }

        return ['success' => true, 'message' => 'ASN accepted ('.$status.').', 'handle' => $handle, 'status' => $status];
    }

    /**
     * Ship-from address Wayfair holds for one PO. Used only by the ASN send. A failure here does not affect the order pull.
     *
     * @return array{supplierId: int, name: string, street1: string, street2: string, city: string, state: string, postal: string}|null
     */
    public function shipFromForPo(string $poNumber): ?array
    {
        $poNumber = trim($poNumber);
        if ($poNumber === '') {
            return null;
        }
        $cacheKey = 'wayfair.ship-from.'.strtoupper($poNumber);
        $cached = Cache::get($cacheKey);
        if ($cached === 'miss') {
            return null;
        }
        if (is_array($cached)) {
            return $cached;
        }

        $query = <<<'GRAPHQL'
        query ShipFrom($po: [String]) {
          getDropshipPurchaseOrders(limit: 1, poNumbers: $po) {
            supplierId
            supplierName
            supplierAddress1
            supplierAddress2
            supplierCity
            supplierState
            supplierPostalCode
            warehouse { id name }
          }
        }
        GRAPHQL;

        try {
            $token = $this->getAccessTokenWithScope(null);
            $res = $this->graphqlPost($this->graphqlUrl, $token, $query, ['po' => [$poNumber]]);
        } catch (\Throwable $e) {
            Log::warning('Wayfair ship-from lookup failed', ['po' => $poNumber, 'error' => $e->getMessage()]);
            Cache::put($cacheKey, 'miss', now()->addMinutes(30));

            return null;
        }

        $row = $res['json']['data']['getDropshipPurchaseOrders'][0] ?? null;
        if (! is_array($row) || trim((string) ($row['supplierAddress1'] ?? '')) === '') {
            Cache::put($cacheKey, 'miss', now()->addMinutes(30));

            return null;
        }
        $out = [
            'supplierId' => (int) ($row['supplierId'] ?? $row['warehouse']['id'] ?? 0),
            'name' => trim((string) ($row['supplierName'] ?? $row['warehouse']['name'] ?? 'Warehouse')),
            'street1' => trim((string) $row['supplierAddress1']),
            'street2' => trim((string) ($row['supplierAddress2'] ?? '')),
            'city' => trim((string) ($row['supplierCity'] ?? '')),
            'state' => trim((string) ($row['supplierState'] ?? '')),
            'postal' => trim((string) ($row['supplierPostalCode'] ?? '')),
        ];
        Cache::put($cacheKey, $out, now()->addHours(12));

        return $out;
    }

    /**
     * @return array{ok: bool, json: array, body: string, status: int}
     */
    /**
     * Read-only raw GraphQL call against the Product Catalog API (used by wayfair:probe-catalog).
     *
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    public function catalogQueryRaw(string $query, array $variables = []): array
    {
        $url = (string) config('services.wayfair.product_catalog_graphql_url', 'https://api.wayfair.io/v1/product-catalog-api/graphql');

        return $this->catalogGraphqlRequest($url, $query, $variables);
    }

    protected function graphqlPost(string $url, string $token, string $query, array $variables = []): array
    {
        $response = $this->apiHttpClient()
            ->withToken($token)
            ->withHeaders(['Content-Type' => 'application/json', 'Accept' => 'application/json'])
            ->post($url, [
                'query' => $query,
                // The catalog API rejects `[]` ("ArrayList cannot be cast to Map"); it needs `{}`.
                'variables' => $variables === [] ? new \stdClass : $variables,
            ]);

        $json = $response->json();

        return [
            'ok' => $response->successful(),
            'json' => is_array($json) ? $json : [],
            'body' => $response->body(),
            'status' => $response->status(),
        ];
    }

    public function isConfigured(): bool
    {
        $clientId = trim((string) config('services.wayfair.client_id'), " \t\n\r\0\x0B\"'");
        $clientSecret = trim((string) config('services.wayfair.client_secret'), " \t\n\r\0\x0B\"'");

        return $clientId !== '' && $clientSecret !== '';
    }

    /**
     * @return array{success: bool, message: string, sample_count?: int}
     */
    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Wayfair credentials missing (WAYFAIR_CLIENT_ID / WAYFAIR_CLIENT_SECRET).',
            ];
        }

        try {
            $token = $this->getAccessTokenWithScope(null);
            if ($token === '') {
                return ['success' => false, 'message' => 'OAuth token request returned empty token.'];
            }

            return [
                'success' => true,
                'message' => 'Wayfair OAuth token acquired successfully.',
                'sample_count' => strlen($token),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Wayfair OAuth failed: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Push inventory to Wayfair via GraphQL inventory.save (differential feed).
     * Always sends dryRun: false so accepted feeds actually update on-hand qty.
     *
     * @param  array<int, array{sku: string, quantity: int}>  $items
     * @return array{pushed: int, failed: int, message: string, skus: list<string>}
     */
    public function updateItemInventoryBulk(array $items, string $feedKind = 'DIFFERENTIAL'): array
    {
        if ($items === []) {
            return ['pushed' => 0, 'failed' => 0, 'message' => 'No items to push.', 'skus' => []];
        }

        try {
            $token = $this->authenticate();
        } catch (\Throwable $e) {
            Log::error('WayfairApiService: inventory push auth failed', ['error' => $e->getMessage()]);

            return [
                'pushed' => 0,
                'failed' => count($items),
                'message' => 'Wayfair auth failed: '.$e->getMessage(),
                'skus' => [],
            ];
        }

        $supplierId = (int) config('services.wayfair.supplier_id', 2603);
        $feedKind = strtoupper(trim($feedKind)) === 'TRUE_UP' ? 'TRUE_UP' : 'DIFFERENTIAL';
        // First shape is the one confirmed live by `wayfair:diagnose`; the others ask for fields
        // (id, itemCount, errorCount, submittedAt) Wayfair may not expose, and are fallbacks only.
        $mutations = [
            'mutation ($inventory: [inventoryInput]!) { inventory { save(inventory: $inventory, feedKind: '.$feedKind.', dryRun: false) { handle status errors { key message } } } }',
            <<<'GRAPHQL'
            mutation saveInventory($inventory: [inventoryInput]!, $feedKind: inventoryFeedKind) {
              inventory {
                save(inventory: $inventory, feedKind: $feedKind, dryRun: false) {
                  id
                  handle
                  status
                  submittedAt
                  itemCount
                  errorCount
                  errors { key message }
                }
              }
            }
            GRAPHQL,
            <<<'GRAPHQL'
            mutation saveInventory($inventory: [inventoryInput]!, $feedKind: inventoryFeedKind) {
              inventory {
                save(inventory: $inventory, feedKind: $feedKind) {
                  id
                  handle
                  status
                  submittedAt
                  errors { key message }
                }
              }
            }
            GRAPHQL,
            <<<'GRAPHQL'
            mutation SaveInventory($inventory: [inventoryInput!]!) {
              inventory {
                save(inventory: $inventory, feedKind: DIFFERENTIAL) {
                  handle
                  submittedAt
                  errors { key message }
                }
              }
            }
            GRAPHQL,
        ];

        $pushed = 0;
        $failed = 0;
        $accepted = [];
        $lastError = null;

        foreach (array_chunk(array_values($items), 50) as $chunk) {
            $inventory = [];
            foreach ($chunk as $item) {
                $sku = trim((string) ($item['sku'] ?? ''));
                if ($sku === '') {
                    $failed++;
                    continue;
                }
                $row = [
                    'supplierPartNumber' => $sku,
                    'quantityOnHand' => max(0, (int) ($item['quantity'] ?? 0)),
                ];
                if ($supplierId > 0) {
                    $row['supplierId'] = $supplierId;
                }
                $inventory[] = $row;
            }
            if ($inventory === []) {
                continue;
            }

            $save = null;
            $usedWithFeedKindVar = false;
            foreach ($mutations as $index => $mutation) {
                $variables = ['inventory' => $inventory];
                if ($index === 1 || $index === 2) {
                    $variables['feedKind'] = $feedKind;
                    $usedWithFeedKindVar = true;
                }
                $res = $this->graphqlPost($this->graphqlUrl, $token, $mutation, $variables);
                if (! empty($res['json']['errors'])) {
                    $lastError = $this->formatGraphqlErrors($res['json']['errors']);
                    continue;
                }
                if (! $res['ok']) {
                    $lastError = 'HTTP '.$res['status'].': '.mb_substr((string) $res['body'], 0, 300);
                    continue;
                }
                $save = $res['json']['data']['inventory']['save'] ?? null;
                if (is_array($save)) {
                    break;
                }
                $lastError = 'Wayfair inventory.save returned no payload.';
            }

            if (! is_array($save)) {
                $failed += count($inventory);
                Log::warning('WayfairApiService: inventory save failed', [
                    'count' => count($inventory),
                    'error' => $lastError,
                    'feed_kind' => $feedKind,
                    'used_feed_kind_var' => $usedWithFeedKindVar,
                ]);
                // Audit only (observation; never affects the push).
                \App\Services\Wayfair\Inventory\WayfairInventoryAudit::recordFeedChunk(null, null, $feedKind, $inventory, [], (string) $lastError);
                continue;
            }

            $errorKeys = [];
            $errorMessages = [];
            $feedLevelError = false;
            foreach (is_array($save['errors'] ?? null) ? $save['errors'] : [] as $err) {
                if (! is_array($err)) {
                    continue;
                }
                $key = trim((string) ($err['key'] ?? ''));
                $msg = trim((string) ($err['message'] ?? ''));
                if ($key !== '') {
                    $errorKeys[strtoupper($key)] = true;
                    $errorMessages[strtoupper($key)] = $msg;
                } elseif ($msg !== '') {
                    $feedLevelError = true;
                }
                if ($msg !== '') {
                    $lastError = $msg;
                }
            }

            $errorCount = (int) ($save['errorCount'] ?? 0);
            $handle = trim((string) ($save['handle'] ?? $save['id'] ?? ''));
            if ($handle === '' && $errorCount > 0) {
                $feedLevelError = true;
            }

            foreach ($inventory as $row) {
                $sku = (string) $row['supplierPartNumber'];
                if ($feedLevelError || isset($errorKeys[strtoupper($sku)])) {
                    $failed++;
                } else {
                    $pushed++;
                    $accepted[] = $sku;
                }
            }

            Log::info('WayfairApiService: inventory.save chunk', [
                'handle' => $handle !== '' ? $handle : null,
                'status' => $save['status'] ?? null,
                'item_count' => $save['itemCount'] ?? count($inventory),
                'error_count' => $errorCount,
                'accepted' => count($inventory) - count($errorKeys),
            ]);

            // Audit only (observation; never affects the push).
            \App\Services\Wayfair\Inventory\WayfairInventoryAudit::recordFeedChunk(
                $handle !== '' ? $handle : null,
                isset($save['status']) ? (string) $save['status'] : null,
                $feedKind,
                $inventory,
                $errorMessages,
                $feedLevelError ? $lastError : null,
                $errorCount
            );
        }

        $message = $pushed > 0
            ? "Pushed {$pushed} inventory row(s) to Wayfair.".($failed > 0 ? " {$failed} failed." : '')
            : ('Wayfair inventory push failed'.($lastError ? ': '.$lastError : '.'));

        Log::info('WayfairApiService: updateItemInventoryBulk', [
            'pushed' => $pushed,
            'failed' => $failed,
            'handle_error' => $lastError,
            'feed_kind' => $feedKind,
        ]);

        return [
            'pushed' => $pushed,
            'failed' => $failed,
            'message' => $message,
            'skus' => $accepted,
        ];
    }

    /**
     * @return array{locale: string, country: string, brand: string}
     */
    public function marketContext(): array
    {
        return [
            'locale' => (string) config('services.wayfair.locale', 'en-US'),
            'country' => (string) config('services.wayfair.country', 'UNITED_STATES'),
            'brand' => (string) config('services.wayfair.brand', 'WAYFAIR'),
        ];
    }

    /**
     * @return array{questions: list<array<string, mixed>>, message: string}
     */
    public function getProductAdditionQuestions(int $classId): array
    {
        if ($classId <= 0 || ! WayfairPartnerClassCatalog::isUsableClassId((string) $classId)) {
            return ['questions' => [], 'message' => 'Wayfair class ID is required.'];
        }

        $cacheKey = 'wayfair.product_addition_questions.'.$classId;
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ($cached['questions'] ?? []) !== []) {
            return $cached;
        }

        $query = <<<'GRAPHQL'
        query GetQuestions($request: GetProductAdditionQuestionsRequest!) {
          productAddition {
            questions(request: $request) {
              id
              parentId
              internalName
              displayName
              answerType
              isActive
              isMultiValue
              importanceType
              isUnavailableEligible
              isNotApplicableEligible
              description
              possibleAnswers { key value }
              childQuestions {
                id
                parentId
                internalName
                displayName
                answerType
                isActive
                isMultiValue
                importanceType
                isUnavailableEligible
                isNotApplicableEligible
                description
                possibleAnswers { key value }
              }
            }
          }
        }
        GRAPHQL;

        $res = $this->productAdditionGraphql($query, [
            'request' => [
                'classId' => $classId,
                'supplierId' => (int) config('services.wayfair.supplier_id'),
                'marketContext' => $this->marketContext(),
            ],
        ]);
        $questions = $res['data']['productAddition']['questions'] ?? [];
        $out = [
            'questions' => is_array($questions) ? array_values($questions) : [],
            'message' => (string) ($res['message'] ?? ''),
        ];
        if ($out['questions'] !== []) {
            Cache::put($cacheKey, $out, 21600);
        }

        return $out;
    }

    /**
     * @return array{id: int, name: string}|null
     */
    public function getManufacturerAssociation(): ?array
    {
        $configured = (int) config('services.wayfair.manufacturer_id', 0);
        if ($configured > 0) {
            return ['id' => $configured, 'name' => 'Configured manufacturer'];
        }

        $cached = Cache::get('wayfair.manufacturer_association');
        if (is_array($cached) && (int) ($cached['id'] ?? 0) > 0) {
            return $cached;
        }

        $query = <<<'GRAPHQL'
        query brandAssociations($request: GetSupplierBrandsAssociationsRequest) {
          supplierBrand {
            brandAssociations(request: $request) {
              brands {
                id
                manufacturer { id name }
              }
            }
          }
        }
        GRAPHQL;

        $res = $this->productAdditionGraphql($query, [
            'request' => [
                'supplierId' => (int) config('services.wayfair.supplier_id'),
                'marketContext' => $this->marketContext(),
                'page' => 1,
                'pageSize' => 25,
            ],
        ]);
        $brands = $res['data']['supplierBrand']['brandAssociations']['brands'] ?? [];
        $picked = null;
        foreach (is_array($brands) ? $brands : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = (int) ($row['manufacturer']['id'] ?? $row['id'] ?? 0);
            $name = trim((string) ($row['manufacturer']['name'] ?? $row['name'] ?? ''));
            if ($id <= 0) {
                continue;
            }
            if ($picked === null || stripos($name, '5 core') !== false) {
                $picked = ['id' => $id, 'name' => $name !== '' ? $name : 'Manufacturer '.$id];
                if (stripos($name, '5 core') !== false) {
                    Cache::put('wayfair.manufacturer_association', $picked, 43200);

                    return $picked;
                }
            }
        }
        if ($picked !== null) {
            Cache::put('wayfair.manufacturer_association', $picked, 43200);

            return $picked;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array{success: bool, message: string, request_ids: list<string>}
     */
    public function submitProductAddition(array $request): array
    {
        $query = <<<'GRAPHQL'
        mutation submit($request: SubmitProductAdditionsRequest!) {
          productAddition {
            submit(request: $request) {
              requestIds
            }
          }
        }
        GRAPHQL;

        $res = $this->productAdditionGraphql($query, ['request' => $request]);
        $ids = $res['data']['productAddition']['submit']['requestIds'] ?? [];
        $requestIds = [];
        foreach (is_array($ids) ? $ids : [] as $id) {
            $id = trim((string) $id);
            if ($id !== '') {
                $requestIds[] = $id;
            }
        }
        if ($requestIds !== []) {
            return [
                'success' => true,
                'message' => 'Wayfair accepted '.count($requestIds).' product addition request(s).',
                'request_ids' => $requestIds,
            ];
        }

        return [
            'success' => false,
            'message' => $res['message'] !== ''
                ? $res['message']
                : 'Wayfair product addition returned no request IDs.',
            'request_ids' => [],
        ];
    }

    /**
     * @param  list<string>  $ids
     * @return list<array<string, mixed>>
     */
    public function getProductAdditionSubmissions(array $ids): array
    {
        $ids = array_values(array_filter(array_map('strval', $ids)));
        if ($ids === []) {
            return [];
        }

        $query = <<<'GRAPHQL'
        query submissions($request: GetProductAdditionsRequest!) {
          productAddition {
            submissions(request: $request) {
              requestId
              supplierId
              supplierPartNumber
              classId
              status
              validationStatus
              submissionStatus
              validationFlaws {
                questionId
                parentRank
                rank
                flawType
                flaw
              }
            }
          }
        }
        GRAPHQL;

        $res = $this->productAdditionGraphql($query, [
            'request' => [
                'supplierId' => (int) config('services.wayfair.supplier_id'),
                'ids' => $ids,
            ],
        ]);
        $rows = $res['data']['productAddition']['submissions'] ?? [];

        return is_array($rows) ? array_values($rows) : [];
    }

    /**
     * @param  list<string>  $skus
     * @return array{class_id: int, class_name: string}|null
     */
    public function lookupCatalogClassForSkus(array $skus): ?array
    {
        $parts = $this->catalogPartNumberVariants($skus);
        if ($parts === []) {
            return null;
        }

        $fromWorking = $this->lookupClassFromWorkingCatalog($parts);
        if ($fromWorking !== null && WayfairPartnerClassCatalog::isUsableClassId((string) ($fromWorking['class_id'] ?? ''))) {
            return $fromWorking;
        }

        $fromItems = $this->lookupClassFromSupplierCatalogItems($parts);
        if ($fromItems !== null && WayfairPartnerClassCatalog::isUsableClassId((string) ($fromItems['class_id'] ?? ''))) {
            return $fromItems;
        }

        return null;
    }

    /**
     * Read class from the supplier-catalog query used for listed SKUs, including nested SKU details.
     *
     * @param  list<string>  $parts
     * @return array{class_id: int, class_name: string}|null
     */
    private function lookupClassFromWorkingCatalog(array $parts): ?array
    {
        $queries = [
            <<<'GRAPHQL'
            query ($supplierId: Int!, $filter: ProductFilter, $paginationOptions: PaginationOptions) {
              supplierCatalog(supplierId: $supplierId, filter: $filter, paginationOptions: $paginationOptions) {
                products {
                  productId
                  supplierPartNumber
                  class { classId className }
                  classId
                  className
                  skus {
                    sku
                    displaySku
                    productDetails {
                      class { classId className }
                      classId
                      className
                      taxonomyCategoryId
                    }
                  }
                }
              }
            }
            GRAPHQL,
            <<<'GRAPHQL'
            query ($supplierId: Int!, $filter: ProductFilter, $paginationOptions: PaginationOptions) {
              supplierCatalog(supplierId: $supplierId, filter: $filter, paginationOptions: $paginationOptions) {
                products {
                  productId
                  supplierPartNumber
                  class { classId className }
                  classId
                  className
                }
              }
            }
            GRAPHQL,
        ];

        $supplierId = $this->liveSupplierId();
        foreach ($queries as $query) {
            foreach (array_chunk($parts, 25) as $chunk) {
                $json = $this->catalogGraphqlRequest(
                    'https://api.wayfair.io/v1/supplier-catalog-api/graphql',
                    $query,
                    [
                        'supplierId' => $supplierId,
                        'filter' => ['supplierPartNumber' => ['in' => $chunk]],
                        'paginationOptions' => ['page' => 1, 'pageSize' => 25],
                    ]
                );
                if ($this->graphqlDenied($json)) {
                    return null;
                }
                if (! empty($json['errors'])) {
                    break;
                }
                $hit = $this->classFromCatalogRows($json['data']['supplierCatalog']['products'] ?? [], $parts);
                if ($hit !== null) {
                    return $hit;
                }
            }
        }

        return null;
    }

    private function liveSupplierId(): int
    {
        $configured = (int) config('services.wayfair.supplier_id', 0);

        return $configured > 0 ? $configured : 2603;
    }

    /**
     * @param  list<string>  $skus
     * @return list<string>
     */
    private function catalogPartNumberVariants(array $skus): array
    {
        $parts = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $parts[] = $sku;
            $upper = $this->normalizePartNumber($sku);
            if ($upper !== '' && $upper !== $sku) {
                $parts[] = $upper;
            }
            $compact = preg_replace('/\s+/', '', $sku);
            if (is_string($compact) && $compact !== '' && $compact !== $sku) {
                $parts[] = $compact;
            }
        }

        return array_values(array_unique($parts));
    }

    /**
     * @param  list<string>  $parts
     * @return array{class_id: int, class_name: string}|null
     */
    private function lookupClassFromSupplierCatalogItems(array $parts): ?array
    {
        $query = <<<'GRAPHQL'
        query ($input: SupplierCatalogItemsInput!) {
          supplierCatalogItems(input: $input) {
            ... on SupplierCatalogItems {
              catalogItems {
                supplierPartNumber
                class { classId className }
              }
            }
            ... on SupplierCatalogItemsError {
              httpError { code message }
              internalError { code message }
            }
          }
        }
        GRAPHQL;

        foreach (array_chunk($parts, 25) as $chunk) {
            $json = $this->catalogGraphqlRequest(
                (string) config('services.wayfair.product_catalog_graphql_url', 'https://api.wayfair.io/v1/product-catalog-api/graphql'),
                $query,
                [
                    'input' => [
                        'filter' => ['supplierPartNumbers' => array_values($chunk)],
                        'paginationOptions' => ['page' => 1, 'pageSize' => 25],
                    ],
                ]
            );
            if ($this->graphqlDenied($json)) {
                return null;
            }
            if (! empty($json['errors'])) {
                Log::info('Wayfair supplierCatalogItems class lookup failed', [
                    'errors' => $this->formatGraphqlErrors($json['errors'] ?? []),
                ]);

                return null;
            }
            $items = $json['data']['supplierCatalogItems']['catalogItems'] ?? [];
            $hit = $this->classFromCatalogRows(is_array($items) ? $items : [], $parts);
            if ($hit !== null) {
                return $hit;
            }
        }

        return null;
    }

    /**
     * Search Wayfair taxonomy classes by name or ID for the listing-page picker.
     *
     * @return array{success: bool, categories: list<array{id: string, path: string, name: string, category?: string, definition?: string}>, groups?: list<array{name: string, count: int}>, classes?: list<array{id: string, path: string, name: string, category?: string, definition?: string}>, message?: string}
     */
    public function searchListingClasses(string $query, string $title = '', bool $fallbackToCatalog = false, string $group = ''): array
    {
        $q = trim($query);
        if ($q === '' && preg_match('/^\d{2,}$/', trim($title))) {
            $q = trim($title);
        }
        if (preg_match('/^\d{2,}$/', $q)) {
            return $this->classResultFromTypedId((int) $q);
        }

        $ids = $this->classNameToIdMap();
        $picker = WayfairPartnerClassCatalog::search($q, $group, $ids);
        $merged = [];
        foreach ($picker['classes'] as $row) {
            $key = mb_strtolower(trim((string) ($row['name'] ?? '')));
            if ($key === '') {
                continue;
            }
            $merged[$key] = $row;
        }

        $live = [];
        if ($q !== '') {
            $live = $this->taxonomyCategories();
            if ($live === []) {
                $live = array_values($this->listingStatusClassDirectory());
            }
        }
        if ($live !== [] && $q !== '') {
            foreach ($this->classSearchQueries($q, $title) as $i => $hint) {
                $found = $this->scoreListingClasses($live, $hint, $fallbackToCatalog && $i === 0);
                foreach ($found['categories'] ?? [] as $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $known = WayfairPartnerClassCatalog::findById((string) ($row['id'] ?? ''))
                        ?: WayfairPartnerClassCatalog::findByName((string) ($row['name'] ?? ''));
                    $row = $known ?: WayfairPartnerClassCatalog::present([
                        'id' => (string) ($row['id'] ?? ''),
                        'name' => (string) ($row['name'] ?? ''),
                        'category' => (string) ($row['category'] ?? 'Your catalog'),
                        'definition' => (string) ($row['definition'] ?? ''),
                    ]);
                    if ($group !== '' && strcasecmp((string) ($row['category'] ?? ''), $group) !== 0) {
                        continue;
                    }
                    $key = mb_strtolower(trim((string) ($row['name'] ?? '')));
                    if ($key === '') {
                        continue;
                    }
                    if (! isset($merged[$key]) || trim((string) ($merged[$key]['id'] ?? '')) === '') {
                        $merged[$key] = $row;
                    }
                }
            }
        }

        $classes = array_values($merged);
        if ($q === '' && $group === '') {
            $classes = WayfairPartnerClassCatalog::applyIds(
                array_map(static fn (array $row) => WayfairPartnerClassCatalog::present($row), WayfairPartnerClassCatalog::classes()),
                $ids
            );
            $picker = WayfairPartnerClassCatalog::search('', '', $ids);
        }

        return $this->classPickerResult($classes, $picker['groups']);
    }

    /**
     * @return array<string, string>
     */
    public function classNameToIdMap(): array
    {
        $this->forgetUnusableResolvedClassIds();
        $map = [];
        foreach (WayfairPartnerClassCatalog::classes() as $row) {
            $name = mb_strtolower(trim((string) ($row['name'] ?? '')));
            $id = trim((string) ($row['id'] ?? ''));
            if ($name !== '' && WayfairPartnerClassCatalog::isUsableClassId($id)) {
                $map[$name] = $id;
            }
        }
        foreach ($this->listingStatusClassDirectory() as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = mb_strtolower(trim((string) ($row['name'] ?? $row['className'] ?? '')));
            $id = (int) ($row['classId'] ?? $row['taxonomyCategoryId'] ?? 0);
            if ($name !== '' && WayfairPartnerClassCatalog::isUsableClassId((string) $id)) {
                $map[$name] = (string) $id;
            }
        }
        $cached = Cache::get('wayfair.catalog_class_directory');
        foreach (is_array($cached) ? $cached : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = mb_strtolower(trim((string) ($row['name'] ?? $row['className'] ?? '')));
            $id = (int) ($row['classId'] ?? $row['taxonomyCategoryId'] ?? 0);
            if ($name !== '' && WayfairPartnerClassCatalog::isUsableClassId((string) $id)) {
                $map[$name] = (string) $id;
            }
        }
        $resolved = Cache::get('wayfair.resolved_class_ids');
        foreach (is_array($resolved) ? $resolved : [] as $name => $id) {
            $name = mb_strtolower(trim((string) $name));
            $id = trim((string) $id);
            if ($name !== '' && WayfairPartnerClassCatalog::isUsableClassId($id)) {
                $map[$name] = $id;
            }
        }

        return $map;
    }

    /**
     * @param  array{sku?: string, title?: string}  $context
     * @return array{id: string, name: string, category: string, definition: string, path: string}|null
     */
    public function resolveListingClass(string $name, array $context = []): ?array
    {
        $name = trim($name);
        $sku = trim((string) ($context['sku'] ?? ''));
        if ($name === '') {
            return null;
        }
        if (preg_match('/^\d{2,}$/', $name)) {
            return $this->classResultFromTypedId((int) $name)['classes'][0] ?? null;
        }
        $known = WayfairPartnerClassCatalog::findByName($name);
        $id = trim((string) ($known['id'] ?? ''));
        if ($id === '') {
            $map = $this->classNameToIdMap();
            $id = $map[mb_strtolower($name)] ?? '';
            if ($id === '') {
                foreach ($map as $mapName => $mapId) {
                    if ($this->classNamesMatch((string) $mapName, $name)) {
                        $id = (string) $mapId;
                        break;
                    }
                }
            }
        }
        if ($id === '') {
            foreach ($this->catalogClassDirectory() as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $rowName = trim((string) ($row['name'] ?? $row['className'] ?? ''));
                $rowId = (int) ($row['classId'] ?? $row['taxonomyCategoryId'] ?? 0);
                if ($rowId > 0 && $this->classNamesMatch($rowName, $name)) {
                    $id = (string) $rowId;
                    break;
                }
            }
        }
        if ($id === '' && $sku !== '') {
            try {
                $suggested = app(\App\Services\MarketplaceManager\WayfairListingPublishService::class)->suggestClassForSku($sku);
                $suggestedId = trim((string) ($suggested['id'] ?? ''));
                if (WayfairPartnerClassCatalog::isUsableClassId($suggestedId)) {
                    $id = $suggestedId;
                    $hitName = trim((string) ($suggested['name'] ?? ''));
                    if ($known === null) {
                        $known = ($hitName !== '' ? WayfairPartnerClassCatalog::findByName($hitName) : null)
                            ?: WayfairPartnerClassCatalog::present([
                                'id' => $id,
                                'name' => $hitName !== '' ? $hitName : $name,
                                'category' => 'Your catalog',
                                'definition' => '',
                            ]);
                    }
                }
            } catch (\Throwable) {
            }
        }
        if ($id === '') {
            $id = $this->discoverClassIdByName($name);
        }
        if ($id === '') {
            foreach (WayfairPartnerClassCatalog::candidateIds($name) as $candidate) {
                if ($this->productAdditionClassExists((int) $candidate)) {
                    $id = (string) $candidate;
                    break;
                }
            }
        }
        if ($id !== '' && ! WayfairPartnerClassCatalog::isUsableClassId($id)) {
            $id = '';
        }
        if ($known === null && $id === '') {
            return null;
        }
        if ($id !== '') {
            $this->rememberResolvedClassId((string) ($known['name'] ?? $name), $id);
        }

        return WayfairPartnerClassCatalog::present([
            'id' => $id,
            'name' => (string) ($known['name'] ?? $name),
            'category' => (string) ($known['category'] ?? ''),
            'definition' => (string) ($known['definition'] ?? ''),
        ]);
    }

    private function classNamesMatch(string $left, string $right): bool
    {
        return $this->normalizeClassName($left) === $this->normalizeClassName($right);
    }

    private function normalizeClassName(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = str_replace(['&', '+'], ' and ', $name);
        $name = preg_replace('/[^a-z0-9]+/', ' ', $name) ?? $name;

        return trim(preg_replace('/\s+/', ' ', $name) ?? $name);
    }

    private function discoverClassIdByName(string $name): string
    {
        $lower = mb_strtolower(trim($name));
        $resolved = Cache::get('wayfair.resolved_class_ids');
        if (is_array($resolved) && isset($resolved[$lower]) && preg_match('/^\d+$/', (string) $resolved[$lower])) {
            return (string) $resolved[$lower];
        }

        return $this->classIdFromProductAdditionSearch($name);
    }

    private function forgetUnusableResolvedClassIds(): void
    {
        $map = Cache::get('wayfair.resolved_class_ids');
        if (is_array($map)) {
            $clean = [];
            foreach ($map as $name => $id) {
                if (WayfairPartnerClassCatalog::isUsableClassId((string) $id)) {
                    $clean[$name] = (string) $id;
                }
            }
            if ($clean !== $map) {
                Cache::put('wayfair.resolved_class_ids', $clean, 86400 * 30);
            }
        }
        $directory = Cache::get('wayfair.catalog_class_directory');
        if (! is_array($directory) || $directory === []) {
            return;
        }
        foreach ($directory as $row) {
            $id = (string) ($row['classId'] ?? $row['taxonomyCategoryId'] ?? $row['class_id'] ?? '');
            if ($id !== '' && ! WayfairPartnerClassCatalog::isUsableClassId($id)) {
                Cache::forget('wayfair.catalog_class_directory');
                break;
            }
        }
    }

    private function rememberResolvedClassId(string $name, string $id): void
    {
        $lower = mb_strtolower(trim($name));
        $id = trim($id);
        if ($lower === '' || ! WayfairPartnerClassCatalog::isUsableClassId($id)) {
            return;
        }
        $map = Cache::get('wayfair.resolved_class_ids');
        $map = is_array($map) ? $map : [];
        $map[$lower] = $id;
        Cache::put('wayfair.resolved_class_ids', $map, 86400 * 30);
    }

    private function classIdFromProductAdditionSearch(string $name): string
    {
        $url = (string) config('services.wayfair.product_catalog_graphql_url', 'https://api.wayfair.io/v1/product-catalog-api/graphql');
        $candidates = $this->productAdditionClassSearchQueries($name);
        $preferred = Cache::get('wayfair.product_addition_class_search_field');
        if (is_string($preferred) && isset($candidates[$preferred])) {
            $candidates = [$preferred => $candidates[$preferred]] + $candidates;
        }

        foreach ($candidates as $key => $payload) {
            $json = $this->catalogGraphqlRequest($url, $payload['query'], $payload['variables']);
            if ($json === [] || $this->graphqlDenied($json) || ! empty($json['errors'])) {
                continue;
            }
            $id = $this->firstClassIdMatchingName($json['data'] ?? [], $name);
            if ($id !== '') {
                Cache::put('wayfair.product_addition_class_search_field', $key, 86400 * 7);

                return $id;
            }
        }

        return $this->classIdFromIntrospectedClassSearch($name);
    }

    /**
     * @return array<string, array{query: string, variables: array<string, mixed>}>
     */
    private function productAdditionClassSearchQueries(string $name): array
    {
        $q = trim($name);

        return [
            'productAddition.classes' => [
                'query' => 'query ($q: String!) { productAddition { classes(search: $q) { classId className name } } }',
                'variables' => ['q' => $q],
            ],
            'productAddition.classSearch' => [
                'query' => 'query ($q: String!) { productAddition { classSearch(query: $q) { classId className name } } }',
                'variables' => ['q' => $q],
            ],
            'productAddition.suggestedClasses' => [
                'query' => 'query ($q: String!) { productAddition { suggestedClasses(query: $q) { classId className name } } }',
                'variables' => ['q' => $q],
            ],
            'productClasses' => [
                'query' => 'query ($q: String!) { productClasses(search: $q) { classId className name } }',
                'variables' => ['q' => $q],
            ],
            'classes' => [
                'query' => 'query ($q: String!) { classes(search: $q) { classId className name } }',
                'variables' => ['q' => $q],
            ],
        ];
    }

    private function classIdFromIntrospectedClassSearch(string $name): string
    {
        $url = (string) config('services.wayfair.product_catalog_graphql_url', 'https://api.wayfair.io/v1/product-catalog-api/graphql');
        $fields = Cache::get('wayfair.product_addition_query_fields');
        if (! is_array($fields) || $fields === []) {
            $json = $this->catalogGraphqlRequest($url, 'query { __type(name: "ProductAdditionQueries") { fields { name } } }');
            $rows = $json['data']['__type']['fields'] ?? [];
            $fields = [];
            foreach (is_array($rows) ? $rows : [] as $row) {
                $field = trim((string) ($row['name'] ?? ''));
                if ($field !== '' && str_contains(mb_strtolower($field), 'class')) {
                    $fields[] = $field;
                }
            }
            Cache::put('wayfair.product_addition_query_fields', $fields, 86400);
        }

        foreach ($fields as $field) {
            $field = preg_replace('/[^A-Za-z0-9_]/', '', (string) $field) ?? '';
            if ($field === '') {
                continue;
            }
            $json = $this->catalogGraphqlRequest(
                $url,
                'query ($q: String!) { productAddition { '.$field.'(search: $q) { classId className name } } }',
                ['q' => $name]
            );
            if ($json === [] || $this->graphqlDenied($json) || ! empty($json['errors'])) {
                continue;
            }
            $id = $this->firstClassIdMatchingName($json['data'] ?? [], $name);
            if ($id !== '') {
                return $id;
            }
        }

        return '';
    }

    private function firstClassIdMatchingName(mixed $node, string $name): string
    {
        $want = $this->normalizeClassName($name);
        $fallback = '';
        $walk = function ($node) use (&$walk, &$fallback, $want) {
            if (! is_array($node)) {
                return '';
            }
            $id = (int) ($node['classId'] ?? $node['taxonomyCategoryId'] ?? $node['class_id'] ?? 0);
            $label = trim((string) ($node['className'] ?? $node['name'] ?? $node['displayName'] ?? ''));
            if ($id > 0 && $label !== '') {
                if ($this->normalizeClassName($label) === $want) {
                    return (string) $id;
                }
                if ($fallback === '' && str_contains($this->normalizeClassName($label), $want)) {
                    $fallback = (string) $id;
                }
            }
            foreach ($node as $child) {
                if (! is_array($child)) {
                    continue;
                }
                $hit = $walk($child);
                if ($hit !== '') {
                    return $hit;
                }
            }

            return '';
        };
        $exact = $walk($node);

        return $exact !== '' ? $exact : $fallback;
    }

    /**
     * @param  list<array<string, mixed>>  $categories
     * @return array{success: bool, categories: list<array{id: string, path: string, name: string}>, message?: string}
     */
    private function scoreListingClasses(array $categories, string $q, bool $fallbackToCatalog = false): array
    {
        $q = trim($q);
        if (preg_match('/^\d{2,}$/', $q)) {
            return $this->classResultFromTypedId((int) $q);
        }
        if (mb_strlen($q) < 2) {
            return ['success' => true, 'categories' => []];
        }

        $scored = [];
        $qLower = mb_strtolower($q);
        $words = preg_split('/\s+/', $qLower) ?: [];
        foreach ($categories as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = (int) ($row['taxonomyCategoryId'] ?? $row['classId'] ?? $row['class_id'] ?? 0);
            $name = trim((string) ($row['name'] ?? $row['className'] ?? ''));
            if ($id <= 0 || $name === '') {
                continue;
            }
            $hay = mb_strtolower($name);
            $score = 0;
            if ($hay === $qLower) {
                $score += 40;
            }
            if (str_contains($hay, $qLower)) {
                $score += 16;
            }
            foreach ($words as $word) {
                if (mb_strlen($word) >= 2 && str_contains($hay, $word)) {
                    $score += 5;
                }
            }
            $score += $this->taxonomyNameScore($qLower, $hay);
            if ($score <= 0) {
                continue;
            }
            $scored[] = [
                'id' => (string) $id,
                'path' => $name.' ('.$id.')',
                'name' => $name,
                '_score' => $score,
            ];
        }
        usort($scored, static fn ($a, $b) => ($b['_score'] ?? 0) <=> ($a['_score'] ?? 0));

        $out = [];
        foreach (array_slice($scored, 0, 25) as $row) {
            unset($row['_score']);
            $out[] = $row;
        }
        if ($out === [] && $fallbackToCatalog) {
            foreach ($categories as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $id = (int) ($row['taxonomyCategoryId'] ?? $row['classId'] ?? $row['class_id'] ?? 0);
                $name = trim((string) ($row['name'] ?? $row['className'] ?? ''));
                if ($id <= 0) {
                    continue;
                }
                $out[] = [
                    'id' => (string) $id,
                    'path' => ($name !== '' ? $name : 'Class '.$id).' ('.$id.')',
                    'name' => $name !== '' ? $name : ('Class '.$id),
                ];
                if (count($out) >= 25) {
                    break;
                }
            }
        }

        return ['success' => true, 'categories' => $out];
    }

    /**
     * @return array{success: bool, categories: list<array{id: string, path: string, name: string, category?: string, definition?: string}>, groups?: list<array{name: string, count: int}>, classes?: list<array{id: string, path: string, name: string, category?: string, definition?: string}>}
     */
    private function classResultFromTypedId(int $classId): array
    {
        if (! WayfairPartnerClassCatalog::isUsableClassId((string) $classId)) {
            return $this->classPickerResult([], WayfairPartnerClassCatalog::search('', '')['groups']);
        }
        $known = WayfairPartnerClassCatalog::findById((string) $classId);
        if ($known !== null) {
            return $this->classPickerResult([$known], WayfairPartnerClassCatalog::search('', '')['groups']);
        }

        $name = 'Class '.$classId;
        if ($this->productAdditionClassExists($classId)) {
            $name = 'Wayfair class '.$classId;
        }
        $row = WayfairPartnerClassCatalog::present([
            'id' => (string) $classId,
            'name' => $name,
            'category' => 'Typed class ID',
            'definition' => 'Wayfair class '.$classId.'.',
        ]);

        return $this->classPickerResult([$row], WayfairPartnerClassCatalog::search('', '')['groups']);
    }

    /**
     * @param  list<array{id: string, path: string, name: string, category?: string, definition?: string}>  $classes
     * @param  list<array{name: string, count: int}>  $groups
     * @return array{success: bool, categories: list<array{id: string, path: string, name: string, category?: string, definition?: string}>, groups: list<array{name: string, count: int}>, classes: list<array{id: string, path: string, name: string, category?: string, definition?: string}>}
     */
    private function classPickerResult(array $classes, array $groups): array
    {
        return [
            'success' => true,
            'categories' => $classes,
            'groups' => $groups,
            'classes' => $classes,
        ];
    }

    /**
     * @return list<string>
     */
    private function classSearchQueries(string $query, string $title = ''): array
    {
        $out = [];
        foreach ([$query, $title] as $raw) {
            $raw = trim((string) $raw);
            if ($raw === '') {
                continue;
            }
            $out[] = $raw;
            $split = $this->splitCompoundClassQuery($raw);
            if ($split !== '' && strcasecmp($split, $raw) !== 0) {
                $out[] = $split;
            }
        }
        foreach ($this->classSearchHints($query, $title) as $hint) {
            $out[] = $hint;
        }

        return array_values(array_unique(array_filter($out, static fn ($h) => mb_strlen($h) >= 2 && mb_strlen($h) <= 40)));
    }

    private function splitCompoundClassQuery(string $q): string
    {
        $q = trim($q);
        $q = preg_replace('/([a-z])([A-Z])/', '$1 $2', $q) ?? $q;
        $q = preg_replace('/\b(light)(stand|ing)\b/i', '$1 $2', $q) ?? $q;
        $q = preg_replace('/\b(lighting)(stand|kit|accessory|accessories)\b/i', '$1 $2', $q) ?? $q;
        $q = preg_replace('/\b(tripod)(stand|light|lighting)\b/i', '$1 $2', $q) ?? $q;

        return trim(preg_replace('/\s+/', ' ', $q) ?? $q);
    }

    /**
     * @return array{class_id: int, class_name: string}|null
     */
    public function searchTaxonomyClass(string $title): ?array
    {
        foreach ($this->classSearchHints($title) as $hint) {
            $fromSearch = $this->searchListingClasses($hint, $hint);
            $row = $fromSearch['categories'][0] ?? null;
            if (! is_array($row)) {
                continue;
            }
            $classId = (int) ($row['id'] ?? 0);
            if ($classId <= 0) {
                continue;
            }

            return [
                'class_id' => $classId,
                'class_name' => trim((string) ($row['name'] ?? '')),
            ];
        }

        return null;
    }

    /**
     * Title plus SKU tokens (FLD → folder stand) for Wayfair class search.
     *
     * @return list<string>
     */
    public function classSearchHints(string ...$parts): array
    {
        $hints = [];
        $blob = '';
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $blob .= ' '.$part;
            if (mb_strlen($part) >= 3 && mb_strlen($part) <= 40
                && ! preg_match('/^[A-Z0-9][A-Z0-9 \-]{1,20}$/', $part)) {
                $hints[] = $part;
            }
            if (mb_strlen($part) > 40) {
                if (preg_match('/guitar\s+stool/i', $part)) {
                    $hints[] = 'guitar stool';
                }
                if (preg_match('/drum\s+throne/i', $part)) {
                    $hints[] = 'drum throne';
                }
                if (preg_match('/\bstool\b/i', $part)) {
                    $hints[] = 'stool';
                }
                if (preg_match('/\bthrone\b/i', $part)) {
                    $hints[] = 'throne';
                }
            }
        }
        $upper = strtoupper($blob);
        $extra = [];
        if (preg_match('/\bGSTOOL\b|\bSTOOL\b|\bTHRONE\b/', $upper)) {
            $extra = array_merge($extra, ['guitar stool', 'drum throne', 'stool', 'throne']);
        }
        if (preg_match('/\bFLD\b|FOLDER/', $upper)) {
            $extra = array_merge($extra, ['folder stand', 'music stand', 'guitar stand', 'sheet music stand', 'stand']);
        }
        if (preg_match('/\bTRI\b/', $upper) && preg_match('/\bFLD\b/', $upper)) {
            $extra[] = 'folding stand';
        }
        if (preg_match('/\bHANGER\b|\bHNG\b/', $upper)) {
            $extra = array_merge($extra, ['guitar hanger', 'hanger']);
        }
        if (preg_match('/\bCAPO\b/', $upper)) {
            $extra[] = 'capo';
        }
        if (preg_match('/\bAMP\b|AMPLIFIER/', $upper)) {
            $extra = array_merge($extra, ['amplifier', 'guitar amp']);
        }
        if (preg_match('/\bMIC\b|MICROPHONE/', $upper)) {
            $extra[] = 'microphone stand';
        }
        if (preg_match('/\bSTAND\b/', $upper)) {
            $extra[] = 'stand';
        }
        if (preg_match('/\bLS\b|LIGHT|LGT|TRIPOD|LIGHTSTAND|LIGHTING/', $upper)) {
            $extra = array_merge($extra, ['light stand', 'lighting stand', 'photography lighting', 'tripod', 'stand']);
        }
        foreach ($extra as $hint) {
            $hints[] = $hint;
        }

        return array_values(array_unique(array_filter($hints, static fn ($h) => mb_strlen($h) >= 2 && mb_strlen($h) <= 40)));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function taxonomyCategories(): array
    {
        $cached = Cache::get('wayfair.taxonomy_categories');
        if (is_array($cached) && $cached !== []) {
            return $cached;
        }

        $rows = $this->fetchTaxonomyCategoryPages();
        if ($rows === []) {
            $rows = $this->catalogClassDirectory();
        }
        if ($rows !== []) {
            Cache::put('wayfair.taxonomy_categories', $rows, 43200);
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchTaxonomyCategoryPages(): array
    {
        if (Cache::get('wayfair.taxonomy_unavailable')) {
            return [];
        }

        $query = <<<'GRAPHQL'
        query taxonomyCategories($marketContext: MarketContextInput!, $paginationOptions: PaginationOptions) {
          taxonomyCategories(marketContext: $marketContext, paginationOptions: $paginationOptions) {
            pageInfo { page pageSize hasNextPage totalPages }
            taxonomyCategories { taxonomyCategoryId name }
          }
        }
        GRAPHQL;
        $rows = [];
        $url = (string) config('services.wayfair.product_catalog_graphql_url', 'https://api.wayfair.io/v1/product-catalog-api/graphql');
        for ($page = 1; $page <= 20; $page++) {
            $json = $this->catalogGraphqlRequest($url, $query, [
                'marketContext' => $this->marketContext(),
                'paginationOptions' => ['page' => $page, 'pageSize' => 50],
            ]);
            if ($this->graphqlDenied($json) || ! empty($json['errors']) || $json === []) {
                Log::info('Wayfair taxonomyCategories failed', [
                    'page' => $page,
                    'errors' => $json['errors'] ?? null,
                ]);
                if ($page === 1) {
                    Cache::put('wayfair.taxonomy_unavailable', true, 60);
                }
                break;
            }
            $pageRows = $json['data']['taxonomyCategories']['taxonomyCategories'] ?? [];
            foreach (is_array($pageRows) ? $pageRows : [] as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
            if (empty($json['data']['taxonomyCategories']['pageInfo']['hasNextPage'])) {
                break;
            }
        }

        return $rows;
    }

    /**
     * Classes already used on this supplier's listed catalog — works when taxonomy API is empty.
     *
     * @return list<array<string, mixed>>
     */
    private function catalogClassDirectory(): array
    {
        $cached = Cache::get('wayfair.catalog_class_directory');
        if (is_array($cached) && $cached !== []) {
            return $cached;
        }

        $byId = $this->listingStatusClassDirectory();
        $listed = $this->listedWayfairPartNumbers();
        if ($listed !== []) {
            $byId += $this->classesFromSupplierCatalogParts($listed);
        }
        if ($byId === []) {
            $byId = $this->paginatedSupplierCatalogClasses();
        }
        if ($byId === []) {
            $byId = $this->paginatedSupplierCatalogItemsClasses();
        }

        $rows = array_values($byId);
        if ($rows !== []) {
            Cache::put('wayfair.catalog_class_directory', $rows, 21600);
        }

        return $rows;
    }

    private function hasListingStatusTable(): bool
    {
        try {
            return Schema::hasTable('wayfair_listing_statuses');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function listingStatusClassDirectory(): array
    {
        if (! $this->hasListingStatusTable()) {
            return [];
        }

        $byId = [];
        $rows = DB::table('wayfair_listing_statuses')
            ->select('sku', 'value')
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->orderByDesc('id')
            ->limit(4000)
            ->get();
        foreach ($rows as $row) {
            $value = $row->value ?? null;
            if (is_string($value)) {
                $decoded = json_decode($value, true);
                $value = is_array($decoded) ? $decoded : [];
            }
            if (! is_array($value)) {
                continue;
            }
            $hit = $this->classFromAssoc($value);
            if ($hit === null) {
                continue;
            }
            $byId[$hit['class_id']] = $this->classDirectoryRow($hit);
        }

        return $byId;
    }

    /**
     * @return list<string>
     */
    private function listedWayfairPartNumbers(): array
    {
        if (! $this->hasListingStatusTable()) {
            return [];
        }

        $skus = DB::table('wayfair_listing_statuses')
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->orderByDesc('id')
            ->limit(50)
            ->pluck('sku')
            ->all();

        return $this->catalogPartNumberVariants(array_map('strval', $skus));
    }

    /**
     * @param  list<string>  $parts
     * @return array<int, array<string, mixed>>
     */
    private function classesFromSupplierCatalogParts(array $parts): array
    {
        $query = <<<'GRAPHQL'
        query ($supplierId: Int!, $filter: ProductFilter, $paginationOptions: PaginationOptions) {
          supplierCatalog(supplierId: $supplierId, filter: $filter, paginationOptions: $paginationOptions) {
            products {
              supplierPartNumber
              class { classId className }
              classId
              className
              skus {
                sku
                displaySku
                productDetails {
                  class { classId className }
                  classId
                  className
                  taxonomyCategoryId
                }
              }
            }
          }
        }
        GRAPHQL;
        $byId = [];
        foreach (array_chunk($parts, 25) as $chunk) {
            $json = $this->catalogGraphqlRequest(
                'https://api.wayfair.io/v1/supplier-catalog-api/graphql',
                $query,
                [
                    'supplierId' => $this->liveSupplierId(),
                    'filter' => ['supplierPartNumber' => ['in' => $chunk]],
                    'paginationOptions' => ['page' => 1, 'pageSize' => 25],
                ]
            );
            if ($this->graphqlDenied($json) || ! empty($json['errors'])) {
                Log::info('Wayfair catalog class directory (SKU filter) failed', [
                    'errors' => $json['errors'] ?? null,
                ]);
                break;
            }
            $byId += $this->collectClassesFromCatalogProducts($json['data']['supplierCatalog']['products'] ?? []);
        }

        return $byId;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function paginatedSupplierCatalogClasses(): array
    {
        $query = <<<'GRAPHQL'
        query ($supplierId: Int!, $paginationOptions: PaginationOptions) {
          supplierCatalog(supplierId: $supplierId, paginationOptions: $paginationOptions) {
            products {
              class { classId className }
              classId
              className
              skus {
                productDetails {
                  class { classId className }
                  classId
                  className
                  taxonomyCategoryId
                }
              }
            }
          }
        }
        GRAPHQL;
        $byId = [];
        $url = 'https://api.wayfair.io/v1/supplier-catalog-api/graphql';
        for ($page = 1; $page <= 15; $page++) {
            $json = $this->catalogGraphqlRequest($url, $query, [
                'supplierId' => $this->liveSupplierId(),
                'paginationOptions' => ['page' => $page, 'pageSize' => 50],
            ]);
            if ($this->graphqlDenied($json) || ! empty($json['errors'])) {
                Log::info('Wayfair catalog class directory failed', [
                    'page' => $page,
                    'errors' => $json['errors'] ?? null,
                ]);
                break;
            }
            $products = $json['data']['supplierCatalog']['products'] ?? [];
            $byId += $this->collectClassesFromCatalogProducts(is_array($products) ? $products : []);
            if (! is_array($products) || count($products) < 50) {
                break;
            }
        }

        return $byId;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function paginatedSupplierCatalogItemsClasses(): array
    {
        $query = <<<'GRAPHQL'
        query ($input: SupplierCatalogItemsInput!) {
          supplierCatalogItems(input: $input) {
            ... on SupplierCatalogItems {
              paginationInfo { page hasNextPage }
              catalogItems {
                class { classId className }
              }
            }
          }
        }
        GRAPHQL;
        $byId = [];
        $url = (string) config('services.wayfair.product_catalog_graphql_url', 'https://api.wayfair.io/v1/product-catalog-api/graphql');
        for ($page = 1; $page <= 20; $page++) {
            $json = $this->catalogGraphqlRequest($url, $query, [
                'input' => [
                    'paginationOptions' => ['page' => $page, 'pageSize' => 50],
                ],
            ]);
            if ($this->graphqlDenied($json) || ! empty($json['errors'])) {
                break;
            }
            $items = $json['data']['supplierCatalogItems']['catalogItems'] ?? [];
            foreach (is_array($items) ? $items : [] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $hit = $this->classFromAssoc($row);
                if ($hit !== null) {
                    $byId[$hit['class_id']] = $this->classDirectoryRow($hit);
                }
            }
            if (empty($json['data']['supplierCatalogItems']['paginationInfo']['hasNextPage'])) {
                break;
            }
        }

        return $byId;
    }

    /**
     * @param  list<mixed>  $products
     * @return array<int, array<string, mixed>>
     */
    private function collectClassesFromCatalogProducts(array $products): array
    {
        $byId = [];
        foreach ($products as $row) {
            if (! is_array($row)) {
                continue;
            }
            $hit = $this->classFromAssoc($row);
            if ($hit !== null) {
                $byId[$hit['class_id']] = $this->classDirectoryRow($hit);
            }
            foreach (is_array($row['skus'] ?? null) ? $row['skus'] : [] as $skuRow) {
                if (! is_array($skuRow)) {
                    continue;
                }
                $hit = $this->classFromAssoc($skuRow);
                if ($hit !== null) {
                    $byId[$hit['class_id']] = $this->classDirectoryRow($hit);
                }
                $details = is_array($skuRow['productDetails'] ?? null) ? $skuRow['productDetails'] : [];
                $hit = $this->classFromAssoc($details);
                if ($hit !== null) {
                    $byId[$hit['class_id']] = $this->classDirectoryRow($hit);
                }
            }
        }

        return $byId;
    }

    /**
     * @param  array{class_id: int, class_name: string}  $hit
     * @return array<string, mixed>
     */
    private function classDirectoryRow(array $hit): array
    {
        $name = trim((string) ($hit['class_name'] ?? ''));

        return [
            'taxonomyCategoryId' => $hit['class_id'],
            'classId' => $hit['class_id'],
            'name' => $name !== '' ? $name : ('Class '.$hit['class_id']),
            'className' => $name,
        ];
    }

    private function taxonomyNameScore(string $title, string $name): int
    {
        if ($name === '') {
            return 0;
        }
        $score = 0;
        if ($name === $title || str_contains($title, $name)) {
            $score += 100 + strlen($name);
        }
        $words = preg_split('/\s+/', $name) ?: [];
        $hits = 0;
        foreach ($words as $word) {
            if (strlen($word) >= 3 && str_contains($title, $word)) {
                $hits++;
            }
        }
        if ($words !== [] && $hits === count($words)) {
            $score += 50 + strlen($name);
        } elseif ($hits >= 2) {
            $score += $hits * 8;
        }
        if (str_contains($title, 'speaker') && str_contains($name, 'speaker')) {
            $score += 40;
        }
        if (str_contains($title, 'ceiling') && str_contains($name, 'ceiling')) {
            $score += 30;
        }
        if ((str_contains($title, 'in wall') || str_contains($title, 'in-wall'))
            && (str_contains($name, 'in wall') || str_contains($name, 'in-wall') || str_contains($name, 'inwall'))) {
            $score += 30;
        }
        foreach (['folder', 'stand', 'capo', 'guitar', 'microphone', 'mixer', 'amp', 'pedal', 'cable', 'stool', 'throne', 'light', 'lighting', 'tripod'] as $word) {
            if (str_contains($title, $word) && str_contains($name, $word)) {
                $score += 35;
            }
        }

        return $score;
    }

    private function productAdditionClassExists(int $classId): bool
    {
        if ($classId <= 0) {
            return false;
        }
        $res = $this->getProductAdditionQuestions($classId);

        return ($res['questions'] ?? []) !== [];
    }

    /**
     * @param  array<string, mixed>  $json
     */
    private function graphqlDenied(array $json): bool
    {
        $message = strtolower($this->formatGraphqlErrors(is_array($json['errors'] ?? null) ? $json['errors'] : []));
        if ($message === '') {
            return false;
        }

        return str_contains($message, 'access denied')
            || str_contains($message, 'permission')
            || str_contains($message, 'unauthorized')
            || str_contains($message, 'deprecated');
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    private function catalogGraphqlRequest(string $url, string $query, array $variables = []): array
    {
        $supplierId = (string) $this->liveSupplierId();
        $tokens = [];
        try {
            $tokens[] = $this->authenticate();
        } catch (\Throwable) {
        }
        try {
            $catalog = $this->getTokenForCatalog();
            if ($catalog !== '' && ! in_array($catalog, $tokens, true)) {
                $tokens[] = $catalog;
            }
        } catch (\Throwable) {
        }
        $last = [];
        $headerVariants = ($supplierId !== '' && $supplierId !== '0') ? [true] : [false];
        foreach ($tokens as $token) {
            foreach ($headerVariants as $withSupplierHeader) {
                $headers = [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ];
                if ($withSupplierHeader) {
                    $headers['X-SELECTED-SUPPLIER-ID'] = $supplierId;
                }
                try {
                    $response = $this->lookupHttpClient()
                        ->withToken($token)
                        ->withHeaders($headers)
                        ->post($url, $variables === [] ? ['query' => $query] : ['query' => $query, 'variables' => $variables]);
                    $json = $response->json();
                    $json = is_array($json) ? $json : [];
                } catch (\Throwable) {
                    return $last;
                }
                if (empty($json['errors']) && ($json['data'] ?? null) !== null) {
                    return $json;
                }
                $last = $json;
                if ($this->graphqlDenied($json)) {
                    continue;
                }
                if (! empty($json['errors'])) {
                    return $json;
                }
            }
        }

        return $last;
    }

    /**
     * @param  list<mixed>  $rows
     * @param  list<string>  $parts
     * @return array{class_id: int, class_name: string}|null
     */
    private function classFromCatalogRows(array $rows, array $parts): ?array
    {
        $want = [];
        foreach ($parts as $part) {
            $norm = $this->normalizePartNumber((string) $part);
            if ($norm !== '') {
                $want[$norm] = true;
            }
        }
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $part = trim((string) ($row['supplierPartNumber'] ?? $row['supplier_part_number'] ?? ''));
            if ($want !== [] && $part !== '' && ! $this->catalogPartMatchesFamily($part, $want)) {
                continue;
            }
            $hit = $this->classFromAssoc($row);
            if ($hit !== null) {
                return $hit;
            }
            foreach (is_array($row['skus'] ?? null) ? $row['skus'] : [] as $skuRow) {
                if (! is_array($skuRow)) {
                    continue;
                }
                $hit = $this->classFromAssoc($skuRow);
                if ($hit !== null) {
                    return $hit;
                }
                $details = is_array($skuRow['productDetails'] ?? null) ? $skuRow['productDetails'] : [];
                $hit = $this->classFromAssoc($details);
                if ($hit !== null) {
                    return $hit;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{class_id: int, class_name: string}|null
     */
    private function classFromAssoc(array $row): ?array
    {
        $class = is_array($row['class'] ?? null) ? $row['class'] : [];
        $classId = (int) ($class['classId'] ?? $row['classId'] ?? $row['class_id'] ?? $row['taxonomyCategoryId'] ?? $row['taxonomy_category_id'] ?? 0);
        $className = trim((string) ($class['className'] ?? $row['className'] ?? $row['class_name'] ?? $row['name'] ?? ''));
        if ($classId > 0 && WayfairPartnerClassCatalog::isUsableClassId((string) $classId)) {
            return ['class_id' => $classId, 'class_name' => $className];
        }

        return null;
    }

    /**
     * @param  array<string, true>  $want
     */
    private function catalogPartMatchesFamily(string $part, array $want): bool
    {
        $norm = $this->normalizePartNumber($part);
        if ($norm === '') {
            return false;
        }
        if (isset($want[$norm])) {
            return true;
        }
        $lettersHave = preg_replace('/\d+/', '', $norm) ?? '';
        foreach (array_keys($want) as $need) {
            $need = (string) $need;
            if ($need !== '' && (str_contains($norm, $need) || str_contains($need, $norm))) {
                return true;
            }
            $lettersNeed = preg_replace('/\d+/', '', $need) ?? '';
            if ($lettersNeed !== '' && strlen($lettersNeed) >= 6 && $lettersNeed === $lettersHave) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{data: array<string, mixed>, message: string}
     */
    private function productAdditionGraphql(string $query, array $variables = []): array
    {
        $url = (string) config('services.wayfair.product_catalog_graphql_url', 'https://api.wayfair.io/v1/product-catalog-api/graphql');
        $supplierId = (string) $this->liveSupplierId();
        $tokens = [];
        try {
            $unscoped = $this->authenticate();
            if ($unscoped !== '') {
                $tokens[] = $unscoped;
            }
        } catch (\Throwable) {
        }
        try {
            $catalog = $this->getTokenForCatalog();
            if ($catalog !== '' && ! in_array($catalog, $tokens, true)) {
                $tokens[] = $catalog;
            }
        } catch (\Throwable) {
        }
        if ($tokens === []) {
            return ['data' => [], 'message' => 'Wayfair authentication failed.'];
        }

        $lastMessage = '';
        $headerVariants = ($supplierId !== '' && $supplierId !== '0') ? [true, false] : [false];
        foreach ($tokens as $token) {
            foreach ($headerVariants as $withSupplierHeader) {
                $headers = [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ];
                if ($withSupplierHeader) {
                    $headers['X-SELECTED-SUPPLIER-ID'] = $supplierId;
                }
                try {
                    $response = $this->apiHttpClient()
                        ->timeout(60)
                        ->withToken($token)
                        ->withHeaders($headers)
                        ->post($url, $variables === [] ? ['query' => $query] : ['query' => $query, 'variables' => $variables]);
                } catch (\Throwable $e) {
                    $lastMessage = 'Wayfair product addition timed out. Refresh Missing L — the listing may already be created.';
                    Log::warning('Wayfair product addition GraphQL timeout', [
                        'url' => $url,
                        'error' => $e->getMessage(),
                    ]);
                    continue;
                }
                $json = $response->json();
                $json = is_array($json) ? $json : [];
                if (empty($json['errors']) && ($json['data'] ?? null) !== null) {
                    return ['data' => is_array($json['data']) ? $json['data'] : [], 'message' => ''];
                }
                $lastMessage = $this->formatWayfairGraphqlErrors(is_array($json['errors'] ?? null) ? $json['errors'] : []);
                if ($this->graphqlDenied($json)) {
                    continue;
                }
                if (! empty($json['errors'])) {
                    Log::warning('Wayfair product addition GraphQL error', [
                        'url' => $url,
                        'message' => $lastMessage,
                    ]);

                    return [
                        'data' => is_array($json['data'] ?? null) ? $json['data'] : [],
                        'message' => $lastMessage,
                    ];
                }
            }
        }

        if ($lastMessage !== '') {
            Log::warning('Wayfair product addition GraphQL error', [
                'url' => $url,
                'message' => $lastMessage,
            ]);
        }

        return [
            'data' => [],
            'message' => $lastMessage !== '' ? $lastMessage : 'Wayfair product addition failed.',
        ];
    }
}
