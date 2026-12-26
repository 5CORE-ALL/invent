<?php

namespace App\Console\Commands;

use App\Services\CjSupplierOrderSyncService;
use Illuminate\Console\Command;

class SyncCjSupplierOrders extends Command
{
    protected $signature = 'cjdropshipping:sync-supplier-orders {--days=90 : How many days of supplier orders to read}';

    protected $description = 'Pull CJ supplier self-shipping and dropshipping sales from the supplier API.';

    public function handle(CjSupplierOrderSyncService $sync): int
    {
        $result = $sync->sync(max(1, (int) $this->option('days')));
        $result['success'] ? $this->info($result['message']) : $this->error($result['message']);

        return $result['success'] ? self::SUCCESS : self::FAILURE;
    }
}
