<?php

namespace App\Console\Commands;

use App\Services\MarketplaceManager\MapIssuesPushRun;
use App\Services\MarketplaceManager\MapIssuesPushRunner;
use Illuminate\Console\Command;

/**
 * Picks up the run started by the /map-issues "Push Shopify inventory" button and does it, one marketplace
 * at a time. Runs from the scheduler every minute, in-process, so it does not depend on a queue worker.
 * The scheduler's withoutOverlapping() keeps two copies from working on the same run.
 */
class RunMapIssuesPush extends Command
{
    protected $signature = 'mm:run-map-issues-push';

    protected $description = 'Run the /map-issues "Push Shopify inventory" button (one marketplace at a time)';

    public function handle(MapIssuesPushRunner $runner): int
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '2048M');

        $run = MapIssuesPushRun::current();
        if (! MapIssuesPushRun::claimable($run)) {
            return self::SUCCESS;
        }

        $this->info('Running /map-issues push '.$run['id'].' ('.count($run['channels']).' channels)');
        $runner->run((string) $run['id']);

        return self::SUCCESS;
    }
}
