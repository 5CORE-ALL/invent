<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\Temu1DataController;
use App\Http\Controllers\MarketPlace\Temu2DataController;
use App\Http\Controllers\MarketPlace\Temu3DataController;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

/**
 * The "All fields" button of the Temu 1 / 2 / 3 Data pages, without a browser: reads the item-specific fields Temu defines
 * for every category the SKUs are in (Category Master ids, pulled SKUs) and saves them as columns. Read only: nothing is
 * changed on Temu. A category already fetched is read again (use --missing to skip those).
 */
class TemuDataFetchFields extends Command
{
    protected $signature = 'temu-data:fetch-fields
        {--shop=all : temu1, temu2, temu3 or all}
        {--missing : Only the categories with no saved field list yet}';

    protected $description = 'Temu Data pages: fetch the item-specific fields of every category and save them as columns';

    /** @var array<string, class-string<Temu1DataController>> */
    private const SHOPS = [
        'temu1' => Temu1DataController::class,
        'temu2' => Temu2DataController::class,
        'temu3' => Temu3DataController::class,
    ];

    public function handle(): int
    {
        $want = strtolower(trim((string) $this->option('shop')));
        $shops = $want === 'all' || $want === '' ? array_keys(self::SHOPS) : [$want === 'temu' ? 'temu1' : $want];
        $failed = false;

        foreach ($shops as $shop) {
            if (! isset(self::SHOPS[$shop])) {
                $this->error('Unknown shop "'.$shop.'" (use temu1, temu2, temu3 or all).');

                return self::FAILURE;
            }
            $this->info('== '.$shop);
            /** @var Temu1DataController $ctl */
            $ctl = app(self::SHOPS[$shop]);
            $cats = $ctl->categoryFieldTargets()->getData(true)['categories'] ?? [];
            if ($this->option('missing')) {
                $cats = array_values(array_filter($cats, fn ($c) => ! $ctl->hasSavedFields((int) $c['id'])));
            }
            $this->line(count($cats).' categories');
            $done = $bad = $columns = 0;
            foreach (array_chunk($cats, 3) as $part) {
                $req = Request::create('/', 'POST', ['category_ids' => array_map(fn ($c) => (int) $c['id'], $part)]);
                $json = $ctl->loadAttributes($req)->getData(true);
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
                $this->line('  '.($done + $bad).' / '.count($cats));
            }
            $this->info($shop.': '.$done.' of '.count($cats).' categories saved ('.$columns.' columns), '.$bad.' failed.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
