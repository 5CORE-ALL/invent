<?php

namespace App\Console\Commands;

use App\Services\ShopifyCoupons\ShopifyCouponAccounts;
use App\Services\ShopifyCoupons\ShopifyCouponService;
use Illuminate\Console\Command;

/**
 * Strict L30 = 0 sync for the Shopify coupons this app manages, one account at a time (never mixed).
 *
 *   php artisan shopify:coupon-l30            all three accounts, each with its OWN sales ledger and store
 *   php artisan shopify:coupon-l30 pls        one account
 *   php artisan shopify:coupon-l30 b5c --reenroll   also add back SKUs that are L30 = 0 again
 *
 * It removes sold SKUs from managed coupons (and, if every product sold, deactivates the coupon: never an empty list).
 * While SHOPIFY_COUPONS_LIVE_WRITES is false (the default) it is a DRY RUN that only reads. It is NOT scheduled, and
 * nothing in the app schedules it; running it is a deliberate, approved operator action.
 */
class ShopifyCouponL30SyncCommand extends Command
{
    protected $signature = 'shopify:coupon-l30 {account=all : shopify_b2c | pls | b5c | all} {--reenroll : add back SKUs that are L30 = 0 again}';

    protected $description = 'Remove sold (L30 >= 1) SKUs from managed Shopify coupons; dry run unless live writes are enabled';

    public function handle(ShopifyCouponService $service): int
    {
        $arg = (string) $this->argument('account');
        $accounts = $arg === 'all' ? ShopifyCouponAccounts::deployed() : [$arg];
        $this->{$service->liveWrites() ? 'warn' : 'info'}($service->liveWrites() ? 'LIVE WRITES ARE ENABLED: changes will be sent to Shopify.' : 'DRY RUN (live writes are disabled): nothing will be sent to Shopify.');
        $bad = 0;

        foreach ($accounts as $account) {
            if (! ShopifyCouponAccounts::isValid($account)) {
                $this->error('Unknown account "'.$account.'". Use shopify_b2c, pls, b5c or all.');

                return self::INVALID;
            }
            $r = $service->syncAllEligibility($account, ['reenroll' => (bool) $this->option('reenroll')], 'artisan');
            $h = $r['data_health'];
            $this->line(str_repeat('-', 70));
            $this->line(ShopifyCouponAccounts::label($account).': '.$r['coupons'].' managed coupon(s), '.$r['skipped_unconfirmed'].' unconfirmed skipped');
            $this->line('  sales data ('.$h['source'].'): '.($h['healthy'] ? 'FRESH' : 'NOT TRUSTWORTHY: '.implode('; ', $h['problems'])));
            foreach ($r['results'] as $c) {
                $this->{$c['ok'] ? 'line' : 'error'}('  '.($c['ok'] ? '' : 'FAILED ').$c['message']);
                foreach ((array) ($c['held'] ?? []) as $h2) {
                    $this->line('      left alone: '.$h2['sku'].' ('.$h2['state'].')');
                }
            }
            $bad += $r['ok'] ? 0 : 1;
        }

        return $bad === 0 ? self::SUCCESS : self::FAILURE;
    }
}
