<?php

namespace App\Services;

use App\Models\DobaDataView;
use App\Models\DobaMetric;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use App\Models\ProductStockMapping;
use App\Services\Support\VideoMasterMarketplaceMethods;
use App\Services\Support\SavesMarketplaceImageMetrics;

class DobaApiService
{
    use VideoMasterMarketplaceMethods;
    use SavesMarketplaceImageMetrics;
    protected $baseUrl;

    public function __construct()
    {
        $this->baseUrl = 'https://openapi.doba.com/api';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.doba.app_key'))
            && filled(config('services.doba.private_key'));
    }

    /**
     * One page of seller orders. Pass ordBusiId to look up a single marketplace order.
     *
     * @param  array<string, mixed>  $body
     * @return list<array<string, mixed>>
     */
    public function querySellerOrderDetail(array $body, int $timeout = 12): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $timestamp = $this->getMillisecond();
        $content = $this->getContent($timestamp);
        try {
            $sign = $this->generateSignature($content);
        } catch (\Throwable $e) {
            Log::warning('Doba order query signature failed', ['error' => $e->getMessage()]);

            return [];
        }

        try {
            $response = Http::withoutVerifying()
                ->timeout(max(3, $timeout))
                ->connectTimeout(4)
                ->withHeaders([
                    'appKey' => config('services.doba.app_key'),
                    'signType' => 'rsa2',
                    'timestamp' => $timestamp,
                    'sign' => $sign,
                    'Content-Type' => 'application/json',
                ])
                ->post($this->baseUrl.'/seller/queryOrderDetail', $body);
        } catch (\Throwable $e) {
            Log::warning('Doba order query failed', ['error' => $e->getMessage()]);

            return [];
        }

        $json = $response->json();
        if (! is_array($json) || (string) ($json['responseCode'] ?? '') !== '000000') {
            return [];
        }

        $businessData = $json['businessData'] ?? null;
        if (! is_array($businessData)) {
            return [];
        }
        $status = $businessData['businessStatus'] ?? $businessData[0]['businessStatus'] ?? null;
        if ($status !== null && (string) $status !== '000000') {
            return [];
        }

        $rows = $businessData[0]['data'] ?? $businessData['data'] ?? [];
        if (! is_array($rows)) {
            return [];
        }
        if ($rows !== [] && ! array_is_list($rows)) {
            $rows = [$rows];
        }

