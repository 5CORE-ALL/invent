<?php

namespace App\Console\Commands;

/**
 * 0 Sold Automation for Reverb: the same command as mirakl:zero-sold-automation, fixed to the Reverb channel
 * (no sale in 30 days and stock = a lower listing price; a sale puts the old price back). Scheduled every 10 minutes (see
 * Kernel) and right after the Reverb order sync. The switch is OFF by default, so no price is touched until it is turned on.
 */
class ReverbZeroSoldAutomationCommand extends MiraklZeroSoldAutomationCommand
{
    protected $signature = 'reverb:zero-sold-automation
        {--dry-run : Compute and print the plan only. Nothing is sent and nothing is saved (works while the switch is OFF)}
        {--removals-only : Only put prices back (sold SKUs). Never cuts a SKU}
        {--max= : Max SKUs changed per run (default from config, put-backs first)}
        {--enable : Turn 0 Sold Automation ON for Reverb (settings only, no marketplace call)}
        {--disable : Turn 0 Sold Automation OFF (settings only). The next run puts back every price this automation cut}
        {--status : Show the switch, the SKUs on a cut and the last scheduled run}';

    protected $description = 'Reverb 0-sold automation (listing price): no sale in 30 days gets a price cut, a sale puts the old price back.';

    protected function channelName(): string
    {
        return 'reverb';
    }
}
