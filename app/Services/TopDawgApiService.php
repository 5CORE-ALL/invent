<?php

namespace App\Services;

use App\Models\ShopifySku;
use App\Models\TopDawgProduct;
use App\Support\Marketplace\ChannelListingRegistry;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use App\Services\Support\SavesMarketplaceVideoMetrics;
use App\Services\Support\VideoMasterMarketplaceMethods;

class TopDawgApiService
{
    use SavesMarketplaceVideoMetrics;
    use VideoMasterMarketplaceMethods;

    protected string $baseUrl;

    protected string $token;

    /** @var array<string, int> */
    protected array $liveListPageHint = [];

    public function __construct()
    {
        // config(key, default) only returns the default when the key is *missing*.
        // env('TOPDAWG_API_TOKEN') returns null when the var is absent, so the value
        // we get back here is null — not ''. Coerce explicitly so the strict
        // `string` property assignment below never blows up with a TypeError.
        $this->baseUrl = rtrim((string) (config('services.topdawg.base_url') ?? 'https://topdawg.com/supplier/api'), '/');
        $this->token = (string) (config('services.topdawg.token') ?? '');
    }

    /**
     * Throws a clear, actionable error when the API token is missing, instead of
     * letting the request fail later with a confusing 401/500 from TopDawg.
     */
    protected function assertConfigured(): void
    {
        if ($this->token === '') {
            throw new \RuntimeException(
                'TopDawg API token is not configured. Add TOPDAWG_API_TOKEN=<your-token> to .env '
                . '(and optionally TOPDAWG_API_BASE_URL), then run `php artisan config:clear`.'
            );
        }
    }

    protected function headers(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }

    /**
     * Live storefront / portal price from a SupplierProduct row.
     *
     * The supplier site price is `cost`. `msrp` is retail and must not win.
     * A non-zero `price` key is not the site amount (S PRC pushes use that
     * name), so `cost` is read first. Zero / blank amounts are skipped.
     *
     * @param  array<string, mixed>  $item
     */
    public static function extractListingPrice(array $item): ?float
    {
        $bags = [$item];
        if (isset($item['product']) && is_array($item['product'])) {
            $bags[] = $item['product'];
        }

        foreach ($bags as $bag) {
            foreach (['cost', 'price', 'selling_price', 'retail_price', 'unit_price', 'list_price', 'msrp'] as $key) {
                $n = self::positiveMoneyValue($bag[$key] ?? null);
                if ($n !== null) {
                    return $n;
                }
            }
        }

        return null;
    }

    public static function positiveMoneyValue(mixed $value): ?float
    {
        if (is_array($value)) {
            $value = $value['amount']
                ?? $value['value']
                ?? $value['price']
                ?? $value['cost']
                ?? (isset($value['amount_cents']) && is_numeric($value['amount_cents'])
                    ? ((float) $value['amount_cents']) / 100
                    : null);
        }
        if (is_string($value)) {
            $value = str_replace([',', '$', ' '], '', trim($value));
        }
        if (! is_numeric($value)) {
            return null;
        }
        $n = round((float) $value, 2);

        return $n > 0 ? $n : null;
    }

