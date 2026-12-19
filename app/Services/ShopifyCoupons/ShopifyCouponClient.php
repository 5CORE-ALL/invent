<?php

namespace App\Services\ShopifyCoupons;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Admin GraphQL client for ONE Shopify store (one account). Pinned API version, bounded retries.
 *
 * Retry rules (why they are safe):
 *  - HTTP 429 / GraphQL THROTTLED: Shopify did not run the request, so reads AND writes are retried (wait from the
 *    reported cost bucket or Retry-After, else exponential backoff).
 *  - 5xx and timeouts: reads are retried; a write is NOT retried because it may already have been applied. Such a
 *    write fails with kind=timeout/api_error and the caller reconciles by reading before it ever claims success.
 *  - 401/403/ACCESS_DENIED are never retried and are reported as invalid credentials / missing scope.
 * The access token is only ever sent in the header; it is never logged or put in an exception message.
 */
class ShopifyCouponClient
{
    /** @var (callable(int): void)|null microsecond sleeper, replaced in tests */
    private static $sleeper = null;

    /** API version Shopify reported on the last response (differs from the pinned one when Shopify fell forward). */
    public ?string $lastServedVersion = null;

    public function __construct(
        public readonly string $account,
        private readonly string $domain,
        private readonly string $token,
        private readonly string $version = '',
    ) {
    }

    public static function useSleeper(?callable $sleeper): void
    {
        self::$sleeper = $sleeper;
    }

    public function domain(): string
    {
        return $this->domain;
    }

    public function apiVersion(): string
    {
        return $this->version !== '' ? $this->version : (string) config('shopify_coupons.api_version');
    }

    public function endpoint(): string
    {
        return 'https://'.$this->domain.'/admin/api/'.$this->apiVersion().'/graphql.json';
    }

    /**
     * @param  array<string, mixed>  $vars
     * @return array<string, mixed> GraphQL `data`
     */
    public function query(string $gql, array $vars = []): array
    {
        return $this->post($gql, $vars, false);
    }

    /**
     * @param  array<string, mixed>  $vars
     * @return array<string, mixed> GraphQL `data`
     */
    public function mutate(string $gql, array $vars = []): array
    {
        ShopifyCouponWriteGuard::assertAllowed($this->account, $vars);   // refuses locally, before any request exists

        return $this->post($gql, $vars, true);
    }

    private function sleepMs(int $ms): void
    {
        $ms = max(0, $ms);
        if (self::$sleeper) {
            (self::$sleeper)($ms * 1000);

            return;
        }
        usleep($ms * 1000);
    }

    private function backoffMs(int $attempt): int
    {
        $base = (int) config('shopify_coupons.retry_base_ms', 1000);
        $max = (int) config('shopify_coupons.retry_max_ms', 15000);

        return min($max, $base * (2 ** $attempt));
    }

