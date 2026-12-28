<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Services\Support\SavesMarketplaceVideoMetrics;
use App\Services\Support\VideoMasterMarketplaceMethods;
use App\Support\Marketplace\ChannelListingRegistry;

/**
 * Thin client for the Newegg Marketplace API.
 *
 * Auth model (per Newegg docs):
 *   - Authorization header -> API Key
 *   - SecretKey header     -> Secret Key
 *   - sellerid query param -> Seller ID (required on most endpoints)
 *
 * IMPORTANT: api.newegg.com is behind Cloudflare. Requests from a
 * non-whitelisted IP get a 403 "managed challenge" HTML page (not JSON).
 * Whitelist the calling server's IP in the Newegg Seller Portal.
 */
class NeweggApiService
{
    use SavesMarketplaceVideoMetrics;
    use VideoMasterMarketplaceMethods;

    protected ?string $sellerId;
    protected ?string $apiKey;
    protected ?string $secretKey;
    protected string $baseUrl;
    protected int $timeout;
    protected int $connectTimeout;

    /** @var list<string> Sources tried by the last lookupItemSubcategoryId() call. */
    protected array $lastSubcategorySources = [];

    public function __construct()
    {
        $this->sellerId       = config('services.newegg.seller_id');
        $this->apiKey         = config('services.newegg.api_key');
        $this->secretKey      = config('services.newegg.secret_key');
        $this->baseUrl        = rtrim((string) config('services.newegg.base_url', 'https://api.newegg.com'), '/');
        $this->timeout        = (int) config('services.newegg.http_timeout', 60);
        $this->connectTimeout = (int) config('services.newegg.connect_timeout', 15);

        if (!$this->apiKey || !$this->secretKey) {
            Log::warning('Newegg API credentials not configured. Set NEWEGG_API_KEY and NEWEGG_SECRET_KEY in .env');
        }
    }

    /**
     * Service Status API — the standard connectivity/auth test endpoint.
     *
     * URL format (per Newegg docs):
     *   GET https://api.newegg.com/marketplace/{servicegroup}/servicestatus?sellerid=XXXX
     *
     * $servicegroup is one of: contentmgmt, ordermgmt, reportmgmt, sellermgmt, ...
     * URLs must be all lowercase (Seller ID excepted).
     *
     * @return array{ok:bool,status:int,blocked_by_cloudflare:bool,json:?array,raw:string,error:?string}
     */
    public function getServiceStatus(string $servicegroup = 'contentmgmt'): array
    {
        $servicegroup = strtolower(trim($servicegroup));

        return $this->request('GET', "/marketplace/{$servicegroup}/servicestatus");
    }

    /**
     * Get Order Information.
     *   PUT /marketplace/ordermgmt/order/orderinfo?sellerid=XXXX&version=NNN
     *
     * Pass any subset of Newegg RequestCriteria fields, e.g.:
     *   ['Status' => 0, 'OrderDateFrom' => '2026-05-01 00:00:00', 'OrderDateTo' => '2026-06-01 00:00:00']
     *
     * Dates must be Pacific Standard Time.
     *
     * @param  array<string,mixed>  $criteria
     * @return array{ok:bool,status:int,blocked_by_cloudflare:bool,json:?array,raw:string,error:?string}
     */
    public function getOrders(array $criteria = [], int $pageIndex = 1, int $pageSize = 100, string $version = '315'): array
    {
        $body = [
            'OperationType' => 'GetOrderInfoRequest',
            'RequestBody'   => [
                'PageIndex'       => (string) $pageIndex,
                'PageSize'        => (string) min(max($pageSize, 1), 100),
                'RequestCriteria' => (object) $criteria,
            ],
        ];

        return $this->request('PUT', '/marketplace/ordermgmt/order/orderinfo', ['version' => $version], $body);
    }

    /**
     * Get Item Inventory for a single item.
     *   POST /marketplace/contentmgmt/item/inventory?sellerid=XXXX
     *
     * @param  int  $type  0 = NE Item#, 1 = Seller Part#, 2 = UPC
     * @return array{ok:bool,status:int,blocked_by_cloudflare:bool,json:?array,raw:string,error:?string}
     */
    public function getItemInventory(string $value, int $type = 1): array
    {
        return $this->request('POST', '/marketplace/contentmgmt/item/inventory', [], [
            'Type'  => (string) $type,
            'Value' => $value,
        ]);
    }

    /**
     * MM adapter: product detail by Newegg Item # or Seller Part #.
     * Returns AE-shaped envelope for SyncController compatibility.
     *
     * @return array{success: bool, message?: string, data?: array<string, mixed>}
     */
    public function getProductInfo(string $productId): array
    {
        $productId = trim($productId);
        if ($productId === '') {
            return ['success' => false, 'message' => 'Empty product id'];
        }

        // Prefer Seller Part # lookup (type 1); Item # is type 0 when it looks like 9SI…
        $type = str_starts_with(strtoupper($productId), '9SI') ? 0 : 1;
        $inv = $this->getItemInventory($productId, $type);
        $price = $this->getItemPrice($productId, ['USA'], $type);

        if (! empty($inv['blocked_by_cloudflare']) || ! empty($price['blocked_by_cloudflare'])) {
            return ['success' => false, 'message' => 'Blocked by Cloudflare'];
        }

        return [
            'success' => true,
            'data' => [
                'product_id' => $productId,
                'inventory' => $inv['json'] ?? null,
                'price' => $price['json'] ?? null,
            ],
        ];
    }

    /**
     * Match AliExpress SyncController call shape:
     *   extractSkuRowsFromProductInfo(array $info, string $productId, ?string $productName = null)
     *
     * @param  array<string, mixed>  $info  from getProductInfo()['data']
     * @return list<array{sku: string, product_id: string, inventory?: int|null, price?: float|null, product_name?: ?string}>
     */
    public function extractSkuRowsFromProductInfo(array $info, string $productId, ?string $productName = null): array
    {
        $productId = trim($productId);
        $sku = trim((string) ($info['sku'] ?? $info['SellerPartNumber'] ?? $info['seller_part_number'] ?? ''));

        // Inventory payload shapes vary by Newegg tenant.
        $invJson = is_array($info['inventory'] ?? null) ? $info['inventory'] : $info;
        $qty = data_get($invJson, 'Inventory')
            ?? data_get($invJson, 'AvailableQuantity')
            ?? data_get($invJson, 'NeweggAPIResponse.ResponseBody.Inventory')
            ?? data_get($invJson, 'ResponseBody.Inventory');

        $priceJson = is_array($info['price'] ?? null) ? $info['price'] : [];
        $price = $this->extractSellingPrice($priceJson);

        if ($sku === '') {
            // Seller Part # lookup when product_id was an Item #, fall back to product_id.
            $sku = trim((string) (
                data_get($invJson, 'SellerPartNumber')
                ?? data_get($priceJson, 'SellerPartNumber')
                ?? $productId
            ));
        }

        $itemNumber = trim((string) (
            data_get($invJson, 'ItemNumber')
            ?? data_get($priceJson, 'ItemNumber')
            ?? ($info['product_id'] ?? '')
            ?? $productId
        ));

        return [[
            'sku' => $sku !== '' ? $sku : $productId,
            'product_id' => $itemNumber !== '' ? $itemNumber : $productId,
            'inventory' => is_numeric($qty) ? (int) $qty : null,
            'price' => is_numeric($price) ? (float) $price : null,
            'product_name' => $productName,
        ]];
    }

    /**
     * @param  mixed  $item
     * @return list<array{sku: string, product_id: string}>
     */
    public function extractSkuRowsFromListItem($item, bool $fetchDetail = false): array
    {
        if (! is_array($item)) {
            return [];
        }
        $sku = trim((string) ($item['sku'] ?? $item['SellerPartNumber'] ?? ''));
        $pid = trim((string) ($item['product_id'] ?? $item['NeweggItemNumber'] ?? $sku));
        if ($sku === '') {
            return [];
        }

        return [['sku' => $sku, 'product_id' => $pid !== '' ? $pid : $sku]];
    }

    /**
     * True when Seller ID + API key + secret key are present in config.
     */
    public function isConfigured(): bool
    {
        return filled($this->sellerId) && filled($this->apiKey) && filled($this->secretKey);
    }

    public function getSellerId(): ?string
    {
        return filled($this->sellerId) ? (string) $this->sellerId : null;
    }

    /**
     * Ship Order (Action 2) — mark SBS order shipped with tracking.
     *   PUT /marketplace/ordermgmt/orderstatus/orders/{ordernumber}?sellerid=XXXX&version=304
     *
     * @param  list<array{seller_part_number: string, quantity: int, newegg_item_number?: string|null}>  $items
     * @return array{success: bool, message: string, order_status?: string|null, blocked_by_cloudflare?: bool, raw?: string|null}
     */
    public function shipOrder(
        string $orderNumber,
        string $trackingNumber,
        string $shipCarrier,
        string $shipService,
        array $items
    ): array {
        $orderNumber = trim($orderNumber);
        $trackingNumber = trim($trackingNumber);
        $shipCarrier = trim($shipCarrier);
        $shipService = trim($shipService);
        $sellerId = $this->getSellerId();

        if ($orderNumber === '' || $trackingNumber === '' || $sellerId === null) {
            return [
                'success' => false,
                'message' => 'Order number, tracking number, and seller ID are required.',
            ];
        }

        if ($shipCarrier === '') {
            $shipCarrier = 'Other Carrier';
        }
        if ($shipService === '') {
            $shipService = 'Other Service';
        }

        $packageItems = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $sku = trim((string) ($item['seller_part_number'] ?? ''));
            $qty = max(1, (int) ($item['quantity'] ?? 1));
            if ($sku === '' || in_array($sku, ['__order__', '__unknown__'], true)) {
                continue;
            }
            $row = [
                'SellerPartNumber' => $sku,
                'ShippedQty' => (string) $qty,
            ];
            $neItem = trim((string) ($item['newegg_item_number'] ?? ''));
            // Only send a real Newegg item # — a Shopify/product id here makes Action 2 fail.
            if ($neItem !== '' && preg_match('/^9SI/i', $neItem)) {
                $row['NeweggItemNumber'] = $neItem;
            }
            $packageItems[] = $row;
        }

        if ($packageItems === []) {
            return [
                'success' => false,
                'message' => 'No shippable Newegg line items (Seller Part #) found for this order.',
            ];
        }

        $itemList = count($packageItems) === 1
            ? ['Item' => $packageItems[0]]
            : ['Item' => $packageItems];

        $package = [
            'TrackingNumber' => $trackingNumber,
            'ShipCarrier' => $shipCarrier,
            'ShipService' => $shipService,
            'ItemList' => $itemList,
        ];

        // Official JSON sample uses Package as an array. Single-package XML uses one node.
        $bodies = [
            $this->shipOrderBody($sellerId, $orderNumber, [$package]),
            $this->shipOrderBody($sellerId, $orderNumber, $package),
        ];

        $res = null;
        foreach ($bodies as $index => $body) {
            $res = $this->request(
                'PUT',
                '/marketplace/ordermgmt/orderstatus/orders/'.$orderNumber,
                ['version' => '304'],
                $body
            );

            if (! empty($res['blocked_by_cloudflare'])) {
                return [
                    'success' => false,
                    'message' => 'Blocked by Cloudflare',
                    'blocked_by_cloudflare' => true,
                    'raw' => $res['raw'] ?? null,
                ];
            }

            if ($this->shipOrderSucceeded($res)) {
                return [
                    'success' => true,
                    'message' => 'Newegg order marked shipped.',
                    'order_status' => (string) ($this->shipOrderStatus($res) ?? ''),
                    'raw' => $res['raw'] ?? null,
                ];
            }

            $error = $this->shipOrderError($res);
            $retryable = $index === 0 && (
                str_contains(strtolower($error), 'so030')
                || str_contains(strtolower($error), 'format error')
            );
            if (! $retryable) {
                return [
                    'success' => false,
                    'message' => $error,
                    'raw' => $res['raw'] ?? null,
                ];
            }
        }

