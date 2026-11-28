<?php

namespace App\Console\Commands;

use App\Services\SheinPromotionService;
use Illuminate\Console\Command;

/**
 * Ends SHEIN percentage-off promotions (set on /promotions) whose end time has passed:
 * the original price is pushed back to SHEIN.
 */
class SheinPromoExpireCommand extends Command
{
    protected $signature = 'shein:promo-expire';

    protected $description = 'Restore the original sale price of SHEIN promotions whose end time has passed.';

    public function handle(SheinPromotionService $service): int
    {
        $r = $service->expireDue();
        $this->info('SHEIN promo expire: removed='.$r['removed'].' failed='.$r['failed']);

        return self::SUCCESS;
    }
}
