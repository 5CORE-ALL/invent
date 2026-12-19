<?php

namespace App\Console\Commands;

use App\Services\TikTokZeroSoldAutomationService;
use App\Support\TikTokZeroSoldAutomation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * 0 Sold Automation for TikTok 1 / TikTok 2: TT L30 = 0 puts the SKU in the "Zero sold" Product Discount activity,
 * TT L30 >= 1 takes it out. Scheduled every 10 minutes per account (see Kernel). The account's own switch is OFF by
 * default, so nothing is sent to TikTok until it is turned on with --enable.
 */
class TikTokZeroSoldAutomationCommand extends Command
{
    protected $signature = 'tiktok:zero-sold-automation
        {channel=all : tiktok, tiktok2 or all}
        {--dry-run : Compute and print the plan only. Nothing is sent to TikTok and nothing is saved (works while the switch is OFF)}
        {--removals-only : Only take SKUs OFF the discount. Never adds a SKU}
        {--max= : Max SKUs sent to TikTok per account per run (default from config, removals first)}
        {--enable : Turn 0 Sold Automation ON for the account (settings only, no TikTok call). Needs a single channel}
        {--disable : Turn 0 Sold Automation OFF for the account (settings only). Needs a single channel}
        {--status : Show the switch and the last scheduled run per account}';

    protected $description = 'TikTok 0-sold automation (Product Discount activity): TT L30 = 0 enrols, TT L30 >= 1 removes.';

    public function handle(): int
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $arg = strtolower(trim((string) $this->argument('channel')));
        $channels = $arg === 'all' || $arg === '' ? TikTokZeroSoldAutomation::CHANNELS : [$arg];
        foreach ($channels as $c) {
            if (! in_array($c, TikTokZeroSoldAutomation::CHANNELS, true)) {
                $this->error('channel must be one of: '.implode(', ', TikTokZeroSoldAutomation::CHANNELS).' or all');

                return self::FAILURE;
            }
        }

        if ($this->option('enable') || $this->option('disable')) {
            if (count($channels) !== 1 || ($this->option('enable') && $this->option('disable'))) {
                $this->error('Use --enable or --disable with exactly one channel (tiktok or tiktok2). Accounts are never switched together.');

                return self::FAILURE;
            }
            TikTokZeroSoldAutomation::set($channels[0], (bool) $this->option('enable'));
            $this->info('0 Sold Automation for '.$channels[0].' is now '.($this->option('enable') ? 'ON' : 'OFF').'.');

            return self::SUCCESS;
        }

        if ($this->option('status')) {
            foreach ($channels as $c) {
                $last = TikTokZeroSoldAutomation::snapshot($c, 'last_run') ?? Cache::get('tiktok-zero-sold-automation:last-run:'.$c);
                $this->line(sprintf(
                    '%s: 0 Sold Automation %s | last scheduled run: %s',
                    $c,
                    TikTokZeroSoldAutomation::isEnabled($c) ? 'ON' : 'OFF',
                    is_array($last) ? ($last['finished_at'] ?? '?').' status='.($last['status'] ?? '?').' enrolled='.($last['enrolled'] ?? 0).' removed='.($last['removed'] ?? 0).' failed='.($last['failed'] ?? 0) : 'none recorded'
                ));
            }

            return self::SUCCESS;
        }

        $maxOpt = $this->option('max');
        $max = ($maxOpt !== null && $maxOpt !== '') ? max(1, (int) $maxOpt) : null;
        $dry = (bool) $this->option('dry-run');
        $failed = false;
        foreach ($channels as $channel) {
            $stats = (new TikTokZeroSoldAutomationService($channel))->run(
                $dry,
                (bool) $this->option('removals-only'),
                $max,
                fn (string $msg) => $this->line($msg)
            );
            if ($dry) {
                foreach (array_slice($stats['planned'], 0, 25) as $p) {
                    $this->line(sprintf('  DRY %-7s %s  TT L30=%s INV=%s  (%s)', strtoupper($p['action']), $p['sku'], $p['tt_l30'] + 0, $p['inv'] + 0, $p['reason']));
                }
                if (count($stats['planned']) > 25) {
                    $this->line('  ... '.(count($stats['planned']) - 25).' more planned changes');
                }
                $this->line(sprintf('  would enrol %d, remove %d (orphans in our activity: %d)', $stats['to_enrol'], $stats['to_remove'], $stats['orphans']));
            }
            foreach (array_slice($stats['errors'], 0, 10) as $err) {
                $this->warn('  · '.$err);
            }
            if (! $dry && $stats['status'] === 'failed') {
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
