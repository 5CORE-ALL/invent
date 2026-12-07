<?php

namespace App\Console\Commands;

use App\Services\MarketplaceExport\ChannelCategoryCatalog;
use App\Services\MarketplaceExport\MacysItemDataService;
use Illuminate\Console\Command;

/**
 * Macy's Data page: gives every new active CP Master SKU its stored row, its parent's Macy's category and every
 * value our masters know. What is still blank stays red on the page until it is filled.
 */
class MacysItemDataSyncCommand extends Command
{
    protected $signature = 'macys:item-data-sync {--limit=100 : Most new SKUs handled in one run} {--tree : Read the Macy\'s category tree from the API first}';

    protected $description = "Add new active CP Master SKUs to the Macy's Data page (category of their parent, values from the masters)";

    public function handle(MacysItemDataService $service, ChannelCategoryCatalog $catalog): int
    {
        if (! $service->ready() || ! $catalog->ready()) {
            $this->warn("Open /macys-item-data once (it creates its tables) and run php artisan migrate, then run this again.");

            return self::SUCCESS;
        }
        if ($this->option('tree')) {
            $tree = $catalog->fetchTree('macys');
            $this->line($tree['error'] !== '' ? 'Category tree: '.$tree['error'] : 'Category tree: '.$tree['count'].' categories.');
        }
        if ($catalog->all('macys') === []) {
            $this->warn("No Macy's categories yet. Upload the template on /macys-item-data (Macy's sheet) or run with --tree.");

            return self::SUCCESS;
        }

        $result = $service->syncNew(max(1, (int) $this->option('limit')));
        $this->info('New SKUs: '.$result['new'].' | values filled on '.$result['skus'].' SKUs ('.$result['filled'].' cells) | without a category yet: '.$result['no_category']);

        return self::SUCCESS;
    }
}
