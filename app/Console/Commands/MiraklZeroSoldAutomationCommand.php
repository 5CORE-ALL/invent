<?php

namespace App\Console\Commands;

use App\Support\MiraklZeroSoldAutomation as Mz;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * 0 Sold Automation for the Mirakl channels (Best Buy, Macy's): no sale in 30 days and stock = a Mirakl discount price of
 * the configured %; when the SKU sells (or the switch goes OFF) the discount is taken off. Scheduled every 10 minutes (see
 * Kernel) and right after the 30-minute order sync. The switch is OFF by default, so no price is touched until it is turned on.
 */
class MiraklZeroSoldAutomationCommand extends Command
{
    protected $signature = 'mirakl:zero-sold-automation
        {channel : bestbuy | macys | shein | reverb}
        {--dry-run : Compute and print the plan only. Nothing is sent and nothing is saved (works while the switch is OFF)}
        {--removals-only : Only take discounts off (sold SKUs). Never discounts a SKU}
        {--max= : Max SKUs changed per run (default from config, take-offs first)}
        {--enable : Turn 0 Sold Automation ON for this channel (settings only, no marketplace call)}
        {--disable : Turn 0 Sold Automation OFF (settings only). The next run takes every discount of this automation off}
        {--status : Show the switch, the SKUs on a discount and the last scheduled run}';

    protected $description = 'Best Buy / Macy\'s (Mirakl discount price) and Shein (sale price) 0-sold automation: no sale in 30 days gets a discount, a sale takes it off.';

    protected function channelName(): string
    {
        return strtolower(trim((string) $this->argument('channel')));
    }

    public function handle(): int
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $channel = $this->channelName();
        $channel = ['macy' => 'macys', "macy's" => 'macys', 'bestbuyusa' => 'bestbuy'][$channel] ?? $channel;
        if (! Mz::known($channel)) {
            $this->error('Unknown channel "'.$channel.'". Use bestbuy, macys, shein or reverb.');

            return self::FAILURE;
        }
        $label = Mz::CHANNELS[$channel]['label'];

        if ($this->option('enable') || $this->option('disable')) {
            if ($this->option('enable') && $this->option('disable')) {
                $this->error('Use either --enable or --disable.');

                return self::FAILURE;
            }
            Mz::save($channel, (bool) $this->option('enable'));
            $this->info('0 Sold Automation for '.$label.' is now '.($this->option('enable') ? 'ON' : 'OFF').'.');

            return self::SUCCESS;
        }

        $service = Mz::service($channel);

        if ($this->option('status')) {
            $last = Mz::snapshot($channel, 'last_run') ?? Cache::get($service::lastRunCacheKey($channel));
            $s = Mz::get($channel);
            $this->line(sprintf(
                '%s: 0 Sold Automation %s (%d%%, scope %s) | SKUs on a discount: %d | last scheduled run: %s',
                $channel,
                $s['enabled'] ? 'ON' : 'OFF',
                $s['pct'],
                $s['scope'],
                count($service->members()),
                is_array($last) ? ($last['finished_at'] ?? '?').' status='.($last['status'] ?? '?').' cut='.($last['enrolled'] ?? 0).' taken off='.($last['removed'] ?? 0).' failed='.($last['failed'] ?? 0) : 'none recorded'
            ));

            return self::SUCCESS;
        }

        $maxOpt = $this->option('max');
        $max = ($maxOpt !== null && $maxOpt !== '') ? max(1, (int) $maxOpt) : null;
        $dry = (bool) $this->option('dry-run');

        $stats = $service->run($dry, (bool) $this->option('removals-only'), $max, fn (string $msg) => $this->line($msg));
        if ($dry) {
            foreach (array_slice($stats['planned'], 0, 25) as $p) {
                $this->line(sprintf('  DRY %-8s %s  $%s -> $%s  L30=%s INV=%s  (%s)', strtoupper($p['action']), $p['sku'], number_format((float) $p['price'], 2), number_format((float) ($p['cut'] ?? $p['to'] ?? 0), 2), $p['sold_l30'] + 0, $p['inv'] + 0, $p['reason']));
            }
            if (count($stats['planned']) > 25) {
                $this->line('  ... '.(count($stats['planned']) - 25).' more planned changes');
            }
            $this->line(sprintf('  would discount %d, change %d, take off %d (released: %d)', $stats['to_enrol'], $stats['to_update'], $stats['to_remove'], $stats['released']));
        }
        foreach (array_slice($stats['errors'], 0, 10) as $err) {
            $this->warn('  · '.$err);
        }

        return (! $dry && $stats['status'] === 'failed') ? self::FAILURE : self::SUCCESS;
    }
}
