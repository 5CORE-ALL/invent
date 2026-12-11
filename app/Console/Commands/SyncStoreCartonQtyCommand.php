<?php

namespace App\Console\Commands;

use App\Services\StoreCartonQtySync;
use Illuminate\Console\Command;

class SyncStoreCartonQtyCommand extends Command
{
    protected $signature = 'b5c:sync-carton-qty';

    protected $description = 'Copy Dim Wt CTN carton quantities onto the Business 5 Core store';

    public function handle(StoreCartonQtySync $sync): int
    {
        $stats = $sync->syncAll();
        $this->info(sprintf(
            'Updated %d, unchanged %d, skipped %d, failed %d',
            $stats['pushed'],
            $stats['unchanged'],
            $stats['skipped'],
            $stats['failed']
        ));

        return 0;
    }
}
