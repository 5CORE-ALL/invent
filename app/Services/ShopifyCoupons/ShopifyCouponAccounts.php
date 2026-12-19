<?php

namespace App\Services\ShopifyCoupons;

use App\Services\ShopifyPlsTokenService;

/**
 * The three Shopify stores a coupon can live in. Credentials are resolved per account from that account's OWN config
 * block only, never from another store's. Secrets are never logged or returned.
 */
class ShopifyCouponAccounts
{
    public const B2C = 'shopify_b2c';
    public const PLS = 'pls';
    public const B5C = 'b5c';

    private const LABELS = [
        self::B2C => 'Shopify B2C',
        self::PLS => 'Shopify PLS',
        self::B5C => 'Shopify B5C',
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::LABELS);
    }

    /**
     * Accounts that are part of THIS deployment (config shopify_coupons.deployed_accounts, default B2C + PLS). Only these are
     * scheduled, can be switched on, and may be written to. B5C is a known account (for its page and its own guards) but is
     * not deployed until it is added here on purpose.
     *
     * @return list<string>
     */
    public static function deployed(): array
    {
        $cfg = config('shopify_coupons.deployed_accounts', [self::B2C, self::PLS]);
        $cfg = is_array($cfg) ? $cfg : array_map('trim', explode(',', (string) $cfg));

        return array_values(array_filter(array_map('strval', $cfg), fn ($a) => self::isValid($a)));
    }

    public static function isDeployed(string $account): bool
    {
        return in_array($account, self::deployed(), true);
    }

    public static function isValid(string $account): bool
    {
        return isset(self::LABELS[$account]);
    }

    public static function label(string $account): string
    {
        return self::LABELS[$account] ?? $account;
    }

    public static function assertValid(string $account): void
    {
        if (! self::isValid($account)) {
            throw new ShopifyCouponException(
                ShopifyCouponException::INVALID_INPUT,
                'Unknown Shopify account "'.$account.'". Use one of: '.implode(', ', self::keys()).'.'
            );
        }
    }

    /** Env variable names for the account (for error messages only). */
    private static function envHint(string $account): string
    {
        return match ($account) {
            self::B2C => 'SHOPIFY_STORE_URL + SHOPIFY_ACCESS_TOKEN',
            self::PLS => 'PROLIGHTSOUNDS_SHOPIFY_DOMAIN + PROLIGHTSOUNDS_SHOPIFY_ACCESS_TOKEN (or CLIENT_ID/CLIENT_SECRET)',
            default => 'BUSINESS_5CORE_SHOPIFY_DOMAIN + BUSINESS_5CORE_SHOPIFY_ACCESS_TOKEN',
        };
    }

    private static function cleanDomain(mixed $domain): string
    {
        return rtrim((string) preg_replace('#^https?://#', '', trim((string) $domain)), '/');
    }

    /**
     * Are this account's OWN credentials present in the configuration? Config only: no network call, nothing is returned or logged
     * (the PLS token service is not asked, because it may fetch a token). Used to block an account whose store cannot be reached.
     */
    public static function credentialsConfigured(string $account): bool
    {
        self::assertValid($account);
        $has = fn (string $k) => trim((string) config($k)) !== '';

        return match ($account) {
            self::B2C => ($has('services.shopify.store_url') || $has('services.shopify.domain')) && ($has('services.shopify.access_token') || $has('services.shopify.password')),
            self::PLS => ($has('services.prolightsounds.domain') || $has('services.prolightsounds.store_url'))
                && ($has('services.prolightsounds.access_token') || ($has('services.prolightsounds.client_id') && $has('services.prolightsounds.client_secret'))),
            default => $has('services.shopify_b5c.domain') && ($has('services.shopify_b5c.access_token') || $has('services.shopify_b5c.password')),
        };
    }

    /** @return array{domain: string, token: string} */
    public function credentials(string $account): array
    {
        self::assertValid($account);

        switch ($account) {
            case self::B2C:
                $domain = self::cleanDomain(config('services.shopify.store_url') ?: config('services.shopify.domain'));
                $token = (string) (config('services.shopify.access_token') ?: config('services.shopify.password'));
                break;
            case self::PLS:
                $tokens = app(ShopifyPlsTokenService::class);
                $domain = self::cleanDomain($tokens->getDomain());
                $token = (string) $tokens->getAccessToken();
                break;
            default:
                $domain = self::cleanDomain(config('services.shopify_b5c.domain'));
                $token = (string) (config('services.shopify_b5c.access_token') ?: config('services.shopify_b5c.password'));
        }

        if ($domain === '' || trim($token) === '') {
            throw new ShopifyCouponException(
                ShopifyCouponException::MISSING_CREDENTIALS,
                self::label($account).' credentials are not configured ('.self::envHint($account).').'
            );
        }

        return ['domain' => $domain, 'token' => trim($token)];
    }
}
