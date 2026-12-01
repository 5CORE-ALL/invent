<?php

namespace App\Console\Commands;

use App\Services\MarketplaceManager\TikTokCategoryTree;
use App\Services\TikTok2ShopService;
use App\Services\TikTokShopService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Downloads the TikTok category list (the Change Category list of the TikTok 1 / TikTok 2 Data pages) and keeps it in a file.
 * Read only: nothing is changed on TikTok. Prints the reason when TikTok does not answer.
 */
class TikTokCategoriesDownload extends Command
{
    protected $signature = 'tiktok:categories {--shop=all : tiktok1, tiktok2 or all}';

    protected $description = 'Download the TikTok category list used by the TikTok 1 / TikTok 2 Data pages (Change Category)';

    public function handle(): int
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '1024M');
        $want = strtolower(trim((string) $this->option('shop')));
        $shops = $want === 'all' || $want === '' ? ['tiktok1', 'tiktok2'] : [$want === 'tiktok' ? 'tiktok1' : $want];
        $failed = false;
        foreach ($shops as $shop) {
            if (! in_array($shop, ['tiktok1', 'tiktok2'], true)) {
                $this->error('Unknown shop "'.$shop.'" (use tiktok1, tiktok2 or all).');

                return self::FAILURE;
            }
            $key = $shop === 'tiktok1' ? 'tiktok' : 'tiktok2';
            $api = $shop === 'tiktok1' ? app(TikTokShopService::class) : app(TikTok2ShopService::class);
            if (! $api->isConfigured()) {
                $this->error($shop.': credentials are not configured.');
                $failed = true;

                continue;
            }
            $this->info($shop.': downloading the category list from TikTok (can take a few minutes)...');
            $started = microtime(true);
            $r = TikTokCategoryTree::download($api, $key);
            // The page reads this to tell the user whether the background download worked.
            Cache::put('tiktok_categories_job_'.$key, $r['count'] > 0 && $r['error'] === ''
                ? ['state' => 'done', 'at' => time(), 'message' => '']
                : ['state' => 'failed', 'at' => time(), 'message' => $r['error'] !== '' ? $r['error'] : 'TikTok returned no categories.'], now()->addMinutes(20));
            if ($r['error'] !== '') {
                $this->error($shop.': '.$r['error']);
                $failed = true;

                continue;
            }
            $this->info($shop.': '.number_format($r['count']).' categories saved in '.round(microtime(true) - $started).' s.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
