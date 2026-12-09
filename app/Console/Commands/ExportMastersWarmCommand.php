<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\MarketplaceExportController;
use App\Services\MarketplaceExport\MarketplaceExportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps the master data of every SKU (title, description, brand, images, dimensions ...) ready in the cache, so the
 * "<Marketplace> Data" pages of Marketplace Export open at once instead of reading the masters while the user waits.
 * Each run refreshes the next batch of SKUs and the next run continues where this one stopped.
 */
class ExportMastersWarmCommand extends Command
{
    protected $signature = 'export-masters:warm {--limit=120 : SKUs refreshed in one run} {--reset : Start again from the first SKU}';

    protected $description = 'Refresh the cached master data the Marketplace Export data pages read (a batch of SKUs per run)';

    public function handle(MarketplaceExportService $service): int
    {
        if (! Schema::hasTable('product_master')) {
            return self::SUCCESS;
        }
        $cursorKey = 'export_masters_warm_cursor';
        if ($this->option('reset')) {
            Cache::forget($cursorKey);
        }
        $last = (string) Cache::get($cursorKey, '');

        $skus = DB::table('product_master')
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->where('sku', 'not like', '%PARENT%')
            ->where('sku', '>', $last)
            ->orderBy('sku')
            ->limit(max(1, (int) $this->option('limit')))
            ->pluck('sku')
            ->all();

        if ($skus === []) {
            Cache::forget($cursorKey); // the next run starts a new round
            $this->info('Round finished.');

            return self::SUCCESS;
        }

        $done = 0;
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            try {
                Cache::put(MarketplaceExportController::masterCacheKey($sku), $service->masterValues($sku), MarketplaceExportController::MASTER_TTL);
                $done++;
            } catch (\Throwable $e) {
                $this->warn($sku.': '.$e->getMessage());
            }
            Cache::forever($cursorKey, (string) $sku);
        }
        $this->info('Master data refreshed for '.$done.' SKUs (last: '.end($skus).').');

        return self::SUCCESS;
    }
}
