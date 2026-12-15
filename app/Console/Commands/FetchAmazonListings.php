<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ProcessesUpdatesInChunks;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use App\Models\AmazonDatasheet;
use App\Models\AmazonSpCampaignReport;
use App\Models\AmazonSbCampaignReport;
use App\Services\AmazonPushedPricePullService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;

class FetchAmazonListings extends Command
{
    use ProcessesUpdatesInChunks;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:fetch-amazon-listings {--chunk= : Override DB write chunk size (default from cron-monitor config)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $accessToken = $this->getAccessToken();
        info('Access Token', [$accessToken]);

        $marketplaceId = config('services.amazon_sp.marketplace_id');

        // Step 1: Request the report
        $response = Http::withHeaders([
            'x-amz-access-token' => $accessToken,
        ])->post('https://sellingpartnerapi-na.amazon.com/reports/2021-06-30/reports', [
            'reportType' => 'GET_MERCHANT_LISTINGS_ALL_DATA',
            'marketplaceIds' => [$marketplaceId],
        ]);

        $this->error('Report Request Response: ' . $response->body());
        $reportId = $response['reportId'] ?? null;
        if (!$reportId) {
            $this->error('Failed to request report.');
            return;
        }

        // Step 2: Wait for report generation
        do {
            sleep(15);
            $status = Http::withHeaders([
                'x-amz-access-token' => $accessToken,
            ])->get("https://sellingpartnerapi-na.amazon.com/reports/2021-06-30/reports/{$reportId}");
            $processingStatus = $status['processingStatus'] ?? 'UNKNOWN';
            $this->info("Waiting... Status: $processingStatus");
        } while ($processingStatus !== 'DONE');

        $documentId = $status['reportDocumentId'];
        $doc = Http::withHeaders([
            'x-amz-access-token' => $accessToken,
        ])->get("https://sellingpartnerapi-na.amazon.com/reports/2021-06-30/documents/{$documentId}");

        $url = $doc['url'] ?? null;
        if (!$url) {
            $this->error('Document URL not found.');
            return;
        }

        // Step 3: Download and parse the data
        $compressedData = file_get_contents($url);
        
        // Decompress the gzip data
        $csv = gzdecode($compressedData);
        
        if ($csv === false) {
            $this->error('Failed to decompress the data.');
            return;
        }
        
        $lines = explode("\n", $csv);
        $headers = str_getcsv(array_shift($lines), "\t");

        $this->info('Total headers: ' . count($headers));
        $this->info('Total lines: ' . count($lines));
        
        $processedCount = 0;
        $skippedCount = 0;
        $defaultChannelCount = 0;
        $pendingWrites = [];
        $chunkSize = $this->monitoredChunkSize();
        $pushedSales = app(AmazonPushedPricePullService::class)->pushedSaleLookup();

        $flushWrites = function () use (&$pendingWrites, &$processedCount) {
            if ($pendingWrites === []) {
                return;
            }
            DB::transaction(function () use (&$pendingWrites, &$processedCount) {
                foreach ($pendingWrites as $payload) {
                    AmazonDatasheet::updateOrCreate(
                        ['sku' => $payload['sku']],
                        $payload['data']
                    );
                    $processedCount++;
                }
            });
            $pendingWrites = [];
        };

        foreach ($lines as $index => $line) {
            if (empty(trim($line))) continue;
            
            $row = str_getcsv($line, "\t");
            
            // Skip rows that don't have the exact same number of columns as headers
            if (count($row) !== count($headers)) {
                $skippedCount++;
                continue;
            }

            $data = array_combine($headers, $row);

            // Fulfillment channel filter
            if (($data['fulfillment-channel'] ?? '') !== 'DEFAULT') {
                continue;
            }
            
            $defaultChannelCount++;

            $asin = $data['asin1'] ?? null;
            $sku = isset($data['seller-sku']) ? preg_replace('/[^\x20-\x7E]/', '', trim($data['seller-sku'])) : null;
            $reportPrice = isset($data['price']) && is_numeric($data['price']) ? (float) $data['price'] : null;
            // Missing report prices must not overwrite a previously observed price.
            // The report price is Your Price; keep the running Sale price instead of overwriting it.
            $price = AmazonPushedPricePullService::listingsReportPriceForSheet(
                $reportPrice,
                $sku ? AmazonPushedPricePullService::lookupPushedSale($pushedSales, $sku) : null
            );
            $amazonTitle = isset($data['item-name']) ? preg_replace('/[^\x20-\x7E]/', '', trim($data['item-name'])) : null;
            
            // Create Amazon product link
            $amazonLink = $asin ? "https://www.amazon.com/dp/{$asin}" : null;

            // Key by SKU (not ASIN): multiple SKUs can share one ASIN (e.g. FBM + FBA
            // variants like "SPKN RED 4PCS" and "SPKN RED 4PCS FBA"). Keying by ASIN
            // made the second SKU overwrite the first, leaving product_master SKUs
            // unmatched ("not synced"). This matches the amazon_datsheets_sku_unique migration.
            if ($sku) {
                $payload = [
                    'asin' => $asin,
                    'amazon_title' => $amazonTitle,
                    'amazon_link' => $amazonLink,
                ];
                if ($price !== null) {
                    $payload['price'] = $price;
                }
                $pendingWrites[] = [
                    'sku' => $sku,
                    'data' => $payload,
                ];
                if (count($pendingWrites) >= $chunkSize) {
                    $flushWrites();
                }
            }
        }

        $flushWrites();

        $this->info("Processed: $processedCount | DEFAULT channel: $defaultChannelCount | Skipped: $skippedCount");
        $this->info('ASIN, SKU, price, Amazon title, and product link imported successfully.');

        $this->getUnitOrderedAndSessionsData();
    }

