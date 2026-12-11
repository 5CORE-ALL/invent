<?php

namespace App\Console\Commands;

use App\Http\Controllers\FacebookAllAdsSheetController;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Saves today's per-campaign snapshot behind the rolling history of every badge on
 * /facebook-all-ads-sheet (L30 Enabled + L30 All: count, budget, impressions … lifetime).
 *
 * The snapshot is written whenever the sheet is computed (page open, push, verify), but a day
 * nobody opens the page would otherwise have no history point. Scheduled daily — once after
 * the nightly Meta syncs and once just before the Pacific-time day ends, so the last value of
 * each day is the end-of-day state. Re-running the same day overwrites that day's rows.
 * Snapshots older than --keep days are pruned (rolling window).
 */
class SnapshotFacebookBadges extends Command
{
    protected $signature = 'facebook:snapshot-badges
                            {--keep=1100 : Delete snapshots older than this many days (rolling window)}';

    protected $description = 'Save today\'s badge history snapshot of /facebook-all-ads-sheet and prune old days';

    public function handle(): int
    {
        if (! Schema::hasTable('facebook_campaign_metric_snapshots')) {
            $this->error('Table facebook_campaign_metric_snapshots is missing.');

            return 1;
        }

        @set_time_limit(0);

        // Computing the merged view saves the snapshot as its last step.
        $view = app(FacebookAllAdsSheetController::class)->getMergedView(null, null);
        $rows = is_array($view) ? count($view['data'] ?? []) : 0;

        $today = now()->toDateString();
        $saved = DB::table('facebook_campaign_metric_snapshots')->where('snapshot_date', $today)->count();
        $withBadgeCols = Schema::hasColumn('facebook_campaign_metric_snapshots', 'is_active')
            ? DB::table('facebook_campaign_metric_snapshots')->where('snapshot_date', $today)->whereNotNull('is_active')->count()
            : 0;

        $keep = max(60, (int) $this->option('keep'));
        $pruned = DB::table('facebook_campaign_metric_snapshots')
            ->where('snapshot_date', '<', now()->subDays($keep)->toDateString())
            ->delete();

        $msg = "sheet rows {$rows}, snapshot rows for {$today}: {$saved} (with badge columns: {$withBadgeCols}), pruned {$pruned}";
        $this->info($msg);
        Log::info('facebook:snapshot-badges ' . $msg);

        return $saved > 0 ? 0 : 1;
    }
}
