<?php

namespace App\Services\Support;

use App\Http\Controllers\MarketPlace\OverallAmazonController;
use App\Models\AmazonDataView;
use App\Services\AmazonSpApiService;
use App\Support\NegativeSnroiPushGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Background Amazon Push Prc worker — processes queued SKUs one by one.
 * Survives browser refresh; new SKUs can be appended while running.
 */
class AmazonPushPrcRunner
{
    public function __construct(
        private readonly AmazonPushPrcJobStore $store,
    ) {}

    public function run(): int
    {
        @set_time_limit(0);

        $logger = Log::build([
            'driver' => 'single',
            'path' => storage_path('logs/amazon-push-prc.log'),
            'level' => 'debug',
        ]);

        $lockPath = storage_path('app/amazon-push-prc/runner.lock');
        $lockDir = dirname($lockPath);
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0755, true);
        }
        $lockHandle = @fopen($lockPath, 'c+');
        if (! $lockHandle || ! flock($lockHandle, LOCK_EX | LOCK_NB)) {
            $logger->info('Amazon Push Prc runner skipped — another process holds the lock');
            if ($lockHandle) {
                fclose($lockHandle);
            }

            return 0;
        }

        try {
            return $this->runLocked($logger);
        } finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }

    private function runLocked(\Psr\Log\LoggerInterface $logger): int
    {
        /** @var OverallAmazonController $controller */
        $controller = app(OverallAmazonController::class);

        // We hold runner.lock, so no other worker is alive: any task still 'pushing' was left by a dead worker.
        // findNextPendingIndex() ignores 'pushing', and the idle branch below refuses to complete while one exists.
        $this->store->recoverOrphanedPushing();

        while (true) {
            $state = $this->store->load();
            if (($state['status'] ?? 'idle') !== 'running') {
                return 0;
            }

            $index = $this->findNextPendingIndex($state['tasks'] ?? []);
            if ($index === null) {
                $this->store->update(function (array $state) {
                    // Append race: only complete if still no pending work
                    foreach ($state['tasks'] ?? [] as $task) {
                        if (! is_array($task)) {
                            continue;
                        }
                        if (in_array((string) ($task['status'] ?? ''), ['pending', 'queued', 'pushing'], true)) {
                            return $state;
                        }
                    }
                    $state['status'] = 'completed';
                    $state['current_sku'] = null;
                    $state['finished_at'] = now()->toDateTimeString();
                    $state['last_message'] = "Completed: {$state['ok_count']} ok, {$state['fail_count']} failed.";

                    return $state;
                });
                $state = $this->store->load();
                if (($state['status'] ?? '') === 'completed') {
                    $this->store->appendMessage(
                        "Completed: {$state['ok_count']} ok, {$state['fail_count']} failed.",
                        ((int) ($state['fail_count'] ?? 0)) === 0
                    );

                    return 0;
                }

                continue;
            }

            $task = $state['tasks'][$index] ?? null;
            if (! is_array($task)) {
                return 0;
            }
            $sku = (string) ($task['sku'] ?? '');

            $this->store->update(function (array $state) use ($index, $sku) {
                $state['current_index'] = $index;
                $state['current_sku'] = $sku;
                if (isset($state['tasks'][$index]) && is_array($state['tasks'][$index])) {
                    $state['tasks'][$index]['status'] = 'pushing';
                    $state['tasks'][$index]['attempts'] = ((int) ($state['tasks'][$index]['attempts'] ?? 0)) + 1;
                }
                $done = ((int) ($state['ok_count'] ?? 0)) + ((int) ($state['fail_count'] ?? 0));
                $total = (int) ($state['total'] ?? 0);
                $state['last_message'] = 'Pushing '.($done + 1).'/'.$total.': '.$sku;

                return $state;
            });

            $logger->info('Amazon Push Prc: pushing', [
                'sku' => $sku,
                'index' => $index,
                'std' => $task['std'] ?? null,
                'sale' => $task['sale'] ?? null,
            ]);

            $ok = false;
            $error = null;
            $skipMsg = null;
            $observedPrice = null;
            $target = $task['effective'] ?? $task['sale'] ?? $task['std'] ?? 0;
            try {
                $skuKey = strtoupper(trim($sku));
                $livePrice = (float) ($this->store->listingPricesForSkus([$skuKey])[$skuKey] ?? 0);
                // Clearance SKUs (Sprc Dil rule, Target NROI%) are pushed even when SNROI is negative.
                if (empty($task['clearance']) && NegativeSnroiPushGuard::shouldSkip('amazon', $sku, (float) $target)) {
                    $ok = true;
                    $skipMsg = 'skipped — negative SNROI';
                    $logger->info('Amazon Push Prc: skipped — negative SNROI', [
                        'sku' => $sku,
                        'price' => $target,
                    ]);
                } elseif (empty($task['force']) && AmazonSpApiService::listingPriceMatchesSprice($livePrice, $target)) {
                    // (force = manual "Push S PRC" button: push even when Price already equals S PRC)
                    $ok = true;
                    $skipMsg = 'skipped — Price already = S PRC';
                    $logger->info('Amazon Push Prc: skipped — Price already = S PRC', [
                        'sku' => $sku,
                        'price' => $livePrice,
                        'sprice' => $target,
                    ]);
                }
            } catch (\Throwable $e) {
                $skipMsg = null;
            }

            if ($skipMsg === null) {
                try {
                    $saveReq = Request::create('/save-amazon-sprice', 'POST', [
                        'sku' => $sku,
                        'sprice' => $task['effective'] ?? $task['std'],
                        'prmt_pct' => $task['prmt'] ?? 0,
                    ]);
                    $saveRes = $controller->saveSpriceToDatabase($saveReq);
                    if (method_exists($saveRes, 'getStatusCode') && $saveRes->getStatusCode() >= 400) {
                        $payload = method_exists($saveRes, 'getData') ? $saveRes->getData(true) : [];
                        $logger->warning('Amazon Push Prc: local S PRC save failed (continuing to Amazon)', [
                            'sku' => $sku,
                            'response' => $payload,
                        ]);
                    }

                    $std = round((float) ($task['std'] ?? 0), 2);
                    $target = round((float) ($task['effective'] ?? $task['sale'] ?? $task['std'] ?? 0), 2);
                    $sale = (isset($task['sale']) && $task['sale'] !== null && $task['sale'] !== '')
                        ? round((float) $task['sale'], 2)
                        : null;
                    // Badge compares Price to S PRC (effective). A missing sale used to
                    // push Your Price / Std, so Price never matched and the count stayed.
                    if ($target > 0 && ($sale === null || abs($sale - $target) > 0.009)) {
                        $sale = $target;
                    }
                    $sprc = ($sale !== null && $sale > 0) ? $sale : $target;
                    $offer = $sprc > 0
                        ? AmazonSpApiService::computeSaleBusinessMin($sprc)
                        : null;
                    $applyData = [
                        'sku' => $sku,
                        'price' => $std > 0 ? $std : $target,
                        'asin' => $task['asin'] ?? null,
                        'push_shopify' => false,
                        'update_amazon_min_price' => true,
                        'min_price' => is_array($offer) ? $offer['min_price'] : ($task['min'] ?? null),
                        'max_price' => $task['max'] ?? null,
                        'business_price' => is_array($offer) ? $offer['business_price'] : ($task['business'] ?? null),
                    ];
                    if ($sale !== null && $sale > 0) {
                        $applyData['sale_price'] = $sale;
                    }
                    $applyReq = Request::create('/apply-amazon-price', 'POST', $applyData);
                    $applyRes = $controller->applyAmazonPrice($applyReq);
                    $applyPayload = method_exists($applyRes, 'getData') ? $applyRes->getData(true) : [];
                    if ($applyRes->getStatusCode() >= 400 || ! is_array($applyPayload)
                        || ! empty($applyPayload['errors']) || ($applyPayload['success'] ?? true) === false) {
                        $error = (string) (($applyPayload['errors'][0]['message'] ?? null) ?: 'Amazon push failed');
                        $ok = false;
                    } else {
                        $ok = true;
                        if (! empty($applyPayload['price_pulled']) && ($applyPayload['price'] ?? 0) > 0) {
                            $observedPrice = (float) $applyPayload['price'];
                        }
                    }
                } catch (\Throwable $e) {
                    $ok = false;
                    $error = $e->getMessage();
                    $logger->error('Amazon Push Prc exception', [
                        'sku' => $sku,
                        'error' => $error,
                    ]);
                }
            }

            if ($ok && $skipMsg === null) {
                $this->recordPushPrcLocal($sku, (float) $target);
            }

            $this->store->update(function (array $state) use ($index, $sku, $ok, $error, $skipMsg, $observedPrice) {
                if (! isset($state['tasks'][$index]) || ! is_array($state['tasks'][$index])) {
                    return $state;
                }
                $state['tasks'][$index]['live_price'] = $observedPrice;
                $state['tasks'][$index]['skipped'] = $skipMsg !== null;
                if ($ok) {
                    $state['tasks'][$index]['status'] = 'ok';
                    $state['tasks'][$index]['error'] = null;
                    $state['tasks'][$index]['message'] = $skipMsg ?: 'pushed';
                    $state['ok_count'] = ((int) ($state['ok_count'] ?? 0)) + 1;
                } else {
                    $state['tasks'][$index]['status'] = 'failed';
                    $state['tasks'][$index]['error'] = $error ?: 'Push failed';
                    $state['tasks'][$index]['message'] = $error ?: 'Push failed';
                    $state['fail_count'] = ((int) ($state['fail_count'] ?? 0)) + 1;
                    $block = is_array($state['failed_block'] ?? null) ? $state['failed_block'] : [];
                    $block[strtoupper(trim($sku))] = [
                        'effective' => $state['tasks'][$index]['effective'] ?? null,
                        'error' => $error ?: 'Push failed',
                    ];
                    $state['failed_block'] = $block;
                }
                $state['results'][$sku] = [
                    'success' => $ok,
                    'sku' => $sku,
                    'error' => $ok ? null : ($error ?: 'Push failed'),
                ];
                $done = ((int) ($state['ok_count'] ?? 0)) + ((int) ($state['fail_count'] ?? 0));
                $total = (int) ($state['total'] ?? 0);
                $state['last_message'] = ($ok ? 'OK' : 'Fail')." {$sku} — {$done}/{$total}";
                $state['current_sku'] = null;

                return $state;
            });

            // Brief pause between Amazon API calls
            usleep(400000);
        }
    }

    private function recordPushPrcLocal(string $sku, float $value): void
    {
        if ($value <= 0) {
            return;
        }
        try {
            $view = AmazonDataView::firstOrNew(['sku' => strtoupper(trim($sku))]);
            $existing = is_array($view->value)
                ? $view->value
                : (json_decode($view->value ?? '{}', true) ?? []);
            $existing['PUSH_PRC_STATUS'] = 'pushed';
            $existing['PUSH_PRC_VALUE'] = round($value, 2);
            $existing['PUSH_PRC_PUSHED_AT'] = now()->toDateTimeString();
            if (! $view->exists) {
                $view->sku = strtoupper(trim($sku));
            }
            $view->value = $existing;
            $view->save();
        } catch (\Throwable $e) {
            Log::warning('Amazon Push Prc: could not stamp PUSH_PRC_STATUS', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  list<mixed>  $tasks
     */
    private function findNextPendingIndex(array $tasks): ?int
    {
        foreach ($tasks as $i => $task) {
            if (! is_array($task)) {
                continue;
            }
            if (in_array((string) ($task['status'] ?? ''), ['pending', 'queued'], true)) {
                return (int) $i;
            }
        }

        return null;
    }
}
