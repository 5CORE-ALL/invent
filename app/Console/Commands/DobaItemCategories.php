<?php

namespace App\Console\Commands;

use App\Services\DobaApiService;
use App\Services\MarketplaceExport\ChannelCategoryCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Fetches the Doba category of every product (goods/detail) into doba_metrics.cat_id and turns them into the category
 * tabs of /doba-item-data.
 */
class DobaItemCategories extends Command
{
    protected $signature = 'doba:item-categories';

    protected $description = 'Read each product\'s category from Doba and load them as the categories of Doba Item Data';

    public function handle(DobaApiService $doba): int
    {
        @set_time_limit(0);
        $res = $doba->syncProductCategories(function (int $page, int $products, int $withCat): void {
            $this->line("page {$page}: {$products} products, {$withCat} with a category");
        });
        if ($res['error'] !== '') {
            $this->error($res['error']);

            return self::FAILURE;
        }
        $this->info("Products read: {$res['products']} | with a category: {$res['with_category']} | distinct categories: {$res['categories']}");
        if ($res['with_category'] === 0) {
            $this->warn('Doba prints no category on its products. Fields of a product: '.implode(', ', $res['sample_keys']));
            $this->line('Category-like fields: '.json_encode($res['sample_category']));
            $this->line('Paste this output so the right field can be used.');

            return self::FAILURE;
        }

        if ($doba->savedCategoryTree() === []) {
            $this->warn('No category names yet: run  php artisan doba:categories  once (takes a few minutes), then this command again.');
        }
        $catalog = new ChannelCategoryCatalog;
        if ($catalog->ready()) {
            $sync = $catalog->fetchTree('doba');
            Cache::forget('doba_item_categories_synced_v1');
            $this->info('Categories on the page: '.$sync['count'].($sync['error'] !== '' ? ' ('.$sync['error'].')' : ''));
        }

        return self::SUCCESS;
    }
}
