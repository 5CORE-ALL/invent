<?php

namespace App\Console\Commands;

use App\Support\Marketplace\LmpTotalHistory;
use App\Support\Marketplace\PriceGtLmpChannelCounts;
use Illuminate\Console\Command;

class SnapshotPriceGtLmpHistory extends Command
{
    protected $signature = 'lmp-issues:snapshot-history';

    protected $description = 'Save today\'s LMP Issues total (Price > LMP) for the /price-gt-lmp history dot.';

    public function handle(): int
    {
        $total = PriceGtLmpChannelCounts::totalCount(false);
        LmpTotalHistory::lmpIssues()->record($total);
        $this->info('LMP Issues: '.$total);

        return self::SUCCESS;
    }
}