    /** @param  array<string, mixed>  $vars */
    private function post(string $gql, array $vars, bool $write): array
    {
        $max = max(1, (int) config('shopify_coupons.retry_times', 4));

        for ($attempt = 0; $attempt < $max; $attempt++) {
            $last = $attempt === $max - 1;
            try {
                $res = Http::withHeaders(['X-Shopify-Access-Token' => $this->token, 'Content-Type' => 'application/json'])
                    ->timeout((int) config('shopify_coupons.http_timeout', 40))
                    ->connectTimeout((int) config('shopify_coupons.connect_timeout', 15))
                    ->post($this->endpoint(), ['query' => $gql, 'variables' => (object) $vars]);
            } catch (ConnectionException $e) {
                if (! $write && ! $last) {
                    $this->sleepMs($this->backoffMs($attempt));

                    continue;
                }
                Log::warning('ShopifyCoupons: connection/timeout', ['account' => $this->account, 'write' => $write]);
                throw new ShopifyCouponException(
                    ShopifyCouponException::TIMEOUT,
                    'Shopify did not answer in time ('.$this->account.')'
                    .($write ? '. The change may or may not have been applied, nothing is reported as done until it is read back.' : '.')
                );
            }

            $this->lastServedVersion = $res->header('X-Shopify-API-Version') ?: $this->lastServedVersion;
            $status = $res->status();

            if ($status === 401) {
                throw new ShopifyCouponException(
                    ShopifyCouponException::INVALID_CREDENTIALS,
                    'Shopify rejected the '.$this->account.' access token (HTTP 401). The token is invalid, revoked or for another store.'
                );
            }
            if ($status === 403) {
                throw new ShopifyCouponException(
                    ShopifyCouponException::INVALID_CREDENTIALS,
                    'Shopify refused the '.$this->account.' request (HTTP 403): the token has no access to this store or the store is locked.'
                );
            }
            if ($status === 404) {
                throw new ShopifyCouponException(
                    ShopifyCouponException::INVALID_CREDENTIALS,
                    'Shopify store "'.$this->domain.'" was not found (HTTP 404). Check the '.$this->account.' domain setting.'
                );
            }
            if ($status === 429) {
                if (! $last) {
                    $retryAfter = $res->header('Retry-After');
                    $this->sleepMs(is_numeric($retryAfter) ? (int) ((float) $retryAfter * 1000) : $this->backoffMs($attempt));

                    continue;
                }
                throw new ShopifyCouponException(ShopifyCouponException::THROTTLED, 'Shopify is rate limiting ('.$this->account.'), try again in a minute.');
            }
            if ($status >= 500) {
                if (! $write && ! $last) {
                    $this->sleepMs($this->backoffMs($attempt));

                    continue;
                }
                throw new ShopifyCouponException(
                    ShopifyCouponException::API_ERROR,
                    'Shopify error HTTP '.$status.' ('.$this->account.')'
                    .($write ? '. The change may or may not have been applied, nothing is reported as done until it is read back.' : '.')
                );
            }
            if (! $res->successful()) {
                throw new ShopifyCouponException(ShopifyCouponException::API_ERROR, 'Shopify HTTP '.$status.' ('.$this->account.'): '.mb_substr((string) $res->body(), 0, 200));
            }

            $json = $res->json();
            if (! is_array($json)) {
                throw new ShopifyCouponException(ShopifyCouponException::API_ERROR, 'Shopify returned a non-JSON answer ('.$this->account.').');
            }

            $errors = (array) ($json['errors'] ?? []);
            if ($errors !== []) {
                if ($this->isThrottled($errors)) {
                    if (! $last) {
                        $this->sleepMs($this->throttleWaitMs($json, $attempt));

                        continue;
                    }
                    throw new ShopifyCouponException(ShopifyCouponException::THROTTLED, 'Shopify is rate limiting ('.$this->account.'), try again in a minute.');
                }
                $this->throwForErrors($errors, $write);
            }

            return (array) ($json['data'] ?? []);
        }

        throw new ShopifyCouponException(ShopifyCouponException::THROTTLED, 'Shopify is rate limiting ('.$this->account.'), try again in a minute.');
    }

    /** @param  array<int|string, mixed>  $errors */
    private function isThrottled(array $errors): bool
    {
        foreach ($errors as $e) {
            if (strtoupper((string) data_get($e, 'extensions.code')) === 'THROTTLED') {
                return true;
            }
        }

        return false;
    }

    /** @param  array<string, mixed>  $json */
    private function throttleWaitMs(array $json, int $attempt): int
    {
        $requested = (float) data_get($json, 'extensions.cost.requestedQueryCost', 0);
        $available = (float) data_get($json, 'extensions.cost.throttleStatus.currentlyAvailable', 0);
        $rate = (float) data_get($json, 'extensions.cost.throttleStatus.restoreRate', 0);
        if ($requested > 0 && $rate > 0 && $requested > $available) {
            return (int) min((int) config('shopify_coupons.retry_max_ms', 15000), ceil(($requested - $available) / $rate) * 1000 + 250);
        }

        return $this->backoffMs($attempt);
    }

    /** @param  array<int|string, mixed>  $errors */
    private function throwForErrors(array $errors, bool $write): never
    {
        $denied = [];
        $messages = [];
        foreach ($errors as $e) {
            $msg = (string) ($e['message'] ?? 'unknown error');
            $messages[] = $msg;
            if (strtoupper((string) data_get($e, 'extensions.code')) === 'ACCESS_DENIED' || stripos($msg, 'access denied') !== false) {
                if (preg_match_all('/`([a-z_]+)`\s+access scope/i', $msg, $m) && $m[1] !== []) {
                    foreach ($m[1] as $scope) {
                        $denied[] = strtolower($scope);
                    }
                } elseif (! empty($e['extensions']['requiredAccess'])) {
                    foreach (preg_split('/[\s,]+/', (string) $e['extensions']['requiredAccess']) ?: [] as $scope) {
                        if (preg_match('/^(read|write)_[a-z_]+$/', $scope)) {
                            $denied[] = $scope;
                        }
                    }
                } else {
                    $denied[] = $write ? 'write_discounts' : 'read_discounts';
                }
            }
        }
        if ($denied !== []) {
            throw ShopifyCouponException::missingScope($denied, $this->account);
        }

        throw new ShopifyCouponException(
            ShopifyCouponException::API_ERROR,
            'Shopify ('.$this->account.'): '.mb_substr(implode(' | ', $messages), 0, 300)
        );
    }
}
