<?php

namespace App\Console\Commands;

use App\Support\Ads\ChannelListingMissingAds;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Keeps the "Missing Ads" counts behind the Ads Masters sidebar menu warm. Every count is cached for
 * 5 minutes; the per-channel ones take ~25s to compute from cold, so without this the first page load
 * after the cache expires would hang. Run every minute: each count is only recomputed once it expired.
 */
class WarmAdsMissingCounts extends Command
{
    protected $signature = 'ads:warm-missing-counts';

    protected $description = 'Pre-compute the Missing Ads counts shown in the Ads Masters sidebar menu';

    public function handle(): int
    {
        $started = microtime(true);
        $controllers = [
            \App\Http\Controllers\AmazonAdsMissingController::class,
            \App\Http\Controllers\Campaigns\EbayMissingAdsController::class,
            \App\Http\Controllers\Campaigns\Ebay2MissingAdsController::class,
            \App\Http\Controllers\Campaigns\Ebay3MissingAdsController::class,
            \App\Http\Controllers\Campaigns\Temu1MissingAdsController::class,
            \App\Http\Controllers\Campaigns\Temu2MissingAdsController::class,
            \App\Http\Controllers\Campaigns\WalmartMissingAdsController::class,
            \App\Http\Controllers\Campaigns\GoogleShoppingAdsMissingController::class,
            \App\Http\Controllers\Campaigns\GoogleSerpAdsMissingController::class,
            \App\Http\Controllers\Campaigns\GoogleYoutubeAdsMissingController::class,
            \App\Http\Controllers\Campaigns\TiktokAdsMissingController::class,
            \App\Http\Controllers\Campaigns\Tiktok1MissingAdsController::class,
            \App\Http\Controllers\Campaigns\Tiktok2MissingAdsController::class,
        ];

        $failed = 0;
        foreach ($controllers as $class) {
            try {
                // Amazon / Google Shopping / Google SERP only compute when asked to (true); the others ignore the flag.
                $class::missingTotalCount(true);
            } catch (\Throwable $e) {
                $failed++;
                Log::warning('ads:warm-missing-counts: '.$class.' failed: '.$e->getMessage());
            }
        }

        try {
            if (! Cache::has('channel_listing_missing_ads_counts')) {
                ChannelListingMissingAds::countsBySlug();
            }
        } catch (\Throwable $e) {
            $failed++;
            Log::warning('ads:warm-missing-counts: channel counts failed: '.$e->getMessage());
        }

        $this->info('Warmed missing-ads counts in '.round(microtime(true) - $started, 1).'s'.($failed ? " ({$failed} failed)" : ''));

        return self::SUCCESS;
    }
}
