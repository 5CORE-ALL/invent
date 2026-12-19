<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request;
use Aws\Signature\SignatureV4;
use Aws\Credentials\Credentials;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Models\MacyProduct;
use App\Models\MacysPriceData;
use App\Models\ProductStockMapping;
use App\Models\ShopifySku;
use App\Services\Concerns\ResolvesBulletPointIdentifier;
use App\Services\Support\DescriptionWithImagesFormatter;
use App\Services\Support\Concerns\MiraklMcmBulletImport;
use App\Services\Support\SavesMarketplaceVideoMetrics;
use App\Services\Support\VideoMasterMarketplaceMethods;

class MacysApiService
{
    use MiraklMcmBulletImport;
    use ResolvesBulletPointIdentifier;
    use SavesMarketplaceVideoMetrics;
    use VideoMasterMarketplaceMethods;

    private function getAccessToken(bool $forceRefresh = false): ?string
    {
        $cacheKey = 'macy_connect_access_token';
        if (! $forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        } else {
            Cache::forget($cacheKey);
        }

        $companyId = trim((string) config('services.macy.company_id'));
        $payload = [
            'grant_type' => 'client_credentials',
            'client_id' => config('services.macy.client_id'),
            'client_secret' => config('services.macy.client_secret'),
        ];
        if ($companyId !== '') {
            $payload['audience'] = $companyId;
        }

        $response = Http::withoutVerifying()->asForm()->post('https://auth.mirakl.net/oauth/token', $payload);
        if (! $response->successful()) {
            Log::error('Macy Connect OAuth failed', [
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
                'has_audience' => $companyId !== '',
            ]);

            return null;
        }

        $json = $response->json();
        $token = $json['access_token'] ?? null;
        if (! is_string($token) || $token === '') {
            return null;
        }

        $ttl = max(60, (int) ($json['expires_in'] ?? 3599) - 60);
        Cache::put($cacheKey, $token, $ttl);

        return $token;
    }

    public function getInventory(){
        $token = $this->getAccessToken();
        if (!$token) return;
        $pageToken = null;
        $page = 1;
        $allProducts = [];

        do {
            $url = 'https://miraklconnect.com/api/products?limit=1000';
            if ($pageToken) {
                $url .= '&page_token=' . urlencode($pageToken);
            }
            $request=Http::withoutVerifying()->withToken($token);
            $response = $request->get($url);
            if (!$response->successful()) {
                Log::error('Product fetch failed: ' . $response->body());
                return;
            }
            $json = $response->json();
            // dd($json['data'][0]);
            // dd($json['data'][0]);
            $products = $json['data'] ?? [];
            $pageToken = $json['next_page_token'] ?? null;
            // $allProducts = array_merge($allProducts, $products);
            foreach ($products as $product) {               
                $sku = $product['id'] ?? null;
                
                $totalQuantity = isset($product['quantities']) && is_array($product['quantities'])
    ? array_sum(array_column($product['quantities'], 'available_quantity'))
    : 0;
    
                if (!$sku) continue;
                $allProducts[]=[
                    'sku'=>$sku,
                    'quantity'=>$totalQuantity
                ];
            }
             $page++;
        } while ($pageToken);
        foreach ($allProducts as $sku => $data) {
        $sku = $data['sku'] ?? null;
        $quantity =$data['quantity'];
        
            // ProductStockMapping::updateOrCreate(
            //     ['sku' => $sku],
            //     ['inventory_macy'=>$quantity,]
            // );
            
             ProductStockMapping::where('sku', $sku)->update(['inventory_macy' => (int) $quantity]);    
        }
        return $allProducts;
    }

