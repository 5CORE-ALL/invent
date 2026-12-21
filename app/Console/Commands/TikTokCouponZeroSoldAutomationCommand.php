<?php

namespace App\Console\Commands;

use App\Services\TikTokCouponZeroSoldAutomationService;
use App\Services\TikTokPromotionApiService;
use App\Services\TikTokZeroSoldAutomationService;
use App\Support\TikTokCouponZeroSoldAutomation;
use App\Support\TikTokZeroSoldAutomation;
use Illuminate\Console\Command;

/**
 * 0 Sold COUPON automation for TikTok 1 / TikTok 2: a real TikTok voucher for the products with no sale in 30 days (TT L30 = 0
 * adds the product, TT L30 >= 1 takes it off). Scheduled every 10 minutes per account (see Kernel). The account's own switch is
 * OFF by default, so nothing is sent to TikTok until it is turned on with --enable.
 *
 * It replaces the price-cut automation (tiktok:zero-sold-automation) on an account: the voucher would stack on the price cut, so
 * --enable refuses while the price-cut switch is ON. --retire-price-cut turns that switch OFF and ends its "Zero sold" activity.
 */
class TikTokCouponZeroSoldAutomationCommand extends Command
{
    protected $signature = 'tiktok:coupon-zero-sold
        {channel : tiktok or tiktok2}
        {--dry-run : Compute and print the plan only. Nothing is sent to TikTok and nothing is saved (works while the switch is OFF)}
        {--removals-only : Only take products OFF the voucher. Never adds a product}
        {--max= : Max products added or removed per run (default from config, removals first)}
        {--pct= : With --enable: percent off for the NEXT voucher that is created (1-80)}
        {--enable : Turn 0 Sold Coupon ON for the account (settings only, no TikTok call)}
        {--disable : Turn 0 Sold Coupon OFF for the account (settings only)}
        {--end-vouchers : With --disable: also deactivate our running / scheduled vouchers (cannot be undone)}
        {--retire-price-cut : With --enable: first turn the price-cut automation OFF and deactivate its "Zero sold" activity}
        {--status : Show the switch and the last scheduled run}';

    protected $description = 'TikTok 0-sold COUPON automation (real voucher on the 0-sold products): TT L30 = 0 adds, TT L30 >= 1 removes.';

    public function handle(): int
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $channel = strtolower(trim((string) $this->argument('channel')));
        if (! in_array($channel, TikTokZeroSoldAutomation::CHANNELS, true)) {
            $this->error('channel must be one of: '.implode(', ', TikTokZeroSoldAutomation::CHANNELS));

            return self::FAILURE;
        }

        if ($this->option('status')) {
            $last = TikTokCouponZeroSoldAutomation::lastRun($channel);
            $s = TikTokCouponZeroSoldAutomation::get($channel);
            $this->line(sprintf(
                '%s: 0 Sold Coupon %s (%d%%) | price-cut automation %s | last scheduled run: %s',
                $channel,
                $s['enabled'] ? 'ON' : 'OFF',
                $s['pct'],
                TikTokZeroSoldAutomation::isEnabled($channel) ? 'ON' : 'OFF',
                is_array($last)
                    ? ($last['finished_at'] ?? '?').' status='.($last['status'] ?? '?').' enrolled='.($last['enrolled'] ?? 0).' removed='.($last['removed'] ?? 0).' failed='.($last['failed'] ?? 0).' vouchers='.($last['vouchers'] ?? 0)
                    : 'none recorded'
            ));

            return self::SUCCESS;
        }

        if ($this->option('enable') && $this->option('disable')) {
            $this->error('Use --enable or --disable, not both.');

            return self::FAILURE;
        }

        if ($this->option('enable')) {
            if ($this->option('retire-price-cut')) {
                $this->retirePriceCut($channel);
            } elseif (TikTokZeroSoldAutomation::isEnabled($channel)) {
                $this->error('The price-cut automation is still ON for '.$channel.': a voucher on top of it would stack the two discounts. Turn it off first, or add --retire-price-cut.');

                return self::FAILURE;
            }
            $pct = $this->option('pct');
            TikTokCouponZeroSoldAutomation::save($channel, true, ($pct !== null && $pct !== '') ? (int) $pct : null);
            $this->info('0 Sold Coupon for '.$channel.' is now ON ('.TikTokCouponZeroSoldAutomation::get($channel)['pct'].'%).');

            return self::SUCCESS;
        }

        if ($this->option('disable')) {
            TikTokCouponZeroSoldAutomation::save($channel, false);
            $this->info('0 Sold Coupon for '.$channel.' is now OFF.');
            if ($this->option('end-vouchers')) {
                $this->endVouchers($channel);
            }

            return self::SUCCESS;
        }

        $maxOpt = $this->option('max');
        $max = ($maxOpt !== null && $maxOpt !== '') ? max(1, (int) $maxOpt) : null;
        $dry = (bool) $this->option('dry-run');

        $stats = (new TikTokCouponZeroSoldAutomationService($channel))->run(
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
            $this->line(sprintf('  would add %d, remove %d (products on our vouchers with no row: %d)', $stats['to_enrol'], $stats['to_remove'], $stats['orphans']));
        }
        foreach (array_slice($stats['errors'], 0, 10) as $err) {
            $this->warn('  · '.$err);
        }

        return (! $dry && $stats['status'] === 'failed') ? self::FAILURE : self::SUCCESS;
    }

    /** Price-cut automation OFF, and its "Zero sold" activity deactivated (the voucher takes over those products). */
    private function retirePriceCut(string $channel): void
    {
        TikTokZeroSoldAutomation::set($channel, false);
        $this->info('Price-cut automation for '.$channel.' is now OFF.');
        $api = new TikTokPromotionApiService($channel === 'tiktok2' ? app(\App\Services\TikTok2ShopService::class) : app(\App\Services\TikTokShopService::class));
        foreach (['ONGOING', 'NOT_START'] as $status) {
            $res = $api->searchActivities('DIRECT_DISCOUNT', $status);
            if (empty($res['success'])) {
                $this->warn('  could not list activities: '.$res['message']);

                continue;
            }
            foreach ($res['activities'] as $a) {
                $title = (string) ($a['title'] ?? '');
                if (! str_starts_with($title, TikTokZeroSoldAutomationService::TITLE_PREFIX)) {
                    continue;
                }
                $id = (string) ($a['id'] ?? $a['activity_id'] ?? '');
                $r = $api->deactivate($id);
                $this->line('  '.($r['success'] ? 'deactivated' : 'FAILED').' activity '.$id.' ('.$title.')'.($r['success'] ? '' : ': '.$r['message']));
            }
        }
    }

    private function endVouchers(string $channel): void
    {
        $service = new class($channel) extends TikTokCouponZeroSoldAutomationService
        {
            /** @return list<array<string, mixed>> */
            public function vouchers(): array
            {
                return $this->managedVouchers();
            }

            public function endOne(string $id): array
            {
                return $this->api()->deactivateCoupon($id);
            }
        };
        foreach ($service->vouchers() as $v) {
            $r = $service->endOne($v['id']);
            $this->line('  '.($r['success'] ? 'deactivated' : 'FAILED').' voucher '.$v['id'].' ('.$v['title'].')'.($r['success'] ? '' : ': '.$r['message']));
        }
    }
}
