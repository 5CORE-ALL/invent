<?php

namespace App\Services;

use App\Models\AlibabaMetric;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Support\AlibabaBundleDiscountRule;
use Illuminate\Support\Facades\Schema;

/**
 * Alibaba.com Open Platform (ICBU) — same IOP/REST signing model as AliExpress,
 * but method names and hosts are Alibaba.com, not AliExpress solution.*.
 */
class AlibabaApiService extends AliExpressApiService
{
    protected string $channelLabel = 'Alibaba';

    protected string $tokenEnvKey = 'ALIBABA_ACCESS_TOKEN';

    public function __construct()
    {
        parent::__construct();

        $this->appKey = (string) (config('services.alibaba.app_key') ?: '');
        $this->appSecret = (string) (config('services.alibaba.app_secret') ?: '');
        $this->accessToken = config('services.alibaba.access_token');

        $base = (string) (config('services.alibaba.api_base') ?: 'https://openapi.alibaba.com');
        $this->apiBase = str_ends_with($base, '/sync') ? $base : rtrim($base, '/').'/sync';
        $this->signPath = '/sync';
        $this->tokenParam = 'access_token';

        $gw = strtolower((string) (config('services.alibaba.gateway') ?: 'rest'));
        $this->gateway = in_array($gw, ['sync', 'rest'], true) ? $gw : 'rest';

        // api-sg.alibaba.com no longer resolves (DNS), so every order call fell through to a 404 /sync
        // fallback. openapi-api.alibaba.com is the live REST gateway.
        $liveRest = 'https://openapi-api.alibaba.com/rest';
        $rest = (string) (config('services.alibaba.rest_base') ?: $liveRest);
        if (str_contains(strtolower($rest), 'aliexpress.com') || str_contains(strtolower($rest), 'api-sg.alibaba.com')) {
            $rest = $liveRest;
        }
        $this->restBase = rtrim($rest, '/');

        $rsm = strtolower((string) (config('services.alibaba.rest_sign_method') ?: 'hmac'));
        $this->restSignMethod = in_array($rsm, ['hmac', 'md5'], true) ? $rsm : 'hmac';
        $this->httpConnectTimeout = max(5, (int) (config('services.alibaba.connect_timeout') ?: 30));
        $this->httpTimeout = max(10, (int) (config('services.alibaba.timeout') ?: 60));
        $proxy = config('services.alibaba.http_proxy');
        $this->httpProxy = is_string($proxy) && $proxy !== '' ? $proxy : null;
        $this->resolveIpv4 = filter_var(
            config('services.alibaba.resolve_ipv4', true),
            FILTER_VALIDATE_BOOL
        );
    }

    /**
     * @return array{success: bool, message?: string, data?: array<string, mixed>, total_products?: int|null}
     */
    public function testConnection(): array
    {
        $result = $this->getInventory(1, 1);
        if (empty($result['success'])) {
            return $result;
        }

        $total = $result['data']['total_count'] ?? count($result['data']['products'] ?? []);

        return [
            'success' => true,
            'message' => 'Connected successfully. Alibaba product list API responded.',
            'total_products' => is_numeric($total) ? (int) $total : null,
            'data' => $result['data'] ?? [],
        ];
    }

    public function getInventory(int $page = 1, int $pageSize = 20, array $extraListParams = []): array
    {
        $page = max(1, $page);
        $pageSize = max(1, min(50, $pageSize));
        // One list call. The older method names each tried the sync host as well,
        // so "Fetching Alibaba page 1" never returned and blocked inventory pushes.
        $listed = $this->listIcbuProducts($page, $pageSize);
        if (empty($listed['success'])) {
            return [
                'success' => false,
                'message' => (string) ($listed['message'] ?? 'Alibaba product list failed.'),
            ];
        }

        $size = (int) ($listed['page_size'] ?? $pageSize);
        $total = $listed['total_item'] ?? null;
        $totalPage = (is_numeric($total) && $size > 0) ? (int) ceil(((int) $total) / $size) : null;

        return [
            'success' => true,
            'data' => [
                'products' => $listed['products'] ?? [],
                'total_count' => $total,
                'total_page' => $totalPage,
                'current_page' => $page,
                'page_size' => $size,
            ],
        ];
    }

    public function extractSkuRowsFromListItem(array $item, bool $fetchDetail = false): array
    {
        $parent = parent::extractSkuRowsFromListItem($item, $fetchDetail);
        $productId = (string) ($item['product_id'] ?? $item['productId'] ?? $item['id'] ?? '');

        return $this->preferSkuRows($this->icbuSkuRows($item, $productId), $parent);
    }

    public function extractSkuRowsFromProductInfo(array $info, string $productId, ?string $productName = null): array
    {
        $parent = parent::extractSkuRowsFromProductInfo($info, $productId, $productName);

        return $this->preferSkuRows($this->icbuSkuRows($info, $productId, $productName), $parent);
    }

    public function getProductInfo(string $productId): array
    {
        $productId = trim($productId);
        $this->useIcbuRest();
        $listed = $this->callRestGateway('/icbu/product/get', [
            'product_get_request' => [
                'productId' => $productId,
                'language' => 'ENGLISH',
            ],
        ]);
        if (empty($listed['success'])) {
            // One call only. Falling through to the older method names called Alibaba
            // again (and the sync host) and the browser request sat there for minutes.
            return $listed;
        }

        $payload = is_array($listed['data'] ?? null) ? $listed['data'] : [];
        $result = is_array($payload['result'] ?? null) ? $payload['result'] : $payload;
        if (isset($result['product']) && is_array($result['product'])) {
            $result = $result['product'];
        }

        return [
            'success' => true,
            'status' => $listed['status'] ?? 200,
            'data' => is_array($result) ? $result : [],
            'request_id' => $listed['request_id'] ?? null,
        ];
    }

    public function getOrders(int $page = 1, int $pageSize = 20, array $query = []): array
    {
        $page = max(1, $page);
        $pageSize = max(1, min(50, $pageSize));
        $start = (string) ($query['create_date_start'] ?? $query['create_start_time'] ?? '');
        $end = (string) ($query['create_date_end'] ?? $query['create_end_time'] ?? '');

        $shapes = [
            array_merge([
                'current_page' => $page,
                'page_size' => $pageSize,
            ], $query),
            array_filter([
                'page' => $page,
                'page_size' => $pageSize,
                'create_start_time' => $start !== '' ? $start : null,
                'create_end_time' => $end !== '' ? $end : null,
            ], static fn ($v) => $v !== null && $v !== ''),
            array_filter([
                'current_page' => $page,
                'page_size' => $pageSize,
                'gmt_create_start' => $start !== '' ? $start : null,
                'gmt_create_end' => $end !== '' ? $end : null,
            ], static fn ($v) => $v !== null && $v !== ''),
        ];

        $sellerQuery = [
            'role' => 'seller',
            'page_size' => $pageSize,
            'start_page' => max(0, $page - 1),
        ];
        if ($start !== '') {
            $sellerQuery['create_date_start'] = ['date_str' => $start];
        }
        if ($end !== '') {
            $sellerQuery['create_date_end'] = ['date_str' => $end];
        }

        // Live REST path is /alibaba/order/list with flat params (role, start_page, page_size, create_date_*).
        // The old alibaba.seller.order.list / /alibaba/seller/order/list names answer "InvalidApiPath", which
        // left alibaba_order_metrics empty so /alibaba/daily-sales showed no sales.
        $this->useIcbuRest();
        $seller = $this->callRestGateway('/alibaba/order/list', $sellerQuery);
        if (empty($seller['success']) && ! $this->isAuthError($seller)) {
            $seller = $this->callIcbu('alibaba.seller.order.list', [
                'param_trade_ecology_order_list_query' => $sellerQuery,
            ]);
        }
        if (! empty($seller['success'])) {
            $payload = $this->unwrapSolutionEnvelope($seller['data'] ?? []);
            $parsed = $this->parseIcbuOrderList(is_array($payload) ? $payload : []);

            return [
                'success' => true,
                'status' => $seller['status'] ?? 200,
                'data' => $parsed,
                'raw' => $payload,
                'request_id' => $seller['request_id'] ?? null,
            ];
        }
        if ($this->isAuthError($seller)) {
            return $seller;
        }

        $methods = [
            'alibaba.trade.getSellerOrderList',
            'alibaba.icbu.order.list',
            'alibaba.trade.icbu.order.list',
        ];

        $last = ['success' => false, 'message' => 'Alibaba order list API failed.'];
        foreach ($methods as $method) {
            foreach ($shapes as $params) {
                $raw = $this->callIcbu($method, $params);
                if (empty($raw['success'])) {
                    $last = $raw;
                    if ($this->isAuthError($raw)) {
                        return $raw;
                    }
                    continue;
                }

                $payload = $this->unwrapSolutionEnvelope($raw['data'] ?? []);
                $parsed = $this->parseSolutionOrderListResponse(
                    is_array($payload) ? $payload : []
                );
                if (($parsed['orders'] ?? []) === [] && ($parsed['total_count'] ?? null) === null) {
                    $parsed = $this->parseIcbuOrderList($payload);
                }

                return [
                    'success' => true,
                    'status' => $raw['status'] ?? 200,
                    'data' => $parsed,
                    'raw' => $payload,
                    'request_id' => $raw['request_id'] ?? null,
                ];
            }
        }

        return $last;
    }

    public function getOrderInfo(string $orderId): array
    {
        $orderId = trim($orderId);
        $this->useIcbuRest();
        $seller = $this->callRestGateway('/alibaba/order/get', [
            'e_trade_id' => $orderId,
        ]);
        if (empty($seller['success']) && ! $this->isAuthError($seller)) {
            $seller = $this->callIcbu('alibaba.seller.order.get', [
                'e_trade_id' => $orderId,
            ]);
        }
        if (! empty($seller['success'])) {
            $payload = $this->unwrapSolutionEnvelope($seller['data'] ?? []);
            $result = $this->unwrapSellerOrder($payload);

            return [
                'success' => true,
                'status' => $seller['status'] ?? 200,
                'data' => $result,
                'request_id' => $seller['request_id'] ?? null,
            ];
        }
        if ($this->isAuthError($seller)) {
            return $seller;
        }

        $shapes = [
            ['order_id' => $orderId],
            ['id' => $orderId],
            ['orderId' => $orderId],
        ];
        $methods = [
            'alibaba.trade.getSellerView',
            'alibaba.trade.get.sellerOrder',
            'alibaba.icbu.order.get',
            'alibaba.trade.icbu.order.get',
        ];

        $last = ['success' => false, 'message' => 'Alibaba order detail API failed.'];
        foreach ($methods as $method) {
            foreach ($shapes as $params) {
                $raw = $this->callIcbu($method, $params);
                if (empty($raw['success'])) {
                    $last = $raw;
                    if ($this->isAuthError($raw)) {
                        return $raw;
                    }
                    continue;
                }

                $payload = $this->unwrapSolutionEnvelope($raw['data'] ?? []);
                $result = is_array($payload['result'] ?? null) ? $payload['result'] : $payload;
                if (isset($result['order']) && is_array($result['order'])) {
                    $result = $result['order'];
                }

                return [
                    'success' => true,
                    'status' => $raw['status'] ?? 200,
                    'data' => is_array($result) ? $result : [],
                    'request_id' => $raw['request_id'] ?? null,
                ];
            }
        }

        return $last;
    }

    public function getOrderTradeDetail(string $orderId): array
    {
        return $this->getOrderInfo($orderId);
    }

    public function getOrderLoanFundList(string $orderId, int $page = 1, int $pageSize = 20): array
    {
        return [
            'success' => false,
            'message' => 'Alibaba ICBU does not expose AliExpress loan-fund APIs.',
            'data' => [],
        ];
    }

    public function getOrderReceiptInfo(string $orderId): array
    {
        $orderId = trim($orderId);
        // Buyer name / shipping address are privacy-protected on Alibaba.com; some apps must call the
        // decrypt / address endpoint to receive them. Try the known names once (negative-cached for 30 min so
        // an unsupported name does not slow every order), keep the first one that answers.
        $attempts = [
            ['alibaba.seller.order.decrypt', ['e_trade_id' => $orderId]],
            ['alibaba.seller.order.address.get', ['e_trade_id' => $orderId]],
            ['alibaba.trade.getSellerView', ['order_id' => $orderId]],
            ['alibaba.icbu.order.receipt.get', ['order_id' => $orderId]],
        ];
        $raw = ['success' => false, 'message' => 'No Alibaba receipt/address API answered.'];
        foreach ($attempts as [$method, $params]) {
            $skipKey = 'alibaba:no_receipt_api:'.$method;
            if (\Illuminate\Support\Facades\Cache::has($skipKey)) {
                continue;
            }
            $try = $this->callIcbu($method, $params);
            if (! empty($try['success'])) {
                $raw = $try;
                $raw['api_method'] = $method;
                break;
            }
            if ($this->isAuthError($try)) {
                return $try;
            }
            $raw = $try;
            if (empty($try['network_error']) && ! $this->isFrequencyLimit($try)) {
                \Illuminate\Support\Facades\Cache::put($skipKey, true, now()->addMinutes(30));
            }
        }

        if (empty($raw['success'])) {
            return $raw;
        }

        $payload = $this->unwrapSolutionEnvelope($raw['data'] ?? []);
        $result = is_array($payload['result'] ?? null) ? $payload['result'] : $payload;
        $address = $result['receipt_address']
            ?? $result['shipping_address']
            ?? $result['receiver']
            ?? $result['receiver_info']
            ?? $result['decrypted_info']
            ?? $result['address']
            ?? null;
        if (! is_array($address)) {
            // Whole-order responses (getSellerView) carry the address inside shipping_address already merged
            // from /order/get; only a flat address-style answer (decrypt) is used as is.
            $isWholeOrder = isset($result['order_products']) || isset($result['order_id']) || isset($result['id'])
                || isset($result['child_order_list']);
            $address = $isWholeOrder ? [] : $result;
        }

        return [
            'success' => true,
            'status' => $raw['status'] ?? 200,
            'data' => is_array($address) ? $address : [],
            'request_id' => $raw['request_id'] ?? null,
        ];
    }