        return array_values(array_filter($rows, 'is_array'));
    }

    /**
     * Push available inventory for a Doba itemNo.
     * Stock lives on /goods/stock/update (same form style as /goods/price/update).
     * /goods/update expects a full product body, and /goods/info/update does not exist.
     *
     * @return array{success: bool, message: string, response?: mixed, errors?: string}
     */
    public function updateItemInventory(string $itemNo, int $qty): array
    {
        $itemNo = trim($itemNo);
        if ($itemNo === '') {
            return ['success' => false, 'message' => 'itemNo is required.', 'errors' => 'itemNo is required.'];
        }
        if (! $this->isConfigured()) {
            return ['success' => false, 'message' => 'Doba API credentials missing.', 'errors' => 'Doba API credentials missing.'];
        }

        $qty = max(0, $qty);
        $url = $this->baseUrl.'/goods/stock/update';
        // Doba validates a field named inventory as an integer. availableInventory
        // (the name goods/detail returns) is ignored, which produces
        // "Inventory should be a positive integer greater than or equal to 0."
        $attempts = [
            'json' => ['itemNo' => $itemNo, 'inventory' => $qty],
            'form' => ['itemNo' => $itemNo, 'inventory' => $qty],
        ];

        try {
            $lastError = 'Doba inventory update failed.';
            $lastData = [];
            foreach ($attempts as $mode => $payload) {
                $response = null;
                for ($try = 0; $try < 2; $try++) {
                    $timestamp = $this->getMillisecond();
                    $sign = $this->generateSignature($this->getContent($timestamp));
                    $pending = Http::withHeaders([
                        'appKey' => config('services.doba.app_key'),
                        'signType' => 'rsa2',
                        'timestamp' => (string) $timestamp,
                        'sign' => $sign,
                    ])->timeout(30);
                    $response = $mode === 'json'
                        ? $pending->asJson()->post($url, $payload)
                        : $pending->asForm()->post($url, $payload);
                    if ($response->status() !== 429) {
                        break;
                    }
                    sleep(2);
                }

                $data = $response->json();
                $data = is_array($data) ? $data : [];
                Log::info('Doba inventory update response', [
                    'url' => $url,
                    'mode' => $mode,
                    'item_no' => $itemNo,
                    'qty' => $qty,
                    'status' => $response->status(),
                    'response' => mb_substr((string) $response->body(), 0, 500),
                ]);

                $error = $this->dobaWriteError($response->status(), $data, (string) $response->body());
                if ($error === null) {
                    return [
                        'success' => true,
                        'message' => 'Doba inventory updated.',
                        'response' => $data,
                    ];
                }
                $lastError = $error;
                $lastData = $data;
            }

            return ['success' => false, 'message' => $lastError, 'errors' => $lastError, 'response' => $lastData];
        } catch (\Throwable $e) {
            Log::error('Doba updateItemInventory failed', ['item_no' => $itemNo, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage(), 'errors' => $e->getMessage()];
        }
    }

    /**
     * Shared success check for Doba form writes (price, stock).
     */
    private function dobaWriteError(int $status, array $data, string $body): ?string
    {
        $apiMsg = trim((string) ($data['responseMessage'] ?? $data['message'] ?? ''));
        if ($status === 429) {
            return 'Doba rate limit hit (HTTP 429). Wait a minute and push again.';
        }
        if ($status < 200 || $status >= 300) {
            if ($apiMsg !== '' && stripos($apiMsg, 'whitelist') !== false) {
                return 'Doba API IP whitelist check failed — add this server IP in the Doba Open Platform app settings.';
            }

            return 'HTTP '.$status.': '.($apiMsg !== '' ? $apiMsg : mb_substr($body, 0, 300));
        }
        if (isset($data['responseCode']) && (string) $data['responseCode'] !== '000000') {
            return $apiMsg !== '' ? $apiMsg : 'Doba API error '.$data['responseCode'];
        }

        $business = $data['businessData'] ?? null;
        if (is_array($business) && array_is_list($business)) {
            $business = $business[0] ?? null;
        }
        if (! is_array($business)) {
            return null;
        }
        $businessStatus = (string) ($business['businessStatus'] ?? '');
        $businessMsg = trim((string) ($business['businessMessage'] ?? ''));
        if (($businessStatus !== '' && $businessStatus !== '000000')
            || (array_key_exists('successful', $business) && $business['successful'] !== true)) {
            return $businessMsg !== '' ? $businessMsg : 'Doba rejected the inventory update.';
        }

        return null;
    }

    /**
     * Update product title for the given SKU on Doba.
     *
     * @return array{success: bool, message: string}
     */
    public function updateTitle(string $sku, string $title): array
    {
        $title = trim($title);
        if (trim($sku) === '' || $title === '') {
            return ['success' => false, 'message' => 'SKU and title are required.'];
        }

        return $this->dobaContentUpdate($sku, 'title', function (array $product) use ($title) {
            $product['productName'] = $title;

            return $product;
        }, 'Doba title updated.');
    }

    /**
     * goods/update saves the whole SPU (all SKUs with their variation props), so read the live
     * product from goods/detail, apply one change and send it all back as signed JSON.
     * The successful result is cached so the next part of the same push builds on it instead of
     * reverting it.
     *
     * @param  callable(array<string, mixed>, int): array<string, mixed>  $mutate  receives the product and the target SKU index
     * @return array{success: bool, message: string}
     */
    private function dobaContentUpdate(string $identifier, string $label, callable $mutate, string $okMessage, bool $fresh = false): array
    {
        try {
            $itemNo = $this->resolveSkuToItemNo($identifier);
            if (! $itemNo) {
                return ['success' => false, 'message' => 'SKU or item_id not found in DobaMetric/DobaDataView. Sync Doba listings first.'];
            }
            $spuId = '';
            try {
                $spuId = trim((string) (DobaMetric::query()->where('item_id', $itemNo)->value('goods_id') ?? ''));
            } catch (\Throwable) {
                $spuId = '';
            }

            if ($fresh && $spuId !== '') {
                Cache::forget($this->dobaProductCacheKey($spuId));
            }
            $product = $this->dobaLiveProduct($spuId, (string) $itemNo);
            if ($product === null) {
                return ['success' => false, 'message' => 'Could not load this product from Doba (goods/detail) to update it. Check the Doba listing exists, then push again.'];
            }
            $spuId = trim((string) ($product['spuId'] ?? $spuId));

            $skuIndex = $this->dobaSkuIndex($product, (string) $itemNo, trim($identifier));
            if ($skuIndex === null) {
                return ['success' => false, 'message' => 'This SKU was not found inside its Doba product ('.$spuId.').'];
            }

            $product = $mutate($product, $skuIndex);
            $payload = $this->dobaUpdatePayload($product);

            $response = null;
            for ($try = 0; $try < 2; $try++) {
                $timestamp = $this->getMillisecond();
                $sign = $this->generateSignature($this->getContent($timestamp));
                $response = Http::withoutVerifying()->timeout(40)->withHeaders([
                    'appKey' => config('services.doba.app_key'),
                    'signType' => 'rsa2',
                    'timestamp' => $timestamp,
                    'sign' => $sign,
                ])->asJson()->post($this->baseUrl.'/goods/update', $payload);
                if ($response->status() !== 429) {
                    break;
                }
                sleep(4);
            }

            $data = $response->json();
            $data = is_array($data) ? $data : [];
            $apiMsg = trim((string) ($data['responseMessage'] ?? $data['message'] ?? ''));
            $business = is_array($data['businessData'] ?? null) ? $data['businessData'] : [];
            $businessMsg = trim((string) ($business['businessMessage'] ?? ($business[0]['businessMessage'] ?? '')));
            $businessStatus = (string) ($business['businessStatus'] ?? ($business[0]['businessStatus'] ?? ''));
            Log::info('Doba content update response', [
                'item_no' => $itemNo,
                'spu_id' => $spuId,
                'part' => $label,
                'variation_props' => array_map(fn ($s) => [$s['skuCode'] ?? '', $s['variationProps'] ?? []], $payload['skus'] ?? []),
                'status' => $response->status(),
                'response' => mb_substr((string) $response->body(), 0, 800),
            ]);

            if ($response->status() === 429) {
                return ['success' => false, 'message' => 'Doba rate limit hit (HTTP 429). Wait a minute and push again.'];
            }
            if (! $response->successful()) {
                if (stripos($apiMsg, 'whitelist') !== false) {
                    return ['success' => false, 'message' => 'Doba API IP whitelist check failed — add this server IP in the Doba Open Platform app settings.'];
                }

                return ['success' => false, 'message' => 'HTTP '.$response->status().': '.($apiMsg !== '' ? $apiMsg : mb_substr((string) $response->body(), 0, 300))];
            }
            if (isset($data['responseCode']) && (string) $data['responseCode'] !== '000000') {
                return ['success' => false, 'message' => $apiMsg !== '' ? $apiMsg : 'Doba API error '.$data['responseCode']];
            }
            if (($businessStatus !== '' && $businessStatus !== '000000')
                || (array_key_exists('successful', $business) && $business['successful'] !== true)) {
                return ['success' => false, 'message' => $businessMsg !== '' ? $businessMsg : 'Doba rejected the '.$label.' update.'];
            }

            Cache::put($this->dobaProductCacheKey($spuId), $product, now()->addMinutes(10));

            return ['success' => true, 'message' => $okMessage];
        } catch (\Throwable $e) {
            Log::warning('Doba content update failed', ['identifier' => $identifier, 'part' => $label, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    private function dobaProductCacheKey(string $spuId): string
    {
        return 'doba_lm_product:'.$spuId;
    }

    /**
     * Full SPU from goods/detail (filtered lookups first, then a catalog scan).
     *
     * @return array<string, mixed>|null
     */
    private function dobaLiveProduct(string $spuId, string $itemNo): ?array
    {
        if ($spuId !== '') {
            $cached = Cache::get($this->dobaProductCacheKey($spuId));
            if (is_array($cached) && is_array($cached['skus'] ?? null)) {
                return $cached;
            }
        }

        $matches = function (array $product) use ($spuId, $itemNo): bool {
            if ($spuId !== '' && strcasecmp(trim((string) ($product['spuId'] ?? '')), $spuId) === 0) {
                return true;
            }
            foreach (($product['skus'] ?? []) as $sku) {
                foreach ((is_array($sku) ? ($sku['stocks'] ?? []) : []) as $stock) {
                    if (is_array($stock) && strcasecmp(trim((string) ($stock['itemNo'] ?? '')), $itemNo) === 0) {
                        return true;
                    }
                }
            }

            return false;
        };

        $filters = array_values(array_filter([
            $spuId !== '' ? ['spuId' => $spuId] : null,
            ['itemNo' => $itemNo],
        ]));
        foreach ($filters as $extra) {
            foreach ($this->fetchGoodsDetailPage(1, 50, $extra) as $product) {
                if (is_array($product) && $matches($product)) {
                    return $product;
                }
            }
        }
        for ($page = 1; $page <= 40; $page++) {
            $rows = $this->fetchGoodsDetailPage($page, 100);
            foreach ($rows as $product) {
                if (is_array($product) && $matches($product)) {
                    return $product;
                }
            }
            if (count($rows) < 100) {
                break;
            }
            usleep(150000);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $product
     */
    private function dobaSkuIndex(array $product, string $itemNo, string $skuCode): ?int
    {
        foreach (array_values($product['skus'] ?? []) as $i => $sku) {
            if (! is_array($sku)) {
                continue;
            }
            foreach (($sku['stocks'] ?? []) as $stock) {
                if (is_array($stock) && strcasecmp(trim((string) ($stock['itemNo'] ?? '')), $itemNo) === 0) {
                    return $i;
                }
            }
            if ($skuCode !== '' && strcasecmp(trim((string) ($sku['skuCode'] ?? '')), $skuCode) === 0) {
                return $i;
            }
        }

        return null;
    }

    /**
     * goods/detail reports every SKU's variation prop with the full comma-joined value list
     * ("235 Black,58 Blue,…"), which goods/update rejects as an invalid variation property.
     * Give each SKU its own single value: the Shopify variant title when it is one of Doba's
     * values, otherwise the value at the SKU's position (Doba lists them in SKU order), otherwise
     * the Shopify variant title, otherwise the SKU code.
     *
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>
     */
    private function dobaUpdatePayload(array $product): array
    {
        $skus = array_values(array_filter($product['skus'] ?? [], 'is_array'));
        $shopifyTitles = $this->shopifyVariantTitles(array_map(fn ($s) => (string) ($s['skuCode'] ?? ''), $skus));

        // Every value Doba knows per property name, across all SKUs (used to decode SKU-code abbreviations).
        $allOptions = [];
        foreach ($skus as $sku) {
            foreach (($sku['variationProps'] ?? []) as $prop) {
                if (! is_array($prop)) {
                    continue;
                }
                $n = trim((string) ($prop['propName'] ?? ''));
                foreach (explode(',', (string) ($prop['propValue'] ?? '')) as $o) {
                    $o = trim($o);
                    if ($o !== '' && ! in_array($o, $allOptions[$n] ?? [], true)) {
                        $allOptions[$n][] = $o;
                    }
                }
            }
        }

        $used = [];
        foreach ($skus as $i => $sku) {
            $props = [];
            foreach (($sku['variationProps'] ?? []) as $prop) {
                if (! is_array($prop)) {
                    continue;
                }
                $name = trim((string) ($prop['propName'] ?? ''));
                $raw = trim((string) ($prop['propValue'] ?? ''));
                $options = array_values(array_filter(array_map('trim', explode(',', $raw)), fn ($v) => $v !== ''));
                $shopify = $shopifyTitles[strtoupper(trim((string) ($sku['skuCode'] ?? '')))] ?? '';

                // SKU code suffix ("CAPO AL BLU" -> BLU) decoded against the property's values ("Blue"): the most
                // reliable per-SKU answer, and it also repairs values that an earlier push assigned by position.
                $value = $this->dobaOptionFromSkuCode((string) ($sku['skuCode'] ?? ''), $allOptions[$name] ?? $options);
                if ($value === '') {
                    $value = count($options) === 1 ? $options[0] : '';
                }
                if ($value === '' && $shopify !== '') {
                    foreach ($options as $opt) {
                        if (strcasecmp($opt, $shopify) === 0) {
                            $value = $opt;
                            break;
                        }
                    }
                }
                if ($value === '' && isset($options[$i]) && ! isset($used[$name][mb_strtolower($options[$i])])) {
                    $value = $options[$i];
                }
                if ($value === '') {
                    $value = $shopify !== '' ? $shopify : trim((string) ($sku['skuCode'] ?? ''));
                }
                $used[$name][mb_strtolower($value)] = true;
                $props[] = ['propName' => $name !== '' ? $name : 'Style', 'propValue' => $value];
            }
            if ($props === []) {
                $shopify = $shopifyTitles[strtoupper(trim((string) ($sku['skuCode'] ?? '')))] ?? '';
                $props[] = ['propName' => 'Style', 'propValue' => $shopify !== '' ? $shopify : trim((string) ($sku['skuCode'] ?? ''))];
            }
            $sku['variationProps'] = $props;
            // goods/detail returns image links but goods/update wants image ids (the dg-<id> part of the link).
            if (isset($sku['images']) && is_array($sku['images'])) {
                $sku['images'] = array_values(array_filter(array_map(function ($img) {
                    $v = trim((string) (is_array($img) ? ($img['url'] ?? $img['imageUrl'] ?? '') : $img));
                    $id = $this->dobaImageIdFromUrl($v);

                    return $id !== '' ? $id : $v;
                }, $sku['images']), fn ($v) => $v !== ''));
            }
            $skus[$i] = array_filter($sku, fn ($v) => $v !== null);
        }

        $payload = array_filter($product, fn ($v) => $v !== null);
        $payload['skus'] = $skus;

        return $payload;
    }

    /**
     * Match the last word of a SKU code (BLK, BLU, SLV, YLW...) to the one option whose letters contain it in order
     * and start with the same letter (Black, Blue, Silver, Yellow). Returns '' unless exactly one option matches.
     *
     * @param  list<string>  $options
     */
    private function dobaOptionFromSkuCode(string $skuCode, array $options): string
    {
        $parts = preg_split('/[\s_\-]+/', trim($skuCode)) ?: [];
        $token = strtoupper((string) preg_replace('/[^A-Za-z]/', '', (string) end($parts)));
        if (strlen($token) < 2 || count($options) < 2) {
            return '';
        }
        $hits = [];
        foreach ($options as $opt) {
            $letters = strtoupper((string) preg_replace('/[^A-Za-z]/', '', $opt));
            if ($letters === '' || $letters[0] !== $token[0]) {
                continue;
            }
            $pos = 0;
            $ok = true;
            foreach (str_split($token) as $ch) {
                $f = strpos($letters, $ch, $pos);
                if ($f === false) {
                    $ok = false;
                    break;
                }
                $pos = $f + 1;
            }
            if ($ok) {
                $hits[] = $opt;
            }
        }

        return count($hits) === 1 ? $hits[0] : '';
    }

    /**
     * @param  list<string>  $skuCodes
     * @return array<string, string> upper-cased SKU => Shopify variant title (blank for "Default Title")
     */
    private function shopifyVariantTitles(array $skuCodes): array
    {
        $skuCodes = array_values(array_filter(array_map('trim', $skuCodes), fn ($s) => $s !== ''));
        if ($skuCodes === []) {
            return [];
        }
        try {
            if (! Schema::hasTable('shopify_skus') || ! Schema::hasColumn('shopify_skus', 'variant_title')) {
                return [];
            }
            $rows = DB::table('shopify_skus')->whereIn('sku', $skuCodes)->get(['sku', 'variant_title']);
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row->variant_title ?? ''));
            if ($title === '' || strcasecmp($title, 'Default Title') === 0) {
                continue;
            }
            $out[strtoupper(trim((string) $row->sku))] = $title;
        }

        return $out;
    }

    public function resolveItemNo(string $identifier): ?string
    {
        return $this->resolveSkuToItemNo($identifier);
    }

    private function resolveSkuToItemNo(string $identifier): ?string
    {
        $id = trim($identifier);
        if ($id === '') {
            return null;
        }

        $metric = DobaMetric::where('item_id', $id)->first();
        if ($metric && $metric->item_id) {
            return (string) $metric->item_id;
        }

        $metric = DobaMetric::query()
            ->whereRaw('LOWER(TRIM(sku)) = ?', [mb_strtolower($id)])
            ->first();
        if ($metric && $metric->item_id) {
            return (string) $metric->item_id;
        }

        $compact = preg_replace('/\s+/', '', $id) ?: $id;
        if ($compact !== $id) {
            $metric = DobaMetric::query()
                ->whereRaw("LOWER(REPLACE(TRIM(sku), ' ', '')) = ?", [mb_strtolower($compact)])
                ->first();
            if ($metric && $metric->item_id) {
                return (string) $metric->item_id;
            }
        }

        $view = DobaDataView::query()
            ->whereRaw('LOWER(TRIM(sku)) = ?', [mb_strtolower($id)])
            ->first();
        if ($view && isset($view->doba_product_id)) {
            return (string) $view->doba_product_id;
        }

        return null;
    }

    /**
     * Update item price in Doba API
     */
    public function updateItemPrice($itemId, $price, $selfPickPrice = null)
    {
        Log::info('DobaApiService::updateItemPrice started', [
            'item_id' => $itemId,
            'price' => $price,
            'self_pick_price' => $selfPickPrice
        ]);

        try {
            $timestamp = $this->getMillisecond();
            $content = $this->getContent($timestamp);
            $sign = $this->generateSignature($content);

            // Payload: listing price and/or pickup (prepaid) price.
            // Pickup-only pushes omit anticipatedIncome so listing price is unchanged.
            $payload = [
                'itemNo' => (string)$itemId,
            ];

            if ($price !== null && $price !== '') {
                $payload['anticipatedIncome'] = round((float) $price, 2);
            }

            if ($selfPickPrice !== null && $selfPickPrice !== '') {
                $payload['selfPickAnticipatedIncome'] = round((float) $selfPickPrice, 2);
                // Doba 610016/610017: form-urlencoded turns PHP true into "1".
                // The goods/price/update API only accepts the strings "true" / "false".
                $payload['supportSelfPick'] = 'true';
            }

            if (!isset($payload['anticipatedIncome']) && !isset($payload['selfPickAnticipatedIncome'])) {
                return [
                    'errors' => 'Price or self pick price is required.',
                ];
            }

            Log::info('Doba API request prepared', [
                'item_id' => $itemId,
                'price' => $price,
                'self_pick_price' => $selfPickPrice,
                'payload' => $payload
            ]);

            $url = $this->baseUrl . "/goods/price/update";

            $headers = [
                'appKey'     => config('services.doba.app_key'),
                'signType'   => 'rsa2',
                'timestamp'  => $timestamp,
                'sign'       => $sign,
                'Content-Type' => 'application/x-www-form-urlencoded',
            ];

            // Use POST with form data
            $response = Http::withHeaders($headers)->asForm()->post($url, $payload);

            $statusCode = $response->status();
            $responseData = $response->json();

            Log::info('Doba API response received', [
                'item_id' => $itemId,
                'status_code' => $statusCode,
                'response' => $responseData
            ]);

            // Check for HTTP errors first (surface Doba's responseMessage — e.g. IP whitelist)
            if ($response->failed()) {
                $apiMsg = is_array($responseData)
                    ? (string) ($responseData['responseMessage'] ?? $responseData['message'] ?? '')
                    : '';
                if ($apiMsg !== '' && (stripos($apiMsg, 'whitelist') !== false || stripos($apiMsg, 'IP') !== false)) {
                    $errorMsg = 'Doba API IP whitelist check failed — add this server\'s public IP in the Doba Open Platform app settings. (' . $apiMsg . ')';
                } elseif ($apiMsg !== '') {
                    $errorMsg = "HTTP Error {$statusCode}: {$apiMsg}";
                } else {
                    $errorMsg = "HTTP Error {$statusCode}";
                }
                Log::error('Doba HTTP request failed', [
                    'item_id' => $itemId,
                    'status' => $statusCode,
                    'response' => $responseData
                ]);
                return [
                    'errors' => $errorMsg,
                    'debug' => array_merge(['statusCode' => $statusCode], $responseData ?? [])
                ];
            }

            // Check Doba's response code
            if (isset($responseData['responseCode']) && $responseData['responseCode'] !== '000000') {
                $responseMsg = $responseData['responseMessage'] ?? 'Unknown error';
                Log::warning('Doba API returned error code', [
                    'item_id' => $itemId,
                    'response_code' => $responseData['responseCode'],
                    'response_message' => $responseMsg
                ]);
                return [
                    'errors' => $responseMsg,
                    'debug' => $responseData
                ];
            }

            // Check business-level success
            if (isset($responseData['businessData'])) {
                $businessData = $responseData['businessData'];
                
                if (isset($businessData['successful']) && $businessData['successful'] !== true) {
                    $businessMsg = $businessData['businessMessage'] ?? 'Business validation failed';
                    Log::warning('Doba business validation failed', [
                        'item_id' => $itemId,
                        'business_status' => $businessData['businessStatus'] ?? 'Unknown',
                        'business_message' => $businessMsg
                    ]);
                    
                    return [
                        'errors' => $businessMsg,
                        'debug' => $responseData
                    ];
                }
            }

            Log::info('Doba price update successful', [
                'item_id' => $itemId,
                'price' => $price
            ]);
            
            return $responseData;

        } catch (Exception $e) {
            Log::error('Exception in Doba updateItemPrice', [
                'item_id' => $itemId,
                'price' => $price,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return [
                'errors' => 'API Exception: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Update sale price in Doba API using /api/goods/sale/update
     * This endpoint requires different format with saleDetails array
     */
    public function updateSalePrice($itemId, $salePrice, $selfPickSalePrice = null)
    {
        Log::info('DobaApiService::updateSalePrice started', [
            'item_id' => $itemId,
            'sale_price' => $salePrice,
            'self_pick_sale_price' => $selfPickSalePrice
        ]);

        try {
            $timestamp = $this->getMillisecond();
            $content = $this->getContent($timestamp);
            $sign = $this->generateSignature($content);

            // Calculate sale start and end dates as Unix timestamps in milliseconds (PST timezone)
            // Start: today, End: 30 days from now (minimum promotion period)
            $pstTimezone = new \DateTimeZone('America/Los_Angeles');
            $startTimestamp = (new \DateTime('now', $pstTimezone))->getTimestamp() * 1000; // milliseconds
            $endTimestamp = (new \DateTime('+30 days', $pstTimezone))->getTimestamp() * 1000; // milliseconds

            // Payload for sale price update - correct format per API docs
            $saleDetail = [
                'itemNo' => (string)$itemId,
                'openSale' => true,  // Enable sale (boolean, not string)
                'salePriceAnticipated' => (float)$salePrice
            ];
            
            // Add self pick sale price if provided
            if ($selfPickSalePrice !== null) {
                $saleDetail['selfPickSalePriceAnticipated'] = (float)$selfPickSalePrice;
            }

            $payload = [
                'saleStartDate' => (string)$startTimestamp,
                'saleEndDate' => (string)$endTimestamp,
                'saleDetails' => json_encode([$saleDetail])
            ];

            Log::info('Doba Sale API request prepared', [
                'item_id' => $itemId,
                'sale_price' => $salePrice,
                'self_pick_sale_price' => $selfPickSalePrice,
                'payload' => $payload
            ]);

            $url = $this->baseUrl . "/goods/sale/update";

            $headers = [
                'appKey'     => config('services.doba.app_key'),
                'signType'   => 'rsa2',
                'timestamp'  => $timestamp,
                'sign'       => $sign,
                'Content-Type' => 'application/x-www-form-urlencoded',
            ];

            // Use POST with form data
            $response = Http::withHeaders($headers)->asForm()->post($url, $payload);

            $statusCode = $response->status();
            $responseData = $response->json();

            Log::info('Doba Sale API response received', [
                'item_id' => $itemId,
                'status_code' => $statusCode,
                'response' => $responseData
            ]);

            // Check for HTTP errors first
            if ($response->failed()) {
                $errorMsg = "HTTP Error {$statusCode}";
                Log::error('Doba Sale HTTP request failed', [
                    'item_id' => $itemId,
                    'status' => $statusCode,
                    'response' => $responseData
                ]);
                return [
                    'errors' => $errorMsg,
                    'debug' => array_merge(['statusCode' => $statusCode], $responseData ?? [])
                ];
            }

            // Check Doba's response code
            if (isset($responseData['responseCode']) && $responseData['responseCode'] !== '000000') {
                $responseMsg = $responseData['responseMessage'] ?? 'Unknown error';
                Log::warning('Doba Sale API returned error code', [
                    'item_id' => $itemId,
                    'response_code' => $responseData['responseCode'],
                    'response_message' => $responseMsg
                ]);
                return [
                    'errors' => $responseMsg,
                    'debug' => $responseData
                ];
            }

            // Check business-level success
            if (isset($responseData['businessData'])) {
                $businessData = $responseData['businessData'];
                
                if (isset($businessData['successful']) && $businessData['successful'] !== true) {
                    $businessMsg = $businessData['businessMessage'] ?? 'Business validation failed';
                    Log::warning('Doba Sale business validation failed', [
                        'item_id' => $itemId,
                        'business_status' => $businessData['businessStatus'] ?? 'Unknown',
                        'business_message' => $businessMsg
                    ]);
                    
                    return [
                        'errors' => $businessMsg,
                        'debug' => $responseData
                    ];
                }
            }

            Log::info('Doba sale price update successful', [
                'item_id' => $itemId,
                'sale_price' => $salePrice
            ]);
            
            return $responseData;

        } catch (Exception $e) {
            Log::error('Exception in Doba updateSalePrice', [
                'item_id' => $itemId,
                'sale_price' => $salePrice,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return [
                'errors' => 'API Exception: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Doba "Get sale Price" (GET /api/goods/sale/detail) for ONE spuId.
     *
     * @return array{ok: bool, error: ?string, has_sale: bool, start: ?string, end: ?string, items: array<string, float>}
     */
    public function saleDetail(string $spuId): array
    {
        $out = ['ok' => false, 'error' => null, 'has_sale' => false, 'start' => null, 'end' => null, 'items' => []];
        for ($try = 0; $try < 4; $try++) {
            try {
                $ts = $this->getMillisecond();
                $res = Http::withHeaders([
                    'appKey' => config('services.doba.app_key'), 'signType' => 'rsa2',
                    'timestamp' => $ts, 'sign' => $this->generateSignature($this->getContent($ts)),
                ])->timeout(20)->get($this->baseUrl.'/goods/sale/detail', ['spuId' => $spuId])->json();
            } catch (\Throwable $e) {
                $out['error'] = $e->getMessage();

                return $out;
            }
            $msg = (string) (($res['businessData']['businessMessage'] ?? '').' '.($res['responseMessage'] ?? ''));
            if (stripos($msg, 'rate limit') === false) {
                break;
            }
            sleep(2 + $try * 2);            // Doba throttles: wait and ask again
        }
        $bd = $res['businessData'] ?? [];
        if (($bd['businessStatus'] ?? '') !== '000000') {
            $out['error'] = (string) (($bd['businessMessage'] ?? null) ?: ($res['responseMessage'] ?? 'Doba refused the request'));

            return $out;
        }
        $out['ok'] = true;
        $d = $bd['data'] ?? null;
        if (is_array($d) && ! empty($d['saleDetails'])) {
            $out['has_sale'] = true;
            $out['start'] = (string) ($d['startDate'] ?? '');
            $out['end'] = (string) ($d['endDate'] ?? '');
            foreach ($d['saleDetails'] as $sd) {
                $out['items'][(string) ($sd['itemNo'] ?? '')] = (float) ($sd['salePriceAnticipated'] ?? 0);
            }
        }

        return $out;
    }

    /**
     * Doba "Edit sale Price" (POST /api/goods/sale/update) as a real sale for one SPU.
     * The endpoint takes JSON (form bodies are refused), the dates are PST "yyyy/MM/dd", the period must be
     * 30–180 days and a started sale cannot be changed or closed (first 5 days), so call this only on purpose.
     *
     * @param  array<string, float>  $itemSalePrices  itemNo => salePriceAnticipated (what Doba pays us)
     * @return array{success: bool, message: string}
     */
    public function createSale(string $spuId, array $itemSalePrices, string $startYmd, string $endYmd): array
    {
        $details = [];
        foreach ($itemSalePrices as $itemNo => $price) {
            $details[] = ['itemNo' => (string) $itemNo, 'openSale' => 'true', 'salePriceAnticipated' => number_format((float) $price, 2, '.', '')];
        }
        if ($details === []) {
            return ['success' => false, 'message' => 'No items'];
        }
        try {
            $ts = $this->getMillisecond();
            $res = Http::withHeaders([
                'appKey' => config('services.doba.app_key'), 'signType' => 'rsa2',
                'timestamp' => $ts, 'sign' => $this->generateSignature($this->getContent($ts)),
            ])->timeout(30)->asJson()->post($this->baseUrl.'/goods/sale/update', [
                'spuId' => $spuId, 'saleStartDate' => $startYmd, 'saleEndDate' => $endYmd, 'saleDetails' => $details,
            ])->json();
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
        Log::info('Doba createSale', ['spu' => $spuId, 'start' => $startYmd, 'end' => $endYmd, 'items' => count($details), 'response' => $res]);
        if (($res['responseCode'] ?? '') !== '000000') {
            return ['success' => false, 'message' => (string) ($res['responseMessage'] ?? 'Doba refused the request')];
        }
        $bd = $res['businessData'] ?? [];
        if (($bd['successful'] ?? false) !== true) {
            return ['success' => false, 'message' => (string) ($bd['data'] ?? $bd['businessMessage'] ?? 'Doba refused the sale')];
        }

        return ['success' => true, 'message' => 'Sale created'];
    }

    /**
     * Test different approaches to fix the "Item No cannot be empty" issue
     */
    public function testItemValidation($itemId, $price)
    {
        $results = [];
        
        // Test 1: Standard approach
        $results['standard'] = $this->updateItemPrice($itemId, $price);
        
        // Test 2: Try with additional fields that might be required
        try {
            $timestamp = $this->getMillisecond();
            $content = $this->getContent($timestamp);
            $sign = $this->generateSignature($content);

            $payload = [
                'itemNo' => (string)$itemId,
                'anticipatedIncome' => (float)$price,
                'sku' => (string)$itemId, // Try adding SKU field
                'quantity' => 1 // Try adding quantity
            ];

            $url = $this->baseUrl . "/goods/price/update";
            $headers = [
                'appKey' => config('services.doba.app_key'),
                'signType' => 'rsa2',
                'timestamp' => $timestamp,
                'sign' => $sign,
                'Content-Type' => 'application/json',
            ];

            $response = Http::withHeaders($headers)->post($url, $payload);
            $results['with_additional_fields'] = [
                'status' => $response->status(),
                'response' => $response->json(),
                'payload_used' => $payload
            ];

        } catch (Exception $e) {
            $results['with_additional_fields'] = ['error' => $e->getMessage()];
        }

        // Test 3: Try using different parameter names
        try {
            $timestamp = $this->getMillisecond();
            $content = $this->getContent($timestamp);
            $sign = $this->generateSignature($content);

            $payload = [
                'item_no' => (string)$itemId,
                'anticipated_income' => (float)$price
            ];

            $response = Http::withHeaders([
                'appKey' => config('services.doba.app_key'),
                'signType' => 'rsa2',
                'timestamp' => $timestamp,
                'sign' => $sign,
                'Content-Type' => 'application/json',
            ])->post($this->baseUrl . "/goods/price/update", $payload);

            $results['snake_case_params'] = [
                'status' => $response->status(),
                'response' => $response->json(),
                'payload_used' => $payload
            ];

        } catch (Exception $e) {
            $results['snake_case_params'] = ['error' => $e->getMessage()];
        }

        return $results;
    }

    /**
     * Signed GET to Doba OpenAPI. goods/get/item is not a real path (404).
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function dobaSignedGet(string $path, array $query = []): array
    {
        $timestamp = $this->getMillisecond();
        $content = $this->getContent($timestamp);
        $sign = $this->generateSignature($content);
        $url = str_starts_with($path, 'http') ? $path : ($this->baseUrl.'/'.ltrim($path, '/'));

        $response = Http::withoutVerifying()->withHeaders([
            'appKey' => config('services.doba.app_key'),
            'signType' => 'rsa2',
            'timestamp' => $timestamp,
            'sign' => $sign,
            'Content-Type' => 'application/json',
        ])->get($url, $query);

        $json = $response->json();

        return is_array($json) ? $json : ['errors' => $response->body() ?: 'Empty Doba response'];
    }

    /**
     * Raw signed goods/detail response (read-only), so callers can tell an API error from "no more pages".
     *
     * @param  array<string, mixed>  $extra  e.g. ['spuId' => ..] or ['itemNo' => ..]
     * @return array<string, mixed>
     */
    public function goodsDetailRaw(int $page = 1, int $pageSize = 100, array $extra = []): array
    {
        return $this->dobaSignedGet('/goods/detail', array_merge([
            'pageNumber' => $page,
            'pageSize' => $pageSize,
        ], $extra));
    }

    /**
     * One page from the working catalog endpoint (same as FetchDobaMetrics).
     *
     * @param  array<string, mixed>  $extra
     * @return list<array<string, mixed>>
     */
    private function fetchGoodsDetailPage(int $page, int $pageSize = 100, array $extra = []): array
    {
        $response = $this->dobaSignedGet('/goods/detail', array_merge([
            'pageNumber' => $page,
            'pageSize' => $pageSize,
        ], $extra));

        $rows = $response['businessData']['data']['dsGoodsDetailResultVOS'] ?? null;
        if (! is_array($rows)) {
            if (isset($response['status']) && (int) $response['status'] === 404) {
                return [];
            }

            return [];
        }

        return $rows;
    }

    /**
     * @return array{anticipatedIncome: float, selfPickAnticipatedIncome: float}
     */
    private function extractDobaStockPrices($stock): array
    {
        $stock = is_array($stock) ? $stock : [];
        $delivery = (float) ($stock['anticipatedIncome'] ?? $stock['anticipated_income'] ?? 0);
        $pickup = (float) ($stock['selfPickAnticipatedIncome']
            ?? $stock['self_pick_anticipated_income']
            ?? $stock['selfPickIncome']
            ?? 0);

        return [
            'anticipatedIncome' => $delivery > 0 ? $delivery : 0.0,
            'selfPickAnticipatedIncome' => $pickup > 0 ? $pickup : 0.0,
        ];
    }

    /**
     * Match Delivery / Pick Up prices from a goods/detail page.
     *
     * @param  list<array<string, mixed>>  $products
     * @param  array<string, true>  $wantItem
     * @param  array<string, true>  $wantSku
     * @param  array<string, array{anticipatedIncome: float, selfPickAnticipatedIncome: float}>  $found
     */
    private function collectLivePricesFromGoodsDetailPage(array $products, array $wantItem, array $wantSku, array &$found): void
    {
        foreach ($products as $product) {
            if (! is_array($product)) {
                continue;
            }
            foreach (($product['skus'] ?? []) as $skuRow) {
                if (! is_array($skuRow)) {
                    continue;
                }
                $skuCode = strtoupper(trim((string) ($skuRow['skuCode'] ?? $skuRow['sku'] ?? '')));
                foreach (($skuRow['stocks'] ?? []) as $stock) {
                    if (! is_array($stock)) {
                        continue;
                    }
                    $itemNo = strtoupper(trim((string) ($stock['itemNo'] ?? $stock['item_no'] ?? '')));
                    $hit = ($itemNo !== '' && isset($wantItem[$itemNo]))
                        || ($skuCode !== '' && isset($wantSku[$skuCode]));
                    if (! $hit) {
                        continue;
                    }
                    $prices = $this->extractDobaStockPrices($stock);
                    if ($prices['anticipatedIncome'] <= 0 && $prices['selfPickAnticipatedIncome'] <= 0) {
                        continue;
                    }
                    if ($itemNo !== '') {
                        $found[$itemNo] = $prices;
                    }
                    if ($skuCode !== '') {
                        $found[$skuCode] = $prices;
                    }
                }
            }
        }
    }

    /**
     * Live Delivery / Pick Up from goods/detail. Scans the catalog once for every lookup.
     *
     * @param  list<array{itemNo?:string,sku?:string,goodsId?:string}>  $lookups
     * @return array<string, array{anticipatedIncome: float, selfPickAnticipatedIncome: float}>
     */
    public function pullLivePricesFromGoodsDetail(array $lookups): array
    {
        $wantItem = [];
        $wantSku = [];
        $filterQueries = [];
        foreach ($lookups as $lookup) {
            if (! is_array($lookup)) {
                continue;
            }
            $itemNo = strtoupper(trim((string) ($lookup['itemNo'] ?? '')));
            $sku = strtoupper(trim((string) ($lookup['sku'] ?? '')));
            $goodsId = trim((string) ($lookup['goodsId'] ?? ''));
            if ($itemNo !== '') {
                $wantItem[$itemNo] = true;
                $filterQueries[] = ['itemNo' => $lookup['itemNo'] ?? $itemNo];
            }
            if ($sku !== '') {
                $wantSku[$sku] = true;
                $filterQueries[] = ['skuCode' => $lookup['sku'] ?? $sku];
            }
            if ($goodsId !== '') {
                $filterQueries[] = ['goodsId' => $goodsId];
            }
        }
        if ($wantItem === [] && $wantSku === []) {
            return [];
        }

        $found = [];
        $resolved = function () use ($lookups, &$found) {
            $n = 0;
            foreach ($lookups as $lookup) {
                if (! is_array($lookup)) {
                    continue;
                }
                $item = strtoupper(trim((string) ($lookup['itemNo'] ?? '')));
                $skuKey = strtoupper(trim((string) ($lookup['sku'] ?? '')));
                if (($item !== '' && isset($found[$item])) || ($skuKey !== '' && isset($found[$skuKey]))) {
                    $n++;
                }
            }

            return $n;
        };
        $need = count($lookups);
        foreach (array_slice($filterQueries, 0, 6) as $extra) {
            $rows = $this->fetchGoodsDetailPage(1, 50, $extra);
            if ($rows === []) {
                continue;
            }
            $this->collectLivePricesFromGoodsDetailPage($rows, $wantItem, $wantSku, $found);
            if ($resolved() >= $need) {
                return $found;
            }
        }

        for ($page = 1; $page <= 30; $page++) {
            $rows = $this->fetchGoodsDetailPage($page, 100);
            if ($rows === []) {
                break;
            }
            $this->collectLivePricesFromGoodsDetailPage($rows, $wantItem, $wantSku, $found);
            if ($resolved() >= $need) {
                break;
            }
            if (count($rows) < 100) {
                break;
            }
            usleep(120000);
        }

        return $found;
    }

    /**
     * Get product detail from Doba by item_id (goods/detail — goods/get/item is 404).
     */
    public function getItemDetail($itemId)
    {
        try {
            $itemId = trim((string) $itemId);
            if ($itemId === '') {
                return ['errors' => 'itemNo is required'];
            }
            $map = $this->pullLivePricesFromGoodsDetail([['itemNo' => $itemId]]);
            $key = strtoupper($itemId);
            if (! isset($map[$key])) {
                return ['errors' => 'Live Doba item not found'];
            }

            return $map[$key];
        } catch (Exception $e) {
            return [
                'errors' => 'API Error: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Live listing Delivery / Pick Up prices from goods/detail.
     *
     * @return array{anticipatedIncome: float, selfPickAnticipatedIncome: float}|array{errors: string}
     */
    public function pullLiveItemPrices(string $itemId, ?string $sku = null, ?string $goodsId = null): array
    {
        $map = $this->pullLivePricesFromGoodsDetail([[
            'itemNo' => $itemId,
            'sku' => $sku,
            'goodsId' => $goodsId,
        ]]);
        $itemKey = strtoupper(trim($itemId));
        $skuKey = strtoupper(trim((string) $sku));
        $found = $map[$itemKey] ?? $map[$skuKey] ?? null;
        if (! is_array($found) || (($found['anticipatedIncome'] ?? 0) <= 0 && ($found['selfPickAnticipatedIncome'] ?? 0) <= 0)) {
            return ['errors' => 'Live Doba price not returned'];
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array{anticipatedIncome: float, selfPickAnticipatedIncome: float}  $found
     */
    private function collectDobaLivePrices($node, array &$found): void
    {
        if (! is_array($node)) {
            return;
        }
        if (isset($node['anticipatedIncome']) && is_numeric($node['anticipatedIncome'])) {
            $n = (float) $node['anticipatedIncome'];
            if ($n > 0) {
                $found['anticipatedIncome'] = $n;
            }
        }
        if (isset($node['selfPickAnticipatedIncome']) && is_numeric($node['selfPickAnticipatedIncome'])) {
            $n = (float) $node['selfPickAnticipatedIncome'];
            if ($n > 0) {
                $found['selfPickAnticipatedIncome'] = $n;
            }
        }
        foreach ($node as $child) {
            if (is_array($child)) {
                $this->collectDobaLivePrices($child, $found);
            }
        }
    }

    private function getMillisecond()
    {
        list($s1, $s2) = explode(' ', microtime());
        return intval((float)sprintf('%.0f', (floatval($s1) + floatval($s2)) * 1000));
    }

    private function generateSignature($content)
    {
        $privateKeyContent = trim(config('services.doba.private_key'));
        $privateKeyFormatted = "-----BEGIN RSA PRIVATE KEY-----\n" .
            wordwrap($privateKeyContent, 64, "\n", true) .
            "\n-----END RSA PRIVATE KEY-----";

        $privateKey = openssl_pkey_get_private($privateKeyFormatted);
        if (!$privateKey) throw new Exception("Invalid private key.");

        $success = openssl_sign($content, $signature, $privateKey, 'sha256');
        openssl_free_key($privateKey);

        if (!$success) throw new Exception("Failed to generate signature");

        return base64_encode($signature);
    }

    private function getContent($timestamp)
    {
        $appKey = config('services.doba.app_key');
        return "appKey={$appKey}&signType=rsa2&timestamp={$timestamp}";
    }

    /**
     * Advanced debugging for Doba API - captures raw request/response
     */
    public function advancedDebugRequest($itemId, $price)
    {
        try {
            $timestamp = $this->getMillisecond();
            $content = $this->getContent($timestamp);
            $sign = $this->generateSignature($content);

            $payload = [
                'itemNo' => (string)$itemId,
                'anticipatedIncome' => (float)$price
            ];

            $url = $this->baseUrl . "/goods/price/update";
            $headers = [
                'appKey' => config('services.doba.app_key'),
                'signType' => 'rsa2',
                'timestamp' => $timestamp,
                'sign' => $sign,
                'Content-Type' => 'application/json',
            ];

            Log::info('=== ADVANCED DOBA DEBUG START ===');
            Log::info('Request URL', ['url' => $url]);
            Log::info('Request Headers', ['headers' => $headers]);
            Log::info('Request Payload', ['payload' => $payload]);
            Log::info('JSON Payload', ['json' => json_encode($payload)]);
            Log::info('Signature Content', ['content' => $content]);
            Log::info('Environment Check', [
                'app_key' => config('services.doba.app_key'),
                'private_key_length' => strlen(config('services.doba.private_key')),
                'base_url' => $this->baseUrl
            ]);

            // Try multiple HTTP methods to see if any work
            $results = [];

            // Method 1: Standard POST with JSON
            $response1 = Http::withHeaders($headers)->post($url, $payload);
            $results['standard_post'] = [
                'status' => $response1->status(),
                'response' => $response1->json(),
                'raw_body' => $response1->body()
            ];

            // Method 2: POST with explicit JSON content type
            $response2 = Http::withHeaders($headers)->withBody(json_encode($payload), 'application/json')->post($url);
            $results['explicit_json'] = [
                'status' => $response2->status(),
                'response' => $response2->json(),
                'raw_body' => $response2->body()
            ];

            // Method 3: Try form data instead of JSON
            $formHeaders = $headers;
            $formHeaders['Content-Type'] = 'application/x-www-form-urlencoded';
            $response3 = Http::withHeaders($formHeaders)->asForm()->post($url, $payload);
            $results['form_data'] = [
                'status' => $response3->status(),
                'response' => $response3->json(),
                'raw_body' => $response3->body()
            ];

            // Method 4: Try with query parameters instead of body
            $queryUrl = $url . '?' . http_build_query($payload);
            $response4 = Http::withHeaders($headers)->post($queryUrl);
            $results['query_params'] = [
                'status' => $response4->status(),
                'response' => $response4->json(),
                'raw_body' => $response4->body(),
                'url_used' => $queryUrl
            ];

            Log::info('=== ADVANCED DOBA DEBUG END ===');
            Log::info('All method results', ['results' => $results]);

            return [
                'item_id' => $itemId,
                'price' => $price,
                'timestamp' => $timestamp,
                'signature_content' => $content,
                'signature' => $sign,
                'test_methods' => $results,
                'environment' => [
                    'app_key' => config('services.doba.app_key'),
                    'private_key_length' => strlen(config('services.doba.private_key')),
                    'base_url' => $this->baseUrl
                ]
            ];

        } catch (Exception $e) {
            Log::error('Advanced debug failed', ['error' => $e->getMessage()]);
            return [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ];
        }
    }

    /**
     * Test connection to Doba API
     */
    public function testConnection($itemId = null)
    {
        try {
            $timestamp = $this->getMillisecond();
            $content = $this->getContent($timestamp);
            $sign = $this->generateSignature($content);

            if ($itemId) {
                // Test with item detail endpoint
                $url = $this->baseUrl . "/goods/get/item";
                $payload = ['itemNo' => $itemId];
                $response = Http::withHeaders([
                    'appKey' => config('services.doba.app_key'),
                    'signType' => 'rsa2',
                    'timestamp' => $timestamp,
                    'sign' => $sign,
                    'Content-Type' => 'application/json',
                ])->get($url, $payload);
            } else {
                // Test with price update endpoint (won't actually update)
                $url = $this->baseUrl . "/goods/price/update";
                $payload = ['itemNo' => 'test', 'anticipatedIncome' => 1.00];
                $response = Http::withHeaders([
                    'appKey' => config('services.doba.app_key'),
                    'signType' => 'rsa2',
                    'timestamp' => $timestamp,
                    'sign' => $sign,
                    'Content-Type' => 'application/json',
                ])->post($url, $payload);
            }

            return [
                'status' => $response->status(),
                'response' => $response->json(),
                'url' => $url,
                'payload' => $payload,
                'headers' => $response->headers()
            ];

        } catch (Exception $e) {
            return [
                'error' => 'Connection test failed: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Debug signature generation
     */
    public function debugSignature($timestamp = null)
    {
        $timestamp = $timestamp ?: $this->getMillisecond();
        $content = $this->getContent($timestamp);
        
        try {
            $signature = $this->generateSignature($content);
            
            return [
                'timestamp' => $timestamp,
                'content_to_sign' => $content,
                'content_breakdown' => [
                    'appKey' => config('services.doba.app_key'),
                    'signType' => 'rsa2',
                    'timestamp' => $timestamp,
                    'formatted' => "appKey=" . config('services.doba.app_key') . "&signType=rsa2&timestamp=" . $timestamp
                ],
                'signature' => $signature,
                'app_key' => config('services.doba.app_key'),
                'private_key_length' => strlen(config('services.doba.private_key')),
                'private_key_start' => substr(config('services.doba.private_key'), 0, 50) . '...',
            ];
        } catch (Exception $e) {
            return [
                'error' => $e->getMessage(),
                'timestamp' => $timestamp,
                'content_to_sign' => $content,
            ];
        }
    }

    public function getinventoryData(){
        Log::info("Fetching Doba Metrics...");
        $page = 1;
         do {
            $timestamp = $this->getMillisecond();
            $getContent = $this->getContent($timestamp);
            $sign = $this->generateSignature($getContent);
            
            $response = Http::withoutVerifying()->withHeaders([
                'appKey' => config('services.doba.app_key'),
                'signType' => 'rsa2',
                'timestamp' => $timestamp,
                'sign' => $sign,
                'Content-Type' => 'application/json',
            ])->get('https://openapi.doba.com/api/goods/detail', [
                'pageNumber' => $page,
                'pageSize' => 100
            ]);
        
            if (!$response->ok()) {
                Log::error("API Failed: " . $response->body());
                return;
            }

            $data = $response['businessData']['data']['dsGoodsDetailResultVOS'];
            if (empty($data)) break;
            foreach ($data as $product) {
                $goodsId = $product['goodsId'] ?? $product['goods_id'] ?? $product['spuId'] ?? null;
                $catId = self::categoryFromProduct($product)['id'];
                $goodsId = is_scalar($goodsId) ? trim((string) $goodsId) : '';
                $catId = is_scalar($catId) ? trim((string) $catId) : '';

                foreach ($product['skus'] as $sku) {
                    $item = $sku['stocks'][0] ?? null;

                    if (!$item) continue;

                    // Doba API returns inventory (availableInventory) in the same stocks object — store it on doba_metrics.
                    // SKU normalized at write time (strtoupper+trim) to match every reader.
                    $normalizedSku = strtoupper(trim((string) ($sku['skuCode'] ?? '')));
                    if ($normalizedSku === '') continue;
                    $payload = [
                        'item_id' => $item['itemNo'],
                        'anticipated_income' => $item['anticipatedIncome'],
                        'inventory' => (int) ($item['availableInventory'] ?? 0),
                    ];
                    if ($goodsId !== '') {
                        $payload['goods_id'] = $goodsId;
                    }
                    if ($catId !== '') {
                        $payload['cat_id'] = $catId;
                    }
                    DobaMetric::updateOrCreate(
                        ['sku' => $normalizedSku],
                        $payload
                    );
                }
            }
            $page++;
        } while (count($data) === 100);
    }


   
    public function getinventory(){
        $allStock=[];
        Log::info("Fetching Doba Metrics...");
        $page = 1;
         do {
            $timestamp = $this->getMillisecond();
            $getContent = $this->getContent($timestamp);
            $sign = $this->generateSignature($getContent);
            
            $response = Http::withoutVerifying()->withHeaders([
                'appKey' => config('services.doba.app_key'),
                'signType' => 'rsa2',
                'timestamp' => $timestamp,
                'sign' => $sign,
                'Content-Type' => 'application/json',
            ])->get('https://openapi.doba.com/api/goods/detail', [
                'pageNumber' => $page,
                'pageSize' => 100
            ]);
        
            if (!$response->ok()) {
                 Log::error("API Failed: " . $response->body());
                return;
            }

            $data = $response['businessData']['data']['dsGoodsDetailResultVOS'];
            if (empty($data)) break;
            foreach ($data as $product) {
                $goodsId = $product['goodsId'] ?? $product['goods_id'] ?? $product['spuId'] ?? null;
                $catId = self::categoryFromProduct($product)['id'];
                $goodsId = is_scalar($goodsId) ? trim((string) $goodsId) : '';
                $catId = is_scalar($catId) ? trim((string) $catId) : '';

                foreach ($product['skus'] as $sku) {
                    $item = $sku['stocks'][0] ?? null;
                    if (!$item) continue;

                    $quantity = (int) ($item['availableInventory'] ?? 0);
                    // Normalize SKU at write time — see comment in FetchDobaMetrics for the
                    // full rationale. Same normalization (strtoupper + trim) the DobaController
                    // reader uses on every keyBy() so writes and reads always meet on the same key.
                    $itemsku  = strtoupper(trim((string) ($sku['skuCode'] ?? '')));
                    if ($itemsku === '') continue;

                    $allStock[] = [
                        'sku'      => $itemsku,
                        'quantity' => $quantity,
                    ];

                    // Keep doba_metrics in sync with the same fields FetchDobaMetrics writes,
                    // so /doba-tabulator's INV column (which reads doba_metrics.inventory) and
                    // every other consumer of doba_metrics sees fresh data even when this fetch
                    // is triggered from a controller / missing-listing job rather than the cron.
                    $payload = [
                        'item_id'            => $item['itemNo'] ?? null,
                        'anticipated_income' => $item['anticipatedIncome'] ?? null,
                        'inventory'          => $quantity,
                    ];
                    if ($goodsId !== '') {
                        $payload['goods_id'] = $goodsId;
                    }
                    if ($catId !== '') {
                        $payload['cat_id'] = $catId;
                    }
                    \App\Models\DobaMetric::updateOrCreate(
                        ['sku' => $itemsku],
                        $payload
                    );
                }
            }
            $page++;
        } while (count($data) === 100);
        foreach ($allStock as $sku => $data) {
            $sku = $data['sku'] ?? null;
            $quantity = $data['quantity'];

            // product_stock_mappings.sku is also normalized elsewhere; case-insensitive
            // MySQL collation handles the match either way.
            ProductStockMapping::where('sku', $sku)->update(['inventory_doba' => (int) $quantity]);
        }
        return $allStock;
    }

    /**
     * Bullets are Doba's "Highlights" (sellPoint list), separate from the long description.
     *
     * @return array{success: bool, message: string}
     */
    public function updateBulletPoints(string $identifier, string $bulletPoints): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', trim($bulletPoints)) ?: []), fn ($s) => $s !== ''));
        if (trim($identifier) === '' || $lines === []) {
            return ['success' => false, 'message' => 'SKU (or item_id) and bullet points are required.'];
        }

        return $this->dobaContentUpdate($identifier, 'bullets', function (array $product) use ($lines) {
            $product['sellingPoints'] = array_slice($lines, 0, 5);

            return $product;
        }, 'Doba highlights (bullet points) updated.');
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

        return $this->dobaContentUpdate($identifier, 'description', function (array $product) use ($description) {
            $product['productDetails'] = $description;

            return $product;
        }, 'Doba product description updated.');
    }

    /**
     * Push product video URL to Doba OpenAPI (goods/info/update).
     * Doba accepts one custom video link per listing (videoSource=2).
     *
     * @param  list<string>  $videos
     * @return array{success: bool, message: string, normalized_urls?: list<string>}
     */
    public function updateVideos(string $identifier, array $videos, string $mode = 'replace'): array
    {
        Log::info('Doba updateVideos', ['identifier' => $identifier, 'mode' => $mode]);

        try {
            $videos = array_slice(
                array_values(array_unique(array_filter(array_map('trim', $videos), fn ($v) => $v !== ''))),
                0,
                1
            );
            if (trim($identifier) === '' || $videos === []) {
                return ['success' => false, 'message' => 'SKU (or item_id) and at least one video URL are required.'];
            }

            foreach ($videos as $url) {
                if (! preg_match('#^https?://#i', $url)) {
                    return ['success' => false, 'message' => 'Invalid video URL (must be http/https).'];
                }
            }

            $primaryUrl = $videos[0];
            // goods/info/update and the form-encoded calls answered "Unsupported Content-Type": Doba edits a product
            // through goods/update with a JSON body, the same call the title/description/bullet pushes use.
            $res = $this->dobaContentUpdate($identifier, 'video', function (array $product) use ($primaryUrl) {
                $product['video'] = $primaryUrl;
                $product['videoSource'] = 2;

                return $product;
            }, 'Doba product video updated.');
            if ($res['success'] ?? false) {
                $res['normalized_urls'] = $videos;
            }

            return $res;
        } catch (\Throwable $e) {
            Log::error('Doba updateVideos failed', ['identifier' => $identifier, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @param  list<string>  $images
     * @return array{success: bool, message: string, normalized_urls?: list<string>}
     */
    public function updateImages(string $identifier, array $images, string $mode = 'replace'): array
    {
        Log::info('Doba updateImages', ['identifier' => $identifier, 'mode' => $mode, 'count' => count($images)]);

        try {
            $images = array_slice(
                array_values(array_unique(array_filter(array_map('trim', $images), fn ($v) => $v !== ''))),
                0,
                20 // Doba API docs: a SKU takes no more than 20 images
            );
            if (trim($identifier) === '' || $images === []) {
                return ['success' => false, 'message' => 'SKU (or item_id) and at least one image URL are required.'];
            }

            foreach ($images as $url) {
                if (! preg_match('#^https?://#i', $url)) {
                    return ['success' => false, 'message' => 'Invalid image URL (must be http/https).'];
                }
            }

            // Doba only keeps images hosted on its own platform (image.doba.com): anything else sent through
            // goods/update is silently dropped. So upload every image to Doba first and use the links it returns.
            $uploaded = [];
            $imageIds = [];
            $uploadErrors = [];
            foreach ($images as $i => $src) {
                $up = $this->uploadImageToDoba($src);
                if ($up['success'] && ($up['id'] ?? '') !== '') {
                    $uploaded[] = $up['url'];
                    $imageIds[] = $up['id'];
                } else {
                    $uploadErrors[] = 'Image '.($i + 1).': '.$up['message'];
                }
                usleep(250000);
            }
            if ($uploaded === []) {
                return ['success' => false, 'message' => 'Doba image upload failed for all '.count($images).' image(s). '.implode(' | ', array_slice($uploadErrors, 0, 3))];
            }
            $uploadNote = $uploadErrors === [] ? '' : ' '.count($uploadErrors).' of '.count($images).' image(s) could not be uploaded to Doba and were skipped ('.implode(' | ', array_slice($uploadErrors, 0, 2)).').';
            $imageIds = array_values(array_unique($imageIds));
            $images = array_values(array_unique($uploaded));

            $urlOf = static fn ($img): string => trim((string) (is_array($img) ? ($img['url'] ?? $img['imageUrl'] ?? $img['src'] ?? '') : $img));
            $before = [];
            $spuSeen = '';
            $itemSeen = (string) ($this->resolveSkuToItemNo($identifier) ?? '');
            $res = $this->dobaContentUpdate($identifier, 'images', function (array $product, int $skuIndex) use ($imageIds, $urlOf, &$before, &$spuSeen) {
                $existing = $product['skus'][$skuIndex]['images'] ?? [];
                $existing = is_array($existing) ? array_values($existing) : [];
                $before = array_values(array_filter(array_map($urlOf, $existing), fn ($u) => $u !== ''));
                $spuSeen = trim((string) ($product['spuId'] ?? ''));

                // goods/update takes image IDS here (from "Upload Product Image"), not links; links are ignored.
                $product['skus'][$skuIndex]['images'] = $imageIds;

                return $product;
            }, 'Doba product images updated.', true);
            if (empty($res['success'])) {
                return $res;
            }

            // Read the live product back (not the cached copy): Doba answering OK does not prove the images changed.
            $liveUrls = null;
            for ($attempt = 0; $attempt < 3 && $itemSeen !== ''; $attempt++) {
                if ($attempt > 0) {
                    sleep(3);
                }
                if ($spuSeen !== '') {
                    Cache::forget($this->dobaProductCacheKey($spuSeen));
                }
                $live = $this->dobaLiveProduct($spuSeen, $itemSeen);
                if (is_array($live)) {
                    $idx = $this->dobaSkuIndex($live, $itemSeen, trim($identifier));
                    if ($idx !== null) {
                        $liveImgs = $live['skus'][$idx]['images'] ?? [];
                        $liveUrls = array_values(array_filter(array_map($urlOf, is_array($liveImgs) ? array_values($liveImgs) : []), fn ($u) => $u !== ''));
                        if ($liveUrls !== $before || $before === $images) {
                            break;
                        }
                    }
                }
            }
            if ($spuSeen !== '') {
                Cache::forget($this->dobaProductCacheKey($spuSeen));
            }

            if ($liveUrls !== null && $liveUrls === $before && $before !== $images) {
                Log::warning('Doba images unchanged after update', ['identifier' => $identifier, 'item_no' => $itemSeen, 'before' => $before, 'sent' => $images]);

                return [
                    'success' => false,
                    'message' => 'Doba accepted the update but the live listing still shows the same '.count($before).' image(s), so nothing changed. Doba may be holding the change for review, or it does not apply images sent this way for this product.',
                ];
            }

            $this->saveImageUrlsToMetricsRow('doba_metrics', trim($identifier), $images);
            $note = $liveUrls === null
                ? ' (could not read the live listing back to confirm)'
                : ' (confirmed live: now '.count($liveUrls).' image(s))';

            return ['success' => true, 'message' => $res['message'].$note.$uploadNote, 'normalized_urls' => $images];
        } catch (\Throwable $e) {
            Log::error('Doba updateImages failed', ['identifier' => $identifier, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Re-send the product unchanged so dobaUpdatePayload re-derives every SKU's variation value (color etc.).
     * Repairs values that an earlier push assigned wrongly.
     */
    public function repairVariations(string $identifier): array
    {
        return $this->dobaContentUpdate($identifier, 'variations', fn (array $product, int $skuIndex) => $product, 'Doba variation values re-synced.', true);
    }

    /** "https://image.doba.com/dg-AbC123/name.jpg" => "AbC123" (goods/update takes image ids, not links). */
    private function dobaImageIdFromUrl(string $url): string
    {
        return preg_match('#image\.doba\.com/(?:dg|dgd)-([A-Za-z0-9]+)/#', $url, $m) ? $m[1] : '';
    }

    /**
     * POST /goods/image/upload (type "dg" = SKU main picture). Doba downloads imageUrl itself; imageData (base64) is
     * the fallback when it cannot reach the URL. Returns the image.doba.com link to use in goods/update.
     *
     * @return array{success: bool, url: string, message: string}
     */
    public function uploadImageToDoba(string $sourceUrl): array
    {
        $sourceUrl = trim($sourceUrl);
        $host = strtolower((string) (parse_url($sourceUrl, PHP_URL_HOST) ?? ''));
        if ($host === 'image.doba.com') {
            return ['success' => true, 'url' => $sourceUrl, 'id' => $this->dobaImageIdFromUrl($sourceUrl), 'message' => 'Already hosted on Doba.'];
        }

        $headers = function (): array {
            $timestamp = $this->getMillisecond();

            return [
                'appKey' => config('services.doba.app_key'),
                'signType' => 'rsa2',
                'timestamp' => (string) $timestamp,
                'sign' => $this->generateSignature($this->getContent($timestamp)),
            ];
        };
        $parse = function ($res): array {
            $data = $res->json();
            $data = is_array($data) ? $data : [];
            $biz = is_array($data['businessData'] ?? null) ? $data['businessData'] : [];
            $url = trim((string) (($biz['data']['imageUrl'] ?? '')));
            $id = trim((string) (($biz['data']['imageId'] ?? ''))) ?: $this->dobaImageIdFromUrl($url);
            if (($biz['successful'] ?? null) === true || ($url !== '' && (string) ($biz['businessStatus'] ?? '') === '000000')) {
                return ['success' => $id !== '', 'url' => $url, 'id' => $id, 'message' => $id !== '' ? 'OK' : 'Doba returned no image id.'];
            }
            $msg = trim((string) ($biz['businessMessage'] ?? $data['responseMessage'] ?? ''));

            return ['success' => false, 'url' => '', 'id' => '', 'message' => $msg !== '' ? $msg : 'HTTP '.$res->status().' '.mb_substr((string) $res->body(), 0, 150)];
        };

        try {
            // 1) let Doba fetch the image from the URL (the documented parameters are query parameters)
            $res = Http::withoutVerifying()->timeout(60)->withHeaders($headers())
                ->post($this->baseUrl.'/goods/image/upload?'.http_build_query(['imageUrl' => $sourceUrl, 'type' => 'dg']));
            $out = $parse($res);
            if ($out['success']) {
                return $out;
            }
            $firstError = $out['message'];

            // 2) send the image itself (base64) when Doba could not download it
            $img = Http::withoutVerifying()->timeout(60)->get($sourceUrl);
            if (! $img->successful()) {
                return ['success' => false, 'url' => '', 'message' => 'Doba could not fetch the image ('.$firstError.') and our server could not read it either (HTTP '.$img->status().').'];
            }
            usleep(300000);
            $res = Http::withoutVerifying()->timeout(90)->withHeaders($headers())->asForm()
                ->post($this->baseUrl.'/goods/image/upload', ['imageData' => base64_encode($img->body()), 'type' => 'dg']);
            $out = $parse($res);
            if (! $out['success']) {
                $out['message'] = $firstError.' / '.$out['message'];
            }

            return $out;
        } catch (\Throwable $e) {
            Log::warning('Doba image upload failed', ['source' => $sourceUrl, 'error' => $e->getMessage()]);

            return ['success' => false, 'url' => '', 'message' => $e->getMessage()];
        }
    }

    /**
     * Diagnostic (php artisan doba:image-probe): which image fields Doba's goods/detail returns for a SKU.
     *
     * @return array<string, mixed>
     */
    public function imageProbe(string $identifier): array
    {
        $itemNo = (string) ($this->resolveSkuToItemNo($identifier) ?? '');
        if ($itemNo === '') {
            return ['error' => 'SKU not found in doba_metrics / doba data view.'];
        }
        $spuId = '';
        try {
            $spuId = trim((string) (DobaMetric::query()->where('item_id', $itemNo)->value('goods_id') ?? ''));
        } catch (\Throwable) {
        }
        if ($spuId !== '') {
            Cache::forget($this->dobaProductCacheKey($spuId));
        }
        $product = $this->dobaLiveProduct($spuId, $itemNo);
        if ($product === null) {
            return ['item_no' => $itemNo, 'spu_id' => $spuId, 'error' => 'goods/detail returned no product.'];
        }
        $imageish = static function (array $arr): array {
            $o = [];
            foreach ($arr as $k => $v) {
                if (preg_match('/img|image|pic|photo|gallery/i', (string) $k)) {
                    $o[$k] = mb_substr(json_encode($v, JSON_UNESCAPED_SLASHES) ?: '', 0, 700);
                }
            }

            return $o;
        };
        $idx = $this->dobaSkuIndex($product, $itemNo, trim($identifier));
        $sku = $idx !== null ? (array) ($product['skus'][$idx] ?? []) : [];

        return [
            'item_no' => $itemNo,
            'spu_id' => (string) ($product['spuId'] ?? $spuId),
            'product_keys' => array_keys($product),
            'product_image_fields' => $imageish($product),
            'sku_index' => $idx,
            'sku_keys' => array_keys($sku),
            'sku_image_fields' => $imageish($sku),
        ];
    }

    /**
     * Diagnostic: try the likely Doba "Upload Product Image" endpoints with one image and report each answer.
     * Doba only accepts images hosted on its own platform, so external URLs sent through goods/update are ignored.
     *
     * @return list<array<string, mixed>>
     */
    public function probeImageUpload(string $imageUrl): array
    {
        $bytes = Http::withoutVerifying()->timeout(40)->get($imageUrl);
        if (! $bytes->successful()) {
            return [['error' => 'Could not download the image: HTTP '.$bytes->status()]];
        }
        $name = basename((string) parse_url($imageUrl, PHP_URL_PATH)) ?: 'image.jpg';
        $out = [];
        // /goods/image/upload exists and wants "imageData or imageUrl"; try the likely shapes until one succeeds.
        // The first round showed the endpoint also requires a "type" field (main / description pictures).
        // Second round: only the FORM-encoded call got past validation (JSON bodies are not read), and answered
        // "Upload failed" for a Doba-hosted URL. So send form fields, with the image as a URL or as base64 data.
        $b64 = base64_encode($bytes->body());
        // Third round: every variant so far ended in a generic "Upload failed". Vary the type value and the way
        // the image travels (form URL, form base64, multipart file part named imageData) to see which one changes.
        $variants = [];
        foreach (['3', '4', '0', 'MAIN_IMAGE', 'DESC_IMAGE', 'mainImage', 'descImage', 'SKU', 'SPU', 'image', 'picture'] as $type) {
            $variants['form imageUrl + type='.$type] = ['form', ['imageUrl' => $imageUrl, 'type' => $type]];
        }
        foreach (['1', '2', '0', 'MAIN_IMAGE'] as $type) {
            $variants['form imageData(base64) + type='.$type] = ['form', ['imageData' => $b64, 'type' => $type]];
        }
        foreach (['main', '1', '2'] as $type) {
            $variants['multipart imageData(file) + type='.$type] = ['multipart', ['type' => $type]];
        }
        foreach ($variants as $label => [$mode, $payload]) {
            $timestamp = $this->getMillisecond();
            $sign = $this->generateSignature($this->getContent($timestamp));
            try {
                $pending = Http::withoutVerifying()->timeout(60)->withHeaders([
                    'appKey' => config('services.doba.app_key'),
                    'signType' => 'rsa2',
                    'timestamp' => (string) $timestamp,
                    'sign' => $sign,
                ]);
                if ($mode === 'multipart') {
                    $res = $pending->attach('imageData', $bytes->body(), $name)->post($this->baseUrl.'/goods/image/upload', $payload);
                } else {
                    $res = $mode === 'json'
                        ? $pending->asJson()->post($this->baseUrl.'/goods/image/upload', $payload)
                        : $pending->asForm()->post($this->baseUrl.'/goods/image/upload', $payload);
                }
                $body = (string) $res->body();
                $out[] = ['variant' => $label, 'status' => $res->status(), 'body' => mb_substr($body, 0, 500)];
                $data = $res->json();
                if (is_array($data) && ($data['businessData']['successful'] ?? false) === true) {
                    break;
                }
            } catch (\Throwable $e) {
                $out[] = ['variant' => $label, 'error' => $e->getMessage()];
            }
            usleep(600000);
        }

        return $out;
    }

    // ---------------------------------------------------------------- Create a new Doba product (POST /goods/add)

    /**
     * Doba category id for a SKU: DOBA_DEFAULT_CATEGORY_ID, else the one most used by the SKUs of the same Product Master
     * category that are already on Doba (doba_metrics.cat_id).
     */
    public function resolveCategoryIdForSku(string $sku): string
    {
        $sku = trim($sku);
        $mapped = $this->mappedCategoryId($sku);
        if ($mapped !== '') {
            return $mapped;
        }
        try {
            if (Schema::hasTable('product_master') && Schema::hasColumn('product_master', 'category') && Schema::hasColumn('doba_metrics', 'cat_id')) {
                $category = trim((string) DB::table('product_master')->where('sku', $sku)->value('category'));
                if ($category !== '') {
                    $siblings = DB::table('product_master')->where('category', $category)->where('sku', '!=', $sku)->limit(2000)->pluck('sku')->all();
                    if ($siblings !== []) {
                        $best = DB::table('doba_metrics')->whereIn('sku', $siblings)->whereNotNull('cat_id')->where('cat_id', '!=', '')
                            ->select('cat_id', DB::raw('COUNT(*) as n'))->groupBy('cat_id')->orderByDesc('n')->first();
                        if ($best && trim((string) $best->cat_id) !== '') {
                            return trim((string) $best->cat_id);
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Doba category lookup failed', ['sku' => $sku, 'error' => $e->getMessage()]);
        }

        return trim((string) config('services.doba.default_category_id', ''));
    }

    private function categoryTreePath(): string
    {
        return storage_path('app/doba_categories.json');
    }

    private function categoryMapPath(): string
    {
        return storage_path('app/doba_category_map.json');
    }

    /** The category list saved by `php artisan doba:categories` (id => name / leaf), [] until it has been downloaded. */
    public function savedCategoryTree(): array
    {
        // plus the names Doba itself printed on the products (doba:item-categories), for ids the full list lacks
        return $this->readCategoryTree() + $this->readProductCategoryNames();
    }

    /**
     * Reads every product from goods/detail and stores its category: doba_metrics.cat_id and, when Doba prints the
     * category name on the product, the id => name list used by the Doba Item Data page.
     *
     * @return array{products: int, with_category: int, categories: int, sample_keys: list<string>, sample_category: array<string, mixed>, error: string}
     */
    public function syncProductCategories(?callable $progress = null): array
    {
        $out = ['products' => 0, 'with_category' => 0, 'categories' => 0, 'sample_keys' => [], 'sample_category' => [], 'error' => ''];
        $names = $this->readProductCategoryNames();
        $found = [];
        $page = 1;
        do {
            $res = $this->goodsDetailRaw($page, 100);
            $rows = $res['businessData']['data']['dsGoodsDetailResultVOS'] ?? null;
            if (! is_array($rows)) {
                if ($page === 1) {
                    $out['error'] = 'Doba goods/detail failed: '.mb_substr(json_encode($res), 0, 300);
                }
                break;
            }
            foreach ($rows as $product) {
                if (! is_array($product)) {
                    continue;
                }
                $out['products']++;
                if ($out['sample_keys'] === []) {
                    $out['sample_keys'] = array_map('strval', array_keys($product));
                    foreach ($product as $k => $v) {
                        if (preg_match('/cat/i', (string) $k)) {
                            $out['sample_category'][(string) $k] = $v;
                        }
                    }
                }
                $cat = self::categoryFromProduct($product);
                if ($cat['id'] === '') {
                    continue;
                }
                $out['with_category']++;
                $found[$cat['id']] = true;
                if ($cat['name'] !== '' && ! isset($names[$cat['id']])) {
                    $names[$cat['id']] = ['name' => $cat['name'], 'leaf' => true];
                }
                foreach ((array) ($product['skus'] ?? []) as $sku) {
                    $code = strtoupper(trim((string) ($sku['skuCode'] ?? '')));
                    if ($code !== '') {
                        DobaMetric::query()->where('sku', $code)->update(['cat_id' => $cat['id']]);
                    }
                }
            }
            if ($progress) {
                $progress($page, $out['products'], $out['with_category']);
            }
            $page++;
        } while (count($rows) === 100 && $page < 200);

        $out['categories'] = count($found);
        if ($names !== []) {
            $this->saveProductCategoryNames($names);
        }

        return $out;
    }

    private function productCategoryNamesPath(): string
    {
        return storage_path('app/doba_category_names.json');
    }

    /** @return array<string, array{name: string, leaf: bool}> */
    public function readProductCategoryNames(): array
    {
        $path = $this->productCategoryNamesPath();
        $data = is_file($path) ? json_decode((string) @file_get_contents($path), true) : [];

        return is_array($data) ? $data : [];
    }

    /** @param  array<string, array{name: string, leaf: bool}>  $names */
    public function saveProductCategoryNames(array $names): void
    {
        @file_put_contents($this->productCategoryNamesPath(), json_encode($names, JSON_UNESCAPED_UNICODE));
    }

    /**
     * The category Doba prints on a product (goods/detail). The field name is not documented in the app, so every key
     * with "cat" in it is tried: a plain id, a list / path of nodes (the last one is the leaf), and a name.
     *
     * @param  array<string, mixed>  $product
     * @return array{id: string, name: string}
     */
    public static function categoryFromProduct(array $product): array
    {
        $id = '';
        $name = '';
        foreach (['catId', 'categoryId', 'goodsCatId', 'cat_id', 'lastCategoryId', 'leafCategoryId', 'productCategoryId'] as $k) {
            if (isset($product[$k]) && is_scalar($product[$k]) && trim((string) $product[$k]) !== '' && trim((string) $product[$k]) !== '0') {
                $id = trim((string) $product[$k]);
                break;
            }
        }
        foreach ($product as $key => $value) {
            if (! preg_match('/cat/i', (string) $key)) {
                continue;
            }
            if (is_scalar($value)) {
                $v = trim((string) $value);
                if ($v === '' || $v === '0') {
                    continue;
                }
                if ($id === '' && ctype_digit($v) && preg_match('/id$/i', (string) $key)) {
                    $id = $v;
                } elseif ($name === '' && ! ctype_digit($v) && preg_match('/name|path|title/i', (string) $key)) {
                    $name = $v;
                }
            } elseif (is_array($value) && $value !== []) {
                $nodes = array_values($value);
                $last = end($nodes);
                if (is_array($last)) {
                    foreach (['categoryId', 'catId', 'id'] as $k) {
                        if ($id === '' && isset($last[$k]) && is_scalar($last[$k]) && trim((string) $last[$k]) !== '') {
                            $id = trim((string) $last[$k]);
                        }
                    }
                    foreach (['categoryName', 'catName', 'name'] as $k) {
                        if ($name === '' && isset($last[$k]) && is_scalar($last[$k]) && trim((string) $last[$k]) !== '') {
                            $name = trim((string) $last[$k]);
                        }
                    }
                } elseif (is_scalar($last) && $id === '' && ctype_digit(trim((string) $last))) {
                    $id = trim((string) $last);
                }
            }
        }

        return ['id' => $id, 'name' => $name];
    }

    /** @return array<string, array{name: string, leaf: bool}> */
    private function readCategoryTree(): array
    {
        $path = $this->categoryTreePath();
        if (is_file($path)) {
            $tree = json_decode((string) @file_get_contents($path), true);
            if (is_array($tree) && $tree !== []) {
                return $tree;
            }
        }
        // a list saved by the first version of the command lived in the cache: keep it in a file from now on
        $legacy = Cache::get('doba_category_tree_v1');
        if (is_array($legacy) && $legacy !== []) {
            @file_put_contents($path, json_encode($legacy, JSON_UNESCAPED_UNICODE));

            return $legacy;
        }

        return [];
    }

    /** @return array{skus: array<string, string>, categories: array<string, string>} */
    private function readCategoryMap(): array
    {
        $map = is_file($this->categoryMapPath()) ? json_decode((string) @file_get_contents($this->categoryMapPath()), true) : [];

        return [
            'skus' => is_array($map['skus'] ?? null) ? $map['skus'] : [],
            'categories' => is_array($map['categories'] ?? null) ? $map['categories'] : [],
            'refused' => is_array($map['refused'] ?? null) ? $map['refused'] : [],
        ];
    }

    private function productMasterCategory(string $sku): string
    {
        try {
            if (Schema::hasTable('product_master') && Schema::hasColumn('product_master', 'category')) {
                return trim((string) DB::table('product_master')->where('sku', $sku)->value('category'));
            }
        } catch (\Throwable) {
        }

        return '';
    }

    /** @return array<string, int> category id => number of your Doba products in it: the categories your account is allowed to sell in */
    private function inScopeCategories(): array
    {
        try {
            if (Schema::hasTable('doba_metrics') && Schema::hasColumn('doba_metrics', 'cat_id')) {
                return DB::table('doba_metrics')->whereNotNull('cat_id')->where('cat_id', '!=', '')
                    ->select('cat_id', DB::raw('COUNT(*) as n'))->groupBy('cat_id')->orderByDesc('n')->pluck('n', 'cat_id')->map(fn ($n) => (int) $n)->all();
            }
        } catch (\Throwable $e) {
            Log::warning('Doba in-scope categories lookup failed', ['error' => $e->getMessage()]);
        }

        return [];
    }

    private function saveCategoryMap(array $map): void
    {
        @file_put_contents($this->categoryMapPath(), json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /** Doba said this category is outside the account's business scope: do not try it again. */
    private function rememberRefusedCategory(string $categoryId): void
    {
        $map = $this->readCategoryMap();
        $refused = is_array($map['refused'] ?? null) ? $map['refused'] : [];
        $refused[$categoryId] = true;
        $map['refused'] = $refused;
        $this->saveCategoryMap($map);
    }

    /** Doba created the product in this category: use it again for the SKU's Product Master category. */
    private function rememberWorkingCategory(string $sku, string $categoryId): void
    {
        $map = $this->readCategoryMap();
        $map['skus'][strtoupper($sku)] = $categoryId;
        $pm = mb_strtolower($this->productMasterCategory($sku));
        if ($pm !== '' && ! isset($map['categories'][$pm])) {
            $map['categories'][$pm] = $categoryId;
        }
        $this->saveCategoryMap($map);
    }

    /**
     * Categories to try for a new product, best first. Doba only accepts categories inside the account's business scope, and
     * there is no API that lists them, so: the category chosen for the SKU, then categories that fit the title (those your
     * account already sells in first), then your most used category as a last resort. The first one Doba accepts is remembered.
     *
     * @return list<string>
     */
    private function categoryCandidates(string $sku, string $title): array
    {
        $out = [];
        $add = static function (string $id) use (&$out): void {
            if ($id !== '' && ! in_array($id, $out, true)) {
                $out[] = $id;
            }
        };
        $map = $this->readCategoryMap();
        $refused = is_array($map['refused'] ?? null) ? $map['refused'] : [];

        $first = $this->resolveCategoryIdForSku($sku);
        if ($first !== trim((string) config('services.doba.default_category_id', ''))) {
            $add($first); // chosen for this SKU / used by its siblings (a plain default stays the last resort)
        }
        $inScope = $this->inScopeCategories();
        $query = $this->productMasterCategory($sku).' '.$title;
        $matches = $this->searchCategories($query, 60);
        // a category that fits the title and is one the account already sells in: safe and relevant
        foreach ($matches as $m) {
            if ($m['score'] >= 4 && isset($inScope[$m['id']])) {
                $add($m['id']);
            }
        }
        // the best-fitting categories of all of Doba (skipping ones already refused): may be outside the scope, then the next is tried
        $tried = 0;
        foreach ($matches as $m) {
            if ($m['score'] >= 4 && ! isset($refused[$m['id']]) && $tried < 3) {
                $add($m['id']);
                $tried++;
            }
        }
        foreach ($matches as $m) {
            if ($m['score'] >= 2 && isset($inScope[$m['id']]) && count($out) < 6) {
                $add($m['id']);
            }
        }
        // last resort: the category most of the account's products are in (it is always inside the scope)
        $configured = trim((string) config('services.doba.default_category_id', ''));
        $add($configured !== '' ? $configured : (string) (array_key_first($inScope) ?? ''));

        return $out;
    }

    /**
     * Best Doba category for SKUs that are not on Doba yet (so Doba holds no category for them): the one chosen for the
     * SKU, the one its Product Master category siblings are in, else the best title match (the categories the account
     * already sells in first). Never the plain default. Remembered for a day.
     *
     * @param  list<string>  $skus
     * @return array<string, array{id: string, name: string}> SKU (upper case) => category
     */
    public function suggestCategoriesForSkus(array $skus): array
    {
        $out = [];
        $tree = $this->savedCategoryTree();
        if ($tree === [] || $skus === []) {
            return [];
        }
        $titles = [];
        try {
            if (Schema::hasTable('product_master')) {
                $cols = array_values(array_filter(['title150', 'title100', 'title80', 'title60'], static fn ($c) => Schema::hasColumn('product_master', $c)));
                if ($cols !== []) {
                    foreach (DB::table('product_master')->whereIn('sku', $skus)->get(array_merge(['sku'], $cols)) as $r) {
                        foreach ($cols as $c) {
                            if (trim((string) ($r->{$c} ?? '')) !== '') {
                                $titles[strtoupper(trim((string) $r->sku))] = trim((string) $r->{$c});
                                break;
                            }
                        }
                    }
                }
            }
        } catch (\Throwable) {
        }
        $inScope = $this->inScopeCategories();
        $default = trim((string) config('services.doba.default_category_id', ''));
        foreach ($skus as $sku) {
            $key = strtoupper(trim($sku));
            if ($key === '') {
                continue;
            }
            $cacheKey = 'doba_cat_suggest_v1:'.md5($key);
            $id = Cache::get($cacheKey);
            if ($id === null) {
                $id = $this->resolveCategoryIdForSku($key);
                if ($id === '' || $id === $default) {
                    $id = '';
                    $matches = $this->searchCategories($this->productMasterCategory($key).' '.($titles[$key] ?? ''), 60);
                    foreach ($matches as $m) {
                        if ($m['score'] >= 4 && isset($inScope[$m['id']])) {
                            $id = $m['id'];
                            break;
                        }
                    }
                    if ($id === '' && isset($matches[0]) && $matches[0]['score'] >= 4) {
                        $id = $matches[0]['id'];
                    }
                }
                Cache::put($cacheKey, $id, now()->addDay());
            }
            if ($id !== '' && isset($tree[$id])) {
                $out[$key] = ['id' => (string) $id, 'name' => (string) ($tree[$id]['name'] ?? '')];
            }
        }

        return $out;
    }

    /** Doba category chosen with doba:set-category for this SKU, or for the Product Master category it belongs to. */
    public function mappedCategoryId(string $sku): string
    {
        $map = $this->readCategoryMap();
        $key = strtoupper(trim($sku));
        if (($map['skus'][$key] ?? '') !== '') {
            return (string) $map['skus'][$key];
        }
        $category = mb_strtolower($this->productMasterCategory(trim($sku)));

        return $category !== '' ? (string) ($map['categories'][$category] ?? '') : '';
    }

    /**
     * Remember which Doba category a SKU (and every SKU of its Product Master category) is created in.
     *
     * @return array{success: bool, message: string}
     */
    public function setCategoryForSku(string $sku, string $categoryId): array
    {
        $sku = trim($sku);
        $categoryId = trim($categoryId);
        $tree = $this->readCategoryTree();
        if ($tree !== [] && ! isset($tree[$categoryId])) {
            return ['success' => false, 'message' => 'Doba has no category with id '.$categoryId.'.'];
        }
        if ($tree !== [] && ! ($tree[$categoryId]['leaf'] ?? false)) {
            return ['success' => false, 'message' => '"'.($tree[$categoryId]['name'] ?? $categoryId).'" has sub-categories: choose one of them (a product can only be put in a last-level category).'];
        }
        $map = $this->readCategoryMap();
        $map['skus'][strtoupper($sku)] = $categoryId;
        $pm = mb_strtolower($this->productMasterCategory($sku));
        if ($pm !== '') {
            $map['categories'][$pm] = $categoryId;
        }
        @file_put_contents($this->categoryMapPath(), json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return ['success' => true, 'message' => ($tree[$categoryId]['name'] ?? $categoryId).' is now the Doba category of '.$sku.($pm !== '' ? ' and of every SKU in the Product Master category "'.$pm.'"' : '').'.'];
    }

    /**
     * Every Doba category with its full path name, from "Get the List of Product Category" (crawled level by level, then
     * kept for 30 days). The crawl is long (Doba allows 3 calls a second), so it only runs from `php artisan doba:categories`.
     *
     * @return array<string, array{name: string, leaf: bool}>
     */
    public function categoryTree(bool $refresh = false, ?callable $progress = null): array
    {
        if (! $refresh) {
            $cached = $this->readCategoryTree();
            if ($cached !== []) {
                return $cached;
            }
        }
        // The crawl takes minutes and a network hiccup must not lose it: progress is kept and the next run carries on.
        $stateKey = 'doba_category_crawl_v1';
        $state = $refresh ? null : Cache::get($stateKey);
        $all = is_array($state['all'] ?? null) ? $state['all'] : [];
        $queue = is_array($state['queue'] ?? null) && $state['queue'] !== [] ? $state['queue'] : ['0'];
        if ($refresh) {
            Cache::forget($stateKey);
        }
        $calls = 0;
        $failures = 0;
        while ($queue !== []) {
            $parent = array_shift($queue);
            $res = null;
            for ($attempt = 0; $attempt < 4; $attempt++) {
                try {
                    $res = $this->dobaSignedGet('/category-backend/get', ['parentCategoryId' => $parent]);
                    break;
                } catch (\Throwable $e) {
                    sleep(2 * ($attempt + 1));
                }
            }
            $rows = is_array($res) ? ($res['businessData']['data'] ?? null) : null;
            $calls++;
            if (! is_array($rows)) {
                if ($parent === '0') {
                    throw new Exception('Doba category list failed: '.mb_substr(json_encode($res), 0, 200));
                }
                // put it back at the end and keep going; stop (progress saved) when the network keeps failing
                $queue[] = $parent;
                if (++$failures >= 12) {
                    Cache::put($stateKey, ['all' => $all, 'queue' => $queue], now()->addDays(2));
                    throw new Exception('Doba kept timing out after '.count($all).' categories. Run the same command again: it carries on from there.');
                }
                usleep(1200000);

                continue;
            }
            foreach ($rows as $row) {
                if (! is_array($row) || trim((string) ($row['categoryId'] ?? '')) === '') {
                    continue;
                }
                $all[(string) $row['categoryId']] = ['name' => (string) ($row['categoryName'] ?? ''), 'leaf' => (bool) ($row['leaf'] ?? false)];
                if (! ($row['leaf'] ?? false)) {
                    $queue[] = (string) $row['categoryId'];
                }
            }
            if ($calls % 10 === 0) {
                Cache::put($stateKey, ['all' => $all, 'queue' => $queue], now()->addDays(2));
            }
            if ($progress !== null && $calls % 25 === 0) {
                $progress($calls, count($all), count($queue));
            }
            usleep(380000);
        }
        if ($all !== []) {
            // a file, not the cache: php artisan optimize:clear empties the cache and would throw 10,000 categories away
            @file_put_contents($this->categoryTreePath(), json_encode($all, JSON_UNESCAPED_UNICODE));
            Cache::forget($stateKey);
        }

        return $all;
    }

    /**
     * Leaf categories whose path contains every word of $query (or, failing that, the most words), best first.
     *
     * @return list<array{id: string, name: string, score: int}>
     */
    public function searchCategories(string $query, int $limit = 15): array
    {
        $tree = $this->readCategoryTree();
        if ($tree === []) {
            return [];
        }
        $words = array_values(array_unique(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query)) ?: [],
            static fn ($w) => mb_strlen($w) >= 3
        )));
        if ($words === []) {
            return [];
        }
        $out = [];
        foreach ($tree as $id => $cat) {
            if (! ($cat['leaf'] ?? false)) {
                continue;
            }
            $name = mb_strtolower((string) $cat['name']);
            $score = 0;
            foreach ($words as $w) {
                // a whole word in the path counts double, a part of a word once (conga / congas)
                if (preg_match('/(^|[^\p{L}\p{N}])'.preg_quote($w, '/').'([^\p{L}\p{N}]|$)/u', $name)) {
                    $score += 2;
                } elseif (str_contains($name, $w) || (mb_strlen($w) > 4 && str_contains($name, mb_substr($w, 0, -1)))) {
                    $score += 1;
                }
            }
            if ($score > 0) {
                $out[] = ['id' => (string) $id, 'name' => (string) $cat['name'], 'score' => $score];
            }
        }
        usort($out, static fn ($a, $b) => $b['score'] <=> $a['score'] ?: strlen($a['name']) <=> strlen($b['name']));

        return array_slice($out, 0, $limit);
    }

    /** Doba only accepts English (ASCII) text in names and selling points: swap typographic symbols, drop what cannot be written in English. */
    private function toEnglishText(string $s): string
    {
        $s = strtr($s, ["\u{2018}" => "'", "\u{2019}" => "'", "\u{201C}" => '"', "\u{201D}" => '"', "\u{2013}" => '-', "\u{2014}" => '-', "\u{2022}" => '-', "\u{2026}" => '...', "\u{00A0}" => ' ', "\u{2122}" => '', "\u{00AE}" => '', "\u{00A9}" => '', "\u{00B0}" => ' deg', "\u{00D7}" => 'x']);
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        $s = is_string($ascii) && $ascii !== '' ? $ascii : $s;
        $s = preg_replace('/[^\x20-\x7E\r\n\t]+/', '', $s) ?? $s;

        return trim(preg_replace('/[ \t]{2,}/', ' ', $s) ?? $s);
    }

    /** Doba's raw answer for the account's shipping fee templates. */
    public function shippingTemplatesRaw(): array
    {
        return $this->dobaSignedGet('/shipping/fee/templates');
    }

    /**
     * The shipping fee template to ship from the US with: DOBA_SHIPPING_TEMPLATE_ID, else the first US template of the account.
     *
     * @return array{id: string, message: string}
     */
    public function resolveShippingTemplateId(): array
    {
        $configured = trim((string) config('services.doba.shipping_template_id', ''));
        if ($configured !== '') {
            return ['id' => $configured, 'message' => ''];
        }
        $res = $this->dobaSignedGet('/shipping/fee/templates');
        $rows = [];
        $collect = function ($node) use (&$collect, &$rows): void {
            if (! is_array($node)) {
                return;
            }
            if (isset($node['templateId']) && trim((string) $node['templateId']) !== '') {
                $rows[] = $node;

                return;
            }
            foreach ($node as $child) {
                $collect($child);
            }
        };
        $collect($res['businessData'] ?? $res);
        if ($rows === []) {
            $why = $res['businessData']['errors'] ?? $res['errors'] ?? $res['responseMessage'] ?? $res['message'] ?? null;
            $raw = is_string($why) ? $why : mb_substr((string) json_encode($res, JSON_UNESCAPED_UNICODE), 0, 300);

            return ['id' => '', 'message' => 'Could not get a shipping fee template from Doba ('.$raw.'). Create one in seller.doba.com > Shipping, or set DOBA_SHIPPING_TEMPLATE_ID in .env. Run "php artisan doba:shipping" to see Doba\'s answer.'];
        }
        foreach ($rows as $row) {
            if (is_array($row) && strcasecmp((string) ($row['shippingFromAddress']['countryCode'] ?? ''), 'US') === 0 && trim((string) ($row['templateId'] ?? '')) !== '') {
                return ['id' => trim((string) $row['templateId']), 'message' => ''];
            }
        }
        $first = trim((string) ($rows[0]['templateId'] ?? ''));

        return ['id' => $first, 'message' => $first === '' ? 'Doba returned no usable shipping fee template.' : ''];
    }

    /**
     * Doba's "Add New Products": one SPU with one SKU. Doba's API does create products (POST /goods/add); only the images
     * have to be on Doba first, so they are uploaded here.
     *
     * @param  array{sku: string, title: string, description?: string, price?: float|null, quantity?: int|null, images?: list<string>, upc?: string, brand?: string, bullets?: list<string>, length_in?: float|null, width_in?: float|null, height_in?: float|null, weight_lb?: float|null}  $item
     * @return array{success: bool, message: string, item_no?: string, spu_id?: string}
     */
    public function createProduct(array $item): array
    {
        $sku = trim((string) ($item['sku'] ?? ''));
        $title = $this->toEnglishText(trim(preg_replace('/\s+/', ' ', strip_tags((string) ($item['title'] ?? ''))) ?? ''));
        if ($sku === '' || $title === '') {
            return ['success' => false, 'message' => 'A title is needed to create the product on Doba.'];
        }
        $price = (float) ($item['price'] ?? 0);
        if ($price <= 0) {
            return ['success' => false, 'message' => 'A price is needed to create the product on Doba (Doba "wholesale price").'];
        }
        $dims = [(float) ($item['length_in'] ?? 0), (float) ($item['width_in'] ?? 0), (float) ($item['height_in'] ?? 0), (float) ($item['weight_lb'] ?? 0)];
        if (in_array(0.0, $dims, true)) {
            return ['success' => false, 'message' => 'Doba needs the package length, width, height and weight: fill them in Dim/Wt Master for this SKU.'];
        }
        $categoryNote = '';
        $candidates = $this->categoryCandidates($sku, $title);
        if ($candidates === []) {
            return ['success' => false, 'message' => 'No Doba category could be chosen for this SKU. On the server run: php artisan doba:categories --mine  and  php artisan doba:set-category "'.$sku.'" <id>'];
        }
        $template = $this->resolveShippingTemplateId();
        if ($template['id'] === '') {
            return ['success' => false, 'message' => $template['message']];
        }

        $imageIds = [];
        $uploadErrors = [];
        foreach (array_slice(array_values(array_filter((array) ($item['images'] ?? []))), 0, 10) as $i => $src) {
            $up = $this->uploadImageToDoba((string) $src);
            if (($up['success'] ?? false) && ($up['id'] ?? '') !== '') {
                $imageIds[] = $up['id'];
            } else {
                $uploadErrors[] = 'Image '.($i + 1).': '.($up['message'] ?? 'failed');
            }
            usleep(350000);
        }
        $imageIds = array_values(array_unique($imageIds));
        if ($imageIds === []) {
            return ['success' => false, 'message' => 'Doba needs at least one image and none could be uploaded. '.implode(' | ', array_slice($uploadErrors, 0, 2))];
        }

        $brand = mb_substr(trim((string) ($item['brand'] ?? '')) ?: '5 Core', 0, 50);
        $clean = static fn (string $s): string => trim(preg_replace('/\s+/', ' ', preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $s) ?? $s) ?? $s);
        $keywords = array_values(array_unique(array_filter([
            mb_substr($clean($brand.' '.$title), 0, 50),
            mb_substr($clean($sku), 0, 50),
        ])));
        $bullets = array_slice(array_values(array_filter(array_map(
            fn ($b) => mb_substr($this->toEnglishText(trim(strip_tags((string) $b))), 0, 500),
            (array) ($item['bullets'] ?? [])
        ), static fn ($b) => $b !== '')), 0, 5);
        if ($bullets === []) {
            $bullets = [mb_substr($title, 0, 500)];
        }
        $description = $this->toEnglishText(trim((string) ($item['description'] ?? '')));
        $quantity = max(0, (int) ($item['quantity'] ?? 0));
        $upc = preg_replace('/\D+/', '', (string) ($item['upc'] ?? '')) ?? '';

        $skuRow = [
            'skuCode' => $sku,
            'images' => $imageIds,
            'msrp' => number_format($price, 2, '.', ''),
            'stocks' => [[
                'shipFrom' => 'us',
                'anticipatedIncome' => number_format($price, 2, '.', ''),
                'availableInventory' => (string) $quantity,
            ]],
            // Same default the product updates use for a product with no variation option.
            'variationProps' => [['propName' => 'Style', 'propValue' => mb_substr($sku, 0, 50)]],
        ];
        if (preg_match('/^\d{8,14}$/', $upc)) {
            $skuRow['upc'] = $upc;
        }

        $payload = [
            'spuCode' => mb_substr(preg_replace('/[^A-Za-z0-9_]+/', '_', $sku) ?? $sku, 0, 40),
            'brand' => $brand,
            'categoryId' => $candidates[0],
            'keywords' => $keywords,
            'processingTime' => max(1, min(3, (int) config('services.doba.processing_time', 2))),
            'productName' => mb_substr($title, 0, 200),
            'productPackages' => [
                'packageCount' => 1,
                'packages' => [[
                    'sizeUnit' => 'in',
                    'length' => (string) round($dims[0], 2),
                    'width' => (string) round($dims[1], 2),
                    'height' => (string) round($dims[2], 2),
                    'weightUnit' => 'lb',
                    'weight' => (string) round($dims[3], 3),
                    'packageContent' => mb_substr($title, 0, 100),
                ]],
            ],
            'sellingPoints' => $bullets,
            'shipFroms' => ['US'],
            'shippingFeeTemplates' => [['shipFrom' => 'us', 'templateId' => $template['id']]],
            'skus' => [$skuRow],
            'returnAddress' => ['useDefault' => 'Yes'],
        ];
        if ($description !== '') {
            $payload['productDetails'] = mb_substr($description, 0, 40000);
        }

        $response = null;
        $data = [];
        $business = [];
        $accepted = false;
        $failures = [];
        // Doba rejects an MSRP below its dropshipping price (our price + Doba's fee + shipping): start at a multiple of the price and raise it if refused.
        $baseMult = max(1.0, (float) config('services.doba.msrp_multiplier', 1.5));
        foreach ($candidates as $categoryId) {
            $payload['categoryId'] = $categoryId;
            $scopeRefused = false;
            for ($m = 0; $m < 3; $m++) {
                $payload['skus'][0]['msrp'] = number_format($price * $baseMult * [1, 1.4, 2][$m], 2, '.', '');
                for ($try = 0; $try < 2; $try++) {
                    $timestamp = $this->getMillisecond();
                    $response = Http::withoutVerifying()->timeout(60)->withHeaders([
                        'appKey' => config('services.doba.app_key'),
                        'signType' => 'rsa2',
                        'timestamp' => $timestamp,
                        'sign' => $this->generateSignature($this->getContent($timestamp)),
                    ])->asJson()->post($this->baseUrl.'/goods/add', $payload);
                    if ($response->status() !== 429) {
                        break;
                    }
                    sleep(4);
                }
                $data = $response->json();
                $data = is_array($data) ? $data : [];
                $business = is_array($data['businessData'] ?? null) ? $data['businessData'] : [];
                Log::info('Doba goods/add response', ['sku' => $sku, 'category' => $categoryId, 'status' => $response->status(), 'response' => mb_substr((string) $response->body(), 0, 1200)]);

                if ($response->status() === 429) {
                    return ['success' => false, 'message' => 'Doba rate limit hit (HTTP 429). Wait a minute and publish again.'];
                }
                $apiMsg = trim((string) ($data['responseMessage'] ?? $data['message'] ?? ''));
                $bizMsg = trim((string) ($business['businessMessage'] ?? ''));
                $bizStatus = (string) ($business['businessStatus'] ?? '');
                $failed = ! $response->successful() || (isset($data['responseCode']) && (string) $data['responseCode'] !== '000000') || ($bizStatus !== '' && trim($bizStatus) !== '000000');
                if (! $failed) {
                    $accepted = true;
                    break 2;
                }
                if (stripos($apiMsg, 'whitelist') !== false) {
                    return ['success' => false, 'message' => 'Doba API IP whitelist check failed: add this server IP in the Doba Open Platform app settings.'];
                }
                $why = $bizMsg !== '' ? $bizMsg : ($apiMsg !== '' ? $apiMsg : 'HTTP '.$response->status().' '.mb_substr((string) $response->body(), 0, 200));
                if ($m < 2 && stripos($why, 'msrp') !== false) {
                    continue;
                }
                $catName = $this->readCategoryTree()[$categoryId]['name'] ?? '?';
                $failures[] = $why.' [category '.$categoryId.' "'.$catName.'"'.(stripos($why, 'msrp') !== false ? ', MSRP sent '.$payload['skus'][0]['msrp'] : '').']';
                $scopeRefused = stripos($why, 'business scope') !== false;
                if ($scopeRefused) {
                    $this->rememberRefusedCategory($categoryId);
                }
                break;
            }
            // Only "category outside your business scope" is worth another category; any other refusal would repeat.
            if (! $scopeRefused) {
                break;
            }
        }
        if (! $accepted) {
            return ['success' => false, 'message' => 'Doba refused the new product: '.implode(' | then ', array_slice($failures, -3)).'. To choose the category yourself: php artisan doba:set-category "'.$sku.'" <id>'];
        }
        $categoryNote = $categoryNote !== '' ? $categoryNote : ' Category: '.($this->readCategoryTree()[$categoryId]['name'] ?? $categoryId).'.';
        // Next time (this SKU's Product Master category) goes straight to the category Doba accepted.
        $this->rememberWorkingCategory($sku, $categoryId);

        $created = is_array($business['data'] ?? null) ? $business['data'] : [];
        $spuId = trim((string) ($created['spuId'] ?? ''));
        $itemNo = '';
        foreach ((array) ($created['skus'] ?? []) as $row) {
            foreach ((array) ($row['stocks'] ?? []) as $stock) {
                if (trim((string) ($stock['itemNo'] ?? '')) !== '') {
                    $itemNo = trim((string) $stock['itemNo']);
                    break 2;
                }
            }
        }

        try {
            $record = ['item_id' => $itemNo !== '' ? $itemNo : null, 'goods_id' => $spuId !== '' ? $spuId : null, 'cat_id' => $categoryId];
            $columns = array_filter($record, static fn ($v) => $v !== null);
            foreach (array_keys($columns) as $col) {
                if (! Schema::hasColumn('doba_metrics', $col)) {
                    unset($columns[$col]);
                }
            }
            DobaMetric::query()->updateOrCreate(['sku' => $sku], $columns);
        } catch (\Throwable $e) {
            Log::warning('Doba: created product could not be saved locally', ['sku' => $sku, 'error' => $e->getMessage()]);
        }

        return [
            'success' => true,
            'message' => 'Created on Doba.'.$categoryNote.($uploadErrors === [] ? '' : ' (images skipped: '.implode(' | ', array_slice($uploadErrors, 0, 2)).')').'. Doba may review a new product before it goes live.',
            'item_no' => $itemNo,
            'spu_id' => $spuId,
        ];
    }
}