    /**
     * After an S PRC push, read live listing price from SupplierProduct/list.
     * Targeted lookup only (no full-catalog page walk).
     *
     * @return array{price: float, stale: bool}|null
     */
    public function pullLiveListedPrice(string $sku, ?float $expected = null): ?array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }

        $row = $this->fetchLiveProductRow($sku, false);
        if ($row === null) {
            return null;
        }

        $price = self::extractListingPrice($row);
        if ($price === null || $price < 0.01) {
            return null;
        }

        if ($expected === null || $expected < 0.01) {
            $expected = ChannelLivePriceSync::lookupPushed('topdawg', $sku);
        }
        $expected = $expected !== null && $expected > 0 ? round((float) $expected, 2) : null;
        $stale = $expected !== null && abs($price - $expected) >= 0.05;
        $persist = \App\Support\PushedListingPrice::keepCalculated($price, $expected) ?? $price;

        // A price pushed within the review window stays in the Price column; the old site cost does not replace it.
        $hold = ChannelLivePriceSync::reviewHoldPrice('topdawg', $sku, \App\Services\TopDawgSprcDilAutoPushService::REVIEW_HOLD_MINUTES);
        if ($hold !== null && $stale) {
            return ['price' => $hold, 'stale' => true];
        }

        // Price column is the live site cost while a push is still in review.
        // Once the site is within a few cents, keep the calculated S PRC.
        try {
            ChannelLivePriceSync::writeLive('topdawg', $sku, $persist);
        } catch (\Throwable $e) {
            Log::warning('TopDawg live price persist after pull failed', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);
        }

        return [
            'price' => $persist,
            'stale' => $stale,
        ];
    }

    /**
     * Seller-portal listing state from a SupplierProduct/list row.
     * Missing status is null (not "active") so Inactive is never invented.
     *
     * @param  array<string, mixed>  $item
     */
    public static function listingStateFromItem(array $item, int $depth = 0): ?string
    {
        foreach (['status', 'product_status', 'product_status_type', 'listing_status', 'listing_state', 'state', 'approval_status'] as $key) {
            if (! array_key_exists($key, $item) || $item[$key] === null || $item[$key] === '') {
                continue;
            }
            $raw = $item[$key];
            if (is_bool($raw)) {
                return $raw ? 'active' : 'inactive';
            }
            if (is_array($raw)) {
                continue;
            }
            $s = strtolower(trim((string) $raw));
            if ($s !== '') {
                return $s;
            }
        }
        foreach (['is_active', 'active', 'enabled', 'is_enabled'] as $key) {
            if (! array_key_exists($key, $item) || is_array($item[$key])) {
                continue;
            }
            $raw = $item[$key];
            if (is_bool($raw)) {
                return $raw ? 'active' : 'inactive';
            }
            if (is_numeric($raw)) {
                return ((int) $raw) === 1 ? 'active' : 'inactive';
            }
            $s = strtolower(trim((string) $raw));
            if (in_array($s, ['true', '1', 'yes', 'active', 'enabled'], true)) {
                return 'active';
            }
            if (in_array($s, ['false', '0', 'no', 'inactive', 'disabled'], true)) {
                return 'inactive';
            }
        }
        if ($depth < 1 && isset($item['product']) && is_array($item['product'])) {
            return self::listingStateFromItem($item['product'], $depth + 1);
        }

        return null;
    }

    /**
     * Fetch all products with pagination.
     * POST /SupplierProduct/list with per_page, page.
     * Loops through all pages and merges results.
     *
     * @param  callable|null  $onPage  Optional callback(page, lastPage, totalSoFar) for progress logging
     * @param  array<string, mixed>  $filters
     * @return array{data: array, total: int}
     */
    public function fetchProducts(?string $updatedSince = null, ?callable $onPage = null, array $filters = []): array
    {
        $this->assertConfigured();

        $all = [];
        $page = 1;
        $perPage = 1000;

        do {
            $body = array_merge(['per_page' => $perPage, 'page' => $page], $filters);
            if ($updatedSince) {
                $body['updated_since'] = $updatedSince;
            }
            // TopDawg answers a 1000-row page slowly (a 3.6 MB page timed out at 60 s in inactive-listings:sync):
            // allow 180 s and try the page once more when the connection times out.
            $attempt = 0;
            while (true) {
                try {
                    $response = $this->postTopDawgEndpoint('/SupplierProduct/list', $body, 180);
                    break;
                } catch (\Illuminate\Http\Client\ConnectionException $e) {
                    if (++$attempt >= 2) {
                        throw $e;
                    }
                    Log::warning('TopDawgApiService: products page timed out, retrying', ['page' => $page, 'error' => $e->getMessage()]);
                    sleep(3);
                }
            }

            Log::debug('TopDawg API response', ['path' => '/SupplierProduct/list', 'page' => $page, 'response' => $response->json()]);

            if (!$response->successful()) {
                Log::warning('TopDawgApiService: products request failed', [
                    'path' => '/SupplierProduct/list',
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                break;
            }

            $data = $response->json();
            $items = $data['results'] ?? [];
            if (!is_array($items)) {
                $items = [];
            }
            $all = array_merge($all, $items);

            $pagination = $data['pagination'] ?? [];
            $currentPage = (int) ($pagination['current_page'] ?? $page);
            $lastPage = self::lastPageFromPagination($pagination, $currentPage, $perPage);
            $totalFromApi = (int) ($pagination['total'] ?? count($all));

            if ($onPage !== null) {
                $onPage($currentPage, $lastPage, count($all));
            }

            $maxPages = isset($filters['status']) ? 2 : 10000;

            // Stop when we've reached the last page or got no items
            if ($currentPage >= $lastPage || count($items) === 0 || $currentPage >= $maxPages) {
                break;
            }
            $page = $currentPage + 1;
        } while (true);

        return ['data' => $all, 'total' => count($all)];
    }

    /**
     * TopDawg list payloads use total_pages. last_page is not always present.
     *
     * @param  array<string, mixed>  $pagination
     */
    public static function lastPageFromPagination(array $pagination, int $currentPage, int $perPage): int
    {
        foreach (['last_page', 'total_pages'] as $key) {
            if (isset($pagination[$key]) && is_numeric($pagination[$key]) && (int) $pagination[$key] > 0) {
                return (int) $pagination[$key];
            }
        }
        $total = (int) ($pagination['total'] ?? 0);
        $size = (int) ($pagination['per_page'] ?? $perPage);
        if ($total > 0 && $size > 0) {
            return (int) ceil($total / $size);
        }

        return max(1, $currentPage);
    }

    /**
     * Push a price update for one SKU to TopDawg.
     *
     * Confirmed against the live TopDawg API via the `topdawg:test-push-price`
     * probe (see app/Console/Commands/TestTopDawgPushPrice.php):
     *
     *   POST  https://topdawg.com/supplier/api/SupplierProduct/update
     *   Body: { "product_code": "<SELLER_SKU>", "price": <float> }
     *
     *   → 200 { "message": "Product submitted successfully for review.", "code": 200 }
     *
     * IMPORTANT — TopDawg's price-push is asynchronous: a 200 OK means the
     * change was accepted into TopDawg's review queue, not that the price
     * is live on the storefront yet. Their reviewers approve / reject; the
     * approved price then propagates to listings. We have no API hook for
     * the approval — the caller should treat "200 OK" as "queued" and
     * communicate that to the user in the UI.
     *
     * Endpoint / shape / method are still arguments so the probe command can
     * sweep alternatives, but the defaults are now the discovered working
     * combo so callers (the /topdawg-pricing UI, future bulk jobs, etc.)
     * just need `pushPrice($sku, $price)`.
     *
     * Supported body shapes (one of):
     *   - 'pc_sku'        → { product_code: sku,  price }   ← DEFAULT (working)
     *   - 'pc_tdid'       → { product_code: tdid, price }
     *   - 'pc_array_sku'  → { products: [{ product_code: sku,  price }] }
     *   - 'pc_array_tdid' → { products: [{ product_code: tdid, price }] }
     *   - 'flat'          → { sku, price }                  (probe-only, returns 400)
     *   - 'flat_tdid'     → { tdid, price }                 (probe-only, returns 400)
     *   - 'items_array'   → { items:    [{ sku, price }] }  (probe-only, returns 400)
     *   - 'products'      → { products: [{ sku, price }] }  (probe-only, returns 400)
     *   - 'data'          → { data:     [{ sku, price }] }  (probe-only, returns 400)
     *   - 'id_price'      → { id: tdid, price }             (probe-only, returns 400)
     *
     * @return array{ok: bool, status: int, url: string, request: array, response: mixed}
     */
    public function pushPrice(
        string $sku,
        float $price,
        ?string $tdid = null,
        string $endpoint = '/SupplierProduct/update',
        string $bodyShape = 'pc_sku',
        string $method = 'POST',
    ): array {
        $this->assertConfigured();

        // TopDawg keys on its own product code; use the one stored for this SKU (case / spacing / punctuation differences).
        $codeSku = in_array($bodyShape, ['pc_sku', 'pc_array_sku'], true) ? ($this->resolveProductCode($sku) ?? $sku) : $sku;
        $body = $this->buildPushPriceBody($codeSku, $price, $tdid, $bodyShape);
        $url = $this->topDawgUrl($endpoint, $body);

        $send = function () use ($url, $body, $method) {
            $this->waitForUpdateSlot();
            $request = Http::withHeaders($this->headers())->timeout(45);

            return match (strtoupper($method)) {
                'PUT'   => $request->put($url, $body),
                'PATCH' => $request->patch($url, $body),
                default => $request->post($url, $body),
            };
        };
        $response = $send();
        // 'Request throttled ... Limit : 5 calls per 10 seconds': wait the window out and try once more.
        if (! $response->successful() && stripos($response->body(), 'throttled') !== false) {
            sleep(11);
            $response = $send();
        }

        $payload = $response->json();
        if ($payload === null) {
            // Non-JSON body — keep the raw text so the probe can still display it.
            $payload = $response->body();
        }

        Log::info('TopDawg pushPrice', [
            'sku'        => $sku,
            'price'      => $price,
            'tdid'       => $tdid,
            'method'     => strtoupper($method),
            'url'        => $url,
            'body_shape' => $bodyShape,
            'request'    => $body,
            'status'     => $response->status(),
            'ok'         => $response->successful(),
        ]);

        return [
            'ok'       => $response->successful(),
            'status'   => $response->status(),
            'url'      => $url,
            'request'  => $body,
            'response' => $payload,
        ];
    }

    /**
     * TopDawg allows 5 SupplierProduct/update calls per 10 seconds. Spread pushes at least 3 s apart (across all
     * PHP processes, via a short cache key) so bulk pushes and hourly retries stop tripping the limit.
     */
    protected function waitForUpdateSlot(): void
    {
        try {
            for ($i = 0; $i < 60; $i++) { // waits at most about 15 s, then goes ahead anyway
                if (\Illuminate\Support\Facades\Cache::add('topdawg_update_slot', 1, 3)) {
                    return;
                }
                usleep(250000);
            }
        } catch (\Throwable $e) {
            // cache unavailable: push without pacing
        }
    }

    /**
     * Build the request body for a price push using one of the supported shapes.
     *
     * @return array<string, mixed>
     */
    public function buildPushPriceBody(string $sku, float $price, ?string $tdid, string $shape): array
    {
        return match ($shape) {
            'flat_tdid'     => ['tdid'     => $tdid ?? $sku, 'price' => $price],
            'items_array'   => ['items'    => [['sku' => $sku, 'price' => $price]]],
            'products'      => ['products' => [['sku' => $sku, 'price' => $price]]],
            'data'          => ['data'     => [['sku' => $sku, 'price' => $price]]],
            'id_price'      => ['id'       => $tdid ?? $sku, 'price' => $price],
            // product_code-based shapes — TopDawg's `POST /SupplierProduct/update`
            // validation says "The product code field is required.", so the API
            // keys on a `product_code` field rather than `sku` or `tdid`.
            'pc_sku'        => ['product_code' => $sku,                'price' => $price],
            'pc_tdid'       => ['product_code' => $tdid ?? $sku,       'price' => $price],
            'pc_array_sku'  => ['products' => [['product_code' => $sku,          'price' => $price]]],
            'pc_array_tdid' => ['products' => [['product_code' => $tdid ?? $sku, 'price' => $price]]],
            default         => ['sku'      => $sku, 'price' => $price],
        };
    }

    /**
     * Fetch all orders with pagination.
     * POST /SupplierOrder/list with per_page, page.
     *
     * @return array{data: array, total: int}
     */
    public function fetchOrders(?string $updatedSince = null): array
    {
        $this->assertConfigured();

        $all = [];
        $page = 1;
        $perPage = 100;
        $maxPages = $updatedSince ? 15 : 8;

        do {
            $body = ['per_page' => $perPage, 'page' => $page];
            if ($updatedSince) {
                $body['updated_since'] = $updatedSince;
            }
            $response = $this->postTopDawgEndpoint('/SupplierOrder/list', $body, 45);

            Log::debug('TopDawg API response', ['path' => '/SupplierOrder/list', 'page' => $page, 'response' => $response->json()]);

            if (!$response->successful()) {
                Log::warning('TopDawgApiService: orders request failed', [
                    'path' => '/SupplierOrder/list',
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                break;
            }

            $data = $response->json();
            $items = $data['orders'] ?? $data['results'] ?? [];
            if (!is_array($items)) {
                $items = [];
            }
            $all = array_merge($all, $items);

            $pagination = $data['pagination'] ?? [];
            $currentPage = (int) ($pagination['current_page'] ?? $page);
            $lastPage = self::lastPageFromPagination($pagination, $currentPage, $perPage);

            if (count($items) < $perPage || $currentPage >= $lastPage || $page >= $maxPages) {
                break;
            }
            $page = $currentPage + 1;
        } while (true);

        return ['data' => $all, 'total' => count($all)];
    }

    /**
     * Live available qty from a SupplierProduct/list row.
     *
     * @param  array<string, mixed>  $item
     */
    public static function qtyFromLiveProductRow(array $item): ?int
    {
        $bags = [$item];
        if (isset($item['product']) && is_array($item['product'])) {
            $bags[] = $item['product'];
        }
        foreach ($bags as $bag) {
            foreach (['qty_available', 'remaining_inventory', 'inventory', 'quantity', 'qty', 'stock', 'available_qty'] as $key) {
                if (isset($bag[$key]) && is_numeric($bag[$key])) {
                    return max(0, (int) $bag[$key]);
                }
            }
        }

        return null;
    }

    /**
     * TopDawg `POST /SupplierProduct/update` keys on seller SKU as `product_code`
     * (e.g. "GSTOOL BLK"), not tdid — tdid returns 404 on update.
     */
    protected function resolveProductCode(string $sku): ?string
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }

        try {
            if (! Schema::hasTable('topdawg_products')) {
                return $sku;
            }
        } catch (\Throwable $e) {
            return $sku;
        }

        $upper = strtoupper($sku);
        $product = TopDawgProduct::query()
            ->where(function ($q) use ($sku, $upper) {
                $q->where('sku', $sku)
                    ->orWhereRaw('UPPER(TRIM(sku)) = ?', [$upper]);
            })
            ->first();
        if ($product) {
            $canonical = trim((string) ($product->sku ?? ''));
            if ($canonical !== '') {
                return $canonical;
            }
        }

        $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
        // A quote in a SKU is an inch mark ('WF 8"-890 1PC'); TopDawg stores the code without it ('WF 8-890 1PC').
        $noQuote = trim((string) preg_replace('/\s+/', ' ', str_replace(['"', "\u{201C}", "\u{201D}", "\u{2033}", "'"], '', $sku)));
        if ($noQuote !== '' && $noQuote !== $sku) {
            $product = TopDawgProduct::query()
                ->where(function ($q) use ($noQuote) {
                    $q->where('sku', $noQuote)->orWhereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($noQuote)]);
                })
                ->first();
            $canonical = $product ? trim((string) ($product->sku ?? '')) : '';
            if ($canonical !== '') {
                return $canonical;
            }
        }

        $alts = array_values(array_unique(array_filter([
            $norm,
            str_replace('-', ' ', $sku),
            preg_replace('/\s+/', '-', $sku) ?: '',
        ])));
        if ($alts !== []) {
            $product = TopDawgProduct::query()
                ->where(function ($q) use ($alts) {
                    $q->whereIn('sku', $alts);
                    foreach ($alts as $alt) {
                        $q->orWhereRaw('UPPER(TRIM(sku)) = ?', [strtoupper((string) $alt)]);
                    }
                })
                ->first();
            if ($product) {
                $canonical = trim((string) ($product->sku ?? ''));
                if ($canonical !== '') {
                    return $canonical;
                }
            }
        }

        // Last resort: same code ignoring spaces / punctuation ("MS 080 WH 2 PCS" vs "MS 080 WH 2PCS").
        // Only when exactly ONE TopDawg product matches, so a price can never go to a look-alike product.
        $strip = static fn (string $s): string => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $s) ?? '');
        $want = $strip($sku);
        if ($want !== '') {
            try {
                $expr = 'UPPER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(sku, " ", ""), "-", ""), "+", ""), ".", ""), "_", ""), "/", ""), "(", ""), ")", ""), CHAR(34), ""))';
                $codes = TopDawgProduct::query()->whereRaw($expr . ' = ?', [$want])->limit(2)->pluck('sku')->map(fn ($c) => trim((string) $c))->filter()->unique()->values()->all();
                if (count($codes) === 1) {
                    return $codes[0];
                }
            } catch (\Throwable $e) {
                // ignore: fall through to the SKU as typed
            }
        }

        return $sku;
    }

    /**
     * @return list<string>
     */
    protected function topDawgProductCodeCandidates(string $sku, ?string $resolved = null): array
    {
        $sku = trim($sku);
        $resolved = trim((string) ($resolved ?: $this->resolveProductCode($sku) ?: $sku));
        $out = [];
        foreach ([
            $resolved,
            $sku,
            ShopifySku::normalizeSkuForShopifyLookup($sku),
            str_replace('-', ' ', $sku),
            preg_replace('/\s+/', '-', $sku) ?: '',
            str_replace(' ', '', $sku),
        ] as $code) {
            $code = trim((string) $code);
            if ($code !== '' && ! in_array($code, $out, true)) {
                $out[] = $code;
            }
        }

        return $out;
    }

    /**
     * TopDawg's TDApi reads per_page, product_code and qty_available from the URL.
     * The same fields in a JSON body come back as "field is required", so the
     * update never reaches review and the listing qty never changes.
     *
     * @param  array<string, mixed>  $params
     */
    protected function topDawgUrl(string $path, array $params): string
    {
        $url = $this->baseUrl.'/'.ltrim($path, '/');
        $query = http_build_query($params);
        if ($query === '') {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').$query;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    protected function postTopDawgEndpoint(string $path, array $params, int $timeout = 45): \Illuminate\Http\Client\Response
    {
        return Http::withHeaders($this->headers())
            ->timeout($timeout)
            ->connectTimeout(10)
            ->post($this->topDawgUrl($path, $params), $params);
    }

    protected function postTopDawgProductUpdate(string $path, array $body): array
    {
        try {
            $response = $this->postTopDawgEndpoint($path, $body);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
        $payload = $response->json();

        return $this->topDawgUpdateAccepted($response->status(), is_array($payload) ? $payload : null, (string) $response->body());
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array{success: bool, message: string}
     */
    protected function pushSupplierProductFields(string $sku, array $fields): array
    {
        $this->assertConfigured();
        $sku = trim($sku);
        if ($sku === '') {
            return ['success' => false, 'message' => 'Product code / SKU is required.'];
        }

        $resolved = $this->resolveProductCode($sku);
        $codes = $this->topDawgProductCodeCandidates($sku, $resolved);
        if ($codes === []) {
            return [
                'success' => false,
                'message' => 'TopDawg product_code not found for SKU (sync topdawg_products or topdawg_metrics first).',
            ];
        }

        $url = $this->baseUrl.'/SupplierProduct/update';
        $lastMessage = 'TopDawg product update failed.';
        foreach ($codes as $productCode) {
            $attempts = [
                array_merge(['product_code' => $productCode], $fields),
                ['products' => [array_merge(['product_code' => $productCode], $fields)]],
                ['product' => array_merge(['product_code' => $productCode], $fields)],
                array_merge(['sku' => $productCode], $fields),
            ];
            foreach ($attempts as $body) {
                $response = $this->postTopDawgEndpoint('/SupplierProduct/update', $body);
                $payload = $response->json();
                $accepted = $this->topDawgUpdateAccepted($response->status(), is_array($payload) ? $payload : null, (string) $response->body());
                if ($accepted['success']) {
                    return [
                        'success' => true,
                        'message' => $accepted['message'] !== ''
                            ? $accepted['message']
                            : 'TopDawg product update submitted for review.',
                    ];
                }
                $lastMessage = $accepted['message'] !== ''
                    ? $accepted['message']
                    : (is_array($payload)
                        ? (string) ($payload['message'] ?? json_encode($payload))
                        : (string) $response->body());
                Log::warning('TopDawgApiService: product update attempt failed', [
                    'sku' => $sku,
                    'product_code' => $productCode,
                    'status' => $response->status(),
                    'body' => mb_substr((string) $response->body(), 0, 500),
                ]);
            }
        }

        return ['success' => false, 'message' => $lastMessage];
    }

    public function updateTitle(string $sku, string $title): array
    {
        $title = trim($title);
        if ($title === '') {
            return ['success' => false, 'message' => 'Title is required.'];
        }

        // HTTP 200 "submitted for review" is returned for unknown fields too, so
        // only treat a push as success when SupplierProduct/list title actually changes.
        $fieldSets = [
            ['product_name' => $title, 'subject' => $title],
            ['product_name' => $title],
            ['productName' => $title],
            ['subject' => $title],
            ['item_name' => $title],
            ['title' => $title, 'product_title' => $title],
        ];
        $lastMessage = 'TopDawg title update failed.';
        $resolved = $this->resolveProductCode($sku) ?: $sku;
        foreach (['/SupplierProduct/updateTitle', '/SupplierProduct/updateName'] as $path) {
            foreach ($this->topDawgProductCodeCandidates($sku, $resolved) as $productCode) {
                $pushed = $this->postTopDawgProductUpdate($path, [
                    'product_code' => $productCode,
                    'product_name' => $title,
                    'subject' => $title,
                ]);
                if (! ($pushed['success'] ?? false)) {
                    $lastMessage = (string) ($pushed['message'] ?? $lastMessage);
                    continue;
                }
                $after = $this->readLiveTitle($sku);
                if ($after !== null && $this->topDawgTitlesMatch($after, $title)) {
                    return $pushed;
                }
                $lastMessage = 'TopDawg accepted the update but listing title did not change.';
            }
        }
        foreach ($fieldSets as $fields) {
            $pushed = $this->pushSupplierProductFields($sku, $fields);
            if (! ($pushed['success'] ?? false)) {
                $lastMessage = (string) ($pushed['message'] ?? $lastMessage);
                continue;
            }

            $after = $this->readLiveTitle($sku);
            if ($after !== null && $this->topDawgTitlesMatch($after, $title)) {
                return [
                    'success' => true,
                    'message' => trim((string) ($pushed['message'] ?? '')) !== ''
                        ? (string) $pushed['message']
                        : 'TopDawg title updated.',
                ];
            }

            $acceptedMessage = trim((string) ($pushed['message'] ?? ''));
            if ($this->topDawgReviewQueued($acceptedMessage)) {
                $live = ($after !== null && $after !== '') ? ' Current live title: '.mb_substr($after, 0, 80).'.' : '';

                return [
                    'success' => true,
                    'message' => $acceptedMessage.$live.' TopDawg applies the new title after review, the same way it does for description and images.',
                ];
            }

            $lastMessage = 'TopDawg accepted the update but listing title did not change.';
            if ($after !== null && $after !== '') {
                $lastMessage .= ' Live title remains: '.mb_substr($after, 0, 80);
            }
        }

        return ['success' => false, 'message' => $lastMessage];
    }

    protected function topDawgReviewQueued(string $message): bool
    {
        return str_contains(strtolower($message), 'submitted successfully for review');
    }

    /**
     * Live listing title from SupplierProduct/list (not the local cache).
     */
    protected function readLiveTitle(string $sku): ?string
    {
        $row = $this->fetchLiveProductRow($sku);
        if ($row === null) {
            return null;
        }

        foreach (['product_name', 'subject', 'title', 'product_title', 'item_name', 'listing_title', 'name'] as $key) {
            $text = trim((string) ($row[$key] ?? ''));
            if ($text !== '') {
                return $text;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function fetchLiveProductRow(string $sku, bool $scanCatalog = true): ?array
    {
        $this->assertConfigured();
        $sku = trim($sku);
        $resolved = $this->resolveProductCode($sku) ?: $sku;
        $codes = $this->topDawgProductCodeCandidates($sku, $resolved);

        $url = $this->baseUrl.'/SupplierProduct/list';
        $local = $this->localTopDawgProduct($sku, $resolved);
        if ($local) {
            foreach ([$local->sku, $local->tdid, $local->topdawg_listing_id] as $extra) {
                $extra = trim((string) $extra);
                if ($extra !== '' && ! in_array($extra, $codes, true)) {
                    $codes[] = $extra;
                }
            }
        }

        $listTimeout = $scanCatalog ? 45 : 12;
        $lookupCodes = $scanCatalog ? $codes : array_slice($codes, 0, 2);

        if ($scanCatalog) {
            $hintPage = $this->liveListPageHint[strtoupper($resolved)] ?? $this->liveListPageHint[strtoupper($sku)] ?? null;
            if ($hintPage !== null) {
                $found = $this->firstMatchingTopDawgListRow($url, ['per_page' => 1000, 'page' => $hintPage], $codes, $listTimeout);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        foreach ($lookupCodes as $code) {
            $filters = $scanCatalog
                ? [
                    ['product_code' => $code, 'per_page' => 100, 'page' => 1],
                    ['sku' => $code, 'per_page' => 100, 'page' => 1],
                    ['search' => $code, 'per_page' => 100, 'page' => 1],
                ]
                : [
                    ['product_code' => $code, 'per_page' => 50, 'page' => 1],
                    ['sku' => $code, 'per_page' => 50, 'page' => 1],
                    ['search' => $code, 'per_page' => 50, 'page' => 1],
                ];
            foreach ($filters as $body) {
                $found = $this->firstMatchingTopDawgListRow($url, $body, $codes, $listTimeout);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        if (! $scanCatalog) {
            return null;
        }

        $hintPage = $this->liveListPageHint[strtoupper($resolved)] ?? $this->liveListPageHint[strtoupper($sku)] ?? null;
        for ($page = 1; $page <= 5; $page++) {
            if ($hintPage !== null && $page === $hintPage) {
                continue;
            }
            $found = $this->firstMatchingTopDawgListRow($url, ['per_page' => 1000, 'page' => $page], $codes, $listTimeout);
            if ($found !== null) {
                $this->liveListPageHint[strtoupper($resolved)] = $page;
                $this->liveListPageHint[strtoupper($sku)] = $page;

                return $found;
            }
        }

        return null;
    }

    protected function localTopDawgProduct(string $sku, ?string $resolved = null): ?TopDawgProduct
    {
        $sku = trim($sku);
        $resolved = trim((string) ($resolved ?: $sku));
        if ($sku === '') {
            return null;
        }

        try {
            if (! Schema::hasTable('topdawg_products')) {
                return null;
            }
        } catch (\Throwable $e) {
            return null;
        }

        return TopDawgProduct::query()
            ->where(function ($q) use ($sku, $resolved) {
                $q->where('sku', $sku)
                    ->orWhere('sku', $resolved)
                    ->orWhereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)]);
            })
            ->orderByDesc('updated_at')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  list<string>  $codes
     * @return array<string, mixed>|null
     */
    protected function firstMatchingTopDawgListRow(string $url, array $body, array $codes, int $timeout = 45): ?array
    {
        try {
            $response = $this->postTopDawgEndpoint('/SupplierProduct/list', $body, max(5, $timeout));
        } catch (\Throwable $e) {
            return null;
        }
        if (! $response->successful()) {
            return null;
        }
        $payload = $response->json();
        $items = is_array($payload) ? ($payload['results'] ?? []) : [];
        if (! is_array($items)) {
            return null;
        }
        foreach ($items as $item) {
            if (is_array($item) && $this->topDawgRowMatchesCodes($item, $codes)) {
                return $item;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  list<string>  $codes
     */
    protected function topDawgRowMatchesCodes(array $item, array $codes): bool
    {
        $upperCodes = array_map('strtoupper', $codes);
        foreach (['product_code', 'sku', 'seller_sku', 'tdid'] as $key) {
            $value = trim((string) ($item[$key] ?? ''));
            if ($value !== '' && in_array(strtoupper($value), $upperCodes, true)) {
                return true;
            }
        }

        return false;
    }

    protected function topDawgTitlesMatch(string $live, string $wanted): bool
    {
        $norm = static function (string $value): string {
            $value = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);

            return mb_strtolower($value);
        };
        $a = $norm($live);
        $b = $norm($wanted);
        if ($a === $b) {
            return true;
        }
        if ($a === '' || $b === '') {
            return false;
        }

        return (str_starts_with($a, $b) || str_starts_with($b, $a))
            && mb_strlen($a) >= 8
            && mb_strlen($b) >= 8;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array{success: bool, message: string}
     */
    protected function topDawgUpdateAccepted(int $status, ?array $payload, string $rawBody): array
    {
        $message = '';
        if (is_array($payload)) {
            if (isset($payload['errors']) && is_array($payload['errors']) && $payload['errors'] !== []) {
                $message = implode(' ', array_map(static fn ($err) => trim((string) $err), $payload['errors']));
            }
            if ($message === '') {
                $message = trim((string) ($payload['message'] ?? $payload['error'] ?? ''));
            }
        }
        if ($message === '') {
            $message = trim($rawBody);
        }
        $code = is_array($payload) ? (int) ($payload['code'] ?? $status) : $status;

        if ($status < 200 || $status >= 300) {
            return ['success' => false, 'message' => $message !== '' ? $message : 'TopDawg product update failed (HTTP '.$status.').'];
        }

        if (is_array($payload) && (
            (($payload['success'] ?? null) === false)
            || (($payload['ok'] ?? null) === false)
            || ($code >= 400)
        )) {
            return ['success' => false, 'message' => $message !== '' ? $message : 'TopDawg product update rejected.'];
        }

        $lower = mb_strtolower($message);
        if ($lower !== '' && (
            str_contains($lower, 'required')
            || str_contains($lower, 'invalid')
            || str_contains($lower, 'not found')
            || str_contains($lower, 'fail')
            || str_contains($lower, 'error')
        ) && ! str_contains($lower, 'success') && ! str_contains($lower, 'submitted')) {
            return ['success' => false, 'message' => $message];
        }

        return ['success' => true, 'message' => $message];
    }

    public function updateBulletPoints(string $identifier, string $bulletPoints): array
    {
        return $this->pushSupplierProductFields($identifier, [
            'bullet_points' => $bulletPoints,
            'description_bullets' => $bulletPoints,
        ]);
    }

    public function updateProductDescription(string $identifier, string $description): array
    {
        return $this->updateDescription($identifier, $description);
    }

    public function updateDescription(string $identifier, string $description, array $imageUrls = []): array
    {
        $description = $this->topDawgPlainText($description);
        if ($description === '') {
            return ['success' => false, 'message' => 'Description is required.'];
        }

        // product_description is the field TopDawg's create API requires; unknown keys are
        // accepted with "submitted for review" and never applied.
        return $this->pushSupplierProductFields($identifier, [
            'product_description' => $description,
            'description' => $description,
            'long_description' => $description,
        ]);
    }

    protected function topDawgPlainText(string $text): string
    {
        $text = (string) preg_replace('~<\s*/?\s*br\s*/?\s*>|<\s*/\s*(p|div|li|h[1-6]|ul|ol)\s*>~i', "\n", $text);
        $text = (string) preg_replace('~<\s*li\b[^>]*>~i', '• ', $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $text);
        $text = (string) preg_replace("/ *\n */", "\n", $text);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /**
     * @param  list<string>  $images
     */
    public function updateImages(string $identifier, array $images, string $mode = 'replace'): array
    {
        $images = array_values(array_filter(array_map('trim', $images), fn ($v) => $v !== ''));
        if ($images === []) {
            return ['success' => false, 'message' => 'At least one image URL is required.'];
        }

        // Same picture_url_N fields the create API requires (at least 4); other image keys are ignored.
        $images = array_slice(array_values(array_unique($images)), 0, 10);
        while (count($images) < 4) {
            $images[] = $images[count($images) - 1];
        }
        $fields = [
            'picture_url' => implode(',', array_slice($images, 0, 8)),
            'image_url' => $images[0],
            'main_image' => $images[0],
        ];
        foreach ($images as $i => $url) {
            $fields['picture_url_'.($i + 1)] = $url;
        }

        return $this->pushSupplierProductFields($identifier, $fields);
    }

    /**
     * @param  list<string>  $videos
     * @return array{success: bool, message: string, normalized_urls?: list<string>}
     */
    public function updateVideos(string $identifier, array $videos, string $mode = 'replace'): array
    {
        $videos = array_slice(array_values(array_unique(array_filter(array_map('trim', $videos), fn ($v) => $v !== ''))), 0, 1);
        if (trim($identifier) === '' || $videos === []) {
            return ['success' => false, 'message' => 'Product code / SKU and at least one video URL are required.'];
        }

        foreach ($videos as $url) {
            if (! preg_match('#^https?://#i', $url)) {
                return ['success' => false, 'message' => 'Invalid video URL (must be http/https).'];
            }
        }

        $sku = trim($identifier);
        $primary = $videos[0];
        $attempts = [
            ['product_code' => $sku, 'video_url' => $primary, 'video' => $primary],
            ['product_code' => $sku, 'product_video_url' => $primary],
            ['sku' => $sku, 'video_url' => $primary],
        ];

        $lastMessage = 'TopDawg video update failed.';
        foreach ($attempts as $body) {
            try {
                $this->assertConfigured();
                $url = $this->baseUrl.'/SupplierProduct/update';
                $response = Http::withHeaders($this->headers())->timeout(45)->post($url, $body);
                if ($response->successful()) {
                    $this->saveVideoUrlsToMetricsRow('topdawg_metrics', $sku, $videos);

                    return [
                        'success' => true,
                        'message' => 'TopDawg product video submitted for review.',
                        'normalized_urls' => $videos,
                    ];
                }
                $payload = $response->json();
                $lastMessage = is_array($payload)
                    ? (string) ($payload['message'] ?? $response->body())
                    : (string) $response->body();
            } catch (\Throwable $e) {
                $lastMessage = $e->getMessage();
            }
        }

        return ['success' => false, 'message' => $lastMessage];
    }

    public function isConfigured(): bool
    {
        return trim($this->token) !== '';
    }

    /**
     * Create a supplier product (or attach one that already exists on TopDawg).
     *
     * @param  array<string, mixed>  $fields
     * @return array{success: bool, message: string, listing_id?: string, tdid?: string}
     */
    public function createProduct(array $fields): array
    {
        $this->assertConfigured();

        $sku = trim((string) ($fields['product_code'] ?? $fields['sku'] ?? ''));
        if ($sku === '') {
            return ['success' => false, 'message' => 'Product code / SKU is required.'];
        }

        $connected = $this->connectExistingListing($sku);
        if ($connected !== null) {
            return $connected;
        }

        $payload = $this->buildCreateProductPayload($sku, $fields);
        $missing = $this->missingCreateProductFields($payload);
        if ($missing !== []) {
            return [
                'success' => false,
                'message' => 'TopDawg create needs: '.implode(', ', $missing).'.',
            ];
        }

        try {
            $response = Http::withHeaders($this->headers())
                ->timeout(45)
                ->connectTimeout(10)
                ->post($this->baseUrl.'/SupplierProduct/create', $payload);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
        $json = $response->json();
        $acceptedResult = $this->topDawgUpdateAccepted(
            $response->status(),
            is_array($json) ? $json : null,
            (string) $response->body()
        );
        if (! ($acceptedResult['success'] ?? false)) {
            $message = (string) ($acceptedResult['message'] ?? 'TopDawg create product failed.');
            if ($this->isDuplicateCreateMessage($message)) {
                $connected = $this->connectExistingListing($sku, true);
                if ($connected !== null) {
                    return $connected;
                }
            }
            Log::warning('TopDawgApiService: create product failed', [
                'sku' => $sku,
                'status' => $response->status(),
                'body' => mb_substr((string) $response->body(), 0, 800),
            ]);

            return [
                'success' => false,
                'message' => $message,
            ];
        }
        $ids = $this->listingIdsFromTopDawgPayload(is_array($json) ? $json : []);
        $listingId = $ids['listing_id'];
        $tdid = $ids['tdid'];
        $lastMessage = (string) ($acceptedResult['message'] ?? 'TopDawg product submitted for review.');

        $live = $this->waitForLiveCatalogRow($sku);
        if (is_array($live)) {
            $liveIds = $this->listingIdsFromTopDawgRow($live, $sku);
            if (ChannelListingRegistry::isLiveTopDawgListingId($liveIds['listing_id'], $sku)) {
                $listingId = $liveIds['listing_id'];
            }
            if ($liveIds['tdid'] !== '') {
                $tdid = $liveIds['tdid'];
            }
        }

        if (! ChannelListingRegistry::isLiveTopDawgListingId($listingId, $sku)
            && ! ChannelListingRegistry::isLiveTopDawgListingId($tdid, $sku)) {
            $reply = mb_substr(trim((string) $response->body()), 0, 400);
            $lowerMsg = mb_strtolower($lastMessage);
            if (str_contains($lowerMsg, 'review') && (str_contains($lowerMsg, 'submitted') || str_contains($lowerMsg, 'success'))) {
                Log::info('TopDawgApiService: product submitted for TopDawg review', ['sku' => $sku, 'body' => mb_substr((string) $response->body(), 0, 800)]);

                return [
                    'success' => false,
                    'pending_review' => true,
                    'message' => 'TopDawg accepted '.$sku.' and is reviewing it ("'.$lastMessage.'"). '
                        .'It appears in the TopDawg catalog once TopDawg approves it; no need to publish again.',
                ];
            }
            Log::warning('TopDawgApiService: create accepted but no catalog product', [
                'sku' => $sku,
                'status' => $response->status(),
                'body' => mb_substr((string) $response->body(), 0, 2000),
                'payload_keys' => array_keys($payload),
            ]);

            return [
                'success' => false,
                'message' => 'TopDawg did not create a catalog product for '.$sku.' (HTTP '.$response->status().').'
                    .' TopDawg replied: '.($reply !== '' ? $reply : '(empty body)'),
            ];
        }

        return [
            'success' => true,
            'message' => $lastMessage !== '' ? $lastMessage : 'Published to TopDawg.',
            'listing_id' => ChannelListingRegistry::isLiveTopDawgListingId($listingId, $sku) ? $listingId : $tdid,
            'tdid' => $tdid,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lookupLiveCatalogProduct(string $sku, bool $scanCatalog = false): ?array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }

        try {
            return $this->fetchLiveProductRow($sku, $scanCatalog);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function waitForLiveCatalogRow(string $sku): ?array
    {
        for ($attempt = 0; $attempt < 4; $attempt++) {
            if ($attempt > 0) {
                usleep(400000);
            }
            $row = $this->lookupLiveCatalogProduct($sku, $attempt === 3);
            if (is_array($row)) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @return array{success: bool, message: string, listing_id: string, tdid: string}|null
     */
    protected function connectExistingListing(string $sku, bool $checkLive = false): ?array
    {
        $local = $this->localTopDawgProduct($sku);
        if ($local) {
            $listingId = trim((string) ($local->topdawg_listing_id ?? ''));
            $tdid = trim((string) ($local->tdid ?? ''));
            $id = ChannelListingRegistry::isLiveTopDawgListingId($listingId, $sku)
                ? $listingId
                : (ChannelListingRegistry::isLiveTopDawgListingId($tdid, $sku) ? $tdid : '');
            if ($id !== '') {
                $live = $this->lookupLiveCatalogProduct($sku, false);
                if (is_array($live)) {
                    $ids = $this->listingIdsFromTopDawgRow($live, $sku);

                    return [
                        'success' => true,
                        'message' => 'Connected existing TopDawg listing.',
                        'listing_id' => $ids['listing_id'] !== '' ? $ids['listing_id'] : $id,
                        'tdid' => $ids['tdid'] !== '' ? $ids['tdid'] : $tdid,
                    ];
                }
            }
        }

        if (! $checkLive) {
            return null;
        }

        $live = $this->fetchLiveProductRow($sku, true);
        if (! is_array($live)) {
            return null;
        }
        $ids = $this->listingIdsFromTopDawgRow($live, $sku);
        if ($ids['listing_id'] === '' && $ids['tdid'] === '') {
            return null;
        }

        return [
            'success' => true,
            'message' => 'Connected existing TopDawg listing.',
            'listing_id' => $ids['listing_id'] !== '' ? $ids['listing_id'] : $ids['tdid'],
            'tdid' => $ids['tdid'],
        ];
    }

    protected function isDuplicateCreateMessage(string $message): bool
    {
        $lower = mb_strtolower($message);

        return $lower !== '' && (
            str_contains($lower, 'already exist')
            || str_contains($lower, 'already created')
            || str_contains($lower, 'already been created')
            || str_contains($lower, 'duplicate')
            || str_contains($lower, 'already listed')
        );
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{listing_id: string, tdid: string}
     */
    protected function listingIdsFromTopDawgRow(array $item, string $sku = ''): array
    {
        $tdid = trim((string) ($item['tdid'] ?? $item['TDID'] ?? ''));
        $listingId = trim((string) ($item['id'] ?? $item['listing_id'] ?? $item['product_id'] ?? $tdid));
        if ($listingId !== '' && $sku !== '' && strcasecmp($listingId, $sku) === 0) {
            $listingId = $tdid;
        }

        return [
            'listing_id' => $listingId,
            'tdid' => $tdid,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{listing_id: string, tdid: string}
     */
    protected function listingIdsFromTopDawgPayload(array $payload): array
    {
        $bags = [$payload];
        foreach (['data', 'product', 'result', 'results'] as $key) {
            if (isset($payload[$key]) && is_array($payload[$key])) {
                $bags[] = $payload[$key];
                if (isset($payload[$key][0]) && is_array($payload[$key][0])) {
                    $bags[] = $payload[$key][0];
                }
            }
        }

        foreach ($bags as $bag) {
            $ids = $this->listingIdsFromTopDawgRow($bag);
            if ($ids['listing_id'] !== '') {
                return $ids;
            }
        }

        return ['listing_id' => '', 'tdid' => ''];
    }

    /**
     * TopDawg POST /SupplierProduct/create requires catalog fields (not just SKU + title).
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    protected function buildCreateProductPayload(string $sku, array $fields): array
    {
        $title = trim((string) ($fields['product_name'] ?? $fields['title'] ?? ''));
        $description = trim((string) ($fields['product_description'] ?? $fields['description'] ?? $title));

        $images = [];
        foreach ((array) ($fields['images'] ?? []) as $url) {
            $url = trim((string) $url);
            if ($url !== '' && preg_match('#^https?://#i', $url) && ! in_array($url, $images, true)) {
                $images[] = $url;
            }
        }
        if ($images !== []) {
            while (count($images) < 4) {
                $images[] = $images[count($images) - 1];
            }
        }

        $cost = $this->positiveMoney($fields['cost'] ?? $fields['price'] ?? null);
        $msrp = $this->positiveMoney($fields['msrp'] ?? null);
        if ($msrp === null && $cost !== null) {
            $msrp = $cost;
        }
        if ($cost !== null && $msrp !== null && $msrp < $cost) {
            $msrp = $cost;
        }

        $dept = trim((string) ($fields['dept'] ?? $fields['department'] ?? 'Electronics')) ?: 'Electronics';
        $section = trim((string) ($fields['section'] ?? 'Music')) ?: 'Music';
        $category = trim((string) ($fields['category'] ?? $fields['product_category'] ?? 'Music Accessories')) ?: 'Music Accessories';
        $madeIn = trim((string) ($fields['product_made_in'] ?? $fields['country_of_origin'] ?? 'China')) ?: 'China';
        $upc = preg_replace('/\D+/', '', (string) ($fields['upc'] ?? $fields['gtin'] ?? '')) ?? '';
        $condition = trim((string) ($fields['condition'] ?? $fields['condition_name'] ?? 'New')) ?: 'New';

        $payload = [
            'product_code' => $sku,
            'sku' => $sku,
            'brand_name' => trim((string) ($fields['brand_name'] ?? $fields['brand'] ?? '5 Core')) ?: '5 Core',
            'manufacturer' => trim((string) ($fields['manufacturer'] ?? $fields['brand_name'] ?? '5 Core')) ?: '5 Core',
            'product_name' => $title,
            'product_description' => $description,
            'description' => $description,
            'long_description' => $description,
            'dept' => $dept,
            'department' => $dept,
            'section' => $section,
            'category' => $category,
            'product_category' => $category,
            'gender' => trim((string) ($fields['gender'] ?? 'Unisex')) ?: 'Unisex',
            'age_group' => trim((string) ($fields['age_group'] ?? 'Adults')) ?: 'Adults',
            'condition' => $condition,
            'product_condition' => $condition,
            'cost' => $cost,
            'msrp' => $msrp,
            'qty_available' => isset($fields['qty_available']) ? max(0, (int) $fields['qty_available']) : 0,
            'pack_of' => isset($fields['pack_of']) && is_numeric($fields['pack_of'])
                ? max(1, (int) $fields['pack_of'])
                : 1,
            'product_weight' => $this->positiveDecimal($fields['product_weight'] ?? null),
            'ship_length' => $this->positiveDecimal($fields['ship_length'] ?? $fields['package_length'] ?? null),
            'ship_width' => $this->positiveDecimal($fields['ship_width'] ?? $fields['package_width'] ?? null),
            'ship_height' => $this->positiveDecimal($fields['ship_height'] ?? $fields['package_height'] ?? null),
            'product_made_in' => $madeIn,
            'country_of_origin' => $madeIn,
        ];
        if (strlen($upc) >= 8) {
            $payload['upc'] = $upc;
            $payload['gtin'] = $upc;
        }

        if ($images !== []) {
            $payload['picture_url'] = implode(',', array_slice($images, 0, 8));
            $payload['image_url'] = $images[0];
            $payload['main_image'] = $images[0];
            for ($i = 1; $i <= 4; $i++) {
                $payload['picture_url_'.$i] = $images[$i - 1];
            }
        }

        return array_filter($payload, static fn ($value) => $value !== null && $value !== '');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    protected function missingCreateProductFields(array $payload): array
    {
        $required = [
            'product_code',
            'brand_name',
            'product_name',
            'product_description',
            'dept',
            'gender',
            'age_group',
            'cost',
            'msrp',
            'qty_available',
            'pack_of',
            'product_weight',
            'ship_length',
            'ship_width',
            'ship_height',
            'product_made_in',
            'picture_url_1',
            'picture_url_2',
            'picture_url_3',
            'picture_url_4',
        ];

        $missing = [];
        foreach ($required as $key) {
            if (! array_key_exists($key, $payload) || $payload[$key] === null || $payload[$key] === '') {
                $missing[] = $key;
            }
        }

        return $missing;
    }

    protected function positiveMoney(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }
        $n = round((float) $value, 2);

        return $n > 0 ? $n : null;
    }

    protected function positiveDecimal(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }
        $n = (float) $value;

        return $n > 0 ? $n : null;
    }

    /**
     * Resolve a single product payload for Marketplace Manager detail views.
     * Prefer local topdawg_products (already synced via link map / product fetch).
     *
     * @return array{success: bool, message?: string, data?: array<string, mixed>}
     */
    public function getProductInfo(string $productId): array
    {
        $productId = trim($productId);
        if ($productId === '') {
            return ['success' => false, 'message' => 'Product id is required.'];
        }

        $row = TopDawgProduct::query()
            ->where(function ($q) use ($productId) {
                $q->where('topdawg_listing_id', $productId)
                    ->orWhere('sku', $productId)
                    ->orWhere('tdid', $productId);
            })
            ->orderByDesc('updated_at')
            ->first();

        if (! $row) {
            return ['success' => false, 'message' => 'TopDawg product not found locally. Run Sync link map first.'];
        }

        return [
            'success' => true,
            'data' => [
                'product_id' => (string) ($row->topdawg_listing_id ?: $row->sku),
                'sku' => (string) $row->sku,
                'title' => $row->product_title,
                'product_title' => $row->product_title,
                'product_name' => $row->product_title,
                'price' => $row->price,
                'inventory' => $row->remaining_inventory,
                'remaining_inventory' => $row->remaining_inventory,
                'status' => $row->listing_state,
                'image_src' => $row->image_src,
            ],
        ];
    }

    /**
     * Normalize a product info payload into SKU rows for MM detail/push helpers.
     *
     * @param  array<string, mixed>  $info
     * @return list<array{product_id: string, sku: string, product_name: ?string, price: mixed, inventory: mixed, stock: mixed}>
     */
    public function extractSkuRowsFromProductInfo(array $info, string $productId, ?string $productName = null): array
    {
        $sku = trim((string) ($info['sku'] ?? $info['product_code'] ?? $info['seller_sku'] ?? ''));
        $pid = trim((string) ($info['product_id'] ?? $info['topdawg_listing_id'] ?? $info['tdid'] ?? $productId));
        if ($sku === '' && $pid !== '') {
            $sku = $pid;
        }
        if ($sku === '') {
            return [];
        }

        $qty = $info['inventory']
            ?? $info['remaining_inventory']
            ?? $info['qty_available']
            ?? $info['quantity']
            ?? null;

        return [[
            'product_id' => $pid !== '' ? $pid : $sku,
            'sku' => $sku,
            'product_name' => $productName ?: ($info['product_title'] ?? $info['product_name'] ?? $info['title'] ?? null),
            'price' => $info['price'] ?? $info['selling_price'] ?? null,
            'inventory' => $qty,
            'stock' => $qty,
        ]];
    }

    /**
     * @return array{success: bool, message: string, sample_count?: int}
     */
    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Configure TOPDAWG_API_TOKEN in .env.',
            ];
        }

        try {
            $result = $this->fetchProducts();
            $count = count($result['data'] ?? []);

            return [
                'success' => true,
                'message' => "Connected. Product list returned {$count} item(s).",
                'sample_count' => $count,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Connection test failed: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Live qty for one seller SKU (targeted list lookup, no full-catalog walk).
     */
    public function readLiveQty(string $sku): ?int
    {
        $row = $this->fetchLiveProductRow($sku, false);

        return is_array($row) ? self::qtyFromLiveProductRow($row) : null;
    }

    /**
     * Push one SKU qty the same way price works: product_code + qty_available.
     * Confirm against SupplierProduct/list when TopDawg returns a live row.
     *
     * @return array{success: bool, message: string, live_qty?: int|null}
     */
    public function updateItemInventory(string $sku, int $quantity): array
    {
        $this->assertConfigured();
        $sku = trim($sku);
        $qty = max(0, $quantity);
        if ($sku === '') {
            return ['success' => false, 'message' => 'SKU is required.'];
        }

        $resolved = $this->resolveProductCode($sku) ?: $sku;
        $codes = array_slice($this->topDawgProductCodeCandidates($sku, $resolved), 0, 2);
        $lastMessage = 'TopDawg inventory update failed.';
        foreach ($codes as $productCode) {
            // TopDawg accepts unknown fields silently; send the qty under every name the list API uses.
            $pushed = $this->postTopDawgProductUpdate('/SupplierProduct/update', [
                'product_code' => $productCode,
                'qty_available' => $qty,
            ]);
            if (! empty($pushed['success'])) {
                return [
                    'success' => true,
                    'message' => trim((string) ($pushed['message'] ?? '')) !== ''
                        ? (string) $pushed['message']
                        : 'TopDawg inventory submitted for review.',
                    'live_qty' => null,
                ];
            }
            $lastMessage = (string) ($pushed['message'] ?? $lastMessage);
        }

        return ['success' => false, 'message' => $lastMessage];
    }

    /**
     * Live SupplierProduct/list row for a SKU (exposed for the inventory probe).
     *
     * @return array<string, mixed>|null
     */
    public function liveProductRow(string $sku): ?array
    {
        return $this->fetchLiveProductRow($sku, true);
    }

    /**
     * Raw POST for probes: status + body, no success interpretation.
     *
     * @param  array<string, mixed>  $body
     * @return array{status: int, body: string}
     */
    public function rawSupplierPost(string $path, array $body, string $method = 'POST', bool $asForm = false): array
    {
        $this->assertConfigured();
        try {
            $headers = $this->headers();
            if ($asForm) {
                unset($headers['Content-Type']);
            }
            $request = Http::withHeaders($headers)->timeout(45);
            if ($asForm) {
                $request = $request->asForm();
            }
            $url = $this->baseUrl.'/'.ltrim($path, '/');
            $response = match (strtoupper($method)) {
                'PUT' => $request->put($url, $body),
                'PATCH' => $request->patch($url, $body),
                default => $request->post($url, $body),
            };

            return ['status' => $response->status(), 'body' => (string) $response->body()];
        } catch (\Throwable $e) {
            return ['status' => 0, 'body' => $e->getMessage()];
        }
    }

    /**
     * Push inventory quantities via SupplierProduct/update (qty_available).
     *
     * @param  list<array{sku: string, quantity: int}>  $items
     * @return array{pushed: int, failed: int, updated_skus: list<string>, error_message?: string}
     */
    public function updateItemInventoryBulk(array $items): array
    {
        $pushed = 0;
        $failed = 0;
        $errors = [];
        $updatedSkus = [];

        foreach ($items as $item) {
            $sku = trim((string) ($item['sku'] ?? ''));
            $qty = max(0, (int) ($item['quantity'] ?? 0));
            if ($sku === '') {
                $failed++;
                continue;
            }

            $result = $this->updateItemInventory($sku, $qty);

            if (! empty($result['success'])) {
                $pushed++;
                $updatedSkus[] = $sku;
            } else {
                $failed++;
                $errors[] = $sku.': '.($result['message'] ?? 'failed');
            }
        }

        return [
            'pushed' => $pushed,
            'failed' => $failed,
            'updated_skus' => $updatedSkus,
            'error_message' => $errors !== [] ? implode('; ', array_slice($errors, 0, 5)) : null,
        ];
    }
}
