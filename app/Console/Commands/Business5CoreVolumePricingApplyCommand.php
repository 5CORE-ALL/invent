<?php

namespace App\Console\Commands;

use App\Services\Business5CoreVolumePricingService;
use App\Support\Business5CoreVolumePricingRule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Push the saved Business 5 Core Volume Pricing (Weight + Dil + Std NPFT, same as eBay 1) to every listed product.
 */
class Business5CoreVolumePricingApplyCommand extends Command
{
    protected $signature = 'business5core:volume-pricing-apply
        {--respect-switch : Run only when Auto push is On}
        {--copy-ebay : Copy the live eBay 1 slabs before applying}';

    protected $description = 'Business 5 Core: push Volume Pricing (Buy 2 / 3 / 4 from Weight + Dil + Std NPFT) to all store listings.';

    public function handle(Business5CoreVolumePricingService $service): int
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        if ($this->option('copy-ebay')) {
            Business5CoreVolumePricingRule::saveRules(Business5CoreVolumePricingRule::fromEbay());
        }

        $rules = Business5CoreVolumePricingRule::loadRules();
        if ($this->option('respect-switch') && (empty($rules['enabled']) || empty($rules['auto_push']))) {
            $this->info('Business 5 Core Volume Pricing auto push is off. Nothing pushed.');

            return self::SUCCESS;
        }

        $lock = Cache::lock(Business5CoreVolumePricingRule::LOCK_KEY, 6 * 3600);
        if (! $lock->get()) {
            $this->warn('A Business 5 Core Volume Pricing apply is already running.');

            return self::SUCCESS;
        }

        try {
            $this->info('Business 5 Core Volume Pricing: '.Business5CoreVolumePricingRule::label($rules));
            Cache::put(Business5CoreVolumePricingRule::RESULT_KEY, [
                'status' => 'running',
                'message' => 'Applying to Business 5 Core...',
                'at' => now()->toDateTimeString(),
            ], 7 * 86400);

            $result = $service->apply($rules, fn (string $m) => $this->line($m));
        } catch (Throwable $e) {
            Cache::put(Business5CoreVolumePricingRule::RESULT_KEY, [
                'status' => 'failed',
                'message' => $e->getMessage(),
                'at' => now()->toDateTimeString(),
            ], 7 * 86400);
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }

        Cache::put(Business5CoreVolumePricingRule::RESULT_KEY, [
            'status' => $result['status'],
            'message' => $result['message'],
            'listings' => $result['listings'],
            'pushed' => $result['pushed'],
            'skipped' => $result['skipped'],
            'failed' => $result['failed'],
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
