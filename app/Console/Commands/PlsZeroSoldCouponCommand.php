<?php

namespace App\Console\Commands;

use App\Services\PlsZeroSoldCouponApplyService;
use App\Support\PlsZeroSoldCoupon;
use Illuminate\Console\Command;

/**
 * Headless EL30 Dil % coupon for /pls-pricing. Uses the switch and slabs saved on that page.
 * Does nothing while the coupon switch is Off, except taking leftover SKUs off our SAVE coupons.
 */
class PlsZeroSoldCouponCommand extends Command
{
    protected $signature = 'pls:zero-sold-coupon {--dry-run : Plan only. Do not call Shopify}';

    protected $description = 'Apply the /pls-pricing Dil % coupon to the PLS Shopify store (0-sold SKUs only).';

    public function handle(PlsZeroSoldCouponApplyService $service): int
    {
        @ini_set('max_execution_time', '0');
        $cfg = PlsZeroSoldCoupon::get();
        if ($this->option('dry-run')) {
            $plan = $service->plan($cfg, true);
            $this->info('PLS coupon '.($cfg['enabled'] ? 'On' : 'Off').': '.count($plan['wanted']).' SKU(s) wanted.');

            return self::SUCCESS;
        }
        if (! $cfg['enabled']) {
            $running = $service->running();
            if (($running['campaigns'] ?? []) === []) {
                $this->info('PLS coupon is Off and no SAVE coupon is recorded. Nothing to do.');

                return self::SUCCESS;
            }
        }
        $result = $service->apply('pls:zero-sold-coupon', true);
        $this->info($result['message'] ?? 'done');

        return ! empty($result['ok']) ? self::SUCCESS : self::FAILURE;
    }
}