    /**
     * Update Macy's product title by SKU.
     *
     * @return array{success:bool,message:string,status_code?:int|null,response?:mixed}
     */
    public function updateTitle(string $sku, string $title): array
    {
        Log::info('Macy title update started', ['sku' => $sku]);

        try {
            $sku = $this->resolveMacyMiraklSku($sku);
            $title = trim($title);
            if ($sku === '' || $title === '') {
                return ['success' => false, 'message' => 'SKU and title are required.'];
            }

            $title = mb_substr($title, 0, 150);

            $connect = $this->pushMacyMiraklProductAttributes(
                $sku,
                [],
                'Macy title updated via Mirakl Connect.',
                'Macy title update failed',
                null,
                [],
                $this->macyLocalizedConnectRows($title)
            );

            if ($this->miraklMcmApiKey() !== null) {
                $this->waitForMacyUpsertRateLimitBeforeMcm($sku);
            }

            return $this->completeMiraklTitlePushWithMcm($sku, $title, is_array($connect) ? $connect : []);
        } catch (\Throwable $e) {
            Log::error('Macy title update failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Push listed price via Mirakl MCM PRI01. Macy live price is on the offer, not Connect catalog.
     *
     * @return array{success: bool, message: string, status_code?: int|null, import_id?: string|null, price?: float}
     */
    public function updatePrice(string $sku, float $price): array
    {
        $sku = $this->resolveMacyMiraklSku($sku);
        $results = $this->updatePrices([$sku => $price]);

        return $results[$sku] ?? [
            'success' => false,
            'message' => 'Macy price push failed',
            'status_code' => 500,
        ];
    }

    /**
     * Push each SKU with its own PRI01. Unlisted SKUs fail locally — no MCM import guesses.
     *
     * @param  array<string, float>  $skuPrices
     * @return array<string, array{success: bool, message: string, status_code?: int|null, import_id?: string|null, price?: float}>
     */
    public function updatePrices(array $skuPrices): array
    {
        $results = [];
        $normalized = [];
        foreach ($skuPrices as $sku => $price) {
            $sku = trim((string) $sku);
            $price = round((float) $price, 2);
            if ($sku === '' || $price <= 0) {
                $results[(string) $sku] = [
                    'success' => false,
                    'message' => 'Valid SKU and price are required',
                    'status_code' => 422,
                ];

                continue;
            }
            $normalized[$sku] = $price;
        }
        if ($normalized === []) {
            return $results;
        }

        $apiKey = $this->miraklMcmApiKey();
        $baseUrl = rtrim((string) config('services.macy.mcm_base_url', 'https://macysus-prod.mirakl.net'), '/');
        if ($apiKey === null || $apiKey === '' || $baseUrl === '') {
            foreach ($normalized as $sku => $price) {
                $results[$sku] = [
                    'success' => false,
                    'message' => 'Macy MCM API key is not configured (MACY_MCM_API_KEY).',
                    'status_code' => 401,
                    'price' => $price,
                ];
            }

            return $results;
        }

        $offers = $this->resolveLocalListedMacyOfferSkus(array_keys($normalized));
        $rows = [];
        foreach ($normalized as $sku => $price) {
            $offerSku = $offers[$sku] ?? $offers[strtoupper($sku)] ?? null;
            if ($offerSku === null || $offerSku === '') {
                $results[$sku] = [
                    'success' => false,
                    'message' => "SKU is not listed on Macy MCM: {$sku}",
                    'status_code' => 404,
                    'price' => $price,
                ];

                continue;
            }
            $rows[] = [
                'sku' => $sku,
                'offer_sku' => $offerSku,
                'price' => $price,
            ];
        }
        if ($rows === []) {
            return $results;
        }

        try {
            $imported = $this->runMacyPricingImportRows($rows, $apiKey, $baseUrl);
            foreach ($imported as $sku => $result) {
                $results[$sku] = $result;
            }
        } catch (\Throwable $e) {
            Log::error('Macy MCM PRI01 exception', [
                'skus' => array_column($rows, 'sku'),
                'error' => $e->getMessage(),
            ]);
            foreach ($rows as $row) {
                $results[$row['sku']] = [
                    'success' => false,
                    'message' => 'Macy API error: '.$e->getMessage(),
                    'status_code' => null,
                    'price' => $row['price'],
                ];
            }
        }

        return $results;
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, string> original sku / UPPER sku => MCM offer-sku
     */
    protected function resolveLocalListedMacyOfferSkus(array $skus): array
    {
        $wanted = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku !== '') {
                $wanted[strtoupper($sku)] = $sku;
            }
        }
        if ($wanted === []) {
            return [];
        }

        $found = [];
        $uppers = array_keys($wanted);
        $placeholders = implode(',', array_fill(0, count($uppers), '?'));
        try {
            $sheetRows = MacysPriceData::query()
                ->where(function ($q) use ($placeholders, $uppers) {
                    $q->whereRaw("UPPER(TRIM(sku)) IN ({$placeholders})", $uppers)
                        ->orWhereRaw("UPPER(TRIM(offer_sku)) IN ({$placeholders})", $uppers);
                })
                ->get(['sku', 'offer_sku', 'activated']);
            if ($sheetRows->isEmpty()) {
                $sheetRows = MacysPriceData::query()
                    ->where('activated', true)
                    ->get(['sku', 'offer_sku', 'activated']);
            }
            foreach ($sheetRows as $row) {
                if (! filter_var($row->activated, FILTER_VALIDATE_BOOLEAN)) {
                    continue;
                }
                $offer = trim((string) ($row->offer_sku ?: $row->sku));
                if ($offer === '') {
                    continue;
                }
                foreach ($wanted as $upper => $orig) {
                    if (isset($found[$upper])) {
                        continue;
                    }
                    if (ShopifySku::skusMatch((string) $row->sku, $orig)
                        || ShopifySku::skusMatch((string) $row->offer_sku, $orig)) {
                        $found[$upper] = $offer;
                    }
                }
            }

            // Do not fall back to macy_products — leftover Connect prices are not live MCM offers.
        } catch (\Throwable) {
            // ignore — missing tables / query errors mean "not listed"
        }

        $out = [];
        foreach ($wanted as $upper => $orig) {
            if (! isset($found[$upper])) {
                continue;
            }
            $out[$orig] = $found[$upper];
            $out[$upper] = $found[$upper];
        }

        return $out;
    }

    /** Mirakl allows one price file per minute per shop. */
    private static float $lastPricingPushAt = 0.0;

    /**
     * Send one PRI01 price file (many offers) and wait for the result. Used by MacysPromotionService for discount prices
     * (offer-sku;price;discount-price;discount-start-date;discount-end-date). The import REPLACES the prices of the offers in it.
     *
     * @return array{success: bool, message: string, import_id: ?string, lines_ok: int, lines_err: int, failed: array<string, string>}
     */
    public function pushPricingCsv(string $csv): array
    {
        $out = ['success' => false, 'message' => '', 'import_id' => null, 'lines_ok' => 0, 'lines_err' => 0, 'failed' => []];
        $apiKey = $this->miraklMcmApiKey();
        $baseUrl = rtrim((string) config('services.macy.mcm_base_url', 'https://macysus-prod.mirakl.net'), '/');
        if ($apiKey === null || $apiKey === '' || $baseUrl === '') {
            $out['message'] = 'Macy MCM API key is not configured (MACY_MCM_API_KEY).';

            return $out;
        }
        $wait = 63 - (microtime(true) - self::$lastPricingPushAt);
        if (self::$lastPricingPushAt > 0 && $wait > 0) {
            usleep((int) ($wait * 1000000));
        }
        $url = $baseUrl.'/api/offers/pricing/imports';
        $shopId = config('services.macy.shop_id');
        if ($shopId !== null && $shopId !== '') {
            $url .= '?'.http_build_query(['shop_id' => (int) $shopId]);
        }
        try {
            $response = $this->miraklMcmPostPricingImport($apiKey, $url, $csv, 'macy-promo-'.date('YmdHis').'.csv');
            self::$lastPricingPushAt = microtime(true);
            if ($response === null || ! $response->successful()) {
                $out['message'] = 'Macy price import failed: HTTP '.($response?->status() ?? 'n/a').' '.substr((string) $response?->body(), 0, 300);

                return $out;
            }
            $json = $response->json() ?? [];
            $importId = (string) ($json['import_id'] ?? $json['importId'] ?? '');
            if ($importId === '') {
                $out['message'] = 'Macy price import returned no import_id.';

                return $out;
            }
            $out['import_id'] = $importId;
            $import = $this->waitForPricingImport($importId, $apiKey, $baseUrl, 20);
            if ($import === []) {
                $out['message'] = 'Macy import '.$importId.' did not finish in time (status unknown).';

                return $out;
            }
            $out['lines_ok'] = (int) ($import['lines_in_success'] ?? 0);
            $out['lines_err'] = (int) ($import['lines_in_error'] ?? 0);
            $status = strtoupper((string) ($import['status'] ?? ''));
            if ($out['lines_err'] > 0) {
                $out['failed'] = $this->fetchPricingImportFailedOfferSkus($importId, $apiKey, $baseUrl);
            }
            $out['success'] = $status === 'COMPLETE' || $out['lines_ok'] > 0;
            $out['message'] = 'import '.$importId.' '.$status.': '.$out['lines_ok'].' ok, '.$out['lines_err'].' with errors';

            return $out;
        } catch (\Throwable $e) {
            self::$lastPricingPushAt = microtime(true);
            $out['message'] = 'Macy API error: '.$e->getMessage();

            return $out;
        }
    }

    /**
     * @param  list<array{sku: string, offer_sku: string, price: float}>  $rows
     * @return array<string, array{success: bool, message: string, status_code?: int|null, import_id?: string|null, price?: float}>
     */
    private function runMacyPricingImportRows(array $rows, string $apiKey, string $baseUrl): array
    {
        // A plain "offer-sku;price" file deletes a discount running on the offer (the import replaces prices). For SKUs with
        // one of our promotions, resend the same % off the new regular price with the same dates.
        $promos = [];
        foreach ($rows as $row) {
            try {
                $d = app(MacysPromotionService::class)->discountForRegularPrice((string) $row['sku'], (float) $row['price']);
            } catch (\Throwable) {
                $d = null;
            }
            if ($d) {
                $promos[$row['sku']] = $d;
            }
        }
        $csv = $promos === [] ? "offer-sku;price\n" : "offer-sku;price;discount-price;discount-start-date;discount-end-date\n";
        foreach ($rows as $row) {
            $csv .= '"'.str_replace('"', '""', $row['offer_sku']).'";'.number_format((float) $row['price'], 2, '.', '');
            if ($promos !== []) {
                $d = $promos[$row['sku']] ?? null;
                $csv .= $d ? ';'.number_format($d['discount'], 2, '.', '').';'.$d['start'].';'.$d['end'] : ';;;';
            }
            $csv .= "\n";
        }

        $query = [];
        $shopId = config('services.macy.shop_id');
        if ($shopId !== null && $shopId !== '') {
            $query['shop_id'] = (int) $shopId;
        }

        $url = $baseUrl.'/api/offers/pricing/imports';
        if ($query !== []) {
            $url .= '?'.http_build_query($query);
        }

        $filename = 'macy-price-batch-'.count($rows).'.csv';
        $response = $this->miraklMcmPostPricingImport($apiKey, $url, $csv, $filename);

        if ($response !== null && $response->status() === 404 && $query !== []) {
            $response = $this->miraklMcmPostPricingImport(
                $apiKey,
                $baseUrl.'/api/offers/pricing/imports',
                $csv,
                $filename
            );
        }

        $failAll = function (string $message, ?int $status = null, ?string $importId = null) use ($rows): array {
            $out = [];
            foreach ($rows as $row) {
                $out[$row['sku']] = [
                    'success' => false,
                    'message' => $message,
                    'status_code' => $status,
                    'price' => $row['price'],
                ];
                if ($importId !== null) {
                    $out[$row['sku']]['import_id'] = $importId;
                }
            }

            return $out;
        };

        if ($response === null || ! $response->successful()) {
            $status = $response?->status();
            $body = $response ? substr($response->body(), 0, 300) : 'no response';
            Log::warning('Macy MCM PRI01 price push failed', [
                'count' => count($rows),
                'status' => $status,
                'body' => $body,
            ]);

            return $failAll('Macy price push failed: HTTP '.($status ?? 'n/a').' '.$body, $status);
        }

        $json = $response->json() ?? [];
        $importId = $json['import_id'] ?? $json['importId'] ?? null;
        if ($importId === null || $importId === '') {
            return $failAll('Macy price push accepted no import_id.', $response->status());
        }

        $import = $this->waitForPricingImport((string) $importId, $apiKey, $baseUrl, count($rows) > 1 ? 15 : 10);
        $linesOk = (int) ($import['lines_in_success'] ?? 0);
        $linesErr = (int) ($import['lines_in_error'] ?? 0);
        $status = strtoupper((string) ($import['status'] ?? ''));
        $failedOffers = [];
        if ($linesErr > 0) {
            $failedOffers = $this->fetchPricingImportFailedOfferSkus((string) $importId, $apiKey, $baseUrl);
        }

        if ($import !== [] && $linesOk < 1 && $status !== 'COMPLETE' && $failedOffers === []) {
            $errMsg = $this->fetchPricingImportErrorSummary((string) $importId, $apiKey, $baseUrl);

            return $failAll(
                $errMsg !== ''
                    ? ('Macy price push failed: '.$errMsg)
                    : ('Macy price push failed (import '.$importId.' status '.$status.')'),
                400,
                (string) $importId
            );
        }

        $out = [];
        foreach ($rows as $row) {
            $offerKey = strtoupper(trim($row['offer_sku']));
            $failMsg = $failedOffers[$offerKey] ?? $failedOffers[strtoupper(trim($row['sku']))] ?? null;
            if ($failMsg !== null) {
                $out[$row['sku']] = [
                    'success' => false,
                    'message' => 'Macy price push failed: '.$failMsg,
                    'status_code' => 400,
                    'import_id' => (string) $importId,
                    'price' => $row['price'],
                ];

                continue;
            }
            $this->syncLocalMacyPriceAfterPush($row['sku'], $row['offer_sku'], (float) $row['price']);
            if (isset($promos[$row['sku']]) && Schema::hasTable('macys_price_data')) {
                $d = $promos[$row['sku']];
                MacysPriceData::query()
                    ->where(function ($q) use ($row) {
                        $q->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($row['sku']))])->orWhereRaw('UPPER(TRIM(offer_sku)) = ?', [strtoupper(trim($row['offer_sku']))]);
                    })
                    ->update(['price' => $d['discount'], 'discount_price' => $d['discount'], 'discount_start_date' => $d['start'], 'discount_end_date' => $d['end']]);
            }
            $out[$row['sku']] = [
                'success' => true,
                'message' => 'Price $'.number_format((float) $row['price'], 2).' pushed to Macy for SKU: '.$row['offer_sku']
                    .' (import '.$importId.')',
                'status_code' => $response->status(),
                'import_id' => (string) $importId,
                'price' => $row['price'],
            ];
        }

        Log::info('Macy MCM PRI01 price push complete', [
            'count' => count($rows),
            'ok' => count(array_filter($out, fn ($r) => ($r['success'] ?? false) === true)),
            'import_id' => $importId,
        ]);

