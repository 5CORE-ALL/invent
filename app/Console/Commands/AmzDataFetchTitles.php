<?php

namespace App\Console\Commands;

use App\Services\AmazonSpApiService;
use App\Services\MarketplaceManager\Amz1DataService;
use App\Support\Marketplace\AmazonListingCounts;
use App\Support\Marketplace\ListingCountsEngine;
use Illuminate\Console\Command;

/**
 * Reads the title Amazon shows for every listed SKU of the Amz Data page (Catalog Items, 20 ASINs a call) and keeps it for
 * the "Amazon title" column. Read only: nothing is changed on Amazon.
 */
class AmzDataFetchTitles extends Command
{
    protected $signature = 'amz-data:fetch-titles
        {--limit=0 : Read at most this many SKUs (0 = all)}';

    protected $description = 'Amz Data: fetch the Amazon title of every listed SKU from Amazon';

    public function handle(AmazonSpApiService $api): int
    {
        if (! $api->isConfigured()) {
            $this->error('Amazon SP-API is not connected.');

            return self::FAILURE;
        }

        $listings = AmazonListingCounts::listingsByNormalizedSku();
        $byAsin = []; // ASIN => list of [sku, seller sku]
        foreach (ListingCountsEngine::productSkus() as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '' || AmazonListingCounts::skuLooksLikeFba($sku)) {
                continue;
            }
            $listing = AmazonListingCounts::pickListingForProductSku($sku, $listings);
            $asin = strtoupper(AmazonListingCounts::asinFromApi($listing));
            if (preg_match('/^[A-Z0-9]{10}$/', $asin) !== 1) {
                continue;
            }
            $seller = trim((string) ($listing['seller_sku'] ?? ''));
            $byAsin[$asin][] = [$sku, $seller !== '' ? $seller : $sku];
        }

        $limit = (int) $this->option('limit');
        if ($limit > 0) {
            $byAsin = array_slice($byAsin, 0, $limit, true);
        }
        $this->info(count($byAsin).' listed ASIN(s) to read.');

        $service = new Amz1DataService($api);
        $saved = 0;
        $without = 0;
        foreach (array_chunk($byAsin, 100, true) as $part) {
            $titles = $service->catalogTitles(array_keys($part));
            foreach ($part as $asin => $skus) {
                $title = $titles[$asin] ?? '';
                if ($title === '') {
                    $without += count($skus);

                    continue;
                }
                foreach ($skus as [$sku, $seller]) {
                    Amz1DataService::storeTitle($seller, $sku, $title);
                    $saved++;
                }
            }
            $this->line('Saved '.$saved.' so far...');
        }

        $this->info('Done: '.$saved.' SKU title(s) saved, '.$without.' without a title on Amazon.'.($service->lastError !== '' ? ' Last error: '.$service->lastError : ''));

        return self::SUCCESS;
    }
}
