<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\TikTok1DataController;
use App\Http\Controllers\MarketPlace\TikTok2DataController;
use App\Services\MarketplaceManager\TikTokCategoryTree;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

/**
 * The Pull and All fields buttons of the TikTok 1 / TikTok 2 Data pages, without a browser: downloads the TikTok category
 * list, reads the category and item specifics of every live product from TikTok, then fetches the field list of every
 * category and saves the columns. Read only: nothing is changed on TikTok.
 */
class TikTokDataPull extends Command
{
    protected $signature = 'tiktok-data:pull
        {--shop=all : tiktok1, tiktok2 or all}
        {--missing : Only the SKUs not pulled yet}
        {--limit=0 : Stop after this many SKUs (0 = all)}
        {--no-sku : Only download the categories and fetch the category fields, do not pull SKUs}';

    protected $description = 'TikTok Data pages: pull category and item specifics of every live product, and fetch the fields of every category';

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
            /** @var TikTok1DataController $ctl */
            $ctl = app(self::SHOPS[$shop]);

            // 1. The category list of the shop (Change Category and the category paths use it).
            $tree = TikTokCategoryTree::read($shop === 'tiktok1' ? 'tiktok' : $shop);
            if ($tree['nodes'] === [] || ! $tree['fresh']) {
                $json = $ctl->ebayCategories(Request::create('/', 'GET', ['refresh' => 1, 'q' => '']))->getData(true);
                $this->line(($json['success'] ?? false) ? 'Categories: '.($json['total'] ?? 0) : 'Categories: '.($json['message'] ?? 'failed'));
            }

            // 2. Category and item specifics of every live product.
            if (! $this->option('no-sku')) {
                $skus = $ctl->pullTargets((bool) $this->option('missing'));
                $limit = (int) $this->option('limit');
                if ($limit > 0) {
                    $skus = array_slice($skus, 0, $limit);
                }
                $this->line(count($skus).' SKUs to pull');
                $ok = $bad = 0;
                foreach (array_chunk($skus, 8) as $n => $part) {
                    $json = $ctl->pullFromTikTok(Request::create('/', 'POST', ['skus' => $part]))->getData(true);
                    foreach ($json['results'] ?? [] as $r) {
                        if (($r['status'] ?? '') === 'pulled') {
                            $ok++;
                        } else {
                            $bad++;
                            $this->warn(($r['sku'] ?? '?').': '.($r['message'] ?? 'failed'));
                        }
                    }
                    if ((($n + 1) % 10) === 0) {
                        $this->line('  '.($ok + $bad).' / '.count($skus));
                    }
                }
                $this->info($shop.': '.$ok.' SKUs pulled, '.$bad.' failed.');
            }

            // 3. The field list of every category the SKUs are in.
            $cats = $ctl->categoryFieldTargets()->getData(true)['categories'] ?? [];
            $this->line(count($cats).' categories');
            $done = $bad = $columns = 0;
            foreach (array_chunk($cats, 3) as $part) {
                $json = $ctl->loadAttributes(Request::create('/', 'POST', ['category_ids' => array_map(fn ($c) => (int) $c['id'], $part)]))->getData(true);
                if (($json['success'] ?? true) === false) {
                    $this->error((string) ($json['message'] ?? 'failed'));
                    $failed = true;
                    break;
                }
                foreach ($json['results'] ?? [] as $r) {
                    $label = collect($part)->firstWhere('id', $r['id'])['path'] ?? ('Category '.$r['id']);
                    if (! empty($r['ok'])) {
                        $done++;
                        $columns += (int) ($r['columns'] ?? 0);
                    } else {
                        $bad++;
                        $this->warn($label.': '.($r['message'] ?? 'failed'));
                    }
                }
            }
            $this->info($shop.': '.$done.' of '.count($cats).' categories saved ('.$columns.' columns), '.$bad.' failed.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
