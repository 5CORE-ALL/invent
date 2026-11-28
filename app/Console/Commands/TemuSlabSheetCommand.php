<?php

namespace App\Console\Commands;

use App\Services\TemuSlabSheetService;
use Illuminate\Console\Command;

/**
 * Temu 1 / 2 / 3: write the Dil-slab discount sheet (Goods ID, SKU, Discount %) that is uploaded to Temu.
 */
class TemuSlabSheetCommand extends Command
{
    protected $signature = 'temu:slab-sheet
        {channel : temu, temu2 or temu3}
        {--out= : File to write (default storage/app/temu-slab-sheets/<name>.xlsx)}';

    protected $description = 'Build the Excel sheet (Goods ID, SKU, Discount %) of the Dil-slab discounts for a Temu store.';

    public function handle(TemuSlabSheetService $service): int
    {
        $channel = strtolower(trim((string) $this->argument('channel')));
        if (! TemuSlabSheetService::isSupported($channel)) {
            $this->error('channel must be temu, temu2 or temu3');

            return self::FAILURE;
        }
        $path = (string) ($this->option('out') ?: storage_path('app/temu-slab-sheets/'.TemuSlabSheetService::fileName($channel)));
        $res = $service->write($channel, $path);
        $this->info($res['rows'].' SKUs written to '.$res['path']);
        if ($res['missing_goods_id'] > 0) {
            $this->warn($res['missing_goods_id'].' SKU(s) have no Goods ID yet in the '.$channel.' listing (Goods ID left blank).');
        }

        return self::SUCCESS;
    }
}
