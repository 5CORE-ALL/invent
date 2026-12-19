<?php

namespace App\Console\Commands;

use App\Services\EbayCouponAutomationService;
use App\Support\EbayCouponAutomation;
use App\Support\EbayRuleSprice;
use Illuminate\Console\Command;

/**
 * Coupon Automation for eBay 1 / 2 / 3: strict 0-sold coupon (E L30 = 0 enrols, E L30 >= 1 removes, back to 0
 * re-enrols). Scheduled every 10 minutes per account (see Kernel) and run after sales-data updates with
 * --removals-only. Needs only the "Coupon Automation" switch of the account. It does NOT read Push on Reload and
 * never starts a price push or a PRMT job.
 */
class EbayCouponAutomationCommand extends Command
{
    protected $signature = 'ebay:coupon-automation
        {channel=all : ebay1, ebay2, ebay3 or all}
        {--dry-run : Compute and print the plan only. Nothing is sent to eBay and nothing is saved (works while the switch is OFF)}
        {--removals-only : Only take SKUs OFF the coupon. Never adds a SKU}
        {--reconcile-orphans : Also REMOVE ineligible orphans (live on a 0-sold campaign, no saved code). Only after a live ownership check}
        {--max= : Max SKUs sent to eBay per account per run (default 120, removals first)}
        {--enable : Turn Coupon Automation ON for the account (settings only, no eBay call). Needs a single channel}
        {--disable : Turn Coupon Automation OFF for the account (settings only). Needs a single channel}
        {--status : Show the Coupon Automation switch, the page coupon switch and the last scheduled run per account}';

    protected $description = 'Strict 0-sold eBay coupon automation (independent of Push on Reload): EL30 = 0 enrols, EL30 >= 1 removes.';

    public function handle(EbayCouponAutomationService $service): int
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $arg = strtolower(trim((string) $this->argument('channel')));
        $channels = $arg === 'all' || $arg === '' ? EbayRuleSprice::CHANNELS : [$arg];
        foreach ($channels as $c) {
            if (! in_array($c, EbayRuleSprice::CHANNELS, true)) {
                $this->error('channel must be one of: '.implode(', ', EbayRuleSprice::CHANNELS).' or all');

                return self::FAILURE;
            }
        }

        if ($this->option('enable') || $this->option('disable')) {
            if (count($channels) !== 1 || $this->option('enable') && $this->option('disable')) {
                $this->error('Use --enable or --disable with exactly one channel (ebay1, ebay2 or ebay3). Accounts are never switched together.');

                return self::FAILURE;
            }
            EbayCouponAutomation::set($channels[0], (bool) $this->option('enable'));
            $this->info('Coupon Automation for '.$channels[0].' is now '.($this->option('enable') ? 'ON' : 'OFF').'.');

            return self::SUCCESS;
        }

        if ($this->option('status')) {
            foreach ($channels as $c) {
                $last = \Illuminate\Support\Facades\Cache::get('ebay-coupon-automation:last-run:'.$c);
                $this->line(sprintf(
                    '%s: Coupon Automation %s | last scheduled run: %s',
                    $c,
                    EbayCouponAutomation::isEnabled($c) ? 'ON' : 'OFF',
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
            $stats = $service->run(
                $channel,
                $dry,
                (bool) $this->option('removals-only'),
                (bool) $this->option('reconcile-orphans'),
                $max,
                fn (string $msg) => $this->line($msg)
            );
            if ($dry) {
                foreach (array_slice($stats['planned'], 0, 25) as $p) {
                    $this->line(sprintf('  DRY %-7s %s  EL30=%s INV=%s  %s -> %s  (%s)', strtoupper($p['action']), $p['sku'], $p['el30'] + 0, $p['inv'] + 0, $p['saved_code'] ?? 'none', $p['wanted_code'] ?? 'none', $p['reason']));
                }
                if (count($stats['planned']) > 25) {
                    $this->line('  ... '.(count($stats['planned']) - 25).' more planned changes');
                }
                foreach (array_slice($stats['orphan_list'], 0, 15) as $o) {
                    $this->line(sprintf('  ORPHAN %s (item %s) on %s %s, EL30=%s -> %s', $o['sku'], $o['item_id'], $o['campaign'], $o['code'], $o['el30'] + 0, $o['action_needed']));
                }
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
