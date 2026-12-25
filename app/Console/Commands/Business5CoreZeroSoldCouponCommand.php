<?php

namespace App\Console\Commands;

use App\Services\Business5CoreZeroSoldCouponApplyService;
use App\Support\Business5CoreZeroSoldCoupon;
use Illuminate\Console\Command;

/**
 * Headless EL30 Dil % coupon for Business 5 Core. Uses the switch and slabs saved on the Volume Pricing page.
 */
class Business5CoreZeroSoldCouponCommand extends Command
{
    protected $signature = 'business5core:zero-sold-coupon
        {--dry-run : Plan only. Do not call the store}
        {--copy-ebay : Copy the live eBay 1 coupon switch and slabs before applying}';

    protected $description = 'Apply the Business 5 Core Dil % coupon to business5core.com (same slabs as eBay 1).';

    public function handle(Business5CoreZeroSoldCouponApplyService $service): int
    {
        @ini_set('max_execution_time', '0');
        if ($this->option('copy-ebay')) {
            Business5CoreZeroSoldCoupon::copyFromEbay();
        }
        $cfg = Business5CoreZeroSoldCoupon::get();
        if ($this->option('dry-run')) {
            $plan = $service->plan($cfg);
            $this->info('Business 5 Core coupon '.($cfg['enabled'] ? 'On' : 'Off').': '.count($plan['wanted']).' SKU(s) wanted.');

            return self::SUCCESS;
        }
        if (! $cfg['enabled']) {
            $running = $service->running();
            if (($running['campaigns'] ?? []) === []) {
                $this->info('Business 5 Core coupon is Off and no SAVE coupon is recorded. Nothing to do.');

                return self::SUCCESS;
            }
        }
        $result = $service->apply('business5core:zero-sold-coupon');
        $this->info($result['message'] ?? 'done');

        return ! empty($result['ok']) ? self::SUCCESS : self::FAILURE;
    }
}
