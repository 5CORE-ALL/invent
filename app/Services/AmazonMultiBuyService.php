<?php

namespace App\Services;

use App\Models\AmazonDatasheet;
use App\Support\AmazonMultiBuyRule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Push the saved Amazon Multi Buy percents onto every listed US SKU as a quantity discount.
 */
class AmazonMultiBuyService
{
    public const RESULT_KEY = 'amazon_multi_buy_last_run';

    public const LOCK_KEY = 'amazon_multi_buy_apply_lock';

    public function __construct(private AmazonSpApiService $spApi)
    {
    }

    /**
     * @param  array{buy2?: mixed, buy3?: mixed, buy4?: mixed}|null  $discounts
     * @return array{status: string, message: string, listings: int, pushed: int, skipped: int, failed: int, errors: list<string>}
     */
    public function apply(?array $discounts = null, ?callable $log = null): array
    {
        $say = $log ?? static function (string $m): void {};
        $checked = AmazonMultiBuyRule::validate($discounts ?? AmazonMultiBuyRule::load());
        if (! $checked['ok']) {
            return $this->result('failed', (string) $checked['error']);
        }
        $plan = AmazonMultiBuyRule::quantityDiscountPlan($checked['discounts']);
        if ($plan === null) {
            return $this->result('empty', 'Buy 2 must be above 0. Nothing pushed.');
        }

        $skus = $this->listedSkus();
        $say('Listed Amazon SKUs: '.count($skus));
        if ($skus === []) {
            return $this->result('empty', 'No Amazon listed SKUs were found.');
        }

        $pushed = 0;
        $skipped = 0;
        $failed = 0;
        $errors = [];
        foreach ($skus as $i => $sku) {
            $res = $this->spApi->patchQuantityDiscountPlan($sku, $plan);
            if (! empty($res['success'])) {
                $pushed++;
            } elseif (! empty($res['skipped'])) {
                $skipped++;
            } else {
                $failed++;
                $msg = (string) ($res['errors'][0]['message'] ?? 'Amazon rejected the quantity discount.');
                if (count($errors) < 20) {
                    $errors[] = $sku.': '.$msg;
                }
                Log::warning('Amazon Multi Buy patch failed', ['sku' => $sku, 'error' => $msg]);
            }
            if (($i + 1) % 25 === 0) {
                $say('Pushed '.($i + 1).' / '.count($skus));
                Cache::put(self::RESULT_KEY, [
                    'status' => 'running',
                    'message' => 'Applying Multi Buy: '.($i + 1).' / '.count($skus),
                    'listings' => count($skus),
                    'pushed' => $pushed,
                    'skipped' => $skipped,
                    'failed' => $failed,
                    'at' => now()->toDateTimeString(),
                ], 7 * 86400);
            }
            usleep(250000);
        }

        $status = $failed > 0 && $pushed === 0 ? 'failed' : 'ok';
        $message = 'Pushed Multi Buy ('.AmazonMultiBuyRule::label($checked['discounts']).') to '.$pushed
            .' listing'.($pushed === 1 ? '' : 's')
            .($skipped ? ', skipped '.$skipped : '')
            .($failed ? ', failed '.$failed : '').'.';

        return [
            'status' => $status,
            'message' => $message,
            'listings' => count($skus),
            'pushed' => $pushed,
            'skipped' => $skipped,
            'failed' => $failed,
            'errors' => $errors,
        ];
    }

    /**
     * @return list<string>
     */
    public function listedSkus(): array
    {
        if (! Schema::hasTable('amazon_datsheets')) {
            return [];
        }

        $skus = [];
        foreach (AmazonDatasheet::query()->whereNotNull('sku')->where('sku', '!=', '')->pluck('sku') as $sku) {
            $sku = trim((string) $sku);
            if ($sku !== '') {
                $skus[$sku] = true;
            }
        }

        return array_keys($skus);
    }

    /**
     * @param  list<string>  $errors
     * @return array{status: string, message: string, listings: int, pushed: int, skipped: int, failed: int, errors: list<string>}
     */
    private function result(string $status, string $message, array $errors = []): array
    {
        return [
            'status' => $status,
            'message' => $message,
            'listings' => 0,
            'pushed' => 0,
            'skipped' => 0,
            'failed' => 0,
            'errors' => $errors,
        ];
    }
}