    /**
     * Push Shopify quantities through /icbu/product/edit-inventory (sets the stock per numeric sku id;
     * the old /icbu/product/inventory/update was disabled by Alibaba). sku_code is not accepted.
     *
     * @param  array<int, array{product_id: string, sku_code: string, inventory: int, shopify_qty?: int}>  $rows
     * @return array{success: bool, message: string, updated: int, errors: list<string>, failed_skus: list<string>}
     */
    public function batchUpdateInventory(array $rows): array
    {
        if ($rows === []) {
            return ['success' => true, 'message' => 'No rows to update.', 'updated' => 0, 'errors' => [], 'failed_skus' => []];
        }

        $byProduct = [];
        $seenRows = [];
        foreach ($rows as $row) {
            $productId = trim((string) ($row['product_id'] ?? ''));
            $skuCode = trim((string) ($row['sku_code'] ?? $row['sku'] ?? ''));
            if ($productId === '' || $skuCode === ''
                || ! \App\Services\MarketplaceManager\MarketplaceLiveInventoryRules::isLinked($productId, $skuCode)) {
                continue;
            }
            $inventory = max(0, min(999999, (int) ($row['inventory'] ?? $row['stock'] ?? 0)));
            if (array_key_exists('shopify_qty', $row)) {
                $inventory = \App\Services\MarketplaceManager\MarketplaceLiveInventoryRules::clampPushQty(
                    $inventory,
                    (int) $row['shopify_qty']
                );
            }
            // The link table can hold the same product + SKU twice; write it once.
            $dupeKey = $productId.'|'.strtoupper($skuCode);
            if (isset($seenRows[$dupeKey])) {
                continue;
            }
            $seenRows[$dupeKey] = true;
            $byProduct[$productId][] = [
                'sku_code' => $skuCode,
                'inventory' => $inventory,
            ];
        }

        if ($byProduct === []) {
            return ['success' => true, 'message' => 'No linked SKUs to update.', 'updated' => 0, 'errors' => [], 'failed_skus' => []];
        }

        $savedTimeout = $this->httpTimeout;
        $savedConnect = $this->httpConnectTimeout;
        $this->httpTimeout = min($savedTimeout, 20);
        $this->httpConnectTimeout = min($savedConnect, 8);
        $this->useIcbuRest();
        $updated = 0;
        $errors = [];
        $failedSkus = [];
        $rateLimited = false;
        $unsupported = [];
        $writtenSkus = [];
        $productIds = array_keys($byProduct);

        foreach ($productIds as $index => $productId) {
            $group = $byProduct[$productId];
            if (self::isNoStockProduct((string) $productId)) {
                foreach ($group as $item) {
                    $unsupported[] = $item['sku_code'];
                }

                continue;
            }
            $resolved = $this->icbuInventoryItems((string) $productId, $group);
            if (! empty($resolved['rate_limited'])) {
                $this->httpTimeout = $savedTimeout;
                $this->httpConnectTimeout = $savedConnect;

                return [
                    'success' => false,
                    'message' => (string) ($resolved['error'] ?? 'Alibaba asked us to slow down.'),
                    'updated' => $updated,
                    'errors' => [],
                    'failed_skus' => $failedSkus,
                    'rate_limited' => true,
                ];
            }
            if ($resolved['auth']) {
                foreach (array_slice($productIds, $index) as $laterId) {
                    foreach ($byProduct[$laterId] as $item) {
                        $failedSkus[] = $item['sku_code'];
                        $errors[] = $item['sku_code'].': '.$resolved['error'];
                    }
                }
                break;
            }

            foreach ($resolved['missing'] as $skuCode) {
                $failedSkus[] = $skuCode;
                $errors[] = $skuCode.': '.$resolved['error']
                    .(($resolved['product_found'] ?? true) === false ? ' (Alibaba product '.$productId.')' : '');
            }

            if ($resolved['items'] !== []) {
                // /icbu/product/edit-inventory sets the stock to the quantity we send. We still read what
                // Alibaba holds now so a SKU that is already right is not written again (saves calls).
                $built = $this->icbuInventorySetList((string) $productId, $resolved);
                if ($built['auth']) {
                    foreach (array_slice($productIds, $index) as $laterId) {
                        foreach ($byProduct[$laterId] as $item) {
                            $failedSkus[] = $item['sku_code'];
                            $errors[] = $item['sku_code'].': '.$built['error'];
                        }
                    }
                    break;
                }
                foreach ($built['failed'] as $skuCode => $message) {
                    $failedSkus[] = (string) $skuCode;
                    $errors[] = $skuCode.': '.$message;
                }
                $updated += $built['unchanged'];

                $calls = [];
                if ($built['list'] !== []) {
                    $calls[] = ['sku_inventory' => $built['list']];
                }
                if ($built['product_level'] !== null) {
                    // A listing without variations has no sku id: Alibaba takes the stock on the product itself.
                    $calls[] = ['inventory' => $built['product_level']];
                }
                $raw = ['success' => true];
                $failure = null;
                foreach ($calls as $extra) {
                    // /icbu/product/edit-inventory sets the stock to exactly this quantity (no plus/sub delta).
                    $raw = $this->callRestGateway(self::INVENTORY_WRITE_API, ['product_id' => (string) $productId] + $extra);
                    $failure = $this->icbuInventoryWriteError($raw);
                    $this->noteInventoryWriteOutcome($raw, $failure, (string) $productId);
                    if ($failure !== null) {
                        \Illuminate\Support\Facades\Log::warning('Alibaba inventory update rejected', [
                            'product_id' => (string) $productId,
                            'request' => $extra,
                            'message' => $failure,
                        ]);
                        break;
                    }
                }
                // A listing with no SKU variations and no stock fields at all (e.g. a made-to-order "sourcing"
                // product) has nowhere to hold stock: Alibaba answers "Inventory is invalid." to a product-level
                // write. That is not a failure to retry every few minutes, so remember it and skip the product.
                // A product Alibaba no longer has (deleted, id changed) answers the same way, so it is NOT a
                // "keeps no stock" listing: flagging it hid the SKU from every later push for a week.
                $holdsNoStock = $failure !== null
                    && ($resolved['product_found'] ?? true) !== false
                    && stripos($failure, 'inventory is invalid') !== false;
                // The same answer for a listing that has SKU variations: Alibaba found the product but refuses every
                // stock write ("Inventory is invalid."), e.g. made-to-order or sourcing products. Retrying it on every
                // push only shows 16 permanent "failures", so treat it as not writable too, but re-check sooner.
                $noStockDays = ($built['list'] === [] && $built['product_level'] !== null && ($resolved['nodes'] ?? []) === []) ? 30 : 2;
                if ($failure === null) {
                    $updated += count($built['sent']);
                    foreach ($built['sent'] as $sentSku) {
                        $writtenSkus[strtoupper((string) $sentSku)] = true;
                    }
                } elseif ($holdsNoStock) {
                    self::markNoStockProduct((string) $productId, $noStockDays);
                    foreach ($built['sent'] as $skuCode) {
                        $unsupported[] = (string) $skuCode;
                    }
                    \Illuminate\Support\Facades\Log::info('Alibaba inventory: listing keeps no stock, skipped', [
                        'product_id' => (string) $productId,
                        'skus' => $built['sent'],
                    ]);
                } else {
                    if (($resolved['product_found'] ?? true) === false
                        && (stripos($failure, 'does not exist') !== false || stripos($failure, 'not found') !== false || stripos($failure, 'inventory is invalid') !== false)) {
                        $failure .= ' Alibaba has no product '.$productId.' (deleted or the id changed) - re-sync the Alibaba link map.';
                    }
                    foreach ($resolved['items'] as $item) {
                        $skuCode = (string) ($item['sku_code'] ?? '');
                        if (isset($built['failed'][$skuCode]) || ! in_array($skuCode, $built['sent'], true)) {
                            continue;
                        }
                        $failedSkus[] = $skuCode;
                        $errors[] = $skuCode.': '.$failure;
                    }
                    if ($this->isFrequencyLimit($raw)) {
                        // Alibaba's ban is one second, and calling the rest of the batch now only extends it.
                        // Leave the remaining SKUs unattempted so the caller retries them after the ban.
                        $rateLimited = true;
                        break;
                    }
                    if ($this->isAuthError($raw) || $this->isAuthError(['message' => $failure])) {
                        foreach (array_slice($productIds, $index + 1) as $laterId) {
                            foreach ($byProduct[$laterId] as $item) {
                                $failedSkus[] = $item['sku_code'];
                                $errors[] = $item['sku_code'].': '.$failure;
                            }
                        }
                        break;
                    }
                }
            }

            if (! app()->runningUnitTests()) {
                usleep(150000);
            }
        }

        $this->httpTimeout = $savedTimeout;
        $this->httpConnectTimeout = $savedConnect;

        // The link table can hold one SKU on two Alibaba products (one live, one deleted). When the live
        // one took the write, the dead duplicate must not keep the SKU in the failed list.
        if ($writtenSkus !== []) {
            $failedSkus = array_values(array_filter(
                $failedSkus,
                static fn ($s): bool => ! isset($writtenSkus[strtoupper((string) $s)])
            ));
            $errors = array_values(array_filter($errors, static function ($e) use ($writtenSkus): bool {
                $sku = strtoupper(trim((string) strstr((string) $e, ': ', true)));

                return $sku === '' || ! isset($writtenSkus[$sku]);
            }));
        }
        $failedSkus = array_values(array_unique($failedSkus));
        $shown = array_slice(array_values(array_unique($errors)), 0, 2);
        $extra = count($errors) - count($shown);
        $failed = count($failedSkus);

        return [
            'success' => $errors === [],
            'message' => $errors === []
                ? "Inventory updated for {$updated} SKU(s)."
                : 'Pushed '.$updated.' inventory row(s) to Alibaba ('.$failed.' API fail).'
                    .($shown !== [] ? ' '.implode(' | ', $shown).($extra > 0 ? " (+{$extra} more)" : '') : ''),
            'updated' => $updated,
            'errors' => $errors,
            'failed_skus' => $failedSkus,
            'unsupported_skus' => array_values(array_unique($unsupported)),
            'rate_limited' => $rateLimited,
        ];
    }

    /** Cache key prefix: product ids whose listing holds no stock at all (stock writes are skipped for a week). */
    public const NO_STOCK_PREFIX = 'alibaba.inventory.no_stock.';

    /**
     * The "keeps no stock" flags live in a file, not the cache: `php artisan optimize:clear` (run on every deploy)
     * wiped them, so every product had to be rejected again and the Inv SKU Mismatch tab refilled with SKUs
     * that can never be updated.
     */
    private static function noStockFile(): string
    {
        return storage_path('app/alibaba_no_stock.json');
    }

    /** @return array<string, int> product id => unix time the flag runs out */
    private static function noStockFlags(): array
    {
        try {
            $raw = is_file(self::noStockFile()) ? file_get_contents(self::noStockFile()) : '';
            $data = $raw ? json_decode($raw, true) : [];

            return is_array($data) ? $data : [];
        } catch (\Throwable) {
            return [];
        }
    }

    public static function isNoStockProduct(string $productId): bool
    {
        if ($productId === '') {
            return false;
        }
        $until = (int) (self::noStockFlags()[$productId] ?? 0);
        if ($until > time()) {
            return true;
        }

        // Flags written before the file existed.
        return \Illuminate\Support\Facades\Cache::has(self::NO_STOCK_PREFIX.$productId);
    }

    public static function markNoStockProduct(string $productId, int $days): void
    {
        if ($productId === '') {
            return;
        }
        try {
            $flags = array_filter(self::noStockFlags(), static fn ($until): bool => (int) $until > time());
            $flags[$productId] = time() + max(1, $days) * 86400;
            @file_put_contents(self::noStockFile(), json_encode($flags), LOCK_EX);
        } catch (\Throwable) {
            // Best effort.
        }
        try {
            \Illuminate\Support\Facades\Cache::put(self::NO_STOCK_PREFIX.$productId, 1, now()->addDays(max(1, $days)));
        } catch (\Throwable) {
            // Cache is optional.
        }
    }

    public static function forgetNoStockProduct(string $productId): void
    {
        try {
            $flags = self::noStockFlags();
            unset($flags[$productId]);
            @file_put_contents(self::noStockFile(), json_encode($flags), LOCK_EX);
        } catch (\Throwable) {
            // Best effort.
        }
        \Illuminate\Support\Facades\Cache::forget(self::NO_STOCK_PREFIX.$productId);
    }

