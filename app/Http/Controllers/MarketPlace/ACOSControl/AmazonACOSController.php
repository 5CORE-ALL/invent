<?php

namespace App\Http\Controllers\MarketPlace\ACOSControl;

use App\Http\Controllers\Controller;
use App\Models\AmazonAdsNar;
use App\Models\AmazonDatasheet;
use App\Models\AmazonDataView;
use App\Models\AmazonSbCampaignReport;
use App\Models\AmazonSpCampaignReport;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Services\FbaInventoryService;
use GuzzleHttp\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AmazonACOSController extends Controller
{
    protected $profileId;

    public function __construct()
    {
        parent::__construct();
        $this->profileId = config('services.amazon_ads.profile_ids');
    }

    public function getAccessToken()
    {
        $fetchToken = function () {
            $client = new Client();
            $response = $client->post('https://api.amazon.com/auth/o2/token', [
                'form_params' => [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => config('services.amazon_ads.refresh_token'),
                    'client_id' => config('services.amazon_ads.client_id'),
                    'client_secret' => config('services.amazon_ads.client_secret'),
                ],
            ]);
            $data = json_decode($response->getBody(), true);
            return $data['access_token'];
        };

        try {
            return cache()->remember('amazon_ads_access_token', 55 * 60, $fetchToken);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'Failed to open stream') || str_contains($msg, 'No such file or directory')) {
                Log::warning('Amazon Ads: cache write failed (storage dir missing?). Fetching token without cache. Fix: php artisan storage:ensure --fix', ['error' => $msg]);
                return $fetchToken();
            }
            throw $e;
        }
    }

    /**
     * SP Campaigns v3 update: `campaignId` must be a JSON string; `budget.budget` must be a JSON number (float).
     * A numeric campaign id caused: NUMBER_VALUE can not be converted to a String.
     */
    private static function spCampaignDailyBudgetAmount(float $amount): float
    {
        return round($amount, 2);
    }

    /**
     * Update SP daily budgets. Parses Amazon success/error lists and retries failures once.
     *
     * @param  list<string|int>  $campaignIds
     * @param  list<float|int|string>  $newBgts
     * @return array{
     *     message: string,
     *     status: int,
     *     data?: list<mixed>,
     *     error?: string,
     *     success_ids: list<string>,
     *     failed: list<array{campaign_id: string, reason: string}>,
     *     success_count: int,
     *     failed_count: int
     * }
     */
    public function updateAutoAmazonCampaignBgt(array $campaignIds, array $newBgts)
    {
        ini_set('max_execution_time', 300);
        ini_set('memory_limit', '512M');

        if (empty($campaignIds) || empty($newBgts)) {
            Log::warning('updateAutoAmazonCampaignBgt called with empty inputs', [
                'campaign_ids_count' => count($campaignIds),
                'new_bgts_count' => count($newBgts),
            ]);

            return [
                'message' => 'Campaign IDs and new budgets are required',
                'status' => 400,
                'success_ids' => [],
                'failed' => [],
                'success_count' => 0,
                'failed_count' => 0,
            ];
        }

        $budgetByCid = [];
        foreach ($campaignIds as $index => $campaignId) {
            $cid = trim((string) $campaignId);
            if ($cid === '') {
                continue;
            }
            $budgetByCid[$cid] = self::spCampaignDailyBudgetAmount((float) ($newBgts[$index] ?? 0));
        }

        if ($budgetByCid === []) {
            return [
                'message' => 'No campaigns found to update',
                'status' => 404,
                'success_ids' => [],
                'failed' => [],
                'success_count' => 0,
                'failed_count' => 0,
            ];
        }

        Log::info('updateAutoAmazonCampaignBgt: starting SP campaign budget update', [
            'campaign_ids_count' => count($budgetByCid),
        ]);

        try {
            $outcome = $this->putSpCampaignBudgetsWithRetry($budgetByCid);

            return [
                'message' => $outcome['failed'] === []
                    ? 'BGT updated successfully'
                    : 'BGT update completed with failures',
                'data' => $outcome['raw'],
                'status' => $outcome['failed'] === [] ? 200 : 207,
                'success_ids' => $outcome['success_ids'],
                'failed' => $outcome['failed'],
                'success_count' => count($outcome['success_ids']),
                'failed_count' => count($outcome['failed']),
            ];
        } catch (\Exception $e) {
            Log::error('Error updating SP campaign budgets', [
                'campaign_ids' => array_keys($budgetByCid),
                'error' => $e->getMessage(),
            ]);
            $failed = [];
            foreach ($budgetByCid as $cid => $_bgt) {
                $failed[] = ['campaign_id' => (string) $cid, 'reason' => $e->getMessage()];
            }

            return [
                'message' => 'Error updating BGT',
                'error' => $e->getMessage(),
                'status' => 500,
                'success_ids' => [],
                'failed' => $failed,
                'success_count' => 0,
                'failed_count' => count($failed),
            ];
        }
    }

    /**
     * @param  array<string, float>  $budgetByCid
     * @return array{success_ids: list<string>, failed: list<array{campaign_id: string, reason: string}>, raw: list<mixed>}
     */
    private function putSpCampaignBudgetsWithRetry(array $budgetByCid): array
    {
        $raw = [];
        $pending = $budgetByCid;
        $successIds = [];
        $failed = [];

        for ($attempt = 1; $attempt <= 2 && $pending !== []; $attempt++) {
            $payload = [];
            foreach ($pending as $cid => $bgt) {
                $payload[] = [
                    'campaignId' => (string) $cid,
                    'budget' => [
                        'budget' => $bgt,
                        'budgetType' => 'DAILY',
                    ],
                ];
            }

            $chunkRaw = [];
            $accessToken = $this->getAccessToken();
            $client = new Client();
            foreach (array_chunk($payload, 100) as $chunk) {
                $response = $client->put('https://advertising-api.amazon.com/sp/campaigns', [
                    'headers' => [
                        'Amazon-Advertising-API-ClientId' => config('services.amazon_ads.client_id'),
                        'Authorization' => 'Bearer '.$accessToken,
                        'Amazon-Advertising-API-Scope' => $this->profileId,
                        'Content-Type' => 'application/vnd.spCampaign.v3+json',
                        'Accept' => 'application/vnd.spCampaign.v3+json',
                    ],
                    'json' => ['campaigns' => $chunk],
                    'timeout' => 60,
                    'connect_timeout' => 30,
                ]);
                $decoded = json_decode((string) $response->getBody(), true);
                $chunkRaw[] = $decoded;
                $raw[] = $decoded;
            }

            $parsed = self::parseAmazonCampaignUpdateOutcome($chunkRaw, array_keys($pending));
            foreach ($parsed['success_ids'] as $cid) {
                $successIds[] = $cid;
                unset($pending[$cid]);
            }
            $failed = $parsed['failed'];
            // Keep only still-pending failures for retry
            $retryPending = [];
            foreach ($failed as $f) {
                $cid = (string) ($f['campaign_id'] ?? '');
                if ($cid !== '' && isset($pending[$cid])) {
                    $retryPending[$cid] = $pending[$cid];
                }
            }
            $pending = $retryPending;

            if ($attempt === 1 && $pending !== []) {
                Log::warning('updateAutoAmazonCampaignBgt: retrying failed SP budget updates', [
                    'attempt' => 2,
                    'count' => count($pending),
                    'campaign_ids' => array_keys($pending),
                ]);
                usleep(400000);
            }
        }

        return [
            'success_ids' => array_values(array_unique($successIds)),
            'failed' => array_values($failed),
            'raw' => $raw,
        ];
    }

    /**
     * @param  list<mixed>  $responseChunks
     * @param  list<string>  $requestedIds
     * @return array{success_ids: list<string>, failed: list<array{campaign_id: string, reason: string}>}
     */
    private static function parseAmazonCampaignUpdateOutcome(array $responseChunks, array $requestedIds): array
    {
        $success = [];
        $failedByCid = [];

        foreach ($responseChunks as $decoded) {
            if (! is_array($decoded)) {
                continue;
            }
            $bucket = $decoded['campaigns'] ?? $decoded;
            if (! is_array($bucket)) {
                continue;
            }
            foreach (($bucket['success'] ?? []) as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $cid = trim((string) ($row['campaignId'] ?? $row['campaign_id'] ?? ''));
                if ($cid !== '') {
                    $success[$cid] = true;
                    unset($failedByCid[$cid]);
                }
            }
            foreach (($bucket['error'] ?? []) as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $cid = trim((string) ($row['campaignId'] ?? $row['campaign_id'] ?? ''));
                if ($cid === '') {
                    continue;
                }
                $errs = $row['errors'] ?? $row['error'] ?? null;
                $reason = 'Amazon rejected budget update';
                if (is_array($errs)) {
                    $parts = [];
                    foreach ($errs as $e) {
                        if (is_array($e)) {
                            $parts[] = trim((string) ($e['errorType'] ?? $e['errorValue'] ?? $e['message'] ?? json_encode($e)));
                        } elseif (is_string($e)) {
                            $parts[] = $e;
                        }
                    }
                    if ($parts !== []) {
                        $reason = implode('; ', $parts);
                    }
                } elseif (is_string($errs) && $errs !== '') {
                    $reason = $errs;
                }
                if (! isset($success[$cid])) {
                    $failedByCid[$cid] = $reason;
                }
            }
        }

        // If Amazon returned neither success nor error for a requested id, treat as failed.
        if ($success === [] && $failedByCid === [] && $requestedIds !== []) {
            foreach ($requestedIds as $cid) {
                $failedByCid[(string) $cid] = 'No success/error entry in Amazon response';
            }
        } else {
            foreach ($requestedIds as $cid) {
                $cid = (string) $cid;
                if (! isset($success[$cid]) && ! isset($failedByCid[$cid])) {
                    $failedByCid[$cid] = 'Missing from Amazon response';
                }
            }
        }

        $failed = [];
        foreach ($failedByCid as $cid => $reason) {
            $failed[] = ['campaign_id' => (string) $cid, 'reason' => (string) $reason];
        }

        return [
            'success_ids' => array_keys($success),
            'failed' => $failed,
        ];
    }

    public function updateAmazonCampaignBgt(Request $request)
    {
        ini_set('max_execution_time', 300);
        ini_set('memory_limit', '512M');

        $campaignIds = $request->input('campaign_ids', []);
        $newBgts = $request->input('bgts', []);

        if (empty($campaignIds) || empty($newBgts)) {
            return response()->json([
                'message' => 'Campaign IDs and new budgets are required',
                'status' => 400
            ]);
        }

        $allCampaigns = [];

        foreach ($campaignIds as $index => $campaignId) {
            $newBgt = floatval($newBgts[$index] ?? 0);

            $allCampaigns[] = [
                'campaignId' => (string) $campaignId,
                'budget' => [
                    'budget' => self::spCampaignDailyBudgetAmount($newBgt),
                    'budgetType' => 'DAILY',
                ],
            ];
        }

        if (empty($allCampaigns)) {
            return response()->json([
                'message' => 'No campaigns found to update',
                'status' => 404,
            ]);
        }

        $accessToken = $this->getAccessToken();
        $client = new Client();
        $url = 'https://advertising-api.amazon.com/sp/campaigns';
        $results = [];

        try {
            $chunks = array_chunk($allCampaigns, 100);
            foreach ($chunks as $chunk) {
                $response = $client->put($url, [
                    'headers' => [
                        'Amazon-Advertising-API-ClientId' => config('services.amazon_ads.client_id'),
                        'Authorization' => 'Bearer ' . $accessToken,
                        'Amazon-Advertising-API-Scope' => $this->profileId,
                        'Content-Type' => 'application/vnd.spCampaign.v3+json',
                        'Accept' => 'application/vnd.spCampaign.v3+json',
                    ],
                    'json' => [
                        'campaigns' => $chunk
                    ],
                    'timeout' => 60,
                    'connect_timeout' => 30,
                ]);

                $results[] = json_decode($response->getBody(), true);
            }
            return response()->json([
                'message' => 'Campaign budget updated successfully',
                'data' => $results,
                'status' => 200,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error updating campaign budgets',
                'error' => $e->getMessage(),
                'status' => 500,
            ]);
        }
    }

    /**
     * Update SB daily budgets. Parses Amazon success/error lists and retries failures once.
     *
     * @param  list<string|int>  $campaignIds
     * @param  list<float|int|string>  $newBgts
     * @return array{
     *     message: string,
     *     status: int,
     *     data?: list<mixed>,
     *     error?: string,
     *     success_ids: list<string>,
     *     failed: list<array{campaign_id: string, reason: string}>,
     *     success_count: int,
     *     failed_count: int
     * }
     */
    public function updateAutoAmazonSbCampaignBgt(array $campaignIds, array $newBgts)
    {
        ini_set('max_execution_time', 300);
        ini_set('memory_limit', '512M');

        if (empty($campaignIds) || empty($newBgts)) {
            return [
                'message' => 'Campaign IDs and new budgets are required',
                'status' => 400,
                'success_ids' => [],
                'failed' => [],
                'success_count' => 0,
                'failed_count' => 0,
            ];
        }

        $budgetByCid = [];
        foreach ($campaignIds as $index => $campaignId) {
            $cid = trim((string) $campaignId);
            if ($cid === '') {
                continue;
            }
            $budgetByCid[$cid] = self::spCampaignDailyBudgetAmount((float) ($newBgts[$index] ?? 0));
        }

        if ($budgetByCid === []) {
            return [
                'message' => 'No campaigns found to update',
                'status' => 404,
                'success_ids' => [],
                'failed' => [],
                'success_count' => 0,
                'failed_count' => 0,
            ];
        }

        try {
            $raw = [];
            $pending = $budgetByCid;
            $successIds = [];
            $failed = [];

            for ($attempt = 1; $attempt <= 2 && $pending !== []; $attempt++) {
                $payload = [];
                foreach ($pending as $cid => $bgt) {
                    $payload[] = [
                        'campaignId' => (string) $cid,
                        'budget' => $bgt,
                    ];
                }

                $chunkRaw = [];
                $accessToken = $this->getAccessToken();
                $client = new Client();
                foreach (array_chunk($payload, 10) as $chunk) {
                    $response = $client->put('https://advertising-api.amazon.com/sb/v4/campaigns', [
                        'headers' => [
                            'Amazon-Advertising-API-ClientId' => config('services.amazon_ads.client_id'),
                            'Authorization' => 'Bearer '.$accessToken,
                            'Amazon-Advertising-API-Scope' => $this->profileId,
                            'Content-Type' => 'application/vnd.sbcampaignresource.v4+json',
                            'Accept' => 'application/vnd.sbcampaignresource.v4+json',
                        ],
                        'json' => ['campaigns' => $chunk],
                        'timeout' => 60,
                        'connect_timeout' => 30,
                    ]);
                    $decoded = json_decode((string) $response->getBody(), true);
                    $chunkRaw[] = $decoded;
                    $raw[] = $decoded;
                }

                $parsed = self::parseAmazonCampaignUpdateOutcome($chunkRaw, array_keys($pending));
                foreach ($parsed['success_ids'] as $cid) {
                    $successIds[] = $cid;
                    unset($pending[$cid]);
                }
                $failed = $parsed['failed'];
                $retryPending = [];
                foreach ($failed as $f) {
                    $cid = (string) ($f['campaign_id'] ?? '');
                    if ($cid !== '' && isset($pending[$cid])) {
                        $retryPending[$cid] = $pending[$cid];
                    }
                }
                $pending = $retryPending;
                if ($attempt === 1 && $pending !== []) {
                    usleep(400000);
                }
            }

            return [
                'message' => $failed === []
                    ? 'Campaign bgt updated successfully'
                    : 'Campaign bgt update completed with failures',
                'data' => $raw,
                'status' => $failed === [] ? 200 : 207,
                'success_ids' => array_values(array_unique($successIds)),
                'failed' => array_values($failed),
                'success_count' => count(array_unique($successIds)),
                'failed_count' => count($failed),
            ];
        } catch (\Exception $e) {
            $failed = [];
            foreach ($budgetByCid as $cid => $_bgt) {
                $failed[] = ['campaign_id' => (string) $cid, 'reason' => $e->getMessage()];
            }

            return [
                'message' => 'Error updating campaign bgt',
                'error' => $e->getMessage(),
                'status' => 500,
                'success_ids' => [],
                'failed' => $failed,
                'success_count' => 0,
                'failed_count' => count($failed),
            ];
        }
    }

    public function updateAmazonSbCampaignBgt(Request $request)
    {
        ini_set('max_execution_time', 300);
        ini_set('memory_limit', '512M');
        
        $campaignIds = $request->input('campaign_ids', []);
        $newBgts = $request->input('bgts', []);

        if (empty($campaignIds) || empty($newBgts)) {
            return response()->json([
                'message' => 'Campaign IDs and new budgets are required',
                'status' => 400
            ]);
        }

        $allCampaigns = [];

        foreach ($campaignIds as $index => $campaignId) {
            $newBgt = floatval($newBgts[$index] ?? 0);

            $allCampaigns[] = [
                'campaignId' => (string) $campaignId,
                'budget' => $newBgt,
            ];
        }

        if (empty($allCampaigns)) {
            return response()->json([
                'message' => 'No campaigns found to update',
                'status' => 404,
            ]);
        }

        $accessToken = $this->getAccessToken();
        $client = new Client();
        $url = 'https://advertising-api.amazon.com/sb/v4/campaigns';
        $results = [];

        try {
            $chunks = array_chunk($allCampaigns, 10);
            foreach ($chunks as $chunk) {
                $response = $client->put($url, [
                    'headers' => [
                        'Amazon-Advertising-API-ClientId' => config('services.amazon_ads.client_id'),
                        'Authorization' => 'Bearer ' . $accessToken,
                        'Amazon-Advertising-API-Scope' => $this->profileId,
                        'Content-Type' => 'application/vnd.sbcampaignresource.v4+json',
                        'Accept' => 'application/vnd.sbcampaignresource.v4+json',
                    ],
                    'json' => [
                        'campaigns' => $chunk
                    ],
                    'timeout' => 60,
                    'connect_timeout' => 30,
                ]);

                $results[] = json_decode($response->getBody(), true);
            }
            return response()->json([
                'message' => 'Campaign budget updated successfully',
                'data' => $results,
                'status' => 200,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error updating campaign budgets',
                'error' => $e->getMessage(),
                'status' => 500,
            ]);
        }
    }

    public function amazonAcosKwControl(){
        return view('market-places.acos-control.amazon-acos-kw-control');
    }

    public function amazonAcosKwControlData(){

        $productMasters = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        $skus = $productMasters->pluck('sku')->filter()->unique()->values()->all();

        $amazonDatasheetsBySku = AmazonDatasheet::whereIn('sku', $skus)->get()->keyBy(function ($item) {
            return strtoupper($item->sku);
        });

        $shopifyData = ShopifySku::mapByProductSkus($skus);

        $nrValues = AmazonDataView::whereIn('sku', $skus)->pluck('value', 'sku');

        // Get all KW campaigns (excluding PT and FBA) - without SKU filter to show unmatched campaigns too
        $allCampaignsL30 = AmazonSpCampaignReport::where('ad_type', 'SPONSORED_PRODUCTS')
            ->where('report_date_range', 'L30')
            ->where('campaignName', 'NOT LIKE', '%PT')
            ->where('campaignName', 'NOT LIKE', '%PT.')
            ->where('campaignName', 'NOT LIKE', '%FBA')
            ->where('campaignName', 'NOT LIKE', '%FBA.')
            ->where('campaignStatus', '!=', 'ARCHIVED')
            ->get();

        $allCampaignsL7 = AmazonSpCampaignReport::where('ad_type', 'SPONSORED_PRODUCTS')
            ->where('report_date_range', 'L7')
            ->where('campaignName', 'NOT LIKE', '%PT')
            ->where('campaignName', 'NOT LIKE', '%PT.')
            ->where('campaignName', 'NOT LIKE', '%FBA')
            ->where('campaignName', 'NOT LIKE', '%FBA.')
            ->where('campaignStatus', '!=', 'ARCHIVED')
            ->get();

        $allCampaignsL1 = AmazonSpCampaignReport::where('ad_type', 'SPONSORED_PRODUCTS')
            ->where('report_date_range', 'L1')
            ->where('campaignName', 'NOT LIKE', '%PT')
            ->where('campaignName', 'NOT LIKE', '%PT.')
            ->where('campaignName', 'NOT LIKE', '%FBA')
            ->where('campaignName', 'NOT LIKE', '%FBA.')
            ->where('campaignStatus', '!=', 'ARCHIVED')
            ->get();

        $result = [];
        $matchedCampaignIds = []; // Track which campaigns are matched with SKUs
        $addedCampaignIds = []; // Track which campaign_ids have already been added to result

        // First, process campaigns that match with SKUs
        foreach ($productMasters as $pm) {
            $sku = strtoupper($pm->sku);
            $parent = $pm->parent;

            $amazonSheet = $amazonDatasheetsBySku[$sku] ?? null;
            $shopify = $shopifyData[$pm->sku] ?? null;

            $matchedCampaignL7 = $allCampaignsL7->first(function ($item) use ($sku) {
                $campaignName = strtoupper(trim(rtrim($item->campaignName, '.')));
                $cleanSku = strtoupper(trim(rtrim($sku, '.')));
                return $campaignName === $cleanSku;
            });

            $matchedCampaignL1 = $allCampaignsL1->first(function ($item) use ($sku) {
                $campaignName = strtoupper(trim(rtrim($item->campaignName, '.')));
                $cleanSku = strtoupper(trim(rtrim($sku, '.')));
                return $campaignName === $cleanSku;
            });

            // Prioritize L7, fallback to L1
            $matchedCampaign = $matchedCampaignL7 ?? $matchedCampaignL1;
            
            // Skip if no campaign matched
            if (!$matchedCampaign) {
                continue;
            }
            
            // Get campaign_id and check for duplicates
            $campaignId = $matchedCampaign->campaign_id ?? '';
            if (empty($campaignId) || in_array($campaignId, $addedCampaignIds)) {
                continue; // Skip duplicate campaign_id or empty campaign_id
            }
            
            // Get L30 data for the matched campaign (by campaign_id)
            $matchedCampaignL30 = $allCampaignsL30->first(function ($item) use ($campaignId) {
                return ($item->campaign_id ?? '') === $campaignId;
            });

            $row = [];
            $row['parent'] = $parent;
            $row['sku']    = $pm->sku;
            $row['INV']    = $shopify->inv ?? 0;
            $row['L30']    = $shopify->quantity ?? 0;
            $row['fba']    = $pm->fba ?? null;
            $row['A_L30']  = $amazonSheet->units_ordered_l30 ?? 0;
            $row['price']  = $amazonSheet->price ?? 0;
            $row['campaign_id'] = $campaignId;
            $row['campaignName'] = $matchedCampaign->campaignName ?? '';
            $row['campaignStatus'] = $matchedCampaign->campaignStatus ?? '';
            $row['campaignBudgetAmount'] = $matchedCampaign->campaignBudgetAmount ?? 0;
            $row['l7_cpc'] = $matchedCampaignL7->costPerClick ?? 0;
            
            $row['spend_l30'] = $matchedCampaignL30->spend ?? 0;
            $row['ad_sales_l30'] = $matchedCampaignL30->sales30d ?? 0;
            $row['ad_sold_l30'] = $matchedCampaignL30->unitsSoldSameSku30d ?? 0;

            $sales = $matchedCampaignL30->sales30d ?? 0;
            $spend = $matchedCampaignL30->spend ?? 0;

            if ($sales > 0) {
                $row['acos_L30'] = round(($spend / $sales) * 100, 2);
            } elseif ($spend > 0) {
                $row['acos_L30'] = 100;
            } else {
                $row['acos_L30'] = 0;
            }

            $row['clicks_L30'] = $matchedCampaignL30->clicks ?? 0;

            $row['NRL']  = '';
            $row['NRA'] = '';
            $row['FBA'] = '';
            if (isset($nrValues[$pm->sku])) {
                $raw = $nrValues[$pm->sku];
                if (!is_array($raw)) {
                    $raw = json_decode($raw, true);
                }
                if (is_array($raw)) {
                    $row['NRL']  = $raw['NRL'] ?? null;
                    $row['NRA'] = $raw['NRA'] ?? null;
                    $row['FBA'] = $raw['FBA'] ?? null;
                    $row['TPFT'] = $raw['TPFT'] ?? null;
                }
            }

            if ($row['NRA'] !== 'NRA' && $row['campaignName'] !== '' && !empty($row['campaign_id'])) {
                // Only add if this campaign_id hasn't been added yet (prevent duplicates)
                // This ensures each unique campaign_id appears only once, even if multiple SKUs match it
                if (!in_array($row['campaign_id'], $addedCampaignIds)) {
                    $result[] = (object) $row;
                    $addedCampaignIds[] = $row['campaign_id'];
                    $matchedCampaignIds[] = $row['campaign_id'];
                }
            }
        }

        // Now add campaigns that don't match with any SKU
        $allUniqueCampaigns = $allCampaignsL7->unique('campaign_id')->merge($allCampaignsL1->unique('campaign_id'));
        $matchedCampaignIds = array_unique($matchedCampaignIds);

        foreach ($allUniqueCampaigns as $campaign) {
            $campaignId = $campaign->campaign_id ?? '';
            
            // Skip if already matched with a SKU or already added
            if (empty($campaignId) || in_array($campaignId, $matchedCampaignIds) || in_array($campaignId, $addedCampaignIds)) {
                continue;
            }

            $campaignName = strtoupper(trim($campaign->campaignName ?? ''));
            if (empty($campaignName)) {
                continue;
            }

            // Check if this campaign name exactly matches any SKU
            $matchedSku = null;
            $cleanCampaignName = strtoupper(trim(rtrim($campaignName, '.')));
            foreach ($skus as $sku) {
                $cleanSku = strtoupper(trim(rtrim($sku, '.')));
                if ($cleanCampaignName === $cleanSku) {
                    $matchedSku = $sku;
                    break;
                }
            }

            // If no SKU match found, add as unmatched campaign
            if (!$matchedSku) {
                $matchedCampaignL30 = $allCampaignsL30->first(function ($item) use ($campaignId) {
                    return ($item->campaign_id ?? '') === $campaignId;
                });

                $row = [];
                $row['parent'] = '';
                $row['sku'] = ''; // No SKU match
                $row['INV'] = 0;
                $row['L30'] = 0;
                $row['fba'] = null;
                $row['A_L30'] = 0;
                $row['price'] = 0;
                $row['campaign_id'] = $campaignId;
                $row['campaignName'] = $campaign->campaignName ?? '';
                $row['campaignStatus'] = $campaign->campaignStatus ?? '';
                $row['campaignBudgetAmount'] = $campaign->campaignBudgetAmount ?? ($matchedCampaignL30->campaignBudgetAmount ?? 0);
                $row['l7_cpc'] = $campaign->costPerClick ?? 0;
                $row['spend_l30'] = $matchedCampaignL30->spend ?? 0;
                $row['ad_sales_l30'] = $matchedCampaignL30->sales30d ?? 0;
                $row['ad_sold_l30'] = $matchedCampaignL30->unitsSoldSameSku30d ?? 0;

                $sales = $matchedCampaignL30->sales30d ?? 0;
                $spend = $matchedCampaignL30->spend ?? 0;

                if ($sales > 0) {
                    $row['acos_L30'] = round(($spend / $sales) * 100, 2);
                } elseif ($spend > 0) {
                    $row['acos_L30'] = 100;
                } else {
                    $row['acos_L30'] = 0;
                }

                $row['clicks_L30'] = $matchedCampaignL30->clicks ?? 0;
                $row['NRL'] = '';
                $row['NRA'] = '';
                $row['FBA'] = '';
                $row['TPFT'] = null;

                // Add unmatched campaign (no NRA filter for unmatched campaigns)
                if ($row['campaignName'] !== '' && !in_array($row['campaign_id'], $addedCampaignIds)) {
                    $result[] = (object) $row;
                    $addedCampaignIds[] = $row['campaign_id'];
                }
            }
        }

        return response()->json([
            'message' => 'Data fetched successfully',
            'data'    => $result,
            'status'  => 200,
        ]);
    }

    public function amazonAcosPtControl(){
        return view('market-places.acos-control.amazon-acos-pt-control');
    }

    public function amazonAcosPtControlData(){

        $productMasters = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        $skus = $productMasters->pluck('sku')->filter()->unique()->values()->all();

        $amazonDatasheetsBySku = AmazonDatasheet::whereIn('sku', $skus)->get()->keyBy(function ($item) {
            return strtoupper($item->sku);
        });

        $shopifyData = ShopifySku::mapByProductSkus($skus);

        $nrValues = AmazonDataView::whereIn('sku', $skus)->pluck('value', 'sku');

        // Get all PT campaigns (excluding FBA PT and FBA PT.) - without SKU filter to show unmatched campaigns too
        $allCampaignsL30 = AmazonSpCampaignReport::where('ad_type', 'SPONSORED_PRODUCTS')
            ->where('report_date_range', 'L30')
            ->where('campaignName', 'LIKE', '%PT')
            ->where('campaignName', 'NOT LIKE', '%FBA PT')
            ->where('campaignName', 'NOT LIKE', '%FBA PT.')
            ->where('campaignStatus', '!=', 'ARCHIVED')
            ->get();

        $allCampaignsL7 = AmazonSpCampaignReport::where('ad_type', 'SPONSORED_PRODUCTS')
            ->where('report_date_range', 'L7')
            ->where('campaignName', 'LIKE', '%PT')
            ->where('campaignName', 'NOT LIKE', '%FBA PT')
            ->where('campaignName', 'NOT LIKE', '%FBA PT.')
            ->where('campaignStatus', '!=', 'ARCHIVED')
            ->get();

        $allCampaignsL1 = AmazonSpCampaignReport::where('ad_type', 'SPONSORED_PRODUCTS')
            ->where('report_date_range', 'L1')
            ->where('campaignName', 'LIKE', '%PT')
            ->where('campaignName', 'NOT LIKE', '%FBA PT')
            ->where('campaignName', 'NOT LIKE', '%FBA PT.')
            ->where('campaignStatus', '!=', 'ARCHIVED')
            ->get();

        $result = [];
        $matchedCampaignIds = []; // Track which campaigns are matched with SKUs
        $addedCampaignIds = []; // Track which campaign_ids have already been added to result

        // First, process campaigns that match with SKUs
        foreach ($productMasters as $pm) {
            $sku = strtoupper($pm->sku);
            $parent = $pm->parent;

            $amazonSheet = $amazonDatasheetsBySku[$sku] ?? null;
            $shopify = $shopifyData[$pm->sku] ?? null;

            // Match PT campaigns: SKU + 'PT' or SKU + 'PT.'
            $matchedCampaignL7 = $allCampaignsL7->first(function ($item) use ($sku) {
                $campaignName = strtoupper(trim($item->campaignName ?? ''));
                $skuClean = strtoupper(trim($sku));
                $expected1 = $skuClean . ' PT';
                $expected2 = $skuClean . ' PT.';
                return in_array($campaignName, [$expected1, $expected2], true);
            });

            $matchedCampaignL1 = $allCampaignsL1->first(function ($item) use ($sku) {
                $campaignName = strtoupper(trim($item->campaignName ?? ''));
                $skuClean = strtoupper(trim($sku));
                $expected1 = $skuClean . ' PT';
                $expected2 = $skuClean . ' PT.';
                return in_array($campaignName, [$expected1, $expected2], true);
            });

            // Prioritize L7, fallback to L1
            $matchedCampaign = $matchedCampaignL7 ?? $matchedCampaignL1;
            
            // Skip if no campaign matched
            if (!$matchedCampaign) {
                continue;
            }
            
            // Get campaign_id and check for duplicates
            $campaignId = $matchedCampaign->campaign_id ?? '';
            if (empty($campaignId) || in_array($campaignId, $addedCampaignIds)) {
                continue; // Skip duplicate campaign_id or empty campaign_id
            }
            
            // Get L30 data for the matched campaign (by campaign_id)
            $matchedCampaignL30 = $allCampaignsL30->first(function ($item) use ($campaignId) {
                return ($item->campaign_id ?? '') === $campaignId;
            });

            $row = [];
            $row['parent'] = $parent;
            $row['sku']    = $pm->sku;
            $row['INV']    = $shopify->inv ?? 0;
            $row['L30']    = $shopify->quantity ?? 0;
            $row['fba']    = $pm->fba ?? null;
            $row['A_L30']  = $amazonSheet->units_ordered_l30 ?? 0;
            $row['price']  = $amazonSheet->price ?? 0;
            $row['campaign_id'] = $campaignId;
            $row['campaignName'] = $matchedCampaign->campaignName ?? '';
            $row['campaignStatus'] = $matchedCampaign->campaignStatus ?? '';
            $row['campaignBudgetAmount'] = $matchedCampaign->campaignBudgetAmount ?? 0;
            $row['l7_cpc'] = $matchedCampaignL7->costPerClick ?? 0;
            
            $row['spend_l30'] = $matchedCampaignL30->spend ?? 0;
            $row['ad_sales_l30'] = $matchedCampaignL30->sales30d ?? 0;
            $row['ad_sold_l30'] = $matchedCampaignL30->unitsSoldSameSku30d ?? 0;

            $sales = $matchedCampaignL30->sales30d ?? 0;
            $spend = $matchedCampaignL30->spend ?? 0;

            if ($sales > 0) {
                $row['acos_L30'] = round(($spend / $sales) * 100, 2);
            } elseif ($spend > 0) {
                $row['acos_L30'] = 100;
            } else {
                $row['acos_L30'] = 0;
            }

            $row['clicks_L30'] = $matchedCampaignL30->clicks ?? 0;

            $row['NRL']  = '';
            $row['NRA'] = '';
            $row['FBA'] = '';
            if (isset($nrValues[$pm->sku])) {
                $raw = $nrValues[$pm->sku];
                if (!is_array($raw)) {
                    $raw = json_decode($raw, true);
                }
                if (is_array($raw)) {
                    $row['NRL']  = $raw['NRL'] ?? null;
                    $row['NRA'] = $raw['NRA'] ?? null;
                    $row['FBA'] = $raw['FBA'] ?? null;
                    $row['TPFT'] = $raw['TPFT'] ?? null;
                }
            }

            if ($row['NRA'] !== 'NRA' && $row['campaignName'] !== '' && !empty($row['campaign_id'])) {
                // Only add if this campaign_id hasn't been added yet (prevent duplicates)
                // This ensures each unique campaign_id appears only once, even if multiple SKUs match it
                if (!in_array($row['campaign_id'], $addedCampaignIds)) {
                    $result[] = (object) $row;
                    $addedCampaignIds[] = $row['campaign_id'];
                    $matchedCampaignIds[] = $row['campaign_id'];
                }
            }
        }

        // Now add campaigns that don't match with any SKU
        $allUniqueCampaigns = $allCampaignsL7->unique('campaign_id')->merge($allCampaignsL1->unique('campaign_id'));
        $matchedCampaignIds = array_unique($matchedCampaignIds);

        foreach ($allUniqueCampaigns as $campaign) {
            $campaignId = $campaign->campaign_id ?? '';
            
            // Skip if already matched with a SKU or already added
            if (empty($campaignId) || in_array($campaignId, $matchedCampaignIds) || in_array($campaignId, $addedCampaignIds)) {
                continue;
            }

            $campaignName = strtoupper(trim($campaign->campaignName ?? ''));
            if (empty($campaignName)) {
                continue;
            }

            // Check if this campaign name exactly matches any SKU + PT pattern
            $matchedSku = null;
            foreach ($skus as $sku) {
                $skuClean = strtoupper(trim($sku));
                $expected1 = $skuClean . ' PT';
                $expected2 = $skuClean . ' PT.';
                if (in_array($campaignName, [$expected1, $expected2], true)) {
                    $matchedSku = $sku;
                    break;
                }
            }

            // If no SKU match found, add as unmatched campaign
            if (!$matchedSku) {
                $matchedCampaignL30 = $allCampaignsL30->first(function ($item) use ($campaignId) {
                    return ($item->campaign_id ?? '') === $campaignId;
                });

                $row = [];
                $row['parent'] = '';
                $row['sku'] = '';
                $row['INV'] = 0;
                $row['L30'] = 0;
                $row['fba'] = null;
                $row['A_L30'] = 0;
                $row['price'] = 0;
                $row['campaign_id'] = $campaignId;
                $row['campaignName'] = $campaign->campaignName ?? '';
                $row['campaignStatus'] = $campaign->campaignStatus ?? '';
                $row['campaignBudgetAmount'] = $campaign->campaignBudgetAmount ?? 0;
                $row['l7_cpc'] = $campaign->costPerClick ?? 0;
                $row['spend_l30'] = $matchedCampaignL30->spend ?? 0;
                $row['ad_sales_l30'] = $matchedCampaignL30->sales30d ?? 0;
                $row['ad_sold_l30'] = $matchedCampaignL30->unitsSoldSameSku30d ?? 0;

                $sales = $matchedCampaignL30->sales30d ?? 0;
                $spend = $matchedCampaignL30->spend ?? 0;

                if ($sales > 0) {
                    $row['acos_L30'] = round(($spend / $sales) * 100, 2);
                } elseif ($spend > 0) {
                    $row['acos_L30'] = 100;
                } else {
                    $row['acos_L30'] = 0;
                }

                $row['clicks_L30'] = $matchedCampaignL30->clicks ?? 0;
                $row['NRL'] = '';
                $row['NRA'] = '';
                $row['FBA'] = '';
                $row['TPFT'] = null;

                // Add unmatched campaign (no NRA filter for unmatched campaigns)
                if ($row['campaignName'] !== '' && !in_array($row['campaign_id'], $addedCampaignIds)) {
                    $result[] = (object) $row;
                    $addedCampaignIds[] = $row['campaign_id'];
                }
            }
        }

        return response()->json([
            'message' => 'Data fetched successfully',
            'data'    => $result,
            'status'  => 200,
        ]);
    }

    function matchCampaign($sku, $campaignReports) {
        $skuClean = preg_replace('/\s+/', ' ', strtoupper(trim($sku)));

        $expected1 = $skuClean . ' PT';
        $expected2 = $skuClean . ' PT.';

        return $campaignReports->first(function ($item) use ($expected1, $expected2) {
            $campaignName = preg_replace('/\s+/', ' ', strtoupper(trim($item->campaignName)));

            return in_array($campaignName, [$expected1, $expected2], true);
        });
    }

    public function pauseCampaigns(array $campaignIds)
    {
        ini_set('max_execution_time', 300);
        ini_set('memory_limit', '512M');

        if (empty($campaignIds)) {
            Log::warning('pauseCampaigns called with empty campaignIds');
            return [
                'message' => 'No campaign IDs provided',
                'status' => 400
            ];
        }

        $accessToken = $this->getAccessToken();
        $client = new Client();
        $url = 'https://advertising-api.amazon.com/sp/campaigns';
        Log::info('pauseCampaigns: starting SP campaign pause', [
            'campaign_ids_count' => count($campaignIds),
        ]);
        $results = [];

        try {
            $allCampaigns = [];
            foreach ($campaignIds as $campaignId) {
                $allCampaigns[] = [
                    'campaignId' => $campaignId,
                    'state' => 'PAUSED'
                ];
            }

            $chunks = array_chunk($allCampaigns, 100);
            foreach ($chunks as $chunk) {
                $response = $client->put($url, [
                    'headers' => [
                        'Amazon-Advertising-API-ClientId' => config('services.amazon_ads.client_id'),
                        'Authorization' => 'Bearer ' . $accessToken,
                        'Amazon-Advertising-API-Scope' => $this->profileId,
                        'Content-Type' => 'application/vnd.spCampaign.v3+json',
                        'Accept' => 'application/vnd.spCampaign.v3+json',
                    ],
                    'json' => [
                        'campaigns' => $chunk
                    ],
                    'timeout' => 60,
                    'connect_timeout' => 30,
                ]);

                $results[] = json_decode($response->getBody(), true);
            }

            // Update database after successful API call
            try {
                AmazonSpCampaignReport::whereIn('campaign_id', $campaignIds)
                    ->update([
                        'campaignStatus' => 'PAUSED',
                        'pink_dil_paused_at' => now()
                    ]);
            } catch (\Exception $dbError) {
                Log::warning('Error updating SP campaign status in database', [
                    'campaign_ids' => $campaignIds,
                    'error' => $dbError->getMessage(),
                ]);
            }

            Log::info('pauseCampaigns: SP campaign pause completed', [
                'campaign_ids_count' => count($campaignIds),
            ]);

            return [
                'message' => 'Campaigns paused successfully',
                'data' => $results,
                'status' => 200,
            ];

        } catch (\Exception $e) {
            Log::error('Error pausing campaigns', [
                'campaign_ids' => $campaignIds,
                'error' => $e->getMessage(),
            ]);
            return [
                'message' => 'Error pausing campaigns',
                'error' => $e->getMessage(),
                'status' => 500,
            ];
        }
    }

    public function toggleAmazonSpCampaignStatus(Request $request)
    {
        ini_set('max_execution_time', 300);
        ini_set('memory_limit', '512M');

        $campaignId = $request->input('campaign_id');
        $status = $request->input('status'); // ENABLED or PAUSED

        if ($campaignId === null || $campaignId === '' || empty($status)) {
            return response()->json([
                'message' => 'Campaign ID and status are required',
                'status' => 400,
            ], 400);
        }

        if (!in_array($status, ['ENABLED', 'PAUSED'])) {
            return response()->json([
                'message' => 'Status must be ENABLED or PAUSED',
                'status' => 400,
            ], 400);
        }

        if ($status === 'ENABLED' && is_scalar($campaignId) && AmazonAdsNar::isOn($campaignId)) {
            return response()->json([
                'message' => 'NAR (No Ads Run) is ON for this campaign. Switch NAR off on /amazon-ads/all before enabling it.',
                'status' => 422,
            ], 422);
        }

        $skuForFba = $request->input('sku');
        if ($status === 'ENABLED' && $skuForFba !== null && $skuForFba !== ''
            && FbaInventoryService::blocksEnableForFbaSuffixZeroFbaInv((string) $skuForFba)) {
            return response()->json([
                'message' => 'Cannot enable ads while FBA inventory is 0 for this FBA-suffix SKU.',
                'status' => 422,
            ], 422);
        }

        $campaignId = is_scalar($campaignId) ? (string) $campaignId : '';
        $profileId = $this->profileId;
        if (is_array($profileId)) {
            $profileId = !empty($profileId) ? (string) reset($profileId) : '';
        } else {
            $profileId = (string) $profileId;
        }
        if ($profileId === '') {
            Log::warning('Amazon Ads: AMAZON_ADS_PROFILE_IDS not set or empty');
            return response()->json([
                'message' => 'Amazon Ads profile is not configured. Set AMAZON_ADS_PROFILE_IDS on the server.',
                'status' => 500,
            ], 500);
        }

        try {
            $accessToken = $this->getAccessToken();
        } catch (\Exception $e) {
            Log::error('Amazon Ads token error: ' . $e->getMessage());
            return response()->json([
                'message' => 'Amazon Ads credentials error. Check AMAZON_ADS_CLIENT_ID, CLIENT_SECRET, REFRESH_TOKEN.',
                'error' => $e->getMessage(),
                'status' => 500,
            ], 500);
        }

        $client = new Client();
        $url = 'https://advertising-api.amazon.com/sp/campaigns';

        try {
            $response = $client->put($url, [
                'headers' => [
                    'Amazon-Advertising-API-ClientId' => config('services.amazon_ads.client_id'),
                    'Authorization' => 'Bearer ' . $accessToken,
                    'Amazon-Advertising-API-Scope' => $profileId,
                    'Content-Type' => 'application/vnd.spCampaign.v3+json',
                    'Accept' => 'application/vnd.spCampaign.v3+json',
                ],
                'json' => [
                    'campaigns' => [
                        [
                            'campaignId' => $campaignId,
                            'state' => $status,
                        ],
                    ],
                ],
                'timeout' => 60,
                'connect_timeout' => 30,
            ]);

            $result = json_decode($response->getBody(), true);

            try {
                $updateData = ['campaignStatus' => $status];
                if ($status === 'PAUSED') {
                    $updateData['pink_dil_paused_at'] = now();
                } else {
                    $updateData['pink_dil_paused_at'] = null;
                }
                AmazonSpCampaignReport::where('campaign_id', $campaignId)->update($updateData);
            } catch (\Exception $dbError) {
                Log::warning('Error updating SP campaign status in database: ' . $dbError->getMessage());
            }

            return response()->json([
                'message' => 'Campaign status updated successfully',
                'data' => $result,
                'status' => 200,
            ]);
        } catch (\GuzzleHttp\Exception\RequestException $e) {
            $msg = $e->getMessage();
            if ($e->hasResponse()) {
                $body = (string) $e->getResponse()->getBody();
                $decoded = json_decode($body, true);
                if (isset($decoded['message'])) {
                    $msg = $decoded['message'];
                } elseif ($body !== '') {
                    $msg = $body;
                }
            }
            Log::error('Error toggling SP campaign status: ' . $msg);
            return response()->json([
                'message' => 'Error updating campaign status',
                'error' => $msg,
                'status' => 500,
            ], 500);
        } catch (\Exception $e) {
            Log::error('Error toggling SP campaign status: ' . $e->getMessage());
            return response()->json([
                'message' => 'Error updating campaign status',
                'error' => $e->getMessage(),
                'status' => 500,
            ], 500);
        }
    }

    public function pauseSbCampaigns(array $campaignIds)
    {
        ini_set('max_execution_time', 300);
        ini_set('memory_limit', '512M');

        if (empty($campaignIds)) {
            return [
                'message' => 'No campaign IDs provided',
                'status' => 400
            ];
        }

        $accessToken = $this->getAccessToken();
        $client = new Client();
        $url = 'https://advertising-api.amazon.com/sb/v4/campaigns';
        $results = [];

        try {
            $allCampaigns = [];
            foreach ($campaignIds as $campaignId) {
                $allCampaigns[] = [
                    'campaignId' => $campaignId,
                    'state' => 'PAUSED'
                ];
            }

            $chunks = array_chunk($allCampaigns, 10);
            foreach ($chunks as $chunk) {
                $response = $client->put($url, [
                    'headers' => [
                        'Amazon-Advertising-API-ClientId' => config('services.amazon_ads.client_id'),
                        'Authorization' => 'Bearer ' . $accessToken,
                        'Amazon-Advertising-API-Scope' => $this->profileId,
                        'Content-Type' => 'application/vnd.sbcampaignresource.v4+json',
                        'Accept' => 'application/vnd.sbcampaignresource.v4+json',
                    ],
                    'json' => [
                        'campaigns' => $chunk
                    ],
                    'timeout' => 60,
                    'connect_timeout' => 30,
                ]);

                $results[] = json_decode($response->getBody(), true);
            }

            // Update database after successful API call
            try {
                AmazonSbCampaignReport::whereIn('campaign_id', $campaignIds)
                    ->update([
                        'campaignStatus' => 'PAUSED',
                        'pink_dil_paused_at' => now()
                    ]);
            } catch (\Exception $dbError) {
                Log::warning('Error updating SB campaign status in database: ' . $dbError->getMessage());
            }

            return [
                'message' => 'SB Campaigns paused successfully',
                'data' => $results,
                'status' => 200,
            ];

        } catch (\Exception $e) {
            Log::error('Error pausing SB campaigns: ' . $e->getMessage());
            return [
                'message' => 'Error pausing SB campaigns',
                'error' => $e->getMessage(),
                'status' => 500,
            ];
        }
    }

    public function toggleAmazonSbCampaignStatus(Request $request)
    {
        ini_set('max_execution_time', 300);
        ini_set('memory_limit', '512M');

        $campaignId = $request->input('campaign_id');
        $status = $request->input('status'); // ENABLED or PAUSED

        if (empty($campaignId) || empty($status)) {
            return response()->json([
                'message' => 'Campaign ID and status are required',
                'status' => 400
            ]);
        }

        if (!in_array($status, ['ENABLED', 'PAUSED'])) {
            return response()->json([
                'message' => 'Status must be ENABLED or PAUSED',
                'status' => 400
            ]);
        }

        if ($status === 'ENABLED' && is_scalar($campaignId) && AmazonAdsNar::isOn($campaignId)) {
            return response()->json([
                'message' => 'NAR (No Ads Run) is ON for this campaign. Switch NAR off on /amazon-ads/all before enabling it.',
                'status' => 422,
            ], 422);
        }

        $skuForFba = $request->input('sku');
        if ($status === 'ENABLED' && $skuForFba !== null && $skuForFba !== ''
            && FbaInventoryService::blocksEnableForFbaSuffixZeroFbaInv((string) $skuForFba)) {
            return response()->json([
                'message' => 'Cannot enable ads while FBA inventory is 0 for this FBA-suffix SKU.',
                'status' => 422,
            ], 422);
        }

        $accessToken = $this->getAccessToken();
        $client = new Client();
        $url = 'https://advertising-api.amazon.com/sb/v4/campaigns';

        try {
            $response = $client->put($url, [
                'headers' => [
                    'Amazon-Advertising-API-ClientId' => config('services.amazon_ads.client_id'),
                    'Authorization' => 'Bearer ' . $accessToken,
                    'Amazon-Advertising-API-Scope' => $this->profileId,
                    'Content-Type' => 'application/vnd.sbcampaignresource.v4+json',
                    'Accept' => 'application/vnd.sbcampaignresource.v4+json',
                ],
                'json' => [
                    'campaigns' => [
                        [
                            'campaignId' => $campaignId,
                            'state' => $status
                        ]
                    ]
                ],
                'timeout' => 60,
                'connect_timeout' => 30,
            ]);

            $result = json_decode($response->getBody(), true);
            
            // Update database after successful API call
            try {
                $updateData = ['campaignStatus' => $status];
                
                // Update pink_dil_paused_at based on status
                if ($status === 'PAUSED') {
                    $updateData['pink_dil_paused_at'] = now();
                } else {
                    // When enabling, clear pink_dil_paused_at
                    $updateData['pink_dil_paused_at'] = null;
                }
                
                AmazonSbCampaignReport::where('campaign_id', $campaignId)
                    ->update($updateData);
            } catch (\Exception $dbError) {
                Log::warning('Error updating SB campaign status in database: ' . $dbError->getMessage());
                // Continue even if DB update fails
            }
            
            return response()->json([
                'message' => 'Campaign status updated successfully',
                'data' => $result,
                'status' => 200,
            ]);

        } catch (\Exception $e) {
            Log::error('Error toggling SB campaign status: ' . $e->getMessage());
            return response()->json([
                'message' => 'Error updating campaign status',
                'error' => $e->getMessage(),
                'status' => 500,
            ]);
        }
    }

    public function toggleAmazonSkuAds(Request $request)
    {
        ini_set('max_execution_time', 300);
        ini_set('memory_limit', '512M');

        $sku = strtoupper(trim($request->input('sku')));
        $status = $request->input('status'); // ENABLED or PAUSED

        if (empty($sku) || empty($status)) {
            return response()->json([
                'message' => 'SKU and status are required',
                'status' => 400
            ]);
        }

        if (!in_array($status, ['ENABLED', 'PAUSED'])) {
            return response()->json([
                'message' => 'Status must be ENABLED or PAUSED',
                'status' => 400
            ]);
        }

        if ($status === 'ENABLED' && FbaInventoryService::blocksEnableForFbaSuffixZeroFbaInv($sku)) {
            return response()->json([
                'message' => 'Cannot enable ads while FBA inventory is 0 for this FBA-suffix SKU.',
                'status' => 422,
            ], 422);
        }

        // Find all campaigns matching the SKU (KW campaigns - exact match or starting with SKU + space)
        // Same logic as OverallAmazonController
        $allSpCampaigns = AmazonSpCampaignReport::where('ad_type', 'SPONSORED_PRODUCTS')
            ->where('report_date_range', 'L30')
            ->get();

        $cleanSku = strtoupper(trim(rtrim($sku, '.')));
        
        // Match campaigns using SAME logic as OverallAmazonController
        // This ensures we toggle the same campaigns that are being displayed
        $kwCampaigns = $allSpCampaigns->filter(function ($item) use ($cleanSku) {
            $campaignName = strtoupper(trim(rtrim($item->campaignName, '.')));
            // Exclude PT campaigns
            if (str_ends_with($campaignName, ' PT') || str_ends_with($campaignName, ' PT.')) {
                return false;
            }
            // Match exact SKU or campaigns starting with SKU (like 'A-54' and 'A-54 2PCS')
            // Same logic as OverallAmazonController line 1721
            return $campaignName === $cleanSku || str_starts_with($campaignName, $cleanSku . ' ');
        });

        // Find all PT campaigns matching the SKU - same logic as OverallAmazonController
        $ptCampaigns = $allSpCampaigns->filter(function ($item) use ($cleanSku, $sku) {
            $cleanName = strtoupper(trim($item->campaignName));
            // Match PT campaigns that end with SKU PT or start with SKU and end with PT
            // Same logic as OverallAmazonController line 1727-1728
            return (str_ends_with($cleanName, $sku . ' PT') || str_ends_with($cleanName, $sku . ' PT.'))
                || (str_starts_with($cleanName, $sku . ' ') && (str_ends_with($cleanName, ' PT') || str_ends_with($cleanName, ' PT.')));
        });
        

        $allCampaignIds = $kwCampaigns->pluck('campaign_id')->merge($ptCampaigns->pluck('campaign_id'))->unique()->filter()->values()->all();

        if ($status === 'ENABLED' && $allCampaignIds !== []) {
            // NAR (No Ads Run) campaigns are never turned on.
            $narIds = AmazonAdsNar::narAmong($allCampaignIds);
            if ($narIds !== []) {
                $allCampaignIds = AmazonAdsNar::excluding($allCampaignIds);
                if ($allCampaignIds === []) {
                    return response()->json([
                        'message' => 'NAR (No Ads Run) is ON for every campaign of this SKU. Switch NAR off on /amazon-ads/all first.',
                        'status' => 422,
                    ], 422);
                }
            }
        }

        if (empty($allCampaignIds)) {
            return response()->json([
                'message' => 'No campaigns found for SKU: ' . $sku,
                'status' => 404
            ]);
        }

        $accessToken = $this->getAccessToken();
        $client = new Client();
        $url = 'https://advertising-api.amazon.com/sp/campaigns';

        try {
            // Prepare campaigns array for API call
            $campaignsToUpdate = [];
            foreach ($allCampaignIds as $campaignId) {
                $campaignsToUpdate[] = [
                    'campaignId' => $campaignId,
                    'state' => $status
                ];
            }

            // Update in chunks of 10 (Amazon API limit)
            $chunks = array_chunk($campaignsToUpdate, 10);
            $allResults = [];

            foreach ($chunks as $chunk) {
                $response = $client->put($url, [
                    'headers' => [
                        'Amazon-Advertising-API-ClientId' => config('services.amazon_ads.client_id'),
                        'Authorization' => 'Bearer ' . $accessToken,
                        'Amazon-Advertising-API-Scope' => $this->profileId,
                        'Content-Type' => 'application/vnd.spCampaign.v3+json',
                        'Accept' => 'application/vnd.spCampaign.v3+json',
                    ],
                    'json' => [
                        'campaigns' => $chunk
                    ],
                    'timeout' => 60,
                    'connect_timeout' => 30,
                ]);

                $allResults[] = json_decode($response->getBody(), true);
            }

            // Update database after successful API call
            // Update for ALL date ranges, not just L30, to ensure status persists across page refreshes
            try {
                AmazonSpCampaignReport::whereIn('campaign_id', $allCampaignIds)
                    ->update(['campaignStatus' => $status]);
            } catch (\Exception $dbError) {
                Log::warning('Error updating SP campaign status in database: ' . $dbError->getMessage());
                // Continue even if DB update fails
            }

            return response()->json([
                'message' => 'Campaign status updated successfully for SKU: ' . $sku,
                'data' => $allResults,
                'campaign_ids' => $allCampaignIds,
                'status' => 200,
            ]);

        } catch (\Exception $e) {
            Log::error('Error toggling SP campaign status for SKU ' . $sku . ': ' . $e->getMessage());
            return response()->json([
                'message' => 'Error updating campaign status',
                'error' => $e->getMessage(),
                'status' => 500,
            ]);
        }
    }
}