    private function getAccessToken()
    {
        $res = Http::asForm()->post('https://api.amazon.com/auth/o2/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => config('services.amazon_sp.refresh_token'),
            'client_id' => config('services.amazon_sp.client_id'),
            'client_secret' => config('services.amazon_sp.client_secret'),
        ]);

        return $res['access_token'] ?? null;
    }

    private function getUnitOrderedAndSessionsData(){
        $marketplaceId = config('services.amazon_sp.marketplace_id');

        $l7End = Carbon::today()->copy()->subDay()->endOfDay();           
        $l7Start = $l7End->copy()->subDays(7)->startOfDay();

        $l15End = Carbon::today()->copy()->subDay()->endOfDay();           
        $l15Start = $l15End->copy()->subDays(15)->startOfDay();

        $l30End = Carbon::today()->copy()->subDay()->endOfDay();           
        $l30Start = $l30End->copy()->subDays(30)->startOfDay();   

        $l60End = $l30Start->copy()->subDay(2)->endOfDay();
        $l60Start = $l60End->copy()->subDays(30)->startOfDay();

        $l90End = $l60Start->copy()->subDay(2)->endOfDay();
        $l90Start = $l90End->copy()->subDays(30)->startOfDay();

        $l1Day = Carbon::yesterday('America/Los_Angeles');
        $l1Start = $l1Day->copy()->startOfDay()->utc();
        $l1End = $l1Day->copy()->endOfDay()->utc();

        $dateRanges = [
            'l1' => [$l1Start->toIso8601ZuluString(), $l1End->toIso8601ZuluString()],
            'l7' => [$l7Start->toIso8601ZuluString(), $l7End->toIso8601ZuluString()],
            'l15' => [$l15Start->toIso8601ZuluString(), $l15End->toIso8601ZuluString()],
            'l30' => [$l30Start->toIso8601ZuluString(), $l30End->toIso8601ZuluString()],
            'l60' => [$l60Start->toIso8601ZuluString(), $l60End->toIso8601ZuluString()],
            'l90' => [$l90Start->toIso8601ZuluString(), $l90End->toIso8601ZuluString()],
        ];

        info('$dateRanges', [$dateRanges]);

        foreach ($dateRanges as $key => [$start, $end]) {
            // Amazon's Sales & Traffic report is occasionally returned partial (ASINs with
            // real traffic missing), which silently left sessions/units NULL for those
            // SKUs. Fetch with retries and reject a report that is far smaller than what
            // is already stored for this window.
            $salesAndTraffic = null;
            $reportIsSane = false;
            $storedCount = AmazonDatasheet::whereNotNull("sessions_{$key}")->where("sessions_{$key}", '>', 0)->count();
            for ($attempt = 1; $attempt <= 3; $attempt++) {
                $salesAndTraffic = $this->fetchSalesAndTrafficReport($key, $start, $end, $marketplaceId);
                if (!empty($salesAndTraffic)) {
                    $withTraffic = count(array_filter($salesAndTraffic, function ($row) {
                        return (int) ($row['trafficByAsin']['sessions'] ?? 0) > 0;
                    }));
                    $reportIsSane = $storedCount === 0 || $withTraffic >= (int) floor($storedCount * 0.6);
                    if ($reportIsSane) {
                        break;
                    }
                    Log::warning("Sales & Traffic report for $key looks partial", [
                        'attempt' => $attempt, 'report_asins_with_traffic' => $withTraffic, 'stored_rows_with_traffic' => $storedCount,
                    ]);
                }
                if ($attempt < 3) {
                    // createReport is heavily rate-limited (QuotaExceeded / 429); back off before retrying.
                    sleep(75 * $attempt);
                }
            }

            if (empty($salesAndTraffic)) {
                Log::error("Sales & Traffic report for $key unavailable after retries; window skipped");
                $this->error("Sales & Traffic report for $key unavailable; skipped");
                continue;
            }
        
            // For L30, pre-fetch campaign reports for organic_views calculation
            $kwCampaignsL30 = collect();
            $ptCampaignsL30 = collect();
            $hlCampaignsL30 = collect();
            
            if ($key === 'l30') {
                // Fetch all SP campaigns for L30 (KW and PT)
                $allSpCampaignsL30 = AmazonSpCampaignReport::where('ad_type', 'SPONSORED_PRODUCTS')
                    ->where('report_date_range', 'L30')
                    ->where('campaignStatus', '!=', 'ARCHIVED')
                    ->get();
                
                // Separate KW (not PT) and PT campaigns
                $kwCampaignsL30 = $allSpCampaignsL30->filter(function($item) {
                    $name = strtoupper($item->campaignName);
                    return !str_contains($name, ' PT') && !str_contains($name, ' PT.');
                });
                
                $ptCampaignsL30 = $allSpCampaignsL30->filter(function($item) {
                    $name = strtoupper($item->campaignName);
                    return (str_ends_with($name, ' PT') || str_ends_with($name, ' PT.')) 
                           && !str_contains($name, 'FBA PT');
                });
                
                // Fetch all SB campaigns for L30 (HL)
                $hlCampaignsL30 = AmazonSbCampaignReport::where('ad_type', 'SPONSORED_BRANDS')
                    ->where('report_date_range', 'L30')
                    ->where('campaignStatus', '!=', 'ARCHIVED')
                    ->get();
            }
            
            if ($key === 'l7') {
                // Fetch all SP campaigns for L7 (KW and PT)
                $allSpCampaignsL7 = AmazonSpCampaignReport::where('ad_type', 'SPONSORED_PRODUCTS')
                    ->where('report_date_range', 'L7')
                    ->where('campaignStatus', '!=', 'ARCHIVED')
                    ->get();
                
                $this->info("Fetched {$allSpCampaignsL7->count()} SP campaigns for L7");
                
                // Separate KW (not PT) and PT campaigns
                $kwCampaignsL7 = $allSpCampaignsL7->filter(function($item) {
                    $name = strtoupper($item->campaignName);
                    return !str_contains($name, ' PT') && !str_contains($name, ' PT.');
                });
                
                $ptCampaignsL7 = $allSpCampaignsL7->filter(function($item) {
                    $name = strtoupper($item->campaignName);
                    return (str_ends_with($name, ' PT') || str_ends_with($name, ' PT.')) 
                           && !str_contains($name, 'FBA PT');
                });
                
                // Fetch all SB campaigns for L7 (HL)
                $hlCampaignsL7 = AmazonSbCampaignReport::where('ad_type', 'SPONSORED_BRANDS')
                    ->where('report_date_range', 'L7')
                    ->where('campaignStatus', '!=', 'ARCHIVED')
                    ->get();
                    
                $this->info("L7 Campaigns - KW: {$kwCampaignsL7->count()}, PT: {$ptCampaignsL7->count()}, HL: {$hlCampaignsL7->count()}");
            }
        
            $seenAsins = [];
            foreach ($salesAndTraffic as $asinData) {
                $asin = $asinData['childAsin'] ?? null;
                $unitsOrdered = $asinData['salesByAsin']['unitsOrdered'] ?? 0;
                $sessions = $asinData['trafficByAsin']['sessions'] ?? 0;
        
                if (!$asin) {
                    Log::warning("ASIN missing in entry");
                    continue;
                }
                $seenAsins[$asin] = true;
    
                // Get the amazon_datasheet record to access SKU
                $amazonSheet = AmazonDatasheet::where('asin', $asin)->first();
                
                if (!$amazonSheet) {
                    Log::info("ASIN not found in database: $asin");
                    continue;
                }
                
                $updateData = [
                    "units_ordered_{$key}" => $unitsOrdered,
                    "sessions_{$key}"      => $sessions,
                ];
                if ($key === 'l30' && Schema::hasColumn('amazon_datsheets', 'buy_box_percentage')) {
                    $bbPct = AmazonDatasheet::normalizeBuyBoxPercentage(
                        $asinData['trafficByAsin']['buyBoxPercentage'] ?? null
                    );
                    if ($bbPct !== null) {
                        $updateData['buy_box_percentage'] = $bbPct;
                    }
                }
                if ($key === 'l1') {
                    $updateData['sessions_l1'] = intval($sessions);
                    unset($updateData['units_ordered_l1']);
                }
                
                // Calculate organic_views for L30 and L7 data using formula:
                // Organic Views = Total Detail Page Views - Ads Attributed Views
                // Total Detail Page Views = sessions
                // Ads Attributed Views = sum of clicks (KW + PT + HL)
                if ($key === 'l30') {
                    $kwClicksL30 = 0;
                    $ptClicksL30 = 0;
                    $hlClicksL30 = 0;
                    
                    // Only fetch campaign data if SKU is available
                    if (!empty($amazonSheet->sku)) {
                        $sku = strtoupper(trim($amazonSheet->sku));
                        $cleanSku = strtoupper(trim(rtrim($sku, '.')));
                        
                        // Get KW clicks_l30 from pre-fetched campaigns (campaignName matches SKU exactly, NOT PT)
                        $kwCampaign = $kwCampaignsL30->first(function($item) use ($cleanSku) {
                            $campaignName = strtoupper(trim(rtrim($item->campaignName, '.')));
                            return $campaignName === $cleanSku;
                        });
                        $kwClicksL30 = $kwCampaign ? intval($kwCampaign->clicks ?? 0) : 0;
                        
                        // Get PT clicks_l30 from pre-fetched campaigns (campaignName ends with "SKU PT", exclude FBA PT)
                        $ptCampaign = $ptCampaignsL30->first(function($item) use ($sku) {
                            $cleanName = strtoupper(trim($item->campaignName));
                            return (str_ends_with($cleanName, $sku . ' PT') || 
                                    str_ends_with($cleanName, $sku . ' PT.'));
                        });
                        $ptClicksL30 = $ptCampaign ? intval($ptCampaign->clicks ?? 0) : 0;
                        
                        // Get HL clicks_l30 from pre-fetched campaigns (campaignName equals SKU or "SKU HEAD")
                        $hlCampaign = $hlCampaignsL30->first(function($item) use ($sku) {
                            $cleanName = strtoupper(trim($item->campaignName));
                            $expected1 = $sku;
                            $expected2 = $sku . ' HEAD';
                            return ($cleanName === $expected1 || $cleanName === $expected2);
                        });
                        $hlClicksL30 = $hlCampaign ? intval($hlCampaign->clicks ?? 0) : 0;
                    }
                    
                    // Calculate organic_views for L30
                    // Use the sessions value from API response (which will be stored as sessions_l30)
                    // Organic Views = Total Detail Page Views - Ads Attributed Views
                    $totalDetailPageViews = intval($sessions); // This is sessions_l30 from API
                    $adsAttributedViews = $kwClicksL30 + $ptClicksL30 + $hlClicksL30;
                    $organicViews = max(0, $totalDetailPageViews - $adsAttributedViews); // Ensure non-negative
                    
                    $updateData['organic_views'] = $organicViews;
                }
                
                if ($key === 'l7') {
                    $kwClicksL7 = 0;
                    $ptClicksL7 = 0;
                    $hlClicksL7 = 0;
                    
                    // Only fetch campaign data if SKU is available
                    if (!empty($amazonSheet->sku)) {
                        $sku = strtoupper(trim($amazonSheet->sku));
                        $cleanSku = strtoupper(trim(rtrim($sku, '.')));
                        
                        // Get KW clicks_l7 from pre-fetched campaigns (campaignName matches SKU exactly, NOT PT)
                        $kwCampaign = $kwCampaignsL7->first(function($item) use ($cleanSku) {
                            $campaignName = strtoupper(trim(rtrim($item->campaignName, '.')));
                            return $campaignName === $cleanSku;
                        });
                        $kwClicksL7 = $kwCampaign ? intval($kwCampaign->clicks ?? 0) : 0;
                        
                        // Get PT clicks_l7 from pre-fetched campaigns (campaignName ends with "SKU PT", exclude FBA PT)
                        $ptCampaign = $ptCampaignsL7->first(function($item) use ($sku) {
                            $cleanName = strtoupper(trim($item->campaignName));
                            return (str_ends_with($cleanName, $sku . ' PT') || 
                                    str_ends_with($cleanName, $sku . ' PT.'));
                        });
                        $ptClicksL7 = $ptCampaign ? intval($ptCampaign->clicks ?? 0) : 0;
                        
                        // Get HL clicks_l7 from pre-fetched campaigns (campaignName equals SKU or "SKU HEAD")
                        $hlCampaign = $hlCampaignsL7->first(function($item) use ($sku) {
                            $cleanName = strtoupper(trim($item->campaignName));
                            $expected1 = $sku;
                            $expected2 = $sku . ' HEAD';
                            return ($cleanName === $expected1 || $cleanName === $expected2);
                        });
                        $hlClicksL7 = $hlCampaign ? intval($hlCampaign->clicks ?? 0) : 0;
                    }
                    
                    // Calculate organic_views_7 for L7
                    // Use the sessions value from API response (which will be stored as sessions_l7)
                    // Organic Views = Total Detail Page Views - Ads Attributed Views
                    $totalDetailPageViews = intval($sessions); // This is sessions_l7 from API
                    $adsAttributedViews = $kwClicksL7 + $ptClicksL7 + $hlClicksL7;
                    $organicViews7 = max(0, $totalDetailPageViews - $adsAttributedViews); // Ensure non-negative
                    
                    $updateData['organic_views_7'] = $organicViews7;
                    
                    // Debug logging
                    Log::info("L7 Organic Views Calculation", [
                        'sku' => $amazonSheet->sku ?? 'N/A',
                        'asin' => $asin,
                        'sessions_l7' => $totalDetailPageViews,
                        'kw_clicks' => $kwClicksL7,
                        'pt_clicks' => $ptClicksL7,
                        'hl_clicks' => $hlClicksL7,
                        'total_ad_clicks' => $adsAttributedViews,
                        'organic_views_7' => $organicViews7
                    ]);
                }
                
                try {
                    $amazonSheet->update($updateData);

                    // Several SKUs can share one ASIN (e.g. "CS 06 2W 4PCS" and "CS 06 2W 2PAIR").
                    // The report is per ASIN, so only the first row used to get sessions and the
                    // siblings stayed NULL (page showed Views 0 while Sold was > 0). Traffic
                    // (sessions / buy box) is ASIN-level, so copy it to the siblings. Units are
                    // NOT copied: they would double count in sheet totals.
                    $siblingData = ["sessions_{$key}" => $sessions];
                    if (isset($updateData['buy_box_percentage'])) {
                        $siblingData['buy_box_percentage'] = $updateData['buy_box_percentage'];
                    }
                    if ($key === 'l1') {
                        $siblingData['sessions_l1'] = intval($sessions);
                    }
                    AmazonDatasheet::where('asin', $asin)
                        ->where('id', '!=', $amazonSheet->id)
                        ->update($siblingData);
                } catch (\Throwable $e) {
                    // One bad row must not abort the rest of the window.
                    Log::error("Sales & Traffic update failed for $key / $asin: " . $e->getMessage());
                }
            }

            // ASINs absent from a complete report had no traffic in the window. Store 0 (not
            // NULL / a stale old value) so CVR and the rules read a real number.
            if ($reportIsSane && !empty($seenAsins)) {
                $zero = ["sessions_{$key}" => 0];
                if ($key !== 'l1') {
                    $zero["units_ordered_{$key}"] = 0;
                }
                $affected = AmazonDatasheet::whereNotNull('asin')
                    ->whereNotIn('asin', array_keys($seenAsins))
                    ->where(function ($q) use ($key) {
                        $q->whereNull("sessions_{$key}")->orWhere("sessions_{$key}", '>', 0);
                    })
                    ->update($zero);
                Log::info("Sales & Traffic $key: zero-filled $affected SKUs absent from the report");
            }
        }
    
        $this->info('Sales and traffic data updated for L7, L15, L30, L60, and L90.');
    }

    /**
     * Request, poll (bounded) and download one GET_SALES_AND_TRAFFIC_REPORT window.
     * Returns the salesAndTrafficByAsin rows, or null when the report could not be had.
     * A fresh access token is used per window (the token lives ~1h; the full run can exceed it).
     */
    private function fetchSalesAndTrafficReport(string $key, string $start, string $end, $marketplaceId): ?array
    {
        $accessToken = $this->getAccessToken();
        $headers = ['x-amz-access-token' => $accessToken];

        $response = Http::withHeaders($headers)
            ->post('https://sellingpartnerapi-na.amazon.com/reports/2021-06-30/reports', [
                'reportType' => 'GET_SALES_AND_TRAFFIC_REPORT',
                'marketplaceIds' => [$marketplaceId],
                'dataStartTime' => $start,
                'dataEndTime' => $end,
                'reportOptions' => ['asinGranularity' => 'CHILD'],
            ]);

        $reportId = $response['reportId'] ?? null;
        if (!$reportId) {
            Log::error("Failed to create Sales & Traffic report for $key", ['body' => $response->body()]);
            return null;
        }

        $status = null;
        $processingStatus = 'UNKNOWN';
        for ($i = 0; $i < 60; $i++) { // ~15 min max; the old loop could spin forever on CANCELLED/FATAL
            sleep(15);
            $status = Http::withHeaders($headers)
                ->get("https://sellingpartnerapi-na.amazon.com/reports/2021-06-30/reports/{$reportId}");
            $processingStatus = $status['processingStatus'] ?? 'UNKNOWN';
            if ($processingStatus === 'DONE') {
                break;
            }
            if (in_array($processingStatus, ['CANCELLED', 'FATAL'], true)) {
                break;
            }
        }
        if ($processingStatus !== 'DONE') {
            Log::error("Sales & Traffic report for $key ended as $processingStatus", ['reportId' => $reportId]);
            return null;
        }

        $documentId = $status['reportDocumentId'] ?? null;
        if (!$documentId) {
            Log::error("No documentId for Sales & Traffic report $reportId ($key)");
            return null;
        }

        $doc = Http::withHeaders($headers)
            ->get("https://sellingpartnerapi-na.amazon.com/reports/2021-06-30/documents/{$documentId}");
        $url = $doc['url'] ?? null;
        if (!$url) {
            Log::error("No document URL for $key");
            return null;
        }

        $rows = $this->getGZConvertedData($url);
        if (!isset($rows[0])) {
            Log::warning("Empty rows returned for $key");
            return null;
        }

        $decoded = json_decode($rows[0], true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            Log::error("JSON decode error for $key: " . json_last_error_msg());
            return null;
        }

        $byAsin = $decoded['salesAndTrafficByAsin'] ?? [];
        if (empty($byAsin)) {
            Log::warning("No salesAndTrafficByAsin data for $key");
            return null;
        }

        return $byAsin;
    }

    private function getGZConvertedData($url)
    {
        try {
            $response = Http::timeout(120)->get($url);
            if (!$response->ok()) {
                Log::error("Failed to download GZ file from: " . $url);
                return null;
            }
    
            $gzPath = storage_path('app/temp_' . uniqid() . '.gz');
            $extractedPath = storage_path('app/extracted_' . uniqid() . '.tsv');
    
            file_put_contents($gzPath, $response->body());
    
            // Extract
            $gz = gzopen($gzPath, 'rb');
            $out = fopen($extractedPath, 'wb');
            while (!gzeof($gz)) {
                fwrite($out, gzread($gz, 4096));
            }
            fclose($out);
            gzclose($gz);
    
            $content = file_get_contents($extractedPath);
    
            // Cleanup temp files
            @unlink($gzPath);
            @unlink($extractedPath);
    
            return explode("\n", trim($content)); // Return rows including header
        } catch (\Exception $e) {
            Log::error('Error extracting GZ: ' . $e->getMessage());
            return null;
        }
    }
}