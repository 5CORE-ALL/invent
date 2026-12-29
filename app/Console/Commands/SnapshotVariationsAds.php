<?php

namespace App\Console\Commands;

use App\Http\Controllers\AdvertisementMaster\VariationsAdsController;
use Illuminate\Console\Command;

/**
 * Saves today's /variations-ads green counts without anyone opening the page, so the
 * daily history graph has a point for every day.
 */
class SnapshotVariationsAds extends Command
{
    protected $signature = 'variations-ads:snapshot';

    protected $description = 'Save today\'s Variations Ads checkbox counts for the history graph';

    public function handle(): int
    {
        app(VariationsAdsController::class)->snapshotToday();

        $this->info('Variations Ads snapshot saved.');

        return self::SUCCESS;
    }
}
