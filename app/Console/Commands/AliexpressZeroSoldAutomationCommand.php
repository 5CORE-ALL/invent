<?php

namespace App\Console\Commands;

use App\Services\AliexpressZeroSoldAutomationService;
use App\Support\AliexpressZeroSoldAutomation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * 0 Sold Automation for AliExpress: no sale in 30 days and stock = the SKU's price is cut by the configured %; when it
 * sells (or the switch goes OFF) the old price is put back. Scheduled every 10 minutes (see Kernel) and right after the
 * 30-minute order sync. The switch is OFF by default, so no price is touched until it is turned on.
 */
class AliexpressZeroSoldAutomationCommand extends Command
{
    protected $signature = 'aliexpress:zero-sold-automation
        {--dry-run : Compute and print the plan only. Nothing is sent to AliExpress and nothing is saved (works while the switch is OFF)}
        {--removals-only : Only put prices back (sold SKUs). Never cuts a SKU}
        {--max= : Max SKUs changed per run (default from config, put-backs first)}
        {--enable : Turn 0 Sold Automation ON (settings only, no AliExpress call)}
        {--disable : Turn 0 Sold Automation OFF (settings only). The next run puts every cut price back}
        {--status : Show the switch, the SKUs on the cut and the last scheduled run}';

    protected $description = 'AliExpress 0-sold automation (price cut): no sale in 30 days cuts the price, a sale puts it back.';

    public function handle(): int
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        if ($this->option('enable') || $this->option('disable')) {
            if ($this->option('enable') && $this->option('disable')) {
                $this->error('Use either --enable or --disable.');

                return self::FAILURE;
            }
            AliexpressZeroSoldAutomation::set((bool) $this->option('enable'));
            $this->info('0 Sold Automation for AliExpress is now '.($this->option('enable') ? 'ON' : 'OFF').'.');

            return self::SUCCESS;
        }

        if ($this->option('status')) {
            $last = AliexpressZeroSoldAutomation::snapshot('last_run') ?? Cache::get(AliexpressZeroSoldAutomationService::lastRunCacheKey());
            $s = AliexpressZeroSoldAutomation::get();
            $this->line(sprintf(
                'aliexpress: 0 Sold Automation %s (%d%%, scope %s) | SKUs on the cut: %d | last scheduled run: %s',
                $s['enabled'] ? 'ON' : 'OFF',
                $s['pct'],
                $s['scope'],
                count(AliexpressZeroSoldAutomation::members()),
                is_array($last) ? ($last['finished_at'] ?? '?').' status='.($last['status'] ?? '?').' cut='.($last['enrolled'] ?? 0).' put back='.($last['removed'] ?? 0).' failed='.($last['failed'] ?? 0) : 'none recorded'
            ));

            return self::SUCCESS;
        }

        $maxOpt = $this->option('max');
        $max = ($maxOpt !== null && $maxOpt !== '') ? max(1, (int) $maxOpt) : null;
        $dry = (bool) $this->option('dry-run');

        $stats = (new AliexpressZeroSoldAutomationService())->run(
            $dry,
            (bool) $this->option('removals-only'),
            $max,
            fn (string $msg) => $this->line($msg)
        );
        if ($dry) {
            foreach (array_slice($stats['planned'], 0, 25) as $p) {
                $this->line(sprintf('  DRY %-8s %s  $%s -> $%s  L30=%s INV=%s  (%s)', strtoupper($p['action']), $p['sku'], number_format((float) $p['price'], 2), number_format((float) ($p['cut'] ?? $p['to'] ?? 0), 2), $p['sold_l30'] + 0, $p['inv'] + 0, $p['reason']));
            }
            if (count($stats['planned']) > 25) {
                $this->line('  ... '.(count($stats['planned']) - 25).' more planned changes');
            }
            $this->line(sprintf('  would cut %d, change %d, put back %d (released: %d)', $stats['to_enrol'], $stats['to_update'], $stats['to_remove'], $stats['released']));
        }
        foreach (array_slice($stats['errors'], 0, 10) as $err) {
            $this->warn('  · '.$err);
        }

        return (! $dry && $stats['status'] === 'failed') ? self::FAILURE : self::SUCCESS;
    }
}
