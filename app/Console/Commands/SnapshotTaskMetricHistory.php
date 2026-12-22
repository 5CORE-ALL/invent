<?php

namespace App\Console\Commands;

use App\Http\Controllers\TaskController;
use Illuminate\Console\Command;

class SnapshotTaskMetricHistory extends Command
{
    protected $signature = 'tasks:snapshot-metrics {--backfill=0 : Also fill missing past TAT days (up to 120)}';

    protected $description = 'Save every team member\'s TAT and ETC P for today (feeds their history dots on /tasks/summary)';

    public function handle(): int
    {
        $r = app(TaskController::class)->snapshotTaskMetrics((int) $this->option('backfill'));
        $this->info("Saved TAT for {$r['tat']} and ETC P for {$r['etc_p']} member(s); added {$r['backfilled']} past TAT day(s).");

        return self::SUCCESS;
    }
}
