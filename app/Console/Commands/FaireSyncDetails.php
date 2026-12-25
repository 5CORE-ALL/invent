<?php

namespace App\Console\Commands;

use App\Services\MarketplaceManager\FaireListingPublishService;
use Illuminate\Console\Command;

/**
 * Sends the master description, the item specifics of Faire Item Data and the Dim/Wt Master weight and size to SKUs
 * that are already on Faire (a product created earlier without them).
 */
class FaireSyncDetails extends Command
{
    protected $signature = 'faire:sync-details {skus* : SKUs already on Faire, e.g. "RM 8 BG PAIR"}';

    protected $description = 'Update description, item specifics and weight / dimensions of existing Faire products';

    public function handle(FaireListingPublishService $service): int
    {
        $res = $service->syncDetailsForSkus((array) $this->argument('skus'));
        $this->line($res['message']);

        return $res['success'] ? self::SUCCESS : self::FAILURE;
    }
}
