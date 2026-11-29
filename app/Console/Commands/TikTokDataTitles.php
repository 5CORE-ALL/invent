<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\TikTok1DataController;
use App\Http\Controllers\MarketPlace\TikTok2DataController;
use Illuminate\Console\Command;

/**
 * TikTok 1 / TikTok 2 Data pages: reads the product list of each shop from TikTok (100 products per call) and keeps the
 * title of every SKU as its product name. Much faster than a full pull. Read only: nothing is changed on TikTok.
 */
class TikTokDataTitles extends Command
{
    protected $signature = 'tiktok-data:titles {--shop=all : tiktok1, tiktok2 or all}';

    protected $description = 'TikTok Data pages: fetch the title of every product and keep it as the product name of its SKUs';

    /** @var array<string, class-string<TikTok1DataController>> */
    private const SHOPS = [
        'tiktok1' => TikTok1DataController::class,
        'tiktok2' => TikTok2DataController::class,
    ];

    public function handle(): int
    {
        $want = strtolower(trim((string) $this->option('shop')));
        $shops = $want === 'all' || $want === '' ? array_keys(self::SHOPS) : [$want === 'tiktok' ? 'tiktok1' : $want];
        $failed = false;

        foreach ($shops as $shop) {
            if (! isset(self::SHOPS[$shop])) {
                $this->error('Unknown shop "'.$shop.'" (use tiktok1, tiktok2 or all).');

                return self::FAILURE;
            }
            $this->info('== '.$shop);
            $r = app(self::SHOPS[$shop])->fetchTitles(fn (int $n) => $this->line('  '.$n.' SKUs'));
            if ($r['error'] !== '') {
                $this->error($r['error']);
                $failed = true;

                continue;
            }
            $this->info($shop.': '.$r['products'].' products, '.$r['skus'].' SKUs, '.$r['saved'].' titles saved.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
