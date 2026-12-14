<?php

namespace App\Jobs;

use App\Models\AlibabaOrderMetric;
use App\Services\MarketplaceManager\AlibabaOrderPushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ImportAlibabaOrderToShopify implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $timeout = 180;

    public array $backoff = [30, 60, 120, 300, 600];

    public function __construct(
        protected int $alibabaOrderMetricId
    ) {
        $this->onQueue(\App\Services\MarketplaceManager\MarketplaceManagerRegistry::queueFor('alibaba'));
    }

    public function middleware(): array
    {
        $orderId = AlibabaOrderMetric::query()->where('id', $this->alibabaOrderMetricId)->value('order_id');
        $key = $orderId ? 'alibaba_import_order:'.$orderId : "alibaba_import:{$this->alibabaOrderMetricId}";

        return [
            (new WithoutOverlapping($key))
                ->releaseAfter(120)
                ->expireAfter(600),
        ];
    }

    public function handle(AlibabaOrderPushService $pushService): void
    {
        $order = AlibabaOrderMetric::find($this->alibabaOrderMetricId);
        if (! $order) {
            Log::warning('ImportAlibabaOrderToShopify: order not found', ['id' => $this->alibabaOrderMetricId]);

            return;
        }

        if ($order->shopify_order_id) {
            return;
        }

        // Jobs queued before the cutoff moved forward must not import old orders.
        $orderDate = substr((string) $order->getRawOriginal('order_date'), 0, 19);
        if ($orderDate !== '' && $orderDate < \App\Services\MarketplaceManager\AlibabaOrderSyncService::MIN_ORDER_DATE) {
            $order->update(['import_status' => 'skipped_old']);
            Log::info('ImportAlibabaOrderToShopify: skipped, order is before the sync start', [
                'order_id' => $order->order_id,
                'order_date' => $orderDate,
            ]);

            return;
        }

        $shopifyOrderId = $pushService->importToShopify($order);

        if ($shopifyOrderId) {
            $order->update([
                'shopify_order_id' => $shopifyOrderId,
                'pushed_to_shopify_at' => now(),
                'import_status' => 'imported',
            ]);
            Log::info('ImportAlibabaOrderToShopify: success', [
                'order_id' => $order->order_id,
                'shopify_order_id' => $shopifyOrderId,
                'linked_existing' => $pushService->lastDuplicateLinkMessage !== null,
            ]);

            return;
        }

        $status = $pushService->lastApiStatus;
        $reason = $pushService->lastFailureReason ?? null;
        if (\App\Services\MarketplaceManager\MarketplaceShopifyImportQueue::isRetryableShopifyFailure($status, $reason)) {
            Log::warning('ImportAlibabaOrderToShopify: temporary Shopify error, will retry', [
                'order_id' => $order->order_id,
                'status' => $status,
                'reason' => $pushService->lastFailureReason,
            ]);

            throw new RuntimeException($pushService->lastFailureReason ?: "Shopify HTTP {$status}");
        }

        $order->update(['import_status' => 'import_failed']);
        Log::error('ImportAlibabaOrderToShopify: failed', [
            'order_id' => $order->order_id,
            'reason' => $pushService->lastFailureReason,
        ]);
    }

    public function failed(\Throwable $exception): void
    {
        $order = AlibabaOrderMetric::find($this->alibabaOrderMetricId);
        if ($order && ! $order->shopify_order_id) {
            $order->update(['import_status' => 'import_failed']);
        }
        Log::error('ImportAlibabaOrderToShopify: job failed after all retries', [
            'order_id' => $this->alibabaOrderMetricId,
            'error' => $exception->getMessage(),
        ]);
    }
}
