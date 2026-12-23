<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * FLUF developer API (https://fluf.io/developers/docs). One bearer token (fluf_pat_...) per seller account.
 * Reads are free on every plan; shipping an order needs a plan with write access.
 */
class FlufApiService
{
    private string $baseUrl;

    private string $token;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) (config('fluf.api.base_url') ?: 'https://fluf.io/wp-json/fc/api/v1'), '/');
        $this->token = trim((string) (config('fluf.api.token') ?? ''));
    }

    public function isConfigured(): bool
    {
        return $this->token !== '';
    }

    /**
     * Every order sold since a date, newest first, page after page.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function orders(?string $since = null, ?string $until = null, ?string $channel = null, ?string $status = null): \Generator
    {
        $page = 1;
        do {
            $query = ['per_page' => 50, 'page' => $page];
            foreach (['since' => $since, 'until' => $until, 'channel' => $channel, 'status' => $status] as $key => $value) {
                if ($value !== null && trim($value) !== '') {
                    $query[$key] = trim($value);
                }
            }
            $data = $this->request('GET', '/orders', $query);
            foreach ((array) ($data['orders'] ?? []) as $order) {
                if (is_array($order)) {
                    yield $order;
                }
            }
            $more = (bool) ($data['has_more'] ?? false);
            $page++;
        } while ($more && $page <= 400);
    }

    /**
     * Mark an order shipped on FLUF (FLUF tells the marketplace where it accepts a dispatch).
     *
     * @return array<string, mixed>
     */
    public function ship(string $channel, string $orderId, ?string $tracking = null, ?string $carrier = null): array
    {
        $body = array_filter([
            'tracking_number' => $tracking !== null ? trim($tracking) : null,
            'carrier' => $carrier !== null ? trim($carrier) : null,
        ], static fn ($v) => $v !== null && $v !== '');

        return $this->request('POST', '/orders/'.rawurlencode($channel).'/'.rawurlencode($orderId).'/ship', $body);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, array $payload = [], int $attempt = 1): array
    {
        if (! $this->isConfigured()) {
            throw new \RuntimeException('FLUF API token is not configured. Add FLUF_API_TOKEN=<fluf_pat_...> to .env, then run `php artisan config:clear`.');
        }

        $http = Http::withToken($this->token)->acceptJson()->timeout(45);
        $url = $this->baseUrl.$path;
        $response = $method === 'GET' ? $http->get($url, $payload) : $http->asJson()->post($url, $payload);
        $json = $response->json();

        if ($response->status() === 429 && $attempt <= 4) {
            $wait = (int) (is_array($json) ? ($json['retry_after'] ?? 0) : 0);
            if ($wait <= 0) {
                $wait = (int) ($response->header('Retry-After') ?: 5);
            }
            sleep(max(1, min(65, $wait)));

            return $this->request($method, $path, $payload, $attempt + 1);
        }

        if (! $response->successful() || ! is_array($json)) {
            $code = is_array($json) ? (string) ($json['code'] ?? '') : '';
            $message = is_array($json) ? (string) ($json['message'] ?? '') : '';
            Log::warning('FLUF API call failed', ['path' => $path, 'status' => $response->status(), 'code' => $code, 'message' => $message]);
            throw new \RuntimeException('FLUF API '.$path.' failed (HTTP '.$response->status().($code !== '' ? ' '.$code : '').')'.($message !== '' ? ': '.$message : ''));
        }

        return $json;
    }
}
