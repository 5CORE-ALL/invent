<?php

namespace App\Console\Commands;

use App\Services\MarketplaceManager\Temu2LowNroiAutoPush;
use Illuminate\Console\Command;

class Temu2AutoPushLowNroi extends Command
{
    protected $signature = 'temu2:auto-push-low-nroi {--force : Run even when the Auto Push switch on Listing Temu 2 is off} {--preview : Only count what would be set to 0}';

    protected $description = 'Listing Temu 2 Auto Push: set inventory to 0 on Temu 2 for SKUs whose NROI% (at the Temu 2 price) is below 30';

    public function handle(Temu2LowNroiAutoPush $auto): int
    {
        if (! $this->option('force') && ! Temu2LowNroiAutoPush::isEnabled()) {
            $this->line('Auto Push is OFF on Listing Temu 2. Nothing to do.');

            return self::SUCCESS;
        }

        $r = $auto->run((bool) $this->option('preview'));
        $this->info(sprintf(
            'Below 30%%: %d. To set: %d, updated %d, failed %d, skipped/already 0 %d. %s',
            (int) ($r['below_30'] ?? 0),
            (int) ($r['linked'] ?? 0),
            (int) ($r['updated'] ?? 0),
            (int) ($r['failed'] ?? 0),
            (int) ($r['skipped'] ?? 0),
            (string) ($r['message'] ?? '')
        ));

        return self::SUCCESS;
    }
}
