<?php

namespace App\Jobs;

use App\Services\MarketplaceManager\AmazonTrackingSyncService;
use App\Services\MarketplaceManager\MarketplaceManagerRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncAmazonTrackingJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, FulfillsShopifyBeforeChannelTracking;

    public int $tries = 3;

    public int $timeout = 1200;

    public int $uniqueFor = 21600;

    public array $backoff = [20, 60, 120];

    public function __construct(
        public bool $respectSettings = true,
        public int $limit = 40,
    ) {
        $this->onQueue(MarketplaceManagerRegistry::QUEUE_TRACKING);
    }

    public function uniqueId(): string
    {
        return 'mm-amazon-tracking-sync';
    }

    public function handle(AmazonTrackingSyncService $sync): void
    {
        if ($this->respectSettings && ! AmazonTrackingSyncService::canPushTracking()) {
            Log::info('SyncAmazonTrackingJob: skipped (push_tracking_to_amazon Off)');

            return;
        }

        $sizes = AmazonTrackingSyncService::trackingBatchSizes($this->limit);
        try {
            $fill = $sync->fillMissingSofTracking($sizes['missing']);
            Log::info('SyncAmazonTrackingJob: sof fill', is_array($fill) ? $fill : []);
        } catch (\Throwable $e) {
            Log::error('SyncAmazonTrackingJob: sof fill failed', [
                'error' => $e->getMessage(),
            ]);
        }
        $this->fulfillShopifyCopiesFirst('amazon', $this->limit);
        if (! $this->respectSettings || AmazonTrackingSyncService::canPushTracking()) {
            $this->runTrackingSafely(fn () => $sync->syncFromShopify($sizes['unshipped']));
        }
    }
}
