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
    protected $signature = 'mm:run-map-issues-push {--status : Show the current run and exit}';

    protected $description = 'Run the /map-issues "Push Shopify inventory" button (one marketplace at a time)';

    public function handle(MapIssuesPushRunner $runner): int
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '2048M');

        $run = MapIssuesPushRun::current();
        if ($this->option('status')) {
            $this->line('State file: '.MapIssuesPushRun::runPath().(is_file(MapIssuesPushRun::runPath()) ? '' : ' (missing)'));
            if ($run === null) {
                $this->line('No run saved. Click the button on /map-issues first.');
            } else {
                $this->line(sprintf('Run %s: %s, started by %s, %d channel(s), last written %ds ago.', $run['id'], $run['status'], $run['by'] ?? '?', count($run['channels'] ?? []), time() - (int) ($run['updated_at'] ?? 0)));
                foreach ($run['channels'] ?? [] as $ch) {
                    $this->line(sprintf('  %-18s %-9s %d fixed, %d failed %s', $ch['label'], $ch['status'], $ch['fixed'] ?? 0, $ch['failed'] ?? 0, $ch['note'] ?? ''));
                }
            }

            return self::SUCCESS;
        }
        if (! MapIssuesPushRun::claimable($run)) {
            return self::SUCCESS;
        }

        $this->info('Running /map-issues push '.$run['id'].' ('.count($run['channels']).' channels)');
        $runner->run((string) $run['id']);

        return self::SUCCESS;
    }
}
