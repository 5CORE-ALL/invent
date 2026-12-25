<?php

namespace App\Console\Commands;

use App\Models\ProductMaster;
use App\Services\AmazonSpApiService;
use Illuminate\Console\Command;

/**
 * Shows what Amazon holds for one seller SKU (state, open issues) next to the catalog page of an ASIN, so a
 * "listing data is different from the Amazon catalog" refusal can be traced to the field that differs.
 */
class AmazonCheckSku extends Command
{
    protected $signature = 'amazon:check-sku {sku : seller SKU, e.g. WS-49} {--asin= : catalog ASIN to compare with (the one named in the Amazon message)}';

    protected $description = 'Show Amazon\'s view of a SKU: listing state, open issues and the catalog data of an ASIN';

    public function handle(AmazonSpApiService $api): int
    {
        $sku = trim((string) $this->argument('sku'));
        $pm = ProductMaster::query()->where('sku', $sku)->whereNull('deleted_at')->first();
        $this->info('Product Master: '.($pm ? 'parent='.$pm->parent.' | title='.mb_substr((string) ($pm->title150 ?? $pm->title ?? ''), 0, 80) : 'not found'));

        $this->info('--- Amazon listing for '.$sku);
        $this->line((string) json_encode($api->parentListingInfo($sku), JSON_UNESCAPED_SLASHES));
        $this->info('--- Seller Central state (Active = BUYABLE)');
        $this->line((string) json_encode($api->inspectSellerCentralListing($sku), JSON_UNESCAPED_SLASHES));
        $this->info('--- Issues Amazon reports on '.$sku);
        foreach ($api->listingErrorIssues($sku, 20) as $issue) {
            $this->line('* '.$issue);
        }

        $asin = strtoupper(trim((string) $this->option('asin')));
        if ($asin !== '') {
            $this->info('--- Amazon catalog page of '.$asin);
            $ctx = [];
            $item = $api->getCatalogItemByAsin($asin, $ctx);
            if (! is_array($item)) {
                $this->warn('Amazon returned nothing for that ASIN.');
            } else {
                $summary = $item['summaries'][0] ?? [];
                $this->line('title: '.($summary['itemName'] ?? ''));
                $this->line('brand: '.($summary['brand'] ?? '').' | manufacturer: '.($summary['manufacturer'] ?? '').' | color: '.($summary['color'] ?? '').' | model: '.($summary['modelNumber'] ?? '').' | part: '.($summary['partNumber'] ?? ''));
                $this->line('product type: '.($item['productTypes'][0]['productType'] ?? ''));
                foreach ((array) ($item['identifiers'][0]['identifiers'] ?? []) as $id) {
                    $this->line('identifier: '.($id['identifierType'] ?? '').' '.($id['identifier'] ?? ''));
                }
            }
        }

        return self::SUCCESS;
    }
}
