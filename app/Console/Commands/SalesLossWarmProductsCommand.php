<?php

namespace App\Console\Commands;

use App\Http\Controllers\Channels\SalesLossOrderController;
use Illuminate\Console\Command;

/**
 * Builds the /price-increase rows the Sales Loss Order modal reads (INV, L30, Dil%, LMP by channel, SPRICE $), so the
 * modal does not have to build the whole table on first open.
 */
class SalesLossWarmProductsCommand extends Command
{
    protected $signature = 'sales-loss:warm-products';

    protected $description = 'Warm the /price-increase rows used by the Sales Loss Order loss modal';

    public function handle(): int
    {
        $count = app(SalesLossOrderController::class)->warmPriceIncreaseRows();
        if ($count < 1) {
            $this->error('No /price-increase rows were cached.');

            return 1;
        }
        $this->info($count.' SKUs cached.');

        return 0;
    }
}
