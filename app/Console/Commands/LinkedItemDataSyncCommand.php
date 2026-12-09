<?php

namespace App\Console\Commands;

use App\Services\MarketplaceExport\ChannelCategoryCatalog;
use App\Services\MarketplaceExport\LinkedItemDataService;
use App\Support\Marketplace\ChannelItemData;
use Illuminate\Console\Command;

/**
 * Item Data pages that share their data with Marketplace Export (Macy's, Best Buy, Doba, TopDawg, Purchasing Power): gives
 * every new active CP Master SKU its stored row, its parent's category and every value our masters know. What is still
 * blank stays red on the page until it is filled.
 */
class LinkedItemDataSyncCommand extends Command
{
    protected $signature = 'channel-item-data:sync {channel? : One marketplace key (macys, bestbuyusa, doba, topdawg, purchasingpower); all of them when omitted} {--limit=100 : Most new SKUs handled per marketplace in one run} {--tree : Read the category tree from the marketplace API first (Macy\'s, Best Buy)} {--refresh=60 : Stored SKUs per marketplace whose blank cells are filled again from the masters, eBay 1 Data and Amz Data in one run (0 = none); every run continues where the last stopped}';

    protected $description = 'Add new active CP Master SKUs to the Item Data pages linked to Marketplace Export (category of their parent, values from the masters) and keep filling blank cells of the stored ones';

    public function handle(LinkedItemDataService $service, ChannelCategoryCatalog $catalog): int
    {
        if (! $catalog->ready()) {
            $this->warn('Run php artisan migrate first (table channel_item_categories is missing).');

            return self::SUCCESS;
        }
        $channels = $this->argument('channel') ? [(string) $this->argument('channel')] : ChannelItemData::EXPORT_LINKED;

        foreach ($channels as $channel) {
            if (! ChannelItemData::isExportLinked($channel)) {
                $this->warn($channel.' is not linked to Marketplace Export.');

                continue;
            }
            $one = $service->forChannel($channel);
            if (! $one->ready()) {
                $this->warn($channel.": open /{$channel}-item-data once (it creates its tables), then run this again.");

                continue;
            }
            if ($this->option('tree')) {
                $tree = $catalog->fetchTree($channel);
                $this->line($channel.' category tree: '.($tree['error'] !== '' ? $tree['error'] : $tree['count'].' categories.'));
            }
            if ($catalog->all($channel) === []) {
                $this->warn($channel.': no categories yet. Upload its template on its Item Data page (sheet button) or run with --tree.');

                continue;
            }

            $result = $one->syncNew(max(1, (int) $this->option('limit')));
            $this->info($channel.' - new SKUs: '.$result['new'].' | values filled on '.$result['skus'].' SKUs ('.$result['filled'].' cells) | without a category yet: '.$result['no_category']);

            $refresh = (int) $this->option('refresh');
            if ($refresh > 0) {
                $again = $one->refreshStored($refresh);
                $this->info($channel.' - refreshed '.$again['checked'].' stored SKUs | filled '.$again['filled'].' cells on '.$again['skus'].' SKUs');
            }
        }

        return self::SUCCESS;
    }
}
