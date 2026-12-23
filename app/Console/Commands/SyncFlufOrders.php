<?php

namespace App\Console\Commands;

use App\Services\FlufApiService;
use App\Services\MarketplaceManager\FlufOrderSyncService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * Pulls orders from the FLUF API (every marketplace connected in FLUF) into Shopify and /order-fulfillment.
 */
class SyncFlufOrders extends Command
{
    protected $signature = 'fluf:sync-orders
        {--days=14 : Look back this many days}
        {--since= : Start date YYYY-MM-DD (overrides --days)}
        {--channel= : Only these FLUF channels, comma separated (vinted,depop,mercari,...)}
        {--backfill : Catch up Depop (from 4 Dec), Vinted (11 Dec) and Mercari (3 Dec): create the missing orders already fulfilled}
        {--mark-fulfilled : Create / mark every imported order as fulfilled}
        {--no-shopify : Do not create Shopify orders}
        {--no-app : Do not import into /order-fulfillment}
        {--no-sheets : Do not refresh /vinted/sheet and /depop/sheet afterwards}
        {--dry-run : List what FLUF returns, write nothing}';

    protected $description = 'Import FLUF marketplace orders into Shopify, the order fulfillment page and the sales sheets';

    public function handle(FlufApiService $api, FlufOrderSyncService $sync): int
    {
        if (! $api->isConfigured()) {
            $this->error('FLUF_API_TOKEN is not set. Add FLUF_API_TOKEN=fluf_pat_... to .env and run php artisan config:clear.');

            return self::FAILURE;
        }
        $backfill = (bool) $this->option('backfill');
        $dry = (bool) $this->option('dry-run');

        try {
            $stats = $sync->run(
                (int) $this->option('days'),
                $this->option('channel') ? (string) $this->option('channel') : null,
                ! $this->option('no-shopify'),
                ! $this->option('no-app'),
                $dry,
                fn (string $m) => $this->line($m),
                [
                    'backfill' => $backfill,
                    'since' => $this->option('since') ?: null,
                    'mark_fulfilled' => (bool) $this->option('mark-fulfilled'),
                ]
            );
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($stats as $key => $value) {
            $this->line(str_pad($key, 18).$value);
        }

        // New Shopify orders -> shopify_raw_orders -> /vinted/sheet and /depop/sheet.
        if (! $dry && ! $this->option('no-sheets') && ($stats['shopify_created'] > 0 || $stats['shopify_linked'] > 0)) {
            $from = $this->option('since') ?: ($backfill ? min(FlufOrderSyncService::BACKFILL_SINCE) : Carbon::now()->subDays((int) $this->option('days'))->toDateString());
            $span = max(3, Carbon::parse($from)->diffInDays(Carbon::now()) + 3);
            $this->line('Refreshing Shopify orders and the Vinted / Depop sheets ('.$span.' days)...');
            Artisan::call('shopify:sync-orders', ['--days' => $span]);
            $this->line(trim(Artisan::output()));
            Artisan::call('fluf:sync-sales', ['channel' => 'all', '--days' => $span]);
            $this->line(trim(Artisan::output()));
        }

        return $stats['shopify_failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
