<?php

namespace App\Console\Commands;

use App\Services\FlufApiService;
use App\Services\MarketplaceManager\FlufOrderSyncService;
use Illuminate\Console\Command;

/**
 * Pulls orders from the FLUF API (every marketplace connected in FLUF) into Shopify and /order-fulfillment.
 */
class SyncFlufOrders extends Command
{
    protected $signature = 'fluf:sync-orders
        {--days=14 : Look back this many days}
        {--channel= : Only this FLUF channel (vinted, depop, etsy, ...)}
        {--no-shopify : Do not create Shopify orders}
        {--no-app : Do not import into /order-fulfillment}
        {--dry-run : List what FLUF returns, write nothing}';

    protected $description = 'Import FLUF marketplace orders into Shopify and the order fulfillment page';

    public function handle(FlufApiService $api, FlufOrderSyncService $sync): int
    {
        if (! $api->isConfigured()) {
            $this->error('FLUF_API_TOKEN is not set. Add FLUF_API_TOKEN=fluf_pat_... to .env and run php artisan config:clear.');

            return self::FAILURE;
        }

        try {
            $stats = $sync->run(
                (int) $this->option('days'),
                $this->option('channel') ? (string) $this->option('channel') : null,
                ! $this->option('no-shopify'),
                ! $this->option('no-app'),
                (bool) $this->option('dry-run'),
                fn (string $m) => $this->line($m)
            );
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($stats as $key => $value) {
            $this->line(str_pad($key, 18).$value);
        }

        return $stats['shopify_failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
