<?php

namespace App\Console\Commands;

use App\Services\ChannelSlabPromoService;
use Illuminate\Console\Command;

/**
 * Dil vs PRMT slabs → PRMT% on every SKU, and (with --push) the live promotion, for Shopify B2B, Shopify B2C, SHEIN.
 * TikTok 1 / 2: PRMT% only. "Save & Apply" on /promotions runs this.
 */
class ChannelSlabPromoCommand extends Command
{
    protected $signature = 'promo:slab-apply
        {channel : shopify_b2b, shopify_b2c, shein, bestbuy, macys, newegg, tiktok or tiktok2}
        {--dry-run : Compute only. Nothing is saved or pushed}
        {--push : Also change the live price (promotion) to follow PRMT%}
        {--limit= : Only the first N SKUs (testing)}
        {--end-all : Promo switch OFF: end every live promotion this job created (hand-made ones stay) and exit}';

    protected $description = 'Apply the shared Dil vs PRMT slabs: save PRMT% per SKU and (with --push) run the percentage-off promotion on the channel.';

    public function handle(ChannelSlabPromoService $service): int
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $channel = strtolower(trim((string) $this->argument('channel')));
        if (! ChannelSlabPromoService::isSupported($channel)) {
            $this->error('channel must be one of: '.implode(', ', ChannelSlabPromoService::channels()));

            return self::FAILURE;
        }
        if ($this->option('end-all')) {
            $res = $service->endAll($channel, fn (string $msg) => $this->line($msg));
            foreach (array_slice($res['errors'], 0, 10) as $err) {
                $this->warn('  · '.$err);
            }

            return ($res['failed'] > 0 && $res['removed'] === 0) ? self::FAILURE : self::SUCCESS;
        }
        $limit = $this->option('limit') !== null && $this->option('limit') !== '' ? (int) $this->option('limit') : null;

        $stats = $service->run(
            $channel,
            (bool) $this->option('dry-run'),
            (bool) $this->option('push'),
            $limit,
            fn (string $msg) => $this->line($msg)
        );
        if (! empty($stats['blocked'])) {
            $this->warn('  Newegg promotion submission is DISABLED (unsupported through the documented API): only PRMT% was saved, nothing was sent to Newegg.');
        }
        if (($stats['skip_reasons'] ?? []) !== []) {
            arsort($stats['skip_reasons']);
            foreach (array_slice($stats['skip_reasons'], 0, 8, true) as $why => $n) {
                $this->line('  skipped: '.$n.' × '.$why);
            }
        }
        foreach (array_slice($stats['errors'], 0, 10) as $err) {
            $this->warn('  · '.$err);
        }

        return ($stats['errors'] !== [] && $stats['prmt_saved'] === 0 && $stats['applied'] === 0) ? self::FAILURE : self::SUCCESS;
    }
}
