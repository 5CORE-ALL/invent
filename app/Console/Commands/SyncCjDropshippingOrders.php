<?php

namespace App\Console\Commands;

use App\Services\MarketplaceManager\CjDropshippingOrderSyncService;
use Illuminate\Console\Command;

class SyncCjDropshippingOrders extends Command
{
    protected $signature = 'cjdropshipping:sync-orders
                            {--pages=5 : Newest pages of 200 orders to read}
                            {--full : Read the whole order history}
                            {--force : Run even if Fetch orders is Off in the CJ settings}';

    protected $description = 'Pull the orders of the CJ Dropshipping account into cj_orders (each tagged with its marketplace).';

    public function handle(CjDropshippingOrderSyncService $sync): int
    {
        if (! $this->option('force') && ! \App\Models\MarketplaceSyncSettings::canFetchOrders('cjdropshipping')) {
            $this->info('Skipped: Fetch orders is Off in the CJ Dropshipping settings.');

            return self::SUCCESS;
        }

        $maxPages = $this->option('full') ? null : max(1, (int) $this->option('pages'));

        $result = $sync->sync($maxPages, function (int $page, int $fetched, int $total) {
            $this->line("page {$page}: {$fetched} / {$total}");
        });

        $result['success'] ? $this->info($result['message']) : $this->error($result['message']);

        return $result['success'] ? self::SUCCESS : self::FAILURE;
    }
}
