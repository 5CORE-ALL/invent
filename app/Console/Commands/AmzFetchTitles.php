<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\Amz1DataController;
use App\Support\Marketplace\ListingCountsEngine;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

/**
 * Reads the Amazon title of every SKU from Amazon (read only) and keeps it for the Amz Data page.
 * Same work as the "Fetch titles" button, but for all SKUs in one go, without a browser.
 */
class AmzFetchTitles extends Command
{
    protected $signature = 'amz:fetch-titles
        {--only-missing : Skip the SKUs that already show a title on the Amz Data page}
        {--batch=60 : SKUs per step}';

    protected $description = 'Fetch the Amazon title of all SKUs from Amazon (read only) for the Amz Data page';

    public function handle(): int
    {
        $controller = app(Amz1DataController::class);
        $have = [];
        if ($this->option('only-missing')) {
            $metrics = (new \ReflectionMethod($controller, 'metricsBySku'))->invoke($controller);
            foreach ($metrics as $key => $metric) {
                if (trim((string) ($metric['ebay_title'] ?? '')) !== '') {
                    $have[$key] = true;
                }
            }
        }

        $skus = [];
        foreach (ListingCountsEngine::productSkus() as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '' || stripos($sku, 'PARENT') === 0) {
                continue;
            }
            if (isset($have[strtoupper(str_replace("\u{00a0}", ' ', $sku))])) {
                continue;
            }
            $skus[] = $sku;
        }
        $this->info('SKUs to look up: '.count($skus));

        $batch = max(10, min(100, (int) $this->option('batch')));
        $fetched = 0;
        $noListing = [];
        $notFound = [];
        $failed = 0;
        foreach (array_chunk($skus, $batch) as $i => $part) {
            $json = null;
            $error = '';
            for ($attempt = 0; $attempt < 3; $attempt++) {
                if ($attempt > 0) {
                    sleep(4 * $attempt);
                }
                try {
                    $response = $controller->fetchTitles(Request::create('/amz-data/fetch-titles', 'POST', ['skus' => $part]));
                    $data = $response->getData(true);
                    if (($data['success'] ?? false) === true) {
                        $json = $data;
                        break;
                    }
                    $error = (string) ($data['message'] ?? 'failed');
                } catch (\Throwable $e) {
                    $error = $e->getMessage();
                }
            }
            if ($json === null) {
                $failed += count($part);
                $this->error('Batch '.($i + 1).' failed: '.$error);

                continue;
            }
            $fetched += (int) ($json['fetched'] ?? 0);
            $noListing = array_merge($noListing, (array) ($json['no_listing'] ?? []));
            $notFound = array_merge($notFound, (array) ($json['not_found'] ?? []));
            $this->line('  '.min(($i + 1) * $batch, count($skus)).' / '.count($skus).'  titles so far: '.$fetched
                .(($json['message'] ?? '') ? '  (Amazon: '.$json['message'].')' : ''));
        }

        $this->newLine();
        $this->info("Titles fetched: {$fetched}");
        $this->line('No live Amazon listing (ASIN): '.count($noListing));
        $this->line('Amazon returned no title: '.count($notFound));
        $this->line('Failed batches (SKUs): '.$failed);
        foreach (array_slice($notFound, 0, 30) as $sku) {
            $this->line('  no title: '.$sku);
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
