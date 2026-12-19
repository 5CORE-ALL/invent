<?php

namespace App\Console\Commands;

use App\Services\ShopifyCoupons\ShopifyCouponAccounts;
use App\Services\ShopifyCoupons\ShopifyCouponAutomation;
use Illuminate\Console\Command;

/**
 * The Shopify coupon automation for ONE account (or all, one after the other, each independent).
 *
 *   php artisan shopify:coupon-automation pls            PREVIEW: read-only, no sales refresh, no state written, nothing sent to Shopify
 *   php artisan shopify:coupon-automation pls --execute  the real run (what the scheduler does every 10 minutes)
 *
 * --execute still needs (1) that account's automation switch ON and (2) SHOPIFY_COUPONS_LIVE_WRITES=true for anything to reach
 * Shopify; with live writes off an executed run refreshes the sales ledger and LOGS what it would change (dry run).
 */
class ShopifyCouponAutomationCommand extends Command
{
    protected $signature = 'shopify:coupon-automation {account=all : shopify_b2c | pls | b5c | all} {--execute : do the real run (default is a read-only preview)}';

    protected $description = 'Remove sold SKUs from / re-enrol L30=0 SKUs into the managed Shopify coupons of one account (preview unless --execute)';

    public function handle(ShopifyCouponAutomation $automation): int
    {
        $arg = (string) $this->argument('account');
        $accounts = $arg === 'all' ? ShopifyCouponAccounts::deployed() : [$arg];
        foreach ($accounts as $a) {
            if (! ShopifyCouponAccounts::isValid($a)) {
                $this->error('Unknown account "'.$a.'". Use shopify_b2c, pls, b5c or all.');

                return self::INVALID;
            }
        }
        $execute = (bool) $this->option('execute');
        $this->line($execute ? 'EXECUTE (scheduled-style run).' : 'PREVIEW only: no sales refresh, no state saved, nothing sent to Shopify. Add --execute for the real run.');

        $bad = 0;
        foreach ($automation->runAll($accounts, ['execute' => $execute, 'actor' => $execute ? 'scheduler' : 'artisan-preview']) as $r) {
            $this->{$r['ok'] ? 'line' : 'error'}(($r['ok'] ? '' : 'FAILED ').$r['message']);
            foreach ((array) ($r['summary']['failures'] ?? []) as $f) {
                $this->error('   - '.$f['code'].' ['.($f['kind'] ?? '?').']: '.$f['message']);
            }
            foreach ((array) ($r['summary']['held_back'] ?? []) as $h) {
                $this->line('   held: '.$h['sku'].' ('.$h['coupon'].'): '.$h['reason']);
            }
            $bad += $r['ok'] ? 0 : 1;
        }

        return $bad === 0 ? self::SUCCESS : self::FAILURE;
    }
}
