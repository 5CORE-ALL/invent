<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\Temu2DataController;
use App\Http\Controllers\MarketPlace\Temu3DataController;
use Illuminate\Console\Command;

/**
 * Same as the "From Temu 1" button of /temu2-item-data and /temu3-item-data: copies the Temu 1 Data page (category, item
 * specifics, columns, column groups, Source Data columns, cell colours) into Temu 2 / Temu 3. Blank cells only, nothing is
 * sent to Temu.
 *
 *   php artisan temu:sync-from-temu1            (both)
 *   php artisan temu:sync-from-temu1 temu3
 */
class TemuSyncFromTemu1Command extends Command
{
    protected $signature = 'temu:sync-from-temu1 {shop? : temu2 or temu3 (default both)}';

    protected $description = 'Copy the Temu 1 Item Data (categories, specifics, column heads) into Temu 2 / Temu 3';

    public function handle(): int
    {
        $map = ['temu2' => Temu2DataController::class, 'temu3' => Temu3DataController::class];
        $only = $this->argument('shop');
        if ($only !== null && ! isset($map[$only])) {
            $this->error('Shop must be temu2 or temu3.');

            return 1;
        }
        foreach ($map as $shop => $class) {
            if ($only !== null && $only !== $shop) {
                continue;
            }
            $response = app($class)->syncFromTemu1();
            $json = json_decode((string) $response->getContent(), true) ?: [];
            if (($json['success'] ?? false) !== true) {
                $this->error($shop.': '.($json['message'] ?? 'failed'));

                return 1;
            }
            unset($json['success']);
            $this->info($shop.': '.json_encode($json));
        }

        return 0;
    }
}