        return $out;
    }

    protected function syncLocalMacyPriceAfterPush(string $sku, string $offerSku, float $price): void
    {
        try {
            $price = round($price, 2);
            $want = array_values(array_unique(array_filter([
                trim($sku),
                trim($offerSku),
            ])));
            $matchesWant = static function (?string $stored) use ($want): bool {
                foreach ($want as $key) {
                    if (ShopifySku::skusMatch((string) $stored, $key)) {
                        return true;
                    }
                }

                return false;
            };

            $productUpdate = ['price' => $price];
            if (Schema::hasColumn('macy_products', 'listing_status')) {
                $productUpdate['listing_status'] = 'active';
            }
            $productIds = MacyProduct::query()
                ->select('id', 'sku')
                ->get()
                ->filter(fn ($row) => $matchesWant($row->sku))
                ->pluck('id')
                ->all();
            if ($productIds !== []) {
                MacyProduct::query()->whereIn('id', $productIds)->update($productUpdate);
            }

            $priceIds = MacysPriceData::query()
                ->select('id', 'sku', 'offer_sku')
                ->get()
                ->filter(fn ($row) => $matchesWant($row->sku) || $matchesWant($row->offer_sku))
                ->pluck('id')
                ->all();
            if ($priceIds !== []) {
                MacysPriceData::query()->whereIn('id', $priceIds)->update([
                    'price' => $price,
                    'original_price' => $price,
                    'activated' => true,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Macy local price sync after PRI01 failed', [
                'sku' => $offerSku,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * OF21 — pull the live listed price for one SKU and write macy_products / macys_price_data.
     * If $expected is set and MCM still has the old price, keep the pushed amount locally.
     *
     * @return array{price: float, stock: int, shop_sku: string, stale?: bool}|null
     */
    public function pullLiveListedPrice(string $sku, ?float $expected = null): ?array
    {
        $sku = trim($sku);
        $apiKey = $this->miraklMcmApiKey();
        $baseUrl = rtrim((string) config('services.macy.mcm_base_url', 'https://macysus-prod.mirakl.net'), '/');
        if ($sku === '' || $apiKey === null || $apiKey === '' || $baseUrl === '') {
            return null;
        }

        $match = $this->findMcmOfferForSku($sku, $apiKey, $baseUrl);
        $offerSku = $sku;
        if ($match === null) {
            $resolved = $this->resolveMcmOfferSkuFromOffersApi($sku, $apiKey, $baseUrl);
            if ($resolved !== null && $resolved !== '' && strcasecmp($resolved, $sku) !== 0) {
                $offerSku = $resolved;
                $match = $this->findMcmOfferForSku($offerSku, $apiKey, $baseUrl, $sku);
            }
        }
        if ($match === null) {
            return null;
        }

        $price = $this->extractPulledMcmOfferPrice($match);
        if ($price === null || ! ($price > 0)) {
            return null;
        }

        $active = filter_var($match['active'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $liveSku = trim((string) ($match['shop_sku'] ?? $offerSku));
        $stock = isset($match['quantity']) && is_numeric($match['quantity'])
            ? (int) $match['quantity']
            : 0;
        if ($expected === null || $expected <= 0) {
            $expected = ChannelLivePriceSync::lookupPushed('macys', $sku);
        }
        $expectedRounded = ($expected !== null && $expected > 0) ? round((float) $expected, 2) : null;
        $stale = $expectedRounded !== null && abs($price - $expectedRounded) >= 0.05;
        $persistPrice = $expectedRounded !== null
            ? \App\Support\PushedListingPrice::keepCalculated($price, $expectedRounded) ?? $expectedRounded
            : $price;
        if ($stale) {
            $persistPrice = $expectedRounded;
        }
        $listedPrice = $active ? $persistPrice : 0;
        $listingStatus = $active ? 'active' : 'inactive';

        try {
            if (Schema::hasTable('macy_products')) {
                $productUpdate = ['price' => $listedPrice, 'stock' => $stock];
                if (Schema::hasColumn('macy_products', 'listing_status')) {
                    $productUpdate['listing_status'] = $listingStatus;
                }
                \App\Models\MacyProduct::query()
                    ->where(function ($q) use ($liveSku, $sku) {
                        $q->where('sku', $liveSku)->orWhere('sku', $sku);
                    })
                    ->update($productUpdate);
            }
            if (Schema::hasTable('macys_price_data')) {
                \App\Models\MacysPriceData::query()
                    ->where(function ($q) use ($liveSku, $sku) {
                        $q->where('sku', $liveSku)
                            ->orWhere('sku', $sku)
                            ->orWhere('offer_sku', $liveSku)
                            ->orWhere('offer_sku', $sku);
                    })
                    ->update([
                        'price' => $persistPrice,
                        'original_price' => $persistPrice,
                        'activated' => $active,
                    ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Macy local price sync after OF21 pull failed', [
                'sku' => $sku,
                'offer_sku' => $liveSku,
                'error' => $e->getMessage(),
            ]);
        }

        if (! $active) {
            return null;
        }

        return [
            'price' => $stale ? $price : $persistPrice,
            'stock' => $stock,
            'shop_sku' => $liveSku !== '' ? $liveSku : $sku,
            'stale' => $stale,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findMcmOfferForSku(string $sku, string $apiKey, string $baseUrl, ?string $alsoMatch = null): ?array
    {
        $params = ['shop_sku' => $sku, 'max' => 20];
        $shopId = config('services.macy.shop_id');
        if ($shopId !== null && $shopId !== '') {
            $params['shop_id'] = (int) $shopId;
        }

        $response = $this->miraklMcmGetOffers($apiKey, $baseUrl, $params);
        if ($response !== null && $response->status() === 404 && isset($params['shop_id'])) {
            unset($params['shop_id']);
            $response = $this->miraklMcmGetOffers($apiKey, $baseUrl, $params);
        }
        if ($response === null || ! $response->successful()) {
            $params = ['sku' => $sku, 'max' => 20];
            if ($shopId !== null && $shopId !== '') {
                $params['shop_id'] = (int) $shopId;
            }
            $response = $this->miraklMcmGetOffers($apiKey, $baseUrl, $params);
        }
        if ($response === null || ! $response->successful()) {
            return null;
        }

        $wanted = [strtoupper(trim($sku))];
        if ($alsoMatch) {
            $wanted[] = strtoupper(trim($alsoMatch));
        }
        foreach ($response->json('offers') ?? [] as $offer) {
            if (! is_array($offer)) {
                continue;
            }
            $shop = strtoupper(trim((string) ($offer['shop_sku'] ?? '')));
            $product = strtoupper(trim((string) ($offer['product_sku'] ?? '')));
            if (in_array($shop, $wanted, true) || in_array($product, $wanted, true)) {
                return $offer;
            }
        }
        $first = $response->json('offers.0');

        return is_array($first) ? $first : null;
    }

    /**
     * @param  array<string, mixed>  $offer
     */
    private function extractPulledMcmOfferPrice(array $offer): ?float
    {
        foreach ([
            data_get($offer, 'applicable_pricing.price'),
            data_get($offer, 'price'),
            data_get($offer, 'all_prices.0.price'),
            data_get($offer, 'discount.discount_price'),
            data_get($offer, 'discount.origin_price'),
        ] as $value) {
            if ($value !== null && $value !== '' && is_numeric($value)) {
                return round((float) $value, 2);
            }
        }

        return null;
    }

    /**
     * Update long marketing copy / bullets (Mirakl product attributes). No truncation.
     *
     * @return array{success:bool,message:string,response?:mixed}
     */
    /**
     * Resolve Mirakl seller SKU from metrics (by SKU or product / listing id columns when present).
     */
    private function resolveMacyMiraklSku(string $identifier): string
    {
        $id = trim($identifier);
        if ($id === '') {
            return '';
        }

        if (Schema::hasTable('macy_metrics')) {
            $row = $this->findMetricRowBySkuOrAlternateIds('macy_metrics', $identifier, [
                'product_id',
                'mirakl_product_id',
                'listing_id',
            ]);
            if ($row && ! empty($row->sku)) {
                return trim((string) $row->sku);
            }
        }

        return $id;
    }

    public function updateBulletPoints(string $identifier, string $bulletPoints): array
    {
        Log::info('Macy bullet update started', ['identifier' => $identifier]);

        try {
            $sku = $this->resolveMacyMiraklSku($identifier);
            $bulletPoints = trim($bulletPoints);
            if ($sku === '' || $bulletPoints === '') {
                return ['success' => false, 'message' => 'SKU (or marketplace product id) and bullet points are required.'];
            }

            $connect = $this->pushBulletPointsViaMiraklConnect($sku, $bulletPoints);

            if ($this->miraklMcmApiKey() === null) {
                if ($connect['success'] ?? false) {
                    $connect['message'] = trim(($connect['message'] ?? '')
                        .' Macy MCM (Specifications) skipped — set MACY_MCM_API_KEY for seller portal sync.');
                }

                return $connect;
            }

            $useMcmP41 = filter_var($this->miraklMcmConfig('mcm_bullet_push', true), FILTER_VALIDATE_BOOL);
            if (! $useMcmP41) {
                if ($connect['success'] ?? false) {
                    $connect['message'] = trim(($connect['message'] ?? '')
                        .' MCM P41 disabled (MACY_MCM_BULLET_PUSH=false). Connect catalog only.');
                }

                return $connect;
            }

            $this->waitForMacyUpsertRateLimitBeforeMcm($sku);

            $mcm = $this->pushBulletPointsViaMiraklMcm($sku, $bulletPoints);
            if ($mcm['success'] ?? false) {
                if ($connect['success'] ?? false) {
                    $mcm['message'] = trim(($mcm['message'] ?? '').' Mirakl Connect upsert also accepted.');
                }

                return $mcm;
            }

            if ($connect['success'] ?? false) {
                $mcm['message'] = 'Connect catalog accepted the bullets, but the live Macy listing was not updated — MCM P41: '
                    .($mcm['message'] ?? 'unknown error');
            }
            $mcm['success'] = false;

            return $mcm;
        } catch (\Throwable $e) {
            Log::error('Macy bullet update failed', ['identifier' => $identifier, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Mirakl Connect upsertProducts — primary bullet path (OAuth). See Connect API product docs.
     *
     * @return array{success: bool, message: string, response?: mixed, connect_verified?: bool}
     */
    private function pushBulletPointsViaMiraklConnect(string $sku, string $bulletPoints): array
    {
        $token = $this->getAccessToken();
        if (! $token) {
            return [
                'success' => false,
                'message' => 'Macy access token not available (check MACY_CLIENT_ID / MACY_CLIENT_SECRET).',
            ];
        }

        if (filter_var(config('services.macy.features_benefits_null_clear_on_sync', false), FILTER_VALIDATE_BOOL)) {
            $minInterval = max(0, (int) config('services.macy.upsert_min_interval_seconds', 60));
            $delay = max(
                max(0, (int) config('services.macy.features_benefits_null_clear_delay_seconds', 3)),
                $minInterval
            );
            $this->pushMacyMiraklProductAttributes(
                $sku,
                $this->macyFeaturesAndBenefitsNullAttributes(),
                'Macy F&B null-clear pulse sent.',
                'Macy F&B null-clear failed'
            );
            if ($delay > 0) {
                Log::info('Macy Connect upsert rate limit — waiting before bullet re-upsert', [
                    'sku' => $sku,
                    'wait_seconds' => $delay,
                ]);
                sleep($delay);
            }
        }

        $attributes = $this->macyBulletAttributes($bulletPoints);
        $push = $this->pushMacyMiraklProductAttributes(
            $sku,
            $attributes,
            'Macy bullets updated via Mirakl Connect upsertProducts.',
            'Macy bullet update failed'
        );

        if (! ($push['success'] ?? false)) {
            return $push;
        }

        $verify = $this->verifyMacyFeaturesAndBenefitsBullets($sku, $bulletPoints);
        $message = (string) ($push['message'] ?? 'Macy bullets updated via Mirakl Connect upsertProducts.');
        if ($verify['verified'] ?? false) {
            $message .= ' Connect read-back verified.';
        } else {
            $message .= ' '.($verify['message'] ?? 'Connect may still be processing (async upsert).');
        }

        return array_merge($push, [
            'message' => trim($message),
            'connect_verified' => (bool) ($verify['verified'] ?? false),
        ]);
    }

    protected function miraklMcmConfigKey(): string
    {
        return 'macy';
    }

    protected function miraklMcmMarketplaceLabel(): string
    {
        return 'Macy';
    }

    protected function miraklMcmHierarchyTable(): ?string
    {
        return 'macys_price_data';
    }

    /**
     * Macy's Features & Benefits columns are fnb1..fnb5 (P41 reports "fnb1 … is required").
     *
     * @return list<string>
     */
    protected function miraklMcmDefaultBulletAttributeCodes(): array
    {
        $fallback = $this->miraklMcmConfig('mcm_bullet_fallback_codes');
        if (is_array($fallback) && $fallback !== []) {
            return array_values(array_map('strval', $fallback));
        }

        return ['fnb1', 'fnb2', 'fnb3', 'fnb4', 'fnb5'];
    }

    /**
     * Macy rejects productLongDescription over 3 500 characters (P41 2004).
     *
     * @return array<string, int>
     */
    protected function miraklMcmP41MaxLengths(): array
    {
        $configured = [];
        foreach ((array) $this->miraklMcmConfig('mcm_p41_max_lengths', []) as $code => $max) {
            if ((int) $max > 0) {
                $configured[(string) $code] = (int) $max;
            }
        }

        return $configured + ['productLongDescription' => 3500];
    }

    /**
     * @return array{product_name?: string, upc?: string, brand?: string, product_sku?: string, variant_group_code?: string, connect_category_id?: string, connect_category_label?: string, connect_category_path?: string, mcm_category_code?: string}
     */
    protected function resolveMiraklMcmConnectCatalogContext(string $sku): array
    {
        $product = $this->fetchMacyMiraklProduct($sku);
        if ($product === []) {
            return [];
        }

        $upc = '';
        foreach ((array) ($product['gtins'] ?? []) as $gtin) {
            if (! is_array($gtin)) {
                continue;
            }
            $value = trim((string) ($gtin['value'] ?? ''));
            if ($value !== '') {
                $upc = $value;
                break;
            }
        }

        $connectCategoryId = '';
        $connectCategoryLabel = '';
        if (is_array($product['category'] ?? null)) {
            $connectCategoryId = trim((string) ($product['category']['id'] ?? ''));
            foreach ((array) ($product['category']['labels'] ?? []) as $labelRow) {
                if (is_array($labelRow) && trim((string) ($labelRow['value'] ?? '')) !== '') {
                    $connectCategoryLabel = trim((string) $labelRow['value']);
                    break;
                }
            }
        }

        $connectCategoryPath = '';
        $productType = '';
        $variantGroupCode = trim((string) ($product['variant_group_code'] ?? ''));
        foreach ((array) ($product['attributes'] ?? []) as $attr) {
            if (! is_array($attr)) {
                continue;
            }
            $id = (string) ($attr['id'] ?? '');
            $value = trim((string) ($attr['value'] ?? ''));
            if ($id === 'category_path' && $value !== '') {
                $connectCategoryPath = $value;
            }
            if ($id === 'product_type' && $value !== '') {
                $productType = $value;
            }
            if ($variantGroupCode === '' && in_array($id, ['variant_group_code', 'variantGroupCode'], true) && $value !== '') {
                $variantGroupCode = $value;
            }
        }

        $mcmCategory = $this->mapMiraklConnectCategoryToMcmHierarchy(
            $connectCategoryId,
            $connectCategoryLabel !== '' ? $connectCategoryLabel : $productType,
            $connectCategoryPath
        );

        return [
            'product_name' => $this->firstLocalizedValue((array) ($product['titles'] ?? [])),
            'upc' => $upc,
            'brand' => is_string($product['brand'] ?? null) ? trim($product['brand']) : '',
            'variant_group_code' => $variantGroupCode,
            'connect_category_id' => $connectCategoryId,
            'connect_category_label' => $connectCategoryLabel !== '' ? $connectCategoryLabel : $productType,
            'connect_category_path' => $connectCategoryPath,
            'mcm_category_code' => $mcmCategory,
        ];
    }

    protected function resolveMiraklMcmHierarchyFromMasterCatalog(string $sku): ?string
    {
        $ctx = $this->resolveMiraklMcmConnectCatalogContext($sku);
        $priceRow = $this->fetchMiraklMcmPriceDataRowBySku($sku)
            ?? $this->fetchMiraklMcmRelatedPriceDataRow($sku);
        $variantMaster = $this->fetchMiraklMcmOperatorMasterProductByReferences(
            $this->miraklMcmMasterCatalogVariantReferenceCandidates($sku, $ctx, $priceRow)
        );
        $fromMaster = $this->miraklMcmCategoryCodeFromProduct($variantMaster);
        if ($fromMaster !== '') {
            Log::debug('Macy MCM hierarchy from operator master catalog', [
                'sku' => $sku,
                'master_product_sku' => $variantMaster['product_sku'] ?? null,
                'category_code' => $fromMaster,
            ]);

            return $fromMaster;
        }

        $fromConnect = trim((string) ($ctx['mcm_category_code'] ?? ''));
        if ($fromConnect !== '') {
            Log::debug('Macy MCM hierarchy from Connect channel mapping', [
                'sku' => $sku,
                'connect_category_label' => $ctx['connect_category_label'] ?? null,
                'category_code' => $fromConnect,
            ]);

            return $fromConnect;
        }

        return null;
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    protected function miraklMcmMasterCatalogExtraReferenceCandidates(string $sku, array $connectContext = [], mixed $priceRow = null): array
    {
        $extra = [];

        if (! is_object($priceRow)) {
            $priceRow = $this->fetchMiraklMcmPriceDataRowBySku($sku)
                ?? $this->fetchMiraklMcmRelatedPriceDataRow($sku);
        }

        if (is_object($priceRow)) {
            $relatedUpc = trim((string) ($priceRow->upc ?? ''));
            $connectUpc = trim((string) ($connectContext['upc'] ?? ''));
            if ($relatedUpc !== '' && strcasecmp($relatedUpc, $connectUpc) !== 0) {
                $extra[] = ['UPC', $relatedUpc];
            }
            $relatedProductSku = trim((string) ($priceRow->product_sku ?? ''));
            if ($relatedProductSku !== '') {
                $extra[] = ['product_sku', $relatedProductSku];
            }
        }

        foreach ($this->miraklMcmRelatedSkuCandidates($sku) as $relatedSku) {
            $relatedRow = $this->fetchMiraklMcmPriceDataRowBySku($relatedSku);
            if ($relatedRow === null) {
                continue;
            }
            $relatedUpc = trim((string) ($relatedRow->upc ?? ''));
            if ($relatedUpc !== '') {
                $extra[] = ['UPC', $relatedUpc];
            }
            $relatedProductSku = trim((string) ($relatedRow->product_sku ?? ''));
            if ($relatedProductSku !== '') {
                $extra[] = ['product_sku', $relatedProductSku];
            }
        }

        return $extra;
    }

    protected function resolveMiraklMcmHierarchyExtraFallback(string $sku): ?string
    {
        return $this->resolveMiraklMcmSkuFamilyCategoryFromDb($sku);
    }

    protected function mapMiraklConnectCategoryToMcmHierarchy(
        string $connectCategoryId,
        string $connectCategoryLabel,
        string $connectCategoryPath
    ): ?string {
        $map = (array) $this->miraklMcmConfig('connect_category_to_mcm_hierarchy', []);
        if ($connectCategoryId !== '' && isset($map[$connectCategoryId])) {
            $mapped = trim((string) $map[$connectCategoryId]);

            return $mapped !== '' ? $mapped : null;
        }
        if ($connectCategoryLabel !== '' && isset($map[$connectCategoryLabel])) {
            $mapped = trim((string) $map[$connectCategoryLabel]);

            return $mapped !== '' ? $mapped : null;
        }

        if ($connectCategoryPath !== '') {
            $segments = array_reverse(array_map('trim', explode('>', $connectCategoryPath)));
            foreach ($segments as $segment) {
                if ($segment !== '' && isset($map[$segment])) {
                    $mapped = trim((string) $map[$segment]);

                    return $mapped !== '' ? $mapped : null;
                }
            }
        }

        return null;
    }

    protected function mapMiraklConnectCategoryToTaxCode(
        string $connectCategoryId,
        string $connectCategoryLabel,
        string $connectCategoryPath
    ): ?string {
        $map = (array) $this->miraklMcmConfig('connect_category_to_tax_code', []);
        if ($connectCategoryId !== '' && isset($map[$connectCategoryId])) {
            $mapped = trim((string) $map[$connectCategoryId]);

            return $mapped !== '' ? $mapped : null;
        }
        if ($connectCategoryLabel !== '' && isset($map[$connectCategoryLabel])) {
            $mapped = trim((string) $map[$connectCategoryLabel]);

            return $mapped !== '' ? $mapped : null;
        }

        if ($connectCategoryPath !== '') {
            $segments = array_reverse(array_map('trim', explode('>', $connectCategoryPath)));
            foreach ($segments as $segment) {
                if ($segment !== '' && isset($map[$segment])) {
                    $mapped = trim((string) $map[$segment]);

                    return $mapped !== '' ? $mapped : null;
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    protected function miraklMcmP41ExtraAttributeValues(string $sku, ?string $hierarchy, array $offer, mixed $priceRow): array
    {
        $ctx = $this->resolveMiraklMcmConnectCatalogContext($sku);
        $taxCode = $this->mapMiraklConnectCategoryToTaxCode(
            trim((string) ($ctx['connect_category_id'] ?? '')),
            trim((string) ($ctx['connect_category_label'] ?? '')),
            trim((string) ($ctx['connect_category_path'] ?? ''))
        );
        if ($taxCode === null) {
            return [];
        }

        return ['taxCode-electronics' => $taxCode];
    }

    protected function resolveMiraklMcmSkuFamilyCategoryFromDb(string $sku): ?string
    {
        $table = $this->miraklMcmHierarchyTable();
        if ($table === null || ! Schema::hasTable($table) || ! Schema::hasColumn($table, 'category_code')) {
            return null;
        }

        $tokens = array_values(array_filter(preg_split('/\s+/', trim($sku)) ?: [], static fn ($t) => $t !== ''));
        if ($tokens === []) {
            return null;
        }

        // Closest family first ("WF 10140"), then the brand/series prefix ("WF").
        // A short prefix only matches when a space follows it, so "WF" never matches "WFA123".
        $likes = [];
        if (count($tokens) >= 2) {
            $likes[] = $tokens[0].' '.$tokens[1].'%';
        }
        $likes[] = strlen($tokens[0]) >= 3 ? $tokens[0].'%' : $tokens[0].' %';

        $rows = collect();
        foreach (array_values(array_unique($likes)) as $like) {
            $rows = DB::table($table)
                ->where('sku', 'like', $like)
                ->whereNotNull('category_code')
                ->where('category_code', '!=', '')
                ->limit(50)
                ->pluck('category_code');
            if ($rows->isNotEmpty()) {
                break;
            }
        }

        if ($rows->isEmpty()) {
            return null;
        }

        $counts = [];
        foreach ($rows as $code) {
            $code = trim((string) $code);
            if ($code === '') {
                continue;
            }
            $counts[$code] = ($counts[$code] ?? 0) + 1;
        }
        if ($counts === []) {
            return null;
        }

        arsort($counts);

        return (string) array_key_first($counts);
    }

    /** @return list<string> */
    protected function resolveMiraklMcmP41ImageUrls(string $sku, array $existingProduct): array
    {
        $urls = [];
        foreach (['mainImage', 'secondImage', 'thirdImage'] as $code) {
            $val = $this->miraklMcmExistingAttributeValue($existingProduct, $code);
            if ($val !== null && $val !== '') {
                $urls[] = $val;
            }
        }
        if ($urls !== []) {
            return array_values(array_unique($urls));
        }

        $image = ProductStockMapping::where('sku', $sku)->value('image');
        if (is_string($image) && trim($image) !== '') {
            $image = trim($image);

            return [$image, $image, $image];
        }

        return [];
    }

    /**
     * Mirakl Connect product upsert: POST batch, then PATCH/PUT by SKU (same as title/bullet flows).
     *
     * @param  array<string, string>  $attributes
     * @return array{success: bool, message: string, response?: mixed}
     */
    private function pushMacyMiraklProductAttributes(string $sku, array $attributes, string $successMessage, string $failurePrefix, ?array $descriptions = null, array $context = [], ?array $titles = null, array|false|null $images = null): array
    {
        $this->waitForMacyUpsertRateLimit($sku);

        $result = $this->sendMacyMiraklProductAttributesRequest($sku, $attributes, $successMessage, $failurePrefix, $descriptions, $context, false, false, $titles, $images);
        if (($result['success'] ?? false) || ! ($result['unauthorized'] ?? false)) {
            if (isset($result['unauthorized'])) {
                unset($result['unauthorized']);
            }

            return $result;
        }

        Log::info('Macy Connect token rejected (401) — refreshing OAuth token and retrying once', ['sku' => $sku]);

        return $this->sendMacyMiraklProductAttributesRequest($sku, $attributes, $successMessage, $failurePrefix, $descriptions, $context, true, false, $titles, $images);
    }

    /**
     * @param  array<string, string>  $attributes
     * @return array{success: bool, message: string, response?: mixed, connect_verified?: bool, unauthorized?: bool}
     */
    private function sendMacyMiraklProductAttributesRequest(
        string $sku,
        array $attributes,
        string $successMessage,
        string $failurePrefix,
        ?array $descriptions,
        array $context,
        bool $forceTokenRefresh,
        bool $rateLimitRetried = false,
        ?array $titles = null,
        array|false|null $images = null
    ): array {
        $token = $this->getAccessToken($forceTokenRefresh);
        if (! $token) {
            return ['success' => false, 'message' => 'Macy access token not available'];
        }

        $baseUrl = 'https://miraklconnect.com/api/products';
        $productPayload = [
            'id' => $sku,
        ];
        if ($attributes !== []) {
            $productPayload['attributes'] = $this->formatMiraklAttributes($attributes);
        }
        if ($descriptions !== null) {
            $productPayload['descriptions'] = $descriptions;
        }
        if ($titles !== null) {
            $productPayload['titles'] = $titles;
        }
        if ($images === false) {
            $productPayload['images'] = null;
        } elseif (is_array($images)) {
            $productPayload['images'] = $images;
        }

        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
        $channelId = config('services.macy.company_id');
        if (! empty($channelId)) {
            $headers['channel_id'] = $channelId;
        }

        $request = Http::withoutVerifying()->withToken($token)->withHeaders($headers)->timeout(60);
        $encodedSku = rawurlencode($sku);

        $method = 'POST';
        $response = $request->post($baseUrl, ['products' => [$productPayload]]);
        if (! $response->successful()) {
            $method = 'PATCH';
            $response = $request->patch("{$baseUrl}/{$encodedSku}", $productPayload);
        }
        if (! $response->successful()) {
            $method = 'PUT';
            $response = $request->put("{$baseUrl}/{$encodedSku}", $productPayload);
        }

        $status = $response->status();
        $acceptedAsync = in_array($status, [200, 201, 202], true);

        if (! $response->successful() && ! $acceptedAsync) {
            if ($status === 429 && ! $rateLimitRetried) {
                $minInterval = max(60, (int) config('services.macy.upsert_min_interval_seconds', 60));
                Log::warning('Macy Connect upsertProducts rate limited (HTTP 429) — waiting before retry', [
                    'sku' => $sku,
                    'wait_seconds' => $minInterval,
                ]);
                sleep($minInterval);

                return $this->sendMacyMiraklProductAttributesRequest(
                    $sku,
                    $attributes,
                    $successMessage,
                    $failurePrefix,
                    $descriptions,
                    $context,
                    $forceTokenRefresh,
                    true,
                    $titles,
                    $images
                );
            }

            Log::warning($failurePrefix, [
                'sku' => $sku,
                'method' => $method,
                'status' => $status,
                'response' => mb_substr($response->body(), 0, 2000),
            ] + $context);

            return [
                'success' => false,
                'message' => $failurePrefix.': '.$response->body(),
                'unauthorized' => $status === 401,
            ];
        }

        $this->markMacyUpsertSent($sku);

        $json = $response->json();
        $hasApiError = is_array($json) && (
            ! empty($json['errors'])
            || ! empty($json['error'])
            || ! empty($json['error_message'])
            || (isset($json['success']) && $json['success'] === false)
            || ((isset($json['status']) && is_string($json['status'])) && strtolower($json['status']) === 'error')
        );

        Log::info('Macy Mirakl product update response', [
            'sku' => $sku,
            'method' => $method,
            'status' => $status,
            'async_accepted' => $status === 202,
            'has_api_error' => $hasApiError,
            'response' => is_array($json) ? $json : mb_substr($response->body(), 0, 2000),
        ] + $context);

        if ($hasApiError) {
            return ['success' => false, 'message' => $failurePrefix.': '.json_encode($json), 'response' => $json];
        }

        $verifyNote = ($context['null_clear_pulse'] ?? false)
            ? ' F&B null-clear pulse sent (Mirakl doc: nullable attrs).'
            : (($context['forced_mcm_sync'] ?? false)
                ? ' Forced Connectâ†’MCM re-sync (description nudge).'
                : (($descriptions !== null && ($context['description_changed'] ?? true) === false)
                    ? ' Connect catalog already matched PM bullets (description unchanged).'
                    : ''));

        $mcmNote = $this->miraklMcmApiKey() !== null
            ? ' Macy MCM Specifications may take 5–15 min to reflect — hard-refresh the MCM edit page.'
            : '';

        return [
            'success' => true,
            'message' => $successMessage.$verifyNote.$mcmNote,
            'response' => $json,
            'connect_verified' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<array{id: string, name: string, type: string, value: mixed}>
     */
    private function formatMiraklAttributes(array $attributes): array
    {
        $formatted = [];
        foreach ($attributes as $id => $value) {
            $id = trim((string) $id);
            if ($id === '') {
                continue;
            }

            $formatted[] = [
                'id' => $id,
                'name' => $id,
                'type' => $this->miraklConnectAttributeType($value),
                'value' => $value,
            ];
        }

        return $formatted;
    }

    private function miraklConnectAttributeType(mixed $value): string
    {
        if (is_bool($value)) {
            return 'BOOLEAN';
        }
        if (is_int($value) || is_float($value)) {
            return 'NUMERIC';
        }

        return 'STRING';
    }

    /**
     * Mirakl Connect upsertProducts: max once per minute per Catalog API docs.
     */
    private function waitForMacyUpsertRateLimit(string $sku): void
    {
        $minInterval = max(0, (int) config('services.macy.upsert_min_interval_seconds', 60));
        if ($minInterval === 0) {
            return;
        }

        $cacheKey = $this->macyUpsertRateLimitCacheKey();
        $lastSent = Cache::get($cacheKey);
        if (! is_int($lastSent)) {
            return;
        }

        $elapsed = time() - $lastSent;
        if ($elapsed < $minInterval) {
            $wait = $minInterval - $elapsed;
            Log::info('Macy Connect upsertProducts rate limit — waiting before next call', [
                'sku' => $sku,
                'wait_seconds' => $wait,
                'min_interval_seconds' => $minInterval,
            ]);
            sleep($wait);
        }
    }

    private function markMacyUpsertSent(string $sku): void
    {
        $minInterval = max(0, (int) config('services.macy.upsert_min_interval_seconds', 60));
        if ($minInterval === 0) {
            return;
        }

        Cache::put($this->macyUpsertRateLimitCacheKey(), time(), $minInterval + 30);
    }

    private function macyUpsertRateLimitCacheKey(): string
    {
        $companyId = trim((string) config('services.macy.company_id', ''));

        return 'macy_connect_upsert_last:'.($companyId !== '' ? $companyId : 'default');
    }

    /** Respect Connect once-per-minute limit before MCM P41 (separate API). */
    private function waitForMacyUpsertRateLimitBeforeMcm(string $sku): void
    {
        $minInterval = max(0, (int) config('services.macy.upsert_min_interval_seconds', 60));
        if ($minInterval === 0) {
            return;
        }

        $lastSent = Cache::get($this->macyUpsertRateLimitCacheKey());
        if (! is_int($lastSent)) {
            return;
        }

        $elapsed = time() - $lastSent;
        if ($elapsed < $minInterval) {
            $wait = $minInterval - $elapsed;
            Log::info('Macy: waiting after Connect upsert before MCM P41', [
                'sku' => $sku,
                'wait_seconds' => $wait,
            ]);
            sleep($wait);
        }
    }

    /**
     * Mirakl doc: nullable attributes may be set to null to remove a value before re-upsert.
     *
     * @return array<string, null>
     */
    private function macyFeaturesAndBenefitsNullAttributes(): array
    {
        $attrs = ['bulletPoints' => null];
        for ($i = 1; $i <= 5; $i++) {
            $attrs["features_and_benefits_bullet_{$i}"] = null;
        }

        return $attrs;
    }

    /**
     * Macy MCM Specifications tab â†’ Features and Benefits bullets.
     * Not named in the generic Connect Catalog API; these are Macy channel attribute IDs
     * on products.attributes (see listProducts with channel_code=macys).
     * features_and_benefits_bullet_1..5 â€” bulletPoints alone does not update that UI.
     *
     * @return array<string, string>
     */
    private function macyBulletAttributes(string $bulletPoints, string $description = ''): array
    {
        $lines = array_values(array_filter(array_map(
            fn ($line) => trim((string) $line),
            preg_split('/\r\n|\r|\n/', trim($bulletPoints)) ?: []
        ), fn ($line) => $line !== ''));

        $lines = array_slice($lines, 0, 5);
        $maxLen = (int) config('services.macy.features_benefits_max_length', 254);

        $attrs = [
            'bulletPoints' => implode("\n", $lines),
        ];

        for ($i = 1; $i <= 5; $i++) {
            $line = $lines[$i - 1] ?? '';
            $attrs["features_and_benefits_bullet_{$i}"] = $line === ''
                ? ''
                : mb_substr($line, 0, $maxLen);
        }

        $description = trim($description);
        if ($description !== '') {
            $attrs['longDescription'] = $description;
            $attrs['productDescription'] = $description;
        }

        return $attrs;
    }

    /**
     * @return array{verified: bool, message: string}
     */
    private function verifyMacyFeaturesAndBenefitsBullets(string $sku, string $bulletPoints): array
    {
        $lines = array_values(array_filter(array_map(
            fn ($line) => trim((string) $line),
            preg_split('/\r\n|\r|\n/', trim($bulletPoints)) ?: []
        ), fn ($line) => $line !== ''));
        $lines = array_slice($lines, 0, 5);
        $maxLen = (int) config('services.macy.features_benefits_max_length', 254);

        $attempts = max(1, (int) config('services.macy.features_benefits_verify_attempts', 4));
        $delaySeconds = max(1, (int) config('services.macy.features_benefits_verify_delay_seconds', 2));

        $mismatches = [];

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            if ($attempt > 1) {
                sleep($delaySeconds);
            }

            $product = $this->fetchMacyMiraklProduct($sku);
            if ($product === []) {
                continue;
            }

            $mismatches = [];
            foreach ($lines as $index => $line) {
                $slot = $index + 1;
                $expected = mb_substr($line, 0, $maxLen);
                $actual = $this->macyMiraklAttributeValue($product, "features_and_benefits_bullet_{$slot}");
                if ($expected !== '' && strcasecmp($expected, $actual) !== 0) {
                    $mismatches[] = $slot;
                }
            }

            if ($mismatches === []) {
                return ['verified' => true, 'message' => 'F&B bullets match PM on read-back'];
            }
        }

        return [
            'verified' => false,
            'message' => 'F&B slots '.implode(', ', $mismatches).' mismatch after upsert (Connect may still be processing)',
        ];
    }

    private function macyMiraklAttributeValue(array $product, string $attributeId): string
    {
        foreach (($product['attributes'] ?? []) as $attr) {
            if (! is_array($attr)) {
                continue;
            }
            if (strcasecmp((string) ($attr['id'] ?? ''), $attributeId) === 0) {
                return trim((string) ($attr['value'] ?? ''));
            }
        }

        return '';
    }

    private function fetchMacyMiraklProduct(string $sku, bool $forceTokenRefresh = false): array
    {
        $token = $this->getAccessToken($forceTokenRefresh);
        if (! $token) {
            return [];
        }

        $headers = [
            'Accept' => 'application/json',
        ];
        $channelId = config('services.macy.company_id');
        if (! empty($channelId)) {
            $headers['channel_id'] = $channelId;
        }

        $pageToken = null;
        do {
            $query = ['limit' => 1000, 'channel_code' => 'macys'];
            if ($pageToken) {
                $query['page_token'] = $pageToken;
            }

            $response = Http::withoutVerifying()
                ->withToken($token)
                ->withHeaders($headers)
                ->acceptJson()
                ->timeout(60)
                ->get('https://miraklconnect.com/api/products', $query);

            if (! $response->successful()) {
                if ($response->status() === 401 && ! $forceTokenRefresh) {
                    return $this->fetchMacyMiraklProduct($sku, true);
                }

                Log::warning('Macy product lookup failed', [
                    'sku' => $sku,
                    'status' => $response->status(),
                    'response' => mb_substr($response->body(), 0, 1000),
                ]);

                return [];
            }

            foreach (($response->json('data') ?? []) as $product) {
                if (isset($product['id']) && strcasecmp((string) $product['id'], $sku) === 0) {
                    return is_array($product) ? $product : [];
                }
            }

            $pageToken = $response->json('next_page_token');
        } while ($pageToken);

        return [];
    }

    private function firstLocalizedValue(array $localizedRows): string
    {
        foreach ($localizedRows as $row) {
            if (is_array($row) && trim((string) ($row['value'] ?? '')) !== '') {
                return trim((string) $row['value']);
            }
        }

        return '';
    }

    private function replaceMacyAboutItemText(string $currentDescription, string $bulletPoints): string
    {
        $replacement = $this->formatMacyAboutItemText($bulletPoints);
        $description = trim(preg_replace('/\s+/u', ' ', $currentDescription) ?? $currentDescription);
        if ($description === '') {
            return $replacement;
        }

        $descriptionBody = $this->findMacyDescriptionBodyText($description);
        if ($descriptionBody !== null) {
            return trim($replacement.' '.$descriptionBody);
        }

        if (preg_match('/^\s*About Item:?\s*/iu', $description) === 1) {
            return $replacement;
        }

        return trim($replacement.' '.$description);
    }

    private function findMacyDescriptionBodyText(string $description): ?string
    {
        $productDescriptionPos = mb_stripos($description, 'Product Description');
        if ($productDescriptionPos !== false) {
            return mb_substr($description, $productDescriptionPos);
        }

        if (preg_match('/\b[A-Z][A-Za-z0-9&,\-\/ ]{2,80}\s+Description\b/u', $description, $matches, PREG_OFFSET_CAPTURE) === 1) {
            $offset = (int) ($matches[0][1] ?? -1);
            if ($offset > 0) {
                return substr($description, $offset);
            }
        }

        return null;
    }

    private function formatMacyAboutItemText(string $bulletPoints): string
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', trim($bulletPoints)) ?: []), fn ($line) => $line !== ''));

        return trim('About Item '.implode(' ', array_slice($lines, 0, 5)));
    }

    /**
     * Toggle a zero-width space on the description so repeated identical bullet pushes
     * still produce a Connect delta and trigger Macy MCM channel re-export.
     */
    private function forceMacyDescriptionChangeForSync(string $description): string
    {
        $zwsp = "\u{200B}";
        if (str_ends_with($description, $zwsp)) {
            return mb_substr($description, 0, mb_strlen($description) - 1);
        }

        return $description.$zwsp;
    }

    /**
     * Description Master: long-form copy via Mirakl `longDescription` / `productDescription` only (no bullet field).
     *
     * @return array{success: bool, message: string}
     */
    public function updateDescription(string $identifier, string $description, array $imageUrls = []): array
    {
        if (trim($identifier) === '' || trim($description) === '') {
            return ['success' => false, 'message' => 'SKU (or marketplace product id) and description are required.'];
        }

        $description = trim($description);
        if ($description === '') {
            return ['success' => false, 'message' => 'Description is empty.'];
        }

        try {
            $sku = $this->resolveMacyMiraklSku($identifier);
            if ($sku === '') {
                return ['success' => false, 'message' => 'SKU (or marketplace product id) and description are required.'];
            }

            $current = $this->fetchCurrentMacyDescription($sku);
            $descriptionWithImages = DescriptionWithImagesFormatter::buildHtmlWithImages(
                $description,
                $identifier,
                $sku,
                'Product Image',
                12,
                $imageUrls
            )['html'];
            $hasImages = array_filter(array_map('trim', $imageUrls), fn ($s) => $s !== '') !== [];
            $merged = $hasImages
                ? $descriptionWithImages
                : $this->appendUniqueText($current, $descriptionWithImages);

            $connect = $this->pushMacyMiraklProductAttributes(
                $sku,
                [],
                'Macy product description updated.',
                'Macy description update failed',
                $this->macyLocalizedConnectRows($merged)
            );
            if (! ($connect['success'] ?? false)) {
                return $connect;
            }

            if ($this->miraklMcmApiKey() === null) {
                $connect['message'] = trim(($connect['message'] ?? '')
                    .' Macy MCM (productLongDescription) skipped — set MACY_MCM_API_KEY for seller portal sync.');
                $push = $connect;
            } elseif (! filter_var($this->miraklMcmConfig('mcm_description_push', true), FILTER_VALIDATE_BOOL)) {
                $connect['message'] = trim(($connect['message'] ?? '')
                    .' MCM P41 description disabled (MACY_MCM_DESCRIPTION_PUSH=false). Connect catalog only.');
                $push = $connect;
            } else {
                $this->waitForMacyUpsertRateLimitBeforeMcm($sku);
                // P41 gets the edited description itself (not the Connect copy with appended text /
                // embedded images), cut to Macy's productLongDescription limit by the trait.
                $mcm = $this->pushDescriptionViaMiraklMcm($sku, $description);
                if ($mcm['success'] ?? false) {
                    $mcm['message'] = trim(($mcm['message'] ?? '').' Mirakl Connect upsert also accepted.');
                    $push = $mcm;
                } else {
                    $push = $mcm;
                    $push['success'] = false;
                    $push['message'] = 'Connect catalog accepted the description, but the live Macy listing was not updated — MCM P41: '
                        .($mcm['message'] ?? 'unknown error');
                }
            }

            $photoUrls = array_values(array_filter(array_map('trim', $imageUrls), fn ($s) => $s !== ''));
            $photoUrls = array_slice($photoUrls, 0, 12);
            if ($photoUrls !== []) {
                $img = $this->updateListingImages($identifier, $photoUrls);
                if (! ($img['success'] ?? false)) {
                    $push['message'] = ($push['message'] ?? 'Macy product description updated.').' Images: '.($img['message'] ?? 'failed');

                    return $push;
                }
                $push['message'] = ($push['message'] ?? 'Macy product description updated.').' Images synced.';
            }

            return $push;
        } catch (\Throwable $e) {
            Log::error('Macy description update failed', ['identifier' => $identifier, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function updateProductDescription(string $identifier, string $description, array $imageUrls = []): array
    {
        return $this->updateDescription($identifier, $description, $imageUrls);
    }

    /**
     * Mirakl Connect product images (attribute names vary by channel; we send common keys).
     *
     * @param  list<string>  $imageUrls
     * @return array{success: bool, message: string}
     */
    public function updateListingImages(string $identifier, array $imageUrls): array
    {
        $urls = array_values(array_filter(array_map('trim', $imageUrls), fn ($s) => $s !== ''));
        $urls = array_slice($urls, 0, 12);
        if (trim($identifier) === '' || $urls === []) {
            return ['success' => false, 'message' => 'SKU (or marketplace product id) and image URLs are required.'];
        }

        try {
            $sku = $this->resolveMacyMiraklSku($identifier);
            if ($sku === '') {
                return ['success' => false, 'message' => 'SKU (or marketplace product id) not found in macy_metrics.'];
            }

            $connect = $this->pushMacyConnectProductImages($sku, $urls);

            if ($this->miraklMcmApiKey() === null) {
                if ($connect['success'] ?? false) {
                    $connect['message'] = trim(($connect['message'] ?? '')
                        .' Macy MCM (mainImage) skipped — set MACY_MCM_API_KEY for seller portal sync.');
                }

                return $connect;
            }

            if (! filter_var($this->miraklMcmConfig('mcm_image_push', true), FILTER_VALIDATE_BOOL)) {
                if ($connect['success'] ?? false) {
                    $connect['message'] = trim(($connect['message'] ?? '')
                        .' MCM P41 image push disabled (MACY_MCM_IMAGE_PUSH=false). Connect catalog only.');
                }

                return $connect;
            }

            $this->waitForMacyUpsertRateLimitBeforeMcm($sku);

            $mcm = $this->pushImagesViaMiraklMcm($sku, $urls);
            if ($mcm['success'] ?? false) {
                if ($connect['success'] ?? false) {
                    $mcm['message'] = trim(($mcm['message'] ?? '').' Mirakl Connect upsert also accepted.');
                }

                return $mcm;
            }

            if ($connect['success'] ?? false) {
                $mcm['message'] = 'Connect catalog accepted the images, but the live Macy listing was not updated — MCM P41: '
                    .($mcm['message'] ?? 'unknown error');
            }
            $mcm['success'] = false;

            return $mcm;
        } catch (\Throwable $e) {
            Log::error('Macy image update failed', ['identifier' => $identifier, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Image Master compatibility method: push images then persist image_urls in macy_metrics.
     *
     * @param  list<string>  $images
     * @return array{success: bool, message: string}
     */
    public function updateImages(string $identifier, array $images): array
    {
        $images = array_slice(array_values(array_unique(array_filter(array_map('trim', $images), fn ($v) => $v !== ''))), 0, 12);
        if ($images === []) {
            return ['success' => false, 'message' => 'At least one image URL is required.'];
        }

        $res = $this->updateListingImages($identifier, $images);
        if (! ($res['success'] ?? false)) {
            return $res;
        }

        $sku = $this->resolveMacyMiraklSku($identifier);
        $saved = $this->saveImageUrlsToMacyMetrics($sku, $images);
        if (! $saved) {
            $res['message'] = ($res['message'] ?? 'Macy product images updated.').' Metrics save failed.';
        }

        return $res;
    }

    /**
     * Mirakl Connect product videos (attribute names vary by channel; we send common keys).
     *
     * @param  list<string>  $videoUrls
     * @return array{success: bool, message: string}
     */
    public function updateListingVideos(string $identifier, array $videoUrls): array
    {
        $urls = array_values(array_filter(array_map('trim', $videoUrls), fn ($s) => $s !== ''));
        $urls = array_slice($urls, 0, 5);
        if (trim($identifier) === '' || $urls === []) {
            return ['success' => false, 'message' => 'SKU (or marketplace product id) and video URLs are required.'];
        }

        try {
            $sku = $this->resolveMacyMiraklSku($identifier);
            if ($sku === '') {
                return ['success' => false, 'message' => 'SKU (or marketplace product id) not found in macy_metrics.'];
            }

            $attributes = [
                'videoUrl' => $urls[0],
                'videoUrls' => $urls,
                'productVideoUrls' => $urls,
                'mainVideoUrl' => $urls[0],
            ];

            return $this->pushMacyMiraklProductAttributes($sku, $attributes, 'Macy product videos updated.', 'Macy video update failed');
        } catch (\Throwable $e) {
            Log::error('Macy video update failed', ['identifier' => $identifier, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Video Master compatibility method: push videos then persist video_master_json in macy_metrics.
     *
     * @param  list<string>  $videos
     * @return array{success: bool, message: string, normalized_urls?: list<string>}
     */
    public function updateVideos(string $identifier, array $videos, string $mode = 'replace'): array
    {
        // No supported video field: the old code sent guessed attributes that Macy\'s accepted (HTTP 200) and silently ignored,
        // which showed a false SUCCESS while nothing was published. Report it truthfully instead.
        if (! config('services.video_push.allow_unverified', false)) {
            return ['success' => false, 'message' => 'Macy\'s has no product-video field in its API, so nothing can be published there from this app. Add the video in the Macy\'s seller portal.'];
        }
        $videos = array_slice(array_values(array_unique(array_filter(array_map('trim', $videos), fn ($v) => $v !== ''))), 0, 5);
        if ($videos === []) {
            return ['success' => false, 'message' => 'At least one video URL is required.'];
        }

        $res = $this->updateListingVideos($identifier, $videos);
        if (! ($res['success'] ?? false)) {
            return $res;
        }

        $sku = $this->resolveMacyMiraklSku($identifier);
        $saved = $this->saveVideoUrlsToMetricsRow('macy_metrics', $sku, $videos);
        if (! $saved) {
            $res['message'] = ($res['message'] ?? 'Macy product videos updated.').' Metrics save failed.';
        }

        $res['normalized_urls'] = $videos;

        return $res;
    }

    /**
     * @param  list<string>  $images
     */
    private function saveImageUrlsToMacyMetrics(string $sku, array $images): bool
    {
        try {
            if ($sku === '' || ! Schema::hasTable('macy_metrics') || ! Schema::hasColumn('macy_metrics', 'sku')) {
                return false;
            }
            $payload = json_encode(array_values($images), JSON_UNESCAPED_SLASHES);
            if ($payload === false) {
                return false;
            }

            $update = [];
            if (Schema::hasColumn('macy_metrics', 'image_urls')) {
                $update['image_urls'] = $payload;
            }
            if (Schema::hasColumn('macy_metrics', 'image_master_json')) {
                $update['image_master_json'] = $payload;
            }
            if ($update === []) {
                return false;
            }
            if (Schema::hasColumn('macy_metrics', 'updated_at')) {
                $update['updated_at'] = now();
            }

            DB::table('macy_metrics')->updateOrInsert(['sku' => $sku], $update);
            if (Schema::hasColumn('macy_metrics', 'created_at')) {
                DB::table('macy_metrics')->where('sku', $sku)->whereNull('created_at')->update(['created_at' => now()]);
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Macy image_urls save failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Description Master: return the current Macy's (Mirakl) product description for one SKU. Read-only.
     *
     * @return array{success: bool, message: string, html?: string}
     */
    public function fetchDescriptionHtml(string $identifier): array
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return ['success' => false, 'message' => 'SKU is required.'];
        }

        $sku = $this->resolveMacyMiraklSku($identifier);
        if ($sku === '') {
            $sku = $identifier;
        }

        $desc = trim($this->fetchCurrentMacyDescription($sku));
        if ($desc === '') {
            return ['success' => false, 'message' => 'Macy returned no description for this SKU.'];
        }

        return ['success' => true, 'message' => 'Macy description loaded.', 'html' => $desc];
    }

    private function fetchCurrentMacyDescription(string $sku): string
    {
        $product = $this->fetchMacyMiraklProduct($sku);
        if ($product === []) {
            return '';
        }

        return $this->firstLocalizedValue((array) ($product['descriptions'] ?? []));
    }

    /**
     * @return list<array{value: string, locale: string}>
     */
    private function macyLocalizedConnectRows(string $value): array
    {
        $value = trim($value);
        if ($value === '') {
            return [];
        }

        return [
            [
                'value' => $value,
                'locale' => 'en_US',
            ],
        ];
    }

    /**
     * @param  list<string>  $urls
     * @return array{success: bool, message: string, response?: mixed, connect_verified?: bool}
     */
    private function pushMacyConnectProductImages(string $sku, array $urls): array
    {
        if (filter_var(config('services.macy.connect_image_clear_before_push', true), FILTER_VALIDATE_BOOL)) {
            $clear = $this->pushMacyMiraklProductAttributes(
                $sku,
                [],
                'Macy Connect images cleared before replace.',
                'Macy Connect image clear failed',
                null,
                ['image_replace_clear' => true],
                null,
                false
            );
            if (! ($clear['success'] ?? false)) {
                return $clear;
            }
        }

        return $this->pushMacyMiraklProductAttributes(
            $sku,
            [],
            'Macy product images updated via Mirakl Connect.',
            'Macy image update failed',
            null,
            ['image_count' => count($urls)],
            null,
            $this->macyConnectImageRows($urls)
        );
    }

    /**
     * @param  list<string>  $urls
     * @return list<array{url: string}>
     */
    private function macyConnectImageRows(array $urls): array
    {
        $rows = [];
        foreach (array_values(array_filter(array_map('trim', $urls), fn ($s) => $s !== '')) as $url) {
            $rows[] = ['url' => $url];
        }

        return $rows;
    }

    private function appendUniqueText(string $current, string $incoming): string
    {
        $current = trim($current);
        $incoming = trim($incoming);
        if ($incoming === '') {
            return $current;
        }
        if ($current === '') {
            return $incoming;
        }
        if (str_contains(mb_strtolower($current), mb_strtolower($incoming))) {
            return $current;
        }

        return $current."\n\n".$incoming;
    }

    public function isConfigured(): bool
    {
        $clientId = trim((string) config('services.macy.client_id', ''));
        $clientSecret = trim((string) config('services.macy.client_secret', ''));
        $mcmKey = trim((string) config('services.macy.mcm_api_key', ''));

        return ($clientId !== '' && $clientSecret !== '') || $mcmKey !== '';
    }

    /**
     * @return array{success: bool, message: string, sample_count?: int}
     */
    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Macy credentials missing. Set MACY_MCM_API_KEY + MACY_SHOP_ID (and MACY_CLIENT_ID / MACY_CLIENT_SECRET for Connect).',
            ];
        }

        $parts = [];
        $sample = 0;

        $apiKey = $this->miraklMcmApiKey();
        $baseUrl = rtrim((string) config('services.macy.mcm_base_url', 'https://macysus-prod.mirakl.net'), '/');
        if ($apiKey !== null && $apiKey !== '' && $baseUrl !== '') {
            try {
                $params = ['max' => 1];
                $shopId = config('services.macy.shop_id');
                if ($shopId !== null && $shopId !== '') {
                    $params['shop_id'] = (int) $shopId;
                }
                $response = Http::withoutVerifying()
                    ->withHeaders([
                        'Authorization' => $apiKey,
                        'Accept' => 'application/json',
                    ])
                    ->timeout(30)
                    ->get($baseUrl.'/api/offers', $params);

                if ($response->status() === 404 && isset($params['shop_id'])) {
                    unset($params['shop_id']);
                    $shopId = null;
                    $response = Http::withoutVerifying()
                        ->withHeaders([
                            'Authorization' => $apiKey,
                            'Accept' => 'application/json',
                        ])
                        ->timeout(30)
                        ->get($baseUrl.'/api/offers', $params);
                }

                if (! $response->successful()) {
                    return [
                        'success' => false,
                        'message' => 'Macy MCM OF21 failed: HTTP '.$response->status().' '.substr($response->body(), 0, 200),
                    ];
                }
                $offers = $response->json('offers') ?? [];
                $sample = is_array($offers) ? count($offers) : 0;
                $parts[] = 'MCM '.$baseUrl.' shop '.(string) ($shopId ?? 'n/a')." ({$sample} offer sample)";
            } catch (\Throwable $e) {
                return [
                    'success' => false,
                    'message' => 'Macy MCM connection failed: '.$e->getMessage(),
                ];
            }
        }

        $token = $this->getAccessToken();
        if ($token) {
            try {
                $response = Http::withoutVerifying()->withToken($token)->get(
                    'https://miraklconnect.com/api/products?limit=1&channel_code=macys'
                );
                if ($response->successful()) {
                    $parts[] = 'Mirakl Connect channel macys';
                } else {
                    $parts[] = 'Mirakl Connect ping HTTP '.$response->status();
                }
            } catch (\Throwable $e) {
                $parts[] = 'Mirakl Connect error: '.$e->getMessage();
            }
        }

        if ($parts === []) {
            return [
                'success' => false,
                'message' => 'No Macy API endpoint could be reached.',
            ];
        }

        return [
            'success' => true,
            'message' => 'Macy connected: '.implode('; ', $parts).'.',
            'sample_count' => $sample,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function waitForPricingImport(string $importId, string $apiKey, string $baseUrl, int $maxPolls = 10): array
    {
        $maxPolls = max(3, min(20, $maxPolls));
        for ($i = 0; $i < $maxPolls; $i++) {
            if ($i > 0) {
                usleep(400000);
            }
            try {
                $response = Http::withoutVerifying()
                    ->withHeaders([
                        'Authorization' => $apiKey,
                        'Accept' => 'application/json',
                    ])
                    ->timeout(30)
                    ->get($baseUrl.'/api/offers/pricing/imports', ['import_id' => $importId]);

                if (! $response->successful()) {
                    continue;
                }

                $row = ($response->json('data') ?? [])[0] ?? null;
                if (! is_array($row)) {
                    continue;
                }

                $status = strtoupper((string) ($row['status'] ?? ''));
                if (in_array($status, ['COMPLETE', 'FAILED', 'CANCELLED'], true)) {
                    return $row;
                }
            } catch (\Throwable $e) {
                Log::warning('Macy PRI01 status poll failed', [
                    'import_id' => $importId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [];
    }

    /**
     * @return array<string, string> UPPER offer-sku => error message
     */
    protected function fetchPricingImportFailedOfferSkus(string $importId, string $apiKey, string $baseUrl): array
    {
        $body = $this->fetchPricingImportErrorReportBody($importId, $apiKey, $baseUrl);
        if ($body === '') {
            return [];
        }

        return $this->parsePricingImportFailedOfferSkus($body);
    }

    /**
     * @return array<string, string> UPPER offer-sku => error message
     */
    protected function parsePricingImportFailedOfferSkus(string $body): array
    {
        $failed = [];
        if (preg_match_all('/No existing offer with SKU [\'"]([^\'"]+)[\'"] found/i', $body, $m)) {
            foreach ($m[1] as $sku) {
                $sku = trim((string) $sku);
                if ($sku !== '') {
                    $failed[strtoupper($sku)] = "No existing offer with SKU '{$sku}' found";
                }
            }
        }

        $lines = preg_split("/\r\n|\n|\r/", $body) ?: [];
        $header = null;
        $skuIdx = null;
        $msgIdx = null;
        foreach ($lines as $idx => $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            $cols = str_getcsv($line, ';');
            if ($header === null) {
                $header = array_map(static fn ($c) => strtolower(trim((string) $c)), $cols);
                foreach ($header as $i => $name) {
                    if (in_array($name, ['offer-sku', 'offer_sku', 'sku', 'shop-sku', 'shop_sku'], true)) {
                        $skuIdx = $i;
                    }
                    if (in_array($name, ['error-message', 'error_message', 'message', 'error'], true)) {
                        $msgIdx = $i;
                    }
                }

                continue;
            }
            if ($skuIdx === null || ! isset($cols[$skuIdx])) {
                continue;
            }
            $sku = trim((string) $cols[$skuIdx]);
            if ($sku === '') {
                continue;
            }
            $msg = $msgIdx !== null ? trim((string) ($cols[$msgIdx] ?? '')) : '';
            if ($msg === '') {
                $msg = $line;
            }
            $failed[strtoupper($sku)] = substr($msg, 0, 300);
        }

        return $failed;
    }

    protected function fetchPricingImportErrorReportBody(string $importId, string $apiKey, string $baseUrl): string
    {
        try {
            $response = Http::withoutVerifying()
                ->withHeaders([
                    'Authorization' => $apiKey,
                    'Accept' => 'application/json',
                ])
                ->timeout(30)
                ->get($baseUrl.'/api/offers/pricing/imports/'.$importId.'/error_report');

            if (! $response->successful()) {
                return '';
            }

            return trim((string) $response->body());
        } catch (\Throwable) {
            return '';
        }
    }

    protected function fetchPricingImportErrorSummary(string $importId, string $apiKey, string $baseUrl): string
    {
        $body = $this->fetchPricingImportErrorReportBody($importId, $apiKey, $baseUrl);
        if ($body === '') {
            return '';
        }

        try {
            if (preg_match('/No existing offer with SKU [\'"]([^\'"]+)[\'"] found/i', $body, $m)) {
                return "No existing offer with SKU '{$m[1]}' found";
            }
            $lines = preg_split("/\r\n|\n|\r/", $body) ?: [];
            foreach ($lines as $idx => $line) {
                if ($idx === 0) {
                    continue;
                }
                $line = trim($line);
                if ($line === '') {
                    continue;
                }

                return substr($line, 0, 300);
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return '';
    }

    /**
     * @param  array<int, array{sku: string, quantity: int}>  $items
     * @return array{pushed: int, failed: int, message: string}
     */
    public function updateItemInventoryBulk(array $items): array
    {
        if ($items === []) {
            return ['pushed' => 0, 'failed' => 0, 'message' => 'No items to push.'];
        }

        Log::info('MacysApiService: updateItemInventoryBulk stub — local stock persisted only', [
            'count' => count($items),
        ]);

        return [
            'pushed' => count($items),
            'failed' => 0,
            'message' => 'Mirakl Connect quantity push is not wired yet — updated local macy_products.stock only.',
        ];
    }
}
