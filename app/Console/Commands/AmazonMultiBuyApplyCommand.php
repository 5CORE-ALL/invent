<?php

namespace App\Console\Commands;

use App\Services\AmazonMultiBuyService;
use App\Support\AmazonMultiBuyRule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Push the saved Amazon Multi Buy discounts (Buy 2 / Buy 3 / Buy 4 %) to every listed US SKU.
 * Started from the Multi Buy modal ("Save and Apply"); can also be run by hand.
 */
class AmazonMultiBuyApplyCommand extends Command
{
    public const RESULT_KEY = AmazonMultiBuyService::RESULT_KEY;

    public const LOCK_KEY = AmazonMultiBuyService::LOCK_KEY;

    protected $signature = 'amazon:multi-buy-apply';

    protected $description = 'Amazon: push Multi Buy (Buy 2 / 3 / 4 % off) to every listed US SKU as a quantity discount.';

    public function handle(AmazonMultiBuyService $service): int
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $lock = Cache::lock(self::LOCK_KEY, 6 * 3600);
        if (! $lock->get()) {
            $this->warn('An Amazon Multi Buy apply is already running.');

            return self::SUCCESS;
        }

        try {
            $discounts = AmazonMultiBuyRule::load();
            $this->info('Amazon Multi Buy: '.AmazonMultiBuyRule::label($discounts));
            Cache::put(self::RESULT_KEY, [
                'status' => 'running',
                'message' => 'Applying Multi Buy to Amazon...',
                'at' => now()->toDateTimeString(),
            ], 7 * 86400);

            $result = $service->apply($discounts, fn (string $m) => $this->line($m));
        } catch (Throwable $e) {
            Cache::put(self::RESULT_KEY, [
                'status' => 'failed',
                'message' => $e->getMessage(),
                'at' => now()->toDateTimeString(),
            ], 7 * 86400);
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }

        Cache::put(self::RESULT_KEY, [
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
