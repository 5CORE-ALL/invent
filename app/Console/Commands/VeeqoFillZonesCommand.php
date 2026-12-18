<?php

namespace App\Console\Commands;

use App\Models\VeeqoBillingShipment;
use App\Services\Veeqo\VeeqoBillingZoneFill;
use Illuminate\Console\Command;

class VeeqoFillZonesCommand extends Command
{
    protected $signature = 'veeqo:fill-zones';

    protected $description = 'Save customer zone, Ship 2B Recd, weight and qty on Veeqo billing shipments (for the Zone filter and sorting)';

    public function handle(): int
    {
        $fill = app(VeeqoBillingZoneFill::class);
        $fill->fill(VeeqoBillingShipment::query());
        $fill->fillCalc(VeeqoBillingShipment::query());
        $this->info('Zones and Ship 2B Recd / weight / qty filled.');

        return self::SUCCESS;
    }
}
