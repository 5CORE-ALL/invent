<?php

namespace App\Console\Commands;

use App\Services\Shipping\Providers\FedexRateProvider;
use Illuminate\Console\Command;

class FedexLabelCheck extends Command
{
    protected $signature = 'fedex:check';

    protected $description = 'Test the FedEx API login, account number and a sample rate used by Label Studio (buys nothing)';

    public function handle(FedexRateProvider $fedex): int
    {
        $failed = false;
        foreach ($fedex->selfTest() as $step) {
            $this->line(($step['ok'] ? '[ OK ] ' : '[FAIL] ').$step['step'].': '.$step['detail']);
            $failed = $failed || ! $step['ok'];
        }
        if ($failed) {
            $this->newLine();
            $this->warn('FedEx needs FEDEX_CLIENT_ID / FEDEX_CLIENT_SECRET from a FedEx developer project with Rates & Transit Times and Ship enabled, FEDEX_ACCOUNT_NUMBER, and FEDEX_API_BASE=https://apis.fedex.com.');
        } else {
            $this->info('FedEx is ready for Label Studio.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
