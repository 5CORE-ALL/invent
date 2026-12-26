<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * CJ Dropshipping Open API client (read side: orders; more endpoints can be added later).
 *
 * The API key is exchanged for an access token (valid ~180 days). CJ only allows a new token every
 * 5 minutes, so the token is cached and refreshed with the refresh token before it expires.
 * Rate limit: 3 requests per second.
 */
class CjDropshippingApiService
{
    private const TOKEN_CACHE_KEY = 'cjdropshipping:token:v1';

    private string $baseUrl;

    private string $apiKey;

    private string $supplierToken;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) (config('services.cjdropshipping.base_url') ?: 'https://developers.cjdropshipping.com/api2.0/v1'), '/');
        $this->apiKey = trim((string) (config('services.cjdropshipping.api_key') ?? ''));
        $this->supplierToken = trim((string) (config('services.cjdropshipping.supplier_token') ?? ''));
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    public function isSupplierConfigured(): bool
    {
        return $this->supplierToken !== '';
    }

    /**
     * One page of supplier self-shipping orders (自发货).
     *
     * @param  array<string, mixed>  $filters
     * @return array{total: int, list: list<array<string, mixed>>}
     */
    public function listSelfShippingOrders(int $page = 1, int $pageSize = 100, array $filters = []): array
    {
        return $this->supplierOrderPage('/supplierOrder/querySelfOrderPage', $page, $pageSize, $filters);
    }

    /**
     * One page of supplier dropshipping orders (代发货).
     *
     * @param  array<string, mixed>  $filters
     * @return array{total: int, list: list<array<string, mixed>>}
     */
    public function listDropshippingOrders(int $page = 1, int $pageSize = 100, array $filters = []): array
    {
        return $this->supplierOrderPage('/supplierOrder/queryDropOrderPage', $page, $pageSize, $filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{total: int, list: list<array<string, mixed>>}
     */
    private function supplierOrderPage(string $path, int $page, int $pageSize, array $filters): array
    {
        $body = array_merge($filters, [
            'pageNum' => max(1, $page),
            'pageSize' => min(500, max(1, $pageSize)),
        ]);
        $data = $this->supplierPost($path, $body);

        return [
            'total' => (int) ($data['totalRecords'] ?? 0),
            'list' => is_array($data['content'] ?? null) ? array_values($data['content']) : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function supplierPost(string $path, array $payload, int $attempt = 1): array
    {
        if (! $this->isSupplierConfigured()) {
            throw new \RuntimeException(
                'CJ supplier API token is not configured. Add CJDROPSHIPPING_SUPPLIER_TOKEN=<token> to .env, then run `php artisan config:clear`. The buyer key cannot read these sales.'
            );
        }

        $response = Http::withHeaders(['CJ-Access-Token' => $this->supplierToken])
            ->acceptJson()
            ->timeout(40)
            ->post($this->baseUrl.$path, $payload);
        $json = $response->json();
        $code = is_array($json) ? (int) ($json['code'] ?? 0) : 0;

        if (($response->status() === 429 || $code === 1600200) && $attempt < 4) {
            usleep(1200000 * $attempt);

            return $this->supplierPost($path, $payload, $attempt + 1);
        }

        if (! $response->successful() || ! is_array($json) || (empty($json['result']) && empty($json['success']))) {
            $message = is_array($json) ? (string) ($json['message'] ?? '') : '';
            throw new \RuntimeException('CJ supplier API '.$path.' failed: '.($message !== '' ? $message : 'HTTP '.$response->status()));
        }

        $data = $json['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * One page of the orders of the connected CJ account (newest first).
     *
     * @return array{total: int, list: list<array<string, mixed>>}
     */
    public function listOrders(int $page = 1, int $pageSize = 200, ?string $status = null): array
    {
        $query = ['pageNum' => max(1, $page), 'pageSize' => min(200, max(1, $pageSize))];
        if ($status !== null && $status !== '') {
            $query['status'] = $status;
        }

        $data = $this->get('/shopping/order/list', $query);

        return [
            'total' => (int) ($data['total'] ?? 0),
            'list' => is_array($data['list'] ?? null) ? array_values($data['list']) : [],
        ];
    }

    /**
     * "My Products" of the CJ account (products added to it).
     *
     * @return array{total: int, list: list<array<string, mixed>>}
     */
    public function myProducts(int $page = 1, int $pageSize = 50): array
    {
        $data = $this->get('/product/myProduct/query', ['pageNum' => max(1, $page), 'pageSize' => min(100, max(1, $pageSize))]);

        return [
            'total' => (int) ($data['totalRecords'] ?? 0),
            'list' => is_array($data['content'] ?? null) ? array_values($data['content']) : [],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function variants(string $pid): array
    {
        $data = $this->get('/product/variant/query', ['pid' => $pid]);

        return array_values(array_filter($data, 'is_array'));
    }

    /**
     * Stock of one variant by warehouse.
     *
     * @return list<array<string, mixed>>
     */
    public function stockByVid(string $vid): array
    {
        $data = $this->get('/product/stock/queryByVid', ['vid' => $vid]);

        return array_values(array_filter($data, 'is_array'));
    }

    /** @return array<string, mixed> */
    public function account(): array
    {
        return $this->get('/setting/get');
    }

    /** @return array<string, mixed> */
    public function balance(): array
    {
        return $this->get('/shopping/pay/getBalance');
    }

    /** @return list<array<string, mixed>> */
    public function shops(): array
    {
        $data = $this->get('/shop/getShops', ['pageNum' => 1, 'pageSize' => 50]);

        return array_values(array_filter($data, 'is_array'));
    }

    /** @return array<string, mixed> */
    public function orderDetail(string $orderId): array
    {
        return $this->get('/shopping/order/getOrderDetail', ['orderId' => $orderId]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, $query);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, array $payload, bool $retriedAuth = false, int $attempt = 1): array
    {
        $token = $this->accessToken();

        $http = Http::withHeaders(['CJ-Access-Token' => $token])->acceptJson()->timeout(40);
        $url = $this->baseUrl.$path;
        $response = $method === 'GET' ? $http->get($url, $payload) : $http->post($url, $payload);

        $json = $response->json();
        $code = is_array($json) ? (int) ($json['code'] ?? 0) : 0;

        // Token rejected: drop it once and retry with a fresh one.
        if (($response->status() === 401 || $code === 1600001 || $code === 1600003) && ! $retriedAuth) {
            Cache::forget(self::TOKEN_CACHE_KEY);

            return $this->request($method, $path, $payload, true, $attempt);
        }

        // Rate limit (3 requests per second): wait and retry a few times.
        if (($response->status() === 429 || $code === 1600200) && $attempt < 4) {
            usleep(1200000 * $attempt);

            return $this->request($method, $path, $payload, $retriedAuth, $attempt + 1);
        }

        // Most endpoints answer {result: true}; a few (shops, inventory by product) answer {success: true}.
        if (! $response->successful() || ! is_array($json) || (empty($json['result']) && empty($json['success']))) {
            $message = is_array($json) ? (string) ($json['message'] ?? '') : '';
            throw new \RuntimeException('CJ Dropshipping API '.$path.' failed: '.($message !== '' ? $message : 'HTTP '.$response->status()));
        }

        $data = $json['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    private function accessToken(): string
    {
        if (! $this->isConfigured()) {
            throw new \RuntimeException(
                'CJ Dropshipping API key is not configured. Add CJDROPSHIPPING_API_KEY=<key> to .env, then run `php artisan config:clear`.'
            );
        }

        $cached = Cache::get(self::TOKEN_CACHE_KEY);
        if (is_array($cached) && ! empty($cached['access_token']) && ($cached['access_expires'] ?? 0) > time() + 86400) {
            return (string) $cached['access_token'];
        }

        // Expired or near expiry: refresh with the refresh token when it is still valid.
        if (is_array($cached) && ! empty($cached['refresh_token']) && ($cached['refresh_expires'] ?? 0) > time() + 3600) {
            $tokens = $this->tokenCall('/authentication/refreshAccessToken', ['refreshToken' => $cached['refresh_token']], false);
            if ($tokens !== null) {
                return $this->storeTokens($tokens);
            }
        }

        $tokens = $this->tokenCall('/authentication/getAccessToken', ['apiKey' => $this->apiKey], true);

        return $this->storeTokens($tokens);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function tokenCall(string $path, array $payload, bool $throw): ?array
    {
        $response = Http::acceptJson()->timeout(30)->post($this->baseUrl.$path, $payload);
        $json = $response->json();
        if ($response->successful() && is_array($json) && ! empty($json['result']) && ! empty($json['data']['accessToken'])) {
            return $json['data'];
        }

        $message = is_array($json) ? (string) ($json['message'] ?? '') : 'HTTP '.$response->status();
        Log::warning('CJ Dropshipping token call failed', ['path' => $path, 'message' => $message]);
        if ($throw) {
            throw new \RuntimeException('CJ Dropshipping login failed: '.$message);
        }

        return null;
    }

    /** @param  array<string, mixed>  $data */
    private function storeTokens(array $data): string
    {
        $access = (string) $data['accessToken'];
        $accessExpires = strtotime((string) ($data['accessTokenExpiryDate'] ?? '')) ?: (time() + 14 * 86400);
        $refreshExpires = strtotime((string) ($data['refreshTokenExpiryDate'] ?? '')) ?: (time() + 170 * 86400);

        Cache::forever(self::TOKEN_CACHE_KEY, [
            'access_token' => $access,
            'access_expires' => $accessExpires,
            'refresh_token' => (string) ($data['refreshToken'] ?? ''),
            'refresh_expires' => $refreshExpires,
        ]);

        return $access;
    }
}
