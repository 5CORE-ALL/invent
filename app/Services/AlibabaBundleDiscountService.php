<?php

namespace App\Services;

use App\Support\AlibabaBundleDiscountRule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Push the saved Alibaba Bundle Discount onto every listed product as ladder prices.
 */
class AlibabaBundleDiscountService
{
    public function __construct(private AlibabaApiService $api)
    {
    }

    /**
     * @param  array{buy2?: mixed, buy3?: mixed, buy4?: mixed}|null  $discounts
     * @return array{status: string, message: string, listings: int, pushed: int, skipped: int, failed: int, errors: list<string>}
     */
    public function apply(?array $discounts = null, ?callable $log = null): array
    {
        $say = $log ?? static function (string $m): void {};
        $checked = AlibabaBundleDiscountRule::validate($discounts ?? AlibabaBundleDiscountRule::load());
        if (! $checked['ok']) {
            return $this->result('failed', (string) $checked['error']);
        }

        $productIds = $this->listedProductIds();
        $say('Listed Alibaba products: '.count($productIds));
        if ($productIds === []) {
            return $this->result('empty', 'No Alibaba listed products were found.');
        }

        $pushed = 0;
        $skipped = 0;
        $failed = 0;
        $errors = [];
        foreach ($productIds as $i => $productId) {
            $res = $this->api->pushBundleDiscount($productId, $checked['discounts']);
            if (! empty($res['success'])) {
                $pushed++;
            } elseif (! empty($res['skipped'])) {
                $skipped++;
            } else {
                $failed++;
                $msg = (string) ($res['message'] ?? 'Alibaba rejected the bundle discount.');
                if (count($errors) < 20) {
                    $errors[] = $productId.': '.$msg;
                }
                Log::warning('Alibaba Bundle Discount push failed', ['product_id' => $productId, 'error' => $msg]);
            }
            if (($i + 1) % 25 === 0) {
                $say('Pushed '.($i + 1).' / '.count($productIds));
                Cache::put(AlibabaBundleDiscountRule::RESULT_KEY, [
                    'status' => 'running',
                    'message' => 'Applying Bundle Discount: '.($i + 1).' / '.count($productIds),
                    'listings' => count($productIds),
                    'pushed' => $pushed,
                    'skipped' => $skipped,
                    'failed' => $failed,
                    'at' => now()->toDateTimeString(),
                ], 7 * 86400);
            }
            usleep(300000);
        }

        $status = $failed > 0 && $pushed === 0 ? 'failed' : 'ok';
        $message = 'Pushed Bundle Discount ('.AlibabaBundleDiscountRule::label($checked['discounts']).') to '.$pushed
            .' listing'.($pushed === 1 ? '' : 's')
            .($skipped ? ', skipped '.$skipped : '')
            .($failed ? ', failed '.$failed : '').'.';

        return [
            'status' => $status,
            'message' => $message,
            'listings' => count($productIds),
            'pushed' => $pushed,
            'skipped' => $skipped,
            'failed' => $failed,
            'errors' => $errors,
        ];
    }

    /**
     * @return list<string>
     */
    public function listedProductIds(): array
    {
        if (! Schema::hasTable('alibaba_sheet_prices')) {
            return [];
        }

        $ids = [];
        foreach (DB::table('alibaba_sheet_prices')->whereNotNull('product_id')->where('product_id', '!=', '')->pluck('product_id') as $id) {
            $id = trim((string) $id);
            if ($id !== '') {
                $ids[$id] = true;
            }
        }

        return array_keys($ids);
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
