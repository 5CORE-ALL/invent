<?php

namespace App\Services\CustomerCare;

use App\Models\CcReturnsPending;
use App\Models\ChannelMaster;
use App\Services\AliExpressApiService;
use App\Services\NeweggApiService;
use App\Services\ReverbApiService;
use App\Services\Temu2ApiService;
use App\Services\TemuApiService;
use App\Services\ShopifyPlsTokenService;
use App\Services\TikTok2ShopService;
use App\Services\TikTokShopService;
use App\Services\WalmartApiService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Live "pending returns" counts from each marketplace's own returns API.
 *
 * "Pending" = open returns that still need handling (new request awaiting the
 * seller, approved / in transit, or delivered and awaiting refund). Channel →
 * driver mapping is shared with the Messages Pending service.
 */
class MarketplacePendingReturnsService extends MarketplacePendingMessagesService
{
    public const NOTE_NO_RETURNS_API = 'No returns API wired';

    public function fetchAndStore(ChannelMaster $channel): array
    {
        $this->ensureSchema();

        try {
            $result = $this->fetch($channel);
        } catch (Throwable $e) {
            Log::warning('CC pending returns pull failed', [
                'channel_id' => $channel->id,
                'channel' => $channel->channel,
                'error' => $e->getMessage(),
            ]);
            $result = $this->makeResult(0, self::STATUS_ERROR, $e->getMessage(), null);
        }

        // A transient failure must not wipe a previously good count.
        $fetchedAt = now();
        if ($result['fetch_status'] === self::STATUS_ERROR) {
            $previous = CcReturnsPending::query()->where('channel_id', (int) $channel->id)->first();
            if ($previous !== null && (string) $previous->fetch_status === self::STATUS_OK) {
                $fetchedAt = $previous->last_fetched_at;
                $result = $this->makeResult(
                    (int) $previous->pending_count,
                    self::STATUS_OK,
                    'Stale — last refresh failed: '.($result['fetch_note'] ?? 'unknown error'),
                    $previous->source
                );
            }
        }

        $user = Auth::user();
        $row = CcReturnsPending::query()->updateOrCreate(
            ['channel_id' => (int) $channel->id],
            [
                'pending_count' => (int) $result['pending_count'],
                'fetch_status' => $result['fetch_status'],
                'fetch_note' => $result['fetch_note'],
                'source' => $result['source'],
                'last_fetched_at' => $fetchedAt,
                'updated_by_user_id' => $user?->id,
                'updated_by_name' => $user?->name,
            ]
        );

        return $this->rowPayload($row);
    }