        return [
            'success' => false,
            'message' => $this->shipOrderError($res ?? []),
            'raw' => $res['raw'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>|list<array<string, mixed>>  $package
     * @return array<string, mixed>
     */
    private function shipOrderBody(string $sellerId, string $orderNumber, array $package): array
    {
        return [
            'Action' => 2,
            'Value' => [
                'Shipment' => [
                    'Header' => [
                        'SellerID' => $sellerId,
                        'SONumber' => ctype_digit($orderNumber) ? (int) $orderNumber : $orderNumber,
                    ],
                    'PackageList' => [
                        'Package' => $package,
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array{ok?:bool,status?:int,json?:?array,raw?:string,error?:?string}  $res
     */
    private function shipOrderSucceeded(array $res): bool
    {
        $nodes = $this->shipOrderResponseNodes($res);
        foreach ($nodes as $node) {
            $failCount = (int) (data_get($node, 'PackageProcessingSummary.FailCount') ?? 0);
            if ($failCount > 0) {
                continue;
            }
            $flag = $node['IsSuccess'] ?? data_get($node, 'ResponseBody.IsSuccess');
            if ($flag === true || $flag === 'true' || $flag === 1 || $flag === '1') {
                return true;
            }
            $successCount = (int) (data_get($node, 'PackageProcessingSummary.SuccessCount') ?? 0);
            if ($successCount > 0) {
                return true;
            }
            $status = strtolower((string) (data_get($node, 'Result.OrderStatus') ?? ''));
            if (in_array($status, ['shipped', 'partiallyshipped', 'partially shipped'], true)) {
                return true;
            }
        }

        $raw = (string) ($res['raw'] ?? '');
        if ($raw !== '' && preg_match('/<IsSuccess>\s*true\s*<\/IsSuccess>/i', $raw)) {
            return ! preg_match('/<FailCount>\s*[1-9]/i', $raw);
        }

        return false;
    }

    /**
     * @param  array{json?:?array,raw?:string}  $res
     */
    private function shipOrderStatus(array $res): ?string
    {
        foreach ($this->shipOrderResponseNodes($res) as $node) {
            $status = trim((string) (data_get($node, 'Result.OrderStatus') ?? ''));
            if ($status !== '') {
                return $status;
            }
        }

        return null;
    }

    /**
     * @param  array{ok?:bool,status?:int,json?:?array,raw?:string,error?:?string}  $res
     * @return list<array<string, mixed>>
     */
    private function shipOrderResponseNodes(array $res): array
    {
        $json = is_array($res['json'] ?? null) ? $res['json'] : null;
        if (! is_array($json)) {
            return [];
        }

        $nodes = [$json];
        foreach (['NeweggAPIResponse', 'UpdateOrderStatusInfo', 'ResponseBody'] as $key) {
            if (is_array($json[$key] ?? null)) {
                $nodes[] = $json[$key];
            }
        }

        return $nodes;
    }

    /**
     * @param  array{ok?:bool,status?:int,json?:?array,raw?:string,error?:?string}  $res
     */
    private function shipOrderError(array $res): string
    {
        $error = $this->extractItemError($res);
        $json = is_array($res['json'] ?? null) ? $res['json'] : null;
        if ($error === '' && is_array($json)) {
            $code = (string) (data_get($json, '0.Code') ?? data_get($json, 'Errors.Error.Code') ?? '');
            $msg = (string) (data_get($json, '0.Message') ?? data_get($json, 'Errors.Error.Message') ?? '');
            $error = trim($code.($msg !== '' ? ': '.$msg : ''));
        }
        if ($error === '') {
            $error = 'HTTP '.($res['status'] ?? 0).': '.mb_substr((string) ($res['raw'] ?? ''), 0, 300);
        }

        return $error;
    }

    /**
     * Update inventory for one Seller Part # (USA B2C contentmgmt).
     *   PUT /marketplace/contentmgmt/item/inventoryandprice?sellerid=XXXX
     * Inventory-only body — does not change Active / price.
     *
     * @return array{success:bool,message:string,sku:string,quantity:int,raw:?string,blocked_by_cloudflare:bool}
     */
    public function updateItemInventory(string $sellerPartNumber, int $quantity): array
    {
        $sellerPartNumber = trim($sellerPartNumber);
        $quantity = max(0, (int) $quantity);

        if ($sellerPartNumber === '') {
            return [
                'success' => false,
                'message' => 'SellerPartNumber is required.',
                'sku' => $sellerPartNumber,
                'quantity' => $quantity,
                'raw' => null,
                'blocked_by_cloudflare' => false,
            ];
        }

        $bulk = $this->updateItemInventoryBulk([
            ['seller_part_number' => $sellerPartNumber, 'quantity' => $quantity],
        ]);
        $first = $bulk['results'][0] ?? null;

        if ($bulk['blocked_by_cloudflare']) {
            return [
                'success' => false,
                'message' => 'Blocked by Cloudflare (managed challenge). Whitelist this server IP in the Newegg Seller Portal.',
                'sku' => $sellerPartNumber,
                'quantity' => $quantity,
                'raw' => $first['raw'] ?? null,
                'blocked_by_cloudflare' => true,
            ];
        }

        if (! ($first['success'] ?? false)) {
            return [
                'success' => false,
                'message' => (string) ($first['error'] ?? ($bulk['error_message'] ?? 'Inventory update failed')),
                'sku' => $sellerPartNumber,
                'quantity' => $quantity,
                'raw' => $first['raw'] ?? null,
                'blocked_by_cloudflare' => false,
            ];
        }

        return [
            'success' => true,
            'message' => "Inventory {$quantity} pushed to Newegg for SPN: {$sellerPartNumber}.",
            'sku' => $sellerPartNumber,
            'quantity' => $quantity,
            'raw' => $first['raw'] ?? null,
            'blocked_by_cloudflare' => false,
        ];
    }

    /**
     * @param  list<array{seller_part_number:string,quantity:int|string}>  $items
     * @return array{ok:bool,pushed:int,failed:int,blocked_by_cloudflare:bool,error_message:?string,results:list<array{seller_part_number:string,success:bool,status:int,error:?string,raw:?string}>}
     */
    public function updateItemInventoryBulk(array $items): array
    {
        $results = [];
        $pushed = 0;
        $failed = 0;
        $blockedAny = false;

        foreach ($items as $i) {
            $spn = trim((string) ($i['seller_part_number'] ?? ''));
            $qty = max(0, (int) ($i['quantity'] ?? 0));
            if ($spn === '') {
                $results[] = [
                    'seller_part_number' => $spn,
                    'success' => false,
                    'status' => 0,
                    'error' => 'Missing SellerPartNumber',
                    'raw' => null,
                ];
                $failed++;
                continue;
            }

            $res = $this->request('PUT', '/marketplace/contentmgmt/item/inventoryandprice', [], [
                'Type' => '1',
                'Value' => $spn,
                'Inventory' => (string) $qty,
            ]);

            $ok = false;
            $err = null;
            if ($res['blocked_by_cloudflare']) {
                $blockedAny = true;
                $err = 'Cloudflare managed challenge (IP not whitelisted for writes).';
            } else {
                $j = $res['json'];
                $resultFlag = data_get($j, 'UpdateInventoryAndPriceResult.Result')
                    ?? data_get($j, 'Result');
                if ($resultFlag === 1 || $resultFlag === '1' || $resultFlag === true) {
                    $ok = true;
                } elseif ($this->extractItemSuccess($res) && $resultFlag === null) {
                    // Some tenants return IsSuccess without Result wrapper.
                    $ok = true;
                } else {
                    $err = $this->extractItemError($res);
                    if ($err === 'HTTP '.$res['status'] && is_array($j)) {
                        $err = json_encode($j);
                    }
                }
            }

            $results[] = [
                'seller_part_number' => $spn,
                'success' => $ok,
                'status' => $res['status'],
                'error' => $ok ? null : $err,
                'raw' => $res['raw'],
            ];
            if ($ok) {
                $pushed++;
            } else {
                $failed++;
            }
        }

        return [
            'ok' => $pushed > 0,
            'pushed' => $pushed,
            'failed' => $failed,
            'blocked_by_cloudflare' => $blockedAny,
            'error_message' => $pushed === 0 ? ($results[0]['error'] ?? 'No items pushed') : null,
            'results' => $results,
        ];
    }

    /**
     * Get Item Price (international) for a single item.
     *   PUT /marketplace/contentmgmt/item/international/price?sellerid=XXXX
     *
     * @param  list<string>  $countries  ISO 3-letter codes; defaults to USA.
     * @param  int  $type  0 = NE Item#, 1 = Seller Part#, 2 = UPC
     * @return array{ok:bool,status:int,blocked_by_cloudflare:bool,json:?array,raw:string,error:?string}
     */
    public function getItemPrice(string $value, array $countries = ['USA'], int $type = 1): array
    {
        return $this->request('PUT', '/marketplace/contentmgmt/item/international/price', [], [
            'Type'        => (string) $type,
            'Value'       => $value,
            'CountryList' => ['CountryCode' => array_values($countries)],
        ]);
    }

    /**
     * Get Batch Price (international) — up to 100 seller part numbers per call.
     *   POST /marketplace/contentmgmt/item/international/pricelist?sellerid=XXXX
     *
     * @param  list<string>  $values
     * @param  list<string>  $countries
     * @return array{ok:bool,status:int,blocked_by_cloudflare:bool,json:?array,raw:string,error:?string}
     */
    public function getBatchPrice(array $values, array $countries = ['USA'], int $type = 1): array
    {
        $values = $this->normalizeBatchValues($values);

        return $this->request('POST', '/marketplace/contentmgmt/item/international/pricelist', [], [
            'Type'        => (string) $type,
            'Values'      => $values,
            'CountryList' => array_values($countries),
        ]);
    }

    /**
     * Get Batch Inventory (international) — up to 100 seller part numbers per call.
     *   POST /marketplace/contentmgmt/item/international/inventorylist?sellerid=XXXX
     *
     * @param  list<string>  $values
     * @return array{ok:bool,status:int,blocked_by_cloudflare:bool,json:?array,raw:string,error:?string}
     */
    public function getBatchInventory(array $values, int $type = 1): array
    {
        $values = $this->normalizeBatchValues($values);

        return $this->request('POST', '/marketplace/contentmgmt/item/international/inventorylist', [], [
            'Type'   => (string) $type,
            'Values' => $values,
        ]);
    }

    /**
     * Item rows from a Get Batch Price / Get Batch Inventory envelope.
     *
     * @param  array<mixed>|null  $json
     * @return list<array<string, mixed>>
     */
    public function extractBatchItemList(?array $json): array
    {
        if (! is_array($json)) {
            return [];
        }

        $list = data_get($json, 'ResponseBody.ItemList')
            ?? data_get($json, 'NeweggAPIResponse.ResponseBody.ItemList')
            ?? data_get($json, 'ItemList');

        if (! is_array($list) || $list === []) {
            return [];
        }

        if (! array_is_list($list)) {
            $list = [$list];
        }

        return array_values(array_filter($list, 'is_array'));
    }

    /**
     * Index batch items by a normalized Seller Part #.
     *
     * @param  list<array<string, mixed>>  $items
     * @return array<string, array<string, mixed>>
     */
    public function indexBatchItemsBySellerPartNumber(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $key = $this->batchSellerPartKey((string) ($item['SellerPartNumber'] ?? ''));
            if ($key !== '' && ! isset($out[$key])) {
                $out[$key] = $item;
            }
        }

        return $out;
    }

    public function batchSellerPartKey(string $value): string
    {
        $value = trim(str_replace(["\u{00A0}", "\u{202F}", "\u{2007}"], ' ', $value));
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return strtoupper($value);
    }

    /**
     * Inventory fields for one country from a batch (or single-item) payload.
     *
     * @param  array<mixed>|null  $json
     * @return array<string, mixed>|null
     */
    public function extractInventoryRowForCountry(?array $json, string $country = 'USA'): ?array
    {
        if (! is_array($json)) {
            return null;
        }

        $country = strtoupper(trim($country));
        $item = $json;
        if (isset($json['ResponseBody']['ItemList']) || isset($json['ItemList'])) {
            $items = $this->extractBatchItemList($json);
            $item = $items[0] ?? null;
            if (! is_array($item)) {
                return null;
            }
        }

        $alloc = $item['InventoryAllocation'] ?? $item['WarehouseAllocation'] ?? null;
        if (is_array($alloc) && $alloc !== []) {
            $rows = array_is_list($alloc) ? $alloc : [$alloc];
            $fallback = null;
            $match = null;
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $fallback ??= $row;
                if ($country !== '' && strtoupper((string) ($row['WarehouseLocation'] ?? '')) === $country) {
                    $match = $row;
                    break;
                }
            }
            $picked = $match ?? $fallback;
            if (is_array($picked)) {
                return [
                    'SellerPartNumber'     => $item['SellerPartNumber'] ?? null,
                    'ItemNumber'           => $item['ItemNumber'] ?? null,
                    'AvailableQuantity'    => $picked['AvailableQuantity'] ?? $item['AvailableQuantity'] ?? null,
                    'FulfillmentOption'    => $picked['FulfillmentOption'] ?? $item['FulfillmentOption'] ?? null,
                    'Active'               => $item['Active'] ?? $item['InventoryActive'] ?? null,
                    'WarehouseAllocation'  => $rows,
                ];
            }
        }

        if (array_key_exists('AvailableQuantity', $item)
            || array_key_exists('SellerPartNumber', $item)
            || array_key_exists('ItemNumber', $item)) {
            return $item;
        }

        return null;
    }

    /**
     * @param  list<mixed>  $values
     * @return list<string>
     */
    private function normalizeBatchValues(array $values): array
    {
        $out = [];
        foreach ($values as $value) {
            $value = trim((string) $value);
            if ($value !== '') {
                $out[] = $value;
            }
        }

        return array_values($out);
    }

    /**
     * USA (or $country) SellingPrice from a Get Item Price JSON payload.
     */
    public function extractSellingPrice(?array $json, string $country = 'USA'): ?float
    {
        $row = $this->extractPriceRowForCountry($json, $country);
        if ($row === null || ! isset($row['SellingPrice']) || ! is_numeric($row['SellingPrice'])) {
            return null;
        }

        return round((float) $row['SellingPrice'], 2);
    }

    /**
     * Price row for a destination country. Supports the live envelope
     * (PriceList.Price[]) and the documented wrappers.
     *
     * @param  array<mixed>|null  $json
     * @return array<string, mixed>|null
     */
    public function extractPriceRowForCountry(?array $json, string $country = 'USA'): ?array
    {
        $country = strtoupper(trim($country));

        foreach ($this->priceResultCandidates($json) as $result) {
            if (! is_array($result)) {
                continue;
            }

            $priceList = data_get($result, 'PriceList');
            if (! is_array($priceList) || $priceList === []) {
                continue;
            }

            $prices = array_is_list($priceList)
                ? $priceList
                : data_get($priceList, 'Price', $priceList);

            if (is_array($prices) && ! array_is_list($prices)) {
                $prices = [$prices];
            }

            $fallback = null;
            foreach ($prices as $p) {
                if (! is_array($p)) {
                    continue;
                }
                $fallback ??= $p;
                if ($country !== '' && strtoupper((string) data_get($p, 'CountryCode')) === $country) {
                    return $p;
                }
            }

            return $fallback;
        }

        return null;
    }

    /**
     * GET live SellingPrice and write it back to newegg_pricing (including raw JSON).
     */
    public function refreshStoredSellingPrice(string $sellerPartNumber, string $country = 'USA'): ?float
    {
        $sellerPartNumber = trim($sellerPartNumber);
        if ($sellerPartNumber === '') {
            return null;
        }

        $res = $this->getItemPrice($sellerPartNumber, [$country]);
        if (! empty($res['blocked_by_cloudflare']) || ! is_array($res['json'] ?? null)) {
            return null;
        }

        $row = $this->extractPriceRowForCountry($res['json'], $country);
        $price = ($row !== null && isset($row['SellingPrice']) && is_numeric($row['SellingPrice']))
            ? round((float) $row['SellingPrice'], 2)
            : null;

        if ($price === null) {
            return null;
        }

        $payload = [
            'selling_price' => $price,
            'price_raw_json' => $res['json'],
        ];
        if (isset($row['MAP']) && is_numeric($row['MAP'])) {
            $payload['map'] = round((float) $row['MAP'], 2);
        }
        if (isset($row['Currency'])) {
            $payload['currency'] = $row['Currency'];
        }
        if (array_key_exists('OnPromotion', $row)) {
            $payload['on_promotion'] = $row['OnPromotion'];
        }

        \App\Models\NeweggPricing::query()
            ->where('seller_part_number', $sellerPartNumber)
            ->update($payload);

        return $price;
    }

    /**
     * @param  array<mixed>|null  $json
     * @return list<mixed>
     */
    private function priceResultCandidates(?array $json): array
    {
        if (! is_array($json)) {
            return [];
        }

        if (array_is_list($json)) {
            return $json;
        }

        $obj = $json;
        $wrappers = ['NeweggAPIResponse', 'ResponseBody', 'PriceResult', 'InventoryResult', 'UpdatePriceResult'];
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($wrappers as $key) {
                if (isset($obj[$key]) && is_array($obj[$key]) && ! array_is_list($obj[$key])) {
                    $obj = $obj[$key];
                    $changed = true;
                    break;
                }
            }
        }

        $list = data_get($obj, 'ItemPriceResultList.ItemPriceResult')
            ?? data_get($obj, 'PriceResultList.PriceResult')
            ?? data_get($obj, 'ItemPriceList.ItemPrice')
            ?? data_get($obj, 'ItemList')
            ?? data_get($obj, 'ResponseList');

        if (is_array($list)) {
            return array_is_list($list) ? $list : [$list];
        }

        return [$obj];
    }

    /**
     * Update Item Price (international) for a SINGLE item.
     *   PUT /marketplace/contentmgmt/item/international/price?sellerid=XXXX
     *
     * Wraps {@see updateItemPriceBulk()} for the common single-SKU push case.
     * Returns a normalized result mirroring ReverbApiService::updatePrice():
     *   ['success' => bool, 'message' => string, 'sku' => string, 'price' => float]
     *
     * @return array{success:bool,message:string,sku:string,price:float,raw:?string,blocked_by_cloudflare:bool}
     */
    public function updateItemPrice(string $sellerPartNumber, float $price, string $currency = 'USD', string $country = 'USA'): array
    {
        $sellerPartNumber = trim($sellerPartNumber);
        if ($sellerPartNumber === '') {
            return [
                'success' => false,
                'message' => 'SellerPartNumber is required.',
                'sku' => $sellerPartNumber,
                'price' => $price,
                'raw' => null,
                'blocked_by_cloudflare' => false,
            ];
        }

        $price = round($price, 2);
        if ($price <= 0) {
            return [
                'success' => false,
                'message' => 'Price must be greater than 0.',
                'sku' => $sellerPartNumber,
                'price' => $price,
                'raw' => null,
                'blocked_by_cloudflare' => false,
            ];
        }

        $bulk = $this->updateItemPriceBulk([
            ['seller_part_number' => $sellerPartNumber, 'price' => $price, 'currency' => $currency],
        ], $country);

        $first = $bulk['results'][0] ?? null;
        $raw = $first['raw'] ?? null;

        if ($bulk['blocked_by_cloudflare']) {
            return [
                'success' => false,
                'message' => 'Blocked by Cloudflare (managed challenge). Whitelist this server IP in the Newegg Seller Portal.',
                'sku' => $sellerPartNumber,
                'price' => $price,
                'raw' => $raw,
                'blocked_by_cloudflare' => true,
            ];
        }

        if (!$bulk['ok']) {
            $err = $first['error'] ?? ($bulk['error_message'] ?? 'Unknown error');
            return [
                'success' => false,
                'message' => "Newegg API rejected the update: {$err}",
                'sku' => $sellerPartNumber,
                'price' => $price,
                'raw' => $raw,
                'blocked_by_cloudflare' => false,
            ];
        }

        Log::info('Newegg price updated', [
            'seller_part_number' => $sellerPartNumber,
            'price' => $price,
            'currency' => $currency,
            'country' => $country,
        ]);

        return [
            'success' => true,
            'message' => "Price \${$price} pushed to Newegg for SPN: {$sellerPartNumber}.",
            'sku' => $sellerPartNumber,
            'price' => $price,
            'raw' => $raw,
            'blocked_by_cloudflare' => false,
        ];
    }

    /**
     * Update Item Price for many items by looping the per-SKU endpoint:
     *
     *   POST /marketplace/contentmgmt/item/international/price?sellerid=XXXX
     *
     * Newegg's Update Item Price endpoint is **per-item** (one POST per SKU),
     * with a FLAT body — no OperationType/SellerID/RequestBody wrapper.
     *
     * Body shape Newegg actually validates (from the schema-error self-report):
     *   {
     *     "Type":      "1",            // 1 = SellerPartNumber, 2 = NeweggItemNumber, 3 = UPC
     *     "Value":     "<seller part>",
     *     "Condition": "New" | "Refurbished" | ... (optional)
     *     "PriceList": [
     *       {
     *         "CountryCode":  "USA",
     *         "Currency":     "USD",       // must match CountryCode (USD↔USA, CAD↔CAN, …)
     *         "SellingPrice": "19.99",     // decimal as string
     *         "MAP":          "0.00",      // optional
     *         "CheckoutMAP":  "0",         // optional
     *         "MSRP":         "25.99",     // optional
     *         "Active":       "1"          // optional ("1" active, "0" inactive)
     *       }
     *     ]
     *   }
     *
     * For thousands of SKUs in one shot consider the async Price Update Feed
     * (POST /marketplace/datafeedmgmt/feeds/submitfeed?requesttype=PRICE_DATA).
     *
     * @param  list<array{seller_part_number:string,price:float|int|string,currency?:string,country?:string,msrp?:float|int|string,map?:float|int|string,checkout_map?:bool,active?:bool,condition?:string}>  $items
     * @return array{ok:bool,pushed:int,failed:int,blocked_by_cloudflare:bool,error_message:?string,results:list<array{seller_part_number:string,success:bool,status:int,error:?string,raw:?string}>}
     */
    public function updateItemPriceBulk(array $items, string $defaultCountry = 'USA'): array
    {
        $defaultCountry = strtoupper(trim($defaultCountry) ?: 'USA');

        $results = [];
        $pushed = 0;
        $failed = 0;
        $blockedAny = false;

        foreach ($items as $i) {
            $spn   = trim((string) ($i['seller_part_number'] ?? ''));
            $price = isset($i['price']) ? round((float) $i['price'], 2) : 0.0;
            if ($spn === '' || $price <= 0) {
                $results[] = [
                    'seller_part_number' => $spn,
                    'success' => false,
                    'status'  => 0,
                    'error'   => 'Missing SellerPartNumber or non-positive price',
                    'raw'     => null,
                ];
                $failed++;
                continue;
            }

            $country  = strtoupper((string) ($i['country']  ?? $defaultCountry));
            $currency = strtoupper((string) ($i['currency'] ?? ($this->defaultCurrencyForCountry($country) ?? 'USD')));
            $expectedCurrency = $this->defaultCurrencyForCountry($country);
            if ($expectedCurrency !== null && $currency !== $expectedCurrency) {
                $results[] = [
                    'seller_part_number' => $spn,
                    'success' => false,
                    'status'  => 0,
                    'error'   => "Currency {$currency} does not match CountryCode {$country} (expected {$expectedCurrency})",
                    'raw'     => null,
                ];
                $failed++;
                continue;
            }

            $existingRow = $this->extractPriceRowForCountry(
                $this->getItemPrice($spn, [$country])['json'] ?? null,
                $country
            );
            $priceRow = $this->buildPriceUpdateRow($country, $currency, $price, $i, is_array($existingRow) ? $existingRow : null);

            // Volume discount tiers must stay below the regular price (CT062 / CT065), so they follow the new price.
            // Price goes DOWN → tiers first (else CT065). Price goes UP → price first, then tiers.
            $oldPrice = is_array($existingRow) && isset($existingRow['SellingPrice']) && is_numeric($existingRow['SellingPrice'])
                ? round((float) $existingRow['SellingPrice'], 2) : null;
            $volPlan = null;
            $volNote = null;
            if ($country === 'USA' && ($i['sync_volume_discount'] ?? true)
                && ($oldPrice === null || abs($oldPrice - $price) >= 0.005)) {
                $vol = $this->getVolumeDiscountTiers($spn);
                // Newegg syncs tier changes with a delay (up to ~15 min), so the first push of a price drop still
                // hits CT065. On the retry the tiers are already lowered but the price is still the old one -
                // don't scale them down a second time: on a drop, only touch tiers that are not below the new price.
                $isDrop = $oldPrice !== null && $price < $oldPrice;
                $tiersAlreadyBelow = ! empty($vol['tiers']) && $vol['tiers'][0]['SellingPrice'] < $price;
                if (! empty($vol['tiers']) && ! ($isDrop && $tiersAlreadyBelow)) {
                    $scaled = $this->scaleVolumeTiers($vol['tiers'], $oldPrice, $price);
                    if ($scaled !== $vol['tiers']) {
                        $volPlan = ['tiers' => $scaled, 'item_number' => $vol['item_number'] ?? null];
                    }
                }
            }
            $volumeFirst = $volPlan !== null && ($oldPrice === null || $price < $oldPrice);
            if ($volPlan !== null && $volumeFirst) {
                $volRes = $this->submitVolumeDiscountTiers($spn, $volPlan['tiers'], $volPlan['item_number']);
                $volNote = $volRes['ok']
                    ? $this->describeVolumeTiers($volPlan['tiers'])
                    : 'Volume discount NOT updated: ' . $volRes['error'];
            }

            // Newegg's XSD: <PriceList><Price>…</Price></PriceList>.  In JSON the
            // repeating <Price> element maps to a "Price" array inside "PriceList".
            $body = [
                'Type'      => '1',
                'Value'     => $spn,
                'PriceList' => [
                    'Price' => [$priceRow],
                ],
            ];
            if (!empty($i['condition'])) {
                $body['Condition'] = (string) $i['condition'];
            }

            $res = $this->request('POST', '/marketplace/contentmgmt/item/international/price', [], $body);

            $ok = $this->extractPriceUpdateSuccess($res);
            if ($ok && $volPlan !== null && ! $volumeFirst) {
                $volRes = $this->submitVolumeDiscountTiers($spn, $volPlan['tiers'], $volPlan['item_number']);
                $volNote = $volRes['ok']
                    ? $this->describeVolumeTiers($volPlan['tiers'])
                    : 'Volume discount NOT updated: ' . $volRes['error'];
            }
            $err = $ok ? null : $this->extractItemError($res);
            $confirmed = $ok ? $this->extractUpdatedSellingPrice($res, $country) : null;
            $live = null;
            if ($ok && ($confirmed === null || ! $this->pricesMatch($confirmed, $price))) {
                $live = $this->confirmSellingPriceWithRetry($spn, $price, $country);
                if ($live !== null && ! $this->pricesMatch($live, $price)) {
                    Log::warning('Newegg price write accepted but live GET still differs', [
                        'seller_part_number' => $spn,
                        'requested' => $price,
                        'write_echo' => $confirmed,
                        'live' => $live,
                    ]);
                }
            }
            $resolved = $this->resolvePriceUpdateConfirmation($ok, $confirmed, $live, $price);
            $ok = $resolved['ok'];
            $confirmed = $resolved['confirmed'];
            if (! $ok && $err === null) {
                $err = $resolved['error'];
            }
            if ($res['blocked_by_cloudflare']) {
                $blockedAny = true;
                $ok = false;
                $confirmed = null;
                $err = 'Cloudflare managed challenge (IP not whitelisted for writes).';
            }

            if (! $ok && $err !== null && $volNote !== null) {
                $err .= ' | ' . $volNote; // e.g. CT065 + why the tiers could not be lowered
                if ($volumeFirst && str_starts_with($volNote, 'Volume discount updated')) {
                    $err .= ' - Newegg applies volume tiers with a delay (up to ~15 min); push this price again after that.';
                }
            }
            $results[] = [
                'seller_part_number' => $spn,
                'success' => $ok,
                'status'  => $res['status'],
                'error'   => $err,
                'raw'     => $res['raw'],
                'confirmed_price' => $confirmed,
                'volume_discount' => $volNote,
            ];
            if ($ok) {
                $pushed++;
            } else {
                $failed++;
            }
        }

        return [
            'ok'                    => $pushed > 0,
            'pushed'                => $pushed,
            'failed'                => $failed,
            'blocked_by_cloudflare' => $blockedAny,
            'error_message'         => $pushed === 0 ? ($results[0]['error'] ?? 'No items pushed') : null,
            'results'               => $results,
        ];
    }

    /**
     * Did Newegg's per-item response indicate success? Tolerates both the
     * legacy {NeweggAPIResponse:{IsSuccess:"true",...}} envelope and the
     * plainer {IsSuccess:true,...} flat response.
     *
     * @param  array{ok:bool,status:int,blocked_by_cloudflare:bool,json:?array,raw:string,error:?string}  $res
     */
    private function extractItemSuccess(array $res): bool
    {
        if ($res['blocked_by_cloudflare']) {
            return false;
        }
        if (!$res['ok']) {
            // 'ok' here only means HTTP success + JSON; we'll fall through to inspect IsSuccess.
        }
        $j = $res['json'];
        if (!is_array($j)) {
            return false;
        }
        $flag = $j['NeweggAPIResponse']['IsSuccess'] ?? ($j['IsSuccess'] ?? null);
        if ($this->neweggJsonLooksLikeError($j) && ! $this->neweggFlagIsTrue($flag)) {
            return false;
        }
        if ($flag === null) {
            // Official write responses often omit IsSuccess (UpdatePriceResult).
            return ($res['status'] ?? 0) >= 200 && ($res['status'] ?? 0) < 300
                && (isset($j['PriceList']) || isset($j['SellerPartNumber'])
                    || isset($j['UpdatePriceResult']) || isset($j['UpdateInventoryAndPriceResult'])
                    || isset($j['Result']));
        }
        return $this->neweggFlagIsTrue($flag);
    }

    /**
     * Price update is successful only when Newegg returned a write result,
     * not an HTTP 200 error payload ({Code, Message}).
     *
     * @param  array{ok:bool,status:int,blocked_by_cloudflare:bool,json:?array,raw:string,error:?string}  $res
     */
    private function extractPriceUpdateSuccess(array $res): bool
    {
        if (! empty($res['blocked_by_cloudflare'])) {
            return false;
        }
        $j = $res['json'];
        if (! is_array($j) || $this->neweggJsonLooksLikeError($j)) {
            return false;
        }
        $flag = data_get($j, 'NeweggAPIResponse.IsSuccess') ?? ($j['IsSuccess'] ?? null);
        if ($flag !== null) {
            return $this->neweggFlagIsTrue($flag);
        }

        return ($res['status'] ?? 0) >= 200 && ($res['status'] ?? 0) < 300
            && (isset($j['PriceList']) || isset($j['SellerPartNumber']) || isset($j['UpdatePriceResult']));
    }

    private function neweggFlagIsTrue(mixed $flag): bool
    {
        return $flag === true || strtolower((string) $flag) === 'true' || $flag === 1 || $flag === '1';
    }

    /**
     * @param  array<mixed>|null  $j
     */
    private function neweggJsonLooksLikeError(?array $j): bool
    {
        if (! is_array($j)) {
            return false;
        }
        if (isset($j['Code']) && (isset($j['Message']) || isset($j['Description']))) {
            return true;
        }
        if (isset($j[0]) && is_array($j[0]) && isset($j[0]['Code'])) {
            return true;
        }
        if (isset($j['Errors']) || is_array(data_get($j, 'NeweggAPIResponse.Errors'))) {
            return true;
        }

        return false;
    }

    /**
     * After Newegg accepts a write, pick the price to store locally.
     * A lagging GET must not flip a successful write to failure (CT / Dil pushes
     * were failing with "Newegg did not confirm SellingPrice").
     *
     * @return array{ok: bool, confirmed: ?float, error: ?string}
     */
    public function resolvePriceUpdateConfirmation(bool $writeOk, ?float $fromWrite, ?float $fromLive, float $requested): array
    {
        $requested = round($requested, 2);
        if (! $writeOk) {
            return ['ok' => false, 'confirmed' => null, 'error' => null];
        }
        if ($fromWrite !== null && $this->pricesMatch($fromWrite, $requested)) {
            return ['ok' => true, 'confirmed' => round($fromWrite, 2), 'error' => null];
        }
        if ($fromLive !== null && $this->pricesMatch($fromLive, $requested)) {
            return ['ok' => true, 'confirmed' => round($fromLive, 2), 'error' => null];
        }

        return ['ok' => true, 'confirmed' => $requested, 'error' => null];
    }

    /**
     * Price row for Update Item Price. Always keeps MSRP >= SellingPrice (CT029).
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>|null  $existing
     * @return array<string, string>
     */
    public function buildPriceUpdateRow(string $country, string $currency, float $price, array $item = [], ?array $existing = null): array
    {
        $price = round($price, 2);
        $priceRow = [
            'CountryCode' => strtoupper($country),
            'Currency' => strtoupper($currency),
            'SellingPrice' => number_format($price, 2, '.', ''),
        ];

        if (is_array($existing)) {
            foreach (['MAP', 'CheckoutMAP', 'EnableFreeShipping', 'LimitQuantity', 'MSRP'] as $key) {
                if (! array_key_exists($key, $existing) || $existing[$key] === null || $existing[$key] === '') {
                    continue;
                }
                $priceRow[$key] = in_array($key, ['CheckoutMAP', 'EnableFreeShipping', 'LimitQuantity'], true)
                    ? (string) $existing[$key]
                    : number_format((float) $existing[$key], 2, '.', '');
            }
        }

        if (isset($item['msrp']) && (float) $item['msrp'] > 0) {
            $priceRow['MSRP'] = number_format((float) $item['msrp'], 2, '.', '');
        }
        if (isset($item['map']) && (float) $item['map'] >= 0) {
            $priceRow['MAP'] = number_format((float) $item['map'], 2, '.', '');
        }
        if (isset($item['checkout_map'])) {
            $priceRow['CheckoutMAP'] = $item['checkout_map'] ? '1' : '0';
        }
        if (isset($item['active'])) {
            $priceRow['Active'] = $item['active'] ? '1' : '0';
        }

        $msrp = isset($priceRow['MSRP']) ? (float) $priceRow['MSRP'] : 0.0;
        if ($msrp < $price) {
            $priceRow['MSRP'] = number_format($price, 2, '.', '');
        }

        return $priceRow;
    }

    /**
     * @param  array{ok?:bool,status?:int,json?:?array}  $res
     */
    private function extractUpdatedSellingPrice(array $res, string $country): ?float
    {
        $row = $this->extractPriceRowForCountry(is_array($res['json'] ?? null) ? $res['json'] : null, $country);
        if ($row === null || ! isset($row['SellingPrice']) || ! is_numeric($row['SellingPrice'])) {
            return null;
        }

        return round((float) $row['SellingPrice'], 2);
    }

    private function confirmSellingPriceWithRetry(string $spn, float $expected, string $country): ?float
    {
        $last = null;
        foreach ([250000, 500000, 900000] as $waitUs) {
            usleep($waitUs);
            $live = $this->readLiveSellingPrice($spn, $country);
            if ($live !== null) {
                $last = $live;
            }
            if ($live !== null && $this->pricesMatch($live, $expected)) {
                return $live;
            }
        }

        return $last;
    }

    public function readLiveSellingPrice(string $sellerPartNumber, string $country = 'USA'): ?float
    {
        $sellerPartNumber = trim($sellerPartNumber);
        if ($sellerPartNumber === '') {
            return null;
        }
        $res = $this->getItemPrice($sellerPartNumber, [$country]);
        if (! empty($res['blocked_by_cloudflare']) || ! is_array($res['json'] ?? null)) {
            return null;
        }
        $row = $this->extractPriceRowForCountry($res['json'], $country);
        if ($row === null || ! isset($row['SellingPrice']) || ! is_numeric($row['SellingPrice'])) {
            return null;
        }

        return round((float) $row['SellingPrice'], 2);
    }

    private function pricesMatch(?float $a, ?float $b): bool
    {
        if ($a === null || $b === null) {
            return false;
        }

        return abs($a - $b) < 0.015;
    }

    /**
     * Read the item's volume discount tiers (PUT …/item/volumediscount, GetVolumeDiscountRequest).
     *
     * @return array{tiers:list<array{Priority:int,Quantity:int,SellingPrice:float,EnableFreeShipping:int}>,item_number:?string}|null
     *         tiers = [] when the item has no volume discount; null result = could not be read (rate limit, blocked, …)
     */
    public function getVolumeDiscountTiers(string $sellerPartNumber): ?array
    {
        $spn = trim($sellerPartNumber);
        if ($spn === '') {
            return null;
        }
        $res = $this->request('PUT', '/marketplace/contentmgmt/item/volumediscount', [], [
            'OperationType' => 'GetVolumeDiscountRequest',
            'RequestBody' => ['SellerPartNumber' => $spn],
        ]);
        if (! empty($res['blocked_by_cloudflare']) || ! is_array($res['json'])) {
            return null;
        }
        $j = $res['json'];
        $info = data_get($j, 'ResponseBody.ItemVolumeDiscountInfo') ?? data_get($j, 'NeweggAPIResponse.ResponseBody.ItemVolumeDiscountInfo');
        if (! is_array($info)) {
            // CT060 "item does not have volume discount yet" is an answer (no tiers); anything else = unreadable
            return str_contains($this->extractItemError($res), 'CT060') ? ['tiers' => [], 'item_number' => null] : null;
        }
        $setting = $info['DiscountSetting'] ?? [];
        if (is_array($setting) && isset($setting['Tier'])) {
            $setting = $setting['Tier'];
        }
        if (is_array($setting) && isset($setting['Priority'])) {
            $setting = [$setting];
        }
        $tiers = [];
        foreach ((array) $setting as $t) {
            if (! is_array($t) || ! isset($t['SellingPrice']) || ! is_numeric($t['SellingPrice'])) {
                continue;
            }
            $tiers[] = [
                'Priority' => (int) ($t['Priority'] ?? (count($tiers) + 1)),
                'Quantity' => (int) ($t['Quantity'] ?? 0),
                'SellingPrice' => round((float) $t['SellingPrice'], 2),
                'EnableFreeShipping' => (int) ($t['EnableFreeShipping'] ?? 0),
            ];
        }
        usort($tiers, fn ($a, $b) => $a['Priority'] <=> $b['Priority']);

        return [
            'tiers' => $tiers,
            'item_number' => isset($info['NeweggItemNumber']) ? (string) $info['NeweggItemNumber'] : null,
        ];
    }

    /**
     * Move every tier with the regular price: tier × (new ÷ old), kept strictly below the new price and strictly
     * descending (Newegg rule: regular price > tier-1 > tier-2 > tier-3). Quantities / shipping are untouched.
     * Without a known old price only a tier that is not below the new price is pulled down (to 98 %).
     *
     * @param  list<array{Priority:int,Quantity:int,SellingPrice:float,EnableFreeShipping:int}>  $tiers
     * @return list<array{Priority:int,Quantity:int,SellingPrice:float,EnableFreeShipping:int}>
     */
    public function scaleVolumeTiers(array $tiers, ?float $oldPrice, float $newPrice): array
    {
        $newPrice = round($newPrice, 2);
        if ($tiers === []) {
            return [];
        }
        if ($oldPrice !== null && $oldPrice > 0) {
            $factor = $newPrice / $oldPrice;
        } elseif ($tiers[0]['SellingPrice'] >= $newPrice && $tiers[0]['SellingPrice'] > 0) {
            $factor = ($newPrice * 0.98) / $tiers[0]['SellingPrice'];
        } else {
            return $tiers;
        }

        $prev = $newPrice;
        $out = [];
        foreach ($tiers as $t) {
            $p = round($t['SellingPrice'] * $factor, 2);
            $p = min($p, round($prev - 0.01, 2));
            $p = max(0.01, $p);
            $t['SellingPrice'] = $p;
            $out[] = $t;
            $prev = $p;
        }

        return $out;
    }

    /**
     * Create / update the item's volume discount (POST …/item/volumediscount, SubmitVolumeDiscountRequest).
     *
     * @param  list<array{Priority:int,Quantity:int,SellingPrice:float,EnableFreeShipping:int}>  $tiers
     * @return array{ok:bool,error:string}
     */
    public function submitVolumeDiscountTiers(string $sellerPartNumber, array $tiers, ?string $itemNumber = null): array
    {
        $spn = trim($sellerPartNumber);
        if ($spn === '' || $tiers === []) {
            return ['ok' => false, 'error' => 'SellerPartNumber and tiers are required'];
        }
        $info = $itemNumber !== null && $itemNumber !== ''
            ? ['NeweggItemNumber' => $itemNumber]
            : ['SellerPartNumber' => $spn];
        // Newegg's XSD enumeration is case-sensitive: "True" / "False" (lowercase 'true' → CE003).
        $info['VolumeActivation'] = 'True';
        $info['DiscountSetting'] = ['Tier' => array_map(fn ($t) => [
            'Priority' => (string) $t['Priority'],
            'Quantity' => (string) $t['Quantity'],
            'SellingPrice' => number_format((float) $t['SellingPrice'], 2, '.', ''),
            'EnableFreeShipping' => (string) $t['EnableFreeShipping'],
        ], $tiers)];

        $res = $this->request('POST', '/marketplace/contentmgmt/item/volumediscount', [], [
            'OperationType' => 'SubmitVolumeDiscountRequest',
            'RequestBody' => ['ItemVolumeDiscountInfo' => $info],
        ]);
        $j = is_array($res['json']) ? $res['json'] : null;
        $flag = $j !== null ? (data_get($j, 'NeweggAPIResponse.IsSuccess') ?? ($j['IsSuccess'] ?? null)) : null;
        $ok = empty($res['blocked_by_cloudflare']) && $j !== null && ! $this->neweggJsonLooksLikeError($j) && $this->neweggFlagIsTrue($flag);
        if (! $ok) {
            Log::warning('Newegg volume discount update failed', ['spn' => $spn, 'tiers' => $tiers, 'response' => mb_substr((string) $res['raw'], 0, 500)]);
        }

        return ['ok' => $ok, 'error' => $ok ? '' : $this->extractItemError($res)];
    }

    /** @param list<array{Priority:int,Quantity:int,SellingPrice:float,EnableFreeShipping:int}> $tiers */
    private function describeVolumeTiers(array $tiers): string
    {
        return 'Volume discount updated: ' . implode(', ', array_map(
            fn ($t) => $t['Quantity'] . '+ @ $' . number_format($t['SellingPrice'], 2),
            $tiers
        ));
    }

    /**
     * Pull a human-readable error out of whichever shape Newegg returned.
     *
     * @param  array{ok:bool,status:int,blocked_by_cloudflare:bool,json:?array,raw:string,error:?string}  $res
     */
    private function extractItemError(array $res): string
    {
        $j = $res['json'];
        if (is_array($j)) {
            if (isset($j['Message']) && is_string($j['Message']) && $j['Message'] !== '') {
                $code = isset($j['Code']) ? (string) $j['Code'].': ' : '';

                return $code.$j['Message'];
            }
            // Flat array form: [{"Code":"CE003","Message":"..."}]
            if (isset($j[0]['Message'])) {
                $code = isset($j[0]['Code']) ? (string) $j[0]['Code'].': ' : '';

                return $code.(string) $j[0]['Message'];
            }
            // Envelope form: {NeweggAPIResponse:{Errors:[{Description}]}}
            $errs = data_get($j, 'NeweggAPIResponse.Errors', null);
            if (is_array($errs)) {
                $first = isset($errs['Description']) ? $errs : (is_array(reset($errs)) ? reset($errs) : null);
                if (is_array($first)) {
                    $msg = (string) ($first['Description'] ?? ($first['Message'] ?? ''));
                    if ($msg !== '') {
                        return $msg;
                    }
                }
            }
        }
        if (!empty($res['error'])) {
            return (string) $res['error'];
        }
        return 'HTTP ' . $res['status'];
    }

    /**
     * Newegg requires CountryCode ↔ Currency alignment. Returns the canonical
     * currency for a Newegg-supported destination country (null for unknown so
     * callers can pass through whatever they were given).
     */
    private function defaultCurrencyForCountry(string $country): ?string
    {
        return [
            'USA' => 'USD',
            'CAN' => 'CAD',
            'CHN' => 'CNY',
            'JPN' => 'JPY',
            'GBR' => 'GBP',
            'AUS' => 'AUD',
        ][strtoupper($country)] ?? null;
    }

    /**
     * Submit an Item Basic Information Report request (async). Returns a
     * RequestID you then poll with getReportResult().
     *   POST /marketplace/reportmgmt/report/submitrequest?sellerid=XXXX
     *
     * @param  int  $status  0 = All, 1 = Active, 2 = Inactive
     * @param  string  $fileType  TXT | CSV | XLS
     * @return array{ok:bool,status:int,blocked_by_cloudflare:bool,json:?array,raw:string,error:?string}
     */
    public function submitItemBasicInfoReport(int $status = 0, string $fileType = 'CSV'): array
    {
        return $this->request('POST', '/marketplace/reportmgmt/report/submitrequest', [], [
            'OperationType' => 'ItemBasicInfoReportRequest',
            'RequestBody'   => [
                'ItemBasicInfoReportCriteria' => [
                    'RequestType' => 'ITEM_BASIC_INFO_REPORT',
                    'Status'      => $status,
                    'FileType'    => $fileType,
                ],
            ],
        ]);
    }

    /**
     * Poll a previously submitted report. When ready the response carries a
     * ReportFileURL (an ftp:// link to the result file).
     *   PUT /marketplace/reportmgmt/report/result?sellerid=XXXX
     *
     * @return array{ok:bool,status:int,blocked_by_cloudflare:bool,json:?array,raw:string,error:?string}
     */
    public function getReportResult(string $requestId, string $operationType = 'ItemBasicInfoReportRequest'): array
    {
        return $this->request('PUT', '/marketplace/reportmgmt/report/result', [], [
            'OperationType' => $operationType,
            'RequestBody'   => ['RequestID' => $requestId],
        ]);
    }

    /**
     * Low-level request helper. Returns a normalized result array instead of
     * throwing, so callers (and the artisan test command) can inspect exactly
     * what came back — including a Cloudflare challenge page.
     *
     * @param  array<string,mixed>  $query
     * @param  array<string,mixed>|null  $body
     * @return array{ok:bool,status:int,blocked_by_cloudflare:bool,json:?array,raw:string,error:?string}
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null): array
    {
        $query = array_merge(['sellerid' => $this->sellerId], $query);
        $url   = $this->baseUrl . '/' . ltrim($path, '/');

        try {
            $http = Http::withoutVerifying()
                ->withHeaders([
                    'Authorization' => $this->apiKey,
                    'SecretKey'     => $this->secretKey,
                    'Content-Type'  => 'application/json',
                    'Accept'        => 'application/json',
                ])
                ->timeout($this->timeout)
                ->connectTimeout($this->connectTimeout);

            $response = $body !== null
                ? $http->send($method, $url, ['query' => $query, 'json' => $body])
                : $http->send($method, $url, ['query' => $query]);

            return $this->normalize($response);
        } catch (\Throwable $e) {
            Log::error('Newegg API request failed', ['url' => $url, 'error' => $e->getMessage()]);

            return [
                'ok'                    => false,
                'status'                => 0,
                'blocked_by_cloudflare' => false,
                'json'                  => null,
                'raw'                   => '',
                'error'                 => $e->getMessage(),
            ];
        }
    }

    /**
     * @return array{ok:bool,status:int,blocked_by_cloudflare:bool,json:?array,raw:string,error:?string}
     */
    protected function normalize(Response $response): array
    {
        $status = $response->status();
        $raw    = $response->body();
        $json   = null;

        $isCloudflare = $response->header('cf-mitigated') !== ''
            || str_contains((string) $response->header('server'), 'cloudflare') && str_contains($raw, 'CAPTCHA');

        if (!$isCloudflare) {
            $decoded = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $json = $decoded;
            }
        }

        return [
            'ok'                    => $response->successful() && $json !== null,
            'status'                => $status,
            'blocked_by_cloudflare' => $isCloudflare,
            'json'                  => $json,
            'raw'                   => $raw,
            'error'                 => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $itemFields
     * @return array{success: bool, message: string}
     */
    protected function pushItemContent(string $sku, array $itemFields): array
    {
        $sku = trim($sku);
        if ($sku === '' || $itemFields === []) {
            return ['success' => false, 'message' => 'SKU and content fields are required.'];
        }

        if (! $this->sellerId || ! $this->apiKey || ! $this->secretKey) {
            return ['success' => false, 'message' => 'Newegg API credentials are not configured.'];
        }

        $lastMessage = 'Newegg content update failed.';
        $paths = [
            '/marketplace/contentmgmt/item/basicinfo',
            '/marketplace/contentmgmt/item/update',
        ];
        $restFields = array_diff_key($itemFields, array_flip(['ImageMode', 'FeedWaitSeconds', 'Activate']));
        foreach ($this->neweggSkuCandidates($sku) as $candidate) {
            $body = ['Item' => array_merge(['SellerPartNumber' => $candidate], $restFields)];
            foreach ($paths as $path) {
                $res = $this->request('PUT', $path, [], $body);
                if ($this->extractItemSuccess($res)) {
                    return ['success' => true, 'message' => 'Newegg product content updated.'];
                }
                $lastMessage = $this->extractItemError($res);
            }
        }

        $feed = $this->submitItemBasicInfoFeed($sku, $itemFields);
        if ($feed['success'] ?? false) {
            return $feed;
        }
        if (trim((string) ($feed['message'] ?? '')) !== '') {
            $lastMessage = (string) $feed['message'];
        }

        return ['success' => false, 'message' => $lastMessage];
    }

    /**
     * @return list<string>
     */
    protected function neweggSkuCandidates(string $sku): array
    {
        $sku = trim($sku);
        $out = [];
        foreach ([
            $sku,
            str_replace(' ', '', $sku),
            preg_replace('/\s+/', '-', $sku) ?: '',
        ] as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate !== '' && ! in_array($candidate, $out, true)) {
                $out[] = $candidate;
            }
        }

        return $out;
    }

    /**
     * Newegg title/content REST paths often 404; ITEM_DATA feed is the documented write API.
     *
     * @param  array<string, mixed>  $itemFields
     * @return array{success: bool, message: string}
     */
    protected function submitItemBasicInfoFeed(string $sku, array $itemFields, string $platform = 'b2c'): array
    {
        if (! $this->sellerId || ! $this->apiKey || ! $this->secretKey) {
            return ['success' => false, 'message' => 'Newegg API credentials are not configured.'];
        }

        if (trim((string) ($itemFields['SubCategoryID'] ?? $itemFields['subcategory_id'] ?? '')) === '') {
            $itemFields['SubCategoryID'] = $this->lookupItemSubcategoryId($sku, $platform);
        }
        if (! preg_match('/^\d+$/', trim((string) ($itemFields['SubCategoryID'] ?? '')))) {
            return [
                'success' => false,
                'message' => 'Newegg content updates require the item SubCategoryID (the feed is rejected with "Subcategory is missing" without it). '
                    .'Could not resolve it for '.$sku.'; tried: '
                    .($this->lastSubcategorySources !== [] ? implode('; ', $this->lastSubcategorySources) : 'none')
                    .'. Pick the Newegg category on this SKU\'s Listing Manager Newegg draft (Category tab), then push again.',
            ];
        }
        $xml = self::buildItemContentFeedXml($this->neweggSkuCandidates($sku)[0] ?? $sku, $itemFields);
        if ($xml === '') {
            return ['success' => false, 'message' => 'No Newegg title, description, bullet or image fields to submit.'];
        }

        $submitted = $this->submitXmlFeed($xml, 'ITEM_DATA', $platform);
        if (empty($submitted['success'])) {
            return $submitted;
        }
        $requestId = trim((string) ($submitted['request_id'] ?? ''));
        $wait = isset($itemFields['FeedWaitSeconds'])
            ? max(0, (int) $itemFields['FeedWaitSeconds'])
            : (int) config('services.newegg.content_feed_wait_seconds', 30);

        return $this->waitForContentFeed($sku, $requestId, $platform, $wait);
    }

    /**
     * ITEM_DATA feed that updates an item already in the seller's list. Newegg processes title,
     * description and bullets under "Update Item" and images under "Replace Image" /
     * "Update/Append Image" (the image actions ignore every other field), so the two go in as
     * separate <Item> rows of one feed. Returns '' when there is nothing to send.
     *
     * @param  array<string, mixed>  $itemFields
     */
    public static function buildItemContentFeedXml(string $sellerPartNumber, array $itemFields): string
    {
        $sellerPart = '<SellerPartNumber>'.htmlspecialchars($sellerPartNumber, ENT_XML1 | ENT_COMPAT, 'UTF-8').'</SellerPartNumber>';
        $cdata = static fn (string $text): string => '<![CDATA['.str_replace(']]>', ']] >', self::asciiForFeed($text)).']]>';

        $subcategoryId = trim((string) ($itemFields['SubCategoryID'] ?? $itemFields['subcategory_id'] ?? ''));
        $summary = ($subcategoryId !== '' && preg_match('/^\d+$/', $subcategoryId))
            ? '<SummaryInfo><SubCategoryID>'.htmlspecialchars($subcategoryId, ENT_XML1 | ENT_COMPAT, 'UTF-8').'</SubCategoryID></SummaryInfo>'
            : '';

        $basic = '';
        $title = trim((string) ($itemFields['WebsiteShortTitle'] ?? $itemFields['Title'] ?? ''));
        if ($title !== '') {
            $basic .= '<WebsiteShortTitle>'.$cdata($title).'</WebsiteShortTitle>';
        }
        $description = self::descriptionHtmlForFeed((string) ($itemFields['ProductDescription'] ?? $itemFields['ItemDescription'] ?? ''));
        if ($description !== '') {
            $basic .= '<ProductDescription>'.$cdata($description).'</ProductDescription>';
        }
        $bulletsRaw = (string) ($itemFields['BulletDescription'] ?? '');
        $bullets = array_values(array_filter(array_map('trim', preg_split('/\r?\n|\^\^/', $bulletsRaw) ?: [])));
        if ($bullets !== []) {
            $basic .= '<BulletDescription>'.$cdata(implode('^^', array_slice($bullets, 0, 5))).'</BulletDescription>';
        }
        // Item size (inches) and weight (pounds): the same elements a created item carries.
        $dimL = trim((string) ($itemFields['ItemLength'] ?? ''));
        $dimW = trim((string) ($itemFields['ItemWidth'] ?? ''));
        $dimH = trim((string) ($itemFields['ItemHeight'] ?? ''));
        if ($dimL !== '' && $dimW !== '' && $dimH !== '') {
            $basic .= '<ItemDimension><ItemLength>'.htmlspecialchars($dimL, ENT_XML1).'</ItemLength><ItemWidth>'.htmlspecialchars($dimW, ENT_XML1)
                .'</ItemWidth><ItemHeight>'.htmlspecialchars($dimH, ENT_XML1).'</ItemHeight></ItemDimension>';
        }
        $itemWeight = trim((string) ($itemFields['ItemWeight'] ?? ''));
        if ($itemWeight !== '') {
            $basic .= '<ItemWeight>'.htmlspecialchars($itemWeight, ENT_XML1).'</ItemWeight>';
        }

        $items = '';
        if ($basic !== '') {
            $items .= '<Item><Action>Update Item</Action><BasicInfo>'.$sellerPart.$basic.'</BasicInfo></Item>';
        }
        $imageXml = self::neweggItemImagesXml($itemFields);
        if ($imageXml !== '') {
            $append = strtolower(trim((string) ($itemFields['ImageMode'] ?? 'replace'))) === 'append';
            $activate = ($itemFields['Activate'] ?? true) ? '<ActivationMark>True</ActivationMark>' : '';
            $items .= '<Item><Action>'.($append ? 'Update/Append Image' : 'Replace Image').'</Action>'
                .'<BasicInfo>'.$sellerPart.$activate.$imageXml.'</BasicInfo></Item>';
        }
        if ($items === '') {
            return '';
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<NeweggEnvelope>'
            .'<Header><DocumentVersion>1.0</DocumentVersion></Header>'
            .'<MessageType>BatchItemCreation</MessageType>'
            .'<Message><Itemfeed>'.$summary.$items.'</Itemfeed></Message>'
            .'</NeweggEnvelope>';
    }

    /**
     * Poll a content feed for up to $maxSeconds so the caller learns whether Newegg accepted it
     * instead of treating "submitted" as done.
     *
     * @return array{success: bool, message: string, request_id: string, pending?: bool}
     */
    protected function waitForContentFeed(string $sku, string $requestId, string $platform, int $maxSeconds): array
    {
        if ($requestId === '') {
            return ['success' => true, 'message' => 'Newegg item feed submitted.', 'request_id' => ''];
        }
        $deadline = time() + $maxSeconds;
        $status = ['success' => true, 'status' => '', 'message' => ''];
        while (true) {
            $status = $this->getFeedStatus($requestId, $platform);
            if (str_contains(strtolower((string) ($status['message'] ?? '')), 'cloudflare')) {
                break;
            }
            $report = $this->getFeedResult($requestId, $platform);
            $state = strtoupper(trim((string) ($status['status'] ?? '')));
            if (! self::neweggFeedStillOpen($state, $report)) {
                $errors = $report['errors'] ?? [];
                if ($errors !== [] && (int) ($report['success_count'] ?? 0) < 1) {
                    return [
                        'success' => false,
                        'message' => 'Newegg rejected the update for '.$sku.' (RequestId '.$requestId.'): '.implode(' ', array_slice($errors, 0, 4)),
                        'request_id' => $requestId,
                    ];
                }
                if (empty($status['success']) && trim((string) ($status['message'] ?? '')) !== '') {
                    return [
                        'success' => false,
                        'message' => 'Newegg feed '.$state.' for '.$sku.' (RequestId '.$requestId.'): '.$status['message'],
                        'request_id' => $requestId,
                    ];
                }

                return [
                    'success' => true,
                    'message' => 'Newegg accepted the update for '.$sku.' (RequestId '.$requestId.').'
                        .($errors !== [] ? ' Notes: '.implode(' ', array_slice($errors, 0, 3)) : '')
                        .' Changes appear on the listing after Newegg processes them (images usually within a few hours).',
                    'request_id' => $requestId,
                ];
            }
            if (time() + 5 > $deadline) {
                break;
            }
            sleep(5);
        }

        return [
            'success' => true,
            'pending' => true,
            'message' => 'Newegg item feed submitted for '.$sku.' (RequestId '.$requestId.'); Newegg is still processing it.'
                .' If the change is not visible within an hour, check Seller Portal > Data Feeds > Feed Status for this RequestId.',
            'request_id' => $requestId,
        ];
    }

    /**
     * Newegg wants a direct JPG/JPEG/GIF link: drop cache-buster query strings (Shopify ?v=…) and
     * skip formats it does not accept.
     */
    public static function neweggImageUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || ! preg_match('#^https?://#i', $url)) {
            return '';
        }
        $parts = parse_url($url);
        $path = (string) ($parts['path'] ?? '');
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext !== '' && ! in_array($ext, ['jpg', 'jpeg', 'gif'], true)) {
            $copy = \App\Support\Marketplace\ListingManagerImageStore::jpegCopyUrl($url);

            return $copy !== '' && $copy !== $url ? self::neweggImageUrl($copy) : '';
        }
        $clean = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '').$path;
        if (! empty($parts['query']) && ! preg_match('/^v=\d+$/', (string) $parts['query'])) {
            // Non-Shopify hosts may need their query string to serve the file.
            $clean .= '?'.$parts['query'];
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $itemFields
     */
    protected static function neweggItemImagesXml(array $itemFields): string
    {
        $urls = [];
        foreach (['Image', 'PrimaryImage', 'ImageUrl'] as $key) {
            $value = trim((string) ($itemFields[$key] ?? ''));
            if ($value !== '' && preg_match('#^https?://#i', $value)) {
                $urls[] = $value;
            }
        }
        if (! empty($itemFields['ItemImages']) && is_array($itemFields['ItemImages'])) {
            foreach ($itemFields['ItemImages'] as $img) {
                if (is_string($img) && preg_match('#^https?://#i', trim($img))) {
                    $urls[] = trim($img);
                } elseif (is_array($img)) {
                    $url = trim((string) ($img['ImageUrl'] ?? $img['Url'] ?? $img['url'] ?? ''));
                    if ($url !== '' && preg_match('#^https?://#i', $url)) {
                        $urls[] = $url;
                    }
                }
            }
        }
        if (! empty($itemFields['AdditionalImages']) && is_array($itemFields['AdditionalImages'])) {
            foreach ($itemFields['AdditionalImages'] as $img) {
                if (is_string($img) && preg_match('#^https?://#i', trim($img))) {
                    $urls[] = trim($img);
                }
            }
        }
        $urls = array_values(array_unique(array_filter(array_map([self::class, 'neweggImageUrl'], $urls))));
        if ($urls === []) {
            return '';
        }

        $xml = '<ItemImages>';
        foreach ($urls as $i => $url) {
            $safe = htmlspecialchars($url, ENT_XML1 | ENT_COMPAT, 'UTF-8');
            $primary = $i === 0 ? 'true' : 'false';
            $xml .= '<Image><ImageUrl>'.$safe.'</ImageUrl><IsPrimary>'.$primary.'</IsPrimary></Image>';
        }

        return $xml.'</ItemImages>';
    }

    public function updateTitle(string $sku, string $title): array
    {
        return $this->pushItemContent($sku, [
            'WebsiteShortTitle' => $title,
            'Title' => $title,
        ]);
    }

    /**
     * Push title, description, bullets and images to an existing item in one ITEM_DATA feed.
     *
     * @param  array{title?: string, description?: string, bullets?: list<string>|string, images?: list<string>}  $content
     * @return array{success: bool, message: string, request_id?: string, pending?: bool}
     */
    public function updateItemContent(string $sku, array $content, int $waitSeconds = 45, string $platform = 'b2c'): array
    {
        $fields = ['FeedWaitSeconds' => $waitSeconds];
        if (trim((string) ($content['title'] ?? '')) !== '') {
            $fields['WebsiteShortTitle'] = trim((string) $content['title']);
        }
        if (trim((string) ($content['description'] ?? '')) !== '') {
            $fields['ProductDescription'] = (string) $content['description'];
        }
        $bullets = $content['bullets'] ?? [];
        $bullets = is_array($bullets) ? implode("\n", array_filter(array_map('trim', $bullets))) : trim((string) $bullets);
        if ($bullets !== '') {
            $fields['BulletDescription'] = $bullets;
        }
        $images = is_array($content['images'] ?? null) ? array_values(array_filter(array_map('trim', $content['images']))) : [];
        if ($images !== []) {
            $fields['ItemImages'] = $images;
        }
        if (count($fields) === 1) {
            return ['success' => false, 'message' => 'No Newegg content fields to submit.'];
        }

        return $this->submitItemBasicInfoFeed($sku, $fields, $platform);
    }

    /**
     * Item size (inches) and weight (pounds) of a SKU from Dim/Wt Master, sent to the live Newegg item
     * (ITEM_DATA feed, "Update Item": ItemDimension and ItemWeight).
     *
     * @return array{success: bool, message: string}
     */
    public function updateDimWt(string $sku, float $length, float $width, float $height, float $weightLb, string $platform = 'b2c'): array
    {
        $fields = ['FeedWaitSeconds' => 25];
        if ($length > 0 && $width > 0 && $height > 0) {
            $fields['ItemLength'] = $this->neweggDimension($length);
            $fields['ItemWidth'] = $this->neweggDimension($width);
            $fields['ItemHeight'] = $this->neweggDimension($height);
        }
        if ($weightLb > 0) {
            $fields['ItemWeight'] = $this->neweggDimension($weightLb);
        }
        if (count($fields) === 1) {
            return ['success' => false, 'message' => 'No dimensions or weight to send.'];
        }

        return $this->submitItemBasicInfoFeed(trim($sku), $fields, $platform === 'b2b' ? 'b2b' : 'b2c');
    }

    public function updateBulletPoints(string $identifier, string $bulletPoints): array
    {
        return $this->pushItemContent($identifier, [
            'BulletDescription' => $bulletPoints,
        ]);
    }

    public function updateProductDescription(string $identifier, string $description): array
    {
        return $this->updateDescription($identifier, $description);
    }

    /**
     * The REST content endpoints answer "success" while ignoring description/image fields, so these
     * go straight to the ITEM_DATA feed, the only write path Newegg applies them from.
     */
    public function updateDescription(string $identifier, string $description, array $imageUrls = []): array
    {
        $description = self::descriptionHtmlForFeed($description);
        if (trim($identifier) === '' || $description === '') {
            return ['success' => false, 'message' => 'SKU and description are required.'];
        }

        return $this->submitItemBasicInfoFeed(trim($identifier), ['ProductDescription' => $description]);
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
        $usable = array_values(array_unique(array_filter(array_map([self::class, 'neweggImageUrl'], $images))));
        if ($usable === []) {
            return [
                'success' => false,
                'message' => 'Newegg only accepts JPG/JPEG/GIF image links; none of the '.count($images).' image(s) qualify (PNG/WebP are rejected).',
            ];
        }

        $result = $this->submitItemBasicInfoFeed(trim($identifier), [
            'ItemImages' => $usable,
            'ImageMode' => strtolower(trim($mode)) === 'append' ? 'append' : 'replace',
        ]);
        $skipped = count($images) - count($usable);
        if (($result['success'] ?? false) && $skipped > 0) {
            $result['message'] = trim((string) ($result['message'] ?? '')).' '.$skipped.' non-JPG/GIF image(s) were skipped.';
        }

        return $result;
    }

    /**
     * @param  list<string>  $videos
     * @return array{success: bool, message: string, normalized_urls?: list<string>}
     */
    public function updateVideos(string $identifier, array $videos, string $mode = 'replace'): array
    {
        $videos = array_slice(array_values(array_unique(array_filter(array_map('trim', $videos), fn ($v) => $v !== ''))), 0, 1);
        if (trim($identifier) === '' || $videos === []) {
            return ['success' => false, 'message' => 'Seller part number and at least one video URL are required.'];
        }

        foreach ($videos as $url) {
            if (! preg_match('#^https?://#i', $url)) {
                return ['success' => false, 'message' => 'Invalid video URL (must be http/https).'];
            }
        }

        if (! $this->sellerId || ! $this->apiKey || ! $this->secretKey) {
            return ['success' => false, 'message' => 'Newegg API credentials are not configured.'];
        }

        $sku = trim($identifier);
        $body = [
            'Item' => [
                'SellerPartNumber' => $sku,
                'VideoUrl' => $videos[0],
                'ProductVideoUrl' => $videos[0],
            ],
        ];

        $paths = [
            "/contentmgmt/item/basicinfo?sellerid={$this->sellerId}",
            "/contentmgmt/item/update?sellerid={$this->sellerId}",
        ];

        $lastMessage = 'Newegg video update failed.';
        foreach ($paths as $path) {
            $res = $this->request('PUT', $path, [], $body);
            if ($this->extractItemSuccess($res)) {
                $this->saveVideoUrlsToMetricsRow('newegg_metrics', $sku, $videos);

                return ['success' => true, 'message' => 'Newegg product video updated.', 'normalized_urls' => $videos];
            }
            $lastMessage = $this->extractItemError($res);
        }

        return ['success' => false, 'message' => $lastMessage];
    }

    /**
     * Content feeds are rejected with "Subcategory is missing" unless Itemfeed has SummaryInfo/SubCategoryID.
     */
    protected function lookupItemSubcategoryId(string $sku, string $platform = 'b2c'): string
    {
        $sku = trim($sku);
        $this->lastSubcategorySources = [];
        if ($sku === '') {
            return $this->subcategoryFromConfig();
        }

        Cache::forget('newegg.item.subcategory.v1.'.$platform.'.'.md5(strtoupper($sku)));
        $cacheKey = $this->itemSubcategoryCacheKey($sku, $platform);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && preg_match('/^\d+$/', $cached) && $cached !== '0') {
            $this->lastSubcategorySources[] = 'cache (hit)';

            return $cached;
        }

        $resolvers = [
            'Listing Manager draft (this SKU)' => fn () => $this->subcategoryFromDrafts([$sku], $platform),
            'Newegg Item Basic Info report (newegg_items)' => fn () => $this->subcategoryFromItemReport($sku, $platform),
            'previous Newegg feed results' => fn () => $this->subcategoryFromFeedResults($sku, $platform),
            'Newegg item inventory / lookup API' => fn () => $this->subcategoryFromItemApi($sku, $platform),
            'Listing Manager drafts (same parent SKUs)' => fn () => $this->subcategoryFromSiblingDrafts($sku, $platform),
        ];
        foreach ($resolvers as $label => $resolver) {
            try {
                $found = (string) $resolver();
            } catch (\Throwable $e) {
                Log::warning('Newegg subcategory resolver failed', ['sku' => $sku, 'source' => $label, 'error' => $e->getMessage()]);
                $found = '';
            }
            $this->lastSubcategorySources[] = $label.($found !== '' ? ' (found '.$found.')' : '');
            if ($found !== '') {
                Cache::put($cacheKey, $found, now()->addDays(30));

                return $found;
            }
        }

        return $this->subcategoryFromConfig();
    }

    private function itemSubcategoryCacheKey(string $sku, string $platform): string
    {
        return 'newegg.item.subcategory.v2.'.$platform.'.'.md5(strtoupper(trim($sku)));
    }

    private function subcategoryFromConfig(): string
    {
        $configured = trim((string) config('services.newegg.default_subcategory_id', ''));
        $this->lastSubcategorySources[] = 'NEWEGG_DEFAULT_SUBCATEGORY_ID'.($configured !== '' ? ' (found '.$configured.')' : ' (not set)');

        return preg_match('/^\d+$/', $configured) ? $configured : '';
    }

    private static function numericSubcategory(mixed $value): string
    {
        $value = trim((string) (is_scalar($value) ? $value : ''));

        return ($value !== '' && $value !== '0' && preg_match('/^\d+$/', $value)) ? $value : '';
    }

    /**
     * @return list<int>
     */
    private function neweggChannelIds(string $platform): array
    {
        if (! class_exists(\App\Models\ChannelMaster::class)) {
            return [];
        }
        $preferred = [];
        $other = [];
        foreach (\App\Models\ChannelMaster::query()->get(['id', 'channel']) as $channel) {
            $key = \App\Support\Marketplace\ListingChannelCounts::normalize((string) $channel->channel);
            if (! str_starts_with($key, 'newegg')) {
                continue;
            }
            $isB2b = str_contains($key, 'b2b') || str_contains($key, 'business');
            if (($platform === 'b2b') === $isB2b) {
                $preferred[] = (int) $channel->id;
            } else {
                $other[] = (int) $channel->id;
            }
        }

        return array_merge($preferred, $other);
    }

    /**
     * Newegg drafts store the selected subcategory as primary_category_id / category_id.
     *
     * @param  list<string>  $skus
     */
    private function subcategoryFromDrafts(array $skus, string $platform): string
    {
        $channelIds = $this->neweggChannelIds($platform);
        $skus = array_values(array_filter(array_map('trim', $skus)));
        if ($channelIds === [] || $skus === []) {
            return '';
        }
        $drafts = \App\Models\ListingManagerChannelDraft::query()
            ->whereIn('channel_id', $channelIds)
            ->whereIn('seller_sku', $skus)
            ->orderByDesc('updated_at')
            ->get(['channel_id', 'seller_sku', 'listing_details']);
        $drafts = $drafts->sortBy(fn ($d) => array_search((int) $d->channel_id, $channelIds, true))->values();
        foreach ($drafts as $draft) {
            $details = is_array($draft->listing_details) ? $draft->listing_details : [];
            foreach (['newegg_subcategory_id', 'subcategory_id', 'SubCategoryID', 'primary_category_id', 'category_id', 'category_uuid'] as $key) {
                $id = self::numericSubcategory($details[$key] ?? null);
                if ($id !== '') {
                    return $id;
                }
            }
        }

        return '';
    }

    private function subcategoryFromSiblingDrafts(string $sku, string $platform): string
    {
        $pm = \App\Models\ProductMaster::query()->where('sku', $sku)->first(['sku', 'parent']);
        $parent = trim((string) ($pm->parent ?? ''));
        if ($parent === '') {
            return '';
        }
        $siblings = \App\Models\ProductMaster::query()
            ->where('parent', $parent)
            ->where('sku', '!=', $sku)
            ->limit(100)
            ->pluck('sku')
            ->map(fn ($s) => trim((string) $s))
            ->filter()
            ->values()
            ->all();
        $siblings[] = $parent;

        return $this->subcategoryFromDrafts($siblings, $platform);
    }

    /**
     * Item Basic Info report rows (newegg:items --save) keep every report column in raw_json.
     */
    private function subcategoryFromItemReport(string $sku, string $platform): string
    {
        if (! class_exists(\App\Models\NeweggItem::class) || ! \Illuminate\Support\Facades\Schema::hasTable('newegg_items')) {
            return '';
        }
        $rows = \App\Models\NeweggItem::query()
            ->whereIn('seller_part_number', $this->neweggSkuCandidates($sku))
            ->get(['raw_json']);
        foreach ($rows as $row) {
            $raw = $row->raw_json;
            if (is_string($raw)) {
                $raw = json_decode($raw, true);
            }
            if (! is_array($raw)) {
                continue;
            }
            $id = $this->neweggSubcategoryIdFromPayload($raw);
            if ($id !== '') {
                return $id;
            }
            foreach ($raw as $key => $value) {
                $norm = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $key) ?? '');
                if (in_array($norm, ['subcategoryid', 'subcatid', 'itemsubcategoryid'], true)) {
                    $id = self::numericSubcategory($value);
                    if ($id !== '') {
                        return $id;
                    }
                }
            }
            foreach ($raw as $key => $value) {
                $norm = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $key) ?? '');
                if (in_array($norm, ['subcategory', 'subcategoryname', 'itemsubcategory'], true) && is_string($value) && trim($value) !== '') {
                    $id = self::numericSubcategory($value) ?: $this->subcategoryIdByName($value, $platform);
                    if ($id !== '') {
                        return $id;
                    }
                }
            }
        }

        return '';
    }

    private function subcategoryIdByName(string $name, string $platform): string
    {
        $needle = mb_strtolower(trim($name));
        if ($needle === '') {
            return '';
        }
        foreach ($this->listingCategoryLeaves($platform) as $leaf) {
            if (mb_strtolower(trim((string) ($leaf['name'] ?? ''))) === $needle
                || mb_strtolower(trim((string) ($leaf['path'] ?? ''))) === $needle) {
                return (string) $leaf['id'];
            }
        }

        return '';
    }

    /**
     * ITEM_DATA processing reports echo AdditionalInfo.SubCategoryID per SellerPartNumber.
     */
    private function subcategoryFromFeedResults(string $sku, string $platform): string
    {
        $requestIds = [];
        $pending = trim((string) Cache::get($this->pendingNeweggFeedCacheKey($platform, $sku), ''));
        if ($pending !== '') {
            $requestIds[] = $pending;
        }
        $channelIds = $this->neweggChannelIds($platform);
        if ($channelIds !== []) {
            $drafts = \App\Models\ListingManagerChannelDraft::query()
                ->whereIn('channel_id', $channelIds)
                ->where('seller_sku', $sku)
                ->get(['listing_details']);
            foreach ($drafts as $draft) {
                $details = is_array($draft->listing_details) ? $draft->listing_details : [];
                foreach (['newegg_feed_request_id', 'newegg_request_id', 'feed_request_id'] as $key) {
                    $id = trim((string) ($details[$key] ?? ''));
                    if ($id !== '' && ! in_array($id, $requestIds, true)) {
                        $requestIds[] = $id;
                    }
                }
            }
        }

        $wanted = array_map('strtoupper', $this->neweggSkuCandidates($sku));
        foreach (array_slice($requestIds, 0, 3) as $requestId) {
            $path = ($platform === 'b2b' ? '/marketplace/b2b' : '/marketplace').'/datafeedmgmt/feeds/result/'.$requestId;
            $res = $this->request('GET', $path);
            $payload = is_array($res['json'] ?? null) ? $res['json'] : [];
            $raw = (string) ($res['raw'] ?? '');
            if ($payload === [] && $raw !== '' && str_contains($raw, '<')) {
                $xml = @simplexml_load_string($raw);
                $payload = $xml !== false ? (json_decode((string) json_encode($xml), true) ?: []) : [];
            }
            $results = data_get($payload, 'NeweggEnvelope.Message.ProcessingReport.Result')
                ?? data_get($payload, 'Message.ProcessingReport.Result')
                ?? data_get($payload, 'ProcessingReport.Result')
                ?? [];
            if (is_array($results) && (isset($results['AdditionalInfo']) || isset($results['ErrorList']))) {
                $results = [$results];
            }
            foreach (is_array($results) ? $results : [] as $row) {
                $info = is_array($row['AdditionalInfo'] ?? null) ? $row['AdditionalInfo'] : [];
                $part = strtoupper(trim((string) ($info['SellerPartNumber'] ?? '')));
                $id = self::numericSubcategory($info['SubCategoryID'] ?? null);
                if ($id !== '' && ($part === '' || in_array($part, $wanted, true))) {
                    return $id;
                }
            }
        }

        return '';
    }

    private function subcategoryFromItemApi(string $sku, string $platform): string
    {
        foreach ($this->neweggSkuCandidates($sku) as $candidate) {
            $inv = $this->getItemInventory($candidate, 1);
            if (! empty($inv['blocked_by_cloudflare'])) {
                return '';
            }
            $found = $this->neweggSubcategoryIdFromPayload($inv['json'] ?? null);
            if ($found !== '') {
                return $found;
            }
            $path = $platform === 'b2b'
                ? '/marketplace/b2b/contentmgmt/item/lookup'
                : '/marketplace/contentmgmt/item/lookup';
            $lookup = $this->request('POST', $path, [], [
                'Type' => '1',
                'Value' => $candidate,
            ]);
            $found = $this->neweggSubcategoryIdFromPayload($lookup['json'] ?? null);
            if ($found !== '') {
                return $found;
            }
        }

        return '';
    }

    private function neweggSubcategoryIdFromPayload(mixed $payload): string
    {
        if (! is_array($payload)) {
            return '';
        }
        foreach (['SubCategoryID', 'SubcategoryID', 'subcategory_id', 'SubCategoryId'] as $key) {
            $direct = trim((string) data_get($payload, $key, ''));
            if ($direct !== '' && $direct !== '0' && preg_match('/^\d+$/', $direct)) {
                return $direct;
            }
        }
        foreach ($payload as $value) {
            if (! is_array($value)) {
                continue;
            }
            $nested = $this->neweggSubcategoryIdFromPayload($value);
            if ($nested !== '') {
                return $nested;
            }
        }

        return '';
    }

    /**
     * Look up an already-listed Newegg item by Seller Part # (SKU).
     *
     * @return array{success: bool, message: string, item_number: string, blocked_by_cloudflare: bool}
     */
    public function lookupSellerItem(string $sku): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return ['success' => false, 'message' => 'SKU is required.', 'item_number' => '', 'blocked_by_cloudflare' => false];
        }

        foreach ($this->neweggSkuCandidates($sku) as $candidate) {
            $inv = $this->getItemInventory($candidate, 1);
            if (! empty($inv['blocked_by_cloudflare'])) {
                return [
                    'success' => false,
                    'message' => 'Blocked by Cloudflare (managed challenge). Whitelist this server IP in the Newegg Seller Portal.',
                    'item_number' => '',
                    'blocked_by_cloudflare' => true,
                ];
            }
            $itemNumber = $this->extractNeweggItemNumber(is_array($inv['json'] ?? null) ? $inv['json'] : []);
            if (ChannelListingRegistry::isLiveNeweggListingId($itemNumber, $sku)) {
                return [
                    'success' => true,
                    'message' => 'Newegg item already exists.',
                    'item_number' => $itemNumber,
                    'blocked_by_cloudflare' => false,
                ];
            }
        }

        return ['success' => false, 'message' => 'Item is not on Newegg yet.', 'item_number' => '', 'blocked_by_cloudflare' => false];
    }

    /**
     * Stale-listing check: does Newegg still have this Seller Part # (Get Item Inventory, type 1)?
     *
     * state "gone" only when Newegg answered every spelling of the SKU with a clear "not found" error.
     * Cloudflare, timeouts, auth, rate limit, 5xx, unreadable or unrecognised answers are "unknown".
     *
     * @return array{state: string, message: string, item_number: string}  state: live | gone | unknown
     */
    public function sellerItemState(string $sku): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return ['state' => 'unknown', 'message' => 'SKU is required.', 'item_number' => ''];
        }
        if (! $this->isConfigured()) {
            return ['state' => 'unknown', 'message' => 'Newegg API credentials are not configured.', 'item_number' => ''];
        }

        $candidates = $this->neweggSkuCandidates($sku);
        $gone = 0;
        foreach ($candidates as $candidate) {
            $inv = $this->getItemInventory($candidate, 1);
            if (! empty($inv['blocked_by_cloudflare'])) {
                return ['state' => 'unknown', 'message' => 'Blocked by Cloudflare (managed challenge).', 'item_number' => ''];
            }
            if (! empty($inv['error'])) {
                return ['state' => 'unknown', 'message' => (string) $inv['error'], 'item_number' => ''];
            }
            $status = (int) ($inv['status'] ?? 0);
            $json = $inv['json'] ?? null;
            if (! is_array($json)) {
                return ['state' => 'unknown', 'message' => 'HTTP '.$status.' without readable JSON.', 'item_number' => ''];
            }

            $itemNumber = self::itemNumberFromInventoryPayload($json);
            if ($itemNumber !== '') {
                return ['state' => 'live', 'message' => 'Newegg item '.$itemNumber.'.', 'item_number' => $itemNumber];
            }
            $isError = $this->neweggJsonLooksLikeError($json);
            if (! $isError && ($this->extractBatchItemList($json) !== [] || $this->inventoryPayloadLooksListed($json))) {
                return ['state' => 'live', 'message' => 'Newegg returned inventory for the SKU.', 'item_number' => ''];
            }

            if ($status === 0 || $status === 401 || $status === 403 || $status === 429 || $status >= 500) {
                return ['state' => 'unknown', 'message' => 'HTTP '.$status.'.', 'item_number' => ''];
            }
            $message = $this->extractItemError($inv);
            if ($isError && self::neweggMessageSaysNotFound($message)) {
                $gone++;

                continue;
            }

            Log::warning('Newegg stale check: unrecognised Get Item Inventory answer', [
                'sku' => $candidate,
                'status' => $status,
                'body' => mb_substr((string) ($inv['raw'] ?? ''), 0, 300),
            ]);

            return ['state' => 'unknown', 'message' => 'Unrecognised answer ('.mb_substr($message, 0, 120).').', 'item_number' => ''];
        }

        if ($candidates !== [] && $gone === count($candidates)) {
            return ['state' => 'gone', 'message' => 'Newegg says the Seller Part # does not exist.', 'item_number' => ''];
        }

        return ['state' => 'unknown', 'message' => 'No answer.', 'item_number' => ''];
    }

    private static function neweggMessageSaysNotFound(string $message): bool
    {
        return (bool) preg_match(
            '/not\s+found|does\s*not\s+exist|doesn\'?t\s+exist|not\s+exist|no\s+(such\s+)?(item|record)|cannot\s+find|can\'?t\s+find|could\s+not\s+find|invalid\s+(seller\s*part|item\s*number)/i',
            $message
        );
    }

    /**
     * Create a Newegg listing (or attach an existing catalog item).
     *
     * @param  array<string, mixed>  $fields
     * @return array{success: bool, message: string, item_number?: string, request_id?: string, blocked_by_cloudflare?: bool}
     */
    public function createListing(array $fields): array
    {
        if (! $this->isConfigured()) {
            return ['success' => false, 'message' => 'Newegg API credentials are not configured. Set NEWEGG_SELLER_ID, NEWEGG_API_KEY, and NEWEGG_SECRET_KEY.'];
        }

        $sku = trim((string) ($fields['sku'] ?? ''));
        if ($sku === '') {
            return ['success' => false, 'message' => 'SKU is required.'];
        }

        $existing = $this->lookupSellerItem($sku);
        if (! empty($existing['blocked_by_cloudflare'])) {
            return $existing;
        }
        if (! empty($existing['success']) && ChannelListingRegistry::isLiveNeweggListingId((string) ($existing['item_number'] ?? ''), $sku)) {
            $pickedSubcategory = self::numericSubcategory($fields['subcategory_id'] ?? null);
            if ($pickedSubcategory !== '') {
                $existingPlatform = strtolower(trim((string) ($fields['platform'] ?? 'b2c'))) === 'b2b' ? 'b2b' : 'b2c';
                Cache::forever($this->itemSubcategoryCacheKey($sku, $existingPlatform), $pickedSubcategory);
            }

            return [
                'success' => true,
                'message' => 'Connected existing Newegg listing.',
                'item_number' => (string) $existing['item_number'],
                'existing' => true,
            ];
        }

        $platform = strtolower(trim((string) ($fields['platform'] ?? 'b2c'))) === 'b2b' ? 'b2b' : 'b2c';
        $upc = $this->normalizeUpc((string) ($fields['upc'] ?? ''));
        $subcategoryId = trim((string) ($fields['subcategory_id'] ?? config('services.newegg.default_subcategory_id', '')));
        if ($subcategoryId !== '') {
            $fields['subcategory_id'] = $subcategoryId;
        }

        $pendingId = trim((string) Cache::get($this->pendingNeweggFeedCacheKey($platform, $sku), ''));
        if ($pendingId === '') {
            $pendingId = trim((string) ($fields['pending_request_id'] ?? ''));
        }
        if ($pendingId !== '') {
            Cache::put($this->pendingNeweggFeedCacheKey($platform, $sku), $pendingId, now()->addDays(7));
            $resumed = $this->resolveSubmittedNeweggItem($sku, $pendingId, $platform);
            if (! empty($resumed['success']) || ! empty($resumed['terminal']) || ! empty($resumed['still_processing'])) {
                return $this->afterNeweggFeedResolved($sku, $fields, $platform, $resumed);
            }
        }

        $submitted = null;
        if ($subcategoryId !== '') {
            $submitted = $this->submitItemCreateFeed($sku, $fields, $platform);
        } elseif ($upc !== '') {
            $submitted = $this->submitExistingItemFeed($sku, $fields, $platform);
        }

        if ($submitted === null) {
            return [
                'success' => false,
                'message' => 'Cannot create a Newegg listing without a SubCategoryID. Search and select a Newegg category before Save & Publish.',
            ];
        }
        if (empty($submitted['success'])) {
            return $submitted;
        }

        $requestId = trim((string) ($submitted['request_id'] ?? ''));
        if ($requestId !== '') {
            Cache::put($this->pendingNeweggFeedCacheKey($platform, $sku), $requestId, now()->addDays(7));
        }

        $resolved = $this->resolveSubmittedNeweggItem($sku, $requestId, $platform);

        return $this->afterNeweggFeedResolved($sku, $fields, $platform, $resolved);
    }

    /**
     * Clear the pending feed once Newegg has answered, and when the rejection is the
     * "catalog links this MPN/UPC to a removed product" case, resubmit with a distinct key.
     *
     * @param  array<string, mixed>  $fields
     * @param  array{success: bool, message: string, item_number?: string, request_id?: string, still_processing?: bool, terminal?: bool}  $resolved
     * @return array{success: bool, message: string, item_number?: string, request_id?: string, still_processing?: bool, terminal?: bool}
     */
    protected function afterNeweggFeedResolved(string $sku, array $fields, string $platform, array $resolved): array
    {
        if (! empty($resolved['still_processing'])) {
            return $resolved;
        }
        Cache::forget($this->pendingNeweggFeedCacheKey($platform, $sku));
        if (! empty($resolved['success'])) {
            Cache::forget($this->neweggCreateAttemptCacheKey($platform, $sku));
            Cache::forget($this->catalogUpcAttemptCacheKey($platform, $sku));
            Cache::forget('newegg-item-feed-maker:'.$platform.':'.strtoupper(preg_replace('/\s+/', ' ', trim($sku)) ?? trim($sku)));
            $createdSubcategory = self::numericSubcategory($fields['subcategory_id'] ?? null);
            if ($createdSubcategory !== '') {
                Cache::forever($this->itemSubcategoryCacheKey($sku, $platform), $createdSubcategory);
            }

            return $resolved;
        }
        if (! empty($resolved['terminal'])) {
            return $this->retryAfterDeadCatalogMatch($sku, $fields, $platform, $resolved);
        }

        return $resolved;
    }

    /**
     * Newegg matches Manufacturer + Manufacturer Part # and/or UPC against its catalog and lists the
     * SKU under the matched product. When that product was removed, item creation fails with
     * "ParentItemNumber: 'xxx' does not exist" no matter how many times the same data is sent.
     */
    public static function isDeadCatalogMatchError(string $message): bool
    {
        return (bool) preg_match('/parent\s*item\s*(number)?\s*:?\s*\'?[^\'\s]*\'?\s*(does not|doesn\'t|do not) exist/i', $message);
    }

    /** Newegg internal item number quoted in the rejection, e.g. 0VU-00MH-000M8. */
    public static function deadCatalogItemNumber(string $message): string
    {
        return preg_match('/parent\s*item\s*(?:number)?\s*:?\s*\'([^\']+)\'/i', $message, $m) ? trim($m[1]) : '';
    }

    /**
     * Manufacturer name Newegg's catalog holds for a UPC, from "Item with the same UPC [810099499162] already exists in
     * our system with a different manufacturer: [5 Core Inc.]". Newegg matches the name exactly ("5 Core" is not "5 Core Inc.").
     */
    public static function catalogManufacturerForUpc(string $message): string
    {
        return preg_match('/same\s+UPC\s*\[?\s*\d{8,14}\s*\]?.*?different\s+manufacturer\s*:?\s*\[\s*([^\]]+?)\s*\]/is', $message, $m) ? trim($m[1]) : '';
    }

    /**
     * Newegg already has this UPC under another manufacturer name than the one we sent. Resubmit once with exactly the
     * name Newegg quotes, then report Newegg's own answer.
     *
     * @param  array<string, mixed>  $fields
     * @param  array{success: bool, message: string, request_id?: string, terminal?: bool}  $failed
     * @return array{success: bool, message: string, request_id?: string, still_processing?: bool, terminal?: bool}
     */
    protected function retryWithCatalogManufacturer(string $sku, array $fields, string $platform, array $failed, string $maker): array
    {
        $message = trim((string) ($failed['message'] ?? ''));
        $triedKey = 'newegg-item-feed-maker:'.$platform.':'.strtoupper(preg_replace('/\s+/', ' ', trim($sku)) ?? trim($sku));
        $sent = $this->neweggManufacturer($fields);
        $guidance = ' We sent manufacturer "'.$sent.'"; Newegg\'s catalog has this UPC under "'.$maker.'".';

        if (Cache::get($triedKey) === $maker || strcasecmp($sent, $maker) === 0) {
            Cache::forget($triedKey);

            return [
                'success' => false,
                'terminal' => true,
                'message' => $message.$guidance.' Sending the catalog manufacturer name did not help: the UPC may belong to another seller\'s item. In Seller Portal > Items > Item Creation search this UPC and choose Sell This, or use a different UPC.',
                'request_id' => (string) ($failed['request_id'] ?? ''),
            ];
        }

        $retry = $fields;
        $retry['manufacturer'] = $maker;
        $subcategoryId = trim((string) ($fields['subcategory_id'] ?? ''));
        $submitted = $subcategoryId !== ''
            ? $this->submitItemCreateFeed($sku, $retry, $platform)
            : $this->submitExistingItemFeed($sku, $retry, $platform);
        if (empty($submitted['success'])) {
            return [
                'success' => false,
                'terminal' => true,
                'message' => $message.$guidance.' Resubmitting with "'.$maker.'" failed: '.trim((string) ($submitted['message'] ?? 'feed submit failed.')),
                'request_id' => (string) ($failed['request_id'] ?? ''),
                'blocked_by_cloudflare' => ! empty($submitted['blocked_by_cloudflare']),
            ];
        }

        Cache::put($triedKey, $maker, now()->addDays(7));
        $requestId = trim((string) ($submitted['request_id'] ?? ''));
        if ($requestId !== '') {
            Cache::put($this->pendingNeweggFeedCacheKey($platform, $sku), $requestId, now()->addDays(7));
        }

        return [
            'success' => false,
            'still_processing' => true,
            'request_id' => $requestId,
            'message' => 'Newegg rejected '.$sku.': '.$message.$guidance
                .' Resubmitted with manufacturer "'.$maker.'"'.($requestId !== '' ? ' (RequestId '.$requestId.')' : '')
                .'. Click Publish again in a minute to check the result.',
        ];
    }

    public static function alternateManufacturerPartNumber(string $sku, int $attempt): string
    {
        $suffix = trim((string) config('services.newegg.alternate_mpn_suffix', '-5C'));
        if ($suffix === '') {
            $suffix = '-5C';
        }

        return trim($sku).$suffix.($attempt > 1 ? $attempt : '');
    }

    protected function neweggCreateAttemptCacheKey(string $platform, string $sku): string
    {
        return 'newegg-item-feed-attempt:'.$platform.':'.strtoupper(preg_replace('/\s+/', ' ', trim($sku)) ?? trim($sku));
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  array{success: bool, message: string, request_id?: string, terminal?: bool}  $failed
     * @return array{success: bool, message: string, request_id?: string, still_processing?: bool, terminal?: bool}
     */
    protected function retryAfterDeadCatalogMatch(string $sku, array $fields, string $platform, array $failed): array
    {
        $message = trim((string) ($failed['message'] ?? ''));
        $catalogMaker = self::catalogManufacturerForUpc($message);
        if ($catalogMaker !== '') {
            return $this->retryWithCatalogManufacturer($sku, $fields, $platform, $failed, $catalogMaker);
        }
        $catalogUpc = self::conflictingCatalogUpc($message);
        if ($catalogUpc !== '') {
            return $this->offerOnCatalogUpc($sku, $fields, $platform, $failed, $catalogUpc);
        }
        $attemptKey = $this->neweggCreateAttemptCacheKey($platform, $sku);
        if (! self::isDeadCatalogMatchError($message)) {
            Cache::forget($attemptKey);

            return $failed;
        }

        $deadItem = self::deadCatalogItemNumber($message);
        $deadLabel = $deadItem !== '' ? ' ('.$deadItem.')' : '';
        $subcategoryId = trim((string) ($fields['subcategory_id'] ?? ''));
        $upc = $this->normalizeUpc((string) ($fields['upc'] ?? ''));
        $attempt = (int) Cache::get($attemptKey, 0);
        $maxAttempts = $upc !== '' ? 2 : 1;
        $guidance = ' Newegg\'s catalog links this manufacturer part number'.($upc !== '' ? '/UPC' : '')
            .' to a product that was removed'.$deadLabel.', so nothing can be created under it.'
            .' Ask Newegg (datafeeds@newegg.com) to unlink that item number from '.$sku
            .', or create the item in Seller Portal > Items > Item Creation (search the UPC, choose Sell This) and publish again to connect it.';

        if ($subcategoryId === '' || $attempt >= $maxAttempts) {
            Cache::forget($attemptKey);

            return [
                'success' => false,
                'terminal' => true,
                'message' => $message.$guidance,
                'request_id' => (string) ($failed['request_id'] ?? ''),
            ];
        }

        $attempt++;
        $retry = $fields;
        $retry['mpn'] = self::alternateManufacturerPartNumber($sku, $attempt);
        $dropUpc = $attempt >= 2;
        if ($dropUpc) {
            $retry['upc'] = '';
        }
        $submitted = $this->submitItemCreateFeed($sku, $retry, $platform);
        if (empty($submitted['success'])) {
            Cache::forget($attemptKey);

            return [
                'success' => false,
                'terminal' => true,
                'message' => $message.' Retry with manufacturer part number "'.$retry['mpn'].'" could not be submitted: '
                    .trim((string) ($submitted['message'] ?? 'feed submit failed.')).$guidance,
                'request_id' => (string) ($failed['request_id'] ?? ''),
                'blocked_by_cloudflare' => ! empty($submitted['blocked_by_cloudflare']),
            ];
        }

        $requestId = trim((string) ($submitted['request_id'] ?? ''));
        Cache::put($attemptKey, $attempt, now()->addDays(7));
        if ($requestId !== '') {
            Cache::put($this->pendingNeweggFeedCacheKey($platform, $sku), $requestId, now()->addDays(7));
        }

        return [
            'success' => false,
            'still_processing' => true,
            'request_id' => $requestId,
            'message' => 'Newegg rejected '.$sku.' because its catalog links the '
                .($dropUpc ? 'UPC and manufacturer part number' : 'manufacturer part number')
                .' to a removed product'.$deadLabel.'. Resubmitted with manufacturer part number "'.$retry['mpn'].'"'
                .($dropUpc ? ' and without the UPC' : '')
                .($requestId !== '' ? ' (RequestId '.$requestId.')' : '')
                .'. Click Publish again in a minute to check the result.',
        ];
    }

    /**
     * UPC quoted in "An item with the same manufacturer and manufacturer part # already exists
     * in our system with a different UPC [810047164579]".
     */
    public static function conflictingCatalogUpc(string $message): string
    {
        return preg_match('/same\s+manufacturer.*different\s+UPC\s*\[?\s*(\d{8,14})/is', $message, $m) ? $m[1] : '';
    }

    /**
     * Newegg's catalog already holds this Manufacturer + MPN under another UPC, so a new item
     * cannot be created. Send the offer against that catalog UPC once instead.
     *
     * @param  array<string, mixed>  $fields
     * @param  array{success: bool, message: string, request_id?: string, terminal?: bool}  $failed
     * @return array{success: bool, message: string, request_id?: string, still_processing?: bool, terminal?: bool}
     */
    protected function offerOnCatalogUpc(string $sku, array $fields, string $platform, array $failed, string $catalogUpc): array
    {
        $message = trim((string) ($failed['message'] ?? ''));
        $triedKey = $this->catalogUpcAttemptCacheKey($platform, $sku);
        $guidance = ' Newegg already has '.$sku.' in its catalog under UPC '.$catalogUpc.'.'
            .' In Seller Portal > Items > Item Creation, search UPC '.$catalogUpc.' and choose Sell This,'
            .' or correct the UPC on the product if '.$catalogUpc.' is not this item, then publish again.';

        if (Cache::get($triedKey) === $catalogUpc) {
            Cache::forget($triedKey);

            return [
                'success' => false,
                'terminal' => true,
                'message' => $message.$guidance,
                'request_id' => (string) ($failed['request_id'] ?? ''),
            ];
        }

        $retry = $fields;
        $retry['upc'] = $catalogUpc;
        $submitted = $this->submitExistingItemFeed($sku, $retry, $platform);
        if (empty($submitted['success'])) {
            return [
                'success' => false,
                'terminal' => true,
                'message' => $message.' Sending the offer on UPC '.$catalogUpc.' failed: '
                    .trim((string) ($submitted['message'] ?? 'feed submit failed.')).$guidance,
                'request_id' => (string) ($failed['request_id'] ?? ''),
                'blocked_by_cloudflare' => ! empty($submitted['blocked_by_cloudflare']),
            ];
        }

        Cache::put($triedKey, $catalogUpc, now()->addDays(7));
        $requestId = trim((string) ($submitted['request_id'] ?? ''));
        if ($requestId !== '') {
            Cache::put($this->pendingNeweggFeedCacheKey($platform, $sku), $requestId, now()->addDays(7));
        }

        return [
            'success' => false,
            'still_processing' => true,
            'request_id' => $requestId,
            'message' => 'Newegg already has '.$sku.' in its catalog under UPC '.$catalogUpc
                .'. Sent the listing against that catalog item'
                .($requestId !== '' ? ' (RequestId '.$requestId.')' : '')
                .'. Click Publish again in a minute to check the result.',
        ];
    }

    protected function catalogUpcAttemptCacheKey(string $platform, string $sku): string
    {
        return 'newegg-item-feed-catalog-upc:'.$platform.':'.strtoupper(preg_replace('/\s+/', ' ', trim($sku)) ?? trim($sku));
    }

    protected function pendingNeweggFeedCacheKey(string $platform, string $sku): string
    {
        return 'newegg-item-feed:'.$platform.':'.strtoupper(preg_replace('/\s+/', ' ', trim($sku)) ?? trim($sku));
    }

    /**
     * A feed is still open only when Newegg has not returned a result yet.
     * An empty status is not enough to skip the processing report.
     *
     * @param  array{item_number?: string, errors?: list<string>, success_count?: int, error_count?: int}  $report
     */
    public static function neweggFeedStillOpen(string $status, array $report): bool
    {
        if (self::feedReportIsActionable($report)) {
            return false;
        }

        $collapsed = strtoupper(preg_replace('/[\s_]+/', '', trim($status)) ?? '');
        if (in_array($collapsed, [
            'FINISHED', 'COMPLETED', 'SUCCESS', 'COMPLETE', 'DONE', 'PROCESSED', 'FINISH',
            'CANCELLED', 'CANCELED', 'ABORTED', 'FAILED', 'FAILURE',
        ], true)) {
            return false;
        }

        return true;
    }

    /**
     * @param  array{item_number?: string, errors?: list<string>, success_count?: int, error_count?: int}  $report
     */
    public static function feedReportIsActionable(array $report): bool
    {
        if (trim((string) ($report['item_number'] ?? '')) !== '') {
            return true;
        }
        if (($report['errors'] ?? []) !== []) {
            return true;
        }

        return (int) ($report['success_count'] ?? 0) > 0 || (int) ($report['error_count'] ?? 0) > 0;
    }

    /**
     * Check one submitted item feed and attach the 9SI when Newegg has finished it.
     * A feed that is still open is left in cache so the next publish does not send a second feed.
     *
     * @return array{success: bool, message: string, item_number?: string, request_id?: string, still_processing?: bool, terminal?: bool, blocked_by_cloudflare?: bool}
     */
    protected function resolveSubmittedNeweggItem(string $sku, string $requestId, string $platform): array
    {
        $requestId = trim($requestId);
        $feed = $requestId !== ''
            ? $this->getFeedStatus($requestId, $platform)
            : ['success' => true, 'status' => '', 'message' => ''];
        if (! empty($feed['blocked_by_cloudflare'])) {
            return [
                'success' => false,
                'message' => (string) ($feed['message'] ?? 'Blocked by Cloudflare (managed challenge).'),
                'blocked_by_cloudflare' => true,
                'request_id' => $requestId,
            ];
        }

        $status = strtoupper(trim((string) ($feed['status'] ?? '')));
        $report = $requestId !== ''
            ? $this->getFeedResult($requestId, $platform)
            : ['item_number' => '', 'errors' => [], 'success_count' => 0, 'error_count' => 0];
        if ($requestId !== '' && self::neweggFeedStillOpen($status, $report)) {
            return [
                'success' => false,
                'still_processing' => true,
                'message' => 'Newegg is still processing '.$sku.'. RequestId '.$requestId.'. Click Publish again in a minute. The same feed will be checked, and the 9SI item number will be attached when Data Feeds finishes.',
                'request_id' => $requestId,
            ];
        }

        if (($report['errors'] ?? []) !== [] && (int) ($report['success_count'] ?? 0) < 1) {
            return [
                'success' => false,
                'terminal' => true,
                // Newegg's own wording, every error, plus the feed it came from.
                'message' => implode(' ', array_slice($report['errors'], 0, 12)).($requestId !== '' ? ' (Newegg RequestId '.$requestId.')' : ''),
                'request_id' => $requestId,
            ];
        }

        $itemNumber = trim((string) ($report['item_number'] ?? ''));
        if (! ChannelListingRegistry::isLiveNeweggListingId($itemNumber, $sku)) {
            $lookup = $this->lookupSellerItem($sku);
            if (! empty($lookup['blocked_by_cloudflare'])) {
                return $lookup;
            }
            $itemNumber = trim((string) ($lookup['item_number'] ?? ''));
        }

        if (! ChannelListingRegistry::isLiveNeweggListingId($itemNumber, $sku)) {
            $hint = $requestId !== '' ? ' RequestId '.$requestId.'.' : '';
            $feedMessage = trim((string) ($feed['message'] ?? ''));
            $collapsed = strtoupper(preg_replace('/[\s_]+/', '', $status) ?? '');
            $rejected = empty($feed['success'])
                || in_array($collapsed, ['CANCELLED', 'CANCELED', 'ABORTED', 'FAILED', 'FAILURE'], true);
            if ($rejected && $feedMessage !== '' && ! str_contains(strtolower($feedMessage), 'not ready yet')) {
                return [
                    'success' => false,
                    'terminal' => true,
                    'message' => $feedMessage.$hint,
                    'request_id' => $requestId,
                ];
            }

            $errorCount = (int) ($report['error_count'] ?? 0);
            if ($errorCount > 0) {
                return [
                    'success' => false,
                    'terminal' => true,
                    'message' => 'Newegg rejected '.$sku.' with '.$errorCount.' error(s).'.$hint
                        .' Open Seller Portal > Data Feeds, download the processing report for this RequestId, fix the rejected fields, then publish again.',
                    'request_id' => $requestId,
                ];
            }

            if ($requestId !== '') {
                $finishedKey = 'newegg-feed-finished-at:'.$platform.':'.$requestId;
                $finishedAt = (int) Cache::get($finishedKey, 0);
                if ($finishedAt === 0) {
                    $finishedAt = time();
                    Cache::put($finishedKey, $finishedAt, now()->addDay());
                }
                if (time() - $finishedAt < 15 * 60) {
                    return [
                        'success' => false,
                        'still_processing' => true,
                        'message' => 'Newegg finished the feed for '.$sku.' and is adding it to Pricing & Inventory.'.$hint
                            .' The listing is connected as soon as it appears.',
                        'request_id' => $requestId,
                    ];
                }
            }

            return [
                'success' => false,
                'terminal' => true,
                'message' => 'Newegg finished the item feed 15 minutes ago but '.$sku.' is still not in Pricing & Inventory.'.$hint
                    .' Open Seller Portal > Data Feeds and check the processing report for this RequestId, then publish again.',
                'request_id' => $requestId,
            ];
        }

        return [
            'success' => true,
            'message' => 'Published '.$sku.' to Newegg ('.$itemNumber.').',
            'item_number' => $itemNumber,
            'request_id' => $requestId,
        ];
    }

    /**
     * @return array{success: bool, status: string, message: string}
     */
    public function getFeedStatus(string $requestId, string $platform = 'b2c'): array
    {
        $requestId = trim($requestId);
        if ($requestId === '') {
            return ['success' => false, 'status' => '', 'message' => 'Feed RequestId is required.'];
        }

        $paths = $platform === 'b2b'
            ? ['/marketplace/b2b/datafeedmgmt/feeds/status', '/marketplace/datafeedmgmt/feeds/status']
            : ['/marketplace/datafeedmgmt/feeds/status', '/marketplace/b2b/datafeedmgmt/feeds/status'];
        $requestIds = [$requestId, [$requestId]];

        $last = ['success' => true, 'status' => '', 'message' => 'Newegg feed status is not ready yet.'];
        foreach ($paths as $path) {
            foreach ($requestIds as $requestIdValue) {
            $body = [
                'OperationType' => 'GetFeedStatusRequest',
                'RequestBody' => [
                    'GetRequestStatus' => [
                        'RequestIDList' => [
                            'RequestID' => $requestIdValue,
                        ],
                        'MaxCount' => 10,
                    ],
                ],
            ];
            $res = $this->request('PUT', $path, [], $body);
            if (! empty($res['blocked_by_cloudflare'])) {
                return ['success' => false, 'status' => '', 'message' => 'Blocked by Cloudflare (managed challenge).'];
            }
            $json = is_array($res['json'] ?? null) ? $res['json'] : [];
            $row = $this->feedStatusRow($json);
            if (! is_array($row)) {
                $last = ['success' => true, 'status' => '', 'message' => $this->extractItemError($res)];
                continue;
            }
            $status = strtoupper(trim((string) ($row['RequestStatus'] ?? $row['Status'] ?? '')));
            $message = trim((string) ($row['Memo'] ?? $row['ProcessResult'] ?? $row['ErrorMessage'] ?? ''));
            $errors = (int) ($row['ErrorCount'] ?? $row['TotalErrorCount'] ?? 0);
            if (in_array($status, ['CANCELLED', 'CANCELED', 'ABORTED', 'FAILED', 'FAILURE'], true) || $errors > 0) {
                return [
                    'success' => false,
                    'status' => $status !== '' ? $status : 'FAILED',
                    'message' => $message !== '' ? $message : ('Newegg feed '.$status.($errors > 0 ? ' with '.$errors.' error(s)' : '')),
                ];
            }

            return [
                'success' => true,
                'status' => $status,
                'message' => $message,
            ];
            }
        }

        return $last;
    }

    /**
     * @return array{success: bool, status: string, message: string}
     */
    protected function waitForFeedStatus(string $requestId, string $platform = 'b2c'): array
    {
        $last = ['success' => true, 'status' => 'SUBMITTED', 'message' => ''];
        for ($attempt = 0; $attempt < 12; $attempt++) {
            if ($attempt > 0) {
                usleep(2000000);
            }
            $last = $this->getFeedStatus($requestId, $platform);
            $status = strtoupper((string) ($last['status'] ?? ''));
            if (in_array($status, ['FINISHED', 'COMPLETED', 'SUCCESS', 'CANCELLED', 'CANCELED', 'FAILED', 'FAILURE', 'ABORTED'], true)) {
                return $last;
            }
        }

        return $last;
    }

    /**
     * @return array{item_number: string, errors: list<string>, success_count: int, error_count: int}
     */
    public function getFeedResult(string $requestId, string $platform = 'b2c'): array
    {
        $requestId = trim($requestId);
        $empty = ['item_number' => '', 'errors' => [], 'success_count' => 0, 'error_count' => 0];
        if ($requestId === '') {
            return $empty;
        }

        $paths = $platform === 'b2b'
            ? ['/marketplace/b2b/datafeedmgmt/feeds/result/'.$requestId, '/marketplace/datafeedmgmt/feeds/result/'.$requestId]
            : ['/marketplace/datafeedmgmt/feeds/result/'.$requestId, '/marketplace/b2b/datafeedmgmt/feeds/result/'.$requestId];

        foreach ($paths as $path) {
            $res = $this->request('GET', $path);
            if (! empty($res['blocked_by_cloudflare'])) {
                return $empty;
            }
            $parsed = self::parseFeedResultPayload(is_array($res['json'] ?? null) ? $res['json'] : [], (string) ($res['raw'] ?? ''));
            if (($parsed['item_number'] ?? '') !== '' || ($parsed['errors'] ?? []) !== []
                || (int) ($parsed['success_count'] ?? 0) > 0 || (int) ($parsed['error_count'] ?? 0) > 0) {
                return $parsed;
            }
        }

        return $empty;
    }

    /**
     * @param  array<string, mixed>|null  $json
     * @return array{item_number: string, errors: list<string>, success_count: int, error_count: int}
     */
    public static function parseFeedResultPayload(?array $json, string $raw = ''): array
    {
        $payload = is_array($json) ? $json : [];
        if ($payload === [] && $raw !== '' && str_contains($raw, '<')) {
            $xml = @simplexml_load_string($raw);
            if ($xml !== false) {
                $payload = json_decode(json_encode($xml), true) ?: [];
            }
        }

        $report = data_get($payload, 'NeweggEnvelope.Message.ProcessingReport')
            ?? data_get($payload, 'Message.ProcessingReport')
            ?? data_get($payload, 'ProcessingReport')
            ?? $payload;
        $successCount = (int) (data_get($report, 'ProcessingSummary.SuccessCount') ?? 0);
        $errorCount = (int) (data_get($report, 'ProcessingSummary.WithErrorCount') ?? 0);
        $results = data_get($report, 'Result') ?? [];
        if (isset($results['AdditionalInfo']) || isset($results['ErrorList'])) {
            $results = [$results];
        }
        if (! is_array($results)) {
            $results = [];
        }

        $errors = [];
        $itemNumber = '';
        foreach ($results as $row) {
            if (! is_array($row)) {
                continue;
            }
            $num = trim((string) (
                data_get($row, 'AdditionalInfo.NeweggItemNumber')
                ?? data_get($row, 'NeweggItemNumber')
                ?? ''
            ));
            if ($num !== '' && $itemNumber === '') {
                $itemNumber = $num;
            }
            $list = data_get($row, 'ErrorList.ErrorDescription') ?? data_get($row, 'ErrorDescription') ?? [];
            if (is_string($list) && $list !== '') {
                $list = [$list];
            }
            if (! is_array($list)) {
                continue;
            }
            foreach ($list as $err) {
                $err = trim((string) $err);
                if ($err !== '' && ! in_array($err, $errors, true)) {
                    $errors[] = $err;
                }
            }
        }

        if ($itemNumber === '' && $errors === []) {
            self::collectFeedResultFields($payload, $errors, $itemNumber);
        }

        return [
            'item_number' => $itemNumber,
            'errors' => $errors,
            'success_count' => $successCount,
            'error_count' => $errorCount,
        ];
    }

    /**
     * @param  array<mixed>  $node
     * @param  list<string>  $errors
     */
    protected static function collectFeedResultFields(array $node, array &$errors, string &$itemNumber): void
    {
        foreach ($node as $key => $value) {
            if (is_array($value)) {
                self::collectFeedResultFields($value, $errors, $itemNumber);
                continue;
            }
            $text = trim((string) $value);
            if ($text === '') {
                continue;
            }
            if ($itemNumber === '' && in_array((string) $key, ['NeweggItemNumber', 'ItemNumber'], true) && preg_match('/^9SI/i', $text)) {
                $itemNumber = $text;
            }
            if (in_array((string) $key, ['ErrorDescription', 'ErrorMessage'], true) && ! in_array($text, $errors, true)) {
                $errors[] = $text;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array{success: bool, message: string, request_id?: string, blocked_by_cloudflare?: bool}
     */
    protected function submitExistingItemFeed(string $sku, array $fields, string $platform): array
    {
        $sellerPart = htmlspecialchars($this->neweggSkuCandidates($sku)[0] ?? $sku, ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $manufacturer = htmlspecialchars($this->neweggManufacturer($fields), ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $mpn = htmlspecialchars(trim((string) ($fields['mpn'] ?? $sku)), ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $upc = htmlspecialchars($this->normalizeUpc((string) ($fields['upc'] ?? '')), ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $price = number_format(max(0.01, (float) ($fields['price'] ?? 0)), 2, '.', '');
        $qty = max(0, (int) ($fields['inventory'] ?? 0));

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<NeweggEnvelope>'
            .'<Header><DocumentVersion>2.0</DocumentVersion></Header>'
            .'<MessageType>BatchItemCreation</MessageType>'
            .'<Message><Itemfeed><SummaryInfo/>'
            .'<Item><BasicInfo>'
            .'<SellerPartNumber>'.$sellerPart.'</SellerPartNumber>'
            .'<Manufacturer>'.$manufacturer.'</Manufacturer>'
            .'<ManufacturerPartsNumber>'.$mpn.'</ManufacturerPartsNumber>'
            .'<UPCOrISBN>'.$upc.'</UPCOrISBN>'
            .'<Currency>USD</Currency>'
            .'<SellingPrice>'.$price.'</SellingPrice>'
            .'<Shipping>Default</Shipping>'
            .'<Inventory>'.$qty.'</Inventory>'
            .'<ItemCondition>New</ItemCondition>'
            .'<PacksOrSets>1</PacksOrSets>'
            .'<ActivationMark>True</ActivationMark>'
            .'</BasicInfo></Item>'
            .'</Itemfeed></Message></NeweggEnvelope>';

        return $this->submitXmlFeed($xml, 'ITEM_DATA', $platform);
    }

    /**
     * Newegg refuses item text with "illegal characters or Chinese characters". Typographic marks (curly quotes, dashes,
     * (TM)/(R), degree, multiplication sign ...) become plain ASCII, accented letters lose their accent, and anything else
     * outside printable ASCII (emoji, CJK, control characters) is dropped.
     */
    public static function asciiForFeed(string $text): string
    {
        if ($text === '' || ! preg_match('/[^\x09\x0A\x0D\x20-\x7E]/', $text)) {
            return $text;
        }
        $map = [
            "\u{2018}" => "'", "\u{2019}" => "'", "\u{201A}" => "'", "\u{201B}" => "'", "\u{2032}" => "'",
            "\u{201C}" => '"', "\u{201D}" => '"', "\u{201E}" => '"', "\u{2033}" => '"',
            "\u{2013}" => '-', "\u{2014}" => '-', "\u{2212}" => '-', "\u{2010}" => '-', "\u{2011}" => '-',
            "\u{2026}" => '...', "\u{2022}" => '-', "\u{00B7}" => '-', "\u{2122}" => '', "\u{00AE}" => '', "\u{00A9}" => '',
            "\u{00B0}" => ' deg', "\u{00D7}" => 'x', "\u{00A0}" => ' ', "\u{2009}" => ' ', "\u{200B}" => '', "\u{FEFF}" => '',
            "\u{00BD}" => '1/2', "\u{00BC}" => '1/4', "\u{00BE}" => '3/4',
        ];
        $text = strtr($text, $map);
        $out = '';
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
            if (strlen($ch) === 1) {
                $o = ord($ch);
                if ($o === 9 || $o === 10 || $o === 13 || ($o >= 32 && $o <= 126)) {
                    $out .= $ch;
                }

                continue;
            }
            if (class_exists(\Normalizer::class)) {
                $plain = preg_replace('/\p{M}+/u', '', (string) \Normalizer::normalize($ch, \Normalizer::FORM_D));
                if (is_string($plain) && $plain !== '' && preg_match('/^[\x20-\x7E]+$/', $plain)) {
                    $out .= $plain;

                    continue;
                }
            }
            $ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $ch) : false;
            if (is_string($ascii) && $ascii !== '' && ! str_contains($ascii, '?') && preg_match('/^[\x20-\x7E]+$/', $ascii)) {
                $out .= $ascii;
            }
        }

        return preg_replace('/ {2,}/', ' ', $out) ?? $out;
    }
    /**
     * Newegg rejects item creation when Product Description contains tags outside its allow list.
     * Shopify HTML often includes colgroup, which produces "Item not created".
     */
    public static function descriptionHtmlForFeed(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }
        $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $html = str_replace(']]>', ']] >', $html);

        $clean = strip_tags($html, '<p><br><b><i><u><strong><em><ul><ol><li><h1><h2><h3><h4><table><tr><td><th><a>');
        $clean = preg_replace('/<\/?colgroup\b[^>]*>/i', '', $clean) ?? $clean;
        $clean = preg_replace('/<\/?col\b[^>]*>/i', '', $clean) ?? $clean;

        return trim(self::asciiForFeed($clean));
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array{success: bool, message: string, request_id?: string, blocked_by_cloudflare?: bool}
     */
    protected function submitItemCreateFeed(string $sku, array $fields, string $platform): array
    {
        $sellerPart = htmlspecialchars($this->neweggSkuCandidates($sku)[0] ?? $sku, ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $manufacturer = htmlspecialchars($this->neweggManufacturer($fields), ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $mpn = htmlspecialchars(trim((string) ($fields['mpn'] ?? $sku)), ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $upcDigits = $this->normalizeUpc((string) ($fields['upc'] ?? ''));
        $upc = (strlen($upcDigits) === 12 || strlen($upcDigits) === 13)
            ? htmlspecialchars($upcDigits, ENT_XML1 | ENT_COMPAT, 'UTF-8')
            : '';
        $subcategoryIdRaw = trim((string) ($fields['subcategory_id'] ?? ''));
        $subcategoryId = htmlspecialchars($subcategoryIdRaw, ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $title = trim((string) ($fields['title'] ?? ''));
        $safeTitle = str_replace(']]>', ']] >', self::asciiForFeed($title));
        $description = trim((string) ($fields['description'] ?? $title));
        $safeDescription = self::descriptionHtmlForFeed($description);
        if ($safeDescription === '') {
            $safeDescription = self::descriptionHtmlForFeed($title);
        }
        $bullets = [];
        foreach ((array) ($fields['bullets'] ?? []) as $bullet) {
            $bullet = trim((string) $bullet);
            if ($bullet !== '') {
                $bullets[] = str_replace(['^^', ']]>'], [' ', ']] >'], self::asciiForFeed($bullet));
            }
        }
        $bulletXml = $bullets !== []
            ? '<BulletDescription><![CDATA['.implode('^^', array_slice($bullets, 0, 5)).']]></BulletDescription>'
            : '';
        $imageXml = $this->neweggItemImagesXml([
            'ItemImages' => is_array($fields['images'] ?? null) ? $fields['images'] : [],
        ]);
        $price = number_format(max(0.01, (float) ($fields['price'] ?? 0)), 2, '.', '');
        $qty = max(0, (int) ($fields['inventory'] ?? 0));
        $length = $this->neweggDimension((float) ($fields['length'] ?? 1));
        $width = $this->neweggDimension((float) ($fields['width'] ?? 1));
        $height = $this->neweggDimension((float) ($fields['height'] ?? 1));
        $weight = $this->neweggDimension((float) ($fields['weight'] ?? 1));
        $propertyXml = $this->subcategoryPropertyXmlForCreate($subcategoryIdRaw, $fields, $platform);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<NeweggEnvelope>'
            .'<Header><DocumentVersion>1.0</DocumentVersion></Header>'
            .'<MessageType>BatchItemCreation</MessageType>'
            .'<Message><Itemfeed>'
            .'<SummaryInfo><SubCategoryID>'.$subcategoryId.'</SubCategoryID></SummaryInfo>'
            .'<Item><Action>Create Item</Action><BasicInfo>'
            .'<SellerPartNumber>'.$sellerPart.'</SellerPartNumber>'
            .'<Manufacturer>'.$manufacturer.'</Manufacturer>'
            .'<ManufacturerPartsNumber>'.$mpn.'</ManufacturerPartsNumber>'
            .'<UPCOrISBN>'.$upc.'</UPCOrISBN>'
            .'<WebsiteShortTitle><![CDATA['.$safeTitle.']]></WebsiteShortTitle>'
            .'<ProductDescription><![CDATA['.$safeDescription.']]></ProductDescription>'
            .$bulletXml
            .'<ItemDimension>'
            .'<ItemLength>'.$length.'</ItemLength>'
            .'<ItemWidth>'.$width.'</ItemWidth>'
            .'<ItemHeight>'.$height.'</ItemHeight>'
            .'</ItemDimension>'
            .'<ItemWeight>'.$weight.'</ItemWeight>'
            .'<PacksOrSets>1</PacksOrSets>'
            .'<ItemCondition>New</ItemCondition>'
            .'<ItemPackage>Retail</ItemPackage>'
            .'<ShippingRestriction>No</ShippingRestriction>'
            .'<Currency>USD</Currency>'
            .'<SellingPrice>'.$price.'</SellingPrice>'
            .'<Shipping>Default</Shipping>'
            .'<Inventory>'.$qty.'</Inventory>'
            .'<ActivationMark>True</ActivationMark>'
            .$imageXml
            .'</BasicInfo>'
            .$propertyXml
            .'</Item>'
            .'</Itemfeed></Message></NeweggEnvelope>';

        return $this->submitXmlFeed($xml, 'ITEM_DATA', $platform);
    }

    /**
     * ITEM_PROMOTION_DATA feed (FeedType 7, Newegg.com only). This is Newegg's time-boxed
     * promotional price for an item (sale price, optional MSRP, free shipping, qty limits).
     * It is NOT a promo/coupon code; promo codes exist only in Seller Portal > Marketing > Promotion Code.
     *
     * Each row: seller_part_number, promo_price, start_date, end_date (Y-m-d or any strtotime date);
     * optional: newegg_item_number, promo_msrp, free_shipping, limit_qty, max_qty, min_inventory,
     * inventory_locked, note. Schema: ItemPromotion.xsd from the Newegg feedschema API.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function buildItemPromotionFeedXml(array $rows): string
    {
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $date = static function (mixed $v): string {
            $ts = strtotime((string) $v);

            return $ts === false ? '' : date('m/d/Y', $ts);
        };

        $items = '';
        foreach ($rows as $row) {
            $spn = trim((string) ($row['seller_part_number'] ?? ''));
            $price = $row['promo_price'] ?? null;
            $start = $date($row['start_date'] ?? '');
            $end = $date($row['end_date'] ?? '');
            if ($spn === '' || ! is_numeric($price) || (float) $price <= 0 || $start === '' || $end === ''
                || strtotime((string) $row['end_date']) <= strtotime((string) $row['start_date'])) {
                continue;
            }

            $x = '<SellerPartNumber>'.$esc($spn).'</SellerPartNumber>';
            $neNo = trim((string) ($row['newegg_item_number'] ?? ''));
            if ($neNo !== '') {
                $x .= '<NeweggItemNumber>'.$esc($neNo).'</NeweggItemNumber>';
            }
            if (is_numeric($row['promo_msrp'] ?? null) && (float) $row['promo_msrp'] > 0) {
                $x .= '<PromoMSRP>'.number_format((float) $row['promo_msrp'], 2, '.', '').'</PromoMSRP>';
            }
            $x .= '<PromoSellingPrice>'.number_format((float) $price, 2, '.', '').'</PromoSellingPrice>';
            $x .= '<PromoShipping>'.(! empty($row['free_shipping']) ? 'Free' : 'Default').'</PromoShipping>';
            $x .= '<PromoStartDate>'.$start.'</PromoStartDate><PromoEndDate>'.$end.'</PromoEndDate>';
            foreach (['limit_qty' => 'LimitQty', 'max_qty' => 'MaxQty', 'min_inventory' => 'MinInventory'] as $key => $tag) {
                if (is_numeric($row[$key] ?? null)) {
                    $x .= "<{$tag}>".(int) $row[$key]."</{$tag}>";
                }
            }
            $x .= '<InventoryLocked>'.(! empty($row['inventory_locked']) ? 'Yes' : 'No').'</InventoryLocked>';
            $note = trim((string) ($row['note'] ?? ''));
            if ($note !== '') {
                $x .= '<Note>'.$esc($note).'</Note>';
            }
            $items .= '<Item>'.$x.'</Item>';
        }

        if ($items === '') {
            return '';
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<NeweggEnvelope><Header><DocumentVersion>1.0</DocumentVersion></Header>'
            .'<MessageType>ItemPromotion</MessageType>'
            .'<Message>'.$items.'</Message></NeweggEnvelope>';
    }

    /**
     * Submit promotional prices to Newegg.com (see buildItemPromotionFeedXml). Not called from
     * anywhere automatically; invalid rows are dropped.
     *
     * @param  list<array<string, mixed>>  $rows
     * Blocked (nothing is sent) unless NeweggPromoGuard allows live submissions (off by default).
     *
     * @return array{success: bool, message: string, request_id?: string, blocked_by_cloudflare?: bool, blocked?: bool}
     */
    public function submitItemPromotions(array $rows): array
    {
        if (! \App\Support\NeweggPromoGuard::enabled()) {
            return [
                'success' => false,
                'blocked' => true,
                'message' => \App\Support\NeweggPromoGuard::logBlocked('NeweggApiService::submitItemPromotions', ['rows' => count($rows)]),
            ];
        }
        $xml = self::buildItemPromotionFeedXml($rows);
        if ($xml === '') {
            return ['success' => false, 'message' => 'No valid promotion rows (need part number, price > 0, start and end dates with end after start).'];
        }

        return $this->submitXmlFeed($xml, 'ITEM_PROMOTION_DATA', 'b2c');
    }

    /**
     * submitItemPromotions(), then poll the feed until Newegg has processed it (or $maxWaitSeconds pass) and read its result.
     * Used by the slab promotion (NeweggPromotionService).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{success: bool, message: string, request_id: string, status: string, errors: list<string>, error_count: int, success_count: int, blocked?: bool}
     */
    public function submitItemPromotionsAndWait(array $rows, int $maxWaitSeconds = 300): array
    {
        $out = ['success' => false, 'message' => '', 'request_id' => '', 'status' => '', 'errors' => [], 'error_count' => 0, 'success_count' => 0];
        $sub = $this->submitItemPromotions($rows);
        $out['message'] = (string) ($sub['message'] ?? '');
        if (! empty($sub['blocked'])) {
            $out['blocked'] = true;

            return $out;
        }
        if (empty($sub['success'])) {
            return $out;
        }
        $requestId = trim((string) ($sub['request_id'] ?? ''));
        if ($requestId === '') {
            $out['message'] = 'Newegg accepted the feed but gave no RequestId.';

            return $out;
        }
        $out['request_id'] = $requestId;

        $final = ['FINISHED', 'COMPLETED', 'SUCCESS', 'CANCELLED', 'CANCELED', 'FAILED', 'FAILURE', 'ABORTED'];
        $deadline = time() + max(10, $maxWaitSeconds);
        $status = '';
        do {
            sleep(8);
            $st = $this->getFeedStatus($requestId);
            $status = strtoupper(trim((string) ($st['status'] ?? '')));
            $out['message'] = (string) ($st['message'] ?? $out['message']);
            if (in_array($status, $final, true)) {
                break;
            }
        } while (time() < $deadline);
        $out['status'] = $status;
        if (! in_array($status, $final, true)) {
            return $out;                        // still processing
        }

        $res = $this->getFeedResult($requestId);
        $out['errors'] = $res['errors'];
        $out['error_count'] = (int) $res['error_count'];
        $out['success_count'] = (int) $res['success_count'];
        $out['success'] = in_array($status, ['FINISHED', 'COMPLETED', 'SUCCESS'], true) && $out['error_count'] === 0 && $out['errors'] === [];

        return $out;
    }

    /**
     * @return array{success: bool, message: string, request_id?: string, blocked_by_cloudflare?: bool}
     */
    protected function submitXmlFeed(string $xml, string $requestType, string $platform = 'b2c'): array
    {
        // Backstop: no code path can send a promotion feed while the guard is off (other feed types are untouched).
        if (strtoupper($requestType) === 'ITEM_PROMOTION_DATA' && ! \App\Support\NeweggPromoGuard::enabled()) {
            return [
                'success' => false,
                'blocked' => true,
                'message' => \App\Support\NeweggPromoGuard::logBlocked('NeweggApiService::submitXmlFeed', ['request_type' => $requestType]),
            ];
        }
        $paths = $platform === 'b2b'
            ? ['/marketplace/b2b/datafeedmgmt/feeds/submitfeed', '/marketplace/datafeedmgmt/feeds/submitfeed']
            : ['/marketplace/datafeedmgmt/feeds/submitfeed', '/marketplace/b2b/datafeedmgmt/feeds/submitfeed'];

        $last = ['success' => false, 'message' => 'Newegg feed submit failed.'];
        foreach ($paths as $path) {
            $url = $this->baseUrl.$path.'?'.http_build_query([
                'sellerid' => $this->sellerId,
                'requesttype' => $requestType,
            ]);
            try {
                $response = Http::withoutVerifying()
                    ->withHeaders([
                        'Authorization' => $this->apiKey,
                        'SecretKey' => $this->secretKey,
                        'Content-Type' => 'application/xml',
                        'Accept' => 'application/json',
                    ])
                    ->timeout($this->timeout)
                    ->connectTimeout($this->connectTimeout)
                    ->withBody($xml, 'application/xml')
                    ->post($url);
            } catch (\Throwable $e) {
                $last = ['success' => false, 'message' => 'Newegg feed submit failed: '.$e->getMessage()];
                continue;
            }

            $normalized = $this->normalize($response);
            if (! empty($normalized['blocked_by_cloudflare'])) {
                return [
                    'success' => false,
                    'message' => 'Blocked by Cloudflare (managed challenge). Whitelist this server IP in the Newegg Seller Portal.',
                    'blocked_by_cloudflare' => true,
                ];
            }

            if ($response->successful() || in_array($response->status(), [200, 201, 202], true)) {
                $json = $response->json();
                if (is_array($json) && (empty($json[0]['Message']) && data_get($json, 'NeweggAPIResponse.IsSuccess') !== false)) {
                    $requestId = $this->extractFeedRequestId($json);

                    return [
                        'success' => true,
                        'message' => $requestId !== ''
                            ? 'Newegg item feed submitted (RequestId '.$requestId.').'
                            : 'Newegg item feed submitted.',
                        'request_id' => $requestId,
                    ];
                }
            }

            $last = ['success' => false, 'message' => $this->extractItemError($normalized)];
        }

        return $last;
    }

    /**
     * @param  array<string, mixed>  $json
     */
    protected function extractFeedRequestId(array $json): string
    {
        foreach ([
            'NeweggAPIResponse.ResponseBody.ResponseList.0.RequestId',
            'NeweggAPIResponse.ResponseBody.ResponseList.ResponseInfo.RequestId',
            'ResponseBody.ResponseList.0.RequestId',
            'ResponseBody.ResponseList.ResponseInfo.RequestId',
            'NeweggAPIResponse.ResponseBody.RequestId',
            'ResponseBody.RequestId',
            'RequestId',
            'RequestID',
        ] as $path) {
            $value = trim((string) data_get($json, $path, ''));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>|null
     */
    protected function feedStatusRow(array $json): ?array
    {
        $list = data_get($json, 'ResponseBody.ResponseList')
            ?? data_get($json, 'NeweggAPIResponse.ResponseBody.ResponseList')
            ?? data_get($json, 'ResponseList');
        if (! is_array($list)) {
            return null;
        }
        if (isset($list['ResponseInfo']) && is_array($list['ResponseInfo'])) {
            $list = $list['ResponseInfo'];
        }
        if (isset($list['RequestId']) || isset($list['RequestStatus']) || isset($list['RequestID'])) {
            return $list;
        }
        foreach ($list as $row) {
            if (is_array($row) && (isset($row['RequestId']) || isset($row['RequestStatus']) || isset($row['RequestID']))) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    protected function subcategoryPropertyXmlForCreate(string $subcategoryId, array $fields, string $platform): string
    {
        $subcategoryId = trim($subcategoryId);
        if ($subcategoryId === '' || ! preg_match('/^\d+$/', $subcategoryId)) {
            return '';
        }

        $props = $this->getSubcategoryProperties($subcategoryId, $platform);
        if ($props === []) {
            return '';
        }

        $values = [];
        $fetched = 0;
        foreach ($props as $prop) {
            $name = trim((string) ($prop['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $required = ! empty($prop['required']);
            // Every required property needs its option list (values are cached 6h); a property we
            // cannot look up used to be filled with the SKU, which Newegg rejects for pick-lists.
            $allowed = [];
            if (($required || self::propertyHasProductData($name)) && $fetched < 24) {
                $allowed = $this->getSubcategoryPropertyValues($subcategoryId, $name, $platform);
                $fetched++;
            }
            $value = $this->subcategoryPropertyValue($name, $fields, $allowed, $required);
            if ($value !== '') {
                $values[$name] = $value;
            }
        }

        return self::subcategoryPropertyXml((string) ($props[0]['subcategory_name'] ?? 'Item'), $values);
    }

    /** Property names we can answer from product data (brand / model / color). */
    protected static function propertyHasProductData(string $propertyName): bool
    {
        $n = strtolower($propertyName);

        return str_contains($n, 'brand') || str_contains($n, 'manufacturer')
            || str_contains($n, 'model') || str_contains($n, 'mpn') || str_contains($n, 'part')
            || str_contains($n, 'color') || str_contains($n, 'colour');
    }

    /** Option labels that mean "does not apply", preferred over the first option of a pick-list. */
    private const NEUTRAL_PROPERTY_OPTIONS = [
        'n/a', 'na', 'not applicable', 'does not apply', 'none', 'not specified', 'unspecified',
        'other', 'others', 'universal', 'generic', 'unbranded', 'all', 'no', 'multi', 'multicolor', 'multi-color',
    ];

    /**
     * @param  array<string, string>  $properties
     */
    public static function subcategoryPropertyXml(string $subcategoryName, array $properties): string
    {
        $wrapper = preg_replace('/[^A-Za-z0-9]/', '', $subcategoryName) ?: 'Item';
        if (! preg_match('/^[A-Za-z]/', $wrapper)) {
            $wrapper = 'C'.$wrapper;
        }
        $inner = '';
        foreach ($properties as $name => $value) {
            $name = trim((string) $name);
            $value = trim((string) $value);
            if ($name === '' || $value === '') {
                continue;
            }
            $el = preg_replace('/[^A-Za-z0-9]/', '', str_replace('_', '', $name)) ?: '';
            if ($el === '') {
                continue;
            }
            $inner .= '<'.$el.'>'.htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8').'</'.$el.'>';
        }
        if ($inner === '') {
            return '';
        }

        return '<SubCategoryProperty><'.$wrapper.'>'.$inner.'</'.$wrapper.'></SubCategoryProperty>';
    }

    /**
     * @param  list<string>  $allowed
     */
    protected function subcategoryPropertyValue(string $propertyName, array $fields, array $allowed, bool $required = false): string
    {
        $n = strtolower($propertyName);
        $brand = $this->neweggManufacturer($fields);
        $sku = trim((string) ($fields['sku'] ?? $fields['mpn'] ?? ''));
        $color = trim((string) ($fields['color'] ?? ''));
        if ($color === '' && preg_match('/\b(red|black|white|blue|green|silver|gold|gray|grey|pink|yellow|orange|purple)\b/i', (string) ($fields['title'] ?? $sku), $m)) {
            $color = (string) $m[1];
        }

        // Only brand / model / color can be answered from product data. Anything else (league,
        // team, gender, size…) is unknown: pick a neutral option, never the SKU.
        $candidate = '';
        if (str_contains($n, 'brand') || str_contains($n, 'manufacturer')) {
            $candidate = $brand;
        } elseif (str_contains($n, 'model') || str_contains($n, 'mpn') || str_contains($n, 'part')) {
            $candidate = $sku;
        } elseif (str_contains($n, 'color') || str_contains($n, 'colour')) {
            $candidate = $color;
        }

        $allowed = array_values(array_filter(array_map(static fn ($o) => trim((string) $o), $allowed), static fn ($o) => $o !== ''));
        if ($allowed !== []) {
            if ($candidate !== '') {
                foreach ($allowed as $opt) {
                    if (strcasecmp($opt, $candidate) === 0) {
                        return $opt;
                    }
                }
                foreach ($allowed as $opt) {
                    if (stripos($opt, $candidate) !== false || stripos($candidate, $opt) !== false) {
                        return $opt;
                    }
                }
            }
            foreach ($allowed as $opt) {
                if (in_array(strtolower($opt), self::NEUTRAL_PROPERTY_OPTIONS, true)) {
                    return $opt;
                }
            }

            return $required ? $allowed[0] : '';
        }

        if ($candidate !== '') {
            return $candidate;
        }

        return $required ? 'N/A' : '';
    }

    /**
     * @return list<array{name: string, required: bool, subcategory_name: string}>
     */
    public function getSubcategoryProperties(string $subcategoryId, string $platform = 'b2c'): array
    {
        $subcategoryId = trim($subcategoryId);
        if ($subcategoryId === '' || ! $this->isConfigured()) {
            return [];
        }
        $platform = strtolower(trim($platform)) === 'b2b' ? 'b2b' : 'b2c';
        $cacheKey = 'newegg.subcat.props.v1.'.$platform.'.'.$subcategoryId;

        return Cache::remember($cacheKey, now()->addHours(6), function () use ($subcategoryId, $platform) {
            $path = $platform === 'b2b'
                ? '/marketplace/b2b/sellermgmt/seller/subcategoryproperty'
                : '/marketplace/sellermgmt/seller/subcategoryproperty';
            $res = $this->request('PUT', $path, [], [
                'OperationType' => 'GetSellerSubcategoryPropertyRequest',
                'RequestBody' => [
                    'SubcategoryID' => $subcategoryId,
                ],
            ]);
            $json = is_array($res['json'] ?? null) ? $res['json'] : [];
            $list = data_get($json, 'ResponseBody.SubcategoryPropertyList')
                ?? data_get($json, 'NeweggAPIResponse.ResponseBody.SubcategoryPropertyList')
                ?? data_get($json, 'SubcategoryPropertyList')
                ?? [];
            if (isset($list['SubcategoryProperty']) && is_array($list['SubcategoryProperty'])) {
                $list = $list['SubcategoryProperty'];
            }
            if (isset($list['PropertyName'])) {
                $list = [$list];
            }
            if (! is_array($list)) {
                return [];
            }

            $out = [];
            foreach ($list as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $name = trim((string) ($row['PropertyName'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $out[] = [
                    'name' => $name,
                    'required' => (int) ($row['IsRequired'] ?? 0) === 1,
                    'subcategory_name' => trim((string) ($row['SubcategoryName'] ?? '')),
                ];
            }

            return $out;
        });
    }

    /**
     * @return list<string>
     */
    public function getSubcategoryPropertyValues(string $subcategoryId, string $propertyName, string $platform = 'b2c'): array
    {
        $subcategoryId = trim($subcategoryId);
        $propertyName = trim($propertyName);
        if ($subcategoryId === '' || $propertyName === '' || ! $this->isConfigured()) {
            return [];
        }
        $platform = strtolower(trim($platform)) === 'b2b' ? 'b2b' : 'b2c';
        $cacheKey = 'newegg.subcat.propvals.v1.'.$platform.'.'.$subcategoryId.'.'.md5($propertyName);

        return Cache::remember($cacheKey, now()->addHours(6), function () use ($subcategoryId, $propertyName, $platform) {
            $path = $platform === 'b2b'
                ? '/marketplace/b2b/sellermgmt/seller/propertyvalue'
                : '/marketplace/sellermgmt/seller/propertyvalue';
            $res = $this->request('PUT', $path, [], [
                'OperationType' => 'GetSellerPropertyValueRequest',
                'RequestBody' => [
                    'SubcategoryID' => $subcategoryId,
                    'PropertyName' => $propertyName,
                ],
            ]);
            $json = is_array($res['json'] ?? null) ? $res['json'] : [];
            $list = data_get($json, 'ResponseBody.PropertyValueList')
                ?? data_get($json, 'NeweggAPIResponse.ResponseBody.PropertyValueList')
                ?? data_get($json, 'PropertyValueList')
                ?? [];
            if (isset($list['PropertyValue']) && is_array($list['PropertyValue'])) {
                $list = $list['PropertyValue'];
            }
            if (! is_array($list)) {
                return [];
            }

            $out = [];
            foreach ($list as $row) {
                $value = is_array($row)
                    ? trim((string) ($row['PropertyValue'] ?? $row['Value'] ?? $row['Option'] ?? ''))
                    : trim((string) $row);
                if ($value !== '' && ! in_array($value, $out, true)) {
                    $out[] = $value;
                }
            }

            return $out;
        });
    }

    /**
     * @param  array<string, mixed>  $json
     */
    protected function extractNeweggItemNumber(array $json): string
    {
        return self::itemNumberFromInventoryPayload($json);
    }

    /**
     * Get Item Inventory puts the 9SI on ResponseBody.ItemList, not the envelope root.
     *
     * @param  array<string, mixed>  $json
     */
    public static function itemNumberFromInventoryPayload(array $json): string
    {
        foreach ([
            'NeweggItemNumber',
            'ItemNumber',
            'NEItemNumber',
            'NeweggAPIResponse.ResponseBody.ItemNumber',
            'NeweggAPIResponse.ResponseBody.NeweggItemNumber',
            'ResponseBody.ItemNumber',
            'ResponseBody.NeweggItemNumber',
            'Inventory.ItemNumber',
        ] as $path) {
            $value = trim((string) data_get($json, $path, ''));
            if (preg_match('/^9SI/i', $value)) {
                return $value;
            }
        }

        $lists = [
            data_get($json, 'ResponseBody.ItemList'),
            data_get($json, 'NeweggAPIResponse.ResponseBody.ItemList'),
            data_get($json, 'ItemList'),
            data_get($json, 'ResponseBody.InventoryList'),
            data_get($json, 'InventoryList'),
        ];
        foreach ($lists as $list) {
            if (! is_array($list) || $list === []) {
                continue;
            }
            if (! array_is_list($list)) {
                $list = [$list];
            }
            foreach ($list as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $value = trim((string) ($row['ItemNumber'] ?? $row['NeweggItemNumber'] ?? ''));
                if (preg_match('/^9SI/i', $value)) {
                    return $value;
                }
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $json
     */
    protected function inventoryPayloadLooksListed(array $json): bool
    {
        if ($json === []) {
            return false;
        }
        foreach (['SellerPartNumber', 'Inventory', 'AvailableQuantity', 'ItemNumber', 'NeweggItemNumber'] as $key) {
            if (trim((string) data_get($json, $key, '')) !== '' || trim((string) data_get($json, 'ResponseBody.'.$key, '')) !== '') {
                return ! isset($json[0]['Message']);
            }
        }

        return false;
    }

    protected function listedPlaceholderId(string $candidate, string $sku): string
    {
        $candidate = trim($candidate);
        if ($candidate !== '' && strcasecmp($candidate, $sku) !== 0) {
            return $candidate;
        }

        return 'NE-'.substr(sha1(strtoupper($sku)), 0, 12);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    protected function neweggManufacturer(array $fields): string
    {
        $manufacturer = trim((string) ($fields['manufacturer'] ?? ''));
        if ($manufacturer === '') {
            $manufacturer = trim((string) config('services.newegg.default_manufacturer', '5 Core'));
        }

        return $manufacturer !== '' ? $manufacturer : '5 Core';
    }

    protected function normalizeUpc(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        return (strlen($digits) >= 8 && strlen($digits) <= 14) ? $digits : '';
    }

    protected function neweggDimension(float $value): string
    {
        $value = $value > 0 ? $value : 1.0;

        return number_format($value, 2, '.', '');
    }

    /**
     * Search Newegg Seller Portal subcategories (same Subcategory IDs used to create a listing).
     *
     * @return array{success: bool, categories: list<array{id: string, path: string, name: string, suggested?: bool}>, message?: string}
     */
    public function searchListingCategories(string $query, string $title = '', string $platform = 'b2c'): array
    {
        $q = trim($query !== '' ? $query : $title);
        try {
            $leaves = $this->listingCategoryLeaves($platform);
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'categories' => self::numericCategoryFallback($q),
                'message' => 'Newegg subcategory list failed: '.$e->getMessage(),
            ];
        }

        if ($leaves === []) {
            $fallback = self::numericCategoryFallback($q);
            if ($fallback !== []) {
                return ['success' => true, 'categories' => $fallback];
            }

            return [
                'success' => false,
                'categories' => [],
                'message' => 'Newegg returned no enabled subcategories. Confirm Seller Management API access, or type a Subcategory ID from Seller Portal.',
            ];
        }

        $out = self::filterListingCategoryLeaves($leaves, $q);
        if ($out === [] && $q !== '') {
            $out = self::numericCategoryFallback($q);
        }
        if ($out !== [] && trim($query) === '' && trim($title) !== '') {
            $out[0]['suggested'] = true;
        }

        return ['success' => true, 'categories' => $out];
    }

    /**
     * Every enabled subcategory from the Newegg Seller Management API.
     *
     * @return array{success: bool, categories: list<array{id: string, path: string, name: string}>, message?: string}
     */
    public function allListingCategories(string $platform = 'b2c'): array
    {
        try {
            $leaves = $this->listingCategoryLeaves($platform);
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'categories' => [],
                'message' => 'Newegg subcategory list failed: '.$e->getMessage(),
            ];
        }

        if ($leaves === []) {
            return [
                'success' => false,
                'categories' => [],
                'message' => 'Newegg returned no enabled subcategories. Confirm Seller Management API access.',
            ];
        }

        usort($leaves, static function (array $a, array $b): int {
            return strcasecmp((string) ($a['path'] ?? ''), (string) ($b['path'] ?? ''));
        });

        return ['success' => true, 'categories' => array_values($leaves)];
    }

    /**
     * @return list<array{id: string, path: string, name: string}>
     */
    public function listingCategoryLeaves(string $platform = 'b2c'): array
    {
        $platform = strtolower(trim($platform)) === 'b2b' ? 'b2b' : 'b2c';
        $seller = trim((string) $this->sellerId);
        $cacheKey = 'newegg.listing_subcategories.v1.'.$platform.'.'.($seller !== '' ? $seller : 'none');

        return Cache::remember($cacheKey, now()->addHours(6), function () use ($platform) {
            return $this->fetchSellerSubcategories($platform);
        });
    }

    /**
     * @param  list<array{id: string, path: string, name: string}>  $leaves
     * @return list<array{id: string, path: string, name: string}>
     */
    public static function filterListingCategoryLeaves(array $leaves, string $query): array
    {
        $q = trim($query);
        if ($q === '') {
            return array_slice($leaves, 0, 25);
        }

        if (preg_match('/^\d+$/', $q) === 1) {
            $exact = [];
            $rest = [];
            foreach ($leaves as $leaf) {
                $id = (string) ($leaf['id'] ?? '');
                if ($id === $q) {
                    $exact[] = $leaf;
                    continue;
                }
                if (str_contains($id, $q) || str_contains(mb_strtolower((string) ($leaf['path'] ?? '')), $q)) {
                    $rest[] = $leaf;
                }
            }

            return array_slice(array_merge($exact, $rest), 0, 25);
        }

        $qLower = mb_strtolower($q);
        $words = preg_split('/\s+/', $qLower) ?: [];
        $scored = [];
        foreach ($leaves as $leaf) {
            $hay = mb_strtolower(trim((string) ($leaf['path'] ?? '').' '.(string) ($leaf['name'] ?? '')));
            if ($hay === '') {
                continue;
            }
            $score = 0;
            if (str_contains($hay, $qLower)) {
                $score += 12;
            }
            foreach ($words as $word) {
                if ($word !== '' && str_contains($hay, $word)) {
                    $score += 2;
                }
            }
            if ($score > 0) {
                $scored[] = $leaf + ['_score' => $score];
            }
        }
        usort($scored, static fn ($a, $b) => ($b['_score'] ?? 0) <=> ($a['_score'] ?? 0));

        $out = [];
        foreach (array_slice($scored, 0, 25) as $row) {
            unset($row['_score']);
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @return list<array{id: string, path: string, name: string}>
     */
    private function fetchSellerSubcategories(string $platform): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $path = $platform === 'b2b'
            ? '/marketplace/b2b/sellermgmt/seller/subcategory'
            : '/marketplace/sellermgmt/seller/subcategory';
        $body = [
            'OperationType' => 'GetSellerSubcategoryRequest',
            'RequestBody' => [
                'GetItemSubcategory' => [
                    'Enabled' => '1',
                ],
            ],
        ];
        $res = $this->request('PUT', $path, [], $body);
        if (! empty($res['blocked_by_cloudflare'])) {
            throw new \RuntimeException('Blocked by Cloudflare. Whitelist this server IP in Newegg Seller Portal.');
        }
        $rows = $this->subcategoryRowsFromResponse(is_array($res['json'] ?? null) ? $res['json'] : null);
        if ($rows === [] && ! ($res['ok'] ?? false)) {
            $error = trim((string) ($res['error'] ?? ''));
            if ($error !== '') {
                throw new \RuntimeException($error);
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>|null  $json
     * @return list<array{id: string, path: string, name: string}>
     */
    private function subcategoryRowsFromResponse(?array $json): array
    {
        if (! is_array($json) || $json === []) {
            return [];
        }

        $list = data_get($json, 'ResponseBody.SubcategoryList')
            ?? data_get($json, 'NeweggAPIResponse.ResponseBody.SubcategoryList')
            ?? data_get($json, 'SubcategoryList');
        if ($list === null) {
            return [];
        }
        if (isset($list['Subcategory']) && is_array($list['Subcategory'])) {
            $list = $list['Subcategory'];
        }
        if (isset($list['SubcategoryID'])) {
            $list = [$list];
        }
        if (! is_array($list)) {
            return [];
        }

        $out = [];
        $seen = [];
        foreach ($list as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['SubcategoryID'] ?? $row['subcategory_id'] ?? ''));
            if ($id === '' || $id === '0' || isset($seen[$id])) {
                continue;
            }
            $name = trim((string) ($row['SubcategoryName'] ?? $row['subcategory_name'] ?? ''));
            $industry = trim((string) ($row['IndustryName'] ?? $row['industry_name'] ?? ''));
            $path = $industry !== '' && $name !== ''
                ? $industry.' > '.$name
                : ($name !== '' ? $name : ('Subcategory '.$id));
            $seen[$id] = true;
            $out[] = [
                'id' => $id,
                'path' => $path,
                'name' => $name !== '' ? $name : ('Subcategory '.$id),
            ];
        }

        return $out;
    }

    /**
     * @return list<array{id: string, path: string, name: string}>
     */
    private static function numericCategoryFallback(string $query): array
    {
        $query = trim($query);
        if (preg_match('/^\d+$/', $query) !== 1) {
            return [];
        }

        return [[
            'id' => $query,
            'path' => 'Newegg Subcategory '.$query,
            'name' => 'Subcategory '.$query,
        ]];
    }
}
