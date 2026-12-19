<?php

namespace App\Services\ShopifyCoupons;

use App\Models\ShopifyCoupon;

/**
 * Last line of defence, evaluated inside ShopifyCouponClient::mutate() BEFORE any HTTP request is made, so no caller
 * (page, command, scheduled job, tinker) can bypass it:
 *
 *  1. the account must be part of this deployment (shopify_coupons.deployed_accounts: B2C + PLS by default; never B5C);
 *  2. while a live-test scope is configured (shopify_coupons.live_scope) the account must be listed in it, the coupon must be one of
 *     its codes, and every product variant the mutation adds or removes must be one of its variants.
 *
 * It only ever REFUSES; it never changes a request.
 */
final class ShopifyCouponWriteGuard
{
    /** @param  array<string, mixed>  $vars  @throws ShopifyCouponException */
    public static function assertAllowed(string $account, array $vars): void
    {
        if (! ShopifyCouponAccounts::isDeployed($account)) {
            throw new ShopifyCouponException(ShopifyCouponException::WRITE_GUARD, 'Write refused: '.ShopifyCouponAccounts::label($account).' is not part of this deployment (shopify_coupons.deployed_accounts).');
        }

        $scope = config('shopify_coupons.live_scope');
        if (! is_array($scope) || $scope === []) {
            return;
        }
        $mine = $scope[$account] ?? null;
        if (! is_array($mine)) {
            throw new ShopifyCouponException(ShopifyCouponException::WRITE_GUARD, 'Write refused: '.ShopifyCouponAccounts::label($account).' is not in the approved live-test scope.');
        }
        $codes = array_map('strval', (array) ($mine['codes'] ?? []));
        $variants = array_map('strval', (array) ($mine['variants'] ?? []));

        // which coupon? create carries the code; every other mutation carries the discount id, resolved through our own record
        $code = $vars['d']['code'] ?? null;
        if ($code === null && isset($vars['id'])) {
            $code = ShopifyCoupon::query()->where('account', $account)->where('discount_id', (string) $vars['id'])->value('code');
        }
        if ($code === null || ! in_array((string) $code, $codes, true)) {
            throw new ShopifyCouponException(ShopifyCouponException::WRITE_GUARD, 'Write refused: coupon "'.($code ?? '?').'" is not in the approved live-test scope.');
        }

        $touched = [];
        self::collectVariants($vars, $touched);
        foreach ($touched as $gid) {
            if (! in_array($gid, $variants, true)) {
                throw new ShopifyCouponException(ShopifyCouponException::WRITE_GUARD, 'Write refused: variant '.$gid.' is not in the approved live-test scope.');
            }
        }
    }

    /** @param  array<mixed>  $node  @param  list<string>  $out */
    private static function collectVariants(array $node, array &$out): void
    {
        foreach ($node as $k => $v) {
            if (($k === 'productVariantsToAdd' || $k === 'productVariantsToRemove') && is_array($v)) {
                foreach ($v as $gid) {
                    $out[] = (string) $gid;
                }
            } elseif (is_array($v)) {
                self::collectVariants($v, $out);
            }
        }
    }
}