    /**
     * Save (or clear, when $count is null) the hand-entered count for a
     * channel. Used for sites that have no returns API. API pulls never touch
     * this value.
     */
    public function saveManual(ChannelMaster $channel, ?int $count): array
    {
        $this->ensureSchema();

        $user = Auth::user();
        $row = CcReturnsPending::query()->firstOrNew(['channel_id' => (int) $channel->id]);
        if (! $row->exists) {
            $driver = $this->driverFor($channel);
            $row->pending_count = 0;
            $row->fetch_status = ($driver === null || $driver === 'impossible')
                ? self::STATUS_UNSUPPORTED
                : null;
            $row->fetch_note = $row->fetch_status === self::STATUS_UNSUPPORTED ? self::NOTE_NO_RETURNS_API : null;
        }
        $row->manual_count = $count;
        $row->manual_updated_at = $count === null ? null : now();
        $row->updated_by_user_id = $user?->id;
        $row->updated_by_name = $user?->name;
        $row->save();

        return $this->rowPayload($row);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rowPayload(\Illuminate\Database\Eloquent\Model $row): array
    {
        return [
            'channel_id' => (int) $row->channel_id,
            'pending_count' => (int) $row->pending_count,
            'manual_count' => $row->manual_count !== null ? (int) $row->manual_count : null,
            'fetch_status' => (string) $row->fetch_status,
            'fetch_note' => $row->fetch_note,
            'source' => $row->source,
            'last_fetched_at' => optional($row->last_fetched_at)->toIso8601String(),
        ];
    }

    /**
     * Returns-specific channel → driver mapping. Same as Messages, plus the
     * "Business 5 Core (B2B)" channel which is the same Shopify store as "B2B"
     * (it previously fell through to "no API" and showed blank).
     */
    public function driverFor(ChannelMaster $channel): ?string
    {
        return match ($this->slugFor($channel)) {
            'business5coreb2b', 'b5cb2b' => 'shopify_b5c',
            'newegg' => 'newegg', // no messages API, but it has an RMA (returns) API
            default => parent::driverFor($channel),
        };
    }

    /**
     * True when this channel has a wired returns API. (The inherited Messages
     * driver list is wider than the returns one: Mirakl, Amazon, Temu, Shein…
     * have a messages API but no returns API here.)
     */
    public function hasReturnsApi(ChannelMaster $channel): bool
    {
        return in_array($this->driverFor($channel), [
            'ebay', 'ebay2', 'ebay3', 'walmart', 'tiktok', 'tiktok2',
            'shopify', 'shopify_b5c', 'shopify_pls',
            'mirakl:bestbuy', 'mirakl:macy', 'mirakl:purchasingpower',
            'temu', 'temu2', 'reverb', 'newegg', 'aliexpress',
        ], true);
    }

    public function fetch(ChannelMaster $channel): array
    {
        $driver = $this->driverFor($channel);

        return match ($driver) {
            'ebay' => $this->fetchEbayReturns('ebay'),
            'ebay2' => $this->fetchEbayReturns('ebay2'),
            'ebay3' => $this->fetchEbayReturns('ebay3'),
            'walmart' => $this->fetchWalmartReturns(),
            'tiktok' => $this->fetchTikTokReturns(app(TikTokShopService::class), 'tiktok'),
            'tiktok2' => $this->fetchTikTokReturns(app(TikTok2ShopService::class), 'tiktok2'),
            'shopify' => $this->fetchShopifyReturns('shopify'),
            'shopify_b5c' => $this->fetchShopifyReturns('shopify_b5c'),
            'shopify_pls' => $this->fetchShopifyReturns('prolightsounds'),
            'mirakl:bestbuy' => $this->fetchMiraklReturns('bestbuy'),
            'mirakl:macy' => $this->fetchMiraklReturns('macy'),
            'mirakl:purchasingpower' => $this->fetchMiraklReturns('purchasingpower'),
            'temu' => $this->fetchTemuReturns(app(TemuApiService::class), 'temu'),
            'temu2' => $this->fetchTemuReturns(app(Temu2ApiService::class), 'temu2'),
            'reverb' => $this->fetchReverbReturns(),
            'newegg' => $this->fetchNeweggReturns(),
            'aliexpress' => $this->fetchAliExpressReturns(),
            default => $this->noReturnsApi($this->slugFor($channel)),
        };
    }

    /**
     * eBay Post-Order API. Pending = RETURN_STARTED (awaiting seller) +
     * ITEM_SHIPPED (in transit back) + ITEM_DELIVERED (awaiting refund).
     *
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchEbayReturns(string $account): array
    {
        $token = $this->ebayToken($account);
        if ($token === '') {
            return $this->makeResult(0, self::STATUS_ERROR, 'eBay credentials are missing.', $account);
        }

        // 1) Unfiltered search — some responses carry a per-state countSummary.
        $first = $this->ebayReturnSearch($token, []);
        if (! $first['ok']) {
            return $this->makeResult(0, self::STATUS_ERROR, $first['error'], $account);
        }

        $fromSummary = $this->ebayCountFromSummary($first['json']);
        if ($fromSummary !== null) {
            return $this->makeResult($fromSummary, self::STATUS_OK, null, $account.':post-order.return');
        }

        // 2) No usable summary — ask for the total of each open state directly.
        $count = 0;
        foreach (self::EBAY_OPEN_RETURN_STATES as $state) {
            $res = $this->ebayReturnSearch($token, ['return_state' => $state]);
            if (! $res['ok']) {
                return $this->makeResult(0, self::STATUS_ERROR, $res['error'], $account);
            }
            $total = $res['json']['total'] ?? $res['json']['paginationOutput']['totalEntries'] ?? null;
            if (! is_numeric($total)) {
                return $this->makeResult(0, self::STATUS_ERROR, 'eBay returns response had no total for '.$state.'.', $account);
            }
            $count += max(0, (int) $total);
        }

        return $this->makeResult($count, self::STATUS_OK, null, $account.':post-order.return');
    }

    /**
     * Open eBay return states: awaiting seller, in transit back, and
     * delivered awaiting refund (matches the Walmart / TikTok / Shopify
     * definitions of "pending").
     */
    private const EBAY_OPEN_RETURN_STATES = ['RETURN_STARTED', 'ITEM_SHIPPED', 'ITEM_DELIVERED'];

    /**
     * @param  array<string, string>  $extra
     * @return array{ok: bool, json: array, error: ?string}
     */
    protected function ebayReturnSearch(string $token, array $extra): array
    {
        try {
            $response = Http::withoutVerifying()
                ->withHeaders([
                    'Authorization' => 'IAF '.$token,
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'X-EBAY-C-MARKETPLACE-ID' => 'EBAY_US',
                ])
                ->timeout(15)
                ->connectTimeout(6)
                ->get('https://api.ebay.com/post-order/v2/return/search', array_merge([
                    'role' => 'SELLER',
                    'limit' => 1,
                ], $extra));
        } catch (Throwable $e) {
            return ['ok' => false, 'json' => [], 'error' => $e->getMessage()];
        }

        if (! $response->successful()) {
            $msg = $response->json('errors.0.message')
                ?? $response->json('errorMessage.error.0.message')
                ?? $response->json('message');

            return [
                'ok' => false,
                'json' => [],
                'error' => 'eBay returns HTTP '.$response->status().(is_string($msg) && $msg !== '' ? ': '.$msg : ''),
            ];
        }

        return ['ok' => true, 'json' => $response->json() ?? [], 'error' => null];
    }

    /**
     * Sum the open states out of a countSummary block. Accepts either a list
     * of {type|state, count} rows or a {STATE: count} map; null when absent.
     */
    protected function ebayCountFromSummary(array $json): ?int
    {
        $summary = $json['countSummary'] ?? $json['summary']['countSummary'] ?? null;
        if (! is_array($summary) || $summary === []) {
            return null;
        }

        $count = 0;
        $matched = false;
        foreach ($summary as $key => $row) {
            if (is_array($row)) {
                $state = strtoupper((string) ($row['type'] ?? $row['state'] ?? $row['returnState'] ?? ''));
                $n = $row['count'] ?? null;
            } else {
                $state = strtoupper((string) $key);
                $n = $row;
            }
            if (in_array($state, self::EBAY_OPEN_RETURN_STATES, true) && is_numeric($n)) {
                $count += max(0, (int) $n);
                $matched = true;
            }
        }

        return $matched ? $count : null;
    }

    /**
     * Walmart Returns API: INITIATED = created or in transit back (not yet
     * delivered / refunded). Looks back 120 days.
     *
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchWalmartReturns(): array
    {
        $token = app(WalmartApiService::class)->getAccessToken();
        if (! $token) {
            return $this->makeResult(0, self::STATUS_ERROR, 'Walmart credentials are missing.', 'walmart');
        }

        $base = rtrim((string) config('services.walmart.api_endpoint', 'https://marketplace.walmartapis.com'), '/');
        $base = (string) preg_replace('#/v3$#', '', $base);

        try {
            $response = Http::withoutVerifying()
                ->withHeaders([
                    'WM_SEC.ACCESS_TOKEN' => $token,
                    'WM_QOS.CORRELATION_ID' => (string) \Illuminate\Support\Str::uuid(),
                    'WM_SVC.NAME' => 'Walmart Marketplace',
                    'Accept' => 'application/json',
                ])
                ->timeout(15)
                ->connectTimeout(6)
                ->get($base.'/v3/returns', [
                    'status' => 'INITIATED',
                    'returnCreationStartDate' => gmdate('Y-m-d', strtotime('-120 days')),
                    'limit' => 1,
                ]);
        } catch (Throwable $e) {
            return $this->makeResult(0, self::STATUS_ERROR, $e->getMessage(), 'walmart');
        }

        if (! $response->successful()) {
            return $this->makeResult(0, self::STATUS_ERROR, 'Walmart returns HTTP '.$response->status(), 'walmart');
        }

        $total = $response->json('meta.totalCount');
        if (! is_numeric($total)) {
            return $this->makeResult(0, self::STATUS_ERROR, 'Walmart returns response had no totalCount.', 'walmart');
        }

        return $this->makeResult((int) $total, self::STATUS_OK, null, 'walmart:returns');
    }

    /**
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchTikTokReturns(TikTokShopService $api, string $label): array
    {
        $resp = $api->getPendingReturnCount();
        if (empty($resp['success'])) {
            return $this->makeResult(0, self::STATUS_ERROR, (string) ($resp['message'] ?? 'TikTok returns pull failed.'), $label);
        }

        return $this->makeResult((int) ($resp['count'] ?? 0), self::STATUS_OK, null, $label.':returns');
    }

    /**
     * Shopify: orders whose aggregated return status is "return requested"
     * (awaiting the seller's decision) — matches the Shopify admin filter.
     *
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchShopifyReturns(string $configKey): array
    {
        $cfg = config('services.'.$configKey, []);
        $domain = preg_replace('#^https?://#', '', (string) ($cfg['domain'] ?? $cfg['store_url'] ?? ''));
        $domain = rtrim((string) $domain, '/');
        $token = (string) ($cfg['access_token'] ?? $cfg['password'] ?? '');

        // PLS uses short-lived tokens minted via client credentials (the static
        // .env token is stale), so go through the app's token service.
        if ($configKey === 'prolightsounds') {
            $pls = app(ShopifyPlsTokenService::class);
            $domain = (string) ($pls->getDomain() ?: $domain);
            $token = (string) ($pls->getAccessToken() ?: $token);
        }

        if ($domain === '' || $token === '') {
            return $this->makeResult(0, self::STATUS_ERROR, 'Shopify credentials are missing.', $configKey);
        }

        // Only "Return requested" (the Shopify admin filter of the same name).
        // "in_progress" is NOT counted: it holds hundreds of old orders (back to
        // 2021) whose return record was never closed in Shopify, so it never
        // reflects returns that actually need action (490 stale vs 4 real).
        $query = '{ ordersCount(query: "return_status:return_requested", limit: null) { count } }';

        try {
            $response = Http::withoutVerifying()
                ->withHeaders([
                    'X-Shopify-Access-Token' => $token,
                    'Content-Type' => 'application/json',
                ])
                ->timeout(15)
                ->connectTimeout(6)
                ->post("https://{$domain}/admin/api/2024-10/graphql.json", ['query' => $query]);
        } catch (Throwable $e) {
            return $this->makeResult(0, self::STATUS_ERROR, $e->getMessage(), $configKey);
        }

        $json = $response->json() ?? [];
        $count = $json['data']['ordersCount']['count'] ?? null;
        if (is_numeric($count)) {
            return $this->makeResult((int) $count, self::STATUS_OK, null, $configKey.':orders.return_status');
        }

        $err = $json['errors'][0]['message'] ?? ('Shopify HTTP '.$response->status());

        return $this->makeResult(0, self::STATUS_ERROR, (string) $err, $configKey);
    }

    /**
     * Mirakl Seller API RT11 (GET /api/returns). Pending = returns still open:
     * WAITING_ACCEPTANCE (awaiting us) + IN_PROGRESS. CLOSED / CANCELED /
     * REFUSED are history and excluded.
     *
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchMiraklReturns(string $configKey): array
    {
        $key = trim((string) config("services.{$configKey}.mcm_api_key"));
        $base = rtrim((string) config("services.{$configKey}.mcm_base_url"), '/');
        $shopId = config("services.{$configKey}.shop_id");
        if ($key === '' || $base === '') {
            return $this->makeResult(0, self::STATUS_ERROR, ucfirst($configKey).' Mirakl credentials are missing.', $configKey);
        }

        $count = 0;
        $pageToken = null;
        $pages = 0;

        do {
            $pages++;
            if ($pageToken !== null) {
                $url = $base.'/api/returns?'.http_build_query(['page_token' => $pageToken]);
            } else {
                $url = $base.'/api/returns?return_state=WAITING_ACCEPTANCE&return_state=IN_PROGRESS&limit=100';
                if ($shopId) {
                    $url .= '&shop_id='.(int) $shopId;
                }
            }

            try {
                $response = Http::withoutVerifying()
                    ->withHeaders(['Authorization' => $key, 'Accept' => 'application/json'])
                    ->timeout(20)
                    ->connectTimeout(6)
                    ->get($url);
                if ($response->status() === 429) {
                    sleep(2);
                    $response = Http::withoutVerifying()
                        ->withHeaders(['Authorization' => $key, 'Accept' => 'application/json'])
                        ->timeout(20)
                        ->get($url);
                }
            } catch (Throwable $e) {
                return $this->makeResult(0, self::STATUS_ERROR, $e->getMessage(), $configKey);
            }

            if (! $response->successful()) {
                return $this->makeResult(0, self::STATUS_ERROR, 'Mirakl returns HTTP '.$response->status(), $configKey);
            }

            $json = $response->json() ?? [];
            $count += is_array($json['data'] ?? null) ? count($json['data']) : 0;
            $pageToken = ($json['next_page_token'] ?? null) ?: null;
            if ($pageToken !== null) {
                usleep(250000);
            }
        } while ($pageToken !== null && $pages < 50);

        $note = $pageToken !== null ? 'Partial — stopped after '.$pages.' pages.' : null;

        return $this->makeResult($count, self::STATUS_OK, $note, $configKey.':mirakl.returns');
    }

    /**
     * Temu bg.aftersales.parentaftersales.list.get. Pending = every open
     * after-sales status group (pending, requested, package shipped, under
     * platform review). The API's own `total` is unreliable, so rows are
     * counted page by page.
     *
     * @param  TemuApiService|Temu2ApiService  $api
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchTemuReturns($api, string $label): array
    {
        if (! $api->isConfigured()) {
            return $this->makeResult(0, self::STATUS_ERROR, 'Temu API credentials missing.', $label);
        }

        $pageSize = 50;
        $count = 0;
        foreach ([1, 2, 3, 4] as $group) {
            for ($page = 1; $page <= 20; $page++) {
                $resp = $api->callOpenApi('bg.aftersales.parentaftersales.list.get', [
                    'updateAtStart' => time() - 85 * 86400,
                    'updateAtEnd' => time(),
                    'afterSalesStatusGroup' => $group,
                    'pageSize' => $pageSize,
                    'pageNo' => $page,
                ], 30);

                if (empty($resp['success'])) {
                    return $this->makeResult(
                        0,
                        self::STATUS_ERROR,
                        (string) ($resp['errorMsg'] ?? $resp['message'] ?? 'Temu after-sales pull failed.'),
                        $label
                    );
                }

                $rows = $resp['result']['data'] ?? [];
                $n = is_array($rows) ? count($rows) : 0;
                $count += $n;
                if ($n < $pageSize) {
                    break;
                }
            }
        }

        return $this->makeResult($count, self::STATUS_OK, null, $label.':aftersales');
    }

    /**
     * Reverb refund requests where we are the seller (the default listing is
     * the active ones: awaiting our response / conditionally approved).
     *
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchReverbReturns(): array
    {
        $token = ReverbApiService::getReverbBearerToken();
        if (! $token) {
            return $this->makeResult(0, self::STATUS_ERROR, 'Reverb credentials are missing.', 'reverb');
        }

        try {
            $response = Http::withoutVerifying()
                ->withHeaders([
                    'Authorization' => 'Bearer '.$token,
                    'Accept' => 'application/hal+json',
                    'Content-Type' => 'application/hal+json',
                    'Accept-Version' => '3.0',
                ])
                ->timeout(20)
                ->connectTimeout(6)
                ->get('https://api.reverb.com/api/my/refund_requests/selling', ['per_page' => 1]);
        } catch (Throwable $e) {
            return $this->makeResult(0, self::STATUS_ERROR, $e->getMessage(), 'reverb');
        }

        if (! $response->successful()) {
            return $this->makeResult(0, self::STATUS_ERROR, 'Reverb refund requests HTTP '.$response->status(), 'reverb');
        }

        $total = $response->json('total');
        if (! is_numeric($total)) {
            return $this->makeResult(0, self::STATUS_ERROR, 'Reverb refund response had no total.', 'reverb');
        }

        return $this->makeResult((int) $total, self::STATUS_OK, null, 'reverb:refund_requests');
    }

    /**
     * Newegg RMA Info API. Pending = Open (1) + Processing (2). The others
     * are history: 3 Rejected, 4 Void, 5 Closed.
     *
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchNeweggReturns(): array
    {
        $api = app(NeweggApiService::class);
        $count = 0;

        foreach ([1, 2] as $status) {
            try {
                $res = $api->request(
                    'PUT',
                    '/marketplace/servicemgmt/rma/rmainfo',
                    ['version' => '309'],
                    [
                        'OperationType' => 'GetRMAInfoRequest',
                        'RequestBody' => [
                            'PageInfo' => ['PageIndex' => 1, 'PageSize' => 10],
                            'Status' => $status,
                            'RMAType' => 0,
                            'ProcessedBy' => 0,
                        ],
                    ]
                );
            } catch (Throwable $e) {
                return $this->makeResult(0, self::STATUS_ERROR, $e->getMessage(), 'newegg');
            }

            if (! empty($res['blocked_by_cloudflare'])) {
                return $this->makeResult(0, self::STATUS_ERROR, 'Newegg API blocked by Cloudflare.', 'newegg');
            }

            $body = $res['json']['NeweggAPIResponse'] ?? null;
            if (empty($res['ok']) || ! is_array($body) || strtolower((string) ($body['IsSuccess'] ?? '')) !== 'true') {
                $msg = $body['Errors'][0]['Message'] ?? ('Newegg RMA HTTP '.($res['status'] ?? '?'));

                return $this->makeResult(0, self::STATUS_ERROR, is_string($msg) ? $msg : 'Newegg RMA pull failed.', 'newegg');
            }

            $total = $body['ResponseBody']['PageInfo']['TotalCount'] ?? null;
            if (! is_numeric($total)) {
                return $this->makeResult(0, self::STATUS_ERROR, 'Newegg RMA response had no TotalCount.', 'newegg');
            }
            $count += max(0, (int) $total);
        }

        return $this->makeResult($count, self::STATUS_OK, null, 'newegg:rma');
    }

    /**
     * AliExpress dispute/issue list (aliexpress.issue.issuelist.get) with
     * status "processing" = open after-sales issues.
     *
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchAliExpressReturns(): array
    {
        try {
            $resp = app(AliExpressApiService::class)->callRestGateway('aliexpress.issue.issuelist.get', [
                'query_dto' => ['current_page' => 1, 'page_size' => 10, 'issue_status' => 'processing'],
            ]);
        } catch (Throwable $e) {
            return $this->makeResult(0, self::STATUS_ERROR, $e->getMessage(), 'aliexpress');
        }

        if (empty($resp['success'])) {
            return $this->makeResult(0, self::STATUS_ERROR, (string) ($resp['message'] ?? 'AliExpress issues pull failed.'), 'aliexpress');
        }

        $total = $resp['data']['total_item'] ?? null;
        if (! is_numeric($total)) {
            return $this->makeResult(0, self::STATUS_ERROR, 'AliExpress issues response had no total_item.', 'aliexpress');
        }

        return $this->makeResult((int) $total, self::STATUS_OK, null, 'aliexpress:issues');
    }

    /**
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function noReturnsApi(?string $source): array
    {
        return $this->makeResult(0, self::STATUS_UNSUPPORTED, self::NOTE_NO_RETURNS_API, $source);
    }

    public function ensureSchema(): void
    {
        if (Schema::hasTable('cc_returns_pending')) {
            if (! Schema::hasColumn('cc_returns_pending', 'manual_count')) {
                Schema::table('cc_returns_pending', function ($table) {
                    $table->unsignedInteger('manual_count')->nullable()->after('pending_count');
                    $table->timestamp('manual_updated_at')->nullable()->after('manual_count');
                });
            }

            return;
        }

        Schema::create('cc_returns_pending', function ($table) {
            $table->id();
            $table->unsignedBigInteger('channel_id')->unique();
            $table->unsignedInteger('pending_count')->default(0);
            $table->unsignedInteger('manual_count')->nullable();
            $table->timestamp('manual_updated_at')->nullable();
            $table->string('fetch_status', 32)->nullable();
            $table->string('fetch_note', 512)->nullable();
            $table->string('source', 64)->nullable();
            $table->timestamp('last_fetched_at')->nullable();
            $table->unsignedBigInteger('updated_by_user_id')->nullable();
            $table->string('updated_by_name', 191)->nullable();
            $table->timestamps();
        });
    }
}
