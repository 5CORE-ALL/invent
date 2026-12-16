<?php

namespace App\Console\Commands;

use App\Services\Ebay1VolumePricingService;
use App\Support\Ebay1BundleDiscountRule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Push the saved eBay 1 Bundle Discount (Buy 2 / Buy 3 / Buy 4 %) to every eBay 1 listing as one set of
 * volume pricing promotions. Started from the Bundle Discount page; can also be run by hand.
 */
class Ebay1BundleDiscountApplyCommand extends Command
{
    protected $signature = 'ebay1:bundle-discount-apply';

    protected $description = 'eBay 1: push the Bundle Discount (Buy 2 / 3 / 4) to all listings as volume pricing promotions.';

    public function handle(): int
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        // Same lock as Multi Buy: both write the same eBay volume promotions, so only one may run at a time.
        $lock = Cache::lock(EbayMultiBuyApplyCommand::lockKey('ebay1'), 3 * 3600);
        if (! $lock->get()) {
            $this->warn('A Multi Buy / Bundle Discount apply is already running for ebay1.');

            return self::SUCCESS;
        }

        try {
            $discounts = Ebay1BundleDiscountRule::load();
            $this->info(sprintf('ebay1 Bundle Discount: Buy 2 %s%%, Buy 3 %s%%, Buy 4 %s%%', $discounts['buy2'], $discounts['buy3'], $discounts['buy4']));
            Cache::put(Ebay1BundleDiscountRule::RESULT_KEY, ['status' => 'running', 'message' => 'Applying to eBay...', 'at' => now()->toDateTimeString()], 7 * 86400);

            $result = (new Ebay1VolumePricingService(null, 'ebay1'))->applyMultiBuy($discounts, fn (string $m) => $this->line($m));
        } catch (Throwable $e) {
            Cache::put(Ebay1BundleDiscountRule::RESULT_KEY, ['status' => 'failed', 'message' => $e->getMessage(), 'at' => now()->toDateTimeString()], 7 * 86400);
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }

        Cache::put(Ebay1BundleDiscountRule::RESULT_KEY, [
            'status' => $result['status'],
            'message' => $result['message'],
            'listings' => $result['listings'],
            'errors' => array_slice($result['errors'], 0, 5),
            'at' => now()->toDateTimeString(),
        ], 7 * 86400);

        $this->info($result['message']);
        foreach (array_slice($result['errors'], 0, 15) as $err) {
            $this->warn('  · '.$err);
        }

        return $result['status'] === 'failed' ? self::FAILURE : self::SUCCESS;
    }
}
