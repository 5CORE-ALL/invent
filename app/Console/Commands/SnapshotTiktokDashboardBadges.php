<?php

namespace App\Console\Commands;

use App\Services\TikTokDashboardBadges;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Saves today's value of every badge on /tiktok-dashboard (rolling history behind the dots and
 * the click-for-chart). Opening the page also saves it; this makes sure a day nobody opens the
 * page still gets a point. Re-running the same day overwrites that day's rows.
 */
class SnapshotTiktokDashboardBadges extends Command
{
    protected $signature = 'tiktok:snapshot-dashboard-badges {--keep=1100 : Delete snapshots older than this many days}';

    protected $description = 'Save today\'s badge history snapshot of /tiktok-dashboard and prune old days';

    public function handle(): int
    {
        $saved = TikTokDashboardBadges::snapshot();
        $pruned = TikTokDashboardBadges::prune((int) $this->option('keep'));
        $n = array_sum(array_map('count', $saved));
        $msg = "saved {$n} badge values for " . TikTokDashboardBadges::dataDate() . ", pruned {$pruned}";
        $this->info($msg);
        Log::info('tiktok:snapshot-dashboard-badges ' . $msg);

        return 0;
    }
}
