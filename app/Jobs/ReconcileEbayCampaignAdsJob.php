<?php

namespace App\Jobs;

use App\Services\EbayAds\EbayRelistReconcilerFactory;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Queued form of `ebay:reconcile-campaign-ads` (used by the "Run now" button on the campaign-ads page).
 * Unique per account + mode so a double click cannot stack runs; the reconciler also holds its own lock.
 */
class ReconcileEbayCampaignAdsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 1800;
    public int $uniqueFor = 1800;

    public function __construct(public string $account = 'ebay1', public string $mode = 'incremental')
    {
        // The `default` queue worker times out at 300 s and serves every other job; this queue's worker allows 1800 s.
        $this->onQueue('marketplace-manager');
    }

    public function uniqueId(): string
    {
        return $this->account.':'.$this->mode;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(): void
    {
        EbayRelistReconcilerFactory::make($this->account)->run($this->mode);
    }

    public function failed(\Throwable $e): void
    {
        Log::critical('eBay ads reconcile job failed for good', ['account' => $this->account, 'mode' => $this->mode, 'error' => $e->getMessage()]);
    }
}
