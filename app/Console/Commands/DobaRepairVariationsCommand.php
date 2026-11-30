<?php

namespace App\Console\Commands;

use App\Services\DobaApiService;
use Illuminate\Console\Command;

/**
 * Re-sync the variation values (color etc.) of a Doba product without touching images:
 *
 *   php artisan doba:repair-variations "CAPO AL BLU"
 */
class DobaRepairVariationsCommand extends Command
{
    protected $signature = 'doba:repair-variations {sku : Any seller SKU of the product}';

    protected $description = 'Re-send a Doba product so each SKU gets its own correct variation value (derived from the SKU code)';

    public function handle(DobaApiService $doba): int
    {
        $res = $doba->repairVariations((string) $this->argument('sku'));
        $this->line(json_encode($res, JSON_UNESCAPED_SLASHES));

        return ! empty($res['success']) ? self::SUCCESS : self::FAILURE;
    }
}
