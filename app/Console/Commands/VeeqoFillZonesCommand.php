<?php

namespace App\Console\Commands;

use App\Models\VeeqoBillingShipment;
use App\Services\Veeqo\VeeqoBillingZoneFill;
use Illuminate\Console\Command;

class VeeqoFillZonesCommand extends Command
{
    protected $signature = 'veeqo:fill-zones';

    protected $description = 'Save the customer zone on Veeqo billing shipments (for the Zone filter)';

    public function handle(): int
    {
        app(VeeqoBillingZoneFill::class)->fill(VeeqoBillingShipment::query());
        $this->info('Zones filled.');

        return self::SUCCESS;
    }
}
