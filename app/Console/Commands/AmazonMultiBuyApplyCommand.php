<?php

namespace App\Console\Commands;

use App\Services\AmazonMultiBuyService;
use App\Support\AmazonMultiBuyRule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Send the saved Amazon Multi Buy rule (Buy 2 / 3 / 4 %) to the listings. When the rule is off it removes the plan.
 * Started from Amazon Analytics; can also be run by hand.
 */
class AmazonMultiBuyApplyCommand extends Command
{
    protected $signature = 'amazon:multi-buy-apply
        {--sku= : Only this SKU}
        {--preview : Ask Amazon to validate only, change nothing (needs --sku)}
        {--limit= : Max listings (for testing)}
        {--sleep-ms=400 : Delay between listings (ms)}';

    protected $description = 'Amazon: send the Multi Buy rule (Buy 2 / 3 / 4 %) to listings as a quantity discount plan.';

    public function handle(AmazonMultiBuyService $service): int
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $rule = AmazonMultiBuyRule::load();
        $plan = AmazonMultiBuyRule::plan($rule);
        $this->info(sprintf(
            'Amazon Multi Buy: %s (Buy 2 %s%%, Buy 3 %s%%, Buy 4 %s%%)',
            $plan === null ? 'OFF (plans will be removed)' : 'ON',
            $rule['buy2'], $rule['buy3'], $rule['buy4']
        ));

        $sku = trim((string) $this->option('sku'));
        if ($sku !== '') {
            // A single SKU can be previewed with the saved percentages even while the rule is still off.
            if ($this->option('preview') && $plan === null) {
                $plan = AmazonMultiBuyRule::plan(array_merge($rule, ['enabled' => true]));
            }
            $r = $service->applyToSku($sku, $plan, (bool) $this->option('preview'));
            $this->line(($r['ok'] ? 'OK: ' : 'FAILED: ').$r['status'].' - '.$r['message']);

            return $r['ok'] ? self::SUCCESS : self::FAILURE;
        }
        if ($this->option('preview')) {
            $this->error('--preview needs --sku.');

            return self::FAILURE;
        }

        $lock = Cache::lock('amazon_multi_buy_apply', 3 * 3600);
        if (! $lock->get()) {
            $this->warn('An Amazon Multi Buy apply is already running.');

            return self::SUCCESS;
        }

        try {
            Cache::put(AmazonMultiBuyRule::RESULT_KEY, ['status' => 'running', 'message' => 'Sending to Amazon...', 'at' => now()->toDateTimeString()], 7 * 86400);
            $limit = $this->option('limit');
            $result = $service->applyToAll(fn (string $m) => $this->line($m), max(0, (int) $this->option('sleep-ms')), $limit !== null && $limit !== '' ? max(1, (int) $limit) : null);
        } catch (Throwable $e) {
            Cache::put(AmazonMultiBuyRule::RESULT_KEY, ['status' => 'failed', 'message' => $e->getMessage(), 'at' => now()->toDateTimeString()], 7 * 86400);
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }

        Cache::put(AmazonMultiBuyRule::RESULT_KEY, [
            'status' => $result['status'],
            'message' => $result['message'],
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
