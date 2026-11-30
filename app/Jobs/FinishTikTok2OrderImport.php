<?php

namespace App\Jobs;

use App\Models\Tiktok2Order;
use App\Services\MarketplaceManager\MarketplaceManagerRegistry;
use App\Services\MarketplaceManager\TikTok2OrderPushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Slow follow-ups for a TikTok 2 order that is already on Shopify: customer + address sync,
 * inventory push and Veeqo fulfilment. Runs on mm-tiktok2-finish so it never delays the
 * order-creating job on mm-tiktok2-import.
 */
class FinishTikTok2OrderImport implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public int $uniqueFor = 3600;

    public array $backoff = [60, 300];

    public function __construct(
        protected int $tiktok2OrderId
    ) {
        $this->onQueue(MarketplaceManagerRegistry::finishQueueFor('tiktok2'));
    }

    public function uniqueId(): string
    {
        return 'tiktok2-finish-'.$this->tiktok2OrderId;
    }

    public function handle(TikTok2OrderPushService $pushService): void
    {
        $order = Tiktok2Order::find($this->tiktok2OrderId);
        if (! $order || trim((string) ($order->shopify_order_id ?? '')) === '') {
            return;
        }

        $pushService->finalizeAfterImport($order);
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('FinishTikTok2OrderImport: failed after all retries', [
            'id' => $this->tiktok2OrderId,
            'error' => $exception->getMessage(),
        ]);
    }
}