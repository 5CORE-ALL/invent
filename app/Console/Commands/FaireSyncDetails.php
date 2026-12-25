<?php

namespace App\Console\Commands;

use App\Services\MarketplaceManager\FaireListingPublishService;
use Illuminate\Console\Command;

/**
 * Sends the master description, the item specifics of Faire Item Data and the Dim/Wt Master weight and size to SKUs
 * that are already on Faire (a product created earlier without them).
 */
class FaireSyncDetails extends Command
{
    protected $signature = 'faire:sync-details {skus?* : SKUs already on Faire, e.g. "RM 8 BG PAIR"} {--parent= : every SKU of this Product Master parent, e.g. "RM SET"}';

    protected $description = 'Update description, item specifics and weight / dimensions of existing Faire products';

    public function handle(FaireListingPublishService $service): int
    {
        $skus = array_values(array_filter(array_map('trim', (array) $this->argument('skus'))));
        $parent = trim((string) $this->option('parent'));
        if ($parent !== '') {
            $skus = array_merge($skus, \App\Models\ProductMaster::query()->whereNull('deleted_at')->where('parent', $parent)
                ->whereRaw('UPPER(TRIM(sku)) NOT LIKE ?', ['PARENT%'])->pluck('sku')->map(fn ($s) => trim((string) $s))->all());
        }
        if ($skus === []) {
            $this->error('Give at least one SKU, or --parent="RM SET".');

            return self::FAILURE;
        }
        $res = $service->syncDetailsForSkus($skus);
        $this->line($res['message']);

        return $res['success'] ? self::SUCCESS : self::FAILURE;
    }
}
