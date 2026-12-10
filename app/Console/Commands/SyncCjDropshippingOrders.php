<?php

namespace App\Console\Commands;

use App\Services\MarketplaceManager\CjDropshippingOrderSyncService;
use Illuminate\Console\Command;

class SyncCjDropshippingOrders extends Command
{
    protected $signature = 'cjdropshipping:sync-orders
                            {--pages=5 : Newest pages of 200 orders to read}
                            {--full : Read the whole order history}';

    protected $description = 'Pull the orders of the CJ Dropshipping account into cj_orders (each tagged with its marketplace).';

    public function handle(CjDropshippingOrderSyncService $sync): int
    {
        $maxPages = $this->option('full') ? null : max(1, (int) $this->option('pages'));

        $result = $sync->sync($maxPages, function (int $page, int $fetched, int $total) {
            $this->line("page {$page}: {$fetched} / {$total}");
        });

        $result['success'] ? $this->info($result['message']) : $this->error($result['message']);

        return $result['success'] ? self::SUCCESS : self::FAILURE;
    }
}
