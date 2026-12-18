<?php

namespace App\Services\CustomerCare;

use App\Models\CcMessagesPending;
use App\Models\ChannelMaster;
use App\Services\AlibabaApiService;
use App\Services\Ebay2ApiService;
use App\Services\EbayApiService;
use App\Services\EbayThreeApiService;
use App\Services\FaireApiService;
use App\Services\ReverbApiService;
use App\Services\SheinApiService;
use App\Services\Temu2ApiService;
use App\Services\TemuApiService;
use App\Services\TikTok2ShopService;
use App\Services\TikTokShopService;
use App\Services\WalmartApiService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Live pending-message counts from each marketplace's own seller API.
 */
class MarketplacePendingMessagesService
{
    public const STATUS_OK = 'ok';

    public const STATUS_UNSUPPORTED = 'unsupported';

    public const STATUS_ERROR = 'error';

    public const NOTE_IMPOSSIBLE = 'No possible API';

    /**
     * @return array{
     *     channel_id: int,
     *     pending_count: int,
     *     fetch_status: string,
     *     fetch_note: ?string,
     *     source: ?string,
     *     last_fetched_at: ?string
     * }
     */
    public function fetchAndStore(ChannelMaster $channel): array
    {
        $this->ensureSchema();

        try {
            $result = $this->fetch($channel);
        } catch (Throwable $e) {
            Log::warning('CC pending messages pull failed', [
                'channel_id' => $channel->id,
                'channel' => $channel->channel,
                'error' => $e->getMessage(),
            ]);
            $result = $this->makeResult(0, self::STATUS_ERROR, $e->getMessage(), null);
        }

        // A transient API failure must not wipe a previously good count (that
        // is what left rows blank / showing 0). Keep the last good number and
        // flag it as stale in the note instead.
        $fetchedAt = now();
        if ($result['fetch_status'] === self::STATUS_ERROR) {
            $previous = CcMessagesPending::query()->where('channel_id', (int) $channel->id)->first();
            if ($previous !== null && (string) $previous->fetch_status === self::STATUS_OK) {
                // Keep the old timestamp so the page retries on next load.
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
        $row = CcMessagesPending::query()->updateOrCreate(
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
     * Save (or clear, when $count is null) the hand-entered count for a channel
     * whose marketplace has no message API. API pulls never touch this value.
     */
    public function saveManual(ChannelMaster $channel, ?int $count): array
    {
        $this->ensureSchema();

        $user = Auth::user();
        $row = CcMessagesPending::query()->firstOrNew(['channel_id' => (int) $channel->id]);
        if (! $row->exists) {
            $row->pending_count = 0;
            $noApi = in_array($this->driverFor($channel), [null, 'impossible'], true);
            $row->fetch_status = $noApi ? self::STATUS_UNSUPPORTED : null;
            $row->fetch_note = $noApi ? self::NOTE_IMPOSSIBLE : null;
        }
        $row->manual_count = $count;
        $row->manual_updated_at = $count === null ? null : now();
        $row->updated_by_user_id = $user?->id;
        $row->updated_by_name = $user?->name;
        $row->save();

        return $this->rowPayload($row);
    }

    /**
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    public function fetch(ChannelMaster $channel): array
    {
        $driver = $this->driverFor($channel);
        if ($driver === null || $driver === 'impossible') {
            return $this->impossible($driver === 'impossible' ? $this->slugFor($channel) : null);
        }

        return match ($driver) {
            // AliExpress documents no API for the buyer-conversation inbox, and
            // the legacy api.queryMsgRelationList only exists on the retired
            // gw.api.alibaba.com gateway ("The specified API Path is invalid"
            // on the current gateway), so there is nothing valid to call.
            'aliexpress' => $this->impossible('aliexpress', 'AliExpress has no buyer-message API.'),
            'alibaba' => $this->fetchAlibaba(),
            'amazon' => $this->impossible('amazon'),
            'ebay' => $this->fetchEbay('ebay', $channel),
            'ebay2' => $this->fetchEbay('ebay2', $channel),
            'ebay3' => $this->fetchEbay('ebay3', $channel),
            'faire' => $this->fetchFaire(),
            'mirakl:bestbuy' => $this->fetchMirakl('bestbuy', $channel),
            'mirakl:macy' => $this->fetchMirakl('macy', $channel),
            'mirakl:purchasingpower' => $this->fetchMirakl('purchasingpower', $channel),
            'reverb' => $this->fetchReverb(),
            'shein' => $this->fetchShein(),
            // Shopify's Admin API has no inbox/conversations query
            // ("Field 'conversationsCount' doesn't exist on type 'QueryRoot'").
            'shopify', 'shopify_b5c', 'shopify_pls' => $this->impossible($driver, 'Shopify Admin API has no inbox/messages endpoint.'),
            'temu' => $this->fetchTemu(app(TemuApiService::class), 'temu'),
            'temu2' => $this->fetchTemu(app(Temu2ApiService::class), 'temu2'),
            'tiktok' => $this->fetchTikTok(app(TikTokShopService::class), 'tiktok'),
            'tiktok2' => $this->fetchTikTok(app(TikTok2ShopService::class), 'tiktok2'),
            'walmart' => $this->fetchWalmart(),
            default => $this->impossible($this->slugFor($channel)),
        };
    }

    public function slugFor(ChannelMaster $channel): string
    {
        $raw = strtolower(trim((string) $channel->channel));
        $raw = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $raw) ?? $raw;

        return preg_replace('/[^a-z0-9]+/', '', $raw) ?? '';
    }

    public function driverFor(ChannelMaster $channel): ?string
    {
        $slug = $this->slugFor($channel);

        return match ($slug) {
            'aliexpress', 'ae' => 'aliexpress',
            'alibaba' => 'alibaba',
            'amazon', 'amazon1', 'amazonus', 'amazonfba' => 'amazon',
            'b2b', 'business5core', 'shopifyb2b', 'shopifyb5c' => 'shopify_b5c',
            'bestbuy', 'bestbuyusa' => 'mirakl:bestbuy',
            'ebay', 'ebay1' => 'ebay',
            'ebaytwo', 'ebay2' => 'ebay2',
            'ebaythree', 'ebay3' => 'ebay3',
            'faire' => 'faire',
            'macy', 'macys' => 'mirakl:macy',
            'pls', 'prolightsounds', 'shopifypls', 'shopifyplsstore' => 'shopify_pls',
            'purchasingpower', 'pp' => 'mirakl:purchasingpower',
            'reverb' => 'reverb',
            'shein' => 'shein',
            'shopify', 'shopify1', '5core', 'shopifyb2c' => 'shopify',
            'temu' => 'temu',
            'temu2', 'temutwo' => 'temu2',
            'tiktok', 'tiktokshop' => 'tiktok',
            'tiktok2', 'tiktokshop2', 'tiktokshoptwo' => 'tiktok2',
            'walmart' => 'walmart',
            'doba', 'depop', 'depopcom', 'newegg', 'wayfair', 'topdawg',
            'instagramshop', 'mercariwship', 'mercariwoship',
            'fbmarketplace', 'fbshop' => 'impossible',
            default => 'impossible',
        };
    }

    /**
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchAlibaba(): array
    {
        $resp = app(AlibabaApiService::class)->getPendingMessageCount();
        if (empty($resp['success'])) {
            return $this->impossible('alibaba', $resp['message'] ?? null);
        }

        return $this->makeResult((int) ($resp['count'] ?? 0), self::STATUS_OK, null, 'alibaba');
    }

    /**
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchShein(): array
    {
        $resp = app(SheinApiService::class)->getPendingMessageCount();
        if (! empty($resp['success'])) {
            return $this->makeResult((int) ($resp['count'] ?? 0), self::STATUS_OK, null, 'shein');
        }

        return $this->impossible('shein', $resp['message'] ?? null);
    }

    /**
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchTikTok(TikTokShopService $api, string $label): array
    {
        $resp = $api->getPendingConversationCount();
        if (empty($resp['success'])) {
            $msg = (string) ($resp['message'] ?? '');
            if ($msg !== '' && ! str_contains(strtolower($msg), 'not exist') && ! str_contains(strtolower($msg), 'not found')) {
                return $this->makeResult(0, self::STATUS_ERROR, $msg, $label);
            }

            return $this->impossible($label);
        }

        return $this->makeResult((int) ($resp['count'] ?? 0), self::STATUS_OK, null, $label.':customer_service');
    }

    /**
     * Conversations eBay marks "Unanswered" (last 90 days), grouped per buyer +
     * listing. The same scan fills the Customer Care inbox, so this count always
     * equals the open threads shown on /customer-care/inbox.
     *
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchEbay(string $account, ChannelMaster $channel): array
    {
        $res = app(MarketplaceInboxService::class)->syncEbay($channel, $account);
        if ($res['error'] !== null) {
            return $this->makeResult(0, self::STATUS_ERROR, $res['error'], $account);
        }

        $note = $res['partial'] !== null
            ? 'Partial count (at least '.$res['count'].'): stopped on '.$res['partial'].'.'
            : null;

        return $this->makeResult($res['count'], self::STATUS_OK, $note, $account.':unread');
    }

    /**
     * @return array{ok: bool, count: int, error: ?string, data?: array}
     */
    public function ebayTradingCall(string $account, string $call, string $xmlBody): array
    {
        $cfg = $this->ebayConfig($account);
        try {
            $response = Http::withoutVerifying()
                ->withHeaders([
                    'X-EBAY-API-COMPATIBILITY-LEVEL' => $cfg['compat'],
                    'X-EBAY-API-DEV-NAME' => $cfg['dev'],
                    'X-EBAY-API-APP-NAME' => $cfg['app'],
                    'X-EBAY-API-CERT-NAME' => $cfg['cert'],
                    'X-EBAY-API-CALL-NAME' => $call,
                    'X-EBAY-API-SITEID' => $cfg['site'],
                    'Content-Type' => 'text/xml',
                ])
                ->timeout(12)
                ->connectTimeout(6)
                ->withBody($xmlBody, 'text/xml')
                ->post($cfg['endpoint']);
        } catch (Throwable $e) {
            return ['ok' => false, 'count' => 0, 'error' => $e->getMessage()];
        }

        return $this->parseEbayTradingResponse($call, (string) $response->body());
    }

    /**
     * Several calls of the same Trading API verb in parallel (e.g. the pages of a
     * large GetMyMessages listing). Returns results in the same order/keys as $xmlBodies.
     *
     * @param  array<int|string, string>  $xmlBodies
     * @return array<int|string, array{ok: bool, count: int, error: ?string, data?: array}>
     */
    public function ebayTradingCallMany(string $account, string $call, array $xmlBodies): array
    {
        $cfg = $this->ebayConfig($account);
        $headers = [
            'X-EBAY-API-COMPATIBILITY-LEVEL' => $cfg['compat'],
            'X-EBAY-API-DEV-NAME' => $cfg['dev'],
            'X-EBAY-API-APP-NAME' => $cfg['app'],
            'X-EBAY-API-CERT-NAME' => $cfg['cert'],
            'X-EBAY-API-CALL-NAME' => $call,
            'X-EBAY-API-SITEID' => $cfg['site'],
            'Content-Type' => 'text/xml',
        ];

        $keys = array_keys($xmlBodies);
        try {
            $responses = Http::pool(function (\Illuminate\Http\Client\Pool $pool) use ($xmlBodies, $cfg, $headers) {
                $requests = [];
                foreach ($xmlBodies as $key => $body) {
                    $requests[] = $pool->as((string) $key)
                        ->withoutVerifying()
                        ->withHeaders($headers)
                        ->timeout(25)
                        ->connectTimeout(6)
                        ->withBody($body, 'text/xml')
                        ->post($cfg['endpoint']);
                }

                return $requests;
            });
        } catch (Throwable $e) {
            return array_fill_keys($keys, ['ok' => false, 'count' => 0, 'error' => $e->getMessage()]);
        }

        $out = [];
        foreach ($keys as $key) {
            $r = $responses[(string) $key] ?? null;
            $out[$key] = ($r instanceof \Illuminate\Http\Client\Response)
                ? $this->parseEbayTradingResponse($call, (string) $r->body())
                : ['ok' => false, 'count' => 0, 'error' => $r instanceof Throwable ? $r->getMessage() : $call.' request failed.'];
        }

        return $out;
    }

    /**
     * @return array{ok: bool, count: int, error: ?string, data?: array}
     */
    protected function parseEbayTradingResponse(string $call, string $body): array
    {
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body);
        if ($xml === false) {
            return ['ok' => false, 'count' => 0, 'error' => $call.' returned invalid XML.'];
        }
        $data = json_decode(json_encode($xml), true);
        $ack = strtolower((string) ($data['Ack'] ?? ''));
        if (! in_array($ack, ['success', 'warning'], true)) {
            $err = $data['Errors']['LongMessage'] ?? $data['Errors'][0]['LongMessage'] ?? $data['Errors']['ShortMessage'] ?? $call.' failed.';

            return ['ok' => false, 'count' => 0, 'error' => is_array($err) ? json_encode($err) : (string) $err];
        }

        return ['ok' => true, 'count' => 0, 'error' => null, 'data' => is_array($data) ? $data : []];
    }

    public function ebayToken(string $account): string
    {
        try {
            $token = match ($account) {
                'ebay2' => app(Ebay2ApiService::class)->generateBearerToken(),
                'ebay3' => app(EbayThreeApiService::class)->generateBearerToken(),
                default => app(EbayApiService::class)->generateBearerToken(),
            };
        } catch (Throwable $e) {
            Log::warning('eBay token for pending messages failed', ['account' => $account, 'error' => $e->getMessage()]);

            return '';
        }

        return is_string($token) ? $token : '';
    }

    /**
     * @return array{app: string, cert: string, dev: string, site: string, compat: string, endpoint: string}
     */
    protected function ebayConfig(string $account): array
    {
        $key = match ($account) {
            'ebay2' => 'ebay2',
            'ebay3' => 'ebay3',
            default => 'ebay',
        };

        return [
            'app' => (string) (config('services.'.$key.'.app_id') ?: config('services.ebay.app_id')),
            'cert' => (string) (config('services.'.$key.'.cert_id') ?: config('services.ebay.cert_id')),
            'dev' => (string) (config('services.'.$key.'.dev_id') ?: config('services.ebay.dev_id')),
            'site' => (string) config('services.ebay.site_id', 0),
            'compat' => (string) config('services.ebay.compat_level', '1189'),
            'endpoint' => (string) config('services.ebay.trading_api_endpoint', 'https://api.ebay.com/ws/api.dll'),
        ];
    }

    /**
     * Threads waiting for a shop reply. The inbox service scans every page and
     * records the open threads for the Customer Care inbox.
     *
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchMirakl(string $configKey, ChannelMaster $channel): array
    {
        $res = app(MarketplaceInboxService::class)->syncMirakl($channel, $configKey);
        if ($res['error'] !== null) {
            return $this->makeResult(0, self::STATUS_ERROR, $res['error'], $configKey.':mirakl');
        }

        $note = $res['partial'] !== null
            ? 'Partial count (at least '.$res['count'].'): scanned '.$res['scanned'].' threads, stopped on '.$res['partial'].'.'
            : null;

        return $this->makeResult($res['count'], self::STATUS_OK, $note, $configKey.':mirakl:recent');
    }

    /**
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchWalmart(): array
    {
        $token = app(WalmartApiService::class)->getAccessToken();
        if (! $token) {
            return $this->makeResult(0, self::STATUS_ERROR, 'Walmart credentials are missing.', 'walmart');
        }

        $base = rtrim((string) config('services.walmart.api_endpoint', 'https://marketplace.walmartapis.com'), '/');
        $base = (string) preg_replace('#/v3$#', '', $base);
        $headers = [
            'WM_SEC.ACCESS_TOKEN' => $token,
            'WM_QOS.CORRELATION_ID' => (string) \Illuminate\Support\Str::uuid(),
            'WM_SVC.NAME' => 'Walmart Marketplace',
            'Accept' => 'application/json',
        ];

        foreach ([
            '/v3/questions?status=UNANSWERED',
            '/v3/qnas?status=UNANSWERED',
        ] as $path) {
            try {
                $response = Http::withoutVerifying()
                    ->withHeaders($headers)
                    ->timeout(12)
                    ->connectTimeout(6)
                    ->get($base.$path);
            } catch (Throwable $e) {
                return $this->makeResult(0, self::STATUS_ERROR, $e->getMessage(), 'walmart');
            }
            if ($response->status() === 404) {
                continue;
            }
            if (! $response->successful()) {
                continue;
            }
            $json = $response->json() ?? [];
            $total = $json['totalItems'] ?? $json['totalCount'] ?? $json['meta']['totalCount'] ?? null;
            if (is_numeric($total)) {
                return $this->makeResult((int) $total, self::STATUS_OK, null, 'walmart');
            }
            $list = $json['questions'] ?? $json['payload'] ?? $json['items'] ?? null;
            if (is_array($list)) {
                return $this->makeResult(count($list), self::STATUS_OK, null, 'walmart');
            }
        }

        return $this->impossible('walmart');
    }

    /**
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchShopify(string $configKey): array
    {
        $cfg = config('services.'.$configKey, []);
        $domain = preg_replace('#^https?://#', '', (string) ($cfg['domain'] ?? $cfg['store_url'] ?? ''));
        $domain = rtrim((string) $domain, '/');
        $token = (string) ($cfg['access_token'] ?? $cfg['password'] ?? '');
        if ($domain === '' || $token === '') {
            return $this->makeResult(0, self::STATUS_ERROR, 'Shopify credentials are missing.', $configKey);
        }

        $query = <<<'GQL'
        {
          conversationsCount(query: "status:open") { count }
        }
        GQL;

        try {
            $response = Http::withoutVerifying()
                ->withHeaders([
                    'X-Shopify-Access-Token' => $token,
                    'Content-Type' => 'application/json',
                ])
                ->timeout(12)
                ->connectTimeout(6)
                ->post("https://{$domain}/admin/api/2024-10/graphql.json", ['query' => $query]);
        } catch (Throwable $e) {
            return $this->makeResult(0, self::STATUS_ERROR, $e->getMessage(), $configKey);
        }

        $json = $response->json() ?? [];
        if (isset($json['data']['conversationsCount']['count'])) {
            return $this->makeResult((int) $json['data']['conversationsCount']['count'], self::STATUS_OK, null, $configKey.':shopify');
        }

        $gqlError = $json['errors'][0]['message'] ?? null;

        $open = $this->shopifyOpenConversations($domain, $token);
        if ($open['ok']) {
            return $this->makeResult($open['count'], self::STATUS_OK, null, $configKey.':shopify');
        }

        return $this->impossible($configKey, $gqlError);
    }

    /**
     * @return array{ok: bool, count: int}
     */
    protected function shopifyOpenConversations(string $domain, string $token): array
    {
        $query = <<<'GQL'
        {
          conversations(first: 50, query: "status:open") {
            edges { node { id } }
            pageInfo { hasNextPage }
          }
        }
        GQL;

        try {
            $response = Http::withoutVerifying()
                ->withHeaders([
                    'X-Shopify-Access-Token' => $token,
                    'Content-Type' => 'application/json',
                ])
                ->timeout(12)
                ->connectTimeout(6)
                ->post("https://{$domain}/admin/api/2024-10/graphql.json", ['query' => $query]);
        } catch (Throwable $e) {
            return ['ok' => false, 'count' => 0];
        }

        $json = $response->json() ?? [];
        $edges = $json['data']['conversations']['edges'] ?? null;
        if (! is_array($edges)) {
            return ['ok' => false, 'count' => 0];
        }

        return ['ok' => true, 'count' => count($edges)];
    }

    /**
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchFaire(): array
    {
        $token = app(FaireApiService::class)->getAccessToken();
        if (! $token) {
            return $this->makeResult(0, self::STATUS_ERROR, 'Faire credentials are missing.', 'faire');
        }
        $base = rtrim((string) config('services.faire.base_url', 'https://www.faire.com/external-api/v2'), '/');

        foreach (['/conversations', '/brand/conversations', '/messages'] as $path) {
            try {
                $response = Http::withoutVerifying()
                    ->withToken($token)
                    ->acceptJson()
                    ->timeout(12)
                    ->connectTimeout(6)
                    ->get($base.$path, ['status' => 'UNREAD']);
            } catch (Throwable $e) {
                return $this->makeResult(0, self::STATUS_ERROR, $e->getMessage(), 'faire');
            }
            if ($response->status() === 404) {
                continue;
            }
            if (! $response->successful()) {
                continue;
            }
            $json = $response->json() ?? [];
            $total = $json['total'] ?? $json['count'] ?? null;
            if (is_numeric($total)) {
                return $this->makeResult((int) $total, self::STATUS_OK, null, 'faire');
            }
            foreach (['conversations', 'messages', 'data'] as $key) {
                if (isset($json[$key]) && is_array($json[$key])) {
                    return $this->makeResult(count($json[$key]), self::STATUS_OK, null, 'faire');
                }
            }
        }

        return $this->impossible('faire');
    }

    /**
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchReverb(): array
    {
        $token = ReverbApiService::getReverbBearerToken();
        if (! $token) {
            return $this->makeResult(0, self::STATUS_ERROR, 'Reverb credentials are missing.', 'reverb');
        }

        // Documented filter: GET /api/my/conversations?unread_only=true with the
        // HAL headers + Accept-Version 3.0 (an unknown "state" param returns 400).
        $url = 'https://api.reverb.com/api/my/conversations?unread_only=true&per_page=50';
        $count = 0;
        $pages = 0;
        while ($url !== null && $pages < 20) {
            $pages++;
            try {
                $response = Http::withoutVerifying()
                    ->withHeaders([
                        'Authorization' => 'Bearer '.$token,
                        'Accept' => 'application/hal+json',
                        'Content-Type' => 'application/hal+json',
                        'Accept-Version' => '3.0',
                    ])
                    ->timeout(12)
                    ->connectTimeout(6)
                    ->get($url);
            } catch (Throwable $e) {
                return $this->makeResult(0, self::STATUS_ERROR, $e->getMessage(), 'reverb');
            }

            if (! $response->successful()) {
                $detail = trim((string) ($response->json('message') ?? ''));

                return $this->makeResult(
                    0,
                    self::STATUS_ERROR,
                    'Reverb conversations HTTP '.$response->status().($detail !== '' ? ': '.$detail : ''),
                    'reverb'
                );
            }

            $json = $response->json() ?? [];
            $list = $json['conversations'] ?? null;
            if (! is_array($list)) {
                return $this->makeResult(0, self::STATUS_ERROR, 'Reverb returned an unrecognised conversations payload.', 'reverb');
            }

            $count += count($list);
            $next = $json['_links']['next']['href'] ?? null;
            $url = is_string($next) && trim($next) !== '' ? trim($next) : null;
        }

        return $this->makeResult($count, self::STATUS_OK, null, 'reverb:unread');
    }

    /**
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function fetchTemu(TemuApiService $api, string $label): array
    {
        if (! $api->isConfigured()) {
            return $this->makeResult(0, self::STATUS_ERROR, 'Temu credentials are missing.', $label);
        }

        $types = [
            'bg.gomall.aftersales.chat.unread.get',
            'bg.aftersales.unread.msg.get',
            'bg.gomall.cs.unread.count.get',
        ];
        foreach ($types as $type) {
            $resp = $api->callOpenApi($type, [], 12);
            if (empty($resp['success'])) {
                continue;
            }
            $result = $resp['result'] ?? [];
            $count = is_array($result)
                ? ($result['unreadCount'] ?? $result['unread_count'] ?? $result['count'] ?? $result['total'] ?? null)
                : (is_numeric($result) ? $result : null);
            if (is_numeric($count)) {
                return $this->makeResult((int) $count, self::STATUS_OK, null, $label);
            }
        }

        return $this->impossible($label);
    }

    /**
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function impossible(?string $source, ?string $detail = null): array
    {
        $detail = $detail !== null ? trim($detail) : '';
        $note = self::NOTE_IMPOSSIBLE;
        // Keep the marketplace's real answer visible so a bad token / wrong
        // endpoint is not silently hidden behind "No possible API".
        if ($detail !== '' && strcasecmp($detail, self::NOTE_IMPOSSIBLE) !== 0) {
            $note .= ' — last response: '.$detail;
        }

        return $this->makeResult(0, self::STATUS_UNSUPPORTED, $note, $source);
    }

    /**
     * @return array{pending_count: int, fetch_status: string, fetch_note: ?string, source: ?string}
     */
    protected function makeResult(int $count, string $status, ?string $note, ?string $source): array
    {
        $note = $note !== null ? mb_substr(trim($note), 0, 500) : null;

        return [
            'pending_count' => max(0, $count),
            'fetch_status' => $status,
            'fetch_note' => $note !== '' ? $note : null,
            'source' => $source,
        ];
    }

    public function ensureSchema(): void
    {
        if (! Schema::hasTable('cc_messages_pending')) {
            Schema::create('cc_messages_pending', function ($table) {
                $table->id();
                $table->unsignedBigInteger('channel_id')->unique();
                $table->unsignedInteger('pending_count')->default(0);
                $table->unsignedInteger('manual_count')->nullable();
                $table->timestamp('manual_updated_at')->nullable();
                $table->string('messages_link', 2048)->nullable();
                $table->string('fetch_status', 32)->nullable();
                $table->string('fetch_note', 512)->nullable();
                $table->string('source', 64)->nullable();
                $table->timestamp('last_fetched_at')->nullable();
                $table->unsignedBigInteger('updated_by_user_id')->nullable();
                $table->string('updated_by_name', 191)->nullable();
                $table->timestamps();
            });

            return;
        }

        $adds = [];
        if (! Schema::hasColumn('cc_messages_pending', 'fetch_status')) {
            $adds[] = 'fetch_status';
        }
        if (! Schema::hasColumn('cc_messages_pending', 'fetch_note')) {
            $adds[] = 'fetch_note';
        }
        if (! Schema::hasColumn('cc_messages_pending', 'source')) {
            $adds[] = 'source';
        }
        if (! Schema::hasColumn('cc_messages_pending', 'last_fetched_at')) {
            $adds[] = 'last_fetched_at';
        }
        if (! Schema::hasColumn('cc_messages_pending', 'manual_count')) {
            $adds[] = 'manual_count';
        }
        if ($adds === []) {
            return;
        }

        Schema::table('cc_messages_pending', function ($table) use ($adds) {
            if (in_array('manual_count', $adds, true)) {
                $table->unsignedInteger('manual_count')->nullable();
                $table->timestamp('manual_updated_at')->nullable();
            }
            if (in_array('fetch_status', $adds, true)) {
                $table->string('fetch_status', 32)->nullable()->after('messages_link');
            }
            if (in_array('fetch_note', $adds, true)) {
                $table->string('fetch_note', 512)->nullable();
            }
            if (in_array('source', $adds, true)) {
                $table->string('source', 64)->nullable();
            }
            if (in_array('last_fetched_at', $adds, true)) {
                $table->timestamp('last_fetched_at')->nullable();
            }
        });
    }
}
