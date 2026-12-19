<?php

namespace App\Console\Commands;

use App\Services\ShopifyCoupons\ShopifyCouponAccounts;
use App\Services\ShopifyCoupons\ShopifyCouponSalesRefresher;
use Illuminate\Console\Command;

/**
 * Refresh one account's sales ledger on demand (the same refresh the 10-minute automation runs first).
 *
 *   php artisan shopify:coupon-sales-refresh pls            shows what it WOULD run, changes nothing
 *   php artisan shopify:coupon-sales-refresh pls --run      does it (writes the sales ledger + the freshness stamp; no coupon is touched)
 */
class ShopifyCouponSalesRefreshCommand extends Command
{
    protected $signature = 'shopify:coupon-sales-refresh {account : shopify_b2c | pls | b5c} {--run : actually refresh (default only shows the plan)}';

    protected $description = 'Refresh one Shopify account\'s sales ledger for the coupon L30 gate (plan only unless --run)';

    public function handle(ShopifyCouponSalesRefresher $refresher): int
    {
        $account = (string) $this->argument('account');
        if (! ShopifyCouponAccounts::isValid($account)) {
            $this->error('Unknown account "'.$account.'". Use shopify_b2c, pls or b5c.');

            return self::INVALID;
        }
        $r = $refresher->refresh($account, ! $this->option('run'));
        $this->{$r['ok'] ? 'info' : 'error'}($r['message']);

        return $r['ok'] || $r['status'] !== 'failed' ? self::SUCCESS : self::FAILURE;
    }
}
