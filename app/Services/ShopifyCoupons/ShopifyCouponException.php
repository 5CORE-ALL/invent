<?php

namespace App\Services\ShopifyCoupons;

use RuntimeException;

/** Every failure of the coupon feature, with a machine-readable kind so callers/UI never confuse it with success. */
class ShopifyCouponException extends RuntimeException
{
    public const MISSING_CREDENTIALS = 'missing_credentials';
    public const INVALID_CREDENTIALS = 'invalid_credentials';
    public const MISSING_SCOPE = 'missing_scope';
    public const THROTTLED = 'throttled';
    public const TIMEOUT = 'timeout';
    public const API_ERROR = 'api_error';
    public const USER_ERROR = 'user_error';
    public const INVALID_ITEMS = 'invalid_items';
    public const DUPLICATE = 'duplicate';
    public const VERIFICATION_FAILED = 'verification_failed';
    public const INVALID_INPUT = 'invalid_input';
    public const NOT_FOUND = 'not_found';
    public const ACCOUNT_MISMATCH = 'account_mismatch';
    /** A SKU has L30 >= 1 in this account (never enrol it, remove it). */
    public const INELIGIBLE_SALES = 'ineligible_sales';
    /** L30 is null / ambiguous / the sales ledger is stale or missing: cannot be treated as zero. */
    public const SALES_DATA_UNAVAILABLE = 'sales_data_unavailable';
    /** The Shopify discount behind a record is not what this app manages (other code, whole products, >100 variants...). */
    public const UNMANAGED = 'unmanaged_discount';
    /** A write was refused before it was sent: the account is not part of this deployment, or it is outside the approved live-test scope. */
    public const WRITE_GUARD = 'write_guard';

    /** @param list<string> $missingScopes */
    public function __construct(
        public readonly string $kind,
        string $message,
        public readonly array $missingScopes = [],
        public readonly ?string $userErrorCode = null,
        /** @var array<string, mixed> machine-readable extras (e.g. the per-SKU ineligible list) */
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    /** @param list<string> $scopes */
    public static function missingScope(array $scopes, string $account): self
    {
        $scopes = array_values(array_unique($scopes));

        return new self(
            self::MISSING_SCOPE,
            'The '.$account.' Shopify access token is missing the permission(s): '.implode(', ', $scopes)
            .'. Grant them to the app on that store (Shopify admin > Settings > Apps > Develop apps > Configuration > Admin API scopes), then reinstall/refresh the token.',
            $scopes
        );
    }
}