    /**
     * SKUs whose Alibaba listing keeps no stock (a "sourcing" / customization listing: no SKU variations, no
     * inventory record, Alibaba answers "Inventory is invalid." to every stock write). Nothing can be pushed to
     * them, so they are not a quantity mismatch to chase.
     *
     * @param  array<int, string>  $skus
     * @return array<int, string> the SKUs (as given) that are flagged
     */
    public static function skusHoldingNoStock(array $skus): array
    {
        $skus = array_values(array_filter(array_map('strval', $skus), static fn ($s) => trim($s) !== ''));
        if ($skus === []) {
            return [];
        }
        try {
            $productBySku = [];
            foreach (array_chunk($skus, 500) as $chunk) {
                foreach (\App\Models\AlibabaMetric::query()
                    ->whereIn('sku', $chunk)->whereNotNull('product_id')->where('product_id', '!=', '')
                    ->get(['sku', 'product_id']) as $m) {
                    $productBySku[strtoupper(trim((string) $m->sku))][] = (string) $m->product_id;
                }
            }
            $out = [];
            foreach ($skus as $sku) {
                $ids = $productBySku[strtoupper(trim($sku))] ?? [];
                if ($ids === []) {
                    continue;
                }
                // Flagged only when every product the SKU is linked to keeps no stock.
                $all = true;
                foreach ($ids as $id) {
                    if (! self::isNoStockProduct((string) $id)) {
                        $all = false;
                        break;
                    }
                }
                if ($all) {
                    $out[] = $sku;
                }
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /** Cache key of the last Alibaba inventory-write rejection (shown as a banner). */
    public const WRITE_BLOCK_KEY = 'alibaba.inventory.write_block';

    /**
     * Remember why Alibaba refused the last inventory write (or forget it after a good write),
     * so the Alibaba pages can say it plainly instead of failing quietly.
     *
     * @param  array<string, mixed>  $raw
     */
    protected function noteInventoryWriteOutcome(array $raw, ?string $failure, string $productId): void
    {
        try {
            if ($failure === null) {
                \Illuminate\Support\Facades\Cache::forget(self::WRITE_BLOCK_KEY);

                return;
            }
            if (! $this->isFrequencyLimit($raw)) {
                return;
            }
            $resp = is_array($raw['response'] ?? null) ? $raw['response'] : [];
            $prev = \Illuminate\Support\Facades\Cache::get(self::WRITE_BLOCK_KEY);
            \Illuminate\Support\Facades\Cache::put(self::WRITE_BLOCK_KEY, [
                'code' => (string) ($resp['code'] ?? 'ApiCallLimit'),
                'message' => (string) ($resp['message'] ?? $raw['message'] ?? $failure),
                'request_id' => (string) ($resp['request_id'] ?? ''),
                'api' => self::INVENTORY_WRITE_API,
                'product_id' => $productId,
                'first_at' => is_array($prev) ? ($prev['first_at'] ?? now()->toDateTimeString()) : now()->toDateTimeString(),
                'last_at' => now()->toDateTimeString(),
                'count' => (is_array($prev) ? (int) ($prev['count'] ?? 0) : 0) + 1,
            ], now()->addHours(12));
        } catch (\Throwable) {
            // Cache is optional.
        }
    }

    /**
     * Read the stock Alibaba holds right now for one SKU (read only).
     *
     * @return array{ok: bool, qty: ?int, slots: list<array{code: string, qty: int}>, error: string, rate_limited: bool}
     */
    public function readSkuStock(string $productId, string $skuCode): array
    {
        $fail = static fn (string $error, bool $limited = false): array => [
            'ok' => false, 'qty' => null, 'slots' => [], 'error' => $error, 'rate_limited' => $limited,
        ];

        $this->useIcbuRest();
        $resolved = $this->icbuInventoryItems($productId, [['sku_code' => $skuCode, 'inventory' => 0]]);
        if (! empty($resolved['rate_limited'])) {
            return $fail((string) ($resolved['error'] ?? 'Alibaba is busy.'), true);
        }
        if (! empty($resolved['auth'])) {
            return $fail((string) ($resolved['error'] ?? 'Alibaba auth failed.'));
        }
        if (($resolved['items'] ?? []) === []) {
            return $fail((string) ($resolved['error'] ?? 'SKU not found on the Alibaba product.'));
        }

        $skuId = (string) $resolved['items'][0]['skuId'];
        $nodes = is_array($resolved['nodes'] ?? null) ? $resolved['nodes'] : [];
        $slots = [];
        foreach ($nodes as $node) {
            $id = $this->icbuNumericId($node['skuId'] ?? $node['sku_id'] ?? null) ?? (count($nodes) === 1 ? '-1' : null);
            if ($id === $skuId) {
                $slots = $this->icbuInventorySlots($node);
                break;
            }
        }
        $slots = $this->icbuSlotsOrNodeStock($slots, $this->icbuNodeForSkuId($nodes, $skuId));
        if ($slots === []) {
            $lookup = $resolved['lookup'] ?? $this->icbuSkuIdsFromInventory($productId);
            $slots = $this->icbuInventorySlotsFromLookup(is_array($lookup['raw'] ?? null) ? $lookup['raw'] : [], $skuId);
        }

        return [
            'ok' => true,
            'qty' => array_sum(array_column($slots, 'qty')),
            'slots' => $slots,
            'error' => '',
            'rate_limited' => false,
        ];
    }

    /**
     * Diagnostics only: the raw Alibaba answers around one stock write, so a write that "succeeds" but
     * does not change what we read back can be understood. Writes only when $writeQty is given.
     *
     * @return array<string, mixed>
     */
    public function debugStockWrite(string $productId, string $skuCode, ?int $writeQty = null): array
    {
        $this->useIcbuRest();
        $out = ['product_id' => $productId, 'sku_code' => $skuCode];

        $resolved = $this->icbuInventoryItems($productId, [['sku_code' => $skuCode, 'inventory' => (int) ($writeQty ?? 0)]]);
        $out['resolved_items'] = $resolved['items'] ?? [];
        $out['resolve_error'] = $resolved['error'] ?? '';
        $out['sku_nodes_stock'] = array_map(function ($node) {
            return is_array($node) ? array_intersect_key($node, array_flip([
                'skuId', 'sku_id', 'skuCode', 'sku_code', 'inventory', 'inventoryList', 'inventory_list', 'stock',
                'inventoryInfo', 'inventory_info', 'skuInventory', 'quantity',
            ])) : $node;
        }, is_array($resolved['nodes'] ?? null) ? $resolved['nodes'] : []);

        // The product as Alibaba returns it, long text cut short, so the SKU / stock fields can be read.
        $info = $this->getProductInfo($productId);
        $shorten = function ($v) use (&$shorten) {
            if (is_array($v)) {
                return array_map($shorten, array_slice($v, 0, 25, true));
            }

            return is_string($v) && mb_strlen($v) > 80 ? mb_substr($v, 0, 80).'...' : $v;
        };
        $out['product_info_success'] = ! empty($info['success']);
        $out['product_info'] = $shorten($info['data'] ?? ($info['message'] ?? $info));

        sleep(1);
        $before = $this->callRestGateway('/icbu/product/inventory/get', ['product_id' => $productId, 'language' => 'ENGLISH']);
        $out['inventory_get_before'] = $before['data'] ?? $before;

        if ($writeQty !== null && ($resolved['items'] ?? []) !== []) {
            $skuId = (string) $resolved['items'][0]['skuId'];
            $extra = $skuId === '-1'
                ? ['inventory' => max(0, $writeQty)]
                : ['sku_inventory' => [['sku_id' => (int) $skuId, 'inventory' => max(0, $writeQty)]]];
            $out['write_request'] = ['product_id' => $productId] + $extra;
            sleep(1);
            $out['write_response'] = $this->callRestGateway(self::INVENTORY_WRITE_API, $out['write_request']);
            sleep(3);
            $after = $this->callRestGateway('/icbu/product/inventory/get', ['product_id' => $productId, 'language' => 'ENGLISH']);
            $out['inventory_get_after'] = $after['data'] ?? $after;
        }

        return $out;
    }

    /**
     * @param  list<array{sku_code: string, inventory: int}>  $rows
     * @return array{items: list<array<string, mixed>>, missing: list<string>, error: string, auth: bool}
     */
    protected function icbuInventoryItems(string $productId, array $rows): array
    {
        $info = $this->getProductInfo($productId);
        if ($this->isFrequencyLimit($info) || ! empty($info['network_error'])) {
            return [
                'items' => [],
                'missing' => [],
                'error' => (string) ($info['message'] ?? 'Alibaba is busy.'),
                'auth' => false,
                'rate_limited' => true,
                'nodes' => [],
                'lookup' => null,
                'product_found' => false,
            ];
        }
        if ($this->isAuthError($info)) {
            return [
                'items' => [],
                'missing' => [],
                'error' => (string) ($info['message'] ?? 'Alibaba auth failed.'),
                'auth' => true,
            ];
        }

        $product = (! empty($info['success']) && is_array($info['data'] ?? null)) ? $info['data'] : [];
        $nodes = $product !== [] ? $this->skuDefinitionNodes($product) : [];
        $items = [];
        $unresolved = [];

        // A single-variation listing has no real SKU id; Alibaba expects -1 for it.
        $singleNoId = count($nodes) === 1
            && $this->icbuNumericId($nodes[0]['skuId'] ?? $nodes[0]['sku_id'] ?? null) === null;

        $lookup = null;
        foreach ($rows as $row) {
            $skuId = $this->icbuSkuIdForCode($nodes, (string) $row['sku_code']);
            if ($skuId === null && $singleNoId && count($rows) === 1) {
                $skuId = '-1';
            }
            if ($skuId === null) {
                $unresolved[] = $row;
                continue;
            }
            $items[] = $this->icbuInventoryItem($productId, $skuId, (int) $row['inventory'], (string) $row['sku_code']);
        }

        if ($unresolved !== []) {
            $lookup = $this->icbuSkuIdsFromInventory($productId);
            if ($lookup['auth']) {
                return [
                    'items' => [],
                    'missing' => [],
                    'error' => $lookup['error'],
                    'auth' => true,
                    'nodes' => $nodes,
                    'lookup' => null,
                ];
            }

            $stillMissing = [];
            foreach ($unresolved as $row) {
                $skuId = $this->icbuSkuIdFromInventoryItems($lookup['items'], (string) $row['sku_code'], count($rows) === 1 && count($nodes) <= 1);
                // No SKU variations anywhere (empty lookup, no SKU list): a single-item listing uses -1.
                if ($skuId === null && count($rows) === 1 && $nodes === [] && $lookup['items'] === [] && $lookup['error'] === '') {
                    $skuId = '-1';
                }
                if ($skuId === null) {
                    $stillMissing[] = (string) $row['sku_code'];
                    continue;
                }
                $items[] = $this->icbuInventoryItem($productId, $skuId, (int) $row['inventory'], (string) $row['sku_code']);
            }
            $unresolved = $stillMissing;
        }

        $error = 'Alibaba SKU id was not found, so inventory was not pushed.';
        if ($unresolved !== [] && $lookup !== null && ! empty($lookup['error'])) {
            $error = (string) $lookup['error'];
        }

        return [
            'items' => $items,
            'missing' => array_values(array_map('strval', $unresolved)),
            'error' => $error,
            'auth' => false,
            'nodes' => $nodes,
            'lookup' => $lookup,
            // Alibaba answers an unknown/deleted product with only code + request ids.
            'product_found' => array_diff(array_keys($product), ['code', 'request_id', '_trace_id_']) !== [],
        ];
    }

    /** The Alibaba call that sets stock. The old /icbu/product/inventory/update was switched off by Alibaba. */
    public const INVENTORY_WRITE_API = '/icbu/product/edit-inventory';

    /**
     * Turn target quantities into rows for /icbu/product/edit-inventory, which sets the stock to the given
     * quantity. A SKU whose current stock is known and already equal is left out (counted as unchanged).
     * A listing without variations (sku id -1) is returned as 'product_level' (stock on the product itself).
     *
     * @param  array<string, mixed>  $resolved  Result of icbuInventoryItems()
     * @return array{list: list<array{sku_id: int, inventory: int}>, product_level: ?int, sent: list<string>, unchanged: int, failed: array<string, string>, auth: bool, error: string}
     */
    protected function icbuInventorySetList(string $productId, array $resolved): array
    {
        $nodes = is_array($resolved['nodes'] ?? null) ? $resolved['nodes'] : [];
        $lookup = is_array($resolved['lookup'] ?? null) ? $resolved['lookup'] : null;

        $list = [];
        $sent = [];
        $productLevel = null;
        $unchanged = 0;

        foreach ($resolved['items'] as $item) {
            $skuCode = (string) ($item['sku_code'] ?? '');
            $skuId = (string) $item['skuId'];
            $target = max(0, (int) $item['inventory']);

            $node = $this->icbuNodeForSkuId($nodes, $skuId);
            $slots = $this->icbuSlotsOrNodeStock($node === [] ? [] : $this->icbuInventorySlots($node), $node);
            if ($slots === [] && $lookup !== null) {
                $slots = $this->icbuInventorySlotsFromLookup(is_array($lookup['raw'] ?? null) ? $lookup['raw'] : [], $skuId);
            }
            // Current stock unknown: write anyway, the write sets an exact quantity.
            if ($slots !== [] && array_sum(array_column($slots, 'qty')) === $target) {
                $unchanged++;
                continue;
            }

            if ($skuId === '-1') {
                $productLevel = $target;
            } else {
                $list[] = ['sku_id' => (int) $skuId, 'inventory' => $target];
            }
            $sent[] = $skuCode;
        }

        return [
            'list' => $list,
            'product_level' => $productLevel,
            'sent' => $sent,
            'unchanged' => $unchanged,
            'failed' => [],
            'auth' => false,
            'error' => '',
        ];
    }

    /**
     * (Old API, no longer used for writes.) Turn target quantities into Alibaba inventory_list rows. The API changes stock by a
     * delta in one warehouse (operate plus/sub), so compare with the stock Alibaba holds now.
     *
     * @param  array<string, mixed>  $resolved  Result of icbuInventoryItems()
     * @return array{list: list<array<string, mixed>>, sent: list<string>, unchanged: int, failed: array<string, string>, auth: bool, error: string}
     */
    protected function icbuInventoryList(string $productId, array $resolved): array
    {
        $nodes = is_array($resolved['nodes'] ?? null) ? $resolved['nodes'] : [];
        $lookup = is_array($resolved['lookup'] ?? null) ? $resolved['lookup'] : null;

        $slotsBySku = [];
        foreach ($nodes as $node) {
            $id = $this->icbuNumericId($node['skuId'] ?? $node['sku_id'] ?? null) ?? (count($nodes) === 1 ? '-1' : null);
            if ($id !== null) {
                $slotsBySku[$id] = $this->icbuInventorySlots($node);
            }
        }

        $list = [];
        $sent = [];
        $unchanged = 0;
        $failed = [];

        foreach ($resolved['items'] as $item) {
            $skuCode = (string) ($item['sku_code'] ?? '');
            $skuId = (string) $item['skuId'];
            $slots = $slotsBySku[$skuId] ?? [];
            $slots = $this->icbuSlotsOrNodeStock($slots, $this->icbuNodeForSkuId($nodes, $skuId));

            if ($slots === []) {
                if ($lookup === null) {
                    $lookup = $this->icbuSkuIdsFromInventory($productId);
                    if ($lookup['auth']) {
                        return ['list' => [], 'sent' => [], 'unchanged' => 0, 'failed' => [], 'auth' => true, 'error' => $lookup['error']];
                    }
                }
                $slots = $this->icbuInventorySlotsFromLookup(is_array($lookup['raw'] ?? null) ? $lookup['raw'] : [], $skuId);
            }

            // Alibaba answered but the listing has no stock rows yet (it shows 0). Start the stock
            // in the shop's warehouse: current is 0, so the change is the whole target.
            if ($slots === [] && $lookup !== null && ($lookup['error'] ?? 'x') === '' && ($lookup['items'] ?? []) === []) {
                $slots = [['code' => $this->icbuWarehouseCode(), 'qty' => 0]];
            }

            if ($slots === []) {
                $seen = is_array($lookup['raw'] ?? null) && $lookup['raw'] !== []
                    ? ' Alibaba inventory lookup returned: '.mb_substr((string) json_encode($lookup['raw'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 300)
                    : '';
                $failed[$skuCode] = 'Alibaba warehouse code was not found, so inventory was not pushed.'.$seen;
                continue;
            }

            $target = max(0, (int) $item['inventory']);
            $current = array_sum(array_column($slots, 'qty'));
            $delta = $target - $current;
            if ($delta === 0) {
                $unchanged++;
                continue;
            }

            if ($delta > 0) {
                $chosen = $slots[0];
                foreach ($slots as $slot) {
                    if (stripos($slot['code'], 'US') === 0) {
                        $chosen = $slot;
                        break;
                    }
                }
                $operate = 'plus';
                $amount = $delta;
            } else {
                usort($slots, static fn (array $a, array $b): int => $b['qty'] <=> $a['qty']);
                $chosen = $slots[0];
                $operate = 'sub';
                $amount = min(-$delta, (int) $chosen['qty']);
                if ($amount <= 0) {
                    $unchanged++;
                    continue;
                }
            }

            $list[] = [
                'sku_id' => (int) $skuId,
                'inventory_code' => $chosen['code'],
                'inventory' => $amount,
                'operate' => $operate,
            ];
            $sent[] = $skuCode;
        }

        return ['list' => $list, 'sent' => $sent, 'unchanged' => $unchanged, 'failed' => $failed, 'auth' => false, 'error' => ''];
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return array<string, mixed>
     */
    protected function icbuNodeForSkuId(array $nodes, string $skuId): array
    {
        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }
            $id = $this->icbuNumericId($node['skuId'] ?? $node['sku_id'] ?? null) ?? (count($nodes) === 1 ? '-1' : null);
            if ($id === $skuId) {
                return $node;
            }
        }

        return [];
    }

    /**
     * Warehouse rows are what the update API changes. When they are missing or all
     * zero but the SKU itself shows stock, use that stock. Treating it as 0 sent
     * a plus for the whole Shopify qty and Alibaba stock went up instead of matching.
     *
     * @param  list<array{code: string, qty: int}>  $slots
     * @param  array<string, mixed>  $node
     * @return list<array{code: string, qty: int}>
     */
    protected function icbuSlotsOrNodeStock(array $slots, array $node): array
    {
        $sum = 0;
        foreach ($slots as $slot) {
            $sum += (int) ($slot['qty'] ?? 0);
        }
        if ($sum > 0 || $node === []) {
            return $slots;
        }

        $qty = null;
        foreach (['ipmSkuStock', 'ipm_sku_stock', 'skuStock', 'sku_stock', 'stock'] as $key) {
            if (is_numeric($node[$key] ?? null)) {
                $qty = max(0, (int) round((float) $node[$key]));
                break;
            }
        }
        if ($qty === null || $qty <= 0) {
            return $slots;
        }

        $code = $slots[0]['code'] ?? $this->icbuWarehouseCode();

        return [['code' => $code, 'qty' => $qty]];
    }

    /**
     * Warehouse stock rows on one SKU node of /icbu/product/get.
     *
     * @param  array<string, mixed>  $node
     * @return list<array{code: string, qty: int}>
     */
    protected function icbuInventorySlots(array $node): array
    {
        $list = $node['inventoryDTOList'] ?? $node['inventory_dto_list'] ?? $node['inventoryList'] ?? $node['inventory_list'] ?? [];
        if (is_array($list) && $list !== [] && ! array_is_list($list)) {
            $list = [$list];
        }

        $slots = [];
        foreach (is_array($list) ? $list : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $code = $this->icbuSlotCode($row);
            if ($code === '') {
                continue;
            }
            $this->rememberWarehouseCode($code);
            $slots[] = ['code' => $code, 'qty' => $this->icbuSlotQty($row)];
        }

        return $slots;
    }

    /**
     * The shop's warehouse code, learned from any listing that already has stock rows.
     */
    protected function rememberWarehouseCode(string $code): void
    {
        try {
            \Illuminate\Support\Facades\Cache::put('alibaba_icbu_warehouse_code', $code, now()->addDays(30));
        } catch (\Throwable) {
            // Cache is optional.
        }
    }

    protected function icbuWarehouseCode(): string
    {
        try {
            $cached = \Illuminate\Support\Facades\Cache::get('alibaba_icbu_warehouse_code');
        } catch (\Throwable) {
            $cached = null;
        }
        if (is_string($cached) && trim($cached) !== '') {
            return trim($cached);
        }

        $configured = trim((string) config('services.alibaba.inventory_code', ''));

        return $configured !== '' ? $configured : 'US_LOCAL_01';
    }

    /**
     * Pull warehouse stock for one SKU out of an /icbu/product/inventory/get response.
     *
     * @param  array<string, mixed>  $raw
     * @return list<array{code: string, qty: int}>
     */
    protected function icbuInventorySlotsFromLookup(array $raw, string $skuId): array
    {
        $slots = [];
        $walk = function (mixed $node, ?string $parentSku) use (&$walk, &$slots, $skuId): void {
            if (! is_array($node)) {
                return;
            }
            $ownSku = $this->icbuNumericId($node['skuId'] ?? $node['sku_id'] ?? null) ?? $parentSku;
            $code = $this->icbuSlotCode($node);
            if ($code !== '' && (array_key_exists('inventory', $node) || array_key_exists('quantity', $node) || array_key_exists('amount', $node))) {
                $matches = $ownSku === null ? $skuId === '-1' : $ownSku === $skuId;
                if ($matches) {
                    $slots[] = ['code' => $code, 'qty' => $this->icbuSlotQty($node)];
                }

                return;
            }
            foreach ($node as $child) {
                $walk($child, $ownSku);
            }
        };
        $walk($raw, null);

        return $slots;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function icbuSlotCode(array $row): string
    {
        foreach (['inventoryCode', 'inventory_code', 'storeCode', 'store_code', 'warehouseCode', 'warehouse_code'] as $key) {
            if (isset($row[$key]) && is_scalar($row[$key]) && trim((string) $row[$key]) !== '') {
                return trim((string) $row[$key]);
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function icbuSlotQty(array $row): int
    {
        foreach (['inventory', 'quantity', 'amount'] as $key) {
            $value = $row[$key] ?? null;
            if (is_array($value)) {
                $value = $value['amount'] ?? $value['value'] ?? null;
            }
            if (is_numeric($value)) {
                return max(0, (int) round((float) $value));
            }
        }

        return 0;
    }

    /**
     * @return array{productId: string, skuId: string, inventory: int, sku_code: string}
     */
    protected function icbuInventoryItem(string $productId, string $skuId, int $inventory, string $skuCode): array
    {
        return [
            'productId' => $productId,
            'skuId' => $skuId,
            'inventory' => max(0, $inventory),
            'sku_code' => $skuCode,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     */
    protected function icbuSkuIdForCode(array $nodes, string $sku): ?string
    {
        $want = strtoupper(trim($sku));
        $only = count($nodes) === 1;
        foreach ($nodes as $node) {
            $skuId = $this->icbuNumericId($node['skuId'] ?? $node['sku_id'] ?? null);
            if ($skuId === null) {
                continue;
            }
            if ($only || $this->alibabaSkuIsTarget($want, (string) ($node['skuCode'] ?? $node['sku_code'] ?? ''), $nodes)) {
                return $skuId;
            }
        }

        return null;
    }

    /**
     * A listing SKU matches the analytics SKU when the codes are the same once spaces
     * are ignored, or when one side only adds a trailing piece count (2PCS) and that
     * lines up with exactly one variation.
     *
     * @param  list<array<string, mixed>>  $nodes
     */
    protected function alibabaSkuIsTarget(string $want, string $code, array $nodes): bool
    {
        $list = [];
        foreach ($nodes as $node) {
            if (is_array($node)) {
                $list[] = $node;
            }
        }
        if (count($list) <= 1) {
            return true;
        }

        $want = strtoupper(trim($want));
        $code = strtoupper(trim($code));
        if ($want === '' || $code === '') {
            return false;
        }
        if ($this->alibabaSkuCompact($want) === $this->alibabaSkuCompact($code)) {
            return true;
        }

        $exactExists = false;
        $looseCodes = [];
        foreach ($list as $node) {
            $nodeCode = strtoupper(trim((string) ($node['skuCode'] ?? $node['sku_code'] ?? '')));
            if ($nodeCode === '') {
                continue;
            }
            if ($this->alibabaSkuCompact($want) === $this->alibabaSkuCompact($nodeCode)) {
                $exactExists = true;
                break;
            }
            if ($this->alibabaSkuPieceLoose($want, $nodeCode)) {
                $looseCodes[$this->alibabaSkuCompact($nodeCode)] = true;
            }
        }
        if ($exactExists || count($looseCodes) !== 1) {
            return false;
        }

        return $this->alibabaSkuPieceLoose($want, $code);
    }

    protected function alibabaSkuCompact(string $sku): string
    {
        return preg_replace('/\s+/', '', strtoupper(trim($sku))) ?? '';
    }

    protected function alibabaSkuPieceLoose(string $want, string $code): bool
    {
        $wantCompact = $this->alibabaSkuCompact($want);
        $codeCompact = $this->alibabaSkuCompact($code);
        $wantBase = preg_replace('/\d+PCS$/', '', $wantCompact) ?? $wantCompact;
        $codeBase = preg_replace('/\d+PCS$/', '', $codeCompact) ?? $codeCompact;
        if ($wantBase === '' || $wantBase !== $codeBase) {
            return false;
        }

        return $wantCompact === $wantBase || $codeCompact === $codeBase;
    }

    /**
     * @param  array<string, mixed>  $product
     */
    protected function listedPriceType(array $product): string
    {
        $raw = strtolower(trim((string) ($product['priceType'] ?? $product['price_type'] ?? '')));
        $type = preg_replace('/[^a-z0-9]/', '', $raw) ?? '';
        if ($type === '3' || $type === 'sku' || str_contains($type, 'skuprice')) {
            return 'sku';
        }
        if ($type === '1' || str_contains($type, 'ladder')) {
            return 'ladder';
        }

        return 'fob';
    }

    /**
     * @return array{items: list<array<string, mixed>>, error: string, auth: bool, raw?: array<string, mixed>}
     */
    protected function icbuSkuIdsFromInventory(string $productId): array
    {
        $raw = $this->callRestGateway('/icbu/product/inventory/get', [
            'product_id' => $productId,
            'language' => 'ENGLISH',
        ]);
        if ($this->isAuthError($raw)) {
            return ['items' => [], 'error' => (string) ($raw['message'] ?? 'Alibaba auth failed.'), 'auth' => true];
        }
        if (empty($raw['success'])) {
            return ['items' => [], 'error' => (string) ($raw['message'] ?? 'Alibaba inventory lookup failed.'), 'auth' => false];
        }

        $data = is_array($raw['data'] ?? null) ? $raw['data'] : [];
        $result = is_array($data['result'] ?? null) ? $data['result'] : $data;
        $list = $result['inventoryItems'] ?? $result['inventory_items'] ?? $result['data_list'] ?? [];
        if (is_array($list) && $list !== [] && ! array_is_list($list)) {
            $list = [$list];
        }

        $items = [];
        foreach (is_array($list) ? $list : [] as $item) {
            if (is_array($item)) {
                $items[] = $item;
            }
        }

        return ['items' => $items, 'error' => '', 'auth' => false, 'raw' => $data];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function icbuSkuIdFromInventoryItems(array $items, string $sku, bool $allowOnlyItem): ?string
    {
        $want = strtoupper(trim($sku));
        $onlyId = null;
        if (count($items) === 1) {
            $onlyId = $this->icbuNumericId($items[0]['skuId'] ?? $items[0]['sku_id'] ?? null);
        }

        foreach ($items as $item) {
            $skuId = $this->icbuNumericId($item['skuId'] ?? $item['sku_id'] ?? null);
            if ($skuId === null) {
                continue;
            }
            $labels = [strtoupper(trim((string) ($item['skuCode'] ?? $item['sku_code'] ?? '')))];
            $attributes = $item['attributes'] ?? [];
            if (is_array($attributes)) {
                if ($attributes !== [] && ! array_is_list($attributes)) {
                    $attributes = [$attributes];
                }
                foreach ($attributes as $attribute) {
                    if (! is_array($attribute)) {
                        continue;
                    }
                    $labels[] = strtoupper(trim((string) ($attribute['attributeValue'] ?? $attribute['attribute_value'] ?? $attribute['value'] ?? '')));
                }
            }
            if ($want !== '' && in_array($want, $labels, true)) {
                return $skuId;
            }
        }

        return $allowOnlyItem ? $onlyId : null;
    }

    protected function icbuNumericId(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) (int) $value;
        }
        $id = trim((string) $value);

        return preg_match('/^\d+$/', $id) === 1 ? $id : null;
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    protected function icbuInventoryWriteError(array $raw): ?string
    {
        if (empty($raw['success'])) {
            $message = trim((string) ($raw['message'] ?? ''));

            return $message !== '' ? $message : 'Alibaba inventory update failed.';
        }

        $data = is_array($raw['data'] ?? null) ? $raw['data'] : [];

        // HTTP 200 with a gateway error body, e.g. {"type":"ISP","message":"Inventory is invalid."}.
        // A real answer carries "code":"0" and a "result" object, so this is a refusal, not a success.
        $gatewayType = strtoupper(trim((string) ($data['type'] ?? '')));
        if (in_array($gatewayType, ['ISP', 'ISV', 'SYSTEM', 'ERROR'], true) && ! isset($data['result'])) {
            $message = trim((string) ($data['message'] ?? $data['msg'] ?? ''));

            return $message !== '' ? $message : 'Alibaba refused the inventory update ('.$gatewayType.').';
        }

        $flag = $data['success'] ?? null;
        if ($flag === false || $flag === 'false' || $flag === 0 || $flag === '0') {
            $message = trim((string) ($data['message'] ?? $data['msg'] ?? ''));

            return $message !== '' ? $message : 'Alibaba inventory update failed.';
        }

        $result = $data['result'] ?? null;
        if (is_array($result)) {
            $inner = $result['success'] ?? null;
            if ($inner === false || $inner === 'false' || $inner === 0 || $inner === '0') {
                $message = trim((string) ($result['message'] ?? $result['error_message'] ?? $result['msg'] ?? ''));

                return $message !== '' ? $message : 'Alibaba inventory update failed.';
            }
        }

        return null;
    }

    public function declareSellerShipment(array $params): array
    {
        $outRef = trim((string) ($params['out_ref'] ?? ''));
        $logisticsNo = trim((string) ($params['logistics_no'] ?? ''));
        $serviceName = trim((string) ($params['service_name'] ?? ''));
        if ($outRef === '' || $logisticsNo === '' || $serviceName === '') {
            return [
                'success' => false,
                'message' => 'out_ref, logistics_no, and service_name are required to declare shipment.',
            ];
        }

        $business = [
            'order_id' => $outRef,
            'out_ref' => $outRef,
            'logistics_no' => $logisticsNo,
            'tracking_number' => $logisticsNo,
            'service_name' => $serviceName,
            'send_type' => strtolower(trim((string) ($params['send_type'] ?? 'all'))) ?: 'all',
        ];

        $raw = $this->callIcbuFirst([
            'alibaba.trade.logistics.shipment.declare',
            'alibaba.icbu.logistics.shipment.declare',
            'alibaba.trade.order.ship',
        ], $business);

        if (empty($raw['success'])) {
            return [
                'success' => false,
                'message' => $raw['message'] ?? 'Alibaba declare shipment failed.',
                'response' => $raw['response'] ?? $raw['data'] ?? null,
                'request_id' => $raw['request_id'] ?? null,
            ];
        }

        return [
            'success' => true,
            'message' => 'Shipment declared on Alibaba.',
            'data' => $raw['data'] ?? $raw['result'] ?? null,
            'request_id' => $raw['request_id'] ?? null,
        ];
    }

    public function modifySellerShipment(array $params): array
    {
        $outRef = trim((string) ($params['out_ref'] ?? ''));
        $newNo = trim((string) ($params['new_logistics_no'] ?? ''));
        $newService = trim((string) ($params['new_service_name'] ?? ''));
        if ($outRef === '' || $newNo === '' || $newService === '') {
            return [
                'success' => false,
                'message' => 'out_ref, new logistics_no, and new service_name are required to modify shipment.',
            ];
        }

        $business = [
            'order_id' => $outRef,
            'out_ref' => $outRef,
            'old_logistics_no' => trim((string) ($params['old_logistics_no'] ?? '')),
            'new_logistics_no' => $newNo,
            'tracking_number' => $newNo,
            'old_service_name' => trim((string) ($params['old_service_name'] ?? '')),
            'new_service_name' => $newService,
            'service_name' => $newService,
        ];

        $raw = $this->callIcbuFirst([
            'alibaba.trade.logistics.shipment.modify',
            'alibaba.icbu.logistics.shipment.modify',
            'alibaba.trade.order.ship',
        ], array_filter($business, static fn ($v) => $v !== ''));

        if (empty($raw['success'])) {
            return [
                'success' => false,
                'message' => $raw['message'] ?? 'Alibaba modify shipment failed.',
                'response' => $raw['response'] ?? $raw['data'] ?? null,
                'request_id' => $raw['request_id'] ?? null,
            ];
        }

        return [
            'success' => true,
            'message' => 'Shipment tracking updated on Alibaba.',
            'data' => $raw['data'] ?? $raw['result'] ?? null,
            'request_id' => $raw['request_id'] ?? null,
        ];
    }

    public function listLogisticsServices(): array
    {
        $raw = $this->callIcbuFirst([
            'alibaba.icbu.logistics.service.list',
            'alibaba.trade.logistics.service.list',
            'alibaba.logistics.service.list',
        ], []);

        if (empty($raw['success'])) {
            return [
                'success' => false,
                'message' => $raw['message'] ?? 'Alibaba logistics service list failed.',
                'services' => [],
            ];
        }

        $payload = $this->unwrapSolutionEnvelope($raw['data'] ?? []);
        $list = $payload['result']['service_list']
            ?? $payload['result']['services']
            ?? $payload['service_list']
            ?? $payload['services']
            ?? [];
        $services = [];
        foreach (is_array($list) ? $list : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['service_name'] ?? $row['code'] ?? $row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $services[] = [
                'service_name' => $name,
                'display_name' => (string) ($row['display_name'] ?? $row['name'] ?? $name),
            ];
        }

        return [
            'success' => true,
            'services' => $services,
        ];
    }

    /**
     * Alibaba.com ICBU unread / undealt messages. Does not fall back to AliExpress.
     *
     * @return array{success: bool, count: int, message?: string}
     */
    public function getPendingMessageCount(): array
    {
        $methods = [
            'alibaba.icbu.message.count',
            'alibaba.icbu.msg.unread.count',
            'alibaba.icbu.messagebox.count',
        ];
        foreach ($methods as $method) {
            $raw = $this->debugCallRest($method, []);
            $json = is_array($raw['response']['json'] ?? null) ? $raw['response']['json'] : [];
            $count = $this->extractPendingMessageTotal($json);
            if ($count !== null) {
                return ['success' => true, 'count' => $count];
            }
        }

        return ['success' => false, 'count' => 0, 'message' => 'Alibaba message count API returned no value.'];
    }

    protected function channelImageMetricsMarketplaceKey(): string
    {
        return 'alibaba';
    }

    /**
     * @return object{sku?: mixed, product_id?: mixed}|null
     */
    protected function findChannelMetricRow(string $trim): ?object
    {
        $row = AlibabaMetric::query()
            ->where('sku', $trim)
            ->orWhere('sku', strtoupper($trim))
            ->orWhere('sku', strtolower($trim))
            ->first();
        if ($row) {
            return $row;
        }

        return AlibabaMetric::query()->where('product_id', $trim)->first();
    }

    protected function findChannelProductIdFromDataView(string $trim): ?string
    {
        return null;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    protected function callIcbu(string $method, array $params = []): array
    {
        $raw = $this->callRestGateway($method, $params);
        if (! empty($raw['success'])) {
            return $raw;
        }

        // The REST gateway addresses APIs by path (/alibaba/seller/order/list); also try that form
        // for dotted API names such as alibaba.seller.order.list.
        if (empty($raw['network_error']) && ! $this->isAuthError($raw) && str_starts_with($method, 'alibaba.')) {
            $alt = $this->callRestGateway('/'.str_replace('.', '/', $method), $params);
            if (! empty($alt['success'])) {
                return $alt;
            }
            if ($this->isAuthError($alt)) {
                return $alt;
            }
        }

        $sync = $this->callSync($method, $params);
        if (! empty($sync['success'])) {
            return $sync;
        }

        return empty($raw['network_error']) ? $raw : $sync;
    }

    /**
     * @param  list<string>  $methods
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    protected function callIcbuFirst(array $methods, array $params): array
    {
        $last = ['success' => false, 'message' => 'Alibaba API call failed.'];
        foreach ($methods as $method) {
            $raw = $this->callIcbu($method, $params);
            if (! empty($raw['success'])) {
                return $raw;
            }
            $last = $raw;
            if ($this->isAuthError($raw)) {
                return $raw;
            }
        }

        return $last;
    }

    /** Microtime of the last Alibaba REST call in this process (all instances share it). */
    private static float $lastGatewayCallAt = 0.0;

    /** Gap kept between two Alibaba REST calls; grows each time Alibaba says "too fast". */
    private static float $gatewayGapSeconds = 0.30;

    /**
     * Alibaba bans this app for one second when two calls overlap ("Api access frequency exceeds the limit").
     * Retrying that in a loop is what kept the ban alive: each retry is another call, the browser request
     * sat there until nginx returned 504, and no SKU was updated. One call at a time, one retry.
     *
     * @param  array<string, mixed>  $businessParams
     * @return array<string, mixed>
     */
    public function callRestGateway(string $method, array $businessParams = []): array
    {
        if (app()->runningUnitTests()) {
            return parent::callRestGateway($method, $businessParams);
        }

        $last = null;
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $lock = $this->acquireGatewayTurn();
            if ($lock === null) {
                return [
                    'success' => false,
                    'message' => 'Api access frequency exceeds the limit. this ban will last 1 seconds',
                ];
            }
            try {
                $last = parent::callRestGateway($method, $businessParams);
            } finally {
                try {
                    $lock->release();
                } catch (\Throwable $e) {
                    // ignore
                }
            }
            if (! $this->isFrequencyLimit($last)) {
                return $last;
            }
            $this->noteGatewayBan();
            \Illuminate\Support\Facades\Log::info('Alibaba API rate limit hit', [
                'method' => $method,
                'attempt' => $attempt + 1,
            ]);
        }

        return $last ?? ['success' => false, 'message' => 'Api access frequency exceeds the limit. this ban will last 1 seconds'];
    }

    private const GATEWAY_LOCK = 'alibaba:gateway:slot';

    private const GATEWAY_LAST = 'alibaba:gateway:last';

    private const GATEWAY_GAP = 'alibaba:gateway:gap';

    private const GATEWAY_BAN = 'alibaba:gateway:ban_until';

    /**
     * One Alibaba call in flight across every process, at least 1.2s after the previous one.
     * The lock is held for the HTTP call itself (the caller releases it). A wait longer than
     * a couple of seconds returns null so the web request ends instead of sitting until a 504.
     *
     * @return \Illuminate\Contracts\Cache\Lock|null
     */
    private function acquireGatewayTurn(): mixed
    {
        try {
            $lock = \Illuminate\Support\Facades\Cache::lock(self::GATEWAY_LOCK, 45);
            if (! $lock->block(8)) {
                return null;
            }
        } catch (\Throwable $e) {
            return null;
        }

        try {
            $cache = \Illuminate\Support\Facades\Cache::getFacadeRoot();
            $last = (float) $cache->get(self::GATEWAY_LAST, 0);
            $banUntil = (float) $cache->get(self::GATEWAY_BAN, 0);
            $wait = max($last + 1.2, $banUntil) - microtime(true);
            if ($wait > 2.5) {
                $lock->release();

                return null;
            }
            if ($wait > 0) {
                usleep((int) ($wait * 1000000));
            }
            $cache->put(self::GATEWAY_LAST, microtime(true), 120);
        } catch (\Throwable $e) {
            try {
                $lock->release();
            } catch (\Throwable $e2) {
                // ignore
            }

            return null;
        }

        return $lock;
    }

    /** Alibaba banned the app for one second. The next call waits this out instead of calling again. */
    private function noteGatewayBan(): void
    {
        try {
            \Illuminate\Support\Facades\Cache::put(self::GATEWAY_BAN, microtime(true) + 2.5, 30);
        } catch (\Throwable $e) {
            usleep(2500000);
        }
    }

    /**
     * @param  array<string, mixed>  $result
     */
    protected function isFrequencyLimit(array $result): bool
    {
        if (! empty($result['success'])) {
            return false;
        }
        $text = strtolower((string) ($result['message'] ?? '').' '.json_encode($result['data'] ?? $result['raw'] ?? []));

        return str_contains($text, 'access frequency') || str_contains($text, 'frequency exceeds');
    }

    /**
     * @param  array<string, mixed>  $result
     */
    protected function isAuthError(array $result): bool
    {
        $message = strtolower((string) ($result['message'] ?? ''));
        if ($message === '') {
            return false;
        }

        foreach (['invalid token', 'expired token', 'access token is', 'token is empty', 'invalid session'] as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Alibaba.com order lines live on order_products (quantity + unit_price.amount + sku_code).
     *
     * @param  array<string, mixed>  $order
     * @return array<int, array<string, mixed>>
     */
    public function extractOrderProductLines(array $order): array
    {
        $products = $order['order_products']['trade_ecology_order_product']
            ?? $order['order_products']
            ?? null;

        $lines = [];
        foreach ($this->alibabaProductNodes($products) as $product) {
            $qtyRaw = $product['quantity'] ?? $product['product_count'] ?? null;
            $qty = is_numeric($qtyRaw) ? (int) round((float) $qtyRaw) : 0;
            $unit = $product['unit_price']['amount']
                ?? (is_numeric($product['unit_price'] ?? null) ? $product['unit_price'] : null);
            $price = is_numeric($unit) ? (float) $unit : 0.0;
            if ($qty <= 0 && $price <= 0 && trim((string) ($product['sku_code'] ?? '')) === '') {
                continue;
            }

            $skuCode = trim((string) ($product['sku_code'] ?? ''));
            if ($skuCode === '') {
                $skuCode = trim((string) ($product['model_number'] ?? ''));
            }

            $lines[] = [
                'product_id' => (string) ($product['product_id'] ?? ''),
                'sku_code' => $skuCode,
                'product_count' => $qty,
                'quantity' => $qty,
                'product_unit_price' => ['amount' => $price],
                'product_name' => $product['name'] ?? $product['product_name'] ?? null,
            ];
        }

        if ($lines !== []) {
            return $lines;
        }

        return parent::extractOrderProductLines($order);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function unwrapSellerOrder(array $payload): array
    {
        $result = is_array($payload['result'] ?? null) ? $payload['result'] : $payload;
        if (is_array($result['value'] ?? null)) {
            $result = $result['value'];
        }
        if (isset($result['order']) && is_array($result['order'])) {
            $result = $result['order'];
        }

        return is_array($result) ? $result : [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function alibabaProductNodes(mixed $products): array
    {
        if (! is_array($products) || $products === []) {
            return [];
        }
        if (isset($products['trade_ecology_order_product']) && is_array($products['trade_ecology_order_product'])) {
            $products = $products['trade_ecology_order_product'];
        }
        $isLine = isset($products['product_id']) || isset($products['sku_code']) || isset($products['quantity']) || isset($products['unit_price']);
        if ($isLine && ! array_is_list($products)) {
            return [$products];
        }

        $nodes = [];
        foreach ($products as $product) {
            if (is_array($product)) {
                $nodes[] = $product;
            }
        }

        return $nodes;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{products: array<int, mixed>, total_count: mixed, total_page: mixed, current_page: mixed, page_size: mixed}
     */
    protected function parseIcbuProductList(array $payload): array
    {
        $result = is_array($payload['result'] ?? null) ? $payload['result'] : $payload;
        $products = $result['products']
            ?? $result['product_list']
            ?? $result['list']
            ?? $result['items']
            ?? [];
        if (is_array($products) && isset($products['product']) && is_array($products['product'])) {
            $products = $products['product'];
        }
        if (! is_array($products)) {
            $products = [];
        }
        if ($products !== [] && ! array_is_list($products)) {
            $products = [$products];
        }

        $total = $result['total_item'] ?? $result['total_count'] ?? $result['totalCount'] ?? $result['total'] ?? null;
        $pageSize = $result['page_size'] ?? $result['pageSize'] ?? null;
        $totalPage = $result['total_page'] ?? $result['totalPage'] ?? null;
        if ($totalPage === null && is_numeric($total) && is_numeric($pageSize) && (int) $pageSize > 0) {
            $totalPage = (int) ceil(((int) $total) / (int) $pageSize);
        }

        return [
            'products' => array_values($products),
            'total_count' => $total,
            'total_page' => $totalPage,
            'current_page' => $result['current_page'] ?? $result['currentPage'] ?? null,
            'page_size' => $pageSize,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{orders: array<int, mixed>, total_count: mixed, total_page: mixed, current_page: mixed, page_size: mixed}
     */
    protected function parseIcbuOrderList(array $payload): array
    {
        $result = is_array($payload['result'] ?? null) ? $payload['result'] : $payload;
        if (is_array($result['value'] ?? null)) {
            $valueTotal = $result['value']['total_count'] ?? $result['value']['totalCount'] ?? null;
            $result = array_merge($result, $result['value']);
            if ($valueTotal !== null) {
                $result['total_count'] = $valueTotal;
            }
        }
        $orders = $result['order_list']
            ?? $result['orders']
            ?? $result['target_list']
            ?? $result['list']
            ?? [];
        if (is_array($orders) && isset($orders['trade_ecology_order']) && is_array($orders['trade_ecology_order'])) {
            $orders = $orders['trade_ecology_order'];
        }
        if (is_array($orders) && isset($orders['trade_info']) && is_array($orders['trade_info'])) {
            $orders = $orders['trade_info'];
        }
        if (is_array($orders) && isset($orders['order']) && is_array($orders['order'])) {
            $orders = $orders['order'];
        }
        if (! is_array($orders)) {
            $orders = [];
        }
        if ($orders !== [] && ! array_is_list($orders)) {
            $orders = [$orders];
        }

        $total = $result['total_record'] ?? $result['total_count'] ?? $result['totalCount'] ?? null;
        $pageSize = $result['page_size'] ?? $result['pageSize'] ?? null;
        $totalPage = $result['total_page'] ?? $result['totalPage'] ?? null;
        if ($totalPage === null && is_numeric($total) && is_numeric($pageSize) && (int) $pageSize > 0) {
            $totalPage = (int) ceil(((int) $total) / (int) $pageSize);
        }

        return [
            'orders' => array_values($orders),
            'total_count' => $total,
            'total_page' => $totalPage,
            'current_page' => $result['current_page'] ?? $result['currentPage'] ?? null,
            'page_size' => $pageSize,
        ];
    }

    /**
     * ICBU product payloads use product_sku.skus, not AliExpress aeop SKU lists.
     *
     * @param  array<string, mixed>  $info
     * @return array<int, array{product_id: string, sku: string, price: float, stock: int|null, product_name: ?string, status: ?string}>
     */
    protected function icbuSkuRows(array $info, string $productId, ?string $productName = null): array
    {
        $productId = trim($productId !== '' ? $productId : (string) ($info['product_id'] ?? $info['id'] ?? ''));
        if ($productId === '') {
            return [];
        }

        $productName = $productName ?: $this->icbuText($info['subject'] ?? $info['product_name'] ?? $info['title'] ?? null);
        $status = $this->icbuText($info['status'] ?? $info['display'] ?? null);
        $rows = [];

        foreach ($this->icbuSkuNodes($info) as $node) {
            $sku = trim((string) ($node['sku_code'] ?? $node['skuCode'] ?? $node['sku'] ?? $node['cargo_number'] ?? ''));
            if ($sku === '' || strcasecmp($sku, $productId) === 0) {
                continue;
            }
            $rows[] = [
                'product_id' => $productId,
                'sku' => $sku,
                'price' => $this->listedSkuPrice($node),
                'stock' => $this->icbuStock($node),
                'product_name' => $productName,
                'status' => $status,
            ];
        }

        // FOB / sourcing listings often have no SKU code. The seller SKU is the Model Number.
        if ($rows === []) {
            $sku = $this->icbuFallbackListingSku($info, $productId);
            if ($sku !== '') {
                $rows[] = [
                    'product_id' => $productId,
                    'sku' => $sku,
                    'price' => $this->icbuProductLevelPrice($info),
                    'stock' => $this->icbuStock($info),
                    'product_name' => $productName,
                    'status' => $status,
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $primary
     * @param  array<int, array<string, mixed>>  $fallback
     * @return array<int, array<string, mixed>>
     */
    protected function preferSkuRows(array $primary, array $fallback): array
    {
        if ($primary === []) {
            return $fallback;
        }

        $bySku = [];
        foreach ($fallback as $row) {
            $sku = strtoupper(trim((string) ($row['sku'] ?? '')));
            if ($sku !== '') {
                $bySku[$sku] = $row;
            }
        }

        $out = [];
        foreach ($primary as $row) {
            $sku = strtoupper(trim((string) ($row['sku'] ?? '')));
            $price = (float) ($row['price'] ?? 0);
            if ($price <= 0 && isset($bySku[$sku]) && is_numeric($bySku[$sku]['price'] ?? null)) {
                $row['price'] = (float) $bySku[$sku]['price'];
            }
            if (($row['stock'] ?? null) === null && isset($bySku[$sku])) {
                $row['stock'] = $bySku[$sku]['stock'] ?? null;
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $info
     * @return array<int, array<string, mixed>>
     */
    protected function icbuSkuNodes(array $info): array
    {
        $bags = [$info];
        foreach (['product_sku', 'productSku'] as $key) {
            if (isset($info[$key]) && is_array($info[$key])) {
                $bags[] = $info[$key];
            }
        }

        $out = [];
        foreach ($bags as $bag) {
            foreach (['skus', 'sku_list', 'sku_definition', 'sku_info_list', 'product_sku_list'] as $key) {
                if (! isset($bag[$key])) {
                    continue;
                }
                $list = $bag[$key];
                if (is_array($list) && isset($list['sku_definition']) && is_array($list['sku_definition'])) {
                    $list = $list['sku_definition'];
                } elseif (is_array($list) && isset($list['sku']) && is_array($list['sku'])) {
                    $list = $list['sku'];
                }
                if (is_array($list) && $list !== [] && ! array_is_list($list)) {
                    $list = [$list];
                }
                if (! is_array($list)) {
                    continue;
                }
                foreach ($list as $node) {
                    if (is_array($node)) {
                        $out[] = $node;
                    }
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function icbuPrice(array $node): float
    {
        foreach (['price', 'skuPrice', 'sku_price', 'bulkPrice', 'bulk_price', 'unitPrice', 'unit_price', 'fobPrice', 'fob_price', 'fobMinPrice', 'fob_min_price'] as $key) {
            $amount = $this->icbuMoney($node[$key] ?? null);
            if ($amount > 0) {
                return $amount;
            }
        }

        foreach (['sourcing_trade', 'wholesale_trade', 'product_price'] as $key) {
            if (! isset($node[$key]) || ! is_array($node[$key])) {
                continue;
            }
            $amount = $this->icbuPrice($node[$key]);
            if ($amount > 0) {
                return $amount;
            }
        }

        return 0.0;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function icbuStock(array $node): ?int
    {
        foreach (['inventory', 'stock', 'sku_stock', 'current_inventory'] as $key) {
            if (isset($node[$key]) && is_numeric($node[$key])) {
                return max(0, (int) $node[$key]);
            }
        }

        $list = $node['inventory_dto_list'] ?? $node['inventory_list'] ?? null;
        if (is_array($list) && $list !== [] && ! array_is_list($list)) {
            $list = [$list];
        }
        if (! is_array($list)) {
            return null;
        }

        $sum = 0;
        $found = false;
        foreach ($list as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            foreach (['current_inventory', 'inventory', 'stock'] as $key) {
                if (isset($entry[$key]) && is_numeric($entry[$key])) {
                    $sum += max(0, (int) $entry[$key]);
                    $found = true;
                    break;
                }
            }
        }

        return $found ? $sum : null;
    }

    protected function icbuMoney(mixed $value): float
    {
        if (is_array($value)) {
            foreach (['amount', 'min', 'min_price', 'value', 'price'] as $key) {
                if (array_key_exists($key, $value)) {
                    $amount = $this->icbuMoney($value[$key]);
                    if ($amount > 0) {
                        return $amount;
                    }
                }
            }

            return 0.0;
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (is_string($value) && preg_match('/\d+(?:\.\d+)?/', $value, $match) === 1) {
            return (float) $match[0];
        }

        return 0.0;
    }

    protected function icbuAttributeText(array $product): string
    {
        $chunks = [];
        $this->collectPieceLabels($product['productSku'] ?? $product['product_sku'] ?? [], $chunks);
        $this->collectPieceLabels($product['attributes'] ?? [], $chunks);

        return implode(' ', $chunks);
    }

    /**
     * @param  list<string>  $chunks
     */
    protected function collectPieceLabels(mixed $node, array &$chunks): void
    {
        if (is_string($node)) {
            if (preg_match('/\d+\s*(?:pcs?|pieces?)/i', $node) === 1) {
                $chunks[] = $node;
            }

            return;
        }
        if (! is_array($node)) {
            return;
        }
        foreach ($node as $value) {
            $this->collectPieceLabels($value, $chunks);
        }
    }

    protected function icbuText(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $text = trim($value);

        return $text !== '' ? $text : null;
    }

    /**
     * Product list on the ICBU gateway that accepts this app key.
     *
     * @return array{success: bool, message?: string, products: array<int, array<string, mixed>>, total_item: ?int, page_size: int}
     */
    public function listIcbuProducts(int $page = 1, int $pageSize = 10): array
    {
        $this->useIcbuRest();
        $page = max(1, $page);
        $pageSize = max(1, min(50, $pageSize));
        $raw = $this->callRestGateway('/alibaba/icbu/product/list', [
            'current_page' => $page,
            'page_size' => $pageSize,
            'language' => 'ENGLISH',
        ]);
        if (empty($raw['success'])) {
            return [
                'success' => false,
                'message' => (string) ($raw['message'] ?? 'Alibaba product list failed.'),
                'products' => [],
                'total_item' => null,
                'page_size' => $pageSize,
            ];
        }

        $result = $raw['data']['result'] ?? [];
        $products = is_array($result) ? ($result['products'] ?? []) : [];
        if (isset($products['product']) && is_array($products['product'])) {
            $products = $products['product'];
        }
        if (is_array($products) && $products !== [] && ! array_is_list($products)) {
            $products = [$products];
        }

        $total = is_array($result) ? ($result['total_item'] ?? null) : null;

        return [
            'success' => true,
            'products' => is_array($products) ? array_values($products) : [],
            'total_item' => is_numeric($total) ? (int) $total : null,
            'page_size' => $pageSize,
        ];
    }

    /**
     * One product from /icbu/product/get, reduced to one analytics row.
     * Prefer icbuAnalyticsRows() when the listing has more than one SKU.
     *
     * @return array{product_id: string, sku: string, status: string, sku_price: ?float, soh: ?int}|null
     */
    public function icbuAnalyticsRow(string $productId): ?array
    {
        $rows = $this->icbuAnalyticsRows($productId);

        return $rows[0] ?? null;
    }

    /**
     * Every SKU on a live Alibaba product. A variation with no price of its own
     * keeps the product price, so listings that share one price all show it.
     *
     * @return list<array{product_id: string, sku: string, status: string, sku_price: ?float, soh: ?int}>
     */
    public function icbuAnalyticsRows(string $productId): array
    {
        $productId = trim($productId);
        if ($productId === '') {
            return [];
        }

        $this->useIcbuRest();
        $raw = $this->callRestGateway('/icbu/product/get', [
            'product_get_request' => [
                'productId' => $productId,
                'language' => 'ENGLISH',
            ],
        ]);
        if (empty($raw['success'])) {
            return [];
        }

        $product = $raw['data']['product'] ?? null;
        if (! is_array($product)) {
            return [];
        }

        $fallbackSku = '';
        if ($this->skuDefinitionNodes($product) === []) {
            // Model Number is the live seller SKU. A metrics row can still hold a stale pack suffix
            // from an earlier sync ("DM E7 BLK 7PCS"), which would hide the Product Master listing.
            $fallbackSku = $this->icbuFallbackListingSku($product, $productId);
            if ($fallbackSku === '') {
                $fallbackSku = trim((string) AlibabaMetric::query()->where('product_id', $productId)->value('sku'));
            }
        }

        return $this->analyticsRowsFromProduct($product, $productId, $fallbackSku);
    }

    /**
     * @param  array<string, mixed>  $product
     * @return list<array{product_id: string, sku: string, status: string, sku_price: ?float, soh: ?int}>
     */
    public function analyticsRowsFromProduct(array $product, string $productId, ?string $fallbackSku = null): array
    {
        $productId = trim($productId);
        if ($productId === '') {
            return [];
        }

        $statusLabel = $this->icbuListingStatusLabel($product);
        $productPrice = $this->icbuProductLevelPrice($product);
        $subject = $this->icbuText($product['subject'] ?? $product['product_name'] ?? $product['title'] ?? null) ?? '';
        $hint = trim($subject.' '.$this->icbuAttributeText($product));

        $parsed = [];
        $skuNodes = $this->skuDefinitionNodes($product);
        foreach ($skuNodes as $node) {
            $code = trim((string) ($node['skuCode'] ?? $node['sku_code'] ?? ''));
            if ($code === '' || strcasecmp($code, $productId) === 0) {
                continue;
            }
            $nodeStock = $this->icbuStock($node);
            if ($nodeStock === null) {
                $nodeStock = $this->icbuStock(['inventory_dto_list' => $node['inventoryDTOList'] ?? $node['inventoryDtoList'] ?? null]);
            }
            $parsed[] = [
                'sku' => $code,
                'price' => $this->listedSkuPrice($node),
                'soh' => $nodeStock,
            ];
        }

        if ($parsed === []) {
            $sku = $this->icbuFallbackListingSku($product, $productId, $fallbackSku);
            if ($sku === '') {
                return [];
            }
            $nodePrice = count($skuNodes) === 1 ? $this->listedSkuPrice($skuNodes[0]) : 0.0;
            $parsed[] = [
                'sku' => $sku,
                // FOB / MOQ unit price wins over a leftover skuId -1 bulk tier.
                'price' => $productPrice > 0 ? $productPrice : $nodePrice,
                'soh' => null,
            ];
        }

        if (count($parsed) === 1) {
            $labeled = $this->skuLabeledWithPieceCount($parsed[0]['sku'], $hint, array_column($parsed, 'sku'));
            // Product Master SKU wins: "DM E7 BLK" must not become "DM E7 BLK 7PCS" just because the title says 7 pcs.
            if ($labeled !== $parsed[0]['sku'] && $this->productMasterHasSku($parsed[0]['sku'])) {
                $labeled = $parsed[0]['sku'];
            }
            $parsed[0]['sku'] = $labeled;
            if (! ($parsed[0]['price'] > 0)) {
                $parsed[0]['price'] = $productPrice;
            }
        }

        $rows = [];
        $seen = [];
        foreach ($parsed as $row) {
            $sku = trim((string) $row['sku']);
            $key = strtoupper($sku);
            if ($sku === '' || strcasecmp($sku, $productId) === 0 || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $price = (float) $row['price'];
            if (! ($price > 0)) {
                $price = $productPrice;
            }
            $rows[] = [
                'product_id' => $productId,
                'sku' => $sku,
                'status' => $statusLabel,
                'sku_price' => $price > 0 ? round($price, 2) : null,
                'soh' => $row['soh'],
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $product
     */
    protected function icbuListingStatusLabel(array $product): string
    {
        $display = strtoupper(trim((string) ($product['display'] ?? '')));
        $status = strtolower(trim((string) ($product['status'] ?? '')));
        if ($display === 'N') {
            return 'Offline';
        }
        if ($status === 'approved' || $display === 'Y') {
            return 'Active';
        }

        return $status;
    }

    /**
     * @param  array<string, mixed>  $product
     */
    protected function icbuProductLevelPrice(array $product): float
    {
        $sourcing = $product['sourcingTrade'] ?? $product['sourcing_trade'] ?? [];
        $min = is_array($sourcing)
            ? $this->icbuMoney($sourcing['fobMinPrice'] ?? $sourcing['fob_min_price'] ?? null)
            : 0.0;
        $max = is_array($sourcing)
            ? $this->icbuMoney($sourcing['fobMaxPrice'] ?? $sourcing['fob_max_price'] ?? null)
            : 0.0;
        // A FOB range after a ladder write: max is the unit price, min is the bulk tier.
        $price = ($max > $min && $min > 0) ? $max : $min;
        if ($price > 0) {
            return $price;
        }

        // A ladder write on a no-SKU listing stores the unit price on the MOQ tier.
        // wholesaleTrade.price is the Buy 4 bulk price, which is not the Price column.
        $nodes = $this->skuDefinitionNodes($product);
        if (count($nodes) === 1) {
            $fromSku = $this->listedSkuPrice($nodes[0]);
            if ($fromSku > 0) {
                return $fromSku;
            }
        }

        return $this->icbuPrice($product['wholesaleTrade'] ?? $product['wholesale_trade'] ?? []);
    }

    /**
     * Seller SKU for a listing with no SKU code: metrics / caller hint, else the Model Number attribute.
     * Keep a Product Master SKU as-is. Only add a title pack size when Product Master has that packed SKU
     * and does not have the bare model ("GS EL" vs "GS EL 6PCS").
     *
     * @param  array<string, mixed>  $product
     */
    public function icbuFallbackListingSku(array $product, string $productId, ?string $fallbackSku = null): string
    {
        $productId = trim($productId);
        $sku = trim((string) $fallbackSku);
        if ($sku === '' || ($productId !== '' && strcasecmp($sku, $productId) === 0)) {
            $sku = $this->icbuModelNumberSku($product);
        }
        if ($sku === '' || ($productId !== '' && strcasecmp($sku, $productId) === 0)) {
            return '';
        }
        if ($this->productMasterHasSku($sku)) {
            return $sku;
        }
        $subject = $this->icbuText($product['subject'] ?? $product['product_name'] ?? $product['title'] ?? null) ?? '';
        $hint = trim($subject.' '.$this->icbuAttributeText($product));
        $labeled = $this->skuLabeledWithPieceCount($sku, $hint, [$sku]);
        if ($labeled !== $sku && $this->productMasterHasSku($labeled)) {
            return $labeled;
        }

        return $sku;
    }

    /** @var array<string, true>|null */
    private static ?array $productMasterSkuKeys = null;

    protected function productMasterHasSku(string $sku): bool
    {
        $want = ShopifySku::normalizeSkuForShopifyLookup($sku);
        if ($want === '') {
            return false;
        }
        if (self::$productMasterSkuKeys === null) {
            self::$productMasterSkuKeys = [];
            try {
                if (Schema::hasTable('product_master')) {
                    foreach (ProductMaster::query()->whereNotNull('sku')->where('sku', '!=', '')->pluck('sku') as $pmSku) {
                        $key = ShopifySku::normalizeSkuForShopifyLookup((string) $pmSku);
                        if ($key !== '') {
                            self::$productMasterSkuKeys[$key] = true;
                        }
                    }
                }
            } catch (\Throwable $e) {
                self::$productMasterSkuKeys = [];
            }
        }

        return isset(self::$productMasterSkuKeys[$want]);
    }

    /**
     * @param  array<string, mixed>  $product
     */
    public function icbuModelNumberSku(array $product): string
    {
        $attrs = $product['attributes'] ?? $product['productAttribute'] ?? $product['product_attribute'] ?? [];
        if (isset($attrs['productAttribute']) && is_array($attrs['productAttribute'])) {
            $attrs = $attrs['productAttribute'];
        } elseif (isset($attrs['product_attribute']) && is_array($attrs['product_attribute'])) {
            $attrs = $attrs['product_attribute'];
        }
        if (! is_array($attrs)) {
            return '';
        }
        if ($attrs !== [] && ! array_is_list($attrs) && (isset($attrs['attributeName']) || isset($attrs['attribute_name']))) {
            $attrs = [$attrs];
        }
        foreach ($attrs as $attr) {
            if (! is_array($attr)) {
                continue;
            }
            $name = strtolower(trim((string) ($attr['attributeName'] ?? $attr['attribute_name'] ?? $attr['name'] ?? '')));
            if ($name !== 'model number' && $name !== 'model') {
                continue;
            }
            $value = trim((string) ($attr['valueName'] ?? $attr['value_name'] ?? $attr['value'] ?? $attr['customValueName'] ?? ''));
            if ($value === '' || preg_match('/^(na|n\/a|none|null|-)$/i', $value) === 1) {
                continue;
            }

            return $value;
        }

        return '';
    }

    /**
     * @param  list<string>  $skuCodes
     */
    protected function skuLabeledWithPieceCount(string $sku, string $hint, array $skuCodes): string
    {
        $sku = trim($sku);
        if (preg_match('/\b(\d+)\s*(?:pcs?|pieces?)\b/i', $hint, $match) !== 1) {
            return $sku;
        }
        foreach ($skuCodes as $code) {
            if (preg_match('/\b'.$match[1].'\s*pcs?\b/i', $code) === 1) {
                return $code;
            }
        }
        if ($sku !== '' && preg_match('/\b\d+\s*pcs?\b/i', $sku) !== 1) {
            return trim($sku.' '.$match[1].'PCS');
        }

        return $sku;
    }

    /**
     * Unit price shown on the Alibaba listing.
     * Ladder rows are often cheapest-first; the page lists the price at the smallest order quantity.
     */
    protected function listedSkuPrice(array $node): float
    {
        $fromTiers = $this->firstBulkPrice($node['bulkDiscountPrices'] ?? $node['bulk_discount_prices'] ?? null);
        if ($fromTiers > 0) {
            return $fromTiers;
        }

        return $this->icbuPrice($node);
    }

    protected function firstBulkPrice(mixed $discounts): float
    {
        if (! is_array($discounts)) {
            return 0.0;
        }
        if (isset($discounts['price']) && ! array_is_list($discounts)) {
            return $this->icbuMoney($discounts['price']);
        }
        if (isset($discounts['bulk_discount_price']) && is_array($discounts['bulk_discount_price'])) {
            $discounts = $discounts['bulk_discount_price'];
        }

        $rows = [];
        foreach ($discounts as $row) {
            if (! is_array($row)) {
                continue;
            }
            $amount = $this->icbuMoney($row['price'] ?? null);
            if ($amount <= 0) {
                continue;
            }
            $qty = $row['startQuantity'] ?? $row['start_quantity'] ?? -1;
            $rows[] = [
                'qty' => is_numeric($qty) ? (int) $qty : -1,
                'price' => $amount,
            ];
        }
        if ($rows === []) {
            return 0.0;
        }

        $atMoq = array_values(array_filter($rows, static fn (array $row): bool => $row['qty'] >= 1));
        $pool = $atMoq !== [] ? $atMoq : $rows;
        usort($pool, static fn (array $a, array $b): int => $a['qty'] <=> $b['qty']);

        return $pool[0]['price'];
    }

    /**
     * Image Master push. Alibaba.com has no aliexpress.solution.* product edit, so the main images are written
     * through /icbu/product/schema/update (the same route as the price push), changing only the main image field.
     *
     * @param  list<string>  $images
     * @return array{success: bool, message: string, normalized_urls?: list<string>}
     */
    public function updateImages(string $identifier, array $images, string $mode = 'replace'): array
    {
        $images = array_values(array_unique(array_filter(array_map('trim', $images), fn ($v) => $v !== '')));
        $requestedCount = count($images);
        $images = array_slice($images, 0, $this->maxMainImages);
        $capNote = $requestedCount > $this->maxMainImages
            ? ' (Alibaba allows '.$this->maxMainImages.' main images; sent the first '.$this->maxMainImages.' of '.$requestedCount.'.)'
            : '';
        if (trim($identifier) === '' || $images === []) {
            return ['success' => false, 'message' => 'SKU (or Alibaba product_id) and at least one image URL are required.'];
        }
        foreach ($images as $url) {
            if (! preg_match('#^https?://#i', $url)) {
                return ['success' => false, 'message' => 'Invalid image URL (must be http/https).'];
            }
        }

        $trim = trim($identifier);
        $row = $this->findChannelMetricRow($trim);
        $productId = $this->resolveProductIdBySku($trim);
        if ($productId === null || $productId === '') {
            $productId = ($row && $row->product_id) ? (string) $row->product_id : '';
        }
        if ($productId === '' && preg_match('/^\d{6,}$/', $trim)) {
            $productId = $trim;
        }
        if ($productId === '') {
            return ['success' => false, 'message' => 'Alibaba product_id not found for this SKU. Sync Alibaba listings first.'];
        }

        $info = $this->getProductInfo($productId);
        if (empty($info['success'])) {
            return ['success' => false, 'message' => (string) ($info['message'] ?? 'Alibaba product lookup failed.')];
        }
        $product = is_array($info['data'] ?? null) ? $info['data'] : [];
        $catId = \App\Support\Marketplace\AlibabaProductSchema::categoryIdFromProduct($product);
        if ($catId === '') {
            return ['success' => false, 'message' => 'Alibaba has no product for id '.$productId.' or its category id is missing. Images not pushed; sync or relist the product on Alibaba.'];
        }

        $schema = $this->productSchemaXml($productId);
        if (empty($schema['success']) || empty($schema['xml'])) {
            return ['success' => false, 'message' => (string) ($schema['message'] ?? 'Alibaba did not return the product schema.')];
        }
        $built = \App\Support\Marketplace\AlibabaProductSchema::mainImageUpdateXml((string) $schema['xml'], $images);
        if (empty($built['xml'])) {
            return ['success' => false, 'message' => (string) ($built['error'] ?? 'Could not build the Alibaba image update.')];
        }

        $this->useIcbuRest();
        $raw = $this->callRestGateway('/icbu/product/schema/update', [
            'xml' => $built['xml'],
            'product_id' => $productId,
            'cat_id' => $catId,
            'language' => 'en_US',
        ]);
        if (empty($raw['success'])) {
            return ['success' => false, 'message' => $this->icbuErrorMessage($raw).$capNote];
        }

        return $this->finishChannelImageUpdate($row, $trim, $images, ['message' => 'Alibaba product images updated.'.$capNote]);
    }

    /**
     * Alibaba product id of a SKU (a product id typed as the identifier is used as it is). A stored id that is
     * only the SKU again (a stale metrics row) does not count.
     */
    public function alibabaProductIdFor(string $identifier): string
    {
        $trim = trim($identifier);
        if ($trim === '') {
            return '';
        }
        $id = trim((string) $this->resolveProductIdBySku($trim));
        if ($id !== '' && strcasecmp($id, $trim) !== 0) {
            return $id;
        }

        return preg_match('/^\d{6,}$/', $trim) === 1 ? $trim : '';
    }

    /**
     * Change one part of a live listing through /icbu/product/schema/update. $build gets the listing's own schema
     * XML and returns ['xml' => incremental schema] or ['error' => message].
     *
     * @param  callable(string): array{xml?: string, error?: string}  $build
     * @return array{success: bool, message: string, product_id?: string}
     */
    protected function pushSchemaPart(string $identifier, callable $build, string $okMessage): array
    {
        if (! $this->isConfigured()) {
            return ['success' => false, 'message' => 'Alibaba API credentials missing. Set ALIBABA_APP_KEY, ALIBABA_APP_SECRET, and ALIBABA_ACCESS_TOKEN.'];
        }
        $productId = $this->alibabaProductIdFor($identifier);
        if ($productId === '') {
            return ['success' => false, 'message' => 'Alibaba product_id not found for this SKU. Sync Alibaba listings first.'];
        }

        $info = $this->getProductInfo($productId);
        if (empty($info['success'])) {
            return ['success' => false, 'message' => (string) ($info['message'] ?? 'Alibaba product lookup failed.')];
        }
        $product = is_array($info['data'] ?? null) ? $info['data'] : [];
        $catId = \App\Support\Marketplace\AlibabaProductSchema::categoryIdFromProduct($product);
        if ($catId === '') {
            return ['success' => false, 'message' => 'Alibaba has no product for id '.$productId.' or its category id is missing. Sync or relist the product on Alibaba.'];
        }

        $schema = $this->productSchemaXml($productId);
        if (empty($schema['success']) || empty($schema['xml'])) {
            return ['success' => false, 'message' => (string) ($schema['message'] ?? 'Alibaba did not return the product schema.')];
        }
        $built = $build((string) $schema['xml']);
        if (empty($built['xml'])) {
            return ['success' => false, 'message' => (string) ($built['error'] ?? 'Could not build the Alibaba update.')];
        }

        $this->useIcbuRest();
        $raw = $this->callRestGateway('/icbu/product/schema/update', [
            'xml' => $built['xml'],
            'product_id' => $productId,
            'cat_id' => $catId,
            'language' => 'en_US',
        ]);
        if (empty($raw['success'])) {
            return ['success' => false, 'message' => $this->icbuErrorMessage($raw)];
        }

        return ['success' => true, 'message' => $okMessage, 'product_id' => $productId];
    }

    /** Listing Manager: title push (Alibaba allows 128 characters). */
    public function updateTitle(string $productId, string $title, ?string $language = 'en'): array
    {
        $title = mb_substr(trim($title), 0, 128);
        if (trim($productId) === '' || $title === '') {
            return ['success' => false, 'message' => 'SKU (or Alibaba product_id) and title are required.'];
        }

        $res = $this->pushSchemaPart(
            $productId,
            fn (string $xml): array => \App\Support\Marketplace\AlibabaProductSchema::textFieldUpdateXml(
                $xml,
                \App\Support\Marketplace\AlibabaProductSchema::TITLE_IDS,
                $title,
                '/^(product)?(title|subject|name)$/',
                'title'
            ),
            'Alibaba title updated.'
        );
        if (! empty($res['success'])) {
            $this->saveMetricField($productId, 'product_name', $title);
        }

        return $res;
    }

    /** Listing Manager: long description push (HTML for a rich text field, plain text otherwise). */
    public function updateProductDescription(string $identifier, string $description, mixed $language = null): array
    {
        $description = trim($description);
        if (trim($identifier) === '' || $description === '') {
            return ['success' => false, 'message' => 'SKU (or Alibaba product_id) and description are required.'];
        }

        return $this->pushSchemaPart(
            $identifier,
            fn (string $xml): array => \App\Support\Marketplace\AlibabaProductSchema::textFieldUpdateXml(
                $xml,
                \App\Support\Marketplace\AlibabaProductSchema::DESCRIPTION_IDS,
                $description,
                '/description|detail/',
                'description'
            ),
            'Alibaba description updated.'
        );
    }

    /** Listing Manager: unit price push (same route as the price push of the analytics page). */
    public function updatePrice(string $sku, float $price): array
    {
        if (! $this->isConfigured()) {
            return ['success' => false, 'message' => 'Alibaba API credentials missing. Set ALIBABA_APP_KEY, ALIBABA_APP_SECRET, and ALIBABA_ACCESS_TOKEN.'];
        }
        $productId = $this->alibabaProductIdFor($sku);
        if ($productId === '') {
            return ['success' => false, 'message' => 'Alibaba product_id not found for this SKU. Sync Alibaba listings first.'];
        }

        $res = $this->pushListedPrice($productId, $price, preg_match('/^\d{6,}$/', trim($sku)) === 1 ? null : trim($sku));
        if (! empty($res['success'])) {
            $this->saveMetricField($sku, 'price', round($price, 2));

            return ['success' => true, 'message' => 'Alibaba price updated to $'.number_format($price, 2).'.', 'product_id' => $productId];
        }

        return ['success' => false, 'message' => (string) ($res['message'] ?? 'Alibaba price update failed.')];
    }

    /** Alibaba.com listings have no bullet point field; the bullets travel inside the description. */
    public function updateBulletPoints(string $identifier, string $bulletPoints, ?string $language = 'en'): array
    {
        return ['success' => false, 'message' => 'Alibaba.com has no bullet points field. Bullets are not pushed; put them in the description.'];
    }

    public function updateVideos(string $identifier, array $videos, string $mode = 'replace'): array
    {
        return ['success' => false, 'message' => 'Alibaba video update is not supported from the app yet. Upload the video in the Alibaba.com product editor.'];
    }

    /**
     * Listing Manager category box: Alibaba has no keyword category search for the app, so a typed id is accepted
     * as it is; an empty id copies the category of a listed SKU of the same parent at publish.
     *
     * @return array{success: bool, categories: list<array{id: string, path: string, name: string}>, message?: string}
     */
    public function searchListingCategories(string $query, string $title = ''): array
    {
        $q = trim($query);
        if ($q !== '' && preg_match('/^\d+$/', $q) === 1) {
            return ['success' => true, 'categories' => [self::listingCategoryRow((int) $q, 'Alibaba category '.$q)]];
        }

        return [
            'success' => true,
            'categories' => [],
            'message' => 'Alibaba has no keyword category search here. Type the Alibaba category ID, or leave it empty to copy the category of a listed SKU of the same parent.',
        ];
    }

    private function saveMetricField(string $identifier, string $column, mixed $value): void
    {
        try {
            $row = $this->findChannelMetricRow(trim($identifier));
            if ($row && isset($row->sku) && \Illuminate\Support\Facades\Schema::hasColumn('alibaba_metrics', $column)) {
                \Illuminate\Support\Facades\DB::table('alibaba_metrics')->where('sku', $row->sku)->update([$column => $value]);
            }
        } catch (\Throwable) {
            // the live listing is already changed; a local cache miss must not turn that into a failure
        }
    }

    /**
     * Incremental schema XML that sets the buyer-facing unit price.
     * Range (FOB) listings are pushed as SKU pricing, not range_min / range_max.
     * Ladder listings change only the MOQ tier.
     *
     * @param  array<string, mixed>  $product
     */
    public function listedPriceUpdateXml(array $product, float $price, ?string $sku = null): string
    {
        $price = round($price, 2);
        if ($price < 0.01 || $price > 9999999) {
            throw new \InvalidArgumentException('Alibaba price must be between 0.01 and 9999999.00.');
        }

        $type = $this->listedPriceType($product);
        $amount = number_format($price, 2, '.', '');

        // A sourcing listing with no SKU code has one FOB price. Bundle / ladder XML turns that into a
        // min–max range and Alibaba takes the listing offline (display=N, status=modified).
        if (! $this->icbuHasRealSkuCodes($product)) {
            $priceType = strtolower(trim((string) ($product['priceType'] ?? $product['price_type'] ?? '')));
            $productType = strtolower(trim((string) ($product['productType'] ?? $product['product_type'] ?? '')));
            if ($priceType === 'fob_price' || $productType === 'sourcing') {
                return $this->fobPriceXml($product, $amount);
            }
        }

        if (AlibabaBundleDiscountRule::hasSaved()) {
            $bundleXml = $this->bundleLadderXml($product, $price, AlibabaBundleDiscountRule::load(), $sku);
            if ($bundleXml !== null) {
                return $bundleXml;
            }
        }

        if ($type === 'ladder') {
            return $this->ladderPriceXml($product, $amount, $sku);
        }

        return $this->skuPriceXml($product, $amount, $sku);
    }

    /**
     * Push Buy 2 / Buy 3 / Buy 4 ladder prices for one listing.
     *
     * @param  array{buy2?: mixed, buy3?: mixed, buy4?: mixed}  $discounts
     * @return array{success?: bool, skipped?: bool, message?: string, product_id?: string, price?: float}
     */
    public function pushBundleDiscount(string $productId, array $discounts): array
    {
        $productId = trim($productId);
        if ($productId === '') {
            return ['success' => false, 'message' => 'Alibaba product id is missing.'];
        }
        if (! $this->isConfigured()) {
            return ['success' => false, 'message' => 'Alibaba API credentials missing. Set ALIBABA_APP_KEY, ALIBABA_APP_SECRET, and ALIBABA_ACCESS_TOKEN.'];
        }

        $info = $this->getProductInfo($productId);
        if (empty($info['success'])) {
            return ['success' => false, 'message' => (string) ($info['message'] ?? 'Alibaba product lookup failed.')];
        }

        $product = is_array($info['data'] ?? null) ? $info['data'] : [];
        $catId = $product['categoryId'] ?? $product['category_id'] ?? $product['catId'] ?? null;
        if ($catId === null || $catId === '') {
            $hasBody = isset($product['subject']) || isset($product['productSku']) || isset($product['product_sku']);
            if (! $hasBody) {
                return [
                    'skipped' => true,
                    'success' => false,
                    'message' => 'Alibaba has no product for id '.$productId.' (listing deleted, offline or re-created).',
                ];
            }

            return ['success' => false, 'message' => 'Alibaba category id is missing for this listing.'];
        }

        $unit = $this->bundleUnitPrice($product);
        if (! ($unit > 0)) {
            return ['success' => false, 'message' => 'Alibaba listing price could not be read.'];
        }

        try {
            $xml = $this->bundleLadderXml($product, $unit, $discounts);
        } catch (\InvalidArgumentException $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
        if ($xml === null) {
            return [
                'skipped' => true,
                'success' => false,
                'message' => 'This listing has SKUs with different prices, so one quantity ladder cannot be set.',
            ];
        }

        $this->useIcbuRest();
        $raw = $this->callRestGateway('/icbu/product/schema/update', [
            'xml' => $xml,
            'product_id' => $productId,
            'cat_id' => (string) $catId,
            'language' => 'en_US',
        ]);
        if (empty($raw['success'])) {
            return ['success' => false, 'message' => $this->icbuErrorMessage($raw)];
        }

        return [
            'success' => true,
            'product_id' => $productId,
            'price' => round($unit, 2),
        ];
    }

    /**
     * Ladder XML for Bundle Discount. Null when the listing cannot take one shared ladder.
     *
     * @param  array<string, mixed>  $product
     * @param  array<string, mixed>  $discounts
     */
    public function bundleLadderXml(array $product, float $unitPrice, array $discounts, ?string $sku = null): ?string
    {
        if (! $this->bundleCanShareLadder($product)) {
            return null;
        }
        $moq = $this->bundleMoq($product);
        $tiers = AlibabaBundleDiscountRule::ladderTiers($unitPrice, $discounts, $moq);
        if (count($tiers) < 2) {
            throw new \InvalidArgumentException('Alibaba Bundle Discount needs at least Buy 2 below the listing price.');
        }

        $productType = strtolower(trim((string) ($product['productType'] ?? $product['product_type'] ?? '')));
        $typeField = $productType !== '' && $productType !== 'sourcing' ? 'marketPrice' : 'scPrice';
        $steps = '';
        foreach (array_values($tiers) as $index => $tier) {
            $steps .= '<field id="ladderPrice_'.$index.'" type="complex"><complex-value>'
                .'<field id="quantity" type="input"><value>'.$tier['qty'].'</value></field>'
                .'<field id="price" type="input"><value>'.$tier['price'].'</value></field>'
                .'</complex-value></field>';
        }

        return '<itemSchema>'
            .'<field id="'.$typeField.'" type="singleCheck"><value>1</value></field>'
            .'<field id="ladderPrice" type="complex"><complex-value>'.$steps.'</complex-value></field>'
            .'</itemSchema>';
    }

    /**
     * @param  array<string, mixed>  $product
     */
    protected function bundleCanShareLadder(array $product): bool
    {
        $nodes = $this->skuDefinitionNodes($product);
        if (count($nodes) <= 1) {
            return true;
        }
        $prices = [];
        foreach ($nodes as $node) {
            $price = $this->listedSkuPrice($node);
            if ($price > 0) {
                $prices[] = round($price, 2);
            }
        }
        if ($prices === []) {
            return true;
        }

        return max($prices) - min($prices) < 0.02;
    }

    /**
     * @param  array<string, mixed>  $product
     */
    protected function bundleUnitPrice(array $product, ?string $sku = null): float
    {
        $want = strtoupper(trim((string) $sku));
        $nodes = $this->skuDefinitionNodes($product);
        foreach ($nodes as $node) {
            $code = (string) ($node['skuCode'] ?? $node['sku_code'] ?? '');
            if ($want !== '' && $this->alibabaSkuIsTarget($want, $code, $nodes)) {
                $price = $this->listedSkuPrice($node);
                if ($price > 0) {
                    return $price;
                }
            }
        }
        foreach ($nodes as $node) {
            $price = $this->listedSkuPrice($node);
            if ($price > 0) {
                return $price;
            }
        }
        $wholesale = $product['wholesaleTrade']['price'] ?? $product['wholesale_trade']['price'] ?? null;

        return $this->icbuMoney($wholesale);
    }

    /**
     * @param  array<string, mixed>  $product
     */
    protected function bundleMoq(array $product): int
    {
        $raw = $product['wholesaleTrade']['minOrderQuantity']
            ?? $product['wholesale_trade']['min_order_quantity']
            ?? $product['sourcingTrade']['minOrderQuantity']
            ?? $product['sourcing_trade']['min_order_quantity']
            ?? 1;
        $moq = is_numeric($raw) ? (int) $raw : 1;

        return max(1, $moq);
    }

    /**
     * Push the listing unit price through /icbu/product/schema/update.
     *
     * @return array{success: bool, message?: string, price?: float, product_id?: string}
     */
    public function pushListedPrice(string $productId, float $price, ?string $sku = null): array
    {
        $productId = trim($productId);
        if ($productId === '') {
            return ['success' => false, 'message' => 'Alibaba product id is missing.'];
        }

        $info = $this->getProductInfo($productId);
        if (empty($info['success'])) {
            return ['success' => false, 'message' => (string) ($info['message'] ?? 'Alibaba product lookup failed.')];
        }

        $product = is_array($info['data'] ?? null) ? $info['data'] : [];
        $catId = $product['categoryId'] ?? $product['category_id'] ?? $product['catId'] ?? null;
        if ($catId === null || $catId === '') {
            // Alibaba answers a deleted / offline / re-created listing with an empty product (code + request id only).
            // That is not a transient failure: the stored product id is dead until the listing is synced or relisted.
            $hasBody = isset($product['subject']) || isset($product['productSku']) || isset($product['product_sku']);
            if (! $hasBody) {
                return [
                    'success' => false,
                    'message' => 'Alibaba has no product for id '.$productId.' (listing deleted, offline or re-created). Price not pushed; fix or relist the product on Alibaba.',
                ];
            }

            return ['success' => false, 'message' => 'Alibaba category id is missing for this listing.'];
        }

        try {
            $xml = $this->listedPriceUpdateXml($product, $price, $sku);
        } catch (\InvalidArgumentException $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        $this->useIcbuRest();
        $raw = $this->callRestGateway('/icbu/product/schema/update', [
            'xml' => $xml,
            'product_id' => $productId,
            'cat_id' => (string) $catId,
            'language' => 'en_US',
        ]);
        if (empty($raw['success'])) {
            return ['success' => false, 'message' => $this->icbuErrorMessage($raw)];
        }

        return [
            'success' => true,
            'product_id' => $productId,
            'price' => round($price, 2),
        ];
    }

    /**
     * Range (FOB) schema for sourcing listings that have no SKUs (one FOB price, min = max).
     * Used by skuPriceXml() when the listing has no SKU nodes.
     *
     * @param  array<string, mixed>  $product
     */
    protected function fobPriceXml(array $product, string $amount): string
    {
        $sourcing = $product['sourcingTrade'] ?? $product['sourcing_trade'] ?? [];
        if (! is_array($sourcing)) {
            $sourcing = [];
        }
        $currency = strtoupper(trim((string) ($sourcing['fobCurrency'] ?? $sourcing['fob_currency'] ?? 'USD')));
        if ($currency === '') {
            $currency = 'USD';
        }
        $unit = [
            'USD' => '1',
            'RMB' => '2',
            'CNY' => '2',
            'EUR' => '3',
            'GBP' => '5',
            'JPY' => '6',
            'NTD' => '11',
            'HKD' => '12',
            'NZD' => '13',
            'SGD' => '14',
        ][$currency] ?? null;
        if ($unit === null) {
            throw new \InvalidArgumentException('Alibaba FOB currency '.$currency.' cannot be pushed.');
        }

        $moqXml = '';
        $moqRaw = $sourcing['minOrderQuantity'] ?? $sourcing['min_order_quantity'] ?? null;
        if (is_numeric($moqRaw) && (float) $moqRaw > 0) {
            $moq = rtrim(rtrim(number_format((float) $moqRaw, 2, '.', ''), '0'), '.');
            $moqXml = '<field id="minOrderQuantity" type="input"><value>'.$moq.'</value></field>';
        }

        return '<itemSchema>'
            .'<field id="scPrice" type="singleCheck"><value>2</value></field>'
            .'<field id="fob" type="complex"><complex-value>'
            .'<field id="range_min" type="input"><value>'.$amount.'</value></field>'
            .'<field id="range_max" type="input"><value>'.$amount.'</value></field>'
            .'<field id="unit_type" type="singleCheck"><value>'.$unit.'</value></field>'
            .'</complex-value></field>'
            .$moqXml
            .'</itemSchema>';
    }

    /**
     * Wholesale SKU price. Every SKU id is sent so a sibling price is kept.
     * The matching SKU, or the only SKU on the listing, receives the new price.
     *
     * @param  array<string, mixed>  $product
     */
    protected function skuPriceXml(array $product, string $amount, ?string $sku): string
    {
        $nodes = $this->skuDefinitionNodes($product);
        if ($nodes === []) {
            $priceType = strtolower(trim((string) ($product['priceType'] ?? $product['price_type'] ?? '')));
            $productType = strtolower(trim((string) ($product['productType'] ?? $product['product_type'] ?? '')));
            if ($priceType === 'fob_price' || $productType === 'sourcing') {
                // A sourcing listing has one FOB price and no SKUs: set the FOB range (min = max = the price).
                // Verified live on Alibaba: schema/update accepts this and the listing then shows fobMinPrice/fobMaxPrice.
                return $this->fobPriceXml($product, $amount);
            }
            throw new \InvalidArgumentException('Alibaba SKU prices could not be read for this listing.');
        }

        $want = strtoupper(trim((string) $sku));
        $catalog = $this->skuAttributeCatalog($product);
        $values = '';
        $changed = false;
        $sawTargetWithoutId = false;
        $saleProps = [];
        foreach ($nodes as $node) {
            $code = (string) ($node['skuCode'] ?? $node['sku_code'] ?? '');
            $skuId = trim((string) ($node['skuId'] ?? $node['sku_id'] ?? ''));
            $isTarget = $this->alibabaSkuIsTarget($want, $code, $nodes);
            $hasId = $skuId !== '' && preg_match('/^\d+$/', $skuId) === 1;
            if (! $hasId) {
                if ($isTarget) {
                    $sawTargetWithoutId = true;
                }
                continue;
            }
            if ($isTarget) {
                $nodePrice = $amount;
                $changed = true;
            } else {
                $kept = $this->listedSkuPrice($node);
                if (! ($kept > 0)) {
                    throw new \InvalidArgumentException('Another SKU on this Alibaba listing has no price, so the update was not sent.');
                }
                $nodePrice = number_format($kept, 2, '.', '');
            }
            $props = $this->skuPropFields($node, $catalog);
            $values .= '<complex-values>'
                .'<field id="skuId" type="input"><value>'.$skuId.'</value></field>'
                .'<field id="price" type="input"><value>'.$nodePrice.'</value></field>'
                .$this->skuOuterIdField($node)
                .$this->skuStockField($node)
                .$props['xml']
                .'</complex-values>';
            foreach ($props['pairs'] as $pair) {
                $saleKey = $pair['id']."\0".$pair['value_id'];
                $saleProps[$saleKey] = $pair;
            }
        }
        if (! $changed) {
            throw new \InvalidArgumentException($sawTargetWithoutId
                ? 'Alibaba SKU id is missing, so this SKU price was not pushed.'
                : 'This SKU was not found on the Alibaba listing, so its price was not pushed.');
        }

        $productType = strtolower(trim((string) ($product['productType'] ?? $product['product_type'] ?? '')));
        $typeField = $productType !== '' && $productType !== 'sourcing' ? 'marketPrice' : 'scPrice';

        // Order products (marketPrice): 1 = ladder price, 2 = SKU price. Alibaba rejects 3 for marketPrice with
        // "marketPrice: input value not in expected range", so every SKU price push failed.
        $typeValue = $typeField === 'marketPrice' ? '2' : '3';

        return '<itemSchema>'
            .'<field id="'.$typeField.'" type="singleCheck"><value>'.$typeValue.'</value></field>'
            .$this->salePropField($saleProps)
            .'<field id="sku" type="multiComplex">'.$values.'</field>'
            .'</itemSchema>';
    }

    /**
     * @param  array<string, mixed>  $product
     * @return array<string, array{id: string, name: string, values: array<string, string>}>
     */
    protected function skuAttributeCatalog(array $product): array
    {
        $bag = $product['productSku']['skuAttributes']
            ?? $product['productSku']['sku_attributes']
            ?? $product['product_sku']['skuAttributes']
            ?? $product['product_sku']['sku_attributes']
            ?? [];
        if (is_array($bag) && $bag !== [] && ! array_is_list($bag)) {
            $bag = [$bag];
        }
        if (! is_array($bag)) {
            return [];
        }

        $catalog = [];
        foreach ($bag as $attr) {
            if (! is_array($attr)) {
                continue;
            }
            $id = trim((string) ($attr['attributeId'] ?? $attr['attribute_id'] ?? ''));
            $name = trim((string) ($attr['attributeName'] ?? $attr['attribute_name'] ?? ''));
            if ($id === '') {
                continue;
            }
            $values = $attr['values'] ?? [];
            if (is_array($values) && $values !== [] && ! array_is_list($values)) {
                $values = [$values];
            }
            $valueMap = [];
            foreach (is_array($values) ? $values : [] as $value) {
                if (! is_array($value)) {
                    continue;
                }
                $valueId = trim((string) ($value['valueId'] ?? $value['value_id'] ?? ''));
                if ($valueId === '') {
                    continue;
                }
                $valueName = trim((string) (
                    $value['systemValueName']
                    ?? $value['system_value_name']
                    ?? $value['valueName']
                    ?? $value['value_name']
                    ?? $value['customValueName']
                    ?? ''
                ));
                $valueMap[$valueId] = $valueName;
            }
            $catalog[$id] = ['id' => $id, 'name' => $name, 'values' => $valueMap];
        }

        return $catalog;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, array{id: string, name: string, values: array<string, string>}>  $catalog
     * @return array{xml: string, pairs: list<array{id: string, name: string, value_id: string, value_name: string}>}
     */
    protected function skuPropFields(array $node, array $catalog): array
    {
        $pairs = [];
        $present = [];
        foreach ($node as $key => $value) {
            if (is_string($key) && preg_match('/^attr\d+Value$/', $key) === 1 && is_array($value)) {
                foreach (array_keys($value) as $attrId) {
                    $present[trim((string) $attrId)] = true;
                }
            }
        }
        // A seller-defined (negative id) attribute with a system twin is sent as the system attribute.
        // Alibaba answers a custom id such as -10001 "Material" with "SYS_ERROR", so the price never saves.
        // Any other seller-defined attribute (Size, Type, QUANTITY, PACK, Wattage, Capacity, Impedance ...) fails the same
        // way, so it is sent under an unused system attribute id (Size first). Alibaba accepts the seller's own value id
        // and name under it; verified live for Size/Type/QUANTITY/PACK/Wattage listings.
        $systemTwin = ['color' => '191288010', 'material' => '191284014'];
        $systemFallback = ['191284006', '191288010', '191284014'];
        foreach ($node as $key => $value) {
            if (! is_string($key) || preg_match('/^attr\d+Value$/', $key) !== 1 || ! is_array($value)) {
                continue;
            }
            foreach ($value as $attrId => $valueId) {
                $attrId = trim((string) $attrId);
                $valueId = trim((string) $valueId);
                if ($attrId === '' || $valueId === '') {
                    continue;
                }
                $known = $catalog[$attrId] ?? null;
                $name = is_array($known) ? (string) $known['name'] : '';
                $valueName = is_array($known) ? (string) ($known['values'][$valueId] ?? '') : '';
                $twin = $systemTwin[strtolower($name)] ?? null;
                if ((int) $attrId < 0) {
                    if ($twin === null || isset($present[$twin])) {
                        $twin = null;
                        foreach ($systemFallback as $candidate) {
                            if (! isset($present[$candidate])) {
                                $twin = $candidate;
                                break;
                            }
                        }
                    }
                    if ($twin !== null) {
                        $attrId = $twin;
                        $present[$twin] = true;
                    }
                }
                $pairs[] = [
                    'id' => $attrId,
                    'name' => $name,
                    'value_id' => $valueId,
                    'value_name' => $valueName,
                ];
            }
        }
        if ($pairs === []) {
            return ['xml' => '', 'pairs' => []];
        }

        $values = '';
        foreach ($pairs as $pair) {
            $values .= '<value propId="'.$this->xmlText($pair['id']).'"'
                .' propName="p-'.$this->xmlText($pair['id']).'"'
                .' propValueId="'.$this->xmlText($pair['value_id']).'"'
                .' propValueName="'.$this->xmlText($pair['value_name']).'">'
                .$this->xmlText($pair['id'].':'.$pair['value_id'])
                .'</value>';
        }

        return [
            'xml' => '<field id="props" type="multiInput"><values>'.$values.'</values></field>',
            'pairs' => $pairs,
        ];
    }

    /**
     * @param  array<string, array{id: string, name: string, value_id: string, value_name: string}>  $pairs
     */
    protected function salePropField(array $pairs): string
    {
        if ($pairs === []) {
            return '';
        }
        $grouped = [];
        foreach ($pairs as $pair) {
            $grouped[$pair['id']]['name'] = $pair['name'];
            $grouped[$pair['id']]['values'][$pair['value_id']] = $pair['value_name'];
        }
        $fields = '';
        foreach ($grouped as $id => $group) {
            $values = '';
            foreach ($group['values'] as $valueId => $valueName) {
                $input = $valueName !== '' ? ' inputValue="'.$this->xmlText($valueName).'"' : '';
                $values .= '<value'.$input.'>'.$this->xmlText((string) $valueId).'</value>';
            }
            $name = $group['name'] !== '' ? ' name="'.$this->xmlText($group['name']).'"' : '';
            $fields .= '<field id="p-'.$this->xmlText((string) $id).'"'.$name.' type="multiCheck"><values>'.$values.'</values></field>';
        }

        return '<field id="saleProp" type="complex"><complex-value>'.$fields.'</complex-value></field>';
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function skuOuterIdField(array $node): string
    {
        $code = trim((string) ($node['skuCode'] ?? $node['sku_code'] ?? ''));
        if ($code === '') {
            return '';
        }

        return '<field id="skuOuterId" type="input"><value>'.$this->xmlText($code).'</value></field>';
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function skuStockField(array $node): string
    {
        $list = $node['inventoryDTOList'] ?? $node['inventory_dto_list'] ?? [];
        if (is_array($list) && $list !== [] && ! array_is_list($list)) {
            $list = [$list];
        }
        if (! is_array($list) || $list === []) {
            return '';
        }
        $values = '';
        foreach ($list as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $qty = $entry['inventory'] ?? $entry['amount'] ?? null;
            $warehouse = trim((string) ($entry['storeCode'] ?? $entry['store_code'] ?? $entry['warehouseCode'] ?? ''));
            if (! is_numeric($qty) || $warehouse === '') {
                continue;
            }
            $amount = (string) max(0, (int) $qty);
            $values .= '<value srcValue="'.$this->xmlText($amount).'" warehouseCode="'.$this->xmlText($warehouse).'">'.$this->xmlText($amount).'</value>';
        }
        if ($values === '') {
            return '';
        }

        return '<field id="skuStock" type="multiInput"><values>'.$values.'</values></field>';
    }

    protected function xmlText(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param  array<string, mixed>  $product
     * @return list<array<string, mixed>>
     */
    /** True when the listing has at least one seller SKU code. A ladder write can leave skuId -1 and no code. */
    protected function icbuHasRealSkuCodes(array $product): bool
    {
        $productId = trim((string) ($product['id'] ?? $product['productId'] ?? $product['product_id'] ?? ''));
        foreach ($this->skuDefinitionNodes($product) as $node) {
            $code = trim((string) ($node['skuCode'] ?? $node['sku_code'] ?? ''));
            if ($code !== '' && ($productId === '' || strcasecmp($code, $productId) !== 0)) {
                return true;
            }
        }

        return false;
    }

    protected function skuDefinitionNodes(array $product): array
    {
        $skuBag = $product['productSku']['skus'] ?? $product['product_sku']['skus'] ?? [];
        if (isset($skuBag['skuDefinition']) && is_array($skuBag['skuDefinition'])) {
            $skuBag = $skuBag['skuDefinition'];
        } elseif (isset($skuBag['sku_definition']) && is_array($skuBag['sku_definition'])) {
            $skuBag = $skuBag['sku_definition'];
        }
        if (is_array($skuBag) && $skuBag !== [] && ! array_is_list($skuBag)) {
            $skuBag = [$skuBag];
        }
        if (! is_array($skuBag)) {
            return [];
        }

        $nodes = [];
        foreach ($skuBag as $node) {
            if (is_array($node)) {
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    /**
     * @param  array<string, mixed>  $product
     */
    protected function ladderPriceXml(array $product, string $amount, ?string $sku): string
    {
        $tiers = $this->ladderTiers($product, $sku);
        if ($tiers === []) {
            throw new \InvalidArgumentException('Alibaba ladder prices could not be read for this listing.');
        }

        usort($tiers, static fn (array $a, array $b): int => $a['qty'] <=> $b['qty']);
        $tiers[0]['price'] = $amount;

        $productType = strtolower(trim((string) ($product['productType'] ?? $product['product_type'] ?? '')));
        $typeField = $productType !== '' && $productType !== 'sourcing' ? 'marketPrice' : 'scPrice';
        $steps = '';
        foreach (array_values($tiers) as $index => $tier) {
            if ($index > 3) {
                break;
            }
            $steps .= '<field id="ladderPrice_'.$index.'" type="complex"><complex-value>'
                .'<field id="quantity" type="input"><value>'.$tier['qty'].'</value></field>'
                .'<field id="price" type="input"><value>'.$tier['price'].'</value></field>'
                .'</complex-value></field>';
        }

        return '<itemSchema>'
            .'<field id="'.$typeField.'" type="singleCheck"><value>1</value></field>'
            .'<field id="ladderPrice" type="complex"><complex-value>'.$steps.'</complex-value></field>'
            .'</itemSchema>';
    }

    /**
     * @param  array<string, mixed>  $product
     * @return list<array{qty: int, price: string}>
     */
    protected function ladderTiers(array $product, ?string $sku): array
    {
        $want = strtoupper(trim((string) $sku));
        $bags = [];
        foreach (['wholesaleTrade', 'wholesale_trade'] as $key) {
            $trade = $product[$key] ?? null;
            if (is_array($trade)) {
                foreach (['ladderPrice', 'ladder_price', 'bulkDiscountPrices', 'bulk_discount_prices'] as $priceKey) {
                    if (isset($trade[$priceKey])) {
                        $bags[] = $trade[$priceKey];
                    }
                }
            }
        }
        foreach (['bulkDiscountPrices', 'bulk_discount_prices'] as $priceKey) {
            if (isset($product[$priceKey])) {
                $bags[] = $product[$priceKey];
            }
        }

        $skuBag = $product['productSku']['skus'] ?? $product['product_sku']['skus'] ?? [];
        if (isset($skuBag['skuDefinition']) && is_array($skuBag['skuDefinition'])) {
            $skuBag = $skuBag['skuDefinition'];
        } elseif (isset($skuBag['sku_definition']) && is_array($skuBag['sku_definition'])) {
            $skuBag = $skuBag['sku_definition'];
        }
        if (is_array($skuBag) && $skuBag !== [] && ! array_is_list($skuBag)) {
            $skuBag = [$skuBag];
        }
        $matched = [];
        $fallback = [];
        if (is_array($skuBag)) {
            foreach ($skuBag as $node) {
                if (! is_array($node)) {
                    continue;
                }
                $discounts = $node['bulkDiscountPrices'] ?? $node['bulk_discount_prices'] ?? null;
                if (! is_array($discounts)) {
                    continue;
                }
                $code = (string) ($node['skuCode'] ?? $node['sku_code'] ?? '');
                if ($want !== '' && $this->alibabaSkuIsTarget($want, $code, is_array($skuBag) ? $skuBag : [])) {
                    $matched[] = $discounts;
                } else {
                    $fallback[] = $discounts;
                }
            }
        }
        foreach ($want !== '' && $matched !== [] ? $matched : array_merge($bags, $fallback) as $bag) {
            $tiers = $this->normalizeLadderTiers($bag);
            if ($tiers !== []) {
                return $tiers;
            }
        }

        return [];
    }

    /**
     * @return list<array{qty: int, price: string}>
     */
    protected function normalizeLadderTiers(mixed $discounts): array
    {
        if (! is_array($discounts)) {
            return [];
        }
        if (isset($discounts['bulk_discount_price']) && is_array($discounts['bulk_discount_price'])) {
            $discounts = $discounts['bulk_discount_price'];
        }
        if (isset($discounts['price']) && ! array_is_list($discounts)) {
            $discounts = [$discounts];
        }

        $rows = [];
        foreach ($discounts as $row) {
            if (! is_array($row)) {
                continue;
            }
            $amount = $this->icbuMoney($row['price'] ?? null);
            $qty = $row['startQuantity'] ?? $row['start_quantity'] ?? $row['quantity'] ?? null;
            if ($amount <= 0 || ! is_numeric($qty) || (int) $qty < 1) {
                continue;
            }
            $rows[] = [
                'qty' => (int) $qty,
                'price' => number_format($amount, 2, '.', ''),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    protected function icbuErrorMessage(array $raw): string
    {
        $candidates = [
            $raw['response']['result']['message_info'] ?? null,
            $raw['data']['result']['message_info'] ?? null,
            $raw['response']['result']['message'] ?? null,
            $raw['message'] ?? null,
        ];
        foreach ($candidates as $message) {
            if (is_string($message) && trim($message) !== '') {
                $message = trim($message);
                if (stripos($message, 'PRODUCT_IN_AUDITING') !== false || stripos($message, 'under review') !== false) {
                    return 'Alibaba is still reviewing an earlier change to this listing (under review), so it refused this one. It clears by itself once Alibaba finishes the review; the push is retried automatically. (' . $message . ')';
                }

                return $message;
            }
        }

        return 'Alibaba price update failed.';
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    protected function schemaError(array $raw, string $fallback): string
    {
        $message = $this->icbuErrorMessage($raw);

        return $message === 'Alibaba price update failed.' ? $fallback : $message;
    }

    /**
     * schema/render and schema/add through every address form Alibaba uses. When all fail, the message lists what
     * each form answered (the first answer alone, "API Path is invalid", hid the real reason).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    protected function callSchemaApi(string $action, array $params): array
    {
        $attempts = [];
        $last = ['success' => false, 'message' => 'Alibaba API call failed.'];
        $calls = [
            ['rest', '/icbu/product/schema/'.$action],
            ['rest', '/alibaba/icbu/product/schema/'.$action],
            ['rest', 'alibaba.icbu.product.schema.'.$action],
            ['sync', 'alibaba.icbu.product.schema.'.$action],
        ];
        foreach ($calls as [$via, $name]) {
            $raw = $via === 'rest' ? $this->callRestGateway($name, $params) : $this->callSync($name, $params);
            if (empty($raw['success']) && preg_match('/parameter\s+["\x{201C}\x{2018}\']([a-z_]+)["\x{201D}\x{2019}\']\s+that is mandatory/iu', $this->icbuErrorMessage($raw), $m)) {
                // The path is right but Alibaba wants the fields wrapped in one JSON object named in the message
                // (render_request, add_request, ...).
                $wrapped = [$m[1] => $params];
                $raw = $via === 'rest' ? $this->callRestGateway($name, $wrapped) : $this->callSync($name, $wrapped);
                $attempts[] = $via.' '.$name.' wrapped in '.$m[1].': '.($raw['success'] ?? false ? 'ok' : $this->icbuErrorMessage($raw));
            }
            if (! empty($raw['success'])) {
                return $raw;
            }
            $last = $raw;
            $attempts[] = $via.' '.$name.': '.$this->icbuErrorMessage($raw);
            if ($this->isAuthError($raw) || ! empty($raw['network_error'])) {
                break;
            }
        }

        \Illuminate\Support\Facades\Log::warning('Alibaba schema '.$action.' failed', ['attempts' => $attempts]);

        // Prefer an answer that is not "path invalid" (that one says nothing about the real problem).
        $informative = null;
        foreach ($attempts as $line) {
            if (stripos($line, 'API Path is invalid') === false && stripos($line, 'InvalidApiPath') === false) {
                $informative = $line;
                break;
            }
        }
        $last = ['success' => false, 'message' => $informative ?? implode(' | ', array_unique($attempts))];

        return $last;
    }

    /**
     * Upload one photo to the Alibaba photo bank. A new product's images must be photo bank files (file id).
     *
     * @return array{success: bool, file_id?: string, url?: string, message: string}
     */
    public function uploadPhotobankImage(string $sourceUrl): array
    {
        $sourceUrl = trim($sourceUrl);
        if ($sourceUrl === '') {
            return ['success' => false, 'message' => 'Image URL is empty.'];
        }
        if ($this->appKey === '' || $this->appSecret === '' || empty($this->accessToken)) {
            return ['success' => false, 'message' => 'Alibaba app key / secret / token is missing.'];
        }
        $this->useIcbuRest();

        try {
            $download = \Illuminate\Support\Facades\Http::withoutVerifying()->timeout(30)->get($sourceUrl);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Could not download the photo: '.$e->getMessage()];
        }
        $bytes = (string) $download->body();
        if (! $download->successful() || $bytes === '') {
            return ['success' => false, 'message' => 'Could not download the photo (HTTP '.$download->status().').'];
        }
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string) parse_url($sourceUrl, PHP_URL_PATH))) ?: 'image.jpg';
        $info = @getimagesizefromstring($bytes);
        $mime = is_array($info) ? (string) ($info['mime'] ?? '') : '';
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/gif'], true) && function_exists('imagecreatefromstring')) {
            $image = @imagecreatefromstring($bytes);
            if ($image !== false) {
                ob_start();
                imagejpeg($image, null, 92);
                $converted = (string) ob_get_clean();
                if ($converted !== '') {
                    $bytes = $converted;
                    $mime = 'image/jpeg';
                    $name = pathinfo($name, PATHINFO_FILENAME).'.jpg';
                }
            }
        }
        if (preg_match('/\.(jpe?g|png|gif)$/i', $name) !== 1) {
            $name = pathinfo($name, PATHINFO_FILENAME).($mime === 'image/png' ? '.png' : ($mime === 'image/gif' ? '.gif' : '.jpg'));
        }

        $cacheKey = 'alibaba.photobank.method.v1';
        $methods = ['/icbu/photobank/upload', '/alibaba/icbu/photobank/upload', 'alibaba.icbu.photobank.upload'];
        $known = (string) \Illuminate\Support\Facades\Cache::get($cacheKey, '');
        if ($known !== '' && in_array($known, $methods, true)) {
            $methods = array_values(array_unique(array_merge([$known], $methods)));
        }

        $messages = [];
        foreach ($methods as $method) {
            $params = [
                'app_key' => $this->appKey,
                'method' => $method,
                'access_token' => (string) $this->accessToken,
                'sign_method' => 'sha256',
                'timestamp' => (string) (int) round(microtime(true) * 1000),
                'file_name' => $name,
            ];
            foreach ([$method, '/rest'] as $apiName) {
                $attempt = $params;
                ksort($attempt);
                $source = $apiName;
                foreach ($attempt as $key => $value) {
                    if ($value !== '') {
                        $source .= $key.$value;
                    }
                }
                $attempt['sign'] = strtoupper(hash_hmac('sha256', $source, $this->appSecret));

                $lock = $this->acquireGatewayTurn();
                if ($lock === null) {
                    return ['success' => false, 'message' => 'Alibaba is busy (rate limit). Try again in a few seconds.'];
                }
                try {
                    $response = \Illuminate\Support\Facades\Http::withoutVerifying()
                        ->connectTimeout(10)
                        ->timeout(40)
                        ->asMultipart()
                        ->attach('image_bytes', $bytes, $name)
                        ->post($this->restBase, $attempt);
                } catch (\Throwable $e) {
                    $messages[] = $method.': '.$e->getMessage();
                    continue 2;
                } finally {
                    try {
                        $lock->release();
                    } catch (\Throwable $e) {
                        // ignore
                    }
                }

                $json = $response->json();
                $fileId = '';
                $url = '';
                $walk = function ($node) use (&$walk, &$fileId, &$url): void {
                    if (! is_array($node)) {
                        return;
                    }
                    foreach ($node as $key => $value) {
                        $k = strtolower(str_replace('_', '', (string) $key));
                        if (! is_array($value)) {
                            if ($fileId === '' && $k === 'fileid' && trim((string) $value) !== '') {
                                $fileId = trim((string) $value);
                            }
                            if ($url === '' && in_array($k, ['photobankurl', 'url', 'imageurl', 'fileurl'], true) && preg_match('#^(https?:)?//#i', trim((string) $value)) === 1) {
                                $url = trim((string) $value);
                            }
                        } else {
                            $walk($value);
                        }
                    }
                };
                $walk(is_array($json) ? $json : []);
                if ($fileId !== '') {
                    \Illuminate\Support\Facades\Cache::forever($cacheKey, $method);

                    return ['success' => true, 'file_id' => $fileId, 'url' => $url, 'message' => ''];
                }
                $text = is_array($json) ? (string) json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $response->body();
                $messages[] = $method.' ('.$apiName.'): '.mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($text)) ?? ''), 0, 220);
            }
        }

        \Illuminate\Support\Facades\Log::warning('Alibaba photobank upload failed', ['source' => mb_substr($sourceUrl, 0, 200), 'attempts' => $messages]);

        return ['success' => false, 'message' => 'Alibaba photo bank upload: '.implode(' | ', array_slice(array_unique($messages), 0, 3))];
    }

    protected function useIcbuRest(): void
    {
        if (! str_contains($this->restBase, 'openapi-api.alibaba.com')) {
            $this->restBase = 'https://openapi-api.alibaba.com/rest';
        }
    }

    /**
     * Full schema XML of a live product. Used to clone a listed sibling when adding a Missing L SKU.
     *
     * @return array{success: bool, message?: string, xml?: string, data?: mixed}
     */
    public function productSchemaXml(string $productId): array
    {
        $productId = trim($productId);
        if ($productId === '') {
            return ['success' => false, 'message' => 'Alibaba product id is missing.'];
        }

        $this->useIcbuRest();
        $params = [
            'product_id' => $productId,
            'language' => 'en_US',
        ];
        $raw = $this->callSchemaApi('get', $params);
        $getMessage = empty($raw['success']) ? $this->icbuErrorMessage($raw) : '';
        if (empty($raw['success'])) {
            // Some apps only have the "render" form of this call (product_id in, product schema out).
            $raw = $this->callSchemaApi('render', $params);
        }
        if (empty($raw['success'])) {
            return ['success' => false, 'message' => 'schema/get: '.$getMessage.' | schema/render: '.$this->schemaError($raw, 'Alibaba did not return a product schema to copy.')];
        }

        $xml = \App\Support\Marketplace\AlibabaProductSchema::xmlFromPayload($raw);
        if ($xml === '') {
            return ['success' => false, 'message' => 'Alibaba did not return a product schema to copy.'];
        }

        return ['success' => true, 'xml' => $xml, 'data' => $raw['data'] ?? null];
    }

    /**
     * Empty schema for a category when no listed sibling exists to copy.
     *
     * @return array{success: bool, message?: string, xml?: string}
     */
    public function renderCategorySchema(string $catId): array
    {
        $catId = trim($catId);
        if ($catId === '' || ! ctype_digit($catId)) {
            return ['success' => false, 'message' => 'Alibaba category id is missing.'];
        }

        $this->useIcbuRest();
        $withLang = ['cat_id' => $catId, 'language' => 'en_US'];
        // Which call hands out a category's empty form differs between apps: try each until one returns the form.
        $tries = [
            ['get', $withLang],
            ['get', ['cat_id' => $catId]],
            ['render', $withLang],
            ['render', ['cat_id' => $catId]],
        ];
        $messages = [];
        foreach ($tries as [$action, $params]) {
            $raw = $this->callSchemaApi($action, $params);
            if (! empty($raw['success'])) {
                $xml = \App\Support\Marketplace\AlibabaProductSchema::xmlFromPayload($raw);
                if ($xml !== '') {
                    return ['success' => true, 'xml' => $xml];
                }
                $messages[] = 'schema/'.$action.': no form in the answer';
                continue;
            }
            $messages[] = 'schema/'.$action.': '.$this->schemaError($raw, 'no answer');
            if ($this->isAuthError($raw) || ! empty($raw['network_error'])) {
                break;
            }
        }

        \Illuminate\Support\Facades\Log::warning('Alibaba category form failed', ['cat_id' => $catId, 'attempts' => $messages]);

        return ['success' => false, 'message' => 'Alibaba category form: '.implode(' | ', array_values(array_unique($messages)))];
    }

    /**
     * Create a product from schema XML.
     *
     * @return array{success: bool, message?: string, product_id?: string, data?: mixed}
     */
    public function addProductSchema(string $catId, string $xml): array
    {
        $catId = trim($catId);
        $xml = trim($xml);
        if ($catId === '' || ! ctype_digit($catId)) {
            return ['success' => false, 'message' => 'Alibaba category id is missing.'];
        }
        if ($xml === '' || ! str_contains($xml, '<field')) {
            return ['success' => false, 'message' => 'Alibaba product schema is empty.'];
        }

        $this->useIcbuRest();
        $params = [
            'cat_id' => $catId,
            'xml' => $xml,
            'language' => 'en_US',
        ];
        $raw = $this->callSchemaApi('add', $params);
        if (empty($raw['success'])) {
            return ['success' => false, 'message' => 'Alibaba create product (schema/add): '.$this->schemaError($raw, 'Alibaba did not create the product.')];
        }

        $productId = \App\Support\Marketplace\AlibabaProductSchema::productIdFromPayload($raw);
        if ($productId === '') {
            \Illuminate\Support\Facades\Log::warning('Alibaba schema add answer without a product id', ['raw' => mb_substr((string) json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 3000)]);
        }

        return [
            'success' => $productId !== '',
            'message' => $productId !== '' ? '' : 'Alibaba accepted the product but did not return a product id. Answer: '.mb_substr((string) json_encode($raw['data'] ?? $raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 400),
            'product_id' => $productId !== '' ? $productId : null,
            'data' => $raw['data'] ?? null,
        ];
    }
}
