<?php

namespace App\Services;

use App\Models\ProductStockMapping;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Services\Support\Concerns\HandlesMarketplaceApiExceptions;
use App\Services\Support\SavesMarketplaceImageMetrics;

class WalmartService
{
    use HandlesMarketplaceApiExceptions;
    use SavesMarketplaceImageMetrics;
    protected $clientId;
    protected $clientSecret;
    protected $baseUrl;
    protected $marketplaceId;
    protected $token;

    public function __construct()
    {
        $this->clientId       = config('services.walmart.client_id');
        $this->clientSecret   = config('services.walmart.client_secret');
        $this->baseUrl        = $this->normalizeApiBaseUrl((string) config('services.walmart.api_endpoint'));
        $this->marketplaceId  = config('services.walmart.marketplace_id');
        $this->token          = $this->getAccessToken();
    }

    private function normalizeApiBaseUrl(string $endpoint): string
    {
        $base = rtrim(trim($endpoint), '/');
        if ($base === '') {
            $base = 'https://marketplace.walmartapis.com';
        }

        return (string) preg_replace('#/v3$#', '', $base);
    }

    /**
     * @return array<string, string>
     */
    private function walmartFeedHeaders(string $accessToken): array
    {
        return [
            'WM_SEC.ACCESS_TOKEN' => $accessToken,
            'WM_QOS.CORRELATION_ID' => (string) Str::uuid(),
            'WM_SVC.NAME' => 'Walmart Marketplace',
            'WM_MARKET_ID' => (string) $this->marketplaceId,
            'WM_CONSUMER.CHANNEL.TYPE' => (string) config('services.walmart.channel_type'),
            'WM_MARKET' => (string) config('services.walmart.market', 'us'),
            'WM_GLOBAL_VERSION' => (string) config('services.walmart.global_version', '3.1'),
            'Accept' => 'application/json',
        ];
    }

    private function feedsSubmitUrl(string $feedType): string
    {
        return $this->baseUrl.'/v3/feeds?'.http_build_query(['feedType' => $feedType]);
    }


    public function getAccessToken()
    {
        $cacheKey = 'walmart_access_token';
        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        $clientId     = config('services.walmart.client_id');
        $clientSecret = config('services.walmart.client_secret');

        $authorization = base64_encode("{$clientId}:{$clientSecret}");

        $response = Http::asForm()->withHeaders([
            'Authorization'          => "Basic {$authorization}",
            'WM_QOS.CORRELATION_ID'  => uniqid(),
            'WM_SVC.NAME'            => 'Walmart Marketplace',
            'accept'                 => 'application/json',
        ])->post('https://marketplace.walmartapis.com/v3/token', [
            'grant_type' => 'client_credentials',
        ]);

        if ($response->successful()) {
            $token = $response->json()['access_token'] ?? null;
            if ($token) {
                // Walmart token is valid for ~15 minutes; cache for 14.
                Cache::put($cacheKey, $token, now()->addMinutes(14));
            }
            return $token;
        }

        // dd($response->json());

        return null;
    }

