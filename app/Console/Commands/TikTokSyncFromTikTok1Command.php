<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\TikTok2DataController;
use Illuminate\Console\Command;

/**
 * Same as the "From TikTok 1" button of /tiktok2-item-data: copies the TikTok 1 Data page (category, item specifics,
 * columns, column groups, cell colours) into TikTok 2. Blank cells only, nothing is sent to TikTok.
 *
 *   php artisan tiktok:sync-from-tiktok1
 */
class TikTokSyncFromTikTok1Command extends Command
{
    protected $signature = 'tiktok:sync-from-tiktok1';

    protected $description = 'Copy the TikTok 1 Item Data (categories, specifics, column heads) into TikTok 2';

    public function handle(): int
    {
        $response = app(TikTok2DataController::class)->syncFromTikTok1();
        $json = json_decode((string) $response->getContent(), true) ?: [];
        if (($json['success'] ?? false) !== true) {
            $this->error((string) ($json['message'] ?? 'failed'));

            return 1;
        }
        unset($json['success']);
        $this->info('tiktok2: '.json_encode($json));

        return 0;
    }
}
