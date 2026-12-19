<?php

namespace App\Console\Commands;

use App\Services\ShopifyCoupons\ShopifyCouponAccounts;
use App\Services\ShopifyCoupons\ShopifyCouponService;
use Illuminate\Console\Command;

/**
 * READ-ONLY. Reports, per Shopify account, whether the access token has write_discounts / read_discounts (and
 * read_products for variant validation). One GraphQL read per account (`currentAppInstallation.accessScopes`).
 * It never writes to Shopify, never prints a token, and is not scheduled.
 *
 *   php artisan shopify:coupon-scopes            all three accounts, each reported separately
 *   php artisan shopify:coupon-scopes pls        one account
 */
class ShopifyCouponScopesCommand extends Command
{
    protected $signature = 'shopify:coupon-scopes {account=all : shopify_b2c | pls | b5c | all}';

    protected $description = 'Read-only: check write_discounts / read_discounts for the Shopify B2C, PLS and B5C tokens';

    public function handle(ShopifyCouponService $service): int
    {
        $arg = (string) $this->argument('account');
        $accounts = $arg === 'all' ? ShopifyCouponAccounts::deployed() : [$arg];
        $bad = 0;

        foreach ($accounts as $account) {
            if (! ShopifyCouponAccounts::isValid($account)) {
                $this->error('Unknown account "'.$account.'". Use shopify_b2c, pls, b5c or all.');

                return self::INVALID;
            }
            $r = $service->checkScopes($account, 'artisan');
            $this->line(str_repeat('-', 60));
            $this->line(ShopifyCouponAccounts::label($account).($r['shop'] ?? false ? '  ('.$r['shop'].')' : ''));
            if (! empty($r['api_version'])) {
                $this->line('  API version asked : '.$r['api_version'].(($r['served_version'] ?? null) && $r['served_version'] !== $r['api_version'] ? '   (Shopify served '.$r['served_version'].')' : ''));
            }
            if (isset($r['granted'])) {
                foreach ((array) $r['required'] as $scope) {
                    $this->line(sprintf('  %-16s %s', $scope, in_array($scope, $r['granted'], true) ? 'GRANTED' : 'MISSING'));
                }
            }
            $this->{$r['ok'] ? 'info' : 'error'}('  '.$r['message']);
            $bad += $r['ok'] ? 0 : 1;
        }

        return $bad === 0 ? self::SUCCESS : self::FAILURE;
    }
}