    /**
     * Update Walmart item title using Feeds API (MP_ITEM / REPLACE).
     *
     * @return array{success:bool,message:string,feed_id?:string,feed_status?:string,response?:mixed}
     */
    public function updateTitle(string $sku, string $title): array
    {
        Log::info("🚀 Walmart title update started - SKU: {$sku}");

        try {
            $sku = trim($sku);
            $title = trim($title);
            if ($sku === '' || $title === '') {
                return ['success' => false, 'message' => 'SKU and title are required'];
            }

            $accessToken = $this->getAccessToken();
            if (! $accessToken) {
                Log::error("❌ Walmart title update failed - SKU: {$sku}, Error: Failed to get access token");
                return ['success' => false, 'message' => 'Failed to get Walmart access token'];
            }

            $feedXml = $this->buildItemFeedXml($sku, $title);
            Log::info('Walmart feed XML payload', [
                'sku' => $sku,
                'xml' => $feedXml,
            ]);

            $response = Http::withoutVerifying()->withHeaders($this->walmartFeedHeaders($accessToken))
                ->attach('file', $feedXml, 'mp-item-feed.xml')
                ->post($this->feedsSubmitUrl('MP_MAINTENANCE'));

            Log::info('Walmart feed submission response', [
                'sku' => $sku,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            if (! $response->successful() && $response->status() !== 202) {
                Log::error("❌ Walmart title update failed - SKU: {$sku}, Error: Feed submission failed", [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return ['success' => false, 'message' => 'Feed submission failed: ' . $response->body()];
            }

            $payload = $response->json() ?? [];
            $feedId = $payload['feedId'] ?? $payload['id'] ?? null;

            if (! $feedId && is_string($response->body())) {
                if (preg_match('/"feedId"\s*:\s*"?(?<id>[^",\s]+)"?/', $response->body(), $m)) {
                    $feedId = $m['id'];
                } elseif (preg_match('/<feedId>(?<id>[^<]+)<\/feedId>/', $response->body(), $m)) {
                    $feedId = $m['id'];
                }
            }

            if (! $feedId) {
                Log::error("❌ Walmart title update failed - SKU: {$sku}, Error: feedId not returned", [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return ['success' => false, 'message' => 'Feed accepted but feedId missing'];
            }

            Log::info("📤 Walmart feed submitted - Feed ID: {$feedId}");

            // Poll feed status until final state.
            $statusResult = $this->pollFeedStatus((string) $feedId, $accessToken);
            $finalStatus = strtoupper((string) ($statusResult['feedStatus'] ?? $statusResult['feed_status'] ?? 'UNKNOWN'));

            if (in_array($finalStatus, ['PROCESSED', 'COMPLETED', 'DONE'], true)) {
                Log::info("✅ Walmart title updated successfully - SKU: {$sku}");
                return [
                    'success' => true,
                    'message' => 'Walmart title updated successfully',
                    'feed_id' => (string) $feedId,
                    'feed_status' => $finalStatus,
                    'response' => $statusResult,
                ];
            }

            Log::error("❌ Walmart title update failed - SKU: {$sku}, Error: Feed status {$finalStatus}", [
                'feed_id' => $feedId,
                'feed_response' => $statusResult,
            ]);
            return [
                'success' => false,
                'message' => 'Feed processing failed with status: ' . $finalStatus,
                'feed_id' => (string) $feedId,
                'feed_status' => $finalStatus,
                'response' => $statusResult,
            ];
        } catch (\Throwable $e) {
            Log::error("❌ Walmart title update failed - SKU: {$sku}, Error: {$e->getMessage()}");
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    private function buildItemFeedXml(string $sku, string $title): string
    {
        $escapedSku = htmlspecialchars($sku, ENT_XML1);
        $escapedTitle = htmlspecialchars($title, ENT_XML1);

        return '<?xml version="1.0" encoding="UTF-8"?>
<MPItemFeed xmlns="http://walmart.com/" xmlns:ns2="http://walmart.com/mp/orders" xmlns:ns3="http://walmart.com/">
  <MPItemFeedHeader>
    <mart>US</mart>
    <sellingChannel>marketplace</sellingChannel>
    <processMode>REPLACE</processMode>
    <subset>EXTERNAL</subset>
    <locale>en</locale>
    <version>4.8</version>
  </MPItemFeedHeader>
  <MPItem>
    <Orderable>
      <sku>' . $escapedSku . '</sku>
      <productName>' . $escapedTitle . '</productName>
      <shelfDescription>' . $escapedTitle . '</shelfDescription>
      <productType>Item</productType>
    </Orderable>
  </MPItem>
</MPItemFeed>';
    }

    /**
     * Update shelf / marketing copy with bullet text via MP_ITEM feed (full text, no truncation).
     *
     * @return array{success:bool,message:string,feed_id?:string,feed_status?:string,response?:mixed}
     */
    public function updateBulletPoints(string $sku, string $bulletPoints): array
    {
        $sku = trim($sku);
        $body = trim($bulletPoints);
        if ($sku === '' || $body === '') {
            return ['success' => false, 'message' => 'SKU and bullet points are required.'];
        }

        $feedXml = $this->buildBulletFeedXml($sku, $body);

        return $this->submitMpItemFeed(
            $feedXml,
            $sku,
            'Walmart bullet points',
            'Walmart bullet points updated successfully',
            'MP_MAINTENANCE'
        );
    }

    /**
     * Product description via MP_ITEM feed (shortDescription only — separate from bullet shelf copy).
     *
     * @return array{success:bool,message:string,feed_id?:string,feed_status?:string,response?:mixed}
     */
    public function updateProductDescription(string $identifier, string $description): array
    {
        $sku = trim($identifier);
        $body = trim($description);
        if ($sku === '' || $body === '') {
            return ['success' => false, 'message' => 'SKU and description are required.'];
        }

        $feedXml = $this->buildDescriptionFeedXml($sku, $body);

        return $this->submitMpItemFeed(
            $feedXml,
            $sku,
            'Walmart description',
            'Walmart description updated successfully',
            'MP_MAINTENANCE'
        );
    }

    private function buildDescriptionFeedXml(string $sku, string $description): string
    {
        $escapedSku = htmlspecialchars($sku, ENT_XML1);
        $escaped = htmlspecialchars($description, ENT_XML1);
        $lines = preg_split('/\r\n|\r|\n/', $description);
        $titleLine = trim($lines[0] ?? '') ?: $sku;
        $escapedName = htmlspecialchars($titleLine, ENT_XML1);

        return '<?xml version="1.0" encoding="UTF-8"?>
<MPItemFeed xmlns="http://walmart.com/" xmlns:ns2="http://walmart.com/mp/orders" xmlns:ns3="http://walmart.com/">
  <MPItemFeedHeader>
    <mart>US</mart>
    <sellingChannel>marketplace</sellingChannel>
    <processMode>REPLACE</processMode>
    <subset>EXTERNAL</subset>
    <locale>en</locale>
    <version>4.8</version>
  </MPItemFeedHeader>
  <MPItem>
    <Orderable>
      <sku>'.$escapedSku.'</sku>
      <productName>'.$escapedName.'</productName>
      <shortDescription>'.$escaped.'</shortDescription>
      <productType>Item</productType>
    </Orderable>
  </MPItem>
</MPItemFeed>';
    }

    private function buildBulletFeedXml(string $sku, string $bulletText): string
    {
        $escapedSku = htmlspecialchars($sku, ENT_XML1);
        $escaped = htmlspecialchars($bulletText, ENT_XML1);
        $lines = preg_split('/\r\n|\r|\n/', $bulletText);
        $titleLine = trim($lines[0] ?? '') ?: $sku;
        $escapedName = htmlspecialchars($titleLine, ENT_XML1);

        return '<?xml version="1.0" encoding="UTF-8"?>
<MPItemFeed xmlns="http://walmart.com/" xmlns:ns2="http://walmart.com/mp/orders" xmlns:ns3="http://walmart.com/">
  <MPItemFeedHeader>
    <mart>US</mart>
    <sellingChannel>marketplace</sellingChannel>
    <processMode>REPLACE</processMode>
    <subset>EXTERNAL</subset>
    <locale>en</locale>
    <version>4.8</version>
  </MPItemFeedHeader>
  <MPItem>
    <Orderable>
      <sku>' . $escapedSku . '</sku>
      <productName>' . $escapedName . '</productName>
      <shelfDescription>' . $escaped . '</shelfDescription>
      <shortDescription>' . $escaped . '</shortDescription>
      <productType>Item</productType>
    </Orderable>
  </MPItem>
</MPItemFeed>';
    }

    /**
     * @return array{success:bool,message:string,feed_id?:string,feed_status?:string,response?:mixed}
     */
    private function submitMpItemFeed(
        string $feedXml,
        string $sku,
        string $logLabel,
        string $successMessage = 'Walmart update completed successfully',
        string $feedType = 'MP_MAINTENANCE',
    ): array {
        Log::info("🚀 {$logLabel} update started", ['sku' => $sku, 'feed_type' => $feedType]);

        try {
            $accessToken = $this->getAccessToken();
            if (! $accessToken) {
                return ['success' => false, 'message' => 'Failed to get Walmart access token'];
            }

            $response = Http::withoutVerifying()->withHeaders($this->walmartFeedHeaders($accessToken))
                ->attach('file', $feedXml, 'mp-item-feed.xml')
                ->post($this->feedsSubmitUrl($feedType));

            if (! $response->successful() && $response->status() !== 202) {
                return ['success' => false, 'message' => 'Feed submission failed: ' . $response->body()];
            }

            $payload = $response->json() ?? [];
            $feedId = $payload['feedId'] ?? $payload['id'] ?? null;

            if (! $feedId && is_string($response->body())) {
                if (preg_match('/"feedId"\s*:\s*"?(?<id>[^",\s]+)"?/', $response->body(), $m)) {
                    $feedId = $m['id'];
                } elseif (preg_match('/<feedId>(?<id>[^<]+)<\/feedId>/', $response->body(), $m)) {
                    $feedId = $m['id'];
                }
            }

            if (! $feedId) {
                return ['success' => false, 'message' => 'Feed accepted but feedId missing'];
            }

            $statusResult = $this->pollFeedStatus((string) $feedId, $accessToken);
            $finalStatus = strtoupper((string) ($statusResult['feedStatus'] ?? $statusResult['feed_status'] ?? 'UNKNOWN'));

            if (in_array($finalStatus, ['PROCESSED', 'COMPLETED', 'DONE'], true)) {
                return [
                    'success' => true,
                    'message' => $successMessage,
                    'feed_id' => (string) $feedId,
                    'feed_status' => $finalStatus,
                    'response' => $statusResult,
                ];
            }

            return [
                'success' => false,
                'message' => 'Feed processing failed with status: ' . $finalStatus,
                'feed_id' => (string) $feedId,
                'feed_status' => $finalStatus,
                'response' => $statusResult,
            ];
        } catch (\Throwable $e) {
            Log::error("Walmart {$logLabel} failed", ['sku' => $sku, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Get Walmart feed status by feed ID.
     */
    public function getFeedStatus(string $feedId, ?string $accessToken = null): array
    {
        $token = $accessToken ?: $this->getAccessToken();
        if (! $token) {
            return ['feedStatus' => 'ERROR', 'message' => 'Failed to get access token for feed status'];
        }

        $response = Http::withoutVerifying()->withHeaders([
            'WM_SEC.ACCESS_TOKEN' => $token,
            'WM_QOS.CORRELATION_ID' => (string) Str::uuid(),
            'WM_SVC.NAME' => 'Walmart Marketplace',
            'WM_MARKET_ID' => $this->marketplaceId,
            'WM_CONSUMER.CHANNEL.TYPE' => config('services.walmart.channel_type'),
            'Accept' => 'application/json',
        ])->get($this->baseUrl . '/v3/feeds/' . $feedId);

        if ($response->failed()) {
            return [
                'feedStatus' => 'ERROR',
                'status' => $response->status(),
                'message' => $response->body(),
            ];
        }

        return $response->json() ?? [];
    }

    private function pollFeedStatus(string $feedId, string $accessToken): array
    {
        $attempts = 10;
        $sleepSeconds = 3;

        for ($i = 0; $i < $attempts; $i++) {
            $status = $this->getFeedStatus($feedId, $accessToken);
            $feedStatus = strtoupper((string) ($status['feedStatus'] ?? $status['feed_status'] ?? 'UNKNOWN'));

            if (in_array($feedStatus, ['PROCESSED', 'COMPLETED', 'DONE', 'ERROR', 'FAILED'], true)) {
                return $status;
            }

            sleep($sleepSeconds);
        }

        return ['feedStatus' => 'UNKNOWN', 'message' => 'Feed status polling timeout', 'feedId' => $feedId];
    }

    public function updatePrice(string $sku, float $price): array
    {
        $accessToken = $this->getAccessToken();

        $payload = [
            'sku' => $sku,
            'pricing' => [
                [
                    'currentPriceType' => 'BASE',
                    'currentPrice' => [
                        'currency' => 'USD',
                        'amount' => number_format($price, 2, '.', '')
                    ]
                ]
            ]
        ];

        $endpoint = $this->baseUrl . "/v3/price";

        // MSRP (maximum retail price) as the comparison price, only when it is above our price.
        $msrp = \App\Support\Marketplace\MsrpCatalog::above($sku, $price);
        if ($msrp !== null) {
            $payload['pricing'][0]['comparisonPrice'] = [
                'currency' => 'USD',
                'amount' => number_format($msrp, 2, '.', ''),
            ];
        }
        $send = fn (array $body) => Http::withHeaders([
            'WM_QOS.CORRELATION_ID' => uniqid(),
            'WM_SEC.ACCESS_TOKEN' => $accessToken,
            'WM_SVC.NAME' => 'Walmart Marketplace',
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ])->put($endpoint, $body);
        $response = $send($payload);
        if ($response->failed() && $msrp !== null) {
            // The price itself must never fail because of the MSRP.
            Log::warning('Walmart price push with MSRP rejected, retrying without it', ['sku' => $sku, 'msrp' => $msrp]);
            unset($payload['pricing'][0]['comparisonPrice']);
            $response = $send($payload);
        }

        if ($response->failed()) {
            throw new Exception('Failed to update Walmart price: ' . $response->body());
        }
        Log::info('Walmart Price Update Response: ', $response->json());
        return $response->json();
    }

    /**
     * @param  list<string>  $videos
     * @return array{success: bool, message: string, normalized_urls?: list<string>, feed_id?: string, feed_status?: string}
     */
    public function updateVideos(string $identifier, array $videos, string $mode = 'replace'): array
    {
        $videos = array_slice(array_values(array_unique(array_filter(array_map('trim', $videos), fn ($v) => $v !== ''))), 0, 1);
        if (trim($identifier) === '' || $videos === []) {
            return ['success' => false, 'message' => 'SKU and at least one video URL are required.'];
        }

        foreach ($videos as $url) {
            if (! preg_match('#^https?://#i', $url)) {
                return ['success' => false, 'message' => 'Invalid video URL (must be http/https).'];
            }
        }

        $sku = trim($identifier);
        $escapedSku = htmlspecialchars($sku, ENT_XML1);
        $videoUrl = htmlspecialchars($videos[0], ENT_XML1);

        $feedXml = '<?xml version="1.0" encoding="UTF-8"?>
<MPItemFeed xmlns="http://walmart.com/" xmlns:ns2="http://walmart.com/mp/orders" xmlns:ns3="http://walmart.com/">
  <MPItemFeedHeader>
    <mart>US</mart>
    <sellingChannel>marketplace</sellingChannel>
    <processMode>REPLACE</processMode>
    <subset>EXTERNAL</subset>
    <locale>en</locale>
    <version>4.8</version>
  </MPItemFeedHeader>
  <MPItem>
    <Orderable>
      <sku>'.$escapedSku.'</sku>
      <productType>Item</productType>
    </Orderable>
    <Visible>
      <videoUrl>'.$videoUrl.'</videoUrl>
      <productVideoUrl>'.$videoUrl.'</productVideoUrl>
    </Visible>
  </MPItem>
</MPItemFeed>';

        $result = $this->submitMpItemFeed($feedXml, $sku, 'Walmart product video');
        if ($result['success'] ?? false) {
            $result['message'] = 'Walmart product video submitted via MP_ITEM feed.';
            $result['normalized_urls'] = $videos;
        }

        return $result;
    }

    /**
     * @param  list<string>  $images
     * @return array{success: bool, message: string, normalized_urls?: list<string>}
     */
    public function updateImages(string $identifier, array $images, string $mode = 'replace'): array
    {
        $images = array_slice(array_values(array_unique(array_filter(array_map('trim', $images), fn ($v) => $v !== ''))), 0, 12);
        if (trim($identifier) === '' || $images === []) {
            return ['success' => false, 'message' => 'SKU and at least one image URL are required.'];
        }

        foreach ($images as $url) {
            if (! preg_match('#^https?://#i', $url)) {
                return ['success' => false, 'message' => 'Invalid image URL (must be http/https).'];
            }
        }

        $sku = trim($identifier);
        $feedXml = $this->buildImageFeedXml($sku, $images);
        $result = $this->submitMpItemFeed($feedXml, $sku, 'Walmart product images');
        if ($result['success'] ?? false) {
            $this->saveImageUrlsToMetricsRow('walmart_metrics', $sku, $images);
            $result['message'] = 'Walmart product images submitted via MP_ITEM feed.';
            $result['normalized_urls'] = $images;
        }

        return $result;
    }

    private function buildImageFeedXml(string $sku, array $images): string
    {
        $escapedSku = htmlspecialchars($sku, ENT_XML1);
        $visible = '';
        foreach ($images as $i => $url) {
            $escaped = htmlspecialchars($url, ENT_XML1);
            if ($i === 0) {
                $visible .= "\n      <mainImageUrl>{$escaped}</mainImageUrl>";
            }
            $visible .= "\n      <productSecondaryImageURL>{$escaped}</productSecondaryImageURL>";
        }

        return '<?xml version="1.0" encoding="UTF-8"?>
<MPItemFeed xmlns="http://walmart.com/" xmlns:ns2="http://walmart.com/mp/orders" xmlns:ns3="http://walmart.com/">
  <MPItemFeedHeader>
    <mart>US</mart>
    <sellingChannel>marketplace</sellingChannel>
    <processMode>REPLACE</processMode>
    <subset>EXTERNAL</subset>
    <locale>en</locale>
    <version>4.8</version>
  </MPItemFeedHeader>
  <MPItem>
    <Orderable>
      <sku>'.$escapedSku.'</sku>
      <productType>Item</productType>
    </Orderable>
    <Visible>'.$visible.'
    </Visible>
  </MPItem>
</MPItemFeed>';
    }


    public function getAccessTokenV1(): ?string
{
    $clientId     = config('services.walmart.client_id');
    $clientSecret = config('services.walmart.client_secret');

    if (!$clientId || !$clientSecret) {
        Log::error('Walmart credentials missing.');
        return null;
    }

    $authorization = base64_encode("{$clientId}:{$clientSecret}");

    $response = Http::withoutVerifying()->asForm()->withHeaders([
        'Authorization'         => "Basic {$authorization}",
        'WM_QOS.CORRELATION_ID' => "123",
        'WM_SVC.NAME'           => 'Walmart Marketplace',
        'Accept'                => 'application/json',
        'Content-Type'          => 'application/x-www-form-urlencoded',
    ])->post('https://marketplace.walmartapis.com/v3/token', [
        'grant_type' => 'client_credentials',
    ]);

    if ($response->successful()) {
        return $response->json()['access_token'] ?? null;
    }

    Log::error('Failed to fetch Walmart access token', [
        'status' => $response->status(),
        'body' => $response->json(),
    ]);

    return null;
}


public function getinventory(): array
{
    $accessToken = $this->getAccessToken();
    if (!$accessToken) {
        throw new \Exception('Failed to retrieve Walmart access token.');
    }

    $endpoint = $this->baseUrl . '/v3/inventories';
    $limit = 50;
    $cursor = null;
    $collected = [];

    do {
        $query = ['limit' => $limit];
        if ($cursor) {
            $query['nextCursor'] = $cursor;
        }

        $headers = [
            'WM_SEC.ACCESS_TOKEN'   => $accessToken,
            'WM_QOS.CORRELATION_ID' => (string) Str::uuid(),
            'WM_SVC.NAME'           => 'Walmart Marketplace',
            'WM_MARKET_ID'          => $this->marketplaceId,
            'Accept'                => 'application/json',
        ];

        $request = Http::withHeaders($headers);
        if (config('filesystems.default') === 'local') {
            $request = $request->withoutVerifying();
        }

        $response = $request->get($endpoint, $query);

        if ($response->failed()) {
            Log::error('Walmart inventory fetch failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new \Exception('Failed to fetch Walmart inventory');
        }

        $json = $response->json();
        $items = $json['elements'] ?? [];
        $collected = array_merge($collected, $items);
        $cursor = $json['meta']['nextCursor'] ?? null;

    } while ($cursor);

    // Process the collected inventory data
    $collected=$collected['inventories'];
    // dd($collected);
    foreach ($collected as $item) {
        $sku = $item['sku'] ?? null;
        $quantity = 0;
        
        // Extract quantity from the first node's available to sell amount
        if (isset($item['nodes'][0]['availToSellQty']['amount'])) {
            $quantity = (int) $item['nodes'][0]['availToSellQty']['amount'];
        } elseif (isset($item['nodes'][0]['inputQty']['amount'])) {
            // Fallback to inputQty if availToSellQty is not available
            $quantity = (int) $item['nodes'][0]['inputQty']['amount'];
        }
         if (!$sku) {
                Log::warning('Missing SKU in parsed Amazon data', $item);
                continue;
            }
            
        // Only process if we have a valid SKU
        if ($sku !== null) {
            ProductStockMapping::updateOrCreate(
                ['sku' => $sku],
                ['inventory_walmart' => $quantity]
            );
        }
    }

    return $collected;
}

}
