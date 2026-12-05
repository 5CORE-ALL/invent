<?php

namespace App\Console\Commands;

use App\Support\IncentiveLifecycle;
use Illuminate\Console\Command;

class CloseExpiredIncentives extends Command
{
    protected $signature = 'incentives:close-expired';

    protected $description = 'Make incentives inactive once their cutoff date has passed, and ask people left with no active incentive to request a new one';

    public function handle(): int
    {
        if (! IncentiveLifecycle::ready()) {
            $this->warn('Incentive columns are not ready (run migrations).');

            return self::SUCCESS;
        }

        $closed = IncentiveLifecycle::closeExpired();
        $this->info('Incentives closed (cutoff passed): '.$closed->count().'.');

        return self::SUCCESS;
    }
}
