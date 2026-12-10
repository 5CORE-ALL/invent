<?php

namespace App\Console\Commands;

use App\Models\MarketplaceSyncSettings;
use App\Services\MarketplaceManager\CjDropshippingProductSyncService;
use Illuminate\Console\Command;

class SyncCjDropshippingStock extends Command
{
    protected $signature = 'cjdropshipping:sync-stock
                            {--force : Run even if the stock read is Off in the CJ settings}';

    protected $description = 'Read the CJ Dropshipping products, variants and CJ warehouse stock (read-only).';

    public function handle(CjDropshippingProductSyncService $sync): int
    {
        if (! $this->option('force') && ! (bool) (MarketplaceSyncSettings::getFor('cjdropshipping')['inventory']['stock_pull'] ?? true)) {
            $this->info('Skipped: CJ stock read is Off in the CJ Dropshipping settings.');

            return self::SUCCESS;
        }

        $products = $sync->syncProducts();
        $products['success'] ? $this->info($products['message']) : $this->error($products['message']);
        if (! $products['success']) {
            return self::FAILURE;
        }

        $stock = $sync->syncStock();
        $stock['success'] ? $this->info($stock['message']) : $this->error($stock['message']);

        return $stock['success'] ? self::SUCCESS : self::FAILURE;
    }
}
