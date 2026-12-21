<?php

namespace App\Console\Commands;

use App\Services\ImageMasterMissingHistoryService;
use Illuminate\Console\Command;

class ImageMasterSnapshotMissingCommand extends Command
{
    protected $signature = 'image-master:snapshot-missing {--backfill : Also estimate the earlier days from the Image Master activity log (never overwrites a real snapshot)}';

    protected $description = 'Save today\'s Missing images count for the /image-master rolling history graph.';

    public function handle(ImageMasterMissingHistoryService $service): int
    {
        if ($this->option('backfill')) {
            $this->info('Estimated days written: '.$service->backfill());
        }

        $c = $service->record();
        if ($c === null) {
            $this->error('Could not save the Missing images snapshot (see the log).');

            return self::FAILURE;
        }
        $this->info("Missing images {$c['missing_images']} | with 14+ images {$c['with_images']} | total {$c['total']}");

        return self::SUCCESS;
    }
}
