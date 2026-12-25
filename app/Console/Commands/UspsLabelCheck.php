<?php

namespace App\Console\Commands;

use App\Services\Shipping\Providers\UspsRateProvider;
use Illuminate\Console\Command;

class UspsLabelCheck extends Command
{
    protected $signature = 'usps:label-check';

    protected $description = 'Test the USPS API login and payment account used to buy labels (buys nothing)';

    public function handle(UspsRateProvider $usps): int
    {
        $failed = false;
        foreach ($usps->selfTest() as $step) {
            $this->line(($step['ok'] ? '[ OK ] ' : '[FAIL] ').$step['step'].': '.$step['detail']);
            $failed = $failed || ! $step['ok'];
        }
        if ($failed) {
            $this->newLine();
            $this->warn('USPS labels need: USPS_CONSUMER_KEY/SECRET (API app with the Labels and Payments products added), plus USPS_CRID, USPS_MID, USPS_MANIFEST_MID and USPS_EPS_ACCOUNT from the USPS Business Customer Gateway.');
        } else {
            $this->info('USPS is ready to buy labels from Label Studio.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
