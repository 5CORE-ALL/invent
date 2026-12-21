<?php

namespace App\Console\Commands;

use App\Services\AlibabaBundleDiscountService;
use App\Support\AlibabaBundleDiscountRule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Push the saved Alibaba Bundle Discount (Buy 2 / Buy 3 / Buy 4 %) to every listed product as ladder prices.
 * Started from the Bundle Discount page; can also be run by hand.
 */
class AlibabaBundleDiscountApplyCommand extends Command
{
    protected $signature = 'alibaba:bundle-discount-apply';

    protected $description = 'Alibaba: push the Bundle Discount (Buy 2 / 3 / 4) to all listings as quantity ladder prices.';

    public function handle(AlibabaBundleDiscountService $service): int
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $lock = Cache::lock(AlibabaBundleDiscountRule::LOCK_KEY, 6 * 3600);
        if (! $lock->get()) {
            $this->warn('An Alibaba Bundle Discount apply is already running.');

            return self::SUCCESS;
        }

        try {
            $discounts = AlibabaBundleDiscountRule::load();
            $this->info('Alibaba Bundle Discount: '.AlibabaBundleDiscountRule::label($discounts));
            Cache::put(AlibabaBundleDiscountRule::RESULT_KEY, [
                'status' => 'running',
                'message' => 'Applying to Alibaba...',
                'at' => now()->toDateTimeString(),
            ], 7 * 86400);

            $result = $service->apply($discounts, fn (string $m) => $this->line($m));
        } catch (Throwable $e) {
            Cache::put(AlibabaBundleDiscountRule::RESULT_KEY, [
                'status' => 'failed',
                'message' => $e->getMessage(),
                'at' => now()->toDateTimeString(),
            ], 7 * 86400);
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }

        Cache::put(AlibabaBundleDiscountRule::RESULT_KEY, [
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
