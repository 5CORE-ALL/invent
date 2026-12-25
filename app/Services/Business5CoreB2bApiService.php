<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Business 5 Core (B2B) Laravel store sync API (docs/sync-api.md).
 * Auth: X-Api-Key
 */
class Business5CoreB2bApiService
{
    public function baseUrl(): string
    {
        return rtrim((string) config('services.b5cb2b.url'), '/');
    }

    public function apiKey(): string
    {
        return trim((string) config('services.b5cb2b.api_key'));
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl() !== '' && $this->apiKey() !== '';
    }

    public function timeout(): int
    {
        $timeout = (int) config('services.b5cb2b.timeout', 30);

        return $timeout > 0 ? $timeout : 30;
    }

    /**
     * @return array<string, mixed>
     */
    public function ping(): array
    {
        return $this->get('/api');
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function fetchListings(int $page = 1, int $perPage = 100, array $query = []): array
    {
        return $this->get('/api/listings', array_merge($query, [
            'page' => max(1, $page),
            'perPage' => min(500, max(1, $perPage)),
        ]));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    public function fetchAllListings(array $query = [], ?callable $onPage = null): array
    {
        return $this->paginate('/api/listings', $query, $onPage);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function fetchInventory(int $page = 1, int $perPage = 100, array $query = []): array
    {
        return $this->get('/api/inventory', array_merge($query, [
            'page' => max(1, $page),
            'perPage' => min(200, max(1, $perPage)),
        ]));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchAllInventoryRows(array $query = []): array
    {
        return $this->paginate('/api/inventory', $query, null, 100, 200);
    }

    /**
     * @param  list<array{sku?: string, id?: int, qty: int, in_stock?: bool, manage_stock?: bool}>  $items
     * @return array<string, mixed>
     */
    public function pushInventory(array $items): array
    {
        if (count($items) === 1) {
            return $this->send('POST', '/api/inventory', [], $items[0]);
        }

        return $this->send('POST', '/api/inventory', [], ['items' => array_values($items)]);
    }

    /**
     * SKU and carton quantity already stored on the website.
     * Null when that endpoint is not deployed yet.
     *
     * @return list<array<string, mixed>>|null
     */
    public function fetchCartonQuantityRows(): ?array
    {
        try {
            return $this->paginate('/api/listings/carton-qty', [], null, 500, 500);
        } catch (RuntimeException $e) {
            if (str_contains($e->getMessage(), 'HTTP 404')) {
                return null;
            }

            throw $e;
        }
    }

    /**
     * Copy carton quantities onto store products matched by SKU.
     *
     * @param  list<array{sku: string, carton_qty: int|null}>  $items
     * @return array<string, mixed>
     */
    public function fetchVolumePricing(array $query = []): array
    {
        if (!empty($query['sku']) || !empty($query['id'])) {
            $json = $this->get('/api/volume-pricing', $query);

            return is_array($json['data'] ?? null) ? $json['data'] : $json;
        }

        return $this->paginate('/api/volume-pricing', $query, null, 50, 100);
    }

    public function saveVolumePricing(array $payload): array
    {
        if (!empty($payload['items']) && is_array($payload['items'])) {
            return $this->send('POST', '/api/volume-pricing', [], $payload, 5, 65, 120);
        }

        if (!empty($payload['id']) && empty($payload['sku'])) {
            return $this->send('PUT', '/api/volume-pricing/'.$payload['id'], [], $payload);
        }

        return $this->send('POST', '/api/volume-pricing', [], $payload);
    }

    public function fetchVolumeBundles(): array
    {
        $json = $this->get('/api/volume-pricing/bundles');

        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    public function saveVolumeBundle(array $payload): array
    {
        if (!empty($payload['id'])) {
            return $this->send('PUT', '/api/volume-pricing/bundles/'.$payload['id'], [], $payload);
        }

        return $this->send('POST', '/api/volume-pricing/bundles', [], $payload);
    }

    public function fetchCoupons(array $query = []): array
    {
        return $this->paginate('/api/coupons', $query, null, 50, 100);
    }

    public function saveCoupon(array $payload): array
    {
        if (!empty($payload['id'])) {
            return $this->send('PUT', '/api/coupons/'.$payload['id'], [], $payload);
        }

        return $this->send('POST', '/api/coupons', [], $payload);
    }

    /**
     * Partial listing update. Used for the product-page coupon box in short_description.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function saveListing(array $payload): array
    {
        return $this->send('POST', '/api/listings', [], $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchCoupon(int $id): array
    {
        $json = $this->get('/api/coupons/'.$id);

        return is_array($json['data'] ?? null) ? $json['data'] : $json;
    }

    public function deleteCoupon(int $id): array
    {
        return $this->send('DELETE', '/api/coupons/'.$id, [], null);
    }

    /**
     * Copy carton quantities onto store products matched by SKU.
     *
     * @param  list<array{sku: string, carton_qty: int|null}>  $items
     * @return array<string, mixed>
     */
    public function pushCartonQuantities(array $items): array
    {
        $items = array_values($items);

        if ($items === []) {
            return ['updated' => 0, 'failed' => 0, 'results' => []];
        }

        if (count($items) === 1) {
            $result = $this->send('POST', '/api/listings', [], $items[0]);

            return [
                'updated' => ($result['status'] ?? '') === 'updated' ? 1 : 0,
                'failed' => ($result['status'] ?? '') === 'updated' ? 0 : 1,
                'results' => [$result],
            ];
        }

        return $this->send('POST', '/api/listings', [], ['items' => $items], 5, 65, 120);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function fetchOrders(int $page = 1, int $perPage = 50, array $query = []): array
    {
        return $this->get('/api/orders', array_merge($query, [
            'page' => max(1, $page),
            'perPage' => min(200, max(1, $perPage)),
        ]));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    public function fetchAllOrders(array $query = [], ?callable $onPage = null): array
    {
        return $this->paginate('/api/orders', $query, $onPage, 50, 200);
    }

    /**
     * Every page of /api/orders, with PROOF that nothing is missing (used where a silent truncation would be dangerous:
     * the coupon sales refresh). paginate() trusts "no meta" as "last page"; this one does not:
     *  - the page's data must be a list;
     *  - every page must carry meta.last_page (a page without it is an error, however short: it could be a silently capped page size);
     *  - when meta.total is present the number of rows collected must equal it;
     *  - a hard page cap stops a server that keeps answering.
     * Any problem throws, so a caller can never mistake a partial read for a complete one.
     *
     * @param  array<string, mixed>  $query
     * @return array{orders: list<array<string, mixed>>, pages: int, total: ?int}
     */
    public function fetchAllOrdersComplete(array $query = [], int $perPage = 50, int $maxPages = 400): array
    {
        $perPage = min(200, max(1, $perPage));
        $orders = [];
        $page = 1;
        $lastPage = 1;
        $total = null;
        do {
            $payload = $this->get('/api/orders', array_merge($query, ['page' => $page, 'perPage' => $perPage]));
            if (! is_array($payload['data'] ?? null)) {
                throw new RuntimeException('Business 5 Core B2B API orders page '.$page.' has no data list.');
            }
            $data = $payload['data'];
            foreach ($data as $row) {
                if (is_array($row)) {
                    $orders[] = $row;
                }
            }
            $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
            if (isset($meta['last_page']) && is_numeric($meta['last_page'])) {
                $lastPage = max(1, (int) $meta['last_page']);
            } else {
                // No metadata: a short page could be the end OR an API that silently caps its page size. Not provable, so not accepted.
                throw new RuntimeException('Business 5 Core B2B API orders page '.$page.' has no pagination metadata (meta.last_page); the read cannot be proven complete.');
            }
            if (isset($meta['total']) && is_numeric($meta['total'])) {
                $total = (int) $meta['total'];
            }
            $page++;
            if ($page > $maxPages) {
                throw new RuntimeException('Business 5 Core B2B API orders: more than '.$maxPages.' pages, stopped.');
            }
        } while ($page <= $lastPage);

        if ($total !== null && count($orders) !== $total) {
            throw new RuntimeException('Business 5 Core B2B API orders: read '.count($orders).' order(s) but the API reports '.$total.'; the read is incomplete.');
        }

        return ['orders' => $orders, 'pages' => $page - 1, 'total' => $total];
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchOrder(int $id): array
    {
        $json = $this->get('/api/orders/'.$id);

        return is_array($json['data'] ?? null) ? $json['data'] : $json;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateOrder(int $id, array $payload): array
    {
        return $this->send('PATCH', '/api/orders/'.$id, [], $payload);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    protected function paginate(string $path, array $query, ?callable $onPage, int $perPage = 100, int $maxPerPage = 500): array
    {
        $items = [];
        $page = 1;
        $lastPage = 1;
        do {
            $payload = $this->get($path, array_merge($query, [
                'page' => $page,
                'perPage' => min($maxPerPage, max(1, $perPage)),
            ]));
            $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
            foreach ($data as $row) {
                if (is_array($row)) {
                    $items[] = $row;
                }
            }
            $lastPage = (int) ($payload['meta']['last_page'] ?? $page);
            if ($onPage) {
                $onPage($page, $lastPage, count($data), $payload);
            }
            $page++;
        } while ($page <= $lastPage);

        return $items;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        return $this->send('GET', $path, $query, null);
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    public function send(string $method, string $path, array $query = [], ?array $body = null, int $maxAttempts = 5, int $maxRetryWait = 65, ?int $timeout = null): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('BUSINESS5CORE_B2B_API_URL and BUSINESS5CORE_B2B_API_KEY must be set.');
        }

        $timeout = $timeout ?? $this->timeout();
        $url = $this->baseUrl().'/'.ltrim($path, '/');
        $pending = Http::withoutVerifying()
            ->timeout(max(1, $timeout))
            ->acceptJson()
            ->withHeaders([
                'Accept' => 'application/json',
                'X-Api-Key' => $this->apiKey(),
            ]);

        $method = strtoupper($method);
        $maxAttempts = max(1, $maxAttempts);
        for ($attempt = 1; ; $attempt++) {
            $response = match ($method) {
                'GET' => $pending->get($url, $query),
                'POST' => $pending->post($url, $body ?? []),
                'PATCH' => $pending->patch($url, $body ?? []),
                'DELETE' => $pending->delete($url, $body ?? []),
                default => $pending->put($url, $body ?? []),
            };
            if ($response->status() !== 429 || $attempt >= $maxAttempts) {
                break;
            }
            $retryAfter = (int) $response->header('Retry-After');
            $wait = $retryAfter > 0 ? min($retryAfter, $maxRetryWait) : min(5 * $attempt, $maxRetryWait);
            Log::info('B5C B2B API rate limited, retrying', ['url' => $url, 'attempt' => $attempt, 'wait_s' => $wait]);
            @set_time_limit($wait + $this->timeout() + 60);
            sleep($wait);
        }

        if (! $response->successful()) {
            $json = $response->json();
            $message = is_array($json) ? trim((string) ($json['message'] ?? '')) : '';
            Log::warning('B5C B2B API failed', [
                'method' => $method,
                'url' => $url,
                'status' => $response->status(),
            ]);
            throw new RuntimeException(
                'Business 5 Core B2B API failed (HTTP '.$response->status().')'
                .($message !== '' ? ': '.$message : '.')
            );
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }
}
